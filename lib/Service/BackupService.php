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

    /** Describe the running Nextcloud, not the clubs: never part of a backup, untouched by a restore. */
    public const LIVE_TABLES = ['verein_nc_access'];

    /**
     * Who may do what and the trace of what happened. A restore by someone who is not a Nextcloud administrator keeps
     * these as they are, so the permission to restore cannot be used to hand out roles or to wipe the audit log.
     */
    public const ADMIN_ONLY_TABLES = ['verein_roles', 'verein_user_roles', 'verein_audit_log'];

    /** Tables that older backups do not contain; restoring such a backup leaves them untouched. */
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
    public const MAX_UNPACKED_BYTES = 200 * 1024 * 1024;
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
        $tables = [];
        foreach (self::TABLES as $table) {
            $tables[$table] = $this->dumpTable($table);
        }
        $now = $this->time->getTime();
        $payload = json_encode([
            'app' => 'verein',
            'appVersion' => $this->appManager->getAppVersion('verein'),
            'created' => gmdate('c', $now),
            'tables' => $tables,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $data = gzencode($payload, 9);
        if ($data === false) {
            throw new \RuntimeException('The backup could not be compressed');
        }

        $name = 'verein-backup-' . gmdate('Ymd-His', $now) . '.json.gz';
        $folder = $this->folder();
        if ($folder->fileExists($name)) {
            $folder->getFile($name)->putContent($data);
        } else {
            $folder->newFile($name, $data);
        }
        return ['name' => $name, 'size' => strlen($data), 'created' => $now];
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
     * @throws NotFoundException
     */
    public function getContent(string $name): string {
        if (!self::isValidName($name)) {
            throw new NotFoundException($this->l->t('Backup not found'));
        }
        $folder = $this->folder();
        if (!$folder->fileExists($name)) {
            throw new NotFoundException($this->l->t('Backup not found'));
        }
        return $folder->getFile($name)->getContent();
    }

    /**
     * Reads a backup either from the app data folder (by name) or from a local file
     * (a downloaded backup, e.g. when moving to a fresh instance).
     *
     * @throws NotFoundException
     */
    public function readBackup(string $nameOrPath): string {
        if (self::isValidName($nameOrPath)) {
            return $this->getContent($nameOrPath);
        }
        if (is_file($nameOrPath) && is_readable($nameOrPath)) {
            $data = file_get_contents($nameOrPath);
            if ($data !== false) {
                return $data;
            }
        }
        throw new NotFoundException($this->l->t('Backup not found: %s', [$nameOrPath]));
    }

    /**
     * Decodes and validates the content of a backup file. Nothing is written.
     *
     * Tables listed in OPTIONAL_TABLES may be missing (older backups); they are then absent from 'tables'.
     *
     * @return array{created: string, appVersion: string, tables: array<string, array<int, array<string, mixed>>>}
     * @throws \InvalidArgumentException if the file is not a usable backup of this app
     */
    public static function parse(string $gzipped, int $maxUnpackedBytes = self::MAX_UNPACKED_BYTES): array {
        $json = @gzdecode($gzipped, $maxUnpackedBytes);
        if ($json === false) {
            throw new \InvalidArgumentException('The file is not a valid (gzip-compressed) backup');
        }
        $data = json_decode($json, true);
        if (!is_array($data) || ($data['app'] ?? null) !== 'verein' || !is_array($data['tables'] ?? null)) {
            throw new \InvalidArgumentException('The file is not a backup of the club management app');
        }
        foreach (self::TABLES as $table) {
            if (!isset($data['tables'][$table]) && in_array($table, self::OPTIONAL_TABLES, true)) {
                continue;
            }
            if (!isset($data['tables'][$table]) || !is_array($data['tables'][$table])) {
                throw new \InvalidArgumentException('The backup lacks the table ' . $table);
            }
            foreach ($data['tables'][$table] as $row) {
                if (!is_array($row) || $row === []) {
                    throw new \InvalidArgumentException('Invalid row in table ' . $table);
                }
                foreach ($row as $column => $value) {
                    if (!is_string($column) || preg_match('/^[a-z][a-z0-9_]*$/', $column) !== 1 || is_array($value) || is_object($value)) {
                        throw new \InvalidArgumentException('Invalid column in table ' . $table);
                    }
                }
            }
        }
        return [
            'created' => (string)($data['created'] ?? ''),
            'appVersion' => (string)($data['appVersion'] ?? ''),
            'tables' => array_intersect_key($data['tables'], array_flip(self::TABLES)),
        ];
    }

    /**
     * What a restore would change, for asking before it: per table the rows now and in the backup (null = the backup
     * leaves that table alone).
     *
     * @param array{created: string, appVersion: string, tables: array<string, array>} $backup result of parse()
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
            $tables[] = ['table' => $table, 'now' => $now[$table], 'backup' => !$kept && isset($backup['tables'][$table]) ? count($backup['tables'][$table]) : null, 'kept' => $kept];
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
     * @param array{tables: array<string, array<int, array<string, mixed>>>} $backup result of parse()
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
            $clubs = $this->dumpTable('verein_clubs');
            foreach ($clubs as $club) {
                $this->mollieKeys?->forget((int)$club['id']);
            }
            if (!$includeAdminTables) {
                $backup['tables']['verein_clubs'] = self::keepAccountGroups($backup['tables']['verein_clubs'] ?? [], $clubs);
                if (isset($backup['tables']['verein_groups'])) {
                    $backup['tables']['verein_groups'] = self::keepNextcloudGroups($backup['tables']['verein_groups'], $this->dumpTable('verein_groups'));
                }
            }
            foreach ($present as $table) {
                $qb = $this->db->getQueryBuilder();
                $qb->delete($table)->executeStatement();
            }
            foreach ($present as $table) {
                foreach ($backup['tables'][$table] as $row) {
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

        $counts = [];
        foreach ($present as $table) {
            $counts[$table] = count($backup['tables'][$table]);
        }
        return ['safetyBackup' => $safety['name'], 'tables' => $counts];
    }

    /**
     * Only Nextcloud administrators choose the group new accounts join, so a backup restored by someone else must not either.
     *
     * @param array<int, array<string, mixed>> $restored
     * @param array<int, array<string, mixed>> $current
     * @return array<int, array<string, mixed>>
     */
    public static function keepAccountGroups(array $restored, array $current): array {
        $groups = array_column($current, 'account_group', 'id');
        return array_map(fn (array $club) => ['account_group' => $groups[$club['id'] ?? 0] ?? null] + $club, $restored);
    }

    /**
     * Same for connected Nextcloud groups: whoever is not an administrator cannot connect any group they like with a backup.
     * Only the same group (id, club and name) keeps its connection.
     *
     * @param array<int, array<string, mixed>> $restored
     * @param array<int, array<string, mixed>> $current
     * @return array<int, array<string, mixed>>
     */
    public static function keepNextcloudGroups(array $restored, array $current): array {
        $key = fn (array $g) => json_encode([(int)($g['id'] ?? 0), (int)($g['club_id'] ?? 0), (string)($g['name'] ?? '')]);
        $groups = [];
        foreach ($current as $group) {
            $groups[$key($group)] = $group['nc_group'] ?? null;
        }
        return array_map(fn (array $group) => ['nc_group' => $groups[$key($group)] ?? null] + $group, $restored);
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

    private function dumpTable(string $table): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from($table);
        $result = $qb->executeQuery();
        $rows = $result->fetchAll();
        $result->closeCursor();
        return $rows;
    }

    private function folder(): ISimpleFolder {
        try {
            return $this->appData->getFolder(self::FOLDER);
        } catch (NotFoundException $e) {
            return $this->appData->newFolder(self::FOLDER);
        }
    }
}
