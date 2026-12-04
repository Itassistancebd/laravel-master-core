<?php

namespace MasterCore\PluginRuntime\Installation;

enum PluginInstallationRecoveryStatus: string
{
    case NotRequired = 'not_required';
    case Required = 'required';
    case Recovered = 'recovered';
}
