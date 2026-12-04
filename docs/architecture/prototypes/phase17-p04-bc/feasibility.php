<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;
use MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard;

$projectRoot = dirname(__DIR__, 4);
require $projectRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

final class P04BCHarness
{
    public static array $events = [];
    public static array $calls = [];
    public static array $descriptors = [];
    public static string $coreConfigAtRegister = '';
    public static bool $safeMode = false;
    public static bool $snapshotFails = false;
    public static int $externalEffects = 0;

    public static function routeSnapshot(): RouteCollection
    {
        $snapshot = new RouteCollection;
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $snapshot->add(clone $route);
        }
        return $snapshot;
    }

    public static function activate(string $id, P04FakePluginProvider $provider): void
    {
        $d = self::$descriptors[$id] ?? null;
        if (self::$safeMode || self::$snapshotFails || $d === null || ! $d['active'] ||
            ! $d['identity'] || ! $d['valid'] || ! $d['dependency'] || $d['generation'] !== 4 || $d['fence'] !== 9) {
            self::$events[] = 'reject:'.$id;
            return;
        }
        $router = app('router');
        $baseline = $router->getRoutes();
        $router->setRoutes(self::routeSnapshot());
        try {
            $provider->register();
            self::$calls[] = 'register:'.$id;
            self::$events[] = 'plugin-register:'.$id;
            $provider->boot();
            self::$calls[] = 'boot:'.$id;
            self::$events[] = 'plugin-boot:'.$id;
        } catch (Throwable) {
            // Restore the Core and previously accepted routes if this plugin fails.
            $router->setRoutes($baseline);
            self::$events[] = 'plugin-failed:'.$id;
        }
    }
}

final class P04PluginRouteGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $id = $route?->defaults['_p04_plugin_id'] ?? null;
        $descriptor = is_string($id) ? (P04BCHarness::$descriptors[$id] ?? null) : null;
        $allowed = ! P04BCHarness::$safeMode && ! P04BCHarness::$snapshotFails && $descriptor !== null &&
            $descriptor['active'] && $descriptor['identity'] && $descriptor['valid'] &&
            $descriptor['dependency'] && $descriptor['generation'] === 4 && $descriptor['fence'] === 9;
        if (! $allowed) {
            P04BCHarness::$events[] = 'route-denied:'.(is_string($id) ? $id : 'missing');
            return new Response('Plugin route unavailable', 404);
        }
        return $next($request);
    }
}

final class P04FakePluginProvider
{
    public function __construct(private readonly string $id, private readonly ?string $failure = null) {}

    public function register(): void
    {
        if ($this->failure === 'register') {
            throw new RuntimeException('fixture register failure');
        }
        app('router')->get('/p04-plugin/'.$this->id, fn () => 'plugin-ok')
            ->middleware(P04PluginRouteGuard::class)
            ->defaults('_p04_plugin_id', $this->id);
    }

    public function boot(): void
    {
        if ($this->failure === 'boot') {
            // This models a non-router PHP side effect, which route staging cannot undo.
            P04BCHarness::$externalEffects++;
            throw new RuntimeException('fixture boot failure');
        }
    }
}

final class P04CoreProvider extends ServiceProvider
{
    public function register(): void
    {
        P04BCHarness::$events[] = 'core-register';
        P04BCHarness::$coreConfigAtRegister = (string) $this->app->make('config')->get('p04.plugin_setting', 'unset');
        $this->app->instance('p04.core.ready', true);
    }
    public function boot(): void { P04BCHarness::$events[] = 'core-boot'; }
}

final class P04OrdinaryPackageProvider extends ServiceProvider
{
    public function register(): void { P04BCHarness::$events[] = 'ordinary-register'; }
    public function boot(): void { P04BCHarness::$events[] = 'ordinary-boot'; }
}

