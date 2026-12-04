<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use MasterCore\AuditLogs\Contracts\AuditLogger;
use MasterCore\RolesPermissions\Models\Permission;
use MasterCore\RolesPermissions\Models\Role;

require __DIR__.'/autoload-workspace-packages.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$adminEmail = (string) getenv('PLAYWRIGHT_ADMIN_EMAIL');
$adminPassword = (string) getenv('PLAYWRIGHT_ADMIN_PASSWORD');
$viewerEmail = (string) getenv('PLAYWRIGHT_VIEWER_EMAIL');
$viewerPassword = (string) getenv('PLAYWRIGHT_VIEWER_PASSWORD');
$pluginAdminEmail = (string) getenv('PLAYWRIGHT_PLUGIN_ADMIN_EMAIL');
$pluginAdminPassword = (string) getenv('PLAYWRIGHT_PLUGIN_ADMIN_PASSWORD');
$unrelatedEmail = (string) getenv('PLAYWRIGHT_UNRELATED_EMAIL');
$unrelatedPassword = (string) getenv('PLAYWRIGHT_UNRELATED_PASSWORD');

if ($adminEmail === '' || $adminPassword === '' || $viewerEmail === '' || $viewerPassword === '' ||
    $pluginAdminEmail === '' || $pluginAdminPassword === '' || $unrelatedEmail === '' || $unrelatedPassword === '') {
    fwrite(STDERR, "Browser test credentials were not prepared in process environment.\n");
    exit(2);
}

