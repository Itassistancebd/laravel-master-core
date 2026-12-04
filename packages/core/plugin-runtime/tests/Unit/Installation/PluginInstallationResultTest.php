<?php

namespace MasterCore\PluginRuntime\Tests\Unit\Installation;

use MasterCore\PluginRuntime\Installation\PluginInstallationRecoveryStatus;
use MasterCore\PluginRuntime\Installation\PluginInstallationResult;
use MasterCore\PluginRuntime\Installation\PluginInstallationState;
use PHPUnit\Framework\TestCase;

final class PluginInstallationResultTest extends TestCase
{
    public function test_api_projection_uses_a_closed_recovery_status_and_never_claims_activation(): void
    {
        $result = new PluginInstallationResult(
            PluginInstallationState::RecoveryRequired,
            'acme/master-core-plugin-crm',
            '1.2.0',
            'C:\\private\\package\\inventory.json',
            false,
            true,
            PluginInstallationRecoveryStatus::Required,
        );

        self::assertSame([
            'operation_status' => 'recovery_required',
            'plugin_id' => 'com.acme.crm',
            'version' => '1.2.0',
            'reason_code' => 'installation_inventory_write_failed',
            'idempotent' => false,
            'recovery_status' => 'required',
            'activated' => false,
        ], $result->toApiData('com.acme.crm'));
    }

    public function test_api_projection_preserves_only_safe_machine_reason_codes(): void
    {
        $result = new PluginInstallationResult(
            PluginInstallationState::ValidationFailed,
            'acme/master-core-plugin-crm',
            '1.2.0',
            'private path: C:\\private\\package',
        );

        self::assertSame('installation_validation_failed', $result->reasonCode());
        self::assertStringNotContainsString('private', json_encode($result->toApiData('com.acme.crm'), JSON_THROW_ON_ERROR));

        $unknown = new PluginInstallationResult(
            PluginInstallationState::ValidationFailed,
            'acme/master-core-plugin-crm',
            '1.2.0',
            'secret_api_key',
        );

        self::assertSame('installation_validation_failed', $unknown->reasonCode());
    }
}
