<?php

namespace MasterCore\PluginRuntime\Operations;

use Illuminate\Database\DatabaseManager;
use MasterCore\PluginRuntime\Contracts\InvalidPluginPackageCatalog;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Installation\PluginInstallationInventory;
use MasterCore\PluginRuntime\Publication\PublicationEligibilityService;
use MasterCore\PluginRuntime\Publication\PublicationEligibilityStatus;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use Throwable;

final readonly class DatabaseRuntimeLifecycleEligibilityVerifier implements RuntimeLifecycleEligibilityVerifier
{
    private const CONNECTION = 'plugin_runtime';

    public function __construct(
        private DatabaseManager $database,
        private PluginCatalog $catalog,
        private PublicationEligibilityService $publication,
        private PluginInstallationInventory $inventory,
        private VerifiedApplicationReleaseProvider $verifiedRelease,
        private CanonicalPackageContentHasher $contentHasher,
    ) {}

    public function verify(RuntimeLifecycleRequest $request): RuntimeLifecycleEligibilityResult
    {
        if ($request->type === RuntimeOperationType::Recovery) {
            return RuntimeLifecycleEligibilityResult::unavailable('recovery_evidence_unavailable');
        }
        if (! in_array($request->type, [RuntimeOperationType::Activate, RuntimeOperationType::Deactivate], true)) {
            return RuntimeLifecycleEligibilityResult::unavailable('operation_semantics_unavailable');
        }

        try {
            $releaseId = $this->verifiedRelease->verifiedReleaseId();
        } catch (Throwable) {
            return RuntimeLifecycleEligibilityResult::unavailable('application_release_unverified');
        }
        if (! is_string($releaseId)) {
            return RuntimeLifecycleEligibilityResult::unavailable('application_release_unverified');
        }
        if (! hash_equals($releaseId, $request->applicationReleaseId)) {
            return RuntimeLifecycleEligibilityResult::rejected('application_release_mismatch');
        }

        $releaseResult = $this->verifyReleaseRecord($releaseId);
        if ($releaseResult !== null) {
            return $releaseResult;
        }

        if (! $this->catalog instanceof InvalidPluginPackageCatalog) {
            return RuntimeLifecycleEligibilityResult::unavailable('package_inventory_classification_unavailable');
        }

        try {
            $invalid = $this->catalog->invalidPackages();
            if ($invalid === null) {
                return RuntimeLifecycleEligibilityResult::unavailable('package_inventory_classification_unavailable');
            }
            if ($invalid !== []) {
                return RuntimeLifecycleEligibilityResult::rejected('package_inventory_contains_invalid_candidate');
            }

            $descriptor = $this->catalog->find($request->pluginId);
        } catch (Throwable) {
            return RuntimeLifecycleEligibilityResult::unavailable('package_catalog_unavailable');
        }

        if (! $descriptor instanceof PluginDescriptor) {
            return RuntimeLifecycleEligibilityResult::rejected('plugin_identity_not_found');
        }

        $identityResult = $this->verifyDescriptorIdentity($request, $descriptor);
        if ($identityResult !== null) {
            return $identityResult;
        }

        try {
            $currentContentDigest = $this->contentHasher->hash($descriptor->packageRoot);
        } catch (Throwable) {
            return RuntimeLifecycleEligibilityResult::unavailable('package_content_unavailable');
        }
        if (! hash_equals($request->packageContentSha256, $currentContentDigest)
            || ! is_string($descriptor->packageContentSha256)
            || ! hash_equals($currentContentDigest, $descriptor->packageContentSha256)) {
            return RuntimeLifecycleEligibilityResult::rejected('package_content_digest_mismatch');
        }

        $publicationResult = $this->publication->evaluate($descriptor);
        if ($publicationResult->status !== PublicationEligibilityStatus::Eligible) {
            $reason = match ($publicationResult->reasonCode) {
                'signature_invalid' => 'package_signature_invalid',
                'publisher_trust_unavailable' => 'publisher_trust_unavailable',
                'compatibility_blocked' => 'compatibility_blocked',
                'dependency_blocked' => 'dependency_blocked',
                'publication_not_approved' => 'publication_not_approved',
                default => 'publication_evidence_unavailable',
            };
            $status = $publicationResult->status === PublicationEligibilityStatus::Unavailable
                ? RuntimeLifecycleEligibilityStatus::Unavailable
                : RuntimeLifecycleEligibilityStatus::Rejected;

            return $status === RuntimeLifecycleEligibilityStatus::Unavailable
                ? RuntimeLifecycleEligibilityResult::unavailable($reason)
                : RuntimeLifecycleEligibilityResult::rejected($reason);
        }

        try {
            $inventoryResult = $this->verifyInstallationInventory($request, $descriptor);
        } catch (Throwable) {
            return RuntimeLifecycleEligibilityResult::unavailable('installation_inventory_unavailable');
        }
        if ($inventoryResult !== null) {
            return $inventoryResult;
        }

        return RuntimeLifecycleEligibilityResult::eligible();
    }

    private function verifyReleaseRecord(string $releaseId): ?RuntimeLifecycleEligibilityResult
    {
        try {
            $configuration = config('database.connections.'.self::CONNECTION);
            if (! is_array($configuration)) {
                return RuntimeLifecycleEligibilityResult::unavailable('runtime_connection_unavailable');
            }
            $connection = $this->database->connection(self::CONNECTION);
            $isolatedSqlite = $connection->getDriverName() === 'sqlite'
                && app()->runningUnitTests()
                && ($configuration['database'] ?? null) === ':memory:';
            if ($connection->getName() !== self::CONNECTION
                || ($connection->getDriverName() !== 'mysql' && ! $isolatedSqlite)) {
                return RuntimeLifecycleEligibilityResult::unavailable('runtime_connection_unavailable');
            }

            $release = $connection->table('master_core_plugin_releases')->where('release_id', $releaseId)->first();
        } catch (Throwable) {
            return RuntimeLifecycleEligibilityResult::unavailable('release_record_unavailable');
        }

        if ($release === null
            || ($release->state ?? null) !== 'verified'
            || ($release->verified_at ?? null) === null
            || ! is_string($release->manifest_set_sha256 ?? null)
            || preg_match('/\A[a-f0-9]{64}\z/D', $release->manifest_set_sha256) !== 1) {
            return RuntimeLifecycleEligibilityResult::rejected('application_release_not_verified');
        }

        return null;
    }

    private function verifyDescriptorIdentity(RuntimeLifecycleRequest $request, PluginDescriptor $descriptor): ?RuntimeLifecycleEligibilityResult
    {
        if ($descriptor->manifest->id !== $request->pluginId
            || $descriptor->composerPackage !== $request->composerPackage
            || $descriptor->composerVersion !== $request->packageVersion
            || ! is_string($descriptor->manifestSha256)
            || ! hash_equals($descriptor->manifestSha256, $request->manifestSha256)) {
            return RuntimeLifecycleEligibilityResult::rejected('package_identity_mismatch');
        }

        if ($descriptor->dependencyStatus !== 'satisfied' || $descriptor->dependencyIssues !== []) {
            return RuntimeLifecycleEligibilityResult::rejected('dependency_blocked');
        }

        return null;
    }

    private function verifyInstallationInventory(RuntimeLifecycleRequest $request, PluginDescriptor $descriptor): ?RuntimeLifecycleEligibilityResult
    {
        $entries = $this->inventory->all();
        if ($entries === null) {
            return RuntimeLifecycleEligibilityResult::unavailable('installation_inventory_unavailable');
        }

        $exact = null;
        foreach ($entries as $entry) {
            if ($entry['plugin_id'] === $request->pluginId
                && $entry['identity'] === $request->composerPackage
                && $entry['version'] === $request->packageVersion) {
                $exact = $entry;
                break;
            }
        }

        if ($request->type === RuntimeOperationType::Install && $exact === null) {
            foreach ($entries as $entry) {
                if ($entry['plugin_id'] === $request->pluginId || $entry['identity'] === $request->composerPackage) {
                    return RuntimeLifecycleEligibilityResult::rejected('installed_identity_conflict');
                }
            }

            return null;
        }

        if ($exact === null) {
            return RuntimeLifecycleEligibilityResult::rejected('package_not_installed');
        }

        if (! hash_equals($request->packageContentSha256, $exact['sha256'])
            || $descriptor->authenticity->publisherId === null
            || ! hash_equals($descriptor->authenticity->publisherId, $exact['publisher_id'])) {
            return RuntimeLifecycleEligibilityResult::rejected('installation_inventory_identity_mismatch');
        }

        return null;
    }
}
