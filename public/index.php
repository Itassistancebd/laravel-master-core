<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Verify the release before maintenance PHP, Composer autoload, or Laravel bootstrap.
require __DIR__.'/../bootstrap/release_integrity.php';
$releaseIntegrity = MasterCoreReleaseIntegrityVerifier::verify(dirname(__DIR__));
if ($releaseIntegrity->isFailure()) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Service Unavailable\n";
    exit(1);
}
define('MASTER_CORE_RELEASE_VERIFICATION_STATUS', $releaseIntegrity->isProductionVerified()
    ? 'PRODUCTION_VERIFIED'
    : 'NON_PRODUCTION_UNVERIFIED');
if ($releaseIntegrity->isProductionVerified() && is_string($releaseIntegrity->releaseId)) {
    define('MASTER_CORE_VERIFIED_RELEASE_ID', $releaseIntegrity->releaseId);
}
if ($releaseIntegrity->isDevelopmentUnverified()) {
    header('X-Master-Core-Release-Verification: NON-PRODUCTION-UNVERIFIED');
}

// Process-local handoff of the actual verifier-issued result. The Provider
// Guard validates issuance and evidence authenticity before provider loading.
$GLOBALS['master_core_verified_release_result'] = $releaseIntegrity;

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
