<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

$root = dirname(__DIR__, 4);
require $root.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

final class P04BoundaryContext
{
    public ?string $pluginId = null;
    public ?int $generation = null;
    public bool $coreRegistration = false;
    public bool $apiPermit = false;
    public bool $cacheLoadPermit = false;
    public bool $internalRestorePermit = false;
    public bool $safeMode = false;
    public bool $snapshotUnavailable = false;
    public array $activation = [];
}

final class P04OwnershipRegistry
{
    public array $owners = [];

    public static function key(Route $route): string
    {
        $methods = $route->methods();
        sort($methods);
        return hash('sha256', implode('|', $methods).'|'.$route->uri().'|'.$route->getActionName());
    }

    public function record(Route $route, string $kind, ?string $pluginId, ?int $generation): void
    {
        $this->owners[self::key($route)] = [
            'kind' => $kind,
            'plugin_id' => $pluginId,
            'generation' => $generation,
        ];
    }
}

final class P04BoundaryRouter extends Router
{
    public function __construct(Dispatcher $events, Container $container, private readonly P04BoundaryContext $context, private readonly P04OwnershipRegistry $ownership)
    {
        parent::__construct($events, $container);
    }

    public function addRoute($methods, $uri, $action)
    {
        $pluginScope = $this->context->pluginId !== null;
        if (($pluginScope && ! $this->context->apiPermit) || (! $pluginScope && ! $this->context->coreRegistration)) {
            throw new LogicException('Route registration must use the Core-owned P-04 registrar.');
        }

        $route = parent::addRoute($methods, $uri, $action);
        if ($pluginScope) {
            // Ownership comes from the scoped trusted context and overwrites caller defaults.
            $route->defaults('_p04_plugin_id', $this->context->pluginId);
            $route->defaults('_p04_generation', $this->context->generation);
            $this->ownership->record($route, 'plugin', $this->context->pluginId, $this->context->generation);
        } else {
            $route->defaults('_p04_core_route', true);
            $this->ownership->record($route, 'core', null, null);
        }
        return $route;
    }

    public function setRoutes(RouteCollection $routes)
    {
        if ($this->context->pluginId !== null || (! $this->context->coreRegistration && ! $this->context->cacheLoadPermit && ! $this->context->internalRestorePermit)) {
            throw new LogicException('Plugins cannot replace the host route collection.');
        }
        parent::setRoutes($routes);
    }

    public function dispatchToRoute(Request $request)
    {
        $route = $this->findRoute($request);
        $owner = $this->ownership->owners[P04OwnershipRegistry::key($route)] ?? null;
        if ($owner === null) {
            return new Response('Route ownership is unavailable', 404);
        }
        if ($owner['kind'] === 'core') {
            return $this->runRoute($request, $route);
        }

        $metadataMatches = ($route->defaults['_p04_plugin_id'] ?? null) === $owner['plugin_id']
            && ($route->defaults['_p04_generation'] ?? null) === $owner['generation'];
        $activation = $owner['plugin_id'] !== null ? ($this->context->activation[$owner['plugin_id']] ?? null) : null;
        $allowed = ! $this->context->safeMode
            && ! $this->context->snapshotUnavailable
            && $metadataMatches
            && $activation !== null
            && $activation['identity_matches']
            && $activation['active']
            && $activation['generation'] === $owner['generation'];

        return $allowed
            ? $this->runRoute($request, $route)
            : new Response('Plugin route unavailable', 404);
    }
}

final class P04OwnedRegistrar
{
    public function __construct(private readonly P04BoundaryRouter $router, private readonly P04BoundaryContext $context) {}

    public function get(string $uri, mixed $action): Route
    {
        if ($this->context->pluginId !== null) {
            $state = $this->context->activation[$this->context->pluginId] ?? null;
            if ($state === null || ! $state['active'] || ! $state['identity_matches'] || $state['generation'] !== $this->context->generation) {
                throw new LogicException('Plugin activation is not valid for route registration.');
            }
        }
        $this->context->apiPermit = true;
        try {
            return $this->router->get($uri, $action);
        } finally {
            $this->context->apiPermit = false;
        }
    }
}

final class P04BoundaryHarness
{
    public static array $results = [];
    public static array $lifecycle = [];
    public static int $handlerCalls = 0;
    public static int $globalEffects = 0;

