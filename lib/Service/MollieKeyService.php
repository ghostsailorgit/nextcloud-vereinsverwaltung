<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Verein\Service;

use OCA\Verein\Db\PaymentLinkMapper;
use OCA\Verein\Exception\DependencyMissingException;
use OCA\Verein\Exception\ValidationException;
use OCA\Verein\L10n\SourceL10n;
use OCP\IL10N;
use OCP\Security\ICredentialsManager;

/**
 * Each club's own Mollie API key. It lives encrypted in Nextcloud's credentials store, not in the app's tables, so it is
 * never part of a backup; only keyFor() returns it, for calls to Mollie - no response or log may contain it.
 */
class MollieKeyService {
    private IL10N $l;

    public function __construct(
        private ICredentialsManager $credentials,
        private MollieClient $mollie,
        private PaymentLinkMapper $links,
        private ?AuditLogService $auditLog = null,
        ?IL10N $l10n = null
    ) {
        $this->l = $l10n ?? new SourceL10n();
    }

    /** @return array{configured: bool, mode: ?string, profile: ?string, activeLinks: int} what the club settings show, never the key */
    public function status(int $clubId): array {
        $stored = $this->stored($clubId);
        return [
            'configured' => $stored !== null,
            'mode' => $this->mode($stored),
            'profile' => $stored['profile'] ?? null,
            'activeLinks' => count($this->links->findByStatusInClub('active', $clubId)),
        ];
    }

    public function keyFor(int $clubId): ?string {
        return $this->stored($clubId)['key'] ?? null;
    }

    /**
     * Stores the key once Mollie has accepted it; on any failure the previous key stays.
     *
     * @return array{configured: bool, mode: ?string, profile: ?string, activeLinks: int}
     * @throws ValidationException if it is not an API key or Mollie rejects it
     * @throws DependencyMissingException if Mollie cannot be asked
     */
    public function save(int $clubId, #[\SensitiveParameter] string $key): array {
        $key = trim($key);
        if (preg_match('/^(test|live)_[A-Za-z0-9]{20,100}$/D', $key) !== 1) {
            throw new ValidationException($this->l->t('This is not a Mollie API key (it starts with test_ or live_)'));
        }
        $answer = $this->mollie->request($key, 'GET', '/profiles/me');
        if ($answer['status'] === 400) {
            // Mollie's answer to a key of the wrong length
            throw new ValidationException($this->l->t('Mollie does not accept this API key'));
        }
        $profile = $answer['data'];
        if ($answer['status'] !== 200 || !is_string($profile['id'] ?? null) || !is_string($profile['name'] ?? null)) {
            throw $this->mollie->unavailable('HTTP ' . $answer['status']);
        }
        foreach ($this->links->findByStatusInClub('active', $clubId) as $link) {
            // with another account's key the payments of these links could no longer be seen
            if ($link->getProfileId() !== $profile['id'] || $link->getKeyMode() !== substr($key, 0, 4)) {
                throw $this->linksActive();
            }
        }
        $before = $this->mode($this->stored($clubId));
        $this->credentials->store('', $this->identifier($clubId), ['key' => $key, 'profile' => $profile['name']]);
        $status = $this->status($clubId);
        $this->auditLog?->record($clubId, 'club', $clubId, 'update', ['mollieKey' => ['old' => $before, 'new' => $status['mode']]]);
        return $status;
    }

    /** @throws ValidationException while payment links are active: their payments could no longer be seen */
    public function remove(int $clubId): void {
        if ($this->links->findByStatusInClub('active', $clubId) !== []) {
            throw $this->linksActive();
        }
        $before = $this->mode($this->stored($clubId));
        if ($this->forget($clubId)) {
            $this->auditLog?->record($clubId, 'club', $clubId, 'update', ['mollieKey' => ['old' => $before, 'new' => null]]);
        }
    }

    /** Removes the key without a log entry, for a club that is deleted or replaced by a backup. */
    public function forget(int $clubId): bool {
        return $this->credentials->delete('', $this->identifier($clubId)) > 0;
    }

    private function linksActive(): ValidationException {
        return new ValidationException($this->l->t('There are active payment links. Withdraw them first (“Finances” tab), or discard them (“Club” tab) if that is not possible.'));
    }

    /** @return array{key: string, profile: string}|null */
    private function stored(int $clubId): ?array {
        $stored = $this->credentials->retrieve('', $this->identifier($clubId));
        return is_array($stored) && is_string($stored['key'] ?? null) ? $stored : null;
    }

    private function mode(#[\SensitiveParameter] ?array $stored): ?string {
        return $stored === null ? null : substr($stored['key'], 0, 4);
    }

    private function identifier(int $clubId): string {
        return 'verein/mollie/' . $clubId;
    }
}
