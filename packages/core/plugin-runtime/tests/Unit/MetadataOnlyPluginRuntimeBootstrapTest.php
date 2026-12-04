<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Contracts\ActivationSnapshotProvider;
use MasterCore\PluginRuntime\Contracts\InvalidPluginPackageCatalog;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Data\ActivationSnapshot;
use MasterCore\PluginRuntime\Data\InvalidPluginPackage;
use MasterCore\PluginRuntime\Data\PackageAuthenticity;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\PluginManifest;
use MasterCore\PluginRuntime\Exceptions\ActivationStateUnavailableException;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleEligibilityResult;
use MasterCore\PluginRuntime\Operations\RuntimeOperationType;
use MasterCore\PluginRuntime\Bootstrap\MetadataOnlyPluginRuntimeBootstrap;
use MasterCore\PluginRuntime\Bootstrap\PluginRuntimeBootstrapStatus;
use MasterCore\PluginRuntime\Bootstrap\RuntimeSafeModePolicy;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use Tests\TestCase;

final class MetadataOnlyPluginRuntimeBootstrapTest extends TestCase
{
    public function test_safe_mode_prevents_catalog_snapshot_and_eligibility_access(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldNotReceive('invalidPackages');
        $catalog->shouldNotReceive('all');
        $snapshots->shouldNotReceive('snapshot');
        $eligibility->shouldNotReceive('verify');

        $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect('1');
        self::assertSame(PluginRuntimeBootstrapStatus::SafeMode, $result->status);
        self::assertFalse($result->executionEnabled);
    }

    public function test_missing_safe_mode_setting_fails_closed_for_plugin_runtime(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldNotReceive('all');
        $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect(null);
        self::assertSame(PluginRuntimeBootstrapStatus::Unavailable, $result->status);
        self::assertSame('safe_mode_setting_unavailable', $result->reasonCode);
    }

