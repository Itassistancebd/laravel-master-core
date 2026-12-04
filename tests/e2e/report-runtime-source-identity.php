<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$loader = require __DIR__.'/autoload-workspace-packages.php';
$packageMetadata = json_decode((string) file_get_contents($root.'/vendor/composer/installed.json'), true, 64, JSON_THROW_ON_ERROR);
$runtimePackage = null;
foreach ($packageMetadata['packages'] ?? [] as $package) {
    if (($package['name'] ?? null) === 'itassistance-bd/laravel-master-core-plugin-runtime') {
        $runtimePackage = $package;
        break;
    }
}
if (! is_array($runtimePackage)) {
    throw new RuntimeException('Installed Plugin Runtime package identity is missing.');
}

$classes = [
    'Plugin Runtime provider' => MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider::class,
    'Audit Logs provider' => MasterCore\AuditLogs\Providers\AuditLogsServiceProvider::class,
    'Roles & Permissions provider' => MasterCore\RolesPermissions\Providers\RolesPermissionsServiceProvider::class,
    'P-04 provider guard' => MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard::class,
];
$resolved = [];
foreach ($classes as $label => $class) {
    $path = (new ReflectionClass($class))->getFileName();
    if (! is_string($path)) {
        throw new RuntimeException("Could not resolve {$label} source path.");
    }
    $resolved[$label] = realpath($path) ?: $path;
}

$workspaceRuntime = realpath($root.'/packages/core/plugin-runtime');
$installedRuntime = realpath($root.'/vendor/itassistance-bd/laravel-master-core-plugin-runtime');
$useInstalledRuntime = getenv('E2E_PLUGIN_RUNTIME_SOURCE') === 'installed';
$runtimeSourceRoot = $useInstalledRuntime ? $installedRuntime : $workspaceRuntime;
$workspaceGuard = $root.'/packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php';
$installedGuard = $root.'/vendor/itassistance-bd/laravel-master-core-plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php';
if (! is_string($runtimeSourceRoot) ||
    ! str_starts_with(str_replace('\\', '/', $resolved['Plugin Runtime provider']), str_replace('\\', '/', $runtimeSourceRoot).'/') ||
    realpath($resolved['P-04 provider guard']) !== realpath($installedGuard) ||
    hash_file('sha256', $workspaceGuard) !== hash_file('sha256', $installedGuard)) {
    throw new RuntimeException('Runtime source mapping or installed P-04 guard identity differs from the selected isolated test policy.');
}

$workspaceRoutes = $root.'/packages/core/plugin-runtime/routes/api.php';
$installedRoutes = $root.'/vendor/itassistance-bd/laravel-master-core-plugin-runtime/routes/api.php';
printf("Installed Plugin Runtime: %s %s (source reference %s)\n", $runtimePackage['name'], $runtimePackage['version'], $runtimePackage['dist']['reference'] ?? 'unavailable');
printf("Installed package path: %s\n", $installedRuntime ?: $root.'/vendor/itassistance-bd/laravel-master-core-plugin-runtime');
printf("Workspace package path: %s\n", $workspaceRuntime ?: $root.'/packages/core/plugin-runtime');
printf("Selected Plugin Runtime source mode: %s\n", $useInstalledRuntime ? 'installed package' : 'workspace loader');
foreach ($resolved as $label => $path) {
    printf("Resolved %s: %s\n", $label, $path);
}
printf("P-04 guard implementation: %s\n", MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard::implementationId());
printf("P-04 guard SHA-256: %s\n", hash_file('sha256', $installedGuard));
printf("Workspace Plugin Runtime routes SHA-256: %s\n", hash_file('sha256', $workspaceRoutes));
printf("Installed Plugin Runtime routes SHA-256: %s\n", hash_file('sha256', $installedRoutes));
printf("Workspace route has audit-events: %s\n", str_contains((string) file_get_contents($workspaceRoutes), "'/{pluginId}/audit-events'") ? 'yes' : 'no');
printf("Installed route has audit-events: %s\n", str_contains((string) file_get_contents($installedRoutes), "'/{pluginId}/audit-events'") ? 'yes' : 'no');
