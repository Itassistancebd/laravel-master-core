<?php

namespace MasterCore\PluginRuntime\Http\Controllers;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use MasterCore\AuditLogs\Contracts\AuditLogger;
use MasterCore\PluginRuntime\Configuration\PluginConfigurationStore;
use MasterCore\PluginRuntime\Configuration\PluginConfigurationValidationException;
use MasterCore\PluginRuntime\Contracts\PluginCatalog;
use MasterCore\PluginRuntime\Contracts\InvalidPluginPackageCatalog;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Exceptions\PluginCatalogUnavailableException;
use MasterCore\PluginRuntime\Installation\DataOnlyPluginInstaller;
use MasterCore\PluginRuntime\Installation\PluginInstallationInventory;
use MasterCore\PluginRuntime\Installation\PluginInstallationState;
use MasterCore\PluginRuntime\Manifest\VersionConstraint;
use MasterCore\PluginRuntime\PluginApiVersion;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Http\RequestFieldGuard;
use Throwable;

final class PluginCatalogController
{
    public function __construct(
        private readonly PluginCatalog $catalog,
        private readonly ?PluginInstallationInventory $installations = null,
        private readonly ?DataOnlyPluginInstaller $installer = null,
        private readonly ?PluginConfigurationStore $configuration = null,
        private readonly ?AuditLogger $audit = null,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! RequestFieldGuard::containsOnly($request->query(), ['search', 'status', 'page', 'per_page'])) {
            return $this->error('plugin_query_invalid', 422);
        }

        $search = $request->query('search', '');
        $status = $request->query('status', 'all');
        $page = filter_var($request->query('page', 1), FILTER_VALIDATE_INT);
        $perPage = filter_var($request->query('per_page', 20), FILTER_VALIDATE_INT);
        $statuses = ['all', 'available', 'installed', 'eligible', 'untrusted', 'dependency_blocked', 'incompatible'];
        if (!is_string($search) || mb_strlen($search) > 100 || !is_string($status) || !in_array($status, $statuses, true) ||
            $page === false || $page < 1 || $perPage === false || $perPage < 1 || $perPage > 50) {
            return $this->error('plugin_query_invalid', 422);
        }

        try {
            $plugins = array_map($this->present(...), $this->catalog->all());
        } catch (PluginCatalogUnavailableException) {
            return $this->error('plugin_catalog_unavailable', 503);
        }
        $invalidPackages = $this->catalog instanceof InvalidPluginPackageCatalog
            ? $this->catalog->invalidPackages()
            : null;

        $query = mb_strtolower(trim($search));
        $filtered = array_values(array_filter($plugins, static function (array $plugin) use ($status, $query): bool {
            $matchesStatus = match ($status) {
                'available' => $plugin['installation_status'] === 'not_installed',
                'installed' => $plugin['installation_status'] === 'installed',
                'eligible' => $plugin['installation_eligible'],
                'untrusted' => $plugin['publisher_trust'] !== 'trusted',
                'dependency_blocked' => $plugin['dependency_status'] !== 'satisfied',
                'incompatible' => $plugin['compatibility_status'] !== 'compatible',
                default => true,
            };
            $haystack = mb_strtolower(implode(' ', [
                $plugin['id'], $plugin['name'], $plugin['description'] ?? '', $plugin['publisher_id'] ?? '',
            ]));

            return $matchesStatus && ($query === '' || str_contains($haystack, $query));
        }));
        $total = count($filtered);
        $lastPage = max(1, (int) ceil($total / $perPage));

