<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class RuntimeMigrationSourceTest extends TestCase
{
    private const MIGRATION = __DIR__.'/../../database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php';
    private const CONSTRAINT_MIGRATION = __DIR__.'/../../database/migrations/2026_12_03_000000_finalize_master_core_plugin_runtime_constraints.php';
    private const AUDIT_MIGRATION = __DIR__.'/../../database/migrations/2026_12_02_010000_create_master_core_plugin_runtime_audit_events_table.php';

    public function test_dedicated_audit_migration_is_forward_only_and_pinned_to_runtime(): void
    {
        $source = file_get_contents(self::AUDIT_MIGRATION);
        self::assertIsString($source);
        self::assertStringContainsString("private const CONNECTION = 'plugin_runtime'", $source);
        self::assertStringContainsString("private const TABLE = 'master_core_plugin_runtime_audit_events'", $source);
        self::assertStringContainsString('Schema::connection(self::CONNECTION)', $source);
        self::assertStringContainsString("engine('InnoDB')", $source);
        self::assertStringContainsString("event_name IN ('plugin.install'", $source);
        self::assertStringContainsString('mc_runtime_audit_success_uq', $source);
        self::assertStringContainsString("event_name IN ('plugin.install','plugin.activation'", $source);
        self::assertStringNotContainsString('Schema::drop', $source);
    }

    public function test_runtime_schema_is_explicitly_pinned_to_plugin_runtime(): void
    {
        $source = file_get_contents(self::MIGRATION);

        self::assertIsString($source);
        self::assertStringContainsString("private const CONNECTION = 'plugin_runtime';", $source);
        self::assertStringContainsString('Schema::connection(self::CONNECTION)', $source);
        self::assertStringContainsString('DB::connection(self::CONNECTION)', $source);
        self::assertSame(10, preg_match_all('/\\$schema->create\(/', $source));
    }

    public function test_activation_identity_is_bound_to_registry_release_and_one_operation_plugin_pair(): void
    {
        $source = file_get_contents(self::MIGRATION);

        self::assertIsString($source);
        self::assertStringContainsString("'package_content_sha256'", $source);
        self::assertStringContainsString("'application_release_id'", $source);
        self::assertStringContainsString("'mc_plugin_identity_uq'", $source);
        self::assertStringContainsString("'mc_plugin_activation_identity_fk'", $source);
        self::assertStringContainsString("'mc_plugin_activation_release_fk'", $source);
        self::assertStringContainsString("'mc_plugin_operation_plugin_uq'", $source);
        self::assertStringContainsString("'mc_plugin_activation_operation_plugin_fk'", $source);
    }

    public function test_operation_schema_persists_request_identity_and_closed_state_values(): void
    {
        $source = file_get_contents(self::MIGRATION);

        self::assertIsString($source);
        self::assertStringContainsString("'request_fingerprint'", $source);
        self::assertStringContainsString("'idempotency_key'", $source);
        self::assertStringContainsString("'mc_plugin_operation_idempotency_uq'", $source);
        self::assertStringContainsString("'expected_generation'", $source);
        self::assertStringContainsString('mc_plugin_operation_result_ck', $source);
        self::assertStringContainsString("'admitted','running','succeeded','failed','unknown'", $source);
        self::assertStringContainsString('mc_plugin_lease_owner_ck', $source);
    }

    public function test_operation_state_shape_and_release_fence_links_are_constrained(): void
    {
        $source = file_get_contents(self::CONSTRAINT_MIGRATION);

        self::assertIsString($source);
        self::assertStringContainsString('mc_plugin_operation_state_shape_ck', $source);
        self::assertStringContainsString("`result` = 'unknown' OR", $source);
        self::assertStringContainsString("`result` = 'succeeded' AND `operation_type` IN ('activate','deactivate')", $source);
        self::assertStringContainsString('mc_plugin_operation_release_fence_uq', $source);
        self::assertStringContainsString('mc_plugin_lease_operation_fk', $source);
        self::assertStringContainsString('mc_plugin_release_operation_identity_fk', $source);
        self::assertStringContainsString('REFERENCES `master_core_plugin_operations` (`operation_id`, `application_release_id`, `fencing_token`)', $source);
        self::assertStringContainsString('REFERENCES `master_core_plugin_releases` (`release_id`, `operation_id`)', $source);
    }

    public function test_runtime_identity_foreign_keys_restrict_updates_and_handler_is_disabled_by_default(): void
    {
        $source = file_get_contents(self::CONSTRAINT_MIGRATION);

        self::assertIsString($source);
        self::assertSame(10, substr_count($source, 'ON UPDATE RESTRICT ON DELETE RESTRICT'));
        self::assertStringContainsString('`enabled` SET DEFAULT 0', $source);
    }

    public function test_constraint_migration_is_pinned_to_runtime_and_forward_only(): void
    {
        $source = file_get_contents(self::CONSTRAINT_MIGRATION);

        self::assertIsString($source);
        self::assertStringContainsString("private const CONNECTION = 'plugin_runtime';", $source);
        self::assertStringContainsString('Schema::connection(self::CONNECTION)', $source);
        self::assertStringContainsString('DB::connection(self::CONNECTION)', $source);
        self::assertStringContainsString('$schema->hasColumns($table, $columns)', $source);
        self::assertStringContainsString('requires the complete base schema', $source);
        $downOffset = strpos($source, 'public function down()');
        self::assertNotFalse($downOffset);
        self::assertStringContainsString('forward-only', substr($source, $downOffset));
        self::assertStringNotContainsString('DROP TABLE', substr($source, $downOffset));
    }

    public function test_generation_columns_are_bounded_to_the_signed_64_bit_runtime_limit(): void
    {
        $source = file_get_contents(self::MIGRATION);

        self::assertIsString($source);
        self::assertGreaterThanOrEqual(7, substr_count($source, '9223372036854775807'));
    }

    public function test_runtime_rollback_is_forward_only_and_never_drops_tables(): void
    {
        $source = file_get_contents(self::MIGRATION);

        self::assertIsString($source);
        $downOffset = strpos($source, 'public function down()');
        self::assertNotFalse($downOffset);
        $down = substr($source, $downOffset);

        self::assertStringContainsString('forward-only', $down);
        self::assertStringNotContainsString('drop(', strtolower($down));
        self::assertStringNotContainsString('dropIfExists', $down);
    }
}
