<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubAccountMapper;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\FeeRateMapper;
use OCA\Verein\Db\MembershipMapper;
use OCA\Verein\Db\RoleMapper;
use OCA\Verein\Db\UserRoleMapper;
use OCA\Verein\Service\AuditLogService;
use OCA\Verein\Service\ClubService;
use OCA\Verein\Service\MollieKeyService;
use OCA\Verein\Service\RBAC\RoleService;
use OCA\Verein\Service\ValidationService;
use PHPUnit\Framework\TestCase;

/**
 * Saving the "automatic rights" form unchanged must not fill the change log.
 */
class ClubServiceRoleMappingTest extends TestCase {
    private function service(Club $club, AuditLogService $audit): ClubService {
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturn($club);
        $clubs->method('update')->willReturnArgument(0);
        return new ClubService($clubs, $this->createMock(ClubAccountMapper::class), $this->createMock(MembershipMapper::class),
            $this->createMock(UserRoleMapper::class), $this->createMock(RoleService::class), new ValidationService(),
            $this->createMock(RoleMapper::class), $this->createMock(FeeRateMapper::class), $audit);
    }

    private function club(?string $mapping): Club {
        $club = new Club();
        $club->setId(1);
        $club->setName('Musterverein');
        $club->setRoleMapping($mapping);
        return $club;
    }

    public function testDeletingAClubAlsoRemovesTheFeesOfFormerMembers(): void {
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturn($this->club(null));
        $memberships = $this->createMock(MembershipMapper::class);
        $memberships->method('countByClub')->willReturn(0);
        $fees = $this->createMock(FeeMapper::class);
        $fees->expects($this->once())->method('deleteByClub')->with(1);
        $service = new ClubService($clubs, $this->createMock(ClubAccountMapper::class), $memberships,
            $this->createMock(UserRoleMapper::class), $this->createMock(RoleService::class), new ValidationService(),
            $this->createMock(RoleMapper::class), $this->createMock(FeeRateMapper::class), fees: $fees);

        $service->delete(1);
    }

    public function testDeletingAClubForgetsItsMollieKey(): void {
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturn($this->club(null));
        $keys = $this->createMock(MollieKeyService::class);
        $keys->expects($this->once())->method('forget')->with(1);
        $service = new ClubService($clubs, $this->createMock(ClubAccountMapper::class), $this->createMock(MembershipMapper::class),
            $this->createMock(UserRoleMapper::class), $this->createMock(RoleService::class), new ValidationService(),
            $this->createMock(RoleMapper::class), $this->createMock(FeeRateMapper::class), mollieKeys: $keys);

        $service->delete(1);
    }

    public function testAClubWithActivePaymentLinksCannotBeDeleted(): void {
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturn($this->club(null));
        $clubs->expects($this->never())->method('delete');
        $links = $this->createMock(\OCA\Verein\Db\PaymentLinkMapper::class);
        $links->method('activeFeeIds')->willReturn([5 => true]);
        $service = new ClubService($clubs, $this->createMock(ClubAccountMapper::class), $this->createMock(MembershipMapper::class),
            $this->createMock(UserRoleMapper::class), $this->createMock(RoleService::class), new ValidationService(),
            $this->createMock(RoleMapper::class), $this->createMock(FeeRateMapper::class), paymentLinks: $links);

        $this->expectException(\OCA\Verein\Exception\ValidationException::class);
        $service->delete(1);
    }

    public function testAFailureWhileDeletingAClubRollsEverythingBack(): void {
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturn($this->club(null));
        $clubs->method('delete')->willThrowException(new \RuntimeException('database gone'));
        $db = $this->createMock(\OCP\IDBConnection::class);
        $db->expects($this->once())->method('beginTransaction');
        $db->expects($this->once())->method('rollBack');
        $db->expects($this->never())->method('commit');
        $service = new ClubService($clubs, $this->createMock(ClubAccountMapper::class), $this->createMock(MembershipMapper::class),
            $this->createMock(UserRoleMapper::class), $this->createMock(RoleService::class), new ValidationService(),
            $this->createMock(RoleMapper::class), $this->createMock(FeeRateMapper::class), db: $db);

        $this->expectExceptionMessage('database gone');
        $service->delete(1);
    }

    public function testAnUnchangedMappingIsNotLogged(): void {
        $audit = $this->createMock(AuditLogService::class);
        $audit->expects($this->never())->method('record');
        $this->service($this->club('{"admin":2}'), $audit)->setRoleMapping(1, ['admin' => '2', 'member' => '', 'treasurer' => '']);
    }

    public function testAChangedMappingIsLoggedWithOldAndNew(): void {
        $audit = $this->createMock(AuditLogService::class);
        $audit->expects($this->once())->method('record')->with(1, 'club', 1, 'update', $this->callback(
            fn (array $c) => (array)$c['roleMapping']['old'] == ['admin' => 2] && (array)$c['roleMapping']['new'] == ['admin' => 2, 'member' => 2]
        ));
        $this->service($this->club('{"admin":2}'), $audit)->setRoleMapping(1, ['admin' => '2', 'member' => '2']);
    }
}