    public function test_empty_catalog_allows_normal_core_boot_without_snapshot_database_access(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
        $catalog->shouldReceive('all')->once()->andReturn([]);
        $snapshots->shouldNotReceive('snapshot');
        $eligibility->shouldNotReceive('verify');

        $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::NoPlugins, $result->status);
        self::assertSame('no_installed_plugins', $result->reasonCode);
        self::assertSame(0, $result->discoveredCount);
        self::assertFalse($result->executionEnabled);
    }

    public function test_invalid_package_classification_blocks_snapshot_loading(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([new InvalidPluginPackage(null, null, 'manifest_invalid')]);
        $catalog->shouldNotReceive('all');
        $snapshots->shouldNotReceive('snapshot');
        $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::Blocked, $result->status);
        self::assertSame('invalid_package_metadata', $result->reasonCode);
    }

    public function test_missing_trust_set_evidence_blocks_package_before_snapshot(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $descriptor = $this->descriptor(publisherTrust: 'unknown');
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
        $catalog->shouldReceive('all')->once()->andReturn([$descriptor]);
        $release = $this->release('release-1');
        $snapshots->shouldNotReceive('snapshot');
        $result = $this->bootstrap($catalog, $snapshots, $eligibility, $release)->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::Unavailable, $result->status);
        self::assertSame('publisher_trust_unavailable', $result->reasonCode);
    }

    public function test_invalid_manifest_evidence_blocks_bootstrap(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
        $catalog->shouldReceive('all')->once()->andReturn([$this->descriptor(manifestStatus: 'invalid')]);
        $snapshots->shouldNotReceive('snapshot');
        $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::Blocked, $result->status);
        self::assertSame('manifest_invalid', $result->reasonCode);
    }

    public function test_changed_manifest_or_package_bytes_fail_closed_before_snapshot(): void
    {
        foreach (['manifest_digest_mismatch', 'package_digest_mismatch'] as $expectedReason) {
            [$catalog, $snapshots, $eligibility] = $this->dependencies();
            $valid = $this->descriptor();
            $descriptor = new PluginDescriptor(
                $valid->manifest,
                $valid->composerPackage,
                $valid->composerVersion,
                $valid->packageRoot,
                $expectedReason === 'manifest_digest_mismatch' ? str_repeat('0', 64) : $valid->manifestSha256,
                $valid->packageMetadata,
                $valid->authenticity,
                $valid->dependencyStatus,
                $valid->dependencyIssues,
                $expectedReason === 'package_digest_mismatch' ? str_repeat('0', 64) : $valid->packageContentSha256,
            );
            $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
            $catalog->shouldReceive('all')->once()->andReturn([$descriptor]);
            $snapshots->shouldNotReceive('snapshot');
            $eligibility->shouldNotReceive('verify');

            $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect('0');
            self::assertSame(PluginRuntimeBootstrapStatus::Blocked, $result->status);
            self::assertSame($expectedReason, $result->reasonCode);
            self::assertFalse($result->executionEnabled);
            self::assertFalse($result->cacheReady);
        }
    }

    public function test_inconsistent_snapshot_row_blocks_metadata_assessment(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
        $catalog->shouldReceive('all')->once()->andReturn([$this->descriptor()]);
        $snapshots->shouldReceive('snapshot')->once()->andReturn(new ActivationSnapshot(7, [
            'com.example.metadata' => ['composer_package' => 'example/master-core-plugin-metadata', 'state' => 'active', 'generation' => 8],
        ]));
        $eligibility->shouldNotReceive('verify');

        $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::Blocked, $result->status);
        self::assertSame('runtime_snapshot_inconsistent', $result->reasonCode);
        self::assertFalse($result->executionEnabled);
        self::assertFalse($result->cacheReady);
    }

    public function test_unverified_release_blocks_nonempty_catalog(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
        $catalog->shouldReceive('all')->once()->andReturn([$this->descriptor()]);
        $snapshots->shouldNotReceive('snapshot');
        $result = $this->bootstrap($catalog, $snapshots, $eligibility, $this->release(null))->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::Unavailable, $result->status);
        self::assertSame('application_release_unverified', $result->reasonCode);
    }

    public function test_release_provider_failure_fails_closed_before_snapshot_without_leaking_diagnostics(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
        $catalog->shouldReceive('all')->once()->andReturn([$this->descriptor()]);
        $snapshots->shouldNotReceive('snapshot');
        $eligibility->shouldNotReceive('verify');
        $release = \Mockery::mock(VerifiedApplicationReleaseProvider::class);
        $release->shouldReceive('verifiedReleaseId')->once()->andThrow(new \RuntimeException('private release diagnostic'));

        $result = $this->bootstrap($catalog, $snapshots, $eligibility, $release)->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::Unavailable, $result->status);
        self::assertSame('application_release_unverified', $result->reasonCode);
        self::assertSame(1, $result->discoveredCount);
        self::assertFalse($result->executionEnabled);
        self::assertFalse($result->cacheReady);
        self::assertSame('evidence_unavailable', $result->toSafeArray()['cache_assessment']);
        self::assertStringNotContainsString('private release diagnostic', json_encode($result->toSafeArray(), JSON_THROW_ON_ERROR));
    }

    public function test_inactive_package_with_invalid_or_mismatched_version_is_blocked_before_snapshot(): void
    {
        foreach (['not-a-version', '2.0.0', str_repeat('1', 101)] as $version) {
            [$catalog, $snapshots, $eligibility] = $this->dependencies();
            $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
            $catalog->shouldReceive('all')->once()->andReturn([$this->descriptor(composerVersion: $version)]);
            $snapshots->shouldNotReceive('snapshot');
            $eligibility->shouldNotReceive('verify');

            $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect('0');
            self::assertSame(PluginRuntimeBootstrapStatus::Blocked, $result->status);
            self::assertSame('package_identity_invalid', $result->reasonCode);
            self::assertFalse($result->executionEnabled);
        }
    }

    public function test_inactive_package_with_matching_valid_version_remains_metadata_only(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
        $catalog->shouldReceive('all')->once()->andReturn([$this->descriptor()]);
        $snapshots->shouldReceive('snapshot')->once()->andReturn(new ActivationSnapshot(0, []));
        $eligibility->shouldNotReceive('verify');

        $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::MetadataVerified, $result->status);
        self::assertSame(0, $result->desiredActiveCount);
        self::assertFalse($result->executionEnabled);
        self::assertFalse($result->cacheReady);
    }

    public function test_runtime_snapshot_outage_fails_closed_without_plugin_execution(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
        $catalog->shouldReceive('all')->once()->andReturn([$this->descriptor()]);
        $snapshots->shouldReceive('snapshot')->once()->andThrow(ActivationStateUnavailableException::unavailable());
        $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::Unavailable, $result->status);
        self::assertSame('runtime_snapshot_unavailable', $result->reasonCode);
        self::assertFalse($result->executionEnabled);
        self::assertFalse($result->cacheReady);
    }

    public function test_unexpected_snapshot_failure_does_not_leak_or_poison_later_metadata_assessment(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $catalog->shouldReceive('invalidPackages')->twice()->andReturn([]);
        $catalog->shouldReceive('all')->twice()->andReturn([$this->descriptor()]);
        $snapshots->shouldReceive('snapshot')->once()->andThrow(new \RuntimeException('private connection diagnostic'));
        $snapshots->shouldReceive('snapshot')->once()->andReturn(new ActivationSnapshot(4, []));
        $eligibility->shouldNotReceive('verify');
        $bootstrap = $this->bootstrap($catalog, $snapshots, $eligibility);

        $failed = $bootstrap->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::Unavailable, $failed->status);
        self::assertSame('runtime_snapshot_unavailable', $failed->reasonCode);
        self::assertNull($failed->generation);
        self::assertSame(0, $failed->desiredActiveCount);
        self::assertFalse($failed->executionEnabled);
        self::assertFalse($failed->cacheReady);
        self::assertStringNotContainsString('private connection diagnostic', json_encode($failed->toSafeArray(), JSON_THROW_ON_ERROR));

        $recovered = $bootstrap->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::MetadataVerified, $recovered->status);
        self::assertSame(4, $recovered->generation);
        self::assertSame(0, $recovered->desiredActiveCount);
        self::assertFalse($recovered->executionEnabled);
        self::assertFalse($recovered->cacheReady);
    }

    public function test_active_identity_requires_eligibility_and_still_never_enables_execution(): void
    {
        [$catalog, $snapshots, $eligibility] = $this->dependencies();
        $descriptor = $this->descriptor();
        $catalog->shouldReceive('invalidPackages')->once()->andReturn([]);
        $catalog->shouldReceive('all')->once()->andReturn([$descriptor]);
        $catalog->shouldReceive('find')->with('com.example.metadata')->andReturn($descriptor);
        $snapshots->shouldReceive('snapshot')->once()->andReturn(new ActivationSnapshot(7, [
            'com.example.metadata' => ['composer_package' => 'example/master-core-plugin-metadata', 'state' => 'active', 'generation' => 7],
        ]));
        $eligibility->shouldReceive('verify')->once()->withArgs(fn ($request): bool => $request->type === RuntimeOperationType::Activate && $request->expectedGeneration === 7)
            ->andReturn(RuntimeLifecycleEligibilityResult::eligible());

        $result = $this->bootstrap($catalog, $snapshots, $eligibility)->inspect('0');
        self::assertSame(PluginRuntimeBootstrapStatus::MetadataVerified, $result->status);
        self::assertSame(1, $result->desiredActiveCount);
        self::assertFalse($result->executionEnabled);
        self::assertFalse($result->cacheReady);
    }

    private function dependencies(): array
    {
        return [
            \Mockery::mock(PluginCatalog::class, InvalidPluginPackageCatalog::class),
            \Mockery::mock(ActivationSnapshotProvider::class),
            \Mockery::mock(RuntimeLifecycleEligibilityVerifier::class),
        ];
    }

    private function bootstrap(PluginCatalog $catalog, ActivationSnapshotProvider $snapshots, RuntimeLifecycleEligibilityVerifier $eligibility, ?VerifiedApplicationReleaseProvider $release = null): MetadataOnlyPluginRuntimeBootstrap
    {
        return new MetadataOnlyPluginRuntimeBootstrap($catalog, $snapshots, $release ?? $this->release('release-1'), $eligibility,
            new CanonicalPackageContentHasher, new RuntimeSafeModePolicy);
    }

    private function release(?string $id): VerifiedApplicationReleaseProvider
    {
        return new class($id) implements VerifiedApplicationReleaseProvider {
            public function __construct(private ?string $id) {}
            public function verifiedReleaseId(): ?string { return $this->id; }
        };
    }

    private function descriptor(string $publisherTrust = 'trusted', string $manifestStatus = 'valid', string $composerVersion = '1.0.0'): PluginDescriptor
    {
        $root = __DIR__.'/../Fixtures/metadata-package';
        $bytes = file_get_contents($root.'/plugin.json');
        $contentHash = (new CanonicalPackageContentHasher)->hash($root);
        return new PluginDescriptor(
            new PluginManifest(1, 'com.example.metadata', 'Metadata Fixture', null, '1.0.0', '^1.0', [], [], [], null),
            'example/master-core-plugin-metadata', $composerVersion, $root, hash('sha256', $bytes), ['format' => 'test'],
            new PackageAuthenticity('yes', $manifestStatus, 'yes', 'valid', 'yes', 'publisher-1', 'key-1', $publisherTrust, null, 'trust_verified_pending_other_gates'),
            'satisfied', [], $contentHash,
        );
    }
}
