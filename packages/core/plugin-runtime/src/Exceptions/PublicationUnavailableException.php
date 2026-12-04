<?php

namespace MasterCore\PluginRuntime\Exceptions;

use RuntimeException;
use Throwable;

final class PublicationUnavailableException extends RuntimeException
{
    public static function unavailable(?Throwable $previous = null): self
    {
        return new self('Publication state is unavailable.', 0, $previous);
    }
}
