<?php

namespace MasterCore\PluginRuntime\Contracts;

use Illuminate\Database\Connection;

interface PublicationAuditRecorder
{
    /** @param array<string, mixed> $event */
    public function record(Connection $connection, array $event): void;
}
