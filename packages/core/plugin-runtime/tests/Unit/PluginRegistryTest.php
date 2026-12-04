<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\PluginManifest;
use MasterCore\PluginRuntime\Exceptions\PluginValidationException;
use MasterCore\PluginRuntime\Manifest\ManifestErrorCode;
use MasterCore\PluginRuntime\Registry\PluginRegistry;
use PHPUnit\Framework\TestCase;

final class PluginRegistryTest extends TestCase
{
    public function test_rejects_duplicate_plugin_identity(): void
    {
        $registry = new PluginRegistry;
        $registry->add($this->descriptor('com.example.crm', 'example/master-core-plugin-crm'));

        $this->expectException(PluginValidationException::class);
        $this->expectExceptionMessage(ManifestErrorCode::DUPLICATE_PLUGIN_ID);
        $registry->add($this->descriptor('com.example.crm', 'other/master-core-plugin-crm'));
    }

    public function test_rejects_duplicate_composer_package_identity(): void
    {
        $registry = new PluginRegistry;
        $registry->add($this->descriptor('com.example.crm', 'example/master-core-plugin-crm'));

        try {
            $registry->add($this->descriptor('org.example.crm', 'example/master-core-plugin-crm'));
            self::fail('A Composer package cannot bind to more than one plugin identity.');
        } catch (PluginValidationException $exception) {
            self::assertSame(ManifestErrorCode::DUPLICATE_COMPOSER_PACKAGE, $exception->errorCode);
        }
    }

    private function descriptor(string $id, string $package): PluginDescriptor
    {
        $manifest = new PluginManifest(1, $id, 'CRM', null, '1.0.0', '^1.0', [], [], [], null);

        return new PluginDescriptor($manifest, $package, '1.0.0', sys_get_temp_dir(), str_repeat('a', 64), []);
    }
}
