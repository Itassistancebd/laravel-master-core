<?php

namespace MasterCore\AuditLogs\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use MasterCore\AuditLogs\Contracts\ConnectionAwareAuditLogger;
use MasterCore\AuditLogs\Support\AuditEventCatalog;

final class DatabaseAuditLogger implements ConnectionAwareAuditLogger
{
    public const RUNTIME_TABLE = 'master_core_plugin_runtime_audit_events';

    private const RUNTIME_REASON_CODES = [
        'invalid_request',
        'not_found',
        'conflict',
        'stale_generation',
        'lease_unavailable',
        'fence_lost',
        'package_identity_mismatch',
        'release_unverified',
        'audit_unavailable',
        'operation_failed',
        'ambiguous_outcome',
        'recovery_rejected',
    ];

    public function __construct(
        private readonly AuditEventCatalog $catalog,
        private readonly ?DatabaseManager $database = null,
    ) {}

    public function record(array $event): void
    {
        $this->persist(DB::connection(), $event);
    }

    public function recordOn(Connection $connection, array $event): void
    {
        $this->persist($connection, $event);
    }

    public function recordRuntimeOn(Connection $connection, \PDO $mutationPdo, array $event): void
    {
        $this->persist($connection, $event, $mutationPdo);
    }

    /** @param array<string, mixed> $event */
    private function persist(Connection $connection, array $event, ?\PDO $runtimeMutationPdo = null): void
    {
        $allowed = ['event_name', 'outcome', 'actor', 'subject', 'metadata', 'before_values', 'after_values', 'occurred_at'];
        if (array_diff(array_keys($event), $allowed)) {
            throw ValidationException::withMessages(['event' => ['The audit event contains unsupported fields.']]);
        }

        $name = $event['event_name'] ?? null;
        $definition = is_string($name) ? $this->catalog->definition($name) : null;
        if ($definition === null) {
            throw ValidationException::withMessages(['event_name' => ['The audit event is not registered.']]);
        }

        $runtimeLifecycle = $definition['strict_metadata'] ?? false;
        if ($runtimeLifecycle && (array_key_exists('actor', $event)
            || array_key_exists('subject', $event)
            || array_key_exists('before_values', $event)
            || array_key_exists('after_values', $event))) {
            throw ValidationException::withMessages(['event' => ['Runtime lifecycle audit identity and payload must use the approved metadata contract.']]);
        }

        $outcome = $event['outcome'] ?? 'succeeded';
        if (! in_array($outcome, ['succeeded', 'failed', 'denied'], true)) {
            throw ValidationException::withMessages(['outcome' => ['The audit outcome is invalid.']]);
        }

        $request = app()->bound('request') ? request() : null;
        $httpRequest = $request?->route() ? $request : null;
        $actor = $event['actor'] ?? ($httpRequest?->user());
        $subject = $event['subject'] ?? null;
        $metadataInput = $event['metadata'] ?? [];
        if ($runtimeLifecycle) {
            if (! is_array($metadataInput)) {
                throw ValidationException::withMessages(['metadata' => ['Runtime lifecycle metadata must be an object.']]);
            }
            $authoritativeConnection = $this->database?->connection('plugin_runtime');
            if ($connection->getName() !== 'plugin_runtime'
                || $authoritativeConnection === null
                || $connection !== $authoritativeConnection
                || $connection->transactionLevel() < 1) {
                throw ValidationException::withMessages(['connection' => ['Runtime lifecycle audit requires the active plugin_runtime transaction connection.']]);
            }
            $pdo = $connection->getPdo();
            if ($runtimeMutationPdo === null
                || ! $pdo instanceof \PDO
                || $pdo !== $runtimeMutationPdo
                || ! $runtimeMutationPdo->inTransaction()) {
                throw ValidationException::withMessages(['connection' => ['Runtime lifecycle audit requires the active plugin_runtime transaction connection.']]);
            }
            $metadata = $this->runtimeMetadata($metadataInput, $definition['metadata'], $definition['required_metadata'] ?? []);
            $metadata['actor_id'] = $this->authenticatedRuntimeActorId($metadata, $httpRequest);
            $expectedOutcome = match ($metadata['result']) {
                'success' => 'succeeded',
                'failed' => 'failed',
                'rejected' => 'denied',
            };
            if (isset($event['outcome']) && $event['outcome'] !== $expectedOutcome) {
                throw ValidationException::withMessages(['outcome' => ['Runtime audit outcome must match its approved result.']]);
            }
            $outcome = $expectedOutcome;
        } else {
            $metadata = $this->safeMap((array) $metadataInput, $definition['metadata']);
        }
        $before = $this->safeMap((array) ($event['before_values'] ?? []), $definition['snapshots']);
        $after = $this->safeMap((array) ($event['after_values'] ?? []), $definition['snapshots']);
        $payload = compact('metadata', 'before', 'after');

        if (strlen(json_encode($payload, JSON_THROW_ON_ERROR)) > (int) config('master-core-audit-logs.max_payload_bytes', 16384)) {
            throw ValidationException::withMessages(['event' => ['The audit event exceeds the configured payload limit.']]);
        }

        $source = $httpRequest ? 'http' : (app()->runningInConsole() ? 'console' : 'system');
        $correlation = $httpRequest?->header((string) config('master-core-audit-logs.correlation_header', 'X-Correlation-ID'));
        if (! is_string($correlation) || ! preg_match('/^[A-Za-z0-9._-]{1,64}$/', $correlation)) {
            $correlation = (string) Str::ulid();
        }

        $values = [
            'id' => (string) Str::ulid(),
            'event_name' => $name,
            'category' => $definition['category'],
            'outcome' => $outcome,
            'source' => $source,
            'actor_type' => $runtimeLifecycle ? $metadata['actor_type'] : $this->modelType($actor),
            'actor_id' => $runtimeLifecycle ? $metadata['actor_id'] : $this->identifier($actor),
            'subject_type' => $this->modelType($subject),
            'subject_id' => $this->identifier($subject),
            'correlation_id' => $correlation,
            'request_method' => $httpRequest ? Str::limit((string) $httpRequest->method(), 10, '') : null,
            'route_name' => $httpRequest && is_string($httpRequest->route()?->getName()) ? Str::limit($httpRequest->route()->getName(), 191, '') : null,
            'ip_address' => config('master-core-audit-logs.capture_ip_address', true) ? $httpRequest?->ip() : null,
            'user_agent' => config('master-core-audit-logs.capture_user_agent', true)
                ? $this->userAgent($httpRequest?->userAgent()) : null,
            'before_values' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null,
            'after_values' => $after ? json_encode($after, JSON_THROW_ON_ERROR) : null,
            'metadata' => $metadata ? json_encode($metadata, JSON_THROW_ON_ERROR) : null,
            'occurred_at' => isset($event['occurred_at']) ? Carbon::parse($event['occurred_at'])->utc() : now()->utc(),
            'created_at' => now()->utc(),
        ];

        if ($runtimeLifecycle) {
            if ($runtimeMutationPdo === null) {
                throw ValidationException::withMessages(['connection' => ['Runtime lifecycle audit requires the exact mutation PDO.']]);
            }
            $connection->table(self::RUNTIME_TABLE)->insert([
                'id' => $values['id'],
                'operation_id' => $metadata['operation_id'],
                'event_name' => $name,
                'category' => 'plugin_runtime',
                'outcome' => $outcome,
                'result' => $metadata['result'],
                'plugin_id' => $metadata['plugin_id'],
                'composer_package' => $metadata['composer_package'],
                'release_id' => $metadata['release_id'] ?? null,
                'expected_generation' => $metadata['expected_generation'] ?? null,
                'observed_generation' => $metadata['observed_generation'] ?? null,
                'fencing_token' => $metadata['fence'] ?? null,
                'actor_type' => $metadata['actor_type'],
                'actor_id' => $metadata['actor_id'],
                'reason_code' => $metadata['reason_code'] ?? null,
                'metadata' => $values['metadata'],
                'occurred_at' => $values['occurred_at'],
                'created_at' => $values['created_at'],
            ]);
            return;
        }

        $connection->table((string) config('master-core-audit-logs.table', 'master_core_audit_events'))->insert($values);
    }

