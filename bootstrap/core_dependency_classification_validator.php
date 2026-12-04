<?php

/**
 * P-04 Stage 1: parses a proposed classification artifact without authenticating it.
 * Do not use a successful result as release or provider-loading evidence.
 */
final class MasterCoreDependencyClassificationResult
{
    public function __construct(
        public readonly bool $valid,
        public readonly string $code,
        public readonly ?array $classification = null,
    ) {
    }
}

final class MasterCoreDependencyClassificationValidator
{
    public const ARTIFACT_PATH = 'bootstrap/core-dependency-classification.json';

    private const MAX_BYTES = 262_144;
    private const MAX_PACKAGES = 64;

    /** Exact owner-approved provider-bearing packages; no prefix or wildcard grants. */
    private const POLICY = [
        'example/laravel-master-core-audit-logs' => ['core_dependency', 'standard', 'MasterCore\\AuditLogs\\Providers\\AuditLogsServiceProvider'],
        'example/laravel-master-core-auth' => ['core_dependency', 'standard', 'MasterCore\\Auth\\Providers\\AuthenticationServiceProvider'],
        'example/laravel-master-core-crud-engine' => ['core_dependency', 'crud_opt_in', 'MasterCore\\CrudEngine\\Providers\\CrudEngineServiceProvider'],
        'example/laravel-master-core-foundation' => ['core_dependency', 'standard', 'MasterCore\\Foundation\\Providers\\FoundationServiceProvider'],
        'example/laravel-master-core-module-manager' => ['core_dependency', 'standard', 'MasterCore\\ModuleManager\\Providers\\ModuleManagerServiceProvider'],
        'example/laravel-master-core-notifications' => ['core_dependency', 'standard', 'MasterCore\\Notifications\\Providers\\NotificationsServiceProvider'],
        'example/laravel-master-core-roles-permissions' => ['core_dependency', 'standard', 'MasterCore\\RolesPermissions\\Providers\\RolesPermissionsServiceProvider'],
        'example/laravel-master-core-settings' => ['core_dependency', 'standard', 'MasterCore\\Settings\\Providers\\SettingsServiceProvider'],
        'example/laravel-master-core-system-health' => ['core_dependency', 'standard', 'MasterCore\\SystemHealth\\Providers\\SystemHealthServiceProvider'],
        'example/laravel-master-core-user-management' => ['core_dependency', 'standard', 'MasterCore\\UserManagement\\Providers\\UserManagementServiceProvider'],
        'itassistance-bd/laravel-master-core-plugin-runtime' => ['core_dependency', 'runtime_exact_exception', 'MasterCore\\PluginRuntime\\Providers\\PluginRuntimeServiceProvider'],
        'laravel/fortify' => ['third_party_dependency', 'standard', 'Laravel\\Fortify\\FortifyServiceProvider'],
        'laravel/passkeys' => ['third_party_dependency', 'fortify_required_transitive', 'Laravel\\Passkeys\\PasskeysServiceProvider'],
        'laravel/sanctum' => ['third_party_dependency', 'standard', 'Laravel\\Sanctum\\SanctumServiceProvider'],
        'laravel/tinker' => ['third_party_dependency', 'developer_console_risk', 'Laravel\\Tinker\\TinkerServiceProvider'],
        'nesbot/carbon' => ['third_party_dependency', 'standard', 'Carbon\\Laravel\\ServiceProvider'],
        'nunomaduro/termwind' => ['third_party_dependency', 'standard', 'Termwind\\Laravel\\TermwindServiceProvider'],
    ];

    /**
     * The inventory argument is untrusted input here. Stage 2 must supply authenticated
     * bytes, and Stage 5 must establish exact graph closure and reference equality.
     *
     * @param array<string, array{version:string,reference:string,providers:list<string>}> $providerBearingInventory
     */
    public static function validateFile(string $releaseRoot, array $providerBearingInventory): MasterCoreDependencyClassificationResult
    {
        $path = rtrim($releaseRoot, '/\\').DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core-dependency-classification.json';
        if (is_link($path)) {
            return self::failure('classification_invalid');
        }
        if (! is_file($path)) {
            return self::failure('classification_missing');
        }
        $size = @filesize($path);
        if (! is_int($size) || $size < 1 || $size > self::MAX_BYTES) {
            return self::failure('classification_invalid');
        }
        $bytes = @file_get_contents($path);
        return is_string($bytes) ? self::validate($bytes, $providerBearingInventory) : self::failure('classification_invalid');
    }

