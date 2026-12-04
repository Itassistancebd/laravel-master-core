<?php

/**
 * Standalone Part 17 release-integrity gate.
 *
 * This file intentionally does not use Composer, Laravel, Dotenv, or Plugin Runtime.
 */
final class MasterCoreReleaseIntegrityResult
{
    public function __construct(
        public readonly string $status,
        public readonly string $code,
        public readonly ?string $releaseId = null,
        private readonly ?MasterCoreVerifiedReleaseEvidence $evidence = null,
    ) {
    }

    public function isFailure(): bool
    {
        return $this->status === 'failed';
    }

    public function isProductionVerified(): bool
    {
        return MasterCoreReleaseIntegrityVerifier::isIssuedProductionResult($this);
    }

    /** Returns evidence only when this exact object was issued by the verifier. */
    public function verifiedEvidence(): ?MasterCoreVerifiedReleaseEvidence
    {
        return $this->isProductionVerified() ? $this->evidence : null;
    }

    /** Attached evidence is not trusted until checked against the issuer registry. */
    public function attachedEvidenceForIssuer(): ?MasterCoreVerifiedReleaseEvidence
    {
        return $this->evidence;
    }

    public function isDevelopmentUnverified(): bool
    {
        return MasterCoreReleaseIntegrityVerifier::isIssuedDevelopmentResult($this);
    }
}

/** Non-secret evidence produced only by the successful signed-release verification path. */
final class MasterCoreVerifiedReleaseEvidence
{
    public function __construct(
        public readonly string $releaseId,
        public readonly string $buildIdentity,
        public readonly string $classificationSha256,
        public readonly string $composerManifestSha256,
        public readonly string $composerLockSha256,
        public readonly string $installedInventorySha256,
        public readonly int $version = 1,
    ) {
    }

    public function isAuthenticated(): bool
    {
        return MasterCoreReleaseIntegrityVerifier::isIssuedEvidence($this);
    }
}

/**
 * Canonical P-04 package identity and policy classification decisions.
 *
 * Defined here so it is available before Composer autoload. It is dependency-free,
 * pure and deterministic. It does not authenticate release bytes, grant provider
 * registration, or permit plugin execution. The Stage 1 validator remains the
 * sole owner-approved package trust list.
 */
final class MasterCorePackageClassification
{
    public const IDENTITY_PLUGIN = 'plugin_package';
    public const IDENTITY_CORE_RUNTIME = 'core_runtime_exact';
    public const IDENTITY_ORDINARY = 'ordinary_package';
    public const IDENTITY_INVALID = 'invalid_identity';

    public const DECISION_APPROVED_CORE = 'approved_core_dependency';
    public const DECISION_APPROVED_CORE_RUNTIME = 'approved_core_runtime_exception';
    public const DECISION_APPROVED_OPT_IN_CORE = 'approved_opt_in_core_dependency';
    public const DECISION_APPROVED_THIRD_PARTY = 'approved_third_party_dependency';
    public const DECISION_CONDITIONAL_PASSKEYS = 'conditional_fortify_transitive_dependency';
    public const DECISION_APPROVED_TINKER = 'approved_developer_console_dependency';
    public const DECISION_PLUGIN_FORBIDDEN = 'plugin_package_forbidden';
    public const DECISION_INVALID_IDENTITY = 'invalid_identity';
    public const DECISION_UNAUTHORIZED = 'unauthorized_classification';

    private const CORE_RUNTIME = 'itassistance-bd/laravel-master-core-plugin-runtime';
    private const PLUGIN_TYPE = 'master-core-plugin';

    public static function validName(string $name): bool
    {
        return preg_match('~\A[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*\z~D', $name) === 1;
    }

    /**
     * Pure case-sensitive identity decision. No prefix, substring, namespace or
     * case-insensitive shortcut may grant trust. An exact Core Runtime identity
     * with conflicting plugin metadata fails closed as invalid.
     */
    public static function identity(string $packageName, ?string $composerType): string
    {
        if (! self::validName($packageName) || $composerType === '') {
            return self::IDENTITY_INVALID;
        }

        $isPluginType = $composerType === self::PLUGIN_TYPE;
        $isPluginName = preg_match('~\A[a-z0-9][a-z0-9._-]*/master-core-plugin-~D', $packageName) === 1;

        if ($packageName === self::CORE_RUNTIME) {
            if ($isPluginType || $isPluginName || ($composerType !== null && $composerType !== 'library')) {
                return self::IDENTITY_INVALID;
            }

            return self::IDENTITY_CORE_RUNTIME;
        }

        if ($isPluginType || $isPluginName) {
            return self::IDENTITY_PLUGIN;
        }

        return self::IDENTITY_ORDINARY;
    }

    /**
     * Maps an exact owner-policy tuple to a closed decision status. This is a
     * policy-shape check, not a trust list and not release authenticity evidence.
     */
    public static function decision(string $packageName, ?string $composerType, string $classification, string $policy): string
    {
        $identity = self::identity($packageName, $composerType);
        if ($identity === self::IDENTITY_PLUGIN) {
            return self::DECISION_PLUGIN_FORBIDDEN;
        }
        if ($identity !== self::IDENTITY_CORE_RUNTIME && $identity !== self::IDENTITY_ORDINARY) {
            return self::DECISION_INVALID_IDENTITY;
        }

        if ($identity === self::IDENTITY_CORE_RUNTIME &&
            $classification === 'core_dependency' && $policy === 'runtime_exact_exception') {
            return self::DECISION_APPROVED_CORE_RUNTIME;
        }
        if ($identity === self::IDENTITY_ORDINARY &&
            $classification === 'core_dependency' && $policy === 'standard') {
            return self::DECISION_APPROVED_CORE;
        }
        if ($identity === self::IDENTITY_ORDINARY &&
            $classification === 'core_dependency' && $policy === 'crud_opt_in') {
            return self::DECISION_APPROVED_OPT_IN_CORE;
        }
        if ($identity === self::IDENTITY_ORDINARY &&
            $classification === 'third_party_dependency' && $policy === 'standard') {
            return self::DECISION_APPROVED_THIRD_PARTY;
        }
        if ($identity === self::IDENTITY_ORDINARY &&
            $classification === 'third_party_dependency' && $policy === 'fortify_required_transitive') {
            return self::DECISION_CONDITIONAL_PASSKEYS;
        }
        if ($identity === self::IDENTITY_ORDINARY &&
            $classification === 'third_party_dependency' && $policy === 'developer_console_risk') {
            return self::DECISION_APPROVED_TINKER;
        }

        return self::DECISION_UNAUTHORIZED;
    }
}

final class MasterCoreReleaseIntegrityVerifier
{
    /** Object identity is process-local provenance; no public minting API exists. */
    private static ?WeakMap $issuedResults = null;
    private static ?WeakMap $issuedEvidence = null;
    private static ?WeakMap $issuedDevelopmentResults = null;

    private const ALGORITHM = 'rsa-3072-sha256';
    private const MANIFEST_SCHEMA_VERSION = 2;
    private const MAX_MANIFEST_BYTES = 2_097_152;
    private const MAX_TRUST_SET_BYTES = 1_048_576;
    private const MAX_ACTIVE_POINTER_BYTES = 16_384;
    private const MAX_ARTIFACTS = 20_000;
    private const MAX_TRUSTED_KEYS = 128;
    private const EXCLUDED_SOURCE_ROOTS = ['.git', '.github', 'node_modules', 'storage', 'tests'];
    private const EXCLUDED_SOURCE_FILES = ['CHANGELOG.md', '.styleci.yml'];
    private const REQUIRED_ARTIFACTS = [
        'artisan',
        'bootstrap/app.php',
        'bootstrap/core-dependency-classification.json',
        'bootstrap/core_dependency_classification_validator.php',
        'bootstrap/release_integrity.php',
        'composer.json',
        'composer.lock',
        'public/index.php',
        'vendor/autoload.php',
        'vendor/composer/installed.json',
        'vendor/composer/autoload_real.php',
        'vendor/composer/autoload_static.php',
        'vendor/composer/ClassLoader.php',
        'vendor/composer/platform_check.php',
        'vendor/composer/autoload_classmap.php',
        'vendor/composer/autoload_files.php',
        'vendor/composer/autoload_psr4.php',
    ];
    private const OPTIONAL_ARTIFACTS = [
        'vendor/composer/autoload_namespaces.php',
        'bootstrap/cache/packages.php',
        'bootstrap/cache/services.php',
        'bootstrap/cache/config.php',
        'bootstrap/cache/events.php',
        'bootstrap/cache/routes-v7.php',
    ];
    private const MANIFEST_FIELDS = [
        'absent_artifacts',
        'artifacts',
        'build_identity',
        'created_at',
        'key_id',
        'release_id',
        'release_version',
        'schema_version',
        'signature_algorithm',
        'source_revision',
    ];

