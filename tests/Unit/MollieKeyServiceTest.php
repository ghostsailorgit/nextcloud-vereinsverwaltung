<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Exception\DependencyMissingException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCA\Verein\Service\AuditLogService;
use OCA\Verein\Db\PaymentLink;
use OCA\Verein\Db\PaymentLinkMapper;
use OCA\Verein\Service\MollieClient;
use OCA\Verein\Service\MollieKeyService;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Each club's own Mollie key: checked with Mollie, kept per club, never handed out or logged.
 */
class MollieKeyServiceTest extends TestCase {
    private const TEST_KEY = 'test_abcdefghijklmnopqrstuvwxyz1234';
    private const LIVE_KEY = 'live_abcdefghijklmnopqrstuvwxyz1234';

    /** @var array<string, mixed> what the credentials manager holds */
    private array $stored = [];
    /** @var array<int, array> recorded audit log calls */
    private array $audit = [];
    /** @var array<int, array{string, array}> requests sent to Mollie */
    private array $requests = [];
    /** @var string[] everything written to the Nextcloud log */
    private array $log = [];
    /** @var PaymentLink[] */
    private array $activeLinks = [];

    private function service(int|\Throwable $answer = 200, string $body = '{"resource":"profile","id":"pfl_1","name":"Musterverein"}'): MollieKeyService {
        $credentials = $this->createMock(ICredentialsManager::class);
        $credentials->method('store')->willReturnCallback(function (string $user, string $id, $value): void {
            $this->assertSame('', $user, 'the key belongs to the club, not to the account that entered it');
            $this->stored[$id] = $value;
        });
        $credentials->method('retrieve')->willReturnCallback(fn (string $user, string $id) => $this->stored[$id] ?? null);
        $credentials->method('delete')->willReturnCallback(function (string $user, string $id): int {
            $found = isset($this->stored[$id]) ? 1 : 0;
            unset($this->stored[$id]);
            return $found;
        });

        $client = $this->createMock(IClient::class);
        $client->method('request')->willReturnCallback(function (string $method, string $url, array $options) use ($answer, $body): IResponse {
            $this->requests[] = [$method . ' ' . $url, $options];
            if ($answer instanceof \Throwable) {
                throw $answer;
            }
            $response = $this->createMock(IResponse::class);
            $response->method('getStatusCode')->willReturn($answer);
            $response->method('getBody')->willReturn($body);
            return $response;
        });
        $clients = $this->createMock(IClientService::class);
        $clients->method('newClient')->willReturn($client);

        $audit = $this->createMock(AuditLogService::class);
        $audit->method('record')->willReturnCallback(function (...$args): void {
            $this->audit[] = $args;
        });
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function ($message, array $context = []): void {
            $this->log[] = $message . print_r($context, true);
        });
        $logger->method('log')->willReturnCallback(function ($level, $message, array $context = []): void {
            $this->log[] = $message . print_r($context, true);
        });
        $links = $this->createMock(PaymentLinkMapper::class);
        $links->method('findByStatusInClub')->willReturnCallback(fn (string $status, int $clubId) => $status === 'active' ? $this->activeLinks : []);
        $l10n = SourceL10n::fromAppLanguage('de');
        return new MollieKeyService($credentials, new MollieClient($clients, $logger, $l10n), $links, $audit, $l10n);
    }

    public function testWithoutAKeyNothingIsConfigured(): void {
        $this->assertSame(['configured' => false, 'mode' => null, 'profile' => null, 'activeLinks' => 0], $this->service()->status(1));
        $this->assertNull($this->service()->keyFor(1));
    }

    public function testTheStatusCountsTheActiveLinks(): void {
        $link = new PaymentLink();
        $link->setProfileId('pfl_1');
        $link->setKeyMode('test');
        $this->activeLinks = [$link, clone $link];

        $this->assertSame(2, $this->service()->status(1)['activeLinks']);
    }

    public function testAKeyIsCheckedWithMollieAndStoredForThisClubOnly(): void {
        $service = $this->service();

        $status = $service->save(1, '  ' . self::TEST_KEY . "\n");

        $this->assertSame(['configured' => true, 'mode' => 'test', 'profile' => 'Musterverein', 'activeLinks' => 0], $status);
        $this->assertSame($status, $service->status(1));
        $this->assertSame(self::TEST_KEY, $service->keyFor(1));
        $this->assertNull($service->keyFor(2), 'no club may fall back on another one\'s key');
        $this->assertSame('GET https://api.mollie.com/v2/profiles/me', $this->requests[0][0]);
        $this->assertSame('Bearer ' . self::TEST_KEY, $this->requests[0][1]['headers']['Authorization']);
    }

    public function testALiveKeyIsReportedAsLive(): void {
        $this->assertSame('live', $this->service()->save(1, self::LIVE_KEY)['mode']);
    }

    /** @dataProvider malformedKeys */
    public function testSomethingElseIsRefusedWithoutAskingMollie(string $key): void {
        try {
            $this->service()->save(1, $key);
            $this->fail('accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('API-Schlüssel', $e->getMessage());
        }
        $this->assertSame([], $this->requests);
        $this->assertSame([], $this->stored);
    }

    public static function malformedKeys(): array {
        return [
            'empty' => [''],
            'no prefix' => ['abcdefghijklmnopqrstuvwxyz1234'],
            'organization token' => ['access_abcdefghijklmnopqrstuvwxyz1234'],
            'too short' => ['test_abc'],
            'header injection' => [self::TEST_KEY . "\r\nX-Evil: 1"],
        ];
    }

    /** @dataProvider rejections */
    public function testAKeyMollieRejectsKeepsTheOldOne(int $status): void {
        $this->service()->save(1, self::TEST_KEY);
        try {
            $this->service($status, '{"status":' . $status . '}')->save(1, self::LIVE_KEY);
            $this->fail('accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('akzeptiert', $e->getMessage());
        }
        $this->assertSame(self::TEST_KEY, $this->service()->keyFor(1));
    }

    public static function rejections(): array {
        return ['unknown key' => [401], 'incomplete key' => [400]];
    }

    /** @dataProvider outages */
    public function testAnOutageKeepsTheOldKeyAndLeaksNothing(int|\Throwable $answer, string $body): void {
        $this->service()->save(1, self::TEST_KEY);
        try {
            $this->service($answer, $body)->save(1, self::LIVE_KEY);
            $this->fail('accepted');
        } catch (DependencyMissingException $e) {
            $this->assertStringNotContainsString(self::LIVE_KEY, $e->getMessage());
        }
        $this->assertSame(self::TEST_KEY, $this->service()->keyFor(1));
        $this->assertNotEmpty($this->log);
        $this->assertStringNotContainsString(self::LIVE_KEY, implode('', $this->log));
    }

    public static function outages(): array {
        return [
            'no connection' => [new \RuntimeException('failed with ' . self::LIVE_KEY), ''],
            'server error' => [503, ''],
            'not JSON' => [200, '<html>captive portal</html>'],
        ];
    }

    public function testTheAuditLogNamesTheModeOnly(): void {
        $service = $this->service();
        $service->save(1, self::TEST_KEY);
        $service->save(1, self::LIVE_KEY);
        $service->remove(1);

        $this->assertSame([
            [1, 'club', 1, 'update', ['mollieKey' => ['old' => null, 'new' => 'test']]],
            [1, 'club', 1, 'update', ['mollieKey' => ['old' => 'test', 'new' => 'live']]],
            [1, 'club', 1, 'update', ['mollieKey' => ['old' => 'live', 'new' => null]]],
        ], $this->audit);
        $this->assertNull($service->keyFor(1));
    }

    private function activeLink(string $mode, string $profileId): void {
        $link = new PaymentLink();
        $link->setKeyMode($mode);
        $link->setProfileId($profileId);
        $this->activeLinks = [$link];
    }

    public function testWithActiveLinksTheKeyCanBeRotatedWithinItsProfileOnly(): void {
        $service = $this->service();
        $service->save(1, self::TEST_KEY);
        $this->activeLink('test', 'pfl_1');
        $service->save(1, self::TEST_KEY . 'new');
        $this->assertSame(self::TEST_KEY . 'new', $service->keyFor(1));

        foreach ([['live', 'pfl_1'], ['test', 'pfl_other']] as [$mode, $profile]) {
            $this->activeLink($mode, $profile);
            try {
                $service->save(1, self::TEST_KEY);
                $this->fail('payments of the active link would be missed');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('Zahlungslinks', $e->getMessage());
            }
        }
        $this->assertSame(self::TEST_KEY . 'new', $service->keyFor(1));
    }

    public function testWithActiveLinksTheKeyCannotBeRemoved(): void {
        $service = $this->service();
        $service->save(1, self::TEST_KEY);
        $this->activeLink('test', 'pfl_1');
        $this->expectException(ValidationException::class);
        $service->remove(1);
    }

    public function testRemovingNothingIsNotLogged(): void {
        $this->service()->remove(1);
        $this->assertSame([], $this->audit);
    }

    public function testTheStatusNeverContainsTheKey(): void {
        $this->assertStringNotContainsString(substr(self::TEST_KEY, 5), json_encode($this->service()->save(1, self::TEST_KEY)));
    }
}