    /**
     * Structural and owner-policy validation only; valid never means authenticated.
     *
     * @param array<string, array{version:string,reference:string,providers:list<string>}> $providerBearingInventory
     */
    public static function validate(string $bytes, array $providerBearingInventory): MasterCoreDependencyClassificationResult
    {
        if (! class_exists('MasterCorePackageClassification', false)) {
            return self::failure('classification_identity_unavailable');
        }
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return self::failure('classification_invalid');
        }
        try {
            self::rejectDuplicateKeys($bytes);
            $document = json_decode($bytes, false, 64, JSON_THROW_ON_ERROR);
        } catch (RuntimeException $exception) {
            return self::failure($exception->getMessage() === 'duplicate_json_key' ? 'classification_duplicate_key' : 'classification_invalid');
        } catch (Throwable) {
            return self::failure('classification_invalid');
        }
        if (! $document instanceof stdClass || ! self::exactKeys($document, [
            'build_identity', 'composer_lock_sha256', 'composer_manifest_sha256',
            'installed_inventory_sha256', 'packages', 'release_id', 'schema_version', 'scope',
        ]) || $document->schema_version !== 1 || $document->scope !== 'production' ||
            ! self::identifier($document->release_id) || ! self::identifier($document->build_identity) ||
            ! self::digest($document->composer_manifest_sha256) || ! self::digest($document->composer_lock_sha256) ||
            ! self::digest($document->installed_inventory_sha256) || ! $document->packages instanceof stdClass) {
            return self::failure('classification_invalid');
        }
        try {
            if (self::canonicalJson($document) !== $bytes) {
                return self::failure('classification_invalid');
            }
        } catch (Throwable) {
            return self::failure('classification_invalid');
        }

