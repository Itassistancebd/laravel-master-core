<?php

namespace MasterCore\PluginRuntime\Operations;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use MasterCore\AuditLogs\Contracts\ConnectionAwareAuditLogger;
use MasterCore\PluginRuntime\Contracts\RuntimeActorProvider;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException;
use MasterCore\PluginRuntime\Repositories\DatabaseRuntimeOperationAdmission;
use MasterCore\PluginRuntime\Support\CanonicalGeneration;
use MasterCore\PluginRuntime\Support\RuntimeLifecycleAuditTable;
use Throwable;

/** Atomically writes metadata-only activation state and its P-05 audit event. */
final readonly class DatabaseRuntimeLifecycleWriter
{
    private const CONNECTION = 'plugin_runtime';

    public function __construct(
        private DatabaseManager $database,
        private RuntimeActorProvider $actors,
        private RuntimeLifecycleEligibilityVerifier $eligibility,
        private DatabaseRuntimeOperationAdmission $admission,
        private PersistentRuntimeLeaseManager $leases,
        private ConnectionAwareAuditLogger $audit,
        private VerifiedApplicationReleaseProvider $verifiedRelease,
        private RuntimeOperationStateMachine $stateMachine,
    ) {}

    public function execute(RuntimeLifecycleRequest $request): RuntimeLifecycleExecutionResult
    {
        if (! in_array($request->type, [RuntimeOperationType::Activate, RuntimeOperationType::Deactivate], true)) {
            throw RuntimeOperationAdmissionException::rejected($request->type === RuntimeOperationType::Recovery
                ? 'recovery_evidence_unavailable' : 'operation_semantics_unavailable');
        }
        $connection = $this->connection();
        $pdo = $connection->getPdo();
        $this->assertTransactionAvailable($connection, $pdo);
        $actor = $this->actors->currentActor();
        if ($actor === null || $actor->type !== 'web_user') {
            throw RuntimeOperationAdmissionException::unavailable();
        }
        $eligibility = $this->eligibility->verify($request);
        if (! $eligibility->isEligible()) {
            throw RuntimeOperationAdmissionException::rejected($eligibility->reasonCode);
        }
        $this->assertConnectionAvailable($connection, $pdo);
        $admission = $this->admission->admit($request);
        if ($admission->status === RuntimeOperationStatus::Succeeded) {
            $reconciled = $this->committedEvidence($this->connection(), $request, $actor, $admission->operationId);
            if ($reconciled !== null) return $reconciled;
            throw RuntimeOperationAdmissionException::rejected('operation_reconciliation_required');
        }
        if ($admission->status !== RuntimeOperationStatus::Admitted) {
            throw RuntimeOperationAdmissionException::rejected('operation_reconciliation_required');
        }

        try {
            $this->assertConnectionAvailable($connection, $pdo);
        } catch (Throwable) {
            throw RuntimeOperationAdmissionException::rejected('operation_reconciliation_required');
        }
        $lease = $this->leases->acquire($admission->operationId);
        try {
            $this->assertConnectionAvailable($connection, $pdo);
        } catch (Throwable) {
            // Admission and lease may already be committed. Preserve both for independent recovery.
            throw RuntimeOperationAdmissionException::rejected('operation_reconciliation_required');
        }
        try {
            $result = $connection->transaction(function () use ($connection, $request, $actor, $admission, $lease): RuntimeLifecycleExecutionResult {
                $runtime = $connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first();
                $leaseRow = $connection->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->lockForUpdate()->first();
                $operation = $connection->table('master_core_plugin_operations')->where('operation_id', $admission->operationId)->lockForUpdate()->first();
                if ($runtime === null || $operation === null || ($operation->result ?? null) !== 'admitted'
                    || ($operation->actor_type ?? null) !== $actor->type || ($operation->actor_id ?? null) !== $actor->id
                    || ($operation->request_fingerprint ?? null) !== $request->fingerprint()) {
                    throw RuntimeOperationAdmissionException::rejected('operation_identity_mismatch');
                }
                $this->leases->assertHeldOn($connection, $lease);

                $currentGeneration = CanonicalGeneration::parse($runtime->generation ?? null);
                if ($currentGeneration === null || $currentGeneration !== $request->expectedGeneration) {
                    throw RuntimeOperationAdmissionException::rejected('stale_generation');
                }

                // Preserve the approved lock order: activation, registry, then release.
                $activation = $connection->table('master_core_plugin_activations')->where('plugin_id', $request->pluginId)->lockForUpdate()->first();
                $registry = $connection->table('master_core_plugins')->where('plugin_id', $request->pluginId)->lockForUpdate()->first();
                $release = $connection->table('master_core_plugin_releases')->where('release_id', $request->applicationReleaseId)->lockForUpdate()->first();
                if (! $this->identityMatches($request, $registry)
                    || $release === null || ($release->state ?? null) !== 'verified' || ($release->verified_at ?? null) === null
                    || ! $this->verifiedReleaseMatches($request->applicationReleaseId)) {
                    throw RuntimeOperationAdmissionException::rejected('release_unverified');
                }
                $secondEligibility = $this->eligibility->verify($request);
                if (! $secondEligibility->isEligible()) {
                    throw RuntimeOperationAdmissionException::rejected($secondEligibility->reasonCode);
                }

                $from = $activation === null ? 'inactive' : (string) ($activation->state ?? '');
                if (! in_array($from, ['active', 'inactive'], true)
                    || ($activation !== null && ! $this->identityMatches($request, $activation))) {
                    throw RuntimeOperationAdmissionException::rejected('activation_identity_conflict');
                }
                $to = $request->type === RuntimeOperationType::Activate ? 'active' : 'inactive';
                $changed = $from !== $to;
                $nextGeneration = $currentGeneration;
                $now = $this->databaseNow($connection);

                $this->stateMachine->assertTransition(RuntimeOperationStatus::Admitted, RuntimeOperationStatus::Running);
                $connection->table('master_core_plugin_operations')->where('operation_id', $admission->operationId)->update([
                    'result' => 'running', 'updated_at' => $now,
                ]);

                if ($changed) {
                    $nextGeneration = CanonicalGeneration::increment($currentGeneration);
                    if ($nextGeneration === null) {
                        throw RuntimeOperationAdmissionException::rejected('generation_exhausted');
                    }
                    $activationValues = [
                        'plugin_id' => $request->pluginId,
                        'composer_package' => $request->composerPackage,
                        'package_version' => $request->packageVersion,
                        'package_content_sha256' => $request->packageContentSha256,
                        'manifest_sha256' => $request->manifestSha256,
                        'application_release_id' => $request->applicationReleaseId,
                        'state' => $to,
                        'generation' => $nextGeneration,
                        'operation_id' => $admission->operationId,
                        'updated_at' => $now,
                    ];
                    if ($activation === null) {
                        $activationValues['created_at'] = $now;
                        $connection->table('master_core_plugin_activations')->insert($activationValues);
                    } else {
                        $connection->table('master_core_plugin_activations')->where('plugin_id', $request->pluginId)->update($activationValues);
                    }
                }

                $this->audit->recordRuntimeOn($connection, $connection->getPdo(), [
                    'event_name' => $request->type->auditEventName(),
                    'outcome' => 'succeeded',
                    'metadata' => [
                        'plugin_id' => $request->pluginId,
                        'composer_package' => $request->composerPackage,
                        'operation_id' => $admission->operationId,
                        'release_id' => $request->applicationReleaseId,
                        'actor_type' => $actor->type,
                        'actor_id' => $actor->id,
                        'expected_generation' => $currentGeneration,
                        'observed_generation' => $nextGeneration,
                        'fence' => $lease->fencingToken,
                        'result' => 'success',
                    ],
                ]);

                if ($changed) {
                    $connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->update(['generation' => $nextGeneration, 'updated_at' => $now]);
                }
                $this->stateMachine->assertTransition(RuntimeOperationStatus::Running, RuntimeOperationStatus::Succeeded);
                $connection->table('master_core_plugin_operations')->where('operation_id', $admission->operationId)->update([
                    'from_state' => $from, 'to_state' => $to, 'generation' => $nextGeneration,
                    'result' => 'succeeded', 'reason_code' => null, 'updated_at' => $now, 'completed_at' => $now,
                ]);

                // The final read is the commit-boundary fencing gate.
                $this->leases->assertHeldOn($connection, $lease);

                return new RuntimeLifecycleExecutionResult($admission->operationId, RuntimeOperationStatus::Succeeded, $changed, $nextGeneration, false);
            });
        } catch (Throwable $exception) {
            // Resolve only from the operation row, exact desired state, and the matching committed audit.
            $committed = $this->committedEvidence($connection, $request, $actor, $admission->operationId);
            if ($committed !== null) {
                try { $this->leases->release($lease); } catch (Throwable) { /* retain fail-closed lease evidence */ }
                return $committed;
            }

            if (! $this->confirmedNotCommitted($connection, $request, $admission->operationId)) {
                throw RuntimeOperationAdmissionException::rejected('ambiguous_outcome');
            }

            // A second bounded transaction records failure only if the same fence still owns the lease.
            if (! $this->recordFailure($connection, $request, $actor, $admission->operationId, $lease, $exception)) {
                throw RuntimeOperationAdmissionException::rejected('operation_reconciliation_required');
            }
            throw RuntimeOperationAdmissionException::rejected('operation_failed');
        }

        // Release is a separate, fenced transaction after the atomic state/audit commit.
        $this->leases->release($lease);

        return $result;
    }

    private function identityMatches(RuntimeLifecycleRequest $request, ?object $row): bool
    {
        return $row !== null
            && ($row->plugin_id ?? null) === $request->pluginId
            && ($row->composer_package ?? null) === $request->composerPackage
            && ($row->package_version ?? null) === $request->packageVersion
            && ($row->package_content_sha256 ?? null) === $request->packageContentSha256
            && ($row->manifest_sha256 ?? null) === $request->manifestSha256;
    }

    private function verifiedReleaseMatches(string $releaseId): bool
    {
        try {
            $current = $this->verifiedRelease->verifiedReleaseId();
            return is_string($current) && hash_equals($current, $releaseId);
        } catch (Throwable) {
            return false;
        }
    }

    private function committedEvidence(Connection $connection, RuntimeLifecycleRequest $request, RuntimeActor $actor, string $operationId): ?RuntimeLifecycleExecutionResult
    {
        try {
            $operation = $connection->table('master_core_plugin_operations')->where('operation_id', $operationId)->first();
            if ($operation === null || ($operation->result ?? null) !== 'succeeded'
                || ($operation->request_fingerprint ?? null) !== $request->fingerprint()
                || ($operation->actor_type ?? null) !== $actor->type || ($operation->actor_id ?? null) !== $actor->id
                || ! in_array($operation->to_state ?? null, ['active', 'inactive'], true)) {
                return null;
            }
            $currentGeneration = CanonicalGeneration::parse($connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->value('generation'));
            $recordedGeneration = CanonicalGeneration::parse($operation->generation ?? null);
            if ($currentGeneration === null || $recordedGeneration === null || $currentGeneration !== $recordedGeneration) return null;

            $activation = $connection->table('master_core_plugin_activations')->where('plugin_id', $request->pluginId)->first();
            $toState = (string) $operation->to_state;
            if (($activation === null && $toState !== 'inactive')
                || ($activation !== null && (($activation->state ?? null) !== $toState || ! $this->identityMatches($request, $activation)))) return null;

            $audit = $connection->table(RuntimeLifecycleAuditTable::name())
                ->where('operation_id', $operationId)->where('event_name', $request->type->auditEventName())
                ->where('plugin_id', $request->pluginId)->where('composer_package', $request->composerPackage)
                ->where('actor_type', $actor->type)->where('actor_id', $actor->id)
                ->where('release_id', $request->applicationReleaseId)
                ->where('expected_generation', $request->expectedGeneration)
                ->where('observed_generation', $recordedGeneration)
                ->where('fencing_token', $operation->fencing_token)
                ->where('outcome', 'succeeded')->where('result', 'success')->exists();
            if (! $audit) return null;

            return new RuntimeLifecycleExecutionResult($operationId, RuntimeOperationStatus::Succeeded,
                ($operation->from_state ?? null) !== $toState, $currentGeneration, true);
        } catch (Throwable) {
            return null;
        }
    }

    private function confirmedNotCommitted(Connection $connection, RuntimeLifecycleRequest $request, string $operationId): bool
    {
        try {
            $operation = $connection->table('master_core_plugin_operations')->where('operation_id', $operationId)->first();
            $generation = CanonicalGeneration::parse($connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->value('generation'));
            if ($operation === null || ($operation->result ?? null) !== 'admitted'
                || ($operation->request_fingerprint ?? null) !== $request->fingerprint()
                || $generation !== $request->expectedGeneration) return false;
            $activation = $connection->table('master_core_plugin_activations')->where('plugin_id', $request->pluginId)->first();
            $activationGeneration = $activation === null ? null : CanonicalGeneration::parse($activation->generation ?? null);
            if ($activation !== null && (($activation->operation_id ?? null) === $operationId
                || $activationGeneration === null || $activationGeneration > $request->expectedGeneration)) return false;
            $successfulAudit = $connection->table(RuntimeLifecycleAuditTable::name())
                ->where('operation_id', $operationId)->where('event_name', $request->type->auditEventName())
                ->where('outcome', 'succeeded')->exists();
            return ! $successfulAudit;
        } catch (Throwable) {
            return false;
        }
    }

    private function recordFailure(Connection $connection, RuntimeLifecycleRequest $request, RuntimeActor $actor, string $operationId, RuntimeLeaseToken $lease, Throwable $cause): bool
    {
        try {
            $recorded = $connection->transaction(function () use ($connection, $request, $actor, $operationId, $lease, $cause): bool {
                $runtime = $connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first();
                $connection->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->lockForUpdate()->first();
                $operation = $connection->table('master_core_plugin_operations')->where('operation_id', $operationId)->lockForUpdate()->first();
                if ($runtime === null || $operation === null || in_array($operation->result ?? null, ['succeeded', 'failed'], true)) return false;
                $this->leases->assertHeldOn($connection, $lease);
                $fromStatus = RuntimeOperationStatus::tryFrom((string) $operation->result);
                if ($fromStatus === RuntimeOperationStatus::Admitted) {
                    $this->stateMachine->assertTransition($fromStatus, RuntimeOperationStatus::Running);
                    $connection->table('master_core_plugin_operations')->where('operation_id', $operationId)->update(['result' => 'running']);
                    $fromStatus = RuntimeOperationStatus::Running;
                }
                if ($fromStatus !== RuntimeOperationStatus::Running) return false;
                $this->stateMachine->assertTransition($fromStatus, RuntimeOperationStatus::Failed);
                $reason = $this->auditReason($cause);
                $now = $this->databaseNow($connection);
                $connection->table('master_core_plugin_operations')->where('operation_id', $operationId)->update([
                    'result' => 'failed', 'reason_code' => $reason, 'updated_at' => $now, 'completed_at' => $now,
                ]);
                $generation = CanonicalGeneration::parse($runtime->generation ?? null);
                if ($generation === null) throw RuntimeOperationAdmissionException::unavailable();
                $this->audit->recordRuntimeOn($connection, $connection->getPdo(), [
                    'event_name' => $request->type->failureAuditEventName(), 'outcome' => 'failed',
                    'metadata' => [
                        'plugin_id' => $request->pluginId, 'composer_package' => $request->composerPackage,
                        'operation_id' => $operationId, 'release_id' => $request->applicationReleaseId,
                        'actor_type' => $actor->type, 'actor_id' => $actor->id,
                        'expected_generation' => $request->expectedGeneration, 'observed_generation' => $generation,
                        'fence' => $lease->fencingToken, 'result' => 'failed', 'reason_code' => $reason,
                    ],
                ]);
                $this->leases->assertHeldOn($connection, $lease);
                return true;
            });
            if (! $recorded) return false;
            $this->leases->release($lease);
            return true;
        } catch (Throwable) {
            // Failure evidence cannot be safely recorded without the authoritative active fence and audit transaction.
            return false;
        }
    }

    private function auditReason(Throwable $cause): string
    {
        if ($cause instanceof RuntimeOperationAdmissionException) {
            return match ($cause->reasonCode) {
                'stale_generation' => 'stale_generation',
                'lease_fence_lost', 'lease_reconciliation_required' => 'fence_lost',
                'release_unverified', 'application_release_unverified' => 'release_unverified',
                'package_identity_mismatch', 'activation_identity_conflict' => 'package_identity_mismatch',
                'lease_unavailable', 'runtime_connection_unavailable', 'runtime_clock_unavailable' => 'lease_unavailable',
                default => 'operation_failed',
            };
        }

        return 'audit_unavailable';
    }

    private function connection(): Connection
    {
        $configuration = config('database.connections.'.self::CONNECTION);
        $connection = $this->database->connection(self::CONNECTION);
        $testSqlite = $connection->getDriverName() === 'sqlite' && app()->runningUnitTests()
            && is_array($configuration) && ($configuration['database'] ?? null) === ':memory:';
        if ($connection->getName() !== self::CONNECTION || ($connection->getDriverName() !== 'mysql' && ! $testSqlite)) {
            throw RuntimeOperationAdmissionException::unavailable();
        }

        return $connection;
    }

    private function assertTransactionAvailable(Connection $connection, \PDO $pdo): void
    {
        if ($connection->transactionLevel() !== 0 || $pdo->inTransaction()) {
            throw RuntimeOperationAdmissionException::rejected('runtime_outer_transaction_active');
        }
    }

    private function assertConnectionAvailable(Connection $connection, \PDO $pdo): void
    {
        if ($this->connection() !== $connection || $connection->getPdo() !== $pdo) {
            throw RuntimeOperationAdmissionException::rejected('runtime_connection_unavailable');
        }
        $this->assertTransactionAvailable($connection, $pdo);
    }

    private function databaseNow(Connection $connection): string
    {
        $sql = $connection->getDriverName() === 'mysql' ? 'SELECT UTC_TIMESTAMP(6) AS runtime_now' : 'SELECT CURRENT_TIMESTAMP AS runtime_now';
        $value = $connection->selectOne($sql)?->runtime_now;
        if (! is_string($value) || $value === '') {
            throw RuntimeOperationAdmissionException::unavailable();
        }

        return $value;
    }
}
