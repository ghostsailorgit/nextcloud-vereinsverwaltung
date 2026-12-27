<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Service;

use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Fee;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\PaymentLink;
use OCA\Verein\Db\PaymentLinkMapper;
use OCA\Verein\Exception\DependencyMissingException;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\DocumentL10n;
use OCA\Verein\L10n\Formats;
use OCA\Verein\L10n\Greeting;
use OCA\Verein\L10n\SourceL10n;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Mollie payment links for fees, sent by email (docs/ARCHITEKTUR.md, "Online-Zahlung").
 *
 * An active link keeps its fee out of the SEPA export. Links are compared with their fees by reconcile() instead of hooks
 * in everything that changes a fee: a paid link books the fee, a link whose fee no longer matches is closed, and money
 * for such a fee is reported as "unexpected" instead of being booked.
 */
class PaymentLinkService {
    public const MAX_PER_REQUEST = 50;
    private const MAX_PER_RUN = 200;
    private const PAYABLE = ['open', 'overdue'];
    /** payments that can still become paid */
    private const IN_PROGRESS = ['open', 'pending', 'authorized'];
    /** longer than the 15 minutes a checkout stays open */
    private const RETRY_SECONDS = 3600;
    private const UNSUCCESSFUL = ['failed', 'canceled', 'expired'];
    /** a link still without an id at Mollie after this time belongs to a request that died */
    private const RESERVATION_SECONDS = 3600;

    private IL10N $l;
    private IL10N $doc;

