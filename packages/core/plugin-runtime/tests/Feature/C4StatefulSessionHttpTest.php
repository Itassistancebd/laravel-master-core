<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\PublicationRepository;
use MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider;
use Mockery;
use Tests\TestCase;

final class C4StatefulSessionHttpTest extends TestCase
{
    private const UNKNOWN = 'c4_unknown_field=DO_NOT_ECHO_C4_SENTINEL';
    private ?string $sqliteFile = null;
    private array $previousEnvironment = [];

    protected function setUp(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'c4-session-');
        if ($file === false) {
            throw new \RuntimeException('Unable to create the isolated C4 SQLite fixture.');
        }
        $this->sqliteFile = $file;
        foreach (['C4_SQLITE_FILE' => $file, 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $file,
            'DB_URL' => '', 'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'sqlite'] as $name => $value) {
            $this->previousEnvironment[$name] = [getenv($name), $_ENV[$name] ?? null, $_SERVER[$name] ?? null];
            putenv($name.'='.$value);
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        parent::setUp();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->app !== null) {
                $this->app['db']->purge('sqlite');
            }
            parent::tearDown();
        } finally {
            foreach ($this->previousEnvironment as $name => [$process, $environment, $server]) {
                $process === false ? putenv($name) : putenv($name.'='.$process);
                if ($environment === null) {
                    unset($_ENV[$name]);
                } else {
                    $_ENV[$name] = $environment;
                }
                if ($server === null) {
                    unset($_SERVER[$name]);
                } else {
                    $_SERVER[$name] = $server;
                }
            }
            if ($this->sqliteFile !== null && is_file($this->sqliteFile)) {
                unlink($this->sqliteFile);
            }
        }
    }

    public function test_protected_unknown_fields_use_real_session_authentication_and_persisted_rbac(): void
    {
        $target = getenv('C4_SQLITE_FILE');
        self::assertIsString($target);
        self::assertSame('sqlite', config('database.default'));
        self::assertSame($target, config('database.connections.sqlite.database'));
        self::assertSame('database', config('session.driver'));
        self::assertSame('sqlite', config('session.connection'));
        self::assertFileExists($target);
        config(['database.connections.plugin_runtime' => ['driver' => 'sqlite', 'database' => $target, 'prefix' => '', 'foreign_key_constraints' => true]]);
        self::assertSame([], array_keys(app('db')->getConnections()));

        $this->app->register(PluginRuntimeServiceProvider::class);
        $this->createSchema();
        $this->seedIdentity();
        $queries = [];
        DB::listen(static function (QueryExecuted $event) use (&$queries): void {
            $queries[] = ['connection' => $event->connectionName, 'sql' => strtolower($event->sql)];
        });

        $catalog = Mockery::mock(PluginCatalog::class);
        $catalog->shouldNotReceive('all');
        $catalog->shouldNotReceive('invalidPackages');
        $catalog->shouldNotReceive('find');
        $this->app->instance(PluginCatalog::class, $catalog);
        $repository = Mockery::mock(PublicationRepository::class);
        $repository->shouldNotReceive('list');
        $repository->shouldNotReceive('submit');
        $this->app->instance(PublicationRepository::class, $repository);

        $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost/', 'Accept' => 'application/json']);
        $this->getJson('/api/v1/plugins?'.self::UNKNOWN)->assertUnauthorized();
        $this->get('/sanctum/csrf-cookie')->assertNoContent();
        $login = $this->postJson('/login', ['email' => 'c4@example.test', 'password' => 'C4ExamplePassword123!']);
        $login->assertOk()->assertJsonPath('redirect', '/app');
        $cookie = $login->getCookie((string) config('session.cookie'), false);
        self::assertNotNull($cookie);
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $this->withHeader('X-CSRF-TOKEN', $this->app['session']->token());
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/plugins?'.self::UNKNOWN)
            ->assertUnprocessable()->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'plugin_query_invalid')
            ->assertDontSee('DO_NOT_ECHO_C4_SENTINEL');
        $this->getJson('/api/v1/plugins/publications?'.self::UNKNOWN)
            ->assertUnprocessable()->assertJsonPath('errors.request.0', 'Unsupported fields were supplied.')
            ->assertDontSee('DO_NOT_ECHO_C4_SENTINEL');
        $this->postJson('/api/v1/plugins/publications', [
            'plugin_id' => 'com.example.crm', 'request_id' => '123e4567-e89b-42d3-a456-426614174000',
            'c4_unknown_field' => 'DO_NOT_ECHO_C4_SENTINEL',
        ])->assertUnprocessable()->assertJsonPath('errors.request.0', 'Unsupported fields were supplied.')
            ->assertDontSee('DO_NOT_ECHO_C4_SENTINEL');
        $this->postJson('/api/v1/plugins/com.example.crm/install', [
            'version' => '1.0.0', 'c4_unknown_field' => 'DO_NOT_ECHO_C4_SENTINEL',
        ])->assertUnprocessable()->assertJsonPath('error.code', 'plugin_install_request_invalid')
            ->assertDontSee('DO_NOT_ECHO_C4_SENTINEL');
        $this->putJson('/api/v1/plugins/com.example.crm/configuration', [
            'data' => [], 'c4_unknown_field' => 'DO_NOT_ECHO_C4_SENTINEL',
        ])->assertUnprocessable()->assertJsonPath('error.code', 'plugin_configuration_request_invalid')
            ->assertDontSee('DO_NOT_ECHO_C4_SENTINEL');
        $this->getJson('/api/v1/plugins/com.example.crm/runtime-audit-events?'.self::UNKNOWN)
            ->assertUnprocessable()->assertJsonPath('errors.request.0', 'Unsupported fields were supplied.')
            ->assertDontSee('DO_NOT_ECHO_C4_SENTINEL');
        $this->getJson('/api/v1/plugins/com.example.crm/audit-events?'.self::UNKNOWN)
            ->assertUnprocessable()->assertJsonPath('errors.request.0', 'Unsupported fields were supplied.')
            ->assertDontSee('DO_NOT_ECHO_C4_SENTINEL');

        $this->revoke('view-plugin-runtime-audit');
        $this->getJson('/api/v1/plugins/com.example.crm/runtime-audit-events?'.self::UNKNOWN)->assertForbidden();
        $this->revoke('view-plugin-management');
        $this->getJson('/api/v1/plugins?'.self::UNKNOWN)->assertForbidden();

        self::assertNotEmpty($queries);
        foreach ($queries as $query) {
            self::assertSame('sqlite', $query['connection']);
            self::assertDoesNotMatchRegularExpression('/master_core_plugin_runtime_audit_events|master_core_audit_events|master_core_plugin_publications|master_core_plugin_installations/', $query['sql']);
        }
        self::assertSame(['sqlite'], array_keys(app('db')->getConnections()));
        self::assertTrue(collect($queries)->contains(fn (array $q): bool => str_contains($q['sql'], 'sessions')));
        self::assertTrue(collect($queries)->contains(fn (array $q): bool => str_contains($q['sql'], 'users')));
        self::assertTrue(collect($queries)->contains(fn (array $q): bool => str_contains($q['sql'], 'master_core_model_has_roles')));
        self::assertTrue(collect($queries)->contains(fn (array $q): bool => str_contains($q['sql'], 'master_core_permissions')));
    }

    private function revoke(string $ability): void
    {
        DB::table('master_core_role_has_permissions')->where('role_id', 1)->where('permission_id',
            DB::table('master_core_permissions')->where('name', $ability)->value('id'))->delete();
    }

    private function seedIdentity(): void
    {
        $now = now();
        DB::table('users')->insert(['id' => 1, 'name' => 'C4 Test User', 'email' => 'c4@example.test',
            'password' => Hash::make('C4ExamplePassword123!'), 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now]);
        DB::table('master_core_roles')->insert(['id' => 1, 'name' => 'C4 ordinary reader', 'role_key' => 'c4-reader',
            'guard_name' => 'web', 'is_system' => false, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('master_core_model_has_roles')->insert(['role_id' => 1, 'model_type' => 'App\\Models\\User', 'model_id' => '1']);
        $abilities = ['view-plugin-management', 'view-plugin-publications', 'view-plugin-publication-history',
            'submit-plugin-publications', 'manage-plugin-installations', 'manage-plugin-configuration',
            'view-plugin-runtime-audit', 'view-audit-logs'];
        foreach ($abilities as $index => $ability) {
            DB::table('master_core_permissions')->insert(['id' => $index + 1, 'name' => $ability,
                'guard_name' => 'web', 'group_name' => 'c4', 'is_system' => true,
                'created_at' => $now, 'updated_at' => $now]);
            DB::table('master_core_role_has_permissions')->insert(['role_id' => 1, 'permission_id' => $index + 1]);
        }
    }

    private function createSchema(): void
    {
        Schema::create('users', static function (Blueprint $table): void {
            $table->id(); $table->string('name'); $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable(); $table->string('password');
            $table->rememberToken(); $table->timestamps();
            $table->boolean('is_active')->default(true); $table->softDeletes('deleted_at', 0);
        });
        Schema::create('sessions', static function (Blueprint $table): void {
            $table->string('id')->primary(); $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable(); $table->text('user_agent')->nullable();
            $table->longText('payload'); $table->integer('last_activity')->index();
        });
        Schema::create('master_core_roles', static function (Blueprint $table): void {
            $table->id(); $table->string('name', 120); $table->string('role_key', 64);
            $table->string('guard_name', 64); $table->boolean('is_system')->default(false); $table->timestamps();
            $table->unique(['guard_name', 'name']); $table->unique(['guard_name', 'role_key']);
        });
        Schema::create('master_core_permissions', static function (Blueprint $table): void {
            $table->id(); $table->string('name', 191); $table->string('guard_name', 64);
            $table->string('group_name', 100); $table->string('description', 255)->nullable();
            $table->boolean('is_system')->default(true); $table->timestamps(); $table->unique(['guard_name', 'name']);
        });
        Schema::create('master_core_role_has_permissions', static function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id'); $table->unsignedBigInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
            $table->foreign('role_id')->references('id')->on('master_core_roles')->restrictOnDelete();
            $table->foreign('permission_id')->references('id')->on('master_core_permissions')->restrictOnDelete();
        });
        Schema::create('master_core_model_has_roles', static function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id'); $table->string('model_type', 191); $table->string('model_id', 191);
            $table->primary(['role_id', 'model_type', 'model_id']);
            $table->foreign('role_id')->references('id')->on('master_core_roles')->restrictOnDelete();
        });
    }
}
