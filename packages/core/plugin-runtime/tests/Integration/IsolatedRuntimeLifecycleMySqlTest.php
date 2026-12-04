<?php

namespace MasterCore\PluginRuntime\Tests\Integration;

require_once __DIR__.'/IsolatedLifecycleMySqlTarget.php';
require_once __DIR__.'/IsolatedRuntimeAuditFixture.php';

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use MasterCore\AuditLogs\Contracts\ConnectionAwareAuditLogger;
use MasterCore\PluginRuntime\Contracts\RuntimeActorProvider;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException;
use MasterCore\PluginRuntime\Operations\DatabaseRuntimeLifecycleWriter;
use MasterCore\PluginRuntime\Operations\PersistentRuntimeLeaseManager;
use MasterCore\PluginRuntime\Operations\RuntimeActor;
use MasterCore\PluginRuntime\Operations\RuntimeLeaseToken;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleEligibilityResult;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleRequest;
use MasterCore\PluginRuntime\Operations\RuntimeOperationStateMachine;
use MasterCore\PluginRuntime\Operations\RuntimeOperationType;
use MasterCore\PluginRuntime\Repositories\DatabaseRuntimeOperationAdmission;
use Tests\TestCase;

/** Never included in the SQLite suite. Requires an independently authorized empty schema. */
final class IsolatedRuntimeLifecycleMySqlTest extends TestCase
{
    private string $databaseName;
    private bool $created = false;
    private bool $schemaLockHeld = false;
    private ?Connection $schemaConnection = null;
    private array $previousEnvironment = [];
    private ConnectionAwareAuditLogger $audit;
    private DatabaseRuntimeLifecycleWriter $writer;

    private const TABLES = [
        'master_core_plugin_runtime_audit_events', 'master_core_plugin_handlers', 'master_core_plugin_contributions',
        'master_core_plugin_node_caches', 'master_core_plugin_artifact_sets', 'master_core_plugin_activations',
        'master_core_plugin_releases', 'master_core_plugin_deployment_lease', 'master_core_plugin_operations',
        'master_core_plugin_runtime', 'master_core_plugins',
    ];
    private const LEASE_OPERATION_A = '00000000-0000-4000-8000-0000000000a1';
    private const LEASE_OPERATION_B = '00000000-0000-4000-8000-0000000000a2';

