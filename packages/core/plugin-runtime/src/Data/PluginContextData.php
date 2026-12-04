<?php

namespace MasterCore\PluginRuntime\Data;

use MasterCore\PluginRuntime\Contracts\PluginContext;
use MasterCore\PluginRuntime\PluginApiVersion;

final readonly class PluginContextData implements PluginContext
{
    public function __construct(
        private string $id,
        private string $version,
    ) {}

    public function pluginId(): string
    {
        return $this->id;
    }

    public function pluginVersion(): string
    {
        return $this->version;
    }

    public function apiVersion(): string
    {
        return PluginApiVersion::VERSION;
    }
}
