<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\PluginManifest;
use MasterCore\PluginRuntime\Exceptions\ActivationStateUnavailableException;
use MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider;
use MasterCore\PluginRuntime\Registry\PluginRegistry;
use MasterCore\PluginRuntime\Repositories\DatabaseActivationSnapshotRepository;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use PDOException;
use RuntimeException;
use Tests\TestCase;

final class DatabaseActivationSnapshotRepositoryTest extends TestCase
{
    private PluginRegistry $catalog;

    private DatabaseActivationSnapshotRepository $repository;

    private string $packageRoot;

    private string $packageContentSha256;

    protected function setUp(): void
    {
        parent::setUp();
        // The test bootstrap verifies under local mode; SQLite remains accepted
        // only after the isolated Laravel test application has booted.
        $this->app->instance('env', 'testing');

        $this->packageRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'runtime-content-fixture-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->packageRoot));
        file_put_contents($this->packageRoot.DIRECTORY_SEPARATOR.'plugin.json', '{"fixture":true}');
        $this->packageContentSha256 = (new CanonicalPackageContentHasher)->hash($this->packageRoot);

        // Give plugin_runtime its own in-memory SQLite connection. The application's
        // default in-memory connection remains separate and has no Runtime tables.
        $this->app['config']->set('database.connections.plugin_runtime', [
            ...config('database.connections.sqlite'),
            'database' => ':memory:',
        ]);
        $this->app['db']->purge('plugin_runtime');

        $database = $this->app['db'];
        $schema = Schema::connection('plugin_runtime');
        $schema->create('master_core_plugin_runtime', function ($table): void {
            $table->unsignedTinyInteger('singleton_id')->primary();
            $table->unsignedBigInteger('generation');
            $table->unsignedSmallInteger('schema_version');
            $table->dateTime('updated_at', 6);
        });
        $schema->create('master_core_plugin_releases', function ($table): void {
            $table->string('release_id', 191)->primary();
            $table->unsignedBigInteger('generation');
            $table->char('operation_id', 36);
            $table->unsignedBigInteger('fencing_token');
            $table->char('manifest_set_sha256', 64);
            $table->string('state', 16);
            $table->dateTime('created_at', 6);
            $table->dateTime('verified_at', 6)->nullable();
        });
        $schema->create('master_core_plugins', function ($table): void {
            $table->string('plugin_id', 128)->primary();
            $table->string('composer_package', 191)->unique();
            $table->string('package_version', 100)->nullable();
            $table->char('package_content_sha256', 64)->nullable();
            $table->char('manifest_sha256', 64)->nullable();
            $table->string('compatibility_status', 24);
            $table->string('validation_code', 64)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        $schema->create('master_core_plugin_operations', function ($table): void {
            $table->char('operation_id', 36)->primary();
            $table->string('idempotency_key', 128);
            $table->string('operation_type', 16);
            $table->string('plugin_id', 128);
            $table->string('composer_package', 191);
            $table->string('package_version', 100);
            $table->char('package_content_sha256', 64);
            $table->char('manifest_sha256', 64);
            $table->string('application_release_id', 191);
            $table->char('request_fingerprint', 64);
            $table->unsignedBigInteger('expected_generation');
            $table->string('from_state', 8)->nullable();
            $table->string('to_state', 8)->nullable();
            $table->unsignedBigInteger('generation')->nullable();
            $table->unsignedBigInteger('fencing_token')->nullable();
            $table->string('actor_type', 16);
            $table->string('actor_id', 191);
            $table->string('result', 16);
            $table->string('reason_code', 64)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
            $table->dateTime('completed_at', 6)->nullable();
        });
        $schema->create('master_core_plugin_activations', function ($table): void {
            $table->string('plugin_id', 128)->primary();
            $table->string('composer_package', 191);
            $table->string('package_version', 100);
            $table->char('package_content_sha256', 64);
            $table->char('manifest_sha256', 64);
            $table->string('application_release_id', 191);
            $table->string('state', 8);
            $table->unsignedBigInteger('generation');
            $table->char('operation_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->insert([
            'singleton_id' => 1, 'generation' => 0, 'schema_version' => 1, 'updated_at' => $now,
        ]);
        DB::connection('plugin_runtime')->table('master_core_plugin_releases')->insert([
            'release_id' => 'release-fixture', 'generation' => 0,
            'operation_id' => '550e8400-e29b-41d4-a716-446655440000', 'fencing_token' => 1,
            'manifest_set_sha256' => str_repeat('c', 64), 'state' => 'verified',
            'created_at' => $now, 'verified_at' => $now,
        ]);

        $this->catalog = new PluginRegistry;
        $this->repository = new DatabaseActivationSnapshotRepository($database, $this->catalog, $this->verifiedReleaseProvider());
    }

    protected function tearDown(): void
    {
        if (isset($this->packageRoot) && is_file($this->packageRoot.DIRECTORY_SEPARATOR.'plugin.json')) {
            unlink($this->packageRoot.DIRECTORY_SEPARATOR.'plugin.json');
            rmdir($this->packageRoot);
        }

        parent::tearDown();
    }

    public function test_uses_the_explicit_named_connection_without_default_fallback(): void
    {
        self::assertSame('sqlite', DB::connection('plugin_runtime')->getDriverName());
        self::assertFalse(Schema::hasTable('master_core_plugin_runtime'));

        $snapshot = $this->repository->snapshot();

        self::assertSame(0, $snapshot->generation);
        self::assertSame([], $snapshot->activations);
    }

    public function test_missing_named_connection_fails_closed_without_fallback(): void
    {
        $this->app['config']->set('database.connections.plugin_runtime', null);
        $this->app['db']->purge('plugin_runtime');

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_incomplete_central_mysql_configuration_fails_before_connecting(): void
    {
        $this->app['config']->set('database.connections.plugin_runtime', [
            'driver' => 'mysql',
            'database' => null,
            'host' => null,
            'username' => null,
        ]);
        $manager = \Mockery::mock(DatabaseManager::class);
        $manager->shouldNotReceive('connection');
        $repository = new DatabaseActivationSnapshotRepository($manager, $this->catalog, $this->verifiedReleaseProvider());

        $this->assertUnavailable(fn () => $repository->snapshot());
    }

    public function test_sqlite_is_rejected_outside_the_isolated_unit_test_environment(): void
    {
        $this->app->instance('env', 'production');

        try {
            $this->assertUnavailable(fn () => $this->repository->snapshot());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_missing_runtime_singleton_fails_closed(): void
    {
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->delete();

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_duplicate_runtime_singleton_rows_fail_closed(): void
    {
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->insert([
            'singleton_id' => 2,
            'generation' => 0,
            'schema_version' => 1,
            'updated_at' => now()->utc()->format('Y-m-d H:i:s.u'),
        ]);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_wrong_runtime_singleton_identity_fails_closed(): void
    {
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->where('singleton_id', 1)->update(['singleton_id' => 2]);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_unsupported_schema_version_fails_closed(): void
    {
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->where('singleton_id', 1)->update(['schema_version' => 2]);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_noncanonical_generation_fails_closed(): void
    {
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->where('singleton_id', 1)->update(['generation' => '01x']);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_generation_above_php_integer_maximum_fails_closed(): void
    {
        if (PHP_INT_SIZE < 8) {
            self::markTestSkipped('The qualification runtime contract targets 64-bit PHP integers.');
        }

        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->where('singleton_id', 1)->update(['generation' => '9223372036854775808']);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_php_integer_maximum_is_accepted_without_overflow(): void
    {
        if (PHP_INT_SIZE < 8) {
            self::markTestSkipped('The qualification runtime contract targets 64-bit PHP integers.');
        }

        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->where('singleton_id', 1)->update(['generation' => PHP_INT_MAX]);

        self::assertSame(PHP_INT_MAX, $this->repository->snapshot()->generation);
    }

    public function test_missing_activation_row_means_inactive(): void
    {
        $snapshot = $this->repository->snapshot();

        self::assertSame([], $snapshot->activations);
        self::assertFalse($snapshot->isActive('com.example.billing', 'example/master-core-plugin-billing'));
    }

    public function test_valid_active_row_requires_current_catalog_binding(): void
    {
        $this->insertPluginAndActivation(state: 'active', activationGeneration: 1, globalGeneration: 1);

        $snapshot = $this->repository->snapshot();

        self::assertSame(1, $snapshot->generation);
        self::assertTrue($snapshot->isActive('com.example.billing', 'example/master-core-plugin-billing'));
    }

    public function test_missing_current_catalog_entry_rejects_activation(): void
    {
        $this->insertPluginAndActivation(state: 'active', activationGeneration: 1, globalGeneration: 1, registerDescriptor: false);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_catalog_failure_rejects_snapshot_instead_of_becoming_an_empty_catalog(): void
    {
        $catalog = \Mockery::mock(PluginCatalog::class);
        $catalog->shouldReceive('all')->once()->andThrow(new RuntimeException('Sensitive discovery detail'));
        $repository = new DatabaseActivationSnapshotRepository($this->app['db'], $catalog, $this->verifiedReleaseProvider());

        $this->assertUnavailable(fn () => $repository->snapshot());
    }

    public function test_malformed_registry_identity_rejects_the_whole_snapshot(): void
    {
        $this->insertPluginAndActivation(state: 'active', activationGeneration: 1, globalGeneration: 1);
        DB::connection('plugin_runtime')->table('master_core_plugins')->insert([
            'plugin_id' => 'Invalid.Plugin',
            'composer_package' => 'example/master-core-plugin-other',
            'package_version' => '1.0.0',
            'manifest_sha256' => str_repeat('c', 64),
            'compatibility_status' => 'compatible',
            'validation_code' => null,
            'created_at' => now()->utc()->format('Y-m-d H:i:s.u'),
            'updated_at' => now()->utc()->format('Y-m-d H:i:s.u'),
        ]);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_unknown_activation_state_rejects_the_whole_snapshot(): void
    {
        $this->insertPluginAndActivation(state: 'enabled', activationGeneration: 0, globalGeneration: 0);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_activation_package_must_match_registry_and_catalog(): void
    {
        $this->insertPluginAndActivation(
            state: 'active',
            activationGeneration: 1,
            globalGeneration: 1,
            activationPackage: 'example/master-core-plugin-forged',
        );

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_current_manifest_digest_must_match_registry_digest(): void
    {
        $this->insertPluginAndActivation(state: 'active', activationGeneration: 1, globalGeneration: 1, catalogDigest: str_repeat('b', 64));

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_activation_generation_cannot_exceed_global_generation(): void
    {
        $this->insertPluginAndActivation(state: 'active', activationGeneration: 2, globalGeneration: 1);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_activation_must_bind_to_the_verified_entrypoint_release(): void
    {
        $this->insertPluginAndActivation(state: 'active', activationGeneration: 1, globalGeneration: 1);
        DB::connection('plugin_runtime')->table('master_core_plugin_activations')
            ->where('plugin_id', 'com.example.billing')->update(['application_release_id' => 'different-release']);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_release_registry_row_must_be_verified_for_the_entrypoint_identity(): void
    {
        DB::connection('plugin_runtime')->table('master_core_plugin_releases')
            ->where('release_id', 'release-fixture')->update(['state' => 'candidate']);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_activation_must_reference_a_successful_matching_operation(): void
    {
        $this->insertPluginAndActivation(state: 'active', activationGeneration: 1, globalGeneration: 1);
        DB::connection('plugin_runtime')->table('master_core_plugin_operations')
            ->where('operation_id', DB::connection('plugin_runtime')->table('master_core_plugin_activations')->value('operation_id'))
            ->update(['result' => 'unknown']);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_package_content_change_after_catalog_discovery_rejects_the_snapshot(): void
    {
        $this->insertPluginAndActivation(state: 'active', activationGeneration: 1, globalGeneration: 1);
        file_put_contents($this->packageRoot.DIRECTORY_SEPARATOR.'plugin.json', '{"fixture":false}');

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_unavailable_database_exception_is_sanitized(): void
    {
        $manager = \Mockery::mock(DatabaseManager::class);
        $manager->shouldReceive('connection')
            ->once()
            ->with('plugin_runtime')
            ->andThrow(new PDOException('password=do-not-leak; host=private; DSN=secret'));
        $repository = new DatabaseActivationSnapshotRepository($manager, $this->catalog, $this->verifiedReleaseProvider());

        try {
            $repository->snapshot();
            self::fail('Expected a sanitized unavailable exception.');
        } catch (ActivationStateUnavailableException $exception) {
            self::assertSame('Plugin activation state is unavailable; third-party plugins remain inactive.', $exception->getMessage());
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('secret', $exception->getMessage());
        }
    }

    public function test_missing_runtime_table_fails_closed(): void
    {
        Schema::connection('plugin_runtime')->drop('master_core_plugin_runtime');

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_unexpected_repository_exception_uses_the_same_sanitized_result(): void
    {
        $manager = \Mockery::mock(DatabaseManager::class);
        $manager->shouldReceive('connection')
            ->once()
            ->with('plugin_runtime')
            ->andThrow(new RuntimeException('SQL text and credentials must not escape'));
        $repository = new DatabaseActivationSnapshotRepository($manager, $this->catalog, $this->verifiedReleaseProvider());

        $this->assertUnavailable(fn () => $repository->snapshot());
    }

    public function test_plugin_runtime_provider_boot_does_not_require_runtime_database(): void
    {
        $this->app['config']->set('database.connections.plugin_runtime', null);

        $this->app->register(PluginRuntimeServiceProvider::class);

        self::assertTrue($this->app->isBooted());
    }

    private function insertPluginAndActivation(
        string $state,
        int $activationGeneration,
        int $globalGeneration,
        ?string $activationPackage = null,
        ?string $catalogDigest = null,
        bool $registerDescriptor = true,
    ): void {
        $pluginId = 'com.example.billing';
        $package = 'example/master-core-plugin-billing';
        $digest = str_repeat('a', 64);
        $contentDigest = $this->packageContentSha256;
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        $connection = DB::connection('plugin_runtime');

        $connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->update(['generation' => $globalGeneration]);
        $connection->table('master_core_plugins')->insert([
            'plugin_id' => $pluginId,
            'composer_package' => $package,
            'package_version' => '1.0.0',
            'package_content_sha256' => $contentDigest,
            'manifest_sha256' => $digest,
            'compatibility_status' => 'compatible',
            'validation_code' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $operationId = (string) \Illuminate\Support\Str::uuid();
        $connection->table('master_core_plugin_operations')->insert([
            'operation_id' => $operationId,
            'idempotency_key' => 'snapshot-fixture-'.$operationId,
            'operation_type' => 'activate',
            'plugin_id' => $pluginId,
            'composer_package' => $package,
            'package_version' => '1.0.0',
            'package_content_sha256' => $contentDigest,
            'manifest_sha256' => $digest,
            'application_release_id' => 'release-fixture',
            'request_fingerprint' => str_repeat('e', 64),
            'expected_generation' => $activationGeneration === 0 ? 0 : $activationGeneration - 1,
            'from_state' => 'inactive', 'to_state' => 'active', 'generation' => $activationGeneration,
            'fencing_token' => 1, 'actor_type' => 'web_user', 'actor_id' => '42', 'result' => 'succeeded',
            'reason_code' => null, 'created_at' => $now, 'updated_at' => $now, 'completed_at' => $now,
        ]);
        $connection->table('master_core_plugin_activations')->insert([
            'plugin_id' => $pluginId,
            'composer_package' => $activationPackage ?? $package,
            'package_version' => '1.0.0',
            'package_content_sha256' => $contentDigest,
            'manifest_sha256' => $digest,
            'application_release_id' => 'release-fixture',
            'state' => $state,
            'generation' => $activationGeneration,
            'operation_id' => $operationId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($registerDescriptor) {
            $manifest = new PluginManifest(1, $pluginId, 'Billing', null, '1.0.0', '^1.0', [], [], [], null);
            $this->catalog->add(new PluginDescriptor(
                manifest: $manifest,
                composerPackage: $package,
                composerVersion: '1.0.0',
                packageRoot: $this->packageRoot,
                manifestSha256: $catalogDigest ?? $digest,
                packageMetadata: [],
                packageContentSha256: $contentDigest,
            ));
        }
    }

    private function verifiedReleaseProvider(): VerifiedApplicationReleaseProvider
    {
        $provider = \Mockery::mock(VerifiedApplicationReleaseProvider::class);
        $provider->shouldReceive('verifiedReleaseId')->andReturn('release-fixture');

        return $provider;
    }

    private function assertUnavailable(callable $callback): void
    {
        try {
            $callback();
            self::fail('Expected activation state to fail closed.');
        } catch (ActivationStateUnavailableException $exception) {
            self::assertSame('Plugin activation state is unavailable; third-party plugins remain inactive.', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }
}
