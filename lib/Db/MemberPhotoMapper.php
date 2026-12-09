<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @extends QBMapper<MemberPhoto> */
class MemberPhotoMapper extends QBMapper {
    public function __construct(IDBConnection $db) {
        parent::__construct($db, 'verein_member_photos', MemberPhoto::class);
    }

    public function findOne(int $clubId, int $memberId): ?MemberPhoto {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')->from($this->getTableName())
            ->where($qb->expr()->eq('club_id', $qb->createNamedParameter($clubId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)));
        try {
            return $this->findEntity($qb);
        } catch (DoesNotExistException $e) {
            return null;
        }
    }

    /**
     * Hash and release of every photo of the club, without the image data (the member list and the address book
     * listing must not load the pictures).
     *
     * @return array<int, array{hash: string, inAddressBook: bool}> member id => meta
     */
    public function metaByClub(int $clubId): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('member_id', 'hash', 'in_address_book')->from($this->getTableName())
            ->where($qb->expr()->eq('club_id', $qb->createNamedParameter($clubId, IQueryBuilder::PARAM_INT)));
        $result = $qb->executeQuery();
        $meta = [];
        while ($row = $result->fetch()) {
            $meta[(int)$row['member_id']] = ['hash' => (string)$row['hash'], 'inAddressBook' => (bool)$row['in_address_book']];
        }
        $result->closeCursor();
        return $meta;
    }

    public function deleteByMemberAndClub(int $memberId, int $clubId): void {
        $qb = $this->db->getQueryBuilder();
        $qb->delete($this->getTableName())
            ->where($qb->expr()->eq('club_id', $qb->createNamedParameter($clubId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
    }

    /** Every photo of the person, in all clubs (anonymizing). */
    public function deleteByMember(int $memberId): void {
        $qb = $this->db->getQueryBuilder();
        $qb->delete($this->getTableName())
            ->where($qb->expr()->eq('member_id', $qb->createNamedParameter($memberId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
    }

    public function deleteByClub(int $clubId): void {
        $qb = $this->db->getQueryBuilder();
        $qb->delete($this->getTableName())
            ->where($qb->expr()->eq('club_id', $qb->createNamedParameter($clubId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
    }
}
