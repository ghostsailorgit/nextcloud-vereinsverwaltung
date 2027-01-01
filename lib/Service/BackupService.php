<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Service;

use OCA\Verein\Exception\ValidationException;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IAppData;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use OCA\Verein\L10n\SourceL10n;
use OCP\IL10N;

/**
 * Backups of the club tables.
 *
 * Deliberately plain PHP (no mysqldump, no shell): it works on every database
 * Nextcloud supports and needs nothing from the host. The tables are written
 * as gzipped JSON into the app's data folder, which is not reachable through
 * Nextcloud Files or the web.
 *
 * Member photos make this large, so no step holds a whole table or file in memory: the file is one JSON document with one
 * database row per line, written from pages of rows and read line by line.
 */
class BackupService {
    private IL10N $l;

    /** Every table of the app. BackupServiceTest checks this against the migrations. */
    public const TABLES = [
        'verein_clubs',
        'verein_club_accounts',
        'verein_members',
        'verein_memberships',
        'verein_fee_rates',
        'verein_fees',
        'verein_roles',
        'verein_user_roles',
        'verein_audit_log',
        'verein_groups',
        'verein_group_members',
        'verein_custom_fields',
        'verein_custom_values',
        'verein_custom_sections',
        'verein_sepa_runs',
        'verein_member_photos',
        'verein_payment_links',
        'verein_donations',
    ];

    /** Tables that older backups do not contain; restoring such a backup leaves them untouched. */
    /**
     * Who may do what and the trace of what happened. A restore by someone who is not a Nextcloud administrator keeps
     * these as they are, so the permission to restore cannot be used to hand out roles or to wipe the audit log.
     */
    public const ADMIN_ONLY_TABLES = ['verein_roles', 'verein_user_roles', 'verein_audit_log'];

    public const OPTIONAL_TABLES = ['verein_audit_log', 'verein_groups', 'verein_group_members', 'verein_custom_fields', 'verein_custom_values', 'verein_custom_sections', 'verein_sepa_runs', 'verein_member_photos', 'verein_payment_links', 'verein_donations'];

    /** Backups older than this are removed. */
    public const RETENTION_DAYS = 30;
    /** Never prune below this many backups, so a failing job cannot empty the folder. */
    public const KEEP_AT_LEAST = 7;
    /** Upper bound in case somebody clicks "back up now" all day. */
    public const KEEP_AT_MOST = 100;

    private const FOLDER = 'backups';
    /** Largest backup file accepted as an upload, and largest content once unpacked (a small file can unpack to a lot). */
    public const MAX_UPLOAD_BYTES = 100 * 1024 * 1024;
    public const MAX_UNPACKED_BYTES = 2 * 1024 * 1024 * 1024;
    /** The same for older backups: everything in one line, so they have to be unpacked at once. */
    private const MAX_UNPACKED_BYTES_AT_ONCE = 200 * 1024 * 1024;
    private const MAX_LINE_BYTES = 16 * 1024 * 1024;
    /** rows read from the database at a time; a photo is about 80 kB */
    private const PAGE = 100;
    private const NAME_PATTERN = '/^verein-backup-(\d{8})-(\d{6})\.json\.gz$/';

    private IAppData $appData;

    public function __construct(
        private IDBConnection $db,
        IAppDataFactory $appDataFactory,
        private IAppManager $appManager,
        private ITimeFactory $time,
        private LoggerInterface $logger,
        ?IL10N $l10n = null,
        private ?MollieKeyService $mollieKeys = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
        // by app id: the injected IAppData depends on the current request's app, which a cron job does not have
        $this->appData = $appDataFactory->get('verein');
    }

    public static function isValidName(string $name): bool {
        return preg_match(self::NAME_PATTERN, $name) === 1;
    }

    /** UTC time encoded in a backup file name, or null for foreign files. */
    public static function timeFromName(string $name): ?int {
        if (!preg_match(self::NAME_PATTERN, $name, $m)) {
            return null;
        }
        $t = \DateTimeImmutable::createFromFormat('YmdHis', $m[1] . $m[2], new \DateTimeZone('UTC'));
        return $t === false ? null : $t->getTimestamp();
    }

