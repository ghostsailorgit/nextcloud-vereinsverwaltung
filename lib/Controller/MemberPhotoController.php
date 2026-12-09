<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Controller;

use OCA\Verein\Attributes\RequirePermission;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\MemberPhotoService;
use OCA\Verein\Service\MemberScope;
use OCA\Verein\Service\MemberService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Member photos (#69), one per membership in the club of the request (`clubId`). Seeing a photo needs the same as
 * seeing the member (verein.member.view, department heads only for their groups), changing it the same as editing
 * the member (verein.member.manage, likewise). Never public: the address book embeds the picture in the card.
 */
class MemberPhotoController extends Controller {
    use RespondsWithErrors;

    private IL10N $l;

    public function __construct(
        $AppName,
        IRequest $request,
        private MemberPhotoService $photos,
        private MemberService $members,
        private ?MemberScope $scope = null,
        ?IL10N $l10n = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
        parent::__construct($AppName, $request);
    }

    private function clubId(): int {
        return (int)$this->request->getParam('clubId', 0);
    }

    /**
     * The member must belong to this club (404 otherwise) and be reached by the user with the permission.
     *
     * @throws \OCA\Verein\Exception\NotFoundException
     */
    private function member(int $id, string $permission): \OCA\Verein\Db\Member {
        $member = $this->members->find($this->clubId(), $id);
        $this->scope?->check($this->clubId(), $id, $permission);
        return $member;
    }

    /**
     * The photo as JPEG; `size=thumb` the 64 x 64 square of the member list. The address carries the photo's hash
     * (`v`), so the browser may keep it.
     *
     * @NoAdminRequired
     * @NoCSRFRequired
     */
    #[RequirePermission('verein.member.view')]
    public function show($id) {
        try {
            $this->member((int)$id, 'verein.member.view');
            $image = $this->photos->image($this->clubId(), (int)$id, $this->request->getParam('size') === 'thumb');
            $response = new DataDisplayResponse($image['data'], 200, [
                'Content-Type' => 'image/jpeg',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => 'inline',
            ]);
            $response->setETag($image['hash']);
            // an address with the current hash never changes its content; without it the browser must ask again
            if ($this->request->getParam('v') === $image['hash']) {
                $response->cacheFor(365 * 24 * 3600, false, true);
            } else {
                $response->cacheFor(0);
            }
            return $response;
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    /**
     * Uploads or replaces the photo (form field `photo`, JPEG or PNG). The answer is the photo's state:
     * `{photo: hash, photoInAddressBook: bool}`.
     *
     * Deliberately no @NoCSRFRequired: it changes data (RoutePermissionsTest).
     *
     * @NoAdminRequired
     */
    #[RequirePermission('verein.member.manage')]
    #[UserRateLimit(limit: 120, period: 3600)]
    public function upload($id) {
        try {
            $member = $this->member((int)$id, 'verein.member.manage');
            if ($member->getAnonymizedAt() !== null) {
                throw new ValidationException($this->l->t('An anonymized person cannot get a photo'));
            }
            $file = $this->request->getUploadedFile('photo');
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)) {
                $tooLarge = in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
                throw new ValidationException($tooLarge
                    ? $this->l->t('The photo is too large (at most %s MB)', [(string)(MemberPhotoService::MAX_BYTES / 1024 / 1024)])
                    : $this->l->t('Please choose a photo'));
            }
            if ((int)($file['size'] ?? 0) > MemberPhotoService::MAX_BYTES || filesize($file['tmp_name']) > MemberPhotoService::MAX_BYTES) {
                throw new ValidationException($this->l->t('The photo is too large (at most %s MB)', [(string)(MemberPhotoService::MAX_BYTES / 1024 / 1024)]));
            }
            $content = file_get_contents($file['tmp_name']);
            $meta = $this->photos->store($this->clubId(), (int)$id, $content === false ? '' : $content);
            return new JSONResponse(['status' => 'ok', 'data' => self::state($meta)]);
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    /**
     * Removes the photo (and with it from the address book at the next sync).
     *
     * @NoAdminRequired
     */
    #[RequirePermission('verein.member.manage')]
    public function destroy($id) {
        try {
            $this->member((int)$id, 'verein.member.manage');
            $this->photos->delete($this->clubId(), (int)$id);
            return new JSONResponse(['status' => 'ok', 'data' => self::state(null)]);
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    /**
     * Releases the photo for the club address book (`inAddressBook` = 1) or withdraws the release (0). It shows
     * there only if the club also switched on photos for its address book.
     *
     * @NoAdminRequired
     */
    #[RequirePermission('verein.member.manage')]
    public function addressBook($id) {
        try {
            $this->member((int)$id, 'verein.member.manage');
            $on = in_array($this->request->getParam('inAddressBook'), ['1', 1, 'true', true], true);
            $meta = $this->photos->setInAddressBook($this->clubId(), (int)$id, $on);
            return new JSONResponse(['status' => 'ok', 'data' => self::state($meta)]);
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    /**
     * The photo fields of the member JSON (also MemberController::present()).
     *
     * @param array{hash: string, inAddressBook: bool}|null $meta
     * @return array{photo: ?string, photoInAddressBook: bool}
     */
    public static function state(?array $meta): array {
        return ['photo' => $meta['hash'] ?? null, 'photoInAddressBook' => (bool)($meta['inAddressBook'] ?? false)];
    }
}
