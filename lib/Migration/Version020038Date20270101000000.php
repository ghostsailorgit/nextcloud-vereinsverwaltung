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

/** Groups of a club connected to a Nextcloud group, and whom the app put into it. */
class Version020038Date20270101000000 extends SimpleMigrationStep {
    #[\Override]
    public function name(): string {
        return 'Add verein_groups.nc_group and verein_nc_access';
    }

    #[\Override]
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();
        $groups = $schema->getTable('verein_groups');
        if (!$groups->hasColumn('nc_group')) {
            $groups->addColumn('nc_group', 'string', ['notnull' => false, 'length' => 64]);
        }
        if (!$schema->hasTable('verein_nc_access')) {
            $table = $schema->createTable('verein_nc_access');
            $table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
            $table->addColumn('nc_group', 'string', ['notnull' => true, 'length' => 64]);
            $table->addColumn('user_id', 'string', ['notnull' => true, 'length' => 64]);
            $table->setPrimaryKey(['id']);
            $table->addUniqueIndex(['nc_group', 'user_id'], 'verein_nc_access_uq');
        }
        return $schema;
    }
}
