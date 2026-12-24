<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Tests\Unit;

use OCA\Verein\Exception\DependencyMissingException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\Service\MollieClient;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/** Every call to Mollie can be traced in the Nextcloud log, without the key or the contents. */
class MollieClientTest extends TestCase {
    private const KEY = 'test_abcdefghijklmnopqrstuvwxyz1234';

    /** @var array<int, array{string, string, array}> level, message, context */
    private array $log = [];

    private function client(int|\Throwable $answer, string $body = '{}'): MollieClient {
        $http = $this->createMock(IClient::class);
        if ($answer instanceof \Throwable) {
            $http->method('request')->willThrowException($answer);
        } else {
            $response = $this->createMock(IResponse::class);
            $response->method('getStatusCode')->willReturn($answer);
            $response->method('getBody')->willReturn($body);
            $http->method('request')->willReturn($response);
        }
        $clients = $this->createMock(IClientService::class);
        $clients->method('newClient')->willReturn($http);
        $logger = new class($this->log) extends AbstractLogger {
            public function __construct(private array &$log) {
            }
            public function log($level, string|\Stringable $message, array $context = []): void {
                $this->log[] = [$level, (string)$message, $context];
            }
        };
        return new MollieClient($clients, $logger);
    }

    public function testASuccessfulCallIsLoggedAsInfoWithoutItsContents(): void {
        $this->client(200, '{"id":"pl_1","description":"Musterverein"}')
            ->request(self::KEY, 'GET', '/payment-links/pl_1/payments?limit=250');

        $this->assertCount(1, $this->log);
        [$level, , $context] = $this->log[0];
        $this->assertSame('info', $level);
        $this->assertSame('verein', $context['app']);
        $this->assertSame('GET /payment-links/pl_1/payments', $context['call']);
        $this->assertSame('HTTP 200', $context['result']);
        $this->assertIsInt($context['ms']);
        $this->assertStringNotContainsString('Musterverein', print_r($this->log, true));
    }

    public function testARefusedCallIsLoggedWithMolliesReason(): void {
        $answer = $this->client(422, '{"status":422,"title":"Unprocessable Entity","detail":"The amount is too high","field":"amount"}')
            ->request(self::KEY, 'POST', '/payment-links', ['description' => 'Beitrag Nr. 1']);

        $this->assertSame(422, $answer['status']);
        $this->assertSame('warning', $this->log[0][0]);
        $this->assertSame('HTTP 422, Unprocessable Entity, amount, The amount is too high', $this->log[0][2]['result']);
        $this->assertStringNotContainsString('Beitrag', print_r($this->log, true));
    }

    public function testTheKeyIsNeverLogged(): void {
        $calls = [
            $this->client(401, json_encode(['title' => 'Unauthorized', 'detail' => 'Bad key ' . self::KEY])),
            $this->client(new \RuntimeException('Authorization: Bearer ' . self::KEY)),
        ];
        foreach ($calls as $client) {
            try {
                $client->request(self::KEY, 'GET', '/profiles/me');
                $this->fail('no exception');
            } catch (ValidationException|DependencyMissingException) {
            }
        }
        $this->assertNotEmpty($this->log);
        $this->assertStringNotContainsString(self::KEY, print_r($this->log, true));
        $this->assertSame('HTTP 401, Unauthorized, Bad key ***', $this->log[0][2]['result']);
        $this->assertSame('RuntimeException', $this->log[1][2]['result']);
    }

    public function testALongOrOddReasonIsCutOrLeftOut(): void {
        $this->client(422, json_encode(['title' => ['x'], 'detail' => str_repeat('ä', 5000)]))->request(self::KEY, 'POST', '/payment-links', []);

        $this->assertLessThanOrEqual(320, mb_strlen($this->log[0][2]['result']));
    }

    public function testAnAnswerThatIsNoJsonIsLogged(): void {
        try {
            $this->client(502, '<html>')->request(self::KEY, 'GET', '/profiles/me');
            $this->fail('no exception');
        } catch (DependencyMissingException $e) {
            $this->assertStringContainsString('Nextcloud log', $e->getMessage());
        }
        $this->assertSame(['warning', 'HTTP 502'], [$this->log[0][0], $this->log[0][2]['result']]);
    }
}