    public function __construct(
        private PaymentLinkMapper $links,
        private FeeMapper $fees,
        private MemberMapper $members,
        private ClubMapper $clubs,
        private MollieKeyService $keys,
        private MollieClient $mollie,
        private ClubMailer $mail,
        private IDBConnection $db,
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
     * All unpaid fees with their link, or the reason why they cannot get one, and the payments to be dealt with by hand.
     *
     * @return array{configured: bool, mode: ?string, fees: array, unexpected: array}
     */
    public function overview(int $clubId): array {
        $status = $this->keys->status($clubId);
        $fees = array_map(function (array $row): array {
            unset($row['payer'], $row['fee']);
            return $row;
        }, array_values($this->candidates($clubId)));
        usort($fees, fn (array $a, array $b) => [mb_strtolower($a['name']), $a['feeId']] <=> [mb_strtolower($b['name']), $b['feeId']]);
        $unexpected = array_map(fn (PaymentLink $l) => [
            'id' => $l->getId(),
            'feeId' => $l->getFeeId(),
            'amount' => $l->getAmountCents() / 100,
            'paymentId' => $l->getPaymentId(),
        ], $this->links->findByStatusInClub('unexpected', $clubId));
        return ['configured' => $status['configured'], 'mode' => $status['mode'], 'fees' => $fees, 'unexpected' => $unexpected];
    }

    /**
     * Emails a payment link for each of the given fees, one email per payer. A fee whose link is still valid gets the same one.
     *
     * @param int[] $feeIds
     * @return array{sent: array, failed: array} failed: feeId, name and reason
     * @throws ValidationException
     */
    public function send(int $clubId, array $feeIds): array {
        $key = $this->key($clubId);
        $feeIds = array_values(array_unique($feeIds));
        if ($feeIds === [] || count($feeIds) > self::MAX_PER_REQUEST) {
            throw new ValidationException($this->l->t('Select between 1 and %s fees', [self::MAX_PER_REQUEST]));
        }
        $club = $this->clubs->find($clubId);
        $candidates = $this->candidates($clubId);
        $active = $this->activeByFee($clubId);

        $sent = [];
        $failed = [];
        $byPayer = [];
        foreach ($feeIds as $feeId) {
            $row = $candidates[$feeId] ?? null;
            $reason = $row === null ? $this->l->t('no longer unpaid') : $row['reason'];
            if ($reason !== null) {
                $failed[] = ['feeId' => $feeId, 'name' => $row['name'] ?? '', 'reason' => $reason];
                continue;
            }
            $byPayer[$row['payer']->getId()][] = $row;
        }

        $outage = null;
        foreach ($byPayer as $rows) {
            $ready = [];
            foreach ($rows as $row) {
                try {
                    // after one outage the others would only wait for the timeout as well
                    if ($outage !== null) {
                        throw $outage;
                    }
                    $existing = $active[$row['feeId']] ?? null;
                    $link = $this->reusable($existing, $row['fee'], $key) ?? $this->create($club, $row['fee'], $key);
                    $ready[] = $row + ['url' => $link->getUrl(), 'new' => $existing?->getId() === $link->getId() ? null : $link];
                } catch (DependencyMissingException|ValidationException $e) {
                    $outage = $e instanceof DependencyMissingException ? $e : null;
                    $failed[] = ['feeId' => $row['feeId'], 'name' => $row['name'], 'reason' => $e->getMessage()];
                }
            }
            if ($ready === []) {
                continue;
            }
            $payer = $rows[0]['payer'];
            $subject = $this->doc->t('Pay your fees online – %s', [$club->getName()]);
            if ($this->mail->send($club, (string)$payer->getEmail(), $payer->getFullName(), 'verein.payment_link', $subject, $this->paragraphs($club, $payer, $ready))) {
                foreach ($ready as $row) {
                    $sent[] = ['feeId' => $row['feeId'], 'name' => $row['name']];
                }
                continue;
            }
            foreach ($ready as $row) {
                $failed[] = ['feeId' => $row['feeId'], 'name' => $row['name'], 'reason' => $this->l->t('the email could not be sent')];
                try {
                    // nobody knows this link, it would only keep the fee out of the SEPA export
                    if ($row['new'] !== null) {
                        $this->close($row['new'], $key);
                    }
                } catch (DependencyMissingException|ValidationException) {
                    // stays active and can be withdrawn by hand
                }
            }
        }
        if ($sent !== []) {
            $this->auditLog?->record($clubId, 'fee', 0, 'payment_link', ['ids' => array_column($sent, 'feeId'), 'count' => count($sent)]);
        }
        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * Makes a link unpayable, so its fee can be collected another way.
     *
     * @throws NotFoundException
     * @throws ValidationException if it was paid meanwhile or a payment is in progress
     */
    public function withdraw(int $clubId, int $id): void {
        $link = $this->find($clubId, $id, 'active');
        if ($link->getLinkId() === null) {
            throw new ValidationException($this->l->t('The link is still being created. Please try again later.'));
        }
        $status = $this->close($link, $this->key($clubId));
        if ($status === 'active') {
            throw new ValidationException($this->l->t('A payment is in progress. The link takes no new payments and is withdrawn once this one has ended.'));
        }
        if ($status !== 'closed') {
            throw new ValidationException($this->l->t('The link has been paid in the meantime.'));
        }
        $this->auditLog?->record($clubId, 'fee', $link->getFeeId(), 'payment_link_withdraw');
    }

    /**
     * Gives up all active links of the club, for when they cannot be withdrawn: the key is gone (a restored backup does not
     * bring it back) or another Mollie account is wanted, which the key service refuses while links are active. First as
     * much as possible is done the proper way (paid links are booked, the others archived at Mollie); only what is left is
     * dropped here, so the fees can be collected another way again. A payment through a dropped link is no longer booked,
     * so the links that may still be paid at Mollie are named.
     *
     * @return array{closed: int, discarded: int, stillPayable: string[]} stillPayable: Mollie's ids of the dropped links
     */
    public function discardActive(int $clubId): array {
        $key = $this->keys->keyFor($clubId);
        $closed = 0;
        $discarded = 0;
        $stillPayable = [];
        foreach ($this->links->findByStatusInClub('active', $clubId) as $link) {
            if ($key !== null && $link->getLinkId() !== null) {
                try {
                    if ($this->close($link, $key) !== 'active') {
                        $closed++;
                        continue;
                    }
                } catch (DependencyMissingException|ValidationException) {
                    // Mollie cannot be asked or refuses the key: dropped below
                }
            }
            $dropped = $this->locked($clubId, function () use ($link, $clubId): bool {
                try {
                    $current = $this->links->findInClub($link->getId(), $clubId);
                } catch (DoesNotExistException) {
                    return false;
                }
                if ($current->getStatus() !== 'active') {
                    return false;
                }
                $current->setStatus('discarded');
                $this->links->update($current);
                return true;
            });
            if ($dropped) {
                $discarded++;
                if ($link->getLinkId() !== null) {
                    $stillPayable[] = $link->getLinkId();
                }
            }
        }
        if ($closed + $discarded > 0) {
            $this->auditLog?->record($clubId, 'fee', 0, 'payment_links_discarded', ['closed' => $closed, 'discarded' => $discarded]);
        }
        return ['closed' => $closed, 'discarded' => $discarded, 'stillPayable' => $stillPayable];
    }

    /** An unexpected payment has been dealt with by hand (refunded, booked, …). */
    public function resolve(int $clubId, int $id): void {
        $link = $this->find($clubId, $id, 'unexpected');
        $link->setStatus('resolved');
        $this->links->update($link);
        $this->auditLog?->record($clubId, 'fee', $link->getFeeId(), 'payment_resolved', ['paymentId' => $link->getPaymentId()]);
    }

    /** Compares the active links of one club, or of all clubs (background job), with Mollie. */
    public function reconcile(?int $clubId = null): void {
        // shortcut: one request per link and at most 200 links per run, use Mollie webhooks if clubs outgrow this
        $links = $clubId === null ? $this->links->findActive(self::MAX_PER_RUN) : array_slice($this->links->findByStatusInClub('active', $clubId), 0, self::MAX_PER_RUN);
        foreach ($links as $link) {
            try {
                $key = $this->keys->keyFor($link->getClubId());
                if ($link->getLinkId() === null) {
                    $this->dropAbandoned($link);
                } elseif ($key !== null) {
                    $this->check($link, $key);
                }
            } catch (DependencyMissingException) {
                // logged by the client; the next run tries again, starting with the others: it may be only this link
                $this->touch($link);
                return;
            } catch (\Throwable $e) {
                $this->logger->warning('Payment link {id} could not be checked: {error}', ['app' => 'verein', 'id' => $link->getId(), 'error' => get_class($e)]);
            }
            $this->touch($link);
        }
    }

    private function check(PaymentLink $link, #[\SensitiveParameter] string $key): void {
        $fee = $this->feeOf($link);
        // without a url it is archived already and was only waiting for a payment in progress
        if ($link->getUrl() === null || $fee === null || !$this->matches($link, $fee)) {
            $this->close($link, $key);
            return;
        }
        $payments = $this->payments($link, $key);
        if ($payments === null) {
            $this->finish($link, 'closed');
        } elseif (($paid = $this->paidOne($payments)) !== null) {
            $this->settle($link, $paid);
        } else {
            $failed = array_filter($payments, fn (array $p) => in_array($p['status'] ?? null, self::UNSUCCESSFUL, true));
            if ($failed !== []) {
                $link->setFailedAt(max(array_map(fn (array $p) => self::storedTime($p['failedAt'] ?? $p['canceledAt'] ?? $p['expiredAt'] ?? $p['createdAt'] ?? null), $failed)));
                $this->links->update($link);
            }
        }
    }

    /**
     * Archives the link, so nobody can start a payment, then looks for payments made or still running.
     *
     * @return string the link's status afterwards; 'active' while a payment is in progress
     */
    private function close(PaymentLink $link, #[\SensitiveParameter] string $key): string {
        $archived = $this->mollie->request($key, 'PATCH', '/payment-links/' . $link->getLinkId(), ['archived' => true]);
        $payments = $this->payments($link, $key);
        if ($payments === null) {
            return $this->finish($link, 'closed');
        }
        $paid = $this->paidOne($payments);
        if ($paid !== null) {
            return $this->settle($link, $paid);
        }
        if ($archived['status'] !== 200) {
            throw $this->mollie->unavailable('HTTP ' . $archived['status'] . ' for archiving a link');
        }
        foreach ($payments as $payment) {
            if (self::mayStillBePaid($payment)) {
                $link->setUrl(null);
                $this->links->update($link);
                return 'active';
            }
        }
        return $this->finish($link, 'closed');
    }

    /** @return array[]|null the link's payments, null if Mollie no longer knows the link */
    private function payments(PaymentLink $link, #[\SensitiveParameter] string $key): ?array {
        $answer = $this->mollie->request($key, 'GET', '/payment-links/' . $link->getLinkId() . '/payments?limit=250');
        if ($answer['status'] === 404) {
            return null;
        }
        $payments = $answer['data']['_embedded']['payments'] ?? null;
        if ($answer['status'] !== 200 || !is_array($payments)) {
            throw $this->mollie->unavailable('HTTP ' . $answer['status'] . ' for the payments of a link');
        }
        return $payments;
    }

    /** A failed payment is not always final: Mollie lets the person try again until the payment expires. */
    private static function mayStillBePaid(array $payment): bool {
        $status = $payment['status'] ?? null;
        return in_array($status, self::IN_PROGRESS, true)
            || ($status === 'failed' && strtotime((string)($payment['createdAt'] ?? '')) > time() - self::RETRY_SECONDS);
    }

    private function paidOne(array $payments): ?array {
        foreach ($payments as $payment) {
            if (($payment['status'] ?? null) === 'paid') {
                return $payment;
            }
        }
        return null;
    }

    /** Books a payment if the fee is still unpaid and exactly this amount was paid. @return string the link's status */
    private function settle(PaymentLink $link, array $payment): string {
        $clubId = $link->getClubId();
        return $this->locked($clubId, function () use ($link, $payment, $clubId): string {
            $current = $this->links->findInClub($link->getId(), $clubId);
            if ($current->getStatus() !== 'active') {
                return $current->getStatus(); // the job and "check now" at the same time
            }
            $fee = $this->feeOf($link);
            $matches = $fee !== null && $this->matches($link, $fee)
                && ($payment['amount'] ?? null) == $this->amount($link->getAmountCents());
            $booked = $matches && $this->fees->markPaidInClub($clubId, [$link->getFeeId()], self::storedTime($payment['paidAt'] ?? null, Clock::nowOf($this->clock)->getTimezone()), self::PAYABLE) === 1;
            $current->setStatus($booked ? 'paid' : 'unexpected');
            $current->setPaymentId((string)($payment['id'] ?? ''));
            $this->links->update($current);
            $this->auditLog?->record($clubId, 'fee', $link->getFeeId(), $booked ? 'payment_received' : 'payment_unexpected', [
                'paymentId' => $current->getPaymentId(),
                'amount' => $link->getAmountCents() / 100,
            ]);
            return $current->getStatus();
        });
    }

    private function finish(PaymentLink $link, string $status): string {
        return $this->locked($link->getClubId(), function () use ($link, $status): string {
            $current = $this->links->findInClub($link->getId(), $link->getClubId());
            if ($current->getStatus() === 'active') {
                $current->setStatus($status);
                $this->links->update($current);
            }
            return $current->getStatus();
        });
    }

    /** The fee's existing link if it can be sent again; an outdated one is closed first. */
    private function reusable(?PaymentLink $link, Fee $fee, #[\SensitiveParameter] string $key): ?PaymentLink {
        if ($link === null) {
            return null;
        }
        if ($link->getLinkId() === null) {
            throw new ValidationException($this->l->t('The link is still being created. Please try again later.'));
        }
        if ($link->getUrl() !== null && $this->matches($link, $fee)) {
            return $link;
        }
        if ($this->close($link, $key) !== 'closed') {
            throw new ValidationException($this->l->t('a payment is in progress or was just made with an earlier link'));
        }
        return null;
    }

    /** Reserves the fee first, so a SEPA export at the same moment already leaves it out. */
    private function create(Club $club, Fee $fee, #[\SensitiveParameter] string $key): PaymentLink {
        $clubId = $club->getId();
        $link = $this->locked($clubId, function () use ($clubId, $fee): PaymentLink {
            $current = $this->fees->findInClub($fee->getId(), $clubId);
            if (!in_array($current->getStatus(), self::PAYABLE, true) || self::cents($current) !== self::cents($fee)
                || isset($this->activeByFee($clubId)[$fee->getId()])) {
                throw new ValidationException($this->l->t('the fee was changed in the meantime'));
            }
            $link = new PaymentLink();
            $link->setClubId($clubId);
            $link->setFeeId($fee->getId());
            $link->setAmountCents(self::cents($fee));
            $link->setStatus('active');
            $link->setCreatedAt(gmdate('Y-m-d H:i:s'));
            $link->setCheckedAt(gmdate('Y-m-d H:i:s'));
            return $this->links->insert($link);
        });
        try {
            $answer = $this->mollie->request($key, 'POST', '/payment-links', [
                // no name and no fee text (it can contain one): Mollie does not need them
                'description' => mb_substr($this->doc->t('Fee no. %1$s – %2$s', [$fee->getId(), $club->getName()]), 0, 255),
                'amount' => $this->amount($link->getAmountCents()),
                'reusable' => false,
            ]);
            $id = $answer['data']['id'] ?? null;
            $url = $answer['data']['_links']['paymentLink']['href'] ?? null;
            if ($answer['status'] !== 201 || !is_string($id) || preg_match('/^pl_\w+$/D', $id) !== 1
                || !is_string($url) || !str_starts_with($url, 'https://') || strlen($url) > 500) {
                throw $this->mollie->unavailable('HTTP ' . $answer['status'] . ' for creating a link');
            }
        } catch (\Throwable $e) {
            // a link Mollie may have created after all is harmless, nobody got its address
            $this->links->delete($link);
            throw $e;
        }
        $link->setLinkId($id);
        $link->setUrl($url);
        $link->setProfileId($answer['data']['profileId'] ?? null);
        $link->setKeyMode($answer['data']['mode'] ?? null);
        return $this->links->update($link);
    }

    /** @return array<int, array{feeId: int, name: string, amount: float, dueDate: string, description: ?string, reason: ?string, link: ?array, fee: Fee, payer: ?Member}> by fee id */
    private function candidates(int $clubId): array {
        $members = [];
        foreach ($this->members->findByClub($clubId) as $m) {
            $members[$m->getId()] = $m;
        }
        $active = $this->activeByFee($clubId);
        $rows = [];
        foreach ($this->fees->findByStatusesInClub(self::PAYABLE, $clubId) as $fee) {
            $member = $members[$fee->getMemberId()] ?? null;
            $payer = $member === null ? null : $members[FeePayer::of($member->getId(), $members)];
            $reason = match (true) {
                $member === null => $this->l->t('no longer a member of this club'),
                $member->getDeactivated() => $this->l->t('member deactivated'),
                $member->getDeceased() || $payer->getDeceased() => $this->l->t('deceased'),
                self::cents($fee) <= 0 => $this->l->t('amount is zero or negative'),
                !$this->mail->isUsable((string)$payer->getEmail()) => $this->l->t('no email address recorded'),
                default => null,
            };
            $link = $active[$fee->getId()] ?? null;
            $rows[$fee->getId()] = [
                'feeId' => $fee->getId(),
                'name' => $member?->getFullName() ?? ($fee->getMemberName() ?: $this->l->t('Person #%s', [$fee->getMemberId()])),
                'amount' => (float)$fee->getAmount(),
                'dueDate' => substr((string)$fee->getDueDate(), 0, 10),
                'description' => $fee->getDescription(),
                'reason' => $reason,
                'link' => $link === null ? null : ['id' => $link->getId(), 'url' => $link->getUrl(), 'createdAt' => $link->getCreatedAt(),
                    'failedAt' => $link->getFailedAt() === null ? null : str_replace(' ', 'T', $link->getFailedAt()) . 'Z'],
                'fee' => $fee,
                'payer' => $payer,
            ];
        }
        return $rows;
    }

    /** @return array<string|array{text: string, url: string}> */
    private function paragraphs(Club $club, Member $payer, array $rows): array {
        $out = [Greeting::of($payer, $this->doc), $this->doc->t('You can pay the following online:')];
        foreach ($rows as $row) {
            $text = trim((string)$row['description']) ?: $this->doc->t('Membership fee %s', [substr($row['dueDate'], 0, 4)]);
            if ($row['fee']->getMemberId() !== $payer->getId()) {
                $text .= ' (' . $row['name'] . ')';
            }
            $out[] = $this->doc->t('%1$s: %2$s, due on %3$s', [$text, Formats::money($this->doc, $row['amount']), Formats::date($this->doc, $row['dueDate'])]);
            $out[] = ['text' => $this->doc->t('Pay online now'), 'url' => $row['url']];
        }
        $out[] = $this->doc->t('If your payment doesn’t go through, you can use the same link to try again.');
        $out[] = $this->doc->t('The payment is handled by Mollie. If you have already paid, please ignore this email.');
        $out[] = $this->doc->t('Kind regards

The board
%s', [$club->getName()]);
        return $out;
    }

    private function matches(PaymentLink $link, Fee $fee): bool {
        return in_array($fee->getStatus(), self::PAYABLE, true) && self::cents($fee) === $link->getAmountCents();
    }

    private function feeOf(PaymentLink $link): ?Fee {
        try {
            return $this->fees->findInClub($link->getFeeId(), $link->getClubId());
        } catch (DoesNotExistException) {
            return null;
        }
    }

    /** @return array<int, PaymentLink> */
    private function activeByFee(int $clubId): array {
        $out = [];
        foreach ($this->links->findByStatusInClub('active', $clubId) as $link) {
            $out[$link->getFeeId()] = $link;
        }
        return $out;
    }

    private function find(int $clubId, int $id, string $status): PaymentLink {
        try {
            $link = $this->links->findInClub($id, $clubId);
        } catch (DoesNotExistException) {
            $link = null;
        }
        if ($link === null || $link->getStatus() !== $status) {
            throw new NotFoundException($this->l->t('Payment link not found'));
        }
        return $link;
    }

    private function key(int $clubId): string {
        return $this->keys->keyFor($clubId)
            ?? throw new ValidationException($this->l->t('No Mollie API key is set for this club (“Club” tab)'));
    }

    private function dropAbandoned(PaymentLink $link): void {
        if ($link->getCreatedAt() < gmdate('Y-m-d H:i:s', time() - self::RESERVATION_SECONDS)) {
            $this->links->delete($link);
        }
    }

    /** Moves the link to the end of the queue; a fresh copy, so nothing decided above is overwritten. */
    private function touch(PaymentLink $link): void {
        try {
            $current = $this->links->findInClub($link->getId(), $link->getClubId());
            $current->setCheckedAt(gmdate('Y-m-d H:i:s'));
            $this->links->update($current);
        } catch (DoesNotExistException) {
            // an abandoned reservation that was just removed
        }
    }

    private function locked(int $clubId, callable $action): mixed {
        $this->db->beginTransaction();
        try {
            $this->clubs->lockForUpdate($clubId);
            $result = $action();
            $this->db->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private static function cents(Fee $fee): int {
        return (int)round((float)$fee->getAmount() * 100);
    }

    /** @return array{currency: string, value: string} as Mollie writes amounts */
    private function amount(int $cents): array {
        return ['currency' => 'EUR', 'value' => number_format($cents / 100, 2, '.', '')];
    }

    private static function storedTime(?string $time, \DateTimeZone $zone = new \DateTimeZone('UTC')): string {
        try {
            $time = new \DateTimeImmutable($time ?? 'now');
        } catch (\Exception) {
            $time = new \DateTimeImmutable();
        }
        return $time->setTimezone($zone)->format('Y-m-d H:i:s');
    }
}
