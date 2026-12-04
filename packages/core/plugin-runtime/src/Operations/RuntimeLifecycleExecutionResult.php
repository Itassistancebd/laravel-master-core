<?php

namespace MasterCore\PluginRuntime\Operations;

use InvalidArgumentException;

final readonly class RuntimeLifecycleExecutionResult
{
    public function __construct(
        public string $operationId,
        public RuntimeOperationStatus $status,
        public bool $stateChanged,
        public int $generation,
        public bool $replayed,
    ) {
        if (trim($operationId) === '' || $status !== RuntimeOperationStatus::Succeeded || $generation < 0) {
            throw new InvalidArgumentException('Invalid Runtime lifecycle execution result.');
        }
    }
}
