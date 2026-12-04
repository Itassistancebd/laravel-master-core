<?php

namespace MasterCore\PluginRuntime\Repositories;

use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use MasterCore\PluginRuntime\Contracts\ActivationSnapshotProvider;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\VerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Bootstrap\EntrypointVerifiedApplicationReleaseProvider;
use MasterCore\PluginRuntime\Data\ActivationSnapshot;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Exceptions\ActivationStateUnavailableException;
use MasterCore\PluginRuntime\Support\CanonicalGeneration;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use Throwable;

final class DatabaseActivationSnapshotRepository implements ActivationSnapshotProvider
{
    private const CONNECTION = 'plugin_runtime';

    private const SUPPORTED_SCHEMA_VERSION = 1;

    private readonly VerifiedApplicationReleaseProvider $releaseProvider;

    private readonly CanonicalPackageContentHasher $contentHasher;

    public function __construct(
        private readonly DatabaseManager $database,
        private readonly PluginCatalog $catalog,
        ?VerifiedApplicationReleaseProvider $releaseProvider = null,
        ?CanonicalPackageContentHasher $contentHasher = null,
    ) {
        $this->releaseProvider = $releaseProvider ?? new EntrypointVerifiedApplicationReleaseProvider;
        $this->contentHasher = $contentHasher ?? new CanonicalPackageContentHasher;
    }

