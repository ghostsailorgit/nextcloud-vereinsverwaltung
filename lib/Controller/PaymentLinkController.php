<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Controller;

use OCA\Verein\Attributes\RequirePermission;
use OCA\Verein\Service\PaymentLinkService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/** Mollie payment links for the club's fees. */
class PaymentLinkController extends Controller {
    use RespondsWithErrors;

    public function __construct($AppName, IRequest $request, private PaymentLinkService $links) {
        parent::__construct($AppName, $request);
    }

    /**
     * @NoAdminRequired
     */
    #[RequirePermission('verein.finance.write')]
    public function index(): JSONResponse {
        return $this->answer(fn () => $this->links->overview($this->clubId()));
    }

    /**
     * Emails links for the given fees (`feeIds`, comma-separated).
     *
     * @NoAdminRequired
     */
    #[RequirePermission('verein.finance.write')]
    #[UserRateLimit(limit: 100, period: 3600)]
    public function send(): JSONResponse {
        $raw = $this->request->getParam('feeIds', '');
        $ids = array_values(array_filter(array_map('intval', is_array($raw) ? $raw : explode(',', (string)$raw))));
        return $this->answer(fn () => $this->links->send($this->clubId(), $ids));
    }

    /**
     * Looks for new payments now instead of waiting for the background job.
     *
     * @NoAdminRequired
     */
    #[RequirePermission('verein.finance.write')]
    #[UserRateLimit(limit: 60, period: 3600)]
    public function check(): JSONResponse {
        return $this->answer(function () {
            $this->links->reconcile($this->clubId());
            return $this->links->overview($this->clubId());
        });
    }

    /**
     * @NoAdminRequired
     */
    #[RequirePermission('verein.finance.write')]
    public function withdraw(int $id): JSONResponse {
        return $this->answer(function () use ($id) {
            $this->links->withdraw($this->clubId(), $id);
            return [];
        });
    }

    /**
     * An unexpected payment has been dealt with by hand.
     *
     * @NoAdminRequired
     */
    #[RequirePermission('verein.finance.write')]
    public function resolve(int $id): JSONResponse {
        return $this->answer(function () use ($id) {
            $this->links->resolve($this->clubId(), $id);
            return [];
        });
    }

    private function clubId(): int {
        return (int)$this->request->getParam('clubId', 0);
    }

    private function answer(callable $action): JSONResponse {
        try {
            return new JSONResponse(['status' => 'ok'] + $action());
        } catch (\Throwable $e) {
            return $this->errorResponse($e);
        }
    }
}
