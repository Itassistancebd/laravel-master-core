<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Contracts\ActivationSnapshotProvider;
use MasterCore\PluginRuntime\Contracts\InvalidPluginPackageCatalog;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Bootstrap\MetadataOnlyPluginRuntimeBootstrap;
use MasterCore\PluginRuntime\Bootstrap\RuntimeSafeModePolicy;
use MasterCore\PluginRuntime\Console\RuntimeStatusCommand;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

final class RuntimeStatusCommandTest extends TestCase
{
    public function test_runtime_status_command_reports_read_only_empty_core_status(): void
    {
        $catalog = \Mockery::mock(PluginCatalog::class, InvalidPluginPackageCatalog::class);
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
        $catalog->shouldReceive('all')->once()->andReturn([]);
        $snapshots = \Mockery::mock(ActivationSnapshotProvider::class);
        $snapshots->shouldNotReceive('snapshot');
        $release = \Mockery::mock(VerifiedApplicationReleaseProvider::class);
        $release->shouldNotReceive('verifiedReleaseId');
        $eligibility = \Mockery::mock(RuntimeLifecycleEligibilityVerifier::class);
        $eligibility->shouldNotReceive('verify');
        $bootstrap = new MetadataOnlyPluginRuntimeBootstrap($catalog, $snapshots, $release, $eligibility,
            new CanonicalPackageContentHasher, new RuntimeSafeModePolicy);
        $previous = getenv('MASTER_CORE_PLUGIN_SAFE_MODE');
        putenv('MASTER_CORE_PLUGIN_SAFE_MODE=0');

        try {
            $command = new RuntimeStatusCommand($bootstrap);
            $command->setLaravel(app());
            $tester = new CommandTester($command);
            $exit = $tester->execute([]);
            self::assertSame(0, $exit);
            self::assertStringContainsString('"status":"no_plugins"', $tester->getDisplay());
            self::assertStringContainsString('"safe_mode":"disabled"', $tester->getDisplay());
            self::assertStringContainsString('"operation_status":"not_assessed"', $tester->getDisplay());
            self::assertStringContainsString('"lease_status":"not_assessed"', $tester->getDisplay());
            self::assertStringContainsString('"recovery_status":"evidence_unavailable"', $tester->getDisplay());
            self::assertStringContainsString('"cache_assessment":"evidence_unavailable"', $tester->getDisplay());
            self::assertStringContainsString('"execution_enabled":false', $tester->getDisplay());
        } finally {
            putenv($previous === false ? 'MASTER_CORE_PLUGIN_SAFE_MODE' : 'MASTER_CORE_PLUGIN_SAFE_MODE='.$previous);
        }
    }

    public function test_runtime_status_dependency_failure_returns_complete_fail_closed_status(): void
    {
        $catalog = \Mockery::mock(PluginCatalog::class, InvalidPluginPackageCatalog::class);
        $catalog->shouldReceive('invalidPackages')->once()->andThrow(new \RuntimeException('private diagnostic'));
        $snapshots = \Mockery::mock(ActivationSnapshotProvider::class);
        $snapshots->shouldNotReceive('snapshot');
        $release = \Mockery::mock(VerifiedApplicationReleaseProvider::class);
        $release->shouldNotReceive('verifiedReleaseId');
        $eligibility = \Mockery::mock(RuntimeLifecycleEligibilityVerifier::class);
        $eligibility->shouldNotReceive('verify');
        $bootstrap = new MetadataOnlyPluginRuntimeBootstrap($catalog, $snapshots, $release, $eligibility,
            new CanonicalPackageContentHasher, new RuntimeSafeModePolicy);
        $previous = getenv('MASTER_CORE_PLUGIN_SAFE_MODE');
        putenv('MASTER_CORE_PLUGIN_SAFE_MODE=0');

        try {
            $command = new RuntimeStatusCommand($bootstrap);
            $command->setLaravel(app());
            $tester = new CommandTester($command);
            self::assertSame(1, $tester->execute([]));

            $status = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('unavailable', $status['status']);
            self::assertSame('package_catalog_unavailable', $status['reason']);
            self::assertSame('evidence_unavailable', $status['cache_assessment']);
            self::assertFalse($status['execution_enabled']);
            self::assertFalse($status['cache_ready']);
            self::assertStringNotContainsString('private diagnostic', $tester->getDisplay());
        } finally {
            putenv($previous === false ? 'MASTER_CORE_PLUGIN_SAFE_MODE' : 'MASTER_CORE_PLUGIN_SAFE_MODE='.$previous);
        }
    }

    public function test_safe_mode_and_unavailable_setting_return_stable_fail_closed_status(): void
    {
        $catalog = \Mockery::mock(PluginCatalog::class, InvalidPluginPackageCatalog::class);
        $catalog->shouldNotReceive('invalidPackages');
        $catalog->shouldNotReceive('all');
        $snapshots = \Mockery::mock(ActivationSnapshotProvider::class);
        $snapshots->shouldNotReceive('snapshot');
        $release = \Mockery::mock(VerifiedApplicationReleaseProvider::class);
        $release->shouldNotReceive('verifiedReleaseId');
        $eligibility = \Mockery::mock(RuntimeLifecycleEligibilityVerifier::class);
        $eligibility->shouldNotReceive('verify');
        $bootstrap = new MetadataOnlyPluginRuntimeBootstrap($catalog, $snapshots, $release, $eligibility,
            new CanonicalPackageContentHasher, new RuntimeSafeModePolicy);
        $previous = getenv('MASTER_CORE_PLUGIN_SAFE_MODE');

        try {
            foreach ([
                ['value' => '1', 'status' => 'safe_mode', 'reason' => 'safe_mode_enabled', 'safe_mode' => 'enabled'],
                ['value' => 'unsupported', 'status' => 'unavailable', 'reason' => 'safe_mode_setting_unavailable', 'safe_mode' => 'unavailable'],
            ] as $case) {
                putenv('MASTER_CORE_PLUGIN_SAFE_MODE='.$case['value']);
                $command = new RuntimeStatusCommand($bootstrap);
                $command->setLaravel(app());
                $tester = new CommandTester($command);
                self::assertSame(1, $tester->execute([]));

                $status = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
                self::assertSame($case['status'], $status['status']);
                self::assertSame($case['reason'], $status['reason']);
                self::assertSame($case['safe_mode'], $status['safe_mode']);
                self::assertSame('not_assessed', $status['operation_status']);
                self::assertSame('evidence_unavailable', $status['cache_assessment']);
                self::assertFalse($status['execution_enabled']);
                self::assertFalse($status['cache_ready']);
            }
        } finally {
            putenv($previous === false ? 'MASTER_CORE_PLUGIN_SAFE_MODE' : 'MASTER_CORE_PLUGIN_SAFE_MODE='.$previous);
        }
    }
}
