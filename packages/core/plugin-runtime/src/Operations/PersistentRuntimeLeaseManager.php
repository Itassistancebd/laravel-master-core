<?php

namespace MasterCore\PluginRuntime\Operations;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException;
use MasterCore\PluginRuntime\Support\CanonicalGeneration;
use Throwable;

/** Persistent, fail-closed lease ownership for Runtime lifecycle writes. */
final readonly class PersistentRuntimeLeaseManager
{
    private const CONNECTION = 'plugin_runtime';
    private const DURATION_SECONDS = 120;
    private const RENEWAL_SECONDS = 30;

    public function __construct(private DatabaseManager $database) {}

    public function acquire(string $operationId): RuntimeLeaseToken
    {
        $connection = $this->connection();
        try {
            return $connection->transaction(function () use ($connection, $operationId): RuntimeLeaseToken {
                $runtime = $connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first();
                if ($runtime === null) {
                    throw RuntimeOperationAdmissionException::rejected('runtime_singleton_unavailable');
                }
                $lease = $connection->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->lockForUpdate()->first();
                $operation = $connection->table('master_core_plugin_operations')->where('operation_id', $operationId)->lockForUpdate()->first();
                if ($lease === null || $operation === null || ! in_array($operation->result, ['admitted', 'running'], true)) {
                    throw RuntimeOperationAdmissionException::rejected('lease_operation_unavailable');
                }
                if ($lease->owner_id !== null || $lease->operation_id !== null || $lease->expires_at !== null) {
                    throw RuntimeOperationAdmissionException::rejected('lease_reconciliation_required');
                }
                $fence = CanonicalGeneration::increment(CanonicalGeneration::parse($lease->fencing_token ?? null) ?? -1);
                if ($fence === null) {
                    throw RuntimeOperationAdmissionException::rejected('lease_fence_exhausted');
                }
                $now = $this->databaseNow($connection);
                $ownerId = $this->uuid();
                $expires = $now->modify('+'.self::DURATION_SECONDS.' seconds');
                $connection->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->update([
                    'owner_id' => $ownerId,
                    'operation_id' => $operationId,
                    'expires_at' => $expires->format('Y-m-d H:i:s.u'),
                    'fencing_token' => $fence,
                    'updated_at' => $now->format('Y-m-d H:i:s.u'),
                ]);
                $connection->table('master_core_plugin_operations')->where('operation_id', $operationId)->update([
                    'fencing_token' => $fence,
                    'updated_at' => $now->format('Y-m-d H:i:s.u'),
                ]);

                return new RuntimeLeaseToken($ownerId, $operationId, $fence);
            });
        } catch (RuntimeOperationAdmissionException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw RuntimeOperationAdmissionException::rejected('lease_unavailable');
        }
    }

    public function renew(RuntimeLeaseToken $token): RuntimeLeaseToken
    {
        $connection = $this->connection();
        try {
            return $connection->transaction(function () use ($connection, $token): RuntimeLeaseToken {
                if ($connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first() === null) {
                    throw RuntimeOperationAdmissionException::rejected('runtime_singleton_unavailable');
                }
                $lease = $connection->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->lockForUpdate()->first();
                $operation = $connection->table('master_core_plugin_operations')->where('operation_id', $token->operationId)->lockForUpdate()->first();
                $now = $this->databaseNow($connection);
                if (! $this->matches($lease, $token) || $operation === null || ($operation->result ?? null) !== 'running'
                    || $this->expires($lease->expires_at ?? null) <= $now) {
                    throw RuntimeOperationAdmissionException::rejected('lease_fence_lost');
                }
                $lastRenewal = $this->date($lease->updated_at ?? null);
                if ($lastRenewal === null || $now < $lastRenewal->modify('+'.self::RENEWAL_SECONDS.' seconds')) {
                    throw RuntimeOperationAdmissionException::rejected('lease_renewal_too_early');
                }
                $connection->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->update([
                    'expires_at' => $now->modify('+'.self::DURATION_SECONDS.' seconds')->format('Y-m-d H:i:s.u'),
                    'updated_at' => $now->format('Y-m-d H:i:s.u'),
                ]);

                return $token;
            });
        } catch (RuntimeOperationAdmissionException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw RuntimeOperationAdmissionException::rejected('lease_unavailable');
        }
    }

    /** Must be called inside the writer transaction after Singleton -> Lease -> Operation locks. */
    public function assertHeldOn(Connection $connection, RuntimeLeaseToken $token): void
    {
        if ($connection->getName() !== self::CONNECTION || $connection !== $this->database->connection(self::CONNECTION)
            || $connection->transactionLevel() < 1 || ! $connection->getPdo()->inTransaction()) {
            throw RuntimeOperationAdmissionException::rejected('lease_connection_mismatch');
        }
        $lease = $connection->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->lockForUpdate()->first();
        $operation = $connection->table('master_core_plugin_operations')->where('operation_id', $token->operationId)->lockForUpdate()->first();
        if (! $this->matches($lease, $token) || $operation === null
            || ($operation->fencing_token ?? null) != $token->fencingToken
            || $this->expires($lease->expires_at ?? null) <= $this->databaseNow($connection)) {
            throw RuntimeOperationAdmissionException::rejected('lease_fence_lost');
        }
    }

    public function release(RuntimeLeaseToken $token): void
    {
        $connection = $this->connection();
        try {
            $connection->transaction(function () use ($connection, $token): void {
                if ($connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first() === null) {
                    throw RuntimeOperationAdmissionException::rejected('runtime_singleton_unavailable');
                }
                $lease = $connection->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->lockForUpdate()->first();
                $operation = $connection->table('master_core_plugin_operations')->where('operation_id', $token->operationId)->lockForUpdate()->first();
                if (! $this->matches($lease, $token) || $operation === null
                    || ! in_array($operation->result, ['succeeded', 'failed', 'unknown'], true)) {
                    throw RuntimeOperationAdmissionException::rejected('lease_fence_lost');
                }
                $now = $this->databaseNow($connection);
                $connection->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->update([
                    'owner_id' => null, 'operation_id' => null, 'expires_at' => null,
                    'updated_at' => $now->format('Y-m-d H:i:s.u'),
                ]);
            });
        } catch (RuntimeOperationAdmissionException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw RuntimeOperationAdmissionException::rejected('lease_unavailable');
        }
    }

    private function connection(): Connection
    {
        try {
            $configuration = config('database.connections.'.self::CONNECTION);
            $connection = $this->database->connection(self::CONNECTION);
            $testSqlite = $connection->getDriverName() === 'sqlite' && app()->runningUnitTests()
                && is_array($configuration) && ($configuration['database'] ?? null) === ':memory:';
            if ($connection->getName() === self::CONNECTION && ($connection->getDriverName() === 'mysql' || $testSqlite)) {
                return $connection;
            }
        } catch (Throwable) {
            // Never expose connection configuration or driver diagnostics.
        }

        throw RuntimeOperationAdmissionException::rejected('runtime_connection_unavailable');
    }

    private function databaseNow(Connection $connection): \DateTimeImmutable
    {
        $sql = $connection->getDriverName() === 'mysql' ? 'SELECT UTC_TIMESTAMP(6) AS runtime_now' : 'SELECT CURRENT_TIMESTAMP AS runtime_now';
        $value = $connection->selectOne($sql)?->runtime_now;
        $date = $this->date($value);
        if ($date === null) {
            throw RuntimeOperationAdmissionException::rejected('runtime_clock_unavailable');
        }

        return $date;
    }

    private function matches(?object $lease, RuntimeLeaseToken $token): bool
    {
        return $lease !== null && ($lease->owner_id ?? null) === $token->ownerId
            && ($lease->operation_id ?? null) === $token->operationId
            && CanonicalGeneration::parse($lease->fencing_token ?? null) === $token->fencingToken;
    }

    private function expires(mixed $value): \DateTimeImmutable
    {
        return $this->date($value) ?? new \DateTimeImmutable('@0');
    }

    private function date(mixed $value): ?\DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') return null;
        try { return new \DateTimeImmutable($value, new \DateTimeZone('UTC')); } catch (Throwable) { return null; }
    }

    private function uuid(): string
    {
        return sprintf('%04x%04x-%04x-4%03x-%04x-%04x%04x%04x', random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0x0fff), random_int(0x8000, 0xbfff), random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff));
    }
}
