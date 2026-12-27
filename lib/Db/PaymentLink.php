<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Db;

use OCP\AppFramework\Db\Entity;

/**
 * A Mollie payment link for one fee. Status: active -> paid (booked) | closed (withdrawn, nothing paid) |
 * unexpected (paid, but the fee no longer matched) -> resolved (dealt with by hand) | discarded (given up without being
 * withdrawn at Mollie, because that was not possible: no key, another account; see PaymentLinkService::discardActive()).
 *
 * @method int getClubId()
 * @method void setClubId(int $clubId)
 * @method int getFeeId()
 * @method void setFeeId(int $feeId)
 * @method int getAmountCents()
 * @method void setAmountCents(int $amountCents)
 * @method string getStatus()
 * @method void setStatus(string $status)
 * @method string|null getLinkId()
 * @method void setLinkId(?string $linkId)
 * @method string|null getUrl()
 * @method void setUrl(?string $url)
 * @method string|null getProfileId()
 * @method void setProfileId(?string $profileId)
 * @method string|null getKeyMode()
 * @method void setKeyMode(?string $keyMode)
 * @method string|null getPaymentId()
 * @method void setPaymentId(?string $paymentId)
 * @method string getCreatedAt()
 * @method void setCreatedAt(string $createdAt)
 * @method string|null getCheckedAt()
 * @method void setCheckedAt(?string $checkedAt)
 * @method string|null getFailedAt()
 * @method void setFailedAt(?string $failedAt)
 */
class PaymentLink extends Entity {
    protected ?int $clubId = null;
    protected ?int $feeId = null;
    protected ?int $amountCents = null;
    protected ?string $status = null;
    /** null until Mollie has created the link */
    protected ?string $linkId = null;
    protected ?string $url = null;
    protected ?string $profileId = null;
    protected ?string $keyMode = null;
    protected ?string $paymentId = null;
    protected ?string $createdAt = null;
    protected ?string $checkedAt = null;
    /** last failed, canceled or expired payment attempt */
    protected ?string $failedAt = null;

    public function __construct() {
        $this->addType('clubId', 'integer');
        $this->addType('feeId', 'integer');
        $this->addType('amountCents', 'integer');
    }
}