    public static function router(?Application $app = null): array
    {
        $app ??= new Application(sys_get_temp_dir());
        Container::setInstance($app);
        $context = new P04BoundaryContext;
        $ownership = new P04OwnershipRegistry;
        $events = new Dispatcher($app);
        $app->instance('events', $events);
        $router = new P04BoundaryRouter($events, $app, $context, $ownership);
        $app->instance('router', $router);
        RouteFacade::swap($router);
        return [$app, $context, $ownership, $router, new P04OwnedRegistrar($router, $context)];
    }

}

final class P04FixtureProvider
{
    public function register(): void
    {
        RouteFacade::get('/p04/direct-facade-register', fn () => 'bypassed');
    }

    public function boot(P04OwnedRegistrar $api): void
    {
        $api->get('/p04/plugin-api-route', static function () {
            P04BoundaryHarness::$handlerCalls++;
            return 'plugin-api-ok';
        });
        app('router')->get('/p04/direct-router-boot', fn () => 'bypassed');
    }
}

final class P04LifecycleProbeProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterBootstrapping(RegisterProviders::class, static function (): void {
            P04BoundaryHarness::$lifecycle[] = 'activation-adapter';
        });
    }

    public function boot(): void
    {
        P04BoundaryHarness::$lifecycle[] = 'core-provider-boot';
        $this->commands([P04BoundarySentinelCommand::class]);
    }
}

final class P04BoundarySentinelCommand extends Command
{
    protected $signature = 'p04:boundary-sentinel';
    protected $description = 'Isolated registration boundary command';
    public function handle(): int
    {
        P04BoundaryHarness::$lifecycle[] = 'console-dispatch';
        return self::SUCCESS;
    }
}

$assert = static function (bool $condition, string $message): void {
    if (! $condition) { throw new RuntimeException($message); }
};
$results = [];
$test = static function (string $name, callable $callback) use (&$results, $assert): void {
    try {
        $detail = $callback($assert);
        $results[] = ['name' => $name, 'status' => 'PASS', 'detail' => (string) $detail];
    } catch (Throwable $e) {
        $results[] = ['name' => $name, 'status' => 'FAIL', 'detail' => $e::class.': '.$e->getMessage()];
    }
};

$test('01 direct Route facade call is rejected during plugin provider scope', static function ($assert): string {
    [$app, $context, $ownership, $router, $api] = P04BoundaryHarness::router();
    $context->activation['fixture/plugin-a'] = ['active' => true, 'identity_matches' => true, 'generation' => 7];
    $context->pluginId = 'fixture/plugin-a'; $context->generation = 7;
    try { (new P04FixtureProvider)->register(); throw new RuntimeException('Facade bypass was accepted.'); }
    catch (LogicException $e) { $assert(str_contains($e->getMessage(), 'Core-owned'), 'Unexpected denial reason.'); }
    $assert($router->getRoutes()->getRoutes() === [], 'Rejected facade call left a route behind.');
    return 'Route facade resolves to boundary router; direct registration denied, route count remains zero';
});

$test('02 direct router call is rejected during plugin provider and boot scopes', static function ($assert): string {
    [$app, $context, $ownership, $router, $api] = P04BoundaryHarness::router();
    $context->activation['fixture/plugin-a'] = ['active' => true, 'identity_matches' => true, 'generation' => 7];
    $context->pluginId = 'fixture/plugin-a'; $context->generation = 7;
    foreach ([static fn () => $router->get('/p04/direct-instance-register', fn () => 'bad'), static fn () => $router->addRoute('GET', '/p04/direct-instance-boot', fn () => 'bad')] as $attempt) {
        try { $attempt(); throw new RuntimeException('Direct Router bypass was accepted.'); }
        catch (LogicException) {}
    }
    $assert($router->getRoutes()->getRoutes() === [], 'Rejected direct Router calls left routes behind.');
    return 'direct get/addRoute attempts rejected during provider and boot callback scope';
});

$test('03 Core-owned API tags identity from trusted context and caller metadata cannot forge it', static function ($assert): string {
    [$app, $context, $ownership, $router, $api] = P04BoundaryHarness::router();
    $context->activation['fixture/plugin-a'] = ['active' => true, 'identity_matches' => true, 'generation' => 7];
    $context->pluginId = 'fixture/plugin-a'; $context->generation = 7;
    $route = $api->get('/p04/plugin-api-route', ['uses' => static fn () => 'ok', 'defaults' => ['_p04_plugin_id' => 'forged/plugin']]);
    $key = P04OwnershipRegistry::key($route);
    $owner = $ownership->owners[$key] ?? null;
    $assert(($route->defaults['_p04_plugin_id'] ?? null) === 'fixture/plugin-a', 'Caller-supplied plugin ID was not overwritten.');
    $assert(($owner['plugin_id'] ?? null) === 'fixture/plugin-a' && ($owner['generation'] ?? null) === 7, 'Trusted route ownership was not recorded.');
    return 'registrar has no caller-supplied owner argument; trusted ID and generation replace forged defaults';
});

