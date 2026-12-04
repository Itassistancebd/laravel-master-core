<?php

namespace MasterCore\PluginRuntime\Publication;

enum PublicationAction: string
{
    case Submitted = 'submitted';
    case ReviewStarted = 'review_started';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Revoked = 'revoked';

    public function permission(): string
    {
        return match ($this) {
            self::Submitted => 'submit-plugin-publications',
            self::ReviewStarted => 'review-plugin-publications',
            self::Approved => 'approve-plugin-publications',
            self::Rejected => 'reject-plugin-publications',
            self::Revoked => 'revoke-plugin-publications',
        };
    }

    public function auditEventName(): string
    {
        return 'plugin.publication.'.$this->value;
    }
}
