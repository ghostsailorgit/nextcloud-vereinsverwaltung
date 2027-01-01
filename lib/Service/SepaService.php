<?php
/**
 * SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-only
 */
namespace OCA\Verein\Service;

use OCA\Verein\Db\ClubAccount;
use OCA\Verein\Db\ClubGroupMapper;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\FeeRateMapper;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\Formats;
use OCA\Verein\L10n\SourceL10n;
use OCP\IL10N;
use OCA\Verein\L10n\DocumentL10n;

/**
 * Service for generating SEPA-XML files for direct debit
 * Based on SEPA pain.008.001.02 (default) or pain.008.001.08 (#90, FORMATS)
 *
 * Works for one club at a time: the creditor (name, IBAN, BIC, creditor ID)
 * comes from one of the club's bank accounts, the debtors from the club's
 * open fees, and each debtor's mandate (reference + signature date) from
 * their membership in that club.
 */
class SepaService {
    private IL10N $l;
    private IL10N $doc;

    public function __construct(
        private FeeMapper $feeMapper,
        private MemberMapper $memberMapper,
        private ClubMapper $clubMapper,
        private ClubService $clubService,
        private ?Clock $clock = null,
        ?IL10N $l10n = null,
        ?DocumentL10n $documentL10n = null,
        private ?FeeRateMapper $feeRates = null,
        private ?ClubGroupMapper $groups = null,
        private ?\OCP\IDBConnection $db = null,
        private ?\OCA\Verein\Db\SepaRunMapper $runs = null,
        private ?\OCA\Verein\Db\PaymentLinkMapper $paymentLinks = null,
        private ?AuditLogService $auditLog = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
        $this->doc = $documentL10n?->get() ?? $this->l;
        $this->validation = new ValidationService($l10n);
    }

    /** Characters the EPC allows in SEPA text fields (Latin character set of the SEPA rulebooks). */
    private const TEXT_ALLOWED = "/[^A-Za-z0-9\\/\\-?:().,'+ ]/";
    /** Identifiers (mandate reference) additionally must not start or end with "/" or contain "//". */
    private const ID_PATTERN = "#^(?!/)(?!.*//)[A-Za-z0-9/\\-?:().,'+ ]{1,35}(?<!/)$#";
    private const BIC_PATTERN = '/^[A-Z]{6}[A-Z2-9][A-NP-Z0-9]([A-Z0-9]{3})?$/';
    /** Business days (TARGET2) between today and the requested collection date: CORE needs D-1, banks often more. */
    private const LEAD_DAYS = 5;
    /**
     * Fees due up to this many calendar days after the earliest collection date are collected on their due date
     * (own payment block); later ones stay open for a later export - banks do not take collections far ahead.
     */
    private const MAX_DAYS_AHEAD = 14;

    /** File formats: the format => its XML namespace. The older one stays the default until banks drop it (#90). */
    public const FORMAT_DEFAULT = 'pain.008.001.02';
    public const FORMATS = [
        'pain.008.001.02' => 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.02',
        'pain.008.001.08' => 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.08',
    ];

    private const BOOKING_FEE = 'fee';
    private const BOOKING_GROUP = 'group';
    private const BOOKING_ADMISSION = 'admission';
    private const BOOKING_OTHER = 'other';

    private ValidationService $validation;

