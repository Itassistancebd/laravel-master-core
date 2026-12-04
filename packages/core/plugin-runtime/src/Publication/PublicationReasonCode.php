<?php

namespace MasterCore\PluginRuntime\Publication;

enum PublicationReasonCode: string
{
    case SignatureInvalid = 'signature_invalid';
    case PublisherUntrusted = 'publisher_untrusted';
    case CompatibilityFailed = 'compatibility_failed';
    case DependencyBlocked = 'dependency_blocked';
    case PackageChanged = 'package_changed';
    case PolicyViolation = 'policy_violation';
    case SecurityConcern = 'security_concern';
    case Other = 'other';
}
