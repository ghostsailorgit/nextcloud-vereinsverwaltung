<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\Membership;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\AuditLogService;
use OCA\Verein\Service\ClubMailer;
use OCA\Verein\Service\MemberAccountService;
use OCA\Verein\Service\MemberService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use OCP\Security\VerificationToken\IVerificationToken;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class MemberAccountServiceTest extends TestCase {
    private Club $club;
    /** @var array<string, IUser> */
    private array $users = [];
    /** @var IUser[] */
    private array $byEmail = [];
    /** @var string[] accounts in the group */
    private array $inGroup = [];
    /** @var string[] */
    private array $deleted = [];
    /** @var array<int, array> */
    private array $mails = [];
    /** @var array<int, array> */
    private array $audit = [];
    private ?string $linked = null;
    private ?Member $owner = null;
    private bool $mailWorks = true;
    private bool $linkFails = false;
    private bool $canAdd = true;
    private string $lostPasswordLink = '';
    private string $generateUserId = 'no';
    private MemberAccountService $service;

    protected function setUp(): void {
        $this->club = new Club();
        $this->club->setId(1);
        $this->club->setName('Musterverein');
        $this->club->setAccountGroup('members');
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturn($this->club);
        $clubs->method('update')->willReturnArgument(0);

        $members = $this->createMock(MemberService::class);
        $members->method('findByLinkedUser')->willReturnCallback(fn () => $this->owner);
        $members->method('linkAccount')->willReturnCallback(function (int $clubId, int $id, string $uid): Member {
            if ($this->linkFails) {
                throw new \RuntimeException('SQL secret');
            }
            $this->linked = $uid;
            return $this->member();
        });

        $users = $this->createMock(IUserManager::class);
        $users->method('userExists')->willReturnCallback(fn (string $uid) => isset($this->users[$uid]));
        $users->method('get')->willReturnCallback(fn (string $uid) => $this->users[$uid] ?? null);
        $users->method('getByEmail')->willReturnCallback(fn () => $this->byEmail);
        $users->method('createUser')->willReturnCallback(fn (string $uid, string $password) => $this->users[$uid] = $this->user($uid));

        $group = $this->createMock(IGroup::class);
        $group->method('canAddUser')->willReturnCallback(fn () => $this->canAdd);
        $group->method('addUser')->willReturnCallback(function (IUser $user): void {
            $this->inGroup[] = $user->getUID();
        });
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('get')->willReturnCallback(fn (string $gid) => in_array($gid, ['members', 'admin'], true) ? $group : null);

        $mail = $this->createMock(ClubMailer::class);
        $mail->method('isUsable')->willReturnCallback(fn (string $email) => str_contains($email, '@'));
        $mail->method('send')->willReturnCallback(function (...$args): bool {
            $this->mails[] = $args;
            return $this->mailWorks;
        });
        $random = $this->createMock(ISecureRandom::class);
        $random->method('generate')->willReturn('random');
        $token = $this->createMock(IVerificationToken::class);
        $token->method('create')->willReturnCallback(fn (IUser $user, string $subject, string $prefix) => "$subject-$prefix");
        $url = $this->createMock(IURLGenerator::class);
        $url->method('linkToRouteAbsolute')->willReturnCallback(fn (string $route, array $p) => "https://cloud.example.org/$route/{$p['userId']}/{$p['token']}");
        $config = $this->createMock(IConfig::class);
        $config->method('getSystemValueString')->willReturnCallback(fn () => $this->lostPasswordLink);
        $config->method('getAppValue')->willReturnCallback(fn (string $app, string $key, $default = '') => "$app/$key" === 'core/newUser.generateUserID' ? $this->generateUserId : $default);
        $audit = $this->createMock(AuditLogService::class);
        $audit->method('record')->willReturnCallback(function (...$a): void {
            $this->audit[] = $a;
        });

        $this->service = new MemberAccountService($clubs, $members, $users, $groups, $mail, $random, $token, $url, $config,
            $this->createMock(IEventDispatcher::class), $this->createMock(LoggerInterface::class), $audit, SourceL10n::fromAppLanguage('de'));
    }

    private function user(string $uid): IUser {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn($uid);
        $user->method('getDisplayName')->willReturn('Kim M.');
        $user->method('getEMailAddress')->willReturn('kim@example.org');
        $user->method('delete')->willReturnCallback(function () use ($uid): bool {
            $this->deleted[] = $uid;
            return true;
        });
        return $user;
    }

    private function member(string $email = 'kim@example.org', string $first = 'Kim', string $name = 'Mustermann'): Member {
        $member = new Member();
        $member->setId(5);
        $member->setFirstName($first);
        $member->setName($name);
        $member->setEmail($email);
        $membership = new Membership();
        $membership->setClubId(1);
        $membership->setMemberId(5);
        $member->setMembership($membership);
        return $member;
    }

    public function testWithoutAGroupNothingHappens(): void {
        $this->club->setAccountGroup(null);
        $this->assertNull($this->service->provision(1, $this->member(), true));
        $this->assertSame([], $this->users);
    }

    public function testANewMemberGetsAnAccountInTheGroupAndAnEmailToSetThePassword(): void {
        $result = $this->service->provision(1, $this->member(), false);

        $this->assertSame('success', $result['type']);
        $this->assertSame('kim.mustermann', $this->linked);
        $this->assertSame(['kim.mustermann'], $this->inGroup);
        $this->assertSame('kim@example.org', $this->mails[0][1]);
        $text = json_encode($this->mails[0][5], JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('https://cloud.example.org/core.lost.resetform/kim.mustermann/lostpassword-kim@example.org', $text);
        $this->assertStringNotContainsString('random', $text, 'no password in the email');
        $this->assertSame([1, 'member', 5, 'account_created'], array_slice($this->audit[0], 0, 4));
    }

    /** @dataProvider names */
    public function testTheLoginNameIsPlainAsciiAndFree(string $first, string $name, string $expected): void {
        $this->users['taken.name'] = $this->user('taken.name');
        $this->service->provision(1, $this->member(first: $first, name: $name), false);
        $this->assertMatchesRegularExpression("/^$expected$/", $this->linked);
    }

    public static function names(): array {
        return [
            ['Jörg', 'Müller-Groß', 'joerg\.mueller\.gross'],
            ['Zoë', "d'Été", 'zoe\.d\.ete'],
            ['Taken', 'Name', 'taken\.name\.[a-z]+'],
            ['', '***', 'member'],
            ['../..', 'admin/', 'admin'],
        ];
    }

    public function testManyPeopleWithTheSameLongNameStillGetAValidLoginName(): void {
        for ($i = 0; $i < 100; $i++) {
            $this->service->provision(1, $this->member(first: str_repeat('a', 40), name: str_repeat('b', 40)), false);
            $this->assertLessThanOrEqual(64, strlen($this->linked), 'the most Nextcloud accepts');
        }
        $this->assertCount(100, $this->users);
    }

    /** @dataProvider unusable */
    public function testNoAccountWithoutAnUsableEmail(string $email): void {
        $this->assertSame('warning', $this->service->provision(1, $this->member($email), true)['type']);
        $this->assertSame([], $this->users);
    }

    public static function unusable(): array {
        return [[''], ['nonsense']];
    }

    /** Nextcloud's own setting, stored as yes/no or as a boolean */
    public function testRandomLoginNamesIfNextcloudIsSetUpThatWay(): void {
        foreach (['yes' => 'random', '1' => 'random\.[a-z]+', 'no' => 'kim\.mustermann', '0' => 'kim\.mustermann\.[a-z]+'] as $setting => $expected) {
            $this->generateUserId = (string)$setting;
            $this->service->provision(1, $this->member(), false);
            $this->assertMatchesRegularExpression("/^$expected$/", $this->linked);
        }
    }

    public function testAnExistingAccountIsLinkedOnlyByWhoeverManagesRoles(): void {
        $this->byEmail = [$this->user('kim')];

        $this->assertSame('warning', $this->service->provision(1, $this->member(), false)['type']);
        $this->assertNull($this->linked);
        $this->assertSame([], $this->inGroup);

        $result = $this->service->provision(1, $this->member(), true);
        $this->assertSame('success', $result['type']);
        $this->assertStringContainsString('kim', $result['message'], 'names the account, so a wrong one is noticed');
        $this->assertSame(['kim'], $this->inGroup);
        $this->assertSame([], $this->mails);
        $this->assertSame([], $this->users, 'nothing created');
    }

    public function testAnAccountOfSomeoneElseOrAnAmbiguousOneIsLeftAlone(): void {
        $this->byEmail = [$this->user('kim')];
        $this->owner = $this->member(first: 'Geheim');
        $this->owner->setId(9);
        $result = $this->service->provision(1, $this->member(), true);
        $this->assertSame('warning', $result['type']);
        $this->assertStringNotContainsString('Geheim', $result['message'], 'the other person may belong to another club');

        $this->owner = null;
        $this->byEmail = [$this->user('kim'), $this->user('kim2')];
        $this->assertSame('warning', $this->service->provision(1, $this->member(), true)['type']);
        $this->assertSame([null, [], []], [$this->linked, $this->inGroup, $this->users]);
    }

    public function testAnAccountChosenInTheFormJoinsTheGroup(): void {
        $this->users['chosen'] = $this->user('chosen');
        $member = $this->member('');
        $member->setUserId('chosen');
        $this->assertSame('success', $this->service->provision(1, $member, true)['type']);
        $this->assertSame(['chosen'], $this->inGroup);
    }

    public function testFormerAndDeceasedMembersGetNone(): void {
        $deceased = $this->member();
        $deceased->setDeceased(true);
        $former = $this->member();
        $former->getMembership()->setLeaveUnknown(true);
        $this->assertNull($this->service->provision(1, $deceased, true));
        $this->assertNull($this->service->provision(1, $former, true));
        $this->assertSame([], $this->users);
    }

    public function testAnAccountThatCannotBeLinkedIsRemovedAgainAndNothingInternalLeaks(): void {
        $this->linkFails = true;
        $result = $this->service->provision(1, $this->member(), true);
        $this->assertSame('warning', $result['type']);
        $this->assertStringNotContainsString('SQL', $result['message']);
        $this->assertSame(['kim.mustermann'], $this->deleted);
        $this->assertSame([], $this->mails);
    }

    public function testAFailedEmailKeepsTheAccountAndSaysSo(): void {
        $this->mailWorks = false;
        $result = $this->service->provision(1, $this->member(), true);
        $this->assertSame('warning', $result['type']);
        $this->assertStringContainsString('kim.mustermann', $result['message']);
        $this->assertSame([], $this->deleted);
    }

    public function testWithoutPasswordResetNoAccountNobodyCouldUse(): void {
        $this->lostPasswordLink = 'disabled';
        $this->assertSame('warning', $this->service->provision(1, $this->member(), true)['type']);
        $this->assertSame([], $this->users);
    }

    /** A restored backup or an old value must not make new members administrators. */
    public function testTheAdminOrAMissingGroupIsNeverUsed(): void {
        foreach (['admin', 'gone'] as $group) {
            $this->club->setAccountGroup($group);
            $this->assertSame('warning', $this->service->provision(1, $this->member(), true)['type'], $group);
        }
        $this->assertSame([[], []], [$this->users, $this->inGroup]);
    }

    public function testChoosingTheGroup(): void {
        $this->assertNull($this->service->setGroup(1, ' ')->getAccountGroup());
        $this->assertSame('members', $this->service->setGroup(1, ' members ')->getAccountGroup());
        $this->assertSame(['accountGroup' => ['old' => null, 'new' => 'members']], $this->audit[1][4]);
    }

    /** @dataProvider badGroups */
    public function testAGroupThatCannotBeUsedIsRefused(string $group, bool $canAdd): void {
        $this->canAdd = $canAdd;
        $this->expectException(ValidationException::class);
        $this->service->setGroup(1, $group);
    }

    public static function badGroups(): array {
        return ['admin' => ['admin', true], 'unknown' => ['gone', true], 'read-only' => ['members', false]];
    }
}
