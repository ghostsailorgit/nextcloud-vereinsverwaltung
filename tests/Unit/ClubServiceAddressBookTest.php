<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\Club;
use OCA\Verein\Db\ClubAccountMapper;
use OCA\Verein\Db\ClubMapper;
use OCA\Verein\Db\FeeRateMapper;
use OCA\Verein\Db\MembershipMapper;
use OCA\Verein\Db\RoleMapper;
use OCA\Verein\Db\UserRoleMapper;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\AuditLogService;
use OCA\Verein\Service\ClubService;
use OCA\Verein\Service\RBAC\RoleService;
use OCA\Verein\Service\ValidationService;
use PHPUnit\Framework\TestCase;

/**
 * Who sees the club address book and which optional fields it shows (tab "Club").
 */
class ClubServiceAddressBookTest extends TestCase {
    private Club $club;

    private function service(?AuditLogService $audit = null): ClubService {
        $this->club ??= $this->club();
        $clubs = $this->createMock(ClubMapper::class);
        $clubs->method('find')->willReturnCallback(fn () => $this->club);
        $clubs->method('findAll')->willReturnCallback(fn () => [$this->club]);
        $clubs->method('update')->willReturnArgument(0);
        return new ClubService($clubs, $this->createMock(ClubAccountMapper::class), $this->createMock(MembershipMapper::class),
            $this->createMock(UserRoleMapper::class), $this->createMock(RoleService::class), new ValidationService(),
            $this->createMock(RoleMapper::class), $this->createMock(FeeRateMapper::class), $audit,
            l10n: SourceL10n::fromAppLanguage('de'));
    }

    private function club(): Club {
        $club = new Club();
        $club->setId(1);
        $club->setName('Musterverein');
        return $club;
    }

    public function testGroupsAndFieldsAreStored(): void {
        $club = $this->service()->update(1, ['name' => 'Musterverein', 'addressBookGroups' => 'vorstand, trainer;vorstand', 'addressBookFields' => 'birthDate,address']);

        $this->assertSame(['vorstand', 'trainer'], $club->getAddressBookGroupsArray());
        $this->assertSame(['address', 'birthDate'], $club->getAddressBookFieldList(), 'stored in a fixed order');
        $json = $club->jsonSerialize();
        $this->assertSame(['vorstand', 'trainer'], $json['addressBookGroups']);
        $this->assertSame(['address', 'birthDate'], $json['addressBookFields']);
    }

    public function testNotSentMeansUnchangedAndEmptyMeansNobody(): void {
        $service = $this->service();
        $service->update(1, ['name' => 'Musterverein', 'addressBookGroups' => 'vorstand', 'addressBookFields' => 'address']);

        $club = $service->update(1, ['name' => 'Musterverein', 'calendarGroups' => 'mitglieder']);
        $this->assertSame(['vorstand'], $club->getAddressBookGroupsArray(), 'a caller that does not know the setting keeps it');
        $this->assertSame(['address'], $club->getAddressBookFieldList());

        $club = $service->update(1, ['name' => 'Musterverein', 'addressBookGroups' => '', 'addressBookFields' => '']);
        $this->assertSame([], $club->getAddressBookGroupsArray());
        $this->assertSame([], $club->getAddressBookFieldList());
    }

    public function testAnUnknownFieldIsRefused(): void {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Unbekanntes Feld für das Vereins-Adressbuch');
        $this->service()->update(1, ['name' => 'Musterverein', 'addressBookFields' => 'address,iban']);
    }

    public function testAChangeIsLogged(): void {
        $audit = $this->createMock(AuditLogService::class);
        $audit->method('diff')->willReturnCallback(fn (array $before, array $after) => array_filter(
            ['addressBookGroups' => ['old' => $before['addressBookGroups'], 'new' => $after['addressBookGroups']]],
            fn (array $c) => $c['old'] !== $c['new']
        ));
        $audit->expects($this->once())->method('record')->with(1, 'club', 1, 'update', ['addressBookGroups' => ['old' => [], 'new' => ['vorstand']]]);

        $this->service($audit)->update(1, ['name' => 'Musterverein', 'addressBookGroups' => 'vorstand']);
    }
}
