<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Controller\MemberPhotoController;
use OCA\Verein\Db\Member;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\MemberPhotoService;
use OCA\Verein\Service\MemberScope;
use OCA\Verein\Service\MemberService;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Member photo endpoints (#69): only members of the club, only those the user reaches (department heads: their
 * groups), with the permission of the action.
 */
class MemberPhotoControllerTest extends TestCase {
    private MemberService&MockObject $members;
    private MemberPhotoService&MockObject $photos;
    private MemberScope&MockObject $scope;
    private MemberPhotoController $controller;
    /** @var array<string, mixed> */
    private array $params = ['clubId' => '3'];
    private Member $member;

    protected function setUp(): void {
        $this->members = $this->createMock(MemberService::class);
        $this->photos = $this->createMock(MemberPhotoService::class);
        $this->scope = $this->createMock(MemberScope::class);
        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->willReturnCallback(fn (string $key, $default = null) => $this->params[$key] ?? $default);
        $this->member = new Member();
        $this->member->setId(9);
        $this->controller = new MemberPhotoController('verein', $request, $this->photos, $this->members, $this->scope, SourceL10n::fromAppLanguage('de'));
    }

    public function testAMemberOfAnotherClubIsNotFound(): void {
        $this->members->method('find')->willThrowException(new NotFoundException('Mitglied nicht gefunden'));
        $this->photos->expects($this->never())->method('image');
        $this->photos->expects($this->never())->method('delete');
        $this->assertSame(404, $this->controller->show(9)->getStatus());
        $this->assertSame(404, $this->controller->destroy(9)->getStatus());
    }

    public function testOutsideTheDepartmentHeadsGroupsNothingHappens(): void {
        $this->members->method('find')->willReturn($this->member);
        $this->scope->method('check')->willReturnCallback(function (int $club, int $id, string $permission) {
            if ($permission === 'verein.member.manage') {
                throw new NotFoundException('Mitglied nicht gefunden');
            }
        });
        $this->photos->expects($this->never())->method('setInAddressBook');
        $this->photos->expects($this->never())->method('delete');
        $this->params['inAddressBook'] = '1';
        $this->assertSame(404, $this->controller->addressBook(9)->getStatus());
        $this->assertSame(404, $this->controller->destroy(9)->getStatus());
    }

    public function testTheReleaseIsPassedOn(): void {
        $this->members->method('find')->willReturn($this->member);
        $this->params['inAddressBook'] = '1';
        $this->photos->expects($this->once())->method('setInAddressBook')->with(3, 9, true)->willReturn(['hash' => 'h', 'inAddressBook' => true]);
        $response = $this->controller->addressBook(9);
        $this->assertSame(['photo' => 'h', 'photoInAddressBook' => true], $response->getData()['data']);
    }

    public function testAnAnonymizedPersonGetsNoPhoto(): void {
        $this->member->setAnonymizedAt('2026-01-01 00:00:00');
        $this->members->method('find')->willReturn($this->member);
        $this->photos->expects($this->never())->method('store');
        $this->assertSame(400, $this->controller->upload(9)->getStatus());
    }
}
