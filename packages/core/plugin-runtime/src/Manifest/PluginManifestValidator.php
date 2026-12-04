<?php

namespace MasterCore\PluginRuntime\Manifest;

use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\PluginManifest;
use MasterCore\PluginRuntime\Data\PackageAuthenticity;
use MasterCore\PluginRuntime\Exceptions\PluginValidationException;
use MasterCore\PluginRuntime\PluginApiVersion;
use MasterCore\PluginRuntime\Support\DuplicateJsonKeyDetector;
use MasterCore\PluginRuntime\Contributions\DeclarativeContributionValidator;
use MasterCore\PluginRuntime\Configuration\PluginConfigurationValidator;
use Throwable;

final class PluginManifestValidator
{
    private const MAX_MANIFEST_BYTES = 65536;

    /** @param list<string> $packageFiles */
    public function validate(string $json, string $packageIdentity, string $packageVersion, string $packageRoot, array $packageFiles, ?array $signature = null): PluginDescriptor
    {
        return $this->validateManifest($json, $packageIdentity, $packageVersion, $packageRoot, $packageFiles, $signature, false);
    }

    /**
     * Validates catalog metadata while retaining a structurally valid package whose Core API
     * constraint is incompatible. Installation must continue to call strict validate().
     *
     * @param list<string> $packageFiles
     */
    public function validateForCatalog(string $json, string $packageIdentity, string $packageVersion, string $packageRoot, array $packageFiles, ?array $signature = null): PluginDescriptor
    {
        return $this->validateManifest($json, $packageIdentity, $packageVersion, $packageRoot, $packageFiles, $signature, true);
    }

