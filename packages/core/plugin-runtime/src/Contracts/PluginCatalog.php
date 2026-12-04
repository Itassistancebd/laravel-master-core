<?php

namespace MasterCore\PluginRuntime\Contracts;

use MasterCore\PluginRuntime\Data\PluginDescriptor;

interface PluginCatalog
{
    /** @return list<PluginDescriptor> */
    public function all(): array;

    public function find(string $pluginId): ?PluginDescriptor;
}
