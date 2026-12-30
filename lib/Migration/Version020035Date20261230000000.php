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
 * What a collection is made up of (per collection date, type of fee and fee category, no names), written when the file
 * is created, so it can be handed to the club bookkeeping app later (#91). Older collections have none.
 */
class Version020035Date20261230000000 extends SimpleMigrationStep {
    #[\Override]
    public function name(): string {
        return 'Add verein_sepa_runs.bookings';
    }

    #[\Override]
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        $table = $schema->getTable('verein_sepa_runs');
        if (!$table->hasColumn('bookings')) {
            $table->addColumn('bookings', 'text', ['notnull' => false]);
        }

        return $schema;
    }
}
