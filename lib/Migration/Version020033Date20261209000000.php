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
 * Member photos (#69): one per membership (each club keeps its own), stored re-encoded in the database so backups,
 * restores, anonymizing and removing a member treat them like any other member data. `photo` is the JPEG of at most
 * 512 x 512 pixels, `thumb` a 64 x 64 square for the member list (both base64), `hash` the sha1 of the JPEG
 * (cache key and part of the address book card's ETag), `in_address_book` the member's release for the club address book.
 */
class Version020033Date20261209000000 extends SimpleMigrationStep {
    #[\Override]
    public function name(): string {
        return 'Add verein_member_photos';
    }

    #[\Override]
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if (!$schema->hasTable('verein_member_photos')) {
            $table = $schema->createTable('verein_member_photos');
            $table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
            $table->addColumn('club_id', 'integer', ['notnull' => true]);
            $table->addColumn('member_id', 'integer', ['notnull' => true]);
            $table->addColumn('photo', 'text', ['notnull' => false]);
            $table->addColumn('thumb', 'text', ['notnull' => false]);
            $table->addColumn('hash', 'string', ['notnull' => false, 'length' => 40]);
            $table->addColumn('in_address_book', 'boolean', ['notnull' => false, 'default' => false]);
            $table->addColumn('updated_at', 'string', ['notnull' => false, 'length' => 20]);
            $table->setPrimaryKey(['id']);
            $table->addUniqueIndex(['club_id', 'member_id'], 'vn_mp_member_uniq');
            $table->addIndex(['member_id'], 'vn_mp_person_idx');
        }

        return $schema;
    }
}
