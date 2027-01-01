<?php
/**
 * SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-only
 */
namespace OCA\Verein\Service;

use OCA\Verein\Exception\ConflictException;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\Fee;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\Membership;
use OCA\Verein\Db\MembershipMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCA\Verein\L10n\SourceL10n;
use OCP\IDBConnection;
use OCP\IL10N;

/**
 * Fees belong to one club and one of its members - every operation is scoped
 * to a club, so a fee of another club can never be read or changed through it.
 */
class FeeService {
    private IL10N $l;

    public function __construct(
        private FeeMapper $mapper,
        private MembershipMapper $membershipMapper,
        private ?AuditLogService $auditLog = null,
        private ?Clock $clock = null,
        ?IL10N $l10n = null,
        private ?IDBConnection $db = null,
        private ?ClubMapper $clubs = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    public function findAll(int $clubId): array {
        return $this->mapper->findByClub($clubId);
    }

    public function find(int $clubId, int $id): Fee {
        try {
            return $this->mapper->findInClub($id, $clubId);
        } catch (DoesNotExistException $e) {
            throw new NotFoundException($this->l->t('Fee not found'));
        }
    }

    public function create(
        int $clubId,
        int $memberId,
        float $amount,
        string $status,
        string $dueDate,
        ?string $description = null
    ): Fee {
        $membership = $this->assertMemberOfClub($clubId, $memberId);
        if ($membership->getDeactivated()) {
            throw new ValidationException($this->l->t('The member is deactivated – no fees are created for deactivated members'));
        }

        $fee = new Fee();
        $fee->setClubId($clubId);
        $fee->setMemberId($memberId);
        $fee->setAmount($amount);
        $this->applyStatus($fee, $status);
        $fee->setDueDate($dueDate);
        $fee->setDescription($description);
        $fee->setCreatedAt(date('Y-m-d H:i:s'));
        $fee->setUpdatedAt(date('Y-m-d H:i:s'));
        $fee = $this->mapper->insert($fee);
        $this->auditLog?->record($clubId, 'fee', $fee->getId(), 'create', $fee->jsonSerialize());
        return $fee;
    }

    /**
     * @param string|null $expectedRevision Fee::revision() the form was filled with; null = no check
     * @throws ConflictException if the fee changed since then (e.g. paid by link or exported for SEPA)
     */
    public function update(
        int $clubId,
        int $id,
        int $memberId,
        float $amount,
        string $status,
        string $dueDate,
        ?string $description = null,
        ?string $expectedRevision = null
    ): Fee {
        $this->db?->beginTransaction();
        try {
            // the SEPA export and the payment links lock the club too, so nothing changes between check and write
            $this->clubs?->lockForUpdate($clubId);
            $fee = $this->doUpdate($clubId, $id, $memberId, $amount, $status, $dueDate, $description, $expectedRevision);
            $this->db?->commit();
            return $fee;
        } catch (\Throwable $e) {
            $this->db?->rollBack();
            throw $e;
        }
    }

    private function doUpdate(int $clubId, int $id, int $memberId, float $amount, string $status, string $dueDate, ?string $description, ?string $expectedRevision): Fee {
        $fee = $this->find($clubId, $id);
        if ($expectedRevision !== null && !hash_equals($fee->revision(), $expectedRevision)) {
            throw new ConflictException($this->l->t('The fee was changed in the meantime. Please check it and try again.'));
        }
        $before = $fee->jsonSerialize();
        // a fee of someone who has left the club stays editable (e.g. it was paid after all)
        if ($memberId !== $fee->getMemberId()) {
            $this->assertMemberOfClub($clubId, $memberId);
        }

        $fee->setMemberId($memberId);
        $fee->setAmount($amount);
        $this->applyStatus($fee, $status);
        $fee->setDueDate($dueDate);
        $fee->setDescription($description);
        $fee->setUpdatedAt(date('Y-m-d H:i:s'));
        $fee = $this->mapper->update($fee);
        if ($this->auditLog !== null) {
            $changes = $this->auditLog->diff($before, $fee->jsonSerialize());
            if ($changes !== []) {
                $this->auditLog->record($clubId, 'fee', $id, 'update', $changes);
            }
        }
        return $fee;
    }

    /** The payment date belongs to the status "paid", as in FeeMapper::markPaidInClub(). */
    private function applyStatus(Fee $fee, string $status): void {
        if ($status !== 'paid') {
            $fee->setPaidDate(null);
        } elseif ($fee->getPaidDate() === null) {
            $fee->setPaidDate(Clock::nowOf($this->clock)->format('Y-m-d H:i:s'));
        }
        $fee->setStatus($status);
    }

    public function delete(int $clubId, int $id): Fee {
        $fee = $this->find($clubId, $id);
        $deleted = $this->mapper->delete($fee);
        $this->auditLog?->record($clubId, 'fee', $id, 'delete');
        return $deleted;
    }

    /**
     * Marks fees as paid (e.g. after they were collected by direct debit).
     * Only fees of this club that are still open or overdue are touched.
     *
     * @param int[] $ids
     * @return int number of fees marked paid
     */
    public function markPaid(int $clubId, array $ids): int {
        if ($ids === []) {
            return 0;
        }
        $count = $this->mapper->markPaidInClub($clubId, $ids, Clock::nowOf($this->clock)->format('Y-m-d H:i:s'));
        if ($count > 0) {
            $this->auditLog?->record($clubId, 'fee', 0, 'mark_paid', ['ids' => $ids, 'count' => $count]);
        }
        return $count;
    }

    /**
     * Flags open fees whose due date has passed as overdue.
     *
     * @return int number of fees flagged
     */
    public function flagOverdue(int $clubId): int {
        $count = $this->mapper->flagOverdueInClub($clubId, Clock::todayOf($this->clock), date('Y-m-d H:i:s'));
        if ($count > 0) {
            $this->auditLog?->record($clubId, 'fee', 0, 'flag_overdue', ['count' => $count]);
        }
        return $count;
    }

    /**
     * @throws Exception if the person is not a member of the club
     */
    private function assertMemberOfClub(int $clubId, int $memberId): Membership {
        try {
            return $this->membershipMapper->findByMemberAndClub($memberId, $clubId);
        } catch (DoesNotExistException $e) {
            throw new ValidationException($this->l->t('The member does not belong to this club'));
        }
    }

    /** The status in words, in the language of the given l10n (an export: the user's, a PDF: the document's). */
    public static function statusLabel(string $status, IL10N $l): string {
        return match ($status) {
            'open' => $l->t('Unpaid'),
            'paid' => $l->t('Paid'),
            'overdue' => $l->t('Overdue'),
            'cancelled' => $l->t('Canceled'),
            'collecting' => $l->t('In collection'),
            default => $status,
        };
    }
}
