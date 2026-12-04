<?php

namespace MasterCore\PluginRuntime\Data;

final readonly class PluginManifest
{
    /** @param array<string, mixed> $dependencies
     *  @param array<string, array{group: string, description: string}> $permissions
     *  @param array<string, mixed> $resources
     */
    public function __construct(
        public int $schemaVersion,
        public string $id,
        public string $name,
        public ?string $description,
        public string $version,
        public string $coreApi,
        public array $dependencies,
        public array $permissions,
        public array $resources,
        public ?array $configuration,
        /** @var list<array<string, mixed>> */
        public array $contributions = [],
        /** @var array<string, array<string, mixed>> */
        public array $configurationSchema = [],
    ) {}
}
