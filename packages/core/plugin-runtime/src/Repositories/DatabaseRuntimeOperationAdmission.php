<?php

namespace MasterCore\PluginRuntime\Repositories;

use Illuminate\Database\DatabaseManager;
use MasterCore\PluginRuntime\Contracts\RuntimeActorProvider;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleRequest;
use MasterCore\PluginRuntime\Operations\RuntimeOperationAdmissionResult;
use MasterCore\PluginRuntime\Operations\RuntimeOperationStatus;
use Illuminate\Support\Str;
use Throwable;

final class DatabaseRuntimeOperationAdmission
{
    private const CONNECTION = 'plugin_runtime';

    public function __construct(
        private readonly DatabaseManager $database,
        private readonly RuntimeActorProvider $actors,
        private readonly RuntimeLifecycleEligibilityVerifier $eligibility,
    ) {}

    public function admit(RuntimeLifecycleRequest $request): RuntimeOperationAdmissionResult
    {
        try {
            $actor = $this->actors->currentActor();
        } catch (Throwable) {
            throw RuntimeOperationAdmissionException::unavailable();
        }
        if ($actor === null || $actor->type !== 'web_user') {
            throw RuntimeOperationAdmissionException::unavailable();
        }
        try {
            $eligibility = $this->eligibility->verify($request);
        } catch (Throwable) {
            throw RuntimeOperationAdmissionException::unavailable();
        }
        if (! $eligibility->isEligible()) {
            throw RuntimeOperationAdmissionException::rejected($eligibility->reasonCode);
        }

        try {
            $configuration = config('database.connections.'.self::CONNECTION);
            $connection = $this->database->connection(self::CONNECTION);
            if ($connection->getName() !== self::CONNECTION
                || ! is_array($configuration)
                || ($connection->getDriverName() !== 'mysql'
                    && ! ($connection->getDriverName() === 'sqlite'
                        && app()->runningUnitTests()
                        && ($configuration['database'] ?? null) === ':memory:'))) {
                throw RuntimeOperationAdmissionException::unavailable();
            }

            return $connection->transaction(function () use ($connection, $request, $actor): RuntimeOperationAdmissionResult {
                // The approved global singleton is always the first lifecycle lock.
                $runtime = $connection->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first();
                if ($runtime === null) {
                    throw RuntimeOperationAdmissionException::unavailable();
                }

                $existing = $connection->table('master_core_plugin_operations')
                    ->where('plugin_id', $request->pluginId)
                    ->where('idempotency_key', $request->idempotencyKey)
                    ->lockForUpdate()->first();
                if ($existing !== null) {
                    return $this->existingResult($existing, $request, $actor->type, $actor->id);
                }

                if ($this->generation($runtime->generation ?? null) !== $request->expectedGeneration) {
                    throw RuntimeOperationAdmissionException::unavailable();
                }

                $now = now()->utc();
                $operationId = (string) Str::uuid();
                $connection->table('master_core_plugin_operations')->insert([
                    'operation_id' => $operationId,
                    'idempotency_key' => $request->idempotencyKey,
                    'operation_type' => $request->type->value,
                    'plugin_id' => $request->pluginId,
                    'composer_package' => $request->composerPackage,
                    'package_version' => $request->packageVersion,
                    'package_content_sha256' => $request->packageContentSha256,
                    'manifest_sha256' => $request->manifestSha256,
                    'application_release_id' => $request->applicationReleaseId,
                    'request_fingerprint' => $request->fingerprint(),
                    'expected_generation' => $request->expectedGeneration,
                    'from_state' => null,
                    'to_state' => null,
                    'generation' => null,
                    'fencing_token' => null,
                    'actor_type' => $actor->type,
                    'actor_id' => $actor->id,
                    'result' => RuntimeOperationStatus::Admitted->value,
                    'reason_code' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'completed_at' => null,
                ]);

                return new RuntimeOperationAdmissionResult($operationId, RuntimeOperationStatus::Admitted, false);
            });
        } catch (RuntimeOperationAdmissionException $exception) {
            throw $exception;
        } catch (Throwable) {
            // Resolve an insert/commit ambiguity only from a complete exact row match.
            try {
                $connection = $this->database->connection(self::CONNECTION);
                $existing = $connection->table('master_core_plugin_operations')
                    ->where('plugin_id', $request->pluginId)
                    ->where('idempotency_key', $request->idempotencyKey)
                    ->first();
                if ($existing !== null) {
                    return $this->existingResult($existing, $request, $actor->type, $actor->id);
                }
            } catch (Throwable) {
                // Keep the public failure generic.
            }

            throw RuntimeOperationAdmissionException::unavailable();
        }
    }

    private function existingResult(object $row, RuntimeLifecycleRequest $request, string $actorType, string $actorId): RuntimeOperationAdmissionResult
    {
        if (! hash_equals((string) ($row->request_fingerprint ?? ''), $request->fingerprint())
            || ($row->idempotency_key ?? null) !== $request->idempotencyKey
            || ($row->operation_type ?? null) !== $request->type->value
            || ($row->plugin_id ?? null) !== $request->pluginId
            || ($row->composer_package ?? null) !== $request->composerPackage
            || ($row->package_version ?? null) !== $request->packageVersion
            || ($row->package_content_sha256 ?? null) !== $request->packageContentSha256
            || ($row->manifest_sha256 ?? null) !== $request->manifestSha256
            || ($row->application_release_id ?? null) !== $request->applicationReleaseId
            || ($row->actor_type ?? null) !== $actorType
            || ($row->actor_id ?? null) !== $actorId) {
            throw RuntimeOperationAdmissionException::unavailable();
        }

        $status = RuntimeOperationStatus::tryFrom((string) ($row->result ?? ''));
        if ($status === null) {
            throw RuntimeOperationAdmissionException::unavailable();
        }

        return new RuntimeOperationAdmissionResult((string) $row->operation_id, $status, true);
    }

    private function generation(mixed $value): ?int
    {
        if (PHP_INT_SIZE < 8 || (! is_int($value) && ! (is_string($value) && preg_match('/\A(?:0|[1-9][0-9]*)\z/D', $value)))) {
            return null;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($parsed) && $parsed >= 0 ? $parsed : null;
    }
}
