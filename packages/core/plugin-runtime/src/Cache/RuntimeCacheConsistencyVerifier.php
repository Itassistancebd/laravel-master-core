<?php

namespace MasterCore\PluginRuntime\Cache;

use JsonException;

/** Pure fail-closed verifier; it assesses evidence and never clears or publishes cache files. */
final class RuntimeCacheConsistencyVerifier
{
    public function assess(RuntimeCacheEvidence $evidence): RuntimeCacheAssessment
    {
        if ($evidence->trustSetStatus !== 'trusted') {
            return new RuntimeCacheAssessment(
                $evidence->trustSetStatus === 'invalid' ? RuntimeCacheAssessmentStatus::Blocked : RuntimeCacheAssessmentStatus::Unavailable,
                $evidence->trustSetStatus === 'invalid' ? 'trust_set_invalid' : 'trust_set_unavailable',
            );
        }
        if ($evidence->inventoryStatus !== 'complete') {
            return new RuntimeCacheAssessment(RuntimeCacheAssessmentStatus::Blocked, 'inventory_verification_incomplete');
        }
        if (! $this->validIdentity($evidence->expectedReleaseId) || ! $this->validIdentity($evidence->observedReleaseId)
            || $evidence->expectedGeneration < 0 || $evidence->observedGeneration < 0
            || ! $this->validDigest($evidence->expectedRouteSha256) || ! $this->validDigest($evidence->observedRouteSha256)
            || ! $this->validDigest($evidence->expectedConfigSha256) || ! $this->validDigest($evidence->observedConfigSha256)
            || ! $this->validDigest($evidence->cacheDigest)
            || ! $this->validPackageMap($evidence->expectedPackages) || ! $this->validPackageMap($evidence->observedPackages)) {
            return new RuntimeCacheAssessment(RuntimeCacheAssessmentStatus::Unavailable, 'cache_evidence_invalid');
        }

        if (! hash_equals($evidence->expectedReleaseId, $evidence->observedReleaseId)) {
            return $this->invalidate('release_identity_mismatch');
        }
        if ($evidence->expectedGeneration !== $evidence->observedGeneration) {
            return $this->invalidate('runtime_generation_stale');
        }
        if ($evidence->readinessStatus !== 'ready') return $this->invalidate('cache_not_ready');

        $expectedPackages = $evidence->expectedPackages;
        $observedPackages = $evidence->observedPackages;
        ksort($expectedPackages, SORT_STRING);
        ksort($observedPackages, SORT_STRING);
        if ($evidence->expectedRouteSha256 !== $evidence->observedRouteSha256
            || $evidence->expectedConfigSha256 !== $evidence->observedConfigSha256
            || $expectedPackages !== $observedPackages) {
            return $this->invalidate('cache_artifact_digest_mismatch');
        }

        try {
            $expectedCacheDigest = self::digest($evidence->observedReleaseId, $evidence->observedGeneration,
                $evidence->observedRouteSha256, $evidence->observedConfigSha256, $observedPackages);
        } catch (JsonException) {
            return new RuntimeCacheAssessment(RuntimeCacheAssessmentStatus::Unavailable, 'cache_digest_unavailable');
        }
        if (! hash_equals($expectedCacheDigest, $evidence->cacheDigest)) return $this->invalidate('cache_digest_mismatch');

        return new RuntimeCacheAssessment(RuntimeCacheAssessmentStatus::Ready, 'cache_evidence_matches');
    }

    /** @param array<string,array{manifest_sha256:string,content_sha256:string}> $packages */
    public static function digest(string $releaseId, int $generation, string $routeSha256, string $configSha256, array $packages): string
    {
        ksort($packages, SORT_STRING);
        foreach ($packages as &$package) ksort($package, SORT_STRING);
        unset($package);
        $bytes = json_encode([
            'config_sha256' => $configSha256,
            'generation' => $generation,
            'packages' => $packages,
            'release_id' => $releaseId,
            'route_sha256' => $routeSha256,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $bytes);
    }

    private function validIdentity(string $value): bool
    {
        return preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,190}\z/D', $value) === 1;
    }

    private function validDigest(string $value): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/D', $value) === 1;
    }

    private function validPackageMap(array $packages): bool
    {
        foreach ($packages as $pluginId => $record) {
            $keys = is_array($record) ? array_keys($record) : [];
            sort($keys, SORT_STRING);
            if (! is_string($pluginId) || preg_match('/\A[a-z0-9]+(?:\.[a-z0-9]+)+\z/D', $pluginId) !== 1
                || ! is_array($record) || $keys !== ['content_sha256', 'manifest_sha256']
                || ! is_string($record['manifest_sha256']) || ! $this->validDigest($record['manifest_sha256'])
                || ! is_string($record['content_sha256']) || ! $this->validDigest($record['content_sha256'])) {
                return false;
            }
        }

        return true;
    }

    private function invalidate(string $reason): RuntimeCacheAssessment
    {
        return new RuntimeCacheAssessment(RuntimeCacheAssessmentStatus::Invalidate, $reason, ['routes', 'config']);
    }
}