    /**
     * Which of the given backup names should be deleted.
     *
     * Everything older than $retentionDays goes, but the newest $atLeast are
     * always kept and no more than $atMost are kept. Names that are not ours
     * are never touched.
     *
     * @param string[] $names
     * @return string[]
     */
    public static function selectExpired(
        array $names,
        int $now,
        int $retentionDays = self::RETENTION_DAYS,
        int $atLeast = self::KEEP_AT_LEAST,
        int $atMost = self::KEEP_AT_MOST,
    ): array {
        $dated = [];
        foreach ($names as $name) {
            $t = self::timeFromName($name);
            if ($t !== null) {
                $dated[$name] = $t;
            }
        }
        arsort($dated); // newest first
        $expired = [];
        $rank = 0;
        foreach ($dated as $name => $t) {
            $rank++;
            $tooOld = $t < $now - $retentionDays * 86400;
            if ($rank > $atMost || ($tooOld && $rank > $atLeast)) {
                $expired[] = (string)$name;
            }
        }
        return $expired;
    }

    /**
     * Writes a backup of all club tables.
     *
     * @return array{name: string, size: int, created: int}
     */
    public function createBackup(): array {
        $now = $this->time->getTime();
        $flags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;
        $tmp = self::tmpFile();
        $path = stream_get_meta_data($tmp)['uri'];
        $gz = gzopen($path, 'wb9');
        $write = static function (string $text) use ($gz): void {
            if ($gz === false || gzwrite($gz, $text) !== strlen($text)) {
                throw new \RuntimeException('The backup could not be written to the temporary folder');
            }
        };
        $head = json_encode([
            'app' => 'verein',
            'appVersion' => $this->appManager->getAppVersion('verein'),
            'created' => gmdate('c', $now),
        ], $flags);
        $write(substr($head, 0, -1) . ',"tables":{');
        foreach (self::TABLES as $i => $table) {
            $write(($i === 0 ? '' : ',') . "\n\"$table\":[");
            $separator = "\n";
            foreach ($this->rows($table) as $row) {
                $write($separator . json_encode($row, $flags));
                $separator = ",\n";
            }
            $write("\n]");
        }
        $write("\n}}\n");
        if (!gzclose($gz)) {
            throw new \RuntimeException('The backup could not be written to the temporary folder');
        }
        clearstatcache(true, $path);
        $size = filesize($path);

        $name = 'verein-backup-' . gmdate('Ymd-His', $now) . '.json.gz';
        $folder = $this->folder();
        if ($folder->fileExists($name)) {
            $folder->getFile($name)->putContent($tmp);
        } else {
            $folder->newFile($name, $tmp);
        }
        // Nextcloud does not report a stream that was only written in part (disk full)
        $file = $folder->getFile($name);
        if ((int)$file->getSize() !== $size) {
            $file->delete();
            throw new \RuntimeException('The backup could not be written completely');
        }
        return ['name' => $name, 'size' => $size, 'created' => $now];
    }

    /**
     * Deletes expired backups.
     *
     * @return string[] names of the deleted backups
     */
    public function prune(): array {
        $folder = $this->folder();
        $names = [];
        foreach ($folder->getDirectoryListing() as $file) {
            $names[] = $file->getName();
        }
        $deleted = [];
        foreach (self::selectExpired($names, $this->time->getTime()) as $name) {
            try {
                $folder->getFile($name)->delete();
                $deleted[] = $name;
            } catch (\Throwable $e) {
                $this->logger->warning('Verein: could not delete old backup ' . $name, ['exception' => $e]);
            }
        }
        return $deleted;
    }

    /**
     * @return array<int, array{name: string, size: int, created: int}> newest first
     */
    public function listBackups(): array {
        $result = [];
        foreach ($this->folder()->getDirectoryListing() as $file) {
            $t = self::timeFromName($file->getName());
            if ($t === null) {
                continue;
            }
            $result[] = ['name' => $file->getName(), 'size' => $file->getSize(), 'created' => $t];
        }
        usort($result, static fn ($a, $b) => $b['created'] <=> $a['created']);
        return $result;
    }