    /** @param list<string> $packageFiles */
    private function validateManifest(string $json, string $packageIdentity, string $packageVersion, string $packageRoot, array $packageFiles, ?array $signature, bool $allowApiIncompatibleForCatalog): PluginDescriptor
    {
        if (strlen($json) > self::MAX_MANIFEST_BYTES) {
            $this->fail(ManifestErrorCode::MANIFEST_TOO_LARGE);
        }
        if (! str_starts_with(ltrim($json), '{')) {
            $this->fail(ManifestErrorCode::MANIFEST_JSON_INVALID);
        }
        try {
            $manifest = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->fail(ManifestErrorCode::MANIFEST_JSON_INVALID);
        }
        if (! is_array($manifest)) {
            $this->fail(ManifestErrorCode::MANIFEST_JSON_INVALID);
        }
        if (DuplicateJsonKeyDetector::containsDuplicateKeys($json)) {
            $this->fail(ManifestErrorCode::JSON_DUPLICATE_KEY);
        }

        if (array_key_exists('composer', $manifest) || array_key_exists('files', $manifest)) {
            $this->fail(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN);
        }
        $this->assertNoExecutableMetadata($manifest);
        $this->assertKeys($manifest, ['schema_version', 'id', 'name', 'description', 'version', 'core_api', 'dependencies', 'permissions', 'resources', 'configuration', 'configuration_schema', 'contributions']);
        foreach (['schema_version', 'id', 'name', 'version', 'core_api'] as $required) {
            if (! array_key_exists($required, $manifest)) {
                $this->fail(ManifestErrorCode::MANIFEST_FIELD_INVALID);
            }
        }
        if ($manifest['schema_version'] !== 1) {
            $this->fail(ManifestErrorCode::MANIFEST_SCHEMA_UNSUPPORTED);
        }

        $id = $manifest['id'];
        if (! is_string($id) || ! preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D', $id)) {
            $this->fail(ManifestErrorCode::PLUGIN_ID_INVALID);
        }
        $name = $manifest['name'];
        if (! is_string($name) || trim($name) === '' || strlen($name) > 120 || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            $this->fail(ManifestErrorCode::MANIFEST_FIELD_INVALID);
        }
        $description = $manifest['description'] ?? null;
        if ($description !== null && (! is_string($description) || strlen($description) > 500)) {
            $this->fail(ManifestErrorCode::MANIFEST_FIELD_INVALID);
        }
        $version = $manifest['version'];
        if (! is_string($version) || strlen($version) > 100 || ! VersionConstraint::isVersion($version)) {
            $this->fail(ManifestErrorCode::VERSION_INVALID);
        }
        $coreApi = $manifest['core_api'];
        if (! is_string($coreApi) || ! VersionConstraint::isConstraint($coreApi)) {
            $this->fail(ManifestErrorCode::CONSTRAINT_INVALID);
        }
        if (! $allowApiIncompatibleForCatalog && ! VersionConstraint::satisfies(PluginApiVersion::VERSION, $coreApi)) {
            $this->fail(ManifestErrorCode::API_INCOMPATIBLE);
        }

        $this->validatePackageIdentity($packageIdentity, $id, $version, $packageVersion, $packageRoot);
        $dependencies = $this->validateDependencies($manifest['dependencies'] ?? [], $id);
        $permissions = $this->validatePermissions($manifest['permissions'] ?? [], $id);
        $resources = $this->validateResources($manifest['resources'] ?? [], $packageRoot, $packageFiles);
        $configuration = $this->validateConfiguration($manifest['configuration'] ?? null);
        $configurationSchema = $this->validateConfigurationSchema($manifest['configuration_schema'] ?? []);
        if ($configurationSchema !== []) {
            $configurationData = $configuration['data'] ?? [];
            $checkedConfiguration = (new PluginConfigurationValidator())->validate($configurationSchema, $configurationData, false, false);
            if (! $checkedConfiguration['valid']) $this->fail(ManifestErrorCode::CONFIGURATION_INVALID);
            $configuration = ['schema_version'=>1,'data'=>$checkedConfiguration['data']];
        }
        $contributions = $this->validateContributions($manifest['contributions'] ?? [], $id, array_keys($permissions));
        $validatedManifest = new PluginManifest(1, $id, $name, $description, $version, $coreApi, $dependencies, $permissions, $resources, $configuration, $contributions, $configurationSchema);

        return new PluginDescriptor(
            manifest: $validatedManifest,
            composerPackage: $packageIdentity,
            composerVersion: $packageVersion,
            packageRoot: realpath($packageRoot) ?: $packageRoot,
            manifestSha256: hash('sha256', $json),
            packageMetadata: ['format' => 'master-core-data-package-v1', 'identity' => $packageIdentity, 'version' => $packageVersion],
            authenticity: new PackageAuthenticity(
                signaturePresent: ($signature['signature'] ?? 'missing') === 'missing' ? 'no' : 'yes',
                signature: $signature['signature'] ?? 'missing',
                publisherIdentified: is_string($signature['publisher_id'] ?? null) ? 'yes' : 'no',
                publisherId: $signature['publisher_id'] ?? null,
                keyId: $signature['key_id'] ?? null,
                publisherTrust: $signature['publisher'] ?? 'unknown',
                reason: $signature['reason'] ?? null,
                futureActivationEligibility: ($signature['publisher'] ?? null) === 'trusted' && ($signature['signature'] ?? null) === 'valid' ? 'trust_verified_pending_other_gates' : 'ineligible',
            ),
        );
    }

    private function validatePackageIdentity(string $packageIdentity, string $id, string $version, string $packageVersion, string $packageRoot): void
    {
        if (! preg_match('~^(?<namespace>[a-z0-9]+(?:\.[a-z0-9]+)*)/master-core-plugin-(?<slug>[a-z0-9]+(?:-[a-z0-9]+)*)$~D', $packageIdentity, $matches)) {
            $this->fail(ManifestErrorCode::PACKAGE_NAME_INVALID);
        }
        if ($id !== $matches['namespace'].'.'.$matches['slug'] || strlen($packageVersion) > 100 || ! VersionConstraint::isVersion($packageVersion) || ! VersionConstraint::isVersion($version) || $packageVersion !== $version) {
            $this->fail(ManifestErrorCode::PACKAGE_IDENTITY_MISMATCH);
        }
        $root = realpath($packageRoot);
        if ($root === false || ! is_dir($root)) {
            $this->fail(ManifestErrorCode::PACKAGE_METADATA_INVALID);
        }

    }

