<?php

namespace MasterCore\PluginRuntime\Bootstrap;

use Illuminate\Foundation\PackageManifest;
use Illuminate\Support\Collection;
use RuntimeException;
use Throwable;

/**
 * Validates plugin Composer metadata and keeps Laravel's package manifest in
 * sync before Laravel registers configured service providers.
 */
final class PluginProviderMetadataGuard
{
    public const IMPLEMENTATION_ID = 'itassistance-bd/laravel-master-core-plugin-runtime:provider-guard-v1';
    private const MAX_DEVELOPMENT_INSTALLED_METADATA_BYTES = 16777216;

    public static function implementationId(): string
    {
        return self::IMPLEMENTATION_ID;
    }

    public static function validateAndRefresh(PackageManifest $manifest, mixed $verifiedResult = null): void
    {
        $basePath = rtrim($manifest->basePath, '/\\');
        $development = self::isAuthorizedDevelopmentResult($verifiedResult, $basePath);
        $evidence = $development ? null : self::authenticateResult($verifiedResult);
        $vendorPath = self::normalizePath($manifest->vendorPath);
        $expectedVendorPath = self::normalizePath($basePath.DIRECTORY_SEPARATOR.'vendor');

        if ($vendorPath !== $expectedVendorPath) {
            self::fail('vendor_path_unsupported');
        }

        $resolvedVendorPath = realpath($manifest->vendorPath);
        if (is_link($manifest->vendorPath) || $resolvedVendorPath === false ||
            self::normalizePath($resolvedVendorPath) !== $expectedVendorPath) {
            self::fail('vendor_path_unsupported');
        }

        $installedPath = $manifest->vendorPath.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json';
        if (self::isUnsafeTarget($installedPath) || ! is_file($installedPath)) {
            self::fail('installed_metadata_unavailable');
        }

        $installedBytes = $development
            ? self::readDevelopmentFile($installedPath, 'installed_metadata_unavailable')
            : self::readVerifiedFile($installedPath, $evidence->installedInventorySha256, 'installed_inventory_digest_mismatch', self::MAX_DEVELOPMENT_INSTALLED_METADATA_BYTES);

        try {
            $installed = json_decode($installedBytes, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            self::fail('installed_metadata_invalid');
        }

        $packages = self::installedPackages($installed);
        self::validatePackages($packages);

        if ($development) {
            $rootIgnore = self::rootPackagesToIgnoreForDevelopment($basePath);
            $expected = self::developmentManifest($packages, $rootIgnore);
            self::refreshManifest($basePath, $manifest->manifestPath, $expected);

            return;
        }

        if (($installed['dev'] ?? null) !== false) {
            self::fail('development_package_in_production');
        }

        self::readVerifiedFile(
            $basePath.DIRECTORY_SEPARATOR.'composer.lock',
            $evidence->composerLockSha256,
            'composer_lock_digest_mismatch',
        );
        $rootIgnore = self::rootPackagesToIgnore($basePath, $evidence->composerManifestSha256);
        $classificationBytes = self::readVerifiedFile(
            $basePath.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core-dependency-classification.json',
            $evidence->classificationSha256,
            'classification_artifact_digest_mismatch',
        );
        $classified = self::validatedClassification($classificationBytes, $packages, $evidence, $basePath);
        self::enforceClassification($packages, $classified);

        $expected = self::expectedManifest($packages, $manifest->vendorPath, $rootIgnore, $classified);
        self::refreshManifest($basePath, $manifest->manifestPath, $expected);
    }

    private static function isAuthorizedDevelopmentResult(mixed $result, string $basePath): bool
    {
        if (! $result instanceof \MasterCoreReleaseIntegrityResult ||
            ! class_exists(\MasterCoreReleaseIntegrityVerifier::class, false) ||
            ! \MasterCoreReleaseIntegrityVerifier::isIssuedDevelopmentResult($result, $basePath)) {
            return false;
        }

        if ((defined('MASTER_CORE_RELEASE_VERIFICATION_STATUS') &&
                constant('MASTER_CORE_RELEASE_VERIFICATION_STATUS') !== 'NON_PRODUCTION_UNVERIFIED') ||
            defined('MASTER_CORE_VERIFIED_RELEASE_ID')) {
            return false;
        }

        return true;
    }

    /** @param array<int, array<string, mixed>> $packages @param list<string> $rootIgnore @return array<string, mixed> */
    private static function developmentManifest(array $packages, array $rootIgnore): array
    {
        $ignore = $rootIgnore;
        $ignoreAll = in_array('*', $ignore, true);
        $manifest = [];

        foreach ($packages as $package) {
            if (self::isPluginPackageCandidate($package)) {
                continue;
            }

            $name = $package['name'];
            $configuration = $package['extra']['laravel'] ?? [];
            $providers = $configuration['providers'] ?? [];
            if (! is_array($providers) || ! array_is_list($providers)) {
                self::fail('installed_package_invalid');
            }
            foreach ($providers as $provider) {
                if (! is_string($provider) || preg_match('/\\A[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*\\z/D', $provider) !== 1) {
                    self::fail('installed_package_invalid');
                }
            }

            if ($configuration !== []) {
                $manifest[$name] = $configuration;
                $ignore = array_merge($ignore, $configuration['dont-discover'] ?? []);
            }
        }

        foreach ($manifest as $name => $_configuration) {
            if ($ignoreAll || in_array($name, $ignore, true)) {
                unset($manifest[$name]);
            }
        }

        return $manifest;
    }

    /** @return list<string> */
    private static function rootPackagesToIgnoreForDevelopment(string $basePath): array
    {
        $path = $basePath.DIRECTORY_SEPARATOR.'composer.json';
        $bytes = self::readDevelopmentFile($path, 'root_composer_metadata_invalid');
        try {
            $root = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            self::fail('root_composer_metadata_invalid');
        }
        if (! is_array($root)) {
            self::fail('root_composer_metadata_invalid');
        }
        $ignore = $root['extra']['laravel']['dont-discover'] ?? [];
        if (! is_array($ignore) || ! array_is_list($ignore)) {
            self::fail('root_composer_metadata_invalid');
        }
        foreach ($ignore as $name) {
            if (! is_string($name)) {
                self::fail('root_composer_metadata_invalid');
            }
        }

        return $ignore;
    }

    private static function readDevelopmentFile(string $path, string $code): string
    {
        return self::readSafeFile($path, $code, self::MAX_DEVELOPMENT_INSTALLED_METADATA_BYTES);
    }

    /** @param array<string, mixed> $expected */
    private static function refreshManifest(string $basePath, string $cachePath, array $expected): void
    {
        $expectedBytes = '<?php return '.var_export($expected, true).';';
        self::assertSafeCachePath($basePath, $cachePath);
        if (self::fileMatches($cachePath, $expectedBytes)) {
            return;
        }

        self::replaceManifestFile($cachePath, $expectedBytes);

        clearstatcache(true, $cachePath);
        self::assertSafeCachePath($basePath, $cachePath);
        if (! self::fileMatches($cachePath, $expectedBytes)) {
            self::fail('manifest_verification_failed');
        }
    }

    /** @return array<int, array<string, mixed>> */
    private static function installedPackages(mixed $installed): array
    {
        if (! is_array($installed)) {
            self::fail('installed_metadata_invalid');
        }

        $packages = array_key_exists('packages', $installed) ? $installed['packages'] : $installed;
        if (! is_array($packages) || ! array_is_list($packages)) {
            self::fail('installed_metadata_invalid');
        }

        return $packages;
    }

    /** @param array<int, array<string, mixed>> $packages */
    private static function validatePackages(array $packages): void
    {
        $seen = [];

        foreach ($packages as $package) {
            if (! is_array($package) || ! isset($package['name']) || ! is_string($package['name']) || $package['name'] === '') {
                self::fail('installed_package_invalid');
            }

            $name = $package['name'];
            if (! preg_match('~^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$~D', $name)) {
                self::fail('installed_package_invalid');
            }
            if (isset($seen[$name])) {
                self::fail('installed_package_invalid');
            }
            $seen[$name] = true;

            if (self::isPluginPackageCandidate($package)) {
                // Plugin packages are catalog data only. Do not let their Laravel
                // metadata participate in Composer package provider discovery.
                continue;
            }

            if (array_key_exists('extra', $package) && ! is_array($package['extra'])) {
                self::fail('installed_package_invalid');
            }

            $extra = $package['extra'] ?? [];
            if (array_key_exists('laravel', $extra) && ! is_array($extra['laravel'])) {
                self::fail('installed_package_invalid');
            }

            $laravel = $extra['laravel'] ?? [];
            if (array_key_exists('dont-discover', $laravel) && ! is_array($laravel['dont-discover'])) {
                self::fail('installed_package_invalid');
            }

            if (array_key_exists('dont-discover', $laravel)) {
                foreach ($laravel['dont-discover'] as $ignoredPackage) {
                    if (! is_string($ignoredPackage)) {
                        self::fail('installed_package_invalid');
                    }
                }
            }

        }
    }

    /** @param array<string, mixed> $package */
    private static function isPluginPackageCandidate(array $package): bool
    {
        if (! class_exists('MasterCorePackageClassification', false)) {
            self::fail('canonical_classification_unavailable');
        }
        $name = $package['name'] ?? '';
        $type = $package['type'] ?? null;
        if (! is_string($name) || ($type !== null && ! is_string($type))) {
            self::fail('installed_package_invalid');
        }

        return \MasterCorePackageClassification::identity($name, $type) === \MasterCorePackageClassification::IDENTITY_PLUGIN;
    }

    /** Consume only a verifier-issued result; status strings and copied objects are not trust. */
    private static function authenticateResult(mixed $result): \MasterCoreVerifiedReleaseEvidence
    {
        if ($result === null || ! class_exists(\MasterCoreReleaseIntegrityResult::class, false)) {
            self::fail('verification_result_unavailable');
        }
        if (! $result instanceof \MasterCoreReleaseIntegrityResult || ! $result->isProductionVerified()) {
            self::fail('production_verification_required');
        }
        if (defined('MASTER_CORE_RELEASE_VERIFICATION_STATUS') &&
            constant('MASTER_CORE_RELEASE_VERIFICATION_STATUS') !== 'PRODUCTION_VERIFIED') {
            self::fail('production_verification_required');
        }

        $evidence = $result->verifiedEvidence();
        if (! $evidence instanceof \MasterCoreVerifiedReleaseEvidence || ! $evidence->isAuthenticated()) {
            self::fail('evidence_unauthenticated');
        }
        if (defined('MASTER_CORE_VERIFIED_RELEASE_ID') &&
            ! hash_equals((string) constant('MASTER_CORE_VERIFIED_RELEASE_ID'), $evidence->releaseId)) {
            self::fail('release_identity_mismatch');
        }

        return $evidence;
    }

    private static function readVerifiedFile(string $path, string $expectedDigest, string $code, ?int $maximumBytes = null): string
    {
        $bytes = self::readSafeFile($path, $code, $maximumBytes);
        if (! hash_equals($expectedDigest, hash('sha256', $bytes))) {
            self::fail($code);
        }

        return $bytes;
    }

    /** Read the validated regular file completely; a successful predicate is not evidence of readability. */
    private static function readSafeFile(string $path, string $code, ?int $maximumBytes = null): string
    {
        if (self::isUnsafeTarget($path) || ! is_file($path)) {
            self::fail($code);
        }
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            self::fail($code);
        }
        try {
            $stat = fstat($stream);
            if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['size'] <= 0 ||
                $stat['size'] >= PHP_INT_MAX ||
                ($maximumBytes !== null && $stat['size'] > $maximumBytes) || self::isUnsafeTarget($path)) {
                self::fail($code);
            }
            $bytes = @stream_get_contents($stream, $stat['size'] + 1);
            $finalStat = fstat($stream);
            if (! is_string($bytes) || strlen($bytes) !== $stat['size'] || $finalStat === false ||
                $finalStat['size'] !== $stat['size'] || self::isUnsafeTarget($path)) {
                self::fail($code);
            }
            return $bytes;
        } finally {
            fclose($stream);
        }
    }

    /** @param array<int, array<string, mixed>> $packages @return array<string, array{version:string,reference:string,providers:list<string>,type:?string}> */
    private static function providerBearingInventory(array $packages): array
    {
        if (! class_exists('MasterCorePackageClassification', false)) {
            self::fail('canonical_classification_unavailable');
        }
        $inventory = [];
        foreach ($packages as $package) {
            $name = $package['name'] ?? null;
            $version = $package['version'] ?? null;
            if (! is_string($name) || ! is_string($version)) {
                self::fail('classification_inventory_invalid');
            }
            $laravel = $package['extra']['laravel'] ?? [];
            if (! is_array($laravel)) {
                self::fail('classification_inventory_invalid');
            }
            $providers = $laravel['providers'] ?? [];
            if (! is_array($providers)) {
                self::fail('classification_inventory_invalid');
            }
            if ($providers === []) {
                continue;
            }
            $source = $package['installation-source'] ?? null;
            if ($source !== null && ! in_array($source, ['dist', 'source'], true)) {
                self::fail('classification_inventory_invalid');
            }
            $reference = $source === 'source'
                ? ($package['source']['reference'] ?? null)
                : ($package['dist']['reference'] ?? null);
            if (! is_string($reference) || $reference === '') {
                self::fail('classification_inventory_invalid');
            }
            $type = $package['type'] ?? null;
            if ($type !== null && ! is_string($type)) {
                self::fail('classification_inventory_invalid');
            }
            $inventory[$name] = [
                'version' => $version,
                'reference' => $reference,
                'providers' => array_values($providers),
                'type' => $type,
            ];
        }

        return $inventory;
    }

    /**
     * @param array<int, array<string, mixed>> $packages
     * @return array<string, array{providers:list<string>,policy:string,classification:string}>
     */
    private static function validatedClassification(string $bytes, array $packages, \MasterCoreVerifiedReleaseEvidence $evidence, string $basePath): array
    {
        if (! class_exists(\MasterCoreDependencyClassificationValidator::class, false)) {
            $validatorPath = $basePath.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core_dependency_classification_validator.php';
            self::readSafeFile($validatorPath, 'classification_validator_unavailable');
            require_once $validatorPath;
        }
        if (! class_exists(\MasterCoreDependencyClassificationValidator::class, false)) {
            self::fail('classification_validator_unavailable');
        }

        $validated = \MasterCoreDependencyClassificationValidator::validate($bytes, self::providerBearingInventory($packages));
        if (! $validated->valid || ! is_array($validated->classification)) {
            self::fail($validated->code);
        }
        $record = $validated->classification;
        if (($record['release_id'] ?? null) !== $evidence->releaseId) {
            self::fail('release_identity_mismatch');
        }
        if (($record['build_identity'] ?? null) !== $evidence->buildIdentity) {
            self::fail('classification_build_identity_mismatch');
        }
        foreach ([
            'composer_manifest_sha256' => [$evidence->composerManifestSha256, 'composer_manifest_digest_mismatch'],
            'composer_lock_sha256' => [$evidence->composerLockSha256, 'composer_lock_digest_mismatch'],
            'installed_inventory_sha256' => [$evidence->installedInventorySha256, 'installed_inventory_digest_mismatch'],
        ] as $field => [$digest, $code]) {
            if (! hash_equals($digest, (string) ($record[$field] ?? ''))) {
                self::fail($code);
            }
        }

        $entries = $record['packages'] ?? null;
        if (! $entries instanceof \stdClass) {
            self::fail('classification_invalid');
        }
        $classified = [];
        foreach (get_object_vars($entries) as $name => $entry) {
            if (! $entry instanceof \stdClass || ! is_array($entry->providers ?? null)) {
                self::fail('classification_invalid');
            }
            $classified[$name] = [
                'providers' => array_values($entry->providers),
                'policy' => is_string($entry->policy ?? null) ? $entry->policy : '',
                'classification' => is_string($entry->classification ?? null) ? $entry->classification : '',
            ];
        }

        return $classified;
    }

    /** @param array<int, array<string, mixed>> $packages @param array<string, array{providers:list<string>,policy:string,classification:string}> $classified */
    private static function enforceClassification(array $packages, array $classified): void
    {
        $inventory = self::providerBearingInventory($packages);
        foreach ($inventory as $name => $installed) {
            if (\MasterCorePackageClassification::identity($name, $installed['type']) === \MasterCorePackageClassification::IDENTITY_PLUGIN) {
                self::fail('plugin_provider_forbidden');
            }
            if (! isset($classified[$name])) {
                self::fail('classification_missing_package');
            }
            if ($classified[$name]['providers'] !== $installed['providers']) {
                self::fail('classification_conflict');
            }
        }
        foreach ($classified as $name => $entry) {
            if (! isset($inventory[$name])) {
                self::fail('classification_stale');
            }
            $decision = \MasterCorePackageClassification::decision(
                $name,
                $inventory[$name]['type'],
                $entry['classification'],
                $entry['policy'],
            );
            if (! in_array($decision, [
                \MasterCorePackageClassification::DECISION_APPROVED_CORE,
                \MasterCorePackageClassification::DECISION_APPROVED_CORE_RUNTIME,
                \MasterCorePackageClassification::DECISION_APPROVED_OPT_IN_CORE,
                \MasterCorePackageClassification::DECISION_APPROVED_THIRD_PARTY,
                \MasterCorePackageClassification::DECISION_CONDITIONAL_PASSKEYS,
                \MasterCorePackageClassification::DECISION_APPROVED_TINKER,
            ], true)) {
                self::fail('classification_unauthorized_package');
            }
        }
    }

    /** @return list<string> */
    private static function rootPackagesToIgnore(string $basePath, string $expectedDigest): array
    {
        $path = $basePath.DIRECTORY_SEPARATOR.'composer.json';
        $bytes = self::readVerifiedFile($path, $expectedDigest, 'composer_manifest_digest_mismatch');

        try {
            $root = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            self::fail('root_composer_metadata_invalid');
        }

        if (! is_array($root)) {
            self::fail('root_composer_metadata_invalid');
        }

        $ignore = $root['extra']['laravel']['dont-discover'] ?? [];
        if (! is_array($ignore)) {
            self::fail('root_composer_metadata_invalid');
        }

        foreach ($ignore as $name) {
            if (! is_string($name)) {
                self::fail('root_composer_metadata_invalid');
            }
        }

        return array_values($ignore);
    }

    /**
     * @param array<int, array<string, mixed>> $packages
     * @param list<string> $rootIgnore
     * @param array<string, array{providers:list<string>,policy:string,classification:string}> $classified
     * @return array<string, mixed>
     */
    private static function expectedManifest(array $packages, string $vendorPath, array $rootIgnore, array $classified): array
    {
        $ignore = $rootIgnore;
        $ignoreAll = in_array('*', $ignore, true);

        $packages = array_values(array_filter($packages, static fn (array $package): bool => ! self::isPluginPackageCandidate($package)));

        $manifest = (new Collection($packages))->mapWithKeys(function (array $package) use ($vendorPath): array {
            return [str_replace($vendorPath.'/', '', $package['name']) => $package['extra']['laravel'] ?? []];
        })->each(function (array $configuration) use (&$ignore): void {
            $ignore = array_merge($ignore, $configuration['dont-discover'] ?? []);
        })->reject(function (array $configuration, string $package) use (&$ignore, $ignoreAll): bool {
            return $ignoreAll || in_array($package, $ignore, true);
        })->filter()->all();

        // Only exact, signed-classification entries may publish provider metadata.
        return array_intersect_key($manifest, array_fill_keys(array_keys($classified), true));
    }

    private static function assertSafeCachePath(string $basePath, string $cachePath): void
    {
        $expectedDirectory = realpath($basePath.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache');
        $cacheDirectory = realpath(dirname($cachePath));
        $expectedDirectoryPath = $basePath.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache';

        if ($expectedDirectory === false || $cacheDirectory === false || is_link($basePath.DIRECTORY_SEPARATOR.'bootstrap') ||
            is_link($expectedDirectoryPath) || self::normalizePath($expectedDirectory) !== self::normalizePath($expectedDirectoryPath) ||
            self::normalizePath($expectedDirectory) !== self::normalizePath($cacheDirectory) ||
            basename($cachePath) !== 'packages.php' || self::isUnsafeTarget($cachePath)) {
            self::fail('package_cache_path_unsafe');
        }

        if (file_exists($cachePath)) {
            self::readSafeFile($cachePath, 'package_cache_path_unsafe');
        }
    }

    private static function fileMatches(string $path, string $expected): bool
    {
        if (! is_file($path) || self::isUnsafeTarget($path)) {
            return false;
        }

        $actual = @file_get_contents($path);

        return is_string($actual) && hash_equals($expected, $actual);
    }

    private static function replaceManifestFile(string $path, string $contents): void
    {
        $stream = @fopen($path, 'c+b');
        if ($stream === false) {
            self::fail('manifest_rebuild_failed');
        }
        $offset = 0;
        try {
            if (! flock($stream, LOCK_EX) || ! ftruncate($stream, 0) || ! rewind($stream)) {
                self::fail('manifest_rebuild_failed');
            }
            while ($offset < strlen($contents)) {
                $written = @fwrite($stream, substr($contents, $offset));
                if (! is_int($written) || $written < 1) {
                    self::fail('manifest_rebuild_failed');
                }
                $offset += $written;
            }
            if (! fflush($stream)) {
                self::fail('manifest_rebuild_failed');
            }
        } catch (Throwable) {
            flock($stream, LOCK_UN);
            fclose($stream);
            self::fail('manifest_rebuild_failed');
        }
        flock($stream, LOCK_UN);
        fclose($stream);
    }

    private static function isUnsafeTarget(string $path): bool
    {
        if (is_link($path)) {
            return true;
        }

        $resolved = realpath($path);

        return $resolved !== false && self::normalizePath($resolved) !== self::normalizePath($path);
    }

    private static function normalizePath(string $path): string
    {
        $path = str_replace('\\', '/', rtrim($path, '/\\'));

        return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
    }

    private static function fail(string $code): never
    {
        throw new RuntimeException('Plugin provider metadata guard rejected bootstrap ['.$code.'].');
    }
}
