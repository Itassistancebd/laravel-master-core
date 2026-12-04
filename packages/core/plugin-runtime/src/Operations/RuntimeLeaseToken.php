<?php

namespace MasterCore\PluginRuntime\Operations;

use InvalidArgumentException;

final readonly class RuntimeLeaseToken
{
    public function __construct(
        public string $ownerId,
        public string $operationId,
        public int $fencingToken,
    ) {
        if (trim($ownerId) === '' || trim($operationId) === '' || $fencingToken < 0) {
            throw new InvalidArgumentException('Invalid Runtime lease token.');
        }
    }
}
