<?php

use Illuminate\Database\Migrations\Migration;

require_once __DIR__.'/Part172PublicationRecoverySchemaVerifier.php';

/**
 * Path-scoped reconciliation verifier. Its basename intentionally matches the
 * failed original migration so Laravel's Migrator records that migration name
 * only after this read-only up() verifies the complete original schema.
 */
return new class extends Migration
{
    protected $connection = 'plugin_runtime';

    public function up(): void
    {
        Part172PublicationRecoverySchemaVerifier::assertSchemaProgress(
            array_keys(Part172PublicationRecoverySchemaVerifier::originalPolicyDefinitions()),
            [
                '2026_11_23_000000_create_master_core_plugin_runtime_tables',
                '2026_12_03_000010_recover_master_core_plugin_publication_policy_checks',
            ],
        );
    }

    public function down(): void
    {
        throw new RuntimeException('Publication migration reconciliation is forward-only; preserve migration evidence.');
    }
};
