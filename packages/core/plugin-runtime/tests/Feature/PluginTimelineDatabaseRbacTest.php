<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use App\Models\User;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use MasterCore\AuditLogs\Contracts\AuditLogger;
use MasterCore\AuditLogs\Providers\AuditLogsServiceProvider;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\PublicationRepository;
use MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider;
use MasterCore\RolesPermissions\Models\Permission;
use MasterCore\RolesPermissions\Models\Role;
use MasterCore\RolesPermissions\Providers\RolesPermissionsServiceProvider;
use Tests\TestCase;

final class PluginTimelineDatabaseRbacTest extends TestCase
{
    private int $userId = 42000;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
            'master-core-audit-logs.table' => 'master_core_audit_events',
            'master-core-roles-permissions.gate_mode' => 'compatibility',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        $this->app['cache']->setDefaultDriver('array');
        $this->app->forgetInstance(RateLimiter::class);
        self::assertSame('sqlite', DB::connection()->getDriverName());
        self::assertSame(':memory:', DB::connection()->getDatabaseName());

        // Use only the existing package schema definitions in this disposable connection.
        (require base_path('packages/core/roles-permissions/database/migrations/2026_11_16_000000_create_master_core_roles_permissions_tables.php'))->up();
        (require base_path('packages/core/roles-permissions/database/migrations/2026_11_21_000000_add_soft_deletes_to_master_core_roles.php'))->up();
        (require base_path('packages/core/audit-logs/database/migrations/2026_11_16_000000_create_master_core_audit_events_table.php'))->up();