    public function snapshot(): ActivationSnapshot
    {
        try {
            $configuration = config('database.connections.'.self::CONNECTION);
            if (! is_array($configuration) || ! $this->hasRequiredMySqlConfiguration($configuration)) {
                throw ActivationStateUnavailableException::unavailable();
            }

            $connection = $this->database->connection(self::CONNECTION);
            $driver = $connection->getDriverName();
            $isIsolatedUnitSqlite = $driver === 'sqlite'
                && app()->runningUnitTests()
                && ($configuration['database'] ?? null) === ':memory:';

            if (($driver !== 'mysql' && ! $isIsolatedUnitSqlite) || $connection->transactionLevel() !== 0) {
                throw ActivationStateUnavailableException::unavailable();
            }

            if ($driver === 'mysql') {
                // Apply this only to the next transaction, before beginning the snapshot.
                $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }

            $verifiedReleaseId = $this->releaseProvider->verifiedReleaseId();
            if (! is_string($verifiedReleaseId)
                || preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,127}\z/D', $verifiedReleaseId) !== 1) {
                throw ActivationStateUnavailableException::unavailable();
            }

            return $connection->transaction(fn (): ActivationSnapshot => $this->readSnapshot($connection, $verifiedReleaseId));
        } catch (Throwable) {
            // Never leak driver messages, SQL, credentials, DSNs, or connection details.
            throw ActivationStateUnavailableException::unavailable();
        }
    }

    /** @param array<string, mixed> $configuration */
    private function hasRequiredMySqlConfiguration(array $configuration): bool
    {
        if (($configuration['driver'] ?? null) !== 'mysql') {
            // SQLite is accepted only after connection resolution in the isolated unit-test path.
            return ($configuration['driver'] ?? null) === 'sqlite'
                && app()->runningUnitTests()
                && ($configuration['database'] ?? null) === ':memory:';
        }

        $url = $configuration['url'] ?? null;
        if (is_string($url) && trim($url) !== '') {
            $parts = parse_url($url);

            return is_array($parts)
                && is_string($parts['host'] ?? null) && $parts['host'] !== ''
                && is_string($parts['path'] ?? null) && trim($parts['path'], '/') !== ''
                && is_string($parts['user'] ?? null) && $parts['user'] !== '';
        }

        return is_string($configuration['database'] ?? null) && trim($configuration['database']) !== ''
            && is_string($configuration['username'] ?? null) && trim($configuration['username']) !== ''
            && ((is_string($configuration['host'] ?? null) && trim($configuration['host']) !== '')
                || (is_string($configuration['unix_socket'] ?? null) && trim($configuration['unix_socket']) !== ''));
    }

    private function readSnapshot(Connection $connection, string $verifiedReleaseId): ActivationSnapshot
    {
        // Resolve the complete catalog in one operation. Invalid discovery must not
        // masquerade as an empty catalog when persisted activation data exists.
        $catalog = [];
        $catalogPackages = [];
        foreach ($this->catalog->all() as $descriptor) {
            if (! $descriptor instanceof PluginDescriptor
                || ! is_string($descriptor->manifest->id)
                || ! preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D', $descriptor->manifest->id)
                || ! is_string($descriptor->composerPackage)
                || ! preg_match('~^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$~D', $descriptor->composerPackage)
                || ! is_string($descriptor->composerVersion)
                || ! is_string($descriptor->manifestSha256)
                || ! preg_match('/^[a-f0-9]{64}$/D', $descriptor->manifestSha256)
                || ! is_string($descriptor->packageContentSha256)
                || ! preg_match('/^[a-f0-9]{64}$/D', $descriptor->packageContentSha256)
                || isset($catalog[$descriptor->manifest->id])
                || isset($catalogPackages[$descriptor->composerPackage])) {
                throw ActivationStateUnavailableException::unavailable();
            }

            $catalog[$descriptor->manifest->id] = $descriptor;
            $catalogPackages[$descriptor->composerPackage] = true;
        }

        // The first consistent read establishes the InnoDB REPEATABLE READ snapshot.
        $runtimeRows = $connection->table('master_core_plugin_runtime')->get();
        if ($runtimeRows->count() !== 1) {
            throw ActivationStateUnavailableException::unavailable();
        }

        $runtime = $runtimeRows->first();
        $singletonId = $this->canonicalNonNegativeInteger($runtime->singleton_id ?? null);
        $schemaVersion = $this->canonicalNonNegativeInteger($runtime->schema_version ?? null);
        $generation = $this->canonicalNonNegativeInteger($runtime->generation ?? null);

        if ($singletonId !== 1 || $schemaVersion !== self::SUPPORTED_SCHEMA_VERSION || $generation === null) {
            throw ActivationStateUnavailableException::unavailable();
        }

        $release = $connection->table('master_core_plugin_releases')
            ->where('release_id', $verifiedReleaseId)
            ->first();
        if ($release === null
            || ($release->state ?? null) !== 'verified'
            || ! is_string($release->manifest_set_sha256 ?? null)
            || ! preg_match('/^[a-f0-9]{64}$/D', $release->manifest_set_sha256)
            || ($release->verified_at ?? null) === null) {
            throw ActivationStateUnavailableException::unavailable();
        }

        $plugins = [];
        $pluginPackages = [];
        foreach ($connection->table('master_core_plugins')->orderBy('plugin_id')->get() as $plugin) {
            if (! is_string($plugin->plugin_id ?? null)
                || ! preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D', $plugin->plugin_id)
                || ! is_string($plugin->composer_package ?? null)
                || ! preg_match('~^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$~D', $plugin->composer_package)
                || ! is_string($plugin->package_content_sha256 ?? null)
                || ! preg_match('/^[a-f0-9]{64}$/D', $plugin->package_content_sha256)
                || ! is_string($plugin->compatibility_status ?? null)
                || ($plugin->package_version !== null && ! is_string($plugin->package_version))
                || ($plugin->manifest_sha256 !== null
                    && (! is_string($plugin->manifest_sha256) || ! preg_match('/^[a-f0-9]{64}$/D', $plugin->manifest_sha256)))
                || isset($plugins[$plugin->plugin_id])) {
                throw ActivationStateUnavailableException::unavailable();
            }
            if (isset($pluginPackages[$plugin->composer_package])) {
                throw ActivationStateUnavailableException::unavailable();
            }

            $plugins[$plugin->plugin_id] = $plugin;
            $pluginPackages[$plugin->composer_package] = true;
        }

        $activations = [];
        foreach ($connection->table('master_core_plugin_activations')->orderBy('plugin_id')->get() as $row) {
            if (! is_string($row->plugin_id ?? null)
                || ! preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)+$/D', $row->plugin_id)
                || ! is_string($row->composer_package ?? null)
                || ! preg_match('~^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$~D', $row->composer_package)
                || ! is_string($row->package_version ?? null)
                || ! is_string($row->package_content_sha256 ?? null)
                || ! preg_match('/^[a-f0-9]{64}$/D', $row->package_content_sha256)
                || ! is_string($row->manifest_sha256 ?? null)
                || ! preg_match('/^[a-f0-9]{64}$/D', $row->manifest_sha256)
                || ! is_string($row->application_release_id ?? null)
                || ! hash_equals($verifiedReleaseId, $row->application_release_id)
                || ! in_array($row->state ?? null, ['active', 'inactive'], true)) {
                throw ActivationStateUnavailableException::unavailable();
            }

            $rowGeneration = $this->canonicalNonNegativeInteger($row->generation ?? null);
            if ($rowGeneration === null || $rowGeneration > $generation || isset($activations[$row->plugin_id])) {
                throw ActivationStateUnavailableException::unavailable();
            }

            $plugin = $plugins[$row->plugin_id] ?? null;
            if ($plugin === null
                || ! hash_equals($plugin->composer_package, $row->composer_package)
                || ! hash_equals((string) $plugin->package_version, $row->package_version)
                || ! hash_equals($plugin->package_content_sha256, $row->package_content_sha256)
                || ! hash_equals((string) $plugin->manifest_sha256, $row->manifest_sha256)
                || ($plugin->compatibility_status ?? null) !== 'compatible') {
                throw ActivationStateUnavailableException::unavailable();
            }

            $descriptor = $catalog[$row->plugin_id] ?? null;
            if ($descriptor === null
                || $descriptor->manifest->id !== $row->plugin_id
                || ! hash_equals($descriptor->composerPackage, $row->composer_package)
                || ! hash_equals($descriptor->composerVersion, $plugin->package_version)
                || ! hash_equals($descriptor->manifestSha256, $row->manifest_sha256)
                || ! hash_equals((string) $descriptor->packageContentSha256, $row->package_content_sha256)) {
                throw ActivationStateUnavailableException::unavailable();
            }
            $currentContentSha256 = $this->contentHasher->hash($descriptor->packageRoot);
            if (! hash_equals($currentContentSha256, $row->package_content_sha256)) {
                throw ActivationStateUnavailableException::unavailable();
            }

            $operation = $connection->table('master_core_plugin_operations')
                ->where('operation_id', $row->operation_id)
                ->first();
            if ($operation === null
                || ! hash_equals((string) $operation->plugin_id, $row->plugin_id)
                || ! hash_equals((string) $operation->composer_package, $row->composer_package)
                || ! hash_equals((string) $operation->package_version, $row->package_version)
                || ! hash_equals((string) $operation->package_content_sha256, $row->package_content_sha256)
                || ! hash_equals((string) $operation->manifest_sha256, $row->manifest_sha256)
                || ! hash_equals((string) $operation->application_release_id, $verifiedReleaseId)
                || ($operation->result ?? null) !== 'succeeded'
                || ($operation->to_state ?? null) !== $row->state
                || $this->canonicalNonNegativeInteger($operation->generation ?? null) !== $rowGeneration) {
                throw ActivationStateUnavailableException::unavailable();
            }

            $activations[$row->plugin_id] = [
                'composer_package' => $row->composer_package,
                'state' => $row->state,
                'generation' => $rowGeneration,
            ];
        }

        return new ActivationSnapshot($generation, $activations);
    }

    private function canonicalNonNegativeInteger(mixed $value): ?int
    {
        return CanonicalGeneration::parse($value);
    }
}
