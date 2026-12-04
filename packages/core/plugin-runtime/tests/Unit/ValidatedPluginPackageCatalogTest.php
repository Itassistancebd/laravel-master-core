<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Catalog\ValidatedPluginPackageCatalog;
use MasterCore\PluginRuntime\Discovery\IsolatedPluginPackageDiscovery;
use MasterCore\PluginRuntime\Exceptions\PluginCatalogUnavailableException;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class ValidatedPluginPackageCatalogTest extends TestCase
{
    private string $root;
    private string $store;
    private string $vendor;
    private string $installedPath;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'validated-data-plugin-catalog-'.bin2hex(random_bytes(8));
        $this->store = $this->root.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'master-core-plugin-packages';
        $this->vendor = $this->root.DIRECTORY_SEPARATOR.'vendor';
        $this->installedPath = $this->vendor.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json';
        mkdir($this->store, 0777, true);
        mkdir(dirname($this->installedPath), 0777, true);
        file_put_contents($this->installedPath, json_encode(['packages' => [
            ['name' => 'acme/crm-domain', 'version' => '3.2.0', 'type' => 'library'],
        ]], JSON_THROW_ON_ERROR));
        $this->writePackage();
    }

    protected function tearDown(): void
    {
        $tempRoot = realpath(sys_get_temp_dir());
        $target = realpath($this->root);
        self::assertNotFalse($tempRoot);
        self::assertNotFalse($target);
        self::assertStringStartsWith($tempRoot.DIRECTORY_SEPARATOR, $target);
        self::assertStringStartsWith('validated-data-plugin-catalog-', basename($target));

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            /** @var SplFileInfo $entry */
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($target);
    }

    public function test_discovery_returns_validated_inactive_data_package_without_loading_php(): void
    {
        $catalog = $this->catalog();

        self::assertSame(['com.acme.crm'], array_map(static fn ($descriptor) => $descriptor->manifest->id, $catalog->all()));
        self::assertSame('inactive', $catalog->find('com.acme.crm')?->status);
        self::assertSame('missing', $catalog->find('com.acme.crm')?->authenticity->signature);
        self::assertSame('ineligible', $catalog->find('com.acme.crm')?->authenticity->futureActivationEligibility);
        self::assertFalse(class_exists('Acme\\MasterCore\\Plugins\\Crm\\Provider', false));
    }

    public function test_absent_plugin_is_not_inferred_from_root_composer_packages(): void
    {
        $this->removePackage();

        self::assertSame([], $this->catalog()->all());
        self::assertNull($this->catalog()->find('com.acme.crm'));
    }

    public function test_invalid_candidates_are_classified_without_hiding_valid_or_dependency_blocked_packages(): void
    {
        $this->writeCandidate('missingdependency', '1.0.0', $this->encode($this->manifest('com.acme.missingdependency', '1.0.0', [
            'plugins' => ['com.acme.absent' => '^1.0'],
        ])));
        $this->writeCandidate('incompatibledependency', '1.0.0', $this->encode($this->manifest('com.acme.incompatibledependency', '1.0.0', [
            'composer' => ['acme/crm-domain' => '^4.0'],
        ])));
        $this->writeCandidate('invalid-json', '1.0.0', '{"id":');
        $this->writeCandidate('schema-invalid', '1.0.0', $this->encode($this->manifest('com.acme.schema-invalid', '1.0.0', [], 99)));
        $this->writeCandidate('identity-invalid', '1.0.0', $this->encode($this->manifest('com.acme.otherid', '1.0.0')));
        $this->writeCandidate('missing-manifest', '1.0.0', null);
        $this->writeCandidate('duplicate', '1.0.0', $this->encode($this->manifest('com.acme.duplicate', '1.0.0')));
        $this->writeCandidate('duplicate', '2.0.0', $this->encode($this->manifest('com.acme.duplicate', '2.0.0')));
        $invalidPath = $this->store.DIRECTORY_SEPARATOR.'com.acme'.DIRECTORY_SEPARATOR.'unsafe-name'.DIRECTORY_SEPARATOR.'1.0.0';
        mkdir($invalidPath, 0777, true);
        file_put_contents($invalidPath.DIRECTORY_SEPARATOR.'plugin.json', '{}');

        $catalog = $this->catalog();
        $byId = [];
        foreach ($catalog->all() as $plugin) $byId[$plugin->manifest->id] = $plugin;

        self::assertArrayHasKey('com.acme.crm', $byId);
        self::assertArrayHasKey('com.acme.missingdependency', $byId);
        self::assertSame('blocked', $byId['com.acme.missingdependency']->dependencyStatus);
        self::assertContains('dependency_missing', $byId['com.acme.missingdependency']->dependencyIssues);
        self::assertArrayHasKey('com.acme.incompatibledependency', $byId);
        self::assertSame('blocked', $byId['com.acme.incompatibledependency']->dependencyStatus);
        self::assertContains('dependency_incompatible', $byId['com.acme.incompatibledependency']->dependencyIssues);
        self::assertArrayNotHasKey('com.acme.duplicate', $byId);

        $invalid = $catalog->invalidPackages();
        self::assertNotNull($invalid);
        $reasons = array_count_values(array_map(static fn ($item): string => $item->reasonCode, $invalid));
        self::assertSame(1, $reasons['manifest_json_invalid'] ?? 0);
        self::assertSame(1, $reasons['manifest_missing'] ?? 0);
        self::assertSame(1, $reasons['manifest_schema_unsupported'] ?? 0);
        self::assertSame(1, $reasons['package_identity_mismatch'] ?? 0);
        self::assertSame(2, $reasons['duplicate_plugin_id'] ?? 0);
        self::assertSame(1, $reasons['package_path_invalid'] ?? 0);
        foreach ($invalid as $item) {
            self::assertStringNotContainsString($this->root, $this->encode($item->toArray()));
        }
    }

    public function test_package_symlink_is_rejected_without_hiding_an_unrelated_valid_package_when_supported(): void
    {
        $target = $this->root.DIRECTORY_SEPARATOR.'outside.txt';
        file_put_contents($target, 'inert data');
        $link = $this->store.DIRECTORY_SEPARATOR.'com.acme'.DIRECTORY_SEPARATOR.'master-core-plugin-crm'.DIRECTORY_SEPARATOR.'1.2.0'.DIRECTORY_SEPARATOR.'resources-link.txt';
        if (! @symlink($target, $link)) {
            self::markTestSkipped('This Windows filesystem does not permit creating a symlink.');
        }

        $catalog = $this->catalog();
        self::assertSame(['com.acme.crm'], array_map(static fn ($plugin): string => $plugin->manifest->id, $catalog->all()));
        self::assertSame('package_path_invalid', $catalog->invalidPackages()[0]->reasonCode);
        self::assertFileExists($target);
    }

    public function test_invalid_or_malformed_store_does_not_become_a_trusted_empty_catalog(): void
    {
        file_put_contents($this->installedPath, '{invalid');
        $catalog = $this->catalog();

        foreach ([fn () => $catalog->all(), fn () => $catalog->find('com.acme.crm')] as $attempt) {
            try {
                $attempt();
                self::fail('Invalid discovery must not appear as a valid empty catalog.');
            } catch (PluginCatalogUnavailableException $exception) {
                self::assertSame('Validated plugin catalog is unavailable; plugins remain ineligible.', $exception->getMessage());
                self::assertNull($exception->getPrevious());
            }
        }
    }

    public function test_missing_package_store_is_unavailable_instead_of_silently_empty(): void
    {
        $this->removePackage();
        rmdir($this->store);

        $this->expectException(PluginCatalogUnavailableException::class);
        $this->catalog()->all();
    }

    public function test_missing_host_dependency_remains_visible_with_blocked_status(): void
    {
        file_put_contents($this->installedPath, json_encode(['packages' => []], JSON_THROW_ON_ERROR));

        $descriptor = $this->catalog()->find('com.acme.crm');

        self::assertNotNull($descriptor);
        self::assertSame('blocked', $descriptor->dependencyStatus);
        self::assertContains('dependency_missing', $descriptor->dependencyIssues);
        self::assertSame('inactive', $descriptor->status);
    }

    public function test_structurally_valid_but_core_api_incompatible_package_remains_discoverable(): void
    {
        $manifest = $this->manifest('com.acme.crm', '1.2.0');
        $manifest['core_api'] = '^2.0';
        $this->writeCandidate('crm', '1.2.0', $this->encode($manifest));

        $catalog = $this->catalog();
        self::assertSame(['com.acme.crm'], array_map(static fn ($plugin): string => $plugin->manifest->id, $catalog->all()));
        self::assertSame('^2.0', $catalog->find('com.acme.crm')?->manifest->coreApi);
        self::assertSame([], $catalog->invalidPackages());
    }

    private function catalog(): ValidatedPluginPackageCatalog
    {
        return new ValidatedPluginPackageCatalog(
            new IsolatedPluginPackageDiscovery(new PluginManifestValidator),
            $this->store,
            $this->installedPath,
            $this->vendor,
        );
    }

    private function writePackage(): void
    {
        $packageRoot = $this->store.DIRECTORY_SEPARATOR.'com.acme'.DIRECTORY_SEPARATOR.'master-core-plugin-crm'.DIRECTORY_SEPARATOR.'1.2.0';
        mkdir($packageRoot, 0777, true);
        file_put_contents($packageRoot.DIRECTORY_SEPARATOR.'plugin.json', json_encode([
            'schema_version' => 1,
            'id' => 'com.acme.crm',
            'name' => 'CRM',
            'version' => '1.2.0',
            'core_api' => '^1.0',
            'dependencies' => ['composer' => ['acme/crm-domain' => '^3.0'], 'plugins' => []],
            'permissions' => [],
            'resources' => ['files' => []],
        ], JSON_THROW_ON_ERROR));
    }

    /** @param array<string, array<string, string>> $dependencies */
    private function manifest(string $id, string $version, array $dependencies = [], int $schemaVersion = 1): array
    {
        return [
            'schema_version' => $schemaVersion,
            'id' => $id,
            'name' => $id,
            'version' => $version,
            'core_api' => '^1.0',
            'dependencies' => array_merge(['composer' => [], 'plugins' => []], $dependencies),
            'permissions' => [],
            'resources' => ['files' => []],
        ];
    }

    private function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    private function writeCandidate(string $slug, string $version, ?string $manifest): void
    {
        $packageRoot = $this->store.DIRECTORY_SEPARATOR.'com.acme'.DIRECTORY_SEPARATOR.'master-core-plugin-'.$slug.DIRECTORY_SEPARATOR.$version;
        if (! is_dir($packageRoot) && ! mkdir($packageRoot, 0777, true) && ! is_dir($packageRoot)) {
            throw new \RuntimeException('Could not create isolated Plugin package fixture.');
        }
        if ($manifest !== null) file_put_contents($packageRoot.DIRECTORY_SEPARATOR.'plugin.json', $manifest);
    }

    private function removePackage(): void
    {
        $package = $this->store.DIRECTORY_SEPARATOR.'com.acme';
        if (! is_dir($package)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($package, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            /** @var SplFileInfo $entry */
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($package);
    }
}
