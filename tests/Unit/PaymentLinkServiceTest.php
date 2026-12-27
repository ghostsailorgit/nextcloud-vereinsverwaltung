<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Fee;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\Membership;
use OCA\Verein\Db\PaymentLink;
use OCA\Verein\Db\PaymentLinkMapper;
use OCA\Verein\Exception\DependencyMissingException;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\AuditLogService;
use OCA\Verein\Service\ClubMailer;
use OCA\Verein\Service\MollieClient;
use OCA\Verein\Service\MollieKeyService;
use OCA\Verein\Service\PaymentLinkService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Payment links against an in-memory Mollie: no fee may be paid twice, no payment may get lost.
 */
class PaymentLinkServiceTest extends TestCase {
    private const CLUB = 1;

    /** @var array<int, Fee> */
    private array $fees = [];
    /** @var array<int, Member> */
    private array $members = [];
    /** @var array<int, PaymentLink> */
    private array $links = [];
    /** @var array<string, array{body: array, archived: bool, payments: array}> what Mollie knows */
    private array $mollie = [];
    private bool $mollieDown = false;
    private bool $mailWorks = true;
    private ?string $key = 'test_key';
    /** @var array<int, array{to: string, paragraphs: array}> */
    private array $mails = [];
    /** @var array<int, array> */
    private array $audit = [];
    /** @var callable|null runs when Mollie is asked, to change something in between */
    private $during = null;
    private PaymentLinkService $service;

    protected function setUp(): void {
        $feeMapper = $this->createMock(FeeMapper::class);
        $feeMapper->method('findByStatusesInClub')->willReturnCallback(fn (array $s) => array_values(array_filter($this->fees, fn (Fee $f) => in_array($f->getStatus(), $s, true))));
        $feeMapper->method('findInClub')->willReturnCallback(fn (int $id) => $this->fees[$id] ?? throw new DoesNotExistException(''));
        $feeMapper->method('markPaidInClub')->willReturnCallback(function (int $club, array $ids, string $now, array $from): int {
            $fee = $this->fees[$ids[0]] ?? null;
            if ($fee === null || !in_array($fee->getStatus(), $from, true)) {
                return 0;
            }
            $fee->setStatus('paid');
            $fee->setPaidDate($now);
            return 1;
        });
        $memberMapper = $this->createMock(MemberMapper::class);
        $memberMapper->method('findByClub')->willReturnCallback(fn () => array_values($this->members));
        $club = new Club();
        $club->setId(self::CLUB);
        $club->setName('Musterverein');
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturn($club);

        $linkMapper = $this->createMock(PaymentLinkMapper::class);
        $linkMapper->method('insert')->willReturnCallback(function (PaymentLink $l): PaymentLink {
            $l->setId(count($this->links) + 1);
            return $this->links[$l->getId()] = $l;
        });
        $linkMapper->method('update')->willReturnCallback(fn (PaymentLink $l) => $this->links[$l->getId()] = $l);
        $linkMapper->method('delete')->willReturnCallback(function (PaymentLink $l): PaymentLink {
            unset($this->links[$l->getId()]);
            return $l;
        });
        // copies, like rows read from the database
        $linkMapper->method('findInClub')->willReturnCallback(fn (int $id) => isset($this->links[$id]) ? clone $this->links[$id] : throw new DoesNotExistException(''));
        $byStatus = fn (string $s) => array_values(array_map(fn ($l) => clone $l, array_filter($this->links, fn (PaymentLink $l) => $l->getStatus() === $s)));
        $linkMapper->method('findByStatusInClub')->willReturnCallback($byStatus);
        $linkMapper->method('findActive')->willReturnCallback(fn () => $byStatus('active'));

        $keys = $this->createMock(MollieKeyService::class);
        $keys->method('keyFor')->willReturnCallback(fn () => $this->key);
        $keys->method('status')->willReturnCallback(fn () => ['configured' => $this->key !== null, 'mode' => 'test', 'profile' => 'Musterverein']);

        $client = $this->createMock(MollieClient::class);
        $client->method('unavailable')->willReturn(new DependencyMissingException('down'));
        $client->method('request')->willReturnCallback(fn (string $key, string $method, string $path, ?array $body = null) => $this->mollie($method, $path, $body));

        $mailer = $this->createMock(ClubMailer::class);
        $mailer->method('isUsable')->willReturnCallback(fn (string $e) => $e !== '');
        $mailer->method('send')->willReturnCallback(function (Club $c, string $to, string $name, string $template, string $subject, array $paragraphs): bool {
            if ($this->mailWorks) {
                $this->mails[] = ['to' => $to, 'paragraphs' => $paragraphs];
            }
            return $this->mailWorks;
        });
        $audit = $this->createMock(AuditLogService::class);
        $audit->method('record')->willReturnCallback(function (...$a): void {
            $this->audit[] = $a;
        });
        $zone = $this->createMock(\OCP\IDateTimeZone::class);
        $zone->method('getTimeZone')->willReturn(new \DateTimeZone('Europe/Berlin'));
        $clock = new \OCA\Verein\Service\Clock($this->createMock(\OCP\AppFramework\Utility\ITimeFactory::class), $zone);
        $this->service = new PaymentLinkService($linkMapper, $feeMapper, $memberMapper, $clubs, $keys, $client, $mailer,
            $this->createMock(IDBConnection::class), $this->createMock(LoggerInterface::class), $audit, SourceL10n::fromAppLanguage('de'), clock: $clock);

        $this->member(1, 'Erika', 'erika@example.org');
        $this->fee(10, 1, 24.0);
    }

