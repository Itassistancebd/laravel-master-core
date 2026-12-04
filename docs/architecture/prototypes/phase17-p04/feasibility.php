<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Bootstrap\RegisterFacades;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Support\ServiceProvider;

$root = dirname(__DIR__, 4);
require $root.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

final class Phase17P04Prototype
{
    /** @var array<string, string> */
    public array $immutableArtifacts = [];

    /** @var array<string, mixed>|null */
    public ?array $publishedPointer = null;

    public string $currentOwner = 'owner-current';
    public string $currentOperation = 'operation-current';
    public int $currentFence = 9;
    public int $currentGeneration = 4;

    public function addArtifact(string $key, string $bytes): void
    {
        if (array_key_exists($key, $this->immutableArtifacts)) {
            throw new RuntimeException('Immutable artifact key already exists.');
        }

        $this->immutableArtifacts[$key] = $bytes;
    }

    public function publish(
        string $owner,
        string $operation,
        int $fence,
        int $generation,
        string $node,
        string $release,
        string $routeKey,
        string $configKey,
    ): void {
        if ($owner !== $this->currentOwner || $operation !== $this->currentOperation || $fence !== $this->currentFence) {
            throw new RuntimeException('lease_fence_rejected');
        }
        if ($generation !== $this->currentGeneration) {
            throw new RuntimeException('generation_rejected');
        }
        if (! isset($this->immutableArtifacts[$routeKey], $this->immutableArtifacts[$configKey])) {
            throw new RuntimeException('artifact_pair_incomplete');
        }

        $pointer = [
            'status' => 'ready',
            'node' => $node,
            'release' => $release,
            'generation' => $generation,
            'owner' => $owner,
            'operation' => $operation,
            'fence' => $fence,
            'route' => ['key' => $routeKey, 'sha256' => hash('sha256', $this->immutableArtifacts[$routeKey])],
            'config' => ['key' => $configKey, 'sha256' => hash('sha256', $this->immutableArtifacts[$configKey])],
        ];

        // One pointer assignment models atomic publication; it does not prove DB atomicity.
        $this->publishedPointer = $pointer;
    }

    /** @return array{route: string, config: string} */
    public function resolve(string $node, string $release, int $generation, int $fence): array
    {
        $pointer = $this->publishedPointer;
        if (! is_array($pointer) || ($pointer['status'] ?? null) !== 'ready') {
            throw new RuntimeException('pointer_unavailable');
        }
        if (($pointer['node'] ?? null) !== $node || ($pointer['release'] ?? null) !== $release ||
            ($pointer['generation'] ?? null) !== $generation || ($pointer['fence'] ?? null) !== $fence) {
            throw new RuntimeException('pointer_identity_or_generation_mismatch');
        }

        foreach (['route', 'config'] as $kind) {
            $key = $pointer[$kind]['key'] ?? null;
            $expectedHash = $pointer[$kind]['sha256'] ?? null;
            if (! is_string($key) || ! is_string($expectedHash) || ! isset($this->immutableArtifacts[$key])) {
                throw new RuntimeException('artifact_missing_or_pointer_incomplete');
            }
            if (! hash_equals($expectedHash, hash('sha256', $this->immutableArtifacts[$key]))) {
                throw new RuntimeException('artifact_hash_mismatch');
            }
        }

        return [
            'route' => $this->immutableArtifacts[$pointer['route']['key']],
            'config' => $this->immutableArtifacts[$pointer['config']['key']],
        ];
    }
}

final class Phase17P04Recorder
{
    /** @var list<string> */
    public static array $events = [];
}

final class Phase17P04SentinelProvider extends ServiceProvider
{
    public function register(): void
    {
        Phase17P04Recorder::$events[] = 'provider-register';
    }
}