    /**
     * Environment may be supplied by isolated tests. Production trust settings
     * are read only from the process environment, never from a file in the release.
     *
     * @param array<string, string>|null $environment
     */
    public static function verify(string $releaseRoot, ?array $environment = null): MasterCoreReleaseIntegrityResult
    {
        try {
            $filesystemWarning = false;
            $root = self::filesystemCall(static fn () => realpath($releaseRoot), $filesystemWarning);
            if ($filesystemWarning || ! is_string($root)) {
                return self::failure('filesystem_verification_failed');
            }
            $rootIsDirectory = self::filesystemCall(static fn () => is_dir($root), $filesystemWarning);
            if ($filesystemWarning || ! $rootIsDirectory) {
                return self::failure('filesystem_verification_failed');
            }

            $environment ??= self::processEnvironment($root);
            $appEnvironment = strtolower(trim($environment['APP_ENV'] ?? ''));
            $mode = strtolower(trim($environment['MASTER_CORE_RELEASE_VERIFICATION_MODE'] ?? 'required'));
            $testAuthorization = $environment['MASTER_CORE_RELEASE_TEST_AUTHORIZATION'] ?? null;

            if (! in_array($mode, ['required', 'development'], true)) {
                return self::failure('invalid_verification_configuration');
            }

            if ($testAuthorization !== null &&
                ($testAuthorization !== 'isolated-test-only' || $mode !== 'development' || $appEnvironment !== 'testing')) {
                return self::failure('invalid_verification_configuration');
            }

            if ($mode === 'development') {
                if ($appEnvironment === 'local') {
                    return self::issueDevelopmentResult($root, $appEnvironment, $mode);
                }
                if ($appEnvironment === 'testing' && $testAuthorization === 'isolated-test-only') {
                    return new MasterCoreReleaseIntegrityResult('non_production_unverified', 'isolated_test_mode');
                }

                return self::failure('invalid_verification_configuration');
            }

            $expectedReleaseId = $environment['MASTER_CORE_RELEASE_ID'] ?? '';
            $trustSetPath = $environment['MASTER_CORE_RELEASE_TRUST_SET_PATH'] ?? '';
            $expectedTrustSetVersion = $environment['MASTER_CORE_RELEASE_TRUST_SET_VERSION'] ?? '';
            $expectedTrustSetDigest = $environment['MASTER_CORE_RELEASE_TRUST_SET_SHA256'] ?? '';
            $manifestRelativePath = $environment['MASTER_CORE_RELEASE_MANIFEST'] ?? 'bootstrap/release-manifest.json';

            if (! self::validReleaseId($expectedReleaseId)) {
                return self::failure('release_identity_mismatch');
            }
            $activePointerFailure = null;
            if (! self::validateActiveReleasePointer(
                $environment['MASTER_CORE_RELEASE_ACTIVE_POINTER_PATH'] ?? '',
                $expectedReleaseId,
                $root,
                $activePointerFailure,
            )) {
                return self::failure($activePointerFailure ?? 'active_release_unavailable');
            }
            if (! self::validIdentifier($expectedTrustSetVersion) ||
                ! is_string($expectedTrustSetDigest) || ! preg_match('/\A[a-f0-9]{64}\z/D', $expectedTrustSetDigest)) {
                return self::failure('trust_set_unavailable');
            }

            $trustSetPathFailure = null;
            $trustSetResolvedPath = self::resolveExternalFile($trustSetPath, $root, $trustSetPathFailure);
            if ($trustSetResolvedPath === null) {
                return self::failure($trustSetPathFailure ?? 'trust_set_unavailable');
            }
            $trustSetSize = self::filesystemCall(static fn () => filesize($trustSetResolvedPath), $filesystemWarning);
            if ($filesystemWarning || ! is_int($trustSetSize) || $trustSetSize < 1 || $trustSetSize > self::MAX_TRUST_SET_BYTES) {
                return self::failure('trust_set_invalid');
            }
            $trustSetBytes = self::filesystemCall(static fn () => file_get_contents($trustSetResolvedPath), $filesystemWarning);
            if ($filesystemWarning || ! is_string($trustSetBytes) || strlen($trustSetBytes) > self::MAX_TRUST_SET_BYTES) {
                return self::failure('trust_set_unavailable');
            }
            if (! hash_equals($expectedTrustSetDigest, hash('sha256', $trustSetBytes))) {
                return self::failure('trust_set_integrity_mismatch');
            }
            $trustSetFailure = null;
            $trustedKeys = self::loadTrustSet($trustSetBytes, $expectedTrustSetVersion, $trustSetFailure);
            if ($trustedKeys === null) {
                return self::failure($trustSetFailure ?? 'trust_set_invalid');
            }

            $resolutionError = null;
            $manifestPath = self::resolveReleaseFile($root, $manifestRelativePath, $resolutionError);
            if ($manifestPath === null) {
                return self::failure($resolutionError === 'protected_artifact_missing' ? 'manifest_missing' : ($resolutionError ?? 'manifest_invalid'));
            }

            $manifestSize = self::filesystemCall(static fn () => filesize($manifestPath), $filesystemWarning);
            if ($filesystemWarning || ! is_int($manifestSize)) {
                return self::failure('manifest_read_failed');
            }
            if ($manifestSize < 1 || $manifestSize > self::MAX_MANIFEST_BYTES) {
                return self::failure('manifest_invalid');
            }

            $manifestBytes = self::filesystemCall(static fn () => file_get_contents($manifestPath), $filesystemWarning);
            if ($filesystemWarning || ! is_string($manifestBytes)) {
                return self::failure('manifest_read_failed');
            }

            try {
                $envelope = json_decode($manifestBytes, false, 128, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return self::failure('manifest_invalid');
            }
            if (! $envelope instanceof stdClass || ! self::hasExactProperties($envelope, ['payload', 'signature'])) {
                return self::failure('manifest_invalid');
            }

            try {
                $canonicalEnvelope = self::canonicalJson($envelope);
            } catch (Throwable) {
                return self::failure('manifest_invalid');
            }
            if ($canonicalEnvelope !== $manifestBytes) {
                return self::failure('manifest_invalid');
            }

            if (! $envelope->payload instanceof stdClass || ! self::hasExactProperties($envelope->payload, self::MANIFEST_FIELDS)) {
                return self::failure('manifest_invalid');
            }

            $payload = $envelope->payload;
            if ($payload->schema_version !== self::MANIFEST_SCHEMA_VERSION) {
                return self::failure('unsupported_schema');
            }
            if ($payload->signature_algorithm !== self::ALGORITHM) {
                return self::failure('unsupported_algorithm');
            }
            if (! self::validReleaseId($payload->release_id) || $payload->release_id !== $expectedReleaseId) {
                return self::failure('release_identity_mismatch');
            }
            if (! self::validIdentifier($payload->key_id)) {
                return self::failure('trusted_key_unknown');
            }
            if (! self::validReleaseVersion($payload->release_version) ||
                ! self::validIdentifier($payload->build_identity) ||
                ! self::validTimestamp($payload->created_at) ||
                ! ($payload->source_revision === null || self::validSourceRevision($payload->source_revision)) ||
                ! is_array($payload->artifacts) || count($payload->artifacts) < 1 || count($payload->artifacts) > self::MAX_ARTIFACTS) {
                return self::failure('manifest_invalid');
            }

            $signature = is_string($envelope->signature) ? base64_decode($envelope->signature, true) : false;
            if (! is_string($signature) || $signature === '' || base64_encode($signature) !== $envelope->signature) {
                return self::failure('signature_invalid');
            }

            $trustedKey = $trustedKeys[$payload->key_id] ?? null;
            if (! is_array($trustedKey)) {
                return self::failure('trusted_key_unknown');
            }
            if ($trustedKey['status'] === 'revoked') {
                return self::failure('trusted_key_revoked');
            }
            $now = gmdate('Y-m-d\TH:i:s\Z');
            if ($now < $trustedKey['not_before'] || $now > $trustedKey['not_after']) {
                return self::failure('trusted_key_outside_validity');
            }
            $publicKey = $trustedKey['public_key'];

            try {
                $canonicalPayload = self::canonicalJson($payload);
            } catch (Throwable) {
                return self::failure('manifest_invalid');
            }
            $verification = @openssl_verify($canonicalPayload, $signature, $publicKey, OPENSSL_ALGO_SHA256);
            if ($verification !== 1) {
                return self::failure('signature_invalid');
            }

            if (! is_array($payload->absent_artifacts)) {
                return self::failure('manifest_invalid');
            }

            $seenPaths = [];
            $verifiedArtifacts = [];
            $previousPath = null;
            foreach ($payload->artifacts as $artifact) {
                if (! $artifact instanceof stdClass || ! self::hasExactProperties($artifact, ['path', 'sha256', 'size', 'type']) ||
                    ! is_string($artifact->path) || ! is_string($artifact->sha256) || ! preg_match('/\A[a-f0-9]{64}\z/D', $artifact->sha256) ||
                    ! is_int($artifact->size) || $artifact->size < 0 || ! is_string($artifact->type) ||
                    $artifact->type !== self::artifactType($artifact->path)) {
                    return self::failure('manifest_invalid');
                }

                $pathKey = strtolower($artifact->path);
                if (isset($seenPaths[$pathKey]) || ($previousPath !== null && strcmp($previousPath, $artifact->path) >= 0)) {
                    return self::failure('manifest_invalid');
                }
                $seenPaths[$pathKey] = true;
                $previousPath = $artifact->path;

                $resolutionError = null;
                $artifactPath = self::resolveReleaseFile($root, $artifact->path, $resolutionError);
                if ($artifactPath === null) {
                    return self::failure($resolutionError ?? 'unsafe_artifact_path');
                }

                $actualDigest = self::filesystemCall(static fn () => hash_file('sha256', $artifactPath), $filesystemWarning);
                if ($filesystemWarning || ! is_string($actualDigest)) {
                    return self::failure('artifact_read_failed');
                }
                if (! hash_equals($artifact->sha256, $actualDigest)) {
                    return self::failure('artifact_digest_mismatch');
                }

                $actualSize = self::filesystemCall(static fn () => filesize($artifactPath), $filesystemWarning);
                if ($filesystemWarning || ! is_int($actualSize)) {
                    return self::failure('artifact_read_failed');
                }
                if ($actualSize !== $artifact->size) {
                    return self::failure('artifact_size_mismatch');
                }

                $verifiedArtifacts[$artifact->path] = [
                    'path' => $artifactPath,
                    'sha256' => $actualDigest,
                    'size' => $actualSize,
                    'type' => $artifact->type,
                ];
            }

            $inventoryFailure = null;
            if (! self::validateCompleteInventory($root, $verifiedArtifacts, $payload->absent_artifacts, $manifestRelativePath, $inventoryFailure)) {
                return self::failure($inventoryFailure ?? 'inventory_policy_unavailable');
            }

            $composerFailure = null;
            if (! self::validateProductionComposerGraph($root, $verifiedArtifacts, $composerFailure)) {
                return self::failure($composerFailure ?? 'composer_graph_invalid');
            }

            $classificationFailure = null;
            $evidence = self::verifyDependencyClassification($verifiedArtifacts, $payload, $classificationFailure);
            if ($evidence === null) {
                return self::failure($classificationFailure ?? 'classification_evidence_unavailable');
            }

            return self::issueProductionResult($expectedReleaseId, $evidence);
        } catch (Throwable) {
            return self::failure('internal_verification_error');
        }
    }

    /** A caller-created, cloned or unserialized result is never in this registry. */
    public static function isIssuedProductionResult(MasterCoreReleaseIntegrityResult $result): bool
    {
        if ($result->status !== 'production_verified' || $result->code !== 'release_verified' ||
            ! is_string($result->releaseId) || self::$issuedResults === null ||
            ! isset(self::$issuedResults[$result])) {
            return false;
        }
        $issued = self::$issuedResults[$result];
        $evidence = $result->attachedEvidenceForIssuer();
        return $evidence instanceof MasterCoreVerifiedReleaseEvidence &&
            $issued['evidence'] === $evidence &&
            hash_equals($issued['release_id'], $result->releaseId) &&
            self::isIssuedEvidence($evidence) &&
            hash_equals($result->releaseId, $evidence->releaseId);
    }

    /**
     * A development result is trusted only as provenance for the local Core
     * bootstrap exception. It never contains production evidence. The issuing
     * root and explicit process configuration are rechecked when consumed.
     */
    public static function isIssuedDevelopmentResult(MasterCoreReleaseIntegrityResult $result, ?string $expectedRoot = null): bool
    {
        if ($result->status !== 'non_production_unverified' || $result->code !== 'development_mode' ||
            $result->releaseId !== null || self::$issuedDevelopmentResults === null ||
            ! isset(self::$issuedDevelopmentResults[$result])) {
            return false;
        }

        $issued = self::$issuedDevelopmentResults[$result];
        $root = realpath($issued['root']);
        $expected = $expectedRoot === null ? $root : realpath($expectedRoot);
        if ($root === false || $expected === false || self::normalizePath($root) !== $issued['root'] ||
            self::normalizePath($expected) !== $issued['root']) {
            return false;
        }

        $environment = self::processEnvironment($root);
        return ($environment['MASTER_CORE_RELEASE_VERIFICATION_MODE'] ?? null) === $issued['mode'] &&
            ($environment['APP_ENV'] ?? null) === $issued['app_env'] &&
            $issued['mode'] === 'development' && $issued['app_env'] === 'local';
    }

    private static function issueDevelopmentResult(string $root, string $appEnvironment, string $mode): MasterCoreReleaseIntegrityResult
    {
        if ($appEnvironment !== 'local' || $mode !== 'development') {
            return self::failure('invalid_verification_configuration');
        }

        $result = new MasterCoreReleaseIntegrityResult('non_production_unverified', 'development_mode');
        self::$issuedDevelopmentResults ??= new WeakMap;
        self::$issuedDevelopmentResults[$result] = [
            'root' => self::normalizePath($root),
            'app_env' => $appEnvironment,
            'mode' => $mode,
        ];

        return $result;
    }

    /** Evidence object identity and all non-secret fields must match issuance. */
    public static function isIssuedEvidence(MasterCoreVerifiedReleaseEvidence $evidence): bool
    {
        if (self::$issuedEvidence === null || ! isset(self::$issuedEvidence[$evidence])) {
            return false;
        }
        $issued = self::$issuedEvidence[$evidence];
        return $evidence->version === 1 &&
            hash_equals($issued['release_id'], $evidence->releaseId) &&
            hash_equals($issued['build_identity'], $evidence->buildIdentity) &&
            hash_equals($issued['classification_sha256'], $evidence->classificationSha256) &&
            hash_equals($issued['composer_manifest_sha256'], $evidence->composerManifestSha256) &&
            hash_equals($issued['composer_lock_sha256'], $evidence->composerLockSha256) &&
            hash_equals($issued['installed_inventory_sha256'], $evidence->installedInventorySha256);
    }

    private static function issueProductionResult(string $releaseId, MasterCoreVerifiedReleaseEvidence $evidence): MasterCoreReleaseIntegrityResult
    {
        // Called only after signature, complete inventory, Composer and
        // classification checks. The registries have no public insertion path.
        if ($evidence->version !== 1 || ! hash_equals($releaseId, $evidence->releaseId) ||
            ! self::validReleaseId($releaseId) || ! self::validIdentifier($evidence->buildIdentity)) {
            throw new RuntimeException('invalid_verified_evidence');
        }
        foreach ([
            $evidence->classificationSha256,
            $evidence->composerManifestSha256,
            $evidence->composerLockSha256,
            $evidence->installedInventorySha256,
        ] as $digest) {
            if (preg_match('/\A[a-f0-9]{64}\z/D', $digest) !== 1) {
                throw new RuntimeException('invalid_verified_evidence');
            }
        }
        $result = new MasterCoreReleaseIntegrityResult('production_verified', 'release_verified', $releaseId, $evidence);
        self::$issuedEvidence ??= new WeakMap;
        self::$issuedResults ??= new WeakMap;
        self::$issuedEvidence[$evidence] = [
            'release_id' => $evidence->releaseId,
            'build_identity' => $evidence->buildIdentity,
            'classification_sha256' => $evidence->classificationSha256,
            'composer_manifest_sha256' => $evidence->composerManifestSha256,
            'composer_lock_sha256' => $evidence->composerLockSha256,
            'installed_inventory_sha256' => $evidence->installedInventorySha256,
        ];
        self::$issuedResults[$result] = ['release_id' => $releaseId, 'evidence' => $evidence];
        return $result;
    }

    /**
     * Build-time helper for the authorized signer. The private key must be
     * supplied by the caller from an external signing boundary; this method
     * never creates, stores, or logs key material.
     *
     * @param array{release_id:string,release_version:string,build_identity:string,source_revision:?string,created_at:string,key_id:string} $metadata
     */
    public static function createSignedManifest(string $releaseRoot, array $metadata, OpenSSLAsymmetricKey $signingKey): string
    {
        $root = realpath($releaseRoot);
        if (! is_string($root) || ! is_dir($root)) {
            throw new RuntimeException('release_root_unavailable');
        }
        if (! self::validReleaseId($metadata['release_id'] ?? null) ||
            ! self::validReleaseVersion($metadata['release_version'] ?? null) ||
            ! self::validIdentifier($metadata['build_identity'] ?? null) ||
            ! self::validIdentifier($metadata['key_id'] ?? null) ||
            ! self::validTimestamp($metadata['created_at'] ?? null) ||
            !(($metadata['source_revision'] ?? null) === null || self::validSourceRevision($metadata['source_revision']))) {
            throw new RuntimeException('manifest_metadata_invalid');
        }

        $inventoryFailure = null;
        $inventory = self::scanReleaseInventory($root, 'bootstrap/release-manifest.json', $inventoryFailure);
        if ($inventory === null) {
            throw new RuntimeException($inventoryFailure ?? 'inventory_invalid');
        }
        $composerFailure = null;
        if (! self::validateProductionComposerGraph($root, $inventory['artifacts'], $composerFailure)) {
            throw new RuntimeException($composerFailure ?? 'composer_graph_invalid');
        }

        $artifacts = [];
        foreach ($inventory['artifacts'] as $path => $record) {
            $artifacts[] = (object) [
                'path' => $path,
                'type' => $record['type'],
                'size' => $record['size'],
                'sha256' => $record['sha256'],
            ];
        }
        $payload = (object) [
            'schema_version' => self::MANIFEST_SCHEMA_VERSION,
            'release_id' => $metadata['release_id'],
            'release_version' => $metadata['release_version'],
            'build_identity' => $metadata['build_identity'],
            'source_revision' => $metadata['source_revision'],
            'created_at' => $metadata['created_at'],
            'signature_algorithm' => self::ALGORITHM,
            'key_id' => $metadata['key_id'],
            'artifacts' => $artifacts,
            'absent_artifacts' => $inventory['absent_artifacts'],
        ];

        if (! openssl_sign(self::canonicalJson($payload), $signature, $signingKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('manifest_signing_failed');
        }

        return self::canonicalJson((object) ['payload' => $payload, 'signature' => base64_encode($signature)]);
    }

    /**
     * Copy an already assembled production source tree to a new external
     * candidate directory. This never transforms Composer metadata or invokes
     * Composer; noncompliant graphs fail closed before the candidate is kept.
     *
     * @return array{destination:string,artifact_count:int,absent_artifacts:list<string>}
     */
    public static function prepareProductionArtifact(string $sourceRoot, string $destinationRoot): array
    {
        $source = realpath($sourceRoot);
        if (! is_string($source) || ! is_dir($source) || is_link($sourceRoot) || self::isPathComponentRedirected($sourceRoot)) {
            throw new RuntimeException('production_source_unavailable');
        }

        $destinationName = basename(rtrim($destinationRoot, '/\\'));
        $destinationParent = realpath(dirname($destinationRoot));
        $repositoryRoot = realpath(dirname(__DIR__));
        if (! is_string($destinationParent) || ! is_string($repositoryRoot) ||
            $destinationName === '' || $destinationName === '.' || $destinationName === '..' ||
            is_link($destinationRoot) || file_exists($destinationRoot) ||
            self::isPathComponentRedirected(dirname($destinationRoot))) {
            throw new RuntimeException('production_destination_unavailable');
        }

        $destination = $destinationParent.DIRECTORY_SEPARATOR.$destinationName;
        if (self::isWithin($destination, $repositoryRoot) || self::isWithin($destinationParent, $source)) {
            throw new RuntimeException('production_destination_not_isolated');
        }

        $staging = $destinationParent.DIRECTORY_SEPARATOR.'.'.$destinationName.'.prepare-'.bin2hex(random_bytes(8));
        if (! mkdir($staging)) {
            throw new RuntimeException('production_staging_unavailable');
        }

        try {
            $copyDirectory = function (string $from, string $relativeDirectory) use (&$copyDirectory, $source, $staging): void {
                $iterator = new FilesystemIterator($from, FilesystemIterator::SKIP_DOTS);
                foreach ($iterator as $entry) {
                    if (! $entry instanceof SplFileInfo) {
                        throw new RuntimeException('production_source_invalid');
                    }
                    $relativePath = ltrim($relativeDirectory.'/'.$entry->getFilename(), '/');
                    $segments = explode('/', str_replace('\\', '/', $relativePath));
                    if (array_intersect(array_map('strtolower', $segments), self::EXCLUDED_SOURCE_ROOTS) !== [] ||
                        in_array($entry->getFilename(), self::EXCLUDED_SOURCE_FILES, true)) {
                        continue;
                    }
                    foreach ($segments as $segment) {
                        if (str_starts_with(strtolower($segment), '.env')) {
                            throw new RuntimeException('inventory_unsafe_artifact');
                        }
                    }

                    $sourcePath = $entry->getPathname();
                    if ($entry->isLink() || self::isPathComponentRedirected($sourcePath)) {
                        throw new RuntimeException('inventory_unsafe_artifact');
                    }
                    $targetPath = $staging.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
                    if ($entry->isDir()) {
                        if (! mkdir($targetPath)) {
                            throw new RuntimeException('production_staging_unavailable');
                        }
                        $copyDirectory($sourcePath, $relativePath);
                        continue;
                    }
                    if (! $entry->isFile() || $relativePath === 'bootstrap/release-manifest.json') {
                        if (! $entry->isFile()) {
                            throw new RuntimeException('inventory_unsupported_artifact');
                        }
                        continue;
                    }
                    if (self::artifactType($relativePath) === null ||
                        (str_starts_with($relativePath, 'bootstrap/cache/') && ! in_array($relativePath, self::OPTIONAL_ARTIFACTS, true))) {
                        throw new RuntimeException(str_starts_with($relativePath, 'bootstrap/cache/') ? 'unapproved_cache_artifact' : 'inventory_unsupported_artifact');
                    }
                    if (! is_dir(dirname($targetPath)) && ! mkdir(dirname($targetPath), 0777, true)) {
                        throw new RuntimeException('production_staging_unavailable');
                    }
                    if (! copy($sourcePath, $targetPath)) {
                        throw new RuntimeException('production_copy_failed');
                    }
                }
            };

            $copyDirectory($source, '');
            $inventoryFailure = null;
            $inventory = self::scanReleaseInventory($staging, 'bootstrap/release-manifest.json', $inventoryFailure);
            if ($inventory === null) {
                throw new RuntimeException($inventoryFailure ?? 'inventory_invalid');
            }
            $completeFailure = null;
            if (! self::validateCompleteInventory($staging, $inventory['artifacts'], $inventory['absent_artifacts'], 'bootstrap/release-manifest.json', $completeFailure)) {
                throw new RuntimeException($completeFailure ?? 'inventory_invalid');
            }
            $composerFailure = null;
            if (! self::validateProductionComposerGraph($staging, $inventory['artifacts'], $composerFailure)) {
                throw new RuntimeException($composerFailure ?? 'composer_graph_invalid');
            }
            if (! rename($staging, $destination)) {
                throw new RuntimeException('production_candidate_publish_failed');
            }

            return [
                'destination' => $destination,
                'artifact_count' => count($inventory['artifacts']),
                'absent_artifacts' => $inventory['absent_artifacts'],
            ];
        } catch (Throwable $exception) {
            self::removePreparedStagingDirectory($staging, $destinationParent, $destinationName);
            throw $exception;
        }
    }

    private static function removePreparedStagingDirectory(string $path, string $expectedParent, string $destinationName): void
    {
        if (dirname($path) !== $expectedParent ||
            ! str_starts_with(basename($path), '.'.$destinationName.'.prepare-') ||
            ! is_dir($path) || is_link($path)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            if (! $entry instanceof SplFileInfo) {
                continue;
            }
            if ($entry->isDir() && ! $entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($path);
    }

    /** @param array<string, array{path:string,sha256:string,size:int,type:string}> $artifacts */
    private static function validateCompleteInventory(
        string $root,
        array $artifacts,
        array $absentArtifacts,
        string $manifestRelativePath,
        ?string &$failure,
    ): bool {
        $inventoryFailure = null;
        $inventory = self::scanReleaseInventory($root, $manifestRelativePath, $inventoryFailure);
        if ($inventory === null) {
            $failure = $inventoryFailure ?? 'inventory_invalid';
            return false;
        }

        $declaredPaths = array_keys($artifacts);
        sort($declaredPaths, SORT_STRING);
        if ($declaredPaths !== array_keys($artifacts)) {
            $failure = 'manifest_invalid';
            return false;
        }
        if (array_keys($inventory['artifacts']) !== $declaredPaths) {
            $missing = array_diff(array_keys($inventory['artifacts']), $declaredPaths);
            $extra = array_diff($declaredPaths, array_keys($inventory['artifacts']));
            $failure = $missing !== [] && self::containsPhpPath($missing) ? 'inventory_unexpected_executable' :
                ($missing !== [] ? 'inventory_incomplete' : ($extra !== [] ? 'inventory_extra_artifact' : 'inventory_inconsistent'));
            return false;
        }

        foreach ($inventory['artifacts'] as $path => $record) {
            if ($artifacts[$path]['size'] !== $record['size'] || $artifacts[$path]['type'] !== $record['type'] ||
                ! hash_equals($artifacts[$path]['sha256'], $record['sha256'])) {
                $failure = 'inventory_inconsistent';
                return false;
            }
        }

        if (! is_array($absentArtifacts)) {
            $failure = 'manifest_invalid';
            return false;
        }
        $previous = null;
        $absent = [];
        foreach ($absentArtifacts as $path) {
            if (! is_string($path) || ! in_array($path, self::OPTIONAL_ARTIFACTS, true) ||
                ($previous !== null && strcmp($previous, $path) >= 0) || isset($artifacts[$path])) {
                $failure = 'manifest_invalid';
                return false;
            }
            $previous = $path;
            $absent[$path] = true;
        }

        foreach (self::REQUIRED_ARTIFACTS as $path) {
            if (! isset($artifacts[$path])) {
                $failure = 'inventory_incomplete';
                return false;
            }
        }
        foreach (self::OPTIONAL_ARTIFACTS as $path) {
            $present = isset($inventory['artifacts'][$path]);
            if ($present !== isset($artifacts[$path])) {
                $failure = 'inventory_incomplete';
                return false;
            }
            if (! $present && ! isset($absent[$path])) {
                $failure = 'inventory_absence_unrecorded';
                return false;
            }
            if ($present && isset($absent[$path])) {
                $failure = 'manifest_invalid';
                return false;
            }
        }

        $failure = null;
        return true;
    }

    /** @return array{artifacts:array<string,array{path:string,sha256:string,size:int,type:string}>,absent_artifacts:list<string>}|null */
    private static function scanReleaseInventory(string $root, string $manifestRelativePath, ?string &$failure): ?array
    {
        $files = [];
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
            );
            foreach ($iterator as $entry) {
                if (! $entry instanceof SplFileInfo) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($root) + 1));
                $segments = explode('/', $relative);
                if (array_intersect(array_map('strtolower', $segments), self::EXCLUDED_SOURCE_ROOTS) !== [] ||
                    in_array(basename($relative), self::EXCLUDED_SOURCE_FILES, true)) {
                    $failure = 'inventory_unsafe_artifact';
                    return null;
                }
                foreach ($segments as $segment) {
                    if (str_starts_with(strtolower($segment), '.env')) {
                        $failure = 'inventory_unsafe_artifact';
                        return null;
                    }
                }
                if ($entry->isLink() || self::isPathComponentRedirected($entry->getPathname())) {
                    $failure = 'inventory_unsafe_artifact';
                    return null;
                }
                if (! $entry->isFile() || $relative === $manifestRelativePath) {
                    continue;
                }
                if (str_starts_with($relative, 'bootstrap/cache/') &&
                    ! in_array($relative, self::OPTIONAL_ARTIFACTS, true)) {
                    $failure = 'unapproved_cache_artifact';
                    return null;
                }
                $type = self::artifactType($relative);
                if ($type === null) {
                    $failure = 'inventory_unsupported_artifact';
                    return null;
                }
                if (isset($files[strtolower($relative)])) {
                    $failure = 'inventory_case_collision';
                    return null;
                }
                $files[strtolower($relative)] = $relative;
            }
        } catch (Throwable) {
            $failure = 'inventory_scan_failed';
            return null;
        }

        $paths = array_values($files);
        sort($paths, SORT_STRING);
        $artifacts = [];
        foreach ($paths as $path) {
            $resolutionFailure = null;
            $resolved = self::resolveReleaseFile($root, $path, $resolutionFailure);
            if ($resolved === null) {
                $failure = $resolutionFailure ?? 'inventory_unsafe_artifact';
                return null;
            }
            $filesystemWarning = false;
            $bytes = self::filesystemCall(static fn () => file_get_contents($resolved), $filesystemWarning);
            if ($filesystemWarning || ! is_string($bytes)) {
                $failure = 'artifact_read_failed';
                return null;
            }
            $artifacts[$path] = [
                'path' => $resolved,
                'sha256' => hash('sha256', $bytes),
                'size' => strlen($bytes),
                'type' => self::artifactType($path),
            ];
        }

        $absent = [];
        foreach (self::OPTIONAL_ARTIFACTS as $path) {
            if (! isset($artifacts[$path])) {
                $absent[] = $path;
            }
        }
        sort($absent, SORT_STRING);
        $failure = null;
        return ['artifacts' => $artifacts, 'absent_artifacts' => $absent];
    }

