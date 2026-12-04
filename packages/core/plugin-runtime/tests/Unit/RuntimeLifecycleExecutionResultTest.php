<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use InvalidArgumentException;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleExecutionResult;
use MasterCore\PluginRuntime\Operations\RuntimeOperationStatus;
use PHPUnit\Framework\TestCase;

final class RuntimeLifecycleExecutionResultTest extends TestCase
{
    public function test_confirmed_success_supports_changes_noops_and_replays(): void
    {
        $changed = new RuntimeLifecycleExecutionResult('operation-1', RuntimeOperationStatus::Succeeded, true, 1, false);
        $noop = new RuntimeLifecycleExecutionResult('operation-2', RuntimeOperationStatus::Succeeded, false, 0, false);
        $replay = new RuntimeLifecycleExecutionResult('operation-1', RuntimeOperationStatus::Succeeded, true, 1, true);

        self::assertSame(RuntimeOperationStatus::Succeeded, $changed->status);
        self::assertTrue($changed->stateChanged);
        self::assertSame(0, $noop->generation);
        self::assertFalse($noop->stateChanged);
        self::assertTrue($replay->replayed);
    }

    public function test_unconfirmed_statuses_cannot_be_reported_as_execution_success(): void
    {
        foreach ([RuntimeOperationStatus::Admitted, RuntimeOperationStatus::Running,
            RuntimeOperationStatus::Failed, RuntimeOperationStatus::Unknown] as $status) {
            try {
                new RuntimeLifecycleExecutionResult('operation-1', $status, false, 0, false);
                self::fail('An unconfirmed Runtime status was reported as an execution result.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Invalid Runtime lifecycle execution result.', $exception->getMessage());
            }
        }
    }

    public function test_incomplete_operation_identity_and_negative_generation_are_rejected(): void
    {
        foreach ([['', 0], [' ', 0], ['operation-1', -1]] as [$operationId, $generation]) {
            try {
                new RuntimeLifecycleExecutionResult($operationId, RuntimeOperationStatus::Succeeded, false, $generation, false);
                self::fail('An invalid Runtime execution identity or generation was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Invalid Runtime lifecycle execution result.', $exception->getMessage());
            }
        }
    }
}
