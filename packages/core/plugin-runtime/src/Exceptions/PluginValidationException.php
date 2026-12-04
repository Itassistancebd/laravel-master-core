<?php

namespace MasterCore\PluginRuntime\Exceptions;

use RuntimeException;

final class PluginValidationException extends RuntimeException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
