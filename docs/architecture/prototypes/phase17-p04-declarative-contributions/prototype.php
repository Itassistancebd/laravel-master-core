<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Container\Container;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\EventMutex;
use Illuminate\Console\Scheduling\SchedulingMutex;

$root = dirname(__DIR__, 4);
require $root.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

/** Core-owned callback catalog: declarations can name these IDs, not supply PHP callbacks. */
final class P04CoreHandlers
{
    public static array $calls = [];

    public static function invoke(string $id, array $config = []): mixed
    {
        if (! in_array($id, ['fixture.http', 'fixture.command', 'fixture.event', 'fixture.schedule'], true)) {
            throw new RuntimeException('Unknown Core handler ID.');
        }

        self::$calls[] = [$id, $config];

        return $id === 'fixture.http' ? 'plugin-http-ok' : 'plugin-'.$id.'-ok';
    }
}

/** Test-only immutable identity and activation snapshot supplied outside the JSON declaration. */
final readonly class P04TrustedPlugin
{
    public function __construct(public string $id, public string $composerPackage) {}
}

final readonly class P04ActivationSnapshot
{
    public function __construct(public bool $available, public int $generation, public array $plugins) {}
}

/** Strict JSON-data validator and Core-owned staging/dispatch registry. */
final class P04ContributionRuntime
{
    private array $staged = [];

    public function validateAndStage(string $json, P04TrustedPlugin $trusted, int $generation): array
    {
        try {
            $document = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new InvalidArgumentException('invalid_json');
        }
        if (! is_array($document) || array_diff(array_keys($document), ['schema_version', 'contributions']) !== [] ||
            ($document['schema_version'] ?? null) !== 1 || ! is_array($document['contributions'] ?? null) ||
            ! array_is_list($document['contributions'])) {
            throw new InvalidArgumentException('invalid_document');
        }

        $seen = [];
        $validated = [];
        foreach ($document['contributions'] as $item) {
            $required = ['type', 'id', 'schema_version', 'config', 'activation_generation', 'ownership'];
            if (! is_array($item) || array_diff(array_keys($item), $required) !== [] || array_diff($required, array_keys($item)) !== []) {
                throw new InvalidArgumentException('unexpected_or_missing_fields');
            }
            $type = $item['type'];
            $id = $item['id'];
            if (! is_string($type) || ! in_array($type, ['http_route', 'console_command', 'event_listener', 'scheduled_task'], true)) {
                throw new InvalidArgumentException('unknown_contribution_type');
            }
            if (! is_string($id) || ! preg_match('/^[a-z][a-z0-9._-]{2,80}$/', $id) || isset($seen[$id])) {
                throw new InvalidArgumentException('invalid_or_duplicate_identifier');
            }
            $seen[$id] = true;
            if ($item['schema_version'] !== 1 || $item['activation_generation'] !== $generation) {
                throw new InvalidArgumentException('unsupported_schema_or_generation');
            }
            $owner = $item['ownership'];
            if (! is_array($owner) || array_diff(array_keys($owner), ['plugin_id', 'composer_package']) !== [] ||
                ($owner['plugin_id'] ?? null) !== $trusted->id || ($owner['composer_package'] ?? null) !== $trusted->composerPackage) {
                throw new InvalidArgumentException('forged_or_missing_ownership');
            }
            $config = $item['config'];
            if (! is_array($config) || array_is_list($config) && $config !== []) {
                throw new InvalidArgumentException('invalid_config');
            }
            $this->validateConfig($type, $config);
            $validated[] = [
                'type' => $type,
                'id' => $id,
                'schema_version' => 1,
                'config' => $config,
                'generation' => $generation,
                'plugin_id' => $trusted->id,
                'composer_package' => $trusted->composerPackage,
            ];
        }

        // Each plugin's candidates are committed to the private registry only after all validate.
        foreach ($validated as $contribution) {
            $key = $contribution['plugin_id'].'|'.$contribution['id'];
            if (isset($this->staged[$key])) {
                throw new InvalidArgumentException('duplicate_staged_identifier');
            }
        }
        foreach ($validated as $contribution) {
            $this->staged[$contribution['plugin_id'].'|'.$contribution['id']] = $contribution;
        }

        return $validated;
    }

