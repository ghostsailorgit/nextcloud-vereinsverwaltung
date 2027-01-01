<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Service;

use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Donation;
use OCA\Verein\Db\DonationMapper;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Exception\DependencyMissingException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\DocumentL10n;
use OCA\Verein\L10n\SourceL10n;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Online donations by members, as one-off Mollie payments: those end by themselves, so nothing has to be withdrawn.
 * An attempt that was not paid is deleted.
 */
class DonationService {
    public const MIN = 1.0;
    public const MAX = 10000.0;
    /** a failed payment can be tried again for a while (PaymentLinkService::mayStillBePaid()) */
    private const RETRY_SECONDS = 3600;

    private IL10N $l;
    private IL10N $doc;

    public function __construct(
        private DonationMapper $donations,
        private ClubMapper $clubs,
        private MemberMapper $members,
        private MollieKeyService $keys,
        private MollieClient $mollie,
        private LoggerInterface $logger,
        private ?AuditLogService $auditLog = null,
        ?IL10N $l10n = null,
        ?DocumentL10n $documentL10n = null,
        private ?Clock $clock = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
        $this->doc = $documentL10n?->get() ?? $this->l;
    }

    /**
     * @return string the address of the payment page
     * @throws ValidationException
     * @throws DependencyMissingException if Mollie cannot be asked
     */
    public function start(int $clubId, int $memberId, float $amount, string $returnUrl): string {
        $club = $this->clubs->find($clubId);
        $key = $this->keys->keyFor($clubId);
        if ($key === null || !$club->getDonationsEnabled()) {
            throw new ValidationException($this->l->t('This club does not take online donations'));
        }
        if (!($amount >= self::MIN && $amount <= self::MAX)) {
            throw new ValidationException($this->l->t('Enter an amount between €1 and €10,000'));
        }
        $cents = (int)round($amount * 100);
        $answer = $this->mollie->request($key, 'POST', '/payments', [
            'amount' => ['currency' => 'EUR', 'value' => number_format($cents / 100, 2, '.', '')],
            'description' => mb_substr($this->doc->t('Donation – %s', [$club->getName()]), 0, 255),
            'redirectUrl' => $returnUrl,
        ]);
        $id = $answer['data']['id'] ?? null;
        $url = $answer['data']['_links']['checkout']['href'] ?? null;
        if ($answer['status'] !== 201 || !is_string($id) || preg_match('/^tr_\w{1,60}$/D', $id) !== 1
            || !is_string($url) || !str_starts_with($url, 'https://')) {
            throw $this->mollie->unavailable('HTTP ' . $answer['status'] . ' for creating a payment');
        }
        $donation = new Donation();
        $donation->setClubId($clubId);
        $donation->setMemberId($memberId);
        $donation->setAmountCents($cents);
        $donation->setPaymentId($id);
        $donation->setCreatedAt(gmdate('Y-m-d H:i:s'));
        $this->donations->insert($donation);
        return $url;
    }

    /** Asks Mollie about the donations not paid yet, of one member or of everybody (background job). */
    public function reconcile(?int $memberId = null): void {
        $open = $this->donations->findOpen($memberId);
        // an outage ends the run: in a fixed order one donation Mollie always fails on would keep the others waiting
        shuffle($open);
        foreach ($open as $donation) {
            try {
                $key = $this->keys->keyFor($donation->getClubId());
                if ($key !== null) {
                    $this->check($donation, $key);
                }
            } catch (DependencyMissingException) {
                return; // logged by the client; asked again next time
            } catch (ValidationException) {
                // this club's key is rejected, logged by the client
            } catch (\Throwable $e) {
                $this->logger->warning('Donation {id} could not be checked: {error}', ['app' => 'verein', 'id' => $donation->getId(), 'error' => get_class($e)]);
            }
        }
    }

    /**
     * Drops the club's unpaid donations Mollie can no longer be asked about: the key is gone or was revoked. They would
     * block replacing the key and deleting the club forever. With a working key they settle by themselves, so they stay.
     *
     * @return string[] Mollie's payment ids of the dropped donations, they may have been paid after all
     */
    public function discardOpen(int $clubId): array {
        $key = $this->keys->keyFor($clubId);
        $dropped = [];
        foreach ($this->donations->findOpenByClub($clubId) as $donation) {
            try {
                if ($key !== null) {
                    $this->check($donation, $key);
                    continue;
                }
            } catch (DependencyMissingException) {
                continue; // an outage passes
            } catch (ValidationException) {
                // Mollie rejects the key: dropped below
            }
            if ($this->donations->deleteOpen($donation->getId())) {
                $dropped[] = $donation->getPaymentId();
                $this->auditLog?->record($clubId, 'donation', $donation->getId(), 'donation_discarded', [
                    'paymentId' => $donation->getPaymentId(),
                    'amount' => $donation->getAmountCents() / 100,
                ]);
            }
        }
        return $dropped;
    }

    /** @return array<int, array{id: int, name: string, amount: float, paidAt: string}> the paid donations, newest first */
    public function paidInClub(int $clubId): array {
        $rows = $this->donations->findPaidByClub($clubId);
        $names = [];
        foreach ($rows === [] ? [] : $this->members->findByClub($clubId) as $member) {
            $names[$member->getId()] = $member->getFullName();
        }
        return array_map(fn (Donation $d) => [
            'id' => $d->getId(),
            'name' => $names[$d->getMemberId()] ?? $this->l->t('Person #%s', [$d->getMemberId()]),
            'amount' => $d->getAmountCents() / 100,
            'paidAt' => $d->getPaidAt(),
        ], $rows);
    }

    private function check(Donation $donation, #[\SensitiveParameter] string $key): void {
        $answer = $this->mollie->request($key, 'GET', '/payments/' . $donation->getPaymentId());
        $payment = $answer['data'];
        $status = $payment['status'] ?? null;
        if ($answer['status'] === 404) {
            $status = 'expired';
        } elseif ($answer['status'] !== 200) {
            return;
        }
        if ($status === 'paid') {
            $at = Clock::nowOf($this->clock);
            try {
                $at = (new \DateTimeImmutable((string)($payment['paidAt'] ?? 'now')))->setTimezone($at->getTimezone());
            } catch (\Exception) {
                // the time of the check is close enough
            }
            if ($this->donations->markPaid($donation->getId(), $at->format('Y-m-d H:i:s'))) {
                $this->auditLog?->record($donation->getClubId(), 'donation', $donation->getId(), 'payment_received', [
                    'paymentId' => $donation->getPaymentId(),
                    'amount' => $donation->getAmountCents() / 100,
                ]);
            }
            return;
        }
        $retry = $status === 'failed' && strtotime((string)($payment['createdAt'] ?? '')) > time() - self::RETRY_SECONDS;
        if (in_array($status, ['canceled', 'expired', 'failed'], true) && !$retry) {
            $this->donations->delete($donation);
        }
    }
}
