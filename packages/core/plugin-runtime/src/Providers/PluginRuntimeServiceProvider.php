<?php

namespace MasterCore\PluginRuntime\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\ActivationSnapshotProvider;
use MasterCore\PluginRuntime\Contracts\PublicationAuditRecorder;
use MasterCore\PluginRuntime\Contracts\PublicationAuthorizer;
use MasterCore\PluginRuntime\Contracts\PublicationRepository;
use MasterCore\PluginRuntime\Catalog\ValidatedPluginPackageCatalog;
use MasterCore\PluginRuntime\Discovery\IsolatedPluginPackageDiscovery;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Repositories\DatabaseActivationSnapshotRepository;
use MasterCore\PluginRuntime\Repositories\DatabasePublicationRepository;
use MasterCore\PluginRuntime\Contracts\PublisherTrustStore;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Contracts\RuntimeActorProvider;
use MasterCore\PluginRuntime\Contracts\RuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Operations\WebRequestRuntimeActorProvider;
use MasterCore\PluginRuntime\Operations\DatabaseRuntimeLifecycleEligibilityVerifier;
use MasterCore\PluginRuntime\Operations\PersistentRuntimeLeaseManager;
use MasterCore\PluginRuntime\Operations\RuntimeOperationStateMachine;
use MasterCore\PluginRuntime\Operations\DatabaseRuntimeLifecycleWriter;
use MasterCore\PluginRuntime\Bootstrap\RuntimeSafeModePolicy;
use MasterCore\PluginRuntime\Bootstrap\MetadataOnlyPluginRuntimeBootstrap;
use MasterCore\PluginRuntime\Console\RuntimeStatusCommand;
use MasterCore\PluginRuntime\Bootstrap\PluginRuntimeBootstrapResult;
use MasterCore\PluginRuntime\Bootstrap\PluginRuntimeBootstrapStatus;
use MasterCore\PluginRuntime\Cache\RuntimeCacheConsistencyVerifier;
use MasterCore\PluginRuntime\Repositories\DatabaseRuntimeOperationAdmission;
use MasterCore\PluginRuntime\Bootstrap\EntrypointVerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Trust\UnavailablePublisherTrustStore;
use MasterCore\PluginRuntime\Trust\PackageSignatureVerifier;
use MasterCore\PluginRuntime\Installation\PluginInstallationInventory;
use MasterCore\PluginRuntime\Installation\DataOnlyPluginInstaller;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use MasterCore\PluginRuntime\Publication\ConnectionBoundPublicationAuditRecorder;
use MasterCore\PluginRuntime\Publication\GatePublicationAuthorizer;
use MasterCore\PluginRuntime\Publication\PublicationEligibilityService;
use MasterCore\PluginRuntime\Publication\PublicationPackageFactsFactory;
use MasterCore\PluginRuntime\Publication\PublicationWorkflowService;
use MasterCore\AuditLogs\Contracts\ConnectionAwareAuditLogger;
use MasterCore\PluginRuntime\Configuration\PluginConfigurationStore;
use MasterCore\PluginRuntime\Configuration\PluginConfigurationValidator;
use Illuminate\Contracts\Encryption\Encrypter;

