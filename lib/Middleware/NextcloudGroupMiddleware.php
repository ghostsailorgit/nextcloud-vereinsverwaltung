<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Middleware;

use OCA\Verein\Service\NextcloudGroupService;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Updates the connected Nextcloud groups after every successful change: many actions decide who belongs in a group
 * (stays, leaving, pausing, linking an account, bulk changes, restoring), and none may be forgotten.
 */
class NextcloudGroupMiddleware extends Middleware {
    public function __construct(
        private NextcloudGroupService $groups,
        private IRequest $request,
        private LoggerInterface $logger
    ) {
    }

    #[\Override]
    public function afterController($controller, $methodName, Response $response): Response {
        if (in_array($this->request->getMethod(), ['POST', 'PUT', 'DELETE'], true) && $response->getStatus() < 400) {
            try {
                $this->groups->sync();
            } catch (\Throwable $e) {
                // the change itself is saved, NextcloudGroupJob tries again
                $this->logger->error('Verein: updating the connected Nextcloud groups failed', ['app' => 'verein', 'exception' => $e]);
            }
        }
        return $response;
    }
}