    /**
     * Generate SEPA-XML for all open fees of a club
     *
     * @param int|null $accountId Club bank account to collect on (default account if null)
     * @param string|null $collectionDate requested collection date (Y-m-d), see collectFees(); null = the earliest possible
     * @param string $format one of the keys of FORMATS
     * @return array{xml: string, skippedCount: int, feeIds: int[]} XML, number of fees left out and ids of the fees in the file
     *   (no IBAN / no signed mandate / invalid data) - see previewSepaExport() for who and why
     */
    public function generateSepaXml(int $clubId, ?int $accountId = null, ?string $collectionDate = null, string $format = self::FORMAT_DEFAULT): array {
        if (!isset(self::FORMATS[$format])) {
            throw new ValidationException($this->l->t('Unknown file format'));
        }
        $club = $this->clubMapper->find($clubId);
        $account = $this->clubService->resolveAccount($clubId, $accountId);
        if (trim((string)$account->getCreditorId()) === '') {
            throw new ValidationException($this->l->t('No creditor ID is set for the bank account (“Club” tab)'));
        }
        if (!$this->validation->validateCreditorId(self::compact($account->getCreditorId()))) {
            throw new ValidationException($this->l->t('The creditor ID of the bank account is invalid (“Club” tab)'));
        }
        if (!$this->validation->validateIBAN(self::compact($account->getIban()))) {
            throw new ValidationException($this->l->t('The IBAN of the bank account is invalid (“Club” tab)'));
        }
        $bic = self::compact($account->getBic());
        if ($bic !== '' && !preg_match(self::BIC_PATTERN, $bic)) {
            throw new ValidationException($this->l->t('The BIC of the bank account is invalid (“Club” tab)'));
        }

        $collected = $this->collectFees($clubId, $collectionDate);

        if (empty($collected['transactions'])) {
            if (!empty($collected['skipped'])) {
                $names = implode(', ', array_map(
                    fn($s) => $s['memberName'] . ' (' . $s['reason'] . ')',
                    $collected['skipped']
                ));
                throw new ValidationException($this->l->t('No fee can be exported. Not included: %s', [$names]));
            }
            throw new ValidationException($this->l->t('No unpaid or overdue fees for the SEPA export'));
        }

        $msgId = $this->newMsgId($clubId);
        return [
            'xml' => $this->buildSepaXml(
                $clubId,
                $club->getName(),
                $account,
                $collected['totalCents'],
                $collected['transactions'],
                $msgId,
                $format
            ),
            'skippedCount' => count($collected['skipped']),
            'feeIds' => array_merge(...array_column($collected['transactions'], 'feeIds')),
            'bookings' => $collected['bookings'],
            'msgId' => $msgId,
            'totalCents' => $collected['totalCents'],
            'collectionDate' => min(array_column($collected['transactions'], 'collectionDate')),
        ];
    }

