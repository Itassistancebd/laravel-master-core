<?php

namespace MasterCore\PluginRuntime\Discovery;

use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\InvalidPluginPackage;
use MasterCore\PluginRuntime\Data\PluginPackageDiscoveryResult;
use MasterCore\PluginRuntime\Dependencies\PluginDependencyResolver;
use MasterCore\PluginRuntime\Exceptions\PluginValidationException;
use MasterCore\PluginRuntime\Manifest\ManifestErrorCode;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Support\DuplicateJsonKeyDetector;
use MasterCore\PluginRuntime\Trust\PackageSignatureVerifier;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use Throwable;

/** Discovers immutable data-only packages without using Composer package installation metadata. */
final class IsolatedPluginPackageDiscovery
{
    private const MAX_INSTALLED_JSON_BYTES = 16777216;
    private const MAX_PACKAGE_COUNT = 256;
    private const MAX_PACKAGE_FILES = 256;
    private const MAX_PACKAGE_BYTES = 10485760;
    private const MAX_FILE_BYTES = 2097152;
    private const MAX_PACKAGE_DIRECTORIES = 256;
    private const MAX_PACKAGE_DEPTH = 8;
    private const MAX_DIRECTORY_ENTRIES = 512;

    private const ALLOWED_FILE_EXTENSIONS = ['json', 'md', 'txt', 'png', 'jpg', 'jpeg', 'webp'];

    private readonly PackageSignatureVerifier $signatureVerifier;

    private readonly CanonicalPackageContentHasher $contentHasher;

    public function __construct(
        private readonly PluginManifestValidator $validator,
        ?PackageSignatureVerifier $signatureVerifier = null,
        ?CanonicalPackageContentHasher $contentHasher = null,
    )
    {
        $this->signatureVerifier = $signatureVerifier ?? new PackageSignatureVerifier(new \MasterCore\PluginRuntime\Trust\UnavailablePublisherTrustStore);
        $this->contentHasher = $contentHasher ?? new CanonicalPackageContentHasher;
    }

    /** @return list<PluginDescriptor> */
    public function discover(string $packageStore, string $installedJsonPath, string $vendorDirectory): array
    {
        $result = $this->discoverWithClassification($packageStore, $installedJsonPath, $vendorDirectory);
        if ($result->invalidPackages !== []) {
            throw new PluginValidationException($result->invalidPackages[0]->reasonCode);
        }

        return $result->plugins;
    }

