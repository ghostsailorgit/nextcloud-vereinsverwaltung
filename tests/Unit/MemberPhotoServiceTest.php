<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\MemberPhoto;
use OCA\Verein\Db\MemberPhotoMapper;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\MemberPhotoService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Member photos (#69): what an upload must be, what is stored, and that a failed upload changes nothing.
 *
 * @requires extension gd
 */
class MemberPhotoServiceTest extends TestCase {
    private MemberPhotoMapper&MockObject $mapper;
    private MemberPhotoService $service;
    private ?MemberPhoto $stored = null;

    protected function setUp(): void {
        $this->mapper = $this->createMock(MemberPhotoMapper::class);
        $this->mapper->method('findOne')->willReturnCallback(fn () => $this->stored);
        $this->service = new MemberPhotoService($this->mapper, l10n: SourceL10n::fromAppLanguage('de'));
    }

    private static function image(int $width, int $height, string $type = 'jpeg', bool $transparent = false): string {
        $img = imagecreatetruecolor($width, $height);
        if ($transparent) {
            imagesavealpha($img, true);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        } else {
            imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        }
        ob_start();
        match ($type) {
            'png' => imagepng($img),
            'gif' => imagegif($img),
            default => imagejpeg($img),
        };
        return (string)ob_get_clean();
    }

    /** A JPEG with an EXIF segment carrying a marker text (as a camera would add GPS data). */
    private static function jpegWithExif(): string {
        $jpeg = self::image(40, 30);
        $tiff = "MM\x00\x2A\x00\x00\x00\x08" . "\x00\x01" . "\x01\x0E\x00\x02\x00\x00\x00\x0C\x00\x00\x00\x1A" . "\x00\x00\x00\x00" . "SECRET-GPS\x00\x00";
        $app1 = "Exif\x00\x00" . $tiff;
        return "\xFF\xD8" . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    }

    public function testALargePhotoIsReducedAndGetsASquareThumbnail(): void {
        [$full, $thumb] = $this->service->convert(self::image(2000, 1000));
        $this->assertSame([512, 256, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($full), 0, 3));
        $this->assertSame([64, 64, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($thumb), 0, 3));
    }

    public function testASmallPhotoIsNotEnlarged(): void {
        [$full] = $this->service->convert(self::image(100, 120, 'png'));
        $this->assertSame([100, 120, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($full), 0, 3));
    }

    public function testExifDataIsNotKept(): void {
        $upload = self::jpegWithExif();
        $this->assertStringContainsString('SECRET-GPS', $upload);
        [$full, $thumb] = $this->service->convert($upload);
        $this->assertStringNotContainsString('SECRET-GPS', $full);
        $this->assertStringNotContainsString('Exif', $full);
        $this->assertStringNotContainsString('Exif', $thumb);
    }

    public function testTransparencyBecomesWhite(): void {
        [$full] = $this->service->convert(self::image(20, 20, 'png', true));
        $rgb = imagecolorat(imagecreatefromstring($full), 10, 10);
        $this->assertGreaterThan(240, ($rgb >> 16) & 0xFF);
        $this->assertGreaterThan(240, $rgb & 0xFF);
    }

    /** @return array<string, array{string}> */
    public static function refused(): array {
        return [
            'GIF' => [self::image(10, 10, 'gif')],
            'no image' => ['%PDF-1.4 not a photo'],
            'empty' => [''],
            'too large' => [str_repeat('x', MemberPhotoService::MAX_BYTES + 1)],
        ];
    }

    /** @dataProvider refused */
    public function testAFailedUploadLeavesTheStoredPhotoAlone(string $upload): void {
        $this->stored = new MemberPhoto();
        $this->mapper->expects($this->never())->method('update');
        $this->mapper->expects($this->never())->method('insert');
        $this->mapper->expects($this->never())->method('delete');
        $this->expectException(ValidationException::class);
        $this->service->store(1, 9, $upload);
    }

    public function testAReplacedPhotoKeepsItsAddressBookRelease(): void {
        $this->stored = new MemberPhoto();
        $this->stored->setClubId(1);
        $this->stored->setMemberId(9);
        $this->stored->setHash('old');
        $this->stored->setInAddressBook(true);
        $this->mapper->expects($this->once())->method('update')->willReturnArgument(0);

        $meta = $this->service->store(1, 9, self::image(50, 50));

        $this->assertTrue($meta['inAddressBook']);
        $this->assertSame(sha1(base64_decode($this->stored->getPhoto())), $meta['hash']);
        $this->assertNotSame('old', $meta['hash']);
    }

    public function testANewPhotoIsNotInTheAddressBook(): void {
        $saved = null;
        $this->mapper->expects($this->once())->method('insert')->willReturnCallback(function (MemberPhoto $p) use (&$saved) {
            $saved = $p;
            return $p;
        });
        $meta = $this->service->store(1, 9, self::image(50, 50));
        $this->assertFalse($meta['inAddressBook']);
        $this->assertSame([1, 9], [$saved->getClubId(), $saved->getMemberId()]);
    }

    public function testTheReleaseNeedsAPhoto(): void {
        $this->expectException(NotFoundException::class);
        $this->service->setInAddressBook(1, 9, true);
    }

    public function testNoPhotoIsNotFound(): void {
        $this->expectException(NotFoundException::class);
        $this->service->image(1, 9);
    }
}
