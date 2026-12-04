<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Discovery\IsolatedPluginPackageDiscovery;
use MasterCore\PluginRuntime\Exceptions\PluginValidationException;
use MasterCore\PluginRuntime\Manifest\ManifestErrorCode;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Support\DuplicateJsonKeyDetector;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class PluginManifestValidatorTest extends TestCase
{
    private string $root;
    private string $store;
    private string $packageRoot;
    private string $vendor;
    private string $installedPath;
    private ?string $outsideTarget = null;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'isolated-plugin-store-'.bin2hex(random_bytes(8));
        $this->store = $this->root.DIRECTORY_SEPARATOR.'packages';
        $this->packageRoot = $this->store.DIRECTORY_SEPARATOR.'com.acme'.DIRECTORY_SEPARATOR.'master-core-plugin-crm'.DIRECTORY_SEPARATOR.'1.2.0';
        $this->vendor = $this->root.DIRECTORY_SEPARATOR.'host'.DIRECTORY_SEPARATOR.'vendor';
        $this->installedPath = $this->vendor.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json';
        mkdir($this->packageRoot, 0777, true);
        mkdir(dirname($this->installedPath), 0777, true);
        file_put_contents($this->installedPath, json_encode(['packages' => [
            ['name' => 'laravel/framework', 'version' => 'v12.71.0', 'type' => 'library'],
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
        self::assertStringStartsWith('isolated-plugin-store-', basename($target));

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            /** @var SplFileInfo $entry */
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($target);
        if ($this->outsideTarget !== null && file_exists($this->outsideTarget)) {
            unlink($this->outsideTarget);
        }
    }

    public function test_valid_data_package_is_discovered_inactive_with_versioned_configuration(): void
    {
        $descriptors = $this->discover();

        self::assertCount(1, $descriptors);
        self::assertSame('com.acme.crm', $descriptors[0]->manifest->id);
        self::assertSame('com.acme/master-core-plugin-crm', $descriptors[0]->composerPackage);
        self::assertSame('1.2.0', $descriptors[0]->composerVersion);
        self::assertSame('inactive', $descriptors[0]->status);
        self::assertSame(['schema_version' => 1, 'data' => ['display' => ['compact' => true]]], $descriptors[0]->manifest->configuration);
        self::assertFalse(class_exists('Acme\\MasterCore\\Plugins\\Crm\\Provider', false));
    }

    public function test_empty_isolated_store_is_a_valid_empty_catalog(): void
    {
        $this->removePackageTree();

        self::assertSame([], $this->discover());
    }

    public function test_plugin_packages_in_root_composer_metadata_are_rejected_as_graph_violations(): void
    {
        file_put_contents($this->installedPath, json_encode(['packages' => [
            ['name' => 'acme/master-core-plugin-crm', 'version' => '1.2.0', 'type' => 'master-core-plugin'],
        ]], JSON_THROW_ON_ERROR));

        $this->assertDiscoveryCode(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN);
    }

    public function test_missing_manifest_is_rejected(): void
    {
        $this->removePackageTree();
        mkdir($this->packageRoot, 0777, true);

        $this->assertDiscoveryCode(ManifestErrorCode::MANIFEST_MISSING);
    }

    public function test_malformed_json_is_rejected(): void
    {
        $this->writePackage('{bad json');

        $this->assertDiscoveryCode(ManifestErrorCode::MANIFEST_JSON_INVALID);
    }

    public function test_duplicate_json_keys_are_detected_at_any_object_depth(): void
    {
        $json = '{"schema_version":1,"id":"com.acme.crm","name":"CRM","version":"1.2.0","core_api":"^1.0","configuration":{"schema_version":1,"data":{"mode":"one","mode":"two"}}}';
        $this->writePackage($json);

        self::assertTrue(DuplicateJsonKeyDetector::containsDuplicateKeys(file_get_contents($this->packageRoot.'/plugin.json')));
        $this->assertDiscoveryCode(ManifestErrorCode::JSON_DUPLICATE_KEY);
    }

    public function test_non_duplicate_escaped_keys_are_accepted_by_duplicate_detector(): void
    {
        self::assertFalse(DuplicateJsonKeyDetector::containsDuplicateKeys('{"label":"quote: \\"","nested":{"a":1,"b":2}}'));
    }

    public function test_invalid_canonical_identity_is_rejected(): void
    {
        $this->writePackage(null, ['id' => 'Com.Acme.crm']);

        $this->assertDiscoveryCode(ManifestErrorCode::PLUGIN_ID_INVALID);
    }

    public function test_hyphenated_plugin_identity_segment_is_rejected_consistently(): void
    {
        $this->writePackage(null, ['id' => 'com.acme.crm-pro']);

        $this->assertDiscoveryCode(ManifestErrorCode::PLUGIN_ID_INVALID);
    }

    public function test_hyphenated_plugin_dependency_identity_is_rejected(): void
    {
        $manifest = $this->defaultManifest();
        $manifest['dependencies']['plugins'] = ['com.acme.crm-pro' => '^1.0'];

        try {
            (new PluginManifestValidator)->validate(json_encode($manifest, JSON_THROW_ON_ERROR),
                'com.acme/master-core-plugin-crm', '1.2.0', $this->packageRoot, []);
            self::fail('Noncanonical plugin dependency identity was accepted.');
        } catch (PluginValidationException $exception) {
            self::assertSame(ManifestErrorCode::DEPENDENCY_INVALID, $exception->errorCode);
        }
    }

    public function test_directory_and_manifest_identity_must_match(): void
    {
        $this->writePackage(null, ['id' => 'com.other.crm']);

        $this->assertDiscoveryCode(ManifestErrorCode::PACKAGE_IDENTITY_MISMATCH);
    }

    public function test_version_directory_and_manifest_version_must_match(): void
    {
        $this->writePackage(null, ['version' => '2.0.0']);

        $this->assertDiscoveryCode(ManifestErrorCode::PACKAGE_IDENTITY_MISMATCH);
    }

    public function test_dependency_wildcard_must_be_single_and_terminal(): void
    {
        $validator = new PluginManifestValidator;
        $manifest = $this->defaultManifest();
        foreach (['1.x.2', '1.x.*'] as $constraint) {
            $manifest['dependencies']['composer']['acme/crm-domain'] = $constraint;
            try {
                $validator->validate(json_encode($manifest, JSON_THROW_ON_ERROR),
                    'com.acme/master-core-plugin-crm', '1.2.0', $this->packageRoot, []);
                self::fail('Ambiguous dependency constraint was accepted: '.$constraint);
            } catch (PluginValidationException $exception) {
                self::assertSame(ManifestErrorCode::DEPENDENCY_INVALID, $exception->errorCode);
            }
        }

        $manifest['dependencies']['composer']['acme/crm-domain'] = '3.x';
        $descriptor = $validator->validate(json_encode($manifest, JSON_THROW_ON_ERROR),
            'com.acme/master-core-plugin-crm', '1.2.0', $this->packageRoot, []);
        self::assertSame('3.x', $descriptor->manifest->dependencies['composer']['acme/crm-domain']);
    }

    public function test_manifest_and_package_versions_respect_runtime_identity_length_boundary(): void
    {
        $validator = new PluginManifestValidator;
        $validVersion = '1.2.3+'.str_repeat('a', 94);
        self::assertSame(100, strlen($validVersion));
        $manifest = array_replace($this->defaultManifest(), ['version' => $validVersion]);
        $json = json_encode($manifest, JSON_THROW_ON_ERROR);

        $descriptor = $validator->validate($json, 'com.acme/master-core-plugin-crm', $validVersion, $this->packageRoot, []);
        self::assertSame($validVersion, $descriptor->composerVersion);

        $oversizedVersion = $validVersion.'a';
        $manifest['version'] = $oversizedVersion;
        try {
            $validator->validate(json_encode($manifest, JSON_THROW_ON_ERROR), 'com.acme/master-core-plugin-crm', $oversizedVersion, $this->packageRoot, []);
            self::fail('Oversized manifest version was accepted.');
        } catch (PluginValidationException $exception) {
            self::assertSame(ManifestErrorCode::VERSION_INVALID, $exception->errorCode);
        }

        try {
            $validator->validate($json, 'com.acme/master-core-plugin-crm', $oversizedVersion, $this->packageRoot, []);
            self::fail('Oversized package version was accepted.');
        } catch (PluginValidationException $exception) {
            self::assertSame(ManifestErrorCode::PACKAGE_IDENTITY_MISMATCH, $exception->errorCode);
        }
    }

    public function test_package_presence_does_not_imply_activation_or_trust(): void
    {
        $descriptor = $this->discover()[0];

        self::assertSame('inactive', $descriptor->status);
        self::assertSame('master-core-data-package-v1', $descriptor->packageMetadata['format']);
        self::assertArrayNotHasKey('publisher', $descriptor->packageMetadata);
    }

    public function test_manifest_accepts_only_validated_data_only_contributions(): void
    {
        $this->writePackage(null, ['contributions'=>[
            ['type'=>'navigation','id'=>'com.acme.crm.home','label'=>'CRM','route'=>'core.dashboard','order'=>10],
            ['type'=>'settings','id'=>'com.acme.crm.settings','label'=>'Settings','settings_key'=>'com.acme.crm.endpoint'],
        ]]);
        $descriptor=$this->discover()[0];
        self::assertCount(2,$descriptor->manifest->contributions);
        self::assertSame('core.dashboard',$descriptor->manifest->contributions[0]['route']);

        $this->writePackage(null, ['contributions'=>[['type'=>'unknown','id'=>'com.acme.crm.x','label'=>'X']]]);
        $this->assertDiscoveryCode(ManifestErrorCode::CONTRIBUTION_INVALID);
    }

    public function test_manifest_rejects_callback_contribution_metadata(): void
    {
        $this->writePackage(null, ['contributions'=>[['type'=>'navigation','id'=>'com.acme.crm.home','label'=>'CRM','route'=>'core.dashboard','callback'=>'Plugin::run']]]);
        $this->assertDiscoveryCode(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN);
    }

    public function test_manifest_configuration_schema_supplies_defaults_and_rejects_embedded_secrets(): void
    {
        $this->writePackage(null, [
            'configuration_schema'=>[
                'endpoint'=>['type'=>'string','default'=>'https://service.example','max_length'=>256],
                'token'=>['type'=>'string','sensitive'=>true,'required'=>true],
            ],
            'configuration'=>null,
        ]);
        $manifest=$this->discover()[0]->manifest;
        self::assertSame('https://service.example',$manifest->configuration['data']['endpoint']);
        self::assertSame(true,$manifest->configurationSchema['token']['sensitive']);

        $this->writePackage(null, [
            'configuration_schema'=>['token'=>['type'=>'string','sensitive'=>true]],
            'configuration'=>['schema_version'=>1,'data'=>['token'=>'plaintext-secret']],
        ]);
        $this->assertDiscoveryCode(ManifestErrorCode::CONFIGURATION_INVALID);
    }

    public function test_manifest_rejects_invalid_configuration_schema_definition(): void
    {
        $this->writePackage(null, ['configuration_schema'=>['endpoint'=>['type'=>'object','default'=>[]]]]);
        $this->assertDiscoveryCode(ManifestErrorCode::CONFIGURATION_INVALID);
    }

    public function test_plugin_provider_or_executable_manifest_metadata_is_rejected(): void
    {
        foreach (['provider', 'providers', 'autoload', 'scripts', 'class', 'classmap', 'files', 'installer', 'composer'] as $field) {
            $this->writePackage(null, [$field => ['sentinel' => 'Acme\\Plugin\\Provider']]);
            $this->assertDiscoveryCode(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN, $field);
        }
    }

    public function test_composer_autoload_files_psr4_classmap_scripts_and_installer_metadata_are_rejected(): void
    {
        $composerMetadata = [
            ['autoload' => ['files' => ['src/bootstrap.php']]],
            ['autoload' => ['psr-4' => ['Acme\\Plugin\\' => 'src/']]],
            ['autoload' => ['classmap' => ['src/']]],
            ['scripts' => ['post-install-cmd' => ['php src/install.php']]],
            ['type' => 'composer-plugin', 'extra' => ['class' => 'Acme\\Installer\\Plugin']],
        ];

        foreach ($composerMetadata as $metadata) {
            $this->writePackage(null, [], ['composer.json' => json_encode($metadata, JSON_THROW_ON_ERROR)]);
            $this->assertDiscoveryCode(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN);
        }
    }

    public function test_path_traversal_in_declared_resource_is_rejected(): void
    {
        $this->writePackage(null, ['resources' => ['files' => ['resources/../../outside.txt']]]);

        $this->assertDiscoveryCode(ManifestErrorCode::RESOURCE_PATH_INVALID);
    }

    public function test_resources_directory_itself_is_not_a_valid_resource_file(): void
    {
        $this->writePackage(null, ['resources' => ['files' => ['resources/']]]);

        $this->assertDiscoveryCode(ManifestErrorCode::RESOURCE_PATH_INVALID);
    }

    public function test_symlinked_package_resource_is_rejected_when_supported(): void
    {
        $this->outsideTarget = $this->root.'-outside.txt';
        file_put_contents($this->outsideTarget, 'outside');
        $resources = $this->packageRoot.DIRECTORY_SEPARATOR.'resources';
        mkdir($resources, 0777, true);
        if (! @symlink($this->outsideTarget, $resources.DIRECTORY_SEPARATOR.'outside.txt')) {
            if (getenv('PLUGIN_RUNTIME_REQUIRE_SYMLINK_TESTS') === 'true') {
                self::fail('The Linux symlink security job requires symlink creation to succeed.');
            }
            self::markTestSkipped('This filesystem does not permit creating a resource symlink.');
        }

        $this->assertDiscoveryCode(ManifestErrorCode::PACKAGE_PATH_INVALID);
        self::assertSame('outside', file_get_contents($this->outsideTarget));
    }

    public function test_unexpected_php_files_are_rejected_without_being_loaded(): void
    {
        $marker = $this->root.DIRECTORY_SEPARATOR.'php-file-executed';
        $this->writePackage(null, [], ['resources/Provider.php' => '<?php file_put_contents('.var_export($marker, true).', "executed");']);

        $this->assertDiscoveryCode(ManifestErrorCode::PACKAGE_EXECUTABLE_METADATA_FORBIDDEN);
        self::assertFileDoesNotExist($marker);
        self::assertFalse(class_exists('Acme\\MasterCore\\Plugins\\Crm\\Provider', false));
    }

    public function test_oversized_manifest_is_rejected_before_parsing(): void
    {
        $this->writePackage(null, ['description' => str_repeat('x', 70000)]);

        $this->assertDiscoveryCode(ManifestErrorCode::MANIFEST_TOO_LARGE);
    }

    public function test_excessive_declared_resource_count_is_rejected(): void
    {
        $paths = array_map(static fn (int $index): string => 'resources/file-'.$index.'.json', range(1, 129));
        $this->writePackage(null, ['resources' => ['files' => $paths]]);

        $this->assertDiscoveryCode(ManifestErrorCode::PACKAGE_CONTENT_LIMIT_EXCEEDED);
    }

    public function test_declared_json_resources_are_validated_as_data_with_duplicate_key_checks(): void
    {
        $this->writePackage(null, ['resources' => ['files' => ['resources/catalog.json']]], [
            'resources/catalog.json' => '{"label":"CRM","label":"Injected"}',
        ]);

        $this->assertDiscoveryCode(ManifestErrorCode::JSON_DUPLICATE_KEY);
    }

    public function test_config_directory_requires_schema_versioned_data(): void
    {
        $this->writePackage(null, [], ['config/settings.json' => '{"schema_version":1,"data":{"page_size":25}}']);
        self::assertCount(1, $this->discover());

        $this->writePackage(null, [], ['config/settings.json' => '{"data":{"page_size":25}}']);
        $this->assertDiscoveryCode(ManifestErrorCode::CONFIGURATION_INVALID);
    }

    public function test_invalid_configuration_schema_is_rejected(): void
    {
        $this->writePackage(null, ['configuration' => ['schema_version' => 2, 'data' => []]]);

        $this->assertDiscoveryCode(ManifestErrorCode::CONFIGURATION_INVALID);
    }

    public function test_root_composer_autoload_graph_does_not_gain_plugin_files(): void
    {
        $workspace = dirname(__DIR__, 5);
        $files = [
            $workspace.'/composer.json',
            $workspace.'/composer.lock',
            $workspace.'/vendor/composer/autoload_files.php',
            $workspace.'/vendor/composer/autoload_psr4.php',
            $workspace.'/vendor/composer/autoload_classmap.php',
        ];
        $before = array_map(static fn (string $path): string => hash_file('sha256', $path), $files);
        $this->discover();
        $after = array_map(static fn (string $path): string => hash_file('sha256', $path), $files);

        self::assertSame($before, $after);
        foreach ($files as $path) {
            self::assertStringNotContainsString('Acme\\MasterCore\\Plugins\\Crm\\Provider', (string) file_get_contents($path));
        }
        self::assertStringNotContainsString('acme/master-core-plugin-crm', file_get_contents($workspace.'/composer.json'));
    }

    public function test_package_store_cannot_be_inside_or_equal_to_vendor(): void
    {
        $this->assertDiscoveryCode(ManifestErrorCode::PACKAGE_PATH_INVALID, null, $this->vendor);
    }

    private function discover(?string $store = null): array
    {
        return (new IsolatedPluginPackageDiscovery(new PluginManifestValidator))->discover(
            $store ?? $this->store,
            $this->installedPath,
            $this->vendor,
        );
    }

    private function assertDiscoveryCode(string $expected, ?string $context = null, ?string $store = null): void
    {
        try {
            $this->discover($store);
            self::fail('Expected isolated package discovery rejection: '.$expected.($context === null ? '' : ' ('.$context.')'));
        } catch (PluginValidationException $exception) {
            self::assertSame($expected, $exception->errorCode, $context ?? '');
        }
    }

    /** @param array<string, mixed> $overrides @param array<string, string> $extraFiles */
    private function writePackage(?string $rawManifest = null, array $overrides = [], array $extraFiles = []): void
    {
        $this->removePackageTree();
        mkdir($this->packageRoot, 0777, true);
        $manifest = array_replace_recursive($this->defaultManifest(), $overrides);
        file_put_contents($this->packageRoot.'/plugin.json', $rawManifest ?? json_encode($manifest, JSON_THROW_ON_ERROR));
        foreach ($extraFiles as $relative => $contents) {
            $path = $this->packageRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }
            file_put_contents($path, $contents);
        }
    }

    /** @return array<string, mixed> */
    private function defaultManifest(): array
    {
        return [
            'schema_version' => 1,
            'id' => 'com.acme.crm',
            'name' => 'CRM data package',
            'description' => 'Declarative plugin metadata.',
            'version' => '1.2.0',
            'core_api' => '^1.0',
            'dependencies' => ['composer' => ['acme/crm-domain' => '^3.0'], 'plugins' => []],
            'permissions' => ['com.acme.crm.records.view' => ['group' => 'CRM', 'description' => 'View records.']],
            'resources' => ['files' => []],
            'configuration' => ['schema_version' => 1, 'data' => ['display' => ['compact' => true]]],
        ];
    }

    private function removePackageTree(): void
    {
        if (! is_dir($this->packageRoot)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->packageRoot, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            /** @var SplFileInfo $entry */
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->packageRoot);
        $packageDirectory = dirname($this->packageRoot);
        if (is_dir($packageDirectory) && scandir($packageDirectory) === ['.', '..']) {
            rmdir($packageDirectory);
        }
        $namespaceDirectory = dirname($packageDirectory);
        if (is_dir($namespaceDirectory) && scandir($namespaceDirectory) === ['.', '..']) {
            rmdir($namespaceDirectory);
        }
    }
}
