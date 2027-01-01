<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Attributes\RequirePermission;
use OCA\Verein\Controller\SepaController;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Service\Export\CsvExporter;
use OCA\Verein\Service\SepaPrenotificationService;
use OCA\Verein\Service\SepaService;
use OCP\App\IAppManager;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SepaControllerTest extends TestCase {
    private SepaService&MockObject $sepa;
    private SepaPrenotificationService&MockObject $notice;
    private mixed $paid = null;
    private SepaController $controller;

    protected function setUp(): void {
        $this->sepa = $this->createMock(SepaService::class);
        $this->notice = $this->createMock(SepaPrenotificationService::class);
        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->willReturnCallback(fn (string $key, $default = null) => $key === 'paid' ? $this->paid ?? $default : $default);
        $this->controller = new SepaController('verein', $request, $this->sepa, $this->notice, $this->createMock(CsvExporter::class), $this->createMock(IAppManager::class));
    }

    /** Anything unclear must open the fees again rather than mark money as received. */
    public function testOnlyAClearYesMarksACollectionAsPaid(): void {
        $seen = [];
        $this->sepa->method('closeCollection')->willReturnCallback(function (int $club, int $run, bool $paid) use (&$seen): int {
            $seen[] = $paid;
            return 2;
        });
        foreach (['1', 'true', true, '0', 'false', '', null, 'maybe'] as $this->paid) {
            $this->assertSame(['status' => 'ok', 'changed' => 2], $this->controller->closeCollection(3, 5)->getData());
        }
        $this->assertSame([true, true, true, false, false, false, false, false], $seen);
    }

    public function testClosingACollectionNeedsBothPermissions(): void {
        $attributes = (new \ReflectionMethod(SepaController::class, 'closeCollection'))->getAttributes(RequirePermission::class);

        $this->assertEqualsCanonicalizing(['verein.sepa.export', 'verein.finance.write'], array_map(fn ($a) => $a->getArguments()[0], $attributes));
    }

    public function testACollectionOfAnotherClubIsNotFoundAndInternalErrorsStayInternal(): void {
        $this->sepa->method('closeCollection')->willThrowException(new NotFoundException('Collection not found'));
        $this->assertSame(404, $this->controller->closeCollection(3, 5)->getStatus());

        $this->sepa->method('previewSepaExport')->willThrowException(new \RuntimeException('SELECT secret'));
        $this->sepa->method('export')->willThrowException(new \RuntimeException('SELECT secret'));
        foreach ([$this->controller->preview(3), $this->controller->export(3)] as $response) {
            $this->assertSame(500, $response->getStatus());
            $this->assertStringNotContainsString('SELECT', json_encode($response->getData()));
        }
    }

    public function testTheAdvanceNoticeIsSentForTheChosenAccountAndDate(): void {
        $this->notice->expects($this->once())->method('send')->with(3, 7, '2027-02-01')->willReturn(['sent' => [], 'collectionDate' => '2027-02-01']);

        $this->assertSame('2027-02-01', $this->controller->notice(3, 7, '2027-02-01')->getData()['collectionDate']);
    }
}
