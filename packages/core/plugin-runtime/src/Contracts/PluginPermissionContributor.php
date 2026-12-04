<?php

namespace MasterCore\PluginRuntime\Contracts;

interface PluginPermissionContributor
{
    /** @return array<string, array{group: string, description: string}> */
    public function permissions(): array;
}
