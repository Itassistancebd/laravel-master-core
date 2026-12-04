<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use FilesystemIterator;
use Throwable;

require_once dirname(__DIR__).'/Fixtures/OfflineComposerRepository.php';

final class ProviderGuardComposerInstallationTest extends TestCase
{
    private string $workspace;
    private string $temporaryRoot;
    private string $composerHome;
    private string $composerCache;
    private array $composerPrefix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = dirname(__DIR__, 5);
        $this->temporaryRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'provider-guard-composer-'.bin2hex(random_bytes(10));
        $this->composerHome = $this->temporaryRoot.DIRECTORY_SEPARATOR.'composer-home';
        $this->composerCache = getenv('PLUGIN_GUARD_COMPOSER_CACHE_DIR') ?: $this->temporaryRoot.DIRECTORY_SEPARATOR.'composer-cache';
        mkdir($this->temporaryRoot, 0777, true);
        mkdir($this->composerHome, 0777, true);
        if (! is_dir($this->composerCache)) {
            mkdir($this->composerCache, 0777, true);
        }
        $this->composerPrefix = $this->resolveComposerPrefix();
    }

    protected function tearDown(): void
    {
        $tempRoot = realpath(sys_get_temp_dir());
        $target = realpath($this->temporaryRoot);

        if ($target !== false && $tempRoot !== false &&
            str_starts_with(strtolower($target), strtolower($tempRoot.DIRECTORY_SEPARATOR.'provider-guard-composer-'))) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($iterator as $entry) {
                if (! $entry instanceof SplFileInfo) {
                    continue;
                }

                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }

            rmdir($target);
        }

        parent::tearDown();
    }

    public function test_real_composer_install_and_application_bootstrap_use_the_authoritative_guard(): void
    {
        self::markTestSkipped('Composer install/update/reinstall execution is not authorized under Stage 6.');

        $consumer = $this->temporaryRoot.DIRECTORY_SEPARATOR.'consumer';
        $this->createConsumer($consumer, true, true);
        $this->install($consumer);

        $packageSource = $this->workspace.DIRECTORY_SEPARATOR.'packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php';
        $installedSource = $consumer.DIRECTORY_SEPARATOR.'vendor/itassistance-bd/laravel-master-core-plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php';
        self::assertFileExists($installedSource);
        self::assertSame(hash_file('sha256', $packageSource), hash_file('sha256', $installedSource));

        $identity = $this->runPhp($consumer, '$loader = require '.var_export($consumer.DIRECTORY_SEPARATOR.'vendor/autoload.php', true).'; $class = new ReflectionClass(MasterCore\\PluginRuntime\\Bootstrap\\PluginProviderMetadataGuard::class); echo json_encode(["id" => MasterCore\\PluginRuntime\\Bootstrap\\PluginProviderMetadataGuard::implementationId(), "file" => realpath($class->getFileName()), "expected" => realpath('.var_export($installedSource, true).')]);');
        $resolved = json_decode($identity, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('itassistance-bd/laravel-master-core-plugin-runtime:provider-guard-v1', $resolved['id']);
        self::assertSame($resolved['expected'], $resolved['file']);

        $sourceHashBeforeUpdate = hash_file('sha256', $installedSource);
        $this->composer($consumer, ['update', 'itassistance-bd/laravel-master-core-plugin-runtime', '--no-interaction', '--no-scripts', '--no-plugins', '--no-progress']);
        self::assertSame($sourceHashBeforeUpdate, hash_file('sha256', $installedSource), 'Composer update must preserve the authoritative implementation.');
        $this->composer($consumer, ['reinstall', 'itassistance-bd/laravel-master-core-plugin-runtime', '--no-interaction', '--no-scripts', '--no-plugins', '--no-progress']);
        self::assertSame(hash_file('sha256', $packageSource), hash_file('sha256', $installedSource), 'Composer reinstall must not restore a stale guard.');

        $this->writeMinimalLaravelApplication($consumer);
        $staleManifest = ['acme/master-core-plugin-guard-fixture' => ['providers' => ['GuardFixture\\SentinelPluginProvider']]];
        file_put_contents($consumer.DIRECTORY_SEPARATOR.'bootstrap/cache/packages.php', '<?php return '.var_export($staleManifest, true).';');

        $appResult = $this->runPhp($consumer,
            '$app = require '.var_export($consumer.DIRECTORY_SEPARATOR.'bootstrap/app.php', true).';'
            .' $manifest = $app->make(Illuminate\\Foundation\\PackageManifest::class);'
            .' echo json_encode(["providers" => $manifest->providers(), "path" => realpath((new ReflectionClass(MasterCore\\PluginRuntime\\Bootstrap\\PluginProviderMetadataGuard::class))->getFileName())]);');
        $app = json_decode($appResult, true, 512, JSON_THROW_ON_ERROR);
        self::assertStringContainsString(DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'itassistance-bd'.DIRECTORY_SEPARATOR.'laravel-master-core-plugin-runtime'.DIRECTORY_SEPARATOR.'src'.DIRECTORY_SEPARATOR, $app['path']);
        self::assertContains('MasterCore\\PluginRuntime\\Providers\\PluginRuntimeServiceProvider', $app['providers']);
        self::assertNotContains('GuardFixture\\SentinelPluginProvider', $app['providers']);

        $this->runPhp($consumer, '$app = require "'.$consumer.DIRECTORY_SEPARATOR.'bootstrap/app.php"; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();');
        self::assertFileDoesNotExist($consumer.DIRECTORY_SEPARATOR.'plugin-provider-instantiated');

        $guardTests = new Process(
            [PHP_BINARY, $this->workspace.DIRECTORY_SEPARATOR.'vendor/phpunit/phpunit/phpunit', '--configuration', $this->workspace.DIRECTORY_SEPARATOR.'packages/core/plugin-runtime/phpunit.xml', '--filter', 'PluginProviderMetadataGuardTest', '--do-not-cache-result'],
            $this->workspace,
            ['PLUGIN_RUNTIME_TEST_AUTOLOAD' => $consumer.DIRECTORY_SEPARATOR.'vendor/autoload.php'],
            null,
            120,
        );
        $guardTests->mustRun();
        self::assertStringContainsString('Tests: 14, Assertions: ', $guardTests->getOutput());

        $this->assertGuardFailureForMissingPackage($consumer);
        $this->assertGuardFailureForIncompatiblePackage($consumer);
    }

    private function createConsumer(string $consumer, bool $includeGuard, bool $includePluginFixture): void
    {
        mkdir($consumer, 0777, true);
        $repositories = [];
        $require = ['php' => '^8.2', 'laravel/framework' => '^12.0'];

        if ($includeGuard) {
            $require['itassistance-bd/laravel-master-core-plugin-runtime'] = '^0.1.0';
            $repositories[] = [
                'type' => 'path',
                'url' => str_replace('\\', '/', $this->workspace.'/packages/core/plugin-runtime'),
                'options' => ['symlink' => false, 'versions' => ['itassistance-bd/laravel-master-core-plugin-runtime' => '0.1.0']],
            ];
        }

        $repositories[] = \MasterCore\PluginRuntime\Tests\Fixtures\OfflineComposerRepository::installedVendorPathRepository($this->workspace);
        $repositories[] = \MasterCore\PluginRuntime\Tests\Fixtures\OfflineComposerRepository::disablePackagist();

        if ($includePluginFixture) {
            $pluginPath = $this->temporaryRoot.DIRECTORY_SEPARATOR.'plugin-fixture';
            mkdir($pluginPath.DIRECTORY_SEPARATOR.'src', 0777, true);
            file_put_contents($pluginPath.DIRECTORY_SEPARATOR.'composer.json', json_encode([
                'name' => 'acme/master-core-plugin-guard-fixture',
                'version' => '1.0.0',
                'type' => 'master-core-plugin',
                'autoload' => ['psr-4' => ['GuardFixture\\' => 'src/']],
                'extra' => ['laravel' => ['providers' => ['GuardFixture\\SentinelPluginProvider']]],
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            file_put_contents($pluginPath.DIRECTORY_SEPARATOR.'src/SentinelPluginProvider.php', '<?php namespace GuardFixture; final class SentinelPluginProvider extends \\Illuminate\\Support\\ServiceProvider { public function __construct($app) { parent::__construct($app); file_put_contents(getenv("GUARD_FIXTURE_SENTINEL"), "instantiated"); } public function register(): void { file_put_contents(getenv("GUARD_FIXTURE_SENTINEL"), "registered"); } }');
            $require['acme/master-core-plugin-guard-fixture'] = '^1.0';
            $repositories[] = [
                'type' => 'path',
                'url' => str_replace('\\', '/', $pluginPath),
                'options' => ['symlink' => false, 'versions' => ['acme/master-core-plugin-guard-fixture' => '1.0.0']],
            ];
        }

        file_put_contents($consumer.DIRECTORY_SEPARATOR.'composer.json', json_encode([
            'name' => 'fixture/provider-guard-consumer',
            'type' => 'project',
            'require' => $require,
            'repositories' => $repositories,
            'config' => ['allow-plugins' => new \stdClass, 'sort-packages' => true, 'platform' => ['php' => PHP_VERSION]],
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    private function install(string $consumer): void
    {
        $this->composer($consumer, ['install', '--no-interaction', '--prefer-dist', '--no-progress', '--no-scripts', '--no-plugins']);
    }

    private function writeMinimalLaravelApplication(string $consumer): void
    {
        foreach (['bootstrap/cache', 'routes', 'config', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views'] as $directory) {
            if (! is_dir($consumer.DIRECTORY_SEPARATOR.$directory)) {
                mkdir($consumer.DIRECTORY_SEPARATOR.$directory, 0777, true);
            }
        }

        copy($this->workspace.DIRECTORY_SEPARATOR.'bootstrap/app.php', $consumer.DIRECTORY_SEPARATOR.'bootstrap/app.php');
        copy($this->workspace.DIRECTORY_SEPARATOR.'config/app.php', $consumer.DIRECTORY_SEPARATOR.'config/app.php');
        file_put_contents($consumer.DIRECTORY_SEPARATOR.'routes/web.php', "<?php return static function (): void {};\n");
        file_put_contents($consumer.DIRECTORY_SEPARATOR.'routes/console.php', "<?php return static function (): void {};\n");
        file_put_contents($consumer.DIRECTORY_SEPARATOR.'bootstrap/providers.php', "<?php return [];\n");
    }

    private function assertGuardFailureForMissingPackage(string $consumer): void
    {
        $this->composer($consumer, ['remove', 'itassistance-bd/laravel-master-core-plugin-runtime', '--no-interaction', '--no-scripts', '--no-plugins', '--no-progress']);

        $process = $this->phpProcess($consumer, '$app = require '.var_export($consumer.DIRECTORY_SEPARATOR.'bootstrap/app.php', true).';');
        $process->run();
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('provider guard is missing, stale, or incompatible', $process->getErrorOutput());
    }

    private function assertGuardFailureForIncompatiblePackage(string $consumer): void
    {
        $package = $this->temporaryRoot.DIRECTORY_SEPARATOR.'incompatible-package';
        mkdir($package.DIRECTORY_SEPARATOR.'src/Bootstrap', 0777, true);
        file_put_contents($package.DIRECTORY_SEPARATOR.'composer.json', json_encode([
            'name' => 'itassistance-bd/laravel-master-core-plugin-runtime',
            'version' => '0.0.9',
            'type' => 'library',
            'require' => ['php' => '^8.2', 'laravel/framework' => '^12.0'],
            'autoload' => ['psr-4' => ['MasterCore\\PluginRuntime\\' => 'src/']],
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        file_put_contents($package.DIRECTORY_SEPARATOR.'src/Bootstrap/PluginProviderMetadataGuard.php', '<?php namespace MasterCore\\PluginRuntime\\Bootstrap; final class PluginProviderMetadataGuard { public static function validateAndRefresh(\\Illuminate\\Foundation\\PackageManifest $manifest): void {} }');

        $manifestPath = $consumer.DIRECTORY_SEPARATOR.'composer.json';
        $manifest = json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $manifest['require']['itassistance-bd/laravel-master-core-plugin-runtime'] = '0.0.9';
        $manifest['config']['allow-plugins'] = (object) [];
        array_unshift($manifest['repositories'], [
            'type' => 'path',
            'url' => str_replace('\\', '/', $package),
            'options' => ['symlink' => false, 'versions' => ['itassistance-bd/laravel-master-core-plugin-runtime' => '0.0.9']],
        ]);
        file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->composer($consumer, ['update', 'itassistance-bd/laravel-master-core-plugin-runtime', '--no-interaction', '--no-scripts', '--no-plugins', '--no-progress']);

        $process = $this->phpProcess($consumer, '$app = require '.var_export($consumer.DIRECTORY_SEPARATOR.'bootstrap/app.php', true).';');
        $process->run();
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('provider guard is missing, stale, or incompatible', $process->getErrorOutput());
    }

    private function runPhp(string $consumer, string $code): string
    {
        $process = $this->phpProcess($consumer, $code);
        $process->mustRun();

        return trim($process->getOutput());
    }

    private function phpProcess(string $consumer, string $code): Process
    {
        $autoload = var_export($consumer.DIRECTORY_SEPARATOR.'vendor/autoload.php', true);

        return new Process(
            [PHP_BINARY, '-r', '$loader = require '.$autoload.'; '.$code],
            $consumer,
            ['GUARD_FIXTURE_SENTINEL' => $consumer.DIRECTORY_SEPARATOR.'plugin-provider-instantiated'],
            null,
            60,
        );
    }

    private function composer(string $consumer, array $arguments): void
    {
        $process = new Process(
            [...$this->composerPrefix, ...$arguments],
            $consumer,
            ['COMPOSER_HOME' => $this->composerHome, 'COMPOSER_CACHE_DIR' => $this->composerCache, 'COMPOSER_ALLOW_SUPERUSER' => '1'],
            null,
            240,
        );
        $process->mustRun();
    }

    private function resolveComposerPrefix(): array
    {
        $phar = getenv('COMPOSER_PHAR');
        if (is_string($phar) && is_file($phar)) {
            $prefix = [PHP_BINARY];
            $extensionDirectory = ini_get('extension_dir');
            $zipExtension = is_string($extensionDirectory) ? $extensionDirectory.DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'php_zip.dll' : 'zip.so') : '';

            if (! extension_loaded('zip') && $zipExtension !== '' && is_file($zipExtension)) {
                $prefix[] = '-d';
                $prefix[] = 'extension='.$zipExtension;
            }

            $prefix[] = $phar;

            return $prefix;
        }

        $composer = getenv('COMPOSER_BINARY');
        if (is_string($composer) && $composer !== '') {
            return [$composer];
        }

        return ['composer'];
    }
}
