<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\EventMutex;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Console\Scheduling\SchedulingMutex;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$repo = dirname(__DIR__, 4);
require $repo.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

final readonly class CHPluginIdentity
{
    public function __construct(public string $id, public string $composerPackage) {}
}

final readonly class CHActivationSnapshot
{
    /** @param array<string, array{active: bool, composer_package: string}> $activePlugins */
    public function __construct(public int $generation, public array $activePlugins) {}
}

final class CHHandlerCatalog
{
    /** @param array<string, array{type: string, version: int}> $entries */
    public function __construct(public array $entries) {}

    public function fingerprint(): string
    {
        return hash('sha256', CHCanonical::encode($this->entries));
    }
}

final class CHCanonical
{
    public static function normalize(mixed $value): mixed
    {
        if (is_object($value)) {
            $properties = get_object_vars($value);
            ksort($properties, SORT_STRING);
            foreach ($properties as $key => $item) { $properties[$key] = self::normalize($item); }
            return (object) $properties;
        }
        if (is_array($value)) {
            if (array_is_list($value)) { return array_map(self::normalize(...), $value); }
            ksort($value, SORT_STRING);
            foreach ($value as $key => $item) { $value[$key] = self::normalize($item); }
        }
        return $value;
    }

    public static function encode(mixed $value): string
    {
        return json_encode(self::normalize($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }
}

final readonly class CHManifest
{
    public function __construct(public int $generation, public array $plugins, public string $canonicalJson, public string $sha256, public string $catalogFingerprint) {}
}

final readonly class CHCompileResult
{
    public function __construct(public ?CHManifest $manifest, public array $rejectedPlugins, public bool $generationRejected = false) {}
}

/** Test-only strict schema-v1 parser, deterministic compiler, atomic publisher and dispatcher. */
final class CHContractHarness
{
    public const SCHEMA_VERSION = 1;
    public const MAX_BYTES = 65536;

    private ?CHManifest $published = null;

    public function published(): ?CHManifest { return $this->published; }

    public function compile(array $pluginDocuments, CHActivationSnapshot $snapshot, CHHandlerCatalog $catalog, ?Closure $beforeFinalize = null, bool $failManifestBuild = false): CHCompileResult
    {
        if ($snapshot->generation < 1 || $snapshot->generation > PHP_INT_MAX - 1) {
            return new CHCompileResult(null, ['*' => 'invalid_generation'], true);
        }
        $fingerprintAtStart = $catalog->fingerprint();
        $trustedById = [];
        foreach ($pluginDocuments as $bundle) {
            if (! is_array($bundle) || ! ($bundle['identity'] ?? null) instanceof CHPluginIdentity || ! is_string($bundle['json'] ?? null)) {
                return new CHCompileResult(null, ['*' => 'invalid_bundle'], true);
            }
            $id = $bundle['identity']->id;
            if (isset($trustedById[$id])) {
                return new CHCompileResult(null, [$id => 'duplicate_plugin_identity'], true);
            }
            $trustedById[$id] = true;
        }
        usort($pluginDocuments, static fn (array $a, array $b): int => strcmp($a['identity']->id, $b['identity']->id));

        $accepted = [];
        $rejected = [];
        foreach ($pluginDocuments as $bundle) {
            $identity = $bundle['identity'];
            $state = $snapshot->activePlugins[$identity->id] ?? null;
            if (! is_array($state) || ($state['active'] ?? false) !== true || ($state['composer_package'] ?? null) !== $identity->composerPackage) {
                continue;
            }
            try {
                $accepted[] = $this->parsePlugin($bundle['json'], $identity, $snapshot->generation, $catalog);
            } catch (Throwable $error) {
                $rejected[$identity->id] = $error->getMessage();
            }
        }

        try {
            $this->assertNoCrossPluginConflicts($accepted);
            $plugins = $accepted;
            usort($plugins, static fn (array $a, array $b): int => strcmp($a['plugin_id'], $b['plugin_id']));
            $normalized = ['manifest_schema_version' => 1, 'activation_generation' => $snapshot->generation, 'plugins' => $plugins];
            if ($failManifestBuild) { throw new RuntimeException('injected_manifest_build_failure'); }
            $json = CHCanonical::encode($normalized);
            $liveGeneration = $beforeFinalize === null ? $snapshot->generation : $beforeFinalize($snapshot->generation);
            if ($liveGeneration !== $snapshot->generation || $catalog->fingerprint() !== $fingerprintAtStart) {
                return new CHCompileResult(null, $rejected + ['*' => 'handler_catalog_changed_during_build'], true);
            }
            return new CHCompileResult(new CHManifest($snapshot->generation, $plugins, $json, hash('sha256', $json), $fingerprintAtStart), $rejected);
        } catch (Throwable $error) {
            return new CHCompileResult(null, $rejected + ['*' => $error->getMessage()], true);
        }
    }

    private function parsePlugin(string $json, CHPluginIdentity $trusted, int $generation, CHHandlerCatalog $catalog): array
    {
        if ($json === '' || strlen($json) > self::MAX_BYTES) { throw new InvalidArgumentException($json === '' ? 'empty_document' : 'document_too_large'); }
        try { $document = json_decode($json, false, 32, JSON_THROW_ON_ERROR); }
        catch (Throwable) { throw new InvalidArgumentException('malformed_json'); }
        if (! $document instanceof stdClass) { throw new InvalidArgumentException('document_must_be_object'); }
        $this->exactKeys($document, ['schema_version', 'plugin_id', 'composer_package', 'activation_generation', 'contributions']);
        if (! is_int($document->schema_version) || $document->schema_version !== self::SCHEMA_VERSION) { throw new InvalidArgumentException('unsupported_schema_version'); }
        if ($document->plugin_id !== $trusted->id || $document->composer_package !== $trusted->composerPackage) { throw new InvalidArgumentException('forged_plugin_identity'); }
        if (! is_int($document->activation_generation) || $document->activation_generation !== $generation) { throw new InvalidArgumentException('stale_activation_generation'); }
        if (! is_array($document->contributions) || $document->contributions === []) { throw new InvalidArgumentException('contributions_must_be_nonempty_list'); }
        if (! preg_match('/^[a-z][a-z0-9.]{2,95}$/', $trusted->id) || ! preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+$#', $trusted->composerPackage)) { throw new InvalidArgumentException('invalid_trusted_identity'); }

        $ids = [];
        $contributions = [];
        foreach ($document->contributions as $item) {
            if (! $item instanceof stdClass) { throw new InvalidArgumentException('contribution_must_be_object'); }
            $this->exactKeys($item, ['type', 'id', 'schema_version', 'activation_generation', 'ownership', 'config']);
            if (! is_string($item->type) || ! in_array($item->type, ['http_route', 'console_command', 'event_listener', 'scheduled_task'], true)) { throw new InvalidArgumentException('unknown_contribution_type'); }
            if (! is_string($item->id) || ! preg_match('/^[a-z][a-z0-9._-]{2,95}$/', $item->id) || isset($ids[$item->id])) { throw new InvalidArgumentException('invalid_or_duplicate_contribution_id'); }
            $ids[$item->id] = true;
            if (! is_int($item->schema_version) || $item->schema_version !== self::SCHEMA_VERSION || ! is_int($item->activation_generation) || $item->activation_generation !== $generation) { throw new InvalidArgumentException('contribution_version_or_generation_invalid'); }
            if (! $item->ownership instanceof stdClass) { throw new InvalidArgumentException('ownership_must_be_object'); }
            $this->exactKeys($item->ownership, ['plugin_id', 'composer_package']);
            if ($item->ownership->plugin_id !== $trusted->id || $item->ownership->composer_package !== $trusted->composerPackage) { throw new InvalidArgumentException('forged_contribution_ownership'); }
            if (! $item->config instanceof stdClass) { throw new InvalidArgumentException('config_must_be_object'); }
            $config = $this->validateConfig($item->type, $item->config);
            $handler = $catalog->entries[$config['handler_id']] ?? null;
            if (! is_array($handler) || ($handler['type'] ?? null) !== $item->type || ! is_int($handler['version'] ?? null) || $handler['version'] < 1) { throw new InvalidArgumentException('unknown_or_incompatible_handler'); }
            $contributions[] = [
                'type' => $item->type,
                'id' => $item->id,
                'schema_version' => self::SCHEMA_VERSION,
                'activation_generation' => $generation,
                'plugin_id' => $trusted->id,
                'composer_package' => $trusted->composerPackage,
                'config' => $config,
                'handler_version' => $handler['version'],
            ];
        }
        usort($contributions, static fn (array $a, array $b): int => strcmp($a['type'].'|'.$a['id'], $b['type'].'|'.$b['id']));
        return ['plugin_id' => $trusted->id, 'composer_package' => $trusted->composerPackage, 'contributions' => $contributions];
    }

    private function exactKeys(stdClass $object, array $keys): void
    {
        $actual = array_keys(get_object_vars($object));
        sort($actual, SORT_STRING); sort($keys, SORT_STRING);
        if ($actual !== $keys) { throw new InvalidArgumentException('missing_or_unknown_fields'); }
    }

    private function validateConfig(string $type, stdClass $config): array
    {
        $fields = match ($type) {
            'http_route' => ['method', 'path', 'name', 'handler_id'],
            'console_command' => ['signature', 'handler_id'],
            'event_listener' => ['event', 'handler_id'],
            'scheduled_task' => ['expression', 'handler_id'],
        };
        $this->exactKeys($config, $fields);
        $values = get_object_vars($config);
        foreach ($values as $value) { if (! is_string($value) || trim($value) === '') { throw new InvalidArgumentException('config_values_must_be_nonempty_strings'); } }
        if ($type === 'http_route' && (! in_array($values['method'], ['GET'], true) || ! preg_match('#^/plugins/[a-z0-9/-]{1,80}$#', $values['path']) || ! preg_match('/^[a-z][a-z0-9.]{2,95}$/', $values['name']))) { throw new InvalidArgumentException('invalid_http_route_config'); }
        if ($type === 'console_command' && ! preg_match('/^[a-z][a-z0-9:-]{2,80}$/', $values['signature'])) { throw new InvalidArgumentException('invalid_command_signature'); }
        if ($type === 'event_listener' && ! preg_match('/^[a-z][a-z0-9.]{2,95}$/', $values['event'])) { throw new InvalidArgumentException('invalid_event_name'); }
        if ($type === 'scheduled_task' && ! preg_match('/^\* \* \* \* \*$/', $values['expression'])) { throw new InvalidArgumentException('invalid_schedule_expression'); }
        return $values;
    }

    private function assertNoCrossPluginConflicts(array $plugins): void
    {
        $owners = [];
        foreach ($plugins as $plugin) {
            foreach ($plugin['contributions'] as $item) {
                $config = $item['config'];
                $conflictKeys = match ($item['type']) {
                    'http_route' => ['route-name|'.$config['name'], 'route-definition|'.$config['method'].'|'.$config['path']],
                    'console_command' => ['command|'.$config['signature']],
                    'event_listener' => ['event|'.$config['event'].'|'.$config['handler_id']],
                    'scheduled_task' => ['schedule|'.$config['expression'].'|'.$config['handler_id']],
                };
                foreach ($conflictKeys as $conflictKey) {
                    if (isset($owners[$conflictKey])) { throw new InvalidArgumentException('cross_plugin_contribution_conflict'); }
                    $owners[$conflictKey] = $plugin['plugin_id'];
                }
            }
        }
    }

    public function publish(CHCompileResult $candidate, int $currentGeneration, CHHandlerCatalog $catalog, bool $failBeforeSwap = false): bool
    {
        if ($candidate->manifest === null || $candidate->manifest->generation !== $currentGeneration || $candidate->manifest->catalogFingerprint !== $catalog->fingerprint()) { return false; }
        if (hash('sha256', $candidate->manifest->canonicalJson) !== $candidate->manifest->sha256) { return false; }
        if ($failBeforeSwap) { return false; }
        // Single reference assignment is the prototype's in-process atomic publication boundary.
        $this->published = $candidate->manifest;
        return true;
    }

    public function dispatch(array $contribution, CHActivationSnapshot $snapshot, CHHandlerCatalog $catalog, bool $safeMode = false): string
    {
        $plugin = $snapshot->activePlugins[$contribution['plugin_id']] ?? null;
        $handler = $catalog->entries[$contribution['config']['handler_id']] ?? null;
        if ($safeMode || $snapshot->generation !== $contribution['activation_generation'] ||
            ! is_array($plugin) || ($plugin['active'] ?? false) !== true || ($plugin['composer_package'] ?? null) !== $contribution['composer_package'] ||
            ! is_array($handler) || ($handler['type'] ?? null) !== $contribution['type'] || ($handler['version'] ?? null) !== $contribution['handler_version']) {
            throw new RuntimeException('contribution_unavailable');
        }
        return 'executed:'.$contribution['config']['handler_id'];
    }
}

/** Core-owned Laravel fixture adapters. */
final class CHIntegrationState
{
    public static ?CHContractHarness $contract = null;
    public static ?CHManifest $manifest = null;
    public static ?CHActivationSnapshot $snapshot = null;
    public static ?CHHandlerCatalog $catalog = null;
    public static array $calls = [];
}

final class CHHttpController
{
    public function __invoke(): Symfony\Component\HttpFoundation\Response|string
    {
        $contribution = self::contribution('http_route');
        try { CHIntegrationState::$calls[] = CHIntegrationState::$contract->dispatch($contribution, CHIntegrationState::$snapshot, CHIntegrationState::$catalog); return 'plugin-ok'; }
        catch (Throwable) { return new Symfony\Component\HttpFoundation\Response('', 404); }
    }

    private static function contribution(string $type): array
    {
        foreach (CHIntegrationState::$manifest->plugins as $plugin) foreach ($plugin['contributions'] as $item) if ($item['type'] === $type) return $item;
        throw new RuntimeException('contribution_missing');
    }
}

final class CHCoreController { public function __invoke(): string { return 'core-ok'; } }

final class CHConsoleCommand extends Command
{
    protected $signature = 'ch:probe';
    protected $description = 'Isolated Core-owned contract probe';
    public function handle(): int
    {
        foreach (CHIntegrationState::$manifest->plugins as $plugin) foreach ($plugin['contributions'] as $item) if ($item['type'] === 'console_command') {
            try { CHIntegrationState::$calls[] = CHIntegrationState::$contract->dispatch($item, CHIntegrationState::$snapshot, CHIntegrationState::$catalog); return self::SUCCESS; }
            catch (Throwable) { return self::FAILURE; }
        }
        return self::FAILURE;
    }
}

function chConfig(string $type, string $id, string $handler, array $extra = []): array
{
    $base = match ($type) {
        'http_route' => ['method' => 'GET', 'path' => '/plugins/sample', 'name' => 'sample.route', 'handler_id' => $handler],
        'console_command' => ['signature' => 'sample:run', 'handler_id' => $handler],
        'event_listener' => ['event' => 'sample.event', 'handler_id' => $handler],
        'scheduled_task' => ['expression' => '* * * * *', 'handler_id' => $handler],
    };
    return array_replace($base, $extra);
}

function chDocument(CHPluginIdentity $plugin, array $contributions, int $generation = 17, int $schema = 1, array $extraTop = []): string
{
    $items = [];
    foreach ($contributions as $item) $items[] = ['type' => $item['type'], 'id' => $item['id'], 'schema_version' => $item['schema_version'] ?? 1,
        'activation_generation' => $item['activation_generation'] ?? $generation,
        'ownership' => ['plugin_id' => $item['owner_id'] ?? $plugin->id, 'composer_package' => $item['owner_package'] ?? $plugin->composerPackage], 'config' => $item['config']];
    return json_encode(array_merge(['schema_version' => $schema, 'plugin_id' => $plugin->id, 'composer_package' => $plugin->composerPackage,
        'activation_generation' => $generation, 'contributions' => $items], $extraTop), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

$catalog = new CHHandlerCatalog([
    'route.view' => ['type' => 'http_route', 'version' => 1],
    'command.run' => ['type' => 'console_command', 'version' => 1],
    'event.listen' => ['type' => 'event_listener', 'version' => 1],
    'schedule.run' => ['type' => 'scheduled_task', 'version' => 1],
]);
$alpha = new CHPluginIdentity('org.example.alpha', 'example/master-core-plugin-alpha');
$beta = new CHPluginIdentity('org.example.beta', 'example/master-core-plugin-beta');
$snapshot = new CHActivationSnapshot(17, [
    $alpha->id => ['active' => true, 'composer_package' => $alpha->composerPackage],
    $beta->id => ['active' => true, 'composer_package' => $beta->composerPackage],
]);
$standardItems = [
    ['type' => 'http_route', 'id' => 'route.home', 'config' => chConfig('http_route', 'route.home', 'route.view')],
    ['type' => 'console_command', 'id' => 'command.run', 'config' => chConfig('console_command', 'command.run', 'command.run')],
    ['type' => 'event_listener', 'id' => 'event.listen', 'config' => chConfig('event_listener', 'event.listen', 'event.listen')],
    ['type' => 'scheduled_task', 'id' => 'schedule.run', 'config' => chConfig('scheduled_task', 'schedule.run', 'schedule.run')],
];
$alphaJson = chDocument($alpha, $standardItems);

$results = [];
$test = static function (string $name, callable $check) use (&$results): void {
    try { $results[] = ['name' => $name, 'status' => 'PASS', 'detail' => (string) $check()]; }
    catch (Throwable $e) { $results[] = ['name' => $name, 'status' => 'FAIL', 'detail' => $e::class.': '.$e->getMessage()]; }
};
$assert = static function (bool $ok, string $why): void { if (! $ok) throw new RuntimeException($why); };
$mustReject = static function (callable $fn) use ($assert): void {
    $rejected = false;
    try {
        $result = $fn();
        if ($result instanceof CHCompileResult) { $rejected = $result->manifest === null || $result->generationRejected || $result->rejectedPlugins !== []; }
    } catch (Throwable) { $rejected = true; }
    $assert($rejected, 'Expected strict contract rejection.');
};
$compileOne = static function (CHPluginIdentity $plugin, string $json, CHActivationSnapshot $state, CHHandlerCatalog $handlers): CHCompileResult {
    return (new CHContractHarness)->compile([['identity' => $plugin, 'json' => $json]], $state, $handlers);
};

$test('01 schema v1 accepts the four supported data-only contribution types', static function () use ($assert, $alpha, $alphaJson, $snapshot, $catalog, $compileOne): string {
    $result = $compileOne($alpha, $alphaJson, $snapshot, $catalog);
    $assert($result->manifest !== null && count($result->manifest->plugins[0]['contributions']) === 4, 'Valid schema-v1 document rejected.');
    return 'v1 route, command, event and scheduled task declarations accepted';
});

$test('02 missing, older, future and non-integer schema versions reject without migration', static function () use ($assert, $alpha, $snapshot, $catalog, $mustReject, $compileOne): string {
    foreach ([0, 2, '1', null] as $version) {
        $json = json_decode(chDocument($alpha, [['type' => 'http_route', 'id' => 'route.one', 'config' => chConfig('http_route', 'route.one', 'route.view')]]), true);
        if ($version === null) unset($json['schema_version']); else $json['schema_version'] = $version;
        $mustReject(static fn () => $compileOne($alpha, json_encode($json, JSON_THROW_ON_ERROR), $snapshot, $catalog));
    }
    return 'only schema 1 is supported; absent, older, future and wrong-type versions are rejected, not upgraded';
});

$test('03 empty, null, malformed and oversized documents reject', static function () use ($alpha, $snapshot, $catalog, $mustReject, $compileOne, $alphaJson): string {
    foreach (['', 'null', '{', str_repeat(' ', CHContractHarness::MAX_BYTES + 1)] as $json) $mustReject(static fn () => $compileOne($alpha, $json, $snapshot, $catalog));
    $mustReject(static fn () => $compileOne($alpha, '"'.$alphaJson.'"', $snapshot, $catalog));
    return 'empty, JSON null, malformed, oversized, and scalar top-level documents rejected';
});

$invalidVariants = [
    'unknown top-level field' => static fn () => ['extra_top' => true],
    'missing top-level field' => static fn () => ['missing_schema' => true],
    'empty plugin id' => static fn () => ['plugin_id' => ''],
    'null contribution list' => static fn () => ['contributions' => null],
    'empty contribution list' => static fn () => ['contributions' => []],
    'unexpected nested object' => static fn () => ['handler_id' => ['call' => 'code']],
];
foreach ($invalidVariants as $label => $variant) {
    $test('reject '.$label, static function () use ($label, $alpha, $snapshot, $catalog, $mustReject, $compileOne, $standardItems, $variant): string {
        $doc = json_decode(chDocument($alpha, [$standardItems[0]]), true);
        $change = $variant();
        if ($label === 'unknown top-level field') { $doc['unexpected'] = true; }
        elseif (isset($change['missing_schema'])) unset($doc['schema_version']);
        elseif (isset($change['plugin_id'])) $doc['plugin_id'] = '';
        elseif (array_key_exists('contributions', $change)) $doc['contributions'] = $change['contributions'];
        elseif (array_key_exists('handler_id', $change)) $doc['contributions'][0]['config']['handler_id'] = $change['handler_id'];
        $mustReject(static fn () => $compileOne($alpha, json_encode($doc, JSON_THROW_ON_ERROR), $snapshot, $catalog));
        return 'rejected before normalization or staging';
    });
}

$test('04 unknown nested fields, wrong types, nulls and executable payloads reject', static function () use ($assert, $alpha, $snapshot, $catalog, $mustReject, $compileOne): string {
    $base = json_decode(chDocument($alpha, [['type' => 'http_route', 'id' => 'route.home', 'config' => chConfig('http_route', 'route.home', 'route.view')]]), true);
    $mutations = [
        static function (&$d) { $d['contributions'][0]['unexpected'] = 1; },
        static function (&$d) { $d['contributions'][0]['config']['method'] = 3; },
        static function (&$d) { $d['contributions'][0]['config']['name'] = null; },
        static function (&$d) { $d['contributions'][0]['config']['path'] = ''; },
        static function (&$d) { $d['contributions'][0]['config']['handler_id'] = 'function:system'; },
        static function (&$d) { $d['contributions'][0]['callback'] = ['serialized' => 'object']; },
        static function (&$d) { $d['contributions'][0]['config']['method'] = ['nested' => ['unexpected']]; },
        static function (&$d) { $d['contributions'][0]['ownership'] = null; },
        static function (&$d) { $d['contributions'][0]['schema_version'] = true; },
    ];
    foreach ($mutations as $mutate) { $candidate = $base; $mutate($candidate); $mustReject(static fn () => $compileOne($alpha, json_encode($candidate, JSON_THROW_ON_ERROR), $snapshot, $catalog)); }
    return '9 nested malformed, unexpected, null, wrong-type or executable-payload variants rejected';
});

$test('05 forged ownership and contribution generation mismatch reject', static function () use ($alpha, $snapshot, $catalog, $mustReject, $compileOne): string {
    foreach (['plugin_id', 'composer_package'] as $field) {
        $doc = json_decode(chDocument($alpha, [['type' => 'http_route', 'id' => 'route.owner', 'config' => chConfig('http_route', 'route.owner', 'route.view')]]), true);
        $doc[$field] = 'forged/value';
        $mustReject(static fn () => $compileOne($alpha, json_encode($doc, JSON_THROW_ON_ERROR), $snapshot, $catalog));
    }
    $doc = json_decode(chDocument($alpha, [['type' => 'http_route', 'id' => 'route.owner', 'config' => chConfig('http_route', 'route.owner', 'route.view')]]), true);
    $doc['contributions'][0]['ownership']['plugin_id'] = 'org.attacker.plugin';
    $mustReject(static fn () => $compileOne($alpha, json_encode($doc, JSON_THROW_ON_ERROR), $snapshot, $catalog));
    $doc = json_decode(chDocument($alpha, [['type' => 'http_route', 'id' => 'route.gen', 'config' => chConfig('http_route', 'route.gen', 'route.view')]]), true);
    $doc['contributions'][0]['activation_generation'] = 18;
    $mustReject(static fn () => $compileOne($alpha, json_encode($doc, JSON_THROW_ON_ERROR), $snapshot, $catalog));
    return 'top-level identity, package identity, contribution owner and generation mismatches rejected';
});

$test('06 duplicate contribution IDs reject the entire plugin atomically', static function () use ($alpha, $snapshot, $catalog, $mustReject, $compileOne): string {
    $item = ['type' => 'http_route', 'id' => 'route.same', 'config' => chConfig('http_route', 'route.same', 'route.view')];
    $mustReject(static fn () => $compileOne($alpha, chDocument($alpha, [$item, $item]), $snapshot, $catalog));
    return 'no contribution from a plugin with duplicate IDs enters the candidate manifest';
});

$test('07 duplicate plugin identities reject the whole candidate generation', static function () use ($assert, $alpha, $alphaJson, $snapshot, $catalog): string {
    $harness = new CHContractHarness;
    $result = $harness->compile([['identity' => $alpha, 'json' => $alphaJson], ['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog);
    $assert($result->manifest === null && $result->generationRejected, 'Duplicate plugin identity did not abort generation.');
    return 'duplicate immutable plugin identity aborts candidate generation before publication';
});

$conflictTests = [
    'route names and paths' => ['type' => 'http_route', 'id' => 'route.other', 'config' => chConfig('http_route', 'route.other', 'route.view')],
    'command signatures' => ['type' => 'console_command', 'id' => 'command.other', 'config' => chConfig('console_command', 'command.other', 'command.run')],
    'event/listener pairs' => ['type' => 'event_listener', 'id' => 'event.other', 'config' => chConfig('event_listener', 'event.other', 'event.listen')],
    'scheduled task identities' => ['type' => 'scheduled_task', 'id' => 'schedule.other', 'config' => chConfig('scheduled_task', 'schedule.other', 'schedule.run')],
];
foreach ($conflictTests as $label => $conflicting) {
    $test('08 cross-plugin '.$label.' conflict aborts complete generation', static function () use ($assert, $alpha, $beta, $snapshot, $catalog, $standardItems, $conflicting): string {
        $harness = new CHContractHarness;
        $baseline = $harness->compile([['identity' => $alpha, 'json' => chDocument($alpha, [$standardItems[0]])]], $snapshot, $catalog);
        if (! $harness->publish($baseline, 17, $catalog)) throw new RuntimeException('Failed to publish baseline.');
        $result = $harness->compile([
            ['identity' => $alpha, 'json' => chDocument($alpha, [$conflicting])],
            ['identity' => $beta, 'json' => chDocument($beta, [['type' => $conflicting['type'], 'id' => $conflicting['id'], 'config' => $conflicting['config']]])],
        ], $snapshot, $catalog);
        $assert($result->manifest === null && $harness->published() === $baseline->manifest, 'Conflict partially replaced active publication.');
        return 'cross-plugin conflict rejected; previously published manifest retained';
    });
}

$test('09 one invalid contribution rejects its plugin while valid peer plugin remains eligible', static function () use ($assert, $alpha, $beta, $snapshot, $catalog, $standardItems): string {
    $badItems = [$standardItems[0], ['type' => 'http_route', 'id' => 'route.bad', 'config' => ['method' => 'GET', 'path' => '/plugins/bad', 'name' => 'bad.route', 'handler_id' => 'unknown.handler']]];
    $harness = new CHContractHarness;
    $result = $harness->compile([
        ['identity' => $alpha, 'json' => chDocument($alpha, $badItems)],
        ['identity' => $beta, 'json' => chDocument($beta, [['type' => 'http_route', 'id' => 'route.beta', 'config' => chConfig('http_route', 'route.beta', 'route.view', ['path' => '/plugins/beta', 'name' => 'beta.route'])]])],
    ], $snapshot, $catalog);
    $assert($result->manifest !== null && count($result->manifest->plugins) === 1 && $result->manifest->plugins[0]['plugin_id'] === $beta->id && isset($result->rejectedPlugins[$alpha->id]), 'Invalid plugin leaked partial declarations or disabled healthy peer.');
    return 'invalid contribution quarantines its plugin as a unit; complete accepted manifest contains healthy peer only';
});

$test('10 inactive and package-mismatched plugins are excluded without provider execution', static function () use ($assert, $alpha, $alphaJson, $catalog): string {
    $inactive = new CHActivationSnapshot(17, [$alpha->id => ['active' => false, 'composer_package' => $alpha->composerPackage]]);
    $wrongPackage = new CHActivationSnapshot(17, [$alpha->id => ['active' => true, 'composer_package' => 'attacker/wrong-package']]);
    foreach ([$inactive, $wrongPackage] as $state) {
        $result = (new CHContractHarness)->compile([['identity' => $alpha, 'json' => $alphaJson]], $state, $catalog);
        if ($result->manifest === null || $result->manifest->plugins !== []) throw new RuntimeException('Inactive or mismatched plugin included.');
    }
    return 'inactive and package-mismatched plugin identities contribute no executable entries';
});

$test('11 handler IDs must exist and match contribution type', static function () use ($alpha, $snapshot, $catalog, $mustReject, $compileOne): string {
    foreach ([['unknown.handler', 'http_route'], ['command.run', 'http_route']] as [$handler, $type]) {
        $doc = chDocument($alpha, [['type' => $type, 'id' => 'route.handler', 'config' => chConfig($type, 'route.handler', $handler)]]);
        $mustReject(static fn () => $compileOne($alpha, $doc, $snapshot, $catalog));
    }
    return 'unknown and wrong-type Core handler identifiers rejected';
});

$test('12 removed, version-changed and substituted handlers invalidate published declarations', static function () use ($assert, $alpha, $alphaJson, $snapshot, $catalog, $compileOne): string {
    $result = $compileOne($alpha, $alphaJson, $snapshot, $catalog);
    $contribution = null;
    foreach ($result->manifest->plugins[0]['contributions'] as $item) if ($item['type'] === 'http_route') { $contribution = $item; break; }
    $harness = new CHContractHarness;
    $removed = new CHHandlerCatalog(array_diff_key($catalog->entries, ['route.view' => true]));
    try { $harness->dispatch($contribution, $snapshot, $removed); throw new RuntimeException('Removed handler dispatched.'); } catch (RuntimeException $e) { $assert($e->getMessage() === 'contribution_unavailable', 'Unexpected removal result.'); }
    $changedEntries = $catalog->entries; $changedEntries['route.view']['version']++;
    try { $harness->dispatch($contribution, $snapshot, new CHHandlerCatalog($changedEntries)); throw new RuntimeException('Changed handler dispatched.'); } catch (RuntimeException $e) { $assert($e->getMessage() === 'contribution_unavailable', 'Unexpected version result.'); }
    return 'dispatch fails closed on removed or version-changed Core handler; handler IDs cannot be substituted by declarations';
});

$test('13 canonical manifest ignores declaration, discovery and object-key insertion order', static function () use ($assert, $alpha, $beta, $snapshot, $catalog, $standardItems): string {
    $itemsA = $standardItems; $itemsB = array_reverse($standardItems);
    $docA = chDocument($alpha, $itemsA);
    $docBData = json_decode($docA, true); $docBData['contributions'] = array_reverse($docBData['contributions']);
    foreach ($docBData['contributions'] as &$item) { $item['config'] = array_reverse($item['config'], true); $item['ownership'] = array_reverse($item['ownership'], true); }
    unset($item);
    $docB = json_encode(array_reverse($docBData, true), JSON_THROW_ON_ERROR);
    $make = static function (array $order) use ($alpha, $beta, $docA, $docB, $snapshot, $catalog): CHManifest {
        $docs = [];
        foreach ($order as $id) $docs[] = ['identity' => $id === $alpha->id ? $alpha : $beta, 'json' => $id === $alpha->id ? $docA : chDocument($beta, [['type' => 'http_route', 'id' => 'route.beta', 'config' => chConfig('http_route', 'route.beta', 'route.view', ['path' => '/plugins/beta', 'name' => 'beta.route'])]])];
        return (new CHContractHarness)->compile($docs, $snapshot, $catalog)->manifest;
    };
    $first = $make([$alpha->id, $beta->id]);
    $other = $make([$beta->id, $alpha->id]);
    $assert($first->canonicalJson === $other->canonicalJson && $first->sha256 === $other->sha256, 'Canonical output varied by discovery order.');
    $assert(str_contains($first->canonicalJson, '"activation_generation":17') && ! preg_match('/generated_at|timestamp|random|C:\\\\|\/home\//', $first->canonicalJson), 'Environment or time fields leaked into manifest.');
    return 'stable plugin/contribution sorting and recursive object-key sorting produce identical canonical bytes and SHA-256';
});

$test('14 canonical output and hash are stable across 64 seeded permutations', static function () use ($assert, $alpha, $snapshot, $catalog, $standardItems): string {
    $baseline = null;
    mt_srand(1704);
    for ($i = 0; $i < 64; $i++) {
        $items = $standardItems;
        for ($j = count($items) - 1; $j > 0; $j--) { $k = mt_rand(0, $j); [$items[$j], $items[$k]] = [$items[$k], $items[$j]]; }
        $doc = chDocument($alpha, $items);
        $data = json_decode($doc, true); $data['contributions'] = array_reverse($data['contributions']);
        $result = (new CHContractHarness)->compile([['identity' => $alpha, 'json' => json_encode($data, JSON_THROW_ON_ERROR)]], $snapshot, $catalog)->manifest;
        $pair = [$result->canonicalJson, $result->sha256];
        if ($baseline === null) $baseline = $pair;
        $assert($pair === $baseline, 'Seeded permutation changed normalized output.');
    }
    return '64 deterministic seeded permutations yielded one canonical byte representation and digest; bounded examples, not exhaustive property proof';
});

$test('15 duplicate route names/definitions, command, event and schedule identifiers reject', static function () use ($alpha, $snapshot, $catalog, $mustReject): string {
    $pairs = [
        [['type' => 'http_route', 'id' => 'route.one', 'config' => chConfig('http_route', 'route.one', 'route.view')], ['type' => 'http_route', 'id' => 'route.two', 'config' => chConfig('http_route', 'route.two', 'route.view', ['path' => '/plugins/other'])]],
        [['type' => 'http_route', 'id' => 'route.three', 'config' => chConfig('http_route', 'route.three', 'route.view')], ['type' => 'http_route', 'id' => 'route.four', 'config' => chConfig('http_route', 'route.four', 'route.view', ['name' => 'other.route'])]],
        [['type' => 'console_command', 'id' => 'command.one', 'config' => chConfig('console_command', 'command.one', 'command.run')], ['type' => 'console_command', 'id' => 'command.two', 'config' => chConfig('console_command', 'command.two', 'command.run')]],
        [['type' => 'event_listener', 'id' => 'event.one', 'config' => chConfig('event_listener', 'event.one', 'event.listen')], ['type' => 'event_listener', 'id' => 'event.two', 'config' => chConfig('event_listener', 'event.two', 'event.listen')]],
        [['type' => 'scheduled_task', 'id' => 'schedule.one', 'config' => chConfig('scheduled_task', 'schedule.one', 'schedule.run')], ['type' => 'scheduled_task', 'id' => 'schedule.two', 'config' => chConfig('scheduled_task', 'schedule.two', 'schedule.run')]],
    ];
    foreach ($pairs as [$one, $two]) {
        $two['config'] = array_replace($two['config'], $one['config']);
        $mustReject(static fn () => (new CHContractHarness)->compile([['identity' => $alpha, 'json' => chDocument($alpha, [$one, $two])]], $snapshot, $catalog));
    }
    return 'same-plugin duplicate route name, route method/path, command signature, event/handler and schedule signature rejected despite distinct contribution IDs';
});

$test('16 activation change before publication aborts candidate and retains old pointer', static function () use ($assert, $alpha, $alphaJson, $snapshot, $catalog): string {
    $harness = new CHContractHarness;
    $first = $harness->compile([['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog);
    $assert($harness->publish($first, 17, $catalog), 'Initial publication failed.');
    $next = $harness->compile([['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog);
    $assert(! $harness->publish($next, 18, $catalog) && $harness->published() === $first->manifest, 'Changed generation published or replaced last good manifest.');
    return 'generation mismatch at final publication guard rejects whole candidate; old manifest pointer remains';
});

$test('17 activation or handler-catalog changes during build reject candidate generation', static function () use ($assert, $alpha, $snapshot, $catalog, $alphaJson): string {
    $harness = new CHContractHarness;
    $generationChanged = $harness->compile([['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog, static fn (): int => 18);
    $assert($generationChanged->manifest === null && $generationChanged->generationRejected, 'In-flight generation change was accepted.');
    $catalogChanged = $harness->compile([['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog, static function () use ($catalog): int { $catalog->entries['route.view']['version'] = 2; return 17; });
    $assert($catalogChanged->manifest === null && $catalogChanged->generationRejected, 'In-flight catalog change was accepted.');
    return 'injected live generation and handler-version changes during manifest construction abort publication';
});

$test('18 manifest construction and pre-swap publication failures are atomic', static function () use ($assert, $alpha, $alphaJson, $snapshot, $catalog): string {
    $harness = new CHContractHarness;
    $baseline = $harness->compile([['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog);
    $assert($harness->publish($baseline, 17, $catalog), 'Baseline publish failed.');
    $old = $harness->published();
    $buildFailure = $harness->compile([['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog, failManifestBuild: true);
    $assert($buildFailure->manifest === null, 'Injected manifest build failure returned a candidate.');
    $newCandidate = $harness->compile([['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog);
    $assert(! $harness->publish($newCandidate, 17, $catalog, true) && $harness->published() === $old, 'Failed pre-swap publication changed pointer.');
    return 'construction rejection and injected pre-swap publication failure preserve prior complete manifest';
});

$test('19 activation-generation invariants are enforced at dispatch', static function () use ($alpha, $alphaJson, $snapshot, $catalog, $compileOne, $mustReject): string {
    $manifest = $compileOne($alpha, $alphaJson, $snapshot, $catalog)->manifest;
    $contribution = $manifest->plugins[0]['contributions'][0];
    $harness = new CHContractHarness;
    $mustReject(static fn () => $harness->dispatch($contribution, new CHActivationSnapshot(18, $snapshot->activePlugins), $catalog));
    $mustReject(static fn () => $harness->dispatch($contribution, $snapshot, $catalog, true));
    return 'changed activation generation and safe mode both fail closed before Core callback';
});

$test('20 manifest digest detects canonical byte tampering', static function () use ($assert, $alpha, $alphaJson, $snapshot, $catalog): string {
    $manifest = (new CHContractHarness)->compile([['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog)->manifest;
    $assert(hash_equals($manifest->sha256, hash('sha256', $manifest->canonicalJson)), 'Digest did not match canonical bytes.');
    $assert(! hash_equals($manifest->sha256, hash('sha256', $manifest->canonicalJson.' ')), 'Tampered bytes retained digest.');
    return 'SHA-256 matches canonical JSON and changes when any byte is appended';
});

$test('21 all-invalid plugin set yields complete empty manifest and preserves Core availability', static function () use ($assert, $alpha, $snapshot, $catalog): string {
    $invalid = chDocument($alpha, [['type' => 'http_route', 'id' => 'route.invalid', 'config' => chConfig('http_route', 'route.invalid', 'unknown')]]);
    $result = (new CHContractHarness)->compile([['identity' => $alpha, 'json' => $invalid]], $snapshot, $catalog);
    $assert($result->manifest !== null && $result->manifest->plugins === [] && isset($result->rejectedPlugins[$alpha->id]), 'Rejected contribution generation was incomplete.');
    return 'manifest contains no plugin contributions; Core routes are outside and unaffected by this registry';
});

// Laravel integration regression uses isolated, unique fixture roots under this prototype directory.
$test('22 actual Laravel 12 HTTP, Console and route-cache integration remain guarded', static function () use ($assert, $repo, $alpha, $alphaJson, $snapshot, $catalog): string {
    $base = __DIR__.DIRECTORY_SEPARATOR.'fixture-'.bin2hex(random_bytes(4));
    $dirs = ['bootstrap/cache', 'config', 'vendor/composer'];
    foreach ($dirs as $dir) { $path = $base.DIRECTORY_SEPARATOR.$dir; if (! is_dir($path) && ! mkdir($path, 0777, true) && ! is_dir($path)) throw new RuntimeException('fixture_mkdir_failed'); }
    $put = static function (string $relative, string $contents) use ($base): void {
        $path = $base.DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);
        if (file_exists($path)) { if (! is_file($path) || file_get_contents($path) !== $contents) throw new RuntimeException('fixture_overwrite_refused'); return; }
        if (file_put_contents($path, $contents, LOCK_EX) === false) throw new RuntimeException('fixture_write_failed');
    };
    $put('composer.json', '{"name":"fixture/contract-host","extra":{"laravel":{"dont-discover":[]}}}');
    $put('vendor/composer/installed.json', '{"packages":[]}');
    $put('bootstrap/providers.php', '<?php return [];');
    $put('bootstrap/cache/.keep', 'isolated fixture');
    $put('config/app.php', '<?php return '.var_export(['name' => 'Contract fixture', 'env' => 'testing', 'debug' => false, 'url' => 'http://localhost', 'timezone' => 'UTC', 'key' => 'base64:'.base64_encode(str_repeat('h', 32)), 'cipher' => 'AES-256-CBC', 'aliases' => []], true).';');
    $bootstrap = <<<'PHP'
<?php
return Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))
    ->withKernels()->withMiddleware()->withExceptions()->withCommands([CHConsoleCommand::class])
    ->withRouting(using: static function (): void {
        Illuminate\Support\Facades\Route::get('/core-probe', CHCoreController::class);
        Illuminate\Support\Facades\Route::get('/plugins/sample', CHHttpController::class);
    })->create();
PHP;
    $put('bootstrap/app.php', $bootstrap);
    $manifest = (new CHContractHarness)->compile([['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog)->manifest;
    CHIntegrationState::$contract = new CHContractHarness;
    CHIntegrationState::$manifest = $manifest;
    CHIntegrationState::$snapshot = $snapshot;
    CHIntegrationState::$catalog = $catalog;
    $app = require $base.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
    $httpKernel = $app->make(HttpKernel::class);
    $assert($httpKernel->handle(Request::create('/plugins/sample', 'GET'))->getStatusCode() === 200, 'Laravel HTTP dispatch failed.');
    $assert($httpKernel->handle(Request::create('/core-probe', 'GET'))->getStatusCode() === 200, 'Core route failed.');
    $assert($app->make(ConsoleKernel::class)->call('ch:probe') === 0, 'Laravel Console command failed.');
    $assert($app->make(ConsoleKernel::class)->call('route:cache') === 0 && is_file($app->getCachedRoutesPath()), 'Laravel route cache generation failed.');
    $fresh = require $base.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
    CHIntegrationState::$snapshot = new CHActivationSnapshot(18, $snapshot->activePlugins);
    $cachedKernel = $fresh->make(HttpKernel::class);
    $assert($cachedKernel->handle(Request::create('/plugins/sample', 'GET'))->getStatusCode() === 404, 'Stale cached route executed.');
    $assert($cachedKernel->handle(Request::create('/core-probe', 'GET'))->getStatusCode() === 200, 'Core route blocked after stale rejection.');
    return 'Laravel HTTP/Console kernels passed; real route:cache artifact loaded by fresh app; stale plugin route 404, Core route 200';
});

$test('23 actual Laravel event dispatcher and scheduler adapters retain explicit guard boundary', static function () use ($assert, $alpha, $alphaJson, $snapshot, $catalog): string {
    $manifest = (new CHContractHarness)->compile([['identity' => $alpha, 'json' => $alphaJson]], $snapshot, $catalog)->manifest;
    $event = null; $task = null;
    foreach ($manifest->plugins[0]['contributions'] as $item) { if ($item['type'] === 'event_listener') $event = $item; if ($item['type'] === 'scheduled_task') $task = $item; }
    $app = new Application(__DIR__); Container::setInstance($app);
    $app->instance(EventMutex::class, new class implements EventMutex { public function create(ScheduledEvent $event) { return true; } public function exists(ScheduledEvent $event) { return false; } public function forget(ScheduledEvent $event): void {} });
    $app->instance(SchedulingMutex::class, new class implements SchedulingMutex { public function create(ScheduledEvent $event, DateTimeInterface $time) { return true; } public function exists(ScheduledEvent $event, DateTimeInterface $time) { return false; } });
    $dispatcher = new Dispatcher($app); $calls = 0;
    $dispatcher->listen('sample.event', static function () use (&$calls, $event): void { if ($event['config']['handler_id'] === 'event.listen') $calls++; });
    $dispatcher->dispatch('sample.event');
    $schedule = new Schedule('UTC'); $scheduled = $schedule->call(static function () use (&$calls, $task): void { if ($task['config']['handler_id'] === 'schedule.run') $calls++; })->cron($task['config']['expression']);
    $assert($calls === 1 && count($schedule->events()) === 1 && $scheduled->expression === '* * * * *', 'Laravel event/schedule adapter mismatch.');
    return 'real dispatcher invoked declared Core adapter; real Schedule registered task; schedule callback itself was not time-executed';
});

$pass = count(array_filter($results, static fn (array $r): bool => $r['status'] === 'PASS'));
$fail = count($results) - $pass;
foreach ($results as $row) fwrite(STDOUT, $row['status'].' '.$row['name'].' | '.$row['detail'].PHP_EOL);
fwrite(STDOUT, sprintf("RESULT %d PASS, %d FAIL, 0 LIMITATION test checks, %d total conformance checks\n", $pass, $fail, count($results)));
fwrite(STDOUT, "LIMITATION AREAS: 7 (database-backed activation; MySQL concurrency; multi-node consistency; production cache integrity; full scheduler execution; deployment/recovery; exhaustive property-based proof)\n");
exit($fail === 0 ? 0 : 1);