    /**
     * @return resource the stored backup, for reading
     * @throws NotFoundException
     */
    public function open(string $name) {
        $folder = $this->folder();
        if (!self::isValidName($name) || !$folder->fileExists($name)) {
            throw new NotFoundException($this->l->t('Backup not found'));
        }
        $stream = $folder->getFile($name)->read();
        if ($stream === false) {
            throw new \RuntimeException('The backup could not be opened');
        }
        return $stream;
    }

    /**
     * Reads a backup either from the app data folder (by name) or from a local file
     * (a downloaded backup, e.g. when moving to a fresh instance).
     *
     * @return array see parse()
     * @throws NotFoundException
     * @throws \InvalidArgumentException if the file is not a usable backup of this app
     */
    public function readBackup(string $nameOrPath): array {
        if (self::isValidName($nameOrPath)) {
            // the app data folder need not be on a local disk
            $tmp = self::tmpFile();
            stream_copy_to_stream($this->open($nameOrPath), $tmp);
            return self::parse($tmp);
        }
        if (is_file($nameOrPath) && is_readable($nameOrPath)) {
            return self::parse($nameOrPath);
        }
        throw new NotFoundException($this->l->t('Backup not found: %s', [$nameOrPath]));
    }

    /**
     * Validates a whole backup file and counts its rows. Nothing is written.
     *
     * Tables listed in OPTIONAL_TABLES may be missing (older backups); they are then absent from 'tables'.
     *
     * @param string|resource $file path, or a temporary file that exists as long as its handle
     * @return array{created: string, appVersion: string, tables: array<string, int>, file: string|resource} rows per table
     * @throws \InvalidArgumentException if the file is not a usable backup of this app
     */
    public static function parse($file, int $maxUnpackedBytes = self::MAX_UNPACKED_BYTES): array {
        $entries = self::entries($file, $maxUnpackedBytes);
        $head = $entries->current();
        $tables = [];
        for ($entries->next(); $entries->valid(); $entries->next()) {
            [$table, $row] = $entries->current();
            if ($row !== null) {
                $tables[$table]++;
            } elseif (isset($tables[$table])) {
                throw new \InvalidArgumentException('The backup contains a table twice');
            } else {
                $tables[$table] = 0;
            }
        }
        foreach (self::TABLES as $table) {
            if (!isset($tables[$table]) && !in_array($table, self::OPTIONAL_TABLES, true)) {
                throw new \InvalidArgumentException('The backup lacks the table ' . $table);
            }
        }
        return [
            'created' => (string)($head['created'] ?? ''),
            'appVersion' => (string)($head['appVersion'] ?? ''),
            'tables' => array_intersect_key($tables, array_flip(self::TABLES)),
            'file' => $file,
        ];
    }

    /**
     * The content of a backup file, piece by piece: first the document without its tables, then for every table
     * [name, null] followed by [name, row] for each of its rows.
     *
     * @param string|resource $file see parse()
     * @throws \InvalidArgumentException as soon as something is wrong, so only a completely read file is a valid one
     */
    private static function entries($file, int $maxUnpackedBytes = self::MAX_UNPACKED_BYTES): \Generator {
        $gz = @gzopen(is_resource($file) ? stream_get_meta_data($file)['uri'] : $file, 'rb');
        $line = $gz === false ? false : gzgets($gz, 4096);
        if ($line === false) {
            throw new \InvalidArgumentException('The file is not a valid (gzip-compressed) backup');
        }
        if (!str_ends_with($line, ",\"tables\":{\n")) {
            // older backups: everything in one line
            $limit = min($maxUnpackedBytes, self::MAX_UNPACKED_BYTES_AT_ONCE);
            $json = $line . stream_get_contents($gz, $limit);
            $data = strlen($json) > $limit ? null : json_decode($json, true);
            unset($json);
            if (!is_array($data['tables'] ?? null)) {
                throw new \InvalidArgumentException('The file is not a backup of the club management app');
            }
            yield self::checkHead($data);
            foreach ($data['tables'] as $table => $rows) {
                if (!is_array($rows)) {
                    throw new \InvalidArgumentException('Invalid table ' . $table);
                }
                yield [$table, null];
                foreach ($rows as $row) {
                    yield [$table, self::checkRow($row, $table)];
                }
            }
            return;
        }

        yield self::checkHead(json_decode($line . '}}', true));
        $table = null;
        $bytes = 0;
        // a damaged or incomplete gzip file ends before the last line
        while (($line = gzgets($gz, self::MAX_LINE_BYTES)) !== false) {
            $bytes += strlen($line);
            if ($bytes > $maxUnpackedBytes) {
                break;
            }
            $line = rtrim($line, ",\n");
            if ($table === null && $line === '}}') {
                return;
            }
            if ($table === null && preg_match('/^"([a-z_]+)":\[$/D', $line, $m) === 1) {
                $table = $m[1];
                yield [$table, null];
            } elseif ($table !== null && $line === ']') {
                $table = null;
            } elseif ($table !== null) {
                yield [$table, self::checkRow(json_decode($line, true), $table)];
            } else {
                break;
            }
        }
        throw new \InvalidArgumentException('The backup is damaged, incomplete or too large');
    }

