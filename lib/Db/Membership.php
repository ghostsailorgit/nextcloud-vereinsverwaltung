<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * One person's membership in one club: everything that differs per club
 * (role, join/leave date, founding member, SEPA mandate).
 *
 * @method int getMemberId()
 * @method void setMemberId(int $memberId)
 * @method int getClubId()
 * @method void setClubId(int $clubId)
 * @method string getRole()
 * @method void setRole(string $role)
 * @method ?string getJoinDate()
 * @method void setJoinDate(?string $joinDate)
 * @method ?string getLeaveDate()
 * @method void setLeaveDate(?string $leaveDate)
 * @method bool getDeactivated()
 * @method void setDeactivated(bool $deactivated)
 * @method bool getFoundingMember()
 * @method void setFoundingMember(bool $foundingMember)
 * @method bool getMandateOnPaper()
 * @method bool getLeaveUnknown()
 * @method void setLeaveUnknown(bool $leaveUnknown)
 * @method void setMandateOnPaper(bool $mandateOnPaper)
 * @method ?int getPayerMemberId()
 * @method void setPayerMemberId(?int $payerMemberId)
 * @method bool getHonoraryMember()
 * @method void setHonoraryMember(bool $honoraryMember)
 * @method bool getHonoraryPaysFee()
 * @method void setHonoraryPaysFee(bool $honoraryPaysFee)
 * @method bool getFeeExemptJoinYear()
 * @method void setFeeExemptJoinYear(bool $feeExemptJoinYear)
 * @method ?string getMandateReference()
 * @method ?string getMemberNumber()
 * @method ?string getOffice()
 * @method void setOffice(?string $office)
 * @method void setMemberNumber(?string $memberNumber)
 * @method void setMandateReference(?string $mandateReference)
 * @method ?string getMandateDate()
 * @method void setMandateDate(?string $mandateDate)
 * @method ?int getFeeRateId()
 * @method void setFeeRateId(?int $feeRateId)
 * @method ?string getMandateFile()
 * @method void setMandateFile(?string $mandateFile)
 * @method ?string getCreatedAt()
 * @method void setCreatedAt(?string $createdAt)
 * @method ?string getUpdatedAt()
 * @method void setUpdatedAt(?string $updatedAt)
 */
class Membership extends Entity implements JsonSerializable {
    protected int $memberId = 0;
    protected int $clubId = 0;
    protected string $role = 'member';
    protected ?string $joinDate = null;
    protected ?string $leaveDate = null;
    protected bool $foundingMember = false;
    // Deactivated: no payments (fee run, SEPA), no calendar reminders, no derived rights; nothing is deleted
    protected bool $deactivated = false;
    // Skips the annual fee for the year in FeeRunService::plan(); only that year, not every year after
    protected bool $feeExemptJoinYear = false;
    // no annual fee, unless honoraryPaysFee says they keep paying of their own accord
    protected bool $honoraryMember = false;
    protected bool $honoraryPaysFee = false;
    protected bool $mandateOnPaper = false;
    // left at an unknown date: counts as left like a leave date does
    protected bool $leaveUnknown = false;
    // someone else in the club pays this member's fees, see FeePayer
    protected ?int $payerMemberId = null;
    protected ?string $mandateReference = null;
    // the club's own member number; null = none (the list then shows the internal id)
    protected ?string $memberNumber = null;
    // the office held (one of the club's list, Club::getOfficeList()); only a title, the rights come from the role
    protected ?string $office = null;
    protected ?string $mandateDate = null;
    protected ?string $mandateFile = null;
    protected ?int $feeRateId = null;
    protected ?string $createdAt = null;
    protected ?string $updatedAt = null;

    /** See Member::__construct() - bools need an explicit type or a true->false UPDATE fails. */
    public function __construct() {
        $this->addType('memberId', 'integer');
        $this->addType('clubId', 'integer');
        $this->addType('foundingMember', 'bool');
        $this->addType('deactivated', 'bool');
        $this->addType('feeExemptJoinYear', 'bool');
        $this->addType('honoraryMember', 'bool');
        $this->addType('honoraryPaysFee', 'bool');
        $this->addType('mandateOnPaper', 'bool');
        $this->addType('leaveUnknown', 'bool');
        $this->addType('payerMemberId', 'integer');
        $this->addType('feeRateId', 'integer');
    }

    /**
     * The mandate reference sent to the bank: the stored one, or a stable
     * generated fallback (unique per creditor, which is what SEPA requires).
     */
    public function getEffectiveMandateReference(): string {
        $ref = trim((string)$this->mandateReference);
        return $ref !== '' ? $ref : 'M' . $this->clubId . '-' . $this->memberId;
    }

    public function jsonSerialize(): array {
        return [
            'id' => $this->id,
            'memberId' => $this->memberId,
            'clubId' => $this->clubId,
            'role' => $this->role,
            'joinDate' => $this->joinDate,
            'leaveDate' => $this->leaveDate,
            'foundingMember' => $this->foundingMember,
            'deactivated' => $this->deactivated,
            'feeExemptJoinYear' => $this->feeExemptJoinYear,
            'honoraryMember' => $this->honoraryMember,
            'honoraryPaysFee' => $this->honoraryPaysFee,
            'mandateOnPaper' => $this->mandateOnPaper,
            'leaveUnknown' => $this->leaveUnknown,
            'payerMemberId' => $this->payerMemberId,
            'mandateReference' => $this->mandateReference,
            'memberNumber' => $this->memberNumber,
            'office' => $this->office,
            'mandateDate' => $this->mandateDate,
            'mandateFile' => $this->mandateFile,
            'feeRateId' => $this->feeRateId,
        ];
    }

    /**
     * Whether the membership has ended by the given day: left at an unknown date, or a leave date before that day
     * (the leave day itself still counts as a member, the same rule as the association report).
     *
     * @param string|null $today Y-m-d; null = the server's date
     */
    public function hasLeftBy(?string $today = null): bool {
        if ($this->leaveUnknown) {
            return true;
        }
        $leave = substr(trim((string)$this->leaveDate), 0, 10);
        return $leave !== '' && $leave < ($today ?? date('Y-m-d'));
    }

    /** @return array<string, mixed> every stored column, for Member::revision() */
    public function storedValues(): array {
        $values = [];
        foreach (get_object_vars($this) as $key => $value) {
            if ($key[0] !== '_') {
                $values[$key] = $value;
            }
        }
        ksort($values);
        return $values;
    }
}