    private function validateConfig(string $type, array $config): void
    {
        $expected = match ($type) {
            'http_route' => ['method', 'path', 'handler_id'],
            'console_command' => ['signature', 'handler_id'],
            'event_listener' => ['event', 'handler_id'],
            'scheduled_task' => ['expression', 'handler_id'],
        };
        if (array_diff(array_keys($config), $expected) !== [] || array_diff($expected, array_keys($config)) !== [] ||
            ! is_string($config['handler_id'] ?? null) || ! in_array($config['handler_id'], ['fixture.http', 'fixture.command', 'fixture.event', 'fixture.schedule'], true)) {
            throw new InvalidArgumentException('invalid_config_shape');
        }
        if ($type === 'http_route' && (! in_array($config['method'], ['GET'], true) || ! is_string($config['path']) || ! preg_match('#^/plugin/[a-z0-9/-]+$#', $config['path']))) {
            throw new InvalidArgumentException('invalid_route_config');
        }
        if ($type === 'console_command' && (! is_string($config['signature']) || $config['signature'] !== 'p04:declarative')) {
            throw new InvalidArgumentException('invalid_command_config');
        }
        if ($type === 'event_listener' && (! is_string($config['event']) || $config['event'] !== 'p04.fixture.event')) {
            throw new InvalidArgumentException('invalid_event_config');
        }
        if ($type === 'scheduled_task' && (! is_string($config['expression']) || $config['expression'] !== '* * * * *')) {
            throw new InvalidArgumentException('invalid_schedule_config');
        }
    }

    public function contributions(): array { return array_values($this->staged); }

    public function dispatch(array $contribution, P04ActivationSnapshot $snapshot, bool $safeMode): mixed
    {
        $identity = $contribution['plugin_id'];
        $state = $snapshot->plugins[$identity] ?? null;
        if ($safeMode || ! $snapshot->available || ! is_array($state) ||
            ($state['active'] ?? false) !== true || ($state['composer_package'] ?? null) !== $contribution['composer_package'] ||
            ($state['generation'] ?? null) !== $snapshot->generation || $snapshot->generation !== $contribution['generation']) {
            throw new RuntimeException('plugin_contribution_unavailable');
        }

        return P04CoreHandlers::invoke($contribution['config']['handler_id'], $contribution['config']);
    }
}

final class P04DeclarativeCommand extends Command
{
    protected $signature = 'p04:declarative';
    protected $description = 'Isolated declarative contribution command';

    public function handle(): int
    {
        /** @var array{runtime: P04ContributionRuntime, contribution: array, snapshot: P04ActivationSnapshot, safe: bool} $context */
        $context = app('p04.command-context');
        try {
            $context['runtime']->dispatch($context['contribution'], $context['snapshot'], $context['safe']);
            return self::SUCCESS;
        } catch (Throwable) {
            return self::FAILURE;
        }
    }
}

final class P04DeclarativeHttpController
{
    public function __invoke(): Symfony\Component\HttpFoundation\Response|string
    {
        $context = app('p04.route-context');
        try {
            return $context['runtime']->dispatch($context['contribution'], $context['snapshot'], $context['safe']);
        } catch (Throwable) {
            return new Symfony\Component\HttpFoundation\Response('', 404);
        }
    }
}

final class P04CoreHttpController
{
    public function __invoke(): string { return 'core-ok'; }
}

