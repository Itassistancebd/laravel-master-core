<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\PackageManifest;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Allow Sanctum to authenticate same-origin SPA API requests with the web session.
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

$guardClass = PluginProviderMetadataGuard::class;
$expectedGuardPath = $app->basePath('vendor/itassistance-bd/laravel-master-core-plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php');
if (! class_exists($guardClass) || ! method_exists($guardClass, 'implementationId')) {
    throw new RuntimeException('The installed Plugin Runtime provider guard is missing, stale, or incompatible.');
}

$loadedGuardPath = (new ReflectionClass($guardClass))->getFileName();

if (! defined($guardClass.'::IMPLEMENTATION_ID') ||
    $guardClass::implementationId() !== PluginProviderMetadataGuard::IMPLEMENTATION_ID ||
    ! is_string($loadedGuardPath) || realpath($loadedGuardPath) !== realpath($expectedGuardPath)) {
    throw new RuntimeException('The installed Plugin Runtime provider guard is missing, stale, or incompatible.');
}

$verifiedReleaseResult = $GLOBALS['master_core_verified_release_result'] ?? null;
if ($verifiedReleaseResult !== null &&
    (! class_exists(\MasterCoreReleaseIntegrityResult::class, false) ||
        ! $verifiedReleaseResult instanceof \MasterCoreReleaseIntegrityResult)) {
    throw new RuntimeException('The authenticated release verification result is invalid.');
}

PluginProviderMetadataGuard::validateAndRefresh($app->make(PackageManifest::class), $verifiedReleaseResult);
$app->instance('routes.cached', false);

return $app;