    private function mollie(string $method, string $path, ?array $body): array {
        if ($this->mollieDown) {
            throw new DependencyMissingException('down');
        }
        if ($this->during !== null) {
            ($this->during)($method);
        }
        if ($method === 'POST') {
            $id = 'pl_' . (count($this->mollie) + 1);
            $this->mollie[$id] = ['body' => $body, 'archived' => false, 'payments' => []];
            return ['status' => 201, 'data' => ['id' => $id, 'mode' => 'test', 'profileId' => 'pfl_1', '_links' => ['paymentLink' => ['href' => "https://paymentlink.example.org/$id"]]]];
        }
        $id = explode('/', $path)[2];
        $id = explode('?', $id)[0];
        if (!isset($this->mollie[$id])) {
            return ['status' => 404, 'data' => []];
        }
        if ($method === 'PATCH') {
            $this->mollie[$id]['archived'] = $body['archived'];
            return ['status' => 200, 'data' => ['id' => $id]];
        }
        return ['status' => 200, 'data' => ['_embedded' => ['payments' => $this->mollie[$id]['payments']]]];
    }

    private function member(int $id, string $firstName, string $email, ?int $payer = null): Member {
        $m = new Member();
        $m->setId($id);
        $m->setFirstName($firstName);
        $m->setName('Mustermann');
        $m->setEmail($email);
        $ms = new Membership();
        $ms->setClubId(self::CLUB);
        $ms->setMemberId($id);
        $ms->setPayerMemberId($payer);
        $m->setMembership($ms);
        return $this->members[$id] = $m;
    }

    private function fee(int $id, int $memberId, float $amount): Fee {
        $f = new Fee();
        $f->setId($id);
        $f->setClubId(self::CLUB);
        $f->setMemberId($memberId);
        $f->setAmount($amount);
        $f->setStatus('open');
        $f->setDueDate('2026-03-01 00:00:00');
        $f->setDescription('Beitrag 2026 Erika Mustermann');
        return $this->fees[$id] = $f;
    }

    private function pay(string $linkId, string $status = 'paid', string $amount = '24.00', string $currency = 'EUR'): void {
        $this->mollie[$linkId]['payments'][] = ['id' => 'tr_1', 'status' => $status, 'amount' => ['value' => $amount, 'currency' => $currency]]
            + ($status === 'paid' ? ['paidAt' => '2026-12-24T23:30:00+00:00'] : []);
    }

    public function testSendingCreatesOneLinkPerFeeAndMailsTheMember(): void {
        $result = $this->service->send(self::CLUB, [10]);

        $this->assertCount(1, $result['sent']);
        $this->assertSame([], $result['failed']);
        $this->assertSame(['currency' => 'EUR', 'value' => '24.00'], $this->mollie['pl_1']['body']['amount']);
        $this->assertFalse($this->mollie['pl_1']['body']['reusable']);
        $this->assertSame('erika@example.org', $this->mails[0]['to']);
        $this->assertContains(['text' => 'Jetzt online bezahlen', 'url' => 'https://paymentlink.example.org/pl_1'], $this->mails[0]['paragraphs']);
        $this->assertContains('Falls deine Zahlung nicht klappt, kannst du es mit demselben Link erneut versuchen.', $this->mails[0]['paragraphs']);
        $this->assertSame('active', $this->links[1]->getStatus());
    }

