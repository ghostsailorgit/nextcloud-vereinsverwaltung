<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\BackgroundJob;

use OCA\Verein\Service\PaymentLinkService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/** Asks Mollie which payment links were paid and closes those whose fee has changed. */
class PaymentLinkJob extends TimedJob {
    public function __construct(
        ITimeFactory $time,
        private PaymentLinkService $links,
        private LoggerInterface $logger,
    ) {
        parent::__construct($time);
        $this->setInterval(10 * 60);
    }

    protected function run($argument): void {
        try {
            $this->links->reconcile();
        } catch (\Throwable $e) {
            $this->logger->error('Verein: checking payment links failed', ['exception' => $e]);
        }
    }
}
