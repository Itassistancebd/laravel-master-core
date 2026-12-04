<?php

namespace MasterCore\PluginRuntime\Registry;

use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Exceptions\PluginValidationException;
use MasterCore\PluginRuntime\Manifest\ManifestErrorCode;

final class PluginRegistry implements PluginCatalog
{
    /** @var array<string, PluginDescriptor> */
    private array $plugins = [];

    /** @var array<string, true> */
    private array $composerPackages = [];

    public function add(PluginDescriptor $descriptor): void
    {
        $id = $descriptor->manifest->id;
        if (isset($this->plugins[$id])) {
            throw new PluginValidationException(ManifestErrorCode::DUPLICATE_PLUGIN_ID);
        }
        if (isset($this->composerPackages[$descriptor->composerPackage])) {
            throw new PluginValidationException(ManifestErrorCode::DUPLICATE_COMPOSER_PACKAGE);
        }
        $this->plugins[$id] = $descriptor;
        $this->composerPackages[$descriptor->composerPackage] = true;
    }

    /** @return list<PluginDescriptor> */
    public function all(): array
    {
        return array_values($this->plugins);
    }

    public function find(string $pluginId): ?PluginDescriptor
    {
        return $this->plugins[$pluginId] ?? null;
    }
}
