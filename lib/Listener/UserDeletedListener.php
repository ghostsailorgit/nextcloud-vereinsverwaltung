<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Listener;

use OCA\Verein\Service\RBAC\RoleService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;
use Psr\Log\LoggerInterface;

/** @template-implements IEventListener<UserDeletedEvent> */
class UserDeletedListener implements IEventListener {
    public function __construct(
        private RoleService $roles,
        private LoggerInterface $logger
    ) {
    }

    #[\Override]
    public function handle(Event $event): void {
        if (!$event instanceof UserDeletedEvent) {
            return;
        }
        try {
            $this->roles->forgetUser($event->getUid());
        } catch (\Throwable $e) {
            // the account is gone already, other apps still have to clean up
            $this->logger->error('Verein: roles and member link of a deleted account could not be removed', ['exception' => $e]);
        }
    }
}
