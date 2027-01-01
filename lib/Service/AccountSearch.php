<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Verein\Service;

use OCP\Collaboration\Collaborators\ISearch;
use OCP\Share\IShare;

/**
 * Finds Nextcloud accounts through Nextcloud's sharing search, which keeps to the admin's settings on whom an account
 * may find (only own groups, no enumeration of all accounts, ...). It never returns the searching account itself.
 */
class AccountSearch {
    private const LIMIT = 10;

    public function __construct(private ISearch $search) {
    }

    /** @return array<int, array{id: string, user: string, displayName: string, subname: string}> */
    public function find(string $query): array {
        [$found] = $this->search->search(trim($query), [IShare::TYPE_USER], false, self::LIMIT, 0);
        $result = [];
        foreach (array_merge($found['exact']['users'] ?? [], $found['users'] ?? []) as $entry) {
            $uid = (string)($entry['value']['shareWith'] ?? '');
            if ($uid !== '') {
                $result[$uid] ??= self::entry($uid, (string)($entry['label'] ?? $uid));
            }
        }
        return array_slice(array_values($result), 0, self::LIMIT);
    }

    /** @return array{id: string, user: string, displayName: string, subname: string} an account as the pickers expect it */
    public static function entry(string $uid, string $displayName): array {
        return ['id' => $uid, 'user' => $uid, 'displayName' => $displayName, 'subname' => $uid];
    }
}
