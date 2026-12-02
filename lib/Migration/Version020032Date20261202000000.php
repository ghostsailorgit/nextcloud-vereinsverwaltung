<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Verein\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Club address book (see Contacts\ClubAddressBookProvider): which Nextcloud groups see it and which optional
 * fields (address, birth date) it shows. Both JSON lists; empty = nobody sees it / only name, email and phone.
 */
class Version020032Date20261202000000 extends SimpleMigrationStep {
    #[\Override]
    public function name(): string {
        return 'Add verein_clubs.address_book_groups and address_book_fields';
    }

    #[\Override]
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        $clubs = $schema->getTable('verein_clubs');
        if (!$clubs->hasColumn('address_book_groups')) {
            $clubs->addColumn('address_book_groups', 'text', ['notnull' => false]);
        }
        if (!$clubs->hasColumn('address_book_fields')) {
            $clubs->addColumn('address_book_fields', 'text', ['notnull' => false]);
        }

        return $schema;
    }
}
