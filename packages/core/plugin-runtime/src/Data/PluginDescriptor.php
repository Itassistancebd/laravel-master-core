<?php

namespace MasterCore\PluginRuntime\Data;

final readonly class PluginDescriptor
{
    public string $status;

    /** @param array<string, mixed> $packageMetadata
     *  `composerPackage` is the legacy activation-key field, now bound to the isolated package identity.
     */
    public function __construct(
        public PluginManifest $manifest,
        public string $composerPackage,
        public string $composerVersion,
        public string $packageRoot,
        public string $manifestSha256,
        public array $packageMetadata,
        public PackageAuthenticity $authenticity = new PackageAuthenticity,
        public string $dependencyStatus = 'pending',
        /** @var list<string> */
        public array $dependencyIssues = [],
        public ?string $packageContentSha256 = null,
    ) {
        $this->status = 'inactive';
    }

    /** @param list<string> $issues */
    public function withDependencyAssessment(string $status, array $issues): self
    {
        return new self(
            $this->manifest,
            $this->composerPackage,
            $this->composerVersion,
            $this->packageRoot,
            $this->manifestSha256,
            $this->packageMetadata,
            $this->authenticity,
            $status,
            $issues,
            $this->packageContentSha256,
        );
    }

    public function withPackageContentSha256(string $sha256): self
    {
        return new self(
            $this->manifest,
            $this->composerPackage,
            $this->composerVersion,
            $this->packageRoot,
            $this->manifestSha256,
            $this->packageMetadata,
            $this->authenticity,
            $this->dependencyStatus,
            $this->dependencyIssues,
            $sha256,
        );
    }
}
