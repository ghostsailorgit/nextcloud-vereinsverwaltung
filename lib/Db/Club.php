<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * @method string getName()
 * @method void setName(string $name)
 * @method ?string getStreet()
 * @method void setStreet(?string $street)
 * @method ?string getPostalCode()
 * @method void setPostalCode(?string $postalCode)
 * @method ?string getCity()
 * @method void setCity(?string $city)
 * @method ?string getDocumentsPath()
 * @method void setDocumentsPath(?string $documentsPath)
 * @method ?string getCalendarGroups()
 * @method void setCalendarGroups(?string $calendarGroups)
 * @method ?string getAddressBookGroups()
 * @method void setAddressBookGroups(?string $addressBookGroups)
 * @method ?string getAddressBookFields()
 * @method void setAddressBookFields(?string $addressBookFields)
 * @method ?string getRoleMapping()
 * @method void setRoleMapping(?string $roleMapping)
 * @method ?string getCalendarUri()
 * @method void setCalendarUri(?string $calendarUri)
 * @method ?string getMailLogoUrl()
 * @method void setMailLogoUrl(?string $mailLogoUrl)
 * @method ?string getWelcomeSubject()
 * @method void setWelcomeSubject(?string $welcomeSubject)
 * @method ?string getWelcomeBody()
 * @method void setWelcomeBody(?string $welcomeBody)
 * @method ?string getMailSenderName()
 * @method void setMailSenderName(?string $mailSenderName)
 * @method ?string getMailReplyTo()
 * @method void setMailReplyTo(?string $mailReplyTo)
 * @method ?bool getDonationsEnabled()
 * @method void setDonationsEnabled(?bool $donationsEnabled)
 * @method ?string getAccountGroup()
 * @method void setAccountGroup(?string $accountGroup)
 * @method ?string getCreatedAt()
 * @method void setCreatedAt(?string $createdAt)
 * @method ?string getUpdatedAt()
 * @method void setUpdatedAt(?string $updatedAt)
 */
class Club extends Entity implements JsonSerializable {
    protected string $name = '';
    protected ?string $street = null;
    protected ?string $postalCode = null;
    protected ?string $city = null;
    protected ?string $documentsPath = null;
    protected ?string $calendarGroups = null;
    protected ?string $calendarUri = null;
    // club address book: JSON list of Nextcloud group ids that see it (empty = nobody) and of the optional fields it shows
    protected ?string $addressBookGroups = null;
    protected ?string $addressBookFields = null;
    protected ?string $roleMapping = null;
    protected ?string $mailSenderName = null;
    protected ?string $mailReplyTo = null;
    protected ?string $mailLogoUrl = null;
    protected ?string $welcomeSubject = null;
    protected ?string $welcomeBody = null;
    // JSON list of the club's offices (1st chair, secretary, ...)
    protected ?string $offices = null;
    // members can donate online (needs a Mollie key)
    protected ?bool $donationsEnabled = null;
    // Nextcloud group of the accounts created for new members, null = none are created (MemberAccountService)
    protected ?string $accountGroup = null;
    protected ?string $createdAt = null;
    protected ?string $updatedAt = null;

    public function __construct() {
        $this->addType('donationsEnabled', 'bool');
    }

    /** @return string[] */
    public function getCalendarGroupsArray(): array {
        $decoded = json_decode((string)$this->calendarGroups, true);
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /** Optional fields the club address book may show in addition to name, email and phone. */
    public const ADDRESS_BOOK_OPTIONAL_FIELDS = ['address', 'birthDate', 'photo'];

    /** @return string[] Nextcloud group ids whose members see the club address book (empty = nobody) */
    public function getAddressBookGroupsArray(): array {
        $decoded = json_decode((string)$this->addressBookGroups, true);
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    /** @return string[] the optional fields (subset of ADDRESS_BOOK_OPTIONAL_FIELDS) the club address book shows */
    public function getAddressBookFieldList(): array {
        $decoded = json_decode((string)$this->addressBookFields, true);
        return is_array($decoded) ? array_values(array_intersect(self::ADDRESS_BOOK_OPTIONAL_FIELDS, $decoded)) : [];
    }

    /**
     * Which app role (verein_roles id) a membership role gets automatically,
     * e.g. ['admin' => 3, 'treasurer' => 4]. Empty = nothing derived.
     *
     * @return array<string, int>
     */
    public function getRoleMappingArray(): array {
        $decoded = json_decode((string)$this->roleMapping, true);
        if (!is_array($decoded)) {
            return [];
        }
        $result = [];
        foreach ($decoded as $membershipRole => $roleId) {
            if (is_string($membershipRole) && is_numeric($roleId) && (int)$roleId > 0) {
                $result[$membershipRole] = (int)$roleId;
            }
        }
        return $result;
    }

    /** @return string[] the club's offices in their order */
    public function getOfficeList(): array {
        $list = json_decode((string)$this->offices, true);
        return is_array($list) ? array_values(array_map('strval', $list)) : [];
    }

    public function jsonSerialize(): array {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'street' => $this->street,
            'postalCode' => $this->postalCode,
            'city' => $this->city,
            'documentsPath' => $this->documentsPath,
            'mailSenderName' => $this->mailSenderName,
            'mailReplyTo' => $this->mailReplyTo,
            'mailLogoUrl' => $this->mailLogoUrl,
            'welcomeSubject' => $this->welcomeSubject,
            'welcomeBody' => $this->welcomeBody,
            'offices' => $this->getOfficeList(),
            'calendarGroups' => $this->getCalendarGroupsArray(),
            'addressBookGroups' => $this->getAddressBookGroupsArray(),
            'addressBookFields' => $this->getAddressBookFieldList(),
            'donationsEnabled' => (bool)$this->donationsEnabled,
            'accountGroup' => $this->accountGroup,
            'roleMapping' => (object)$this->getRoleMappingArray(),
        ];
    }
}
