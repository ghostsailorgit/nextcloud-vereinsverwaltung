<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Verein\Contacts;

use OCA\DAV\CardDAV\Integration\ExternalAddressBook;
use OCA\DAV\CardDAV\Integration\IAddressBookProvider;
use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\MemberMapper;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\ClubGroupService;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Provides each club's member address book to the users in one of the club's address book groups
 * (Club::getAddressBookGroupsArray(), tab "Club"; none = nobody), read-only, in the Contacts app and over CardDAV
 * (Thunderbird, phones). Like the club calendar nothing is stored: the cards are computed from the member data on
 * every request, so there is nothing to keep in sync and editing happens only in the club app.
 *
 * Registered in appinfo/info.xml (<sabre><address-book-plugins>). This is the DAV app's integration API
 * (OCA\DAV\CardDAV\Integration, since Nextcloud 19, also used by Nextcloud's own contactsinteraction app), not OCP:
 * every method catches everything, so a problem here never breaks a user's other address books.
 */
class ClubAddressBookProvider implements IAddressBookProvider {
    public const APP_ID = 'verein';
    public const URI_PREFIX = 'club-';

    private IL10N $l;

    public function __construct(
        private ClubMapper $clubs,
        private MemberMapper $members,
        private ClubGroupService $groups,
        private IUserManager $userManager,
        private IGroupManager $groupManager,
        private LoggerInterface $logger,
        ?IL10N $l10n = null,
        private ?\OCA\Verein\Db\MemberPhotoMapper $photos = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    #[\Override]
    public function getAppId(): string {
        return self::APP_ID;
    }

    #[\Override]
    public function fetchAllForAddressBookHome(string $principalUri): array {
        try {
            return array_map(fn (Club $club) => $this->addressBook($club, $principalUri), $this->visibleClubs($principalUri));
        } catch (Throwable $e) {
            $this->logger->warning('Verein: could not provide the club address books', ['exception' => $e]);
            return [];
        }
    }

    #[\Override]
    public function hasAddressBookInAddressBookHome(string $principalUri, string $uri): bool {
        return $this->getAddressBookInAddressBookHome($principalUri, $uri) !== null;
    }

    #[\Override]
    public function getAddressBookInAddressBookHome(string $principalUri, string $uri): ?ExternalAddressBook {
        try {
            foreach ($this->visibleClubs($principalUri) as $club) {
                if ($uri === self::URI_PREFIX . $club->getId()) {
                    return $this->addressBook($club, $principalUri);
                }
            }
        } catch (Throwable $e) {
            $this->logger->warning('Verein: could not provide a club address book', ['exception' => $e]);
        }
        return null;
    }

    /** @return Club[] the clubs whose address book the user behind $principalUri may see */
    private function visibleClubs(string $principalUri): array {
        if (!preg_match('#^principals/users/([^/]+)$#', $principalUri, $m)) {
            return [];
        }
        $user = $this->userManager->get(urldecode($m[1]));
        if ($user === null || !$user->isEnabled()) {
            return [];
        }
        $userGroups = $this->groupManager->getUserGroupIds($user);
        if ($userGroups === []) {
            return [];
        }
        return array_values(array_filter(
            $this->clubs->findAll(),
            fn (Club $club) => array_intersect($club->getAddressBookGroupsArray(), $userGroups) !== []
        ));
    }

    private function addressBook(Club $club, string $principalUri): ClubAddressBook {
        $clubId = $club->getId();
        return new ClubAddressBook(
            self::URI_PREFIX . $clubId,
            $this->l->t('Members %s', [$club->getName()]),
            $principalUri,
            fn () => (new ClubCards($this->l))->build(
                $club,
                $this->members->findByClub($clubId),
                $this->groups->currentGroupNames($clubId),
                in_array('photo', $club->getAddressBookFieldList(), true) ? ($this->photos?->metaByClub($clubId) ?? []) : [],
                $this->photos === null ? null : function (int $memberId) use ($clubId): ?string {
                    $photo = $this->photos->findOne($clubId, $memberId);
                    $jpeg = $photo !== null && $photo->getInAddressBook() ? base64_decode((string)$photo->getPhoto(), true) : false;
                    return $jpeg === false ? null : $jpeg;
                }
            )
        );
    }
}
