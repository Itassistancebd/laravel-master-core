<?php

use Illuminate\Foundation\PackageManifest;
use Illuminate\Filesystem\Filesystem;
use MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard;

[$script, $projectRoot, $autoloadPath] = $argv;

require $autoloadPath;

$manifest = new PackageManifest(new Filesystem, $projectRoot, $projectRoot.'/bootstrap/cache/packages.php');
$manifest->vendorPath = $projectRoot.'/vendor';

try {
    PluginProviderMetadataGuard::validateAndRefresh($manifest);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage());
    exit(1);
}
