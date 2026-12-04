<?php

$installedAutoload = getenv('PLUGIN_RUNTIME_TEST_AUTOLOAD') ?: dirname(__DIR__, 4).'/vendor/autoload.php';

if (! is_file($installedAutoload)) {
    throw new RuntimeException('The installed Composer autoloader for Plugin Runtime tests is unavailable.');
}

// New independent data-only foundations are exercised from workspace source without
// changing the installed package or Composer's root autoload graph.
$loader = require $installedAutoload;
require_once dirname(__DIR__, 4).'/bootstrap/release_integrity.php';
$guardTestProcess = getenv('PLUGIN_PROVIDER_METADATA_GUARD_TEST') === '1';
$releaseFixtureRequested = getenv('PLUGIN_CATALOG_API_TEST_RELEASE') === '1' || getenv('PLUGIN_RUNTIME_TEST_RELEASE') === '1';
$productionReleaseFixture = $releaseFixtureRequested && ! $guardTestProcess;
if (! $releaseFixtureRequested) {
    $releaseResult = MasterCoreReleaseIntegrityVerifier::verify(dirname(__DIR__, 4));
    if ($releaseResult->isFailure() || ! $releaseResult->isDevelopmentUnverified() || $releaseResult->code !== 'development_mode') {
        throw new RuntimeException('The verifier did not issue the authorized Plugin Runtime test development result.');
    }
    if (defined('MASTER_CORE_RELEASE_VERIFICATION_STATUS') &&
        constant('MASTER_CORE_RELEASE_VERIFICATION_STATUS') !== 'NON_PRODUCTION_UNVERIFIED') {
        throw new RuntimeException('The Plugin Runtime test release verification status is inconsistent.');
    }
    if (! defined('MASTER_CORE_RELEASE_VERIFICATION_STATUS')) {
        define('MASTER_CORE_RELEASE_VERIFICATION_STATUS', 'NON_PRODUCTION_UNVERIFIED');
    }
    $GLOBALS['master_core_verified_release_result'] = $releaseResult;
}
$loader->addPsr4('MasterCore\\PluginRuntime\\Installation\\', __DIR__.'/../src/Installation/', true);
$loader->addPsr4('MasterCore\\PluginRuntime\\Publication\\', __DIR__.'/../src/Publication/', true);
$loader->addPsr4('MasterCore\\PluginRuntime\\Repositories\\', __DIR__.'/../src/Repositories/', true);
$loader->addPsr4('MasterCore\\PluginRuntime\\Exceptions\\', __DIR__.'/../src/Exceptions/', true);
$loader->addPsr4('MasterCore\\PluginRuntime\\Configuration\\', __DIR__.'/../src/Configuration/');
$loader->addPsr4('MasterCore\\PluginRuntime\\Contributions\\', __DIR__.'/../src/Contributions/');
$loader->addPsr4('MasterCore\\PluginRuntime\\Http\\Controllers\\', __DIR__.'/../src/Http/Controllers/', true);
$loader->addPsr4('MasterCore\\PluginRuntime\\Http\\Requests\\', __DIR__.'/../src/Http/Requests/', true);
$loader->addPsr4('MasterCore\\PluginRuntime\\Providers\\', __DIR__.'/../src/Providers/', true);
$loader->addPsr4('MasterCore\\AuditLogs\\', __DIR__.'/../../audit-logs/src/', true);
$loader->addPsr4('MasterCore\\RolesPermissions\\', __DIR__.'/../../roles-permissions/src/', true);
require_once __DIR__.'/Fixtures/GuardTestProcessExtension.php';
$loader->addClassMap([
    MasterCore\AuditLogs\Casts\UtcTimestamp::class => __DIR__.'/../../audit-logs/src/Casts/UtcTimestamp.php',
    MasterCore\AuditLogs\Contracts\AuditLogger::class => __DIR__.'/../../audit-logs/src/Contracts/AuditLogger.php',
    MasterCore\AuditLogs\Contracts\ConnectionAwareAuditLogger::class => __DIR__.'/../../audit-logs/src/Contracts/ConnectionAwareAuditLogger.php',
    MasterCore\AuditLogs\Models\AuditEvent::class => __DIR__.'/../../audit-logs/src/Models/AuditEvent.php',
    MasterCore\AuditLogs\Providers\AuditLogsServiceProvider::class => __DIR__.'/../../audit-logs/src/Providers/AuditLogsServiceProvider.php',
    MasterCore\AuditLogs\Console\PurgeExpiredAuditEventsCommand::class => __DIR__.'/../../audit-logs/src/Console/PurgeExpiredAuditEventsCommand.php',
    MasterCore\AuditLogs\Services\DatabaseAuditLogger::class => __DIR__.'/../../audit-logs/src/Services/DatabaseAuditLogger.php',
    MasterCore\AuditLogs\Support\AuditEventCatalog::class => __DIR__.'/../../audit-logs/src/Support/AuditEventCatalog.php',
    MasterCore\RolesPermissions\Providers\RolesPermissionsServiceProvider::class => __DIR__.'/../../roles-permissions/src/Providers/RolesPermissionsServiceProvider.php',
    MasterCore\PluginRuntime\Installation\DataOnlyPluginInstaller::class => __DIR__.'/../src/Installation/DataOnlyPluginInstaller.php',
    MasterCore\PluginRuntime\Installation\PluginInstallationRecoveryStatus::class => __DIR__.'/../src/Installation/PluginInstallationRecoveryStatus.php',
    MasterCore\PluginRuntime\Installation\PluginInstallationResult::class => __DIR__.'/../src/Installation/PluginInstallationResult.php',
    MasterCore\PluginRuntime\Installation\PluginInstallationState::class => __DIR__.'/../src/Installation/PluginInstallationState.php',
    MasterCore\PluginRuntime\Http\Controllers\PluginCatalogController::class => __DIR__.'/../src/Http/Controllers/PluginCatalogController.php',
    MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider::class => __DIR__.'/../src/Providers/PluginRuntimeServiceProvider.php',
    MasterCore\PluginRuntime\Manifest\PluginManifestValidator::class => __DIR__.'/../src/Manifest/PluginManifestValidator.php',
    MasterCore\PluginRuntime\Manifest\ManifestErrorCode::class => __DIR__.'/../src/Manifest/ManifestErrorCode.php',
    MasterCore\PluginRuntime\Data\PluginManifest::class => __DIR__.'/../src/Data/PluginManifest.php',
    MasterCore\PluginRuntime\Contracts\PublicationAuditRecorder::class => __DIR__.'/../src/Contracts/PublicationAuditRecorder.php',
    MasterCore\PluginRuntime\Contracts\PublicationAuthorizer::class => __DIR__.'/../src/Contracts/PublicationAuthorizer.php',
    MasterCore\PluginRuntime\Contracts\PublicationRepository::class => __DIR__.'/../src/Contracts/PublicationRepository.php',
    MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher::class => __DIR__.'/../src/Support/CanonicalPackageContentHasher.php',
    MasterCore\PluginRuntime\Tests\Fixtures\PluginPublicationTestSchema::class => __DIR__.'/Fixtures/PluginPublicationTestSchema.php',
    MasterCore\PluginRuntime\Tests\Fixtures\PublicationPackageFixture::class => __DIR__.'/Fixtures/PublicationPackageFixture.php',
]);

