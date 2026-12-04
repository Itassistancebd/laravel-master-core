<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Cache\RuntimeCacheAssessmentStatus;
use MasterCore\PluginRuntime\Cache\RuntimeCacheConsistencyVerifier;
use MasterCore\PluginRuntime\Cache\RuntimeCacheEvidence;
use Tests\TestCase;

final class RuntimeCacheConsistencyVerifierTest extends TestCase
{
    private RuntimeCacheConsistencyVerifier $verifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->verifier = new RuntimeCacheConsistencyVerifier;
    }

    public function test_exact_release_generation_artifact_inventory_and_trust_evidence_is_ready(): void
    {
        $result = $this->verifier->assess($this->evidence());
        self::assertSame(RuntimeCacheAssessmentStatus::Ready, $result->status);
        self::assertSame('cache_evidence_matches', $result->reasonCode);
        self::assertSame([], $result->invalidationPlan);
    }

    public function test_generation_mismatch_only_returns_a_safe_invalidation_plan(): void
    {
        $result = $this->verifier->assess($this->evidence(observedGeneration: 8));
        self::assertSame(RuntimeCacheAssessmentStatus::Invalidate, $result->status);
        self::assertSame('runtime_generation_stale', $result->reasonCode);
        self::assertSame(['routes', 'config'], $result->invalidationPlan);
    }

    public function test_release_identity_mismatch_invalidates_without_publishing_or_clearing(): void
    {
        $result = $this->verifier->assess($this->evidence(observedRelease: 'release-old'));
        self::assertSame(RuntimeCacheAssessmentStatus::Invalidate, $result->status);
        self::assertSame('release_identity_mismatch', $result->reasonCode);
        self::assertSame(['routes', 'config'], $result->invalidationPlan);
    }

    public function test_artifact_digest_or_package_manifest_mismatch_invalidates(): void
    {
        $result = $this->verifier->assess($this->evidence(observedRoute: str_repeat('d', 64)));
        self::assertSame(RuntimeCacheAssessmentStatus::Invalidate, $result->status);
        self::assertSame('cache_artifact_digest_mismatch', $result->reasonCode);
    }

    public function test_package_manifest_or_content_digest_mismatch_invalidates(): void
    {
        $observed = ['com.example.metadata' => ['manifest_sha256' => str_repeat('e', 64), 'content_sha256' => str_repeat('d', 64)]];
        $result = $this->verifier->assess($this->evidence(observedPackages: $observed));
        self::assertSame(RuntimeCacheAssessmentStatus::Invalidate, $result->status);
        self::assertSame('cache_artifact_digest_mismatch', $result->reasonCode);
    }

    public function test_mismatched_cache_digest_fails_closed(): void
    {
        $result = $this->verifier->assess($this->evidence(cacheDigest: str_repeat('0', 64)));
        self::assertSame(RuntimeCacheAssessmentStatus::Invalidate, $result->status);
        self::assertSame('cache_digest_mismatch', $result->reasonCode);
    }

    public function test_invalid_or_missing_trust_evidence_blocks_cache_readiness(): void
    {
        self::assertSame(RuntimeCacheAssessmentStatus::Blocked, $this->verifier->assess($this->evidence(trust: 'invalid'))->status);
        self::assertSame(RuntimeCacheAssessmentStatus::Unavailable, $this->verifier->assess($this->evidence(trust: 'unavailable'))->status);
    }

    public function test_incomplete_inventory_blocks_cache_readiness(): void
    {
        $result = $this->verifier->assess($this->evidence(inventory: 'incomplete'));
        self::assertSame(RuntimeCacheAssessmentStatus::Blocked, $result->status);
        self::assertSame('inventory_verification_incomplete', $result->reasonCode);
    }

    private function evidence(
        string $observedRelease = 'release-1',
        int $observedGeneration = 7,
        string $observedRoute = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
        ?string $cacheDigest = null,
        string $trust = 'trusted',
        string $inventory = 'complete',
        ?array $observedPackages = null,
    ): RuntimeCacheEvidence {
        $configDigest = str_repeat('b', 64);
        $expectedPackages = ['com.example.metadata' => ['manifest_sha256' => str_repeat('c', 64), 'content_sha256' => str_repeat('d', 64)]];
        $observedPackages ??= $expectedPackages;
        $digest = RuntimeCacheConsistencyVerifier::digest($observedRelease, $observedGeneration, $observedRoute, $configDigest, $observedPackages);

        return new RuntimeCacheEvidence('release-1', 7, $observedRelease, $observedGeneration, 'ready',
            str_repeat('a', 64), $observedRoute, $configDigest, $configDigest,
            $expectedPackages, $observedPackages, $cacheDigest ?? $digest, $trust, $inventory);
    }
}
