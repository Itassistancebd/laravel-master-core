<?php

namespace MasterCore\PluginRuntime\Installation;

enum PluginInstallationState: string
{
    case NotInstalled = 'not_installed';
    case ValidationPending = 'validation_pending';
    case ValidationFailed = 'validation_failed';
    case TrustPending = 'trust_pending';
    case InstallationEligible = 'installation_eligible';
    case InstallationInProgress = 'installation_in_progress';
    case Installed = 'installed';
    case InstallationFailed = 'installation_failed';
    case RecoveryRequired = 'recovery_required';
}
