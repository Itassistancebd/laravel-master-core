<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider;
use MasterCore\PluginRuntime\Routing\PluginRouteOwnershipRegistry;
use Symfony\Component\Process\Process;

require_once dirname(__DIR__).'/Fixtures/OfflineComposerRepository.php';
use Tests\TestCase;

final class PluginRouteSecurityBoundaryTest extends TestCase
{
    private ?string $fixtureRoot = null;

    public function test_plugin_api_routes_accept_only_canonical_dotted_plugin_ids(): void
    {
        $routes = $this->app->make(Router::class)->getRoutes();
        $expected = '[a-z0-9]+(?:\\.[a-z0-9]+)+';

        foreach ([
            'master-core.plugins.audit-events',
            'master-core.plugins.runtime-audit-events',
            'master-core.plugins.show',
            'master-core.plugins.configuration.show',
            'master-core.plugins.contributions',
            'master-core.plugins.install',
            'master-core.plugins.configuration.update',
        ] as $name) {
            $route = $routes->getByName($name);
            self::assertNotNull($route, 'Expected Core route '.$name.' to remain registered.');
            self::assertSame($expected, $route->wheres['pluginId'] ?? null, $name);
        }
    }

    public function test_only_core_registrar_issues_out_of_band_route_ownership_and_execution_stays_disabled(): void
    {
        $router = $this->app->make(Router::class);
        $ownership = new PluginRouteOwnershipRegistry;
        $registrar = $ownership->coreRegistrar($router);
        $owned = $registrar->get('core:p04.test.owned', '/__p04_owned', static fn () => 'owned');

        self::assertTrue($ownership->isCoreOwned($owned));
        self::assertSame('core:p04.test.owned', $ownership->ownershipId($owned));
        self::assertFalse($ownership->isPluginExecutionEligible($owned));

        $facadeRoute = Route::get('/__p04_direct_facade', static fn () => 'direct')
            ->defaults('__core_route_owner', 'core:p04.forged');
        $routerRoute = $router->get('/__p04_direct_router', static fn () => 'direct');
        $collectionRoute = $router->newRoute('GET', '/__p04_direct_collection', static fn () => 'direct');
        $router->getRoutes()->add($collectionRoute);

        foreach ([$facadeRoute, $routerRoute, $collectionRoute] as $unowned) {
            self::assertFalse($ownership->isCoreOwned($unowned));
            self::assertNull($ownership->ownershipId($unowned));
            self::assertFalse($ownership->isPluginExecutionEligible($unowned));
        }
    }

    public function test_duplicate_or_conflicting_ownership_identity_is_rejected_before_route_registration(): void
    {
        $router = $this->app->make(Router::class);
        $ownership = new PluginRouteOwnershipRegistry;
        $registrar = $ownership->coreRegistrar($router);
        $registrar->get('core:p04.test.duplicate', '/__p04_first', static fn () => 'first');

        try {
            $registrar->get('core:p04.test.duplicate', '/__p04_second', static fn () => 'second');
            self::fail('Duplicate ownership identity must fail closed.');
        } catch (\LogicException) {
            self::assertFalse(collect($router->getRoutes()->getRoutes())->contains(
                static fn ($route): bool => $route->uri() === '__p04_second',
            ));
        }
    }

    public function test_laravel_compiled_route_cache_does_not_preserve_the_in_memory_ownership_proof(): void
    {
        $router = $this->app->make(Router::class);
        $ownership = new PluginRouteOwnershipRegistry;
        $owned = $ownership->coreRegistrar($router)
            ->get('core:p04.test.cached', '/__p04_cached', static fn () => 'cached');
        $owned->name('p04.cached.proof');
        self::assertTrue($ownership->isCoreOwned($owned));

        $owned->prepareForSerialization();
        $router->setCompiledRoutes($router->getRoutes()->compile());
        $cached = $router->getRoutes()->getByName('p04.cached.proof');

        self::assertNotNull($cached);
        self::assertNotSame($owned, $cached);
        self::assertFalse($ownership->isCoreOwned($cached));
        self::assertFalse($ownership->isPluginExecutionEligible($cached));
    }

    public function test_current_core_http_routes_remain_available_without_runtime_database_configuration(): void
    {
        $configuration = config('database.connections.plugin_runtime');
        config(['database.connections.plugin_runtime' => null]);

        try {
            $this->app->register(PluginRuntimeServiceProvider::class);
            $this->get('/')->assertOk();
            self::assertTrue($this->app->isBooted());
        } finally {
            config(['database.connections.plugin_runtime' => $configuration]);
        }
    }

    public function test_core_console_command_runs_and_unowned_plugin_command_is_absent(): void
    {
        $this->artisan('inspire')->assertExitCode(0);
        self::assertArrayNotHasKey('p04:unowned-plugin-sentinel', \Illuminate\Support\Facades\Artisan::all());
    }

