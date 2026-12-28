<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\ClubGroupMember;
use OCA\Verein\Db\ClubGroupMemberMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\MemberScope;
use OCA\Verein\Service\RBAC\RoleService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Viewing members does not include their bank details and mandate (#101).
 */
class MemberScopeBankTest extends TestCase {
    /**
     * @param string[] $held permissions held for the whole club
     * @param array<string, int[]> $scoped permission => groups, for assignments limited to groups
     */
    private function scope(array $held, array $scoped = []): MemberScope {
        $roles = $this->createMock(RoleService::class);
        $roles->method('userHasPermission')->willReturnCallback(
            fn (string $uid, string $permission) => in_array($permission, $held, true) || isset($scoped[$permission])
        );
        $roles->method('memberGroupScope')->willReturnCallback(
            fn (string $uid, string $permission) => in_array($permission, $held, true) ? null : ($scoped[$permission] ?? [])
        );
        $period = new ClubGroupMember();
        $period->setGroupId(5);
        $period->setMemberId(1);
        $period->setJoinedOn('2020-01-01');
        $period->setLeftOn(null);
        $periods = $this->createMock(ClubGroupMemberMapper::class);
        $periods->method('findByClub')->willReturn([$period]);
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('someone');
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        return new MemberScope($roles, $periods, $session, null, SourceL10n::fromAppLanguage('de'));
    }

    private function json(int $id): array {
        $m = new Member();
        $m->setId($id);
        $m->setIban('DE89370400440532013000');
        $m->setBic('COBADEFFXXX');
        return $m->jsonSerialize();
    }

    public function testViewingAloneHidesBankDetails(): void {
        $data = $this->scope(['verein.member.view'])->withoutBank(1, $this->json(1));
        foreach (MemberScope::BANK_FIELDS as $field) {
            $this->assertContains($data[$field], [null, false], $field);
        }
        $this->assertFalse($data['mandateOnPaper']);
        $this->assertArrayHasKey('name', $data, 'the rest stays');
    }

    public function testManagingTheWholeClubShowsThem(): void {
        $data = $this->scope(['verein.member.view', 'verein.member.manage'])->withoutBank(1, $this->json(1));
        $this->assertSame('DE89370400440532013000', $data['iban']);
        $this->assertSame('COBADEFFXXX', $data['bic']);
    }

    public function testTheBankPermissionShowsThem(): void {
        $data = $this->scope(['verein.member.view', 'verein.member.bank'])->withoutBank(1, $this->json(1));
        $this->assertSame('DE89370400440532013000', $data['iban']);
    }

    public function testADepartmentHeadSeesThemOnlyWithTheBankPermissionAndOnlyForTheirGroups(): void {
        // manages some groups but has no bank permission: nothing
        $noBank = $this->scope(['verein.member.view'], ['verein.member.manage' => [5]]);
        $this->assertNull($noBank->withoutBank(1, $this->json(1))['iban']);

        // bank permission for group 5: member 1 is in it, member 2 is not
        $withBank = $this->scope(['verein.member.view'], ['verein.member.manage' => [5], 'verein.member.bank' => [5]]);
        $this->assertSame('DE89370400440532013000', $withBank->withoutBank(1, $this->json(1))['iban']);
        $this->assertNull($withBank->withoutBank(1, $this->json(2))['iban']);
        $this->assertTrue($withBank->mayReadBank(1, 1));
        $this->assertFalse($withBank->mayReadBank(1, 2));
    }
}
