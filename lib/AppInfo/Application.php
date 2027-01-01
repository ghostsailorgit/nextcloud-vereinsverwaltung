<?php
/**
 * SPDX-FileCopyrightText: 2025 Wacken2012 and the nextcloud-verein contributors <https://github.com/Wacken2012/nextcloud-verein>
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Verein\AppInfo;

use OCA\Verein\Calendar\ClubCalendarProvider;
use OCA\Verein\Middleware\AuthorizationMiddleware;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

class Application extends App implements IBootstrap {
    public const APP_ID = 'verein';

    public function __construct() {
        parent::__construct(self::APP_ID);
    }

    public function register(IRegistrationContext $context): void {
        $context->registerMiddleware(AuthorizationMiddleware::class);
        $context->registerEventListener(\OCP\User\Events\UserDeletedEvent::class, \OCA\Verein\Listener\UserDeletedListener::class);
        // birthday/anniversary calendar per club via the public calendar-provider API (see ClubCalendarProvider)
        $context->registerCalendarProvider(ClubCalendarProvider::class);
    }

    public function boot(IBootContext $context): void {
    }
}
