<?php

namespace MasterCore\PluginRuntime\Cache;

/** Trusted cache facts supplied by the release and artifact verifiers. */
final readonly class RuntimeCacheEvidence
{
    /**
     * @param array<string,array{manifest_sha256:string,content_sha256:string}> $expectedPackages
     * @param array<string,array{manifest_sha256:string,content_sha256:string}> $observedPackages
     */
    public function __construct(
        public string $expectedReleaseId,
        public int $expectedGeneration,
        public string $observedReleaseId,
        public int $observedGeneration,
        public string $readinessStatus,
        public string $expectedRouteSha256,
        public string $observedRouteSha256,
        public string $expectedConfigSha256,
        public string $observedConfigSha256,
        public array $expectedPackages,
        public array $observedPackages,
        public string $cacheDigest,
        public string $trustSetStatus,
        public string $inventoryStatus,
    ) {}
}
