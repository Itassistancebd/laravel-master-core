<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use MasterCore\AuditLogs\Contracts\AuditLogger;
use MasterCore\AuditLogs\Contracts\ConnectionAwareAuditLogger;
use MasterCore\AuditLogs\Providers\AuditLogsServiceProvider;
use MasterCore\AuditLogs\Services\DatabaseAuditLogger;
use MasterCore\AuditLogs\Support\AuditEventCatalog;
use MasterCore\PluginRuntime\Contracts\PublicationAuditRecorder;
use MasterCore\PluginRuntime\Exceptions\PublicationConflictException;
use MasterCore\PluginRuntime\Exceptions\PublicationUnavailableException;
use MasterCore\PluginRuntime\Publication\ConnectionBoundPublicationAuditRecorder;
use MasterCore\PluginRuntime\Publication\PublicationAction;
use MasterCore\PluginRuntime\Publication\PublicationActor;
use MasterCore\PluginRuntime\Publication\PublicationReasonCode;
use MasterCore\PluginRuntime\Publication\PublicationStatus;
use MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider;
use MasterCore\PluginRuntime\Repositories\DatabasePublicationRepository;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Publication\PublicationPackageFactsFactory;
use MasterCore\PluginRuntime\Tests\Fixtures\PluginPublicationTestSchema;
use MasterCore\PluginRuntime\Tests\Fixtures\PublicationPackageFixture;
use Tests\TestCase;

final class DatabasePublicationRepositoryTest extends TestCase
{
    private Connection $runtime;
    private DatabasePublicationRepository $repository;
    private PublicationPackageFixture $fixture;
    private GenericUser $submitter;
    private PublicationActor $submitActor;
    private $facts;

    protected function setUp(): void
    {
        parent::setUp();
        // The package verifier uses APP_ENV=local before Laravel tests boot. Mark
        // the already-bootstrapped test app as testing for its isolated SQLite gate.
        $this->app->instance('env', 'testing');
        $this->app['config']->set('database.connections.plugin_runtime', [
            ...config('database.connections.sqlite'),
            'database' => ':memory:',
            'url' => null,
        ]);
        $this->app['db']->purge('plugin_runtime');
        $this->runtime = DB::connection('plugin_runtime');
        self::assertSame('sqlite', $this->runtime->getDriverName());
        self::assertSame(':memory:', config('database.connections.plugin_runtime.database'));
        PluginPublicationTestSchema::create($this->runtime);

        $catalog = new AuditEventCatalog;
        $logger = new DatabaseAuditLogger($catalog);
        $audit = new ConnectionBoundPublicationAuditRecorder($this->app['db'], $logger);
        $this->repository = new DatabasePublicationRepository($this->app['db'], $audit);
        $this->fixture = new PublicationPackageFixture;
        $descriptor = $this->fixture->descriptor();
        $factsFactory = new PublicationPackageFactsFactory(
            new CanonicalPackageContentHasher,
            new PluginManifestValidator,
            $this->fixture->signatureVerifier(),
        );
        $this->facts = $factsFactory->capture($descriptor);
        $this->submitter = new GenericUser(['id' => 101]);
        $this->submitActor = PublicationActor::fromPrincipal($this->submitter);
    }

    protected function tearDown(): void
    {
        if (isset($this->fixture)) {
            $this->fixture->clean();
        }
        parent::tearDown();
    }

    public function test_submission_is_idempotent_and_uses_one_connection_for_atomic_audit(): void
    {
        $request = (string) Str::uuid();
        $first = $this->repository->createSubmission($this->facts, $request, $this->submitActor);
        $replay = $this->repository->createSubmission($this->facts, $request, $this->submitActor);

        self::assertSame($first->id, $replay->id);
        self::assertSame(PublicationStatus::Submitted, $first->status);
        self::assertSame(1, $first->rowVersion);
        self::assertSame(1, $this->runtime->table('master_core_plugin_publication_submissions')->count());
        self::assertSame(1, $this->runtime->table('master_core_plugin_publication_decisions')->count());
        self::assertSame(1, $this->runtime->table('master_core_audit_events')->where('event_name', 'plugin.publication.submitted')->count());
        self::assertSame([
            ['id' => 'com.example.demo.view', 'description' => 'View demo records'],
        ], $first->package->permissionSnapshot);
        self::assertSame($this->runtime->getPdo(), DB::connection('plugin_runtime')->getPdo());
        self::assertFalse(Schema::hasTable('master_core_plugin_publication_submissions'));
    }