    private function validateDependencies(mixed $dependencies, string $id): array
    {
        if (! is_array($dependencies)) {
            $this->fail(ManifestErrorCode::DEPENDENCY_INVALID);
        }
        $this->assertKeys($dependencies, ['composer', 'plugins'], ManifestErrorCode::DEPENDENCY_INVALID);
        $result = ['composer' => [], 'plugins' => []];
        foreach (['composer', 'plugins'] as $kind) {
            $items = $dependencies[$kind] ?? [];
            if (! is_array($items)) {
                $this->fail(ManifestErrorCode::DEPENDENCY_INVALID);
            }
            foreach ($items as $name => $constraint) {
                if (! is_string($name) || ! is_string($constraint) || ! VersionConstraint::isConstraint($constraint)) {
                    $this->fail(ManifestErrorCode::DEPENDENCY_INVALID);
                }
                $validName = $kind === 'composer'
                    ? preg_match('~^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$~D', $name) === 1
                    : preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D', $name) === 1;
                if (! $validName || ($kind === 'plugins' && $name === $id)) {
                    $this->fail(ManifestErrorCode::DEPENDENCY_INVALID);
                }
                $result[$kind][$name] = $constraint;
            }
        }
        return $result;
    }

    private function validatePermissions(mixed $permissions, string $id): array
    {
        if (! is_array($permissions)) {
            $this->fail(ManifestErrorCode::PERMISSION_INVALID);
        }
        foreach ($permissions as $name => $definition) {
            if (! is_string($name) || ! str_starts_with($name, $id.'.') || ! preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D', $name)) {
                $this->fail(ManifestErrorCode::PERMISSION_NAMESPACE_MISMATCH);
            }
            if (! is_array($definition)) {
                $this->fail(ManifestErrorCode::PERMISSION_INVALID);
            }
            $this->assertKeys($definition, ['group', 'description'], ManifestErrorCode::PERMISSION_INVALID);
            if (! is_string($definition['group'] ?? null) || trim($definition['group']) === '' || strlen($definition['group']) > 80 || ! is_string($definition['description'] ?? null) || trim($definition['description']) === '' || strlen($definition['description']) > 256) {
                $this->fail(ManifestErrorCode::PERMISSION_INVALID);
            }
        }
        return $permissions;
    }

    /** @param list<string> $packageFiles */
    private function validateResources(mixed $resources, string $packageRoot, array $packageFiles): array
    {
        if (! is_array($resources)) {
            $this->fail(ManifestErrorCode::MANIFEST_FIELD_INVALID);
        }
        $this->assertKeys($resources, ['files']);
        $paths = $resources['files'] ?? [];
        if (! is_array($paths) || ! array_is_list($paths)) {
            $this->fail(ManifestErrorCode::RESOURCE_PATH_INVALID);
        }
        if (count($paths) > 128) {
            $this->fail(ManifestErrorCode::PACKAGE_CONTENT_LIMIT_EXCEEDED);
        }
        foreach ($paths as $path) {
            if (! is_string($path) || ! str_starts_with($path, 'resources/') || $path === 'resources/') {
                $this->fail(ManifestErrorCode::RESOURCE_PATH_INVALID);
            }
            $resolved = $this->assertContainedPath($path, $packageRoot);
            if (! is_file($resolved) || ! in_array($path, $packageFiles, true)) {
                $this->fail(ManifestErrorCode::RESOURCE_PATH_MISSING);
            }
        }

        return $resources;
    }

    private function validateConfiguration(mixed $configuration): ?array
    {
        if ($configuration === null) {
            return null;
        }
        if (! is_array($configuration)) {
            $this->fail(ManifestErrorCode::CONFIGURATION_INVALID);
        }
        $this->assertKeys($configuration, ['schema_version', 'data'], ManifestErrorCode::CONFIGURATION_INVALID);
        if (($configuration['schema_version'] ?? null) !== 1 || ! array_key_exists('data', $configuration) || ! is_array($configuration['data'])) {
            $this->fail(ManifestErrorCode::CONFIGURATION_INVALID);
        }
        $nodes = 0;
        $this->validateConfigurationValue($configuration['data'], 0, $nodes);

        return $configuration;
    }

