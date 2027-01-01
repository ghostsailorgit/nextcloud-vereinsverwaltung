<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Donation;
use OCA\Verein\Db\DonationMapper;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Exception\DependencyMissingException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\AuditLogService;
use OCA\Verein\Service\DonationService;
use OCA\Verein\Service\MollieClient;
use OCA\Verein\Service\MollieKeyService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class DonationServiceTest extends TestCase {
    /** @var array<int, Donation> */
    private array $rows = [];
    /** @var array{status: int, data: array} */
    private array $answer;
    private ?array $sent = null;
    private bool $down = false;
    private int $requests = 0;
    private bool $rejected = false;
    private ?string $key = 'test_key';
    /** @var array<int, array> */
    private array $audit = [];
    private Club $club;
    private DonationService $service;

    protected function setUp(): void {
        $this->answer = ['status' => 201, 'data' => ['id' => 'tr_1', '_links' => ['checkout' => ['href' => 'https://pay.example.org/tr_1']]]];
        $this->club = new Club();
        $this->club->setId(1);
        $this->club->setName('Musterverein');
        $this->club->setDonationsEnabled(true);
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturn($this->club);
        $mapper = $this->createMock(DonationMapper::class);
        $mapper->method('insert')->willReturnCallback(function (Donation $d): Donation {
            $d->setId(count($this->rows) + 1);
            return $this->rows[$d->getId()] = $d;
        });
        $mapper->method('findOpen')->willReturnCallback(fn () => array_values(array_filter($this->rows, fn ($d) => $d->getPaidAt() === null)));
        $mapper->method('findOpenByClub')->willReturnCallback(fn (int $clubId) => array_values(array_filter($this->rows, fn ($d) => $d->getPaidAt() === null && $d->getClubId() === $clubId)));
        $mapper->method('deleteOpen')->willReturnCallback(function (int $id): bool {
            unset($this->rows[$id]);
            return true;
        });
        $mapper->method('markPaid')->willReturnCallback(function (int $id, string $at): bool {
            $was = $this->rows[$id]->getPaidAt();
            $this->rows[$id]->setPaidAt($at);
            return $was === null;
        });
        $mapper->method('delete')->willReturnCallback(function (Donation $d): Donation {
            unset($this->rows[$d->getId()]);
            return $d;
        });
        $keys = $this->createMock(MollieKeyService::class);
        $keys->method('keyFor')->willReturnCallback(fn () => $this->key);
        $client = $this->createMock(MollieClient::class);
        $client->method('unavailable')->willReturn(new DependencyMissingException('down'));
        $client->method('request')->willReturnCallback(function (string $key, string $method, string $path, ?array $body = null): array {
            $this->requests++;
            if ($this->down) {
                throw new DependencyMissingException('down');
            }
            if ($this->rejected) {
                throw new ValidationException('rejected');
            }
            $this->sent = $body ?? $this->sent;
            return $this->answer;
        });
        $audit = $this->createMock(AuditLogService::class);
        $audit->method('record')->willReturnCallback(function (...$a): void {
            $this->audit[] = $a;
        });
        $zone = $this->createMock(\OCP\IDateTimeZone::class);
        $zone->method('getTimeZone')->willReturn(new \DateTimeZone('Europe/Berlin'));
        $clock = new \OCA\Verein\Service\Clock($this->createMock(\OCP\AppFramework\Utility\ITimeFactory::class), $zone);
        $this->service = new DonationService($mapper, $clubs, $this->createMock(MemberMapper::class), $keys, $client,
            $this->createMock(LoggerInterface::class), $audit, SourceL10n::fromAppLanguage('de'), clock: $clock);
    }

    private function answer(string $status, string $value = '25.00', string $createdAt = '2026-01-01T10:00:00+00:00'): void {
        $this->answer = ['status' => 200, 'data' => ['id' => 'tr_1', 'status' => $status, 'createdAt' => $createdAt, 'amount' => ['currency' => 'EUR', 'value' => $value]]
            + ($status === 'paid' ? ['paidAt' => '2026-12-24T23:30:00+00:00'] : [])];
    }

    public function testDonatingStartsAPaymentWithoutTheName(): void {
        $this->assertSame('https://pay.example.org/tr_1', $this->service->start(1, 5, 25.0, 'https://cloud.example.org/'));
        $this->assertSame(['currency' => 'EUR', 'value' => '25.00'], $this->sent['amount']);
        $this->assertSame('Spende – Musterverein', $this->sent['description']);
        $this->assertSame('https://cloud.example.org/', $this->sent['redirectUrl']);
        $this->assertSame(['amount', 'description', 'redirectUrl'], array_keys($this->sent));
        $this->assertSame([1, 5, 2500, null], [$this->rows[1]->getClubId(), $this->rows[1]->getMemberId(), $this->rows[1]->getAmountCents(), $this->rows[1]->getPaidAt()]);
    }

    /** @dataProvider badAmounts */
    public function testOddAmountsAreRefused(float $amount): void {
        $this->expectException(ValidationException::class);
        $this->service->start(1, 5, $amount, 'https://cloud.example.org/');
    }

    public static function badAmounts(): array {
        return [[0.0], [-5.0], [0.99], [10000.01], [NAN], [INF]];
    }

    public function testDonationsMustBeSwitchedOn(): void {
        $this->club->setDonationsEnabled(false);
        $this->expectException(ValidationException::class);
        $this->service->start(1, 5, 25.0, 'https://cloud.example.org/');
    }

    public function testAnAnswerWithoutACheckoutAddressStoresNothing(): void {
        $this->answer['data']['_links']['checkout']['href'] = 'javascript:alert(1)';
        try {
            $this->service->start(1, 5, 25.0, 'https://cloud.example.org/');
            $this->fail('no exception');
        } catch (DependencyMissingException) {
            $this->assertSame([], $this->rows);
        }
    }

    public function testAPaidDonationIsBookedOnceWithTheLocalDay(): void {
        $this->service->start(1, 5, 25.0, 'https://cloud.example.org/');
        $this->answer('paid');
        $this->service->reconcile();
        $this->service->reconcile();
        $this->assertSame('2026-12-25 00:30:00', $this->rows[1]->getPaidAt());
        $this->assertCount(1, $this->audit);
        $this->assertSame([1, 'donation', 1, 'payment_received'], array_slice($this->audit[0], 0, 4));
    }

    /** @dataProvider unfinished */
    public function testUnfinishedPayments(string $status, bool $kept, ?string $createdAt = null): void {
        $this->service->start(1, 5, 25.0, 'https://cloud.example.org/');
        $this->answer($status, createdAt: $createdAt ?? '2026-01-01T10:00:00+00:00');
        $this->service->reconcile();
        $this->assertCount($kept ? 1 : 0, $this->rows);
        $this->assertSame([], $this->audit);
    }

    public static function unfinished(): array {
        return [
            ['open', true], ['pending', true], ['authorized', true],
            ['canceled', false], ['expired', false], ['failed', false],
            // Mollie lets the person try again for a while
            ['failed', true, gmdate('c')],
            ['something new', true],
        ];
    }

    public function testAnOutageKeepsTheDonationForTheNextCheck(): void {
        $this->service->start(1, 5, 25.0, 'https://cloud.example.org/');
        $this->down = true;
        $this->service->reconcile();
        $this->assertCount(1, $this->rows);
        $this->assertNull($this->rows[1]->getPaidAt());
    }

    public function testAnOutageStopsTheCheckButARejectedKeyDoesNot(): void {
        foreach ([1, 2, 3] as $ignored) {
            $this->service->start(1, 5, 25.0, 'https://cloud.example.org/');
        }
        $this->requests = 0;
        $this->down = true;
        $this->service->reconcile();
        $this->assertSame(1, $this->requests, 'every further request would wait for the timeout, too');

        [$this->down, $this->rejected, $this->requests] = [false, true, 0];
        $this->service->reconcile();
        $this->assertSame(3, $this->requests, 'the key of one club says nothing about the others');
    }

    /** Otherwise neither the key could be replaced nor the club be deleted, ever. */
    public function testDonationsMollieCannotBeAskedAboutAreDropped(): void {
        foreach (['revoked key' => fn () => $this->rejected = true, 'no key' => fn () => $this->key = null] as $case => $lose) {
            [$this->rows, $this->audit, $this->rejected, $this->key] = [[], [], false, 'test_key'];
            $this->answer = ['status' => 201, 'data' => ['id' => 'tr_1', '_links' => ['checkout' => ['href' => 'https://pay.example.org/tr_1']]]];
            $this->service->start(1, 5, 25.0, 'https://cloud.example.org/');
            $lose();
            $this->assertSame([], $this->service->discardOpen(2), 'another club');
            $this->assertCount(1, $this->rows, $case);
            $this->assertSame(['tr_1'], $this->service->discardOpen(1), $case);
            $this->assertSame([], $this->rows, $case);
            $this->assertSame([[1, 'donation', 1, 'donation_discarded', ['paymentId' => 'tr_1', 'amount' => 25]]], $this->audit, $case);
        }
    }

    public function testDiscardingKeepsWhatMollieStillAnswersFor(): void {
        $this->service->start(1, 5, 25.0, 'https://cloud.example.org/');
        $this->down = true;
        $this->assertSame([], $this->service->discardOpen(1), 'an outage passes');
        $this->down = false;
        $this->answer('open');
        $this->assertSame([], $this->service->discardOpen(1), 'can still be paid');
        $this->assertCount(1, $this->rows);
        $this->answer('paid');
        $this->assertSame([], $this->service->discardOpen(1));
        $this->assertSame('2026-12-25 00:30:00', $this->rows[1]->getPaidAt(), 'booked, not dropped');
    }
}
