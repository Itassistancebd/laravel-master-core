<?php

// Invoked only by the opt-in integration test. It never prepares or tears down schema.
require_once __DIR__.'/IsolatedLifecycleMySqlTarget.php';
require_once __DIR__.'/IsolatedRuntimeAuditFixture.php';

use Illuminate\Contracts\Console\Kernel;
use MasterCore\PluginRuntime\Contracts\RuntimeActorProvider;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Operations\DatabaseRuntimeLifecycleWriter;
use MasterCore\PluginRuntime\Operations\PersistentRuntimeLeaseManager;
use MasterCore\PluginRuntime\Operations\RuntimeActor;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleEligibilityResult;
use MasterCore\PluginRuntime\Operations\RuntimeLifecycleRequest;
use MasterCore\PluginRuntime\Operations\RuntimeOperationStateMachine;
use MasterCore\PluginRuntime\Operations\RuntimeOperationType;
use MasterCore\PluginRuntime\Repositories\DatabaseRuntimeOperationAdmission;
use MasterCore\PluginRuntime\Tests\Integration\IsolatedLifecycleMySqlTarget;
use MasterCore\PluginRuntime\Tests\Integration\IsolatedRuntimeAuditFixture;

IsolatedLifecycleMySqlTarget::assertAuthorized();
set_time_limit(30);
ini_set('display_errors', '0');
ob_start(static fn (string $output): string => '');
$input = json_decode((string) ($argv[1] ?? ''), true, 512, JSON_THROW_ON_ERROR);
if (! is_array($input) || ! in_array($input['type'] ?? null, ['activate', 'deactivate'], true)
    || count($input) !== 3 || ! is_string($input['key'] ?? null)
    || preg_match('/\A[A-Za-z0-9][A-Za-z0-9._~-]{0,127}\z/D', $input['key']) !== 1
    || ! is_int($input['generation'] ?? null) || $input['generation'] < 0) {
    throw new LogicException('Invalid lifecycle worker request.');
}

// Application bootstrap must not inherit a usable project MySQL connection.
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '', 'DB_SOCKET' => '',
    'DB_HOST' => '192.0.2.1', 'DB_PORT' => '1', 'DB_USERNAME' => 'runtime_test_bootstrap_denied',
    'DB_PASSWORD' => 'runtime_test_bootstrap_denied'] as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}
putenv('PLUGIN_RUNTIME_TEST_SOURCE=workspace');
require dirname(__DIR__).'/bootstrap.php';
$app = require dirname(__DIR__, 5).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
IsolatedLifecycleMySqlTarget::configure($app->make('db'));
$db = $app->make('db')->connection('plugin_runtime');
$identity = $db->selectOne('SELECT VERSION() AS version, @@port AS port, DATABASE() AS name');
IsolatedLifecycleMySqlTarget::assertServerIdentity((string) $identity->version, (int) $identity->port, (string) $identity->name);
$connectionId = (int) $db->selectOne('SELECT CONNECTION_ID() AS id')->id;

$actors = new class implements RuntimeActorProvider {
    public function currentActor(): ?RuntimeActor { return new RuntimeActor('web_user', '42'); }
};
$eligibility = new class implements RuntimeLifecycleEligibilityVerifier {
    public function verify(RuntimeLifecycleRequest $request): RuntimeLifecycleEligibilityResult
    { return RuntimeLifecycleEligibilityResult::eligible(); }
};
$release = new class implements VerifiedApplicationReleaseProvider {
    public function verifiedReleaseId(): ?string { return 'release-1'; }
};
IsolatedRuntimeAuditFixture::bindAuthenticatedWebRequest();
$audit = IsolatedRuntimeAuditFixture::productionLogger($app->make('db'));
$writer = new DatabaseRuntimeLifecycleWriter($app->make('db'), $actors, $eligibility,
    new DatabaseRuntimeOperationAdmission($app->make('db'), $actors, $eligibility),
    new PersistentRuntimeLeaseManager($app->make('db')), $audit, $release, new RuntimeOperationStateMachine);
$db->statement('SET SESSION innodb_lock_wait_timeout = 15');
$request = new RuntimeLifecycleRequest($input['key'], RuntimeOperationType::from($input['type']),
    'com.example.billing', 'example/master-core-plugin-billing', '1.0.0', str_repeat('a', 64),
    str_repeat('b', 64), 'release-1', $input['generation']);
fwrite(STDOUT, json_encode(['ready' => true, 'connection_id' => $connectionId], JSON_THROW_ON_ERROR)."\n");
fflush(STDOUT);
if (trim((string) fgets(STDIN)) !== 'GO') {
    throw new LogicException('Worker barrier was not released.');
}
fwrite(STDOUT, json_encode(['attempting' => true, 'connection_id' => $connectionId], JSON_THROW_ON_ERROR)."\n");
fflush(STDOUT);
try {
    $result = $writer->execute($request);
    $output = ['status' => 'succeeded', 'operation_id' => $result->operationId,
        'generation' => $result->generation, 'changed' => $result->stateChanged, 'replayed' => $result->replayed];
} catch (Throwable $exception) {
    $output = ['status' => 'rejected', 'reason' => $exception instanceof \MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException
        ? $exception->reasonCode : 'unexpected_exception'];
}
fwrite(STDOUT, json_encode($output, JSON_THROW_ON_ERROR)."\n");
