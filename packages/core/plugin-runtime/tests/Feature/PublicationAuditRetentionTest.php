<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use MasterCore\PluginRuntime\Tests\Fixtures\PluginPublicationTestSchema;
use Tests\TestCase;

final class PublicationAuditRetentionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['config']->set('database.connections.sqlite', [
            ...config('database.connections.sqlite'),
            'driver' => 'sqlite',
            'database' => ':memory:',
            'url' => null,
        ]);
        $this->app['db']->purge('sqlite');
        $this->app['db']->setDefaultConnection('sqlite');
        $connection = DB::connection('sqlite');
        self::assertSame('sqlite', $connection->getDriverName());
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        PluginPublicationTestSchema::create($connection);
    }

    public function test_expired_publication_events_are_retained_while_other_events_follow_policy(): void
    {
        config([
            'master-core-audit-logs.retention.purge_enabled' => true,
            'master-core-audit-logs.retention.policy_approved' => true,
            'master-core-audit-logs.retention.period_days' => 30,
        ]);
        $occurredAt = now()->utc()->subDays(40)->format('Y-m-d H:i:s');
        $connection = DB::connection('sqlite');
        foreach ([
            'plugin.publication.submitted',
            'plugin.publication.approved',
            'plugin.publication.rejected',
            'plugin.publication.revoked',
            'plugin.publication.review_started',
        ] as $index => $event) {
            $connection->table('master_core_audit_events')->insert([
                'id' => str_pad((string) ($index + 1), 26, '0', STR_PAD_LEFT),
                'event_name' => $event,
                'category' => 'plugin_publication',
                'outcome' => 'succeeded',
                'source' => 'system',
                'occurred_at' => $occurredAt,
            ]);
        }
        $connection->table('master_core_audit_events')->insert([
            'id' => str_repeat('9', 26),
            'event_name' => 'auth.login.succeeded',
            'category' => 'authentication',
            'outcome' => 'succeeded',
            'source' => 'system',
            'occurred_at' => $occurredAt,
        ]);

        self::assertSame(0, Artisan::call('master-core:audit-logs:purge-expired'));
        self::assertSame(5, $connection->table('master_core_audit_events')->where('category', 'plugin_publication')->count());
        self::assertSame(0, $connection->table('master_core_audit_events')->where('event_name', 'auth.login.succeeded')->count());
    }
}