    public function discoverWithClassification(string $packageStore, string $installedJsonPath, string $vendorDirectory): PluginPackageDiscoveryResult
    {
        $storeRoot = $this->canonicalDirectory($packageStore);
        $vendorRoot = $this->canonicalDirectory($vendorDirectory);
        if ($this->isWithin($storeRoot, $vendorRoot) || $this->isWithin($vendorRoot, $storeRoot)) {
            $this->fail(ManifestErrorCode::PACKAGE_PATH_INVALID);
        }

        $hostComposerVersions = $this->hostComposerVersions($installedJsonPath, $vendorRoot);
        $descriptors = [];
        $invalidPackages = [];
        $candidateCount = 0;

        foreach ($this->entries($storeRoot) as $vendor) {
            if (! $this->isCanonicalNamespace($vendor)) {
                $this->addInvalid($invalidPackages, null, null, ManifestErrorCode::PACKAGE_PATH_INVALID);
                continue;
            }
            $vendorPath = $storeRoot.DIRECTORY_SEPARATOR.$vendor;
            if (! $this->isSafeDirectory($vendorPath)) {
                $this->addInvalid($invalidPackages, null, null, ManifestErrorCode::PACKAGE_PATH_INVALID);
                continue;
            }

            try {
                $packageDirectories = $this->entries($vendorPath);
            } catch (PluginValidationException $exception) {
                $this->addInvalid($invalidPackages, null, null, $exception->errorCode);
                continue;
            }
            if ($packageDirectories === []) {
                $this->addInvalid($invalidPackages, null, null, ManifestErrorCode::PACKAGE_PATH_INVALID);
                continue;
            }
            foreach ($packageDirectories as $packageDirectory) {
                if (! preg_match('/^master-core-plugin-([a-z0-9]+(?:-[a-z0-9]+)*)$/D', $packageDirectory, $matches)) {
                    $this->addInvalid($invalidPackages, null, null, ManifestErrorCode::PACKAGE_PATH_INVALID);
                    continue;
                }
                $packagePath = $vendorPath.DIRECTORY_SEPARATOR.$packageDirectory;
                $packageIdentity = $vendor.'/'.$packageDirectory;
                if (! $this->isSafeDirectory($packagePath)) {
                    $this->addInvalid($invalidPackages, $packageIdentity, null, ManifestErrorCode::PACKAGE_PATH_INVALID);
                    continue;
                }

                try {
                    $versions = $this->entries($packagePath);
                } catch (PluginValidationException $exception) {
                    $this->addInvalid($invalidPackages, $packageIdentity, null, $exception->errorCode);
                    continue;
                }
                if ($versions === []) {
                    $this->addInvalid($invalidPackages, $packageIdentity, null, ManifestErrorCode::PACKAGE_PATH_INVALID);
                    continue;
                }
                foreach ($versions as $version) {
                    $candidateCount++;
                    if ($candidateCount > self::MAX_PACKAGE_COUNT) {
                        $this->fail(ManifestErrorCode::PACKAGE_CONTENT_LIMIT_EXCEEDED);
                    }
                    if (! \MasterCore\PluginRuntime\Manifest\VersionConstraint::isVersion($version)) {
                        $this->addInvalid($invalidPackages, $packageIdentity, null, ManifestErrorCode::PACKAGE_PATH_INVALID);
                        continue;
                    }
                    $packageRoot = $packagePath.DIRECTORY_SEPARATOR.$version;
                    try {
                        $this->assertDirectory($packageRoot);
                        $files = $this->validatePackageTree($packageRoot);
                        $manifestPath = $packageRoot.DIRECTORY_SEPARATOR.'plugin.json';
                        if (! in_array('plugin.json', $files, true)) {
                            $this->fail(ManifestErrorCode::MANIFEST_MISSING);
                        }
                        $manifestSize = filesize($manifestPath);
                        if ($manifestSize === false || $manifestSize > 65536) {
                            $this->fail($manifestSize === false ? ManifestErrorCode::MANIFEST_JSON_INVALID : ManifestErrorCode::MANIFEST_TOO_LARGE);
                        }
                        $json = file_get_contents($manifestPath);
                        if (! is_string($json)) {
                            $this->fail(ManifestErrorCode::MANIFEST_JSON_INVALID);
                        }

                        $signature = $this->signatureVerifier->verify($packageRoot, $packageIdentity, $version, $files);
                        $descriptor = $this->validator->validateForCatalog($json, $packageIdentity, $version, $packageRoot, $files, $signature);
                        $descriptors[] = $descriptor->withPackageContentSha256($this->contentHasher->hash($packageRoot));
                    } catch (PluginValidationException $exception) {
                        $this->addInvalid($invalidPackages, $packageIdentity, $version, $exception->errorCode);
                    }
                }
            }
        }

        [$descriptors, $duplicates] = $this->removeDuplicateIdentities($descriptors);
        foreach ($duplicates as $duplicate) {
            $this->addInvalid($invalidPackages, $duplicate->package, $duplicate->version, $duplicate->reasonCode);
        }
        usort($invalidPackages, static fn (InvalidPluginPackage $left, InvalidPluginPackage $right): int =>
            [$left->package ?? '', $left->version ?? '', $left->reasonCode] <=> [$right->package ?? '', $right->version ?? '', $right->reasonCode]);

        return new PluginPackageDiscoveryResult((new PluginDependencyResolver)->assess($descriptors, $hostComposerVersions), $invalidPackages);
    }

    /** @param list<InvalidPluginPackage> $invalidPackages */
    private function addInvalid(array &$invalidPackages, ?string $package, ?string $version, string $reasonCode): void
    {
        if (! in_array($reasonCode, ManifestErrorCode::all(), true)) {
            $reasonCode = ManifestErrorCode::PACKAGE_PATH_INVALID;
        }
        $invalidPackages[] = new InvalidPluginPackage($package, $version, $reasonCode);
        if (count($invalidPackages) > self::MAX_PACKAGE_COUNT) {
            $this->fail(ManifestErrorCode::PACKAGE_CONTENT_LIMIT_EXCEEDED);
        }
    }