$test('04 provider register and boot direct attempts fail while Core API route succeeds', static function ($assert): string {
    [$app, $context, $ownership, $router, $api] = P04BoundaryHarness::router();
    $context->activation['fixture/plugin-a'] = ['active' => true, 'identity_matches' => true, 'generation' => 7];
    $context->pluginId = 'fixture/plugin-a'; $context->generation = 7;
    try { (new P04FixtureProvider)->register(); throw new RuntimeException('Provider direct route was accepted.'); } catch (LogicException) {}
    try { (new P04FixtureProvider)->boot($api); throw new RuntimeException('Boot direct route was accepted.'); } catch (LogicException) {}
    $route = $router->getRoutes()->getByAction('Closure');
    $assert(count($router->getRoutes()->getRoutes()) === 1, 'A direct route survived or API route was missing.');
    $only = array_values($router->getRoutes()->getRoutes())[0];
    $assert(($only->defaults['_p04_plugin_id'] ?? null) === 'fixture/plugin-a', 'API route is not identity-tagged.');
    return 'provider/boot bypass attempts rejected; API registration retained exactly one route tagged to trusted plugin';
});

$test('05 unscoped late registration and host route-collection replacement are rejected', static function ($assert): string {
    [$app, $context, $ownership, $router, $api] = P04BoundaryHarness::router();
    foreach ([static fn () => $router->get('/p04/late-route', fn () => 'bad'), static fn () => $router->setRoutes(new RouteCollection)] as $attempt) {
        try { $attempt(); throw new RuntimeException('Unscoped mutation was accepted.'); } catch (LogicException) {}
    }
    $assert($router->getRoutes()->getRoutes() === [], 'Unscoped mutation changed the host route set.');
    return 'strict prototype rejects delayed/unscoped addRoute and route-collection replacement';
});

$test('06 failed plugin boot restores route registry but arbitrary side effects remain', static function ($assert): string {
    [$app, $context, $ownership, $router, $api] = P04BoundaryHarness::router();
    $context->activation['fixture/plugin-a'] = ['active' => true, 'identity_matches' => true, 'generation' => 7];
    $core = new P04OwnedRegistrar($router, $context);
    $context->coreRegistration = true; $core->get('/p04/core', fn () => 'core-ok'); $context->coreRegistration = false;
    $baselineRoutes = $router->getRoutes(); $baselineOwners = $ownership->owners;
    $candidate = new RouteCollection;
    foreach ($baselineRoutes->getRoutes() as $route) { $candidate->add(clone $route); }
    $context->internalRestorePermit = true;
    $router->setRoutes($candidate);
    $context->internalRestorePermit = false;
    $context->pluginId = 'fixture/plugin-a'; $context->generation = 7;
    try {
        $api->get('/p04/failing-plugin', fn () => 'must-not-run');
        $app->instance('p04.failed-plugin-side-effect', true);
        P04BoundaryHarness::$globalEffects++;
        $app->make('events')->listen('p04.side-effect', static function (): void { P04BoundaryHarness::$globalEffects++; });
        throw new RuntimeException('simulated plugin boot exception');
    } catch (Throwable) {
        $context->pluginId = null; $context->generation = null;
        $context->internalRestorePermit = true;
        $router->setRoutes($baselineRoutes); $ownership->owners = $baselineOwners;
        $context->internalRestorePermit = false;
    }
    $coreResponse = $router->dispatch(Request::create('/p04/core', 'GET'));
    $assert(count($router->getRoutes()->getRoutes()) === 1, 'Failed plugin route was not discarded.');
    $assert($coreResponse->getStatusCode() === 200, 'Core route did not survive plugin failure.');
    $assert($app->bound('p04.failed-plugin-side-effect') && P04BoundaryHarness::$globalEffects > 0, 'Fake arbitrary side effects did not persist as expected.');
    $app->make('events')->dispatch('p04.side-effect');
    $assert(P04BoundaryHarness::$globalEffects === 2, 'Event listener side effect was unexpectedly rolled back.');
    return 'route mutation rolled back; Core still returns 200; container/global/event-listener effects remain';
});

