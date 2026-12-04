<?php

namespace MasterCore\PluginRuntime\Tests\Feature;

use App\Models\User;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\PublicationRepository;
use MasterCore\PluginRuntime\Data\PackageAuthenticity;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\PluginManifest;
use MasterCore\PluginRuntime\Catalog\ValidatedPluginPackageCatalog;
use MasterCore\PluginRuntime\Discovery\IsolatedPluginPackageDiscovery;
use MasterCore\PluginRuntime\Exceptions\PluginCatalogUnavailableException;
use MasterCore\PluginRuntime\Http\Controllers\PluginCatalogController;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Configuration\PluginConfigurationStore;
use MasterCore\PluginRuntime\Configuration\PluginConfigurationValidator;
use MasterCore\PluginRuntime\Installation\PluginInstallationInventory;
use MasterCore\AuditLogs\Contracts\AuditLogger;
use MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider;
use MasterCore\RolesPermissions\Support\PermissionRegistry;
use MasterCore\UserManagement\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Cache\RateLimiter;
use Tests\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class PluginCatalogApiTest extends TestCase
{
    private ?string $fixtureRoot = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        $this->app['cache']->setDefaultDriver('array');
        $this->app->forgetInstance(RateLimiter::class);
        // The Core active-user middleware reloads Eloquent from persistence. Keep this API
        // authorization fixture DB-free; dedicated User Management tests cover that control.
        $this->withoutMiddleware(EnsureActiveUser::class);
    }

    public function test_catalog_endpoint_is_versioned_authenticated_authorized_and_rate_limited(): void
    {
        $this->app->register(PluginRuntimeServiceProvider::class);
        $route = $this->app['router']->getRoutes()->getByName('master-core.plugins.index');

        self::assertNotNull($route);
        self::assertSame('GET', $route->methods()[0]);
        self::assertSame('api/v1/plugins', $route->uri());
        self::assertContains('auth:sanctum', $route->gatherMiddleware());
        self::assertContains('can:view-plugin-management', $route->gatherMiddleware());
        self::assertContains('throttle:30,1', $route->gatherMiddleware());
        self::assertNotNull(app(PermissionRegistry::class)->definition('view-plugin-management'));
        self::assertCount(16, collect($this->app['router']->getRoutes()->getRoutes())->filter(
            static fn ($registered): bool => str_starts_with($registered->uri(), 'api/v1/plugins'),
        )->unique(static fn ($registered): string => $registered->methods()[0].' '.$registered->uri()));
        $publications = $this->app['router']->getRoutes()->getByName('master-core.plugins.publications.index');
        self::assertNotNull($publications);
        self::assertContains('auth:sanctum', $publications->gatherMiddleware());
        self::assertContains('can:view-plugin-management', $publications->gatherMiddleware());
        self::assertContains('can:view-plugin-publications', $publications->gatherMiddleware());
        self::assertContains('can:view-plugin-publication-history', $publications->gatherMiddleware());

        $this->getJson('/api/v1/plugins')->assertUnauthorized();
    }

    public function test_security_sensitive_routes_reject_unknown_query_and_body_fields_before_data_access(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->app->register(PluginRuntimeServiceProvider::class);
        $this->authenticateForCatalog(true);
        Gate::define('manage-plugin-installations', static fn (): bool => true);
        Gate::define('manage-plugin-configuration', static fn (): bool => true);
        Gate::define('view-plugin-publications', static fn (): bool => true);
        Gate::define('view-plugin-publication-history', static fn (): bool => true);
        Gate::define('submit-plugin-publications', static fn (): bool => true);
        Gate::define('approve-plugin-publications', static fn (): bool => true);

        $this->getJson('/api/v1/plugins?unexpected_field=private-value')
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_query_invalid']]);

        $this->postJson('/api/v1/plugins/com.example.crm/install', ['version' => '1.0.0', 'unexpected_field' => 'private-value'])
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_install_request_invalid']]);

        $this->getJson('/api/v1/plugins/installed?unexpected_field=private-value')
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_query_invalid']]);
        $this->getJson('/api/v1/plugins/com.example.crm?unexpected_field=private-value')
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_query_invalid']]);
        $this->getJson('/api/v1/plugins/com.example.crm/configuration?unexpected_field=private-value')
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_query_invalid']]);
        $this->getJson('/api/v1/plugins/com.example.crm/contributions?unexpected_field=private-value')
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_query_invalid']]);

        $this->putJson('/api/v1/plugins/com.example.crm/configuration', ['data' => [], 'unexpected_field' => 'private-value'])
            ->assertUnprocessable()
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_configuration_request_invalid']]);

        $this->getJson('/api/v1/plugins/publications?unexpected_field=private-value')
            ->assertUnprocessable()
            ->assertJsonPath('errors.request.0', 'Unsupported fields were supplied.');

        $this->postJson('/api/v1/plugins/publications', ['plugin_id' => 'com.example.crm', 'request_id' => '123e4567-e89b-42d3-a456-426614174000', 'unexpected_field' => 'private-value'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.request.0', 'Unsupported fields were supplied.')
            ->assertDontSee('private-value');

        $submissionId = '01J00000000000000000000000';
        $this->getJson('/api/v1/plugins/publications/'.$submissionId.'?unexpected_field=private-value')
            ->assertUnprocessable()
            ->assertJsonPath('errors.request.0', 'Unsupported fields were supplied.');
        $this->postJson('/api/v1/plugins/publications/'.$submissionId.'/approve', [
            'request_id' => '123e4567-e89b-42d3-a456-426614174000',
            'expected_row_version' => 1,
            'unexpected_field' => 'private-value',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.request.0', 'Unsupported fields were supplied.')
            ->assertDontSee('private-value');


    }

    public function test_authenticated_user_with_registered_catalog_ability_can_read_available_catalog(): void
    {
        $this->authenticateForCatalog(true);
        $this->bindRealCatalog([
            ['namespace' => 'com.example', 'slug' => 'crm', 'id' => 'com.example.crm', 'version' => '1.0.0'],
        ]);

        $this->getJson('/api/v1/plugins')
            ->assertOk()
            ->assertJsonPath('data.plugins.0.id', 'com.example.crm')
            ->assertJsonPath('data.plugins.0.discovery_status', 'discovered')
            ->assertJsonPath('data.plugins.0.validation_status', 'validated')
            ->assertJsonPath('data.plugins.0.installation_status', 'not_installed')
            ->assertJsonPath('data.plugins.0.installation_eligible', false)
            ->assertJsonPath('data.plugins.0.runtime_status', 'inactive')
            ->assertJsonPath('data.plugins.0.activation_eligibility', 'blocked_p04');
    }

    public function test_publication_listing_requires_both_publication_read_permissions_and_uses_repository_data(): void
    {
        $this->app->register(PluginRuntimeServiceProvider::class);
        $this->authenticateForCatalog(true);
        Gate::define('view-plugin-publications', static fn (): bool => true);
        Gate::define('view-plugin-publication-history', static fn (): bool => true);
        $repository = \Mockery::mock(PublicationRepository::class);
        $repository->shouldReceive('list')->once()->with(null, null, 1, 20)->andReturn(['submissions' => [], 'total' => 0]);
        $this->app->instance(PublicationRepository::class, $repository);

        $this->getJson('/api/v1/plugins/publications')
            ->assertOk()
            ->assertJsonPath('data.submissions', [])
            ->assertJsonPath('meta.total', 0);

        Gate::define('view-plugin-publication-history', static fn (): bool => false);
        $this->getJson('/api/v1/plugins/publications')->assertForbidden();
    }

    public function test_a_safely_accessible_empty_package_store_returns_a_distinct_empty_catalog(): void
    {
        $this->authenticateForCatalog(true);
        $this->bindRealCatalog([]);

        $this->getJson('/api/v1/plugins')
            ->assertOk()
            ->assertJsonPath('data.plugins', [])
            ->assertJsonPath('data.summary.discovered', 0)
            ->assertJsonPath('data.summary.invalid', 0)
            ->assertJsonPath('data.invalid_packages', [])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_catalog_reports_invalid_packages_separately_and_keeps_valid_packages_visible(): void
    {
        $this->authenticateForCatalog(true);
        $this->bindRealCatalog([
            ['namespace' => 'com.example', 'slug' => 'crm', 'id' => 'com.example.crm', 'version' => '1.0.0'],
        ]);
        $invalidRoot = $this->fixtureRoot.DIRECTORY_SEPARATOR.'packages'.DIRECTORY_SEPARATOR.'com.example'.DIRECTORY_SEPARATOR.'master-core-plugin-broken'.DIRECTORY_SEPARATOR.'1.0.0';
        mkdir($invalidRoot, 0777, true);
        file_put_contents($invalidRoot.DIRECTORY_SEPARATOR.'plugin.json', '{"id":');

        $response = $this->getJson('/api/v1/plugins')->assertOk()
            ->assertJsonPath('data.plugins.0.id', 'com.example.crm')
            ->assertJsonPath('data.summary.discovered', 1)
            ->assertJsonPath('data.summary.invalid', 1)
            ->assertJsonPath('data.invalid_packages.0.package', 'com.example/master-core-plugin-broken')
            ->assertJsonPath('data.invalid_packages.0.version', '1.0.0')
            ->assertJsonPath('data.invalid_packages.0.reason_code', 'manifest_json_invalid');

        self::assertStringNotContainsString($this->fixtureRoot, $response->getContent());
    }

    public function test_core_api_incompatible_package_remains_visible_but_blocked_from_installation(): void
    {
        $this->authenticateForCatalog(true);
        $this->bindRealCatalog([
            ['namespace' => 'com.example', 'slug' => 'legacy', 'id' => 'com.example.legacy', 'version' => '1.0.0', 'core_api' => '^2.0'],
        ]);

        $response = $this->getJson('/api/v1/plugins')->assertOk()
            ->assertJsonPath('data.plugins.0.id', 'com.example.legacy')
            ->assertJsonPath('data.plugins.0.validation_status', 'validated')
            ->assertJsonPath('data.plugins.0.compatibility_status', 'incompatible')
            ->assertJsonPath('data.plugins.0.installation_eligible', false)
            ->assertJsonPath('data.summary.invalid', 0);
        self::assertContains('core_api_incompatible', $response->json('data.plugins.0.installation_blockers'));
    }

    public function test_authenticated_user_without_catalog_ability_is_forbidden(): void
    {
        $this->authenticateForCatalog(false);
        $this->bindCatalog([]);

        $this->getJson('/api/v1/plugins')->assertForbidden();
        $this->getJson('/api/v1/plugins/com.example.crm/contributions')->assertForbidden();
    }

    public function test_authenticated_request_to_unavailable_catalog_returns_generic_503(): void
    {
        $this->authenticateForCatalog(true);
        $catalog = new class implements PluginCatalog
        {
            public function all(): array
            {
                throw PluginCatalogUnavailableException::unavailable();
            }

            public function find(string $pluginId): ?PluginDescriptor
            {
                return null;
            }
        };
        $this->app->instance(PluginCatalog::class, $catalog);

        $this->getJson('/api/v1/plugins')
            ->assertStatus(503)
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_catalog_unavailable']]);
    }

    public function test_dependency_statuses_and_order_are_present_in_the_api(): void
    {
        $this->bindRealCatalog([
            ['namespace' => 'com.example', 'slug' => 'app', 'id' => 'com.example.app', 'version' => '1.0.0', 'dependencies' => ['plugins' => ['com.example.base' => '^1.0']]],
            ['namespace' => 'com.example', 'slug' => 'base', 'id' => 'com.example.base', 'version' => '1.2.0'],
            ['namespace' => 'com.example', 'slug' => 'missingconsumer', 'id' => 'com.example.missingconsumer', 'version' => '1.0.0', 'dependencies' => ['plugins' => ['com.example.absent' => '^1.0']]],
            ['namespace' => 'com.example', 'slug' => 'incompatibleconsumer', 'id' => 'com.example.incompatibleconsumer', 'version' => '1.0.0', 'dependencies' => ['plugins' => ['com.example.base' => '^2.0']]],
            ['namespace' => 'com.example', 'slug' => 'cyclea', 'id' => 'com.example.cyclea', 'version' => '1.0.0', 'dependencies' => ['plugins' => ['com.example.cycleb' => '^1.0']]],
            ['namespace' => 'com.example', 'slug' => 'cycleb', 'id' => 'com.example.cycleb', 'version' => '1.0.0', 'dependencies' => ['plugins' => ['com.example.cyclea' => '^1.0']]],
        ]);
        $this->authenticateForCatalog(true);

        $response = $this->getJson('/api/v1/plugins')->assertOk();
        $ids = array_column($response->json('data.plugins'), 'id');
        $plugins = array_column($response->json('data.plugins'), null, 'id');

        self::assertLessThan(array_search('com.example.app', $ids, true), array_search('com.example.base', $ids, true));
        self::assertSame('blocked', $plugins['com.example.missingconsumer']['dependency_status']);
        self::assertContains('dependency_missing', $plugins['com.example.missingconsumer']['dependency_issues']);
        self::assertSame('blocked', $plugins['com.example.incompatibleconsumer']['dependency_status']);
        self::assertContains('dependency_incompatible', $plugins['com.example.incompatibleconsumer']['dependency_issues']);
        self::assertContains('dependency_cycle', $plugins['com.example.cyclea']['dependency_issues']);
        self::assertContains('dependency_cycle', $plugins['com.example.cycleb']['dependency_issues']);
        self::assertSame('inactive', $plugins['com.example.cyclea']['runtime_status']);
    }

    public function test_invalid_php_package_is_classified_without_loading_or_activating_it(): void
    {
        $this->bindRealCatalog([
            ['namespace' => 'com.example', 'slug' => 'evil', 'id' => 'com.example.evil', 'version' => '1.0.0', 'extra_file' => 'evil.php'],
        ]);
        $this->authenticateForCatalog(true);

        $this->getJson('/api/v1/plugins')
            ->assertOk()
            ->assertJsonPath('data.plugins', [])
            ->assertJsonPath('data.summary.discovered', 0)
            ->assertJsonPath('data.summary.invalid', 1)
            ->assertJsonPath('data.invalid_packages.0.reason_code', 'package_executable_metadata_forbidden');
        self::assertFalse(class_exists('MasterCore\\PluginRuntime\\Tests\\Fixtures\\EvilPackageSentinel', false));
    }

    public function test_authenticated_catalog_request_is_throttled_after_limit(): void
    {
        $this->authenticateForCatalog(true);
        $this->bindCatalog([]);

        for ($request = 0; $request < 30; $request++) {
            $this->getJson('/api/v1/plugins')->assertOk();
        }

        $this->getJson('/api/v1/plugins')->assertTooManyRequests();
    }

    public function test_catalog_response_exposes_only_validated_metadata_and_security_states(): void
    {
        $catalog = new class implements PluginCatalog
        {
            public function all(): array
            {
                return [new PluginDescriptor(
                    new PluginManifest(
                        1,
                        'com.example.crm',
                        'CRM',
                        'Customer management data',
                        '1.2.0',
                        '^1.0',
                        ['composer' => [], 'plugins' => []],
                        ['com.example.crm.view' => ['group' => 'CRM', 'description' => 'View CRM records.']],
                        [],
                        ['schema_version' => 1, 'data' => ['secret' => 'must-not-be-returned']],
                    ),
                    'example/master-core-plugin-crm',
                    '1.2.0',
                    'C:\\private\\package\\path',
                    str_repeat('a', 64),
                    [],
                    new PackageAuthenticity(signature: 'valid', publisherTrust: 'unknown'),
                    'satisfied',
                    [],
                )];
            }

            public function find(string $pluginId): ?PluginDescriptor
            {
                return null;
            }
        };

        $response = (new PluginCatalogController($catalog))(request());
        $payload = $response->getData(true);
        $plugin = $payload['data']['plugins'][0];

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('com.example.crm', $plugin['id']);
        self::assertSame('satisfied', $plugin['dependency_status']);
        self::assertSame('valid', $plugin['signature']);
        self::assertSame('unknown', $plugin['publisher_trust']);
        self::assertSame('not_approved', $plugin['publication_status']);
        self::assertSame('blocked_p04', $plugin['activation_eligibility']);
        self::assertSame('inactive', $plugin['runtime_status']);
        self::assertSame('available', $plugin['diagnostics']['status']);
        self::assertArrayNotHasKey('packageRoot', $plugin);
        self::assertArrayNotHasKey('package_root', $plugin);
        self::assertStringNotContainsString('private', json_encode($payload, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('must-not-be-returned', json_encode($payload, JSON_THROW_ON_ERROR));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function test_detail_configuration_and_contributions_are_core_projected_without_secrets(): void
    {
        $this->authenticateForCatalog(true);
        $plugin = new PluginDescriptor(
            new PluginManifest(1, 'com.example.crm', 'CRM', 'Customer data', '1.2.0', '^1.0',
                ['composer' => [], 'plugins' => []], [], [], null,
                [
                    ['id' => 'com.example.crm.menu.z', 'type' => 'admin_menu', 'label' => 'CRM Z', 'order' => 5],
                    ['id' => 'com.example.crm.menu.a', 'type' => 'admin_menu', 'label' => 'CRM A', 'order' => 1],
                ],
                ['enabled' => ['type' => 'boolean', 'default' => true], 'api_key' => ['type' => 'string', 'sensitive' => true]]),
            'example/master-core-plugin-crm', '1.2.0', 'C:\\private\\package', str_repeat('a', 64), [],
            new PackageAuthenticity(signature: 'valid', publisherTrust: 'unknown'), 'satisfied', [],
        );
        $this->bindCatalog([$plugin]);
        $this->fixtureRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'plugin-catalog-api-'.bin2hex(random_bytes(8));
        mkdir($this->fixtureRoot, 0700, true);
        $this->app->instance(PluginConfigurationStore::class, new PluginConfigurationStore(
            $this->fixtureRoot.DIRECTORY_SEPARATOR.'configuration', app('encrypter'), new PluginConfigurationValidator,
        ));
        $this->app->instance(PluginInstallationInventory::class, new PluginInstallationInventory($this->fixtureRoot.DIRECTORY_SEPARATOR.'inventory.json'));

        $this->getJson('/api/v1/plugins/com.example.crm/configuration')->assertOk()
            ->assertJsonPath('data.values.enabled', true)
            ->assertJsonPath('data.sensitive_fields.api_key.redacted', true)
            ->assertJsonPath('data.sensitive_fields.api_key.configured', false)
            ->assertJsonMissingPath('data.values.api_key');
        $this->getJson('/api/v1/plugins/com.example.crm/contributions')->assertOk()
            ->assertJsonPath('data.contributions.0.owner', 'com.example.crm')
            ->assertJsonPath('data.contributions.0.validation_status', 'validated')
            ->assertJsonPath('data.contributions.0.id', 'com.example.crm.menu.a')
            ->assertJsonPath('data.contributions.1.id', 'com.example.crm.menu.z');
        $this->getJson('/api/v1/plugins/com.example.crm')
            ->assertOk()->assertJsonPath('data.plugin.manifest.id', 'com.example.crm')
            ->assertDontSee('C:\\private\\package');
    }

    public function test_contribution_response_contains_only_the_requested_plugins_declarations(): void
    {
        $this->authenticateForCatalog(true);
        $pluginA = new PluginDescriptor(
            new PluginManifest(1, 'com.example.alpha', 'Alpha', null, '1.0.0', '^1.0', ['composer' => [], 'plugins' => []], [], [], null,
                [['type' => 'navigation', 'id' => 'com.example.alpha.home', 'label' => 'Alpha', 'route' => 'core.alpha']]),
            'example/master-core-plugin-alpha', '1.0.0', 'C:\\private\\alpha', str_repeat('a', 64), [],
        );
        $pluginB = new PluginDescriptor(
            new PluginManifest(1, 'com.example.beta', 'Beta', null, '1.0.0', '^1.0', ['composer' => [], 'plugins' => []], [], [], null,
                [['type' => 'navigation', 'id' => 'com.example.beta.home', 'label' => 'Beta', 'route' => 'core.beta']]),
            'example/master-core-plugin-beta', '1.0.0', 'C:\\private\\beta', str_repeat('b', 64), [],
        );
        $this->bindCatalog([$pluginA, $pluginB]);

        $this->getJson('/api/v1/plugins/com.example.alpha/contributions')->assertOk()
            ->assertJsonPath('data.plugin_id', 'com.example.alpha')
            ->assertJsonCount(1, 'data.contributions')
            ->assertJsonPath('data.contributions.0.id', 'com.example.alpha.home')
            ->assertDontSee('com.example.beta.home');
    }

    public function test_diagnostics_are_structured_allowlisted_and_do_not_expose_raw_validation_details(): void
    {
        $this->authenticateForCatalog(true);
        $plugin = new PluginDescriptor(
            new PluginManifest(1, 'com.example.crm', 'CRM', null, '1.2.0', '^1.0',
                ['composer' => [], 'plugins' => []], [], [], null),
            'example/master-core-plugin-crm', '1.2.0', 'C:\\private\\package', str_repeat('a', 64), [],
            new PackageAuthenticity(signature: 'invalid', publisherTrust: 'unavailable', reason: 'C:\\private\\package\\secret'),
            'blocked', ['dependency_missing', 'C:\\private\\package\\secret'],
        );
        $this->bindCatalog([$plugin]);

        $response = $this->getJson('/api/v1/plugins/com.example.crm')->assertOk();
        $diagnostics = $response->json('data.plugin.diagnostics');
        $codes = array_column($diagnostics['items'], 'code');

        self::assertSame('available', $diagnostics['status']);
        self::assertContains('signature_invalid', $codes);
        self::assertContains('publisher_trust_unavailable', $codes);
        self::assertContains('dependency_missing', $codes);
        self::assertStringNotContainsString('private', json_encode($diagnostics, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('secret', json_encode($diagnostics, JSON_THROW_ON_ERROR));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function test_healthy_package_diagnostics_have_an_explicit_available_empty_result(): void
    {
        $this->authenticateForCatalog(true);
        $plugin = new PluginDescriptor(
            new PluginManifest(1, 'com.example.crm', 'CRM', null, '1.2.0', '^1.0',
                ['composer' => [], 'plugins' => []], [], [], null),
            'example/master-core-plugin-crm', '1.2.0', 'C:\\private\\package', str_repeat('a', 64), [],
            new PackageAuthenticity(signature: 'valid', publisherTrust: 'trusted'),
            'satisfied', [],
        );
        $this->bindCatalog([$plugin]);

        $this->getJson('/api/v1/plugins/com.example.crm')->assertOk()
            ->assertJsonPath('data.plugin.diagnostics.status', 'available')
            ->assertJsonPath('data.plugin.diagnostics.items', []);
    }

    public function test_management_permission_and_invalid_install_request_are_enforced(): void
    {
        self::assertNotNull(app(PermissionRegistry::class)->definition('manage-plugin-installations'));
        Gate::define('manage-plugin-installations', static fn (): bool => false);
        $this->actingAs(new User, 'web');
        $this->postJson('/api/v1/plugins/com.example.crm/install', ['version' => '1.0.0'])->assertForbidden();

        Gate::define('manage-plugin-installations', static fn (): bool => true);
        $this->postJson('/api/v1/plugins/com.example.crm/install', ['version' => ['invalid']])->assertUnprocessable()
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_install_request_invalid']]);
    }

    public function test_installation_write_endpoint_enforces_its_ten_request_limit(): void
    {
        Gate::define('manage-plugin-installations', static fn (): bool => true);
        $user = new User;
        $user->forceFill(['id' => 987661, 'is_active' => true]);
        $this->actingAs($user, 'web');
        for ($request = 0; $request < 10; $request++) {
            $this->postJson('/api/v1/plugins/com.example.crm/install', ['version' => ['invalid']])->assertUnprocessable();
        }
        $this->postJson('/api/v1/plugins/com.example.crm/install', ['version' => ['invalid']])->assertTooManyRequests();
    }

    public function test_configuration_write_endpoint_enforces_its_ten_request_limit(): void
    {
        Gate::define('manage-plugin-configuration', static fn (): bool => true);
        $user = new User;
        $user->forceFill(['id' => 987662, 'is_active' => true]);
        $this->actingAs($user, 'web');
        $this->bindCatalog([]);
        for ($request = 0; $request < 10; $request++) {
            $this->putJson('/api/v1/plugins/com.example.crm/configuration', ['data' => ['enabled' => true]])->assertNotFound();
        }
        $this->putJson('/api/v1/plugins/com.example.crm/configuration', ['data' => ['enabled' => true]])->assertTooManyRequests();
    }

    public function test_installed_inventory_and_catalog_query_validation_are_available(): void
    {
        $this->authenticateForCatalog(true);
        $this->getJson('/api/v1/plugins/installed')->assertOk()
            ->assertJsonPath('data.plugins', [])
            ->assertJsonPath('data.activation_status', 'disabled');
        $this->getJson('/api/v1/plugins?status=unknown-filter')->assertUnprocessable()
            ->assertExactJson(['success' => false, 'error' => ['code' => 'plugin_query_invalid']]);
    }

    public function test_installation_is_rejected_by_core_eligibility_and_records_safe_audit_events(): void
    {
        $this->authenticateForCatalog(true);
        Gate::define('manage-plugin-installations', static fn (): bool => true);
        $this->bindCatalog([$this->descriptor('com.example.crm', '1.2.0')]);
        $audit = new class implements AuditLogger {
            public array $events = [];
            public function record(array $event): void { $this->events[] = $event; }
        };
        $this->app->instance(AuditLogger::class, $audit);

        $response = $this->postJson('/api/v1/plugins/com.example.crm/install', ['version' => '1.2.0'])
            ->assertStatus(409)
            ->assertJsonPath('data.operation_status', 'rejected')
            ->assertJsonPath('data.activated', false)
            ->assertJsonPath('error.code', 'plugin_installation_blocked');
        self::assertContains('signature_invalid', $response->json('error.reason_codes'));
        self::assertSame([
            'plugin.installation.requested',
            'plugin.installation.validation_rejected',
        ], array_column($audit->events, 'event_name'));
        self::assertStringNotContainsString('private', json_encode($audit->events, JSON_THROW_ON_ERROR));
    }

    public function test_configuration_update_is_permission_gated_validated_and_audited_without_returning_secrets(): void
    {
        $plugin = new PluginDescriptor(
            new PluginManifest(1, 'com.example.crm', 'CRM', null, '1.2.0', '^1.0',
                ['composer' => [], 'plugins' => []], [], [], null, [],
                ['enabled' => ['type' => 'boolean', 'default' => true], 'api_key' => ['type' => 'string', 'sensitive' => true]]),
            'example/master-core-plugin-crm', '1.2.0', 'C:\\private\\package', str_repeat('a', 64), [],
        );
        $this->bindCatalog([$plugin]);
        $this->fixtureRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'plugin-catalog-api-'.bin2hex(random_bytes(8));
        mkdir($this->fixtureRoot, 0700, true);
        $this->app->instance(PluginConfigurationStore::class, new PluginConfigurationStore(
            $this->fixtureRoot.DIRECTORY_SEPARATOR.'configuration', app('encrypter'), new PluginConfigurationValidator,
        ));
        Schema::create('master_core_roles', static function ($table): void {
            $table->id(); $table->string('role_key'); $table->string('guard_name');
        });
        Schema::create('master_core_permissions', static function ($table): void {
            $table->id(); $table->string('name'); $table->string('guard_name');
        });
        Schema::create('master_core_role_has_permissions', static function ($table): void {
            $table->unsignedBigInteger('role_id'); $table->unsignedBigInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });
        Schema::create('master_core_model_has_roles', static function ($table): void {
            $table->unsignedBigInteger('role_id'); $table->string('model_type'); $table->string('model_id');
            $table->primary(['role_id', 'model_type', 'model_id']);
        });
        $audit = new class implements AuditLogger {
            public array $events = [];
            public function record(array $event): void { $this->events[] = $event; }
        };
        $this->app->instance(AuditLogger::class, $audit);
        $user = new User;
        $user->forceFill(['id' => 987654, 'is_active' => true]);
        $this->actingAs($user, 'web');
        DB::table('master_core_roles')->insert(['id' => 1, 'role_key' => 'configuration-test', 'guard_name' => 'web']);
        $permissionId = DB::table('master_core_permissions')->insertGetId(['name' => 'view-plugin-management', 'guard_name' => 'web']);
        DB::table('master_core_role_has_permissions')->insert(['role_id' => 1, 'permission_id' => $permissionId]);
        DB::table('master_core_model_has_roles')->insert(['role_id' => 1, 'model_type' => $this->app['auth']->guard('web')->user()->getMorphClass(), 'model_id' => '987654']);
        $this->putJson('/api/v1/plugins/com.example.crm/configuration', ['data' => ['enabled' => false]])->assertForbidden();

        $permissionId = DB::table('master_core_permissions')->insertGetId(['name' => 'manage-plugin-configuration', 'guard_name' => 'web']);
        DB::table('master_core_role_has_permissions')->insert(['role_id' => 1, 'permission_id' => $permissionId]);
        $this->putJson('/api/v1/plugins/com.example.crm/configuration', ['data' => ['unknown' => 'value']])
            ->assertUnprocessable()->assertJsonPath('error.code', 'plugin_configuration_invalid');
        $this->putJson('/api/v1/plugins/com.example.crm/configuration', ['data' => ['enabled' => false]])
            ->assertOk()->assertJsonPath('data.configuration.values.enabled', false)
            ->assertJsonPath('data.configuration.sensitive_fields.api_key.redacted', true)
            ->assertJsonMissingPath('data.configuration.values.api_key');
        self::assertSame('plugin.configuration.changed', $audit->events[0]['event_name']);
        self::assertSame(['enabled'], $audit->events[0]['metadata']['changed_keys']);
        self::assertStringNotContainsString('C:\\private\\package', json_encode($audit->events, JSON_THROW_ON_ERROR));

        // Resolve a fresh store instance, as a later request would, and read the persisted file again.
        $this->app->instance(PluginConfigurationStore::class, new PluginConfigurationStore(
            $this->fixtureRoot.DIRECTORY_SEPARATOR.'configuration', app('encrypter'), new PluginConfigurationValidator,
        ));
        $this->getJson('/api/v1/plugins/com.example.crm/configuration')->assertOk()
            ->assertJsonPath('data.values.enabled', false)
            ->assertJsonPath('data.sensitive_fields.api_key.redacted', true)
            ->assertJsonMissingPath('data.values.api_key');
    }

    public function test_encrypted_configuration_survives_fresh_reads_and_remains_isolated_between_plugins(): void
    {
        $this->fixtureRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'plugin-config-persistence-'.bin2hex(random_bytes(8));
        $storeDirectory = $this->fixtureRoot.DIRECTORY_SEPARATOR.'configuration';
        $schema = [
            'enabled' => ['type' => 'boolean', 'default' => false],
            'api_key' => ['type' => 'string', 'sensitive' => true],
        ];
        $store = new PluginConfigurationStore($storeDirectory, app('encrypter'), new PluginConfigurationValidator);
        $store->update('com.example.alpha', $schema, ['enabled' => true, 'api_key' => 'alpha-secret'], static function (): void {});
        $store->update('com.example.beta', $schema, ['enabled' => false, 'api_key' => 'beta-secret'], static function (): void {});
        $store->update('com.example.alpha', $schema, ['enabled' => false], static function (): void {});

        $freshStore = new PluginConfigurationStore($storeDirectory, app('encrypter'), new PluginConfigurationValidator);
        self::assertSame(['enabled' => false, 'api_key' => 'alpha-secret'], $freshStore->read('com.example.alpha', $schema));
        self::assertSame(['enabled' => false, 'api_key' => 'beta-secret'], $freshStore->read('com.example.beta', $schema));

        try {
            $freshStore->update('com.example.beta', $schema, ['enabled' => true], static function (): void {
                throw new \RuntimeException('Injected audit failure.');
            });
            self::fail('A failed audit callback must not leave the new configuration persisted.');
        } catch (\RuntimeException $exception) {
            self::assertSame('plugin_configuration_audit_unavailable', $exception->getMessage());
        }
        self::assertSame(false, (new PluginConfigurationStore($storeDirectory, app('encrypter'), new PluginConfigurationValidator))
            ->read('com.example.beta', $schema)['enabled']);

        $corruptPath = $storeDirectory.DIRECTORY_SEPARATOR.hash('sha256', 'com.example.beta').'.enc';
        file_put_contents($corruptPath, 'malformed encrypted state');
        try {
            $freshStore->read('com.example.beta', $schema);
            self::fail('Malformed persisted configuration must fail closed.');
        } catch (\RuntimeException $exception) {
            self::assertSame('plugin_configuration_unavailable', $exception->getMessage());
        }
    }

    public function test_unavailable_catalog_returns_generic_no_store_error(): void
    {
        $catalog = new class implements PluginCatalog
        {
            public function all(): array
            {
                throw PluginCatalogUnavailableException::unavailable();
            }

            public function find(string $pluginId): ?PluginDescriptor
            {
                return null;
            }
        };

        $response = (new PluginCatalogController($catalog))(request());

        self::assertSame(503, $response->getStatusCode());
        self::assertSame(['success' => false, 'error' => ['code' => 'plugin_catalog_unavailable']], $response->getData(true));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    protected function tearDown(): void
    {
        if ($this->fixtureRoot !== null && is_dir($this->fixtureRoot)) {
            $fixture = realpath($this->fixtureRoot);
            $temporaryRoot = realpath(sys_get_temp_dir());
            self::assertNotFalse($fixture);
            self::assertNotFalse($temporaryRoot);
            self::assertStringStartsWith($temporaryRoot.DIRECTORY_SEPARATOR, $fixture);
            self::assertMatchesRegularExpression('/^plugin-(?:catalog-api|config-persistence)-/', basename($fixture));
            $this->removeFixtureTree($fixture);
        }

        parent::tearDown();
    }

    private function authenticateForCatalog(bool $allowed): void
    {
        self::assertNotNull(app(PermissionRegistry::class)->definition('view-plugin-management'));
        self::assertNotNull(app(PermissionRegistry::class)->definition('view-plugin-publications'));
        self::assertNotNull(app(PermissionRegistry::class)->definition('view-plugin-publication-history'));
        Gate::define('view-plugin-management', static fn (): bool => $allowed);
        $user = new User;
        $user->forceFill(['id' => 987654, 'is_active' => true]);
        $this->actingAs($user, 'web');
    }

    /** @param list<PluginDescriptor> $descriptors */
    private function bindCatalog(array $descriptors): void
    {
        $catalog = new class($descriptors) implements PluginCatalog
        {
            /** @param list<PluginDescriptor> $descriptors */
            public function __construct(private readonly array $descriptors) {}

            public function all(): array
            {
                return $this->descriptors;
            }

            public function find(string $pluginId): ?PluginDescriptor
            {
                foreach ($this->descriptors as $descriptor) {
                    if ($descriptor->manifest->id === $pluginId) {
                        return $descriptor;
                    }
                }

                return null;
            }
        };
        $this->app->instance(PluginCatalog::class, $catalog);
    }

    /** @param list<array<string, mixed>> $packages */
    private function bindRealCatalog(array $packages): void
    {
        $this->fixtureRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'plugin-catalog-api-'.bin2hex(random_bytes(8));
        $store = $this->fixtureRoot.DIRECTORY_SEPARATOR.'packages';
        $vendor = $this->fixtureRoot.DIRECTORY_SEPARATOR.'vendor';
        $installed = $vendor.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json';
        mkdir($store, 0777, true);
        mkdir(dirname($installed), 0777, true);
        file_put_contents($installed, json_encode(['packages' => []], JSON_THROW_ON_ERROR));

        foreach ($packages as $package) {
            $root = $store.DIRECTORY_SEPARATOR.$package['namespace'].DIRECTORY_SEPARATOR.'master-core-plugin-'.$package['slug'].DIRECTORY_SEPARATOR.$package['version'];
            mkdir($root, 0777, true);
            $manifest = [
                'schema_version' => 1,
                'id' => $package['id'],
                'name' => $package['id'],
                'version' => $package['version'],
                'core_api' => $package['core_api'] ?? '^1.0',
                'dependencies' => array_merge(['composer' => [], 'plugins' => []], $package['dependencies'] ?? []),
                'permissions' => [],
                'resources' => ['files' => []],
            ];
            file_put_contents($root.DIRECTORY_SEPARATOR.'plugin.json', json_encode($manifest, JSON_THROW_ON_ERROR));
            if (isset($package['extra_file'])) {
                file_put_contents($root.DIRECTORY_SEPARATOR.$package['extra_file'], '<?php class MasterCore\\PluginRuntime\\Tests\\Fixtures\\EvilPackageSentinel {}');
            }
        }

        $discovery = new IsolatedPluginPackageDiscovery(new PluginManifestValidator);
        $catalog = new ValidatedPluginPackageCatalog(
            $discovery,
            $store,
            $installed,
            $vendor,
        );
        $this->app->instance(PluginCatalog::class, $catalog);
    }

    private function removeFixtureTree(string $fixture): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            /** @var SplFileInfo $entry */
            if ($entry->isLink()) {
                unlink($entry->getPathname());
            } elseif ($entry->isDir()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($fixture);
    }

    /** @param array<string, string> $pluginDependencies */
    private function descriptor(string $id, string $version, array $pluginDependencies = []): PluginDescriptor
    {
        $manifest = new PluginManifest(1, $id, $id, null, $version, '^1.0', ['composer' => [], 'plugins' => $pluginDependencies], [], [], null);

        return new PluginDescriptor($manifest, 'example/master-core-plugin-'.str_replace('.', '-', $id), $version, 'C:\\private\\package', str_repeat('a', 64), []);
    }
}
