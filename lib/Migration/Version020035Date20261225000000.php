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

/** The last unsuccessful payment attempt of a payment link, shown to the treasurer. */
class Version020035Date20261225000000 extends SimpleMigrationStep {
    #[\Override]
    public function name(): string {
        return 'Add failed_at to verein_payment_links';
    }

    #[\Override]
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();
        $table = $schema->getTable('verein_payment_links');
        if (!$table->hasColumn('failed_at')) {
            $table->addColumn('failed_at', 'string', ['notnull' => false, 'length' => 20]);
        }
        return $schema;
    }
}