    public function test_publication_listing_is_paged_and_filters_by_status_and_plugin(): void
    {
        $submission = $this->repository->createSubmission($this->facts, (string) Str::uuid(), $this->submitActor);

        $page = $this->repository->list(null, 'com.example.demo', 1, 1);
        self::assertSame(1, $page['total']);
        self::assertSame([$submission->id], array_map(static fn ($item): string => $item->id, $page['submissions']));
        self::assertSame(1, count($page['submissions']));
        self::assertSame([], $this->repository->list(PublicationStatus::Approved, 'com.example.demo', 1, 20)['submissions']);
        self::assertSame(0, $this->repository->list(null, 'com.other.missing', 1, 20)['total']);
    }

    public function test_active_binding_is_unique_but_terminal_rejection_releases_it(): void
    {
        $first = $this->repository->createSubmission($this->facts, (string) Str::uuid(), $this->submitActor);
        try {
            $this->repository->createSubmission($this->facts, (string) Str::uuid(), $this->submitActor);
            self::fail('An exact active binding must not be submitted twice.');
        } catch (PublicationConflictException) {
            self::assertSame(1, $this->runtime->table('master_core_plugin_publication_submissions')->count());
        }

        $reviewer = PublicationActor::fromPrincipal(new GenericUser(['id' => 202]));
        $underReview = $this->repository->transition($first->id, (string) Str::uuid(), 1, PublicationAction::ReviewStarted, $reviewer, null);
        $rejected = $this->repository->transition($first->id, (string) Str::uuid(), 2, PublicationAction::Rejected, $reviewer, PublicationReasonCode::PolicyViolation);
        self::assertSame(PublicationStatus::Rejected, $rejected->status);
        self::assertSame(3, count($rejected->decisions));

        $new = $this->repository->createSubmission($this->facts, (string) Str::uuid(), $this->submitActor);
        self::assertNotSame($first->id, $new->id);
        self::assertSame(PublicationStatus::Submitted, $new->status);
        self::assertSame(2, $this->runtime->table('master_core_plugin_publication_submissions')->count());
    }

    public function test_conflicting_replay_stale_version_and_self_approval_are_rejected(): void
    {
        $firstRequest = (string) Str::uuid();
        $submission = $this->repository->createSubmission($this->facts, $firstRequest, $this->submitActor);
        try {
            $this->repository->createSubmission($this->facts, $firstRequest, new PublicationActor(GenericUser::class, 'other'));
            self::fail('A request identifier cannot be replayed by another actor.');
        } catch (PublicationConflictException) {
            self::assertSame(1, $this->runtime->table('master_core_plugin_publication_decisions')->count());
        }

        $reviewer = PublicationActor::fromPrincipal(new GenericUser(['id' => 202]));
        $this->repository->transition($submission->id, (string) Str::uuid(), 1, PublicationAction::ReviewStarted, $reviewer, null);
        try {
            $this->repository->transition($submission->id, (string) Str::uuid(), 1, PublicationAction::Approved, $reviewer, null, $this->facts);
            self::fail('A stale row version must conflict.');
        } catch (PublicationConflictException) {
            self::assertSame(2, (int) $this->runtime->table('master_core_plugin_publication_submissions')->where('submission_id', $submission->id)->value('row_version'));
        }

        try {
            $selfApprover = new PublicationActor($this->submitActor->type, $this->submitActor->id);
            $this->repository->transition($submission->id, (string) Str::uuid(), 2, PublicationAction::Approved, $selfApprover, null, $this->facts);
            self::fail('Submitters cannot approve their own publication, regardless of role.');
        } catch (PublicationConflictException) {
            self::assertSame('under_review', $this->runtime->table('master_core_plugin_publication_submissions')->where('submission_id', $submission->id)->value('status'));
        }
    }