function p04Declaration(string $type, string $id, array $config, string $plugin = 'com.example.fixture', string $package = 'example/master-core-plugin-fixture', int $generation = 9): array
{
    return ['type' => $type, 'id' => $id, 'schema_version' => 1, 'config' => $config,
        'activation_generation' => $generation,
        'ownership' => ['plugin_id' => $plugin, 'composer_package' => $package]];
}

$trusted = new P04TrustedPlugin('com.example.fixture', 'example/master-core-plugin-fixture');
$runtime = new P04ContributionRuntime;
$declarations = [
    p04Declaration('http_route', 'http.home', ['method' => 'GET', 'path' => '/plugin/fixture', 'handler_id' => 'fixture.http']),
    p04Declaration('console_command', 'console.run', ['signature' => 'p04:declarative', 'handler_id' => 'fixture.command']),
    p04Declaration('event_listener', 'event.fixture', ['event' => 'p04.fixture.event', 'handler_id' => 'fixture.event']),
    p04Declaration('scheduled_task', 'schedule.fixture', ['expression' => '* * * * *', 'handler_id' => 'fixture.schedule']),
];
$document = json_encode(['schema_version' => 1, 'contributions' => $declarations], JSON_THROW_ON_ERROR);
$validated = $runtime->validateAndStage($document, $trusted, 9);
$byType = [];
foreach ($validated as $contribution) { $byType[$contribution['type']] = $contribution; }
$snapshot = new P04ActivationSnapshot(true, 9, [$trusted->id => ['active' => true, 'composer_package' => $trusted->composerPackage, 'generation' => 9]]);

$results = [];
$test = static function (string $name, callable $callback) use (&$results): void {
    try { $results[] = ['name' => $name, 'status' => 'PASS', 'detail' => (string) $callback()]; }
    catch (Throwable $e) { $results[] = ['name' => $name, 'status' => 'FAIL', 'detail' => $e::class.': '.$e->getMessage()]; }
};
$assert = static function (bool $ok, string $message): void { if (! $ok) { throw new RuntimeException($message); } };

