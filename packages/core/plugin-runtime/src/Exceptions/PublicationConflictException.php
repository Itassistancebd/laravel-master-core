<?php

namespace MasterCore\PluginRuntime\Exceptions;

use RuntimeException;

final class PublicationConflictException extends RuntimeException
{
    public static function conflict(): self
    {
        return new self('Publication request conflicts with the current state.');
    }
}
