<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Contacts\ClubCards;
use OCA\Verein\Db\Club;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\Membership;
use OCA\Verein\L10n\SourceL10n;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCard;
use Sabre\VObject\Reader;

/**
 * The club address book's cards (Contacts\ClubCards): who is in it, which fields, which categories.
 */
class ClubCardsTest extends TestCase {
    private function club(array $fields = []): Club {
        $c = new Club();
        $c->setId(7);
        $c->setName('Musterverein');
        $c->setAddressBookGroups(json_encode(['vorstand']));
        $c->setAddressBookFields(json_encode($fields));
        return $c;
    }

    private function member(int $id, string $first, string $name, array $opts = []): Member {
        $m = new Member();
        $m->setId($id);
        $m->setFirstName($first);
        $m->setName($name);
        $m->setEmail($opts['email'] ?? '');
        $m->setPhone($opts['phone'] ?? null);
        $m->setStreet($opts['street'] ?? null);
        $m->setPostalCode($opts['postalCode'] ?? null);
        $m->setCity($opts['city'] ?? null);
        $m->setAddress($opts['address'] ?? null);
        $m->setBirthDate($opts['birthDate'] ?? null);
        $m->setDeceased($opts['deceased'] ?? false);
        if (isset($opts['anonymized'])) {
            $m->setAnonymizedAt('2026-01-01 00:00:00');
        }
        $ms = new Membership();
        $ms->setMemberId($id);
        $ms->setClubId(7);
        $ms->setRole($opts['role'] ?? 'member');
        $ms->setOffice($opts['office'] ?? null);
        $ms->setJoinDate('2010-01-01');
        $ms->setLeaveDate($opts['leaveDate'] ?? null);
        $ms->setDeactivated($opts['deactivated'] ?? false);
        $m->setMembership($ms);
        return $m;
    }

    private function cards(array $members, array $fields = [], array $groups = []): array {
        return (new ClubCards(SourceL10n::fromAppLanguage('de')))->build($this->club($fields), $members, $groups);
    }

    private function parse(array $card): VCard {
        $vcard = Reader::read($card['data']);
        $this->assertInstanceOf(VCard::class, $vcard);
        $this->assertSame([], $vcard->validate(), 'valid vCard');
        return $vcard;
    }

    public function testOnlyActiveMembersAreInTheAddressBook(): void {
        $cards = $this->cards([
            $this->member(1, 'Anna', 'Aktiv'),
            $this->member(2, 'Ex', 'Mitglied', ['leaveDate' => '2020-12-31']),
            $this->member(3, 'Pause', 'Mitglied', ['deactivated' => true]),
            $this->member(4, 'Tot', 'Mitglied', ['deceased' => true]),
            $this->member(5, '', 'Anonymisiert', ['anonymized' => true]),
            $this->member(6, 'Bald', 'Weg', ['leaveDate' => '2999-12-31']),
        ]);

        $this->assertSame(['verein-club-7-member-1', 'verein-club-7-member-6'], array_column($cards, 'uid'));
        $this->assertSame('verein-club-7-member-1.vcf', $cards[0]['name']);
    }

    public function testNameEmailPhoneAndClubButNoAddressOrBirthDateUnlessSwitchedOn(): void {
        $member = $this->member(1, 'Erika', 'Mustermann', [
            'email' => 'erika@example.org', 'phone' => '+49 170 1234567',
            'street' => 'Musterweg 1', 'postalCode' => '12345', 'city' => 'Musterstadt', 'birthDate' => '1980-02-01',
        ]);

        $vcard = $this->parse($this->cards([$member])[0]);

        $this->assertSame('3.0', (string)$vcard->VERSION);
        $this->assertSame('verein-club-7-member-1', (string)$vcard->UID);
        $this->assertSame('Erika Mustermann', (string)$vcard->FN);
        $this->assertSame(['Mustermann', 'Erika', '', '', ''], $vcard->N->getParts());
        $this->assertSame('Musterverein', (string)$vcard->ORG);
        $this->assertSame('erika@example.org', (string)$vcard->EMAIL);
        $this->assertSame('+49 170 1234567', (string)$vcard->TEL);
        $this->assertNull($vcard->ADR, 'address only when the club switched it on');
        $this->assertNull($vcard->BDAY, 'date of birth only when the club switched it on');
        $this->assertNull($vcard->CATEGORIES, 'a plain member without office or groups has no categories');
    }

