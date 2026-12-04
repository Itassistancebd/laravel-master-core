<?php

namespace MasterCore\PluginRuntime\Operations;

use DomainException;

final class RuntimeOperationStateMachine
{
    public function assertTransition(
        RuntimeOperationStatus $from,
        RuntimeOperationStatus $to,
        bool $conclusiveReconciliationEvidence = false,
    ): void {
        $allowed = match ($from) {
            RuntimeOperationStatus::Admitted => $to === RuntimeOperationStatus::Running,
            RuntimeOperationStatus::Running => in_array($to, [
                RuntimeOperationStatus::Succeeded,
                RuntimeOperationStatus::Failed,
                RuntimeOperationStatus::Unknown,
            ], true),
            RuntimeOperationStatus::Unknown => $conclusiveReconciliationEvidence && in_array($to, [
                RuntimeOperationStatus::Succeeded,
                RuntimeOperationStatus::Failed,
            ], true),
            RuntimeOperationStatus::Succeeded, RuntimeOperationStatus::Failed => false,
        };

        if (! $allowed) {
            throw new DomainException('Runtime operation state transition is not permitted.');
        }
    }
}
