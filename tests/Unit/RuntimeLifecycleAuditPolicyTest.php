<?php

namespace Tests\Unit;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;
use MasterCore\AuditLogs\Services\DatabaseAuditLogger;
use MasterCore\AuditLogs\Support\AuditEventCatalog;
use Mockery;
use PDO;
use Tests\TestCase;

final class RuntimeLifecycleAuditPolicyTest extends TestCase
{
    /** @var list<PDO> */
    private array $fixturePdos = [];

    private ?PDO $currentRuntimePdo = null;

    private const EVENTS = [
        'plugin.install',
        'plugin.activation',
        'plugin.deactivation',
        'plugin.upgrade',
        'plugin.rollback',
        'plugin.uninstall',
        'plugin.recovery.requested',
        'plugin.recovery.completed',
        'plugin.recovery.failed',
    ];

    protected function tearDown(): void
    {
        Mockery::close();
        foreach ($this->fixturePdos as $pdo) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
        parent::tearDown();
    }

    public function test_exact_runtime_event_catalog_is_registered_without_replacing_installation_events(): void
    {
        $catalog = app(AuditEventCatalog::class);

        foreach (self::EVENTS as $name) {
            $definition = $catalog->definition($name);
            self::assertNotNull($definition, $name);
            self::assertSame('plugin_runtime', $definition['category']);
            self::assertTrue($definition['strict_metadata']);
            self::assertSame([
                'plugin_id', 'composer_package', 'operation_id', 'release_id',
                'actor_type', 'actor_id', 'expected_generation', 'observed_generation',
                'fence', 'result', 'reason_code',
            ], $definition['metadata']);
        }

        self::assertNotNull($catalog->definition('plugin.installation.completed'));
    }

    public function test_runtime_event_rejects_unknown_metadata_before_persistence(): void
    {
        $connection = $this->runtimeConnection();
        $connection->shouldNotReceive('table');

        $this->expectException(ValidationException::class);
        $this->recordRuntime($connection, [
            'event_name' => 'plugin.activation',
            'metadata' => $this->metadata(['private_key' => 'must-not-be-dropped']),
        ]);
    }

    public function test_runtime_event_requires_valid_approved_actor_and_operation_identity(): void
    {
        $connection = $this->runtimeConnection();
        $connection->shouldNotReceive('table');

        $this->expectException(ValidationException::class);
        $this->recordRuntime($connection, [
            'event_name' => 'plugin.activation',
            'metadata' => $this->metadata(['actor_type' => 'untrusted_type']),
        ]);
    }

    public function test_runtime_event_rejects_default_or_non_authoritative_connection(): void
    {
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getName')->andReturn('mysql');
        $connection->shouldReceive('transactionLevel')->andReturn(1);
        $connection->shouldNotReceive('table');
        $this->runtimeConnection();

        $this->expectException(ValidationException::class);
        $this->recordRuntime($connection, [
            'event_name' => 'plugin.activation',
            'metadata' => $this->metadata(),
        ]);
    }

    public function test_runtime_event_requires_a_reason_for_failure_and_rejects_unknown_reason_codes(): void
    {
        $connection = $this->runtimeConnection();
        $connection->shouldNotReceive('table');

        $this->expectException(ValidationException::class);
        $this->recordRuntime($connection, [
            'event_name' => 'plugin.recovery.failed',
            'metadata' => $this->metadata(['result' => 'failed', 'reason_code' => 'arbitrary_exception_text']),
        ]);
    }

    public function test_runtime_event_rejects_a_laravel_transaction_without_an_active_physical_pdo_transaction(): void
    {
        $connection = $this->runtimeConnection(activePdoTransaction: false);
        $connection->shouldNotReceive('table');

        $this->expectException(ValidationException::class);
        $this->recordRuntime($connection, [
            'event_name' => 'plugin.activation',
            'metadata' => $this->metadata(),
        ]);
    }

    public function test_runtime_event_requires_the_same_pdo_used_by_the_lifecycle_mutation(): void
    {
        $connection = $this->runtimeConnection();
        $connection->shouldNotReceive('table');
        $differentPdo = new PDO('sqlite::memory:');
        $differentPdo->beginTransaction();
        $this->fixturePdos[] = $differentPdo;

        $this->expectException(ValidationException::class);
        app(DatabaseAuditLogger::class)->recordRuntimeOn($connection, $differentPdo, [
            'event_name' => 'plugin.activation',
            'metadata' => $this->metadata(),
        ]);
    }

