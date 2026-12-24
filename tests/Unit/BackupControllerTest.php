<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Controller\BackupController;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\BackupAccess;
use OCA\Verein\Service\BackupService;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class BackupControllerTest extends TestCase {
    /** A backup with many photos can be larger than an upload may be: the answer names the way that still works. */
    public function testATooLargeUploadPointsToTheCommand(): void {
        $file = tempnam(sys_get_temp_dir(), 'verein');
        $uploads = [
            'over the app\'s limit' => ['error' => UPLOAD_ERR_OK, 'size' => BackupService::MAX_UPLOAD_BYTES + 1, 'tmp_name' => $file],
            'over PHP\'s limit' => ['error' => UPLOAD_ERR_INI_SIZE, 'size' => 0, 'tmp_name' => ''],
        ];
        foreach ($uploads as $case => $upload) {
            $request = $this->createMock(IRequest::class);
            $request->method('getUploadedFile')->willReturn($upload);
            $controller = new BackupController('verein', $request, $this->createMock(BackupService::class), $this->createMock(IUserSession::class),
                $this->createMock(BackupAccess::class), SourceL10n::fromAppLanguage('de'));

            $response = $controller->previewUpload();

            $this->assertSame(400, $response->getStatus(), $case);
            $this->assertStringContainsString('occ verein:backup:restore', $response->getData()['message'], $case);
        }
        unlink($file);
    }

    public function testTheLimitFitsAClubWithManyPhotos(): void {
        // a photo is about 50 kB and hardly compresses
        $this->assertGreaterThan(1500 * 50_000, BackupService::MAX_UPLOAD_BYTES);
    }
}
