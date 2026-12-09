<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Db;

use OCP\AppFramework\Db\Entity;

/**
 * The photo of one member in one club (#69, see MemberPhotoService).
 *
 * @method int getClubId()
 * @method void setClubId(int $clubId)
 * @method int getMemberId()
 * @method void setMemberId(int $memberId)
 * @method ?string getPhoto()
 * @method void setPhoto(?string $photo)
 * @method ?string getThumb()
 * @method void setThumb(?string $thumb)
 * @method ?string getHash()
 * @method void setHash(?string $hash)
 * @method bool getInAddressBook()
 * @method void setInAddressBook(bool $inAddressBook)
 * @method ?string getUpdatedAt()
 * @method void setUpdatedAt(?string $updatedAt)
 */
class MemberPhoto extends Entity {
    protected int $clubId = 0;
    protected int $memberId = 0;
    protected ?string $photo = null;
    protected ?string $thumb = null;
    protected ?string $hash = null;
    protected bool $inAddressBook = false;
    protected ?string $updatedAt = null;

    public function __construct() {
        $this->addType('clubId', 'integer');
        $this->addType('memberId', 'integer');
        $this->addType('inAddressBook', 'bool');
    }
}
