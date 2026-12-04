<?php

namespace MasterCore\PluginRuntime\Tests\Integration;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\PluginManifest;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Exceptions\ActivationStateUnavailableException;
use MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider;
use MasterCore\PluginRuntime\Registry\PluginRegistry;
use MasterCore\PluginRuntime\Repositories\DatabaseActivationSnapshotRepository;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use Tests\TestCase;
use Throwable;

final class DatabaseActivationSnapshotRepositoryMySqlTest extends TestCase
{
    private PluginRegistry $catalog;

    private DatabaseActivationSnapshotRepository $repository;

    private bool $fixtureReady = false;

    private string $packageRoot;

    private string $packageContentSha256;

    private array $originalRuntimeConfig;

    protected function setUp(): void
    {
        // Retired fail-closed: this suite targets the existing 127.0.0.1:3306 environment, which is prohibited.
        // Use IsolatedRuntimeLifecycleMySqlTest, which requires an explicit disposable target.
        throw new \LogicException('Retired: this suite targets the prohibited 127.0.0.1:3306 environment and never connects.');

        parent::setUp();

        $this->assertDisposableMySqlIdentity();
        $tables = DB::connection('plugin_runtime')->select('SHOW FULL TABLES');
        self::assertSame([], $tables, 'The unique CI schema must be empty before fixtures are created.');

        config(['database.default' => 'sqlite']);
        $this->createFixtureTables();
        $this->fixtureReady = true;
        $this->originalRuntimeConfig = config('database.connections.plugin_runtime');
        $this->packageRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'runtime-mysql-content-fixture-'.bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->packageRoot));
        file_put_contents($this->packageRoot.DIRECTORY_SEPARATOR.'plugin.json', '{"fixture":true}');
        $this->packageContentSha256 = (new CanonicalPackageContentHasher)->hash($this->packageRoot);
        $this->catalog = new PluginRegistry;
        $releaseProvider = \Mockery::mock(VerifiedApplicationReleaseProvider::class);
        $releaseProvider->shouldReceive('verifiedReleaseId')->andReturn('release-fixture');
        $this->repository = new DatabaseActivationSnapshotRepository(app('db'), $this->catalog, $releaseProvider);
    }

    protected function tearDown(): void
    {
        if ($this->fixtureReady) {
            $this->assertDisposableMySqlIdentity();
            foreach ([
                'master_core_plugin_activations', 'master_core_plugin_operations', 'master_core_plugins',
                'master_core_plugin_releases', 'master_core_plugin_runtime',
            ] as $table) {
                Schema::connection('plugin_runtime')->dropIfExists($table);
            }
        }

        if (isset($this->packageRoot) && is_file($this->packageRoot.DIRECTORY_SEPARATOR.'plugin.json')) {
            unlink($this->packageRoot.DIRECTORY_SEPARATOR.'plugin.json');
            rmdir($this->packageRoot);
        }

        parent::tearDown();
    }

    public function test_repository_uses_the_explicit_mysql_connection_and_expected_server(): void
    {
        self::assertSame('sqlite', config('database.default'));
        self::assertSame('mysql', DB::connection('plugin_runtime')->getDriverName());
        self::assertSame(env('PLUGIN_RUNTIME_MYSQL_TEST_DATABASE'), DB::connection('plugin_runtime')->getDatabaseName());
        self::assertSame('8.4.13', DB::connection('plugin_runtime')->selectOne('SELECT VERSION() AS version')->version);
        self::assertSame(3306, (int) DB::connection('plugin_runtime')->selectOne('SELECT @@port AS port')->port);

        $snapshot = $this->repository->snapshot();
        self::assertSame(1, $snapshot->generation);
        self::assertSame([], $snapshot->activations);
    }

    public function test_missing_table_fails_closed(): void
    {
        Schema::connection('plugin_runtime')->drop('master_core_plugin_runtime');

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_missing_or_duplicate_runtime_singleton_fails_closed(): void
    {
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->delete();
        $this->assertUnavailable(fn () => $this->repository->snapshot());

        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->insert([
            'singleton_id' => 1, 'generation' => 1, 'schema_version' => 1, 'updated_at' => now()->utc(),
        ]);
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->insert([
            'singleton_id' => 2, 'generation' => 1, 'schema_version' => 1, 'updated_at' => now()->utc(),
        ]);
        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_unsupported_schema_and_malformed_registry_record_fail_closed(): void
    {
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->update(['schema_version' => 2]);
        $this->assertUnavailable(fn () => $this->repository->snapshot());

        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->update(['schema_version' => 1]);
        DB::connection('plugin_runtime')->table('master_core_plugins')->insert($this->pluginRow('Invalid.Plugin', 'example/master-core-plugin-crm'));
        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_whole_snapshot_is_rejected_when_one_activation_is_invalid(): void
    {
        $this->insertValidPluginAndActivation();
        DB::connection('plugin_runtime')->table('master_core_plugin_activations')->insert([
            'plugin_id' => 'com.example.unknown',
            'composer_package' => 'example/master-core-plugin-unknown',
            'state' => 'active',
            'generation' => 1,
            'operation_id' => (string) \Illuminate\Support\Str::uuid(),
            'changed_by_id' => null,
            'created_at' => now()->utc(),
            'updated_at' => now()->utc(),
        ]);

        $this->assertUnavailable(fn () => $this->repository->snapshot());
    }

    public function test_repeatable_read_keeps_runtime_registry_and_activation_on_one_snapshot(): void
    {
        $this->insertValidPluginAndActivation();
        $writerConfig = $this->originalRuntimeConfig;
        config(['database.connections.plugin_runtime_writer' => $writerConfig]);
        DB::purge('plugin_runtime_writer');
        $writer = DB::connection('plugin_runtime_writer');
        $reader = DB::connection('plugin_runtime');
        self::assertNotSame($reader->getPdo(), $writer->getPdo());

        $writerUpdated = false;
        $reader->listen(function (QueryExecuted $query) use (&$writerUpdated, $writer): void {
            if ($writerUpdated || $query->connectionName !== 'plugin_runtime' || ! str_contains(strtolower($query->sql), 'master_core_plugin_runtime')) {
                return;
            }

            $writerUpdated = true;
            $writer->transaction(function () use ($writer): void {
                $writer->table('master_core_plugin_runtime')->where('singleton_id', 1)->update(['generation' => 2]);
                $writer->table('master_core_plugins')->where('plugin_id', 'com.example.billing')->update(['manifest_sha256' => str_repeat('b', 64)]);
                $writer->table('master_core_plugin_activations')->where('plugin_id', 'com.example.billing')->update(['state' => 'inactive', 'generation' => 2]);
                $writer->table('master_core_plugin_operations')->where('plugin_id', 'com.example.billing')->update([
                    'manifest_sha256' => str_repeat('b', 64), 'to_state' => 'inactive', 'generation' => 2,
                ]);
            });
        });

        $first = $this->repository->snapshot();
        self::assertTrue($writerUpdated, 'A second connection must commit after the reader establishes its snapshot.');
        self::assertSame(1, $first->generation);
        self::assertTrue($first->isActive('com.example.billing', 'example/master-core-plugin-billing'));

        $updatedCatalog = new PluginRegistry;
        $updatedCatalog->add(new PluginDescriptor(
            new PluginManifest(1, 'com.example.billing', 'Billing', null, '1.0.0', '^1.0', [], [], [], null),
            'example/master-core-plugin-billing', '1.0.0', $this->packageRoot, str_repeat('b', 64), [], $this->packageContentSha256,
        ));
        $updatedRepository = new DatabaseActivationSnapshotRepository(app('db'), $updatedCatalog, $this->releaseProvider());
        $second = $updatedRepository->snapshot();
        self::assertSame(2, $second->generation);
        self::assertFalse($second->isActive('com.example.billing', 'example/master-core-plugin-billing'));
    }

    public function test_connection_failure_is_sanitized_and_core_provider_boot_remains_available(): void
    {
        $invalid = $this->originalRuntimeConfig;
        $invalid['host'] = '127.0.0.1';
        $invalid['port'] = '1';
        $invalid['options'] = ($invalid['options'] ?? []) + [\PDO::ATTR_TIMEOUT => 1];
        config(['database.connections.plugin_runtime' => $invalid]);
        DB::purge('plugin_runtime');
        $this->assertUnavailable(fn () => $this->repository->snapshot());

        config(['database.connections.plugin_runtime' => $this->originalRuntimeConfig]);
        DB::purge('plugin_runtime');
        $this->app->register(PluginRuntimeServiceProvider::class);
        self::assertTrue($this->app->isBooted());
    }

    private function assertDisposableMySqlIdentity(): void
    {
        self::assertSame('true', strtolower((string) env('CI')));
        self::assertSame('1', (string) env('PLUGIN_RUNTIME_MYSQL_TEST_ALLOW_DDL'));
        self::assertSame('mysql', config('database.connections.plugin_runtime.driver'));
        self::assertSame('127.0.0.1', config('database.connections.plugin_runtime.host'));
        self::assertSame('3306', (string) config('database.connections.plugin_runtime.port'));
        $expectedDatabase = (string) env('PLUGIN_RUNTIME_MYSQL_TEST_DATABASE');
        self::assertMatchesRegularExpression('/^plugin_runtime_ci_[0-9]+_[0-9]+$/D', $expectedDatabase);
        self::assertSame($expectedDatabase, config('database.connections.plugin_runtime.database'));

        $identity = DB::connection('plugin_runtime')->selectOne('SELECT DATABASE() AS database_name, VERSION() AS version, @@port AS port');
        self::assertSame($expectedDatabase, $identity->database_name);
        self::assertSame('8.4.13', $identity->version);
        self::assertSame(3306, (int) $identity->port);
    }

    private function createFixtureTables(): void
    {
        Schema::connection('plugin_runtime')->create('master_core_plugin_runtime', function ($table): void {
            $table->unsignedTinyInteger('singleton_id')->primary();
            $table->unsignedBigInteger('generation');
            $table->unsignedSmallInteger('schema_version');
            $table->dateTime('updated_at', 6);
        });
        Schema::connection('plugin_runtime')->create('master_core_plugin_releases', function ($table): void {
            $table->string('release_id', 191)->primary();
            $table->unsignedBigInteger('generation');
            $table->char('operation_id', 36);
            $table->unsignedBigInteger('fencing_token');
            $table->char('manifest_set_sha256', 64);
            $table->string('state', 16);
            $table->dateTime('created_at', 6);
            $table->dateTime('verified_at', 6)->nullable();
        });
        Schema::connection('plugin_runtime')->create('master_core_plugins', function ($table): void {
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
        Schema::connection('plugin_runtime')->create('master_core_plugin_operations', function ($table): void {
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
        Schema::connection('plugin_runtime')->create('master_core_plugin_activations', function ($table): void {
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
        $now = now()->utc();
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->insert([
            'singleton_id' => 1, 'generation' => 1, 'schema_version' => 1, 'updated_at' => $now,
        ]);
        DB::connection('plugin_runtime')->table('master_core_plugin_releases')->insert([
            'release_id' => 'release-fixture', 'generation' => 1,
            'operation_id' => (string) \Illuminate\Support\Str::uuid(), 'fencing_token' => 1,
            'manifest_set_sha256' => str_repeat('c', 64), 'state' => 'verified',
            'created_at' => $now, 'verified_at' => $now,
        ]);
    }

    private function releaseProvider(): VerifiedApplicationReleaseProvider
    {
        $provider = \Mockery::mock(VerifiedApplicationReleaseProvider::class);
        $provider->shouldReceive('verifiedReleaseId')->andReturn('release-fixture');

        return $provider;
    }

    private function insertValidPluginAndActivation(): void
    {
        $now = now()->utc();
        $digest = str_repeat('a', 64);
        $contentDigest = $this->packageContentSha256;
        DB::connection('plugin_runtime')->table('master_core_plugins')->insert($this->pluginRow('com.example.billing', 'example/master-core-plugin-billing', $digest, $contentDigest));
        $operationId = (string) \Illuminate\Support\Str::uuid();
        DB::connection('plugin_runtime')->table('master_core_plugin_operations')->insert([
            'operation_id' => $operationId, 'idempotency_key' => 'mysql-fixture-activation',
            'operation_type' => 'activate', 'plugin_id' => 'com.example.billing',
            'composer_package' => 'example/master-core-plugin-billing', 'package_version' => '1.0.0',
            'package_content_sha256' => $contentDigest, 'manifest_sha256' => $digest,
            'application_release_id' => 'release-fixture', 'request_fingerprint' => str_repeat('e', 64),
            'expected_generation' => 0, 'from_state' => 'inactive', 'to_state' => 'active', 'generation' => 1,
            'fencing_token' => 1, 'actor_type' => 'web_user', 'actor_id' => '42', 'result' => 'succeeded',
            'reason_code' => null, 'created_at' => $now, 'updated_at' => $now, 'completed_at' => $now,
        ]);
        DB::connection('plugin_runtime')->table('master_core_plugin_activations')->insert([
            'plugin_id' => 'com.example.billing', 'composer_package' => 'example/master-core-plugin-billing',
            'package_version' => '1.0.0', 'package_content_sha256' => $contentDigest, 'manifest_sha256' => $digest,
            'application_release_id' => 'release-fixture', 'state' => 'active', 'generation' => 1,
            'operation_id' => $operationId, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->catalog->add(new PluginDescriptor(
            new PluginManifest(1, 'com.example.billing', 'Billing', null, '1.0.0', '^1.0', [], [], [], null),
            'example/master-core-plugin-billing', '1.0.0', $this->packageRoot, $digest, [], $contentDigest,
        ));
    }

    private function pluginRow(string $pluginId, string $package, ?string $digest = null, ?string $contentDigest = null): array
    {
        $now = now()->utc();

        return [
            'plugin_id' => $pluginId, 'composer_package' => $package, 'package_version' => '1.0.0',
            'package_content_sha256' => $contentDigest ?? $this->packageContentSha256,
            'manifest_sha256' => $digest ?? str_repeat('a', 64), 'compatibility_status' => 'compatible',
            'validation_code' => null, 'created_at' => $now, 'updated_at' => $now,
        ];
    }

    private function assertUnavailable(callable $callback): void
    {
        try {
            $callback();
            self::fail('Expected a sanitized unavailable result.');
        } catch (ActivationStateUnavailableException $exception) {
            self::assertSame('Plugin activation state is unavailable; third-party plugins remain inactive.', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        } catch (Throwable $exception) {
            self::fail('Unexpected exception type: '.$exception::class);
        }
    }
}