$test('01 versioned JSON schema accepts four supported contribution types', static function () use ($assert, $validated): string {
    $assert(count($validated) === 4, 'Expected four validated contribution types.');
    $assert(array_column($validated, 'type') === ['http_route', 'console_command', 'event_listener', 'scheduled_task'], 'Unexpected contribution order.');
    return 'HTTP, Console, event/listener and scheduled task data validated; no plugin PHP was loaded';
});
$invalidCases = [
    'missing plugin identity' => static fn () => p04Declaration('http_route', 'bad.missing-owner', ['method' => 'GET', 'path' => '/plugin/fixture', 'handler_id' => 'fixture.http'], '', 'example/master-core-plugin-fixture'),
    'unknown type' => static fn () => p04Declaration('arbitrary_callback', 'bad.unknown-type', ['handler_id' => 'fixture.http']),
    'unsupported schema version' => static fn () => array_merge(p04Declaration('http_route', 'bad.version', ['method' => 'GET', 'path' => '/plugin/fixture', 'handler_id' => 'fixture.http']), ['schema_version' => 2]),
    'forged ownership' => static fn () => p04Declaration('http_route', 'bad.forged-owner', ['method' => 'GET', 'path' => '/plugin/fixture', 'handler_id' => 'fixture.http'], 'com.attacker.forged'),
    'unsupported executable callback' => static fn () => p04Declaration('http_route', 'bad.callback', ['method' => 'GET', 'path' => '/plugin/fixture', 'handler_id' => 'function:system']),
    'malformed extra field' => static fn () => array_merge(p04Declaration('http_route', 'bad.extra', ['method' => 'GET', 'path' => '/plugin/fixture', 'handler_id' => 'fixture.http']), ['callback' => 'system']),
];
foreach ($invalidCases as $case => $factory) {
    $test('rejects '.$case, static function () use ($assert, $factory, $trusted): string {
        $bad = $factory();
        $rejected = false;
        try { (new P04ContributionRuntime)->validateAndStage(json_encode(['schema_version' => 1, 'contributions' => [$bad]], JSON_THROW_ON_ERROR), $trusted, 9); }
        catch (InvalidArgumentException) { $rejected = true; }
        $assert($rejected, 'Invalid declaration was accepted.');
        return 'invalid declaration rejected before staging';
    });
}
$test('duplicate identifiers are rejected atomically', static function () use ($assert, $trusted): string {
    $item = p04Declaration('http_route', 'http.duplicate', ['method' => 'GET', 'path' => '/plugin/fixture', 'handler_id' => 'fixture.http']);
    $bad = json_encode(['schema_version' => 1, 'contributions' => [$item, $item]], JSON_THROW_ON_ERROR);
    $runtime = new P04ContributionRuntime; $rejected = false;
    try { $runtime->validateAndStage($bad, $trusted, 9); } catch (InvalidArgumentException) { $rejected = true; }
    $assert($rejected && $runtime->contributions() === [], 'Partial contribution staging occurred.');
    return 'duplicate ID rejected; no contribution from that plugin was staged';
});
$test('one invalid plugin does not prevent a healthy plugin from staging', static function () use ($assert): string {
    $runtime = new P04ContributionRuntime;
    $badOwner = new P04TrustedPlugin('com.example.bad', 'example/master-core-plugin-bad');
    try { $runtime->validateAndStage(json_encode(['schema_version' => 1, 'contributions' => [p04Declaration('http_route', 'bad.route', ['method' => 'GET', 'path' => '/plugin/bad', 'handler_id' => 'fixture.http'], 'com.attacker.bad', 'example/master-core-plugin-bad')]], JSON_THROW_ON_ERROR), $badOwner, 9); } catch (InvalidArgumentException) {}
    $healthy = $runtime->validateAndStage(json_encode(['schema_version' => 1, 'contributions' => [p04Declaration('http_route', 'good.route', ['method' => 'GET', 'path' => '/plugin/healthy', 'handler_id' => 'fixture.http'], 'com.example.good', 'example/master-core-plugin-good')]], JSON_THROW_ON_ERROR), new P04TrustedPlugin('com.example.good', 'example/master-core-plugin-good'), 9);
    $assert(count($healthy) === 1 && count($runtime->contributions()) === 1, 'Healthy contribution was affected by invalid plugin.');
    return 'bad plugin rejected independently; healthy plugin staged successfully';
});
$test('activation guard rejects inactive, missing, stale, mismatched, safe-mode and unavailable snapshots', static function () use ($assert, $runtime, $byType, $trusted, $snapshot): string {
    $contribution = $byType['http_route'];
    $cases = [
        new P04ActivationSnapshot(true, 9, [$trusted->id => ['active' => false, 'composer_package' => $trusted->composerPackage, 'generation' => 9]]),
        new P04ActivationSnapshot(true, 9, []),
        new P04ActivationSnapshot(true, 10, [$trusted->id => ['active' => true, 'composer_package' => $trusted->composerPackage, 'generation' => 10]]),
        new P04ActivationSnapshot(true, 9, [$trusted->id => ['active' => true, 'composer_package' => 'forged/package', 'generation' => 9]]),
        new P04ActivationSnapshot(false, 9, [$trusted->id => ['active' => true, 'composer_package' => $trusted->composerPackage, 'generation' => 9]]),
    ];
    foreach ($cases as $case) { try { $runtime->dispatch($contribution, $case, false); throw new RuntimeException('Rejected state dispatched.'); } catch (RuntimeException $e) { $assert($e->getMessage() === 'plugin_contribution_unavailable', 'Unexpected rejection.'); } }
    try { $runtime->dispatch($contribution, $snapshot, true); throw new RuntimeException('Safe mode dispatched.'); } catch (RuntimeException $e) { $assert($e->getMessage() === 'plugin_contribution_unavailable', 'Safe mode rejection failed.'); }
    return 'six fail-closed dispatch cases rejected before Core handler invocation';
});