    protected function setUp(): void
    {
        // The guard runs before Laravel can resolve its configured application database.
        IsolatedLifecycleMySqlTarget::assertAuthorized();
        $this->bindGuardedEnvironment();
        parent::setUp();
        $this->databaseName = IsolatedLifecycleMySqlTarget::configure(app('db'));
        $db = DB::connection('plugin_runtime');
        $identity = $db->selectOne('SELECT VERSION() AS version, @@port AS port, DATABASE() AS name');
        IsolatedLifecycleMySqlTarget::assertServerIdentity((string) $identity->version, (int) $identity->port, (string) $identity->name);
        $this->schemaConnection = $db;
        self::assertSame(1, (int) $db->selectOne('SELECT GET_LOCK(?, 0) AS acquired', ['plugin_runtime_test_'.$this->databaseName])->acquired);
        $this->schemaLockHeld = true;
        $tables = array_map(static fn (object $row): string => (string) array_values((array) $row)[0], $db->select('SHOW FULL TABLES'));
        IsolatedLifecycleMySqlTarget::assertFreshSchema($this->databaseName, (string) $db->selectOne('SELECT DATABASE() AS name')->name, $tables);
        $migration = require __DIR__.'/../../database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php';
        $migration->up();
        $auditMigration = require __DIR__.'/../../database/migrations/2026_12_02_010000_create_master_core_plugin_runtime_audit_events_table.php';
        $auditMigration->up();
        $now = now()->utc();
        $db->table('master_core_plugins')->insert([
            'plugin_id' => 'com.example.billing', 'composer_package' => 'example/master-core-plugin-billing',
            'package_version' => '1.0.0', 'package_content_sha256' => str_repeat('a', 64),
            'manifest_sha256' => str_repeat('b', 64), 'compatibility_status' => 'compatible',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('master_core_plugin_releases')->insert([
            'release_id' => 'release-1', 'generation' => 0, 'operation_id' => '00000000-0000-4000-8000-000000000001',
            'fencing_token' => 0, 'manifest_set_sha256' => str_repeat('c', 64), 'state' => 'verified',
            'created_at' => $now, 'verified_at' => $now,
        ]);
        $this->created = true;
        $actors = \Mockery::mock(RuntimeActorProvider::class);
        $actors->shouldReceive('currentActor')->andReturn(new RuntimeActor('web_user', '42'));
        $eligibility = \Mockery::mock(RuntimeLifecycleEligibilityVerifier::class);
        $eligibility->shouldReceive('verify')->andReturn(RuntimeLifecycleEligibilityResult::eligible());
        IsolatedRuntimeAuditFixture::bindAuthenticatedWebRequest();
        $production = IsolatedRuntimeAuditFixture::productionLogger(app('db'));
        // Failure injection wraps the real production logger; it never replaces audit persistence.
        $this->audit = new class($production) implements ConnectionAwareAuditLogger {
            public bool $failSuccess = false;
            public function __construct(private ConnectionAwareAuditLogger $production) {}
            public function record(array $event): void { $this->production->record($event); }
            public function recordOn(Connection $connection, array $event): void { $this->production->recordOn($connection, $event); }
            public function recordRuntimeOn(Connection $connection, \PDO $mutationPdo, array $event): void
            {
                if ($this->failSuccess && $event['outcome'] === 'succeeded') throw new \RuntimeException('Injected audit failure');
                $this->production->recordRuntimeOn($connection, $mutationPdo, $event);
            }
        };
        $release = new class implements VerifiedApplicationReleaseProvider {
            public function verifiedReleaseId(): ?string { return 'release-1'; }
        };
        $this->writer = new DatabaseRuntimeLifecycleWriter(app('db'), $actors, $eligibility,
            new DatabaseRuntimeOperationAdmission(app('db'), $actors, $eligibility),
            new PersistentRuntimeLeaseManager(app('db')), $this->audit, $release, new RuntimeOperationStateMachine);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->created) {
                IsolatedLifecycleMySqlTarget::assertAuthorized();
                self::assertSame($this->databaseName, config('database.connections.plugin_runtime.database'));
                $db = $this->schemaConnection;
                self::assertNotNull($db);
                self::assertSame($db, DB::connection('plugin_runtime'));
                $identity = $db->selectOne('SELECT VERSION() AS version, @@port AS port, DATABASE() AS name');
                IsolatedLifecycleMySqlTarget::assertServerIdentity((string) $identity->version, (int) $identity->port, (string) $identity->name);
                self::assertSame($this->databaseName, $db->getDatabaseName());
                self::assertSame($this->databaseName, config('database.connections.plugin_runtime.database'));
                self::assertSame('mysql', config('database.connections.plugin_runtime.driver'));
                $actual = array_map(static fn (object $row): string => (string) array_values((array) $row)[0], $db->select('SHOW FULL TABLES'));
                self::assertSame([], array_values(array_diff($actual, self::TABLES)), 'Unexpected table prevents teardown.');
                foreach (self::TABLES as $table) Schema::connection('plugin_runtime')->dropIfExists($table);
            }
        } finally {
            if ($this->schemaLockHeld) {
                if ($this->schemaConnection?->getDatabaseName() === $this->databaseName) {
                    $this->schemaConnection->selectOne('SELECT RELEASE_LOCK(?) AS released', ['plugin_runtime_test_'.$this->databaseName]);
                }
            }
            $this->restoreEnvironment();
            parent::tearDown();
        }
    }

