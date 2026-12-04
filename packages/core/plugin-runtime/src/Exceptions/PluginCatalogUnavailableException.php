<?php

namespace MasterCore\PluginRuntime\Exceptions;

use RuntimeException;

final class PluginCatalogUnavailableException extends RuntimeException
{
    public static function unavailable(): self
    {
        return new self('Validated plugin catalog is unavailable; plugins remain ineligible.');
    }
}
