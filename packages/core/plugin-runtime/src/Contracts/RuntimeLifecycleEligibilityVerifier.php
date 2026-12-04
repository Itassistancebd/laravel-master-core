<?php

namespace MasterCore\PluginRuntime\Contracts;

use MasterCore\PluginRuntime\Operations\RuntimeLifecycleRequest;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleEligibilityResult;

interface RuntimeLifecycleEligibilityVerifier
{
    public function verify(RuntimeLifecycleRequest $request): RuntimeLifecycleEligibilityResult;
}