    private static function checkHead(mixed $head): array {
        if (!is_array($head) || ($head['app'] ?? null) !== 'verein') {
            throw new \InvalidArgumentException('The file is not a backup of the club management app');
        }
        return $head;
    }

    private static function checkRow(mixed $row, string $table): array {
        if (!is_array($row) || $row === []) {
            throw new \InvalidArgumentException('Invalid row in table ' . $table);
        }
        foreach ($row as $column => $value) {
            if (!is_string($column) || preg_match('/^[a-z][a-z0-9_]*$/', $column) !== 1 || is_array($value) || is_object($value)) {
                throw new \InvalidArgumentException('Invalid column in table ' . $table);
            }
        }
        return $row;
    }

    /**
     * What a restore would change, for asking before it: per table the rows now and in the backup (null = the backup
     * leaves that table alone).
     *
     * @param array{created: string, appVersion: string, tables: array<string, int>} $backup result of parse()
     * @return array{created: string, appVersion: string, tables: array<int, array{table: string, now: int, backup: ?int}>}
     * @throws ValidationException if the backup comes from a newer version of the app (its columns may not exist here)
     */
    public function summary(array $backup, bool $includeAdminTables = true): array {
        $installed = (string)$this->appManager->getAppVersion('verein');
        if ($backup['appVersion'] !== '' && $installed !== '' && version_compare($backup['appVersion'], $installed, '>')) {
            throw new ValidationException($this->l->t('The backup was made with a newer version of the app (%1$s, installed: %2$s). Update the app first.', [$backup['appVersion'], $installed]));
        }
        $now = $this->currentCounts();
        $tables = [];
        foreach (self::TABLES as $table) {
            $kept = !$includeAdminTables && in_array($table, self::ADMIN_ONLY_TABLES, true);
            $tables[] = ['table' => $table, 'now' => $now[$table], 'backup' => $kept ? null : $backup['tables'][$table] ?? null, 'kept' => $kept];
        }
        return ['created' => $backup['created'], 'appVersion' => $backup['appVersion'], 'tables' => $tables];
    }

    /**
     * Number of rows currently in each club table.
     *
     * @return array<string, int>
     */
    public function currentCounts(): array {
        $counts = [];
        foreach (self::TABLES as $table) {
            $qb = $this->db->getQueryBuilder();
            $result = $qb->select($qb->func()->count('*', 'n'))->from($table)->executeQuery();
            $counts[$table] = (int)$result->fetchOne();
            $result->closeCursor();
        }
        return $counts;
    }