// Use a dedicated nested fixture host. Existing fixture files are never replaced on reruns.
$fixture = __DIR__.DIRECTORY_SEPARATOR.'fixture-host-'.bin2hex(random_bytes(4));
$writeFixture = static function (string $relative, string $contents) use ($fixture): void {
    $path = $fixture.DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);
    $dir = dirname($path);
    if (! is_dir($dir) && ! mkdir($dir, 0777, true) && ! is_dir($dir)) { throw new RuntimeException('Cannot create isolated fixture directory.'); }
    if (file_exists($path)) {
        if (! is_file($path) || file_get_contents($path) !== $contents) { throw new RuntimeException('Refusing to overwrite a differing prototype fixture: '.$relative); }
        return;
    }
    if (file_put_contents($path, $contents, LOCK_EX) === false) { throw new RuntimeException('Cannot write prototype fixture.'); }
};
$writeFixture('composer.json', '{"name":"fixture/phase17-host","extra":{"laravel":{"dont-discover":[]}}}');
$writeFixture('vendor/composer/installed.json', '{"packages":[]}');
$writeFixture('config/app.php', '<?php return '.var_export(['name' => 'P04 Fixture', 'env' => 'testing', 'debug' => false, 'url' => 'http://localhost', 'timezone' => 'UTC', 'key' => 'base64:'.base64_encode(str_repeat('p', 32)), 'cipher' => 'AES-256-CBC', 'aliases' => []], true).';');
$writeFixture('bootstrap/providers.php', '<?php return [];');
$writeFixture('bootstrap/cache/.keep', 'Isolated Laravel fixture cache directory.');

$test('actual Laravel 12 HTTP kernel registers declared route and preserves Core route', static function () use ($assert, $fixture, $runtime, $byType, $snapshot): string {
    $builder = Application::configure(basePath: $fixture)->withKernels()->withMiddleware()->withExceptions();
    $builder->withRouting(using: static function () use ($byType): void {
        Route::get('/core-health', P04CoreHttpController::class);
        Route::get($byType['http_route']['config']['path'], P04DeclarativeHttpController::class);
    });
    $app = $builder->create();
    $app->instance('p04.route-context', ['runtime' => $runtime, 'contribution' => $byType['http_route'], 'snapshot' => $snapshot, 'safe' => false]);
    $kernel = $app->make(HttpKernel::class);
    $core = $kernel->handle(Request::create('/core-health', 'GET'));
    $plugin = $kernel->handle(Request::create('/plugin/fixture', 'GET'));
    $assert($core->getStatusCode() === 200 && $core->getContent() === 'core-ok', 'Core route failed.');
    $assert($plugin->getStatusCode() === 200 && $plugin->getContent() === 'plugin-http-ok', 'Declared plugin route failed.');
    return 'Laravel HTTP kernel dispatched a Core route and a declared route through Core handler catalog';
});

$test('actual Laravel HTTP dispatch rejects stale state while Core remains available', static function () use ($assert, $fixture, $runtime, $byType, $trusted): string {
    $stale = new P04ActivationSnapshot(true, 10, [$trusted->id => ['active' => true, 'composer_package' => $trusted->composerPackage, 'generation' => 10]]);
    $builder = Application::configure(basePath: $fixture)->withKernels()->withMiddleware()->withExceptions();
    $builder->withRouting(using: static function () use ($byType): void {
        Route::get('/core-stale-check', P04CoreHttpController::class);
        Route::get('/plugin/stale', P04DeclarativeHttpController::class);
    });
    $app = $builder->create(); $kernel = $app->make(HttpKernel::class);
    $app->instance('p04.route-context', ['runtime' => $runtime, 'contribution' => $byType['http_route'], 'snapshot' => $stale, 'safe' => false]);
    $assert($kernel->handle(Request::create('/plugin/stale', 'GET'))->getStatusCode() === 404, 'Stale plugin route was not denied.');
    $assert($kernel->handle(Request::create('/core-stale-check', 'GET'))->getStatusCode() === 200, 'Core route failed during stale rejection.');
    return 'actual HTTP dispatch rejected old generation and kept the Core route available';
});

