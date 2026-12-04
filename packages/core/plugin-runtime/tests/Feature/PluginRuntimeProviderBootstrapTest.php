<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use MasterCore\PluginRuntime\Bootstrap\MetadataOnlyPluginRuntimeBootstrap;
use MasterCore\PluginRuntime\Bootstrap\PluginRuntimeBootstrapResult;
use MasterCore\PluginRuntime\Cache\RuntimeCacheConsistencyVerifier;
use MasterCore\PluginRuntime\Contracts\ActivationSnapshotProvider;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use Tests\TestCase;

final class PluginRuntimeProviderBootstrapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_provider_registers_lazy_services_and_stores_fail_closed_bootstrap_result(): void
    {
        self::assertTrue($this->app->isBooted());
        self::assertTrue($this->app->bound(PluginCatalog::class));
        self::assertTrue($this->app->bound(ActivationSnapshotProvider::class));
        self::assertTrue($this->app->bound(MetadataOnlyPluginRuntimeBootstrap::class));
        self::assertTrue($this->app->bound(RuntimeCacheConsistencyVerifier::class));
        self::assertTrue($this->app->bound(PluginRuntimeBootstrapResult::class));

        $result = $this->app->make(PluginRuntimeBootstrapResult::class);
        self::assertFalse($result->executionEnabled);
        self::assertFalse($result->cacheReady);
        self::assertSame('evidence_unavailable', $result->toSafeArray()['cache_assessment']);
        self::assertFalse($result->toSafeArray()['execution_enabled']);
        self::assertFalse($result->toSafeArray()['cache_ready']);

        $this->get('/')->assertOk();
    }
}