    public function testEmptyEmailAndPhoneAreLeftOut(): void {
        $vcard = $this->parse($this->cards([$this->member(1, 'Ohne', 'Kontakt')])[0]);

        $this->assertNull($vcard->EMAIL);
        $this->assertNull($vcard->TEL);
    }

    public function testAddressAndDateOfBirthWhenSwitchedOn(): void {
        $cards = $this->cards([
            $this->member(1, 'Erika', 'Mustermann', ['street' => 'Musterweg 1', 'postalCode' => '12345', 'city' => 'Musterstadt', 'birthDate' => '1980-02-01 00:00:00']),
            $this->member(2, 'Alt', 'Adresse', ['address' => 'Musterweg 2, 12345 Musterstadt', 'birthDate' => '1980-02-31']),
            $this->member(3, 'Kein', 'Wohnort'),
        ], ['address', 'birthDate']);

        // sorted by name: Adresse, Mustermann, Wohnort
        $this->assertSame(['verein-club-7-member-2', 'verein-club-7-member-1', 'verein-club-7-member-3'], array_column($cards, 'uid'));
        $first = $this->parse($cards[1]);
        $this->assertSame(['', '', 'Musterweg 1', 'Musterstadt', '', '12345', ''], $first->ADR->getParts());
        $this->assertStringContainsString('1980', (string)$first->BDAY);
        $this->assertStringContainsString('02', (string)$first->BDAY);

        $legacy = $this->parse($cards[0]);
        $this->assertSame(['', '', 'Musterweg 2, 12345 Musterstadt', '', '', '', ''], $legacy->ADR->getParts(), 'old one-field address');
        $this->assertNull($legacy->BDAY, 'an impossible date is left out');

        $this->assertNull($this->parse($cards[2])->ADR, 'no address at all = no ADR');
    }

    public function testPositionOfficeAndGroupsBecomeCategories(): void {
        $cards = $this->cards([
            $this->member(1, 'Vera', 'Vorstand', ['role' => 'admin', 'office' => '1. Vorsitz']),
            $this->member(2, 'Kai', 'Kasse', ['role' => 'treasurer']),
            $this->member(3, 'Tom', 'Trainer', ['office' => 'Trainer']),
        ], [], [
            1 => ['Vorstand', 'Jugend, U18'],
            3 => ['Trainer', 'Montagsgruppe'],
        ]);
        $byUid = [];
        foreach ($cards as $card) {
            $byUid[$card['uid']] = $this->parse($card);
        }

        $this->assertSame(['Vorstand', '1. Vorsitz', 'Jugend, U18'], $byUid['verein-club-7-member-1']->CATEGORIES->getParts(),
            'position in the user\'s language, a group with the same name only once, a comma inside a group name survives');
        $this->assertSame(['Kassierer'], $byUid['verein-club-7-member-2']->CATEGORIES->getParts());
        $this->assertSame(['Trainer', 'Montagsgruppe'], $byUid['verein-club-7-member-3']->CATEGORIES->getParts(), 'office and group of the same name once');
    }

    public function testSortedByNameAndStableSoTheETagOnlyChangesWithTheContent(): void {
        $members = [
            $this->member(1, 'Zoe', 'Zander', ['phone' => '1']),
            $this->member(2, 'Anna', 'Abel'),
            $this->member(3, 'Bert', 'abel'),
        ];

        $first = $this->cards($members);
        $second = $this->cards($members);

        $this->assertSame(['verein-club-7-member-2', 'verein-club-7-member-3', 'verein-club-7-member-1'], array_column($first, 'uid'));
        $this->assertSame($first, $second, 'no timestamps in the cards');
        $members[0]->setPhone('2');
        $third = $this->cards($members);
        $this->assertNotSame($first[2]['etag'], $third[2]['etag'], 'changed phone = new ETag');
        $this->assertSame($first[0]['etag'], $third[0]['etag'], 'other cards keep their ETag');
        $this->assertMatchesRegularExpression('/^"[0-9a-f]{32}"$/', $first[0]['etag']);
    }

