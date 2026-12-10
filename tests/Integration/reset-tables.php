<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * CI helper: removes the app's tables and its rows in the migrations table, so that
 * `occ migrations:migrate verein` afterwards runs every migration on its own, one ALTER TABLE after the other -
 * the path of an update from an older version. A fresh installation instead creates the final schema in one go
 * (CREATE TABLE), which hid issue #74 (an unquoted column `period`, a keyword in MariaDB) from the CI.
 *
 *   php reset-tables.php reset    drop the tables, forget the executed migrations
 *   php reset-tables.php check    fail unless every migration class in lib/Migration is recorded as executed
 *
 * Destroys all club data: only for the throwaway CI instance.
 */

declare(strict_types=1);

require dirname(__DIR__, 4) . '/lib/base.php';

use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Server;

$mode = $argv[1] ?? '';
$db = Server::get(IDBConnection::class);

if ($mode === 'reset') {
    $prefix = Server::get(IConfig::class)->getSystemValueString('dbtableprefix', 'oc_');
    // the DBAL connection behind Nextcloud's wrapper (not public API; fine for a CI helper)
    $schemaManager = $db->getInner()->createSchemaManager();
    $dropped = 0;
    foreach ($schemaManager->listTableNames() as $table) {
        if (str_starts_with($table, $prefix . 'verein_')) {
            $schemaManager->dropTable($table);
            $dropped++;
        }
    }
    $qb = $db->getQueryBuilder();
    $qb->delete('migrations')->where($qb->expr()->eq('app', $qb->createNamedParameter('verein')))->executeStatement();
    if ($dropped === 0) {
        fwrite(STDERR, "FAIL no verein tables found\n");
        exit(1);
    }
    echo "ok   dropped $dropped tables and the executed migrations\n";
    exit(0);
}

if ($mode === 'check') {
    $expected = count(glob(dirname(__DIR__, 2) . '/lib/Migration/Version*.php'));
    $qb = $db->getQueryBuilder();
    $qb->select($qb->func()->count('*', 'n'))->from('migrations')
        ->where($qb->expr()->eq('app', $qb->createNamedParameter('verein')));
    $executed = (int)$qb->executeQuery()->fetchOne();
    if ($executed !== $expected) {
        fwrite(STDERR, "FAIL $executed of $expected migrations executed\n");
        exit(1);
    }
    echo "ok   all $expected migrations executed one by one\n";
    exit(0);
}

fwrite(STDERR, "usage: php reset-tables.php reset|check\n");
exit(2);
