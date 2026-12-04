<?php

namespace MasterCore\PluginRuntime\Cache;

enum RuntimeCacheAssessmentStatus: string
{
    case Ready = 'ready';
    case Invalidate = 'invalidate';
    case Blocked = 'blocked';
    case Unavailable = 'unavailable';
}
