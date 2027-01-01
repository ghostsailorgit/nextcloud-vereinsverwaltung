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
use OCA\Verein\Db\FeeRateMapper;
use OCA\Verein\Db\FeeMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\Db\Membership;
use OCA\Verein\Db\MembershipMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCA\Verein\L10n\SourceL10n;
use OCP\IL10N;

/**
 * Members are plain persons (MemberMapper); what ties one to a club -
 * join/leave date, role, founding member, SEPA mandate - is a Membership.
 * Every operation here works in the context of one club: a person is only
 * visible/editable through a club they belong to.
 */
class MemberService {
    private IL10N $l;

    public function __construct(
        private MemberMapper $mapper,
        private MembershipMapper $membershipMapper,
        private FeeMapper $feeMapper,
        private ClubMapper $clubMapper,
        private IUserManager $userManager,
        private FeeRateMapper $feeRates,
        private ?AuditLogService $auditLog = null,
        ?IL10N $l10n = null,
        private ?\OCA\Verein\Db\ClubGroupMemberMapper $groupPeriods = null,
        private ?IDBConnection $db = null,
        private ?\OCA\Verein\Db\MemberPhotoMapper $photos = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /** @return Member[] members of the club, each with their membership */
    public function findAll(int $clubId): array {
        return $this->mapper->findByClub($clubId);
    }

    /**
     * Search members of a club by query (name, first name, email, or exact
     * member id), remote-friendly for autocomplete.
     */
    public function search(int $clubId, string $query, int $limit = 50): array {
        if (trim($query) === '') {
            return [];
        }
        return $this->mapper->searchInClub($query, $clubId, $limit);
    }

    /**
     * @throws NotFoundException if the person is not a member of the club
     */
    public function find(int $clubId, int $id): Member {
        try {
            return $this->mapper->findInClub($id, $clubId);
        } catch (DoesNotExistException $e) {
            throw new NotFoundException($this->l->t('Member not found'));
        }
    }

    /**
     * The person linked to a Nextcloud account (null if none).
     */
    public function findByLinkedUser(string $userId): ?Member {
        return $this->mapper->findByUserId($userId);
    }

    /**
     * Persons from other clubs that could be added to this one - restricted
     * to the clubs the caller may look into (see MemberController::lookup()).
     *
     * @param int[] $visibleClubIds clubs searched as a whole
     * @param int[] $alsoMemberIds single persons searched too (department heads: the members of their groups elsewhere)
     * @return Member[]
     */
    public function lookupInOtherClubs(int $clubId, string $query, array $visibleClubIds, array $alsoMemberIds = []): array {
        if (trim($query) === '') {
            return [];
        }
        $visibleClubIds = array_values(array_diff($visibleClubIds, [$clubId]));
        return $this->mapper->searchInOtherClubs($query, $visibleClubIds, $clubId, 20, array_values(array_map('intval', $alsoMemberIds)));
    }

    /**
     * The clubs the person is a member of (any state: active, left, deactivated).
     *
     * @return int[]
     */
    public function clubIdsOf(int $memberId): array {
        return array_values(array_unique(array_map(fn ($m) => $m->getClubId(), $this->membershipMapper->findByMember($memberId))));
    }

    /**
     * Whether the person belongs to at least one of the given clubs.
     *
     * @param int[] $clubIds
     */
    public function isMemberOfAny(int $memberId, array $clubIds): bool {
        foreach ($this->membershipMapper->findByMember($memberId) as $membership) {
            if (in_array($membership->getClubId(), $clubIds, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Creates a new person and their membership in the club.
     *
     * @param array $data Person keys: name, firstName, salutation, address,
     *   street, postalCode, city, email, phone, iban, bic, birthDate, deceased.
     *   Membership keys: role, joinDate, leaveDate, foundingMember, feeExemptJoinYear, honoraryMember, honoraryPaysFee,
     *   mandateReference, mandateDate, mandateFile
     */
    public function create(int $clubId, array $data): Member {
        return $this->atomically(fn () => $this->doCreate($clubId, $data));
    }

    private function doCreate(int $clubId, array $data): Member {
        $this->clubMapper->find($clubId);
        // before anything is written: a refused number must not leave a person without membership behind
        $this->checkMemberNumber($clubId, $data, null);
        $data = $this->normaliseOffice($clubId, $data);
        $member = new Member();
        $this->applyPersonData($member, $data);
        $member->setCreatedAt(date('Y-m-d H:i:s'));
        $member->setUpdatedAt(date('Y-m-d H:i:s'));
        $member = $this->mapper->insert($member);

        $membership = new Membership();
        $membership->setMemberId($member->getId());
        $membership->setClubId($clubId);
        $this->applyMembershipData($membership, $data);
        $membership->setCreatedAt(date('Y-m-d H:i:s'));
        $membership->setUpdatedAt(date('Y-m-d H:i:s'));
        $member->setMembership($this->membershipMapper->insert($membership));

        $this->auditLog?->record($clubId, 'member', $member->getId(), 'create', $member->jsonSerialize());
        return $member;
    }

    /**
     * Adds an existing person to this club (membership only - the personal
     * data is shared and stays as it is).
     *
     * @throws ValidationException if the person is already a member
     */
    public function attachExisting(int $clubId, int $memberId, array $data): Member {
        $this->clubMapper->find($clubId);
        $member = $this->mapper->find($memberId);
        $this->checkMemberNumber($clubId, $data, $memberId);
        $data = $this->normaliseOffice($clubId, $data);

        try {
            $this->membershipMapper->findByMemberAndClub($memberId, $clubId);
            throw new ValidationException($this->l->t('The person is already a member of this club'));
        } catch (DoesNotExistException $e) {
            // expected
        }

        $membership = new Membership();
        $membership->setMemberId($memberId);
        $membership->setClubId($clubId);
        $this->applyMembershipData($membership, $data);
        $membership->setCreatedAt(date('Y-m-d H:i:s'));
        $membership->setUpdatedAt(date('Y-m-d H:i:s'));
        $member->setMembership($this->membershipMapper->insert($membership));

        $this->auditLog?->record($clubId, 'member', $memberId, 'create', $member->jsonSerialize());
        return $member;
    }

    /**
     * Replaces the person's data and this club's membership with $data.
     *
     * @param string|null $expectedRevision Member::revision() the client last read (If-Match); null = no check
     * @throws ConflictException if the member changed since then
     */
    public function update(int $clubId, int $id, array $data, ?string $expectedRevision = null): Member {
        return $this->atomically(fn () => $this->doUpdate($clubId, $id, $data, $expectedRevision));
    }

    private function doUpdate(int $clubId, int $id, array $data, ?string $expectedRevision): Member {
        $member = $this->lockAndCheck($clubId, $id, $expectedRevision);
        $this->checkMemberNumber($clubId, $data, $id);
        $data = $this->normaliseOffice($clubId, $data);
        $before = $member->jsonSerialize();

        $this->applyPersonData($member, $data);
        $member->setUpdatedAt(date('Y-m-d H:i:s'));
        $member = $this->mapper->update($member);

        $membership = $this->membershipMapper->findByMemberAndClub($id, $clubId);
        $this->applyMembershipData($membership, $data);
        $membership->setUpdatedAt(date('Y-m-d H:i:s'));
        $member->setMembership($this->membershipMapper->update($membership));

        $this->logMemberChange($clubId, $member, $before);

        return $member;
    }

    /**
     * Sets only the leave date of the membership in this club (#68) - nothing else of the person or the membership
     * changes, nobody is deleted or deactivated. A date wins over "date unknown" (as in the member form); no date
     * clears it, with $leaveUnknown "left at an unknown date". Setting what is already stored changes nothing.
     *
     * @param string|null $leaveDate Y-m-d, or null for none
     * @param string|null $expectedRevision see update()
     * @throws ValidationException|ConflictException|NotFoundException
     */
    public function setLeaveDate(int $clubId, int $id, ?string $leaveDate, bool $leaveUnknown, ?string $expectedRevision = null): Member {
        if ($leaveDate !== null) {
            $leaveDate = trim($leaveDate);
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $leaveDate, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                throw new ValidationException($this->l->t('The date left must be a date in the form YYYY-MM-DD'));
            }
        }
        return $this->atomically(function () use ($clubId, $id, $leaveDate, $leaveUnknown, $expectedRevision): Member {
            $member = $this->lockAndCheck($clubId, $id, $expectedRevision);
            $membership = $member->getMembership();
            $join = substr((string)$membership->getJoinDate(), 0, 10);
            if ($leaveDate !== null && $join !== '' && $leaveDate < $join) {
                throw new ValidationException($this->l->t('The date left must not be before the date joined'));
            }
            $unknown = $leaveDate === null && $leaveUnknown;
            if ($membership->getLeaveDate() === $leaveDate && (bool)$membership->getLeaveUnknown() === $unknown) {
                return $member;
            }
            $before = $member->jsonSerialize();
            $membership->setLeaveDate($leaveDate);
            $membership->setLeaveUnknown($unknown);
            $membership->setUpdatedAt(date('Y-m-d H:i:s'));
            $member->setMembership($this->membershipMapper->update($membership));
            $this->logMemberChange($clubId, $member, $before);
            return $member;
        });
    }

    /**
     * Sets only the fee category of the membership in this club (bulk change, #75): an id of one of the club's
     * categories, or '' / null for none (the club's default). Nothing else changes.
     *
     * @return bool whether it changed
     * @throws ValidationException|NotFoundException
     */
    public function setFeeRate(int $clubId, int $id, int|string|null $feeRateId): bool {
        return $this->atomically(function () use ($clubId, $id, $feeRateId): bool {
            $member = $this->lockAndCheck($clubId, $id, null);
            $membership = $member->getMembership();
            $old = $membership->getFeeRateId();
            $this->applyFeeRate($membership, ['feeRateId' => $feeRateId === null ? '' : (string)$feeRateId]);
            if ($membership->getFeeRateId() === $old) {
                return false;
            }
            $before = $member->jsonSerialize();
            $before['feeRateId'] = $old;
            $membership->setUpdatedAt(date('Y-m-d H:i:s'));
            $member->setMembership($this->membershipMapper->update($membership));
            $this->logMemberChange($clubId, $member, $before);
            return true;
        });
    }

    /** Links the account to the person; the caller has checked that the user may (see MemberAccountService). */
    public function linkAccount(int $clubId, int $id, string $userId): Member {
        return $this->atomically(function () use ($clubId, $id, $userId): Member {
            $member = $this->lockAndCheck($clubId, $id, null);
            $before = $member->jsonSerialize();
            $this->applyUserLink($member, ['userId' => $userId]);
            $member->setUpdatedAt(date('Y-m-d H:i:s'));
            $this->mapper->update($member);
            $this->logMemberChange($clubId, $member, $before);
            return $member;
        });
    }

    /**
     * Locks the person and the membership until the transaction ends, reads them and compares the revision the
     * client expects, so nothing can change between the check and the write.
     *
     * @throws ConflictException|NotFoundException
     */
    private function lockAndCheck(int $clubId, int $id, ?string $expectedRevision): Member {
        if ($this->db !== null) {
            $this->membershipMapper->lockForUpdate($id, $clubId);
            $this->mapper->lockForUpdate($id);
        }
        $member = $this->find($clubId, $id);
        if ($expectedRevision !== null && !hash_equals($member->revision(), $expectedRevision)) {
            throw new ConflictException($this->l->t('The member was changed by someone else in the meantime. Please reload and try again.'));
        }
        return $member;
    }

    /**
     * Runs $work in one transaction (without a connection, e.g. in unit tests, just runs it). Also for callers that
     * write more about the member, e.g. the club's own fields.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function atomically(callable $work): mixed {
        if ($this->db === null) {
            return $work();
        }
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Open and overdue fees of the member in this club, which removing would cancel. */
    public function openFeeCount(int $clubId, int $id): int {
        return $this->feeMapper->countOpenOfMember($id, $clubId);
    }

    /**
     * Removes the person from the club: their membership; the fees stay as a record. The person record itself is
     * deleted only when no other club still has them as a member.
     *
     * @param bool $cancelOpenFees the caller confirmed that the member's open fees get cancelled; without it a member
     *   with open fees is not removed
     * @throws ValidationException
     */
    public function remove(int $clubId, int $id, bool $cancelOpenFees = false): void {
        $this->atomically(function () use ($clubId, $id, $cancelOpenFees): void {
            // a fee run or SEPA export at the same moment must not leave a fee behind
            $this->clubMapper->lockForUpdate($clubId);
            $this->doRemove($clubId, $id, $cancelOpenFees);
        });
    }

    private function doRemove(int $clubId, int $id, bool $cancelOpenFees): void {
        $member = $this->find($clubId, $id);
        if (!$cancelOpenFees && $this->openFeeCount($clubId, $id) > 0) {
            throw new ValidationException($this->l->t('The member still has open fees: confirm that they are canceled to remove the member'));
        }

        // the fees stay as a record; what is still open will not be collected any more
        $this->feeMapper->keepNameOfRemovedMember($id, $clubId, $member->getFullName());
        $cancelled = $this->feeMapper->cancelOpenOfMember($id, $clubId);
        if ($cancelled > 0) {
            $this->auditLog?->record($clubId, 'fee', 0, 'cancel_open', ['count' => $cancelled]);
        }
        $this->membershipMapper->clearPayer($id, $clubId);
        $this->groupPeriods?->deleteByMemberAndClub($id, $clubId);
        // the photo belongs to the membership (#69)
        $this->photos?->deleteByMemberAndClub($id, $clubId);
        $membershipId = $member->getMembership()->getId();
        $this->membershipMapper->delete($member->getMembership());
        $this->auditLog?->record($clubId, 'membership', $membershipId, 'delete');

        if ($this->membershipMapper->findByMember($id) === []) {
            $this->mapper->delete($member);
            $this->auditLog?->record($clubId, 'member', $id, 'delete');
        }
    }

    /**
     * Deactivates the member in this club. From then on the club no longer
     * collects money from them (fee run, SEPA export, new fees), the birthday
     * and anniversary reminders leave the calendar, and their linked
     * Nextcloud account loses the roles derived from this membership
     * (RoleService::derivedRoles()); explicit role assignments stay.
     * Nothing is deleted, activate() reverses it.
     */
    public function deactivate(int $clubId, int $id): Member {
        return $this->setDeactivated($clubId, $id, true);
    }

    public function activate(int $clubId, int $id): Member {
        return $this->setDeactivated($clubId, $id, false);
    }

    private function setDeactivated(int $clubId, int $id, bool $deactivated): Member {
        $member = $this->find($clubId, $id);
        $membership = $member->getMembership();
        if ($membership->getDeactivated() !== $deactivated) {
            $membership->setDeactivated($deactivated);
            $membership->setUpdatedAt(date('Y-m-d H:i:s'));
            $member->setMembership($this->membershipMapper->update($membership));
            $this->auditLog?->record($clubId, 'membership', $membership->getId(), $deactivated ? 'deactivate' : 'activate', ['memberId' => $id]);
        }
        return $member;
    }

    /**
     * Replaces a person's personal data with placeholders (GDPR erasure), keeping the row itself so
     * fees and SEPA history stay attributable to it - a hard delete would break bookkeeping retention.
     * Only allowed once the person has left (or is deceased in) every club they belong to - an active
     * member's data is still needed to run the club. Does not touch the membership's mandateReference
     * or mandateFile (may contain the name, e.g. in the file path); mandates have their own retention
     * duty and the signed file itself stays in Nextcloud Files regardless.
     *
     * The audit log keeps knowing *that* something changed but not what: past entries about this person
     * (and their memberships) are scrubbed too (see AuditLogService::scrubEntity()), and this action
     * itself is recorded without the erased values.
     *
     * The caller (MemberController::anonymize()) must confirm the person belongs to the requesting
     * club before calling this - it looks the person up globally and does not check that itself.
     *
     * @throws ValidationException if already anonymized or still an active member somewhere
     */
    public function anonymize(int $id): Member {
        return $this->atomically(fn () => $this->doAnonymize($id));
    }

    private function doAnonymize(int $id): Member {
        $member = $this->mapper->find($id);
        if ($member->getAnonymizedAt() !== null) {
            throw new ValidationException($this->l->t('The person is already anonymized'));
        }
        $memberships = $this->membershipMapper->findByMember($id);
        if (!$member->getDeceased()) {
            foreach ($memberships as $membership) {
                // a leave date still ahead does not count yet (Membership::hasLeftBy())
                if (!$membership->hasLeftBy()) {
                    throw new ValidationException(
                        $this->l->t('The person is still an active member of at least one club and cannot be anonymized')
                    );
                }
            }
        }

        $member->setSalutation(null);
        $member->setName('Anonymisiert');
        $member->setFirstName(null);
        $member->setAddress(null);
        $member->setStreet(null);
        $member->setPostalCode(null);
        $member->setCity(null);
        $member->setEmail('');
        $member->setPhone(null);
        $member->setGender(null);
        $member->setIban(null);
        $member->setBic(null);
        $member->setBirthDate(null);
        $member->setUserId(null);
        $member->setAnonymizedAt(date('Y-m-d H:i:s'));
        $member->setUpdatedAt(date('Y-m-d H:i:s'));
        $member = $this->mapper->update($member);
        // photos are personal data too, in every club (#69)
        $this->photos?->deleteByMember($id);

        // one entry per club, so it shows up in each club's "Protokoll" tab (null would be visible nowhere)
        $clubIds = array_values(array_unique(array_map(fn ($m) => $m->getClubId(), $memberships)));
        foreach ($clubIds ?: [null] as $clubId) {
            $this->auditLog?->record($clubId, 'member', $id, 'anonymize');
        }
        $this->feeMapper->clearMemberName($id);
        $this->auditLog?->scrubEntity('member', $id);
        foreach ($memberships as $membership) {
            $this->auditLog?->scrubEntity('membership', $membership->getId());
        }

        return $member;
    }

    private function logMemberChange(int $clubId, Member $member, array $before): void {
        if ($this->auditLog === null) {
            return;
        }
        $changes = $this->auditLog->diff($before, $member->jsonSerialize());
        if ($changes !== []) {
            $this->auditLog->record($clubId, 'member', $member->getId(), 'update', $changes);
        }
    }

    /**
     * Links or unlinks a Nextcloud account. Only touched when the request
     * carries a userId at all: a value links, an empty string unlinks, no
     * value (null) leaves the current link as it is. An account can belong
     * to only one person.
     *
     * @throws ValidationException
     */
    private function applyUserLink(Member $member, array $data): void {
        if (!array_key_exists('userId', $data) || $data['userId'] === null) {
            return;
        }
        $userId = trim((string)$data['userId']);
        if ($userId === '') {
            $member->setUserId(null);
            return;
        }
        if ($userId === $member->getUserId()) {
            return;
        }
        if (!$this->userManager->userExists($userId)) {
            throw new ValidationException($this->l->t('The Nextcloud account does not exist'));
        }
        $other = $this->mapper->findByUserId($userId);
        if ($other !== null && $other->getId() !== $member->getId()) {
            throw new ValidationException($this->l->t('The Nextcloud account is already linked to %s', [$other->getFullName()]));
        }
        $member->setUserId($userId);
    }

    private function applyPersonData(Member $member, array $data): void {
        $this->applyUserLink($member, $data);
        $member->setName((string)($data['name'] ?? ''));
        $member->setFirstName($this->nullIfEmpty($data['firstName'] ?? null));
        $member->setSalutation($this->nullIfEmpty($data['salutation'] ?? null));
        $member->setAddress($this->nullIfEmpty($data['address'] ?? null));
        $member->setStreet($this->nullIfEmpty($data['street'] ?? null));
        $member->setPostalCode($this->nullIfEmpty($data['postalCode'] ?? null));
        $member->setCity($this->nullIfEmpty($data['city'] ?? null));
        $member->setEmail((string)($data['email'] ?? ''));
        $member->setPhone($this->nullIfEmpty($data['phone'] ?? null));
        $member->setGender($this->nullIfEmpty($data['gender'] ?? null));
        $member->setIban($this->nullIfEmpty($data['iban'] ?? null));
        $member->setBic($this->nullIfEmpty($data['bic'] ?? null));
        $member->setBirthDate($this->nullIfEmpty($data['birthDate'] ?? null));
        $member->setDeceased($this->toBool($data['deceased'] ?? false));
    }

    private const MAX_MEMBER_NUMBER = 20;

    private static function memberNumber(mixed $value): ?string {
        $number = is_scalar($value) ? trim((string)$value) : '';
        return $number === '' ? null : $number;
    }

    /**
     * A member number is optional, at most 20 characters and unique within the club (compared without case).
     *
     * @throws ValidationException
     */
    private function checkMemberNumber(int $clubId, array $data, ?int $memberId): void {
        if (!array_key_exists('memberNumber', $data)) {
            return;
        }
        $number = self::memberNumber($data['memberNumber']);
        if ($number === null) {
            return;
        }
        if (mb_strlen($number) > self::MAX_MEMBER_NUMBER || preg_match('/[\x00-\x1F\x7F]/', $number) === 1) {
            throw new ValidationException($this->l->t('The member number may have at most %s characters', [self::MAX_MEMBER_NUMBER]));
        }
        foreach ($this->membershipMapper->findByClub($clubId) as $other) {
            if ($other->getMemberId() !== $memberId && mb_strtolower((string)$other->getMemberNumber()) === mb_strtolower($number)) {
                throw new ValidationException($this->l->t('The member number %s is already used in this club', [$number]));
            }
        }
    }

    /**
     * An office must be one of the club's list (Club::getOfficeList()), compared without case and stored in the club's
     * spelling; empty = none. Not sent = unchanged.
     *
     * @throws ValidationException
     */
    private function normaliseOffice(int $clubId, array $data): array {
        if (!array_key_exists('office', $data)) {
            return $data;
        }
        $office = trim(is_scalar($data['office']) ? (string)$data['office'] : '');
        if ($office === '') {
            $data['office'] = null;
            return $data;
        }
        foreach ($this->clubMapper->find($clubId)->getOfficeList() as $known) {
            if (mb_strtolower($known) === mb_strtolower($office)) {
                $data['office'] = $known;
                return $data;
            }
        }
        throw new ValidationException($this->l->t('“%s” is not one of the club\'s offices', [$office]));
    }

    private function applyMembershipData(Membership $membership, array $data): void {
        $membership->setRole((string)($data['role'] ?? 'member'));
        $membership->setJoinDate($this->nullIfEmpty($data['joinDate'] ?? null));
        $membership->setLeaveDate($this->nullIfEmpty($data['leaveDate'] ?? null));
        // a known date wins over "date unknown"
        $membership->setLeaveUnknown($membership->getLeaveDate() === null && $this->toBool($data['leaveUnknown'] ?? false));
        $membership->setFoundingMember($this->toBool($data['foundingMember'] ?? false));
        $membership->setFeeExemptJoinYear($this->toBool($data['feeExemptJoinYear'] ?? false));
        $honorary = $this->toBool($data['honoraryMember'] ?? false);
        $membership->setHonoraryMember($honorary);
        $membership->setHonoraryPaysFee($honorary && $this->toBool($data['honoraryPaysFee'] ?? false));
        $membership->setMandateReference($this->nullIfEmpty($data['mandateReference'] ?? null));
        $membership->setMandateDate($this->nullIfEmpty($data['mandateDate'] ?? null));
        $membership->setMandateFile($this->nullIfEmpty($data['mandateFile'] ?? null));
        $membership->setMandateOnPaper($this->toBool($data['mandateOnPaper'] ?? false));
        // only when sent: callers that do not know the field (e.g. adding a person from another club) keep it
        if (array_key_exists('memberNumber', $data)) {
            $membership->setMemberNumber(self::memberNumber($data['memberNumber']));
        }
        if (array_key_exists('office', $data)) {
            $membership->setOffice($data['office']);
        }
        $this->applyFeeRate($membership, $data);
        $this->applyPayer($membership, $data);
    }

    /**
     * The fee category of the membership: an id sets it (must belong to the
     * same club), an empty string clears it, no value leaves it as it is.
     *
     * @throws ValidationException
     */
    /**
     * Who pays this member's fees: an id sets it, an empty string clears it, no value leaves it as it is.
     * Only one level: a payer cannot have a payer, and someone paying for others cannot get one.
     *
     * @throws ValidationException
     */
    private function applyPayer(Membership $membership, array $data): void {
        if (!array_key_exists('payerMemberId', $data) || $data['payerMemberId'] === null) {
            return;
        }
        $raw = trim((string)$data['payerMemberId']);
        if ($raw === '' || $raw === '0') {
            $membership->setPayerMemberId(null);
            return;
        }
        $payerId = (int)$raw;
        if ($payerId === $membership->getMemberId()) {
            throw new ValidationException($this->l->t('A member cannot be their own payer'));
        }
        try {
            $payer = $this->membershipMapper->findByMemberAndClub($payerId, $membership->getClubId());
        } catch (DoesNotExistException $e) {
            throw new ValidationException($this->l->t('The payer is not a member of this club'));
        }
        if ($payer->getPayerMemberId() !== null) {
            throw new ValidationException($this->l->t('The chosen payer has their fees paid by someone else'));
        }
        if ($this->membershipMapper->countPayees($membership->getMemberId(), $membership->getClubId()) > 0) {
            throw new ValidationException($this->l->t('This member pays for others and cannot have a payer'));
        }
        $membership->setPayerMemberId($payerId);
    }

    private function applyFeeRate(Membership $membership, array $data): void {
        if (!array_key_exists('feeRateId', $data) || $data['feeRateId'] === null) {
            return;
        }
        $raw = trim((string)$data['feeRateId']);
        if ($raw === '' || $raw === '0') {
            $membership->setFeeRateId(null);
            return;
        }
        try {
            $rate = $this->feeRates->find((int)$raw);
        } catch (DoesNotExistException $e) {
            throw new ValidationException($this->l->t('The fee category does not exist'));
        }
        if ($rate->getClubId() !== $membership->getClubId()) {
            throw new ValidationException($this->l->t('The fee category belongs to another club'));
        }
        $membership->setFeeRateId($rate->getId());
    }

    private function nullIfEmpty(mixed $value): ?string {
        if ($value === null) {
            return null;
        }
        $value = trim((string)$value);
        return $value === '' ? null : $value;
    }

    private function toBool(mixed $value): bool {
        if (is_bool($value)) {
            return $value;
        }
        return in_array($value, ['1', 1, 'true', true], true);
    }
}