    /**
     * Creates the SEPA file and records it as a collection: its fees move to the status "collecting" (im Einzug),
     * so another export - a second click, a second treasurer, a download repeated days later - cannot contain them
     * again and the bank would not collect twice. All in one transaction with the club locked; if a fee changed in
     * between, nothing is recorded and the export is refused.
     *
     * @return array{xml: string, skippedCount: int, feeIds: int[], bookings: array, msgId: string, totalCents: int, collectionDate: string, runId: ?int}
     * @throws ValidationException
     */
    public function export(int $clubId, ?int $accountId, ?string $collectionDate, ?string $byUser, string $format = self::FORMAT_DEFAULT): array {
        if ($this->db === null || $this->runs === null) {
            return $this->generateSepaXml($clubId, $accountId, $collectionDate, $format) + ['runId' => null];
        }
        $this->db->beginTransaction();
        try {
            $this->clubMapper->lockForUpdate($clubId);
            $result = $this->generateSepaXml($clubId, $accountId, $collectionDate, $format);
            $now = date('Y-m-d H:i:s');
            $moved = $this->feeMapper->moveStatusInClub($clubId, $result['feeIds'], ['open', 'overdue'], 'collecting', $now);
            if ($moved !== count(array_unique($result['feeIds']))) {
                throw new ValidationException($this->l->t('Some fees changed while the file was being created. Please create the SEPA file again.'));
            }
            $run = new \OCA\Verein\Db\SepaRun();
            $run->setClubId($clubId);
            $run->setMsgId($result['msgId']);
            $run->setCollectionDate($result['collectionDate']);
            $run->setFeeIds(json_encode(array_values($result['feeIds'])));
            $run->setBookings(json_encode($result['bookings']));
            $run->setFeeCount(count($result['feeIds']));
            $run->setTotalCents($result['totalCents']);
            $run->setCreatedBy($byUser);
            $run->setCreatedAt($now);
            $run = $this->runs->insert($run);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        $result['runId'] = $run->getId();
        return $result;
    }

    /**
     * The club's latest collections, newest first, each with how many of its fees are still "collecting".
     *
     * @return array<int, array<string, mixed>>
     */
    public function collections(int $clubId): array {
        $collecting = [];
        foreach ($this->feeMapper->findByStatusesInClub(['collecting'], $clubId) as $fee) {
            $collecting[$fee->getId()] = true;
        }
        // a fee set unpaid again and collected in a later file belongs to that later collection only
        $taken = [];
        $out = [];
        foreach ($this->runs?->findByClub($clubId) ?? [] as $run) {
            $own = array_filter($run->getFeeIdList(), fn (int $id) => isset($collecting[$id]) && !isset($taken[$id]));
            foreach ($run->getFeeIdList() as $id) {
                $taken[$id] = true;
            }
            $out[] = $run->jsonSerialize() + ['stillCollecting' => count($own)];
        }
        return $out;
    }

    /**
     * Ends a collection: its fees still "collecting" become paid (the money arrived) or open again (the file was not
     * submitted or the bank rejected it - a later export then contains them again).
     *
     * @return int number of fees changed
     * @throws \OCA\Verein\Exception\NotFoundException
     */
    public function closeCollection(int $clubId, int $runId, bool $paid): int {
        try {
            $run = $this->runs?->findInClub($runId, $clubId);
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            $run = null;
        }
        if ($run === null) {
            throw new \OCA\Verein\Exception\NotFoundException($this->l->t('Collection not found'));
        }
        // only what is still in this collection: a fee set unpaid and collected again in a later file is that one's
        $later = [];
        foreach ($this->runs->findNewerInClub($clubId, $runId) as $newer) {
            foreach ($newer->getFeeIdList() as $id) {
                $later[$id] = true;
            }
        }
        $ids = array_values(array_filter($run->getFeeIdList(), fn (int $id) => !isset($later[$id])));
        if ($ids === []) {
            return 0;
        }
        $changed = $paid
            ? $this->feeMapper->markPaidInClub($clubId, $ids, Clock::nowOf($this->clock)->format('Y-m-d H:i:s'), ['collecting'])
            : $this->feeMapper->moveStatusInClub($clubId, $ids, ['collecting'], 'open', date('Y-m-d H:i:s'));
        if ($changed > 0) {
            $this->auditLog?->record($clubId, 'fee', 0, $paid ? 'collection_paid' : 'collection_reopened', ['count' => $changed]);
        }
        return $changed;
    }

    /** Unique per file: banks reject a message id they have already seen. */
    private function newMsgId(int $clubId): string {
        return substr('VEREIN-' . $clubId . '-' . Clock::nowOf($this->clock)->format('YmdHis') . '-' . bin2hex(random_bytes(2)), 0, 32);
    }

    /**
     * Preview SEPA export without generating XML
     */
    public function previewSepaExport(int $clubId, ?int $accountId = null, ?string $collectionDate = null): array {
        $club = $this->clubMapper->find($clubId);
        $account = $this->clubService->resolveAccount($clubId, $accountId);
        $collected = $this->collectFees($clubId, $collectionDate);

        return [
            'creditorName' => $club->getName(),
            'creditorIban' => $account->getIban(),
            'creditorBic' => $account->getBic(),
            'creditorId' => $account->getCreditorId(),
            'collectionDate' => $collected['earliestDate'],
            // the earliest date the club could ask for (the default when none is chosen)
            'earliestPossibleDate' => $this->collectionDate(),
            'totalAmount' => $collected['totalCents'] / 100,
            'transactionCount' => count($collected['transactions']),
            'transactions' => array_map(function (array $t) {
                unset($t['cents']);
                return $t;
            }, $collected['transactions']),
            'bookings' => $collected['bookings'],
            'skipped' => $collected['skipped']
        ];
    }

    /**
     * What the collection is made up of, for splitting its one credit on the bank statement in the bookkeeping: the same
     * fees as the file, per collection date, type of fee and fee category. No names, so it can be passed on.
     *
     * @return array{headers: string[], data: array<int, array<int, string|int>>}
     * @throws ValidationException if nothing can be collected
     */
    public function bookingSummary(int $clubId, ?string $collectionDate = null): array {
        $bookings = $this->collectFees($clubId, $collectionDate)['bookings'];
        if ($bookings === []) {
            throw new ValidationException($this->l->t('No unpaid or overdue fees for the SEPA export'));
        }
        $labels = [
            self::BOOKING_FEE => $this->l->t('Membership fee'),
            self::BOOKING_GROUP => $this->l->t('Group fee'),
            self::BOOKING_ADMISSION => $this->l->t('Admission fee'),
            self::BOOKING_OTHER => $this->l->t('Other fee'),
        ];
        return [
            'headers' => [$this->l->t('Collection date'), $this->l->t('Type of fee'), $this->l->t('Fee category'), $this->l->t('Number of fees'), $this->l->t('Amount')],
            'data' => array_map(fn (array $b) => [
                Formats::date($this->l, $b['collectionDate']),
                $labels[$b['kind']],
                $b['category'],
                $b['count'],
                // decimal comma: the file is semicolon-separated, a spreadsheet would read 60.50 as a date or as text
                number_format($b['cents'] / 100, 2, ',', ''),
            ], $bookings),
        ];
    }

    /**
     * Collect all fees of the club that still need to be debited (open and
     * overdue - overdue is a manually-set status, not an automatic
     * transition, so it still represents money owed that hasn't been
     * debited yet).
     *
     * A fee can only be debited if the member has a valid IBAN and a signed
     * mandate (signature date on their membership) and the data fits what
     * the banks accept. The others are returned in 'skipped' with the
     * reason, so callers can tell the user instead of silently dropping
     * them - a single bad record would otherwise make the bank reject the
     * whole file.
     *
     * A fee is never collected before it is due: if its due date is after the
     * earliest possible collection date, it is collected on its due date (or the
     * next TARGET2 day), as long as that is at most MAX_DAYS_AHEAD days later;
     * fees due even later are skipped as "not due yet".
     *
     * A requested collection date (e.g. the one an advance notice to the members named) replaces the earliest possible
     * one; it may not be earlier than that and is moved to the next TARGET2 day if needed.
     *
     * @return array{transactions: array, bookings: array, skipped: array, totalCents: int, earliestDate: string}
     * @throws ValidationException for a requested date that is unreadable, too early or more than a year ahead
     */
    private function collectFees(int $clubId, ?string $requestedDate = null): array {
        $totalCents = 0;
        $transactions = [];
        $skipped = [];
        $today = Clock::todayOf($this->clock);
        $earliest = $this->collectionDate();
        $requestedDate = trim((string)$requestedDate);
        if ($requestedDate !== '') {
            if (!self::isDate($requestedDate)) {
                throw new ValidationException($this->l->t('The collection date is invalid'));
            }
            if ($requestedDate < $earliest) {
                throw new ValidationException($this->l->t('The collection date must be on or after %s (banks need a few business days)', [Formats::date($this->l, $earliest)]));
            }
            if ($requestedDate > (new \DateTimeImmutable($today))->modify('+1 year')->format('Y-m-d')) {
                throw new ValidationException($this->l->t('The collection date may be at most one year ahead'));
            }
            $earliest = self::targetDayFrom($requestedDate);
        }
        $latestDue = (new \DateTimeImmutable($earliest))->modify('+' . self::MAX_DAYS_AHEAD . ' days')->format('Y-m-d');

        // the club's members with their membership in two queries, instead of two queries per fee
        $clubMembers = [];
        foreach ($this->memberMapper->findByClub($clubId) as $m) {
            $clubMembers[$m->getId()] = $m;
        }

        // payers with someone to pay for: their debits are combined per collection date
        $payers = [];
        foreach ($clubMembers as $id => $m) {
            if (FeePayer::of($id, $clubMembers) !== $id) {
                $payers[FeePayer::of($id, $clubMembers)] = true;
            }
        }
        $bundles = [];

        $rateNames = [];
        $defaultRateName = '';
        foreach ($this->feeRates?->findByClub($clubId) ?? [] as $rate) {
            $rateNames[$rate->getId()] = (string)$rate->getName();
            if ($rate->getIsDefault()) {
                $defaultRateName = (string)$rate->getName();
            }
        }
        $groupNames = [];
        foreach ($this->groups?->findByClub($clubId) ?? [] as $group) {
            $groupNames[$group->getId()] = $group->getName();
        }
        $bookings = [];
        $linked = $this->paymentLinks?->activeFeeIds($clubId) ?? [];

        foreach ($this->feeMapper->findByStatusesInClub(['open', 'overdue'], $clubId) as $fee) {
            $member = $clubMembers[$fee->getMemberId()] ?? null;
            $membership = $member?->getMembership();
            if ($member === null) {
                // removed from the club: the fee stays on record but is not collected (the person may no longer exist)
                $skipped[] = [
                    'memberName' => $fee->getMemberName() ?: $this->l->t('Person #%s', [$fee->getMemberId()]),
                    'amount' => $fee->getAmount(),
                    'dueDate' => $fee->getDueDate(),
                    'reason' => $this->l->t('no longer a member of this club'),
                ];
                continue;
            }

            // account and mandate are those of whoever pays
            $debtorId = FeePayer::of($member->getId(), $clubMembers);
            $debtor = $clubMembers[$debtorId];
            $debtorMembership = $debtor->getMembership();
            $iban = self::compact($debtor->getIban());
            $bic = self::compact($debtor->getBic());
            $cents = (int)round(((float)$fee->getAmount()) * 100);
            $mandateDate = $debtorMembership !== null ? substr(trim((string)$debtorMembership->getMandateDate()), 0, 10) : '';
            if ($mandateDate === '' && $debtorMembership !== null && $debtorMembership->getMandateOnPaper()) {
                // the mandate is part of the paper membership application, so it dates from joining
                $mandateDate = substr(trim((string)$debtorMembership->getJoinDate()), 0, 10);
            }
            // missing or unreadable due date: collect as soon as possible, as before
            $due = substr(trim((string)$fee->getDueDate()), 0, 10);
            $collectionDate = (self::isDate($due) && $due > $earliest) ? self::targetDayFrom($due) : $earliest;

            $reason = null;
            if (isset($linked[$fee->getId()])) {
                // it could be paid at any moment, the member would pay twice
                $reason = $this->l->t('has an active payment link');
            } elseif ($membership !== null && $membership->getDeactivated()) {
                $reason = $this->l->t('member deactivated');
            } elseif ($debtor->getDeceased()) {
                // the mandate ends with the account holder's death; heirs need a new one
                $reason = $this->l->t('the account holder has died, the mandate is no longer valid');
            } elseif ($cents <= 0) {
                $reason = $this->l->t('amount is zero or negative');
            } elseif ($iban === '') {
                $reason = $this->l->t('no IBAN recorded');
            } elseif (!$this->validation->validateIBAN($iban)) {
                $reason = $this->l->t('IBAN is invalid');
            } elseif ($bic !== '' && !preg_match(self::BIC_PATTERN, $bic)) {
                $reason = $this->l->t('BIC is invalid');
            } elseif ($debtorMembership === null || $mandateDate === '') {
                $reason = $this->l->t('no signed SEPA mandate recorded');
            } elseif (!self::isDate($mandateDate)) {
                $reason = $this->l->t('date of signature of the mandate is invalid');
            } elseif ($mandateDate > $today) {
                $reason = $this->l->t('date of signature of the mandate is in the future');
            } elseif (!preg_match(self::ID_PATTERN, $debtorMembership->getEffectiveMandateReference())) {
                $reason = $this->l->t('mandate reference contains characters not allowed in SEPA (max. 35 letters, digits and simple special characters)');
            } elseif ($due > $latestDue && self::isDate($due)) {
                $reason = $this->l->t('not due yet');
            }

            if ($reason !== null) {
                $skipped[] = [
                    'memberName' => $member->getFullName(),
                    'amount' => $fee->getAmount(),
                    'dueDate' => $fee->getDueDate(),
                    'reason' => $reason
                ];
                continue;
            }

            $totalCents += $cents;
            $period = (string)$fee->getPeriod();
            $kind = $fee->getGroupId() !== null ? self::BOOKING_GROUP
                : ($period === FeePeriod::JOIN ? self::BOOKING_ADMISSION : ($period !== '' ? self::BOOKING_FEE : self::BOOKING_OTHER));
            // a group's fee shows the group, one entered by hand no category, the others the member's (none set = the default one)
            $category = match ($kind) {
                self::BOOKING_GROUP => $groupNames[$fee->getGroupId()] ?? '',
                self::BOOKING_OTHER => '',
                default => $rateNames[(int)$membership?->getFeeRateId()] ?? $defaultRateName,
            };
            $bookingKey = $collectionDate . '|' . $kind . '|' . $category;
            $bookings[$bookingKey] ??= ['collectionDate' => $collectionDate, 'kind' => $kind, 'category' => $category, 'count' => 0, 'cents' => 0];
            $bookings[$bookingKey]['count']++;
            $bookings[$bookingKey]['cents'] += $cents;
            $reference = $this->paymentReference($fee->getDescription(), $fee->getDueDate());
            $owner = $member->getFirstName() ?: $member->getName();
            // one debit per account and day: banks charge per debit
            $bundleKey = $debtorId . '|' . $collectionDate;
            if (isset($bundles[$bundleKey])) {
                $i = $bundles[$bundleKey];
                $transactions[$i]['cents'] += $cents;
                $transactions[$i]['amount'] = $transactions[$i]['cents'] / 100;
                $transactions[$i]['feeIds'][] = $fee->getId();
                $transactions[$i]['references'][$reference] = true;
                $transactions[$i]['forMembers'][$owner] = true;
                continue;
            }
            $bundles[$bundleKey] = count($transactions);
            $transactions[] = [
                'name' => $debtor->getFullName(),
                'memberName' => $debtor->getFullName(),
                'iban' => $iban,
                'bic' => $bic,
                'amount' => $cents / 100,
                'cents' => $cents,
                'dueDate' => $fee->getDueDate(),
                'collectionDate' => $collectionDate,
                'mandateReference' => $debtorMembership->getEffectiveMandateReference(),
                'mandateDate' => $mandateDate,
                'memberId' => $debtorId,
                'hasEmail' => filter_var(trim((string)$debtor->getEmail()), FILTER_VALIDATE_EMAIL) !== false,
                'reference' => $reference,
                'feeId' => $fee->getId(),
                'feeIds' => [$fee->getId()],
                'references' => [$reference => true],
                'forMembers' => [$owner => true],
            ];
        }

        foreach ($transactions as &$t) {
            $names = array_map('strval', array_keys($t['forMembers']));
            $text = implode(', ', array_map('strval', array_keys($t['references'])));
            // a debit covering several people says for whom, on the member's bank statement too
            $t['reference'] = count($names) > 1 ? $this->doc->t('%1$s for %2$s', [$text, implode(', ', $names)]) : $text;
            $t['forMembers'] = count($names) > 1 ? $names : [];
            unset($t['references']);
        }
        unset($t);

        $order = [self::BOOKING_FEE => 0, self::BOOKING_GROUP => 1, self::BOOKING_ADMISSION => 2, self::BOOKING_OTHER => 3];
        $bookings = array_values($bookings);
        usort($bookings, fn (array $a, array $b) => [$a['collectionDate'], $order[$a['kind']], $a['category']] <=> [$b['collectionDate'], $order[$b['kind']], $b['category']]);

        return ['transactions' => $transactions, 'bookings' => $bookings, 'skipped' => $skipped, 'totalCents' => $totalCents, 'earliestDate' => $earliest];
    }

    private function paymentReference(?string $description, string $dueDate): string {
        $description = trim((string)$description);
        if ($description !== '') {
            return $description;
        }
        $year = substr($dueDate, 0, 4);
        return $this->doc->t('Membership fee %s', [ctype_digit($year) ? $year : Clock::nowOf($this->clock)->format('Y')]);
    }

    /** IBAN, BIC and creditor ID as the bank expects them: no spaces, upper case. */
    private static function compact(?string $value): string {
        return strtoupper((string)preg_replace('/\s+/', '', (string)$value));
    }

    private static function isDate(string $value): bool {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    /**
     * Requested collection date: LEAD_DAYS TARGET2 business days from today (no weekends,
     * New Year, Good Friday, Easter Monday, 1 May, 25/26 December) - banks reject or
     * shift a date on which no settlement takes place.
     */
    private function collectionDate(): string {
        $day = new \DateTimeImmutable(Clock::todayOf($this->clock));
        for ($left = self::LEAD_DAYS; $left > 0;) {
            $day = $day->modify('+1 day');
            if (self::isTargetDay($day)) {
                $left--;
            }
        }
        return $day->format('Y-m-d');
    }

    /** The given date if it is a TARGET2 business day, otherwise the next one. */
    private static function targetDayFrom(string $date): string {
        $day = new \DateTimeImmutable($date);
        while (!self::isTargetDay($day)) {
            $day = $day->modify('+1 day');
        }
        return $day->format('Y-m-d');
    }

    private static function isTargetDay(\DateTimeImmutable $day): bool {
        if ((int)$day->format('N') >= 6) {
            return false;
        }
        $md = $day->format('m-d');
        if (in_array($md, ['01-01', '05-01', '12-25', '12-26'], true)) {
            return false;
        }
        $easter = self::easterSunday((int)$day->format('Y'));
        $date = $day->format('Y-m-d');
        return $date !== $easter->modify('-2 days')->format('Y-m-d')
            && $date !== $easter->modify('+1 day')->format('Y-m-d');
    }

    /** Gregorian Easter Sunday (anonymous Gregorian algorithm; no dependency on ext-calendar). */
    private static function easterSunday(int $year): \DateTimeImmutable {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $dayOfMonth = (($h + $l - 7 * $m + 114) % 31) + 1;
        return new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $dayOfMonth));
    }

