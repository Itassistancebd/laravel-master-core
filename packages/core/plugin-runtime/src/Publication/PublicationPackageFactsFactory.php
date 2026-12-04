<?php

namespace MasterCore\PluginRuntime\Publication;

use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Exceptions\PublicationPackageUnavailableException;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use MasterCore\PluginRuntime\Trust\PackageSignatureVerifier;
use Throwable;

final readonly class PublicationPackageFactsFactory
{
    public function __construct(
        private CanonicalPackageContentHasher $hasher,
        private PluginManifestValidator $manifestValidator,
        private PackageSignatureVerifier $signatureVerifier,
    ) {}

    public function capture(PluginDescriptor $catalogDescriptor): PublicationPackageFacts
    {
        try {
            $root = $catalogDescriptor->packageRoot;
            $files = $this->hasher->listFiles($root);
            $initialContentHash = $this->hasher->hash($root);
            if (! in_array('plugin.json', $files, true)) {
                throw PublicationPackageUnavailableException::unavailable();
            }

            $manifestPath = $root.DIRECTORY_SEPARATOR.'plugin.json';
            if (is_link($manifestPath) || ! is_file($manifestPath)) {
                throw PublicationPackageUnavailableException::unavailable();
            }
            $manifestBytes = file_get_contents($manifestPath);
            if (! is_string($manifestBytes)) {
                throw PublicationPackageUnavailableException::unavailable();
            }
            $manifestHash = hash('sha256', $manifestBytes);
            if (! hash_equals($catalogDescriptor->manifestSha256, $manifestHash)) {
                throw PublicationPackageUnavailableException::unavailable();
            }

            $signature = $this->signatureVerifier->verify(
                $root,
                $catalogDescriptor->composerPackage,
                $catalogDescriptor->composerVersion,
                $files,
            );
            $currentDescriptor = $this->manifestValidator->validateForCatalog(
                $manifestBytes,
                $catalogDescriptor->composerPackage,
                $catalogDescriptor->composerVersion,
                $root,
                $files,
                $signature,
            );

            if ($currentDescriptor->manifest->id !== $catalogDescriptor->manifest->id
                || ! hash_equals($currentDescriptor->manifestSha256, $catalogDescriptor->manifestSha256)) {
                throw PublicationPackageUnavailableException::unavailable();
            }

            $finalContentHash = $this->hasher->hash($root);
            if (! hash_equals($initialContentHash, $finalContentHash)) {
                throw PublicationPackageUnavailableException::unavailable();
            }

            $dependencyStatus = $catalogDescriptor->dependencyStatus === 'satisfied' && $catalogDescriptor->dependencyIssues === []
                ? 'satisfied'
                : 'blocked';
            $currentDescriptor = $currentDescriptor->withDependencyAssessment($dependencyStatus, $catalogDescriptor->dependencyIssues);

            return PublicationPackageFacts::fromDescriptor($currentDescriptor, $finalContentHash);
        } catch (Throwable $exception) {
            if ($exception instanceof PublicationPackageUnavailableException) {
                throw $exception;
            }

            throw PublicationPackageUnavailableException::unavailable($exception);
        }
    }
}