        return $this->response([
            'plugins' => array_slice($filtered, ($page - 1) * $perPage, $perPage),
            'invalid_packages' => $invalidPackages === null
                ? null
                : array_map(static fn ($package): array => $package->toArray(), $invalidPackages),
            'summary' => $this->summary($plugins, $invalidPackages),
        ], ['current_page' => $page, 'last_page' => $lastPage, 'per_page' => $perPage, 'total' => $total]);
    }

    public function installed(Request $request): JsonResponse
    {
        if (! RequestFieldGuard::containsOnly($request->query(), [])) {
            return $this->error('plugin_query_invalid', 422);
        }

        $items = $this->installations?->all();
        if ($items === null) return $this->error('plugin_installation_inventory_unavailable', 503);

        return $this->response(['plugins' => $items, 'activation_status' => 'disabled']);
    }

    public function show(Request $request, string $pluginId): JsonResponse
    {
        if (! RequestFieldGuard::containsOnly($request->query(), [])) {
            return $this->error('plugin_query_invalid', 422);
        }

        $plugin = $this->find($pluginId);
        if ($plugin instanceof JsonResponse) return $plugin;

        return $this->response(['plugin' => $this->present($plugin, true)]);
    }

    public function configuration(Request $request, string $pluginId): JsonResponse
    {
        if (! RequestFieldGuard::containsOnly($request->query(), [])) {
            return $this->error('plugin_query_invalid', 422);
        }

        $plugin = $this->find($pluginId);
        if ($plugin instanceof JsonResponse) return $plugin;
        $schema = $plugin->manifest->configurationSchema;
        if ($schema === []) {
            return $this->response(['plugin_id' => $pluginId, 'available' => false, 'editable' => false, 'reason_code' => 'configuration_schema_unavailable', 'schema' => [], 'values' => [], 'sensitive_fields' => []]);
        }
        if ($this->configuration === null) return $this->error('plugin_configuration_unavailable', 503);

        try {
            $data = $this->configuration->read($pluginId, $schema);
        } catch (Throwable) {
            return $this->error('plugin_configuration_unavailable', 503);
        }

        return $this->response($this->configurationResponse($pluginId, $schema, $data));
    }

    public function updateConfiguration(Request $request, string $pluginId): JsonResponse
    {
        if (! RequestFieldGuard::containsOnly($request->query(), []) ||
            ! RequestFieldGuard::containsOnly($request->all(), ['data'])) {
            return $this->error('plugin_configuration_request_invalid', 422);
        }

        $plugin = $this->find($pluginId);
        if ($plugin instanceof JsonResponse) return $plugin;
        $schema = $plugin->manifest->configurationSchema;
        $body = $request->input('data');
        if ($schema === [] || !is_array($body) || ($body !== [] && array_is_list($body))) return $this->error('plugin_configuration_request_invalid', 422);
        if ($this->configuration === null || $this->audit === null) return $this->error('plugin_configuration_unavailable', 503);

        try {
            $result = $this->configuration->update($pluginId, $schema, $body, function (array $changedKeys, array $_data) use ($pluginId): void {
                if ($this->audit === null) throw new \RuntimeException('plugin_configuration_audit_unavailable');
                $this->audit->record([
                    'event_name' => 'plugin.configuration.changed',
                    'outcome' => 'succeeded',
                    'metadata' => ['plugin_id' => $pluginId, 'changed_keys' => $changedKeys],
                ]);
            });
        } catch (PluginConfigurationValidationException $exception) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'plugin_configuration_invalid', 'fields' => $exception->errors],
            ], 422)->header('Cache-Control', 'private, no-store');
        } catch (Throwable $exception) {
            $code = $exception->getMessage() === 'plugin_configuration_audit_unavailable'
                ? 'plugin_configuration_audit_unavailable'
                : 'plugin_configuration_unavailable';
            return $this->error($code, 503);
        }

        return $this->response([
            'plugin_id' => $pluginId,
            'configuration' => $this->configurationResponse($pluginId, $schema, $result['data']),
            'changed_keys' => $result['changed_keys'],
        ]);
    }

    public function contributions(Request $request, string $pluginId): JsonResponse
    {
        if (! RequestFieldGuard::containsOnly($request->query(), [])) {
            return $this->error('plugin_query_invalid', 422);
        }

        $plugin = $this->find($pluginId);
        if ($plugin instanceof JsonResponse) return $plugin;
        $items = array_map(static fn (array $item): array => [
            'id' => $item['id'],
            'type' => $item['type'],
            'owner' => $pluginId,
            'validation_status' => 'validated',
            'declaration' => $item,
        ], $plugin->manifest->contributions);
        usort($items, static fn (array $left, array $right): int => [
            $left['type'], $left['declaration']['order'] ?? 0, $left['id'],
        ] <=> [
            $right['type'], $right['declaration']['order'] ?? 0, $right['id'],
        ]);

        return $this->response(['plugin_id' => $pluginId, 'contributions' => $items, 'rejected_items_available' => false]);
    }

    public function install(Request $request, string $pluginId): JsonResponse
    {
        if (! RequestFieldGuard::containsOnly($request->query(), []) ||
            ! RequestFieldGuard::containsOnly($request->all(), ['version'])) {
            return $this->error('plugin_install_request_invalid', 422);
        }

        $version = $request->input('version');
        if (!is_string($version) || !VersionConstraint::isVersion($version)) return $this->error('plugin_install_request_invalid', 422);
        $plugin = $this->find($pluginId);
        if ($plugin instanceof JsonResponse) return $plugin;
        if ($plugin->manifest->version !== $version) return $this->error('plugin_version_not_found', 404);
        if ($this->audit === null || !$this->recordAudit('plugin.installation.requested', 'succeeded', ['plugin_id' => $pluginId, 'version' => $version])) {
            return $this->error('plugin_audit_unavailable', 503);
        }

        $details = $this->present($plugin);
        $blockers = $details['installation_blockers'];
        if ($blockers !== []) {
            $reason = $blockers[0];
            if (!$this->recordAudit('plugin.installation.validation_rejected', 'failed', ['plugin_id' => $pluginId, 'version' => $version, 'reason_code' => $reason])) {
                return $this->error('plugin_audit_unavailable', 503);
            }

            return response()->json([
                'success' => false,
                'error' => ['code' => 'plugin_installation_blocked', 'reason_codes' => $blockers],
                'data' => ['operation_status' => 'rejected', 'plugin_id' => $pluginId, 'version' => $version, 'activated' => false],
            ], 409)->header('Cache-Control', 'private, no-store');
        }
        if ($this->installer === null) return $this->error('plugin_installation_unavailable', 503);

        $result = $this->installer->install($plugin->packageRoot, $plugin->composerPackage, $plugin->composerVersion);
        $state = $result->state;
        $event = match ($state) {
            PluginInstallationState::Installed => $result->idempotent ? 'plugin.installation.duplicate' : 'plugin.installation.completed',
            PluginInstallationState::ValidationFailed, PluginInstallationState::TrustPending => 'plugin.installation.validation_rejected',
            default => 'plugin.installation.failed',
        };
        $outcome = $state === PluginInstallationState::Installed ? 'succeeded' : 'failed';
        $metadata = ['plugin_id' => $pluginId, 'version' => $version];
        if ($event === 'plugin.installation.completed') $metadata['sha256'] = hash_file('sha256', $plugin->packageRoot.DIRECTORY_SEPARATOR.'plugin.json') ?: str_repeat('0', 64);
        if (in_array($event, ['plugin.installation.failed', 'plugin.installation.validation_rejected'], true)) $metadata['reason_code'] = $this->safeCode($result->reason, 'installation_failed');
        $data = $result->toApiData($pluginId);
        if (!$this->recordAudit($event, $outcome, $metadata)) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'plugin_audit_unavailable'],
                'data' => [...$data, 'audit_status' => 'unavailable'],
            ], 503)->header('Cache-Control', 'private, no-store');
        }

        if ($state === PluginInstallationState::Installed) {
            return response()->json(['success' => true, 'data' => $data], $result->idempotent ? 200 : 201)
                ->header('Cache-Control', 'private, no-store');
        }

        [$errorCode, $httpStatus] = match ($state) {
            PluginInstallationState::RecoveryRequired => ['plugin_installation_recovery_required', 503],
            PluginInstallationState::TrustPending => ['plugin_installation_trust_pending', 409],
            PluginInstallationState::ValidationFailed => ['plugin_installation_validation_failed', 422],
            default => ['plugin_installation_failed', 503],
        };

        return response()->json([
            'success' => false,
            'error' => ['code' => $errorCode, 'reason_codes' => $data['reason_code'] === null ? [] : [$data['reason_code']]],
            'data' => $data,
        ], $httpStatus)->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed> */
    private function present(PluginDescriptor $plugin, bool $detailed = false): array
    {
        $compatibility = VersionConstraint::satisfies(PluginApiVersion::VERSION, $plugin->manifest->coreApi) ? 'compatible' : 'incompatible';
        $installationStatus = $this->installations?->status($plugin->manifest->id, $plugin->composerPackage, $plugin->composerVersion) ?? 'unavailable';
        $blockers = [];
        if ($plugin->authenticity->signature !== 'valid') $blockers[] = $this->safeCode($plugin->authenticity->reason, 'signature_invalid');
        if ($plugin->authenticity->publisherTrust !== 'trusted') $blockers[] = $plugin->authenticity->publisherTrust === 'unavailable' ? 'publisher_trust_unavailable' : 'publisher_untrusted';
        if ($plugin->dependencyStatus !== 'satisfied') $blockers[] = 'dependency_blocked';
        if ($compatibility !== 'compatible') $blockers[] = 'core_api_incompatible';
        $blockers[] = 'publication_not_approved';
        if ($installationStatus === 'installed') $blockers[] = 'already_installed';
        if ($installationStatus === 'unavailable') $blockers[] = 'installation_inventory_unavailable';
        $eligible = $blockers === [];
        $manifest = [
            'schema_version' => $plugin->manifest->schemaVersion,
            'id' => $plugin->manifest->id,
            'name' => $plugin->manifest->name,
            'description' => $plugin->manifest->description,
            'version' => $plugin->manifest->version,
            'core_api' => $plugin->manifest->coreApi,
            'dependencies' => $plugin->manifest->dependencies,
            'permissions' => $plugin->manifest->permissions,
            'configuration_schema' => $plugin->manifest->configurationSchema,
            'contributions' => $plugin->manifest->contributions,
        ];
        $value = [
            'id' => $plugin->manifest->id,
            'name' => $plugin->manifest->name,
            'description' => $plugin->manifest->description,
            'version' => $plugin->manifest->version,
            'core_api' => $plugin->manifest->coreApi,
            'dependencies' => $plugin->manifest->dependencies,
            'permissions' => $plugin->manifest->permissions,
            'contributions' => $plugin->manifest->contributions,
            'dependency_status' => $plugin->dependencyStatus,
            'dependency_issues' => $plugin->dependencyIssues,
            'compatibility_status' => $compatibility,
            'signature' => $plugin->authenticity->signature,
            'publisher_identified' => $plugin->authenticity->publisherIdentified,
            'publisher_id' => $plugin->authenticity->publisherId,
            'key_id' => $plugin->authenticity->keyId,
            'publisher_trust' => $plugin->authenticity->publisherTrust,
            'publication_status' => 'not_approved',
            'discovery_status' => 'discovered',
            'validation_status' => 'validated',
            'installation_eligible' => $eligible,
            'installation_blockers' => array_values(array_unique($blockers)),
            'installation_status' => $installationStatus,
            'diagnostics' => $this->diagnostics($plugin, $compatibility, $installationStatus),
            'configuration_available' => $plugin->manifest->configurationSchema !== [],
            'contribution_status' => $plugin->manifest->contributions === [] ? 'none' : 'validated',
            'activation_eligibility' => 'blocked_p04',
            'activation_status' => 'disabled',
            'runtime_status' => 'inactive',
        ];
        if ($detailed) $value['manifest'] = $manifest;

        return $value;
    }

    /** @return array{status:'available',items:list<array{code:string,severity:string,subsystem:string,message:string}>} */
    private function diagnostics(PluginDescriptor $plugin, string $compatibility, string $installationStatus): array
    {
        $items = [];
        $add = static function (string $code, string $severity, string $subsystem, string $message) use (&$items): void {
            if (isset($items[$code])) return;
            $items[$code] = compact('code', 'severity', 'subsystem', 'message');
        };

        if ($plugin->authenticity->signature !== 'valid') {
            $signatureCode = match ($plugin->authenticity->signature) {
                'missing' => 'signature_missing',
                'invalid' => 'signature_invalid',
                default => 'signature_unverifiable',
            };
            $add($signatureCode, 'error', 'authenticity', match ($signatureCode) {
                'signature_missing' => 'The package has no verifiable signature.',
                'signature_invalid' => 'The package signature did not validate.',
                default => 'The package signature could not be verified.',
            });
        }

        if ($plugin->authenticity->publisherTrust !== 'trusted') {
            $trustCode = match ($plugin->authenticity->publisherTrust) {
                'unavailable' => 'publisher_trust_unavailable',
                'untrusted' => 'publisher_untrusted',
                default => 'publisher_trust_unknown',
            };
            $add($trustCode, 'blocked', 'publisher', match ($trustCode) {
                'publisher_trust_unavailable' => 'The Core publisher trust source is unavailable.',
                'publisher_untrusted' => 'The publisher is not trusted by the Core.',
                default => 'The publisher trust status is unknown.',
            });
        }

        if ($plugin->dependencyStatus !== 'satisfied') {
            $dependencyDiagnostics = [
                'dependency_missing' => 'A declared dependency is not installed.',
                'dependency_incompatible' => 'A declared dependency does not satisfy its version constraint.',
                'dependency_cycle' => 'The declared plugin dependencies contain a cycle.',
                'dependency_not_eligible' => 'A declared plugin dependency is not eligible.',
            ];
            $recognized = false;
            foreach ($plugin->dependencyIssues as $issue) {
                if (!isset($dependencyDiagnostics[$issue])) continue;
                $recognized = true;
                $add($issue, 'blocked', 'dependencies', $dependencyDiagnostics[$issue]);
            }
            if (!$recognized) $add('dependency_blocked', 'blocked', 'dependencies', 'One or more declared dependencies are not satisfied.');
        }

        if ($compatibility === 'incompatible') {
            $add('core_api_incompatible', 'blocked', 'compatibility', 'The package requires an incompatible Core API version.');
        }
        if ($installationStatus === 'unavailable') {
            $add('installation_inventory_unavailable', 'warning', 'installation', 'Installed package state could not be read.');
        }

        return ['status' => 'available', 'items' => array_values($items)];
    }

    /** @return array<string, mixed> */
    private function summary(array $plugins, ?array $invalidPackages = null): array
    {
        return [
            'discovered' => count($plugins),
            'installed' => count(array_filter($plugins, static fn (array $plugin): bool => $plugin['installation_status'] === 'installed')),
            'invalid' => $invalidPackages === null ? null : count($invalidPackages),
            'untrusted' => count(array_filter($plugins, static fn (array $plugin): bool => $plugin['publisher_trust'] !== 'trusted')),
            'dependency_blocked' => count(array_filter($plugins, static fn (array $plugin): bool => $plugin['dependency_status'] !== 'satisfied')),
            'installation_failures' => null,
            'activation_status' => 'disabled',
        ];
    }

    private function find(string $pluginId): PluginDescriptor|JsonResponse
    {
        if (!preg_match('/^[a-z0-9]+(?:\.[a-z0-9-]+)*$/D', $pluginId)) return $this->error('plugin_not_found', 404);
        try {
            $plugin = $this->catalog->find($pluginId);
        } catch (PluginCatalogUnavailableException) {
            return $this->error('plugin_catalog_unavailable', 503);
        }
        return $plugin ?? $this->error('plugin_not_found', 404);
    }

    private function recordAudit(string $event, string $outcome, array $metadata): bool
    {
        try {
            $this->audit?->record(['event_name' => $event, 'outcome' => $outcome, 'metadata' => $metadata]);
            return $this->audit !== null;
        } catch (Throwable) {
            return false;
        }
    }

    private function safeCode(?string $candidate, string $fallback): string
    {
        return is_string($candidate) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $candidate) ? $candidate : $fallback;
    }

    private function configurationProjection(array $data, array $schema): array
    {
        $values = [];
        $sensitive = [];
        foreach ($schema as $key => $definition) {
            if (($definition['sensitive'] ?? false) === true) {
                $sensitive[$key] = ['redacted' => true, 'configured' => array_key_exists($key, $data)];
            } elseif (array_key_exists($key, $data)) {
                $values[$key] = $data[$key];
            }
        }
        return ['values' => $values, 'sensitive_fields' => $sensitive];
    }

    private function configurationResponse(string $pluginId, array $schema, array $data): array
    {
        return ['plugin_id' => $pluginId, 'available' => true, 'editable' => true, 'schema' => $schema]
            + $this->configurationProjection($data, $schema);
    }

    private function response(array $data, ?array $meta = null): JsonResponse
    {
        $body = ['success' => true, 'data' => $data];
        if ($meta !== null) $body['meta'] = $meta;
        return response()->json($body)->header('Cache-Control', 'private, no-store');
    }

    private function error(string $code, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'error' => ['code' => $code]], $status)->header('Cache-Control', 'private, no-store');
    }
}
