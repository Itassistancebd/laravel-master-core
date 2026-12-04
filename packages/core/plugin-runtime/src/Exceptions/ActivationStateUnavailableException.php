<?php

namespace MasterCore\PluginRuntime\Exceptions;

use RuntimeException;

final class ActivationStateUnavailableException extends RuntimeException
{
    public static function unavailable(): self
    {
        return new self('Plugin activation state is unavailable; third-party plugins remain inactive.');
    }
}