final class P04RuntimeProvider extends ServiceProvider
{
    public function register(): void
    {
        P04BCHarness::$events[] = 'runtime-register';
        $this->app->afterBootstrapping(RegisterProviders::class, function (Application $app): void {
            P04BCHarness::$events[] = 'activation-adapter';
            P04BCHarness::$events[] = 'db-binding:'.($app->bound('db') ? 'available' : 'unavailable');
            $app->make('config')->set('p04.plugin_setting', 'runtime-overlay');
            $app->make(PackageManifest::class)->providers();
            foreach (['active', 'inactive', 'unknown', 'invalid', 'incompatible', 'dependency-invalid', 'stale-generation', 'stale-fence', 'register-fails', 'boot-fails', 'healthy-peer'] as $id) {
                P04BCHarness::activate($id, new P04FakePluginProvider(
                    $id,
                    $id === 'register-fails' ? 'register' : ($id === 'boot-fails' ? 'boot' : null),
                ));
            }
        });
    }
    public function boot(): void
    {
        P04BCHarness::$events[] = 'runtime-boot';
        $this->commands([P04SentinelCommand::class]);
    }
}

final class P04SentinelCommand extends Command
{
    protected $signature = 'p04:sentinel';
    protected $description = 'Isolated P-04 fixture command';
    public function handle(): int
    {
        P04BCHarness::$events[] = 'command-dispatch';
        return self::SUCCESS;
    }
}

$specs = [
    'active' => [true, true, true, true, 4, 9],
    'inactive' => [false, true, true, true, 4, 9],
    'invalid' => [true, true, false, true, 4, 9],
    'incompatible' => [true, false, true, true, 4, 9],
    'dependency-invalid' => [true, true, true, false, 4, 9],
    'stale-generation' => [true, true, true, true, 3, 9],
    'stale-fence' => [true, true, true, true, 4, 8],
    'register-fails' => [true, true, true, true, 4, 9],
    'boot-fails' => [true, true, true, true, 4, 9],
    'healthy-peer' => [true, true, true, true, 4, 9],
];
P04BCHarness::$descriptors = [];
foreach ($specs as $id => [$active, $identity, $valid, $dependency, $generation, $fence]) {
    P04BCHarness::$descriptors[$id] = compact('active', 'identity', 'valid', 'dependency', 'generation', 'fence');
}

