<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Contracts\InvalidPluginPackageCatalog;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\PublicationRepository;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Installation\PluginInstallationInventory;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Operations\DatabaseRuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleRequest;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleEligibilityStatus;
use MasterCore\PluginRuntime\Operations\RuntimeOperationType;
use MasterCore\PluginRuntime\Publication\PublicationEligibilityService;
use MasterCore\PluginRuntime\Publication\PublicationPackageFactsFactory;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use MasterCore\PluginRuntime\Trust\PackageSignatureVerifier;
use MasterCore\PluginRuntime\Trust\UnavailablePublisherTrustStore;
use Tests\TestCase;

final class DatabaseRuntimeLifecycleEligibilityVerifierTest extends TestCase
{
    public function test_unimplemented_lifecycle_semantics_return_typed_unavailable_result(): void
    {
        $verifier = $this->verifier('release-1');
        $result = $verifier->verify($this->request(RuntimeOperationType::Upgrade));
        self::assertSame(RuntimeLifecycleEligibilityStatus::Unavailable, $result->status);
        self::assertSame('operation_semantics_unavailable', $result->reasonCode);
    }

    public function test_install_upgrade_rollback_uninstall_and_recovery_remain_typed_fail_closed(): void
    {
        $verifier = $this->verifier('release-1');
        foreach ([RuntimeOperationType::Install, RuntimeOperationType::Upgrade, RuntimeOperationType::Rollback, RuntimeOperationType::Uninstall] as $type) {
            $result = $verifier->verify($this->request($type));
            self::assertSame(RuntimeLifecycleEligibilityStatus::Unavailable, $result->status);
            self::assertSame('operation_semantics_unavailable', $result->reasonCode);
        }
        $recovery = $verifier->verify($this->request(RuntimeOperationType::Recovery));
        self::assertSame(RuntimeLifecycleEligibilityStatus::Unavailable, $recovery->status);
        self::assertSame('recovery_evidence_unavailable', $recovery->reasonCode);
    }

    public function test_release_identity_mismatch_is_rejected_before_package_or_database_access(): void
    {
        $catalog = \Mockery::mock(PluginCatalog::class, InvalidPluginPackageCatalog::class);
        $catalog->shouldNotReceive('find');
        $catalog->shouldNotReceive('invalidPackages');
        $verifier = $this->verifier('release-other', $catalog);
        $result = $verifier->verify($this->request(RuntimeOperationType::Activate));
        self::assertSame(RuntimeLifecycleEligibilityStatus::Rejected, $result->status);
        self::assertSame('application_release_mismatch', $result->reasonCode);
    }

    private function verifier(string $releaseId, ?PluginCatalog $catalog = null): DatabaseRuntimeLifecycleEligibilityVerifier
    {
        $catalog ??= \Mockery::mock(PluginCatalog::class, InvalidPluginPackageCatalog::class);
        $publication = new PublicationEligibilityService(
            \Mockery::mock(PublicationRepository::class),
            new PublicationPackageFactsFactory(new CanonicalPackageContentHasher(), new PluginManifestValidator(), new PackageSignatureVerifier(new UnavailablePublisherTrustStore())),
        );
        $release = new class($releaseId) implements VerifiedApplicationReleaseProvider {
            public function __construct(private string $releaseId) {}
            public function verifiedReleaseId(): ?string { return $this->releaseId; }
        };

        return new DatabaseRuntimeLifecycleEligibilityVerifier(app('db'), $catalog, $publication,
            new PluginInstallationInventory(sys_get_temp_dir().DIRECTORY_SEPARATOR.'nonexistent-runtime-inventory.json'), $release, new CanonicalPackageContentHasher());
    }

    private function request(RuntimeOperationType $type): RuntimeLifecycleRequest
    {
        return new RuntimeLifecycleRequest('eligibility-1', $type, 'com.example.billing', 'example/master-core-plugin-billing',
            '1.0.0', str_repeat('a', 64), str_repeat('b', 64), 'release-1', 0);
    }
}
