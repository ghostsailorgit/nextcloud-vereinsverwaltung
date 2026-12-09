<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Service;

use OCA\Verein\Db\MemberPhoto;
use OCA\Verein\Db\MemberPhotoMapper;
use OCA\Verein\Exception\NotFoundException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCP\IL10N;

/**
 * Member photos (#69), one per membership: each club keeps its own, so a photo never shows up in another club.
 *
 * An upload is checked (JPEG or PNG, at most MAX_BYTES and MAX_PIXELS) and re-encoded with GD - which drops EXIF
 * data such as GPS position and camera - into a JPEG of at most MAX_SIDE pixels and a square thumbnail for the
 * member list; the original is never stored. Everything is checked and converted before the stored photo is
 * touched, so a failed upload leaves the old one as it is.
 *
 * The photo shows in the club address book only if the club switched on the optional field "photo" and the photo is
 * released for it (inAddressBook, off by default) - see ClubCards.
 */
class MemberPhotoService {
    public const MAX_BYTES = 5 * 1024 * 1024;
    /** decoded size limit: a small file can expand into a huge bitmap */
    public const MAX_PIXELS = 40_000_000;
    public const MAX_SIDE = 512;
    public const THUMB_SIDE = 64;
    private const JPEG_QUALITY = 85;

    private IL10N $l;