    public function testMollieGetsNoNamesOrFeeTexts(): void {
        $this->service->send(self::CLUB, [10]);
        $sent = json_encode($this->mollie['pl_1']['body']);
        $this->assertStringContainsString('Musterverein', $sent);
        $this->assertStringNotContainsString('Mustermann', $sent);
        $this->assertStringNotContainsString('example.org', $sent);
    }

    public function testAPayerGetsOneEmailForAllTheirFees(): void {
        $this->member(2, 'Kai', '', 1);
        $this->fee(11, 2, 12.5);
        $this->service->send(self::CLUB, [10, 11]);
        $this->assertCount(1, $this->mails);
        $this->assertCount(2, $this->mollie);
        $this->assertStringContainsString('Kai', implode("\n", array_filter($this->mails[0]['paragraphs'], 'is_string')));
    }

    public function testSendingAgainReusesTheLink(): void {
        $this->service->send(self::CLUB, [10]);
        $this->service->send(self::CLUB, [10]);
        $this->assertCount(1, $this->mollie);
        $this->assertCount(2, $this->mails);
    }

    public function testAChangedAmountReplacesTheLink(): void {
        $this->service->send(self::CLUB, [10]);
        $this->fees[10]->setAmount(30.0);
        $this->service->send(self::CLUB, [10]);
        $this->assertTrue($this->mollie['pl_1']['archived']);
        $this->assertSame('30.00', $this->mollie['pl_2']['body']['amount']['value']);
        $this->assertSame(['closed', 'active'], [$this->links[1]->getStatus(), $this->links[2]->getStatus()]);
    }

    public function testWhoCannotGetALinkIsNamedWithTheReason(): void {
        $this->members[1]->setEmail('');
        $row = $this->service->overview(self::CLUB)['fees'][0];
        $this->assertSame('keine E-Mail-Adresse hinterlegt', $row['reason']);
        $result = $this->service->send(self::CLUB, [10, 999]);
        $this->assertSame([], $result['sent']);
        $this->assertCount(2, $result['failed']);
        $this->assertSame([], $this->mollie);
    }

    public function testDeactivatedDeceasedAndRemovedMembersGetNoLink(): void {
        $this->members[1]->getMembership()->setDeactivated(true);
        $this->assertNotNull($this->service->overview(self::CLUB)['fees'][0]['reason']);
        $this->members[1]->getMembership()->setDeactivated(false);
        $this->members[1]->setDeceased(true);
        $this->assertNotNull($this->service->overview(self::CLUB)['fees'][0]['reason']);
        $this->members = [];
        $this->assertNotNull($this->service->overview(self::CLUB)['fees'][0]['reason']);
    }

    /** @dataProvider unsuccessful */
    public function testTheLastUnsuccessfulAttemptIsShownAndTheLinkStaysPayable(string $status, string $field): void {
        $this->service->send(self::CLUB, [10]);
        $this->assertNull($this->service->overview(self::CLUB)['fees'][0]['link']['failedAt']);
        $this->mollie['pl_1']['payments'] = [
            ['id' => 'tr_2', 'status' => $status, 'createdAt' => '2026-12-24T09:00:00+01:00', $field => '2026-12-24T10:00:00+01:00'],
            ['id' => 'tr_1', 'status' => 'failed', 'createdAt' => '2026-12-20T09:00:00+01:00'],
        ];

        $this->service->reconcile(self::CLUB);

        $this->assertSame('2026-12-24T09:00:00Z', $this->service->overview(self::CLUB)['fees'][0]['link']['failedAt']);
        $this->assertSame('active', $this->links[1]->getStatus());
        $this->assertFalse($this->mollie['pl_1']['archived']);

        $this->pay('pl_1');
        $this->service->reconcile(self::CLUB);
        $this->assertSame('paid', $this->fees[10]->getStatus(), 'a later attempt succeeds');
    }

