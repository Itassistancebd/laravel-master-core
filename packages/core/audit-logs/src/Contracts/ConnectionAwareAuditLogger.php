<?php

namespace MasterCore\AuditLogs\Contracts;

use Illuminate\Database\Connection;

/** Writes a catalogued audit envelope through the caller's active database connection. */
interface ConnectionAwareAuditLogger extends AuditLogger
{
    /** @param array<string, mixed> $event */
    public function recordOn(Connection $connection, array $event): void;

    /**
     * Writes a Runtime event only when it shares the lifecycle mutation's PDO.
     *
     * @param array<string, mixed> $event
     */
    public function recordRuntimeOn(Connection $connection, \PDO $mutationPdo, array $event): void;
}