    public function test_runtime_event_without_mutation_pdo_evidence_fails_closed(): void
    {
        $connection = $this->runtimeConnection();
        $connection->shouldNotReceive('table');

        $this->expectException(ValidationException::class);
        app(DatabaseAuditLogger::class)->recordOn($connection, [
            'event_name' => 'plugin.activation',
            'metadata' => $this->metadata(),
        ]);
    }

    public function test_runtime_event_rejects_an_actor_id_that_does_not_match_the_authenticated_user(): void
    {
        $connection = $this->runtimeConnection();
        $connection->shouldNotReceive('table');
        $this->authenticateWebUser();

        $this->expectException(ValidationException::class);
        $this->recordRuntime($connection, [
            'event_name' => 'plugin.activation',
            'metadata' => $this->metadata(['actor_id' => 'someone-else']),
        ]);
    }

    public function test_unresolved_cli_or_system_actor_fails_closed(): void
    {
        $connection = $this->runtimeConnection();
        $connection->shouldNotReceive('table');
        $this->authenticateWebUser();

        $this->expectException(ValidationException::class);
        $this->recordRuntime($connection, [
            'event_name' => 'plugin.activation',
            'metadata' => $this->metadata(['actor_type' => 'system', 'actor_id' => 'core.runtime']),
        ]);
    }

    public function test_runtime_logger_maps_result_and_persists_approved_actor_identity(): void
    {
        $this->authenticateWebUser();
        $inserted = null;
        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('insert')->once()->with(Mockery::on(function (array $values) use (&$inserted): bool {
            $inserted = $values;

            return true;
        }))->andReturn(true);
        $connection = $this->runtimeConnection();
        $connection->shouldReceive('table')->once()->with(DatabaseAuditLogger::RUNTIME_TABLE)->andReturn($builder);

        $this->recordRuntime($connection, [
            'event_name' => 'plugin.activation',
            'metadata' => $this->metadata([
                'release_id' => 'release-1',
                'expected_generation' => 4,
                'observed_generation' => 4,
                'fence' => 2,
                'result' => 'success',
            ]),
        ]);

        self::assertIsArray($inserted);
        self::assertSame('plugin_runtime', $inserted['category']);
        self::assertSame('succeeded', $inserted['outcome']);
        self::assertSame('web_user', $inserted['actor_type']);
        self::assertSame('42', $inserted['actor_id']);
        self::assertSame($this->metadata([
            'release_id' => 'release-1',
            'expected_generation' => 4,
            'observed_generation' => 4,
            'fence' => 2,
            'result' => 'success',
        ]), json_decode($inserted['metadata'], true, flags: JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private function metadata(array $overrides = []): array
    {
        return array_replace([
            'plugin_id' => 'com.example.plugin',
            'composer_package' => 'example/plugin',
            'operation_id' => '550e8400-e29b-41d4-a716-446655440000',
            'actor_type' => 'web_user',
            'actor_id' => '42',
            'result' => 'success',
        ], $overrides);
    }

    /** @param array<string, mixed> $event */
    private function recordRuntime(Connection $connection, array $event): void
    {
        if (! $this->currentRuntimePdo instanceof PDO) {
            throw new \LogicException('The disposable Runtime PDO fixture is unavailable.');
        }

        app(DatabaseAuditLogger::class)->recordRuntimeOn($connection, $this->currentRuntimePdo, $event);
    }

    private function authenticateWebUser(): void
    {
        $request = Request::create('/runtime-audit', 'POST');
        $route = new Route(['POST'], 'runtime-audit', static fn () => null);
        $user = new GenericUser(['id' => 42]);
        $this->app->instance('request', $request);
        $request->setRouteResolver(static fn () => $route);
        $request->setUserResolver(static function ($guard = null) use ($user) {
            return $user;
        });
        self::assertSame($request, request());
        self::assertNotNull($request->route());
        self::assertInstanceOf(\Illuminate\Contracts\Auth\Authenticatable::class, $request->user());
    }

    private function runtimeConnection(bool $activePdoTransaction = true): Connection
    {
        $pdo = new PDO('sqlite::memory:');
        $this->fixturePdos[] = $pdo;
        $this->currentRuntimePdo = $pdo;
        if ($activePdoTransaction) {
            $pdo->beginTransaction();
        }
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getName')->andReturn('plugin_runtime');
        $connection->shouldReceive('transactionLevel')->andReturn(1);
        $connection->shouldReceive('getPdo')->andReturn($pdo);
        $database = Mockery::mock(DatabaseManager::class);
        $database->shouldReceive('connection')->with('plugin_runtime')->andReturn($connection);
        $this->app->instance(DatabaseManager::class, $database);

        return $connection;
    }
}
