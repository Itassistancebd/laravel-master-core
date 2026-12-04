<?php

namespace MasterCore\PluginRuntime\Exceptions;

use RuntimeException;

final class RuntimeOperationAdmissionException extends RuntimeException
{
    public function __construct(public readonly string $reasonCode = 'operation_admission_unavailable')
    {
        parent::__construct('Runtime operation admission is unavailable.');
    }

    public static function unavailable(): self
    {
        return new self;
    }

    public static function rejected(string $reasonCode): self
    {
        if (preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $reasonCode) !== 1) {
            return new self;
        }

        return new self($reasonCode);
    }
}
