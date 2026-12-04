<?php

namespace MasterCore\PluginRuntime\Operations;

use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException;

final class UnavailableRuntimeLifecycleEligibilityVerifier implements RuntimeLifecycleEligibilityVerifier
{
    public function verify(RuntimeLifecycleRequest $request): RuntimeLifecycleEligibilityResult
    {
        return RuntimeLifecycleEligibilityResult::unavailable();
    }
}
