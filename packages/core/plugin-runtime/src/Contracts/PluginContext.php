<?php

namespace MasterCore\PluginRuntime\Contracts;

/** Immutable identity context. Runtime registration capabilities are added only in the bootstrap stage. */
interface PluginContext
{
    public function pluginId(): string;

    public function pluginVersion(): string;

    public function apiVersion(): string;
}
