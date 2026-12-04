<?php

namespace MasterCore\PluginRuntime\Bootstrap;

final readonly class PluginRuntimeBootstrapResult
{
    public bool $executionEnabled;

    public bool $cacheReady;

    public function __construct(
        public PluginRuntimeBootstrapStatus $status,
        public string $reasonCode,
        public ?int $generation,
        public int $discoveredCount,
        public int $desiredActiveCount,
    ) {
        $this->executionEnabled = false;
        $this->cacheReady = false;
    }

    /** @return array{status:string,reason:string,generation:int|null,discovered_count:int,desired_active_count:int,safe_mode:string,operation_status:string,lease_status:string,recovery_status:string,recovery_reason:string,cache_assessment:string,cache_reason:string,execution_enabled:false,cache_ready:false} */
    public function toSafeArray(): array
    {
        return [
            'status' => $this->status->value,
            'reason' => $this->reasonCode,
            'generation' => $this->generation,
            'discovered_count' => $this->discoveredCount,
            'desired_active_count' => $this->desiredActiveCount,
            'safe_mode' => $this->status === PluginRuntimeBootstrapStatus::SafeMode
                ? 'enabled'
                : ($this->reasonCode === 'safe_mode_setting_unavailable' ? 'unavailable' : 'disabled'),
            'operation_status' => 'not_assessed',
            'lease_status' => 'not_assessed',
            'recovery_status' => 'evidence_unavailable',
            'recovery_reason' => 'recovery_evidence_unavailable',
            'cache_assessment' => 'evidence_unavailable',
            'cache_reason' => 'cache_evidence_provider_unavailable',
            'execution_enabled' => false,
            'cache_ready' => false,
        ];
    }
}
