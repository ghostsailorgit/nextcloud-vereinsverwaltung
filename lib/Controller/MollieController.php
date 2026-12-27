<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Controller;

use OCA\Verein\Attributes\RequirePermission;
use OCA\Verein\Service\MollieKeyService;
use OCA\Verein\Service\PaymentLinkService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * A club's own Mollie API key, set by whoever manages that club. No answer ever contains the key.
 */
class MollieController extends Controller {
    use RespondsWithErrors;

    public function __construct($AppName, IRequest $request, private MollieKeyService $keys, private PaymentLinkService $links) {
        parent::__construct($AppName, $request);
    }

    /**
     * Whether a key is set, test or live, and the name of its Mollie profile.
     *
     * @NoAdminRequired
     */
    #[RequirePermission('verein.club.manage')]
    public function show(int $clubId): JSONResponse {
        return $this->answer(fn () => $this->keys->status($clubId));
    }

    /**
     * Checks the key (`apiKey`) with Mollie and stores it.
     *
     * @NoAdminRequired
     */
    #[RequirePermission('verein.club.manage')]
    public function update(int $clubId): JSONResponse {
        $key = $this->request->getParam('apiKey');
        return $this->answer(fn () => $this->keys->save($clubId, is_string($key) ? $key : ''));
    }

    /**
     * @NoAdminRequired
     */
    #[RequirePermission('verein.club.manage')]
    public function destroy(int $clubId): JSONResponse {
        return $this->answer(function () use ($clubId) {
            $this->keys->remove($clubId);
            return $this->keys->status($clubId);
        });
    }

    /**
     * Gives up the club's active payment links when they cannot be withdrawn (no key any more, another Mollie account
     * wanted). Without this the key could be neither replaced nor removed and the club not be deleted.
     *
     * @NoAdminRequired
     */
    #[RequirePermission('verein.club.manage')]
    public function discardLinks(int $clubId): JSONResponse {
        return $this->answer(fn () => $this->links->discardActive($clubId) + ['status' => $this->keys->status($clubId)]);
    }

    private function answer(callable $action): JSONResponse {
        try {
            return new JSONResponse(['status' => 'ok', 'data' => $action()]);
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }
}
