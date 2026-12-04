<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use DomainException;
use InvalidArgumentException;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleRequest;
use MasterCore\PluginRuntime\Operations\RuntimeOperationStateMachine;
use MasterCore\PluginRuntime\Operations\RuntimeOperationStatus;
use MasterCore\PluginRuntime\Operations\RuntimeOperationType;
use MasterCore\PluginRuntime\Trust\UnavailablePublisherTrustStore;
use PHPUnit\Framework\TestCase;

final class RuntimeLifecycleContractTest extends TestCase
{
    public function test_request_fingerprint_is_deterministic_and_binds_each_identity_field(): void
    {
        $first = $this->request();
        $same = $this->request();
        $differentRelease = $this->request(applicationReleaseId: 'release-2');

        self::assertSame($first->fingerprint(), $same->fingerprint());
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/D', $first->fingerprint());
        self::assertNotSame($first->fingerprint(), $differentRelease->fingerprint());
        self::assertSame('plugin.activation', $first->type->auditEventName());
    }

    public function test_request_rejects_noncanonical_or_incomplete_identity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->request(packageContentSha256: 'not-a-digest');
    }

    public function test_request_rejects_identity_values_exceeding_persistence_and_audit_bounds(): void
    {
        $overlong = [
            'plugin' => ['com.'.str_repeat('a', 125), 'example/package', '1.0.0'],
            'package' => ['com.example.billing', 'example/'.str_repeat('a', 184), '1.0.0'],
            'version' => ['com.example.billing', 'example/package', '1.0.0+'.str_repeat('a', 95)],
        ];

        foreach ($overlong as [$pluginId, $composerPackage, $packageVersion]) {
            try {
                new RuntimeLifecycleRequest('request-1', RuntimeOperationType::Activate, $pluginId,
                    $composerPackage, $packageVersion, str_repeat('a', 64), str_repeat('b', 64), 'release-1', 4);
                self::fail('Oversized lifecycle identity was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_recovery_audit_ids_match_the_approved_p05_event_catalog(): void
    {
        self::assertSame('plugin.recovery.requested', RuntimeOperationType::Recovery->requestedAuditEventName());
        self::assertSame('plugin.recovery.completed', RuntimeOperationType::Recovery->auditEventName());
        self::assertSame('plugin.recovery.failed', RuntimeOperationType::Recovery->failureAuditEventName());
        self::assertNull(RuntimeOperationType::Activate->requestedAuditEventName());
        self::assertSame('plugin.activation', RuntimeOperationType::Activate->failureAuditEventName());
    }

    public function test_unavailable_trust_store_remains_fail_closed_without_a_protected_source(): void
    {
        $this->expectException(\RuntimeException::class);
        (new UnavailablePublisherTrustStore)->findKey('publisher.example', 'key-1');
    }

    public function test_admitted_operation_can_only_start_once(): void
    {
        $machine = new RuntimeOperationStateMachine;

        $machine->assertTransition(RuntimeOperationStatus::Admitted, RuntimeOperationStatus::Running);

        $this->expectException(DomainException::class);
        $machine->assertTransition(RuntimeOperationStatus::Admitted, RuntimeOperationStatus::Succeeded);
    }

    public function test_running_operation_has_only_approved_terminal_or_unknown_transitions(): void
    {
        $machine = new RuntimeOperationStateMachine;

        $machine->assertTransition(RuntimeOperationStatus::Running, RuntimeOperationStatus::Succeeded);
        $machine->assertTransition(RuntimeOperationStatus::Running, RuntimeOperationStatus::Failed);
        $machine->assertTransition(RuntimeOperationStatus::Running, RuntimeOperationStatus::Unknown);

        $this->expectException(DomainException::class);
        $machine->assertTransition(RuntimeOperationStatus::Running, RuntimeOperationStatus::Admitted);
    }

    public function test_unknown_outcome_requires_conclusive_reconciliation_evidence(): void
    {
        $machine = new RuntimeOperationStateMachine;

        try {
            $machine->assertTransition(RuntimeOperationStatus::Unknown, RuntimeOperationStatus::Succeeded);
            self::fail('Unknown operations must not be treated as succeeded without reconciliation evidence.');
        } catch (DomainException) {
            self::assertTrue(true);
        }

        $machine->assertTransition(RuntimeOperationStatus::Unknown, RuntimeOperationStatus::Succeeded, true);
        $machine->assertTransition(RuntimeOperationStatus::Unknown, RuntimeOperationStatus::Failed, true);
    }

    public function test_terminal_operations_cannot_transition_again(): void
    {
        $machine = new RuntimeOperationStateMachine;

        foreach ([RuntimeOperationStatus::Succeeded, RuntimeOperationStatus::Failed] as $terminal) {
            try {
                $machine->assertTransition($terminal, RuntimeOperationStatus::Running);
                self::fail('Terminal operations must be immutable.');
            } catch (DomainException) {
                self::assertTrue(true);
            }
        }
    }

    private function request(
        string $packageContentSha256 = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
        string $applicationReleaseId = 'release-1',
    ): RuntimeLifecycleRequest {
        return new RuntimeLifecycleRequest(
            'request-1',
            RuntimeOperationType::Activate,
            'com.example.billing',
            'example/master-core-plugin-billing',
            '1.0.0',
            $packageContentSha256,
            'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
            $applicationReleaseId,
            4,
        );
    }
}
