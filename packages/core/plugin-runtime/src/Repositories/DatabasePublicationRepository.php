<?php

namespace MasterCore\PluginRuntime\Repositories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use MasterCore\PluginRuntime\Contracts\PublicationAuditRecorder;
use MasterCore\PluginRuntime\Contracts\PublicationRepository;
use MasterCore\PluginRuntime\Exceptions\PublicationConflictException;
use MasterCore\PluginRuntime\Exceptions\PublicationUnavailableException;
use MasterCore\PluginRuntime\Publication\PublicationAction;
use MasterCore\PluginRuntime\Publication\PublicationActor;
use MasterCore\PluginRuntime\Publication\PublicationBinding;
use MasterCore\PluginRuntime\Publication\PublicationDecision;
use MasterCore\PluginRuntime\Publication\PublicationPackageFacts;
use MasterCore\PluginRuntime\Publication\PublicationReasonCode;
use MasterCore\PluginRuntime\Publication\PublicationStatus;
use MasterCore\PluginRuntime\Publication\PublicationSubmission;
use Throwable;

/** Runtime persistence is pinned to plugin_runtime and never falls back to default. */
final readonly class DatabasePublicationRepository implements PublicationRepository
{
    private const SUBMISSIONS = 'master_core_plugin_publication_submissions';

    private const DECISIONS = 'master_core_plugin_publication_decisions';

    public function __construct(
        private DatabaseManager $database,
        private PublicationAuditRecorder $audit,
    ) {}

    /** @return array{submissions:list<PublicationSubmission>,total:int} */
    public function list(?PublicationStatus $status, ?string $pluginId, int $page, int $perPage): array
    {
        if ($page < 1 || $perPage < 1 || $perPage > 100
            || ($pluginId !== null && ! preg_match('/^[a-z0-9]+(?:\\.[a-z0-9]+)+$/D', $pluginId))) {
            throw PublicationConflictException::conflict();
        }

        try {
            $connection = $this->connection();
            $this->assertTables($connection);
            $query = $connection->table(self::SUBMISSIONS);
            if ($status !== null) {
                $query->where('status', $status->value);
            }
            if ($pluginId !== null) {
                $query->where('plugin_id', $pluginId);
            }

            $total = (clone $query)->count();
            $rows = $query->orderByDesc('updated_at')->orderByDesc('submission_id')
                ->forPage($page, $perPage)->get();
            $submissions = [];
            foreach ($rows as $row) {
                $submissions[] = $this->submissionFromRow($connection, $row);
            }

            return ['submissions' => $submissions, 'total' => (int) $total];
        } catch (PublicationUnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw PublicationUnavailableException::unavailable($exception);
        }
    }

    public function createSubmission(PublicationPackageFacts $package, string $requestId, PublicationActor $actor): PublicationSubmission
    {
        $this->assertRequestId($requestId);

        try {
            $connection = $this->connection();
            $this->assertTables($connection);

            $connection->transaction(function () use ($connection, $package, $requestId, $actor): void {
                $existing = $connection->table(self::SUBMISSIONS)->where('request_id', $requestId)->first();
                if ($existing !== null) {
                    $existingFacts = $this->factsFromRow($existing);
                    if (! $this->samePackage($existingFacts, $package)
                        || $existing->submitted_by_type !== $actor->type
                        || (string) $existing->submitted_by_id !== $actor->id) {
                        throw PublicationConflictException::conflict();
                    }

                    return;
                }
                if ($connection->table(self::DECISIONS)->where('request_id', $requestId)->exists()) {
                    throw PublicationConflictException::conflict();
                }
                if ($connection->table(self::SUBMISSIONS)->where('active_binding_sha256', $package->binding->sha256)->exists()) {
                    throw PublicationConflictException::conflict();
                }

                $now = CarbonImmutable::now('UTC');
                $submissionId = (string) Str::ulid();
                $decisionId = (string) Str::ulid();
                $connection->table(self::SUBMISSIONS)->insert([
                    'submission_id' => $submissionId,
                    'request_id' => $requestId,
                    ...$package->databaseValues(),
                    'active_binding_sha256' => $package->binding->sha256,
                    'status' => PublicationStatus::Submitted->value,
                    // The initial submitted decision is revision 1.
                    'row_version' => 1,
                    'submitted_by_type' => $actor->type,
                    'submitted_by_id' => $actor->id,
                    'reviewer_type' => null,
                    'reviewer_id' => null,
                    'submitted_at' => $this->date($now),
                    'review_started_at' => null,
                    'created_at' => $this->date($now),
                    'updated_at' => $this->date($now),
                ]);
                $connection->table(self::DECISIONS)->insert([
                    'decision_id' => $decisionId,
                    'request_id' => $requestId,
                    'submission_id' => $submissionId,
                    'revision' => 1,
                    'action' => PublicationAction::Submitted->value,
                    'from_state' => null,
                    'to_state' => PublicationStatus::Submitted->value,
                    ...$this->decisionBinding($package),
                    'actor_type' => $actor->type,
                    'actor_id' => $actor->id,
                    'reason_code' => null,
                    'reason_text' => null,
                    'evidence_ref' => null,
                    'created_at' => $this->date($now),
                ]);

                $this->writeAudit($connection, $package, $submissionId, $decisionId, $actor, null, PublicationStatus::Submitted, null, $now);
            });

            $row = $connection->table(self::SUBMISSIONS)->where('request_id', $requestId)->first();
            if ($row === null) {
                throw PublicationUnavailableException::unavailable();
            }

            return $this->submissionFromRow($connection, $row);
        } catch (PublicationConflictException|PublicationUnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw PublicationConflictException::conflict();
            }
            throw PublicationUnavailableException::unavailable($exception);
        }
    }

    public function transition(
        string $submissionId,
        string $requestId,
        int $expectedRowVersion,
        PublicationAction $action,
        PublicationActor $actor,
        ?PublicationReasonCode $reason,
        ?PublicationPackageFacts $expectedPackage = null,
    ): PublicationSubmission {
        $this->assertRequestId($requestId);
        if ($action === PublicationAction::Submitted) {
            throw PublicationConflictException::conflict();
        }

        try {
            $connection = $this->connection();
            $this->assertTables($connection);
            $connection->transaction(function () use ($connection, $submissionId, $requestId, $expectedRowVersion, $action, $actor, $reason, $expectedPackage): void {
                $duplicate = $connection->table(self::DECISIONS)->where('request_id', $requestId)->first();
                if ($duplicate !== null) {
                    if ($duplicate->submission_id !== $submissionId
                        || $duplicate->action !== $action->value
                        || $duplicate->actor_type !== $actor->type
                        || (string) $duplicate->actor_id !== $actor->id
                        || $duplicate->reason_code !== $reason?->value) {
                        throw PublicationConflictException::conflict();
                    }
                    return;
                }
                if ($connection->table(self::SUBMISSIONS)->where('request_id', $requestId)->exists()) {
                    throw PublicationConflictException::conflict();
                }

                $row = $connection->table(self::SUBMISSIONS)->where('submission_id', $submissionId)->lockForUpdate()->first();
                if ($row === null) {
                    throw PublicationConflictException::conflict();
                }
                $current = PublicationStatus::tryFrom((string) $row->status);
                if ($current === null || (int) $row->row_version !== $expectedRowVersion) {
                    throw PublicationConflictException::conflict();
                }

                $target = $this->targetState($current, $action);
                if ($target === null) {
                    throw PublicationConflictException::conflict();
                }
                if (in_array($action, [PublicationAction::Rejected, PublicationAction::Revoked], true) && $reason === null) {
                    throw PublicationConflictException::conflict();
                }
                if ($action === PublicationAction::Approved
                    && $row->submitted_by_type === $actor->type
                    && (string) $row->submitted_by_id === $actor->id) {
                    throw PublicationConflictException::conflict();
                }

                $package = $this->factsFromRow($row);
                if ($action === PublicationAction::Approved
                    && ($expectedPackage === null || ! $this->samePackage($package, $expectedPackage))) {
                    throw PublicationConflictException::conflict();
                }
                $now = CarbonImmutable::now('UTC');
                $decisionId = (string) Str::ulid();
                $revision = $expectedRowVersion + 1;
                $updated = $connection->table(self::SUBMISSIONS)
                    ->where('submission_id', $submissionId)
                    ->where('row_version', $expectedRowVersion)
                    ->update([
                        'status' => $target->value,
                        'row_version' => $revision,
                        'active_binding_sha256' => $target->isTerminal() ? null : $package->binding->sha256,
                        'reviewer_type' => $action === PublicationAction::ReviewStarted ? $actor->type : ($row->reviewer_type ?? null),
                        'reviewer_id' => $action === PublicationAction::ReviewStarted ? $actor->id : ($row->reviewer_id ?? null),
                        'review_started_at' => $action === PublicationAction::ReviewStarted ? $this->date($now) : ($row->review_started_at ?? null),
                        'updated_at' => $this->date($now),
                    ]);
                if ($updated !== 1) {
                    throw PublicationConflictException::conflict();
                }

                $connection->table(self::DECISIONS)->insert([
                    'decision_id' => $decisionId,
                    'request_id' => $requestId,
                    'submission_id' => $submissionId,
                    'revision' => $revision,
                    'action' => $action->value,
                    'from_state' => $current->value,
                    'to_state' => $target->value,
                    ...$this->decisionBinding($package),
                    'actor_type' => $actor->type,
                    'actor_id' => $actor->id,
                    'reason_code' => $reason?->value,
                    'reason_text' => null,
                    'evidence_ref' => null,
                    'created_at' => $this->date($now),
                ]);

                $this->writeAudit($connection, $package, $submissionId, $decisionId, $actor, $current, $target, $reason, $now);
            });

            $row = $connection->table(self::SUBMISSIONS)->where('submission_id', $submissionId)->first();
            if ($row === null) {
                throw PublicationUnavailableException::unavailable();
            }

            return $this->submissionFromRow($connection, $row);
        } catch (PublicationConflictException|PublicationUnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->isUniqueViolation($exception)) {
                throw PublicationConflictException::conflict();
            }
            throw PublicationUnavailableException::unavailable($exception);
        }
    }

    public function findExact(PublicationPackageFacts $package): ?PublicationSubmission
    {
        try {
            $connection = $this->connection();
            $this->assertTables($connection);
            $row = $connection->table(self::SUBMISSIONS)
                ->where('plugin_id', $package->binding->pluginId)
                ->where('package_identity', $package->binding->packageIdentity)
                ->where('package_version', $package->binding->packageVersion)
                ->where('content_sha256', $package->binding->contentSha256)
                ->where('manifest_sha256', $package->manifestSha256)
                ->where('publisher_id', $package->binding->publisherId)
                ->where('key_id', $package->binding->keyId)
                ->where('binding_sha256', $package->binding->sha256)
                ->first();

            return $row === null ? null : $this->submissionFromRow($connection, $row);
        } catch (PublicationUnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw PublicationUnavailableException::unavailable($exception);
        }
    }

    public function findById(string $submissionId): ?PublicationSubmission
    {
        try {
            $connection = $this->connection();
            $this->assertTables($connection);
            $row = $connection->table(self::SUBMISSIONS)->where('submission_id', $submissionId)->first();

            return $row === null ? null : $this->submissionFromRow($connection, $row);
        } catch (PublicationUnavailableException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw PublicationUnavailableException::unavailable($exception);
        }
    }

    public function findApproved(PublicationPackageFacts $package): ?PublicationSubmission
    {
        $submission = $this->findExact($package);

        return $submission?->status === PublicationStatus::Approved ? $submission : null;
    }

    private function connection(): Connection
    {
        $configuration = config('database.connections.plugin_runtime');
        $isTestSqlite = is_array($configuration)
            && ($configuration['driver'] ?? null) === 'sqlite'
            && app()->runningUnitTests()
            && ($configuration['database'] ?? null) === ':memory:';
        $isConfiguredMysql = is_array($configuration) && ($configuration['driver'] ?? null) === 'mysql'
            && $this->hasMysqlTarget($configuration);
        if (! $isTestSqlite && ! $isConfiguredMysql) {
            throw PublicationUnavailableException::unavailable();
        }

        $connection = $this->database->connection('plugin_runtime');
        if ($connection->getName() !== 'plugin_runtime'
            || ($connection->getDriverName() !== 'mysql' && ! $isTestSqlite)) {
            throw PublicationUnavailableException::unavailable();
        }

        return $connection;
    }

    /** @param array<string, mixed> $configuration */
    private function hasMysqlTarget(array $configuration): bool
    {
        $url = $configuration['url'] ?? null;
        if (is_string($url) && trim($url) !== '') {
            $parts = parse_url($url);
            return is_array($parts) && is_string($parts['host'] ?? null) && $parts['host'] !== ''
                && is_string($parts['path'] ?? null) && trim($parts['path'], '/') !== ''
                && is_string($parts['user'] ?? null) && $parts['user'] !== '';
        }

        return is_string($configuration['database'] ?? null) && trim($configuration['database']) !== ''
            && is_string($configuration['username'] ?? null) && trim($configuration['username']) !== ''
            && ((is_string($configuration['host'] ?? null) && trim($configuration['host']) !== '')
                || (is_string($configuration['unix_socket'] ?? null) && trim($configuration['unix_socket']) !== ''));
    }

    private function assertTables(Connection $connection): void
    {
        $auditTable = (string) config('master-core-audit-logs.table', 'master_core_audit_events');
        $schema = $connection->getSchemaBuilder();
        if (! $schema->hasTable(self::SUBMISSIONS)
            || ! $schema->hasTable(self::DECISIONS)
            || ! $schema->hasTable($auditTable)) {
            throw PublicationUnavailableException::unavailable();
        }
    }

    private function assertRequestId(string $requestId): void
    {
        if (! Str::isUuid($requestId)) {
            throw PublicationConflictException::conflict();
        }
    }

    private function targetState(PublicationStatus $current, PublicationAction $action): ?PublicationStatus
    {
        return match ([$current, $action]) {
            [PublicationStatus::Submitted, PublicationAction::ReviewStarted] => PublicationStatus::UnderReview,
            [PublicationStatus::UnderReview, PublicationAction::Approved] => PublicationStatus::Approved,
            [PublicationStatus::UnderReview, PublicationAction::Rejected] => PublicationStatus::Rejected,
            [PublicationStatus::Approved, PublicationAction::Revoked] => PublicationStatus::Revoked,
            default => null,
        };
    }

    private function decisionTransitionIsValid(PublicationAction $action, ?PublicationStatus $from, PublicationStatus $to): bool
    {
        return match ($action) {
            PublicationAction::Submitted => $from === null && $to === PublicationStatus::Submitted,
            PublicationAction::ReviewStarted => $from === PublicationStatus::Submitted && $to === PublicationStatus::UnderReview,
            PublicationAction::Approved => $from === PublicationStatus::UnderReview && $to === PublicationStatus::Approved,
            PublicationAction::Rejected => $from === PublicationStatus::UnderReview && $to === PublicationStatus::Rejected,
            PublicationAction::Revoked => $from === PublicationStatus::Approved && $to === PublicationStatus::Revoked,
        };
    }

    /** @return array<string, mixed> */
    private function decisionBinding(PublicationPackageFacts $package): array
    {
        return [
            'plugin_id' => $package->binding->pluginId,
            'package_identity' => $package->binding->packageIdentity,
            'package_version' => $package->binding->packageVersion,
            'content_sha256' => $package->binding->contentSha256,
            'binding_sha256' => $package->binding->sha256,
            'publisher_id' => $package->binding->publisherId,
            'key_id' => $package->binding->keyId,
        ];
    }

    private function writeAudit(
        Connection $connection,
        PublicationPackageFacts $package,
        string $submissionId,
        string $decisionId,
        PublicationActor $actor,
        ?PublicationStatus $from,
        PublicationStatus $to,
        ?PublicationReasonCode $reason,
        CarbonImmutable $at,
    ): void {
        if ($actor->principal === null) {
            throw PublicationUnavailableException::unavailable();
        }

        $this->audit->record($connection, [
            'event_name' => ($from === null ? PublicationAction::Submitted : $this->actionFor($to))->auditEventName(),
            'outcome' => 'succeeded',
            'actor' => $actor->principal,
            'metadata' => [
                'submission_id' => $submissionId,
                'decision_id' => $decisionId,
                'plugin_id' => $package->binding->pluginId,
                'package_identity' => $package->binding->packageIdentity,
                'package_version' => $package->binding->packageVersion,
                'content_sha256' => $package->binding->contentSha256,
                'manifest_sha256' => $package->manifestSha256,
                'publisher_id' => $package->binding->publisherId,
                'key_id' => $package->binding->keyId,
                'previous_state' => $from?->value,
                'new_state' => $to->value,
                'reason_code' => $reason?->value,
            ],
            'occurred_at' => $at,
        ]);
    }

    private function actionFor(PublicationStatus $status): PublicationAction
    {
        return match ($status) {
            PublicationStatus::UnderReview => PublicationAction::ReviewStarted,
            PublicationStatus::Approved => PublicationAction::Approved,
            PublicationStatus::Rejected => PublicationAction::Rejected,
            PublicationStatus::Revoked => PublicationAction::Revoked,
            PublicationStatus::Submitted => PublicationAction::Submitted,
        };
    }

    private function submissionFromRow(Connection $connection, object $row): PublicationSubmission
    {
        $package = $this->factsFromRow($row);
        $status = PublicationStatus::tryFrom((string) $row->status);
        $version = $this->integer($row->row_version ?? null);
        if ($status === null || $version === null || (string) $row->active_binding_sha256 !== ($status->isTerminal() ? '' : $package->binding->sha256)) {
            if ($status !== null && $status->isTerminal() && $row->active_binding_sha256 === null) {
                // A terminal submission deliberately releases its unique active binding.
            } else {
                throw PublicationUnavailableException::unavailable();
            }
        }

        $decisions = [];
        foreach ($connection->table(self::DECISIONS)->where('submission_id', $row->submission_id)->orderBy('revision')->get() as $decision) {
            $action = PublicationAction::tryFrom((string) $decision->action);
            $toState = PublicationStatus::tryFrom((string) $decision->to_state);
            $fromState = $decision->from_state === null ? null : PublicationStatus::tryFrom((string) $decision->from_state);
            $revision = $this->integer($decision->revision ?? null);
            if ($action === null || $toState === null || $revision === null || ($decision->from_state !== null && $fromState === null)) {
                throw PublicationUnavailableException::unavailable();
            }
            if ($revision !== count($decisions) + 1 || ! $this->decisionTransitionIsValid($action, $fromState, $toState)) {
                throw PublicationUnavailableException::unavailable();
            }
            $reason = $decision->reason_code === null ? null : PublicationReasonCode::tryFrom((string) $decision->reason_code);
            if ($decision->reason_code !== null && $reason === null) {
                throw PublicationUnavailableException::unavailable();
            }
            $decisions[] = new PublicationDecision(
                (string) $decision->decision_id,
                (string) $decision->request_id,
                $revision,
                $action,
                $fromState,
                $toState,
                new PublicationActor((string) $decision->actor_type, (string) $decision->actor_id),
                $reason,
                CarbonImmutable::parse($decision->created_at, 'UTC')->utc(),
            );
        }

        if (count($decisions) !== $version
            || $decisions === []
            || $decisions[array_key_last($decisions)]->toState !== $status
            || $decisions[0]->action !== PublicationAction::Submitted
            || $decisions[0]->fromState !== null
            || $decisions[0]->actor->type !== (string) $row->submitted_by_type
            || $decisions[0]->actor->id !== (string) $row->submitted_by_id) {
            throw PublicationUnavailableException::unavailable();
        }

        return new PublicationSubmission(
            (string) $row->submission_id,
            (string) $row->request_id,
            $package,
            $status,
            $version,
            new PublicationActor((string) $row->submitted_by_type, (string) $row->submitted_by_id),
            $row->submitted_at === null ? null : CarbonImmutable::parse($row->submitted_at, 'UTC')->utc(),
            $row->review_started_at === null ? null : CarbonImmutable::parse($row->review_started_at, 'UTC')->utc(),
            CarbonImmutable::parse($row->created_at, 'UTC')->utc(),
            CarbonImmutable::parse($row->updated_at, 'UTC')->utc(),
            $decisions,
        );
    }

    private function factsFromRow(object $row): PublicationPackageFacts
    {
        $binding = new PublicationBinding(
            (string) $row->plugin_id,
            (string) $row->package_identity,
            (string) $row->package_version,
            (string) $row->content_sha256,
            $row->publisher_id === null ? null : (string) $row->publisher_id,
            $row->key_id === null ? null : (string) $row->key_id,
        );
        if (! hash_equals($binding->sha256, (string) $row->binding_sha256)) {
            throw PublicationUnavailableException::unavailable();
        }

        return new PublicationPackageFacts(
            $binding,
            (string) $row->manifest_sha256,
            (string) $row->signature_status,
            (string) $row->publisher_trust_status,
            (string) $row->compatibility_status,
            (string) $row->dependency_status,
            $this->jsonArray($row->manifest_snapshot),
            $this->jsonArray($row->dependency_snapshot),
            $this->jsonPermissions($row->permission_snapshot),
        );
    }

    private function jsonArray(mixed $value): array
    {
        $decoded = json_decode((string) $value, true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw PublicationUnavailableException::unavailable();
        }
        return $decoded;
    }

    private function jsonPermissions(mixed $value): array
    {
        $decoded = $this->jsonArray($value);
        if (! array_is_list($decoded)) {
            throw PublicationUnavailableException::unavailable();
        }
        $previous = null;
        foreach ($decoded as $permission) {
            if (! is_array($permission)
                || array_keys($permission) !== ['id', 'description']
                || ! is_string($permission['id'] ?? null)
                || ! is_string($permission['description'] ?? null)
                || ($previous !== null && strcmp($previous, $permission['id']) >= 0)) {
                throw PublicationUnavailableException::unavailable();
            }
            $previous = $permission['id'];
        }

        return $decoded;
    }

    private function integer(mixed $value): ?int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (! is_string($value) || ! preg_match('/^(0|[1-9][0-9]*)$/D', $value) || (float) $value > PHP_INT_MAX) {
            return null;
        }
        return (int) $value;
    }

    private function samePackage(PublicationPackageFacts $left, PublicationPackageFacts $right): bool
    {
        return $left->binding->exactlyMatches($right->binding)
            && hash_equals($left->manifestSha256, $right->manifestSha256);
    }

    private function date(CarbonImmutable $date): string
    {
        return $date->utc()->format('Y-m-d H:i:s.u');
    }

    private function isUniqueViolation(Throwable $exception): bool
    {
        while ($exception !== null) {
            if (property_exists($exception, 'errorInfo') && is_array($exception->errorInfo)) {
                $state = (string) ($exception->errorInfo[0] ?? '');
                $code = (string) ($exception->errorInfo[1] ?? '');
                if ($state === '23000' || $code === '19') {
                    return true;
                }
            }
            $exception = $exception->getPrevious();
        }
        return false;
    }
}
