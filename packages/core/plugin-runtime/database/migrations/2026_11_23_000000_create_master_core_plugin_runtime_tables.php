<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CONNECTION = 'plugin_runtime';

    private const TABLES = [
        'master_core_plugin_handlers',
        'master_core_plugin_contributions',
        'master_core_plugin_node_caches',
        'master_core_plugin_artifact_sets',
        'master_core_plugin_activations',
        'master_core_plugin_releases',
        'master_core_plugin_deployment_lease',
        'master_core_plugin_operations',
        'master_core_plugin_runtime',
        'master_core_plugins',
    ];

    public function up(): void
    {
        $schema = Schema::connection(self::CONNECTION);
        $connection = DB::connection(self::CONNECTION);

        $schema->create('master_core_plugins', function (Blueprint $table): void {
            $this->binaryMetadataTable($table);
            $table->string('plugin_id', 128)->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('composer_package', 191)->charset('ascii')->collation('ascii_bin')->unique('mc_plugin_composer_package_uq');
            $table->string('package_version', 100)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('package_content_sha256', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('manifest_sha256', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('compatibility_status', 24)->charset('ascii')->collation('ascii_bin')->default('compatible');
            $table->string('validation_code', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(
                ['plugin_id', 'composer_package', 'package_version', 'package_content_sha256', 'manifest_sha256'],
                'mc_plugin_identity_uq',
            );
            $table->index('compatibility_status', 'mc_plugin_compatibility_idx');
        });

        $schema->create('master_core_plugin_runtime', function (Blueprint $table): void {
            $this->binaryMetadataTable($table);
            $table->unsignedTinyInteger('singleton_id')->primary();
            $table->unsignedBigInteger('generation')->default(0);
            $table->unsignedSmallInteger('schema_version');
            $table->dateTime('updated_at', 6);
        });

        $schema->create('master_core_plugin_operations', function (Blueprint $table): void {
            $this->binaryMetadataTable($table);
            $table->char('operation_id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('idempotency_key', 128)->charset('ascii')->collation('ascii_bin');
            $table->string('operation_type', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('plugin_id', 128)->charset('ascii')->collation('ascii_bin');
            $table->string('composer_package', 191)->charset('ascii')->collation('ascii_bin');
            $table->string('package_version', 100)->charset('ascii')->collation('ascii_bin');
            $table->char('package_content_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('manifest_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('application_release_id', 191)->charset('ascii')->collation('ascii_bin');
            $table->char('request_fingerprint', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('expected_generation');
            $table->string('from_state', 8)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('to_state', 8)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->unsignedBigInteger('generation')->nullable();
            $table->unsignedBigInteger('fencing_token')->nullable();
            $table->string('actor_type', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('actor_id', 191)->charset('ascii')->collation('ascii_bin');
            $table->string('result', 16)->charset('ascii')->collation('ascii_bin');
            $table->string('reason_code', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->dateTime('completed_at', 6)->nullable();
            $table->foreign('plugin_id', 'mc_plugin_op_plugin_fk')
                ->references('plugin_id')->on('master_core_plugins')->restrictOnDelete();
            $table->unique(['operation_id', 'plugin_id'], 'mc_plugin_operation_plugin_uq');
            $table->unique(['plugin_id', 'idempotency_key'], 'mc_plugin_operation_idempotency_uq');
            $table->index(['plugin_id', 'created_at'], 'mc_plugin_op_plugin_created_idx');
            $table->index('generation', 'mc_plugin_op_generation_idx');
            $table->index(['result', 'created_at'], 'mc_plugin_op_result_created_idx');
        });

        $schema->create('master_core_plugin_deployment_lease', function (Blueprint $table): void {
            $this->binaryMetadataTable($table);
            $table->unsignedTinyInteger('lease_id')->primary();
            $table->string('owner_id', 191)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->char('operation_id', 36)->charset('ascii')->collation('ascii_bin')->nullable()->unique('mc_plugin_lease_operation_uq');
            $table->dateTime('expires_at', 6)->nullable();
            $table->unsignedBigInteger('fencing_token')->default(0);
            $table->dateTime('updated_at', 6);
            $table->index('expires_at', 'mc_plugin_lease_expiry_idx');
        });

        $schema->create('master_core_plugin_releases', function (Blueprint $table): void {
            $this->binaryMetadataTable($table);
            $table->string('release_id', 191)->charset('ascii')->collation('ascii_bin')->primary();
            $table->unsignedBigInteger('generation');
            $table->char('operation_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('fencing_token');
            $table->char('manifest_set_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('state', 16)->charset('ascii')->collation('ascii_bin');
            $table->dateTime('created_at', 6);
            $table->dateTime('verified_at', 6)->nullable();
            $table->index(['generation', 'state'], 'mc_plugin_release_gen_state_idx');
            $table->unique(['operation_id', 'fencing_token'], 'mc_plugin_release_operation_fence_uq');
        });

        $schema->create('master_core_plugin_activations', function (Blueprint $table): void {
            $this->binaryMetadataTable($table);
            $table->string('plugin_id', 128)->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('composer_package', 191)->charset('ascii')->collation('ascii_bin');
            $table->string('package_version', 100)->charset('ascii')->collation('ascii_bin');
            $table->char('package_content_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('manifest_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('application_release_id', 191)->charset('ascii')->collation('ascii_bin');
            $table->string('state', 8)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('generation');
            $table->char('operation_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->foreign(
                ['plugin_id', 'composer_package', 'package_version', 'package_content_sha256', 'manifest_sha256'],
                'mc_plugin_activation_identity_fk',
            )->references(
                ['plugin_id', 'composer_package', 'package_version', 'package_content_sha256', 'manifest_sha256'],
            )->on('master_core_plugins')->restrictOnDelete();
            $table->foreign('application_release_id', 'mc_plugin_activation_release_fk')
                ->references('release_id')->on('master_core_plugin_releases')->restrictOnDelete();
            $table->foreign(['operation_id', 'plugin_id'], 'mc_plugin_activation_operation_plugin_fk')
                ->references(['operation_id', 'plugin_id'])->on('master_core_plugin_operations')->restrictOnDelete();
            $table->index(['state', 'generation'], 'mc_plugin_activation_state_gen_idx');
        });

        $schema->create('master_core_plugin_artifact_sets', function (Blueprint $table): void {
            $this->binaryMetadataTable($table);
            $table->char('artifact_set_id', 36)->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('release_id', 191)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('generation');
            $table->char('operation_id', 36)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('fencing_token');
            $table->string('route_artifact_ref', 512);
            $table->char('route_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('config_artifact_ref', 512);
            $table->char('config_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->char('set_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('state', 16)->charset('ascii')->collation('ascii_bin');
            $table->dateTime('created_at', 6);
            $table->dateTime('verified_at', 6)->nullable();
            $table->foreign('release_id', 'mc_plugin_artifact_release_fk')
                ->references('release_id')->on('master_core_plugin_releases')->restrictOnDelete();
            $table->unique(['operation_id', 'fencing_token', 'generation'], 'mc_plugin_artifact_op_fence_gen_uq');
            $table->index(['generation', 'state'], 'mc_plugin_artifact_gen_state_idx');
            $table->index('release_id', 'mc_plugin_artifact_release_idx');
        });

        $schema->create('master_core_plugin_node_caches', function (Blueprint $table): void {
            $this->binaryMetadataTable($table);
            $table->string('node_id', 191)->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('release_id', 191)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->unsignedBigInteger('generation');
            $table->char('artifact_set_id', 36)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('readiness_status', 16)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('observed_fencing_token')->nullable();
            $table->char('cache_digest', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('last_error_code', 64)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->dateTime('verified_at', 6)->nullable();
            $table->dateTime('updated_at', 6);
            $table->foreign('release_id', 'mc_plugin_node_release_fk')
                ->references('release_id')->on('master_core_plugin_releases')->restrictOnDelete();
            $table->foreign('artifact_set_id', 'mc_plugin_node_artifact_fk')
                ->references('artifact_set_id')->on('master_core_plugin_artifact_sets')->restrictOnDelete();
            $table->index(['readiness_status', 'generation'], 'mc_plugin_node_ready_gen_idx');
            $table->index(['release_id', 'generation'], 'mc_plugin_node_release_gen_idx');
        });

        $schema->create('master_core_plugin_contributions', function (Blueprint $table): void {
            $this->binaryMetadataTable($table);
            $table->string('plugin_id', 128)->charset('ascii')->collation('ascii_bin');
            $table->string('contribution_id', 191)->charset('ascii')->collation('ascii_bin');
            $table->string('kind', 24)->charset('ascii')->collation('ascii_bin');
            $table->unsignedSmallInteger('schema_version');
            $table->json('canonical_payload');
            $table->char('payload_sha256', 64)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('generation');
            $table->string('validation_status', 16)->charset('ascii')->collation('ascii_bin');
            $table->dateTime('created_at', 6);
            $table->primary(['plugin_id', 'contribution_id'], 'mc_plugin_contributions_pk');
            $table->foreign('plugin_id', 'mc_plugin_contrib_plugin_fk')
                ->references('plugin_id')->on('master_core_plugins')->restrictOnDelete();
            $table->index(['kind', 'generation'], 'mc_plugin_contrib_kind_gen_idx');
            $table->index(['validation_status', 'generation'], 'mc_plugin_contrib_status_gen_idx');
        });

        $schema->create('master_core_plugin_handlers', function (Blueprint $table): void {
            $this->binaryMetadataTable($table);
            $table->string('handler_id', 128)->charset('ascii')->collation('ascii_bin')->primary();
            $table->string('kind', 24)->charset('ascii')->collation('ascii_bin');
            $table->unsignedSmallInteger('contract_version');
            $table->boolean('enabled')->default(true);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->unique(['kind', 'handler_id', 'contract_version'], 'mc_plugin_handler_contract_uq');
        });

        // MySQL 8.0.16+ enforces CHECK constraints; exact target behavior is
        // verified only by the separate MySQL 8.4.13 qualification matrix.
        $connection->statement('ALTER TABLE master_core_plugin_runtime ADD CONSTRAINT mc_plugin_runtime_singleton_ck CHECK (singleton_id = 1)');
        $connection->statement('ALTER TABLE master_core_plugin_runtime ADD CONSTRAINT mc_plugin_runtime_generation_ck CHECK (generation <= 9223372036854775807)');
        $connection->statement("ALTER TABLE master_core_plugin_operations ADD CONSTRAINT mc_plugin_operation_type_ck CHECK (operation_type IN ('install','activate','deactivate','upgrade','rollback','uninstall','recovery'))");
        $connection->statement("ALTER TABLE master_core_plugin_operations ADD CONSTRAINT mc_plugin_operation_result_ck CHECK (result IN ('admitted','running','succeeded','failed','unknown'))");
        $connection->statement("ALTER TABLE master_core_plugin_operations ADD CONSTRAINT mc_plugin_operation_actor_ck CHECK (actor_type IN ('web_user','cli_operator','system'))");
        $connection->statement('ALTER TABLE master_core_plugin_operations ADD CONSTRAINT mc_plugin_operation_generation_ck CHECK ((expected_generation <= 9223372036854775807) AND (generation IS NULL OR generation <= 9223372036854775807) AND (fencing_token IS NULL OR fencing_token <= 9223372036854775807))');
        $connection->statement('ALTER TABLE master_core_plugin_deployment_lease ADD CONSTRAINT mc_plugin_lease_identity_ck CHECK (lease_id = 1)');
        $connection->statement("ALTER TABLE master_core_plugin_deployment_lease ADD CONSTRAINT mc_plugin_lease_owner_ck CHECK ((owner_id IS NULL AND operation_id IS NULL AND expires_at IS NULL) OR (owner_id IS NOT NULL AND operation_id IS NOT NULL AND expires_at IS NOT NULL))");
        $connection->statement('ALTER TABLE master_core_plugin_deployment_lease ADD CONSTRAINT mc_plugin_lease_fence_ck CHECK (fencing_token <= 9223372036854775807)');
        $connection->statement("ALTER TABLE master_core_plugin_activations ADD CONSTRAINT mc_plugin_activation_state_ck CHECK (state IN ('active','inactive'))");
        $connection->statement('ALTER TABLE master_core_plugin_activations ADD CONSTRAINT mc_plugin_activation_generation_ck CHECK (generation <= 9223372036854775807)');
        $connection->statement('ALTER TABLE master_core_plugin_releases ADD CONSTRAINT mc_plugin_release_generation_ck CHECK (generation <= 9223372036854775807 AND fencing_token <= 9223372036854775807)');
        $connection->statement('ALTER TABLE master_core_plugin_artifact_sets ADD CONSTRAINT mc_plugin_artifact_generation_ck CHECK (generation <= 9223372036854775807 AND fencing_token <= 9223372036854775807)');
        $connection->statement('ALTER TABLE master_core_plugin_node_caches ADD CONSTRAINT mc_plugin_node_generation_ck CHECK (generation <= 9223372036854775807 AND (observed_fencing_token IS NULL OR observed_fencing_token <= 9223372036854775807))');
        $connection->statement('ALTER TABLE master_core_plugin_contributions ADD CONSTRAINT mc_plugin_contribution_generation_ck CHECK (generation <= 9223372036854775807)');

        $now = now()->utc()->format('Y-m-d H:i:s.u');
        $connection->table('master_core_plugin_runtime')->insert([
            'singleton_id' => 1,
            'generation' => 0,
            'schema_version' => 1,
            'updated_at' => $now,
        ]);
        $connection->table('master_core_plugin_deployment_lease')->insert([
            'lease_id' => 1,
            'owner_id' => null,
            'operation_id' => null,
            'expires_at' => null,
            'fencing_token' => 0,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        throw new RuntimeException('Plugin Runtime schema is forward-only; use the reviewed recovery procedure and preserve operation/audit history.');
    }

    private function binaryMetadataTable(Blueprint $table): void
    {
        $table->engine('InnoDB');
    }
};