    public static function unsuccessful(): array {
        return [['failed', 'failedAt'], ['canceled', 'canceledAt'], ['expired', 'expiredAt']];
    }

    public function testAJustFailedPaymentKeepsAWithdrawnLinkWatched(): void {
        $this->service->send(self::CLUB, [10]);
        $this->mollie['pl_1']['payments'] = [['id' => 'tr_1', 'status' => 'failed', 'createdAt' => gmdate('c', time() - 600)]];
        try {
            $this->service->withdraw(self::CLUB, 1);
            $this->fail('closed although the payment may be tried again');
        } catch (ValidationException) {
        }
        $this->assertSame('active', $this->links[1]->getStatus());

        $this->mollie['pl_1']['payments'][0]['createdAt'] = gmdate('c', time() - 7200);
        $this->service->reconcile(self::CLUB);
        $this->assertSame('closed', $this->links[1]->getStatus(), 'does not block the fee forever');
    }

    public function testAPaymentInProgressIsNoFailedAttempt(): void {
        $this->service->send(self::CLUB, [10]);
        $this->pay('pl_1', 'open');
        $this->service->reconcile(self::CLUB);
        $this->assertNull($this->service->overview(self::CLUB)['fees'][0]['link']['failedAt']);
    }

    public function testAFailedEmailWithdrawsTheNewLink(): void {
        $this->mailWorks = false;
        $result = $this->service->send(self::CLUB, [10]);
        $this->assertCount(1, $result['failed']);
        $this->assertTrue($this->mollie['pl_1']['archived']);
        $this->assertSame('closed', $this->links[1]->getStatus());
    }

    public function testAnOutageLeavesNoReservationBehind(): void {
        $this->mollieDown = true;
        $result = $this->service->send(self::CLUB, [10]);
        $this->assertCount(1, $result['failed']);
        $this->assertSame([], $this->links, 'the fee would be kept out of the SEPA export for nothing');
        $this->assertSame([], $this->mails);
    }

    public function testTheFeeIsReservedBeforeMollieIsAsked(): void {
        $this->during = fn () => $this->assertCount(1, $this->links, 'a SEPA export at this moment must already skip the fee');
        $this->service->send(self::CLUB, [10]);
    }

    public function testWithoutAKeyNothingIsSent(): void {
        $this->key = null;
        $this->expectException(ValidationException::class);
        $this->service->send(self::CLUB, [10]);
    }

    public function testAPaidLinkMarksTheFeePaid(): void {
        $this->service->send(self::CLUB, [10]);
        $this->pay('pl_1', 'failed');
        $this->pay('pl_1');
        $this->service->reconcile();
        $this->assertSame('paid', $this->fees[10]->getStatus());
        $this->assertSame('2026-12-25 00:30:00', $this->fees[10]->getPaidDate(), 'the time of the payment, in local time');
        $this->assertSame('paid', $this->links[1]->getStatus());
        $this->assertSame('tr_1', $this->links[1]->getPaymentId());
        $this->service->reconcile();
        $this->assertSame('paid', $this->links[1]->getStatus());
    }

    /** The job starts with the link not checked for the longest time: one Mollie cannot answer for must not stay first. */
    public function testALinkWithoutAUsableAnswerMovesToTheEndOfTheQueue(): void {
        $this->service->send(self::CLUB, [10]);
        $this->links[1]->setCheckedAt('2026-01-01 00:00:00');
        $this->during = fn () => throw new DependencyMissingException('HTTP 410');

        $this->service->reconcile();

        $this->assertGreaterThan('2026-01-01 00:00:00', $this->links[1]->getCheckedAt());
        $this->assertSame('active', $this->links[1]->getStatus());
    }

    /** @dataProvider unpaid */
    public function testAnythingButPaidLeavesTheFeeOpen(string $status): void {
        $this->service->send(self::CLUB, [10]);
        $this->pay('pl_1', $status);
        $this->service->reconcile();
        $this->assertSame('open', $this->fees[10]->getStatus());
        $this->assertSame('active', $this->links[1]->getStatus());
    }

    public static function unpaid(): array {
        return [['open'], ['pending'], ['authorized'], ['failed'], ['expired'], ['canceled']];
    }