        $packages = get_object_vars($document->packages);
        if (count($packages) > self::MAX_PACKAGES) {
            return self::failure('classification_invalid');
        }
        foreach ($packages as $name => $entry) {
            if (! is_string($name)) {
                return self::failure('classification_invalid');
            }
            $identity = MasterCorePackageClassification::identity($name, null);
            if ($identity === MasterCorePackageClassification::IDENTITY_INVALID) {
                return self::failure('classification_invalid');
            }
            if ($identity === MasterCorePackageClassification::IDENTITY_PLUGIN) {
                return self::failure('classification_plugin_forbidden');
            }
            if (! array_key_exists($name, self::POLICY)) {
                return self::failure('classification_unauthorized_package');
            }
            if (! $entry instanceof stdClass || ! self::exactKeys($entry, ['classification', 'policy', 'providers', 'reference', 'version'])) {
                return self::failure('classification_invalid');
            }
            [$classification, $policy, $provider] = self::POLICY[$name];
            $decision = MasterCorePackageClassification::decision($name, null, $classification, $policy);
            if ($decision === MasterCorePackageClassification::DECISION_INVALID_IDENTITY) {
                return self::failure('classification_invalid');
            }
            if ($decision === MasterCorePackageClassification::DECISION_PLUGIN_FORBIDDEN) {
                return self::failure('classification_plugin_forbidden');
            }
            if ($decision === MasterCorePackageClassification::DECISION_UNAUTHORIZED) {
                return self::failure('classification_unauthorized_package');
            }
            if ($entry->classification !== $classification || $entry->policy !== $policy ||
                ! self::boundedToken($entry->version, 128) || ! self::boundedToken($entry->reference, 128) ||
                ! is_array($entry->providers) || $entry->providers !== [$provider]) {
                return self::failure('classification_conflict');
            }
            $installed = $providerBearingInventory[$name] ?? null;
            if (! is_array($installed)) {
                return self::failure('classification_stale');
            }
            if (($installed['version'] ?? null) !== $entry->version || ($installed['reference'] ?? null) !== $entry->reference ||
                ($installed['providers'] ?? null) !== $entry->providers) {
                return self::failure('classification_conflict');
            }
        }
        foreach ($providerBearingInventory as $name => $installed) {
            if (! is_string($name) || ! is_array($installed) || ! isset($installed['providers']) ||
                ! is_array($installed['providers']) || $installed['providers'] === []) {
                return self::failure('classification_invalid');
            }
            $installedIdentity = MasterCorePackageClassification::identity($name, null);
            if ($installedIdentity === MasterCorePackageClassification::IDENTITY_PLUGIN) {
                return self::failure('classification_plugin_forbidden');
            }
            if ($installedIdentity === MasterCorePackageClassification::IDENTITY_INVALID) {
                return self::failure('classification_invalid');
            }
            if (! array_key_exists($name, $packages)) {
                return self::failure('classification_missing_package');
            }
        }
        if (isset($packages['laravel/passkeys']) && ! isset($packages['laravel/fortify'])) {
            return self::failure('classification_condition_unmet');
        }
        return new MasterCoreDependencyClassificationResult(true, 'classification_schema_valid_unverified', get_object_vars($document));
    }

    private static function failure(string $code): MasterCoreDependencyClassificationResult
    {
        return new MasterCoreDependencyClassificationResult(false, $code);
    }

    private static function exactKeys(stdClass $object, array $expected): bool
    {
        $keys = array_keys(get_object_vars($object));
        sort($keys, SORT_STRING);
        sort($expected, SORT_STRING);
        return $keys === $expected;
    }

    private static function identifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]{0,127}\z/D', $value) === 1;
    }

    private static function digest(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/D', $value) === 1;
    }

    private static function boundedToken(mixed $value, int $maximum): bool
    {
        return is_string($value) && $value !== '' && strlen($value) <= $maximum &&
            preg_match('~\A[A-Za-z0-9._+/-]+\z~D', $value) === 1;
    }

    private static function canonicalJson(mixed $value): string
    {
        $normalize = static function (mixed $item) use (&$normalize): mixed {
            if ($item instanceof stdClass) {
                $properties = get_object_vars($item);
                ksort($properties, SORT_STRING);
                $result = new stdClass;
                foreach ($properties as $key => $child) {
                    $result->{$key} = $normalize($child);
                }
                return $result;
            }
            return is_array($item) ? array_map($normalize, $item) : $item;
        };
        return json_encode($normalize($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function rejectDuplicateKeys(string $json): void
    {
        $offset = 0;
        self::scanValue($json, $offset, 0);
        self::skipWhitespace($json, $offset);
        if ($offset !== strlen($json)) {
            throw new RuntimeException('invalid_json');
        }
    }

    private static function scanValue(string $json, int &$offset, int $depth): void
    {
        if ($depth > 64) { throw new RuntimeException('invalid_json'); }
        self::skipWhitespace($json, $offset);
        $char = $json[$offset] ?? '';
        if ($char === '{') {
            ++$offset;
            $keys = [];
            self::skipWhitespace($json, $offset);
            if (($json[$offset] ?? '') === '}') { ++$offset; return; }
            do {
                self::skipWhitespace($json, $offset);
                $key = self::scanString($json, $offset);
                if (isset($keys[$key])) { throw new RuntimeException('duplicate_json_key'); }
                $keys[$key] = true;
                self::skipWhitespace($json, $offset);
                if (($json[$offset++] ?? '') !== ':') { throw new RuntimeException('invalid_json'); }
                self::scanValue($json, $offset, $depth + 1);
                self::skipWhitespace($json, $offset);
                $separator = $json[$offset++] ?? '';
                if ($separator === '}') { return; }
                if ($separator !== ',') { throw new RuntimeException('invalid_json'); }
            } while (true);
        }
        if ($char === '[') {
            ++$offset;
            self::skipWhitespace($json, $offset);
            if (($json[$offset] ?? '') === ']') { ++$offset; return; }
            do {
                self::scanValue($json, $offset, $depth + 1);
                self::skipWhitespace($json, $offset);
                $separator = $json[$offset++] ?? '';
                if ($separator === ']') { return; }
                if ($separator !== ',') { throw new RuntimeException('invalid_json'); }
            } while (true);
        }
        if ($char === '"') { self::scanString($json, $offset); return; }
        if (preg_match('/\G(?:true|false|null|-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?)/A', $json, $matches, 0, $offset) === 1) {
            $offset += strlen($matches[0]);
            return;
        }
        throw new RuntimeException('invalid_json');
    }

    private static function scanString(string $json, int &$offset): string
    {
        if (($json[$offset] ?? '') !== '"') { throw new RuntimeException('invalid_json'); }
        $start = $offset++;
        $length = strlen($json);
        while ($offset < $length) {
            $char = $json[$offset++];
            if ($char === '\\') { ++$offset; continue; }
            if ($char === '"') {
                $raw = substr($json, $start, $offset - $start);
                return json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            }
        }
        throw new RuntimeException('invalid_json');
    }

    private static function skipWhitespace(string $json, int &$offset): void
    {
        while (isset($json[$offset]) && str_contains(" \t\r\n", $json[$offset])) { ++$offset; }
    }
}