    public function test_approval_and_revocation_append_versions_and_replay_idempotently(): void
    {
        $submission = $this->repository->createSubmission($this->facts, (string) Str::uuid(), $this->submitActor);
        $reviewer = PublicationActor::fromPrincipal(new GenericUser(['id' => 303]));
        $reviewing = $this->repository->transition($submission->id, (string) Str::uuid(), 1, PublicationAction::ReviewStarted, $reviewer, null);
        $approved = $this->repository->transition($submission->id, (string) Str::uuid(), $reviewing->rowVersion, PublicationAction::Approved, $reviewer, null, $this->facts);
        self::assertSame(PublicationStatus::Approved, $approved->status);
        self::assertSame($approved->id, $this->repository->findApproved($this->facts)?->id);

        $revokeRequest = (string) Str::uuid();
        $revoked = $this->repository->transition($submission->id, $revokeRequest, $approved->rowVersion, PublicationAction::Revoked, $reviewer, PublicationReasonCode::SecurityConcern);
        $replay = $this->repository->transition($submission->id, $revokeRequest, $approved->rowVersion, PublicationAction::Revoked, $reviewer, PublicationReasonCode::SecurityConcern);
        self::assertSame(PublicationStatus::Revoked, $revoked->status);
        self::assertSame($revoked->rowVersion, $replay->rowVersion);
        self::assertSame(4, $revoked->rowVersion);
        self::assertSame(4, $this->runtime->table('master_core_plugin_publication_decisions')->count());
        self::assertNull($this->repository->findApproved($this->facts));
    }

    public function test_rejection_requires_a_reason_and_invalid_transitions_are_rejected(): void
    {
        $submission = $this->repository->createSubmission($this->facts, (string) Str::uuid(), $this->submitActor);
        $reviewer = PublicationActor::fromPrincipal(new GenericUser(['id' => 404]));
        $reviewing = $this->repository->transition($submission->id, (string) Str::uuid(), 1, PublicationAction::ReviewStarted, $reviewer, null);

        try {
            $this->repository->transition($submission->id, (string) Str::uuid(), $reviewing->rowVersion, PublicationAction::Rejected, $reviewer, null);
            self::fail('Rejection requires an approved reason code.');
        } catch (PublicationConflictException) {
            self::assertSame('under_review', $this->runtime->table('master_core_plugin_publication_submissions')->where('submission_id', $submission->id)->value('status'));
        }

        try {
            $this->repository->transition($submission->id, (string) Str::uuid(), $reviewing->rowVersion, PublicationAction::Revoked, $reviewer, PublicationReasonCode::Other);
            self::fail('Revocation is only valid after approval.');
        } catch (PublicationConflictException) {
            self::assertSame(2, $this->runtime->table('master_core_plugin_publication_decisions')->count());
        }
    }

    public function test_audit_insert_failure_rolls_back_submission_and_decision(): void
    {
        Schema::connection('plugin_runtime')->drop('master_core_audit_events');
        Schema::connection('plugin_runtime')->create('master_core_audit_events', function ($table): void {
            $table->string('id')->primary();
            $table->string('event_name');
        });

        try {
            $this->repository->createSubmission($this->facts, (string) Str::uuid(), $this->submitActor);
            self::fail('The invalid audit fixture must fail the audit insert.');
        } catch (PublicationUnavailableException) {
            self::assertSame(0, $this->runtime->table('master_core_plugin_publication_submissions')->count());
            self::assertSame(0, $this->runtime->table('master_core_plugin_publication_decisions')->count());
            self::assertFalse(Schema::hasTable('master_core_plugin_publication_submissions'));
        }
    }

    public function test_audit_recorder_rejects_a_different_or_inactive_connection(): void
    {
        $recorder = new ConnectionBoundPublicationAuditRecorder($this->app['db'], new DatabaseAuditLogger(new AuditEventCatalog));
        $other = $this->app['db']->connection();
        try {
            $recorder->record($other, ['event_name' => 'plugin.publication.submitted']);
            self::fail('A default connection must never be used for publication audit writes.');
        } catch (PublicationUnavailableException) {
            self::assertSame(0, $this->runtime->table('master_core_audit_events')->count());
        }
    }

