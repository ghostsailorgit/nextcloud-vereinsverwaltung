<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Attributes\RequirePermission;
use OCA\Verein\Controller\PaymentLinkController;
use OCA\Verein\Service\PaymentLinkService;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

class PaymentLinkControllerTest extends TestCase {
    private function controller(PaymentLinkService $links, array $params = []): PaymentLinkController {
        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->willReturnCallback(fn (string $name, $default = null) => ($params + ['clubId' => '3'])[$name] ?? $default);
        return new PaymentLinkController('verein', $request, $links);
    }

    public function testEveryActionNeedsTheRightToEditFees(): void {
        foreach (['index', 'send', 'check', 'withdraw', 'resolve'] as $action) {
            $attribute = (new \ReflectionMethod(PaymentLinkController::class, $action))->getAttributes(RequirePermission::class)[0];
            $this->assertSame(['verein.finance.write'], $attribute->getArguments(), $action);
        }
    }

    public function testFeeIdsArriveAsText(): void {
        $links = $this->createMock(PaymentLinkService::class);
        $links->expects($this->once())->method('send')->with(3, [1, 2])->willReturn(['sent' => [], 'failed' => []]);
        $this->assertSame(200, $this->controller($links, ['feeIds' => '1,x,2'])->send()->getStatus());
    }

    public function testCheckNowIsForThisClubOnly(): void {
        $links = $this->createMock(PaymentLinkService::class);
        $links->expects($this->once())->method('reconcile')->with(3);
        $links->method('overview')->willReturn(['configured' => true, 'mode' => 'test', 'fees' => [], 'unexpected' => []]);
        $this->assertSame('test', $this->controller($links)->check()->getData()['mode']);
    }
}
