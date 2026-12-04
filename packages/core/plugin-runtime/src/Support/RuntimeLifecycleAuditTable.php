<?php

namespace MasterCore\PluginRuntime\Support;

use MasterCore\AuditLogs\Services\DatabaseAuditLogger;

final class RuntimeLifecycleAuditTable
{
    public static function name(): string
    {
        return DatabaseAuditLogger::RUNTIME_TABLE;
    }
}