    public function test_real_mysql_activation_deactivation_generation_audit_and_replay(): void
    {
        $db = DB::connection('plugin_runtime');
        $activate = $this->writer->execute($this->request(RuntimeOperationType::Activate, 'activate-1', 0));
        self::assertTrue($activate->stateChanged);
        self::assertSame(1, $db->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame(1, $db->table('master_core_plugin_activations')->value('generation'));
        self::assertSame('active', $db->table('master_core_plugin_activations')->value('state'));
        self::assertSame('succeeded', $db->table('master_core_plugin_runtime_audit_events')->value('outcome'));
        $audit = $db->table('master_core_plugin_runtime_audit_events')->first();
        self::assertSame(26, strlen((string) $audit->id));
        self::assertSame('plugin_runtime', $audit->category);
        self::assertSame('plugin.activation', $audit->event_name);
        self::assertSame($activate->operationId, $audit->operation_id);
        self::assertNull($audit->reason_code);
        self::assertLessThanOrEqual(300, abs((int) $db->selectOne('SELECT TIMESTAMPDIFF(SECOND, ?, UTC_TIMESTAMP(6)) AS age', [$audit->occurred_at])->age));
        self::assertTrue($this->writer->execute($this->request(RuntimeOperationType::Activate, 'activate-1', 0))->replayed);
        self::assertSame(1, $db->table('master_core_plugin_runtime_audit_events')->count());

        $deactivate = $this->writer->execute($this->request(RuntimeOperationType::Deactivate, 'deactivate-1', 1));
        self::assertTrue($deactivate->stateChanged);
        self::assertSame(2, $db->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame(2, $db->table('master_core_plugin_activations')->value('generation'));
        self::assertSame('inactive', $db->table('master_core_plugin_activations')->value('state'));
        self::assertSame(2, $db->table('master_core_plugin_runtime_audit_events')->where('outcome', 'succeeded')->count());
        self::assertSame(1, $db->table('master_core_plugin_activations')->count());
    }

    public function test_audit_failure_rolls_back_activation_and_success_audit(): void
    {
        $this->audit->failSuccess = true;
        try {
            $this->writer->execute($this->request(RuntimeOperationType::Activate, 'audit-fail', 0));
            self::fail('Audit failure must fail the lifecycle transaction.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame('operation_failed', $exception->reasonCode);
        }
        $db = DB::connection('plugin_runtime');
        self::assertSame(0, $db->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame(0, $db->table('master_core_plugin_activations')->count());
        self::assertSame(0, $db->table('master_core_plugin_runtime_audit_events')->where('outcome', 'succeeded')->count());
        self::assertSame('failed', $db->table('master_core_plugin_operations')->value('result'));
        $failure = $db->table('master_core_plugin_runtime_audit_events')->where('outcome', 'failed')->first();
        self::assertNotNull($failure);
        self::assertSame('failed', $failure->result);
        self::assertSame('audit_unavailable', $failure->reason_code);
        self::assertSame('plugin.activation', $failure->event_name);
    }

    public function test_duplicate_terminal_success_audit_is_rejected_by_the_production_unique_constraint(): void
    {
        $activate = $this->writer->execute($this->request(RuntimeOperationType::Activate, 'duplicate-success', 0));
        $db = DB::connection('plugin_runtime');
        $row = (array) $db->table('master_core_plugin_runtime_audit_events')->where('operation_id', $activate->operationId)->where('outcome', 'succeeded')->first();
        unset($row['id'], $row['terminal_success_operation_id']);
        try {
            $db->table('master_core_plugin_runtime_audit_events')->insert(array_merge($row, ['id' => str_repeat('0', 26)]));
            self::fail('A second terminal success audit for one operation was accepted.');
        } catch (QueryException $exception) {
            self::assertSame(1062, (int) ($exception->errorInfo[1] ?? 0));
        }
        self::assertSame(1, $db->table('master_core_plugin_runtime_audit_events')->where('operation_id', $activate->operationId)->where('outcome', 'succeeded')->count());
    }

    public function test_invalid_audit_rows_are_rejected_by_the_production_check_constraints(): void
    {
        $activate = $this->writer->execute($this->request(RuntimeOperationType::Activate, 'check-constraints', 0));
        $db = DB::connection('plugin_runtime');
        $base = (array) $db->table('master_core_plugin_runtime_audit_events')->where('operation_id', $activate->operationId)->first();
        unset($base['terminal_success_operation_id']);
        foreach ([
            'reason code on a success row' => ['id' => str_repeat('1', 26), 'reason_code' => 'stale_generation', 'operation_id' => '00000000-0000-4000-8000-0000000000c2'],
            'unapproved category' => ['id' => str_repeat('2', 26), 'category' => 'other', 'operation_id' => '00000000-0000-4000-8000-0000000000c1'],
        ] as $case => $overrides) {
            try {
                $db->table('master_core_plugin_runtime_audit_events')->insert(array_merge($base, $overrides));
                self::fail("Invalid audit row was accepted: {$case}.");
            } catch (QueryException $exception) {
                self::assertSame(3819, (int) ($exception->errorInfo[1] ?? 0), "Expected a CHECK violation for: {$case}.");
            }
        }
    }

    public function test_production_logger_rejects_unauthenticated_and_unapproved_runtime_audit(): void
    {
        $db = DB::connection('plugin_runtime');
        $metadata = ['plugin_id' => 'com.example.billing', 'composer_package' => 'example/master-core-plugin-billing',
            'operation_id' => '00000000-0000-4000-8000-0000000000b1', 'release_id' => 'release-1', 'actor_type' => 'web_user',
            'actor_id' => IsolatedRuntimeAuditFixture::ACTOR_ID, 'expected_generation' => 0, 'observed_generation' => 0,
            'fence' => 1, 'result' => 'success'];
        $event = ['event_name' => 'plugin.activation', 'outcome' => 'succeeded', 'metadata' => $metadata];
        $logger = IsolatedRuntimeAuditFixture::productionLogger(app('db'));
        $db->transaction(function () use ($db, $logger, $event, $metadata): void {
            try {
                IsolatedRuntimeAuditFixture::bindUnauthenticatedRequest();
                $logger->recordRuntimeOn($db, $db->getPdo(), $event);
                self::fail('Unauthenticated runtime audit actor was accepted.');
            } catch (ValidationException) {
            } finally {
                IsolatedRuntimeAuditFixture::bindAuthenticatedWebRequest();
            }
            try {
                $logger->recordRuntimeOn($db, $db->getPdo(), ['event_name' => 'plugin.activation', 'outcome' => 'succeeded',
                    'metadata' => [...$metadata, 'result' => 'bogus']]);
                self::fail('Unapproved runtime audit result was accepted.');
            } catch (ValidationException) {
            }
        });
        self::assertSame(0, $db->table('master_core_plugin_runtime_audit_events')->count());
    }

    public function test_independent_mysql_transactions_contend_on_singleton_first(): void
    {
        $main = DB::connection('plugin_runtime');
        config(['database.connections.plugin_runtime_contender' => config('database.connections.plugin_runtime')]);
        DB::purge('plugin_runtime_contender');
        $contender = DB::connection('plugin_runtime_contender');
        self::assertNotSame($main->getPdo(), $contender->getPdo());
        self::assertSame($this->databaseName, $contender->selectOne('SELECT DATABASE() AS name')->name);
        $contender->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $main->beginTransaction();
        try {
            self::assertNotNull($main->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first());
            $contender->beginTransaction();
            try {
                try {
                    $contender->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first();
                    self::fail('A separate transaction must not acquire the held singleton row lock.');
                } catch (\Illuminate\Database\QueryException $exception) {
                    self::assertSame(1205, (int) ($exception->errorInfo[1] ?? 0), 'Expected MySQL lock-wait timeout, not another SQL failure.');
                }
            } finally {
                $contender->rollBack();
            }
        } finally {
            $main->rollBack();
            DB::purge('plugin_runtime_contender');
        }
    }

    public function test_simultaneous_activate_requests_serialize_to_one_transition(): void
    {
        $results = $this->runConcurrent([
            ['type' => 'activate', 'key' => 'parallel-activate-a', 'generation' => 0],
            ['type' => 'activate', 'key' => 'parallel-activate-b', 'generation' => 0],
        ]);
        self::assertSame(1, $this->countStatus($results, 'succeeded'));
        self::assertSame(1, $this->countStatus($results, 'rejected'));
        $this->assertCommittedLifecycle('active', 1, null, 1);
    }

    public function test_simultaneous_deactivate_requests_serialize_to_one_transition(): void
    {
        $this->writer->execute($this->request(RuntimeOperationType::Activate, 'seed-activate', 0));
        $results = $this->runConcurrent([
            ['type' => 'deactivate', 'key' => 'parallel-deactivate-a', 'generation' => 1],
            ['type' => 'deactivate', 'key' => 'parallel-deactivate-b', 'generation' => 1],
        ]);
        self::assertSame(1, $this->countStatus($results, 'succeeded'));
        self::assertSame(1, $this->countStatus($results, 'rejected'));
        $this->assertCommittedLifecycle('inactive', 2, null, 2);
    }

    public function test_simultaneous_conflicting_requests_reject_one_fingerprint(): void
    {
        $results = $this->runConcurrent([
            ['type' => 'activate', 'key' => 'parallel-conflict', 'generation' => 0],
            ['type' => 'deactivate', 'key' => 'parallel-conflict', 'generation' => 0],
        ]);
        self::assertSame(1, $this->countStatus($results, 'succeeded'));
        self::assertSame(1, $this->countStatus($results, 'rejected'));
        self::assertSame('operation_admission_unavailable', $results[0]['status'] === 'rejected' ? $results[0]['reason'] : $results[1]['reason']);
        $winner = $results[0]['status'] === 'succeeded' ? 0 : 1;
        $active = $winner === 0;
        $this->assertCommittedLifecycle($active ? 'active' : null, $active ? 1 : 0, 1, 1);
        self::assertSame($active, $results[$winner]['changed']);
    }

    public function test_simultaneous_identical_idempotency_has_one_mutation_and_audit(): void
    {
        $results = $this->runConcurrent([
            ['type' => 'activate', 'key' => 'parallel-same-key', 'generation' => 0],
            ['type' => 'activate', 'key' => 'parallel-same-key', 'generation' => 0],
        ]);
        self::assertSame(1, DB::connection('plugin_runtime')->table('master_core_plugin_operations')->count());
        self::assertGreaterThanOrEqual(1, $this->countStatus($results, 'succeeded'));
        self::assertSame(2, $this->countStatus($results, 'succeeded') + $this->countStatus($results, 'rejected'));
        $this->assertCommittedLifecycle('active', 1, 1, 1);
        foreach ($results as $result) {
            if ($result['status'] === 'succeeded') {
                self::assertSame(DB::connection('plugin_runtime')->table('master_core_plugin_operations')->value('operation_id'), $result['operation_id']);
            }
        }
    }

    public function test_partial_setup_is_never_silently_eligible_for_retry(): void
    {
        foreach ([
            ['', '', []], // before preparation: identity is absent
            [$this->databaseName, $this->databaseName, ['master_core_plugin_runtime']], // partial DDL
            [$this->databaseName, $this->databaseName, ['unrecognized_table']],
            [$this->databaseName, 'another_database', []],
        ] as [$expected, $actual, $tables]) {
            try {
                IsolatedLifecycleMySqlTarget::assertFreshSchema($expected, $actual, $tables);
                self::fail('Unsafe or partial schema must require manual review.');
            } catch (\LogicException $exception) {
                self::assertStringContainsString('independent review', $exception->getMessage());
            }
        }
        IsolatedLifecycleMySqlTarget::assertFreshSchema($this->databaseName, $this->databaseName, []);
        self::assertSame($this->databaseName, config('database.connections.plugin_runtime.database'));
    }

    public function test_mysql_lease_acquisition_fences_and_refuses_occupied_takeover(): void
    {
        $this->insertAdmittedOperation(self::LEASE_OPERATION_A, 'lease-owner-a');
        $this->insertAdmittedOperation(self::LEASE_OPERATION_B, 'lease-owner-b');
        $db = DB::connection('plugin_runtime');
        $token = $this->leases()->acquire(self::LEASE_OPERATION_A);
        self::assertSame(1, $token->fencingToken);
        self::assertSame($token->ownerId, $db->table('master_core_plugin_deployment_lease')->value('owner_id'));
        self::assertSame(1, (int) $db->table('master_core_plugin_operations')->where('operation_id', self::LEASE_OPERATION_A)->value('fencing_token'));
        $this->assertLeaseRejected('lease_reconciliation_required', fn () => $this->leases()->acquire(self::LEASE_OPERATION_A));
        $this->assertLeaseRejected('lease_reconciliation_required', fn () => $this->leases()->acquire(self::LEASE_OPERATION_B));
        self::assertSame($token->ownerId, $db->table('master_core_plugin_deployment_lease')->value('owner_id'));
    }

    public function test_mysql_expired_lease_does_not_authorize_renewal_or_takeover(): void
    {
        $this->insertAdmittedOperation(self::LEASE_OPERATION_A, 'lease-expired');
        $db = DB::connection('plugin_runtime');
        $token = $this->leases()->acquire(self::LEASE_OPERATION_A);
        $db->table('master_core_plugin_operations')->where('operation_id', self::LEASE_OPERATION_A)->update(['result' => 'running']);
        $db->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->update([
            'expires_at' => $db->raw('DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 1 SECOND)'),
            'updated_at' => $db->raw('DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 31 SECOND)'),
        ]);
        $this->assertLeaseRejected('lease_fence_lost', fn () => $this->leases()->renew($token));
        $this->assertLeaseRejected('lease_reconciliation_required', fn () => $this->leases()->acquire(self::LEASE_OPERATION_A));
        self::assertSame($token->ownerId, $db->table('master_core_plugin_deployment_lease')->value('owner_id'));
    }

    public function test_mysql_renewal_respects_the_approved_interval_and_keeps_the_same_fence(): void
    {
        $this->insertAdmittedOperation(self::LEASE_OPERATION_A, 'lease-renewal');
        $db = DB::connection('plugin_runtime');
        $token = $this->leases()->acquire(self::LEASE_OPERATION_A);
        $db->table('master_core_plugin_operations')->where('operation_id', self::LEASE_OPERATION_A)->update(['result' => 'running']);
        $db->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->update([
            'updated_at' => $db->raw('DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 29 SECOND)'),
            'expires_at' => $db->raw('DATE_ADD(UTC_TIMESTAMP(6), INTERVAL 60 SECOND)'),
        ]);
        $this->assertLeaseRejected('lease_renewal_too_early', fn () => $this->leases()->renew($token));
        $db->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->update([
            'updated_at' => $db->raw('DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 31 SECOND)'),
        ]);
        self::assertSame($token->fencingToken, $this->leases()->renew($token)->fencingToken);
        $remaining = (int) $db->selectOne('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(6), expires_at) AS remaining FROM master_core_plugin_deployment_lease WHERE lease_id = 1')->remaining;
        self::assertGreaterThan(40, $remaining);
    }

    public function test_mysql_stale_fence_is_rejected_at_the_commit_boundary(): void
    {
        $this->insertAdmittedOperation(self::LEASE_OPERATION_A, 'lease-stale-fence');
        $db = DB::connection('plugin_runtime');
        $leases = $this->leases();
        $token = $leases->acquire(self::LEASE_OPERATION_A);
        $stale = new RuntimeLeaseToken($token->ownerId, $token->operationId, $token->fencingToken - 1);
        $db->transaction(function () use ($db, $leases, $token, $stale): void {
            $db->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first();
            $db->table('master_core_plugin_deployment_lease')->where('lease_id', 1)->lockForUpdate()->first();
            $db->table('master_core_plugin_operations')->where('operation_id', $token->operationId)->lockForUpdate()->first();
            $this->assertLeaseRejected('lease_fence_lost', fn () => $leases->assertHeldOn($db, $stale));
            $leases->assertHeldOn($db, $token);
        });
    }

    private function leases(): PersistentRuntimeLeaseManager
    {
        return new PersistentRuntimeLeaseManager(app('db'));
    }

    private function assertLeaseRejected(string $reason, \Closure $operation): void
    {
        try {
            $operation();
            self::fail('Lease operation was accepted.');
        } catch (RuntimeOperationAdmissionException $exception) {
            self::assertSame($reason, $exception->reasonCode);
        }
    }

    private function insertAdmittedOperation(string $operationId, string $key): void
    {
        $now = now()->utc();
        DB::connection('plugin_runtime')->table('master_core_plugin_operations')->insert([
            'operation_id' => $operationId, 'idempotency_key' => $key, 'operation_type' => 'activate',
            'plugin_id' => 'com.example.billing', 'composer_package' => 'example/master-core-plugin-billing',
            'package_version' => '1.0.0', 'package_content_sha256' => str_repeat('a', 64),
            'manifest_sha256' => str_repeat('b', 64), 'application_release_id' => 'release-1',
            'request_fingerprint' => str_repeat('c', 64), 'expected_generation' => 0,
            'from_state' => null, 'to_state' => null, 'generation' => null, 'fencing_token' => null,
            'actor_type' => 'web_user', 'actor_id' => '42', 'result' => 'admitted', 'reason_code' => null,
            'created_at' => $now, 'updated_at' => $now, 'completed_at' => null,
        ]);
    }

    private function assertCommittedLifecycle(?string $state, int $generation, ?int $operations, int $successAudits): void
    {
        $db = DB::connection('plugin_runtime');
        self::assertSame($generation, (int) $db->table('master_core_plugin_runtime')->value('generation'));
        self::assertSame($state, $db->table('master_core_plugin_activations')->value('state'));
        self::assertSame($state === null ? 0 : 1, $db->table('master_core_plugin_activations')->count());
        if ($state !== null) self::assertSame($generation, (int) $db->table('master_core_plugin_activations')->value('generation'));
        if ($operations !== null) self::assertSame($operations, $db->table('master_core_plugin_operations')->count());
        self::assertSame($successAudits, $db->table('master_core_plugin_operations')->where('result', 'succeeded')->count());
        self::assertSame($successAudits, $db->table('master_core_plugin_runtime_audit_events')->where('outcome', 'succeeded')->count());
        self::assertSame($successAudits, $db->table('master_core_plugin_runtime_audit_events')->where('outcome', 'succeeded')->where('category', 'plugin_runtime')->count());
        self::assertSame(0, $db->table('master_core_plugin_operations')->where('result', 'running')->count());
        $successfulIds = $db->table('master_core_plugin_operations')->where('result', 'succeeded')->pluck('operation_id')->all();
        $auditedIds = [];
        foreach ($db->table('master_core_plugin_runtime_audit_events')->where('outcome', 'succeeded')->get() as $audit) {
            $metadata = json_decode((string) $audit->metadata, true, 512, JSON_THROW_ON_ERROR);
            self::assertContains($metadata['operation_id'] ?? null, $successfulIds);
            $auditedIds[] = $metadata['operation_id'];
            self::assertLessThanOrEqual($generation, (int) ($metadata['observed_generation'] ?? -1));
        }
        sort($successfulIds);
        sort($auditedIds);
        self::assertSame($successfulIds, $auditedIds);
    }

    private function countStatus(array $results, string $status): int
    {
        return count(array_filter($results, static fn (array $result): bool => $result['status'] === $status));
    }

    private function runConcurrent(array $requests): array
    {
        $workers = [];
        $ids = [];
        $completed = false;
        $holder = null;
        try {
            $holder = DB::connection('plugin_runtime');
            $holder->beginTransaction();
            self::assertNotNull($holder->table('master_core_plugin_runtime')->where('singleton_id', 1)->lockForUpdate()->first());
            $holderId = (int) $holder->selectOne('SELECT CONNECTION_ID() AS id')->id;
            foreach ($requests as $request) {
                $pipes = [];
                $process = proc_open([PHP_BINARY, __DIR__.'/IsolatedRuntimeLifecycleWorker.php', json_encode($request, JSON_THROW_ON_ERROR)],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                if (! is_resource($process)) throw new \RuntimeException('Unable to start isolated lifecycle worker.');
                $workers[] = [$process, $pipes];
                $ready = json_decode($this->readWorkerLine($pipes[1], 10), true, 512, JSON_THROW_ON_ERROR);
                self::assertSame(['ready', 'connection_id'], array_keys($ready));
                self::assertTrue($ready['ready']);
                self::assertIsInt($ready['connection_id']);
                self::assertGreaterThan(0, $ready['connection_id']);
                $ids[] = $ready['connection_id'];
            }
            self::assertCount(2, array_unique($ids));
            self::assertNotContains($holderId, $ids);
            foreach ($workers as [, $pipes]) {
                if (fwrite($pipes[0], "GO\n") !== 3 || ! fflush($pipes[0])) throw new \RuntimeException('Worker barrier release failed.');
            }
            foreach ($workers as [$process, $pipes]) {
                $attempt = json_decode($this->readWorkerLine($pipes[1], 10), true, 512, JSON_THROW_ON_ERROR);
                self::assertSame(['attempting', 'connection_id'], array_keys($attempt));
                self::assertTrue($attempt['attempting']);
                self::assertContains($attempt['connection_id'], $ids);
            }
            $this->assertWorkersWaitingOnSingleton($holder, $holderId, $ids, $workers);
            $holder->commit(); // The blocked workers may proceed only after direct lock-wait evidence.
            $results = [];
            foreach ($workers as [$process, $pipes]) {
                $result = json_decode($this->readWorkerLine($pipes[1], 35), true, 512, JSON_THROW_ON_ERROR);
                self::assertContains($result['status'] ?? null, ['succeeded', 'rejected']);
                if ($result['status'] === 'rejected') {
                    self::assertContains($result['reason'] ?? null, [
                        'operation_admission_unavailable', 'lease_reconciliation_required',
                        'operation_reconciliation_required', 'operation_failed',
                    ]);
                    if ($result['reason'] === 'operation_failed') {
                        self::assertGreaterThan(0, DB::connection('plugin_runtime')->table('master_core_plugin_operations')
                            ->where('result', 'failed')->where('reason_code', 'stale_generation')->count());
                    }
                } else {
                    self::assertIsString($result['operation_id'] ?? null);
                    self::assertIsInt($result['generation'] ?? null);
                    self::assertIsBool($result['changed'] ?? null);
                    self::assertIsBool($result['replayed'] ?? null);
                }
                $results[] = $result;
            }
            foreach ($workers as [$process, $pipes]) {
                fclose($pipes[0]);
                if ($this->awaitWorkerExit($process, 5) !== 0) throw new \RuntimeException('Lifecycle worker exited unsuccessfully.');
            }
            $completed = true;
            return $results;
        } catch (\Throwable $exception) {
            $this->created = false; // Preserve ambiguous schema for independent manual review.
            throw $exception;
        } finally {
            try {
                // On failure, stop blocked workers before releasing the singleton lock.
                foreach ($workers as [$process]) {
                    if (! $completed && proc_get_status($process)['running']) proc_terminate($process);
                }
            } finally {
                try {
                    foreach ($workers as [$process, $pipes]) {
                        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
                        proc_close($process);
                    }
                } finally {
                    if ($holder !== null && $holder->transactionLevel() > 0) $holder->rollBack();
                }
            }
        }
    }

    private function assertWorkersWaitingOnSingleton(Connection $holder, int $holderId, array $workerIds, array $workers): void
    {
        $waiting = [];
        $deadline = microtime(true) + 8;
        do {
            foreach ($workerIds as $index => $workerId) {
                if (isset($waiting[$workerId])) continue;
                if (IsolatedLifecycleMySqlTarget::mode() === 'mariadb_10_11_16_xampp') {
                    $row = $holder->selectOne(
                        'SELECT COUNT(*) AS total FROM information_schema.INNODB_LOCK_WAITS AS waits '
                        .'JOIN information_schema.INNODB_TRX AS requester ON requester.TRX_ID = waits.REQUESTING_TRX_ID '
                        .'JOIN information_schema.INNODB_TRX AS blocker ON blocker.TRX_ID = waits.BLOCKING_TRX_ID '
                        .'JOIN information_schema.INNODB_LOCKS AS requested_lock ON requested_lock.LOCK_ID = waits.REQUESTED_LOCK_ID '
                        .'WHERE requester.TRX_MYSQL_THREAD_ID = ? AND blocker.TRX_MYSQL_THREAD_ID = ? '
                        ."AND requested_lock.LOCK_TABLE = ? AND requested_lock.LOCK_TYPE = 'RECORD'",
                        [$workerId, $holderId, '`'.$this->databaseName.'`.`master_core_plugin_runtime`'],
                    );
                } else {
                    $row = $holder->selectOne(
                        'SELECT COUNT(*) AS total FROM performance_schema.data_lock_waits AS waits '
                        .'JOIN performance_schema.threads AS requester ON requester.THREAD_ID = waits.REQUESTING_THREAD_ID '
                        .'JOIN performance_schema.threads AS blocker ON blocker.THREAD_ID = waits.BLOCKING_THREAD_ID '
                        .'JOIN performance_schema.data_locks AS requested_lock ON requested_lock.ENGINE_LOCK_ID = waits.REQUESTING_ENGINE_LOCK_ID '
                        .'WHERE requester.PROCESSLIST_ID = ? AND blocker.PROCESSLIST_ID = ? '
                        .'AND requested_lock.OBJECT_SCHEMA = ? AND requested_lock.OBJECT_NAME = ? '
                        ."AND requested_lock.LOCK_TYPE = 'RECORD'",
                        [$workerId, $holderId, $this->databaseName, 'master_core_plugin_runtime'],
                    );
                }
                if ((int) ($row->total ?? 0) > 0) $waiting[$workerId] = true;
                elseif (! proc_get_status($workers[$index][0])['running']) {
                    throw new \RuntimeException('Worker exited before the singleton lock wait was observed.');
                }
            }
            if (count($waiting) === count($workerIds)) return;
            usleep(10000); // Polling is bounded; the exact MySQL lock-wait row is the evidence.
        } while (microtime(true) < $deadline);
        throw new \RuntimeException('Exact singleton lock contention was not observed for every worker.');
    }

    private function readWorkerLine($output, int $timeoutSeconds): string
    {
        if (! stream_set_blocking($output, false)) throw new \RuntimeException('Worker output cannot be bounded.');
        $deadline = microtime(true) + $timeoutSeconds;
        $line = '';
        while (microtime(true) < $deadline) {
            $chunk = fread($output, 4096);
            if ($chunk !== false && $chunk !== '') {
                $line .= $chunk;
                if (strlen($line) > 4096) throw new \RuntimeException('Worker output exceeded the protocol limit.');
                if (str_contains($line, "\n")) {
                    if (substr_count($line, "\n") !== 1 || ! str_ends_with($line, "\n")) throw new \RuntimeException('Worker output was not one structured line.');
                    return trim($line);
                }
            }
            if (feof($output)) break;
            usleep(10000); // Poll only for process I/O; READY/GO is the synchronization barrier.
        }
        throw new \RuntimeException('Lifecycle worker failed or timed out before a complete response.');
    }

    private function awaitWorkerExit($process, int $timeoutSeconds): int
    {
        $deadline = microtime(true) + $timeoutSeconds;
        do {
            $status = proc_get_status($process);
            if (! $status['running']) return (int) $status['exitcode'];
            usleep(10000);
        } while (microtime(true) < $deadline);
        throw new \RuntimeException('Lifecycle worker did not exit within the deadline.');
    }

    private function request(RuntimeOperationType $type, string $key, int $generation): RuntimeLifecycleRequest
    {
        return new RuntimeLifecycleRequest($key, $type, 'com.example.billing', 'example/master-core-plugin-billing',
            '1.0.0', str_repeat('a', 64), str_repeat('b', 64), 'release-1', $generation);
    }

    private function bindGuardedEnvironment(): void
    {
        $map = [
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '', 'DB_SOCKET' => '',
            // Bootstrap must fail closed if it tries the named MySQL connection before configure().
            'DB_HOST' => '192.0.2.1', 'DB_PORT' => '1',
            'DB_USERNAME' => 'runtime_test_bootstrap_denied', 'DB_PASSWORD' => 'runtime_test_bootstrap_denied',
        ];
        foreach ($map as $key => $value) {
            $this->previousEnvironment[$key] = [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null];
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    private function restoreEnvironment(): void
    {
        foreach ($this->previousEnvironment as $key => [$process, $environment, $server]) {
            $process === false ? putenv($key) : putenv($key.'='.$process);
            if ($environment === null) unset($_ENV[$key]); else $_ENV[$key] = $environment;
            if ($server === null) unset($_SERVER[$key]); else $_SERVER[$key] = $server;
        }
    }
}
