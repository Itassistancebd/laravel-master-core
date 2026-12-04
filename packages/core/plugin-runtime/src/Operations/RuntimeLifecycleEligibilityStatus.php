<?php

namespace MasterCore\PluginRuntime\Operations;

enum RuntimeLifecycleEligibilityStatus: string
{
    case Eligible = 'eligible';
    case Rejected = 'rejected';
    case Unavailable = 'unavailable';
}
