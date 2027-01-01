<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Listener\UserDeletedListener;
use OCA\Verein\Service\RBAC\RoleService;
use OCP\EventDispatcher\Event;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class UserDeletedListenerTest extends TestCase {
    private function deleted(): UserDeletedEvent {
        $event = $this->createMock(UserDeletedEvent::class);
        $event->method('getUid')->willReturn('gone');
        return $event;
    }

    /** Otherwise the next account with the same name would inherit the roles. */
    public function testRightsOfADeletedAccountAreRemoved(): void {
        $roles = $this->createMock(RoleService::class);
        $roles->expects($this->once())->method('forgetUser')->with('gone');
        $listener = new UserDeletedListener($roles, $this->createMock(LoggerInterface::class));

        $listener->handle($this->deleted());
        $listener->handle(new Event());
    }

    public function testAFailureIsLoggedAndDoesNotStopOtherApps(): void {
        $roles = $this->createMock(RoleService::class);
        $roles->method('forgetUser')->willThrowException(new \RuntimeException('database gone'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        (new UserDeletedListener($roles, $logger))->handle($this->deleted());
    }
}
