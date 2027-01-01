<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubGroup;
use OCA\Verein\Db\ClubGroupMapper;
use OCA\Verein\Db\ClubGroupMember;
use OCA\Verein\Db\ClubGroupMemberMapper;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\Membership;
use OCA\Verein\Db\NextcloudAccessMapper;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\Service\AuditLogService;
use OCA\Verein\Service\NextcloudGroupService;
use OCP\Group\ISubAdmin;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class NextcloudGroupServiceTest extends TestCase {
    /** @var array<string, string[]> Nextcloud group => accounts in it */
    private array $nc = ['admin' => ['root'], 'youth' => ['helper'], 'board' => []];
    /** @var string[] groups whose backend cannot change members (e.g. LDAP) */
    private array $readOnly = [];
    /** @var string[] accounts that exist */
    private array $accounts = ['kim', 'lea', 'helper', 'root'];
    /** @var string[] */
    private array $failing = [];
    /** @var array<string, array{string, string}> what the app remembers */
    private array $ledger = [];
    /** @var array<int, ClubGroup> */
    private array $groups = [];
    /** @var ClubGroupMember[] */
    private array $stays = [];
    /** @var array<int, Member> */
    private array $members = [];
    /** @var array<int, array> */
    private array $audit = [];
    private NextcloudGroupService $service;

    protected function setUp(): void {
        $groups = $this->createMock(ClubGroupMapper::class);
        $groups->method('find')->willReturnCallback(fn (int $id) => $this->groups[$id] ?? throw new \OCP\AppFramework\Db\DoesNotExistException('none'));
        $groups->method('findConnected')->willReturnCallback(fn () => array_values(array_filter($this->groups, fn ($g) => $g->getNcGroup() !== null)));
        $groups->method('update')->willReturnArgument(0);
        $stays = $this->createMock(ClubGroupMemberMapper::class);
        $stays->method('findByClub')->willReturnCallback(fn (int $c) => array_values(array_filter($this->stays, fn ($s) => $s->getClubId() === $c)));
        $members = $this->createMock(MemberMapper::class);
        $members->method('findByClub')->willReturnCallback(fn () => array_values($this->members));
        $club = new Club();
        $club->setId(1);
        $club->setName('Musterverein');
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturn($club);

        $access = $this->createMock(NextcloudAccessMapper::class);
        $access->method('findAll')->willReturnCallback(fn () => array_values($this->ledger));
        $access->method('add')->willReturnCallback(function (string $g, string $u): void {
            $this->ledger["$g/$u"] = [$g, $u];
        });
        $access->method('remove')->willReturnCallback(function (string $g, string $u): void {
            unset($this->ledger["$g/$u"]);
        });
        $access->method('forgetGroup')->willReturnCallback(function (string $g): void {
            $this->ledger = array_filter($this->ledger, fn ($row) => $row[0] !== $g);
        });

        $manager = $this->createMock(IGroupManager::class);
        $manager->method('get')->willReturnCallback(fn (string $gid) => isset($this->nc[$gid]) ? $this->ncGroup($gid) : null);
        $manager->method('groupExists')->willReturnCallback(fn (string $gid) => isset($this->nc[$gid]));
        $manager->method('search')->willReturnCallback(fn () => array_map(fn ($g) => $this->ncGroup($g), array_keys($this->nc)));
        $manager->method('createGroup')->willReturnCallback(function (string $gid): IGroup {
            $this->nc[$gid] ??= [];
            return $this->ncGroup($gid);
        });
        $users = $this->createMock(IUserManager::class);
        $users->method('get')->willReturnCallback(function (string $uid): ?IUser {
            if (!in_array($uid, $this->accounts, true)) {
                return null;
            }
            $user = $this->createMock(IUser::class);
            $user->method('getUID')->willReturn($uid);
            return $user;
        });
        // "manager" is group admin of "youth" only
        $subAdmin = $this->createMock(ISubAdmin::class);
        $subAdmin->method('isSubAdminOfGroup')->willReturnCallback(fn (IUser $u, IGroup $g) => $u->getUID() === 'manager' && $g->getGID() === 'youth');
        $subAdmin->method('getSubAdminsGroups')->willReturnCallback(fn (IUser $u) => $u->getUID() === 'manager' ? [$this->ncGroup('youth')] : []);
        $audit = $this->createMock(AuditLogService::class);
        $audit->method('record')->willReturnCallback(function (...$a): void {
            $this->audit[] = $a;
        });

        $this->accounts[] = 'manager';
        $this->service = new NextcloudGroupService($groups, $stays, $members, $clubs, $access, $manager, $users, $subAdmin, $this->createMock(LoggerInterface::class), $audit);
        $this->group(7, 'Jugend', 'youth');
        $this->member(1, 'kim');
        $this->stay(7, 1);
    }

    private function ncGroup(string $gid): IGroup {
        $group = $this->createMock(IGroup::class);
        $group->method('getGID')->willReturn($gid);
        $group->method('getDisplayName')->willReturn($gid);
        $group->method('canAddUser')->willReturn(!in_array($gid, $this->readOnly, true));
        $group->method('canRemoveUser')->willReturn(!in_array($gid, $this->readOnly, true));
        $group->method('getUsers')->willReturnCallback(fn () => array_map(function (string $uid): IUser {
            $user = $this->createMock(IUser::class);
            $user->method('getUID')->willReturn($uid);
            return $user;
        }, $this->nc[$gid]));
        $group->method('addUser')->willReturnCallback(function (IUser $u) use ($gid): void {
            if (in_array($u->getUID(), $this->failing, true)) {
                throw new \RuntimeException('another app failed');
            }
            $this->nc[$gid][] = $u->getUID();
        });
        $group->method('removeUser')->willReturnCallback(function (IUser $u) use ($gid): void {
            $this->nc[$gid] = array_values(array_diff($this->nc[$gid], [$u->getUID()]));
        });
        return $group;
    }

    private function group(int $id, string $name, ?string $nc): ClubGroup {
        $group = new ClubGroup();
        $group->setId($id);
        $group->setClubId(1);
        $group->setName($name);
        $group->setNcGroup($nc);
        return $this->groups[$id] = $group;
    }

    private function member(int $id, ?string $uid): Member {
        $member = new Member();
        $member->setId($id);
        $member->setUserId($uid);
        $membership = new Membership();
        $membership->setClubId(1);
        $membership->setMemberId($id);
        $member->setMembership($membership);
        return $this->members[$id] = $member;
    }

    private function stay(int $group, int $member, string $from = '2020-01-01', ?string $to = null): ClubGroupMember {
        $stay = new ClubGroupMember();
        $stay->setClubId(1);
        $stay->setGroupId($group);
        $stay->setMemberId($member);
        $stay->setJoinedOn($from);
        $stay->setLeftOn($to);
        return $this->stays[] = $stay;
    }

    public function testMembersWithAnAccountJoinAndThoseAddedByHandStay(): void {
        $this->member(2, null);
        $this->stay(7, 2);
        $this->service->sync();
        $this->assertSame(['helper', 'kim'], $this->nc['youth']);

        $this->stays = [];
        $this->service->sync();
        $this->assertSame(['helper'], $this->nc['youth'], 'only whom the app added');
        $this->assertSame([], $this->ledger);
    }

    public function testSomeoneAlreadyInTheGroupIsNeverRemoved(): void {
        $this->nc['youth'] = ['kim'];
        $this->service->sync();
        $this->stays = [];
        $this->service->sync();
        $this->assertSame(['kim'], $this->nc['youth']);
    }

    /** @dataProvider endings */
    public function testAccessEnds(callable $end): void {
        $this->service->sync();
        $this->assertContains('kim', $this->nc['youth']);
        $end($this->members[1], $this->stays[0], $this->groups[7]);
        $this->service->sync();
        $this->assertSame(['helper'], $this->nc['youth']);
    }

    public static function endings(): array {
        return [
            'left the group' => [fn (Member $m, ClubGroupMember $s) => $s->setLeftOn('2021-01-01')],
            'not joined yet' => [fn (Member $m, ClubGroupMember $s) => $s->setJoinedOn('2999-01-01')],
            'left the club' => [fn (Member $m) => $m->getMembership()->setLeaveDate('2021-01-01')],
            'deceased' => [fn (Member $m) => $m->setDeceased(true)],
            'deactivated' => [fn (Member $m) => $m->getMembership()->setDeactivated(true)],
            'account unlinked' => [fn (Member $m) => $m->setUserId(null)],
            'disconnected' => [fn (Member $m, ClubGroupMember $s, ClubGroup $g) => $g->setNcGroup(null)],
        ];
    }

    public function testTwoGroupsCanShareANextcloudGroup(): void {
        $this->group(8, 'Trainer', 'youth');
        $this->stay(8, 1);
        $this->service->sync();
        $this->stays[0]->setLeftOn('2021-01-01');
        $this->service->sync();
        $this->assertContains('kim', $this->nc['youth'], 'still in the other group');
    }

    public function testOneFailureDoesNotStopTheOthersAndIsRetried(): void {
        $this->member(2, 'lea');
        $this->stay(7, 2);
        $this->failing = ['kim'];
        $this->service->sync();
        $this->assertSame(['helper', 'lea'], $this->nc['youth']);
        $this->failing = [];
        $this->service->sync();
        $this->assertContains('kim', $this->nc['youth']);
    }

    public function testADeletedAccountIsForgotten(): void {
        $this->service->sync();
        $this->accounts = ['helper'];
        $this->members[1]->setUserId(null);
        $this->service->sync();
        $this->assertSame([], $this->ledger, 'a later account of the same name is somebody else');
    }

    public function testTheAdminGroupIsNeverTouched(): void {
        $this->groups[7]->setNcGroup('admin');
        $this->service->sync();
        $this->assertSame(['root'], $this->nc['admin']);
        $this->expectException(ValidationException::class);
        $this->service->connect(1, 7, 'admin', 'root', true);
    }

    public function testAClubManagerOnlyConnectsGroupsTheyAdministrate(): void {
        $this->groups[7]->setNcGroup(null);
        $this->assertSame('youth', $this->service->connect(1, 7, 'youth', 'manager', false)->getNcGroup());
        $this->assertSame('ncGroup', array_key_first($this->audit[0][4]));
        $this->assertSame(['youth'], array_column($this->service->options('', 'manager', false), 'id'));
        $this->assertSame(['youth', 'board'], array_column($this->service->options('', 'root', true), 'id'), 'every group but admin');
        $this->expectException(ValidationException::class);
        $this->service->connect(1, 7, 'board', 'manager', false);
    }

    public function testAGroupWhoseMembersCannotBeChangedIsRefused(): void {
        $this->readOnly = ['board'];
        $this->expectException(ValidationException::class);
        $this->service->connect(1, 7, 'board', 'root', true);
    }

    public function testANewGroupNeverTakesOverAnExistingOne(): void {
        $this->nc['Musterverein – Jugend'] = ['stranger'];
        $this->assertSame('Musterverein – Jugend 2', $this->service->connectNew(1, 7)->getNcGroup());
        $this->group(8, str_repeat('ä', 100), null);
        $this->assertLessThanOrEqual(64, strlen($this->service->connectNew(1, 8)->getNcGroup()));
    }

    public function testAGroupOfAnotherClubIsNotFound(): void {
        $this->expectException(NotFoundException::class);
        $this->service->connect(2, 7, 'youth', 'root', true);
    }

    public function testADeletedNextcloudGroupIsDisconnected(): void {
        $this->service->sync();
        unset($this->nc['youth']);
        $this->service->groupDeleted('youth');
        $this->assertNull($this->groups[7]->getNcGroup());
        $this->assertSame([], $this->ledger);
    }
}