    /**
     * BIC element, or the SEPA-conformant "not provided" marker: within the
     * SEPA area the BIC is optional (IBAN-only).
     */
    private function agentXml(string $bic, string $format = self::FORMAT_DEFAULT): string {
        if ($bic === '') {
            return '<FinInstnId><Othr><Id>NOTPROVIDED</Id></Othr></FinInstnId>';
        }
        // pain.008.001.08 calls the element BICFI
        $tag = $format === 'pain.008.001.02' ? 'BIC' : 'BICFI';
        return '<FinInstnId><' . $tag . '>' . htmlspecialchars($bic, ENT_XML1) . '</' . $tag . '></FinInstnId>';
    }

    /**
     * Free text (names, remittance information) in the Latin character set of the
     * SEPA rulebooks, 70 / 140 characters: umlauts are written out (ä -> ae, ß -> ss),
     * other accents dropped, "&" becomes "+", anything else a space. Banks reject
     * files with other characters or convert them unpredictably.
     */
    private function text(string $value, int $max = 70, string $fallback = '-'): string {
        $value = strtr($value, [
            'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', '&' => '+',
        ]);
        if (class_exists(\Transliterator::class)) {
            $ascii = \Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($value);
            if (is_string($ascii)) {
                $value = $ascii;
            }
        }
        $value = trim((string)preg_replace('/\s+/', ' ', (string)preg_replace(self::TEXT_ALLOWED, ' ', $value)));
        $value = rtrim(substr($value, 0, $max));
        return htmlspecialchars($value !== '' ? $value : $fallback, ENT_XML1);
    }

