<?php

namespace MasterCore\PluginRuntime\Operations;

enum RuntimeOperationType: string
{
    case Install = 'install';
    case Activate = 'activate';
    case Deactivate = 'deactivate';
    case Upgrade = 'upgrade';
    case Rollback = 'rollback';
    case Uninstall = 'uninstall';
    case Recovery = 'recovery';

    public function auditEventName(): string
    {
        return match ($this) {
            self::Install => 'plugin.install',
            self::Activate => 'plugin.activation',
            self::Deactivate => 'plugin.deactivation',
            self::Upgrade => 'plugin.upgrade',
            self::Rollback => 'plugin.rollback',
            self::Uninstall => 'plugin.uninstall',
            self::Recovery => 'plugin.recovery.completed',
        };
    }

    /** P-05 uses a distinct failure event for recovery; other operations keep their event ID. */
    public function failureAuditEventName(): string
    {
        return $this === self::Recovery ? 'plugin.recovery.failed' : $this->auditEventName();
    }

    /** Recovery requests are separately auditable before any reconciliation attempt. */
    public function requestedAuditEventName(): ?string
    {
        return $this === self::Recovery ? 'plugin.recovery.requested' : null;
    }
}