DB::transaction(function () use ($adminEmail, $adminPassword, $viewerEmail, $viewerPassword, $pluginAdminEmail, $pluginAdminPassword, $unrelatedEmail, $unrelatedPassword): void {
    $now = now();
    $admin = User::query()->forceCreate([
        'name' => 'Playwright QA Admin',
        'email' => $adminEmail,
        'password' => Hash::make($adminPassword),
        'email_verified_at' => $now,
        'is_active' => true,
    ]);
    $viewer = User::query()->forceCreate([
        'name' => 'Playwright QA Viewer',
        'email' => $viewerEmail,
        'password' => Hash::make($viewerPassword),
        'email_verified_at' => $now,
        'is_active' => true,
    ]);
    $pluginAdmin = User::query()->forceCreate([
        'name' => 'Playwright QA Plugin Admin',
        'email' => $pluginAdminEmail,
        'password' => Hash::make($pluginAdminPassword),
        'email_verified_at' => $now,
        'is_active' => true,
    ]);
    $unrelated = User::query()->forceCreate([
        'name' => 'Playwright QA Unrelated User',
        'email' => $unrelatedEmail,
        'password' => Hash::make($unrelatedPassword),
        'email_verified_at' => $now,
        'is_active' => true,
    ]);

    $pluginView = new Permission;
    $pluginView->forceFill([
        'name' => 'view-plugin-management',
        'guard_name' => 'web',
        'group_name' => 'Plugin Management',
        'description' => 'View isolated browser QA plugin fixtures.',
        'is_system' => true,
    ])->save();
    $pluginViewerRole = Role::query()->forceCreate([
        'name' => 'Plugin Management QA Viewer',
        'role_key' => 'plugin-management-qa-viewer',
        'guard_name' => 'web',
        'is_system' => false,
    ]);
    $pluginViewerRole->permissions()->attach($pluginView->getKey());
    DB::table('master_core_model_has_roles')->insert([
        'role_id' => $pluginViewerRole->getKey(),
        'model_type' => $viewer->getMorphClass(),
        'model_id' => (string) $viewer->getKey(),
    ]);

    $permissionFor = static function (string $name, string $group, string $description): Permission {
        $permission = Permission::query()->where('name', $name)->where('guard_name', 'web')->first();
        if ($permission instanceof Permission) return $permission;
        $permission = new Permission;
        $permission->forceFill([
            'name' => $name,
            'guard_name' => 'web',
            'group_name' => $group,
            'description' => $description,
            'is_system' => true,
        ])->save();
        return $permission;
    };
    $pluginAdminRole = Role::query()->forceCreate([
        'name' => 'Plugin Management QA Admin',
        'role_key' => 'plugin-management-qa-admin',
        'guard_name' => 'web',
        'is_system' => false,
    ]);
    $pluginAdminPermissions = [
        $pluginView,
        $permissionFor('manage-plugin-configuration', 'Plugin Management', 'Update validated plugin configuration through Core controls.'),
        $permissionFor('view-audit-logs', 'Audit Logs', 'View security and administration audit history.'),
    ];
    $pluginAdminRole->permissions()->attach(array_map(static fn (Permission $permission): int => (int) $permission->getKey(), $pluginAdminPermissions));
    DB::table('master_core_model_has_roles')->insert([
        'role_id' => $pluginAdminRole->getKey(),
        'model_type' => $pluginAdmin->getMorphClass(),
        'model_id' => (string) $pluginAdmin->getKey(),
    ]);

    $unrelatedPermission = $permissionFor('view-users', 'User Management', 'View users.');
    $unrelatedRole = Role::query()->forceCreate([
        'name' => 'Plugin Management QA Unrelated',
        'role_key' => 'plugin-management-qa-unrelated',
        'guard_name' => 'web',
        'is_system' => false,
    ]);
    $unrelatedRole->permissions()->attach($unrelatedPermission->getKey());
    DB::table('master_core_model_has_roles')->insert([
        'role_id' => $unrelatedRole->getKey(),
        'model_type' => $unrelated->getMorphClass(),
        'model_id' => (string) $unrelated->getKey(),
    ]);

    $role = Role::query()->forceCreate([
        'name' => 'Core Super Admin',
        'role_key' => 'core-super-admin',
        'guard_name' => 'web',
        'is_system' => true,
    ]);

    DB::table('master_core_model_has_roles')->insert([
        'role_id' => $role->getKey(),
        'model_type' => $admin->getMorphClass(),
        'model_id' => (string) $admin->getKey(),
    ]);

    DB::table('users')->where('id', $viewer->getKey())->update(['is_active' => true]);

    for ($index = 1; $index <= 36; $index++) {
        User::query()->forceCreate([
            'name' => ($index === 1 ? '=1+1 ' : '').'Phase15 Export QA '.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
            'email' => sprintf('phase15-export-%02d@example.test', $index),
            'password' => Hash::make(bin2hex(random_bytes(24))),
            'email_verified_at' => $now,
            'is_active' => true,
        ]);
    }

    User::query()->forceCreate([
        'name' => 'Phase15 Export QA Inactive',
        'email' => 'phase15-export-inactive@example.test',
        'password' => Hash::make(bin2hex(random_bytes(24))),
        'email_verified_at' => $now,
        'is_active' => false,
    ]);
    User::query()->forceCreate([
        'name' => 'Phase15 Export QA Unverified',
        'email' => 'phase15-export-unverified@example.test',
        'password' => Hash::make(bin2hex(random_bytes(24))),
        'email_verified_at' => null,
        'is_active' => true,
    ]);
});