    /** @param list<PluginDescriptor> $descriptors
     *  @return array{list<PluginDescriptor>, list<InvalidPluginPackage>}
     */
    private function removeDuplicateIdentities(array $descriptors): array
    {
        $idCounts = [];
        $packageCounts = [];
        foreach ($descriptors as $descriptor) {
            $idCounts[$descriptor->manifest->id] = ($idCounts[$descriptor->manifest->id] ?? 0) + 1;
            $packageCounts[$descriptor->composerPackage] = ($packageCounts[$descriptor->composerPackage] ?? 0) + 1;
        }

        $valid = [];
        $invalid = [];
        foreach ($descriptors as $descriptor) {
            $reason = ($idCounts[$descriptor->manifest->id] ?? 0) > 1
                ? ManifestErrorCode::DUPLICATE_PLUGIN_ID
                : ((($packageCounts[$descriptor->composerPackage] ?? 0) > 1) ? ManifestErrorCode::DUPLICATE_COMPOSER_PACKAGE : null);
            if ($reason === null) {
                $valid[] = $descriptor;
                continue;
            }

            $identity = $descriptor->composerPackage;
            $separator = strrpos($identity, '/');
            $package = $separator === false ? null : substr($identity, 0, $separator).'/'.substr($identity, $separator + 1);
            $invalid[] = new InvalidPluginPackage($package, $descriptor->composerVersion, $reason);
        }

        return [$valid, $invalid];
    }

    private function isSafeDirectory(string $path): bool
    {
        $realPath = realpath($path);

        return $realPath !== false && is_dir($realPath) && ! is_link($path) && $this->normalizePath($realPath) === $this->normalizePath($path);
    }

