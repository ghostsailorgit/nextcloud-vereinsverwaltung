<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\FeeRateMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\Membership;
use OCA\Verein\Db\MembershipMapper;
use OCA\Verein\Exception\ConflictException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\MemberService;
use OCP\IDBConnection;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * #68: set only the leave date of a membership, and refuse an update when the member changed since the client read it.
 */
class MemberLeaveDateTest extends TestCase {
    private MemberMapper&MockObject $members;
    private MembershipMapper&MockObject $memberships;
    private IDBConnection&MockObject $db;
    private MemberService $service;
    private Member $stored;
    /** @var string[] */
    private array $calls = [];

    protected function setUp(): void {
        $this->members = $this->createMock(MemberMapper::class);
        $this->memberships = $this->createMock(MembershipMapper::class);
        $this->db = $this->createMock(IDBConnection::class);
        foreach (['beginTransaction', 'commit', 'rollBack'] as $method) {
            $this->db->method($method)->willReturnCallback(function () use ($method) {
                $this->calls[] = $method;
                return true;
            });
        }
        $this->memberships->method('lockForUpdate')->willReturnCallback(function () {
            $this->calls[] = 'lock';
        });

        $this->stored = new Member();
        $this->stored->setId(9);
        $this->stored->setName('Mustermann');
        $this->stored->setCity('Musterstadt');
        $this->stored->setIban('DE89370400440532013000');
        $ms = new Membership();
        $ms->setId(90);
        $ms->setMemberId(9);
        $ms->setClubId(1);
        $ms->setRole('member');
        $ms->setJoinDate('2020-01-01');
        $ms->setMandateReference('M-1');
        $ms->resetUpdatedFields();
        $this->stored->setMembership($ms);
        $this->members->method('findInClub')->willReturnCallback(fn () => $this->stored);

        $this->service = new MemberService(
            $this->members, $this->memberships, $this->createMock(FeeMapper::class), $this->createMock(ClubMapper::class),
            $this->createMock(IUserManager::class), $this->createMock(FeeRateMapper::class),
            l10n: SourceL10n::fromAppLanguage('de'), db: $this->db
        );
    }

    public function testOnlyTheLeaveDateChanges(): void {
        $saved = null;
        $this->memberships->expects($this->once())->method('update')->willReturnCallback(function (Membership $ms) use (&$saved) {
            $saved = $ms;
            return $ms;
        });
        $this->members->expects($this->never())->method('update');
        $this->members->expects($this->never())->method('delete');

        $member = $this->service->setLeaveDate(1, 9, '2027-12-31', false);

        $this->assertSame('2027-12-31', $saved->getLeaveDate());
        $this->assertFalse((bool)$saved->getLeaveUnknown());
        $this->assertSame(['leaveDate'], array_keys(array_intersect_key($saved->getUpdatedFields(), array_flip(['leaveDate', 'role', 'mandateReference', 'joinDate', 'deactivated']))));
        $this->assertSame('Musterstadt', $member->getCity());
        $this->assertSame('M-1', $member->getMembership()->getMandateReference());
        $this->assertSame(['beginTransaction', 'lock', 'commit'], $this->calls);
    }

    public function testADateClearsDateUnknownAndTheSameDateAgainChangesNothing(): void {
        $this->stored->getMembership()->setLeaveUnknown(true);
        $this->memberships->expects($this->once())->method('update')->willReturnArgument(0);
        $this->service->setLeaveDate(1, 9, '2027-12-31', true);
        $this->assertFalse((bool)$this->stored->getMembership()->getLeaveUnknown());

        // the same date again: no write, no log entry
        $this->service->setLeaveDate(1, 9, '2027-12-31', false);
    }

    public function testNoDateWithUnknownMarksLeftAtAnUnknownDate(): void {
        $this->stored->getMembership()->setLeaveDate('2027-12-31');
        $this->memberships->method('update')->willReturnArgument(0);
        $this->service->setLeaveDate(1, 9, null, true);
        $this->assertNull($this->stored->getMembership()->getLeaveDate());
        $this->assertTrue((bool)$this->stored->getMembership()->getLeaveUnknown());
    }

    /** @return array<string, array{string}> */
    public static function badDates(): array {
        return ['German form' => ['31.12.2027'], 'no such day' => ['2027-02-30'], 'text' => ['morgen']];
    }

    /** @dataProvider badDates */
    public function testABadDateIsRefusedBeforeAnythingIsTouched(string $date): void {
        $this->memberships->expects($this->never())->method('update');
        try {
            $this->service->setLeaveDate(1, 9, $date, false);
            $this->fail('accepted ' . $date);
        } catch (ValidationException $e) {
            $this->assertSame(400, $e->getStatusCode());
        }
        $this->assertSame([], $this->calls);
    }

    public function testTheLeaveDateCannotBeBeforeTheJoinDate(): void {
        $this->memberships->expects($this->never())->method('update');
        $this->expectException(ValidationException::class);
        $this->service->setLeaveDate(1, 9, '2019-12-31', false);
    }

    public function testAnOutdatedRevisionIsRefusedAndRolledBack(): void {
        $read = $this->stored->revision();
        // someone else moves the member to another town in between
        $this->stored->setCity('Anderswo');
        $this->memberships->expects($this->never())->method('update');

        try {
            $this->service->setLeaveDate(1, 9, '2027-12-31', false, $read);
            $this->fail('no conflict');
        } catch (ConflictException $e) {
            $this->assertSame(412, $e->getStatusCode());
        }
        $this->assertSame(['beginTransaction', 'lock', 'rollBack'], $this->calls);
    }

    public function testTheCurrentRevisionIsAccepted(): void {
        $this->memberships->expects($this->once())->method('update')->willReturnArgument(0);
        $this->service->setLeaveDate(1, 9, '2027-12-31', false, $this->stored->revision());
    }

    public function testTheFullUpdateChecksTheRevisionToo(): void {
        $this->members->expects($this->never())->method('update');
        $this->expectException(ConflictException::class);
        $this->service->update(1, 9, ['name' => 'Mustermann', 'email' => ''], 'not-the-revision');
    }

    public function testTheRevisionFollowsStoredDataOnly(): void {
        $before = $this->stored->revision();
        $this->assertSame($before, (clone $this->stored)->revision());
        $this->stored->getMembership()->setMemberNumber('12');
        $this->assertNotSame($before, $this->stored->revision(), 'a membership field counts');
        $after = $this->stored->revision();
        $this->stored->setIban('DE02120300000000202051');
        $this->assertNotSame($after, $this->stored->revision(), 'a person field counts');
    }
}
