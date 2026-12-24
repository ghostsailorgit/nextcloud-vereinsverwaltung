<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\Fee;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\Membership;
use OCA\Verein\Service\Clock;
use OCA\Verein\Service\StatisticsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * The dashboard's member curve counts members by the day they joined the club (and stops at the day they left),
 * not by the day the record was created in the app: that made the curve jump from 0 to everyone in the month a
 * club entered or imported its members.
 */
class StatisticsServiceTest extends TestCase {
    /** 2026-09-15 12:00 in Europe/Berlin */
    private const NOW = 1789466400;

    private function member(int $id, ?string $joined, ?string $left = null, string $created = '2026-09-01 10:00:00', bool $deceased = false): Member {
        $m = new Member();
        $m->setId($id);
        $m->setName('Muster' . $id);
        $m->setCreatedAt($created);
        $m->setDeceased($deceased);
        $ms = new Membership();
        $ms->setMemberId($id);
        $ms->setClubId(1);
        $ms->setJoinDate($joined);
        $ms->setLeaveDate($left);
        $m->setMembership($ms);
        return $m;
    }

    public function testCurveAndCountsFollowJoinAndLeaveDates(): void {
        $members = [
            $this->member(1, '2004-10-01', null, '2026-09-10 08:00:00'), // entered this month, member for decades
            $this->member(2, '2026-06-10'),
            $this->member(3, '2010-01-01', '2026-05-31'),                 // left on the last day of May
            $this->member(4, null, null, '2026-08-20 10:00:00'),          // no join date: the record's date
            $this->member(5, '2000-01-01', null, '2026-09-01 10:00:00', true), // deceased, date unknown
            $this->member(6, '2026-09-30'),                               // joins on the last day of the month
        ];
        $mapper = $this->createMock(MemberMapper::class);
        $mapper->method('findByClub')->willReturn($members);
        $time = $this->createMock(ITimeFactory::class);
        $time->method('getTime')->willReturn(self::NOW);
        $tz = $this->createMock(IDateTimeZone::class);
        $tz->method('getTimeZone')->willReturn(new \DateTimeZone('Europe/Berlin'));

        $stats = (new StatisticsService($mapper, $this->createMock(FeeMapper::class), new Clock($time, $tz)))->getMemberStatistics(1);

        $this->assertSame(['Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep'], $stats['growthByMonth']['labels']);
        $this->assertSame([2, 2, 2, 2, 3, 4], $stats['growthByMonth']['data']);
        $this->assertSame(6, $stats['total']);
        $this->assertSame(4, $stats['active'], 'the dashboard shows the members that are not former, like the member list');
        $this->assertSame(1, $stats['newThisMonth'], 'joined this month - not: entered into the app this month');
    }

    public function testUpcomingDaysStartAtTheLocalToday(): void {
        $member = $this->member(1, '2004-09-15');
        $member->setBirthDate('1990-09-15');
        $mapper = $this->createMock(MemberMapper::class);
        $mapper->method('findByClub')->willReturn([$member]);
        $time = $this->createMock(ITimeFactory::class);
        $time->method('getTime')->willReturn(self::NOW - 12 * 3600 + 60); // 00:01 in Berlin, still the 14th in UTC
        $tz = $this->createMock(IDateTimeZone::class);
        $tz->method('getTimeZone')->willReturn(new \DateTimeZone('Europe/Berlin'));

        $stats = (new StatisticsService($mapper, $this->createMock(FeeMapper::class), new Clock($time, $tz)))->getMemberStatistics(1);

        $this->assertSame(['2026-09-15', 36], [$stats['upcomingBirthdays'][0]['nextDate'], $stats['upcomingBirthdays'][0]['turningAge']]);
        $this->assertSame(['2026-09-15', 22], [$stats['upcomingAnniversaries'][0]['nextDate'], $stats['upcomingAnniversaries'][0]['years']]);
    }

    private function fee(string $status, string $amount, string $due): Fee {
        $f = new Fee();
        $f->setStatus($status);
        $f->setAmount($amount);
        $f->setDueDate($due);
        return $f;
    }

    /** #79: fees are created as "open"; the dashboard counted only "pending" and showed 0 open fees. */
    public function testOpenFeesAreCountedAndCancelledOnesIgnored(): void {
        $fees = $this->createMock(FeeMapper::class);
        $fees->method('findByClub')->willReturn([
            $this->fee('open', '30.00', '2027-03-31'),     // open, not due yet
            $this->fee('open', '30.00', '2026-09-15'),     // due today: not overdue yet, not due
            $this->fee('open', '30.00', '2026-09-14'),     // due since yesterday
            $this->fee('pending', '10.00', '2026-01-01'),  // name used by older versions
            $this->fee('overdue', '30.00', '2025-03-31'),
            $this->fee('paid', '30.00', '2025-03-31'),
            $this->fee('collecting', '30.00', '2026-03-31'),
            $this->fee('cancelled', '99.00', '2025-03-31'),
        ]);
        $time = $this->createMock(ITimeFactory::class);
        $time->method('getTime')->willReturn(self::NOW);
        $tz = $this->createMock(IDateTimeZone::class);
        $tz->method('getTimeZone')->willReturn(new \DateTimeZone('Europe/Berlin'));

        $stats = (new StatisticsService($this->createMock(MemberMapper::class), $fees, new Clock($time, $tz)))->getFeeStatistics(1);

        $this->assertSame(100.0, $stats['pendingAmount']);
        $this->assertSame(4, $stats['counts']['pending']);
        $this->assertSame(40.0, $stats['dueAmount']);
        $this->assertSame(2, $stats['counts']['due']);
        $this->assertSame(30.0, $stats['overdueAmount']);
        $this->assertSame(30.0, $stats['paidAmount']);
        $this->assertSame(30.0, $stats['collectingAmount']);
        $this->assertSame(1, $stats['counts']['collecting']);
        $this->assertSame($stats['totalAmount'], $stats['pendingAmount'] + $stats['collectingAmount'] + $stats['overdueAmount'] + $stats['paidAmount'], 'no money missing');
        $this->assertSame(190.0, $stats['totalAmount']);
        $this->assertSame(7, $stats['counts']['total']);
    }
}
