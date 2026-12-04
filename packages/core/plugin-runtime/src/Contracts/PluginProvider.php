<?php

namespace MasterCore\PluginRuntime\Contracts;

use MasterCore\PluginRuntime\Contracts\PluginContext;

interface PluginProvider
{
    public function register(PluginContext $context): void;

    public function boot(PluginContext $context): void;
}