    public function test_actual_laravel_route_cache_generation_cannot_reactivate_a_stale_untagged_route(): void
    {
        $this->createFixtureApplication(includeStaleRoute: true);
        $cache = $this->runFixture('cache');
        self::assertSame(0, $cache['exit_code'], $cache['output']);
        self::assertFileExists($this->fixtureRoot.'/bootstrap/cache/routes-v7.php');

        // Simulate a newer Core route catalog while preserving the old serialized artifact.
        $this->writeFixtureRoutes(includeStaleRoute: false);
        $core = $this->runFixture('dispatch', '/core-owned');
        $stale = $this->runFixture('dispatch', '/stale-untagged-entry');

        self::assertSame(0, $core['exit_code'], $core['output']);
        self::assertStringContainsString('"status":200', $core['output']);
        self::assertStringContainsString('"body":"core-ok"', $core['output']);
        self::assertSame(0, $stale['exit_code'], $stale['output']);
        self::assertStringContainsString('"status":404', $stale['output']);
        self::assertStringNotContainsString('stale-route-executed', $stale['output']);
    }

    public function test_actual_laravel_boot_ignores_malformed_route_cache_and_registers_fresh_core_route(): void
    {
        $this->createFixtureApplication(includeStaleRoute: false);
        file_put_contents($this->fixtureRoot.'/bootstrap/cache/routes-v7.php', '<?php malformed route cache artifact');

        $core = $this->runFixture('dispatch', '/core-owned');

        self::assertSame(0, $core['exit_code'], $core['output']);
        self::assertStringContainsString('"status":200', $core['output']);
        self::assertStringContainsString('"body":"core-ok"', $core['output']);

        file_put_contents(
            $this->fixtureRoot.'/bootstrap/cache/routes-v7.php',
            "<?php app('router')->setCompiledRoutes(['compiled' => [], 'attributes' => 'malformed']);",
        );
        $coreAfterMalformedMetadata = $this->runFixture('dispatch', '/core-owned');

        self::assertSame(0, $coreAfterMalformedMetadata['exit_code'], $coreAfterMalformedMetadata['output']);
        self::assertStringContainsString('"status":200', $coreAfterMalformedMetadata['output']);
    }

    protected function tearDown(): void
    {
        if ($this->fixtureRoot !== null && is_dir($this->fixtureRoot)) {
            $fixture = realpath($this->fixtureRoot);
            $temporaryRoot = realpath(sys_get_temp_dir());
            self::assertNotFalse($fixture);
            self::assertNotFalse($temporaryRoot);
            self::assertStringStartsWith($temporaryRoot.DIRECTORY_SEPARATOR, $fixture);
            self::assertStringStartsWith('p04-route-cache-', basename($fixture));
            $this->removeFixtureTree($fixture);
        }

        parent::tearDown();
    }

