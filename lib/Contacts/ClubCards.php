<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Verein\Contacts;

use OCA\Verein\Db\Club;
use OCA\Verein\Db\Member;
use OCA\Verein\L10n\SourceL10n;
use OCP\IL10N;
use Sabre\VObject\Component\VCard;

/**
 * Builds the vCards of one club's address book from the member data (no CardDAV classes involved, so it is
 * unit-tested on its own; ClubAddressBook only serves the result).
 *
 * Who is in it: the same rule as the club calendar - active members only, not former (left, deceased), deactivated
 * or anonymized ones, so leaving or deactivating takes effect immediately.
 * What is in it: name, email, phone and the club as organisation; address and birth date only if the club switched
 * them on (Club::getAddressBookFieldList()). Categories (shown as groups by the Contacts app and many clients): the
 * position if it is not plain "member", the office and the groups inside the club the person is in now.
 *
 * The output depends on the data only (no timestamps), so an ETag changes exactly when a card's content changes.
 *
 * Photo (#69): only with the optional field "photo" switched on for the club and the member's photo released for the
 * address book. Its bytes are loaded only when a card's content is actually fetched (`data` is then a closure);
 * listing the cards and their ETags uses the photo's hash, so a big club does not load every picture on each sync.
 */
class ClubCards {
    private IL10N $l;

    public function __construct(?IL10N $l10n = null) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /**
     * @param Member[] $members the club's members, loaded with their membership in this club
     * @param array<int, string[]> $groupNames member id => names of the groups inside the club they are in now
     * @param array<int, array{hash: string, inAddressBook: bool}> $photos member id => photo meta (MemberPhotoMapper::metaByClub())
     * @param (\Closure(int): ?string)|null $photoLoader member id => JPEG bytes of the photo in this club
     * @return list<array{name: string, uid: string, data: string|\Closure(): string, etag: string}> sorted by name
     */
    public function build(Club $club, array $members, array $groupNames = [], array $photos = [], ?\Closure $photoLoader = null): array {
        $fields = $club->getAddressBookFieldList();
        $withPhotos = in_array('photo', $fields, true) && $photoLoader !== null;
        $cards = [];
        foreach ($members as $member) {
            if ($member->isFormer() || $member->getDeactivated() || $member->getAnonymizedAt() !== null) {
                continue;
            }
            $uid = 'verein-club-' . $club->getId() . '-member-' . $member->getId();
            $card = $this->vcard($club, $member, $uid, $fields, $groupNames[$member->getId()] ?? []);
            $data = $card->serialize();
            $etag = md5($data);
            $photo = $photos[$member->getId()] ?? null;
            if ($withPhotos && $photo !== null && $photo['inAddressBook'] && $photo['hash'] !== '') {
                $etag = md5($data . '|photo:' . $photo['hash']);
                $memberId = $member->getId();
                $data = function () use ($card, $photoLoader, $memberId): string {
                    // a copy: the closure may run once per request for the same card
                    $withPhoto = clone $card;
                    $jpeg = $photoLoader($memberId);
                    if ($jpeg !== null && $jpeg !== '') {
                        $withPhoto->add('PHOTO', $jpeg, ['ENCODING' => 'b', 'TYPE' => 'JPEG']);
                    }
                    return $withPhoto->serialize();
                };
            }
            $cards[] = [
                'name' => $uid . '.vcf',
                'uid' => $uid,
                'data' => $data,
                'etag' => '"' . $etag . '"',
                'sort' => mb_strtolower($member->getName() . ' ' . ($member->getFirstName() ?? '')) . ' ' . $member->getId(),
            ];
        }
        usort($cards, fn (array $a, array $b) => strcmp($a['sort'], $b['sort']));
        return array_map(fn (array $c) => ['name' => $c['name'], 'uid' => $c['uid'], 'data' => $c['data'], 'etag' => $c['etag']], $cards);
    }

    /**
     * @param string[] $fields optional fields switched on for the club
     * @param string[] $groups names of the groups inside the club the person is in now
     */
    private function vcard(Club $club, Member $member, string $uid, array $fields, array $groups): VCard {
        $card = new VCard([
            'VERSION' => '3.0',
            'PRODID' => '-//Nextcloud Vereinsverwaltung//Club address book//EN',
            'UID' => $uid,
            'FN' => $member->getFullName(),
        ]);
        $card->add('N', [$member->getName(), (string)($member->getFirstName() ?? ''), '', '', '']);
        $card->add('ORG', [$club->getName()]);

        $email = trim($member->getEmail());
        if ($email !== '') {
            // no TYPE: "INTERNET" is valid vCard 3.0 but the Contacts app shows it as a confusing label
            $card->add('EMAIL', $email);
        }
        $phone = trim((string)($member->getPhone() ?? ''));
        if ($phone !== '') {
            $card->add('TEL', $phone, ['TYPE' => 'VOICE']);
        }

        if (in_array('address', $fields, true)) {
            $street = trim((string)($member->getStreet() ?? ''));
            $postalCode = trim((string)($member->getPostalCode() ?? ''));
            $city = trim((string)($member->getCity() ?? ''));
            if ($street === '' && $postalCode === '' && $city === '') {
                // older records keep the whole address in one field
                $street = trim((string)($member->getAddress() ?? ''));
            }
            if ($street !== '' || $postalCode !== '' || $city !== '') {
                $card->add('ADR', ['', '', $street, $city, '', $postalCode, ''], ['TYPE' => 'HOME']);
            }
        }
        if (in_array('birthDate', $fields, true)) {
            $birth = substr((string)($member->getBirthDate() ?? ''), 0, 10);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth) && checkdate((int)substr($birth, 5, 2), (int)substr($birth, 8, 2), (int)substr($birth, 0, 4))) {
                $card->add('BDAY', $birth, ['VALUE' => 'DATE']);
            }
        }

        $categories = $this->categories($member, $groups);
        if ($categories !== []) {
            $card->add('CATEGORIES', $categories);
        }
        return $card;
    }

    /**
     * @param string[] $groups
     * @return string[] position (not for plain members), office, groups - without repeats, in that order
     */
    private function categories(Member $member, array $groups): array {
        $list = [];
        $position = match ($member->getRole()) {
            'admin' => $this->l->t('Board'),
            'treasurer' => $this->l->t('Treasurer'),
            default => null,
        };
        if ($position !== null) {
            $list[] = $position;
        }
        $office = trim((string)($member->getMembership()?->getOffice() ?? ''));
        if ($office !== '') {
            $list[] = $office;
        }
        foreach ($groups as $group) {
            $list[] = trim($group);
        }
        $seen = [];
        $out = [];
        foreach ($list as $entry) {
            $key = mb_strtolower($entry);
            if ($entry === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $entry;
        }
        return $out;
    }
}
