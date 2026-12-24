<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Service;

use OCA\Verein\Exception\DependencyMissingException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCP\Http\Client\IClientService;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Calls to the Mollie API, each logged for troubleshooting. Exceptions of the HTTP client are never logged or passed
 * on: their message and trace can contain the API key.
 */
class MollieClient {
    private const BASE_URL = 'https://api.mollie.com/v2';

    private IL10N $l;

    public function __construct(
        private IClientService $clients,
        private LoggerInterface $logger,
        ?IL10N $l10n = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /**
     * @return array{status: int, data: array} any answer below 500 except a rejected key; the caller checks the status
     * @throws ValidationException if Mollie rejects the key
     * @throws DependencyMissingException if Mollie cannot be reached or gives no usable answer
     */
    public function request(#[\SensitiveParameter] string $key, string $method, string $path, ?array $body = null): array {
        $options = [
            'headers' => ['Authorization' => 'Bearer ' . $key],
            'timeout' => 10,
            'http_errors' => false,
        ];
        if ($body !== null) {
            $options['json'] = $body;
        }
        $start = hrtime(true);
        try {
            $response = $this->clients->newClient()->request($method, self::BASE_URL . $path, $options);
            $status = $response->getStatusCode();
            $data = json_decode((string)$response->getBody(), true);
        } catch (\Throwable $e) {
            $this->log('warning', $method, $path, $start, get_class($e));
            throw $this->unavailableException();
        }
        $ok = $status < 400 && is_array($data);
        $this->log($ok ? 'info' : 'warning', $method, $path, $start, 'HTTP ' . $status . ($ok ? '' : self::reason($data, $key)));
        if ($status === 401 || $status === 403) {
            throw new ValidationException($this->l->t('Mollie does not accept this API key'));
        }
        if ($status === 429 || $status >= 500 || !is_array($data)) {
            throw $this->unavailableException();
        }
        return ['status' => $status, 'data' => $data];
    }

    /** @param string $reason for the log, without request data */
    public function unavailable(string $reason): DependencyMissingException {
        $this->logger->warning('No usable answer from Mollie: ' . $reason, ['app' => 'verein']);
        return $this->unavailableException();
    }

    private function unavailableException(): DependencyMissingException {
        return new DependencyMissingException($this->l->t('Mollie could not be reached or gave an unexpected answer. Please try again later. An administrator can find the reason in the Nextcloud log.'));
    }

    private function log(string $level, string $method, string $path, int $start, string $result): void {
        $this->logger->log($level, 'Mollie: {call} - {result} ({ms} ms)', [
            'app' => 'verein',
            'call' => $method . ' ' . strtok($path, '?'),
            'result' => $result,
            'ms' => intdiv(hrtime(true) - $start, 1_000_000),
        ]);
    }

    /** Mollie's explanation of an error, for the log. */
    private static function reason(mixed $data, #[\SensitiveParameter] string $key): string {
        $parts = array_filter([$data['title'] ?? null, $data['field'] ?? null, $data['detail'] ?? null], 'is_string');
        $text = implode('', array_map(fn (string $part) => ', ' . $part, $parts));
        return mb_substr(str_replace($key, '***', $text), 0, 300);
    }
}
