<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\BackgroundJob;

use OCA\Verein\Service\NextcloudGroupService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/** Joining and leaving on a date, and whatever failed or was changed outside the app. */
class NextcloudGroupJob extends TimedJob {
    public function __construct(
        ITimeFactory $time,
        private NextcloudGroupService $groups,
        private LoggerInterface $logger,
    ) {
        parent::__construct($time);
        $this->setInterval(15 * 60);
    }

    protected function run($argument): void {
        try {
            $this->groups->sync();
        } catch (\Throwable $e) {
            $this->logger->error('Verein: updating the connected Nextcloud groups failed', ['exception' => $e]);
        }
    }
}
