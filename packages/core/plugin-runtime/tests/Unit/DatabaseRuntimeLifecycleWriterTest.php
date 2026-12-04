<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Event;
use Illuminate\Database\Events\TransactionCommitted;
use MasterCore\AuditLogs\Contracts\ConnectionAwareAuditLogger;
use MasterCore\PluginRuntime\Contracts\RuntimeActorProvider;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException;
use MasterCore\PluginRuntime\Operations\DatabaseRuntimeLifecycleWriter;
use MasterCore\PluginRuntime\Operations\PersistentRuntimeLeaseManager;
use MasterCore\PluginRuntime\Operations\RuntimeActor;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleEligibilityResult;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleRequest;
use MasterCore\PluginRuntime\Operations\RuntimeOperationStateMachine;
use MasterCore\PluginRuntime\Operations\RuntimeOperationType;
use MasterCore\PluginRuntime\Repositories\DatabaseRuntimeOperationAdmission;
use Tests\TestCase;

final class DatabaseRuntimeLifecycleWriterTest extends TestCase
{
    private ConnectionAwareAuditLogger $audit;
    private DatabaseRuntimeLifecycleWriter $writer;

    protected function setUp(): void
    {
        parent::setUp();
        // Preserve the signed/local verifier setup while identifying the isolated
        // SQLite test connection as a test-only database to Runtime guards.
        $this->app->instance('env', 'testing');
        config(['database.connections.plugin_runtime' => [...config('database.connections.sqlite'), 'database' => ':memory:']]);
        app('db')->purge('plugin_runtime');
        $schema = Schema::connection('plugin_runtime');
        $schema->create('master_core_plugin_runtime', function (Blueprint $table): void { $table->unsignedTinyInteger('singleton_id')->primary(); $table->unsignedBigInteger('generation'); $table->dateTime('updated_at', 6); });
        $schema->create('master_core_plugin_deployment_lease', function (Blueprint $table): void { $table->unsignedTinyInteger('lease_id')->primary(); $table->string('owner_id')->nullable(); $table->string('operation_id')->nullable(); $table->dateTime('expires_at', 6)->nullable(); $table->unsignedBigInteger('fencing_token')->default(0); $table->dateTime('updated_at', 6); });
        $schema->create('master_core_plugin_operations', function (Blueprint $table): void {
            $table->char('operation_id', 36)->primary(); $table->string('idempotency_key'); $table->string('operation_type'); $table->string('plugin_id');
            $table->string('composer_package'); $table->string('package_version'); $table->string('package_content_sha256'); $table->string('manifest_sha256');
            $table->string('application_release_id'); $table->string('request_fingerprint'); $table->unsignedBigInteger('expected_generation');
            $table->string('from_state')->nullable(); $table->string('to_state')->nullable(); $table->unsignedBigInteger('generation')->nullable();
            $table->unsignedBigInteger('fencing_token')->nullable(); $table->string('actor_type'); $table->string('actor_id'); $table->string('result');
            $table->string('reason_code')->nullable(); $table->dateTime('created_at', 6); $table->dateTime('updated_at', 6); $table->dateTime('completed_at', 6)->nullable();
        });
        $schema->create('master_core_plugins', function (Blueprint $table): void { $table->string('plugin_id')->primary(); $table->string('composer_package'); $table->string('package_version'); $table->string('package_content_sha256'); $table->string('manifest_sha256'); });
        $schema->create('master_core_plugin_releases', function (Blueprint $table): void { $table->string('release_id')->primary(); $table->string('state'); $table->string('manifest_set_sha256'); $table->dateTime('verified_at', 6)->nullable(); });
        $schema->create('master_core_plugin_activations', function (Blueprint $table): void {
            $table->string('plugin_id')->primary(); $table->string('composer_package'); $table->string('package_version'); $table->string('package_content_sha256');
            $table->string('manifest_sha256'); $table->string('application_release_id'); $table->string('state'); $table->unsignedBigInteger('generation');
            $table->char('operation_id', 36); $table->dateTime('created_at', 6); $table->dateTime('updated_at', 6);
        });
        $schema->create('master_core_plugin_runtime_audit_events', function (Blueprint $table): void {
            $table->increments('id'); $table->string('operation_id'); $table->string('plugin_id'); $table->string('composer_package');
            $table->string('actor_type'); $table->string('actor_id'); $table->string('release_id')->nullable();
            $table->unsignedBigInteger('expected_generation')->nullable(); $table->unsignedBigInteger('observed_generation')->nullable();
            $table->unsignedBigInteger('fencing_token')->nullable(); $table->string('result');
            $table->string('event_name'); $table->string('outcome'); $table->json('metadata');
        });
        $now = now()->utc();
        DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->insert(['singleton_id' => 1, 'generation' => 3, 'updated_at' => $now]);
        DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->insert(['lease_id' => 1, 'fencing_token' => 0, 'updated_at' => $now]);
        DB::connection('plugin_runtime')->table('master_core_plugins')->insert([
            'plugin_id' => 'com.example.billing', 'composer_package' => 'example/master-core-plugin-billing', 'package_version' => '1.0.0',
            'package_content_sha256' => str_repeat('a', 64), 'manifest_sha256' => str_repeat('b', 64),
        ]);
        DB::connection('plugin_runtime')->table('master_core_plugin_releases')->insert([
            'release_id' => 'release-1', 'state' => 'verified', 'manifest_set_sha256' => str_repeat('c', 64), 'verified_at' => $now,
        ]);

        $actor = new RuntimeActor('web_user', '42');
        $actors = \Mockery::mock(RuntimeActorProvider::class);
        $actors->shouldReceive('currentActor')->andReturn($actor);
        $eligibility = \Mockery::mock(RuntimeLifecycleEligibilityVerifier::class);
        $eligibility->shouldReceive('verify')->andReturn(RuntimeLifecycleEligibilityResult::eligible());
        $admission = new DatabaseRuntimeOperationAdmission(app('db'), $actors, $eligibility);
        $this->audit = new class implements ConnectionAwareAuditLogger {
            public bool $failSuccess = false;
            public bool $failFailure = false;
            public ?\Closure $afterSuccess = null;
            public function record(array $event): void { throw new \LogicException('non-runtime path must not be used'); }
            public function recordOn(\Illuminate\Database\Connection $connection, array $event): void { throw new \LogicException('generic runtime audit path must not be used'); }
            public function recordRuntimeOn(\Illuminate\Database\Connection $connection, \PDO $mutationPdo, array $event): void
            {
                if ($connection->getName() !== 'plugin_runtime' || $connection->getPdo() !== $mutationPdo || ! $mutationPdo->inTransaction()) throw new \RuntimeException('audit was not transaction-bound');
                if ($this->failSuccess && ($event['metadata']['result'] ?? null) === 'success') throw new \RuntimeException('injected audit failure');
                if ($this->failFailure && ($event['metadata']['result'] ?? null) === 'failed') throw new \RuntimeException('injected failure-audit failure');
                $connection->table('master_core_plugin_runtime_audit_events')->insert([
                    'operation_id' => $event['metadata']['operation_id'], 'plugin_id' => $event['metadata']['plugin_id'],
                    'composer_package' => $event['metadata']['composer_package'], 'actor_type' => $event['metadata']['actor_type'],
                    'actor_id' => $event['metadata']['actor_id'], 'release_id' => $event['metadata']['release_id'] ?? null,
                    'expected_generation' => $event['metadata']['expected_generation'] ?? null,
                    'observed_generation' => $event['metadata']['observed_generation'] ?? null,
                    'fencing_token' => $event['metadata']['fence'] ?? null, 'result' => $event['metadata']['result'],
                    'event_name' => $event['event_name'], 'outcome' => $event['outcome'], 'metadata' => json_encode($event['metadata'], JSON_THROW_ON_ERROR),
                ]);
                if (($event['metadata']['result'] ?? null) === 'success' && $this->afterSuccess !== null) {
                    ($this->afterSuccess)($connection);
                }
            }
        };
        $release = new class implements VerifiedApplicationReleaseProvider { public function verifiedReleaseId(): ?string { return 'release-1'; } };
        $this->writer = new DatabaseRuntimeLifecycleWriter(app('db'), $actors, $eligibility, $admission,
            new PersistentRuntimeLeaseManager(app('db')), $this->audit, $release, new RuntimeOperationStateMachine);
    }

