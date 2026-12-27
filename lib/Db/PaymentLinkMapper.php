<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @extends QBMapper<PaymentLink> */
class PaymentLinkMapper extends QBMapper {
    public function __construct(IDBConnection $db) {
        parent::__construct($db, 'verein_payment_links', PaymentLink::class);
    }

    public function findInClub(int $id, int $clubId): PaymentLink {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from($this->getTableName())
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('club_id', $qb->createNamedParameter($clubId, IQueryBuilder::PARAM_INT)));
        return $this->findEntity($qb);
    }

    /** @return PaymentLink[] */
    public function findByStatusInClub(string $status, int $clubId): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from($this->getTableName())
            ->where($qb->expr()->eq('club_id', $qb->createNamedParameter($clubId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('status', $qb->createNamedParameter($status)))
            ->orderBy('id', 'ASC');
        return $this->findEntities($qb);
    }

    /** @return array<int, true> fees that can currently be paid by link and must not be collected another way */
    public function activeFeeIds(int $clubId): array {
        $ids = [];
        foreach ($this->findByStatusInClub('active', $clubId) as $link) {
            $ids[$link->getFeeId()] = true;
        }
        return $ids;
    }

    /** @return PaymentLink[] active links of all clubs, those not checked for the longest time first */
    public function findActive(int $limit): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from($this->getTableName())
            ->where($qb->expr()->eq('status', $qb->createNamedParameter('active')))
            // never NULL (set on insert): databases sort NULL differently
            ->orderBy('checked_at', 'ASC')
            ->addOrderBy('id', 'ASC')
            ->setMaxResults($limit);
        return $this->findEntities($qb);
    }

    public function deleteByClub(int $clubId): void {
        $qb = $this->db->getQueryBuilder();
        $qb->delete($this->getTableName())
            ->where($qb->expr()->eq('club_id', $qb->createNamedParameter($clubId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
    }
}
