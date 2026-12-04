<?php

namespace MasterCore\PluginRuntime\Data;

final readonly class ActivationSnapshot
{
    /** @param array<string, array{composer_package: string, state: string, generation: int}> $activations */
    public function __construct(public int $generation, public array $activations)
    {
        if ($generation < 0) {
            throw new \InvalidArgumentException('Activation generation must be non-negative.');
        }
    }

    public function isActive(string $pluginId, string $composerPackage): bool
    {
        $row = $this->activations[$pluginId] ?? null;

        return is_array($row)
            && $row['state'] === 'active'
            && hash_equals($row['composer_package'], $composerPackage)
            && $row['generation'] <= $this->generation;
    }
}