    public function __construct(
        private MemberPhotoMapper $mapper,
        private ?AuditLogService $auditLog = null,
        ?IL10N $l10n = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /** @return array<int, array{hash: string, inAddressBook: bool}> member id => meta, no image data */
    public function metaForClub(int $clubId): array {
        return $this->mapper->metaByClub($clubId);
    }

    /** @return array{hash: string, inAddressBook: bool}|null */
    public function metaFor(int $clubId, int $memberId): ?array {
        $photo = $this->mapper->findOne($clubId, $memberId);
        return $photo === null ? null : ['hash' => (string)$photo->getHash(), 'inAddressBook' => $photo->getInAddressBook()];
    }

    /**
     * The JPEG bytes and its hash.
     *
     * @return array{data: string, hash: string}
     * @throws NotFoundException
     */
    public function image(int $clubId, int $memberId, bool $thumb = false): array {
        $photo = $this->mapper->findOne($clubId, $memberId);
        $data = $photo === null ? false : base64_decode((string)($thumb ? $photo->getThumb() : $photo->getPhoto()), true);
        if ($data === false || $data === '') {
            throw new NotFoundException($this->l->t('No photo'));
        }
        return ['data' => $data, 'hash' => (string)$photo->getHash()];
    }

    /**
     * Stores (or replaces) the photo of the member in this club. A replaced photo keeps its address book release.
     *
     * @return array{hash: string, inAddressBook: bool}
     * @throws ValidationException
     */
    public function store(int $clubId, int $memberId, string $upload): array {
        [$jpeg, $thumb] = $this->convert($upload);
        $photo = $this->mapper->findOne($clubId, $memberId);
        $isNew = $photo === null;
        if ($isNew) {
            $photo = new MemberPhoto();
            $photo->setClubId($clubId);
            $photo->setMemberId($memberId);
        }
        $photo->setPhoto(base64_encode($jpeg));
        $photo->setThumb(base64_encode($thumb));
        $photo->setHash(sha1($jpeg));
        $photo->setUpdatedAt(date('Y-m-d H:i:s'));
        $photo = $isNew ? $this->mapper->insert($photo) : $this->mapper->update($photo);
        $this->auditLog?->record($clubId, 'member', $memberId, $isNew ? 'photo_add' : 'photo_replace');
        return ['hash' => (string)$photo->getHash(), 'inAddressBook' => $photo->getInAddressBook()];
    }

    /** Removes the photo; no photo = nothing to do. */
    public function delete(int $clubId, int $memberId): void {
        $photo = $this->mapper->findOne($clubId, $memberId);
        if ($photo === null) {
            return;
        }
        $this->mapper->delete($photo);
        $this->auditLog?->record($clubId, 'member', $memberId, 'photo_delete');
    }

    /**
     * Releases the photo for the club address book, or withdraws the release.
     *
     * @return array{hash: string, inAddressBook: bool}
     * @throws NotFoundException without a photo
     */
    public function setInAddressBook(int $clubId, int $memberId, bool $inAddressBook): array {
        $photo = $this->mapper->findOne($clubId, $memberId);
        if ($photo === null) {
            throw new NotFoundException($this->l->t('No photo'));
        }
        if ($photo->getInAddressBook() !== $inAddressBook) {
            $photo->setInAddressBook($inAddressBook);
            $photo->setUpdatedAt(date('Y-m-d H:i:s'));
            $photo = $this->mapper->update($photo);
            $this->auditLog?->record($clubId, 'member', $memberId, $inAddressBook ? 'photo_share' : 'photo_unshare');
        }
        return ['hash' => (string)$photo->getHash(), 'inAddressBook' => $photo->getInAddressBook()];
    }

    /**
     * Checks an upload and turns it into [JPEG of at most MAX_SIDE, square JPEG thumbnail].
     *
     * @return array{0: string, 1: string}
     * @throws ValidationException
     */
    public function convert(string $upload): array {
        if ($upload === '') {
            throw new ValidationException($this->l->t('Please choose a photo'));
        }
        if (strlen($upload) > self::MAX_BYTES) {
            throw new ValidationException($this->l->t('The photo is too large (at most %s MB)', [(string)(self::MAX_BYTES / 1024 / 1024)]));
        }
        if (!function_exists('imagecreatefromstring')) {
            throw new \OCA\Verein\Exception\DependencyMissingException($this->l->t('The PHP extension GD is needed for photos'));
        }
        $info = @getimagesizefromstring($upload);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            throw new ValidationException($this->l->t('Only JPEG and PNG photos are possible'));
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw new ValidationException($this->l->t('The photo has too many pixels'));
        }
        $image = @imagecreatefromstring($upload);
        if ($image === false) {
            throw new ValidationException($this->l->t('The photo cannot be read'));
        }
        $image = $this->upright($image, $info[2] === IMAGETYPE_JPEG ? $this->orientation($upload) : 1);
        $width = imagesx($image);
        $height = imagesy($image);

        // fit into MAX_SIDE x MAX_SIDE, never enlarged
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $full = $this->canvas(max(1, (int)round($width * $scale)), max(1, (int)round($height * $scale)));
        imagecopyresampled($full, $image, 0, 0, 0, 0, imagesx($full), imagesy($full), $width, $height);

        // thumbnail: the centered square, scaled down
        $side = min($width, $height);
        $thumb = $this->canvas(self::THUMB_SIDE, self::THUMB_SIDE);
        imagecopyresampled($thumb, $image, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), self::THUMB_SIDE, self::THUMB_SIDE, $side, $side);

        return [$this->jpeg($full), $this->jpeg($thumb)];
    }

    /** A white canvas (a transparent PNG would turn black in a JPEG). */
    private function canvas(int $width, int $height): \GdImage {
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        return $canvas;
    }

    private function jpeg(\GdImage $image): string {
        ob_start();
        imagejpeg($image, null, self::JPEG_QUALITY);
        return (string)ob_get_clean();
    }

    /** The EXIF orientation of a JPEG (1 = upright; also without the exif extension). */
    private function orientation(string $jpeg): int {
        if (!function_exists('exif_read_data')) {
            return 1;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($jpeg));
        $orientation = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;
        return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }

    /** Turns a photo taken with the camera rotated so it stands upright (the EXIF tag is gone after re-encoding). */
    private function upright(\GdImage $image, int $orientation): \GdImage {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            6, 7 => 270,
            5, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated !== false) {
                return $rotated;
            }
        }
        return $image;
    }
}
