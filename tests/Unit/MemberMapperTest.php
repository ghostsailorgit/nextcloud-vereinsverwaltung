<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\Membership;
use OCA\Verein\Db\MembershipMapper;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

class MemberMapperTest extends TestCase {
    /** @var int[] */
    private array $listSizes = [];
    private MemberMapper $mapper;

    protected function setUp(): void {
        $rows = array_map(fn (int $id) => ['id' => $id, 'name' => 'Muster' . $id], range(1, 1501));
        $db = $this->createMock(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(function () use ($rows) {
            $result = $this->createMock(IResult::class);
            $result->method('fetch')->willReturnCallback(function () use (&$rows) {
                return array_shift($rows) ?? false;
            });
            $result->method('fetchAssociative')->willReturnCallback(function () use (&$rows) {
                return array_shift($rows) ?? false;
            });
            $expr = $this->createMock(IExpressionBuilder::class);
            $expr->method('orX')->willReturn($this->createMock(ICompositeExpression::class));
            $expr->method('andX')->willReturn($this->createMock(ICompositeExpression::class));
            $qb = $this->createMock(IQueryBuilder::class);
            foreach (['select', 'selectDistinct', 'from', 'innerJoin', 'leftJoin', 'where', 'andWhere', 'orderBy', 'setMaxResults', 'setFirstResult'] as $m) {
                $qb->method($m)->willReturnSelf();
            }
            $qb->method('expr')->willReturn($expr);
            $qb->method('createNamedParameter')->willReturnCallback(function ($value) {
                if (is_array($value)) {
                    $this->listSizes[] = count($value);
                }
                return ':p';
            });
            $qb->method('executeQuery')->willReturn($result);
            return $qb;
        });
        $memberships = $this->createMock(MembershipMapper::class);
        // the last person joined or left between the two queries
        $memberships->method('findByClub')->willReturn(array_map(function (int $id) {
            $membership = new Membership();
            $membership->setMemberId($id);
            $membership->setClubId(3);
            return $membership;
        }, range(1, 1500)));
        $this->mapper = new MemberMapper($db, $memberships);
    }

    /** Nextcloud logs an error for lists of more than 1000, and databases have limits of their own */
    public function testNoListOfMoreThanAThousandIds(): void {
        $members = $this->mapper->findByClub(3);
        $found = $this->mapper->searchInClub('Muster', 3);
        $this->mapper->searchInOtherClubs('Muster', [4], 3, 20, range(1, 1500));

        $this->assertLessThanOrEqual(1000, max($this->listSizes ?: [0]));
        $this->assertCount(1500, $members, 'without the one that has no membership (any more)');
        $this->assertCount(1500, $found);
        $this->assertSame(3, $members[1499]->getMembership()->getClubId());
    }
}
