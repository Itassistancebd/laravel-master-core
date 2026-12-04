<?php

$root = dirname(__DIR__, 2);
require __DIR__.'/verify-release-integrity.php';
$loader = require $root.'/vendor/autoload.php';

// Keep the startup security guard pinned to the installed implementation checked by
// bootstrap/app.php. By default, remap selected packages to workspace sources for
// source-level tests; installed Runtime acceptance opts out of only that mapping.
$guardClass = MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard::class;
$installedGuardPath = $root.'/vendor/itassistance-bd/laravel-master-core-plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php';
$workspaceGuardPath = $root.'/packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php';
if (! class_exists($guardClass) || ! method_exists($guardClass, 'implementationId')) {
    throw new RuntimeException('Browser QA could not load the installed Plugin Runtime security guard.');
}
$loadedGuardPath = (new ReflectionClass($guardClass))->getFileName();
if (! is_string($loadedGuardPath) || realpath($loadedGuardPath) !== realpath($installedGuardPath) ||
    ! defined($guardClass.'::IMPLEMENTATION_ID') || $guardClass::implementationId() !== $guardClass::IMPLEMENTATION_ID ||
    ! is_file($workspaceGuardPath) || hash_file('sha256', $loadedGuardPath) !== hash_file('sha256', $workspaceGuardPath)) {
    throw new RuntimeException('Browser QA refused workspace source loading because the installed P-04 guard differs from the approved workspace guard.');
}

$useInstalledRuntime = getenv('E2E_PLUGIN_RUNTIME_SOURCE') === 'installed';
$packages = [
    'MasterCore\\AuditLogs\\' => [
        $root.'/vendor/example/laravel-master-core-audit-logs/src/',
        $root.'/packages/core/audit-logs/src/',
    ],
    'MasterCore\\RolesPermissions\\' => [
        $root.'/vendor/example/laravel-master-core-roles-permissions/src/',
        $root.'/packages/core/roles-permissions/src/',
    ],
];
if (! $useInstalledRuntime) {
    $packages['MasterCore\\PluginRuntime\\'] = [
        $root.'/vendor/itassistance-bd/laravel-master-core-plugin-runtime/src/',
        $root.'/packages/core/plugin-runtime/src/',
    ];
}

$classMap = [];
foreach ($loader->getClassMap() as $class => $installedPath) {
    foreach ($packages as $prefix => [$installedRoot, $workspaceRoot]) {
        $resolvedInstalledPath = realpath($installedPath);
        $resolvedInstalledRoot = realpath($installedRoot);
        if (! is_string($resolvedInstalledPath) || ! is_string($resolvedInstalledRoot)) {
            continue;
        }
        $normalizedPath = str_replace('\\', '/', $resolvedInstalledPath);
        $normalizedInstalledRoot = rtrim(str_replace('\\', '/', $resolvedInstalledRoot), '/').'/';
        if ($class === $guardClass || ! str_starts_with($class, $prefix) || ! str_starts_with($normalizedPath, $normalizedInstalledRoot)) {
            continue;
        }
        $relativePath = substr($normalizedPath, strlen($normalizedInstalledRoot));
        $workspacePath = $workspaceRoot.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if (is_file($workspacePath)) {
            $classMap[$class] = $workspacePath;
        }
        break;
    }
}
$loader->addClassMap($classMap);
foreach ($packages as $prefix => [, $workspaceRoot]) {
    $loader->addPsr4($prefix, $workspaceRoot, true);
}

return $loader;
