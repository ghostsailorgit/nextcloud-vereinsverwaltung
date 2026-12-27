<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Attributes\RequirePermission;
use OCA\Verein\Controller\MollieController;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\Service\MollieKeyService;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

class MollieControllerTest extends TestCase {
    private const STATUS = ['configured' => true, 'mode' => 'test', 'profile' => 'Musterverein'];

    private function controller(MollieKeyService $keys, mixed $apiKey = null): MollieController {
        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->willReturnCallback(fn (string $name, $default = null) => $name === 'apiKey' ? $apiKey ?? $default : $default);
        return new MollieController('verein', $request, $keys);
    }

    /** Whoever manages the club sets its key, checked for the club in the address - no Nextcloud administrator needed. */
    public function testEveryActionNeedsClubManagementInThatClub(): void {
        foreach (['show', 'update', 'destroy'] as $action) {
            $method = new \ReflectionMethod(MollieController::class, $action);
            $attribute = $method->getAttributes(RequirePermission::class)[0];
            $this->assertSame(['verein.club.manage'], $attribute->getArguments(), $action);
            $this->assertStringContainsString('@NoAdminRequired', (string)$method->getDocComment(), $action);
        }
    }

    public function testSavingAnswersWithTheStatusOnly(): void {
        $keys = $this->createMock(MollieKeyService::class);
        $keys->expects($this->once())->method('save')->with(3, 'test_x')->willReturn(self::STATUS);

        $this->assertSame(['status' => 'ok', 'data' => self::STATUS], $this->controller($keys, 'test_x')->update(3)->getData());
    }

    public function testAKeyThatIsNoTextIsPassedOnAsEmpty(): void {
        $keys = $this->createMock(MollieKeyService::class);
        $keys->expects($this->once())->method('save')->with(3, '')->willThrowException(new ValidationException('no'));

        $this->assertSame(400, $this->controller($keys, ['test_x'])->update(3)->getStatus());
    }

    public function testRemoving(): void {
        $keys = $this->createMock(MollieKeyService::class);
        $keys->expects($this->once())->method('remove')->with(3);
        $this->assertSame(200, $this->controller($keys)->destroy(3)->getStatus());
    }
}
