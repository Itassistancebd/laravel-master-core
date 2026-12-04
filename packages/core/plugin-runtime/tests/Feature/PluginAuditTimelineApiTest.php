<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Cache\RateLimiter;
use MasterCore\AuditLogs\Contracts\AuditLogger;
use MasterCore\AuditLogs\Models\AuditEvent;
use MasterCore\AuditLogs\Providers\AuditLogsServiceProvider;
use MasterCore\AuditLogs\Services\DatabaseAuditLogger;
use MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider;
use ReflectionClass;
use Tests\TestCase;

final class PluginAuditTimelineApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'master-core-audit-logs.table' => 'master_core_audit_events',
            'master-core-audit-logs.max_date_range_days' => 90,
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        $this->app['cache']->setDefaultDriver('array');
        $this->app->forgetInstance(RateLimiter::class);
        self::assertSame('sqlite', DB::connection()->getDriverName());
        self::assertSame(':memory:', DB::connection()->getDatabaseName());

        $migration = require base_path('packages/core/audit-logs/database/migrations/2026_11_16_000000_create_master_core_audit_events_table.php');
        $migration->up();

        $this->app->register(AuditLogsServiceProvider::class);
        $this->app->register(PluginRuntimeServiceProvider::class);
        $this->withoutMiddleware(\MasterCore\UserManagement\Http\Middleware\EnsureActiveUser::class);
    }

    public function test_timeline_reads_persisted_plugin_rows_scopes_by_plugin_and_paginates(): void
    {
        self::assertSame(
            realpath(base_path('packages/core/audit-logs/src/Services/DatabaseAuditLogger.php')),
            (new ReflectionClass(DatabaseAuditLogger::class))->getFileName(),
        );

        $anchor = now()->utc()->startOfMinute();
        for ($index = 0; $index < 12; $index++) {
            $this->record(
                $index % 2 === 0 ? 'plugin.installation.requested' : 'plugin.configuration.changed',
                'com.acme.crm',
                $anchor->copy()->subMinutes(12 - $index)->toIso8601String(),
            );
        }
        $this->record('plugin.installation.completed', 'com.other.billing');
        app(AuditLogger::class)->record(['event_name' => 'auth.login.succeeded']);

        self::assertSame(14, AuditEvent::query()->count());
        $row = AuditEvent::query()->where('metadata->plugin_id', 'com.acme.crm')->firstOrFail();
        self::assertSame('com.acme.crm', $row->metadata['plugin_id']);

        $this->allowTimeline();
        $firstPage = $this->getJson('/api/v1/plugins/com.acme.crm/audit-events?from='.now()->subDays(2)->toDateString().'&per_page=10')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.plugin_id', 'com.acme.crm')
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(10, 'data.events')
            ->assertJsonPath('data.events.0.event_name', 'plugin.configuration.changed')
            ->assertJsonPath('data.events.0.description', 'Plugin configuration changed')
            ->assertJsonPath('data.events.0.occurred_at', $anchor->copy()->subMinute()->toIso8601String());

        self::assertSame(
            ['id', 'event_name', 'description', 'category', 'outcome', 'source', 'occurred_at'],
            array_keys($firstPage->json('data.events.0')),
        );
        $firstPage->assertJsonMissingPath('data.events.0.metadata')
            ->assertJsonMissingPath('data.events.0.actor')
            ->assertJsonMissingPath('data.events.0.ip_address')
            ->assertJsonMissingPath('data.events.0.user_agent');

        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events?from='.now()->subDays(2)->toDateString().'&event_name=plugin.configuration.changed&outcome=succeeded')
            ->assertOk()
            ->assertJsonPath('meta.total', 6)
            ->assertJsonPath('data.events.0.event_name', 'plugin.configuration.changed');

        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events?from='.now()->subDays(2)->toDateString().'&per_page=10&page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 12)
            ->assertJsonCount(2, 'data.events');
    }

    public function test_empty_timeline_and_unavailable_audit_table_are_distinct(): void
    {
        $this->allowTimeline();

        $this->getJson('/api/v1/plugins/com.acme.missing/audit-events')
            ->assertOk()
            ->assertJsonPath('data.events', [])
            ->assertJsonPath('meta.total', 0);

        config(['master-core-audit-logs.table' => 'missing_audit_table']);
        $this->getJson('/api/v1/plugins/com.acme.missing/audit-events')
            ->assertStatus(503)
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_audit_timeline_unavailable']])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_endpoint_requires_authentication_and_both_management_and_audit_permissions(): void
    {
        $route = $this->app['router']->getRoutes()->getByName('master-core.plugins.audit-events');
        self::assertNotNull($route);
        self::assertContains('auth:sanctum', $route->gatherMiddleware());
        self::assertContains('can:view-plugin-management', $route->gatherMiddleware());
        self::assertContains('can:view-audit-logs', $route->gatherMiddleware());
        self::assertContains('throttle:30,1', $route->gatherMiddleware());

        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')->assertUnauthorized();

        $this->actingAs(new User, 'web');
        Gate::define('view-plugin-management', static fn (): bool => true);
        Gate::define('view-audit-logs', static fn (): bool => false);
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')->assertForbidden();

        Gate::define('view-plugin-management', static fn (): bool => false);
        Gate::define('view-audit-logs', static fn (): bool => true);
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events')->assertForbidden();
    }

    public function test_event_and_date_filters_reject_unrelated_or_oversized_queries(): void
    {
        $this->allowTimeline();

        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events?event_name=auth.login.succeeded')->assertUnprocessable();
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events?per_page=5')->assertUnprocessable();
        $this->getJson('/api/v1/plugins/com.acme.crm/audit-events?from='.now()->subDays(120)->toDateString().'&to='.now()->toDateString())
            ->assertUnprocessable();
    }

    private function allowTimeline(): void
    {
        Gate::define('view-plugin-management', static fn (): bool => true);
        Gate::define('view-audit-logs', static fn (): bool => true);
        $user = new User;
        $user->forceFill(['id' => 987654, 'is_active' => true]);
        $this->actingAs($user, 'web');
    }

    private function record(string $eventName, string $pluginId, ?string $occurredAt = null): void
    {
        $definition = app(\MasterCore\AuditLogs\Support\AuditEventCatalog::class)->definition($eventName);
        self::assertNotNull($definition);
        $metadata = ['plugin_id' => $pluginId];
        if (in_array('version', $definition['metadata'], true)) {
            $metadata['version'] = '1.2.0';
        }

        app(AuditLogger::class)->record([
            'event_name' => $eventName,
            'metadata' => $metadata,
            'occurred_at' => $occurredAt,
        ]);
    }
}