    /** @return list<string> */
    private function hostComposerVersions(string $installedJsonPath, string $vendorRoot): array
    {
        $realPath = realpath($installedJsonPath);
        $expectedPath = $vendorRoot.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json';
        if ($realPath === false || ! is_file($realPath) || is_link($installedJsonPath) || $this->normalizePath($realPath) !== $this->normalizePath($expectedPath)) {
            $this->fail(ManifestErrorCode::PACKAGE_METADATA_INVALID);
        }
        $size = filesize($realPath);
        if ($size === false || $size > self::MAX_INSTALLED_JSON_BYTES) {
            $this->fail(ManifestErrorCode::PACKAGE_METADATA_INVALID);
        }

        try {
            $installed = json_decode((string) file_get_contents($realPath), true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->fail(ManifestErrorCode::PACKAGE_METADATA_INVALID);
        }
        if (! is_array($installed) || ! isset($installed['packages']) || ! is_array($installed['packages']) || ! array_is_list($installed['packages'])) {
            $this->fail(ManifestErrorCode::PACKAGE_METADATA_INVALID);
        }

        if (! class_exists('MasterCorePackageClassification', false)) {
            $this->fail(ManifestErrorCode::PACKAGE_METADATA_INVALID);
        }

        $versions = [];
        foreach ($installed['packages'] as $package) {
            if (! is_array($package) || ! is_string($package['name'] ?? null) || ! is_string($package['version'] ?? null)) {
                $this->fail(ManifestErrorCode::PACKAGE_METADATA_INVALID);
            }
            $identity = \MasterCorePackageClassification::identity($package['name'], $package['type'] ?? null);
            if ($identity === \MasterCorePackageClassification::IDENTITY_PLUGIN) {
                $this->fail(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN);
            }
            if ($identity === \MasterCorePackageClassification::IDENTITY_INVALID) {
                $this->fail(ManifestErrorCode::PACKAGE_METADATA_INVALID);
            }
            if (isset($versions[$package['name']])) {
                $this->fail(ManifestErrorCode::PACKAGE_METADATA_INVALID);
            }
            $versions[$package['name']] = $package['version'];
        }

        return $versions;
    }

    /** @return list<string> */
    private function validatePackageTree(string $packageRoot): array
    {
        $files = [];
        $totalBytes = 0;
        $directoryCount = 0;
        $walk = function (string $directory, string $relative, int $depth) use (&$walk, &$files, &$totalBytes, &$directoryCount): void {
            foreach ($this->entries($directory) as $name) {
                $path = $directory.DIRECTORY_SEPARATOR.$name;
                if (str_starts_with($name, '.') || is_link($path)) {
                    $this->fail(ManifestErrorCode::PACKAGE_PATH_INVALID);
                }
                $childRelative = $relative === '' ? $name : $relative.'/'.$name;

                if (is_dir($path)) {
                    if ($relative === '' && ! in_array($name, ['resources', 'config'], true)) {
                        $this->fail(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN);
                    }
                    $directoryCount++;
                    if ($directoryCount > self::MAX_PACKAGE_DIRECTORIES || $depth >= self::MAX_PACKAGE_DEPTH) {
                        $this->fail(ManifestErrorCode::PACKAGE_CONTENT_LIMIT_EXCEEDED);
                    }
                    $walk($path, $childRelative, $depth + 1);
                    continue;
                }
                if (! is_file($path) || ($relative === '' && ! in_array($name, ['plugin.json', PackageSignatureVerifier::SIDECAR], true)) || strcasecmp($name, 'composer.json') === 0 || strcasecmp($name, 'package.json') === 0) {
                    $this->fail(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN);
                }
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (! in_array($extension, self::ALLOWED_FILE_EXTENSIONS, true)) {
                    $this->fail(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN);
                }
                $size = filesize($path);
                if ($size === false || $size > self::MAX_FILE_BYTES) {
                    $this->fail(ManifestErrorCode::PACKAGE_CONTENT_LIMIT_EXCEEDED);
                }
                if ($extension === 'json' && $name !== 'plugin.json' && $name !== PackageSignatureVerifier::SIDECAR) {
                    try {
                        $data = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
                    } catch (Throwable) {
                        $this->fail(ManifestErrorCode::MANIFEST_JSON_INVALID);
                    }
                    if (DuplicateJsonKeyDetector::containsDuplicateKeys((string) file_get_contents($path))) {
                        $this->fail(ManifestErrorCode::JSON_DUPLICATE_KEY);
                    }
                    if (! is_array($data)) {
                        $this->fail(ManifestErrorCode::MANIFEST_JSON_INVALID);
                    }
                    if (str_starts_with($childRelative, 'config/') &&
                        (($data['schema_version'] ?? null) !== 1 || ! array_key_exists('data', $data) || ! is_array($data['data']))) {
                        $this->fail(ManifestErrorCode::CONFIGURATION_INVALID);
                    }
                }
                $totalBytes += $size;
                $files[] = $childRelative;
                if ($totalBytes > self::MAX_PACKAGE_BYTES || count($files) > self::MAX_PACKAGE_FILES) {
                    $this->fail(ManifestErrorCode::PACKAGE_CONTENT_LIMIT_EXCEEDED);
                }
            }
        };
        $walk($packageRoot, '', 0);

        return $files;
    }

    /** @return list<string> */
    private function entries(string $directory): array
    {
        $entries = scandir($directory);
        if (! is_array($entries)) {
            $this->fail(ManifestErrorCode::PACKAGE_PATH_INVALID);
        }
        if (count($entries) > self::MAX_DIRECTORY_ENTRIES + 2) {
            $this->fail(ManifestErrorCode::PACKAGE_CONTENT_LIMIT_EXCEEDED);
        }

        return array_values(array_filter($entries, static fn (string $entry): bool => $entry !== '.' && $entry !== '..'));
    }

    private function canonicalDirectory(string $path): string
    {
        $realPath = realpath($path);
        if ($realPath === false || ! is_dir($realPath) || is_link($path) || $this->normalizePath($realPath) !== $this->normalizePath($path)) {
            $this->fail(ManifestErrorCode::PACKAGE_PATH_INVALID);
        }

        return $realPath;
    }

    private function assertDirectory(string $path): void
    {
        $realPath = realpath($path);
        if ($realPath === false || ! is_dir($realPath) || is_link($path) || $this->normalizePath($realPath) !== $this->normalizePath($path)) {
            $this->fail(ManifestErrorCode::PACKAGE_PATH_INVALID);
        }
    }

    private function isCanonicalNamespace(string $namespace): bool
    {
        return preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)*$/D', $namespace) === 1;
    }

    private function isWithin(string $path, string $root): bool
    {
        $path = $this->normalizePath($path);
        $root = rtrim($this->normalizePath($root), '/').'/';

        return str_starts_with($path.'/', $root);
    }

    private function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', rtrim($path, '/\\'));

        return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
    }

    private function fail(string $code): never
    {
        throw new PluginValidationException($code);
    }
}
