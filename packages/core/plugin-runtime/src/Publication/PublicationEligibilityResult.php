<?php

namespace MasterCore\PluginRuntime\Publication;

final readonly class PublicationEligibilityResult
{
    public function __construct(
        public PublicationEligibilityStatus $status,
        public string $reasonCode,
    ) {}

    public static function eligible(): self
    {
        return new self(PublicationEligibilityStatus::Eligible, 'publication_approved');
    }

    public static function blocked(string $reason): self
    {
        return new self(PublicationEligibilityStatus::Blocked, $reason);
    }

    public static function unavailable(): self
    {
        return new self(PublicationEligibilityStatus::Unavailable, 'publication_state_unavailable');
    }
}
