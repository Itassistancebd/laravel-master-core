<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use MasterCore\PluginRuntime\Catalog\ValidatedPluginPackageCatalog;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Discovery\IsolatedPluginPackageDiscovery;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

final class IsolatedPluginPackageBootstrapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_invalid_isolated_package_is_classified_without_blocking_core_bootstrap(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'invalid-plugin-bootstrap-'.bin2hex(random_bytes(8));
        $store = $root.DIRECTORY_SEPARATOR.'packages';
        $package = $store.DIRECTORY_SEPARATOR.'com.acme'.DIRECTORY_SEPARATOR.'master-core-plugin-crm'.DIRECTORY_SEPARATOR.'1.0.0';
        mkdir($package, 0777, true);
        file_put_contents($package.DIRECTORY_SEPARATOR.'plugin.json', '{invalid');

        try {
            self::assertTrue($this->app->isBooted());
            self::assertInstanceOf(ValidatedPluginPackageCatalog::class, $this->app->make(PluginCatalog::class));

            $catalog = new ValidatedPluginPackageCatalog(
                new IsolatedPluginPackageDiscovery(new PluginManifestValidator),
                $store,
                base_path('vendor/composer/installed.json'),
                base_path('vendor'),
            );
            self::assertSame([], $catalog->all());
            self::assertSame('manifest_json_invalid', $catalog->invalidPackages()[0]->reasonCode);
            self::assertTrue($this->app->isBooted());
            $this->get('/')->assertOk();
        } finally {
            $tempRoot = realpath(sys_get_temp_dir());
            $target = realpath($root);
            self::assertNotFalse($tempRoot);
            self::assertNotFalse($target);
            self::assertStringStartsWith($tempRoot.DIRECTORY_SEPARATOR, $target);
            self::assertStringStartsWith('invalid-plugin-bootstrap-', basename($target));
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $entry) {
                /** @var SplFileInfo $entry */
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($target);
        }
    }
}
