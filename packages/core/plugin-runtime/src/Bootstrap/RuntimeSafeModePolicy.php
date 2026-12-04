<?php

namespace MasterCore\PluginRuntime\Bootstrap;

final class RuntimeSafeModePolicy
{
    public function decide(?string $value): RuntimeSafeModeDecision
    {
        return match ($value) {
            '1' => RuntimeSafeModeDecision::Enabled,
            '0' => RuntimeSafeModeDecision::Disabled,
            default => RuntimeSafeModeDecision::Unavailable,
        };
    }
}
