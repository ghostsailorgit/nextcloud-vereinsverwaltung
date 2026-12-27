<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Controller\MemberController;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\Membership;
use OCA\Verein\Service\MemberService;
use OCA\Verein\Service\RBAC\RoleService;
use OCA\Verein\Service\SelfServiceService;
use OCA\Verein\Service\ValidationService;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The membership role and the linked Nextcloud account decide which rights a
 * member gets automatically. Whoever may only edit member data (not manage
 * roles) must therefore not be able to change either - otherwise they could
 * make themselves a board member.
 */
class MemberControllerRoleGuardTest extends TestCase {
    private MemberService&MockObject $memberService;
    private RoleService&MockObject $roleService;
    private IRequest&MockObject $request;
    private MemberController $controller;

    /** @var array<string, mixed> */
    private array $params = [];

    protected function setUp(): void {
        $this->memberService = $this->createMock(MemberService::class);
        $this->memberService->method('atomically')->willReturnCallback(fn (callable $work) => $work());
        $this->roleService = $this->createMock(RoleService::class);
        $this->request = $this->createMock(IRequest::class);
        $this->request->method('getParam')->willReturnCallback(
            fn (string $key, $default = null) => $this->params[$key] ?? $default
        );

        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('secretary');
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($user);

        $this->controller = new MemberController(
            'verein',
            $this->request,
            $this->memberService,
            new ValidationService(l10n: SourceL10n::fromAppLanguage('de')),
            $this->roleService,
            $this->createMock(ClubMapper::class),
            $session,
            $this->createMock(IUserManager::class),
            $this->createMock(SelfServiceService::class),
            l10n: SourceL10n::fromAppLanguage('de')
        );

        $this->params = ['clubId' => '3', 'name' => 'Muster', 'email' => '', 'role' => 'admin', 'userId' => 'evil-account'];
    }

    private function roleManagement(bool $allowed): void {
        $this->roleService->method('userHasPermission')
            ->with('secretary', 'verein.role.manage', 3)
            ->willReturn($allowed);
    }

    private function existing(string $role): Member {
        $member = new Member();
        $member->setId(9);
        $member->setName('Muster');
        $ms = new Membership();
        $ms->setMemberId(9);
        $ms->setClubId(3);
        $ms->setRole($role);
        $member->setMembership($ms);
        return $member;
    }

    public function testCreateWithoutRoleManagementForcesPlainMemberAndNoLink(): void {
        $this->roleManagement(false);
        $seen = null;
        $this->memberService->method('create')->willReturnCallback(function (int $club, array $data) use (&$seen) {
            $seen = $data;
            return $this->existing('member');
        });

        $this->controller->create();

        $this->assertSame('member', $seen['role']);
        $this->assertNull($seen['userId']);
    }

    public function testUpdateWithoutRoleManagementKeepsTheCurrentRoleAndLink(): void {
        $this->roleManagement(false);
        $this->memberService->method('find')->with(3, 9)->willReturn($this->existing('treasurer'));
        $seen = null;
        $this->memberService->method('update')->willReturnCallback(function (int $club, int $id, array $data) use (&$seen) {
            $seen = $data;
            return $this->existing('treasurer');
        });

        $this->controller->update(9);

        $this->assertSame('treasurer', $seen['role'], 'the request tried to set admin');
        $this->assertNull($seen['userId'], 'null = leave the link untouched');
    }

    public function testRemovingAMemberWithAnAccountNeedsRoleManagement(): void {
        $this->roleManagement(false);
        $linked = $this->existing('admin');
        $linked->setUserId('chair');
        $this->memberService->method('find')->with(3, 9)->willReturn($linked);
        $this->memberService->expects($this->never())->method('remove');

        $response = $this->controller->destroy(9);

        $this->assertSame(403, $response->getStatus());
    }

    public function testRemovingAMemberWithoutAnAccountNeedsNoRoleManagement(): void {
        $this->roleManagement(false);
        $this->memberService->method('find')->with(3, 9)->willReturn($this->existing('member'));
        $this->memberService->expects($this->once())->method('remove')->with(3, 9);

        $this->assertSame(200, $this->controller->destroy(9)->getStatus());
    }

    public function testRemovePassesTheConfirmationToCancelOpenFees(): void {
        $this->roleManagement(false);
        $this->memberService->method('find')->willReturn($this->existing('member'));
        $this->params['cancelFees'] = '1';
        $this->memberService->expects($this->once())->method('remove')->with(3, 9, true);

        $this->controller->destroy(9);
    }

    public function testShowTellsHowManyFeesAreOpen(): void {
        $this->roleManagement(false);
        $this->memberService->method('find')->willReturn($this->existing('member'));
        $this->memberService->method('openFeeCount')->with(3, 9)->willReturn(2);

        $this->assertSame(2, $this->controller->show(9)->getData()['data']['openFees']);
    }

    public function testRoleManagersMayRemoveAMemberWithAnAccount(): void {
        $this->roleManagement(true);
        $linked = $this->existing('admin');
        $linked->setUserId('chair');
        $this->memberService->method('find')->with(3, 9)->willReturn($linked);
        $this->memberService->expects($this->once())->method('remove')->with(3, 9);

        $this->assertSame(200, $this->controller->destroy(9)->getStatus());
    }

    public function testRoleManagersMayChangeRoleAndLink(): void {
        $this->roleManagement(true);
        $seen = null;
        $this->memberService->method('update')->willReturnCallback(function (int $club, int $id, array $data) use (&$seen) {
            $seen = $data;
            return $this->existing('admin');
        });

        $this->controller->update(9);

        $this->assertSame('admin', $seen['role']);
        $this->assertSame('evil-account', $seen['userId']);
    }
}