    /** @dataProvider feeChanges */
    public function testALinkIsClosedWhenItsFeeNoLongerMatches(callable $change): void {
        $this->service->send(self::CLUB, [10]);
        $change($this);
        $this->service->reconcile();
        $this->assertTrue($this->mollie['pl_1']['archived']);
        $this->assertSame('closed', $this->links[1]->getStatus());
    }

    public static function feeChanges(): array {
        return [
            'cancelled' => [fn (self $t) => $t->fees[10]->setStatus('cancelled')],
            'paid by hand' => [fn (self $t) => $t->fees[10]->setStatus('paid')],
            'other amount' => [fn (self $t) => $t->fees[10]->setAmount(25.0)],
            'deleted' => [function (self $t): void { $t->fees = []; }],
        ];
    }

    /** @dataProvider feeChanges */
    public function testMoneyForAFeeThatNoLongerMatchesIsReportedNotBooked(callable $change): void {
        $this->service->send(self::CLUB, [10]);
        $change($this);
        $before = isset($this->fees[10]) ? $this->fees[10]->getStatus() : null;
        $this->pay('pl_1');
        $this->service->reconcile();
        $this->assertSame($before, isset($this->fees[10]) ? $this->fees[10]->getStatus() : null);
        $this->assertSame('unexpected', $this->links[1]->getStatus());

        $this->assertCount(1, $this->service->overview(self::CLUB)['unexpected']);
        $this->service->resolve(self::CLUB, 1);
        $this->assertSame([], $this->service->overview(self::CLUB)['unexpected']);
    }

    public function testAnotherAmountOrCurrencyIsNotBooked(): void {
        $this->service->send(self::CLUB, [10]);
        $this->pay('pl_1', 'paid', '24.00', 'USD');
        $this->service->reconcile();
        $this->assertSame('open', $this->fees[10]->getStatus());
        $this->assertSame('unexpected', $this->links[1]->getStatus());
    }

    public function testDiscardingWithTheKeyWithdrawsWhatCanBeWithdrawnAndBooksWhatWasPaid(): void {
        $this->fee(11, 1, 24.0);
        $this->service->send(self::CLUB, [10, 11]);
        $this->pay('pl_2');

        $result = $this->service->discardActive(self::CLUB);

        $this->assertSame(['closed' => 2, 'discarded' => 0, 'stillPayable' => []], $result);
        $this->assertTrue($this->mollie['pl_1']['archived']);
        $this->assertSame('closed', $this->links[1]->getStatus());
        $this->assertSame('paid', $this->links[2]->getStatus());
        $this->assertSame('paid', $this->fees[11]->getStatus());
    }

    public function testDiscardingWithoutAKeyDropsTheLinksAndNamesThemForMollie(): void {
        $this->service->send(self::CLUB, [10]);
        $this->key = null;

        $result = $this->service->discardActive(self::CLUB);

        $this->assertSame(['closed' => 0, 'discarded' => 1, 'stillPayable' => ['pl_1']], $result);
        $this->assertSame('discarded', $this->links[1]->getStatus());
        $this->assertFalse($this->mollie['pl_1']['archived'], 'without the key nothing can be done at Mollie');
    }

    public function testDiscardingFreesTheFeeForOtherWaysOfCollecting(): void {
        $this->service->send(self::CLUB, [10]);
        $this->key = null;
        $this->service->discardActive(self::CLUB);

        $overview = $this->service->overview(self::CLUB);

        $this->assertNull($overview['fees'][0]['link']);
    }

    public function testDiscardingWhileMollieIsDownStillWorks(): void {
        $this->service->send(self::CLUB, [10]);
        $this->mollieDown = true;

        $result = $this->service->discardActive(self::CLUB);

        $this->assertSame(1, $result['discarded']);
        $this->assertSame(['pl_1'], $result['stillPayable']);
        $this->assertSame('discarded', $this->links[1]->getStatus());
    }

    public function testAReservationWithoutALinkAtMollieIsDiscardedWithoutBeingNamed(): void {
        $link = new PaymentLink();
        $link->setClubId(self::CLUB);
        $link->setFeeId(10);
        $link->setAmountCents(2400);
        $link->setStatus('active');
        $link->setCreatedAt(gmdate('Y-m-d H:i:s'));
        $link->setCheckedAt(gmdate('Y-m-d H:i:s'));
        $this->links[1] = $link->setId(1) ?? $link;

        $result = $this->service->discardActive(self::CLUB);

        $this->assertSame(['closed' => 0, 'discarded' => 1, 'stillPayable' => []], $result);
    }