$createFixture = static function (string $kind, bool $cachedConfig, bool $cachedRoutes) use ($projectRoot): array {
    $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'phase17-p04-bc-'.bin2hex(random_bytes(8));
    foreach (['bootstrap/cache', 'vendor/composer', 'config', 'routes'] as $dir) {
        mkdir($base.DIRECTORY_SEPARATOR.$dir, 0777, true);
    }
    file_put_contents($base.DIRECTORY_SEPARATOR.'composer.json', '{"name":"fixture/host","extra":{"laravel":{"dont-discover":[]}}}');
    $installed = ['packages' => [
        ['name' => 'fixture/ordinary-package', 'type' => 'library', 'extra' => ['laravel' => ['providers' => [P04OrdinaryPackageProvider::class]]]],
        ['name' => 'fixture/master-core-plugin-demo', 'type' => 'master-core-plugin', 'extra' => ['laravel' => ['providers' => []]]],
    ]];
    file_put_contents($base.DIRECTORY_SEPARATOR.'vendor/composer/installed.json', json_encode($installed, JSON_THROW_ON_ERROR));
    file_put_contents($base.DIRECTORY_SEPARATOR.'config/app.php', '<?php return '.var_export([
        'name' => 'P04 fixture', 'env' => 'testing', 'debug' => false, 'url' => 'http://localhost',
        'timezone' => 'UTC', 'key' => 'base64:'.base64_encode(str_repeat('x', 32)), 'cipher' => 'AES-256-CBC',
        'aliases' => [],
    ], true).';');
    file_put_contents($base.DIRECTORY_SEPARATOR.'config/p04.php', '<?php return '.var_export(['plugin_setting' => 'baseline'], true).';');
    $routes = $base.DIRECTORY_SEPARATOR.'routes/web.php';
    file_put_contents($routes, '<?php app("router")->get("/p04-core", fn () => "core-ok");');
    if ($cachedRoutes) {
        file_put_contents($base.DIRECTORY_SEPARATOR.'bootstrap/cache/routes-v7.php', '<?php $router = app("router"); $router->setRoutes(new Illuminate\\Routing\\RouteCollection); $router->get("/p04-cached-core", fn () => "cached-core-ok"); $router->get("/p04-plugin/active", fn () => "stale-plugin-route")->middleware(\\'.P04PluginRouteGuard::class.'::class)->defaults("_p04_plugin_id", "active"); $router->get("/p04-plugin/untagged", fn () => "untagged-stale-route");');
    }
    if ($cachedConfig) {
        $configuredProviders = Illuminate\Support\ServiceProvider::defaultProviders()->toArray();
        $configuredProviders[] = P04CoreProvider::class;
        $configuredProviders[] = P04RuntimeProvider::class;
        $configuredProviders[] = Illuminate\Database\DatabaseServiceProvider::class;
        $cached = ['app' => [
            'name' => 'P04 cached fixture', 'env' => 'testing', 'debug' => false, 'url' => 'http://localhost',
            'timezone' => 'UTC', 'key' => 'base64:'.base64_encode(str_repeat('x', 32)), 'cipher' => 'AES-256-CBC',
            'providers' => $configuredProviders,
            'aliases' => [],
        ], 'p04' => ['plugin_setting' => 'baseline']];
        file_put_contents($base.DIRECTORY_SEPARATOR.'bootstrap/cache/config.php', '<?php return '.var_export($cached, true).';');
    }

    P04BCHarness::$events = [];
    P04BCHarness::$calls = [];
    P04BCHarness::$externalEffects = 0;
    P04BCHarness::$coreConfigAtRegister = '';
    Illuminate\Foundation\Bootstrap\RegisterProviders::flushState();
    Illuminate\Foundation\Support\Providers\RouteServiceProvider::loadRoutesUsing(null);
    Illuminate\Foundation\Support\Providers\RouteServiceProvider::loadCachedRoutesUsing(null);
    $builder = Application::configure(basePath: $base)->withKernels()->withMiddleware()->withProviders(
        [P04CoreProvider::class, P04RuntimeProvider::class, Illuminate\Database\DatabaseServiceProvider::class],
        false,
    )->withExceptions();
    if ($kind === 'http') {
        $builder->withRouting(using: static function () use ($routes): void { require $routes; });
    }
    $app = $builder->create();
    PluginProviderMetadataGuard::validateAndRefresh($app->make(PackageManifest::class));

    if ($kind === 'http') {
        $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
        $kernel->bootstrap();
        $request = Illuminate\Http\Request::create($cachedRoutes ? '/p04-cached-core' : '/p04-core', 'GET');
        $response = $app->make('router')->dispatch($request);
        $body = (string) $response->getContent();
        P04BCHarness::$events[] = 'http-dispatch';
    } else {
        $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
        $status = $kernel->call('p04:sentinel');
        $body = 'exit='.$status;
    }
    return ['app' => $app, 'base' => $base, 'body' => $body, 'events' => P04BCHarness::$events, 'calls' => P04BCHarness::$calls];
};

$tests = [];
$test = static function (string $name, callable $fn) use (&$tests): void {
    try {
        $result = $fn();
        $tests[] = is_array($result)
            ? ['name' => $name, 'status' => $result['status'], 'detail' => $result['detail']]
            : ['name' => $name, 'status' => 'PASS', 'detail' => $result];
    } catch (Throwable $e) {
        $tests[] = ['name' => $name, 'status' => 'FAIL', 'detail' => $e->getMessage()];
    }
};
$assert = static function (bool $value, string $message): void {
    if (! $value) { throw new RuntimeException($message); }
};
$routeExists = static function ($router, string $uri): bool {
    foreach ($router->getRoutes()->getRoutes() as $route) {
        if ($route->uri() === ltrim($uri, '/')) { return true; }
    }
    return false;
};