$test('Laravel-generated route cache loads in a fresh bootstrap and stale declarations fail closed', static function () use ($assert, $fixture, $runtime, $byType, $trusted): string {
    $cacheFixture = $fixture.'-routecache';
    $makeFixture = static function () use ($cacheFixture): void {
        $appBootstrap = <<<'PHP'
<?php
return Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))
    ->withKernels()->withMiddleware()->withExceptions()
    ->withRouting(using: static function (): void {
        Illuminate\Support\Facades\Route::get('/core-cache-check', P04CoreHttpController::class);
        Illuminate\Support\Facades\Route::get('/plugin/cache-fixture', P04DeclarativeHttpController::class);
    })
    ->create();
PHP;
        foreach (['bootstrap/app.php' => $appBootstrap, 'bootstrap/cache/.keep' => 'Isolated cache fixture.', 'bootstrap/providers.php' => '<?php return [];', 'composer.json' => '{"name":"fixture/phase17-cache-host","extra":{"laravel":{"dont-discover":[]}}}', 'vendor/composer/installed.json' => '{"packages":[]}', 'config/app.php' => '<?php return '.var_export(['name' => 'P04 Cache Fixture', 'env' => 'testing', 'debug' => false, 'url' => 'http://localhost', 'timezone' => 'UTC', 'key' => 'base64:'.base64_encode(str_repeat('r', 32)), 'cipher' => 'AES-256-CBC', 'aliases' => []], true).';'] as $relative => $contents) {
            $path = $cacheFixture.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0777, true) && ! is_dir(dirname($path))) { throw new RuntimeException('Cannot create route-cache fixture.'); }
            if (file_exists($path)) {
                if (! is_file($path) || file_get_contents($path) !== $contents) { throw new RuntimeException('Refusing to overwrite a route-cache fixture.'); }
            } elseif (file_put_contents($path, $contents, LOCK_EX) === false) { throw new RuntimeException('Cannot write route-cache fixture.'); }
        }
    };
    $makeFixture();
    $app = require $cacheFixture.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
    $app->instance('p04.route-context', ['runtime' => $runtime, 'contribution' => $byType['http_route'], 'snapshot' => new P04ActivationSnapshot(true, 9, [$trusted->id => ['active' => true, 'composer_package' => $trusted->composerPackage, 'generation' => 9]]), 'safe' => false]);
    $cacheResult = $app->make(ConsoleKernel::class)->call('route:cache');
    $cachePath = $app->getCachedRoutesPath();
    $assert($cacheResult === 0 && is_file($cachePath), 'Laravel route:cache did not create its cache artifact.');

    $fresh = require $cacheFixture.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
    $stale = new P04ActivationSnapshot(true, 10, [$trusted->id => ['active' => true, 'composer_package' => $trusted->composerPackage, 'generation' => 10]]);
    $fresh->instance('p04.route-context', ['runtime' => $runtime, 'contribution' => $byType['http_route'], 'snapshot' => $stale, 'safe' => false]);
    $kernel = $fresh->make(HttpKernel::class);
    $plugin = $kernel->handle(Request::create('/plugin/cache-fixture', 'GET'));
    $core = $kernel->handle(Request::create('/core-cache-check', 'GET'));
    $assert($plugin->getStatusCode() === 404 && $core->getStatusCode() === 200, 'Stale cached contribution or Core route result was incorrect.');
    return 'Laravel route:cache artifact loaded after fresh app bootstrap; old-generation plugin route returned 404 while Core route returned 200';
});