    public function testTheClubSettingsAreReadDefensively(): void {
        $club = new Club();
        $club->setAddressBookGroups('not json');
        $club->setAddressBookFields(json_encode(['birthDate', 'iban', 'address', 'birthDate']));

        $this->assertSame([], $club->getAddressBookGroupsArray());
        $this->assertSame(['address', 'birthDate'], $club->getAddressBookFieldList(), 'only known optional fields, never e.g. the IBAN');
        $this->assertSame([], (new Club())->getAddressBookGroupsArray(), 'not set = nobody');
    }

    /** #69: a photo only with the club's field and the member's release; loaded only when the card is fetched */
    public function testPhotoOnlyWithTheClubFieldAndTheRelease(): void {
        $jpeg = "\xFF\xD8\xFF\xE0fake-jpeg";
        $loaded = [];
        $loader = function (int $id) use ($jpeg, &$loaded) {
            $loaded[] = $id;
            return $jpeg;
        };
        $members = [$this->member(1, 'Max', 'Mustermann'), $this->member(2, 'Erika', 'Musterfrau'), $this->member(3, 'Otto', 'Normal')];
        $photos = [1 => ['hash' => 'h1', 'inAddressBook' => true], 2 => ['hash' => 'h2', 'inAddressBook' => false]];
        $build = fn (array $fields, array $photos) => array_column(
            (new ClubCards(SourceL10n::fromAppLanguage('de')))->build($this->club($fields), $members, [], $photos, $loader),
            null,
            'uid'
        );

        $without = $build([], $photos);
        $with = $build(['photo'], $photos);
        $this->assertSame([], $loaded, 'listing the cards loads no picture');

        $max = 'verein-club-7-member-1';
        $this->assertIsString($without[$max]['data'], 'club field off: no photo');
        $this->assertNotSame($without[$max]['etag'], $with[$max]['etag'], 'the ETag changes when the photo appears');
        $this->assertSame(array_keys($without), array_keys($with), 'UIDs stay');
        $this->assertSame($without['verein-club-7-member-2'], $with['verein-club-7-member-2'], 'not released: unchanged');
        $this->assertSame($without['verein-club-7-member-3'], $with['verein-club-7-member-3'], 'no photo: unchanged');

        $data = ($with[$max]['data'])();
        $this->assertSame([1], $loaded);
        $card = $this->parse(['data' => $data]);
        $this->assertSame($jpeg, $card->PHOTO->getValue());
        $this->assertSame('JPEG', (string)$card->PHOTO['TYPE']);
        $this->assertSame($data, ($with[$max]['data'])(), 'running it again gives the same card (one PHOTO)');

        $replaced = $build(['photo'], [1 => ['hash' => 'h1-new', 'inAddressBook' => true]] + $photos);
        $this->assertNotSame($with[$max]['etag'], $replaced[$max]['etag'], 'a new photo changes the ETag');
        $this->assertSame($with[$max]['etag'], $build(['photo'], $photos)[$max]['etag'], 'the same data gives the same ETag');
    }

    public function testAMissingPhotoGivesACardWithoutPhoto(): void {
        $cards = (new ClubCards(SourceL10n::fromAppLanguage('de')))->build(
            $this->club(['photo']),
            [$this->member(1, 'Max', 'Mustermann')],
            [],
            [1 => ['hash' => 'h1', 'inAddressBook' => true]],
            fn () => null
        );
        $card = $this->parse(['data' => ($cards[0]['data'])()]);
        $this->assertNull($card->PHOTO);
    }
}
