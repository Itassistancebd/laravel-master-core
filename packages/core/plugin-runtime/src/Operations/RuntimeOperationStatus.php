<?php

namespace MasterCore\PluginRuntime\Operations;

enum RuntimeOperationStatus: string
{
    case Admitted = 'admitted';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Unknown = 'unknown';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed], true);
    }
}
