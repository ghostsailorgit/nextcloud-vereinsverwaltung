<?php
/**
 * SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-only
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\FeeRate;
use OCA\Verein\Db\FeeRateMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\Membership;
use OCA\Verein\Db\MembershipMapper;
use OCA\Verein\Service\MemberService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MemberServiceTest extends TestCase {
    private MemberMapper&MockObject $members;
    private MembershipMapper&MockObject $memberships;
    private FeeMapper&MockObject $fees;
    private ClubMapper&MockObject $clubs;
    private IUserManager&MockObject $userManager;
    private FeeRateMapper&MockObject $feeRates;
    private MemberService $service;

    protected function setUp(): void {
        $this->members = $this->createMock(MemberMapper::class);
        $this->memberships = $this->createMock(MembershipMapper::class);
        $this->fees = $this->createMock(FeeMapper::class);
        $this->clubs = $this->createMock(ClubMapper::class);
        $this->clubs->method('find')->willReturnCallback(function (int $id) {
            $club = new Club();
            $club->setId($id);
            return $club;
        });

        $this->userManager = $this->createMock(IUserManager::class);
        $this->feeRates = $this->createMock(FeeRateMapper::class);
        $this->service = new MemberService($this->members, $this->memberships, $this->fees, $this->clubs, $this->userManager, $this->feeRates, l10n: SourceL10n::fromAppLanguage('de'));
    }

    private function numbered(int $memberId, int $clubId, ?string $number): Membership {
        $ms = new Membership();
        $ms->setMemberId($memberId);
        $ms->setClubId($clubId);
        $ms->setMemberNumber($number);
        return $ms;
    }

    public function testAMemberNumberIsUniqueWithinTheClub(): void {
        $this->memberships->method('findByClub')->willReturn([$this->numbered(7, 1, 'A-12')]);
        $this->members->expects($this->never())->method('insert');

        $this->expectException(\OCA\Verein\Exception\ValidationException::class);
        $this->expectExceptionMessage('a-12 ist in diesem Verein schon vergeben');
        $this->service->create(1, ['name' => 'Neu', 'memberNumber' => ' a-12 ']);
    }

    /** Two people saving the same number at once: the second has to wait until the first is done, then sees the number. */
    public function testTheClubIsLockedBeforeTheNumbersAreCompared(): void {
        $calls = [];
        $this->clubs->method('lockForUpdate')->willReturnCallback(function () use (&$calls): void {
            $calls[] = 'lock club';
        });
        $this->memberships->method('lockForUpdate')->willReturnCallback(function () use (&$calls): void {
            $calls[] = 'lock membership';
        });
        $this->memberships->method('findByClub')->willReturnCallback(function () use (&$calls): array {
            $calls[] = 'compare';
            return [$this->numbered(7, 1, '12')];
        });
        $this->members->method('find')->willReturn(new Member());
        $this->members->method('findInClub')->willReturn(new Member());
        $service = new MemberService($this->members, $this->memberships, $this->fees, $this->clubs, $this->userManager, $this->feeRates,
            db: $this->createMock(\OCP\IDBConnection::class));
        $actions = [
            'create' => fn (array $data) => $service->create(1, $data),
            'attach' => fn (array $data) => $service->attachExisting(1, 8, $data),
            // the club first, as everywhere else, so that two requests cannot block each other
            'update' => fn (array $data) => $service->update(1, 8, $data),
        ];
        foreach ($actions as $case => $action) {
            $calls = [];
            try {
                $action(['name' => 'Neu', 'memberNumber' => '12']);
                $this->fail($case);
            } catch (\OCA\Verein\Exception\ValidationException) {
                $this->assertSame($case === 'update' ? ['lock club', 'lock membership', 'compare'] : ['lock club', 'compare'], $calls, $case);
            }
        }
    }

    public function testAMemberMayKeepTheirOwnNumberAndTooLongIsRefused(): void {
        $this->memberships->method('findByClub')->willReturn([$this->numbered(7, 1, '12')]);
        $check = new \ReflectionMethod(\OCA\Verein\Service\MemberService::class, 'checkMemberNumber');

        $check->invoke($this->service, 1, ['memberNumber' => '12'], 7);
        $check->invoke($this->service, 1, ['memberNumber' => ''], 8);
        $check->invoke($this->service, 1, [], 8);

        $this->expectExceptionMessage('höchstens 20 Zeichen');
        $check->invoke($this->service, 1, ['memberNumber' => str_repeat('9', 21)], 8);
    }

    public function testTheNumberIsOnlyChangedWhenSent(): void {
        $ms = $this->numbered(7, 1, '12');
        $apply = new \ReflectionMethod(\OCA\Verein\Service\MemberService::class, 'applyMembershipData');

        $apply->invoke($this->service, $ms, ['role' => 'member']);
        $this->assertSame('12', $ms->getMemberNumber(), 'not sent = kept');

        $apply->invoke($this->service, $ms, ['role' => 'member', 'memberNumber' => ' 13 ']);
        $this->assertSame('13', $ms->getMemberNumber());

        $apply->invoke($this->service, $ms, ['role' => 'member', 'memberNumber' => '']);
        $this->assertNull($ms->getMemberNumber());
    }

    private function person(int $id, string $name = 'Mustermann'): Member {
        $m = new Member();
        $m->setId($id);
        $m->setName($name);
        return $m;
    }

    private function membership(int $memberId, int $clubId): Membership {
        $ms = new Membership();
        $ms->setId($memberId * 100 + $clubId);
        $ms->setMemberId($memberId);
        $ms->setClubId($clubId);
        return $ms;
    }

    public function testFindTranslatesMissingMembershipToNotFound(): void {
        $this->members->method('findInClub')->willThrowException(new DoesNotExistException('x'));

        $this->expectException(\OCA\Verein\Exception\NotFoundException::class);
        $this->expectExceptionMessage('Mitglied nicht gefunden');
        $this->service->find(1, 5);
    }

    public function testCreateInsertsPersonAndMembershipInTheGivenClub(): void {
        $this->members->method('insert')->willReturnCallback(function (Member $m) {
            $m->setId(55);
            return $m;
        });
        $inserted = null;
        $this->memberships->method('insert')->willReturnCallback(function (Membership $ms) use (&$inserted) {
            $inserted = $ms;
            return $ms;
        });

        $member = $this->service->create(3, [
            'name' => 'Muster',
            'firstName' => 'Max',
            'email' => '',
            'joinDate' => '2020-05-01',
            'role' => 'treasurer',
            'foundingMember' => 'true',
            'feeExemptJoinYear' => 'true',
            'mandateDate' => '2021-01-05',
            'mandateReference' => ' REF-1 ',
        ]);

        $this->assertSame(55, $member->getId());
        $this->assertSame(55, $inserted->getMemberId());
        $this->assertSame(3, $inserted->getClubId());
        $this->assertSame('treasurer', $inserted->getRole());
        $this->assertSame('2020-05-01', $inserted->getJoinDate());
        $this->assertTrue($inserted->getFoundingMember());
        $this->assertTrue($inserted->getFeeExemptJoinYear());
        $this->assertSame('2021-01-05', $inserted->getMandateDate());
        $this->assertSame('REF-1', $inserted->getMandateReference());
        // club data is readable through the member
        $this->assertSame('2020-05-01', $member->getJoinDate());
        $this->assertSame('treasurer', $member->getRole());
    }

    public function testEmptyOptionalFieldsBecomeNull(): void {
        $this->members->method('insert')->willReturnCallback(function (Member $m) {
            $m->setId(1);
            return $m;
        });
        $this->memberships->method('insert')->willReturnArgument(0);

        $member = $this->service->create(1, ['name' => 'Muster', 'street' => '  ', 'iban' => '', 'mandateFile' => '']);

        $this->assertNull($member->getStreet());
        $this->assertNull($member->getIban());
        $this->assertNull($member->getMembership()->getMandateFile());
    }

    public function testPaysVoluntarilyOnlyCountsForHonoraryMembers(): void {
        $this->members->method('insert')->willReturnCallback(function ($m) { $m->setId(55); return $m; });
        $stored = [];
        $this->memberships->method('insert')->willReturnCallback(function ($ms) use (&$stored) { $stored[] = $ms; return $ms; });

        $this->service->create(3, ['name' => 'Muster', 'email' => '', 'honoraryMember' => 'true', 'honoraryPaysFee' => 'true']);
        $this->service->create(3, ['name' => 'Beispiel', 'email' => '', 'honoraryPaysFee' => 'true']);

        $this->assertTrue($stored[0]->getHonoraryMember());
        $this->assertTrue($stored[0]->getHonoraryPaysFee());
        $this->assertFalse($stored[1]->getHonoraryMember());
        $this->assertFalse($stored[1]->getHonoraryPaysFee());
    }

    public function testPayerRules(): void {
        $this->members->method('insert')->willReturnCallback(function ($m) { $m->setId(55); return $m; });
        $stored = [];
        $this->memberships->method('insert')->willReturnCallback(function ($ms) use (&$stored) { $stored[] = $ms; return $ms; });
        $self = $this->membership(55, 3);
        $withPayer = $this->membership(9, 3);
        $withPayer->setPayerMemberId(1);
        $plain = $this->membership(8, 3);
        $this->memberships->method('findByMemberAndClub')->willReturnCallback(function (int $m) use ($withPayer, $plain) {
            return match ($m) {
                8 => $plain,
                9 => $withPayer,
                default => throw new \OCP\AppFramework\Db\DoesNotExistException('x'),
            };
        });

        $this->service->create(3, ['name' => 'Muster', 'email' => '', 'payerMemberId' => '8']);
        $this->assertSame(8, $stored[0]->getPayerMemberId());
        foreach ([['55', 'eigener'], ['9', 'jemand anderes'], ['7', 'nicht Mitglied']] as [$payer, $message]) {
            try {
                $this->service->create(3, ['name' => 'Muster', 'email' => '', 'payerMemberId' => $payer]);
                $this->fail('accepted payer ' . $payer);
            } catch (\OCA\Verein\Exception\ValidationException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testSomeonePayingForOthersCannotGetAPayer(): void {
        $this->members->method('insert')->willReturnCallback(function ($m) { $m->setId(55); return $m; });
        $this->memberships->method('findByMemberAndClub')->willReturn($this->membership(8, 3));
        $this->memberships->method('countPayees')->willReturn(2);

        $this->expectExceptionMessage('zahlt für andere');
        $this->service->create(3, ['name' => 'Muster', 'email' => '', 'payerMemberId' => '8']);
    }

    public function testRemoveKeepsThePersonWhileAnotherClubStillHasThem(): void {
        $member = $this->person(8);
        $member->setMembership($this->membership(8, 1));
        $this->members->method('findInClub')->willReturn($member);
        $this->memberships->method('findByMember')->with(8)->willReturn([$this->membership(8, 2)]);

        $this->fees->expects($this->once())->method('keepNameOfRemovedMember')->with(8, 1, $member->getFullName());
        $this->fees->expects($this->once())->method('cancelOpenOfMember')->with(8, 1);
        $this->memberships->expects($this->once())->method('clearPayer')->with(8, 1);
        $this->memberships->expects($this->once())->method('delete')->with($member->getMembership());
        $this->members->expects($this->never())->method('delete');

        $this->service->remove(1, 8);
    }

    public function testRemoveWithOpenFeesNeedsTheConfirmationToCancelThem(): void {
        $member = $this->person(8);
        $member->setMembership($this->membership(8, 1));
        $this->members->method('findInClub')->willReturn($member);
        $this->fees->method('countOpenOfMember')->with(8, 1)->willReturn(2);

        $this->fees->expects($this->never())->method('cancelOpenOfMember');
        $this->memberships->expects($this->never())->method('delete');

        $this->expectException(\OCA\Verein\Exception\ValidationException::class);
        $this->service->remove(1, 8);
    }

    public function testRemoveWithOpenFeesCancelsThemWhenConfirmed(): void {
        $member = $this->person(8);
        $member->setMembership($this->membership(8, 1));
        $this->members->method('findInClub')->willReturn($member);
        $this->memberships->method('findByMember')->willReturn([]);
        $this->fees->method('countOpenOfMember')->willReturn(2);

        $this->fees->expects($this->once())->method('cancelOpenOfMember')->with(8, 1)->willReturn(2);
        $this->memberships->expects($this->once())->method('delete');

        $this->service->remove(1, 8, cancelOpenFees: true);
    }

    public function testRemoveDeletesTheGroupPeriodsInThatClub(): void {
        $periods = $this->createMock(\OCA\Verein\Db\ClubGroupMemberMapper::class);
        $service = new MemberService($this->members, $this->memberships, $this->fees, $this->clubs, $this->userManager, $this->feeRates, l10n: SourceL10n::fromAppLanguage('de'), groupPeriods: $periods);
        $member = $this->person(8);
        $member->setMembership($this->membership(8, 1));
        $this->members->method('findInClub')->willReturn($member);
        $this->memberships->method('findByMember')->willReturn([$this->membership(8, 2)]);

        $periods->expects($this->once())->method('deleteByMemberAndClub')->with(8, 1);

        $service->remove(1, 8);
    }

    public function testRemoveDeletesThePersonWhenNoClubIsLeft(): void {
        $member = $this->person(8);
        $member->setMembership($this->membership(8, 1));
        $this->members->method('findInClub')->willReturn($member);
        $this->memberships->method('findByMember')->willReturn([]);

        $this->members->expects($this->once())->method('delete')->with($member);
        $this->fees->expects($this->once())->method('keepNameOfRemovedMember')->with(8, 1, $member->getFullName());

        $this->service->remove(1, 8);
    }

    public function testAttachingSomeoneAlreadyInTheClubIsRejected(): void {
        $this->members->method('find')->willReturn($this->person(8));
        $this->memberships->method('findByMemberAndClub')->willReturn($this->membership(8, 1));
        $this->memberships->expects($this->never())->method('insert');

        $this->expectExceptionMessage('bereits Mitglied');
        $this->service->attachExisting(1, 8, []);
    }

    public function testAttachCreatesOnlyAMembership(): void {
        $this->members->method('find')->willReturn($this->person(8));
        $this->memberships->method('findByMemberAndClub')->willThrowException(new DoesNotExistException('x'));
        $this->memberships->method('insert')->willReturnArgument(0);
        $this->members->expects($this->never())->method('insert');
        $this->members->expects($this->never())->method('update');

        $member = $this->service->attachExisting(2, 8, ['joinDate' => '2019-03-04']);

        $this->assertSame(2, $member->getMembership()->getClubId());
        $this->assertSame('2019-03-04', $member->getJoinDate());
    }

    public function testAttachIsLoggedInTheClubThePersonIsAddedTo(): void {
        $this->members->method('find')->willReturn($this->person(8));
        $this->memberships->method('findByMemberAndClub')->willThrowException(new DoesNotExistException('x'));
        $this->memberships->method('insert')->willReturnArgument(0);
        $log = $this->createMock(\OCA\Verein\Service\AuditLogService::class);
        $log->expects($this->once())->method('record')->with(2, 'member', 8, 'create');

        (new MemberService($this->members, $this->memberships, $this->fees, $this->clubs, $this->userManager, $this->feeRates, $log))->attachExisting(2, 8, []);
    }

    public function testLookupNeverOffersThePersonsOfTheOwnClubsAsCandidatesSource(): void {
        $this->members->expects($this->once())
            ->method('searchInOtherClubs')
            ->with('Muster', [2, 3], 1)
            ->willReturn([]);

        // club 1 is the target club and must be removed from the searched clubs
        $this->service->lookupInOtherClubs(1, 'Muster', [1, 2, 3]);
    }

    public function testLookupWithBlankQueryReturnsNothing(): void {
        $this->members->expects($this->never())->method('searchInOtherClubs');

        $this->assertSame([], $this->service->lookupInOtherClubs(1, '   ', [2]));
    }

    public function testIsMemberOfAny(): void {
        $this->memberships->method('findByMember')->with(8)->willReturn([$this->membership(8, 2)]);

        $this->assertTrue($this->service->isMemberOfAny(8, [2, 5]));
        $this->assertFalse($this->service->isMemberOfAny(8, [5, 6]));
        $this->assertFalse($this->service->isMemberOfAny(8, []));
    }

    public function testFormerMembershipComesFromTheLeaveDateOfThatClub(): void {
        $member = $this->person(8);
        $ms = $this->membership(8, 1);
        $ms->setLeaveDate('2020-01-01');
        $member->setMembership($ms);

        $this->assertTrue($member->isFormer());

        $other = clone $member;
        $active = $this->membership(8, 2);
        $other->setMembership($active);
        $this->assertFalse($other->isFormer());
    }

    // --- deactivating (see RoleService::derivedRoles(), FeeRunService, SepaService, ClubCalendar)

    public function testDeactivateSetsTheFlagOnTheMembershipOfThisClub(): void {
        $this->updatable(8);

        $member = $this->service->deactivate(1, 8);

        $this->assertTrue($member->getMembership()->getDeactivated());
        $this->assertTrue($member->getDeactivated());
    }

    public function testActivateClearsTheFlag(): void {
        $member = $this->updatable(8);
        $member->getMembership()->setDeactivated(true);

        $result = $this->service->activate(1, 8);

        $this->assertFalse($result->getDeactivated());
    }

    // --- linking a person to a Nextcloud account

    private function updatable(int $id): Member {
        $member = $this->person($id);
        $member->setMembership($this->membership($id, 1));
        $this->members->method('findInClub')->willReturn($member);
        $this->members->method('update')->willReturnArgument(0);
        $this->memberships->method('findByMemberAndClub')->willReturn($this->membership($id, 1));
        $this->memberships->method('update')->willReturnArgument(0);
        $this->memberships->method('findByMember')->willReturn([]);
        return $member;
    }

    public function testLinkingAnExistingFreeAccount(): void {
        $this->updatable(8);
        $this->userManager->method('userExists')->with('maxmuster')->willReturn(true);
        $this->members->method('findByUserId')->with('maxmuster')->willReturn(null);

        $member = $this->service->update(1, 8, ['name' => 'Mustermann', 'userId' => 'maxmuster']);

        $this->assertSame('maxmuster', $member->getUserId());
    }

    public function testLinkingAnUnknownAccountIsRejected(): void {
        $this->updatable(8);
        $this->userManager->method('userExists')->willReturn(false);

        $this->expectExceptionMessage('existiert nicht');
        $this->service->update(1, 8, ['name' => 'Mustermann', 'userId' => 'ghost']);
    }

    public function testAnAccountCanOnlyBelongToOnePerson(): void {
        $this->updatable(8);
        $other = $this->person(9, 'Schmidt');
        $other->setFirstName('Anna');
        $this->userManager->method('userExists')->willReturn(true);
        $this->members->method('findByUserId')->willReturn($other);

        $this->expectExceptionMessage('bereits mit Anna Schmidt verknüpft');
        $this->service->update(1, 8, ['name' => 'Mustermann', 'userId' => 'maxmuster']);
    }

    public function testKeepingTheSameLinkIsNotACollisionWithItself(): void {
        $member = $this->updatable(8);
        $member->setUserId('maxmuster');
        $this->userManager->expects($this->never())->method('userExists');

        $result = $this->service->update(1, 8, ['name' => 'Mustermann', 'userId' => 'maxmuster']);

        $this->assertSame('maxmuster', $result->getUserId());
    }

    public function testEmptyUserIdUnlinksAndMissingUserIdLeavesTheLinkAlone(): void {
        $member = $this->updatable(8);
        $member->setUserId('maxmuster');

        $this->service->update(1, 8, ['name' => 'Mustermann']);
        $this->assertSame('maxmuster', $member->getUserId(), 'no userId in the request = untouched');

        $this->service->update(1, 8, ['name' => 'Mustermann', 'userId' => null]);
        $this->assertSame('maxmuster', $member->getUserId(), 'null = untouched');

        $this->service->update(1, 8, ['name' => 'Mustermann', 'userId' => '']);
        $this->assertNull($member->getUserId(), 'empty string unlinks');
    }

    // --- fee category on the membership

    private function updatableForRates(): void {
        $member = $this->person(8);
        $member->setMembership($this->membership(8, 1));
        $this->members->method('findInClub')->willReturn($member);
        $this->members->method('update')->willReturnArgument(0);
        $this->memberships->method('findByMemberAndClub')->willReturn($this->membership(8, 1));
        $this->memberships->method('update')->willReturnArgument(0);
        $this->memberships->method('findByMember')->willReturn([]);
    }

    private function rateOf(int $id, int $clubId): FeeRate {
        $r = new FeeRate();
        $r->setId($id);
        $r->setClubId($clubId);
        return $r;
    }

    public function testFeeCategoryOfTheSameClubIsAccepted(): void {
        $this->updatableForRates();
        $this->feeRates->method('find')->with(5)->willReturn($this->rateOf(5, 1));

        $member = $this->service->update(1, 8, ['name' => 'Muster', 'feeRateId' => '5']);

        $this->assertSame(5, $member->getMembership()->getFeeRateId());
    }

    public function testFeeCategoryOfAnotherClubIsRejected(): void {
        $this->updatableForRates();
        $this->feeRates->method('find')->willReturn($this->rateOf(5, 2));

        $this->expectExceptionMessage('anderen Verein');
        $this->service->update(1, 8, ['name' => 'Muster', 'feeRateId' => '5']);
    }

    public function testEmptyFeeCategoryClearsAndMissingLeavesItAlone(): void {
        $this->updatableForRates();
        $this->feeRates->method('find')->willReturn($this->rateOf(5, 1));
        $member = $this->service->update(1, 8, ['name' => 'Muster', 'feeRateId' => '5']);
        $this->assertSame(5, $member->getMembership()->getFeeRateId());

        $member = $this->service->update(1, 8, ['name' => 'Muster']);
        $this->assertSame(5, $member->getMembership()->getFeeRateId(), 'no value = untouched');

        $member = $this->service->update(1, 8, ['name' => 'Muster', 'feeRateId' => '']);
        $this->assertNull($member->getMembership()->getFeeRateId(), 'empty = cleared');
    }

    // --- several writes, one transaction

    /** @dataProvider multiStepWrites */
    public function testAFailureHalfwayRollsEverythingBack(callable $act): void {
        $db = $this->createMock(\OCP\IDBConnection::class);
        $db->expects($this->once())->method('beginTransaction');
        $db->expects($this->once())->method('rollBack');
        $db->expects($this->never())->method('commit');
        $left = $this->membership(8, 1);
        $left->setLeaveDate('2024-01-01');
        $member = $this->person(8);
        $member->setMembership($left);
        $this->members->method('find')->willReturn($member);
        $this->members->method('findInClub')->willReturn($member);
        $this->members->method('insert')->willReturn($member);
        $this->members->method('update')->willReturnArgument(0);
        $this->memberships->method('findByMember')->willReturn([$left]);
        $this->memberships->method('insert')->willThrowException(new \RuntimeException('database gone'));
        $this->memberships->method('delete')->willThrowException(new \RuntimeException('database gone'));
        $this->fees->method('clearMemberName')->willThrowException(new \RuntimeException('database gone'));
        $service = new MemberService($this->members, $this->memberships, $this->fees, $this->clubs, $this->userManager, $this->feeRates, db: $db);

        $this->expectExceptionMessage('database gone');
        $act($service);
    }

    public static function multiStepWrites(): array {
        return [
            'create' => [fn (MemberService $s) => $s->create(1, ['name' => 'Neu'])],
            'remove' => [fn (MemberService $s) => $s->remove(1, 8)],
            'anonymize' => [fn (MemberService $s) => $s->anonymize(8)],
        ];
    }

    // --- anonymize()

    public function testAnonymizeRejectsAnActiveMembership(): void {
        $member = $this->person(8);
        $this->members->method('find')->with(8)->willReturn($member);
        $this->memberships->method('findByMember')->with(8)->willReturn([$this->membership(8, 1)]);

        $this->expectExceptionMessage('aktives Mitglied');
        $this->service->anonymize(8);
    }

    public function testAnonymizeAllowsAFormerMemberEverywhere(): void {
        $member = $this->person(8, 'Mustermann');
        $member->setFirstName('Max');
        $member->setEmail('max@example.org');
        $member->setIban('DE89370400440532013000');
        $member->setUserId('maxmuster');
        $this->members->method('find')->with(8)->willReturn($member);
        $member->setPhone('0681 12345');
        $this->fees->expects($this->once())->method('clearMemberName')->with(8);
        $left = $this->membership(8, 1);
        $left->setLeaveDate('2024-01-01');
        $this->memberships->method('findByMember')->with(8)->willReturn([$left]);
        $this->members->method('update')->willReturnArgument(0);

        $result = $this->service->anonymize(8);

        $this->assertSame('Anonymisiert', $result->getName());
        $this->assertNull($result->getFirstName());
        $this->assertSame('', $result->getEmail());
        $this->assertNull($result->getPhone());
        $this->assertNull($result->getIban());
        $this->assertNull($result->getUserId());
        $this->assertNotNull($result->getAnonymizedAt());
    }

    public function testAnonymizeAllowsADeceasedMemberEvenWithoutALeaveDate(): void {
        $member = $this->person(8);
        $member->setDeceased(true);
        $this->members->method('find')->with(8)->willReturn($member);
        $this->memberships->method('findByMember')->with(8)->willReturn([$this->membership(8, 1)]);
        $this->members->method('update')->willReturnArgument(0);

        $result = $this->service->anonymize(8);

        $this->assertSame('Anonymisiert', $result->getName());
    }

    public function testAnonymizeRejectsAnAlreadyAnonymizedPerson(): void {
        $member = $this->person(8);
        $member->setAnonymizedAt('2024-01-01 00:00:00');
        $this->members->method('find')->with(8)->willReturn($member);

        $this->expectExceptionMessage('bereits anonymisiert');
        $this->service->anonymize(8);
    }

    public function testAnonymizeScrubsTheAuditLogOfThePersonAndEveryMembership(): void {
        $member = $this->person(8);
        $this->members->method('find')->with(8)->willReturn($member);
        $left1 = $this->membership(8, 1);
        $left1->setLeaveDate('2024-01-01');
        $left2 = $this->membership(8, 2);
        $left2->setLeaveDate('2024-01-01');
        $this->memberships->method('findByMember')->with(8)->willReturn([$left1, $left2]);
        $this->members->method('update')->willReturnArgument(0);

        // membership(8, 1) -> id 801, membership(8, 2) -> id 802 (memberId * 100 + clubId)
        $seen = [];
        $auditLog = $this->createMock(\OCA\Verein\Service\AuditLogService::class);
        $logged = [];
        $auditLog->expects($this->exactly(2))->method('record')->willReturnCallback(
            function (?int $clubId, string $type, int $id, string $action) use (&$logged) {
                $logged[] = [$clubId, $type, $id, $action];
            }
        );
        $auditLog->expects($this->exactly(3))->method('scrubEntity')->willReturnCallback(
            function (string $type, int $id) use (&$seen) {
                $seen[] = [$type, $id];
            }
        );
        $service = new MemberService($this->members, $this->memberships, $this->fees, $this->clubs, $this->userManager, $this->feeRates, $auditLog, l10n: SourceL10n::fromAppLanguage('de'));

        $service->anonymize(8);

        $this->assertSame([['member', 8], ['membership', 801], ['membership', 802]], $seen);
        // visible in the log of both clubs
        $this->assertSame([[1, 'member', 8, 'anonymize'], [2, 'member', 8, 'anonymize']], $logged);
    }

    public function testAnOfficeMustBeOneOfTheClubsAndIsStoredInItsSpelling(): void {
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturnCallback(function () {
            $club = new Club();
            $club->setOffices(json_encode(['1. Vorsitzender', 'Schriftführerin']));
            return $club;
        });
        $service = new MemberService($this->members, $this->memberships, $this->fees, $clubs, $this->userManager, $this->feeRates, l10n: SourceL10n::fromAppLanguage('de'));
        $normalise = new \ReflectionMethod(MemberService::class, 'normaliseOffice');

        $this->assertSame('Schriftführerin', $normalise->invoke($service, 1, ['office' => ' schriftführerin '])['office']);
        $this->assertNull($normalise->invoke($service, 1, ['office' => ''])['office']);
        $this->assertSame([], $normalise->invoke($service, 1, []), 'not sent = unchanged');

        $ms = $this->numbered(7, 1, null);
        $apply = new \ReflectionMethod(MemberService::class, 'applyMembershipData');
        $apply->invoke($service, $ms, ['role' => 'admin', 'office' => '1. Vorsitzender']);
        $this->assertSame('1. Vorsitzender', $ms->getOffice());
        $this->assertSame('admin', $ms->getRole(), 'the office changes no rights');
        $apply->invoke($service, $ms, ['role' => 'admin']);
        $this->assertSame('1. Vorsitzender', $ms->getOffice(), 'kept when not sent');

        $this->expectExceptionMessage('„Kassenwart“ ist keines der Ämter des Vereins');
        $normalise->invoke($service, 1, ['office' => 'Kassenwart']);
    }

    /** #69: the photo goes with the membership, and with anonymizing in every club */
    public function testRemovingAndAnonymizingDeleteThePhotos(): void {
        $photos = $this->createMock(\OCA\Verein\Db\MemberPhotoMapper::class);
        $service = new MemberService($this->members, $this->memberships, $this->fees, $this->clubs, $this->userManager, $this->feeRates, l10n: SourceL10n::fromAppLanguage('de'), photos: $photos);
        $member = $this->person(8);
        $member->setMembership($this->membership(8, 1));
        $this->members->method('findInClub')->willReturn($member);
        $this->members->method('find')->willReturn($member);
        $this->members->method('update')->willReturnArgument(0);
        $left = $this->membership(8, 2);
        $left->setLeaveDate('2024-01-01');
        $this->memberships->method('findByMember')->willReturn([$left]);

        $photos->expects($this->once())->method('deleteByMemberAndClub')->with(8, 1);
        $photos->expects($this->once())->method('deleteByMember')->with(8);

        $service->remove(1, 8);
        $service->anonymize(8);
    }
}
