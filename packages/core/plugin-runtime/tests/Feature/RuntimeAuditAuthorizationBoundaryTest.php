<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use MasterCore\PluginRuntime\Http\Controllers\RuntimeLifecycleAuditController;
use MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider;
use MasterCore\RolesPermissions\Providers\RolesPermissionsServiceProvider;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class RuntimeAuditAuthorizationBoundaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['master-core-roles-permissions.gate_mode' => 'compatibility']);
        config(['cache.default' => 'array']);
        $this->app->register(RolesPermissionsServiceProvider::class);
        $this->app->register(PluginRuntimeServiceProvider::class);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->withoutMiddleware(\MasterCore\UserManagement\Http\Middleware\EnsureActiveUser::class);
    }

    public function test_api_denies_missing_explicit_permission_even_if_a_host_gate_grants_it(): void
    {
        $this->assertRuntimeAuditRouteContract();
        $this->replaceDatabaseWithPermissionResult(false);

        Gate::define('view-plugin-management', static fn (): bool => true);
        Gate::define('view-plugin-runtime-audit', static fn (): bool => true);

        $this->actingAs($this->activeUser(501), 'sanctum')
            ->getJson('/api/v1/plugins/com.acme.crm/runtime-audit-events')
            ->assertForbidden();
    }

    public function test_api_denies_when_plugin_management_permission_is_missing(): void
    {
        $this->assertRuntimeAuditRouteContract();
        $this->replaceDatabaseWithPermissionResult(true, queryPermission: false);

        Gate::define('view-plugin-management', static fn (): bool => false);

        $this->actingAs($this->activeUser(503), 'sanctum')
            ->getJson('/api/v1/plugins/com.acme.crm/runtime-audit-events')
            ->assertForbidden();
    }

    public function test_api_requires_authentication_before_evaluating_runtime_audit_permissions(): void
    {
        $this->assertRuntimeAuditRouteContract();

        $this->getJson('/api/v1/plugins/com.acme.crm/runtime-audit-events')
            ->assertUnauthorized();
    }

    public function test_api_reaches_the_read_path_only_after_both_permissions_pass(): void
    {
        $this->assertRuntimeAuditRouteContract();
        $this->replaceDatabaseWithPermissionResult(true, queryPermission: true, reachController: true);
        $this->app->instance(RuntimeLifecycleAuditController::class, new RuntimeLifecycleAuditController(
            $this->app->make(DatabaseManager::class),
        ));

        Gate::define('view-plugin-management', static fn (): bool => true);

        // The fake connection throws before any database access. A 503 here proves
        // authentication and both permission gates passed and reached the controller.
        $this->actingAs($this->activeUser(502), 'sanctum')
            ->getJson('/api/v1/plugins/com.acme.crm/runtime-audit-events')
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'runtime_audit_unavailable');
    }

    private function assertRuntimeAuditRouteContract(): void
    {
        $route = $this->app['router']->getRoutes()->getByName('master-core.plugins.runtime-audit-events');
        self::assertNotNull($route);
        self::assertContains('auth:sanctum', $route->gatherMiddleware());
        self::assertContains('can:view-plugin-management', $route->gatherMiddleware());
        self::assertContains('can:view-plugin-runtime-audit', $route->gatherMiddleware());
    }

    private function replaceDatabaseWithPermissionResult(
        bool $hasExplicitPermission,
        bool $queryPermission = true,
        bool $reachController = false,
    ): void {
        $database = Mockery::mock(DatabaseManager::class);
        if ($queryPermission) {
            $query = Mockery::mock(Builder::class);
            $query->shouldReceive('join')->andReturnSelf();
            $query->shouldReceive('where')->andReturnSelf();
            $query->shouldReceive('exists')->once()->andReturn($hasExplicitPermission);
            $database->shouldReceive('table')->once()
                ->with('master_core_model_has_roles as assignments')
                ->andReturn($query);
        } else {
            $database->shouldNotReceive('table');
        }
        if ($reachController) {
            $database->shouldReceive('connection')->with('plugin_runtime')->once()
                ->andThrow(new RuntimeException('database access blocked in this test'));
        } else {
            $database->shouldNotReceive('connection');
        }

        $this->app->instance('db', $database);
        $this->app->instance(DatabaseManager::class, $database);
        DB::clearResolvedInstance('db');
    }

    private function activeUser(int $id): User
    {
        $user = new User;
        $user->forceFill(['id' => $id, 'is_active' => true]);

        return $user;
    }
}
