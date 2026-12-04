<?php

namespace MasterCore\PluginRuntime\Operations;

final readonly class RuntimeOperationAdmissionResult
{
    public function __construct(
        public string $operationId,
        public RuntimeOperationStatus $status,
        public bool $replayed,
    ) {}
}