$test('07 trusted Core routes work without plugin activation state', static function ($assert): string {
    [$app, $context, $ownership, $router, $api] = P04BoundaryHarness::router();
    $context->coreRegistration = true;
    $router->get('/p04/core-only', fn () => 'core-only-ok');
    $context->coreRegistration = false;
    $context->safeMode = true; $context->snapshotUnavailable = true;
    $response = $router->dispatch(Request::create('/p04/core-only', 'GET'));
    $assert($response->getStatusCode() === 200 && $response->getContent() === 'core-only-ok', 'Core route incorrectly depended on plugin state.');
    return 'Core ownership record allows Core route while plugin safe mode and snapshot failure are active';
});

$test('08 cached route rejects inactive, stale, safe-mode, unavailable, and missing snapshots', static function ($assert): string {
    [$app, $context, $ownership, $router, $api] = P04BoundaryHarness::router();
    $context->activation['fixture/plugin-a'] = ['active' => true, 'identity_matches' => true, 'generation' => 7];
    $context->pluginId = 'fixture/plugin-a'; $context->generation = 7;
    $api->get('/p04/cached-plugin', static function () { P04BoundaryHarness::$handlerCalls++; return 'plugin-run'; });
    $cachedRoutes = $router->getRoutes(); $cachedOwnership = $ownership->owners;
    $context->pluginId = null; $context->generation = null;
    $scenarios = [
        'inactive' => static function () use ($context): void { $context->activation['fixture/plugin-a']['active'] = false; },
        'stale-generation' => static function () use ($context): void { $context->activation['fixture/plugin-a'] = ['active' => true, 'identity_matches' => true, 'generation' => 8]; },
        'safe-mode' => static function () use ($context): void { $context->safeMode = true; },
        'snapshot-unavailable' => static function () use ($context): void { $context->snapshotUnavailable = true; },
        'missing' => static function () use ($context): void { unset($context->activation['fixture/plugin-a']); },
    ];
    foreach ($scenarios as $name => $configure) {
        $fresh = new P04OwnershipRegistry; $fresh->owners = $cachedOwnership;
        $cachedRouter = new P04BoundaryRouter(new Dispatcher($app), $app, $context, $fresh);
        $context->cacheLoadPermit = true;
        $cachedRouter->setRoutes($cachedRoutes);
        $context->cacheLoadPermit = false;
        $context->activation['fixture/plugin-a'] = ['active' => true, 'identity_matches' => true, 'generation' => 7];
        $context->safeMode = false; $context->snapshotUnavailable = false;
        $configure();
        $before = P04BoundaryHarness::$handlerCalls;
        $response = $cachedRouter->dispatch(Request::create('/p04/cached-plugin', 'GET'));
        $assert($response->getStatusCode() === 404, 'Cached route was not rejected for '.$name.'.');
        $assert(P04BoundaryHarness::$handlerCalls === $before, 'Plugin route handler ran for '.$name.'.');
    }
    return 'synthetic cached route denied for inactive, stale generation, safe mode, unavailable snapshot, and missing activation; handler count stayed unchanged';
});

$test('09 cached route with missing or mismatched trusted identity fails closed', static function ($assert): string {
    [$app, $context, $ownership, $router, $api] = P04BoundaryHarness::router();
    $context->activation['fixture/plugin-a'] = ['active' => true, 'identity_matches' => true, 'generation' => 7];
    $context->activation['forged/plugin'] = ['active' => true, 'identity_matches' => true, 'generation' => 7];
    $context->pluginId = 'fixture/plugin-a'; $context->generation = 7;
    $tagged = $api->get('/p04/mismatched-owner', fn () => 'must-not-run');
    $context->pluginId = null; $context->generation = null;
    $tagged->defaults('_p04_plugin_id', 'forged/plugin');
    $response = $router->dispatch(Request::create('/p04/mismatched-owner', 'GET'));
    $assert($response->getStatusCode() === 404, 'Forged/mismatched route owner was accepted.');

    $rawRoutes = new RouteCollection;
    $rawRoutes->add(new Route('GET', '/p04/missing-owner', ['uses' => fn () => 'must-not-run']));
    $context->cacheLoadPermit = true;
    $router->setRoutes($rawRoutes);
    $context->cacheLoadPermit = false;
    $response = $router->dispatch(Request::create('/p04/missing-owner', 'GET'));
    $assert($response->getStatusCode() === 404, 'Route absent from the trusted owner manifest was accepted.');
    return 'route metadata forged to another plugin and route absent from trusted owner manifest both returned 404';
});

