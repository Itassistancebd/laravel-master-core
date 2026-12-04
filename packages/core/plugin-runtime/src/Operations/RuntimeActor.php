<?php

namespace MasterCore\PluginRuntime\Operations;

use InvalidArgumentException;

final readonly class RuntimeActor
{
    public function __construct(public string $type, public string $id)
    {
        if (! in_array($type, ['web_user', 'cli_operator', 'system'], true)
            || preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:@-]{0,190}\z/D', $id) !== 1) {
            throw new InvalidArgumentException('Runtime actor identity is invalid.');
        }
    }
}
