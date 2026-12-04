<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use MasterCore\AuditLogs\Services\DatabaseAuditLogger;
use MasterCore\AuditLogs\Support\AuditEventCatalog;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Schema;
use MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider;
use Tests\TestCase;

final class RuntimeLifecycleAuditApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.plugin_runtime' => [...config('database.connections.sqlite'), 'database' => ':memory:']]);
        config(['cache.default' => 'array']);
        $this->app['cache']->setDefaultDriver('array');
        $this->app->forgetInstance(RateLimiter::class);
        app('db')->purge('plugin_runtime');
        Schema::create('master_core_roles', static function (Blueprint $table): void {
            $table->id(); $table->string('role_key'); $table->string('guard_name');
        });
        Schema::create('master_core_permissions', static function (Blueprint $table): void {
            $table->id(); $table->string('name'); $table->string('guard_name');
        });
        Schema::create('master_core_role_has_permissions', static function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id'); $table->unsignedBigInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });
        Schema::create('master_core_model_has_roles', static function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id'); $table->string('model_type'); $table->string('model_id');
            $table->primary(['role_id', 'model_type', 'model_id']);
        });
        $this->app->register(PluginRuntimeServiceProvider::class);
        $this->withoutMiddleware(\MasterCore\UserManagement\Http\Middleware\EnsureActiveUser::class);
    }

    public function test_permission_and_safe_projection(): void
    {
        $path = '/api/v1/plugins/com.acme.crm/runtime-audit-events';
        $route = $this->app['router']->getRoutes()->getByName('master-core.plugins.runtime-audit-events');
        self::assertNotNull($route);
        self::assertContains('auth:sanctum', $route->gatherMiddleware());
        self::assertContains('can:view-plugin-management', $route->gatherMiddleware());
        self::assertContains('can:view-plugin-runtime-audit', $route->gatherMiddleware());
        $this->getJson($path)->assertUnauthorized();

        $user = new User;
        $user->forceFill(['id' => 987654, 'is_active' => true]);
        $this->actingAs($user, 'web');
        $this->grantRuntimePermission($user, 'view-plugin-management');
        $this->getJson($path)->assertForbidden();

        Schema::connection('plugin_runtime')->create('master_core_plugin_runtime_audit_events', static function (Blueprint $table): void {
            $table->char('id', 26)->primary(); $table->char('operation_id', 36); $table->string('event_name');
            $table->string('category'); $table->string('outcome'); $table->string('plugin_id');
            $table->string('release_id')->nullable(); $table->unsignedBigInteger('expected_generation')->nullable();
            $table->unsignedBigInteger('observed_generation')->nullable(); $table->unsignedBigInteger('fencing_token')->nullable();
            $table->string('reason_code')->nullable(); $table->string('actor_id'); $table->json('metadata');
            $table->dateTime('occurred_at');
        });
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->insert([
            'id' => '01J00000000000000000000000', 'operation_id' => '12345678-1234-4234-8234-123456789abc',
            'event_name' => 'plugin.activation', 'category' => 'plugin_runtime', 'outcome' => 'succeeded',
            'plugin_id' => 'com.acme.crm', 'release_id' => 'release-1', 'expected_generation' => 0,
            'observed_generation' => 1, 'fencing_token' => 2, 'reason_code' => null, 'actor_id' => 'secret-actor',
            'metadata' => '{"secret":"never return"}', 'occurred_at' => now()->utc(),
        ]);
        $this->grantRuntimePermission($user, 'view-plugin-runtime-audit');
        $response = $this->getJson($path)->assertOk()->assertJsonPath('meta.total', 1);
        $response->assertJsonMissingPath('data.events.0.metadata')->assertJsonMissingPath('data.events.0.actor_id');
        $this->getJson($path.'?event_name=auth.login.succeeded')->assertUnprocessable();
        $this->getJson($path.'?per_page=1000')->assertUnprocessable();
        $this->getJson($path.'?from='.now()->subDays(120)->toDateString())->assertUnprocessable();
        $this->putJson($path, ['outcome' => 'failed'])->assertStatus(405);
        $this->deleteJson($path)->assertStatus(405);
    }

    public function test_production_logger_writes_only_to_dedicated_table_on_exact_runtime_pdo(): void
    {
        Schema::connection('plugin_runtime')->create('master_core_plugin_runtime_audit_events', static function (Blueprint $table): void {
            $table->char('id', 26)->primary(); $table->char('operation_id', 36); $table->string('event_name');
            $table->string('category'); $table->string('outcome'); $table->string('result');
            $table->string('plugin_id'); $table->string('composer_package'); $table->string('release_id')->nullable();
            $table->unsignedBigInteger('expected_generation')->nullable(); $table->unsignedBigInteger('observed_generation')->nullable();
            $table->unsignedBigInteger('fencing_token')->nullable(); $table->string('actor_type'); $table->string('actor_id');
            $table->string('reason_code')->nullable(); $table->json('metadata'); $table->dateTime('occurred_at'); $table->dateTime('created_at');
        });
        $user = new User;
        $user->forceFill(['id' => 42, 'is_active' => true]);
        $this->actingAs($user, 'web');
        Route::get('/_runtime-audit-storage-test', static function () {
            $connection = DB::connection('plugin_runtime');
            $connection->transaction(static function () use ($connection): void {
                $logger = new DatabaseAuditLogger(new AuditEventCatalog, app('db'));
                $event = [
                    'event_name' => 'plugin.activation', 'outcome' => 'succeeded',
                    'metadata' => [
                        'plugin_id' => 'com.acme.crm', 'composer_package' => 'acme/crm',
                        'operation_id' => '12345678-1234-4234-8234-123456789abc', 'release_id' => 'release-1',
                        'actor_type' => 'web_user', 'actor_id' => '42', 'expected_generation' => 0,
                        'observed_generation' => 1, 'fence' => 2, 'result' => 'success',
                    ],
                ];
                try {
                    $logger->recordRuntimeOn($connection, new \PDO('sqlite::memory:'), $event);
                    throw new \LogicException('Mismatched PDO was accepted.');
                } catch (ValidationException) {
                    // The active writer PDO is the only accepted audit connection.
                }
                $logger->recordRuntimeOn($connection, $connection->getPdo(), $event);
            });
            return response()->noContent();
        });
        $this->get('/_runtime-audit-storage-test')->assertNoContent();
        $row = DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->first();
        self::assertNotNull($row);
        self::assertSame('12345678-1234-4234-8234-123456789abc', $row->operation_id);
        self::assertSame(1, (int) $row->observed_generation);
        self::assertSame(2, (int) $row->fencing_token);
        self::assertSame('42', $row->actor_id);
        self::assertSame('success', $row->result);
    }

    public function test_authorized_read_fails_closed_when_dedicated_table_is_missing(): void
    {
        $user = new User;
        $user->forceFill(['id' => 987655, 'is_active' => true]);
        $this->actingAs($user, 'web');
        $this->grantRuntimePermission($user, 'view-plugin-management');
        $this->grantRuntimePermission($user, 'view-plugin-runtime-audit');
        $this->getJson('/api/v1/plugins/com.acme.crm/runtime-audit-events')
            ->assertStatus(503)->assertJsonPath('error.code', 'runtime_audit_unavailable');
    }

    private function grantRuntimePermission(User $user, string $permission): void
    {
        DB::table('master_core_roles')->insertOrIgnore(['id' => 1, 'role_key' => 'audit-test', 'guard_name' => 'web']);
        $permissionId = DB::table('master_core_permissions')->where('name', $permission)->value('id');
        if ($permissionId === null) {
            $permissionId = DB::table('master_core_permissions')->insertGetId(['name' => $permission, 'guard_name' => 'web']);
        }
        DB::table('master_core_role_has_permissions')->insertOrIgnore(['role_id' => 1, 'permission_id' => $permissionId]);
        DB::table('master_core_model_has_roles')->insertOrIgnore([
            'role_id' => 1,
            'model_type' => $user->getMorphClass(),
            'model_id' => (string) $user->getAuthIdentifier(),
        ]);
    }
}