    public function test_legacy_audit_logger_still_writes_through_the_default_connection(): void
    {
        $default = DB::connection();
        self::assertSame('sqlite', $default->getDriverName());
        self::assertSame(':memory:', $default->getDatabaseName());
        self::assertNotSame($this->runtime, $default);
        PluginPublicationTestSchema::create($default);

        (new DatabaseAuditLogger(new AuditEventCatalog))->record(['event_name' => 'auth.login.succeeded']);

        self::assertSame(1, $default->table('master_core_audit_events')->count());
        self::assertSame(0, $this->runtime->table('master_core_audit_events')->count());
    }

    public function test_audit_contracts_and_runtime_recorder_resolve_without_opening_database_connections(): void
    {
        $database = $this->app->make('db');
        $connectionsBefore = $database->getConnections();

        (new AuditLogsServiceProvider($this->app))->register();
        (new PluginRuntimeServiceProvider($this->app))->register();

        self::assertInstanceOf(DatabaseAuditLogger::class, $this->app->make(AuditLogger::class));
        self::assertInstanceOf(DatabaseAuditLogger::class, $this->app->make(ConnectionAwareAuditLogger::class));
        self::assertInstanceOf(ConnectionBoundPublicationAuditRecorder::class, $this->app->make(PublicationAuditRecorder::class));
        self::assertSame($connectionsBefore, $database->getConnections());
    }

    public function test_runtime_publication_audit_resolution_fails_closed_without_connection_aware_binding(): void
    {
        (new PluginRuntimeServiceProvider($this->app))->register();
        $this->app->offsetUnset(ConnectionAwareAuditLogger::class);

        $this->expectException(BindingResolutionException::class);
        $this->app->make(PublicationAuditRecorder::class);
    }

    public function test_connection_aware_logger_uses_allowlist_redaction_and_transaction_scope(): void
    {
        $logger = new DatabaseAuditLogger(new AuditEventCatalog);
        $default = DB::connection();
        self::assertSame('sqlite', $default->getDriverName());
        self::assertNotSame($this->runtime, $default);
        $this->runtime->beginTransaction();
        $activeTransactionLevel = $this->runtime->transactionLevel();
        $logger->recordOn($this->runtime, [
            'event_name' => 'plugin.publication.submitted',
            'outcome' => 'succeeded',
            'actor' => $this->submitter,
            'metadata' => [
                'plugin_id' => PublicationPackageFixture::PLUGIN_ID,
                'reason_code' => 'policy_violation',
                'token' => 'never-persist-this',
            ],
        ]);

        $row = $this->runtime->table('master_core_audit_events')->first();
        self::assertNotNull($row);
        self::assertSame('plugin_publication', $row->category);
        self::assertSame($activeTransactionLevel, $this->runtime->transactionLevel());
        self::assertSame($this->runtime->getPdo(), DB::connection('plugin_runtime')->getPdo());
        self::assertFalse($default->getSchemaBuilder()->hasTable('master_core_audit_events'));
        self::assertStringNotContainsString('never-persist-this', (string) $row->metadata);
        self::assertStringNotContainsString('token', (string) $row->metadata);
        $this->runtime->rollBack();
        self::assertSame(0, $this->runtime->table('master_core_audit_events')->count());

        try {
            $logger->recordOn($this->runtime, ['event_name' => 'plugin.publication.invented']);
            self::fail('Unknown publication event names must be rejected by the closed catalog.');
        } catch (ValidationException) {
            self::assertSame(0, $this->runtime->table('master_core_audit_events')->count());
        }
    }

    public function test_connection_aware_logger_propagates_write_failures_without_managing_callers_transaction(): void
    {
        config(['master-core-audit-logs.table' => 'missing_audit_fixture_table']);
        $this->runtime->beginTransaction();
        $activeTransactionLevel = $this->runtime->transactionLevel();

        try {
            (new DatabaseAuditLogger(new AuditEventCatalog))->recordOn($this->runtime, [
                'event_name' => 'plugin.publication.submitted',
            ]);
            self::fail('A write failure must propagate to the transaction owner.');
        } catch (QueryException) {
            self::assertSame($activeTransactionLevel, $this->runtime->transactionLevel());
        } finally {
            if ($this->runtime->transactionLevel() > 0) {
                $this->runtime->rollBack();
            }
        }
    }
}
