<?php

if (! defined('LARAVEL_START')) {
    define('LARAVEL_START', microtime(true));
}

$root = dirname(__DIR__, 2);
require_once $root.'/bootstrap/release_integrity.php';
$releaseIntegrity = MasterCoreReleaseIntegrityVerifier::verify($root);
if ($releaseIntegrity->isFailure()) {
    fwrite(STDERR, "Browser test release verification failed.\n");
    exit(78);
}

define('MASTER_CORE_RELEASE_VERIFICATION_STATUS', $releaseIntegrity->isProductionVerified()
    ? 'PRODUCTION_VERIFIED'
    : 'NON_PRODUCTION_UNVERIFIED');
if ($releaseIntegrity->isProductionVerified() && is_string($releaseIntegrity->releaseId)) {
    define('MASTER_CORE_VERIFIED_RELEASE_ID', $releaseIntegrity->releaseId);
}

$GLOBALS['master_core_verified_release_result'] = $releaseIntegrity;
