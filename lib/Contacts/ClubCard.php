<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Verein\Contacts;

use Sabre\CardDAV\ICard;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAVACL\ACLTrait;
use Sabre\DAVACL\IACL;

/**
 * One member's vCard in a club address book (built by ClubCards). Read-only.
 */
class ClubCard implements ICard, IACL {
    use ACLTrait;

    /**
     * @param array{name: string, uid: string, data: string|\Closure(): string, etag: string} $card data: a closure where the card has a photo, built on first use (ClubCards)
     */
    public function __construct(
        private array $card,
        private string $principalUri
    ) {
    }

    #[\Override]
    public function get() {
        return $this->data();
    }

    private function data(): string {
        if ($this->card['data'] instanceof \Closure) {
            $this->card['data'] = ($this->card['data'])();
        }
        return $this->card['data'];
    }

    #[\Override]
    public function getContentType() {
        return 'text/vcard; charset=utf-8';
    }

    #[\Override]
    public function getETag() {
        return $this->card['etag'];
    }

    #[\Override]
    public function getSize() {
        return strlen($this->data());
    }

    #[\Override]
    public function getName() {
        return $this->card['name'];
    }

    #[\Override]
    public function getLastModified() {
        return null;
    }

    #[\Override]
    public function put($data) {
        throw new Forbidden('The club address book is read-only; members are edited in the club app');
    }

    #[\Override]
    public function delete() {
        throw new Forbidden('The club address book is read-only; members are edited in the club app');
    }

    #[\Override]
    public function setName($name) {
        throw new Forbidden('The club address book is read-only');
    }

    #[\Override]
    public function getOwner() {
        return $this->principalUri;
    }

    #[\Override]
    public function getACL() {
        return [
            ['privilege' => '{DAV:}read', 'principal' => $this->principalUri, 'protected' => true],
        ];
    }
}
