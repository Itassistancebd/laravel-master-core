<?php

namespace MasterCore\PluginRuntime\Operations;

use InvalidArgumentException;
use MasterCore\PluginRuntime\Manifest\VersionConstraint;

final readonly class RuntimeLifecycleRequest
{
    public function __construct(
        public string $idempotencyKey,
        public RuntimeOperationType $type,
        public string $pluginId,
        public string $composerPackage,
        public string $packageVersion,
        public string $packageContentSha256,
        public string $manifestSha256,
        public string $applicationReleaseId,
        public int $expectedGeneration,
    ) {
        if (PHP_INT_SIZE < 8 || $expectedGeneration < 0) {
            throw new InvalidArgumentException('Runtime operation generation is invalid.');
        }
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9._~-]{0,127}\z/D', $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('Runtime idempotency key is invalid.');
        }
        if (strlen($pluginId) > 128 || preg_match('/\A[a-z0-9]+(?:\.[a-z0-9]+)+\z/D', $pluginId) !== 1
            || strlen($composerPackage) > 191 || preg_match('~\A[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*\z~D', $composerPackage) !== 1
            || strlen($packageVersion) > 100 || ! VersionConstraint::isVersion($packageVersion)
            || preg_match('/\A[a-f0-9]{64}\z/D', $packageContentSha256) !== 1
            || preg_match('/\A[a-f0-9]{64}\z/D', $manifestSha256) !== 1
            || preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,127}\z/D', $applicationReleaseId) !== 1) {
            throw new InvalidArgumentException('Runtime operation package or release identity is invalid.');
        }
    }

    public function fingerprint(): string
    {
        // The scalar-only payload uses a fixed field order and the same JSON
        // flags as the standalone release-integrity canonical JSON profile.
        $canonicalRequest = json_encode([
            'application_release_id' => $this->applicationReleaseId,
            'composer_package' => $this->composerPackage,
            'expected_generation' => $this->expectedGeneration,
            'manifest_sha256' => $this->manifestSha256,
            'idempotency_key' => $this->idempotencyKey,
            'operation_type' => $this->type->value,
            'package_content_sha256' => $this->packageContentSha256,
            'package_version' => $this->packageVersion,
            'plugin_id' => $this->pluginId,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $canonicalRequest);
    }
}