$test('01 HTTP kernel callback order and request dispatch', static function () use ($createFixture, $assert): string {
    $r = $createFixture('http', false, false); $e = $r['events'];
    $a = array_search('activation-adapter', $e, true); $b = array_search('runtime-boot', $e, true); $d = array_search('http-dispatch', $e, true);
    $assert($a !== false && $b !== false && $d !== false && $a < $b && $b < $d, 'HTTP order did not place adapter before provider boot and dispatch.');
    $assert($r['body'] === 'core-ok', 'Core HTTP route returned '.$r['body']);
    return implode(' -> ', $e);
});
$test('02 Console kernel callback order and command dispatch', static function () use ($createFixture, $assert): string {
    $r = $createFixture('console', false, false); $e = $r['events'];
    $a = array_search('activation-adapter', $e, true); $b = array_search('runtime-boot', $e, true); $d = array_search('command-dispatch', $e, true);
    $assert($a !== false && $b !== false && $d !== false && $a < $b && $b < $d, 'Console order did not place adapter before provider boot and command.');
    $assert($r['body'] === 'exit=0', 'Console fixture command failed.');
    return implode(' -> ', $e);
});
$test('03 Stage 17.2 guard keeps ordinary providers and excludes plugin providers', static function () use ($createFixture, $assert): string {
    $r = $createFixture('http', false, false); $providers = $r['app']->make(PackageManifest::class)->providers();
    $assert(in_array(P04OrdinaryPackageProvider::class, $providers, true), 'Ordinary provider missing from manifest.');
    $assert(! in_array(P04FakePluginProvider::class, $providers, true), 'Plugin provider was put in Laravel manifest.');
    $assert(in_array('ordinary-register', $r['events'], true), 'Ordinary provider did not register.');
    return 'ordinary provider remains; plugin provider absent from PackageManifest';
});
$test('04 active identity-matched fake gets register then boot callbacks', static function () use ($createFixture, $assert): string {
    $r = $createFixture('http', false, false);
    $a = array_search('register:active', $r['calls'], true); $b = array_search('boot:active', $r['calls'], true);
    $assert($a !== false && $b !== false && $a < $b, 'Active callbacks missing or out of order.');
    return 'active callback order: register then boot';
});
$test('05 inactive, unknown, invalid, incompatible, dependency-invalid, stale generation/fence fail closed', static function () use ($createFixture, $assert): string {
    $r = $createFixture('http', false, false);
    foreach (['inactive', 'unknown', 'invalid', 'incompatible', 'dependency-invalid', 'stale-generation', 'stale-fence'] as $id) {
        $assert(in_array('reject:'.$id, $r['events'], true), 'Missing rejection for '.$id);
        $assert(! in_array('register:'.$id, $r['calls'], true), 'Rejected callback ran for '.$id);
    }
    return '7 fake negative snapshot cases; rejected callbacks were not invoked';
});
$test('06 safe mode and snapshot failure block plugins while Core boots', static function () use ($createFixture, $assert): string {
    foreach ([['safe' => true, 'failure' => false], ['safe' => false, 'failure' => true]] as $case) {
        P04BCHarness::$safeMode = $case['safe']; P04BCHarness::$snapshotFails = $case['failure'];
        $r = $createFixture('http', false, false);
        $assert($r['calls'] === [], 'Plugin callback ran in fail-closed mode.');
        $assert(in_array('core-boot', $r['events'], true), 'Core did not boot.');
    }
    P04BCHarness::$safeMode = false; P04BCHarness::$snapshotFails = false;
    return 'fake safe-mode and snapshot-failure cases preserved Core boot';
});
$test('07 boot failure does not leave a plugin route registered', static function () use ($createFixture, $assert, $routeExists): array {
    $r = $createFixture('http', false, false);
    $router = $r['app']->make('router');
    // Reproduce the original, uncontained registration pattern beside the staged one.
    $router->get('/p04-plugin/legacy-boot-fails', fn () => 'legacy-route');
    try { throw new RuntimeException('legacy fixture boot failure'); } catch (Throwable) {}
    $assert($routeExists($router, '/p04-plugin/legacy-boot-fails'), 'Original direct-registration failure did not reproduce.');
    $assert(in_array('plugin-failed:register-fails', $r['events'], true), 'Register exception not caught.');
    $assert(in_array('plugin-failed:boot-fails', $r['events'], true), 'Boot exception not caught.');
    $assert(in_array('boot:healthy-peer', $r['calls'], true), 'Healthy peer did not continue.');
    $assert(in_array('core-boot', $r['events'], true), 'Core boot did not continue.');
    $assert($routeExists($r['app']->make('router'), '/p04-plugin/healthy-peer'), 'Healthy peer route was incorrectly rolled back.');
    $assert(P04BCHarness::$externalEffects === 1, 'Non-router fake side effect changed unexpectedly; this check documents that arbitrary PHP effects are not rolled back.');
    if ($routeExists($router, '/p04-plugin/boot-fails')) {
        return ['status' => 'FAIL', 'detail' => 'Fake provider registered a route, then boot failed; the route remained in the Router. Per-plugin exception containment alone does not roll back entry-point side effects.'];
    }
    return ['status' => 'PASS', 'detail' => 'original direct registration left its route; staged failing-plugin route was removed; Core and healthy-peer routes remain; one non-router fake side effect remains'];
});
$test('08 cached and uncached Laravel config precedes the activation adapter', static function () use ($createFixture, $assert): string {
    foreach ([false, true] as $cached) {
        $r = $createFixture('http', $cached, false);
        $assert($r['app']->make('config_loaded_from_cache') === $cached, 'Unexpected Laravel config-cache flag.');
        $assert(array_search('activation-adapter', $r['events'], true) < array_search('runtime-boot', $r['events'], true), 'Adapter order incorrect.');
        $assert(P04BCHarness::$coreConfigAtRegister === 'baseline', 'Core provider did not observe baseline config during register.');
        $assert($r['app']->make('config')->get('p04.plugin_setting') === 'runtime-overlay', 'Runtime overlay was not available after adapter.');
    }
    return 'both config modes: Core register observed baseline; adapter overlay became visible only afterwards, too late for early provider reads';
});
$test('09 uncached routes include active fake route and omit inactive routes', static function () use ($createFixture, $assert, $routeExists): string {
    $r = $createFixture('http', false, false); $router = $r['app']->make('router'); $request = Illuminate\Http\Request::create('/p04-plugin/active', 'GET');
    $pluginResponse = $router->dispatch($request);
    $coreResponse = $router->dispatch(Illuminate\Http\Request::create('/p04-core', 'GET'));
    $assert($routeExists($router, '/p04-plugin/active'), 'Active fake route missing.');
    $assert(! $routeExists($router, '/p04-plugin/inactive'), 'Inactive route was registered.');
    $assert($pluginResponse->getStatusCode() === 200 && $pluginResponse->getContent() === 'plugin-ok', 'Active guarded plugin route did not dispatch.');
    $assert($coreResponse->getStatusCode() === 200 && $coreResponse->getContent() === 'core-ok', 'Core route was unavailable in uncached scenario.');
    return 'active guarded route dispatched; inactive route absent; Core route returned 200 in uncached scenario';
});
$test('10 cached plugin route checks activation snapshot before dispatch', static function () use ($createFixture, $assert, $routeExists): string {
    $original = P04BCHarness::$descriptors['active'];
    $scenarios = [
        'inactive' => static function (): void { P04BCHarness::$descriptors['active']['active'] = false; },
        'missing' => static function (): void { unset(P04BCHarness::$descriptors['active']); },
        'stale-generation' => static function (): void { P04BCHarness::$descriptors['active']['generation'] = 3; },
        'safe-mode' => static function (): void { P04BCHarness::$safeMode = true; },
        'snapshot-unavailable' => static function (): void { P04BCHarness::$snapshotFails = true; },
    ];
    try {
        foreach ($scenarios as $name => $configure) {
            P04BCHarness::$descriptors['active'] = $original;
            P04BCHarness::$safeMode = false;
            P04BCHarness::$snapshotFails = false;
            $r = $createFixture('http', false, true);
            $router = $r['app']->make('router');
            $assert($routeExists($router, '/p04-cached-core'), 'Cached Core route missing during '.$name.'.');
            $assert($routeExists($router, '/p04-plugin/active'), 'Fixture cached plugin route missing during '.$name.'.');
            $configure();
            $pluginResponse = $router->dispatch(Request::create('/p04-plugin/active', 'GET'));
            $assert($pluginResponse->getStatusCode() === 404 && $pluginResponse->getContent() === 'Plugin route unavailable', 'Cached plugin route executed or returned unexpected response during '.$name.'.');
            $coreResponse = $router->dispatch(Request::create('/p04-cached-core', 'GET'));
            $assert($coreResponse->getStatusCode() === 200 && $coreResponse->getContent() === 'cached-core-ok', 'Core cached route unavailable during '.$name.'.');
        }
    } finally {
        P04BCHarness::$descriptors['active'] = $original;
        P04BCHarness::$safeMode = false;
        P04BCHarness::$snapshotFails = false;
    }
    return 'cached guarded route returned 404 for inactive, missing, stale-generation, safe-mode, and unavailable snapshots; cached Core route returned 200 in every case';
});
$test('11 active cached guarded route remains callable', static function () use ($createFixture, $assert): string {
    $r = $createFixture('http', false, true); $router = $r['app']->make('router');
    $response = $router->dispatch(Request::create('/p04-plugin/active', 'GET'));
    $assert($response->getStatusCode() === 200 && $response->getContent() === 'stale-plugin-route', 'Active cached plugin route was blocked or changed unexpectedly.');
    return 'active fake activation snapshot allowed the cached guarded plugin route';
});
$test('12 untagged routes demonstrate the required registration-boundary limitation', static function () use ($createFixture, $assert): array {
    $r = $createFixture('http', false, true); $router = $r['app']->make('router');
    $route = $router->getRoutes()->match(Request::create('/p04-plugin/untagged', 'GET'));
    $assert(! in_array(P04PluginRouteGuard::class, $route->gatherMiddleware(), true), 'The synthetic untagged route unexpectedly has the guard.');
    P04BCHarness::$descriptors['active']['active'] = false;
    $response = $router->dispatch(Request::create('/p04-plugin/untagged', 'GET'));
    if ($response->getStatusCode() === 200) {
        return ['status' => 'LIMITATION', 'detail' => 'An untagged route in a stale artifact bypasses the guard. Safe route support therefore requires a Core-owned registration capability that tags every plugin route; arbitrary provider access to the host Router is not safe.'];
    }
    return ['status' => 'FAIL', 'detail' => 'The untagged-route limitation fixture did not reproduce as expected.'];
});

$passed = count(array_filter($tests, static fn (array $t): bool => $t['status'] === 'PASS'));
$failed = count(array_filter($tests, static fn (array $t): bool => $t['status'] === 'FAIL'));
foreach ($tests as $t) {
    fwrite(STDOUT, $t['status'].' '.$t['name'].' | '.$t['detail'].PHP_EOL);
}
fwrite(STDOUT, sprintf("RESULT %d PASS, %d FAIL, %d total prototype checks\n", $passed, $failed, count($tests)));
exit($failed === 0 ? 0 : 1);
