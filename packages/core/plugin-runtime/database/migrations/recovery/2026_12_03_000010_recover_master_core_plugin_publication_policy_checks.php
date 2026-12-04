<?php

use Illuminate\Database\Migrations\Migration;

require_once __DIR__.'/Part172PublicationRecoverySchemaVerifier.php';

return new class extends Migration
{
    protected $connection = 'plugin_runtime';

    public function up(): void
    {
        Part172PublicationRecoverySchemaVerifier::assertSchemaProgress(
            [],
            ['2026_11_23_000000_create_master_core_plugin_runtime_tables'],
        );

        Part172PublicationRecoverySchemaVerifier::addPolicyChecks();
    }

    public function down(): void
    {
        throw new RuntimeException('Publication policy recovery is forward-only; preserve constraints and migration evidence.');
    }
};
