<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\BackupService;
use OCA\Verein\Service\MollieKeyService;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IAppData;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\NotFoundException;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class BackupServiceTest extends TestCase {
    private const DAY = 86400;

    private function fileName(int $ts): string {
        return 'verein-backup-' . gmdate('Ymd-His', $ts) . '.json.gz';
    }

    /** @return string[] one backup per day, newest first, $days back from $now */
    private function daily(int $now, int $days): array {
        $names = [];
        for ($i = 0; $i < $days; $i++) {
            $names[] = $this->fileName($now - $i * self::DAY);
        }
        return $names;
    }

    public function testKeepsThirtyDaysAndDeletesOlder(): void {
        $now = gmmktime(3, 0, 0, 9, 25, 2026);
        $names = $this->daily($now, 40); // 40 daily backups, i = 0..39 days old

        $expired = BackupService::selectExpired($names, $now);

        // day 30 is exactly at the limit and still kept; days 31..39 go
        $this->assertCount(9, $expired);
        $this->assertContains($this->fileName($now - 31 * self::DAY), $expired);
        $this->assertContains($this->fileName($now - 39 * self::DAY), $expired);
        $this->assertNotContains($this->fileName($now - 30 * self::DAY), $expired);
        $this->assertNotContains($this->fileName($now), $expired);
    }

    public function testNothingIsDeletedWhileEverythingIsRecent(): void {
        $now = gmmktime(3, 0, 0, 9, 25, 2026);
        $this->assertSame([], BackupService::selectExpired($this->daily($now, 30), $now));
    }

    public function testTheNewestBackupsSurviveEvenWhenTheJobHasBeenFailingForMonths(): void {
        $now = gmmktime(3, 0, 0, 9, 25, 2026);
        // last successful backups are 100..106 days old
        $names = [];
        for ($i = 100; $i < 110; $i++) {
            $names[] = $this->fileName($now - $i * self::DAY);
        }

        $expired = BackupService::selectExpired($names, $now);

        $this->assertCount(3, $expired, '10 backups, the newest 7 are always kept');
        $this->assertNotContains($this->fileName($now - 100 * self::DAY), $expired);
        $this->assertContains($this->fileName($now - 109 * self::DAY), $expired);
    }

    public function testUpperLimitCapsManualBackups(): void {
        $now = gmmktime(12, 0, 0, 9, 25, 2026);
        $names = [];
        for ($i = 0; $i < 120; $i++) {
            $names[] = $this->fileName($now - $i * 60); // one per minute, all recent
        }

        $expired = BackupService::selectExpired($names, $now);

        $this->assertCount(20, $expired);
        $this->assertContains($this->fileName($now - 119 * 60), $expired, 'oldest goes first');
    }

    public function testForeignFilesAreNeverTouched(): void {
        $now = gmmktime(3, 0, 0, 9, 25, 2026);
        $names = array_merge(['notes.txt', 'verein-backup-2020.json', '../verein-backup-20200101-000000.json.gz'], $this->daily($now, 3));

        $this->assertSame([], BackupService::selectExpired($names, $now));
        $this->assertNull(BackupService::timeFromName('notes.txt'));
    }

    public function testNameValidationBlocksPathTricks(): void {
        $this->assertTrue(BackupService::isValidName('verein-backup-20260925-030000.json.gz'));
        $this->assertFalse(BackupService::isValidName('../verein-backup-20260925-030000.json.gz'));
        $this->assertFalse(BackupService::isValidName('verein-backup-20260925-030000.json.gz/../x'));
        $this->assertFalse(BackupService::isValidName('verein-backup-20260925-030000.json'));
        $this->assertFalse(BackupService::isValidName(''));
    }

    public function testTimeFromNameIsUtc(): void {
        $this->assertSame(gmmktime(3, 4, 5, 9, 25, 2026), BackupService::timeFromName('verein-backup-20260925-030405.json.gz'));
    }

    public function testEveryTableCreatedByAMigrationIsBackedUp(): void {
        $created = [];
        foreach (glob(__DIR__ . '/../../lib/Migration/*.php') as $file) {
            if (preg_match_all("/createTable\('([a-z_]+)'/", file_get_contents($file), $m)) {
                array_push($created, ...$m[1]);
            }
        }
        $this->assertNotEmpty($created);
        $this->assertEqualsCanonicalizing(array_unique($created), BackupService::TABLES, 'add new tables to BackupService::TABLES');
    }

    /** @var resource[] the files go away with them */
    private array $files = [];

    /** @return string path of a file with this content */
    private function file(string $content): string {
        $this->files[] = $file = tmpfile();
        fwrite($file, $content);
        return stream_get_meta_data($file)['uri'];
    }

    /** an older backup: everything in one line */
    private function backupFile(array $overrides = [], ?array $tables = null): string {
        $tables ??= array_fill_keys(BackupService::TABLES, []);
        $tables['verein_fee_rates'] = [['id' => 1, 'club_id' => 1, 'name' => 'Erwachsene', 'amount' => '24.00', 'is_default' => 1]];
        return $this->file(gzencode(json_encode(array_merge(['app' => 'verein', 'appVersion' => '0.10.0-beta', 'created' => '2026-09-25T03:00:00+00:00', 'tables' => $tables], $overrides))));
    }

    public function testParseAcceptsAValidBackup(): void {
        $parsed = BackupService::parse($this->backupFile());
        $this->assertSame('2026-09-25T03:00:00+00:00', $parsed['created']);
        $this->assertSame(1, $parsed['tables']['verein_fee_rates']);
        $this->assertSame(BackupService::TABLES, array_keys($parsed['tables']));
    }

    public function testAFileThatUnpacksToTooMuchIsRefused(): void {
        $this->expectException(\InvalidArgumentException::class);
        BackupService::parse($this->backupFile(), 100);
    }

    private function serviceWithVersion(string $installed): BackupService {
        $apps = $this->createMock(IAppManager::class);
        $apps->method('getAppVersion')->willReturn($installed);
        return new BackupService($this->createMock(IDBConnection::class), $this->createMock(IAppDataFactory::class), $apps,
            $this->createMock(ITimeFactory::class), $this->createMock(LoggerInterface::class), l10n: SourceL10n::fromAppLanguage('de'));
    }

    public function testABackupOfANewerAppVersionIsRefused(): void {
        $backup = BackupService::parse($this->backupFile(['appVersion' => '2.0.0']));

        $this->expectException(\OCA\Verein\Exception\ValidationException::class);
        $this->expectExceptionMessage('neueren Version der App (2.0.0, installiert: 1.13.0)');
        $this->serviceWithVersion('1.13.0')->summary($backup);
    }

    public function testARestoreIsLoggedWithWhoDidIt(): void {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')
            ->with($this->stringContains('restored'), $this->callback(fn (array $c) => $c['user'] === 'zz-admin' && str_starts_with($c['safetyBackup'], 'verein-backup-')));
        $service = $this->serviceWithFailingWrite(null, $db, $logger);

        $service->restore(BackupService::parse($this->backupFile()), 'zz-admin');
    }

    public function testAnOlderBackupWithoutTheAuditLogStillParsesAndLeavesThatTableAlone(): void {
        $tables = array_fill_keys(BackupService::TABLES, []);
        unset($tables['verein_audit_log']);
        $parsed = BackupService::parse($this->backupFile([], $tables));
        $this->assertArrayNotHasKey('verein_audit_log', $parsed['tables']);

        $service = $this->serviceWithFailingWrite(null, $db);
        $result = $service->restore($parsed);

        $this->assertArrayNotHasKey('verein_audit_log', $result['tables']);
        $this->assertCount(count(BackupService::TABLES) - 1, $result['tables']);
    }

    public function testARestoreByANonAdminKeepsRolesAndTheAuditLog(): void {
        $service = $this->serviceWithFailingWrite(null, $db);

        $result = $service->restore(BackupService::parse($this->backupFile()), 'treasurer', false);

        foreach (BackupService::ADMIN_ONLY_TABLES as $table) {
            $this->assertArrayNotHasKey($table, $result['tables'], $table . ' must stay as it is');
        }
        $this->assertArrayHasKey('verein_members', $result['tables']);
        $this->assertCount(count(BackupService::TABLES) - count(BackupService::ADMIN_ONLY_TABLES), $result['tables']);
    }

    public function testTheSummaryShowsWhichTablesANonAdminRestoreKeeps(): void {
        $service = $this->serviceWithFailingWrite(null, $db);

        $summary = $service->summary(BackupService::parse($this->backupFile()), false);
        $kept = array_column(array_filter($summary['tables'], fn ($row) => $row['kept']), 'table');

        $this->assertSame(BackupService::ADMIN_ONLY_TABLES, array_values(array_intersect(BackupService::TABLES, $kept)));
        $this->assertCount(count(BackupService::ADMIN_ONLY_TABLES), $kept);
    }

    public function testCountingDoesNotLoadTheTables(): void {
        $result = $this->createMock(\OCP\DB\IResult::class);
        $result->expects($this->never())->method('fetchAll');
        $result->method('fetchOne')->willReturn('3');
        $qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
        $qb->method('select')->willReturnSelf();
        $qb->method('from')->willReturnSelf();
        $qb->method('func')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IFunctionBuilder::class));
        $qb->method('executeQuery')->willReturn($result);
        $db = $this->createMock(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturn($qb);
        $service = new BackupService($db, $this->createMock(IAppDataFactory::class), $this->createMock(IAppManager::class),
            $this->createMock(ITimeFactory::class), $this->createMock(LoggerInterface::class));

        $this->assertSame(array_fill_keys(BackupService::TABLES, 3), $service->currentCounts());
    }

    /**
     * @dataProvider brokenBackups
     */
    public function testParseRejectsBrokenBackups(string $content): void {
        $this->expectException(\InvalidArgumentException::class);
        BackupService::parse($this->file($content));
    }

    public static function brokenBackups(): array {
        $tables = array_fill_keys(BackupService::TABLES, []);
        $gz = static fn (array $d) => gzencode(json_encode($d));
        $missing = $tables;
        unset($missing['verein_fees']);
        return [
            'not gzip' => ['{"app":"verein"}'],
            'not json' => [gzencode('nope')],
            'other app' => [$gz(['app' => 'other', 'tables' => $tables])],
            'table missing' => [$gz(['app' => 'verein', 'tables' => $missing])],
            'empty row' => [$gz(['app' => 'verein', 'tables' => array_merge($tables, ['verein_fees' => [[]]])])],
            'bad column name' => [$gz(['app' => 'verein', 'tables' => array_merge($tables, ['verein_fees' => [['id; DROP TABLE x' => 1]]])])],
            'nested value' => [$gz(['app' => 'verein', 'tables' => array_merge($tables, ['verein_fees' => [['id' => [1]]]])])],
        ];
    }

    /** A service whose query builder accepts everything and throws on the Nth write statement. */
    private function serviceWithFailingWrite(?int $failOnStatement, ?\OCP\IDBConnection &$db = null, ?LoggerInterface $logger = null, ?MollieKeyService $mollieKeys = null, array $rows = [], ?\OCP\Files\SimpleFS\ISimpleFile $file = null): BackupService {
        $result = $this->createMock(\OCP\DB\IResult::class);
        $result->method('fetchAll')->willReturn($rows);
        $calls = 0;
        $qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
        foreach (['select', 'from', 'where', 'orderBy', 'setMaxResults', 'delete', 'insert', 'setValue'] as $m) {
            $qb->method($m)->willReturnSelf();
        }
        $qb->method('func')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IFunctionBuilder::class));
        $qb->method('createNamedParameter')->willReturn(':p');
        $qb->method('expr')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class));
        $qb->method('executeQuery')->willReturn($result);
        $qb->method('executeStatement')->willReturnCallback(function () use (&$calls, $failOnStatement) {
            $calls++;
            if ($failOnStatement !== null && $calls === $failOnStatement) {
                throw new \RuntimeException('boom');
            }
            return 1;
        });
        $db = $this->createMock(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturn($qb);

        $folder = $this->createMock(\OCP\Files\SimpleFS\ISimpleFolder::class);
        $folder->method('fileExists')->willReturn(false);
        $size = 0;
        if ($file === null) {
            $file = $this->createMock(\OCP\Files\SimpleFS\ISimpleFile::class);
            $file->method('getSize')->willReturnCallback(function () use (&$size) { return $size; });
        }
        $folder->method('newFile')->willReturnCallback(function (string $name, $content) use (&$size, $file) {
            $size = strlen(stream_get_contents($content));
            return $file;
        });
        $folder->method('getFile')->willReturn($file);
        $appData = $this->createMock(IAppData::class);
        $appData->method('getFolder')->willReturn($folder);
        $factory = $this->createMock(IAppDataFactory::class);
        $factory->method('get')->willReturn($appData);
        $time = $this->createMock(ITimeFactory::class);
        $time->method('getTime')->willReturn(1790000000);
        return new BackupService($db, $factory, $this->createMock(IAppManager::class), $time, $logger ?? $this->createMock(LoggerInterface::class), l10n: SourceL10n::fromAppLanguage('de'), mollieKeys: $mollieKeys);
    }

    public function testARestoreForgetsTheMollieKeysOfAllClubs(): void {
        // afterwards the same club id can be a different club, whose payments must not go to the old account
        $forgotten = [];
        $keys = $this->createMock(MollieKeyService::class);
        $keys->method('forget')->willReturnCallback(function (int $clubId) use (&$forgotten): bool {
            $forgotten[] = $clubId;
            return true;
        });
        $service = $this->serviceWithFailingWrite(null, $db, null, $keys, [['id' => 1], ['id' => '4']]);

        $service->restore(BackupService::parse($this->backupFile()));

        $this->assertSame([1, 4], $forgotten);
    }

    public function testRestoreCommitsInOneTransactionAndWritesASafetyBackupFirst(): void {
        $service = $this->serviceWithFailingWrite(null, $db);
        $db->expects($this->once())->method('beginTransaction');
        $db->expects($this->once())->method('commit');
        $db->expects($this->never())->method('rollBack');

        $result = $service->restore(BackupService::parse($this->backupFile()));

        $this->assertSame('verein-backup-' . gmdate('Ymd-His', 1790000000) . '.json.gz', $result['safetyBackup']);
        $this->assertSame(1, $result['tables']['verein_fee_rates']);
        $this->assertSame(0, $result['tables']['verein_members']);
    }

    public function testFailedRestoreRollsBackAndRethrows(): void {
        // statements 1-8 delete the tables, 9 is the first insert
        $service = $this->serviceWithFailingWrite(9, $db);
        $db->expects($this->once())->method('beginTransaction');
        $db->expects($this->never())->method('commit');
        $db->expects($this->once())->method('rollBack');

        $this->expectException(\RuntimeException::class);
        $service->restore(BackupService::parse($this->backupFile()));
    }

    /**
     * A service on a database that has $photos photos and one member; what it inserts ends up in $inserted, the backup
     * it writes in $written.
     */
    private function serviceWithPhotos(int $photos, string $data, ?array &$inserted, ?string &$written): BackupService {
        $inserted = [];
        $db = $this->createMock(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(function () use ($photos, $data, &$inserted) {
            $table = '';
            $after = 0;
            $limit = PHP_INT_MAX;
            $row = [];
            $result = $this->createMock(\OCP\DB\IResult::class);
            $result->method('fetchAll')->willReturnCallback(function () use (&$table, &$after, &$limit, $photos, $data) {
                $last = ['verein_member_photos' => $photos, 'verein_members' => 1][$table] ?? 0;
                $ids = $after < $last ? range($after + 1, min($last, $after + $limit)) : [];
                return array_map(fn (int $id) => $table === 'verein_members'
                    ? ['id' => $id, 'name' => "Łukasz \"Muster\",\n]}}", 'email' => null]
                    : ['id' => $id, 'photo' => $data], $ids);
            });
            $qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
            foreach (['select', 'where', 'orderBy', 'delete'] as $m) {
                $qb->method($m)->willReturnSelf();
            }
            $qb->method('from')->willReturnCallback(function (string $t) use (&$table, $qb) {
                $table = $t;
                return $qb;
            });
            $qb->method('insert')->willReturnCallback(function (string $t) use (&$table, $qb) {
                $table = $t;
                return $qb;
            });
            $qb->method('setMaxResults')->willReturnCallback(function (int $n) use (&$limit, $qb) {
                $limit = $n;
                return $qb;
            });
            $qb->method('createNamedParameter')->willReturnCallback(function ($value) use (&$after) {
                $after = $value;
                return $value;
            });
            $qb->method('setValue')->willReturnCallback(function (string $column, $value) use (&$row, $qb) {
                $row[$column] = $value;
                return $qb;
            });
            $qb->method('expr')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class));
            $qb->method('executeQuery')->willReturn($result);
            $qb->method('executeStatement')->willReturnCallback(function () use (&$row, &$table, &$inserted) {
                if ($row !== []) {
                    // only a fingerprint, or the test itself would hold all photos
                    $inserted[$table][] = $table === 'verein_members' ? $row : $row['id'] . ':' . strlen($row['photo']);
                }
                return 1;
            });
            return $qb;
        });
        $size = 0;
        $file = $this->createMock(\OCP\Files\SimpleFS\ISimpleFile::class);
        $file->method('getSize')->willReturnCallback(function () use (&$size) { return $size; });
        $folder = $this->createMock(\OCP\Files\SimpleFS\ISimpleFolder::class);
        $folder->method('fileExists')->willReturn(false);
        $folder->method('newFile')->willReturnCallback(function (string $name, $content) use (&$written, &$size, $file) {
            $this->files[] = $copy = tmpfile();
            $size = stream_copy_to_stream($content, $copy);
            $written = stream_get_meta_data($copy)['uri'];
            return $file;
        });
        $folder->method('getFile')->willReturn($file);
        $appData = $this->createMock(IAppData::class);
        $appData->method('getFolder')->willReturn($folder);
        $factory = $this->createMock(IAppDataFactory::class);
        $factory->method('get')->willReturn($appData);
        $apps = $this->createMock(IAppManager::class);
        $apps->method('getAppVersion')->willReturn('1.33.0');
        return new BackupService($db, $factory, $apps, $this->createMock(ITimeFactory::class), $this->createMock(LoggerInterface::class));
    }

    public function testWhatWasBackedUpComesBack(): void {
        $service = $this->serviceWithPhotos(250, 'abc', $inserted, $written);
        $service->createBackup();

        $backup = BackupService::parse($written);
        $service->restore($backup);

        $this->assertSame(['id' => 1, 'name' => "Łukasz \"Muster\",\n]}}", 'email' => null], $inserted['verein_members'][0]);
        $this->assertSame(array_map(fn (int $i) => "$i:3", range(1, 250)), $inserted['verein_member_photos'], 'every page, nothing twice');
        $this->assertSame(BackupService::TABLES, array_keys($backup['tables']), 'empty tables are in it, too');
        // an older version of the app reads the file as one JSON document
        $json = json_decode(gzdecode(file_get_contents($written)), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(250, $json['tables']['verein_member_photos']);
        $this->assertSame('1.33.0', $json['appVersion']);
    }

    public function testManyPhotosNeedLittleMemory(): void {
        // 80 MB of photos; all at once took more than three times that
        $service = $this->serviceWithPhotos(1000, str_repeat('x', 80_000), $inserted, $written);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $service->createBackup();
        $backup = BackupService::parse($written);

        // not the restore: the mocks would keep every row they are given
        $this->assertSame(1000, $backup['tables']['verein_member_photos']);
        $this->assertLessThan(40 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function testADamagedBackupIsRefused(): void {
        $this->serviceWithPhotos(20, base64_encode(random_bytes(3000)), $inserted, $written)->createBackup();
        $content = file_get_contents($written);
        $text = gzdecode($content);
        $half = intdiv(strlen($content), 2);
        $broken = [
            'cut off' => substr($content, 0, $half),
            'one byte changed' => substr_replace($content, chr(ord($content[$half]) ^ 1), $half, 1),
            'last line missing' => gzencode(substr($text, 0, strrpos(rtrim($text), "\n"))),
            'table missing' => gzencode(str_replace("\"verein_fees\":[\n],\n", '', $text)),
            'bad column name' => gzencode(str_replace('"email":', '"email; DROP":', $text)),
            'table twice' => gzencode(str_replace("\"verein_fees\":[\n],\n", "\"verein_fees\":[\n],\n\"verein_fees\":[\n],\n", $text)),
        ];
        foreach ($broken as $case => $bytes) {
            try {
                BackupService::parse($this->file($bytes));
                $this->fail($case . ' should be refused');
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(20, BackupService::parse($written)['tables']['verein_member_photos'], 'the intact one is fine');
    }

    public function testABackupThatWasNotWrittenCompletelyIsAnError(): void {
        $file = $this->createMock(\OCP\Files\SimpleFS\ISimpleFile::class);
        $file->method('getSize')->willReturn(10); // a full disk
        $file->expects($this->once())->method('delete');

        $this->expectException(\RuntimeException::class);
        $this->serviceWithFailingWrite(null, $db, file: $file)->createBackup();
    }

    public function testDownloadRejectsInvalidAndUnknownNames(): void {
        $folder = $this->createMock(\OCP\Files\SimpleFS\ISimpleFolder::class);
        $folder->method('fileExists')->willReturn(false);
        $appData = $this->createMock(IAppData::class);
        $appData->method('getFolder')->willReturn($folder);
        $factory = $this->createMock(IAppDataFactory::class);
        $factory->method('get')->with('verein')->willReturn($appData);
        $service = new BackupService(
            $this->createMock(IDBConnection::class),
            $factory,
            $this->createMock(IAppManager::class),
            $this->createMock(ITimeFactory::class),
            $this->createMock(LoggerInterface::class),
            l10n: SourceL10n::fromAppLanguage('de')
        );

        foreach (['../../config/config.php', 'verein-backup-20260925-030000.json.gz'] as $name) {
            try {
                $service->open($name);
                $this->fail("$name should not be readable");
            } catch (NotFoundException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