    /** @param list<string> $keys @return array<string, mixed> */
    private function safeMap(array $values, array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            if (! array_key_exists($key, $values) || $this->sensitiveKey($key)) {
                continue;
            }
            $value = $values[$key];
            if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
                $result[$key] = $value;
            } elseif (is_string($value)) {
                $result[$key] = Str::limit($value, 256, '');
            } elseif (is_array($value) && count($value) <= 100) {
                $result[$key] = array_values(array_filter($value, fn ($item): bool => is_string($item) || is_int($item)));
            }
        }

        return $result;
    }

    /** @param list<string> $allowed @param list<string> $required @return array<string, string|int> */
    private function runtimeMetadata(array $values, array $allowed, array $required): array
    {
        if (array_diff(array_keys($values), $allowed)) {
            throw ValidationException::withMessages(['metadata' => ['Runtime lifecycle metadata contains an unapproved field.']]);
        }
        foreach ($required as $key) {
            if (! array_key_exists($key, $values)) {
                throw ValidationException::withMessages(['metadata' => ['Runtime lifecycle metadata is incomplete.']]);
            }
        }

        if (PHP_INT_SIZE !== 8) {
            throw ValidationException::withMessages(['metadata' => ['Runtime lifecycle audit requires 64-bit integer support.']]);
        }

        $stringLimits = [
            'plugin_id' => 128,
            'composer_package' => 191,
            'operation_id' => 36,
            'release_id' => 191,
            'actor_type' => 16,
            'actor_id' => 191,
            'reason_code' => 64,
        ];
        foreach ($stringLimits as $key => $limit) {
            if (! array_key_exists($key, $values)) {
                continue;
            }
            if (! is_string($values[$key]) || $values[$key] === '' || strlen($values[$key]) > $limit) {
                throw ValidationException::withMessages(['metadata' => ['Runtime lifecycle metadata contains an invalid string value.']]);
            }
        }

        if (! preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D', $values['plugin_id'])
            || ! preg_match('~^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$~D', $values['composer_package'])
            || ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $values['operation_id'])
            || ! in_array($values['actor_type'], ['web_user', 'cli_operator', 'system'], true)
            || ! in_array($values['result'], ['success', 'failed', 'rejected'], true)) {
            throw ValidationException::withMessages(['metadata' => ['Runtime lifecycle metadata contains an invalid identity or result.']]);
        }

        if (isset($values['release_id']) && preg_match('/[\x00-\x1F\x7F]/', $values['release_id'])) {
            throw ValidationException::withMessages(['metadata' => ['Runtime lifecycle release identity is invalid.']]);
        }

        foreach (['expected_generation', 'observed_generation', 'fence'] as $key) {
            if (array_key_exists($key, $values)
                && (! is_int($values[$key]) || $values[$key] < 0)) {
                throw ValidationException::withMessages(['metadata' => ['Runtime lifecycle counters must be nonnegative integers.']]);
            }
        }
        if (array_key_exists('expected_generation', $values) !== array_key_exists('observed_generation', $values)) {
            throw ValidationException::withMessages(['metadata' => ['Expected and observed generation must be supplied together.']]);
        }

        if ($values['result'] === 'success') {
            if (array_key_exists('reason_code', $values)) {
                throw ValidationException::withMessages(['metadata' => ['Successful Runtime lifecycle events cannot contain a failure reason.']]);
            }
            foreach (['release_id', 'expected_generation', 'observed_generation', 'fence'] as $key) {
                if (! array_key_exists($key, $values)) {
                    throw ValidationException::withMessages(['metadata' => ['Successful Runtime lifecycle evidence is incomplete.']]);
                }
            }
        } elseif (! isset($values['reason_code']) || ! in_array($values['reason_code'], self::RUNTIME_REASON_CODES, true)) {
            throw ValidationException::withMessages(['metadata' => ['Failed or rejected Runtime lifecycle events require an approved reason code.']]);
        }

        return $values;
    }

    /**
     * Runtime actor identity must come from Laravel's authenticated HTTP request.
     * CLI and system identities fail closed until their trusted resolvers exist.
     *
     * @param array<string, mixed> $metadata
     */
    private function authenticatedRuntimeActorId(array $metadata, ?\Illuminate\Http\Request $request): string
    {
        $user = $request?->user();
        if ($metadata['actor_type'] !== 'web_user' || ! $user instanceof Authenticatable) {
            throw ValidationException::withMessages(['metadata' => ['Runtime audit actor is not authenticated by an approved identity source.']]);
        }

        $authenticatedId = $this->identifier($user);
        if ($authenticatedId === null || ! hash_equals($authenticatedId, $metadata['actor_id'])) {
            throw ValidationException::withMessages(['metadata' => ['Runtime audit actor identity does not match the authenticated user.']]);
        }

        return $authenticatedId;
    }

    private function sensitiveKey(string $key): bool
    {
        return (bool) preg_match('/password|token|secret|credential|cookie|session|authorization|csrf|private[_-]?key/i', $key);
    }

    private function userAgent(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $limit = min(512, max(1, (int) config('master-core-audit-logs.max_user_agent_bytes', 512)));

        return mb_strcut(preg_replace('/[\x00-\x1F\x7F]/u', '', $value) ?? '', 0, $limit, 'UTF-8');
    }

    private function identifier(mixed $model): ?string
    {
        if ($model instanceof Authenticatable) {
            return Str::limit((string) $model->getAuthIdentifier(), 191, '');
        }

        return $model instanceof Model ? Str::limit((string) $model->getKey(), 191, '') : null;
    }

    private function modelType(mixed $model): ?string
    {
        if ($model instanceof Model) {
            return Str::limit($model->getMorphClass(), 191, '');
        }

        return $model instanceof Authenticatable ? Str::limit($model::class, 191, '') : null;
    }
}
