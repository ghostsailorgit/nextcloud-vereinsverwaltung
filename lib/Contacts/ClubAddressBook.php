<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Verein\Contacts;

use Closure;
use OCA\DAV\CardDAV\Integration\ExternalAddressBook;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\PropPatch;
use Sabre\DAVACL\ACLTrait;
use Sabre\DAVACL\IACL;

/**
 * One club's member address book for one user (see ClubAddressBookProvider). Read-only: creating, changing or
 * deleting cards or the address book is refused with 403 - members are edited in the club app only.
 */
class ClubAddressBook extends ExternalAddressBook implements IACL {
    use ACLTrait;

    /** @var list<array{name: string, uid: string, data: string, etag: string}>|null built once per request */
    private ?array $cards = null;

    /**
     * @param Closure(): list<array{name: string, uid: string, data: string, etag: string}> $build ClubCards::build() for the club
     */
    public function __construct(
        string $uri,
        private string $displayName,
        private string $principalUri,
        private Closure $build
    ) {
        parent::__construct(ClubAddressBookProvider::APP_ID, $uri);
    }

    /** @return list<array{name: string, uid: string, data: string, etag: string}> */
    private function cards(): array {
        if ($this->cards === null) {
            $this->cards = ($this->build)();
        }
        return $this->cards;
    }

    #[\Override]
    public function getChildren(): array {
        return array_map(fn (array $card) => new ClubCard($card, $this->principalUri), $this->cards());
    }

    #[\Override]
    public function getChild($name): ClubCard {
        foreach ($this->cards() as $card) {
            if ($card['name'] === $name) {
                return new ClubCard($card, $this->principalUri);
            }
        }
        throw new NotFound('Contact not found');
    }

    #[\Override]
    public function childExists($name): bool {
        foreach ($this->cards() as $card) {
            if ($card['name'] === $name) {
                return true;
            }
        }
        return false;
    }

    #[\Override]
    public function createFile($name, $data = null) {
        throw new Forbidden('The club address book is read-only; members are edited in the club app');
    }

    #[\Override]
    public function delete() {
        throw new Forbidden('The club address book cannot be deleted');
    }

    #[\Override]
    public function getLastModified() {
        return null;
    }

    #[\Override]
    public function propPatch(PropPatch $propPatch) {
        throw new Forbidden('The club address book is read-only');
    }

    #[\Override]
    public function getProperties($properties) {
        return [
            '{DAV:}displayname' => $this->displayName,
            '{http://owncloud.org/ns}read-only' => true,
            // changes whenever any card changes: clients without sync tokens poll this before fetching cards
            '{http://calendarserver.org/ns/}getctag' => md5(implode(',', array_column($this->cards(), 'etag'))),
        ];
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
