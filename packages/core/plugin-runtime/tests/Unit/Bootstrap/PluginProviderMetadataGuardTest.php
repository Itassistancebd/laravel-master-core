<?php

namespace MasterCore\PluginRuntime\Tests\Unit\Bootstrap;

use Illuminate\Foundation\PackageManifest;
use Illuminate\Filesystem\Filesystem;
use MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Process\Process;
use RuntimeException;
use Throwable;

require_once dirname(__DIR__, 6).'/bootstrap/release_integrity.php';

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PluginProviderMetadataGuardTest extends TestCase
{
    private static ?\OpenSSLAsymmetricKey $signingKey = null;
    private static ?string $publicKeyPem = null;

    private string $root;
    private string $cachePath;
    private string $installedPath;
    private string $trustDir;
    private string $trustSetPath;
    private string $activePointerPath;

    protected function setUp(): void
    {
        if (self::$signingKey === null) {
            $keyOptions = ['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
            $opensslConfig = self::opensslConfigPath();
            if ($opensslConfig !== null) {
                $keyOptions['config'] = $opensslConfig;
            }
            $key = openssl_pkey_new($keyOptions);
            self::assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);
            self::$signingKey = $key;
            $details = openssl_pkey_get_details($key);
            self::assertIsArray($details);
            self::$publicKeyPem = $details['key'];
        }

        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'plugin-provider-guard-'.bin2hex(random_bytes(8));
        $this->trustDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'plugin-provider-guard-trust-'.bin2hex(random_bytes(8));
        $this->trustSetPath = $this->trustDir.DIRECTORY_SEPARATOR.'trust-set.json';
        $this->activePointerPath = $this->trustDir.DIRECTORY_SEPARATOR.'active-release.json';
        $this->cachePath = $this->root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'packages.php';
        $this->installedPath = $this->root.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json';
        mkdir(dirname($this->cachePath), 0777, true);
        mkdir(dirname($this->installedPath), 0777, true);
        mkdir($this->trustDir, 0777, true);
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'composer.json', json_encode([
            'name' => 'fixture/host', 'require' => new \stdClass, 'require-dev' => new \stdClass,
            'autoload' => new \stdClass, 'autoload-dev' => new \stdClass, 'scripts' => new \stdClass,
            'config' => ['allow-plugins' => false],
            'extra' => ['laravel' => ['dont-discover' => []]],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->writeInstalled($this->validPackages());
    }

    protected function tearDown(): void
    {
        foreach ([$this->root, $this->trustDir] as $directory) {
            if (! is_dir($directory)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $entry) {
                /** @var SplFileInfo $entry */
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($directory);
        }
    }

    public function test_loaded_guard_identifies_the_authoritative_installed_mirror_implementation(): void
    {
        self::assertSame(
            PluginProviderMetadataGuard::IMPLEMENTATION_ID,
            PluginProviderMetadataGuard::implementationId(),
        );
        $guardFile = (new \ReflectionClass(PluginProviderMetadataGuard::class))->getFileName();
        self::assertIsString($guardFile);
        $expected = dirname(__DIR__, 6).DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'itassistance-bd'.DIRECTORY_SEPARATOR
            .'laravel-master-core-plugin-runtime'.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR.'Bootstrap'.DIRECTORY_SEPARATOR.'PluginProviderMetadataGuard.php';
        self::assertSame(realpath($expected), realpath($guardFile));
    }

    public function test_matching_manifest_performs_no_rebuild_or_cache_write(): void
    {
        $result = $this->verifiedResult();
        $expected = $this->expectedBytes($this->validPackages());
        file_put_contents($this->cachePath, $expected);
        clearstatcache(true, $this->cachePath);
        $before = filemtime($this->cachePath);
        $manifest = $this->manifest();

        PluginProviderMetadataGuard::validateAndRefresh($manifest, $result);

        self::assertSame(0, $manifest->buildCalls);
        self::assertSame($expected, file_get_contents($this->cachePath));
        self::assertSame($before, filemtime($this->cachePath));
    }

    public function test_authorized_local_development_bootstrap_excludes_plugin_provider_metadata(): void
    {
        $packages = $this->validPackages();
        $packages[] = $this->plugin(['providers' => ['GuardFixture\\SentinelPluginProvider']]);
        $this->writeInstalled($packages);
        file_put_contents($this->cachePath, $this->expectedBytes($this->validPackages()));

        $this->withLocalDevelopmentEnvironment(function (): void {
            $result = \MasterCoreReleaseIntegrityVerifier::verify($this->root);
            self::assertTrue($result->isDevelopmentUnverified());
            self::assertFalse($result->isProductionVerified());
            self::assertNull($result->verifiedEvidence());

            PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);

            $manifest = require $this->cachePath;
            self::assertArrayHasKey('example/laravel-master-core-foundation', $manifest);
            self::assertArrayNotHasKey('acme/master-core-plugin-crm', $manifest);
            self::assertNotContains('GuardFixture\\SentinelPluginProvider', $this->manifest()->providers());
            self::assertStringNotContainsString('GuardFixture\\SentinelPluginProvider', file_get_contents($this->cachePath));
            self::assertFalse(class_exists('GuardFixture\\SentinelPluginProvider', false));
        });
    }

    public function test_development_installed_metadata_must_exist_and_decode_to_a_valid_package_list(): void
    {
        $this->withLocalDevelopmentEnvironment(function (): void {
            $result = \MasterCoreReleaseIntegrityVerifier::verify($this->root);
            foreach ([
                'malformed' => '{',
                'truncated' => '{"packages":[',
                'invalid_structure' => '{"packages":{"bad":"entry"}}',
                'invalid_identity' => '{"packages":[{"name":"not-a-package"}]}',
            ] as $case => $bytes) {
                file_put_contents($this->installedPath, $bytes);
                try {
                    PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
                    self::fail($case.' metadata was accepted.');
                } catch (RuntimeException $exception) {
                    self::assertStringContainsString(
                        $case === 'invalid_identity' ? '[installed_package_invalid]' : '[installed_metadata_invalid]',
                        $exception->getMessage(),
                    );
                }
            }
            unlink($this->installedPath);
            try {
                PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
                self::fail('Missing metadata was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('[installed_metadata_unavailable]', $exception->getMessage());
            }
        });
    }

    public function test_local_app_environment_without_explicit_selector_cannot_bootstrap(): void
    {
        $this->withLocalEnvironmentOnly(function (): void {
            $result = \MasterCoreReleaseIntegrityVerifier::verify($this->root);
            self::assertFalse($result->isDevelopmentUnverified());

            try {
                PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
                self::fail('APP_ENV=local without the explicit selector must not authorize bootstrap.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('[production_verification_required]', $exception->getMessage());
            }
        });
    }

    public function test_forged_development_result_is_rejected(): void
    {
        $this->withLocalDevelopmentEnvironment(function (): void {
            $forged = new \MasterCoreReleaseIntegrityResult('non_production_unverified', 'development_mode');

            try {
                PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $forged);
                self::fail('Caller-created development results must not authorize bootstrap.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('[production_verification_required]', $exception->getMessage());
            }
        });
    }

    public function test_development_result_is_rejected_after_environment_selector_changes(): void
    {
        $this->withLocalDevelopmentEnvironment(function (): void {
            $result = \MasterCoreReleaseIntegrityVerifier::verify($this->root);
            putenv('MASTER_CORE_RELEASE_VERIFICATION_MODE=required');

            try {
                PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
                self::fail('Changing the selector after verification must invalidate development evidence.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('[production_verification_required]', $exception->getMessage());
            }
        });
    }

    public function test_stale_plugin_provider_entry_is_refreshed_before_provider_registration(): void
    {
        $result = $this->verifiedResult();
        $stale = ['acme/master-core-plugin-crm' => ['providers' => ['SentinelPluginProvider']]];
        file_put_contents($this->cachePath, '<?php return '.var_export($stale, true).';');

        PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);

        self::assertStringNotContainsString('SentinelPluginProvider', file_get_contents($this->cachePath));
        self::assertStringNotContainsString('acme/master-core-plugin-crm', file_get_contents($this->cachePath));
    }

    public function test_stale_ordinary_package_entry_is_removed_without_plugin_rejection(): void
    {
        file_put_contents($this->cachePath, "<?php return ['vendor/removed-package' => ['providers' => ['OldProvider']]];");
        $result = $this->verifiedResult();
        $actualPath = $this->manifest()->manifestPath;
        $expectedBytes = $this->expectedBytes($this->validPackages());

        PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);

        self::assertSame($this->cachePath, $actualPath);
        self::assertSame(strlen($expectedBytes), filesize($actualPath));
        self::assertSame(hash('sha256', $expectedBytes), hash_file('sha256', $actualPath));
        self::assertSame($expectedBytes, file_get_contents($actualPath));
        self::assertStringNotContainsString('vendor/removed-package', file_get_contents($actualPath));
    }

    public function test_plugin_provider_metadata_is_excluded_without_blocking_core_discovery(): void
    {
        $result = $this->verifiedResult();
        $packages = $this->validPackages();
        $packages[] = $this->plugin(['providers' => ['SentinelPluginProvider']]);
        $this->writeInstalled($packages);

        try {
            PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
            self::fail('A plugin-shaped provider package must fail closed.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('installed_inventory_digest_mismatch', $exception->getMessage());
        }
        $cacheContents = is_file($this->cachePath)
		? (string) file_get_contents($this->cachePath)
		: '';

		self::assertStringNotContainsString('acme/master-core-plugin-crm', $cacheContents);
    }

    public function test_sentinel_plugin_provider_is_not_instantiated_during_package_discovery(): void
    {
        $marker = $this->root.DIRECTORY_SEPARATOR.'sentinel-registered';
        $fixturePath = $this->root.DIRECTORY_SEPARATOR.'fixture';
        mkdir($fixturePath);
        file_put_contents($fixturePath.DIRECTORY_SEPARATOR.'SentinelPluginProvider.php', '<?php namespace GuardFixture; class SentinelPluginProvider extends \\Illuminate\\Support\\ServiceProvider { public function register(): void { file_put_contents('.var_export($marker, true).', "registered"); } }');
        $package = $this->plugin(['providers' => ['GuardFixture\\SentinelPluginProvider']]);
        $this->writeInstalled([$package]);
        $this->writeArtisanBootstrap($fixturePath);

        $artisan = $this->root.DIRECTORY_SEPARATOR.'artisan';
        $process = new Process([PHP_BINARY, $artisan, 'package:discover', '--ansi'], $this->root, null, null, 30);
        $process->run();

        self::assertFalse($process->isSuccessful(), 'Direct bootstrap without authenticated evidence must fail closed.');
        self::assertFileDoesNotExist($marker);
    }

    public function test_malformed_plugin_metadata_is_excluded_from_laravel_discovery(): void
    {
        $result = $this->verifiedResult();
        foreach ([
            ['providers' => null],
            ['providers' => 'SentinelPluginProvider'],
            ['laravel' => null],
            ['extra' => null],
        ] as $invalid) {
            $packages = $this->validPackages();
            $packages[] = $this->plugin($invalid);
            $this->writeInstalled($packages);
            try {
                PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
                self::fail('Malformed plugin-shaped metadata must fail closed.');
            } catch (\RuntimeException) {
                $cacheContents = is_file($this->cachePath)
				? (string) file_get_contents($this->cachePath)
				: '';

			self::assertStringNotContainsString('acme/master-core-plugin-crm', $cacheContents);
            }
        }
    }

    public function test_plugin_name_with_non_plugin_type_is_still_excluded_from_laravel_discovery(): void
    {
        $result = $this->verifiedResult();
        $package = $this->plugin([]);
        $package['type'] = 'library';
        $this->writeInstalled([$package]);

        try {
            PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
            self::fail('Plugin-shaped package identity must fail closed regardless of type.');
        } catch (\RuntimeException) {
            $cacheContents = is_file($this->cachePath)
			? (string) file_get_contents($this->cachePath)
			: '';

		self::assertStringNotContainsString('acme/master-core-plugin-crm', $cacheContents);
        }
    }

    public function test_duplicate_installed_composer_package_identity_fails_closed(): void
    {
        $result = $this->verifiedResult();
        $package = $this->validPackages()[2];
        $this->writeInstalled([$package, $package]);

        try {
            PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
            self::fail('Duplicate installed package identities must fail closed.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('installed_inventory_digest_mismatch', $exception->getMessage());
        }
    }

    public function test_core_and_runtime_providers_remain_discoverable(): void
    {
        $result = $this->verifiedResult();
        PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
        $manifest = new PackageManifest(new Filesystem, $this->root, $this->cachePath);
        $manifest->vendorPath = $this->root.DIRECTORY_SEPARATOR.'vendor';

        self::assertContains('MasterCore\\Foundation\\Providers\\FoundationServiceProvider', $manifest->providers());
        self::assertContains('MasterCore\\PluginRuntime\\Providers\\PluginRuntimeServiceProvider', $manifest->providers());
    }

    public function test_direct_package_discover_bootstrap_fixture_runs_guard_before_command(): void
    {
        $this->writeInstalled([]);
        file_put_contents($this->cachePath, "<?php return ['acme/master-core-plugin-old' => ['providers' => ['OldPluginProvider']]];");
        $this->writeArtisanBootstrap();
        $artisan = $this->root.DIRECTORY_SEPARATOR.'artisan';

        $process = new Process([PHP_BINARY, $artisan, 'package:discover', '--ansi'], $this->root, null, null, 30);
        $process->run();

        self::assertFalse($process->isSuccessful(), 'Direct bootstrap without authenticated evidence must fail closed.');
        self::assertStringContainsString('acme/master-core-plugin-old', (string) file_get_contents($this->cachePath));
    }

    public function test_filtered_manifest_is_written_without_using_laravels_unfiltered_builder(): void
    {
        file_put_contents($this->cachePath, '<?php return [];');
        $manifest = new NoopPackageManifest(new Filesystem, $this->root, $this->cachePath);
        $manifest->vendorPath = $this->root.DIRECTORY_SEPARATOR.'vendor';
        $result = $this->verifiedResult();

        $expectedBytes = $this->expectedBytes($this->validPackages());
        PluginProviderMetadataGuard::validateAndRefresh($manifest, $result);

        self::assertSame(0, $manifest->buildCalls);
        self::assertSame($this->cachePath, $manifest->manifestPath);
        self::assertSame($expectedBytes, file_get_contents($manifest->manifestPath));
        self::assertSame(hash('sha256', $expectedBytes), hash_file('sha256', $manifest->manifestPath));
        self::assertStringContainsString('itassistance-bd/laravel-master-core-plugin-runtime', file_get_contents($manifest->manifestPath));
    }

    public function test_symlink_package_cache_target_is_rejected_when_windows_allows_link_creation(): void
    {
        $outside = $this->root.DIRECTORY_SEPARATOR.'outside.php';
        file_put_contents($outside, '<?php return [];');
        if (! @symlink($outside, $this->cachePath)) {
            if (getenv('PLUGIN_RUNTIME_REQUIRE_SYMLINK_TESTS') === 'true') {
                self::fail('The Linux symlink security job requires symlink creation to succeed.');
            }
            self::markTestSkipped('This Windows environment does not permit file symlink creation.');
        }

        $result = $this->verifiedResult();
        try {
            PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
            self::fail('Expected unsafe package cache symlink to fail closed.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('[package_cache_path_unsafe]', $exception->getMessage());
        }

        self::assertSame('<?php return [];', file_get_contents($outside));
    }

    public function test_concurrent_refreshes_do_not_leave_a_partial_manifest_on_this_environment(): void
    {
        $this->writeInstalled($this->validPackages());
        file_put_contents($this->cachePath, '<?php return [];');
        $worker = __DIR__.'/../../Fixtures/PluginProviderManifestWorker.php';
        $autoload = getenv('PLUGIN_RUNTIME_TEST_AUTOLOAD') ?: dirname(__DIR__, 6).DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
        $processes = [];

        for ($index = 0; $index < 4; $index++) {
            $process = new Process([PHP_BINARY, $worker, $this->root, $autoload], null, null, null, 30);
            $process->start();
            $processes[] = $process;
        }

        foreach ($processes as $process) {
            $process->wait();
            self::assertFalse($process->isSuccessful(), 'Unauthenticated workers must fail closed.');
        }

        self::assertSame('<?php return [];', file_get_contents($this->cachePath));
    }

    public function test_missing_forged_and_cloned_evidence_fail_closed(): void
    {
        $result = $this->verifiedResult();
        $forged = new \MasterCoreReleaseIntegrityResult('production_verified', 'release_verified', 'guard-fixture-release');
        $development = new \MasterCoreReleaseIntegrityResult('non_production_unverified', 'development_mode');

        foreach ([null, $forged, $development, clone $result] as $candidate) {
            try {
                PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $candidate);
                self::fail('Unauthenticated evidence must fail closed.');
            } catch (\RuntimeException $exception) {
                self::assertStringContainsString('verification', $exception->getMessage());
            }
        }
    }

    public function test_authenticated_evidence_digest_mismatch_fails_closed(): void
    {
        $result = $this->verifiedResult();
        $contents = (string) file_get_contents($this->installedPath);
        file_put_contents($this->installedPath, str_replace('"dev":false', '"dev": false', $contents));

        try {
            PluginProviderMetadataGuard::validateAndRefresh($this->manifest(), $result);
            self::fail('Mutated installed inventory must fail closed.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('installed_inventory_digest_mismatch', $exception->getMessage());
        }
    }

    private static function opensslConfigPath(): ?string
    {
        $configured = getenv('OPENSSL_CONF');
        $candidates = is_string($configured) && $configured !== '' ? [$configured] : [];
        $candidates[] = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'apache'.DIRECTORY_SEPARATOR.'conf'.DIRECTORY_SEPARATOR.'openssl.cnf';
        foreach ($candidates as $candidate) {
            $resolved = realpath($candidate);
            if ($resolved !== false && is_file($resolved)) {
                return $resolved;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $extra */
    private function plugin(array $laravelOrExtra): array
    {
        if (array_key_exists('extra', $laravelOrExtra)) {
            $extra = $laravelOrExtra['extra'];
        } elseif (array_key_exists('laravel', $laravelOrExtra)) {
            $extra = ['laravel' => $laravelOrExtra['laravel']];
        } else {
            $extra = ['laravel' => $laravelOrExtra];
        }

        return [
            'name' => 'acme/master-core-plugin-crm',
            'type' => 'master-core-plugin',
            'extra' => $extra,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function validPackages(): array
    {
        return [
            [
                'name' => 'example/laravel-master-core-foundation',
                'type' => 'library',
                'extra' => ['laravel' => ['providers' => ['MasterCore\\Foundation\\Providers\\FoundationServiceProvider']]],
            ],
            [
                'name' => 'example/laravel-master-core-audit-logs',
                'type' => 'library',
                'extra' => ['laravel' => ['providers' => ['MasterCore\\AuditLogs\\Providers\\AuditLogsServiceProvider']]],
            ],
            [
                'name' => 'itassistance-bd/laravel-master-core-plugin-runtime',
                'type' => 'library',
                'extra' => ['laravel' => ['providers' => ['MasterCore\\PluginRuntime\\Providers\\PluginRuntimeServiceProvider']]],
            ],
            [
                'name' => 'laravel/passkeys',
                'type' => 'library',
                'extra' => ['laravel' => ['providers' => ['Laravel\\Passkeys\\PasskeysServiceProvider']]],
            ],
            [
                'name' => 'laravel/fortify',
                'type' => 'library',
                'extra' => ['laravel' => ['providers' => ['Laravel\\Fortify\\FortifyServiceProvider']]],
            ],
        ];
    }

    private function manifest(): CountingPackageManifest
    {
        $manifest = new CountingPackageManifest(new Filesystem, $this->root, $this->cachePath);
        $manifest->vendorPath = $this->root.DIRECTORY_SEPARATOR.'vendor';

        return $manifest;
    }

    private function writeInstalled(array $packages): void
    {
        $requires = [
            'itassistance-bd/laravel-master-core-plugin-runtime' => ['example/laravel-master-core-audit-logs' => '^0.1.0'],
            'laravel/fortify' => ['laravel/passkeys' => '^0.1.0'],
        ];
        $enriched = [];
        foreach ($packages as $package) {
            $enriched[] = $package + [
                'version' => '0.1.0',
                'dist' => ['reference' => 'fixture-reference'],
                'require' => $requires[$package['name']] ?? new \stdClass,
            ];
        }
        file_put_contents($this->installedPath, json_encode(['packages' => $enriched, 'dev' => false], JSON_THROW_ON_ERROR));
    }

    /** Build a real verifier-issued result for the currently written installed inventory. */
    private function verifiedResult(): \MasterCoreReleaseIntegrityResult
    {
        $installed = json_decode((string) file_get_contents($this->installedPath), true, 128, JSON_THROW_ON_ERROR);
        $packages = $installed['packages'];
        $reference = 'fixture-reference';
        $policies = [
            'example/laravel-master-core-foundation' => ['core_dependency', 'standard'],
            'example/laravel-master-core-audit-logs' => ['core_dependency', 'standard'],
            'itassistance-bd/laravel-master-core-plugin-runtime' => ['core_dependency', 'runtime_exact_exception'],
            'laravel/fortify' => ['third_party_dependency', 'standard'],
            'laravel/passkeys' => ['third_party_dependency', 'fortify_required_transitive'],
        ];
        $classified = new \stdClass;
        $lockPackages = [];
        foreach ($packages as $package) {
            $name = $package['name'];
            $providers = $package['extra']['laravel']['providers'] ?? [];
            if ($providers === [] || ! isset($policies[$name])) {
                continue;
            }
            $classified->{$name} = (object) [
                'classification' => $policies[$name][0],
                'policy' => $policies[$name][1],
                'providers' => $providers,
                'reference' => $reference,
                'version' => '0.1.0',
            ];
            $lockPackages[] = (object) [
                'name' => $name,
                'version' => '0.1.0',
                'type' => $package['type'] ?? 'library',
                'dist' => (object) ['reference' => $reference],
                'require' => (object) ($package['require'] ?? []),
            ];
        }
        $manifestPath = $this->root.DIRECTORY_SEPARATOR.'composer.json';
        $lockPath = $this->root.DIRECTORY_SEPARATOR.'composer.lock';
        $vendorPath = $this->root.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'composer';
        foreach (['autoload.php' => $this->root.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php'] as $relative => $path) {
            file_put_contents($path, "<?php return [];\n");
        }
        foreach (['autoload_real.php', 'autoload_static.php', 'ClassLoader.php', 'platform_check.php', 'autoload_classmap.php', 'autoload_files.php', 'autoload_psr4.php'] as $name) {
            file_put_contents($vendorPath.DIRECTORY_SEPARATOR.$name, "<?php return [];\n");
        }
        foreach (['app.php' => "<?php return [];\n", 'release_integrity.php' => file_get_contents(dirname(__DIR__, 6).'/bootstrap/release_integrity.php')] as $name => $contents) {
            file_put_contents($this->root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.$name, $contents);
        }
        copy(dirname(__DIR__, 6).'/bootstrap/core_dependency_classification_validator.php', $this->root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core_dependency_classification_validator.php');
        if (! is_dir($this->root.DIRECTORY_SEPARATOR.'public')) {
            mkdir($this->root.DIRECTORY_SEPARATOR.'public', 0777, true);
        }
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'index.php', "<?php return [];\n");
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'artisan', "#!/usr/bin/env php\n");
        file_put_contents($lockPath, json_encode(['packages' => $lockPackages, 'packages-dev' => []], JSON_THROW_ON_ERROR));

        $document = (object) [
            'build_identity' => 'guard-fixture',
            'composer_lock_sha256' => hash_file('sha256', $lockPath),
            'composer_manifest_sha256' => hash_file('sha256', $manifestPath),
            'installed_inventory_sha256' => hash_file('sha256', $this->installedPath),
            'packages' => $classified,
            'release_id' => 'guard-fixture-release',
            'schema_version' => 1,
            'scope' => 'production',
        ];
        file_put_contents(
            $this->root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core-dependency-classification.json',
            \MasterCoreReleaseIntegrityVerifier::canonicalJson($document),
        );

        $publicKey = openssl_pkey_get_public((string) self::$publicKeyPem);
        self::assertNotFalse($publicKey);
        $details = openssl_pkey_get_details($publicKey);
        self::assertIsArray($details);
        $derBody = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', $details['key']);
        $der = is_string($derBody) ? base64_decode($derBody, true) : false;
        self::assertIsString($der);
        $trustSet = (object) [
            'keys' => [(object) [
                'algorithm' => 'rsa-3072-sha256',
                'fingerprint_sha256' => hash('sha256', $der),
                'key_id' => 'guard-fixture-key',
                'not_after' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600),
                'not_before' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600),
                'public_key_pem' => self::$publicKeyPem,
                'status' => 'active',
            ]],
            'schema_version' => 1,
            'trust_set_version' => 'guard-trust-v1',
        ];
        $trustBytes = \MasterCoreReleaseIntegrityVerifier::canonicalJson($trustSet);
        file_put_contents($this->trustSetPath, $trustBytes);
        $pointer = (object) [
            'release_id' => 'guard-fixture-release',
            'release_root' => realpath($this->root),
            'schema_version' => 1,
        ];
        file_put_contents($this->activePointerPath, \MasterCoreReleaseIntegrityVerifier::canonicalJson($pointer));
        $manifestBytes = \MasterCoreReleaseIntegrityVerifier::createSignedManifest($this->root, [
            'release_id' => 'guard-fixture-release',
            'release_version' => '0.0.1-test',
            'build_identity' => 'guard-fixture',
            'source_revision' => null,
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'key_id' => 'guard-fixture-key',
        ], self::$signingKey);
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'release-manifest.json', $manifestBytes);

        $environment = [
            'APP_ENV' => 'production',
            'MASTER_CORE_RELEASE_ID' => 'guard-fixture-release',
            'MASTER_CORE_RELEASE_ACTIVE_POINTER_PATH' => $this->activePointerPath,
            'MASTER_CORE_RELEASE_TRUST_SET_PATH' => $this->trustSetPath,
            'MASTER_CORE_RELEASE_TRUST_SET_VERSION' => 'guard-trust-v1',
            'MASTER_CORE_RELEASE_TRUST_SET_SHA256' => hash('sha256', $trustBytes),
        ];
        $result = \MasterCoreReleaseIntegrityVerifier::verify($this->root, $environment);
        self::assertTrue($result->isProductionVerified(), $result->code);

        return $result;
    }

    private function expectedBytes(array $packages): string
    {
        $result = [];
        foreach ($packages as $package) {
            $configuration = $package['extra']['laravel'] ?? [];
            if ($configuration !== []) {
                $result[$package['name']] = $configuration;
            }
        }

        return '<?php return '.var_export($result, true).';';
    }

    private function withLocalDevelopmentEnvironment(callable $callback): mixed
    {
        return $this->withProcessEnvironment([
            'APP_ENV' => 'local',
            'MASTER_CORE_RELEASE_VERIFICATION_MODE' => 'development',
        ], $callback);
    }

    private function withLocalEnvironmentOnly(callable $callback): mixed
    {
        return $this->withProcessEnvironment(['APP_ENV' => 'local'], $callback);
    }

    /** @param array<string, string> $values */
    private function withProcessEnvironment(array $values, callable $callback): mixed
    {
        $names = ['APP_ENV', 'MASTER_CORE_RELEASE_VERIFICATION_MODE'];
        $previous = [];
        foreach ($names as $name) {
            $previous[$name] = [
                'process' => getenv($name),
                'server_present' => array_key_exists($name, $_SERVER),
                'server' => $_SERVER[$name] ?? null,
            ];
            if (array_key_exists($name, $values)) {
                putenv($name.'='.$values[$name]);
                $_SERVER[$name] = $values[$name];
            } else {
                putenv($name);
                unset($_SERVER[$name]);
            }
        }

        try {
            return $callback();
        } finally {
            foreach ($previous as $name => $state) {
                putenv($state['process'] === false ? $name : $name.'='.$state['process']);
                if ($state['server_present']) {
                    $_SERVER[$name] = $state['server'];
                } else {
                    unset($_SERVER[$name]);
                }
            }
        }
    }

    private function writeArtisanBootstrap(?string $fixturePath = null): void
    {
        $autoload = getenv('PLUGIN_RUNTIME_TEST_AUTOLOAD') ?: dirname(__DIR__, 6).DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
        $bootstrap = $this->root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
        $artisan = $this->root.DIRECTORY_SEPARATOR.'artisan';
        $bootstrapCode = '<?php $app = Illuminate\\Foundation\\Application::configure(basePath: dirname(__DIR__))->withExceptions()->create();'
            .' $manifest = $app->make(Illuminate\\Foundation\\PackageManifest::class);'
            .' MasterCore\\PluginRuntime\\Bootstrap\\PluginProviderMetadataGuard::validateAndRefresh($manifest); return $app;';
        file_put_contents($bootstrap, $bootstrapCode);
        $extraLoader = $fixturePath === null ? '' : ' $loader->addPsr4("GuardFixture\\\\", '.var_export($fixturePath.DIRECTORY_SEPARATOR, true).');';
        file_put_contents($artisan, '<?php require '.var_export($autoload, true).';'
            .' $loader = \Composer\Autoload\ClassLoader::getRegisteredLoaders()[realpath('.var_export(dirname($autoload), true).')] ?? null;'
            .' if ($loader && '.($fixturePath === null ? 'false' : 'true').') { $loader->addPsr4("GuardFixture\\\\", '.var_export($fixturePath.DIRECTORY_SEPARATOR, true).'); }'
            .' $app = require '.var_export($bootstrap, true).'; exit($app->handleCommand(new Symfony\\Component\\Console\\Input\\ArgvInput));');
    }
}

final class CountingPackageManifest extends PackageManifest
{
    public int $buildCalls = 0;

    public function build(): void
    {
        $this->buildCalls++;
        parent::build();
    }
}

final class NoopPackageManifest extends PackageManifest
{
    public int $buildCalls = 0;

    public function build(): void
    {
        $this->buildCalls++;
        // Simulate a rebuild that returns without producing the expected cache.
    }
}
