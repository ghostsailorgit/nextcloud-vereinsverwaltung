<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Db;

use OCP\IDBConnection;

/** Which accounts the app itself put into which Nextcloud group (verein_nc_access); only those may be taken out again. */
class NextcloudAccessMapper {
    private const TABLE = 'verein_nc_access';

    public function __construct(private IDBConnection $db) {
    }

    /** @return array<int, array{string, string}> Nextcloud group and account */
    public function findAll(): array {
        $qb = $this->db->getQueryBuilder();
        $result = $qb->select('nc_group', 'user_id')->from(self::TABLE)->executeQuery();
        $rows = array_map(fn (array $row) => [(string)$row['nc_group'], (string)$row['user_id']], $result->fetchAll());
        $result->closeCursor();
        return $rows;
    }

    /** Two requests may add the same one at once. */
    public function add(string $ncGroup, string $userId): void {
        $this->db->insertIgnoreConflict(self::TABLE, ['nc_group' => $ncGroup, 'user_id' => $userId]);
    }

    public function remove(string $ncGroup, string $userId): void {
        $this->delete(['nc_group' => $ncGroup, 'user_id' => $userId]);
    }

    public function forgetGroup(string $ncGroup): void {
        $this->delete(['nc_group' => $ncGroup]);
    }

    public function forgetUser(string $userId): void {
        $this->delete(['user_id' => $userId]);
    }

    /** @param non-empty-array<string, string> $where */
    private function delete(array $where): void {
        $qb = $this->db->getQueryBuilder();
        $qb->delete(self::TABLE);
        foreach ($where as $column => $value) {
            $qb->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($value)));
        }
        $qb->executeStatement();
    }
}
