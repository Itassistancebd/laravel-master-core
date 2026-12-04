<?php

namespace MasterCore\PluginRuntime\Publication;

enum PublicationEligibilityStatus: string
{
    case Eligible = 'eligible';
    case Blocked = 'blocked';
    case Unavailable = 'unavailable';
}