    public function testDiscardingIsInTheAuditLogOnlyWhenSomethingHappened(): void {
        $this->service->discardActive(self::CLUB);
        $this->assertSame([], $this->audit);

        $this->service->send(self::CLUB, [10]);
        $this->key = null;
        $this->service->discardActive(self::CLUB);

        $this->assertSame('payment_links_discarded', end($this->audit)[3]);
    }

    public function testWithdrawingArchivesTheLink(): void {
        $this->service->send(self::CLUB, [10]);
        $this->service->withdraw(self::CLUB, 1);
        $this->assertTrue($this->mollie['pl_1']['archived']);
        $this->assertSame('closed', $this->links[1]->getStatus());
        $this->expectException(NotFoundException::class);
        $this->service->withdraw(self::CLUB, 1);
    }

    /** @dataProvider inProgress */
    public function testALinkWithAPaymentInProgressStaysActive(string $status): void {
        $this->service->send(self::CLUB, [10]);
        $this->pay('pl_1', $status);
        try {
            $this->service->withdraw(self::CLUB, 1);
            $this->fail('the fee could now be collected by SEPA as well');
        } catch (ValidationException) {
        }
        $this->assertSame('active', $this->links[1]->getStatus());
        // archived already: nobody can start another payment meanwhile
        $this->assertTrue($this->mollie['pl_1']['archived']);
    }

    public function testAWithdrawalIsFinishedOnceThePaymentInProgressFailed(): void {
        $this->service->send(self::CLUB, [10]);
        $this->pay('pl_1', 'open');
        try {
            $this->service->withdraw(self::CLUB, 1);
        } catch (ValidationException) {
        }
        $this->mollie['pl_1']['payments'][0]['status'] = 'expired';
        $this->service->reconcile();
        $this->assertSame('closed', $this->links[1]->getStatus(), 'an archived link must not block the fee forever');
    }

    public static function inProgress(): array {
        return [['open'], ['pending'], ['authorized']];
    }

    public function testWithdrawingAPaidLinkBooksThePayment(): void {
        $this->service->send(self::CLUB, [10]);
        $this->pay('pl_1');
        try {
            $this->service->withdraw(self::CLUB, 1);
            $this->fail();
        } catch (ValidationException $e) {
            $this->assertStringContainsString('bezahlt', $e->getMessage());
        }
        $this->assertSame('paid', $this->fees[10]->getStatus());
    }

    public function testALinkDeletedAtMollieIsClosed(): void {
        $this->service->send(self::CLUB, [10]);
        $this->mollie = [];
        $this->service->reconcile();
        $this->assertSame('closed', $this->links[1]->getStatus());
    }

    public function testAnOutageDuringTheCheckChangesNothing(): void {
        $this->service->send(self::CLUB, [10]);
        $this->mollieDown = true;
        $this->service->reconcile();
        $this->assertSame('active', $this->links[1]->getStatus());
    }

    public function testAnAbandonedReservationIsRemoved(): void {
        $link = new PaymentLink();
        $link->setClubId(self::CLUB);
        $link->setFeeId(10);
        $link->setAmountCents(2400);
        $link->setStatus('active');
        $link->setCreatedAt(gmdate('Y-m-d H:i:s'));
        $link->setId(1);
        $this->links[1] = $link;
        $this->service->reconcile();
        $this->assertCount(1, $this->links, 'the request may still be running');
        $this->links[1]->setCreatedAt('2026-01-01 00:00:00');
        $this->service->reconcile();
        $this->assertSame([], $this->links);
    }

    public function testThePaymentIsInTheAuditLogOfTheFee(): void {
        $this->service->send(self::CLUB, [10]);
        $this->pay('pl_1');
        $this->service->reconcile();
        $entry = end($this->audit);
        $this->assertSame([self::CLUB, 'fee', 10, 'payment_received'], array_slice($entry, 0, 4));
        $this->assertSame('tr_1', $entry[4]['paymentId']);
    }
}
