<?php

namespace MasterCore\PluginRuntime\Bootstrap;

use MasterCore\PluginRuntime\Contracts\ActivationSnapshotProvider;
use MasterCore\PluginRuntime\Contracts\InvalidPluginPackageCatalog;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\ActivationSnapshot;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleRequest;
use MasterCore\PluginRuntime\Operations\RuntimeOperationType;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleEligibilityStatus;
use MasterCore\PluginRuntime\Manifest\VersionConstraint;
use MasterCore\PluginRuntime\Registry\PluginRegistry;
use MasterCore\PluginRuntime\Support\CanonicalGeneration;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use Throwable;

/** Read-only Core bootstrap assessment. It never loads providers or plugin code. */
final readonly class MetadataOnlyPluginRuntimeBootstrap
{
    public function __construct(
        private PluginCatalog $catalog,
        private ActivationSnapshotProvider $snapshots,
        private VerifiedApplicationReleaseProvider $release,
        private RuntimeLifecycleEligibilityVerifier $eligibility,
        private CanonicalPackageContentHasher $contentHasher,
        private RuntimeSafeModePolicy $safeMode,
    ) {}

    public function inspect(?string $safeModeValue): PluginRuntimeBootstrapResult
    {
        $safeMode = $this->safeMode->decide($safeModeValue);
        if ($safeMode !== RuntimeSafeModeDecision::Disabled) {
            return $this->result($safeMode === RuntimeSafeModeDecision::Enabled ? PluginRuntimeBootstrapStatus::SafeMode : PluginRuntimeBootstrapStatus::Unavailable,
                $safeMode === RuntimeSafeModeDecision::Enabled ? 'safe_mode_enabled' : 'safe_mode_setting_unavailable');
        }

        if (! $this->catalog instanceof InvalidPluginPackageCatalog) {
            return $this->result(PluginRuntimeBootstrapStatus::Unavailable, 'package_classification_unavailable');
        }

        try {
            $invalid = $this->catalog->invalidPackages();
            if ($invalid === null) return $this->result(PluginRuntimeBootstrapStatus::Unavailable, 'package_classification_unavailable');
            if ($invalid !== []) return $this->result(PluginRuntimeBootstrapStatus::Blocked, 'invalid_package_metadata');
            $descriptors = $this->catalog->all();
        } catch (Throwable) {
            return $this->result(PluginRuntimeBootstrapStatus::Unavailable, 'package_catalog_unavailable');
        }

        if ($descriptors === []) {
            // A clean empty catalog must not require a database connection for ordinary Core boot.
            return $this->result(PluginRuntimeBootstrapStatus::NoPlugins, 'no_installed_plugins');
        }

        $releaseId = $this->verifiedReleaseId();
        if ($releaseId === null) return $this->result(PluginRuntimeBootstrapStatus::Unavailable, 'application_release_unverified', count($descriptors));

        $registry = new PluginRegistry;
        foreach ($descriptors as $descriptor) {
            if (! $descriptor instanceof PluginDescriptor) return $this->result(PluginRuntimeBootstrapStatus::Blocked, 'package_identity_invalid', count($descriptors));
            try { $registry->add($descriptor); } catch (Throwable) {
                return $this->result(PluginRuntimeBootstrapStatus::Blocked, 'package_identity_conflict', count($descriptors));
            }
            $gate = $this->verifyPackage($descriptor);
            if ($gate !== null) return $this->result($gate[0], $gate[1], count($descriptors));
        }

        try {
            $snapshot = $this->snapshots->snapshot();
        } catch (Throwable) {
            return $this->result(PluginRuntimeBootstrapStatus::Unavailable, 'runtime_snapshot_unavailable', count($descriptors));
        }
        if (! $snapshot instanceof ActivationSnapshot || CanonicalGeneration::parse($snapshot->generation) === null) {
            return $this->result(PluginRuntimeBootstrapStatus::Unavailable, 'runtime_snapshot_invalid', count($descriptors));
        }

        $activeCount = 0;
        foreach ($snapshot->activations as $pluginId => $row) {
            if (! is_string($pluginId) || ! is_array($row)
                || ! is_string($row['composer_package'] ?? null)
                || ! in_array($row['state'] ?? null, ['active', 'inactive'], true)
                || CanonicalGeneration::parse($row['generation'] ?? null) === null
                || CanonicalGeneration::parse($row['generation']) > $snapshot->generation) {
                return $this->result(PluginRuntimeBootstrapStatus::Blocked, 'runtime_snapshot_inconsistent', count($descriptors), $activeCount, $snapshot->generation);
            }
            $descriptor = $registry->find($pluginId);
            if ($descriptor === null || ! hash_equals($descriptor->composerPackage, $row['composer_package'])) {
                return $this->result(PluginRuntimeBootstrapStatus::Blocked, 'runtime_registry_mismatch', count($descriptors), $activeCount, $snapshot->generation);
            }
            if ($row['state'] !== 'active') continue;

            $request = $this->eligibilityRequest($descriptor, $releaseId, $snapshot->generation);
            if ($request === null) return $this->result(PluginRuntimeBootstrapStatus::Blocked, 'package_identity_invalid', count($descriptors), $activeCount, $snapshot->generation);
            try { $eligibility = $this->eligibility->verify($request); } catch (Throwable) {
                return $this->result(PluginRuntimeBootstrapStatus::Unavailable, 'activation_eligibility_unavailable', count($descriptors), $activeCount, $snapshot->generation);
            }
            if (! $eligibility->isEligible()) {
                $status = $eligibility->status === RuntimeLifecycleEligibilityStatus::Unavailable
                    ? PluginRuntimeBootstrapStatus::Unavailable : PluginRuntimeBootstrapStatus::Blocked;
                return $this->result($status, $eligibility->reasonCode, count($descriptors), $activeCount, $snapshot->generation);
            }
            $activeCount++;
        }

        // P-04 remains NO-GO; this adapter returns metadata only and can never authorize execution.
        return $this->result(PluginRuntimeBootstrapStatus::MetadataVerified, 'execution_disabled_by_policy', count($descriptors), $activeCount, $snapshot->generation);
    }

    /** @return array{PluginRuntimeBootstrapStatus,string}|null */
    private function verifyPackage(PluginDescriptor $descriptor): ?array
    {
        if (! preg_match('/\A[a-z0-9]+(?:\.[a-z0-9]+)+\z/D', $descriptor->manifest->id)
            || ! preg_match('~\A[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*\z~D', $descriptor->composerPackage)
            || strlen($descriptor->composerVersion) > 100
            || ! VersionConstraint::isVersion($descriptor->composerVersion)
            || $descriptor->composerVersion !== $descriptor->manifest->version
            || ! preg_match('/\A[a-f0-9]{64}\z/D', $descriptor->manifestSha256)
            || ! is_string($descriptor->packageContentSha256)
            || ! preg_match('/\A[a-f0-9]{64}\z/D', $descriptor->packageContentSha256)) {
            return [PluginRuntimeBootstrapStatus::Blocked, 'package_identity_invalid'];
        }
        if ($descriptor->authenticity->manifest !== 'valid') return [PluginRuntimeBootstrapStatus::Blocked, 'manifest_invalid'];
        if ($descriptor->authenticity->signature !== 'valid') return [PluginRuntimeBootstrapStatus::Blocked, 'signature_invalid'];
        if ($descriptor->authenticity->publisherTrust !== 'trusted') return [PluginRuntimeBootstrapStatus::Unavailable, 'publisher_trust_unavailable'];
        if ($descriptor->dependencyStatus !== 'satisfied' || $descriptor->dependencyIssues !== []) {
            return [PluginRuntimeBootstrapStatus::Blocked, 'dependency_blocked'];
        }

        try {
            $manifestPath = rtrim($descriptor->packageRoot, '/\\').DIRECTORY_SEPARATOR.'plugin.json';
            if (is_link($descriptor->packageRoot) || is_link($manifestPath) || ! is_file($manifestPath) || ! is_readable($manifestPath)) {
                return [PluginRuntimeBootstrapStatus::Unavailable, 'package_manifest_unavailable'];
            }
            $manifestBytes = file_get_contents($manifestPath);
            if (! is_string($manifestBytes) || ! hash_equals($descriptor->manifestSha256, hash('sha256', $manifestBytes))) {
                return [PluginRuntimeBootstrapStatus::Blocked, 'manifest_digest_mismatch'];
            }
            $actualDigest = $this->contentHasher->hash($descriptor->packageRoot);
            if (! hash_equals($descriptor->packageContentSha256, $actualDigest)) {
                return [PluginRuntimeBootstrapStatus::Blocked, 'package_digest_mismatch'];
            }
        } catch (Throwable) {
            return [PluginRuntimeBootstrapStatus::Unavailable, 'package_integrity_unavailable'];
        }

        return null;
    }

    private function verifiedReleaseId(): ?string
    {
        try {
            $id = $this->release->verifiedReleaseId();
            return is_string($id) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,127}\z/D', $id) === 1 ? $id : null;
        } catch (Throwable) { return null; }
    }

    private function eligibilityRequest(PluginDescriptor $descriptor, string $releaseId, int $generation): ?RuntimeLifecycleRequest
    {
        if (! is_string($descriptor->packageContentSha256)) return null;
        try {
            return new RuntimeLifecycleRequest('bootstrap-'.substr(hash('sha256', $descriptor->manifest->id), 0, 32),
                RuntimeOperationType::Activate, $descriptor->manifest->id, $descriptor->composerPackage,
                $descriptor->composerVersion, $descriptor->packageContentSha256, $descriptor->manifestSha256, $releaseId, $generation);
        } catch (Throwable) { return null; }
    }

    private function result(PluginRuntimeBootstrapStatus $status, string $reason, int $count = 0, int $active = 0, ?int $generation = null): PluginRuntimeBootstrapResult
    {
        return new PluginRuntimeBootstrapResult($status, $reason, $generation, $count, $active);
    }
}
