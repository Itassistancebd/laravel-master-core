<?php

namespace MasterCore\PluginRuntime\Configuration;

use RuntimeException;

final class PluginConfigurationValidationException extends RuntimeException
{
    /** @param list<array{path:string,reason:string}> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('plugin_configuration_invalid');
    }
}