final class PluginRuntimeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Resolution is lazy: a catalog or Central DB failure never prevents Core boot.
        $this->app->singleton(PublisherTrustStore::class, UnavailablePublisherTrustStore::class);
        $this->app->singleton(VerifiedApplicationReleaseProvider::class, EntrypointVerifiedApplicationReleaseProvider::class);
        $this->app->singleton(RuntimeActorProvider::class, WebRequestRuntimeActorProvider::class);
        $this->app->singleton(RuntimeLifecycleEligibilityVerifier::class, fn ($app): DatabaseRuntimeLifecycleEligibilityVerifier => new DatabaseRuntimeLifecycleEligibilityVerifier(
            $app->make('db'),
            $app->make(PluginCatalog::class),
            $app->make(PublicationEligibilityService::class),
            $app->make(PluginInstallationInventory::class),
            $app->make(VerifiedApplicationReleaseProvider::class),
            $app->make(CanonicalPackageContentHasher::class),
        ));
        $this->app->singleton(DatabaseRuntimeOperationAdmission::class, fn ($app): DatabaseRuntimeOperationAdmission => new DatabaseRuntimeOperationAdmission(
            $app->make('db'),
            $app->make(RuntimeActorProvider::class),
            $app->make(RuntimeLifecycleEligibilityVerifier::class),
        ));
        $this->app->singleton(PersistentRuntimeLeaseManager::class, fn ($app): PersistentRuntimeLeaseManager => new PersistentRuntimeLeaseManager($app->make('db')));
        $this->app->singleton(RuntimeOperationStateMachine::class);
        $this->app->singleton(DatabaseRuntimeLifecycleWriter::class, fn ($app): DatabaseRuntimeLifecycleWriter => new DatabaseRuntimeLifecycleWriter(
            $app->make('db'),
            $app->make(RuntimeActorProvider::class),
            $app->make(RuntimeLifecycleEligibilityVerifier::class),
            $app->make(DatabaseRuntimeOperationAdmission::class),
            $app->make(PersistentRuntimeLeaseManager::class),
            $app->make(ConnectionAwareAuditLogger::class),
            $app->make(VerifiedApplicationReleaseProvider::class),
            $app->make(RuntimeOperationStateMachine::class),
        ));
        $this->app->singleton(PluginCatalog::class, fn ($app): ValidatedPluginPackageCatalog => new ValidatedPluginPackageCatalog(
            new IsolatedPluginPackageDiscovery(
                new PluginManifestValidator,
                new PackageSignatureVerifier($app->make(PublisherTrustStore::class)),
                $app->make(CanonicalPackageContentHasher::class),
            ),
            $app->storagePath('app/master-core-plugin-packages'),
            $app->basePath('vendor/composer/installed.json'),
            $app->basePath('vendor'),
        ));
        $this->app->singleton(ActivationSnapshotProvider::class, DatabaseActivationSnapshotRepository::class);
        $this->app->singleton(CanonicalPackageContentHasher::class);
        $this->app->singleton(RuntimeSafeModePolicy::class);
        $this->app->singleton(RuntimeCacheConsistencyVerifier::class);
        $this->app->singleton(MetadataOnlyPluginRuntimeBootstrap::class, fn ($app): MetadataOnlyPluginRuntimeBootstrap => new MetadataOnlyPluginRuntimeBootstrap(
            $app->make(PluginCatalog::class),
            $app->make(ActivationSnapshotProvider::class),
            $app->make(VerifiedApplicationReleaseProvider::class),
            $app->make(RuntimeLifecycleEligibilityVerifier::class),
            $app->make(CanonicalPackageContentHasher::class),
            $app->make(RuntimeSafeModePolicy::class),
        ));
        $this->app->singleton(PublicationAuthorizer::class, GatePublicationAuthorizer::class);
        $this->app->singleton(PublicationAuditRecorder::class, fn ($app): ConnectionBoundPublicationAuditRecorder => new ConnectionBoundPublicationAuditRecorder(
            $app->make('db'),
            $app->make(ConnectionAwareAuditLogger::class),
        ));
        $this->app->singleton(PublicationRepository::class, DatabasePublicationRepository::class);
        $this->app->singleton(PublicationPackageFactsFactory::class, fn ($app): PublicationPackageFactsFactory => new PublicationPackageFactsFactory(
            $app->make(CanonicalPackageContentHasher::class),
            new PluginManifestValidator,
            new PackageSignatureVerifier($app->make(PublisherTrustStore::class)),
        ));
        $this->app->singleton(PublicationWorkflowService::class);
        $this->app->singleton(PublicationEligibilityService::class);
        $this->app->singleton(PluginInstallationInventory::class, fn ($app): PluginInstallationInventory => new PluginInstallationInventory($app->storagePath('app/master-core-plugin-installations/inventory.json')));
        $this->app->singleton(PluginConfigurationValidator::class);
        $this->app->singleton(PluginConfigurationStore::class, fn ($app): PluginConfigurationStore => new PluginConfigurationStore(
            $app->storagePath('app/master-core-plugin-configuration'),
            $app->make(Encrypter::class),
            $app->make(PluginConfigurationValidator::class),
        ));
        $this->app->singleton(DataOnlyPluginInstaller::class, fn ($app): DataOnlyPluginInstaller => new DataOnlyPluginInstaller(
            new PluginManifestValidator,
            new PackageSignatureVerifier($app->make(PublisherTrustStore::class)),
            $app->storagePath('app/master-core-plugin-installed-packages'),
            $app->storagePath('app/master-core-plugin-installations/inventory.json'),
            $app->basePath('vendor/composer/installed.json'),
            $app->basePath('vendor'),
            $app->make(CanonicalPackageContentHasher::class),
        ));
    }

    public function boot(): void
    {
        $this->app->booted(function (): void {
            try {
                $value = getenv('MASTER_CORE_PLUGIN_SAFE_MODE');
                $result = $this->app->make(MetadataOnlyPluginRuntimeBootstrap::class)
                    ->inspect(is_string($value) ? $value : null);
            } catch (\Throwable) {
                $result = new PluginRuntimeBootstrapResult(PluginRuntimeBootstrapStatus::Unavailable,
                    'runtime_bootstrap_unavailable', null, 0, 0);
            }
            $this->app->instance(PluginRuntimeBootstrapResult::class, $result);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RuntimeStatusCommand::class]);
        }

        if ($this->app->routesAreCached() || Route::has('master-core.plugins.index')) {
            return;
        }

        $prefix = collect([
            trim((string) config('master-core.api_prefix', 'api'), '/'),
            trim((string) config('master-core.api_version', 'v1'), '/'),
        ])->filter()->implode('/');

        Route::prefix($prefix)->group(dirname(__DIR__, 2).'/routes/api.php');
    }
}