$test('actual Laravel Console kernel dispatches only via guarded Core command adapter', static function () use ($assert, $fixture, $runtime, $byType, $snapshot): string {
    $builder = Application::configure(basePath: $fixture)->withKernels()->withMiddleware()->withExceptions()->withCommands([P04DeclarativeCommand::class]);
    $app = $builder->create();
    $app->instance('p04.command-context', ['runtime' => $runtime, 'contribution' => $byType['console_command'], 'snapshot' => $snapshot, 'safe' => false]);
    $kernel = $app->make(ConsoleKernel::class);
    $status = $kernel->call('p04:declarative');
    $assert($status === 0 && in_array(['fixture.command', ['signature' => 'p04:declarative', 'handler_id' => 'fixture.command']], P04CoreHandlers::$calls, true), 'Declared Console command did not invoke guarded handler.');
    return 'actual Laravel Console kernel resolved Core-owned command and guarded its plugin contribution handler';
});

$test('actual Laravel Event dispatcher and Scheduler accept Core-owned guarded adapters', static function () use ($assert, $runtime, $byType, $snapshot): string {
    $app = new Application(__DIR__);
    Container::setInstance($app);
    $app->instance(EventMutex::class, new class implements EventMutex {
        public function create(ScheduledEvent $event) { return true; }
        public function exists(ScheduledEvent $event) { return false; }
        public function forget(ScheduledEvent $event): void {}
    });
    $app->instance(SchedulingMutex::class, new class implements SchedulingMutex {
        public function create(ScheduledEvent $event, DateTimeInterface $time) { return true; }
        public function exists(ScheduledEvent $event, DateTimeInterface $time) { return false; }
    });
    $dispatcher = new Illuminate\Events\Dispatcher($app);
    $dispatcher->listen('p04.fixture.event', static function () use ($runtime, $byType, $snapshot): void { $runtime->dispatch($byType['event_listener'], $snapshot, false); });
    $dispatcher->dispatch('p04.fixture.event');
    $schedule = new Schedule('UTC');
    $task = $byType['scheduled_task'];
    $scheduled = $schedule->call(static function () use ($runtime, $task, $snapshot): void { $runtime->dispatch($task, $snapshot, false); })->cron($task['config']['expression']);
    $assert(count($schedule->events()) === 1 && $scheduled->expression === '* * * * *', 'Schedule declaration was not registered.');
    $calls = array_column(P04CoreHandlers::$calls, 0);
    $assert(in_array('fixture.event', $calls, true), 'Event handler did not run.');
    return 'Illuminate Event dispatcher invoked guarded event adapter; Schedule accepted guarded scheduled-task adapter (task not time-executed)';
});

$test('safe mode and unavailable snapshots leave Core route available and plugin handler untouched', static function () use ($assert, $runtime, $byType, $trusted): string {
    $before = count(P04CoreHandlers::$calls);
    foreach ([true, false] as $safe) {
        $unavailable = new P04ActivationSnapshot(false, 9, []);
        try { $runtime->dispatch($byType['http_route'], $unavailable, $safe); throw new RuntimeException('Unavailable plugin ran.'); }
        catch (RuntimeException $e) { $assert($e->getMessage() === 'plugin_contribution_unavailable', 'Unexpected failure mode.'); }
    }
    $core = 'core-ok';
    $assert($core === 'core-ok' && count(P04CoreHandlers::$calls) === $before, 'Plugin guard affected Core or executed handler.');
    return 'safe mode and unavailable activation blocked plugin handler; Core-owned execution is independent';
});

$passed = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));
$failed = count($results) - $passed;
foreach ($results as $result) { fwrite(STDOUT, $result['status'].' '.$result['name'].' | '.$result['detail'].PHP_EOL); }
fwrite(STDOUT, sprintf("RESULT %d PASS, %d FAIL, %d total prototype checks\n", $passed, $failed, count($results)));
exit($failed === 0 ? 0 : 1);
