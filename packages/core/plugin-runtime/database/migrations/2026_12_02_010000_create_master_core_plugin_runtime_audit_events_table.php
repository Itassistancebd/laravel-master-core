<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONNECTION = 'plugin_runtime';
    private const TABLE = 'master_core_plugin_runtime_audit_events';

    public function up(): void
    {
        $schema = Schema::connection(self::CONNECTION);
        if ($schema->hasTable(self::TABLE)) {
            throw new RuntimeException('Refusing to take ownership of an existing Runtime audit table.');
        }

        $schema->create(self::TABLE, static function (Blueprint $table): void {
            $table->engine('InnoDB');
            $table->char('id', 26)->charset('ascii')->collation('ascii_bin')->primary();
            $table->char('operation_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->string('event_name', 40)->charset('ascii')->collation('ascii_bin');
            $table->string('category', 24)->charset('ascii')->collation('ascii_bin');
            $table->string('outcome', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('result', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('plugin_id', 128)->charset('ascii')->collation('ascii_bin');
            $table->string('composer_package', 191)->charset('ascii')->collation('ascii_bin');
            $table->string('release_id', 191)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->unsignedBigInteger('expected_generation')->nullable();
            $table->unsignedBigInteger('observed_generation')->nullable();
            $table->unsignedBigInteger('fencing_token')->nullable();
            $table->string('actor_type', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('actor_id', 191)->charset('ascii')->collation('ascii_bin');
            $table->string('reason_code', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->json('metadata');
            $table->dateTime('occurred_at', 6);
            $table->dateTime('created_at', 6);
            $table->char('terminal_success_operation_id', 36)->charset('ascii')->collation('ascii_bin')
                ->nullable()->storedAs("CASE WHEN outcome = 'succeeded' AND event_name IN ('plugin.install','plugin.activation','plugin.deactivation','plugin.upgrade','plugin.rollback','plugin.uninstall','plugin.recovery.completed') THEN operation_id ELSE NULL END");
            $table->index(['plugin_id', 'occurred_at', 'id'], 'mc_runtime_audit_timeline_idx');
            $table->index(['operation_id', 'occurred_at', 'id'], 'mc_runtime_audit_operation_idx');
            $table->unique('terminal_success_operation_id', 'mc_runtime_audit_success_uq');
        });

        $connection = DB::connection(self::CONNECTION);
        $checks = [
            'mc_runtime_audit_category_ck' => "category = 'plugin_runtime'",
            'mc_runtime_audit_event_ck' => "event_name IN ('plugin.install','plugin.activation','plugin.deactivation','plugin.upgrade','plugin.rollback','plugin.uninstall','plugin.recovery.requested','plugin.recovery.completed','plugin.recovery.failed')",
            'mc_runtime_audit_outcome_ck' => "(outcome = 'succeeded' AND result = 'success') OR (outcome = 'failed' AND result = 'failed') OR (outcome = 'denied' AND result = 'rejected')",
            'mc_runtime_audit_reason_ck' => "(outcome = 'succeeded' AND reason_code IS NULL) OR (outcome <> 'succeeded' AND reason_code IS NOT NULL)",
            'mc_runtime_audit_generation_ck' => '(expected_generation IS NULL OR expected_generation <= 9223372036854775807) AND (observed_generation IS NULL OR observed_generation <= 9223372036854775807) AND (fencing_token IS NULL OR fencing_token <= 9223372036854775807)',
            'mc_runtime_audit_success_shape_ck' => "outcome <> 'succeeded' OR (release_id IS NOT NULL AND expected_generation IS NOT NULL AND observed_generation IS NOT NULL AND fencing_token IS NOT NULL)",
        ];
        foreach ($checks as $name => $expression) {
            $connection->statement('ALTER TABLE `'.self::TABLE.'` ADD CONSTRAINT `'.$name.'` CHECK ('.$expression.')');
        }
    }

    public function down(): void
    {
        // Forward-only: Runtime audit history must never be removed by a rollback.
        throw new RuntimeException('Runtime audit migration is forward-only; preserve all audit evidence.');
    }
};
