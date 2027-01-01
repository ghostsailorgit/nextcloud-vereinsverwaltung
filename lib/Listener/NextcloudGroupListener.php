<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Listener;

use OCA\Verein\Db\NextcloudAccessMapper;
use OCA\Verein\Service\NextcloudGroupService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\User\Events\UserDeletedEvent;
use Psr\Log\LoggerInterface;

/**
 * A later group or account of the same name is a different one.
 *
 * @template-implements IEventListener<GroupDeletedEvent|UserDeletedEvent>
 */
class NextcloudGroupListener implements IEventListener {
    public function __construct(
        private NextcloudGroupService $groups,
        private NextcloudAccessMapper $access,
        private LoggerInterface $logger
    ) {
    }

    #[\Override]
    public function handle(Event $event): void {
        try {
            if ($event instanceof GroupDeletedEvent) {
                $this->groups->groupDeleted($event->getGroup()->getGID());
            } elseif ($event instanceof UserDeletedEvent) {
                $this->access->forgetUser($event->getUid());
            }
        } catch (\Throwable $e) {
            $this->logger->error('Verein: a deleted group or account could not be disconnected', ['app' => 'verein', 'exception' => $e]);
        }
    }
}
