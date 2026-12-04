<?php

namespace MasterCore\PluginRuntime\Publication;

enum PublicationStatus: string
{
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Revoked = 'revoked';

    public function isTerminal(): bool
    {
        return $this === self::Rejected || $this === self::Revoked;
    }
}
