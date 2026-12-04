<?php

namespace MasterCore\PluginRuntime\Bootstrap;

enum RuntimeSafeModeDecision: string
{
    case Enabled = 'enabled';
    case Disabled = 'disabled';
    case Unavailable = 'unavailable';
}