    /**
     * Enforce the production release Composer policy. Development mode returns
     * before this method; the repository's development Composer manifest is
     * intentionally unchanged and is not a production release manifest.
     *
     * @param array<string, array{path:string,sha256:string,size:int,type:string}> $artifacts
     */
    private static function validateProductionComposerGraph(string $root, array $artifacts, ?string &$failure): bool
    {
        $required = ['composer.json', 'composer.lock', 'vendor/composer/installed.json'];
        foreach (self::REQUIRED_ARTIFACTS as $path) {
            if (! isset($artifacts[$path])) {
                $failure = 'composer_inventory_incomplete';
                return false;
            }
        }

        $read = static function (string $relative) use ($root, $artifacts): ?string {
            if (! isset($artifacts[$relative])) {
                return null;
            }
            $resolveFailure = null;
            $resolved = self::resolveReleaseFile($root, $relative, $resolveFailure);
            if (! is_string($resolved)) {
                return null;
            }
            $warning = false;
            $bytes = self::filesystemCall(static fn () => file_get_contents($resolved), $warning);
            if ($warning || ! is_string($bytes) || ! hash_equals($artifacts[$relative]['sha256'], hash('sha256', $bytes))) {
                return null;
            }
            return $bytes;
        };
        $decoded = [];
        foreach ($required as $path) {
            $bytes = $read($path);
            if (! is_string($bytes) || self::hasDuplicateJsonKeys($bytes)) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
            try {
                $decoded[$path] = json_decode($bytes, false, 128, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
            if (! $decoded[$path] instanceof stdClass) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
        }

        $rootManifest = $decoded['composer.json'];
        $lock = $decoded['composer.lock'];
        $installed = $decoded['vendor/composer/installed.json'];

        $manifestPaths = self::discoverComposerManifests($root, $artifacts, $failure);
        if ($manifestPaths === null) {
            return false;
        }
        foreach ($manifestPaths as $manifestPath) {
            $manifestBytes = $read($manifestPath);
            if (! is_string($manifestBytes) || self::hasDuplicateJsonKeys($manifestBytes)) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
            try {
                $manifest = json_decode($manifestBytes, false, 128, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
            if (! $manifest instanceof stdClass || ! self::validateComposerSecurityMetadata($manifest, $failure)) {
                if ($failure === null) {
                    $failure = 'composer_metadata_invalid';
                }
                return false;
            }
        }

        foreach (['packages', 'packages-dev'] as $field) {
            if (! isset($lock->{$field}) || ! is_array($lock->{$field})) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
        }
        if (! isset($installed->packages) || ! is_array($installed->packages) ||
            (isset($installed->dev) && ! is_bool($installed->dev))) {
            $failure = 'composer_metadata_invalid';
            return false;
        }

        if (! self::validateComposerSecurityMetadata($rootManifest, $failure)) {
            return false;
        }
        foreach (['scripts' => 'composer_script_policy_unavailable'] as $field => $policyFailure) {
            if (property_exists($lock, $field) &&
                (! $lock->{$field} instanceof stdClass || get_object_vars($lock->{$field}) !== [])) {
                $failure = $policyFailure;
                return false;
            }
        }

        $locked = [];
        foreach (['packages', 'packages-dev'] as $field) {
            foreach ($lock->{$field} as $package) {
                if (! self::validatePackageRecord($package, $failure)) {
                    return false;
                }
                $key = strtolower($package->name);
                if (isset($locked[$key])) {
                    $failure = 'composer_graph_inconsistent';
                    return false;
                }
                $locked[$key] = ['name' => $package->name, 'version' => $package->version ?? null, 'type' => $package->type ?? 'library'];
                if (! self::validateAutoloadBlock($package->autoload ?? new stdClass)) {
                    $failure = 'composer_autoload_policy_violation';
                    return false;
                }
            }
        }

        $installedPackages = [];
        foreach ($installed->packages as $package) {
            if (! self::validatePackageRecord($package, $failure)) {
                return false;
            }
            $key = strtolower($package->name);
            if (isset($installedPackages[$key])) {
                $failure = 'composer_graph_inconsistent';
                return false;
            }
            $installedPackages[$key] = ['name' => $package->name, 'version' => $package->version ?? null, 'type' => $package->type ?? 'library'];
            if (! self::validateAutoloadBlock($package->autoload ?? new stdClass)) {
                $failure = 'composer_autoload_policy_violation';
                return false;
            }
        }

        $lockNames = array_keys($locked);
        $installedNames = array_keys($installedPackages);
        sort($lockNames, SORT_STRING);
        sort($installedNames, SORT_STRING);
        $allowDev = ($installed->dev ?? false) === true;
        $expectedNames = [];
        foreach ($lock->packages as $package) {
            $expectedNames[] = strtolower($package->name);
        }
        if ($allowDev) {
            foreach ($lock->{'packages-dev'} as $package) {
                $expectedNames[] = strtolower($package->name);
            }
        }
        sort($expectedNames, SORT_STRING);
        if ($installedNames !== $expectedNames) {
            $failure = 'composer_graph_inconsistent';
            return false;
        }
        foreach ($installedPackages as $key => $record) {
            if (! isset($locked[$key]) || $locked[$key] !== $record) {
                $failure = 'composer_graph_inconsistent';
                return false;
            }
        }

        if (! self::validateProductionDependencyGraph($rootManifest, $lock, $installed, $failure)) {
            return false;
        }

        foreach (['vendor/composer/autoload_classmap.php', 'vendor/composer/autoload_files.php', 'vendor/composer/autoload_psr4.php', 'vendor/composer/autoload_namespaces.php', 'bootstrap/cache/packages.php', 'bootstrap/cache/services.php', 'bootstrap/cache/config.php', 'bootstrap/cache/events.php', 'bootstrap/cache/routes-v7.php'] as $path) {
            if (! isset($artifacts[$path])) {
                continue;
            }
            $bytes = $read($path);
            if (! is_string($bytes) || ! self::validStaticPhpArtifact($bytes) || self::containsPluginReference($bytes)) {
                $failure = 'composer_generated_artifact_policy_violation';
                return false;
            }
        }

        $failure = null;
        return true;
    }

    /** Stage 5: exact production graph, reference and conditional-edge verification. */
    private static function validateProductionDependencyGraph(
        stdClass $rootManifest,
        stdClass $lock,
        stdClass $installed,
        ?string &$failure,
    ): bool {
        if (($installed->dev ?? null) !== false) {
            $failure = 'development_package_in_production';
            return false;
        }

        $production = [];
        $aliases = [];
        foreach ($lock->packages as $package) {
            if (! $package instanceof stdClass || ! is_string($package->name ?? null) ||
                ! self::validComposerPackageName($package->name)) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
            $name = strtolower($package->name);
            if (isset($production[$name])) {
                $failure = 'composer_graph_inconsistent';
                return false;
            }
            $production[$name] = $package;
            foreach (['provide', 'replace'] as $field) {
                $values = $package->{$field} ?? null;
                if (! $values instanceof stdClass) {
                    continue;
                }
                foreach (get_object_vars($values) as $alias => $constraint) {
                    $aliases[strtolower($alias)] = true;
                }
            }
        }

        foreach ($lock->{'packages-dev'} as $package) {
            if (! $package instanceof stdClass || ! is_string($package->name ?? null)) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
            $name = strtolower($package->name);
            if (isset($production[$name])) {
                $failure = 'development_package_in_production';
                return false;
            }
        }

        $rootRequires = $rootManifest->require ?? new stdClass;
        if (! $rootRequires instanceof stdClass ||
            ! self::productionRequireEdgesResolved($rootRequires, $production, $aliases)) {
            $failure = 'composer_closure_invalid';
            return false;
        }

        foreach ($production as $package) {
            $requires = $package->require ?? new stdClass;
            if (! $requires instanceof stdClass ||
                ! self::productionRequireEdgesResolved($requires, $production, $aliases)) {
                $failure = 'composer_closure_invalid';
                return false;
            }
        }

        $installedByName = [];
        foreach ($installed->packages as $package) {
            if (! $package instanceof stdClass || ! is_string($package->name ?? null)) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
            $name = strtolower($package->name);
            if (! isset($production[$name])) {
                $failure = 'composer_graph_inconsistent';
                return false;
            }
            $installedByName[$name] = $package;

            $lockedPackage = $production[$name];
            if (self::normalizeRequires($package->require ?? new stdClass) !==
                self::normalizeRequires($lockedPackage->require ?? new stdClass)) {
                $failure = 'composer_require_edge_mismatch';
                return false;
            }
            $installedReference = self::composerReference($package);
            $lockedReference = self::composerReference($lockedPackage);
            if (! is_string($installedReference) || ! is_string($lockedReference)) {
                $failure = 'composer_reference_invalid';
                return false;
            }
            if (! hash_equals($lockedReference, $installedReference)) {
                $failure = 'composer_reference_mismatch';
                return false;
            }
        }

        if (count($installedByName) !== count($production)) {
            $failure = 'composer_graph_inconsistent';
            return false;
        }

        foreach ([
            ['itassistance-bd/laravel-master-core-plugin-runtime', 'example/laravel-master-core-audit-logs'],
            ['laravel/fortify', 'laravel/passkeys'],
        ] as [$consumer, $dependency]) {
            if (! isset($production[$consumer]) || ! isset($production[$dependency])) {
                $failure = 'composer_conditional_dependency_missing';
                return false;
            }
            $lockedRequires = self::normalizeRequires($production[$consumer]->require ?? new stdClass);
            $installedRequires = self::normalizeRequires($installedByName[$consumer]->require ?? new stdClass);
            if (! isset($lockedRequires[$dependency]) || ! isset($installedRequires[$dependency])) {
                $failure = 'composer_conditional_dependency_missing';
                return false;
            }
        }

        $failure = null;
        return true;
    }

    private static function productionRequireEdgesResolved(stdClass $requires, array $production, array $aliases): bool
    {
        foreach (get_object_vars($requires) as $name => $constraint) {
            if (! is_string($name) || (! is_string($constraint) && ! $constraint instanceof stdClass)) {
                return false;
            }
            $normalized = strtolower($name);
            if ($normalized === 'php' || str_starts_with($normalized, 'ext-') ||
                str_starts_with($normalized, 'lib-') || str_starts_with($normalized, 'composer-')) {
                continue;
            }
            if (! isset($production[$normalized]) && ! isset($aliases[$normalized])) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, string> */
    private static function normalizeRequires(mixed $requires): array
    {
        if (! $requires instanceof stdClass) {
            return [];
        }
        $normalized = [];
        foreach (get_object_vars($requires) as $name => $constraint) {
            if (is_string($name) && is_string($constraint)) {
                $normalized[strtolower($name)] = $constraint;
            }
        }
        ksort($normalized, SORT_STRING);

        return $normalized;
    }

    private static function composerReference(stdClass $package): ?string
    {
        foreach (['dist', 'source'] as $field) {
            $location = $package->{$field} ?? null;
            if ($location instanceof stdClass && is_string($location->reference ?? null) && $location->reference !== '') {
                return $location->reference;
            }
        }

        return null;
    }

    /**
     * Consume only bytes already authenticated by the signed inventory. The
     * standalone Stage 1 validator never establishes release trust by itself.
     *
     * @param array<string, array{path:string,sha256:string,size:int,type:string}> $artifacts
     */
    private static function verifyDependencyClassification(array $artifacts, stdClass $payload, ?string &$failure): ?MasterCoreVerifiedReleaseEvidence
    {
        $paths = [
            'bootstrap/core_dependency_classification_validator.php',
            'bootstrap/core-dependency-classification.json',
            'composer.json',
            'composer.lock',
            'vendor/composer/installed.json',
        ];
        $bytes = [];
        foreach ($paths as $path) {
            $artifact = $artifacts[$path] ?? null;
            if (! is_array($artifact) || ! is_string($artifact['path'] ?? null) || ! is_string($artifact['sha256'] ?? null)) {
                $failure = 'inventory_incomplete';
                return null;
            }
            $contents = @file_get_contents($artifact['path']);
            if (! is_string($contents)) {
                $failure = $path === 'bootstrap/core-dependency-classification.json'
                    ? 'classification_artifact_unreadable' : 'classification_evidence_unavailable';
                return null;
            }
            if (! hash_equals($artifact['sha256'], hash('sha256', $contents))) {
                $failure = match ($path) {
                    'composer.json' => 'classification_manifest_digest_mismatch',
                    'composer.lock' => 'classification_lock_digest_mismatch',
                    'vendor/composer/installed.json' => 'classification_inventory_digest_mismatch',
                    default => 'artifact_digest_mismatch',
                };
                return null;
            }
            $bytes[$path] = $contents;
        }

        // Never reuse a class definition loaded before this signed file check.
        if (class_exists('MasterCoreDependencyClassificationValidator', false)) {
            $failure = 'classification_evidence_unavailable';
            return null;
        }
        // The class file is itself a required, signed and rechecked artifact.
        require_once $artifacts['bootstrap/core_dependency_classification_validator.php']['path'];
        if (! class_exists(MasterCoreDependencyClassificationValidator::class, false)) {
            $failure = 'classification_evidence_unavailable';
            return null;
        }

        try {
            $installed = json_decode($bytes['vendor/composer/installed.json'], false, 128, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $failure = 'classification_inventory_invalid';
            return null;
        }
        if (! $installed instanceof stdClass || ! is_array($installed->packages ?? null) || ($installed->dev ?? null) !== false) {
            $failure = 'classification_inventory_invalid';
            return null;
        }

        $providers = [];
        foreach ($installed->packages as $package) {
            if (! $package instanceof stdClass || ! is_string($package->name ?? null) || ! is_string($package->version ?? null)) {
                $failure = 'classification_inventory_invalid';
                return null;
            }
            $extra = $package->extra ?? new stdClass;
            if (! $extra instanceof stdClass) {
                $failure = 'classification_inventory_invalid';
                return null;
            }
            $laravel = $extra->laravel ?? new stdClass;
            if (! $laravel instanceof stdClass) {
                $failure = 'classification_inventory_invalid';
                return null;
            }
            $declared = $laravel->providers ?? [];
            if (! is_array($declared)) {
                $failure = 'classification_inventory_invalid';
                return null;
            }
            if ($declared === []) {
                continue;
            }
            $source = $package->{'installation-source'} ?? null;
            if ($source !== null && ! in_array($source, ['dist', 'source'], true)) {
                $failure = 'classification_inventory_invalid';
                return null;
            }
            $reference = $source === 'source'
                ? ($package->source->reference ?? null)
                : ($package->dist->reference ?? null);
            if (! is_string($reference) || $reference === '') {
                $failure = 'classification_inventory_invalid';
                return null;
            }
            $providers[$package->name] = [
                'version' => $package->version,
                'reference' => $reference,
                'providers' => $declared,
            ];
        }

        $classification = MasterCoreDependencyClassificationValidator::validate(
            $bytes['bootstrap/core-dependency-classification.json'],
            $providers,
        );
        if (! $classification->valid || ! is_array($classification->classification)) {
            $failure = $classification->code;
            return null;
        }
        $record = $classification->classification;
        if (($record['release_id'] ?? null) !== ($payload->release_id ?? null)) {
            $failure = 'release_identity_mismatch';
            return null;
        }
        if (($record['build_identity'] ?? null) !== ($payload->build_identity ?? null)) {
            $failure = 'classification_build_identity_mismatch';
            return null;
        }
        foreach ([
            'composer_manifest_sha256' => ['composer.json', 'classification_manifest_digest_mismatch'],
            'composer_lock_sha256' => ['composer.lock', 'classification_lock_digest_mismatch'],
            'installed_inventory_sha256' => ['vendor/composer/installed.json', 'classification_inventory_digest_mismatch'],
        ] as $field => [$path, $code]) {
            if (! hash_equals($artifacts[$path]['sha256'], $record[$field])) {
                $failure = $code;
                return null;
            }
        }

        // Detect mutation after parsing before returning evidence. Bootstrap
        // consumers must still recheck their own reads in Stage 4.
        foreach ($paths as $path) {
            $current = @hash_file('sha256', $artifacts[$path]['path']);
            if (! is_string($current) || ! hash_equals($artifacts[$path]['sha256'], $current)) {
                $failure = match ($path) {
                    'composer.json' => 'classification_manifest_digest_mismatch',
                    'composer.lock' => 'classification_lock_digest_mismatch',
                    'vendor/composer/installed.json' => 'classification_inventory_digest_mismatch',
                    default => 'artifact_digest_mismatch',
                };
                return null;
            }
        }

        $failure = null;
        return new MasterCoreVerifiedReleaseEvidence(
            $payload->release_id,
            $payload->build_identity,
            $artifacts['bootstrap/core-dependency-classification.json']['sha256'],
            $artifacts['composer.json']['sha256'],
            $artifacts['composer.lock']['sha256'],
            $artifacts['vendor/composer/installed.json']['sha256'],
        );
    }

    private static function validatePackageRecord(mixed $package, ?string &$failure): bool
    {
        if (! $package instanceof stdClass || ! is_string($package->name ?? null) ||
            ! self::validComposerPackageName($package->name) ||
            (isset($package->type) && ! is_string($package->type)) ||
            (isset($package->version) && ! is_string($package->version))) {
            $failure = 'composer_metadata_invalid';
            return false;
        }
        if (self::isPluginPackage($package->name, $package->type ?? null) || ($package->type ?? null) === 'composer-plugin') {
            $failure = 'composer_plugin_package_forbidden';
            return false;
        }
        return self::validateComposerSecurityMetadata($package, $failure);
    }

    /**
     * Inspect every Composer manifest present in the already bounded candidate
     * tree. The directory iterator never follows links; each discovered file is
     * then resolved through the same root-containment check used by inventory.
     *
     * @param array<string, array{path:string,sha256:string,size:int,type:string}> $artifacts
     * @return list<string>|null
     */
    private static function discoverComposerManifests(string $root, array $artifacts, ?string &$failure): ?array
    {
        $canonicalRoot = realpath($root);
        if (! is_string($canonicalRoot) || ! is_dir($canonicalRoot)) {
            $failure = 'composer_metadata_unavailable';
            return null;
        }

        $manifests = [];
        $caseFolded = [];
        $entryCount = 0;
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($canonicalRoot, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
            );
            foreach ($iterator as $entry) {
                $entryCount++;
                if ($entryCount > self::MAX_ARTIFACTS) {
                    $failure = 'composer_metadata_unavailable';
                    return null;
                }
                if (! $entry instanceof SplFileInfo) {
                    $failure = 'composer_metadata_unavailable';
                    return null;
                }
                $entryPath = $entry->getPathname();
                if (! self::isWithin($entryPath, $canonicalRoot) || $entry->isLink() || self::isPathComponentRedirected($entryPath)) {
                    $failure = 'composer_metadata_unavailable';
                    return null;
                }

                $name = $entry->getFilename();
                if (strcasecmp($name, 'composer.json') !== 0) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($entryPath, strlen(rtrim($canonicalRoot, '/\\')) + 1));
                if ($name !== 'composer.json') {
                    $failure = 'composer_metadata_ambiguous';
                    return null;
                }
                if ($relative !== 'composer.json' && ! str_starts_with($relative, 'vendor/')) {
                    $failure = 'composer_manifest_location_invalid';
                    return null;
                }
                $folded = strtolower($relative);
                if (isset($caseFolded[$folded])) {
                    $failure = 'composer_metadata_ambiguous';
                    return null;
                }
                $caseFolded[$folded] = true;
                if (! $entry->isFile() || ! isset($artifacts[$relative])) {
                    $failure = 'composer_inventory_incomplete';
                    return null;
                }
                $manifests[] = $relative;
            }
        } catch (Throwable) {
            $failure = 'composer_metadata_unavailable';
            return null;
        }

        if (! in_array('composer.json', $manifests, true)) {
            $failure = 'composer_inventory_incomplete';
            return null;
        }
        sort($manifests, SORT_STRING);
        $failure = null;

        return $manifests;
    }

    private static function validateComposerSecurityMetadata(stdClass $manifest, ?string &$failure): bool
    {
        if (property_exists($manifest, 'name') &&
            (! is_string($manifest->name) || ! self::validComposerPackageName($manifest->name))) {
            $failure = 'composer_metadata_invalid';
            return false;
        }
        $name = is_string($manifest->name ?? null) ? $manifest->name : '';
        $type = $manifest->type ?? null;
        if (property_exists($manifest, 'type') && ! is_string($type)) {
            $failure = 'composer_metadata_invalid';
            return false;
        }
        if ($type === 'composer-plugin' || self::isPluginPackage($name, $type)) {
            $failure = 'composer_plugin_package_forbidden';
            return false;
        }

        if (property_exists($manifest, 'scripts') &&
            (! $manifest->scripts instanceof stdClass || get_object_vars($manifest->scripts) !== [])) {
            $failure = 'composer_script_policy_unavailable';
            return false;
        }

        foreach (['require', 'require-dev'] as $field) {
            if (! property_exists($manifest, $field)) {
                continue;
            }
            if (! $manifest->{$field} instanceof stdClass) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
            foreach (get_object_vars($manifest->{$field}) as $packageName => $constraint) {
                if (! self::validComposerPackageName($packageName) || self::isPluginPackage($packageName, null) ||
                    (! is_string($constraint) && ! $constraint instanceof stdClass)) {
                    $failure = 'composer_package_policy_violation';
                    return false;
                }
            }
        }

        foreach (['autoload', 'autoload-dev'] as $field) {
            if (property_exists($manifest, $field) && ! self::validateAutoloadBlock($manifest->{$field})) {
                $failure = 'composer_autoload_policy_violation';
                return false;
            }
        }

        if (property_exists($manifest, 'extra')) {
            if (! $manifest->extra instanceof stdClass) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
            if (property_exists($manifest->extra, 'class') || self::containsPluginReference($manifest->extra)) {
                $failure = 'composer_plugin_policy_violation';
                return false;
            }
        }

        if (property_exists($manifest, 'config')) {
            if (! $manifest->config instanceof stdClass) {
                $failure = 'composer_metadata_invalid';
                return false;
            }
            if (property_exists($manifest->config, 'allow-plugins')) {
                $allowPlugins = $manifest->config->{'allow-plugins'};
                if ($allowPlugins !== false && ! $allowPlugins instanceof stdClass) {
                    $failure = 'composer_plugin_policy_violation';
                    return false;
                }
                if ($allowPlugins instanceof stdClass) {
                    foreach (get_object_vars($allowPlugins) as $plugin => $allowed) {
                        if (! self::validComposerPackageName($plugin) || $allowed !== false) {
                            $failure = 'composer_plugin_policy_violation';
                            return false;
                        }
                    }
                }
            }
        }

        $failure = null;

        return true;
    }

    private static function validateAutoloadBlock(mixed $autoload): bool
    {
        if (! $autoload instanceof stdClass) {
            return false;
        }
        foreach (get_object_vars($autoload) as $section => $entries) {
            if (! in_array($section, ['psr-4', 'psr-0', 'classmap', 'files', 'exclude-from-classmap', 'classmap-authoritative', 'optimize'], true)) {
                return false;
            }
            if (in_array($section, ['psr-4', 'psr-0'], true)) {
                if (! $entries instanceof stdClass) {
                    return false;
                }
                foreach (get_object_vars($entries) as $prefix => $paths) {
                    if (! is_string($prefix) || (! is_string($paths) && ! is_array($paths))) {
                        return false;
                    }
                    foreach (is_array($paths) ? $paths : [$paths] as $path) {
                        if (! is_string($path)) {
                            return false;
                        }
                    }
                }
            } elseif (in_array($section, ['classmap', 'files', 'exclude-from-classmap'], true)) {
                if (! is_array($entries)) {
                    return false;
                }
                foreach ($entries as $path) {
                    if (! is_string($path)) {
                        return false;
                    }
                }
            } elseif (! is_bool($entries)) {
                return false;
            }
            if (self::containsPluginReference($entries)) {
                return false;
            }
        }
        return true;
    }

    private static function validStaticPhpArtifact(string $bytes): bool
    {
        try {
            $tokens = token_get_all($bytes, TOKEN_PARSE);
        } catch (ParseError) {
            return false;
        }
        foreach ($tokens as $token) {
            if (! is_array($token)) {
                if (! in_array($token, ['(', ')', '[', ']', '{', '}', ',', ';'], true)) {
                    return false;
                }
                continue;
            }
            if (in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_RETURN, T_ARRAY, T_DOUBLE_ARROW, T_CONSTANT_ENCAPSED_STRING, T_LNUMBER, T_DNUMBER, T_STRING], true)) {
                if ($token[0] === T_STRING && ! in_array(strtolower($token[1]), ['true', 'false', 'null'], true)) {
                    return false;
                }
                continue;
            }
            return false;
        }
        return true;
    }

    private static function containsPluginReference(mixed $value): bool
    {
        if (is_string($value)) {
            return preg_match('~(?:master-core-plugin-|/master-core-plugin-|\\\\master-core-plugin-|(?:^|[/\\\\])plugins?(?:[/\\\\]|$))~i', $value) === 1;
        }
        if ($value instanceof stdClass) {
            foreach (get_object_vars($value) as $key => $child) {
                if (self::containsPluginReference((string) $key) || self::containsPluginReference($child)) {
                    return true;
                }
            }
        } elseif (is_array($value)) {
            foreach ($value as $child) {
                if (self::containsPluginReference($child)) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function validComposerPackageName(string $name): bool
    {
        return MasterCorePackageClassification::validName($name);
    }

    private static function isPluginPackage(string $name, ?string $type): bool
    {
        return MasterCorePackageClassification::identity($name, $type) === MasterCorePackageClassification::IDENTITY_PLUGIN;
    }

    /** @param list<string> $paths */
    private static function containsPhpPath(array $paths): bool
    {
        foreach ($paths as $path) {
            if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'php' || basename($path) === 'artisan') {
                return true;
            }
        }
        return false;
    }

    private static function hasDuplicateJsonKeys(string $json): bool
    {
        $offset = 0;
        try {
            self::jsonSkipWhitespace($json, $offset);
            self::jsonScanValue($json, $offset);
            self::jsonSkipWhitespace($json, $offset);
            return $offset !== strlen($json);
        } catch (Throwable) {
            return true;
        }
    }

    private static function jsonScanValue(string $json, int &$offset): void
    {
        self::jsonSkipWhitespace($json, $offset);
        $char = $json[$offset] ?? '';
        if ($char === '{') {
            self::jsonScanObject($json, $offset);
            return;
        }
        if ($char === '[') {
            $offset++;
            self::jsonSkipWhitespace($json, $offset);
            if (($json[$offset] ?? '') === ']') { $offset++; return; }
            while (true) {
                self::jsonScanValue($json, $offset);
                self::jsonSkipWhitespace($json, $offset);
                if (($json[$offset] ?? '') === ']') { $offset++; return; }
                if (($json[$offset] ?? '') !== ',') { throw new RuntimeException('invalid_json'); }
                $offset++;
            }
        }
        if ($char === '"') {
            self::jsonScanString($json, $offset);
            return;
        }
        while ($offset < strlen($json) && ! str_contains(",]} \t\r\n", $json[$offset])) { $offset++; }
        if ($offset === 0) { throw new RuntimeException('invalid_json'); }
    }

    private static function jsonScanObject(string $json, int &$offset): void
    {
        $offset++;
        self::jsonSkipWhitespace($json, $offset);
        if (($json[$offset] ?? '') === '}') { $offset++; return; }
        $keys = [];
        while (true) {
            self::jsonSkipWhitespace($json, $offset);
            $raw = self::jsonScanString($json, $offset);
            $key = json_decode($raw, true, 2, JSON_THROW_ON_ERROR);
            $index = 'key:'.base64_encode((string) $key);
            if (isset($keys[$index])) { throw new RuntimeException('duplicate_json_key'); }
            $keys[$index] = true;
            self::jsonSkipWhitespace($json, $offset);
            if (($json[$offset] ?? '') !== ':') { throw new RuntimeException('invalid_json'); }
            $offset++;
            self::jsonScanValue($json, $offset);
            self::jsonSkipWhitespace($json, $offset);
            if (($json[$offset] ?? '') === '}') { $offset++; return; }
            if (($json[$offset] ?? '') !== ',') { throw new RuntimeException('invalid_json'); }
            $offset++;
        }
    }

    private static function jsonScanString(string $json, int &$offset): string
    {
        $start = $offset;
        if (($json[$offset] ?? '') !== '"') { throw new RuntimeException('invalid_json'); }
        $offset++;
        while ($offset < strlen($json)) {
            $char = $json[$offset++];
            if ($char === '\\') { $offset++; continue; }
            if ($char === '"') { return substr($json, $start, $offset - $start); }
        }
        throw new RuntimeException('invalid_json');
    }

    private static function jsonSkipWhitespace(string $json, int &$offset): void
    {
        while ($offset < strlen($json) && str_contains(" \t\r\n", $json[$offset])) { $offset++; }
    }

    public static function canonicalJson(mixed $value): string
    {
        $canonical = self::canonicalValue($value);
        $json = json_encode($canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (! is_string($json)) {
            throw new RuntimeException('Canonical JSON encoding failed.');
        }

        return $json;
    }

    private static function canonicalValue(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $properties = get_object_vars($value);
            ksort($properties, SORT_STRING);
            $canonical = new stdClass;
            foreach ($properties as $key => $property) {
                $canonical->{$key} = self::canonicalValue($property);
            }

            return $canonical;
        }

        if (is_array($value)) {
            return array_map(self::canonicalValue(...), $value);
        }

        if (is_float($value) || is_resource($value)) {
            throw new RuntimeException('Unsupported canonical JSON value.');
        }

        return $value;
    }

    /** @param list<string> $expected */
    private static function hasExactProperties(stdClass $object, array $expected): bool
    {
        $actual = array_keys(get_object_vars($object));
        sort($actual, SORT_STRING);
        sort($expected, SORT_STRING);

        return $actual === $expected;
    }

    private static function resolveReleaseFile(string $root, string $relativePath, ?string &$failure): ?string
    {
        $filesystemWarning = false;
        if ($relativePath === '' || str_contains($relativePath, "\0") || str_contains($relativePath, '\\') ||
            str_starts_with($relativePath, '/') || preg_match('/\A[A-Za-z]:/', $relativePath) ||
            ! self::supportedFileType($relativePath)) {
            $failure = 'unsafe_artifact_path';
            return null;
        }

        $segments = explode('/', $relativePath);
        if (in_array('', $segments, true) || in_array('.', $segments, true) || in_array('..', $segments, true)) {
            $failure = 'unsafe_artifact_path';
            return null;
        }

        foreach ($segments as $segment) {
            if (str_starts_with($segment, '.env') || in_array(strtolower($segment), self::EXCLUDED_SOURCE_ROOTS, true) ||
                in_array(basename($relativePath), self::EXCLUDED_SOURCE_FILES, true)) {
                $failure = 'unsafe_artifact_path';
                return null;
            }
        }

        $candidate = $root;
        foreach ($segments as $segment) {
            $candidate .= DIRECTORY_SEPARATOR.$segment;
            $isLink = self::filesystemCall(static fn () => is_link($candidate), $filesystemWarning);
            if ($filesystemWarning || $isLink || self::isPathComponentRedirected($candidate)) {
                $failure = 'filesystem_verification_failed';
                if ($isLink || ! $filesystemWarning) {
                    $failure = 'unsafe_artifact_path';
                }
                return null;
            }
        }

        $resolved = self::filesystemCall(static fn () => realpath($candidate), $filesystemWarning);
        if ($filesystemWarning) {
            $failure = 'filesystem_verification_failed';
            return null;
        }
        if (! is_string($resolved)) {
            $failure = 'protected_artifact_missing';
            return null;
        }
        $exists = self::filesystemCall(static fn () => file_exists($resolved), $filesystemWarning);
        if ($filesystemWarning) {
            $failure = 'filesystem_verification_failed';
            return null;
        }
        if (! $exists) {
            $failure = 'protected_artifact_missing';
            return null;
        }
        $isFile = self::filesystemCall(static fn () => is_file($resolved), $filesystemWarning);
        if ($filesystemWarning) {
            $failure = 'filesystem_verification_failed';
            return null;
        }
        if (! $isFile || ! self::isWithin($resolved, $root)) {
            $failure = 'unsafe_artifact_path';
            return null;
        }

        $failure = null;
        return $resolved;
    }

    private static function supportedFileType(string $path): bool
    {
        return self::artifactType($path) !== null;
    }

    private static function artifactType(string $path): ?string
    {
        if (basename($path) === '.htaccess') {
            return 'web-config';
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === '') {
            return basename($path) === 'artisan' ? 'entrypoint' : null;
        }

        if (in_array($extension, ['php', 'phtml'], true)) {
            return 'php';
        }

        if (in_array($extension, ['json', 'lock', 'xml', 'yaml', 'yml', 'ini', 'conf', 'htaccess'], true)) {
            return 'metadata';
        }

        if (in_array($extension, ['css', 'js', 'mjs', 'map', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'woff', 'woff2', 'ttf', 'eot', 'md', 'txt', 'csv', 'sql', 'blade'], true)) {
            return 'static';
        }

        return null;
    }

    private static function isAbsolutePath(string $path): bool
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $driveLetter = $path !== '' ? ord(strtoupper($path[0])) : 0;
            $drivePath = strlen($path) >= 3 && $driveLetter >= 65 && $driveLetter <= 90 && $path[1] === ':' && in_array($path[2], ['\\', '/'], true);

            return $drivePath || str_starts_with($path, '\\\\') || str_starts_with($path, '//');
        }

        return str_starts_with($path, '/');
    }

    private static function isWithin(string $path, string $root): bool
    {
        $path = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
        $root = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $root), DIRECTORY_SEPARATOR);
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }

        return $path === $root || str_starts_with($path, $root.DIRECTORY_SEPARATOR);
    }