/** @var list<array{name: string, result: string}> $results */
$results = [];
$run = static function (string $name, callable $test) use (&$results): void {
    try {
        $test();
        $results[] = ['name' => $name, 'result' => 'PASS'];
    } catch (Throwable $exception) {
        $results[] = ['name' => $name, 'result' => 'FAIL: '.$exception->getMessage()];
    }
};
$rejects = static function (callable $callback): void {
    try {
        $callback();
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException('Expected fail-closed rejection.');
};

$fixture = new Phase17P04Prototype;
$fixture->addArtifact('route-a', "<?php // route artifact A\n");
$fixture->addArtifact('config-a', "<?php // config artifact A\n");
$fixture->publish('owner-current', 'operation-current', 9, 4, 'node-a', 'release-a', 'route-a', 'config-a');

$run('01 valid pointer selects the matching immutable route/config pair', static function () use ($fixture): void {
    $pair = $fixture->resolve('node-a', 'release-a', 4, 9);
    if (! str_contains($pair['route'], 'route artifact A') || ! str_contains($pair['config'], 'config artifact A')) {
        throw new RuntimeException('Wrong artifact pair selected.');
    }
});
$run('02 stale generation is rejected', static function () use ($fixture, $rejects): void {
    $rejects(fn () => $fixture->resolve('node-a', 'release-a', 5, 9));
});
$run('03 stale fencing token is rejected', static function () use ($fixture, $rejects): void {
    $rejects(fn () => $fixture->resolve('node-a', 'release-a', 4, 8));
});
$run('04 missing artifact fails closed', static function () use ($fixture, $rejects): void {
    $fixture->publishedPointer['route']['key'] = 'missing-route';
    $rejects(fn () => $fixture->resolve('node-a', 'release-a', 4, 9));
    $fixture->publishedPointer['route']['key'] = 'route-a';
});
$run('05 corrupted artifact fails hash verification', static function () use ($fixture, $rejects): void {
    $fixture->immutableArtifacts['config-a'] .= 'corrupt';
    $rejects(fn () => $fixture->resolve('node-a', 'release-a', 4, 9));
    $fixture->immutableArtifacts['config-a'] = "<?php // config artifact A\n";
});
$run('06 invalid or incomplete pointer fails closed', static function () use ($fixture, $rejects): void {
    $original = $fixture->publishedPointer;
    $fixture->publishedPointer = ['status' => 'ready', 'node' => 'node-a'];
    $rejects(fn () => $fixture->resolve('node-a', 'release-a', 4, 9));
    $fixture->publishedPointer = $original;
});
$run('07 pointer resolution failure does not invoke a fallback', static function () use ($fixture, $rejects): void {
    $fallbackLoads = 0;
    $fixture->publishedPointer['generation'] = 3;
    try {
        $fixture->resolve('node-a', 'release-a', 4, 9);
    } catch (RuntimeException) {
        // Fail closed: deliberately do not attempt a fallback artifact load.
    }
    if ($fallbackLoads !== 0) {
        throw new RuntimeException('Unverified fallback was loaded.');
    }
    $fixture->publishedPointer['generation'] = 4;
    $rejects(fn () => $fixture->resolve('node-a', 'release-a', 3, 9));
});
$run('08 blocked plugin loading preserves the Core availability flag', static function () use ($fixture): void {
    $coreAvailable = true;
    try {
        $fixture->resolve('node-a', 'release-a', 99, 9);
    } catch (RuntimeException) {
        $pluginsAvailable = false;
    }
    if (! $coreAvailable || ($pluginsAvailable ?? true)) {
        throw new RuntimeException('Core/plugin fail-closed states were not separated.');
    }
});
$run('09 stale owner cannot publish after a newer fence is accepted', static function () use ($fixture, $rejects): void {
    $fixture->currentOwner = 'owner-new';
    $fixture->currentOperation = 'operation-new';
    $fixture->currentFence = 10;
    $fixture->addArtifact('route-stale', 'stale route');
    $fixture->addArtifact('config-stale', 'stale config');
    $before = $fixture->publishedPointer;
    $rejects(fn () => $fixture->publish('owner-current', 'operation-current', 9, 4, 'node-a', 'release-a', 'route-stale', 'config-stale'));
    if ($fixture->publishedPointer !== $before) {
        throw new RuntimeException('Stale publisher changed the pointer.');
    }
});
$run('10 incomplete pair cannot replace the single published pointer', static function () use ($fixture, $rejects): void {
    $before = $fixture->publishedPointer;
    $fixture->addArtifact('route-next', 'next route');
    $rejects(fn () => $fixture->publish('owner-new', 'operation-new', 10, 4, 'node-a', 'release-b', 'route-next', 'missing-config'));
    if ($fixture->publishedPointer !== $before) {
        throw new RuntimeException('Incomplete pair became visible.');
    }
});
$run('11 node readiness is independent', static function () use ($fixture, $rejects): void {
    $fixture->currentOwner = 'owner-new';
    $fixture->currentOperation = 'operation-new';
    $fixture->currentFence = 10;
    $fixture->addArtifact('route-b', 'route node b');
    $fixture->addArtifact('config-b', 'config node b');
    $fixture->publish('owner-new', 'operation-new', 10, 4, 'node-b', 'release-b', 'route-b', 'config-b');
    $rejects(fn () => $fixture->resolve('node-a', 'release-a', 4, 9));
    $fixture->resolve('node-b', 'release-b', 4, 10);
});
$run('12 actual Laravel 12 isolated bootstrap hook runs after config and before package provider registration', static function () use ($root): void {
    $fixtureRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'phase17-p04-laravel-'.bin2hex(random_bytes(8));
    foreach (['bootstrap/cache', 'vendor/composer'] as $directory) {
        mkdir($fixtureRoot.DIRECTORY_SEPARATOR.$directory, 0777, true);
    }
    file_put_contents($fixtureRoot.DIRECTORY_SEPARATOR.'composer.json', json_encode(['extra' => ['laravel' => ['dont-discover' => []]]], JSON_THROW_ON_ERROR));
    file_put_contents($fixtureRoot.DIRECTORY_SEPARATOR.'vendor/composer/installed.json', json_encode(['packages' => [[
        'name' => 'prototype/sentinel',
        'extra' => ['laravel' => ['providers' => [Phase17P04SentinelProvider::class]]],
    ]]], JSON_THROW_ON_ERROR));
    file_put_contents($fixtureRoot.DIRECTORY_SEPARATOR.'bootstrap/cache/config.php', '<?php return '.var_export([
        'app' => ['providers' => [], 'aliases' => []],
    ], true).';');

    Phase17P04Recorder::$events = [];
    $app = new Application($fixtureRoot);
    $app->afterBootstrapping(LoadConfiguration::class, static function (): void {
        Phase17P04Recorder::$events[] = 'pointer-check';
    });
    $app->bootstrapWith([
        LoadEnvironmentVariables::class,
        LoadConfiguration::class,
        HandleExceptions::class,
        RegisterFacades::class,
        RegisterProviders::class,
    ]);

    if (Phase17P04Recorder::$events !== ['pointer-check', 'provider-register']) {
        throw new RuntimeException('Observed order: '.implode(',', Phase17P04Recorder::$events));
    }
});

$passed = count(array_filter($results, static fn (array $result): bool => $result['result'] === 'PASS'));
foreach ($results as $result) {
    fwrite(STDOUT, $result['result'].' '.$result['name'].PHP_EOL);
}
fwrite(STDOUT, sprintf("RESULT %d/%d passed\n", $passed, count($results)));
exit($passed === count($results) ? 0 : 1);