// The authenticated Catalog API suite opts into an isolated, verifier-issued
// production release fixture. The fixture sets Laravel's base path and result
// before the framework test case attempts to bootstrap the application.
if ($productionReleaseFixture) {
    require_once __DIR__.'/Fixtures/PluginCatalogApiReleaseFixture.php';
    $fixtureGuardPath = PluginCatalogApiReleaseFixture::create(dirname(__DIR__, 4));
    $auditLoggerClass = MasterCore\AuditLogs\Services\DatabaseAuditLogger::class;
    if (class_exists($auditLoggerClass, false)) {
        throw new RuntimeException('The fixture audit logger was loaded before its class map override.');
    }
    $fixtureAuditLoggerPath = dirname($fixtureGuardPath, 6).'/packages/core/audit-logs/src/Services/DatabaseAuditLogger.php';
    if (! is_file($fixtureAuditLoggerPath)) {
        throw new RuntimeException('The fixture audit logger source is unavailable.');
    }
    $loader->addClassMap([
        MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard::class => $fixtureGuardPath,
        $auditLoggerClass => $fixtureAuditLoggerPath,
    ]);
}

$guardClass = MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard::class;
$authoritativeSource = __DIR__.'/../src/Bootstrap/PluginProviderMetadataGuard.php';