    private static function validReleaseId(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,127}\z/D', $value) === 1;
    }

    private static function validIdentifier(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,127}\z/D', $value) === 1;
    }

    private static function validReleaseVersion(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9.+_-]{0,127}\z/D', $value) === 1;
    }

    private static function validSourceRevision(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:+-]{0,255}\z/D', $value) === 1;
    }

    private static function validTimestamp(mixed $value): bool
    {
        if (! is_string($value) || preg_match('/\A(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})Z\z/D', $value, $match) !== 1) {
            return false;
        }

        return checkdate((int) $match[2], (int) $match[3], (int) $match[1]) &&
            (int) $match[4] <= 23 && (int) $match[5] <= 59 && (int) $match[6] <= 59;
    }

    /**
     * Resolve a protected Trust Set file without accepting a release-local path
     * or a symlinked path component. Trust Set bytes are subsequently pinned by
     * the independently supplied SHA-256 digest before they are parsed.
     */
    private static function resolveExternalFile(string $path, string $releaseRoot, ?string &$failure, string $unavailableCode = 'trust_set_unavailable'): ?string
    {
        if ($path === '' || ! self::isAbsolutePath($path) || str_contains($path, "\0")) {
            $failure = $unavailableCode;
            return null;
        }

        $filesystemWarning = false;
        $candidate = $path;
        do {
            $isLink = self::filesystemCall(static fn () => is_link($candidate), $filesystemWarning);
            if ($filesystemWarning || $isLink || self::isPathComponentRedirected($candidate)) {
                $failure = $unavailableCode;
                return null;
            }
            $parent = dirname($candidate);
            if ($parent === $candidate) {
                break;
            }
            $candidate = $parent;
        } while (true);

        $resolved = self::filesystemCall(static fn () => realpath($path), $filesystemWarning);
        if ($filesystemWarning || ! is_string($resolved)) {
            $failure = $unavailableCode;
            return null;
        }
        $isFile = self::filesystemCall(static fn () => is_file($resolved), $filesystemWarning);
        if ($filesystemWarning || ! $isFile || self::isWithin($resolved, $releaseRoot)) {
            $failure = $unavailableCode;
            return null;
        }

        $failure = null;
        return $resolved;
    }

    /**
     * PHP's Windows is_link() does not identify every NTFS junction. Compare
     * each existing path component's resolved path with its resolved parent
     * plus the requested child name; divergent resolution reveals a reparse
     * redirection without changing permissions or invoking platform tools.
     */
    private static function isPathComponentRedirected(string $path): bool
    {
        $parent = dirname($path);
        if ($parent === $path) {
            return false;
        }

        $warning = false;
        $resolvedPath = self::filesystemCall(static fn () => realpath($path), $warning);
        if ($warning || ! is_string($resolvedPath)) {
            return false;
        }
        $resolvedParent = self::filesystemCall(static fn () => realpath($parent), $warning);
        if ($warning || ! is_string($resolvedParent)) {
            return false;
        }

        $expected = rtrim($resolvedParent, '/\\').DIRECTORY_SEPARATOR.basename($path);
        return self::normalizePath($resolvedPath) !== self::normalizePath($expected);
    }

    /**
     * Validate an operator-controlled active pointer independently of the
     * manifest and bind it to both the process identity and executing release.
     */
    private static function validateActiveReleasePointer(
        string $path,
        string $expectedReleaseId,
        string $releaseRoot,
        ?string &$failure,
    ): bool {
        $resolvedPath = self::resolveExternalFile($path, $releaseRoot, $failure, 'active_release_unavailable');
        if ($resolvedPath === null) {
            return false;
        }
        $filesystemWarning = false;
        $size = self::filesystemCall(static fn () => filesize($resolvedPath), $filesystemWarning);
        if ($filesystemWarning || ! is_int($size) || $size < 1 || $size > self::MAX_ACTIVE_POINTER_BYTES) {
            $failure = 'active_release_invalid';
            return false;
        }
        $bytes = self::filesystemCall(static fn () => file_get_contents($resolvedPath), $filesystemWarning);
        if ($filesystemWarning || ! is_string($bytes) || strlen($bytes) > self::MAX_ACTIVE_POINTER_BYTES) {
            $failure = 'active_release_unavailable';
            return false;
        }
        try {
            $pointer = json_decode($bytes, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $failure = 'active_release_invalid';
            return false;
        }
        if (! $pointer instanceof stdClass || ! self::hasExactProperties($pointer, ['release_id', 'release_root', 'schema_version'])) {
            $failure = 'active_release_invalid';
            return false;
        }
        try {
            if (self::canonicalJson($pointer) !== $bytes) {
                $failure = 'active_release_invalid';
                return false;
            }
        } catch (Throwable) {
            $failure = 'active_release_invalid';
            return false;
        }
        if ($pointer->schema_version !== 1 || ! self::validReleaseId($pointer->release_id) ||
            ! is_string($pointer->release_root) || ! self::isAbsolutePath($pointer->release_root)) {
            $failure = 'active_release_invalid';
            return false;
        }
        if (! hash_equals($expectedReleaseId, $pointer->release_id)) {
            $failure = 'active_release_identity_mismatch';
            return false;
        }
        $pointerRoot = self::filesystemCall(static fn () => realpath($pointer->release_root), $filesystemWarning);
        if ($filesystemWarning || ! is_string($pointerRoot) || ! hash_equals(self::normalizePath($releaseRoot), self::normalizePath($pointerRoot))) {
            $failure = 'active_release_root_mismatch';
            return false;
        }

        $failure = null;
        return true;
    }

    private static function normalizePath(string $path): string
    {
        $path = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);

        return DIRECTORY_SEPARATOR === '\\' ? strtolower($path) : $path;
    }

    /**
     * Trust Set schema v1 is canonical JSON using the existing Part 17 profile.
     * Fingerprints are lowercase SHA-256 hex over DER SubjectPublicKeyInfo bytes.
     * @return array<string, array{public_key: OpenSSLAsymmetricKey, status: string, not_before: string, not_after: string}>|null
     */
    private static function loadTrustSet(string $bytes, string $expectedVersion, ?string &$failure): ?array
    {
        try {
            $trustSet = json_decode($bytes, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $failure = 'trust_set_invalid';
            return null;
        }
        if (! $trustSet instanceof stdClass || ! self::hasExactProperties($trustSet, ['schema_version', 'trust_set_version', 'keys'])) {
            $failure = 'trust_set_invalid';
            return null;
        }
        try {
            if (self::canonicalJson($trustSet) !== $bytes) {
                $failure = 'trust_set_invalid';
                return null;
            }
        } catch (Throwable) {
            $failure = 'trust_set_invalid';
            return null;
        }
        if ($trustSet->schema_version !== 1 || ! self::validIdentifier($trustSet->trust_set_version)) {
            $failure = 'trust_set_invalid';
            return null;
        }
        if (! hash_equals($expectedVersion, $trustSet->trust_set_version)) {
            $failure = 'trust_set_version_mismatch';
            return null;
        }
        if (! is_array($trustSet->keys) || count($trustSet->keys) < 1 || count($trustSet->keys) > self::MAX_TRUSTED_KEYS) {
            $failure = 'trust_set_invalid';
            return null;
        }

        $keys = [];
        $previousKeyId = null;
        foreach ($trustSet->keys as $entry) {
            if (! $entry instanceof stdClass || ! self::hasExactProperties($entry, [
                'algorithm', 'fingerprint_sha256', 'key_id', 'not_after', 'not_before', 'public_key_pem', 'status',
            ]) || ! self::validIdentifier($entry->key_id) || isset($keys[$entry->key_id]) ||
                $entry->algorithm !== self::ALGORITHM || ! is_string($entry->fingerprint_sha256) ||
                preg_match('/\A[a-f0-9]{64}\z/D', $entry->fingerprint_sha256) !== 1 ||
                ! is_string($entry->public_key_pem) || strlen($entry->public_key_pem) > 8192 ||
                ! in_array($entry->status, ['active', 'revoked'], true) ||
                ! self::validTimestamp($entry->not_before) || ! self::validTimestamp($entry->not_after) ||
                $entry->not_before > $entry->not_after) {
                $failure = 'trust_set_invalid';
                return null;
            }
            if ($previousKeyId !== null && strcmp($previousKeyId, $entry->key_id) >= 0) {
                $failure = 'trust_set_invalid';
                return null;
            }
            $previousKeyId = $entry->key_id;

            $publicKey = @openssl_pkey_get_public($entry->public_key_pem);
            if ($publicKey === false) {
                $failure = 'trust_set_invalid';
                return null;
            }
            $details = openssl_pkey_get_details($publicKey);
            if (! is_array($details) || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || ($details['bits'] ?? 0) < 3072 ||
                ! is_string($details['key'] ?? null)) {
                $failure = 'trust_set_invalid';
                return null;
            }
            $derBody = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', $details['key']);
            $der = is_string($derBody) ? base64_decode($derBody, true) : false;
            if (! is_string($der) || $der === '' || ! hash_equals($entry->fingerprint_sha256, hash('sha256', $der))) {
                $failure = 'trust_key_fingerprint_mismatch';
                return null;
            }

            $keys[$entry->key_id] = [
                'public_key' => $publicKey,
                'status' => $entry->status,
                'not_before' => $entry->not_before,
                'not_after' => $entry->not_after,
            ];
        }

        $failure = null;
        return $keys;
    }

    private static function processEnvironment(string $root): array
    {
        $environment = [];
        foreach ([
            'APP_ENV',
            'MASTER_CORE_RELEASE_VERIFICATION_MODE',
            'MASTER_CORE_RELEASE_TEST_AUTHORIZATION',
            'MASTER_CORE_RELEASE_ID',
            'MASTER_CORE_RELEASE_ACTIVE_POINTER_PATH',
            'MASTER_CORE_RELEASE_TRUST_SET_PATH',
            'MASTER_CORE_RELEASE_TRUST_SET_VERSION',
            'MASTER_CORE_RELEASE_TRUST_SET_SHA256',
            'MASTER_CORE_RELEASE_MANIFEST',
        ] as $name) {
            $value = getenv($name);
            if (! is_string($value) && isset($_SERVER[$name]) && is_string($_SERVER[$name])) {
                $value = $_SERVER[$name];
            }
            if (is_string($value)) {
                $environment[$name] = $value;
            }
        }

        if (! isset($environment['APP_ENV'])) {
            $dotenvPath = $root.DIRECTORY_SEPARATOR.'.env';
            $filesystemWarning = false;
            $dotenvIsFile = self::filesystemCall(static fn () => is_file($dotenvPath), $filesystemWarning);
            $dotenvIsLink = self::filesystemCall(static fn () => is_link($dotenvPath), $filesystemWarning);
            if (! $filesystemWarning && $dotenvIsFile && ! $dotenvIsLink) {
                $dotenv = self::filesystemCall(static fn () => file_get_contents($dotenvPath), $filesystemWarning);
                if (! $filesystemWarning && is_string($dotenv) && preg_match_all('/^\s*APP_ENV\s*=\s*([A-Za-z0-9_-]+)\s*$/m', $dotenv, $matches) === 1) {
                    $environment['APP_ENV'] = $matches[1][0];
                }
            }
        }

        return $environment;
    }

    /**
     * Run one filesystem operation with a temporary warning handler. The handler
     * suppresses only E_WARNING for this operation and is always restored.
     */
    private static function filesystemCall(callable $operation, bool &$warning): mixed
    {
        $warning = false;
        set_error_handler(static function (int $severity) use (&$warning): bool {
            if ($severity === E_WARNING) {
                $warning = true;
                return true;
            }

            return false;
        });

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }

    private static function failure(string $code): MasterCoreReleaseIntegrityResult
    {
        return new MasterCoreReleaseIntegrityResult('failed', $code);
    }
}

