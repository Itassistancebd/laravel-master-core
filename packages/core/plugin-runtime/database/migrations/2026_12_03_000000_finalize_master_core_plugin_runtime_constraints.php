<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONNECTION = 'plugin_runtime';

    protected $connection = self::CONNECTION;

    /**
     * Finalize identity, state-shape, and restrictive-reference rules on the
     * existing Runtime schema. This migration is forward-only. MySQL DDL may
     * partially complete; after any error, stop and use the separately
     * reviewed forward-recovery procedure rather than retrying or rolling back.
     */
    public function up(): void
    {
        $schema = Schema::connection(self::CONNECTION);
        $connection = DB::connection(self::CONNECTION);

        $requiredColumns = [
            'master_core_plugin_runtime' => ['singleton_id'],
            'master_core_plugin_operations' => [
                'operation_id', 'application_release_id', 'fencing_token', 'plugin_id',
                'operation_type', 'result', 'from_state', 'to_state', 'generation', 'reason_code', 'completed_at',
            ],
            'master_core_plugin_deployment_lease' => ['operation_id'],
            'master_core_plugin_releases' => ['release_id', 'operation_id', 'fencing_token'],
            'master_core_plugin_activations' => [
                'application_release_id', 'operation_id', 'plugin_id', 'composer_package',
                'package_version', 'package_content_sha256', 'manifest_sha256',
            ],
            'master_core_plugins' => [
                'plugin_id', 'composer_package', 'package_version', 'package_content_sha256', 'manifest_sha256',
            ],
            'master_core_plugin_artifact_sets' => ['release_id'],
            'master_core_plugin_node_caches' => ['release_id', 'artifact_set_id'],
            'master_core_plugin_contributions' => ['plugin_id'],
            'master_core_plugin_handlers' => ['enabled'],
        ];

        foreach ($requiredColumns as $table => $columns) {
            if (! $schema->hasTable($table) || ! $schema->hasColumns($table, $columns)) {
                throw new \RuntimeException('Plugin Runtime constraint migration requires the complete base schema.');
            }
        }

        // These parent keys allow the child rows to bind to the exact release
        // identity and fencing operation, not merely to rows with matching IDs.
        $connection->statement('ALTER TABLE `master_core_plugin_operations` ADD CONSTRAINT `mc_plugin_operation_release_fence_uq` UNIQUE (`operation_id`, `application_release_id`, `fencing_token`)');
        $connection->statement('ALTER TABLE `master_core_plugin_releases` ADD CONSTRAINT `mc_plugin_release_operation_uq` UNIQUE (`release_id`, `operation_id`)');

        // Preserve existing FK names and delete behavior while explicitly
        // restricting updates to immutable identities.
        $connection->statement('ALTER TABLE `master_core_plugin_operations` DROP FOREIGN KEY `mc_plugin_op_plugin_fk`, ADD CONSTRAINT `mc_plugin_op_plugin_fk` FOREIGN KEY (`plugin_id`) REFERENCES `master_core_plugins` (`plugin_id`) ON UPDATE RESTRICT ON DELETE RESTRICT');
        $connection->statement('ALTER TABLE `master_core_plugin_deployment_lease` ADD CONSTRAINT `mc_plugin_lease_operation_fk` FOREIGN KEY (`operation_id`) REFERENCES `master_core_plugin_operations` (`operation_id`) ON UPDATE RESTRICT ON DELETE RESTRICT');
        $connection->statement('ALTER TABLE `master_core_plugin_releases` ADD CONSTRAINT `mc_plugin_release_operation_identity_fk` FOREIGN KEY (`operation_id`, `release_id`, `fencing_token`) REFERENCES `master_core_plugin_operations` (`operation_id`, `application_release_id`, `fencing_token`) ON UPDATE RESTRICT ON DELETE RESTRICT');
        $connection->statement('ALTER TABLE `master_core_plugin_activations` DROP FOREIGN KEY `mc_plugin_activation_release_fk`, ADD CONSTRAINT `mc_plugin_activation_release_fk` FOREIGN KEY (`application_release_id`, `operation_id`) REFERENCES `master_core_plugin_releases` (`release_id`, `operation_id`) ON UPDATE RESTRICT ON DELETE RESTRICT');
        $connection->statement('ALTER TABLE `master_core_plugin_activations` DROP FOREIGN KEY `mc_plugin_activation_identity_fk`, ADD CONSTRAINT `mc_plugin_activation_identity_fk` FOREIGN KEY (`plugin_id`, `composer_package`, `package_version`, `package_content_sha256`, `manifest_sha256`) REFERENCES `master_core_plugins` (`plugin_id`, `composer_package`, `package_version`, `package_content_sha256`, `manifest_sha256`) ON UPDATE RESTRICT ON DELETE RESTRICT');
        $connection->statement('ALTER TABLE `master_core_plugin_activations` DROP FOREIGN KEY `mc_plugin_activation_operation_plugin_fk`, ADD CONSTRAINT `mc_plugin_activation_operation_plugin_fk` FOREIGN KEY (`operation_id`, `plugin_id`) REFERENCES `master_core_plugin_operations` (`operation_id`, `plugin_id`) ON UPDATE RESTRICT ON DELETE RESTRICT');
        $connection->statement('ALTER TABLE `master_core_plugin_artifact_sets` DROP FOREIGN KEY `mc_plugin_artifact_release_fk`, ADD CONSTRAINT `mc_plugin_artifact_release_fk` FOREIGN KEY (`release_id`) REFERENCES `master_core_plugin_releases` (`release_id`) ON UPDATE RESTRICT ON DELETE RESTRICT');
        $connection->statement('ALTER TABLE `master_core_plugin_node_caches` DROP FOREIGN KEY `mc_plugin_node_release_fk`, ADD CONSTRAINT `mc_plugin_node_release_fk` FOREIGN KEY (`release_id`) REFERENCES `master_core_plugin_releases` (`release_id`) ON UPDATE RESTRICT ON DELETE RESTRICT');
        $connection->statement('ALTER TABLE `master_core_plugin_node_caches` DROP FOREIGN KEY `mc_plugin_node_artifact_fk`, ADD CONSTRAINT `mc_plugin_node_artifact_fk` FOREIGN KEY (`artifact_set_id`) REFERENCES `master_core_plugin_artifact_sets` (`artifact_set_id`) ON UPDATE RESTRICT ON DELETE RESTRICT');
        $connection->statement('ALTER TABLE `master_core_plugin_contributions` DROP FOREIGN KEY `mc_plugin_contrib_plugin_fk`, ADD CONSTRAINT `mc_plugin_contrib_plugin_fk` FOREIGN KEY (`plugin_id`) REFERENCES `master_core_plugins` (`plugin_id`) ON UPDATE RESTRICT ON DELETE RESTRICT');

        // Handler availability is not activation or dispatch authority. New
        // Core handler rows therefore start disabled.
        $connection->statement('ALTER TABLE `master_core_plugin_handlers` ALTER COLUMN `enabled` SET DEFAULT 0');

        // Match the writer's persisted transitions. An admitted operation may
        // already own a fence; running and failed operations retain it. Unknown
        // remains deliberately unconstrained because its persisted shape is
        // evidence-dependent and readers must reconcile it fail-closed.
        $connection->statement("ALTER TABLE `master_core_plugin_operations` ADD CONSTRAINT `mc_plugin_operation_state_shape_ck` CHECK (`result` = 'unknown' OR (`result` = 'admitted' AND `from_state` IS NULL AND `to_state` IS NULL AND `generation` IS NULL AND `reason_code` IS NULL AND `completed_at` IS NULL) OR (`result` = 'running' AND `from_state` IS NULL AND `to_state` IS NULL AND `generation` IS NULL AND `fencing_token` IS NOT NULL AND `reason_code` IS NULL AND `completed_at` IS NULL) OR (`result` = 'succeeded' AND `operation_type` IN ('activate','deactivate') AND `from_state` IS NOT NULL AND `from_state` IN ('active','inactive') AND `to_state` IS NOT NULL AND ((`operation_type` = 'activate' AND `to_state` = 'active') OR (`operation_type` = 'deactivate' AND `to_state` = 'inactive')) AND `generation` IS NOT NULL AND `fencing_token` IS NOT NULL AND `reason_code` IS NULL AND `completed_at` IS NOT NULL) OR (`result` = 'failed' AND `from_state` IS NULL AND `to_state` IS NULL AND `generation` IS NULL AND `fencing_token` IS NOT NULL AND `reason_code` IS NOT NULL AND `completed_at` IS NOT NULL))");
    }

    public function down(): void
    {
        throw new \RuntimeException('Plugin Runtime constraint migration is forward-only; use reviewed recovery and preserve operation/audit history.');
    }
};