    private function createFixtureApplication(bool $includeStaleRoute): void
    {
        $this->fixtureRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'p04-route-cache-'.bin2hex(random_bytes(8));
        foreach (['bootstrap/cache', 'routes'] as $directory) {
            mkdir($this->fixtureRoot.DIRECTORY_SEPARATOR.$directory, 0777, true);
        }
        mkdir($this->fixtureRoot.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'cache', 0777, true);
        mkdir($this->fixtureRoot.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'sessions', 0777, true);
        mkdir($this->fixtureRoot.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'views', 0777, true);
        mkdir($this->fixtureRoot.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'logs', 0777, true);
        $workspace = dirname(__DIR__, 5);
        $composer = [
            'name' => 'fixture/p04-route-cache',
            'type' => 'project',
            'require' => [
                'php' => '^8.2',
                'laravel/framework' => '^12.0',
                'itassistance-bd/laravel-master-core-plugin-runtime' => '^0.1.0',
            ],
            'repositories' => [[
                'type' => 'path',
                'url' => str_replace('\\', '/', $workspace.'/packages/core/plugin-runtime'),
                'options' => [
                    'symlink' => false,
                    'versions' => ['itassistance-bd/laravel-master-core-plugin-runtime' => '0.1.0'],
                ],
            ],
                \MasterCore\PluginRuntime\Tests\Fixtures\OfflineComposerRepository::installedVendorPathRepository($workspace),
                \MasterCore\PluginRuntime\Tests\Fixtures\OfflineComposerRepository::disablePackagist(),
            ],
            'config' => ['allow-plugins' => new \stdClass, 'platform' => ['php' => PHP_VERSION]],
            'extra' => ['laravel' => ['dont-discover' => []]],
        ];
        file_put_contents($this->fixtureRoot.'/composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $composerHome = $this->fixtureRoot.DIRECTORY_SEPARATOR.'composer-home';
        $composerCache = $this->fixtureRoot.DIRECTORY_SEPARATOR.'composer-cache';
        mkdir($composerHome, 0777, true);
        mkdir($composerCache, 0777, true);
        $composerPrefix = $this->resolveComposerPrefix();
        $install = new Process(
            [...$composerPrefix, 'install', '--no-interaction', '--prefer-dist', '--no-progress', '--no-scripts', '--no-plugins'],
            $this->fixtureRoot,
            [
                'COMPOSER_HOME' => $composerHome,
                'COMPOSER_CACHE_DIR' => $composerCache,
                'COMPOSER_ALLOW_SUPERUSER' => '1',
            ],
            null,
            240,
        );
        $install->mustRun();

        $workspaceGuard = $workspace.'/packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php';
        $installedGuard = $this->fixtureRoot.'/vendor/itassistance-bd/laravel-master-core-plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php';
        self::assertFileExists($installedGuard);
        self::assertSame(hash_file('sha256', $workspaceGuard), hash_file('sha256', $installedGuard));
        file_put_contents($this->fixtureRoot.'/bootstrap/providers.php', '<?php return [];');
        file_put_contents($this->fixtureRoot.'/routes/console.php', '<?php');
        copy(base_path('bootstrap/app.php'), $this->fixtureRoot.'/bootstrap/app.php');
        copy($workspace.'/bootstrap/release_integrity.php', $this->fixtureRoot.'/bootstrap/release_integrity.php');
        $this->writeFixtureRoutes($includeStaleRoute);
    }

    private function writeFixtureRoutes(bool $includeStaleRoute): void
    {
        $routes = "<?php\nuse Illuminate\\Support\\Facades\\Route;\nRoute::get('/core-owned', static fn () => response('core-ok'));\n";
        if ($includeStaleRoute) {
            $routes .= "Route::get('/stale-untagged-entry', static fn () => response('stale-route-executed'));\n";
        }
        file_put_contents($this->fixtureRoot.'/routes/web.php', $routes);
    }

    /** @return array{exit_code: int, output: string} */
    private function runFixture(string $mode, string $uri = '/'): array
    {
        $worker = $this->fixtureRoot.'/p04-worker.php';
        $autoload = var_export($this->fixtureRoot.'/vendor/autoload.php', true);
        $fixture = var_export($this->fixtureRoot, true);
        file_put_contents($worker, '<?php '
            .'putenv("APP_ROUTES_CACHE"); unset($_ENV["APP_ROUTES_CACHE"], $_SERVER["APP_ROUTES_CACHE"]); '
            .'require '.$fixture.' . "/bootstrap/release_integrity.php"; '
            .'$verification = MasterCoreReleaseIntegrityVerifier::verify('.$fixture.'); '
            .'if (! $verification->isDevelopmentUnverified()) { fwrite(STDERR, "test_release_verification_failed"); exit(78); } '
            .'define("MASTER_CORE_RELEASE_VERIFICATION_STATUS", "NON_PRODUCTION_UNVERIFIED"); '
            .'$GLOBALS["master_core_verified_release_result"] = $verification; '
            .'require '.$autoload.'; '
            .'$app = require '.$fixture.' . "/bootstrap/app.php"; '
            .'if (($argv[1] ?? "") === "cache") { $kernel = $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class); $kernel->bootstrap(); $status = $kernel->call("route:cache"); echo "cache-status:".$status; exit($status); } '
            .'$kernel = $app->make(\\Illuminate\\Contracts\\Http\\Kernel::class); $request = \\Illuminate\\Http\\Request::create($argv[2] ?? "/", "GET"); $response = $kernel->handle($request); '
            .'echo json_encode(["status" => $response->getStatusCode(), "body" => (string) $response->getContent()], JSON_THROW_ON_ERROR); $kernel->terminate($request, $response);');

        $process = new Process([PHP_BINARY, $worker, $mode, $uri], $this->fixtureRoot, [
            'APP_ENV' => 'local',
            'MASTER_CORE_RELEASE_VERIFICATION_MODE' => 'development',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'DB_URL' => '',
        ], null, 30);
        $process->run();

        return ['exit_code' => $process->getExitCode() ?? 1, 'output' => $process->getOutput().$process->getErrorOutput()];
    }

    /** @return list<string> */
    private function resolveComposerPrefix(): array
    {
        $phar = getenv('COMPOSER_PHAR');
        if (is_string($phar) && is_file($phar)) {
            return $this->composerPharPrefix($phar);
        }

        $knownPhar = 'C:\\ProgramData\\ComposerSetup\\bin\\composer.phar';
        if (is_file($knownPhar)) {
            return $this->composerPharPrefix($knownPhar);
        }

        $composer = getenv('COMPOSER_BINARY');
        if (is_string($composer) && $composer !== '') {
            return [$composer];
        }

        return ['composer'];
    }

    /** @return list<string> */
    private function composerPharPrefix(string $phar): array
    {
        $prefix = [PHP_BINARY];
        $extensionDirectory = ini_get('extension_dir');
        $zipExtension = is_string($extensionDirectory)
            ? $extensionDirectory.DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'php_zip.dll' : 'zip.so')
            : '';

        if (! extension_loaded('zip') && $zipExtension !== '' && is_file($zipExtension)) {
            $prefix[] = '-d';
            $prefix[] = 'extension='.$zipExtension;
        }

        $prefix[] = $phar;

        return $prefix;
    }

    private function removeFixtureTree(string $root): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($root);
    }
}
