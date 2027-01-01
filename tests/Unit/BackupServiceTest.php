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
        $this->assertEqualsCanonicalizing(array_unique($created), [...BackupService::TABLES, ...BackupService::LIVE_TABLES], 'add new tables to BackupService::TABLES');
    }

    private function backupFile(array $overrides = [], ?array $tables = null): string {
        $tables ??= array_fill_keys(BackupService::TABLES, []);
        $tables['verein_fee_rates'] = [['id' => 1, 'club_id' => 1, 'name' => 'Erwachsene', 'amount' => '24.00', 'is_default' => 1]];
        return gzencode(json_encode(array_merge(['app' => 'verein', 'appVersion' => '0.10.0-beta', 'created' => '2026-09-25T03:00:00+00:00', 'tables' => $tables], $overrides)));
    }

    public function testParseAcceptsAValidBackup(): void {
        $parsed = BackupService::parse($this->backupFile());
        $this->assertSame('2026-09-25T03:00:00+00:00', $parsed['created']);
        $this->assertCount(1, $parsed['tables']['verein_fee_rates']);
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

    public function testARestoreByANonAdminKeepsTheGroupOfNewAccounts(): void {
        $this->assertSame(
            [['account_group' => 'members', 'id' => 1, 'name' => 'A'], ['account_group' => null, 'id' => 2, 'name' => 'B']],
            BackupService::keepAccountGroups([['id' => 1, 'name' => 'A', 'account_group' => 'board'], ['id' => 2, 'name' => 'B', 'account_group' => 'board']], [['id' => '1', 'account_group' => 'members']])
        );
    }

    public function testARestoreByANonAdminKeepsTheConnectedNextcloudGroups(): void {
        $current = [['id' => '1', 'club_id' => '1', 'name' => 'Jugend', 'nc_group' => 'youth'], ['id' => '2', 'club_id' => '1', 'name' => 'Vorstand', 'nc_group' => 'board']];
        $restored = BackupService::keepNextcloudGroups([
            ['id' => 1, 'club_id' => 1, 'name' => 'Jugend', 'nc_group' => 'board'],
            ['id' => 2, 'club_id' => 1, 'name' => 'Jugend 2', 'nc_group' => 'board'],
            ['id' => 3, 'club_id' => 1, 'name' => 'Neu', 'nc_group' => 'board'],
        ], $current);
        $this->assertSame(['youth', null, null], array_column($restored, 'nc_group'), 'another group under an old id must not inherit its access');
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
        BackupService::parse($content);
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
    private function serviceWithFailingWrite(?int $failOnStatement, ?\OCP\IDBConnection &$db = null, ?LoggerInterface $logger = null, ?MollieKeyService $mollieKeys = null, array $rows = []): BackupService {
        $result = $this->createMock(\OCP\DB\IResult::class);
        $result->method('fetchAll')->willReturn($rows);
        $calls = 0;
        $qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
        foreach (['select', 'from', 'delete', 'insert', 'setValue'] as $m) {
            $qb->method($m)->willReturnSelf();
        }
        $qb->method('func')->willReturn($this->createMock(\OCP\DB\QueryBuilder\IFunctionBuilder::class));
        $qb->method('createNamedParameter')->willReturn(':p');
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
                $service->getContent($name);
                $this->fail("$name should not be readable");
            } catch (NotFoundException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
