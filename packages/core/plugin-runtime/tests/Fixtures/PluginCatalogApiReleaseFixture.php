<?php

/**
 * Builds an isolated Laravel app root and authenticates it through the real
 * release verifier. Test-only signing and trust data stay in fixture directories.
 */
final class PluginCatalogApiReleaseFixture
{
    private const RELEASE_ID = 'plugin-catalog-api-test-release-v1';
    private const BUILD_ID = 'plugin-catalog-api-test-build-v1';
    private const TRUST_VERSION = 'plugin-catalog-api-test-trust-v1';

    private static ?string $root = null;
    private static ?string $trustDirectory = null;

    public static function create(string $repositoryRoot): string
    {
        if (self::$root !== null) {
            return self::$root;
        }

        $suffix = bin2hex(random_bytes(8));
        self::$root = rtrim($repositoryRoot, '/\\').DIRECTORY_SEPARATOR.'plugin-catalog-api-release-'.$suffix;
        self::$trustDirectory = rtrim($repositoryRoot, '/\\').DIRECTORY_SEPARATOR.'plugin-catalog-api-trust-'.$suffix;
        $root = self::$root;
        $trustDirectory = self::$trustDirectory;
        self::mkdir($root);
        self::mkdir($trustDirectory);
        register_shutdown_function([self::class, 'cleanup']);

        foreach (['app', 'bootstrap', 'config', 'routes'] as $directory) {
            self::copyTree($repositoryRoot.DIRECTORY_SEPARATOR.$directory, $root.DIRECTORY_SEPARATOR.$directory);
        }
		// Copy only the migration files required by timeline feature tests.
		// Avoid copying complete package directories into the signed release fixture.
		$migrations = [
			'audit-logs' => [
				'2026_11_16_000000_create_master_core_audit_events_table.php',
			],
			'roles-permissions' => [
				'2026_11_16_000000_create_master_core_roles_permissions_tables.php',
				'2026_11_21_000000_add_soft_deletes_to_master_core_roles.php',
			],
		];

		foreach ($migrations as $package => $files) {
			$relativeDirectory = 'packages'.DIRECTORY_SEPARATOR.'core'
				.DIRECTORY_SEPARATOR.$package
				.DIRECTORY_SEPARATOR.'database'
				.DIRECTORY_SEPARATOR.'migrations';

			$sourceDirectory = $repositoryRoot.DIRECTORY_SEPARATOR.$relativeDirectory;
			$destinationDirectory = $root.DIRECTORY_SEPARATOR.$relativeDirectory;

			self::mkdir($destinationDirectory);

			foreach ($files as $file) {
				self::copyFile(
					$sourceDirectory.DIRECTORY_SEPARATOR.$file,
					$destinationDirectory.DIRECTORY_SEPARATOR.$file,
				);
			}
		}		
        $auditLoggerPath = 'packages'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'audit-logs'
            .DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR.'DatabaseAuditLogger.php';
        self::copyFile($repositoryRoot.DIRECTORY_SEPARATOR.$auditLoggerPath, $root.DIRECTORY_SEPARATOR.$auditLoggerPath);
        if (is_dir($repositoryRoot.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views')) {
            self::copyTree($repositoryRoot.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views', $root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views');
        }
        $copiedBootstrapCache = $root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache';
        if (is_dir($copiedBootstrapCache)) {
            self::removeTree($copiedBootstrapCache);
        }
        self::copyFile($repositoryRoot.DIRECTORY_SEPARATOR.'artisan', $root.DIRECTORY_SEPARATOR.'artisan');
        self::copyFile($repositoryRoot.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'index.php', $root.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'index.php');
        self::mkdir($root.DIRECTORY_SEPARATOR.'public');
        $lock = json_decode((string) file_get_contents($repositoryRoot.DIRECTORY_SEPARATOR.'composer.lock'), true, 128, JSON_THROW_ON_ERROR);
        $installed = json_decode((string) file_get_contents($repositoryRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json'), true, 128, JSON_THROW_ON_ERROR);
        $manifestSource = json_decode((string) file_get_contents($repositoryRoot.DIRECTORY_SEPARATOR.'composer.json'), true, 128, JSON_THROW_ON_ERROR);
        $productionNames = array_fill_keys(array_column($lock['packages'], 'name'), true);
        $productionInstalled = array_values(array_filter(
            $installed['packages'],
            static fn (array $package): bool => isset($productionNames[$package['name']]),
        ));
        if (count($productionInstalled) !== count($productionNames)) {
            throw new RuntimeException('test_release_installed_inventory_incomplete');
        }

        // This fixture represents the checked-in production lock graph. It omits
        // development requirements and scripts without changing repository files.
        $composer = [
            'name' => $manifestSource['name'],
            'type' => $manifestSource['type'] ?? 'project',
            'require' => self::packageOnlyRequirements($manifestSource['require']),
            'require-dev' => new stdClass,
            'autoload' => new stdClass,
            'autoload-dev' => new stdClass,
            'scripts' => new stdClass,
            'config' => ['allow-plugins' => false],
        ];
        self::writeJson($root.DIRECTORY_SEPARATOR.'composer.json', $composer);
        foreach ($lock['packages'] as &$lockedPackage) {
            $lockedPackage['require'] = self::packageOnlyRequirements($lockedPackage['require'] ?? []);
            $lockedPackage['require-dev'] = self::packageOnlyRequirements($lockedPackage['require-dev'] ?? []);
        }
        unset($lockedPackage);
        $lock['packages-dev'] = [];
        unset($lock['platform-dev']);
        foreach ($productionInstalled as &$installedPackage) {
            $installedPackage['require'] = self::packageOnlyRequirements($installedPackage['require'] ?? []);
            $installedPackage['require-dev'] = self::packageOnlyRequirements($installedPackage['require-dev'] ?? []);
        }
        unset($installedPackage);
        self::writeJson($root.DIRECTORY_SEPARATOR.'composer.lock', $lock);

        $vendorComposer = $root.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'composer';
        self::mkdir($vendorComposer);
        self::writeJson($vendorComposer.DIRECTORY_SEPARATOR.'installed.json', ['packages' => $productionInstalled, 'dev' => false]);
        foreach (['autoload_real.php', 'autoload_static.php', 'ClassLoader.php', 'platform_check.php', 'autoload_classmap.php', 'autoload_files.php', 'autoload_psr4.php'] as $name) {
            file_put_contents($vendorComposer.DIRECTORY_SEPARATOR.$name, "<?php return [];\n");
        }
        self::mkdir($root.DIRECTORY_SEPARATOR.'vendor');
        $rootAutoload = var_export($repositoryRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php', true);
        file_put_contents($root.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php', "<?php return require {$rootAutoload};\n");

        $guardSource = $repositoryRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'itassistance-bd'.DIRECTORY_SEPARATOR.'laravel-master-core-plugin-runtime'.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'Bootstrap'.DIRECTORY_SEPARATOR.'PluginProviderMetadataGuard.php';
        $guardDestination = $root.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'itassistance-bd'.DIRECTORY_SEPARATOR.'laravel-master-core-plugin-runtime'.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'Bootstrap'.DIRECTORY_SEPARATOR.'PluginProviderMetadataGuard.php';
        self::copyFile($guardSource, $guardDestination);
        if (! hash_equals((string) hash_file('sha256', $guardSource), (string) hash_file('sha256', $repositoryRoot.DIRECTORY_SEPARATOR.'packages'.DIRECTORY_SEPARATOR.'core'.DIRECTORY_SEPARATOR.'plugin-runtime'.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'Bootstrap'.DIRECTORY_SEPARATOR.'PluginProviderMetadataGuard.php'))) {
            throw new RuntimeException('test_release_guard_parity_failed');
        }

        $classified = new stdClass;
        $policies = self::providerPolicies();
        foreach ($productionInstalled as $package) {
            $providers = $package['extra']['laravel']['providers'] ?? [];
            if ($providers === []) {
                continue;
            }
            $name = $package['name'];
            if (! isset($policies[$name]) || $providers !== [$policies[$name][2]]) {
                throw new RuntimeException('test_release_provider_policy_mismatch: '.$name);
            }
            $reference = $package['dist']['reference'] ?? $package['source']['reference'] ?? null;
            if (! is_string($reference) || $reference === '') {
                throw new RuntimeException('test_release_package_reference_missing: '.$name);
            }
            $classified->{$name} = (object) [
                'classification' => $policies[$name][0],
                'policy' => $policies[$name][1],
                'providers' => $providers,
                'reference' => $reference,
                'version' => $package['version'],
            ];
        }

        $composerBytes = file_get_contents($root.DIRECTORY_SEPARATOR.'composer.json');
        $lockBytes = file_get_contents($root.DIRECTORY_SEPARATOR.'composer.lock');
        $installedBytes = file_get_contents($vendorComposer.DIRECTORY_SEPARATOR.'installed.json');
        $classification = (object) [
            'build_identity' => self::BUILD_ID,
            'composer_lock_sha256' => hash('sha256', $lockBytes),
            'composer_manifest_sha256' => hash('sha256', $composerBytes),
            'installed_inventory_sha256' => hash('sha256', $installedBytes),
            'packages' => $classified,
            'release_id' => self::RELEASE_ID,
            'schema_version' => 1,
            'scope' => 'production',
        ];
        file_put_contents($root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core-dependency-classification.json', MasterCoreReleaseIntegrityVerifier::canonicalJson($classification));

        $keyOptions = ['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $opensslConfig = self::opensslConfigPath();
        if ($opensslConfig !== null) {
            $keyOptions['config'] = $opensslConfig;
        }
        $key = openssl_pkey_new($keyOptions);
        if (! $key instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('test_release_ephemeral_key_unavailable');
        }
        $details = openssl_pkey_get_details($key);
        if (! is_array($details) || ! is_string($details['key'] ?? null)) {
            throw new RuntimeException('test_release_ephemeral_public_key_unavailable');
        }
        $derBody = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', $details['key']);
        $der = is_string($derBody) ? base64_decode($derBody, true) : false;
        if (! is_string($der)) {
            throw new RuntimeException('test_release_ephemeral_fingerprint_unavailable');
        }
        $trust = (object) [
            'keys' => [(object) [
                'algorithm' => 'rsa-3072-sha256',
                'fingerprint_sha256' => hash('sha256', $der),
                'key_id' => 'plugin-catalog-api-test-key',
                'not_after' => gmdate('Y-m-d\\TH:i:s\\Z', time() + 3600),
                'not_before' => gmdate('Y-m-d\\TH:i:s\\Z', time() - 3600),
                'public_key_pem' => $details['key'],
                'status' => 'active',
            ]],
            'schema_version' => 1,
            'trust_set_version' => self::TRUST_VERSION,
        ];
        $trustBytes = MasterCoreReleaseIntegrityVerifier::canonicalJson($trust);
        $trustPath = $trustDirectory.DIRECTORY_SEPARATOR.'trust-set.json';
        $pointerPath = $trustDirectory.DIRECTORY_SEPARATOR.'active-release.json';
        file_put_contents($trustPath, $trustBytes);
        file_put_contents($pointerPath, MasterCoreReleaseIntegrityVerifier::canonicalJson((object) [
            'release_id' => self::RELEASE_ID,
            'release_root' => realpath($root),
            'schema_version' => 1,
        ]));
        $manifestBytes = MasterCoreReleaseIntegrityVerifier::createSignedManifest($root, [
            'release_id' => self::RELEASE_ID,
            'release_version' => '1.0.0-test',
            'build_identity' => self::BUILD_ID,
            'source_revision' => null,
            'created_at' => gmdate('Y-m-d\\TH:i:s\\Z'),
            'key_id' => 'plugin-catalog-api-test-key',
        ], $key);
        file_put_contents($root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'release-manifest.json', $manifestBytes);

        $environment = [
            'APP_ENV' => 'production',
            'MASTER_CORE_RELEASE_ID' => self::RELEASE_ID,
            'MASTER_CORE_RELEASE_ACTIVE_POINTER_PATH' => $pointerPath,
            'MASTER_CORE_RELEASE_TRUST_SET_PATH' => $trustPath,
            'MASTER_CORE_RELEASE_TRUST_SET_VERSION' => self::TRUST_VERSION,
            'MASTER_CORE_RELEASE_TRUST_SET_SHA256' => hash('sha256', $trustBytes),
        ];
        $result = MasterCoreReleaseIntegrityVerifier::verify($root, $environment);
        if (! $result->isProductionVerified() || $result->releaseId !== self::RELEASE_ID ||
            $result->verifiedEvidence()?->releaseId !== self::RELEASE_ID ||
            $result->verifiedEvidence()?->composerManifestSha256 !== hash_file('sha256', $root.DIRECTORY_SEPARATOR.'composer.json') ||
            $result->verifiedEvidence()?->composerLockSha256 !== hash_file('sha256', $root.DIRECTORY_SEPARATOR.'composer.lock') ||
            $result->verifiedEvidence()?->installedInventorySha256 !== hash_file('sha256', $vendorComposer.DIRECTORY_SEPARATOR.'installed.json') ||
            $result->verifiedEvidence()?->classificationSha256 !== hash_file('sha256', $root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core-dependency-classification.json')) {
            throw new RuntimeException('test_release_verification_failed: '.$result->code);
        }

        // Laravel runtime state is intentionally outside the signed release
        // artifact inventory, matching the verifier's storage exclusion.
        self::mkdir($root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache');
        self::mkdir($root.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'data');
        self::mkdir($root.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'sessions');
        self::mkdir($root.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'views');
        self::mkdir($root.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'logs');

        $GLOBALS['master_core_verified_release_result'] = $result;
        $_ENV['APP_BASE_PATH'] = $root;
        $_SERVER['APP_BASE_PATH'] = $root;
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
        $_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = 'base64:'.base64_encode(str_repeat('k', 32));
        $_ENV['SESSION_DRIVER'] = $_SERVER['SESSION_DRIVER'] = 'array';
        $_ENV['CACHE_STORE'] = $_SERVER['CACHE_STORE'] = 'array';
        return $guardDestination;
    }

    public static function cleanup(): void
    {
        foreach ([self::$root, self::$trustDirectory] as $directory) {
            if ($directory !== null && is_dir($directory)) {
                self::removeTree($directory);
            }
        }
    }

    private static function providerPolicies(): array
    {
        return [
            'example/laravel-master-core-audit-logs' => ['core_dependency', 'standard', 'MasterCore\\AuditLogs\\Providers\\AuditLogsServiceProvider'],
            'example/laravel-master-core-auth' => ['core_dependency', 'standard', 'MasterCore\\Auth\\Providers\\AuthenticationServiceProvider'],
            'example/laravel-master-core-crud-engine' => ['core_dependency', 'crud_opt_in', 'MasterCore\\CrudEngine\\Providers\\CrudEngineServiceProvider'],
            'example/laravel-master-core-foundation' => ['core_dependency', 'standard', 'MasterCore\\Foundation\\Providers\\FoundationServiceProvider'],
            'example/laravel-master-core-module-manager' => ['core_dependency', 'standard', 'MasterCore\\ModuleManager\\Providers\\ModuleManagerServiceProvider'],
            'example/laravel-master-core-notifications' => ['core_dependency', 'standard', 'MasterCore\\Notifications\\Providers\\NotificationsServiceProvider'],
            'example/laravel-master-core-roles-permissions' => ['core_dependency', 'standard', 'MasterCore\\RolesPermissions\\Providers\\RolesPermissionsServiceProvider'],
            'example/laravel-master-core-settings' => ['core_dependency', 'standard', 'MasterCore\\Settings\\Providers\\SettingsServiceProvider'],
            'example/laravel-master-core-system-health' => ['core_dependency', 'standard', 'MasterCore\\SystemHealth\\Providers\\SystemHealthServiceProvider'],
            'example/laravel-master-core-user-management' => ['core_dependency', 'standard', 'MasterCore\\UserManagement\\Providers\\UserManagementServiceProvider'],
            'itassistance-bd/laravel-master-core-plugin-runtime' => ['core_dependency', 'runtime_exact_exception', 'MasterCore\\PluginRuntime\\Providers\\PluginRuntimeServiceProvider'],
            'laravel/fortify' => ['third_party_dependency', 'standard', 'Laravel\\Fortify\\FortifyServiceProvider'],
            'laravel/passkeys' => ['third_party_dependency', 'fortify_required_transitive', 'Laravel\\Passkeys\\PasskeysServiceProvider'],
            'laravel/sanctum' => ['third_party_dependency', 'standard', 'Laravel\\Sanctum\\SanctumServiceProvider'],
            'laravel/tinker' => ['third_party_dependency', 'developer_console_risk', 'Laravel\\Tinker\\TinkerServiceProvider'],
            'nesbot/carbon' => ['third_party_dependency', 'standard', 'Carbon\\Laravel\\ServiceProvider'],
            'nunomaduro/termwind' => ['third_party_dependency', 'standard', 'Termwind\\Laravel\\TermwindServiceProvider'],
        ];
    }

    private static function copyTree(string $source, string $destination): void
    {
        if (! is_dir($source)) {
            throw new RuntimeException('test_release_source_directory_missing');
        }
        self::mkdir($destination);
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $entry) {
            if (! $entry instanceof SplFileInfo || $entry->isLink()) {
                throw new RuntimeException('test_release_source_redirected');
            }
            $relative = substr($entry->getPathname(), strlen($source) + 1);
            $target = $destination.DIRECTORY_SEPARATOR.$relative;
            if ($entry->isDir()) {
                self::mkdir($target);
            } else {
                self::copyFile($entry->getPathname(), $target);
            }
        }
    }

    private static function copyFile(string $source, string $destination): void
    {
        self::mkdir(dirname($destination));
        if (! copy($source, $destination)) {
            throw new RuntimeException('test_release_copy_failed');
        }
    }

    private static function writeJson(string $path, mixed $value): void
    {
        self::mkdir(dirname($path));
        file_put_contents($path, json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function packageOnlyRequirements(array $requirements): array|stdClass
    {
        $packages = array_filter($requirements, static fn (mixed $constraint, string $name): bool => MasterCorePackageClassification::validName($name), ARRAY_FILTER_USE_BOTH);

        return $packages === [] ? new stdClass : $packages;
    }

    private static function mkdir(string $path): void
    {
        if (! is_dir($path) && ! mkdir($path, 0777, true) && ! is_dir($path)) {
            throw new RuntimeException('test_release_directory_creation_failed');
        }
    }

    private static function removeTree(string $directory): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($directory);
    }

    private static function opensslConfigPath(): ?string
    {
        $candidates = [];
        $configured = getenv('OPENSSL_CONF');
        if (is_string($configured) && $configured !== '') {
            $candidates[] = $configured;
        }
        $candidates[] = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'apache'.DIRECTORY_SEPARATOR.'conf'.DIRECTORY_SEPARATOR.'openssl.cnf';
        foreach ($candidates as $candidate) {
            $resolved = realpath($candidate);
            if ($resolved !== false && is_file($resolved)) {
                return $resolved;
            }
        }

        return null;
    }
}
