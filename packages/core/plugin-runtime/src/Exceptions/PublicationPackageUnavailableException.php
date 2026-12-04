<?php

namespace MasterCore\PluginRuntime\Exceptions;

use RuntimeException;
use Throwable;

final class PublicationPackageUnavailableException extends RuntimeException
{
    public static function unavailable(?Throwable $previous = null): self
    {
        return new self('Publication package facts are unavailable.', 0, $previous);
    }
}
