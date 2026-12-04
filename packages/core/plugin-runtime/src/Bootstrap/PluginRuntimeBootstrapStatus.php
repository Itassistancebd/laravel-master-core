<?php

namespace MasterCore\PluginRuntime\Bootstrap;

enum PluginRuntimeBootstrapStatus: string
{
    case SafeMode = 'safe_mode';
    case NoPlugins = 'no_plugins';
    case MetadataVerified = 'metadata_verified';
    case Blocked = 'blocked';
    case Unavailable = 'unavailable';
}