    private function validateConfigurationSchema(mixed $schema): array
    {
        if (!is_array($schema) || ($schema !== [] && array_is_list($schema))) $this->fail(ManifestErrorCode::CONFIGURATION_INVALID);
        $errors=(new PluginConfigurationValidator())->validateSchema($schema);
        if ($errors!==[]) $this->fail(ManifestErrorCode::CONFIGURATION_INVALID);
        return $schema;
    }

    private function validateConfigurationValue(mixed $value, int $depth, int &$nodes): void
    {
        $nodes++;
        if ($depth > 16 || $nodes > 512) {
            $this->fail(ManifestErrorCode::CONFIGURATION_INVALID);
        }
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                if ((! is_int($key) && (! is_string($key) || strlen($key) > 128)) || (is_string($child) && strlen($child) > 4096)) {
                    $this->fail(ManifestErrorCode::CONFIGURATION_INVALID);
                }
                $this->validateConfigurationValue($child, $depth + 1, $nodes);
            }
            return;
        }
        if (! is_null($value) && ! is_bool($value) && ! is_int($value) && ! is_float($value) && ! is_string($value)) {
            $this->fail(ManifestErrorCode::CONFIGURATION_INVALID);
        }
    }

    private function assertNoExecutableMetadata(mixed $value, bool $declarativeContribution = false): void
    {
        if (! is_array($value)) {
            return;
        }
        $forbidden = ['provider', 'providers', 'autoload', 'scripts', 'class', 'classmap', 'installer', 'callback', 'handler', 'listener', 'controller', 'routes', 'scheduler', 'queue', 'entrypoint'];
        foreach ($value as $key => $child) {
            if (is_string($key) && (in_array(strtolower($key), $forbidden, true) || (strtolower($key)==='route' && ! $declarativeContribution))) {
                $this->fail(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN);
            }
            $this->assertNoExecutableMetadata($child, $declarativeContribution || $key === 'contributions');
        }
    }

    private function validateContributions(mixed $contributions, string $pluginId, array $declaredPermissions): array
    {
        if (!is_array($contributions) || !array_is_list($contributions)) $this->fail(ManifestErrorCode::CONTRIBUTION_INVALID);
        $result=(new DeclarativeContributionValidator())->validate($contributions,$pluginId,$declaredPermissions);
        if (!$result['valid']) $this->fail(ManifestErrorCode::CONTRIBUTION_INVALID);
        return $result['items'];
    }

    private function assertContainedPath(string $path, string $packageRoot): string
    {
        if (! $this->isSafeRelativePath($path)) {
            $this->fail(ManifestErrorCode::RESOURCE_PATH_INVALID);
        }
        $root = realpath($packageRoot);
        if ($root !== false && $this->containsSymlink($root, $path)) {
            $this->fail(ManifestErrorCode::RESOURCE_PATH_INVALID);
        }
        $resolved = $root === false ? false : realpath($root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path));
        if ($root === false || $resolved === false || ! $this->isWithin($resolved, $root)) {
            $this->fail(ManifestErrorCode::RESOURCE_PATH_MISSING);
        }
        return $resolved;
    }

    private function containsSymlink(string $root, string $relativePath): bool
    {
        $current = $root;
        foreach (explode('/', str_replace('\\', '/', $relativePath)) as $segment) {
            if ($segment === '') {
                continue;
            }
            $current .= DIRECTORY_SEPARATOR.$segment;
            if (is_link($current)) {
                return true;
            }
        }
        return false;
    }

    private function isSafeRelativePath(string $path): bool
    {
        if ($path === '' || strlen($path) > 512 || str_contains($path, "\0") || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)) {
            return false;
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_contains($segment, ':')) {
                return false;
            }
        }
        return true;
    }

    private function isWithin(string $path, string $root): bool
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        return str_starts_with($path.DIRECTORY_SEPARATOR, $root);
    }

    private function assertKeys(array $value, array $allowed, string $errorCode = ManifestErrorCode::MANIFEST_UNKNOWN_FIELD): void
    {
        if (array_diff(array_keys($value), $allowed) !== []) {
            $this->fail($errorCode);
        }
    }

    private function fail(string $errorCode): never
    {
        throw new PluginValidationException($errorCode);
    }
}