$test('10 direct RouteCollection mutation cannot create an executable unowned route', static function ($assert): string {
    [$app, $context, $ownership, $router, $api] = P04BoundaryHarness::router();
    $context->activation['fixture/plugin-a'] = ['active' => true, 'identity_matches' => true, 'generation' => 7];
    $context->pluginId = 'fixture/plugin-a'; $context->generation = 7;
    $raw = new Route('GET', '/p04/collection-bypass', static function () { P04BoundaryHarness::$handlerCalls++; return 'bypassed'; });
    $router->getRoutes()->add($raw);
    $context->pluginId = null; $context->generation = null;
    $before = P04BoundaryHarness::$handlerCalls;
    $response = $router->dispatch(Request::create('/p04/collection-bypass', 'GET'));
    $assert($response->getStatusCode() === 404 && P04BoundaryHarness::$handlerCalls === $before, 'Unowned collection-inserted route executed.');
    return 'direct RouteCollection::add bypassed addRoute interception but had no Core ownership record; dispatcher returned 404 without running handler';
});

$test('11 actual Laravel HTTP and Console kernels preserve adapter callback order', static function ($assert) use ($root): string {
    $base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'phase17-p04-boundary-life-'.bin2hex(random_bytes(6));
    foreach (['bootstrap/cache', 'vendor/composer', 'config', 'routes'] as $dir) { mkdir($base.DIRECTORY_SEPARATOR.$dir, 0777, true); }
    file_put_contents($base.DIRECTORY_SEPARATOR.'composer.json', '{"name":"fixture/host","extra":{"laravel":{"dont-discover":[]}}}');
    file_put_contents($base.DIRECTORY_SEPARATOR.'vendor/composer/installed.json', '{"packages":[]}');
    file_put_contents($base.DIRECTORY_SEPARATOR.'config/app.php', '<?php return '.var_export(['name'=>'Fixture','env'=>'testing','debug'=>false,'url'=>'http://localhost','timezone'=>'UTC','key'=>'base64:'.base64_encode(str_repeat('q',32)),'cipher'=>'AES-256-CBC','aliases'=>[]], true).';');
    file_put_contents($base.DIRECTORY_SEPARATOR.'routes/web.php', '<?php \\Illuminate\\Support\\Facades\\Route::get("/p04-lifecycle-core", fn () => "core-http-ok");');
    P04BoundaryHarness::$lifecycle = [];
    $builder = Application::configure(basePath: $base)->withKernels()->withMiddleware()->withProviders([P04LifecycleProbeProvider::class], false)->withExceptions();
    $builder->withRouting(using: static function () use ($base): void { require $base.DIRECTORY_SEPARATOR.'routes/web.php'; });
    $http = $builder->create();
    $httpKernel = $http->make(HttpKernel::class); $httpKernel->bootstrap();
    $httpResponse = $http->make('router')->dispatch(Request::create('/p04-lifecycle-core', 'GET'));
    $assert($httpResponse->getStatusCode() === 200 && $httpResponse->getContent() === 'core-http-ok', 'HTTP Core route failed.');
    $httpAdapter = array_search('activation-adapter', P04BoundaryHarness::$lifecycle, true);
    $httpBoot = array_search('core-provider-boot', P04BoundaryHarness::$lifecycle, true);
    $assert($httpAdapter !== false && $httpBoot !== false && $httpAdapter < $httpBoot, 'HTTP adapter callback ordering failed.');

    P04BoundaryHarness::$lifecycle = [];
    $console = Application::configure(basePath: $base)->withKernels()->withMiddleware()->withProviders([P04LifecycleProbeProvider::class], false)->withExceptions()->create();
    $consoleStatus = $console->make(ConsoleKernel::class)->call('p04:boundary-sentinel');
    $adapter = array_search('activation-adapter', P04BoundaryHarness::$lifecycle, true);
    $boot = array_search('core-provider-boot', P04BoundaryHarness::$lifecycle, true);
    $dispatch = array_search('console-dispatch', P04BoundaryHarness::$lifecycle, true);
    $assert($consoleStatus === 0 && $adapter !== false && $boot !== false && $dispatch !== false && $adapter < $boot && $boot < $dispatch, 'Console adapter/boot/dispatch order failed.');
    return 'actual HTTP kernel: adapter before Core provider boot and route dispatch; actual Console kernel: adapter before provider boot and sentinel command; no DB connection';
});

$passed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));
$failed = count($results) - $passed;
foreach ($results as $result) { fwrite(STDOUT, $result['status'].' '.$result['name'].' | '.$result['detail'].PHP_EOL); }
fwrite(STDOUT, sprintf("RESULT %d PASS, %d FAIL, %d total prototype checks\n", $passed, $failed, count($results)));
exit($failed === 0 ? 0 : 1);