        $this->app->register(RolesPermissionsServiceProvider::class);
        $this->app->register(AuditLogsServiceProvider::class);
        $this->app->register(PluginRuntimeServiceProvider::class);
        // Keep RBAC assertions independent of the host's ignored local package-store directory.
        $this->app->instance(PluginCatalog::class, new class implements PluginCatalog
        {
            public function all(): array { return []; }
            public function find(string $pluginId): ?\MasterCore\PluginRuntime\Data\PluginDescriptor { return null; }
        });
        $this->withoutMiddleware(\MasterCore\UserManagement\Http\Middleware\EnsureActiveUser::class);
    }

    public function test_authentication_and_each_required_permission_are_enforced_from_database_assignments(): void
    {
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')->assertUnauthorized();

        $pluginOnly = $this->userWithPermissions(['view-plugin-management']);
        $this->actingAs($pluginOnly, 'sanctum');
        // The empty catalog's 200 proves authorization passed and the catalog read is available.
        $this->getJson('/api/v1/plugins')->assertOk()->assertJsonPath('data.plugins', []);
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')->assertForbidden();

        $auditOnly = $this->userWithPermissions(['view-audit-logs']);
        $this->actingAs($auditOnly, 'sanctum');
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')->assertForbidden();

        $neither = $this->userWithPermissions([]);
        $this->actingAs($neither, 'sanctum');
        self::assertFalse(Gate::forUser($neither)->allows('view-plugin-management'));
        $this->getJson('/api/v1/plugins')->assertForbidden();
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')->assertForbidden();

        $unrelated = $this->userWithPermissions(['view-users', 'view-roles']);
        $this->actingAs($unrelated, 'sanctum');
        $this->getJson('/api/v1/plugins')->assertForbidden();
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')->assertForbidden();

        $both = $this->userWithPermissions(['view-plugin-management', 'view-audit-logs']);
        $this->actingAs($both, 'sanctum');
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')
            ->assertOk()
            ->assertJsonPath('data.plugin_id', 'com.acme.crm')
            ->assertJsonPath('data.events', []);
    }

    public function test_timeline_returns_only_records_for_the_requested_plugin(): void
    {
        $this->actingAs($this->userWithPermissions(['view-plugin-management', 'view-audit-logs']), 'sanctum');
        $this->record('com.acme.crm');
        $this->record('com.other.billing');

        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.events.0.event_name', 'plugin.installation.requested');
    }

    public function test_installation_and_configuration_routes_require_their_database_permissions(): void
    {
        $this->actingAs($this->userWithPermissions([]), 'sanctum');
        $this->postJson('/api/v1/plugins/com.acme.crm/install', ['version' => 'not-a-version'])->assertForbidden();
        $this->putJson('/api/v1/plugins/com.acme.crm/configuration', [])->assertForbidden();

        $installer = $this->userWithPermissions(['manage-plugin-installations']);
        $this->actingAs($installer, 'sanctum');
        self::assertTrue(Gate::forUser($installer)->allows('manage-plugin-installations'));
        $this->postJson('/api/v1/plugins/com.acme.crm/install', ['version' => 'not-a-version'])->assertUnprocessable();

        $configManager = $this->userWithPermissions(['manage-plugin-configuration']);
        $this->actingAs($configManager, 'sanctum');
        self::assertTrue(Gate::forUser($configManager)->allows('manage-plugin-configuration'));
        $this->putJson('/api/v1/plugins/com.acme.crm/configuration', [])->assertNotFound();
    }

    public function test_publication_timeline_permissions_use_persisted_assignments_without_automatic_grants(): void
    {
        $repository = \Mockery::mock(PublicationRepository::class);
        $repository->shouldReceive('list')->once()->with(null, null, 1, 20)->andReturn(['submissions' => [], 'total' => 0]);
        $this->app->instance(PublicationRepository::class, $repository);

        $publicationOnly = $this->userWithPermissions(['view-plugin-management', 'view-plugin-publications', 'view-plugin-publication-history']);
        $this->actingAs($publicationOnly, 'sanctum');
        self::assertTrue(Gate::forUser($publicationOnly)->allows('view-plugin-publications'));
        self::assertTrue(Gate::forUser($publicationOnly)->allows('view-plugin-publication-history'));
        $this->getJson('/api/v1/plugins/publications')->assertOk()->assertJsonPath('data.submissions', []);

        $missingHistory = $this->userWithPermissions(['view-plugin-management', 'view-plugin-publications']);
        $this->actingAs($missingHistory, 'sanctum');
        $this->getJson('/api/v1/plugins/publications')->assertForbidden();

        $missingManagement = $this->userWithPermissions(['view-plugin-publications', 'view-plugin-publication-history']);
        $this->actingAs($missingManagement, 'sanctum');
        $this->getJson('/api/v1/plugins/publications')->assertForbidden();

        $unrelated = $this->userWithPermissions(['view-users', 'view-roles']);
        $this->actingAs($unrelated, 'sanctum');
        $this->getJson('/api/v1/plugins/publications')->assertForbidden();
    }

    public function test_existing_core_super_admin_role_grants_registered_plugin_abilities(): void
    {
        $user = $this->newUser();
        $role = new Role;
        $role->forceFill([
            'name' => 'Core Super Admin',
            'role_key' => 'core-super-admin',
            'guard_name' => 'web',
            'is_system' => true,
        ])->save();
        $role->hostUsers()->attach($user->getKey());

        $this->actingAs($user, 'sanctum');
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')->assertOk();
        $this->postJson('/api/v1/plugins/com.acme.crm/install', ['version' => 'not-a-version'])->assertUnprocessable();
    }

    private function userWithPermissions(array $abilities): User
    {
        $user = $this->newUser();
        if ($abilities === []) {
            return $user;
        }

        $role = new Role;
        $role->forceFill([
            'name' => 'Fixture '.$this->userId,
            'role_key' => 'fixture-'.$this->userId,
            'guard_name' => 'web',
            'is_system' => false,
        ])->save();

        foreach ($abilities as $ability) {
            $permission = Permission::query()->where('name', $ability)->where('guard_name', 'web')->first();
            if ($permission === null) {
                $permission = new Permission;
                $permission->forceFill([
                    'name' => $ability,
                    'guard_name' => 'web',
                    'group_name' => 'Test fixture',
                    'is_system' => true,
                ])->save();
            }
            $role->permissions()->attach($permission->getKey());
        }
        $role->hostUsers()->attach($user->getKey());

        return $user;
    }

    private function newUser(): User
    {
        $user = new User;
        $user->forceFill(['id' => ++$this->userId, 'is_active' => true]);

        return $user;
    }

    private function record(string $pluginId): void
    {
        app(AuditLogger::class)->record([
            'event_name' => 'plugin.installation.requested',
            'metadata' => ['plugin_id' => $pluginId, 'version' => '1.2.0'],
        ]);
    }
}