// These fixtures are inert JSON data, written only beneath this runner's unique
// temporary LARAVEL_STORAGE_PATH. No plugin code, callbacks, or assets are loaded.
$catalogFixtureMode = (string) (getenv('E2E_PLUGIN_CATALOG_FIXTURES') ?: 'seeded');
if (! in_array($catalogFixtureMode, ['seeded', 'mixed', 'empty'], true)) {
    fwrite(STDERR, "Unsupported isolated Plugin catalog fixture mode.\n");
    exit(2);
}
$packageStore = app()->storagePath('app/master-core-plugin-packages');
$storeParent = dirname($packageStore);
if (is_link($storeParent) || is_link($packageStore)) {
    throw new RuntimeException('Browser QA refused a linked Plugin package store path.');
}
if (! is_dir($packageStore) && ! mkdir($packageStore, 0700, true) && ! is_dir($packageStore)) {
    throw new RuntimeException('Could not create the isolated Plugin package store.');
}
$pluginFixtures = $catalogFixtureMode === 'empty' ? [] : [
    'browserfixture' => ['id' => 'qa.example.browserfixture', 'name' => 'Browser QA Plugin Fixture'],
    'emptyfixture' => ['id' => 'qa.example.emptyfixture', 'name' => 'Browser QA Empty Timeline Fixture'],
];
if ($catalogFixtureMode === 'mixed') {
    $pluginFixtures['blocked-fixture'] = [
        'id' => 'qa.example.blocked-fixture',
        'name' => 'Browser QA Dependency Blocked Fixture',
        'dependencies' => ['composer' => ['qa/missing-dependency' => '^1.0'], 'plugins' => []],
    ];
}
foreach ($pluginFixtures as $slug => $fixture) {
    $packageRoot = $packageStore.DIRECTORY_SEPARATOR.'qa.example'.DIRECTORY_SEPARATOR.'master-core-plugin-'.$slug.DIRECTORY_SEPARATOR.'1.0.0';
    if (is_link($packageStore) || is_link(dirname($packageRoot)) || is_link(dirname(dirname($packageRoot)))) {
        throw new RuntimeException('Browser QA refused a linked Plugin fixture storage path.');
    }
    if (! is_dir($packageRoot) && ! mkdir($packageRoot, 0700, true) && ! is_dir($packageRoot)) {
        throw new RuntimeException('Could not create isolated inert Plugin fixture directory.');
    }
    $manifest = [
        'schema_version' => 1,
        'id' => $fixture['id'],
        'name' => $fixture['name'],
        'description' => 'Disposable browser acceptance fixture; data-only and intentionally unsigned.',
        'version' => '1.0.0',
        'core_api' => '^1.0',
        'dependencies' => $fixture['dependencies'] ?? ['composer' => [], 'plugins' => []],
        'permissions' => $slug === 'browserfixture' ? [
            'qa.example.browserfixture.view' => [
                'group' => 'Browser QA',
                'description' => 'View the isolated browser fixture data.',
            ],
        ] : [],
        'resources' => [],
        'configuration_schema' => $slug === 'browserfixture' ? [
            'enabled' => ['type' => 'boolean', 'default' => true],
            'label' => ['type' => 'string', 'default' => 'QA default', 'max_length' => 80],
            'token' => ['type' => 'string', 'sensitive' => true],
        ] : [],
        'contributions' => $slug === 'browserfixture' ? [[
            'type' => 'navigation',
            'id' => 'qa.example.browserfixture.home',
            'label' => 'QA home',
            'route' => 'core.dashboard',
            'order' => 10,
        ]] : [],
    ];
    $manifestPath = $packageRoot.DIRECTORY_SEPARATOR.'plugin.json';
    if (is_link($manifestPath) || file_put_contents($manifestPath, json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), LOCK_EX) === false) {
        throw new RuntimeException('Could not write isolated inert Plugin fixture manifest.');
    }
}

if ($catalogFixtureMode === 'mixed') {
    $invalidRoot = $packageStore.DIRECTORY_SEPARATOR.'qa.example'.DIRECTORY_SEPARATOR.'master-core-plugin-invalid-json'.DIRECTORY_SEPARATOR.'1.0.0';
    if (! mkdir($invalidRoot, 0700, true) && ! is_dir($invalidRoot)) {
        throw new RuntimeException('Could not create isolated invalid Plugin fixture directory.');
    }
    if (file_put_contents($invalidRoot.DIRECTORY_SEPARATOR.'plugin.json', '{"schema_version":') === false) {
        throw new RuntimeException('Could not write isolated invalid Plugin fixture manifest.');
    }

    $missingManifestRoot = $packageStore.DIRECTORY_SEPARATOR.'qa.example'.DIRECTORY_SEPARATOR.'master-core-plugin-missing-manifest'.DIRECTORY_SEPARATOR.'1.0.0';
    if (! mkdir($missingManifestRoot, 0700, true) && ! is_dir($missingManifestRoot)) {
        throw new RuntimeException('Could not create isolated missing-manifest Plugin fixture directory.');
    }
}

$audit = app(AuditLogger::class);
for ($index = $catalogFixtureMode === 'empty' ? 0 : 12; $index >= 1; $index--) {
    $audit->record([
        'event_name' => 'plugin.installation.requested',
        'outcome' => 'succeeded',
        'occurred_at' => now()->subMinutes($index)->utc()->toIso8601String(),
        'metadata' => ['plugin_id' => 'qa.example.browserfixture', 'version' => '1.0.0'],
    ]);
}

fwrite(STDOUT, "Isolated browser test database prepared.\n");
