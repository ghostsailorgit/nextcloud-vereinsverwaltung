<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Db\NextcloudAccessMapper;
use OCA\Verein\Listener\NextcloudGroupListener;
use OCA\Verein\Middleware\NextcloudGroupMiddleware;
use OCA\Verein\Service\NextcloudGroupService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Group\Events\GroupDeletedEvent;
use OCP\IGroup;
use OCP\IRequest;
use OCP\User\Events\UserDeletedEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/** When the connected Nextcloud groups are updated (what is updated: NextcloudGroupServiceTest). */
class NextcloudGroupTriggersTest extends TestCase {
    public static function requests(): array {
        return [
            'created' => ['POST', 201, 1],
            'changed' => ['PUT', 200, 1],
            'deleted' => ['DELETE', 200, 1],
            'only read' => ['GET', 200, 0],
            'refused' => ['POST', 403, 0],
            'failed' => ['PUT', 500, 0],
        ];
    }

    #[DataProvider('requests')]
    public function testUpdatesAfterEverySuccessfulChangeOnly(string $method, int $status, int $updates): void {
        $groups = $this->createMock(NextcloudGroupService::class);
        $groups->expects($this->exactly($updates))->method('sync');
        $response = new JSONResponse([], $status);

        $this->assertSame($response, $this->middleware($groups, $method)->afterController(new \stdClass(), 'update', $response));
    }

    public function testAFailedUpdateDoesNotTurnASavedChangeIntoAnError(): void {
        $groups = $this->createMock(NextcloudGroupService::class);
        $groups->method('sync')->willThrowException(new \RuntimeException('LDAP is down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');
        $response = new JSONResponse();

        $this->assertSame($response, $this->middleware($groups, 'POST', $logger)->afterController(new \stdClass(), 'create', $response));
    }

    public function testADeletedGroupIsDisconnected(): void {
        $group = $this->createMock(IGroup::class);
        $group->method('getGID')->willReturn('youth');
        $event = $this->createMock(GroupDeletedEvent::class);
        $event->method('getGroup')->willReturn($group);
        $groups = $this->createMock(NextcloudGroupService::class);
        $groups->expects($this->once())->method('groupDeleted')->with('youth');
        $access = $this->createMock(NextcloudAccessMapper::class);
        $access->expects($this->never())->method('forgetUser');

        (new NextcloudGroupListener($groups, $access, $this->createMock(LoggerInterface::class)))->handle($event);
    }

    public function testADeletedAccountIsForgotten(): void {
        $event = $this->createMock(UserDeletedEvent::class);
        $event->method('getUid')->willReturn('kim');
        $groups = $this->createMock(NextcloudGroupService::class);
        $groups->expects($this->never())->method('groupDeleted');
        $access = $this->createMock(NextcloudAccessMapper::class);
        $access->expects($this->once())->method('forgetUser')->with('kim');

        (new NextcloudGroupListener($groups, $access, $this->createMock(LoggerInterface::class)))->handle($event);
    }

    private function middleware(NextcloudGroupService $groups, string $method, ?LoggerInterface $logger = null): NextcloudGroupMiddleware {
        $request = $this->createMock(IRequest::class);
        $request->method('getMethod')->willReturn($method);
        return new NextcloudGroupMiddleware($groups, $request, $logger ?? $this->createMock(LoggerInterface::class));
    }
}
