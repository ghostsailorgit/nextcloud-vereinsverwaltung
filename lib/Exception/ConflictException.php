<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Verein\Exception;

/**
 * The record changed since the client read it (If-Match did not match its revision): 412, the message is meant for the user.
 */
class ConflictException extends ValidationException {
    public function __construct(string $message) {
        parent::__construct($message, 412);
    }
}
