<?php

namespace MasterCore\PluginRuntime\Operations;

use InvalidArgumentException;

final readonly class RuntimeLifecycleEligibilityResult
{
    private function __construct(
        public RuntimeLifecycleEligibilityStatus $status,
        public string $reasonCode,
    ) {
        if (preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $reasonCode) !== 1) {
            throw new InvalidArgumentException('Runtime eligibility reason is invalid.');
        }
    }

    public static function eligible(): self
    {
        return new self(RuntimeLifecycleEligibilityStatus::Eligible, 'eligible');
    }

    public static function rejected(string $reason): self
    {
        return new self(RuntimeLifecycleEligibilityStatus::Rejected, $reason);
    }

    public static function unavailable(string $reason = 'eligibility_evidence_unavailable'): self
    {
        return new self(RuntimeLifecycleEligibilityStatus::Unavailable, $reason);
    }

    public function isEligible(): bool
    {
        return $this->status === RuntimeLifecycleEligibilityStatus::Eligible;
    }
}
