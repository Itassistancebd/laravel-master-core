<?php

namespace MasterCore\PluginRuntime\Installation;

final readonly class PluginInstallationResult
{
    public function __construct(
        public PluginInstallationState $state,
        public ?string $identity = null,
        public ?string $version = null,
        public ?string $reason = null,
        public bool $idempotent = false,
        public bool $activated = false,
        public PluginInstallationRecoveryStatus $recoveryStatus = PluginInstallationRecoveryStatus::NotRequired,
    ) {}

    /** @return array{operation_status:string,plugin_id:string|null,version:string|null,reason_code:string|null,idempotent:bool,recovery_status:string,activated:false} */
    public function toApiData(string $pluginId): array
    {
        $reasonCode = $this->reasonCode();

        return [
            'operation_status' => $this->state->value,
            'plugin_id' => $pluginId,
            'version' => $this->version,
            'reason_code' => $reasonCode,
            'idempotent' => $this->idempotent,
            'recovery_status' => $this->recoveryStatus->value,
            'activated' => false,
        ];
    }

    public function reasonCode(): ?string
    {
        if ($this->reason === null) {
            return $this->state === PluginInstallationState::RecoveryRequired
                ? 'installation_inventory_write_failed'
                : null;
        }

        $knownCodes = [
            ...\MasterCore\PluginRuntime\Manifest\ManifestErrorCode::all(),
            'configuration_invalid',
            'installation_failed',
            'installation_inventory_content_mismatch',
            'installation_inventory_invalid',
            'installation_inventory_write_failed',
            'installed_version_conflict',
            'package_executable_metadata_forbidden',
            'package_identity_invalid',
            'package_metadata_invalid',
            'package_path_invalid',
            'package_structure_invalid',
            'package_symlink_forbidden',
            'publisher_or_key_revoked_or_compromised',
            'publisher_or_key_unknown',
            'publisher_trust_unavailable',
            'signature_invalid',
            'signature_malformed',
            'signature_malformed_or_unsupported',
            'signature_missing',
            'storage_path_invalid',
            'trust_record_invalid',
            'trust_store_unavailable_or_corrupt',
        ];

        return in_array($this->reason, $knownCodes, true)
            ? $this->reason
            : match ($this->state) {
                PluginInstallationState::ValidationFailed => 'installation_validation_failed',
                PluginInstallationState::TrustPending => 'publisher_trust_unavailable',
                PluginInstallationState::RecoveryRequired => 'installation_inventory_write_failed',
                default => 'installation_failed',
            };
    }
}
