<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Controller\ExportController;
use OCA\Verein\Db\CustomField;
use OCA\Verein\Db\Fee;
use OCA\Verein\Db\Member;
use OCA\Verein\Service\CustomFieldService;
use OCA\Verein\Service\Export\CsvExporter;
use OCA\Verein\Service\Export\PdfExporter;
use OCA\Verein\Service\FeeService;
use OCA\Verein\Service\MemberScope;
use OCA\Verein\Service\MemberService;
use OCA\Verein\Service\RBAC\RoleService;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class ExportControllerTest extends TestCase {
    public function testTheFeeExportsGetTheNamesOfTheMembers(): void {
        $member = new Member();
        $member->setId(7);
        $member->setFirstName('Max');
        $member->setName('Mustermann');
        $fee = new Fee();
        $fee->setId(1);
        $fee->setMemberId(7);
        $members = $this->createMock(MemberService::class);
        $members->method('findAll')->with(3)->willReturn([$member]);
        $fees = $this->createMock(FeeService::class);
        $fees->method('findAll')->with(3)->willReturn([$fee]);

        // the response itself cannot be built with the OCP stubs (MemberControllerClubScopeTest)
        $csv = $this->createMock(CsvExporter::class);
        $csv->expects($this->once())->method('formatFees')->with([$fee], [7 => 'Max Mustermann'])->willReturn(['headers' => [], 'data' => []]);
        $csv->method('export')->willReturn(['content' => '', 'filename' => 'x.csv', 'mimeType' => 'text/csv']);
        $pdf = $this->createMock(PdfExporter::class);
        $pdf->expects($this->once())->method('exportFees')->with([$fee], [7 => 'Max Mustermann'])->willReturn(['content' => '', 'filename' => 'x.pdf', 'mimeType' => 'application/pdf']);

        $controller = new ExportController('verein', $this->createMock(IRequest::class), $members, $fees, $csv, $pdf);
        $controller->exportFeesAsCsv(3);
        $controller->exportFeesAsPdf(3);
    }

    /** @return array{0: Member, 1: Member} */
    private function members(): array {
        return array_map(function (int $id): Member {
            $member = new Member();
            $member->setId($id);
            $member->setName('Muster' . $id);
            $member->setIban('DE89370400440532013000');
            return $member;
        }, [7, 8]);
    }

    /** A department head gets the members of their groups only, without the bank details they may not read (#25, #101). */
    public function testTheMemberExportsAreLimitedToWhatTheUserMaySee(): void {
        [$own, $other] = $this->members();
        $members = $this->createMock(MemberService::class);
        $members->method('findAll')->with(3)->willReturn([$own, $other]);
        $scope = $this->createMock(MemberScope::class);
        $scope->method('filter')->with(3, [$own, $other])->willReturn([$own]);
        $scope->method('withoutBank')->willReturnCallback(fn (int $clubId, array $data) => ['iban' => null] + $data);
        $csv = $this->createMock(CsvExporter::class);
        $csv->expects($this->once())->method('formatMembers')
            ->with($this->callback(fn (array $rows) => array_column($rows, 'id') === [7] && $rows[0]['iban'] === null))
            ->willReturn(['headers' => [], 'data' => [[]]]);
        $csv->method('export')->willReturn(['content' => '', 'filename' => 'x.csv', 'mimeType' => 'text/csv']);
        $pdf = $this->createMock(PdfExporter::class);
        $pdf->expects($this->once())->method('exportMembers')->with([$own])->willReturn(['content' => '', 'filename' => 'x.pdf', 'mimeType' => 'application/pdf']);

        $controller = new ExportController('verein', $this->createMock(IRequest::class), $members, $this->createMock(FeeService::class), $csv, $pdf, scope: $scope);
        $controller->exportMembersAsCsv(3);
        $controller->exportMembersAsPdf(3);
    }

    public function testOwnFieldsTheUserMayNotSeeAreNotExported(): void {
        $members = $this->createMock(MemberService::class);
        $members->method('findAll')->willReturn($this->members());
        $field = new CustomField();
        $field->setId(1);
        $field->setLabel('Instrument');
        $roles = $this->createMock(RoleService::class);
        $roles->method('sectionRoleIds')->willReturn([4]);
        $customFields = $this->createMock(CustomFieldService::class);
        $customFields->method('access')->with(3, [4])->willReturn(['visible' => [1], 'editable' => []]);
        $customFields->expects($this->once())->method('fields')->with(3, [1])->willReturn([$field]);
        $customFields->expects($this->once())->method('valuesForClub')->with(3, [1])->willReturn([8 => [1 => 'Trompete']]);
        $customFields->method('display')->willReturnCallback(fn ($field, ?string $value) => (string)$value);
        $csv = $this->createMock(CsvExporter::class);
        $csv->method('formatMembers')->willReturn(['headers' => ['Name'], 'data' => [['Muster7'], ['Muster8']]]);
        $csv->expects($this->once())->method('export')->with([['Muster7', ''], ['Muster8', 'Trompete']], ['Name', 'Instrument'], 'members')
            ->willReturn(['content' => '', 'filename' => 'x.csv', 'mimeType' => 'text/csv']);

        (new ExportController('verein', $this->createMock(IRequest::class), $members, $this->createMock(FeeService::class), $csv, $this->createMock(PdfExporter::class),
            $customFields, $roles, $this->createMock(IUserSession::class)))->exportMembersAsCsv(3);
    }
}
