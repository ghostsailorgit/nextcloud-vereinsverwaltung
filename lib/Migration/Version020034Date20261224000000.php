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

/** Mollie payment links, one row per link sent for a fee (see Db\PaymentLink for the statuses). */
class Version020034Date20261224000000 extends SimpleMigrationStep {
    #[\Override]
    public function name(): string {
        return 'Add verein_payment_links';
    }

    #[\Override]
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();

        if (!$schema->hasTable('verein_payment_links')) {
            $table = $schema->createTable('verein_payment_links');
            $table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
            $table->addColumn('club_id', 'integer', ['notnull' => true]);
            $table->addColumn('fee_id', 'integer', ['notnull' => true]);
            $table->addColumn('amount_cents', 'integer', ['notnull' => true]);
            $table->addColumn('status', 'string', ['notnull' => true, 'length' => 16]);
            $table->addColumn('link_id', 'string', ['notnull' => false, 'length' => 64]);
            $table->addColumn('url', 'string', ['notnull' => false, 'length' => 500]);
            $table->addColumn('profile_id', 'string', ['notnull' => false, 'length' => 64]);
            $table->addColumn('key_mode', 'string', ['notnull' => false, 'length' => 8]);
            $table->addColumn('payment_id', 'string', ['notnull' => false, 'length' => 64]);
            $table->addColumn('created_at', 'string', ['notnull' => true, 'length' => 20]);
            $table->addColumn('checked_at', 'string', ['notnull' => false, 'length' => 20]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['club_id', 'status'], 'vn_pl_club_idx');
            $table->addIndex(['status', 'checked_at'], 'vn_pl_check_idx');
        }

        return $schema;
    }
}
