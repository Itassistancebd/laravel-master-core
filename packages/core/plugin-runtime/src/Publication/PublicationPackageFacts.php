<?php

namespace MasterCore\PluginRuntime\Publication;

use Illuminate\Support\Str;
use InvalidArgumentException;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Manifest\VersionConstraint;
use MasterCore\PluginRuntime\PluginApiVersion;

final readonly class PublicationPackageFacts
{
    /** @param array<string, mixed> $manifestSnapshot
     *  @param array<string, mixed> $dependencySnapshot
     *  @param list<array{id:string,description:string}> $permissionSnapshot
     */
    public function __construct(
        public PublicationBinding $binding,
        public string $manifestSha256,
        public string $signatureStatus,
        public string $publisherTrustStatus,
        public string $compatibilityStatus,
        public string $dependencyStatus,
        public array $manifestSnapshot,
        public array $dependencySnapshot,
        public array $permissionSnapshot,
    ) {
        if (! preg_match('/^[a-f0-9]{64}$/D', $manifestSha256)
            || ! in_array($signatureStatus, ['valid', 'invalid', 'missing', 'unverifiable'], true)
            || ! in_array($publisherTrustStatus, ['trusted', 'untrusted', 'unknown', 'unavailable'], true)
            || ! in_array($compatibilityStatus, ['compatible', 'incompatible'], true)
            || ! in_array($dependencyStatus, ['satisfied', 'blocked'], true)
            || strlen(json_encode([$manifestSnapshot, $dependencySnapshot, $permissionSnapshot], JSON_THROW_ON_ERROR)) > 16384) {
            throw new InvalidArgumentException('Publication package facts are invalid.');
        }

        $manifestKeys = array_keys($manifestSnapshot);
        sort($manifestKeys, SORT_STRING);
        if ($manifestKeys !== ['core_api', 'id', 'name', 'schema_version', 'version']
            || ($manifestSnapshot['schema_version'] ?? null) !== 1
            || ($manifestSnapshot['id'] ?? null) !== $binding->pluginId
            || ($manifestSnapshot['version'] ?? null) !== $binding->packageVersion
            || ! is_string($manifestSnapshot['name'] ?? null)
            || ! is_string($manifestSnapshot['core_api'] ?? null)
            || $this->sortedKeys($dependencySnapshot) !== ['composer', 'plugins']
            || ! is_array($dependencySnapshot['composer'])
            || ! is_array($dependencySnapshot['plugins'])
            || ! VersionConstraint::isConstraint($manifestSnapshot['core_api'])
            || strlen($manifestSnapshot['name']) > 120
            || preg_match('/[\x00-\x1F\x7F]/', $manifestSnapshot['name'])
            || count($permissionSnapshot) > 256
            || ! $this->validPermissionSnapshot($permissionSnapshot, $binding->pluginId)) {
            throw new InvalidArgumentException('Publication package snapshots are invalid.');
        }

        foreach (['composer', 'plugins'] as $kind) {
            if (count($dependencySnapshot[$kind]) > 256) {
                throw new InvalidArgumentException('Publication dependency snapshot is too large.');
            }
            foreach ($dependencySnapshot[$kind] as $name => $constraint) {
                if (! is_string($name) || ! is_string($constraint) || ! VersionConstraint::isConstraint($constraint)) {
                    throw new InvalidArgumentException('Publication dependency snapshot is invalid.');
                }
            }
        }
    }

    public static function fromDescriptor(PluginDescriptor $descriptor, string $contentSha256): self
    {
        $manifest = $descriptor->manifest;
        $authenticity = $descriptor->authenticity;
        $signatureStatus = in_array($authenticity->signature, ['valid', 'invalid', 'missing', 'unverifiable'], true)
            ? $authenticity->signature
            : 'unverifiable';
        $trustStatus = in_array($authenticity->publisherTrust, ['trusted', 'untrusted', 'unknown', 'unavailable'], true)
            ? $authenticity->publisherTrust
            : 'unavailable';
        $dependencies = $manifest->dependencies;
        ksort($dependencies['composer'], SORT_STRING);
        ksort($dependencies['plugins'], SORT_STRING);
        $permissions = [];
        foreach ($manifest->permissions as $id => $definition) {
            $description = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', strip_tags((string) ($definition['description'] ?? ''))) ?? '');
            $permissions[] = ['id' => $id, 'description' => Str::limit($description, 256, '')];
        }
        usort($permissions, static fn (array $left, array $right): int => strcmp($left['id'], $right['id']));

        return new self(
            new PublicationBinding(
                $manifest->id,
                $descriptor->composerPackage,
                $descriptor->composerVersion,
                $contentSha256,
                $authenticity->publisherId,
                $authenticity->keyId,
            ),
            $descriptor->manifestSha256,
            $signatureStatus,
            $trustStatus,
            VersionConstraint::satisfies(PluginApiVersion::VERSION, $manifest->coreApi) ? 'compatible' : 'incompatible',
            $descriptor->dependencyStatus === 'satisfied' && $descriptor->dependencyIssues === [] ? 'satisfied' : 'blocked',
            [
                'schema_version' => $manifest->schemaVersion,
                'id' => $manifest->id,
                'name' => Str::limit($manifest->name, 120, ''),
                'version' => $manifest->version,
                'core_api' => $manifest->coreApi,
            ],
            $dependencies,
            $permissions,
        );
    }

    /** @return array<string, mixed> */
    public function databaseValues(): array
    {
        return [
            ...$this->binding->toArray(),
            'manifest_sha256' => $this->manifestSha256,
            'signature_status' => $this->signatureStatus,
            'publisher_trust_status' => $this->publisherTrustStatus,
            'compatibility_status' => $this->compatibilityStatus,
            'dependency_status' => $this->dependencyStatus,
            'manifest_snapshot' => json_encode($this->manifestSnapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'dependency_snapshot' => json_encode($this->dependencySnapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'permission_snapshot' => json_encode($this->permissionSnapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ];
    }

    /** @param array<string, mixed> $value @return list<string> */
    private function sortedKeys(array $value): array
    {
        $keys = array_keys($value);
        sort($keys, SORT_STRING);

        return $keys;
    }

    /** @param list<array{id:string,description:string}> $permissions */
    private function validPermissionSnapshot(array $permissions, string $pluginId): bool
    {
        $previous = null;
        foreach ($permissions as $permission) {
            if (! is_array($permission)
                || array_keys($permission) !== ['id', 'description']
                || ! is_string($permission['id'] ?? null)
                || ! is_string($permission['description'] ?? null)
                || ! str_starts_with($permission['id'], $pluginId.'.')
                || ! preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D', $permission['id'])
                || strlen($permission['description']) > 256
                || preg_match('/[<>\x00-\x1F\x7F]/', $permission['description'])
                || trim($permission['description']) === ''
                || ($previous !== null && strcmp($previous, $permission['id']) >= 0)) {
                return false;
            }
            $previous = $permission['id'];
        }

        return true;
    }
}