    /**
     * Replaces the content of all club tables with the given (already parsed) backup.
     *
     * A fresh backup of the current state is written first, so a restore can be undone.
     * The replacement itself is one transaction: it either fully succeeds or changes nothing.
     * Calendars and their shares are not part of the backup; they refresh when a member is saved.
     *
     * Without $includeAdminTables (restore by someone who is not a Nextcloud administrator) the tables in
     * ADMIN_ONLY_TABLES keep their current content.
     *
     * @param array{created: string, tables: array<string, int>, file: string|resource} $backup result of parse()
     * @return array{safetyBackup: string, tables: array<string, int>}
     */
    public function restore(array $backup, ?string $byUser = null, bool $includeAdminTables = true): array {
        $safety = $this->createBackup();

        // only what the backup contains is replaced
        $present = array_values(array_filter(self::TABLES, fn (string $t) => isset($backup['tables'][$t])
            && ($includeAdminTables || !in_array($t, self::ADMIN_ONLY_TABLES, true))));

        $this->db->beginTransaction();
        try {
            // afterwards the same id can be another club, whose payments must not go to the previous one's Mollie account
            foreach ($this->rows('verein_clubs') as $club) {
                $this->mollieKeys?->forget((int)$club['id']);
            }
            foreach ($present as $table) {
                $qb = $this->db->getQueryBuilder();
                $qb->delete($table)->executeStatement();
            }
            $entries = self::entries($backup['file']);
            for ($entries->next(); $entries->valid(); $entries->next()) {
                [$table, $row] = $entries->current();
                if ($row !== null && in_array($table, $present, true)) {
                    $this->insertRow($table, $row);
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            $this->logger->error('Verein: restore failed, nothing was changed', ['exception' => $e]);
            throw $e;
        }

        $this->realignSequences($present);
        // replacing everything is worth a trace outside the app's own tables (the audit log may just have been replaced too)
        $this->logger->warning('Verein: club data restored from the backup of {created}' . ($byUser !== null ? ' by {user}' : ''), [
            'created' => $backup['created'] ?? '', 'user' => $byUser, 'safetyBackup' => $safety['name'],
        ]);

        return ['safetyBackup' => $safety['name'], 'tables' => array_intersect_key($backup['tables'], array_flip($present))];
    }

    private function insertRow(string $table, array $row): void {
        $qb = $this->db->getQueryBuilder();
        $qb->insert($table);
        foreach ($row as $column => $value) {
            if ($value === null) {
                $qb->setValue($column, $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL));
            } elseif (is_bool($value)) {
                $qb->setValue($column, $qb->createNamedParameter($value, IQueryBuilder::PARAM_BOOL));
            } elseif (is_int($value)) {
                $qb->setValue($column, $qb->createNamedParameter($value, IQueryBuilder::PARAM_INT));
            } else {
                $qb->setValue($column, $qb->createNamedParameter((string)$value));
            }
        }
        $qb->executeStatement();
    }

    /**
     * PostgreSQL does not advance its id counters when rows are inserted with explicit ids,
     * so the next new row would collide. Other databases do this by themselves.
     */
    private function realignSequences(array $tables): void {
        if (!method_exists($this->db, 'getDatabaseProvider')
            || !defined(IDBConnection::class . '::PLATFORM_POSTGRES')
            || $this->db->getDatabaseProvider() !== IDBConnection::PLATFORM_POSTGRES) {
            return;
        }
        foreach ($tables as $table) {
            try {
                $this->db->executeQuery(
                    "SELECT setval(pg_get_serial_sequence('*PREFIX*$table', 'id'), COALESCE((SELECT MAX(id) FROM *PREFIX*$table), 1))"
                )->closeCursor();
            } catch (\Throwable $e) {
                $this->logger->warning('Verein: could not adjust the id sequence of ' . $table, ['exception' => $e]);
            }
        }
    }

    /** @return \Generator<array<string, mixed>> all rows of the table, read in pages */
    private function rows(string $table): \Generator {
        $last = 0;
        do {
            $qb = $this->db->getQueryBuilder();
            $qb->select('*')->from($table)
                ->where($qb->expr()->gt('id', $qb->createNamedParameter($last, IQueryBuilder::PARAM_INT)))
                ->orderBy('id')
                ->setMaxResults(self::PAGE);
            $result = $qb->executeQuery();
            $rows = $result->fetchAll();
            $result->closeCursor();
            yield from $rows;
            $last = (int)(end($rows)['id'] ?? 0);
        } while (count($rows) === self::PAGE);
    }

    /** @return resource an empty temporary file that disappears with its handle */
    private static function tmpFile() {
        $tmp = tmpfile();
        if ($tmp === false) {
            throw new \RuntimeException('No temporary file could be created');
        }
        return $tmp;
    }

    private function folder(): ISimpleFolder {
        try {
            return $this->appData->getFolder(self::FOLDER);
        } catch (NotFoundException $e) {
            return $this->appData->newFolder(self::FOLDER);
        }
    }
}