if (! class_exists($guardClass) || ! method_exists($guardClass, 'implementationId')) {
    throw new RuntimeException('The Composer-installed Plugin Runtime provider guard is missing or incompatible.');
}

$installedGuard = (new ReflectionClass($guardClass))->getFileName();

if (! defined($guardClass.'::IMPLEMENTATION_ID') ||
    $guardClass::implementationId() !== $guardClass::IMPLEMENTATION_ID ||
    ! is_string($installedGuard) || ! is_file($authoritativeSource) ||
    hash_file('sha256', $installedGuard) !== hash_file('sha256', $authoritativeSource)) {
    throw new RuntimeException('The Composer-installed Plugin Runtime provider guard is stale or differs from workspace source.');
}

// Focused source-level tests may opt into workspace Runtime classes without changing
// Composer metadata or the installed P-04 Provider Guard.
if (getenv('PLUGIN_RUNTIME_TEST_SOURCE') === 'workspace') {
    $workspaceRuntime = dirname(__DIR__).'/src';
    $installedRuntime = realpath(dirname(__DIR__, 4).'/vendor/itassistance-bd/laravel-master-core-plugin-runtime/src');
    $workspaceClassMap = [];
    if ($installedRuntime !== false) {
        $installedPrefix = rtrim($installedRuntime, '/\\').DIRECTORY_SEPARATOR;
        foreach ($loader->getClassMap() as $class => $installedFile) {
            $canonicalFile = realpath($installedFile);
            if ($canonicalFile !== false && str_starts_with($canonicalFile, $installedPrefix)) {
                $relativeFile = substr($canonicalFile, strlen($installedPrefix));
                $workspaceFile = $workspaceRuntime.DIRECTORY_SEPARATOR.$relativeFile;
                if (is_file($workspaceFile)) $workspaceClassMap[$class] = $workspaceFile;
            }
        }
    }
    $workspaceClassMap += [
        MasterCore\PluginRuntime\Contracts\InvalidPluginPackageCatalog::class => $workspaceRuntime.'/Contracts/InvalidPluginPackageCatalog.php',
        MasterCore\PluginRuntime\Data\InvalidPluginPackage::class => $workspaceRuntime.'/Data/InvalidPluginPackage.php',
        MasterCore\PluginRuntime\Data\PluginPackageDiscoveryResult::class => $workspaceRuntime.'/Data/PluginPackageDiscoveryResult.php',
        MasterCore\RolesPermissions\Support\AuthorizationResolver::class => dirname(__DIR__, 2).'/roles-permissions/src/Support/AuthorizationResolver.php',
        MasterCore\RolesPermissions\Support\PermissionRegistry::class => dirname(__DIR__, 2).'/roles-permissions/src/Support/PermissionRegistry.php',
        MasterCore\RolesPermissions\Support\RoleAssignmentResolver::class => dirname(__DIR__, 2).'/roles-permissions/src/Support/RoleAssignmentResolver.php',
    ];
    $loader->addClassMap($workspaceClassMap);
    $loader->addPsr4('MasterCore\\PluginRuntime\\', $workspaceRuntime.'/', true);
    $catalogSource = (new ReflectionClass(MasterCore\PluginRuntime\Catalog\ValidatedPluginPackageCatalog::class))->getFileName();
    if (! is_string($catalogSource) || realpath($catalogSource) !== realpath($workspaceRuntime.'/Catalog/ValidatedPluginPackageCatalog.php')) {
        throw new RuntimeException('Workspace-source Runtime test mode failed to resolve its catalog from workspace source.');
    }
}

