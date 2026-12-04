<?php

namespace MasterCore\PluginRuntime\Publication;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use MasterCore\AuditLogs\Contracts\ConnectionAwareAuditLogger;
use MasterCore\PluginRuntime\Contracts\PublicationAuditRecorder;
use MasterCore\PluginRuntime\Exceptions\PublicationUnavailableException;
use Throwable;

/** Enforces the exact named Runtime connection and caller-owned active transaction. */
final readonly class ConnectionBoundPublicationAuditRecorder implements PublicationAuditRecorder
{
    public function __construct(
        private DatabaseManager $database,
        private ConnectionAwareAuditLogger $logger,
    ) {}

    public function record(Connection $connection, array $event): void
    {
        try {
            $configuration = config('database.connections.plugin_runtime');
            $authoritative = $this->database->connection('plugin_runtime');
            if (! is_array($configuration)
                || $connection->getName() !== 'plugin_runtime'
                || $connection !== $authoritative
                || $connection->transactionLevel() < 1) {
                throw PublicationUnavailableException::unavailable();
            }

            $this->logger->recordOn($connection, $event);
        } catch (Throwable $exception) {
            throw PublicationUnavailableException::unavailable($exception);
        }
    }
}