    private static function amount(int $cents): string {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    /**
     * Build SEPA-XML content (pain.008.001.02 or pain.008.001.08, see FORMATS; no postal address is written, none is
     * needed for domestic and SEPA debits)
     */
    private function buildSepaXml(
        int $clubId,
        string $creditorName,
        ClubAccount $account,
        int $totalCents,
        array $transactions,
        string $msgId,
        string $format = self::FORMAT_DEFAULT
    ): string {
        $now = Clock::nowOf($this->clock);
        $creationDateTime = $now->format('Y-m-d\TH:i:s');
        $count = count($transactions);
        $total = self::amount($totalCents);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<Document xmlns="' . self::FORMATS[$format] . '" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">' . "\n";
        $xml .= '  <CstmrDrctDbtInitn>' . "\n";

        // Group Header
        $xml .= '    <GrpHdr>' . "\n";
        $xml .= '      <MsgId>' . $msgId . '</MsgId>' . "\n";
        $xml .= '      <CreDtTm>' . $creationDateTime . '</CreDtTm>' . "\n";
        $xml .= '      <NbOfTxs>' . $count . '</NbOfTxs>' . "\n";
        $xml .= '      <CtrlSum>' . $total . '</CtrlSum>' . "\n";
        $xml .= '      <InitgPty><Nm>' . $this->text($creditorName) . '</Nm></InitgPty>' . "\n";
        $xml .= '    </GrpHdr>' . "\n";

        // One payment block per collection date (fees due later are collected on their due date)
        $groups = [];
        foreach ($transactions as $txn) {
            $groups[$txn['collectionDate']][] = $txn;
        }
        ksort($groups);
        $n = 0;
        foreach ($groups as $collectionDate => $group) {
            $groupCents = array_sum(array_column($group, 'cents'));
            $xml .= '    <PmtInf>' . "\n";
            $xml .= '      <PmtInfId>' . $msgId . '-' . (++$n) . '</PmtInfId>' . "\n";
            $xml .= '      <PmtMtd>DD</PmtMtd>' . "\n";
            $xml .= '      <BtchBookg>true</BtchBookg>' . "\n";
            $xml .= '      <NbOfTxs>' . count($group) . '</NbOfTxs>' . "\n";
            $xml .= '      <CtrlSum>' . self::amount($groupCents) . '</CtrlSum>' . "\n";
            // RCUR for all: since the SEPA Core rulebook 2016 the FRST marker is optional
            $xml .= '      <PmtTpInf><SvcLvl><Cd>SEPA</Cd></SvcLvl><LclInstrm><Cd>CORE</Cd></LclInstrm><SeqTp>RCUR</SeqTp></PmtTpInf>' . "\n";
            $xml .= '      <ReqdColltnDt>' . $collectionDate . '</ReqdColltnDt>' . "\n";

            // Creditor
            $xml .= '      <Cdtr><Nm>' . $this->text($creditorName) . '</Nm></Cdtr>' . "\n";
            $xml .= '      <CdtrAcct><Id><IBAN>' . htmlspecialchars(self::compact($account->getIban()), ENT_XML1) . '</IBAN></Id></CdtrAcct>' . "\n";
            $xml .= '      <CdtrAgt>' . $this->agentXml(self::compact($account->getBic()), $format) . '</CdtrAgt>' . "\n";
            // charges shared, the only value the SEPA rulebooks allow
            $xml .= '      <ChrgBr>SLEV</ChrgBr>' . "\n";
            $xml .= '      <CdtrSchmeId><Id><PrvtId><Othr><Id>' . htmlspecialchars(self::compact($account->getCreditorId()), ENT_XML1) . '</Id><SchmeNm><Prtry>SEPA</Prtry></SchmeNm></Othr></PrvtId></Id></CdtrSchmeId>' . "\n";

            foreach ($group as $txn) {
                $xml .= '      <DrctDbtTxInf>' . "\n";
                $xml .= '        <PmtId><EndToEndId>FEE-' . (int)$txn['feeId'] . '</EndToEndId></PmtId>' . "\n";
                $xml .= '        <InstdAmt Ccy="EUR">' . self::amount($txn['cents']) . '</InstdAmt>' . "\n";
                $xml .= '        <DrctDbtTx><MndtRltdInf><MndtId>' . htmlspecialchars($txn['mandateReference'], ENT_XML1) . '</MndtId><DtOfSgntr>' . $txn['mandateDate'] . '</DtOfSgntr></MndtRltdInf></DrctDbtTx>' . "\n";
                $xml .= '        <DbtrAgt>' . $this->agentXml($txn['bic'], $format) . '</DbtrAgt>' . "\n";
                $xml .= '        <Dbtr><Nm>' . $this->text($txn['name']) . '</Nm></Dbtr>' . "\n";
                $xml .= '        <DbtrAcct><Id><IBAN>' . htmlspecialchars($txn['iban'], ENT_XML1) . '</IBAN></Id></DbtrAcct>' . "\n";
                $xml .= '        <RmtInf><Ustrd>' . $this->text($txn['reference'], 140) . '</Ustrd></RmtInf>' . "\n";
                $xml .= '      </DrctDbtTxInf>' . "\n";
            }
            $xml .= '    </PmtInf>' . "\n";
        }
        $xml .= '  </CstmrDrctDbtInitn>' . "\n";
        $xml .= '</Document>';

        return $xml;
    }
}
