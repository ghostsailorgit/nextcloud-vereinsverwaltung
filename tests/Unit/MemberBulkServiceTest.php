<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\CustomField;
use OCA\Verein\Db\FeeRate;
use OCA\Verein\Db\FeeRateMapper;
use OCA\Verein\Db\Member;
use OCA\Verein\Db\Membership;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\ClubGroupService;
use OCA\Verein\Service\CustomFieldService;
use OCA\Verein\Service\MemberBulkService;
use OCA\Verein\Service\MemberService;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/** #75: one change for many members - preview = the same run rolled back, all or nothing, permissions passed in. */
class MemberBulkServiceTest extends TestCase {
    private const CLUB = 3;

    private MemberService $members;
    private CustomFieldService $fields;
    private ClubGroupService $groups;
    private IDBConnection $db;
    private FeeRateMapper $feeRates;
    private MemberBulkService $service;

    protected function setUp(): void {
        $this->members = $this->createMock(MemberService::class);
        $this->fields = $this->createMock(CustomFieldService::class);
        $this->groups = $this->createMock(ClubGroupService::class);
        $this->db = $this->createMock(IDBConnection::class);
        $this->feeRates = $this->createMock(FeeRateMapper::class);
        $this->members->method('findAll')->willReturn([
            $this->member(1, 'Max', 'Mustermann'),
            $this->member(2, 'Erika', 'Musterfrau'),
            $this->member(3, 'Otto', 'Normalverbraucher', '2020-12-31'),
        ]);
        $this->service = new MemberBulkService($this->members, $this->fields, $this->groups, $this->db, $this->feeRates, null, SourceL10n::fromAppLanguage('de'));
    }

    private function member(int $id, string $first, string $name, ?string $left = null): Member {
        $m = new Member();
        $m->setId($id);
        $m->setFirstName($first);
        $m->setName($name);
        $ms = new Membership();
        $ms->setMemberId($id);
        $ms->setClubId(self::CLUB);
        $ms->setJoinDate('2010-01-01');
        $ms->setLeaveDate($left);
        $m->setMembership($ms);
        return $m;
    }

    private function field(int $id): void {
        $f = new CustomField();
        $f->setId($id);
        $f->setClubId(self::CLUB);
        $f->setLabel('Trainerlizenz');
        $f->setType('text');
        $this->fields->method('fields')->willReturn([$f]);
        $this->fields->method('validateValues')->willReturnCallback(fn ($club, $raw) => array_map(fn ($v) => $v === '' ? null : $v, $raw));
    }

    public function testPreviewRollsBackAndApplyCommits(): void {
        $this->field(7);
        $this->fields->method('valuesFor')->willReturn([]);
        $this->db->expects($this->exactly(2))->method('beginTransaction');
        $this->db->expects($this->once())->method('rollBack');
        $this->db->expects($this->once())->method('commit');

        $preview = $this->service->run(self::CLUB, [1, 2], 'field', ['fieldId' => 7, 'value' => 'C'], false);
        $this->assertFalse($preview['applied']);
        $this->assertSame(2, $preview['changed']);
        $applied = $this->service->run(self::CLUB, [1, 2], 'field', ['fieldId' => 7, 'value' => 'C'], true);
        $this->assertTrue($applied['applied']);
        $this->assertSame('Mustermann, Max', $applied['items'][0]['name']);
    }

    public function testMembersOutsideTheClubOrTheUsersGroupsAreNotFound(): void {
        $this->field(7);
        $this->fields->method('valuesFor')->willReturn([]);
        $this->fields->expects($this->once())->method('saveValues')->with(self::CLUB, 1, [7 => 'C']);

        $result = $this->service->run(self::CLUB, [1, 2, 99], 'field', ['fieldId' => 7, 'value' => 'C'], true, null, [1]);
        $this->assertSame(1, $result['changed']);
        $this->assertSame(2, $result['skipped']);
        $this->assertSame('Mitglied nicht gefunden', $result['items'][1]['reason']);
        $this->assertNull($result['items'][2]['name']);
    }