    public function test_activation_mutation_and_audit_commit_atomically(): void
    {
        $result = $this->writer->execute($this->request());
        self::assertTrue($result->stateChanged);
        self::assertSame(4, $result->generation);
        self::assertSame('active', DB::connection('plugin_runtime')->table('master_core_plugin_activations')->value('state'));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_activations')->count());
        self::assertSame($result->operationId, DB::connection('plugin_runtime')->table('master_core_plugin_activations')->value('operation_id'));
        self::assertSame(4, DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->count());
        self::assertSame('plugin.activation', DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->value('event_name'));
        self::assertSame('succeeded', DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->value('outcome'));
        self::assertSame('succeeded', DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('result'));
        self::assertSame('active', DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('to_state'));
        self::assertSame(4, DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('generation'));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('fencing_token'));
        $replay = $this->writer->execute($this->request());
        self::assertSame($result->operationId, $replay->operationId);
        self::assertTrue($replay->replayed);
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->count());
    }

    public function test_laravel_outer_transaction_is_rejected_before_admission_without_touching_caller_transaction(): void
    {
        $connection = DB::connection('plugin_runtime');
        $connection->beginTransaction();
        try {
            $pdo = $connection->getPdo();
            $beforeLevel = $connection->transactionLevel();
            $this->assertOuterTransactionRejected();
            self::assertSame($beforeLevel, $connection->transactionLevel());
            self::assertSame($pdo, $connection->getPdo());
            self::assertTrue($pdo->inTransaction());
            self::assertSame(0, $connection->table('master_core_plugin_operations')->count());
            self::assertSame(0, $connection->table('master_core_plugin_runtime_audit_events')->count());
            self::assertSame(0, $connection->table('master_core_plugin_deployment_lease')->value('fencing_token'));
        } finally {
            $connection->rollBack();
        }
    }

    public function test_raw_pdo_outer_transaction_is_rejected_before_admission_without_touching_caller_transaction(): void
    {
        $connection = DB::connection('plugin_runtime');
        $pdo = $connection->getPdo();
        $pdo->beginTransaction();
        try {
            self::assertSame(0, $connection->transactionLevel());
            $this->assertOuterTransactionRejected();
            self::assertSame(0, $connection->transactionLevel());
            self::assertSame($pdo, $connection->getPdo());
            self::assertTrue($pdo->inTransaction());
            self::assertSame(0, $connection->table('master_core_plugin_operations')->count());
            self::assertSame(0, $connection->table('master_core_plugin_runtime_audit_events')->count());
        } finally {
            $pdo->rollBack();
        }
    }

    private function assertOuterTransactionRejected(): void
    {
        try {
            $this->writer->execute($this->request());
            self::fail('An outer transaction must reject Runtime lifecycle admission.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('runtime_outer_transaction_active', $exception->reasonCode);
        }
    }

    public function test_audit_failure_rolls_back_activation_and_generation_and_records_bounded_failure(): void
    {
        $this->audit->failSuccess = true;
        try {
            $this->writer->execute($this->request());
            self::fail('Injected success-audit failure did not reject lifecycle operation.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('operation_failed', $exception->reasonCode);
        }
        self::assertSame(0, DB::connection('plugin_runtime')->table('master_core_plugin_activations')->count());
        self::assertSame(3, DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame('failed', DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('result'));
        self::assertSame('audit_unavailable', DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('reason_code'));
        self::assertSame('failed', DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->value('outcome'));
        self::assertSame('plugin.activation', DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->value('event_name'));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->count());
        self::assertNull(DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->value('owner_id'));
    }

    public function test_failed_failure_audit_does_not_report_a_terminal_failure(): void
    {
        $this->audit->failSuccess = true;
        $this->audit->failFailure = true;
        try {
            $this->writer->execute($this->request());
            self::fail('Missing failure audit must not be reported as a completed failure.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('operation_reconciliation_required', $exception->reasonCode);
        }
        $connection = DB::connection('plugin_runtime');
        self::assertSame('admitted', $connection->table('master_core_plugin_operations')->value('result'));
        self::assertSame(0, $connection->table('master_core_plugin_runtime_audit_events')->count());
        self::assertNotNull($connection->table('master_core_plugin_deployment_lease')->value('owner_id'));
    }

    public function test_deactivation_changes_one_row_and_advances_generation_once(): void
    {
        $now = now()->utc();
        DB::connection('plugin_runtime')->table('master_core_plugin_activations')->insert([
            'plugin_id' => 'com.example.billing', 'composer_package' => 'example/master-core-plugin-billing', 'package_version' => '1.0.0',
            'package_content_sha256' => str_repeat('a', 64), 'manifest_sha256' => str_repeat('b', 64), 'application_release_id' => 'release-1',
            'state' => 'active', 'generation' => 3, 'operation_id' => 'prior-operation', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $result = $this->writer->execute($this->request(RuntimeOperationType::Deactivate, 'deactivate-1'));
        self::assertTrue($result->stateChanged);
        self::assertSame('inactive', DB::connection('plugin_runtime')->table('master_core_plugin_activations')->value('state'));
        self::assertSame(4, DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_activations')->count());
        self::assertSame($result->operationId, DB::connection('plugin_runtime')->table('master_core_plugin_activations')->value('operation_id'));
        self::assertSame('plugin.deactivation', DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->value('event_name'));
        self::assertSame('succeeded', DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->value('outcome'));
        self::assertSame('succeeded', DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('result'));
        self::assertSame('inactive', DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('to_state'));
    }

    public function test_noop_deactivation_does_not_write_activation_or_advance_generation(): void
    {
        $now = now()->utc();
        DB::connection('plugin_runtime')->table('master_core_plugin_activations')->insert([
            'plugin_id' => 'com.example.billing', 'composer_package' => 'example/master-core-plugin-billing', 'package_version' => '1.0.0',
            'package_content_sha256' => str_repeat('a', 64), 'manifest_sha256' => str_repeat('b', 64), 'application_release_id' => 'release-1',
            'state' => 'inactive', 'generation' => 3, 'operation_id' => 'prior-operation', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $result = $this->writer->execute($this->request(RuntimeOperationType::Deactivate, 'deactivate-noop'));
        self::assertFalse($result->stateChanged);
        self::assertSame(3, DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame('prior-operation', DB::connection('plugin_runtime')->table('master_core_plugin_activations')->value('operation_id'));
        self::assertSame($now->format('Y-m-d H:i:s'), substr((string) DB::connection('plugin_runtime')->table('master_core_plugin_activations')->value('updated_at'), 0, 19));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_activations')->count());
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->where('outcome', 'succeeded')->count());

        $replay = $this->writer->execute($this->request(RuntimeOperationType::Deactivate, 'deactivate-noop'));

        self::assertTrue($replay->replayed);
        self::assertFalse($replay->stateChanged);
        self::assertSame($result->operationId, $replay->operationId);
        self::assertSame(3, DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->count());
    }

    public function test_noop_activation_does_not_mutate_the_row_or_duplicate_success_audit_on_replay(): void
    {
        $now = now()->utc();
        DB::connection('plugin_runtime')->table('master_core_plugin_activations')->insert([
            'plugin_id' => 'com.example.billing', 'composer_package' => 'example/master-core-plugin-billing', 'package_version' => '1.0.0',
            'package_content_sha256' => str_repeat('a', 64), 'manifest_sha256' => str_repeat('b', 64), 'application_release_id' => 'release-1',
            'state' => 'active', 'generation' => 3, 'operation_id' => 'prior-operation', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $result = $this->writer->execute($this->request(RuntimeOperationType::Activate, 'activate-noop'));

        self::assertFalse($result->stateChanged);
        self::assertSame(3, DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame('prior-operation', DB::connection('plugin_runtime')->table('master_core_plugin_activations')->value('operation_id'));
        self::assertSame($now->format('Y-m-d H:i:s'), substr((string) DB::connection('plugin_runtime')->table('master_core_plugin_activations')->value('updated_at'), 0, 19));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->where('event_name', 'plugin.activation')->where('outcome', 'succeeded')->count());

        $replay = $this->writer->execute($this->request(RuntimeOperationType::Activate, 'activate-noop'));

        self::assertTrue($replay->replayed);
        self::assertFalse($replay->stateChanged);
        self::assertSame($result->operationId, $replay->operationId);
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_activations')->count());
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->count());
    }

    public function test_commit_boundary_rejects_fencing_change_and_rolls_back_success_state(): void
    {
        $this->audit->afterSuccess = static function (\Illuminate\Database\Connection $connection): void {
            $connection->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->update(['fencing_token' => 99]);
        };

        try {
            $this->writer->execute($this->request(RuntimeOperationType::Activate, 'activate-fence-change'));
            self::fail('Commit-boundary fencing change must prevent success.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('operation_failed', $exception->reasonCode);
        }

        self::assertSame(0, DB::connection('plugin_runtime')->table('master_core_plugin_activations')->count());
        self::assertSame(3, DB::connection('plugin_runtime')->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame('failed', DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('result'));
        self::assertSame('fence_lost', DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('reason_code'));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->count());
        self::assertSame('failed', DB::connection('plugin_runtime')->table('master_core_plugin_runtime_audit_events')->value('outcome'));
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->value('fencing_token'));
        self::assertNull(DB::connection('plugin_runtime')->table('master_core_plugin_deployment_lease')->value('owner_id'));
    }

    public function test_recovery_is_rejected_without_operator_and_previous_owner_evidence(): void
    {
        try {
            $this->writer->execute($this->request(RuntimeOperationType::Recovery, 'recovery-1'));
            self::fail('Recovery without operator/process evidence must fail closed.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('recovery_evidence_unavailable', $exception->reasonCode);
        }
        self::assertSame(0, DB::connection('plugin_runtime')->table('master_core_plugin_operations')->count());
    }

    public function test_post_admission_guard_preserves_caller_transaction_and_admission_evidence(): void
    {
        $this->assertLateGuardPreservesEvidence(1);
    }

    public function test_post_lease_guard_preserves_caller_transaction_and_fence_evidence(): void
    {
        $this->assertLateGuardPreservesEvidence(2);
    }

    private function assertLateGuardPreservesEvidence(int $commitNumber): void
    {
        $connection = DB::connection('plugin_runtime');
        $commits = 0;
        Event::listen(TransactionCommitted::class, static function (TransactionCommitted $event) use ($connection, $commitNumber, &$commits): void {
            if ($event->connection !== $connection) return;
            $commits++;
            if ($commits === $commitNumber) $connection->getPdo()->beginTransaction();
        });

        try {
            $this->writer->execute($this->request());
            self::fail('Late caller-owned transaction must require reconciliation.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('operation_reconciliation_required', $exception->reasonCode);
            self::assertTrue($connection->getPdo()->inTransaction());
            self::assertSame(0, $connection->transactionLevel());
        } finally {
            if ($connection->getPdo()->inTransaction()) $connection->getPdo()->rollBack();
        }

        self::assertSame('admitted', $connection->table('master_core_plugin_operations')->value('result'));
        self::assertSame(3, (int) $connection->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame(0, $connection->table('master_core_plugin_activations')->count());
        self::assertSame(0, $connection->table('master_core_plugin_runtime_audit_events')->count());
        if ($commitNumber === 2) {
            self::assertNotNull($connection->table('master_core_plugin_deployment_lease')->value('owner_id'));
            self::assertSame(1, (int) $connection->table('master_core_plugin_deployment_lease')->value('fencing_token'));
        }
    }

    private function request(RuntimeOperationType $type = RuntimeOperationType::Activate, string $key = 'activate-1'): RuntimeLifecycleRequest
    {
        return new RuntimeLifecycleRequest($key, $type, 'com.example.billing',
            'example/master-core-plugin-billing', '1.0.0', str_repeat('a', 64), str_repeat('b', 64), 'release-1', 3);
    }
}