    public function testOnlyEmptyKeepsFilledInValues(): void {
        $this->field(7);
        $this->fields->method('valuesFor')->willReturnCallback(fn ($club, $id) => $id === 1 ? [7 => 'B'] : []);
        $this->fields->expects($this->once())->method('saveValues')->with(self::CLUB, 2, [7 => 'C']);

        $result = $this->service->run(self::CLUB, [1, 2], 'field', ['fieldId' => 7, 'value' => 'C', 'onlyEmpty' => true], true);
        $this->assertSame(['unchanged', 'changed'], array_column($result['items'], 'result'));
        $this->assertSame('Bereits ausgefüllt', $result['items'][0]['reason']);
    }

    public function testAFieldTheUserMayNotChangeIsRefusedBeforeAnything(): void {
        $this->field(7);
        $this->db->expects($this->never())->method('beginTransaction');
        $this->expectException(ValidationException::class);
        $this->service->run(self::CLUB, [1], 'field', ['fieldId' => 7, 'value' => 'C'], true, [8]);
    }

    public function testGroupSkipsFormerMembersAndThoseAlreadyIn(): void {
        $this->groups->method('list')->willReturn([['id' => 5, 'name' => 'Judo']]);
        $this->groups->method('isInGroupOn')->willReturnCallback(fn ($group, $member) => $member === 2);
        $this->groups->expects($this->once())->method('addMember')->with(self::CLUB, 5, 1, '2026-12-01');

        $result = $this->service->run(self::CLUB, [1, 2, 3], 'group', ['groupId' => 5, 'joinedOn' => '2026-12-01'], true);
        $this->assertSame(['changed', 'unchanged', 'skipped'], array_column($result['items'], 'result'));
    }

    public function testUnknownGroupOrDateIsRefused(): void {
        $this->groups->method('list')->willReturn([['id' => 5, 'name' => 'Judo']]);
        try {
            $this->service->run(self::CLUB, [1], 'group', ['groupId' => 6], true);
            $this->fail('unknown group accepted');
        } catch (ValidationException $e) {
        }
        $this->expectException(ValidationException::class);
        $this->service->run(self::CLUB, [1], 'group', ['groupId' => 5, 'joinedOn' => '31.12.2026'], true);
    }

    public function testFeeRateMustBeOneOfTheClubs(): void {
        $rate = new FeeRate();
        $rate->setId(4);
        $rate->setClubId(self::CLUB);
        $this->feeRates->method('findByClub')->willReturn([$rate]);
        $this->members->method('setFeeRate')->willReturnCallback(fn ($club, $id, $rate) => $id === 1);

        $result = $this->service->run(self::CLUB, [1, 2], 'feeRate', ['feeRateId' => '4'], true);
        $this->assertSame(['changed', 'unchanged'], array_column($result['items'], 'result'));

        $this->expectException(ValidationException::class);
        $this->service->run(self::CLUB, [1], 'feeRate', ['feeRateId' => '9'], true);
    }

    public function testAValidationErrorOfOneMemberSkipsOnlyThatMember(): void {
        $this->groups->method('list')->willReturn([['id' => 5, 'name' => 'Judo']]);
        $this->groups->method('addMember')->willReturnCallback(function ($club, $group, $member) {
            if ($member === 2) {
                throw new ValidationException('überschneidet sich');
            }
            return new \OCA\Verein\Db\ClubGroupMember();
        });
        $result = $this->service->run(self::CLUB, [1, 2], 'group', ['groupId' => 5, 'joinedOn' => '2026-12-01'], true);
        $this->assertSame(['changed', 'skipped'], array_column($result['items'], 'result'));
        $this->assertSame('überschneidet sich', $result['items'][1]['reason']);
    }

    public function testNothingSelectedOrUnknownActionIsRefused(): void {
        try {
            $this->service->run(self::CLUB, [], 'field', [], false);
            $this->fail('empty selection accepted');
        } catch (ValidationException $e) {
        }
        $this->expectException(ValidationException::class);
        $this->service->run(self::CLUB, [1], 'delete', [], false);
    }
}
