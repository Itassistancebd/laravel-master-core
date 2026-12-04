<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2).'/bootstrap/release_integrity.php';

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class ReleaseIntegrityVerifierTest extends TestCase
{
    private static ?OpenSSLAsymmetricKey $testPrivateKey = null;
    private static ?OpenSSLAsymmetricKey $secondaryPrivateKey = null;
    private static ?string $testPublicKey = null;
    private static ?string $secondaryPublicKey = null;

    private string $tempRoot;
    private string $releaseRoot;
    private string $trustSetPath;
    private string $activePointerPath;
    private array $productionEnvironment;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$testPrivateKey === null) {
            $keyOptions = [
                'private_key_bits' => 3072,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ];
            $opensslConfig = self::opensslConfigPath();
            if ($opensslConfig !== null) {
                $keyOptions['config'] = $opensslConfig;
            }
            $privateKey = openssl_pkey_new($keyOptions);
            self::assertInstanceOf(OpenSSLAsymmetricKey::class, $privateKey);
            self::$testPrivateKey = $privateKey;
            $details = openssl_pkey_get_details($privateKey);
            self::assertIsArray($details);
            self::$testPublicKey = $details['key'];

            $secondaryPrivateKey = openssl_pkey_new($keyOptions);
            self::assertInstanceOf(OpenSSLAsymmetricKey::class, $secondaryPrivateKey);
            self::$secondaryPrivateKey = $secondaryPrivateKey;
            $secondaryDetails = openssl_pkey_get_details($secondaryPrivateKey);
            self::assertIsArray($secondaryDetails);
            self::$secondaryPublicKey = $secondaryDetails['key'];
        }

        $this->tempRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'master-core-release-integrity-'.bin2hex(random_bytes(8));
        $this->releaseRoot = $this->tempRoot.DIRECTORY_SEPARATOR.'release';
        $this->trustSetPath = $this->tempRoot.DIRECTORY_SEPARATOR.'trust'.DIRECTORY_SEPARATOR.'trust-set.json';
        $this->activePointerPath = $this->tempRoot.DIRECTORY_SEPARATOR.'trust'.DIRECTORY_SEPARATOR.'active-release.json';
        mkdir($this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap', 0777, true);
        mkdir(dirname($this->trustSetPath), 0777, true);
        file_put_contents($this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'application.php', "<?php return 'fixture';\n");
        $this->writeComposerFixture();

        $this->productionEnvironment = [
            'APP_ENV' => 'production',
            'MASTER_CORE_RELEASE_ID' => 'fixture-release-2026-01',
            'MASTER_CORE_RELEASE_ACTIVE_POINTER_PATH' => $this->activePointerPath,
            'MASTER_CORE_RELEASE_TRUST_SET_PATH' => $this->trustSetPath,
            'MASTER_CORE_RELEASE_TRUST_SET_VERSION' => 'fixture-trust-v1',
        ];

        $this->writeTrustSet();
        $this->writeActivePointer();
        $this->writeSignedManifest();
    }

    protected function tearDown(): void
    {
        $tempBase = realpath(sys_get_temp_dir());
        $target = realpath($this->tempRoot);
        self::assertNotFalse($tempBase);
        self::assertNotFalse($target);
        self::assertStringStartsWith(rtrim($tempBase, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR, $target);
        self::assertStringStartsWith('master-core-release-integrity-', basename($target));

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            /** @var SplFileInfo $entry */
            $entry->isDir() && ! $entry->isLink()
                ? rmdir($entry->getPathname())
                : unlink($entry->getPathname());
        }
        rmdir($target);

        parent::tearDown();
    }

    public function test_valid_production_manifest_with_deny_all_composer_policy_is_verified(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertFalse($result->isFailure());
        self::assertTrue($result->isProductionVerified());
        self::assertSame('release_verified', $result->code);
        self::assertSame($this->productionEnvironment['MASTER_CORE_RELEASE_ID'], $result->releaseId);
    }

    public function test_manifest_preparation_excludes_forbidden_tests_tree_and_verifies_fixture_candidate(): void
    {
        $testArtifact = $this->releaseRoot.DIRECTORY_SEPARATOR.'tests'.DIRECTORY_SEPARATOR.'unapproved.php';
        mkdir(dirname($testArtifact), 0777, true);
        file_put_contents($testArtifact, "<?php return 'must not ship';\n");
        $excludedFixtures = [
            '.git/config' => "fixture\n",
            '.github/workflows/unapproved.yml' => "name: fixture\n",
            'node_modules/fixture/index.js' => "module.exports = 1;\n",
            'storage/logs/fixture.log' => "fixture\n",
            'CHANGELOG.md' => "fixture\n",
            '.styleci.yml' => "preset: laravel\n",
        ];
        foreach ($excludedFixtures as $relative => $contents) {
            $path = $this->releaseRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }
            file_put_contents($path, $contents);
        }
        $preparedRoot = $this->tempRoot.DIRECTORY_SEPARATOR.'prepared-production-candidate';
        $preparation = MasterCoreReleaseIntegrityVerifier::prepareProductionArtifact($this->releaseRoot, $preparedRoot);

        $manifestBytes = MasterCoreReleaseIntegrityVerifier::createSignedManifest($preparedRoot, [
            'release_id' => 'fixture-release-2026-01',
            'release_version' => '1.0.0',
            'build_identity' => 'phpunit-fixture',
            'source_revision' => null,
            'created_at' => '2026-11-30T00:00:00Z',
            'key_id' => 'fixture-key-1',
        ], self::$testPrivateKey);
        file_put_contents($preparedRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'release-manifest.json', $manifestBytes);
        $envelope = json_decode($manifestBytes, false, 128, JSON_THROW_ON_ERROR);
        $artifactPaths = array_map(static fn (stdClass $artifact): string => $artifact->path, $envelope->payload->artifacts);
        $preparedPointer = $this->writeFixturePointer('prepared-active-pointer.json', $preparedRoot);

        $result = MasterCoreReleaseIntegrityVerifier::verify($preparedRoot, $this->lockedTrustSetEnvironment($preparedPointer));

        self::assertSame($preparedRoot, $preparation['destination']);
        self::assertDirectoryDoesNotExist($preparedRoot.DIRECTORY_SEPARATOR.'tests');
        self::assertDirectoryDoesNotExist($preparedRoot.DIRECTORY_SEPARATOR.'.git');
        self::assertDirectoryDoesNotExist($preparedRoot.DIRECTORY_SEPARATOR.'.github');
        self::assertDirectoryDoesNotExist($preparedRoot.DIRECTORY_SEPARATOR.'node_modules');
        self::assertDirectoryDoesNotExist($preparedRoot.DIRECTORY_SEPARATOR.'storage');
        self::assertFileDoesNotExist($preparedRoot.DIRECTORY_SEPARATOR.'CHANGELOG.md');
        self::assertFileDoesNotExist($preparedRoot.DIRECTORY_SEPARATOR.'.styleci.yml');
        self::assertSame(count($artifactPaths), $preparation['artifact_count']);
        self::assertNotContains('tests/unapproved.php', $artifactPaths);
        self::assertFileExists($testArtifact);
        self::assertTrue($result->isProductionVerified());
        self::assertSame('release_verified', $result->code);
    }

    public function test_production_artifact_preparation_rejects_development_composer_without_mutating_source(): void
    {
        $composerPath = $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json';
        $composer = json_decode((string) file_get_contents($composerPath), false, 128, JSON_THROW_ON_ERROR);
        $composer->scripts = (object) ['dev' => ['php artisan serve']];
        $devManifest = json_encode($composer, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        file_put_contents($composerPath, $devManifest);
        $destination = $this->tempRoot.DIRECTORY_SEPARATOR.'must-not-be-prepared';

        try {
            MasterCoreReleaseIntegrityVerifier::prepareProductionArtifact($this->releaseRoot, $destination);
            self::fail('A development Composer manifest must not become a production candidate.');
        } catch (RuntimeException $exception) {
            self::assertSame('composer_script_policy_unavailable', $exception->getMessage());
        }

        self::assertFileDoesNotExist($destination);
        self::assertSame($devManifest, file_get_contents($composerPath));
        self::assertSame([], glob($this->tempRoot.DIRECTORY_SEPARATOR.'.must-not-be-prepared.prepare-*'));
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $this->rewriteEnvelopeSignature(base64_encode(random_bytes(384)));

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('signature_invalid', $result->code);
    }

    public function test_missing_manifest_is_rejected_in_required_mode(): void
    {
        unlink($this->manifestPath());

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('manifest_missing', $result->code);
    }

    public function test_malformed_manifest_is_rejected(): void
    {
        file_put_contents($this->manifestPath(), '{"payload":');

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('manifest_invalid', $result->code);
    }

    public function test_noncanonical_duplicate_envelope_field_is_rejected(): void
    {
        file_put_contents($this->manifestPath(), '{"payload":{},"payload":{},"signature":""}');

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('manifest_invalid', $result->code);
    }

    public function test_missing_trust_anchor_is_rejected_in_required_mode(): void
    {
        unset($this->productionEnvironment['MASTER_CORE_RELEASE_TRUST_SET_PATH']);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('trust_set_unavailable', $result->code);
    }

    public function test_relative_trust_anchor_path_is_rejected(): void
    {
        $environment = $this->productionEnvironment;
        $environment['MASTER_CORE_RELEASE_TRUST_SET_PATH'] = 'trust/trust-set.json';

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $environment);

        self::assertSame('trust_set_unavailable', $result->code);
    }

    public function test_tampered_protected_file_is_rejected(): void
    {
        file_put_contents($this->artifactPath(), "<?php return 'tampered';\n");

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('artifact_digest_mismatch', $result->code);
    }

    public function test_missing_protected_file_is_rejected(): void
    {
        unlink($this->artifactPath());

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('protected_artifact_missing', $result->code);
    }

    public function test_manifest_omitting_an_existing_required_php_artifact_fails_inventory(): void
    {
        $this->rewriteSignedManifestPayload(static function (stdClass $payload): void {
            $payload->artifacts = array_values(array_filter(
                $payload->artifacts,
                static fn (stdClass $artifact): bool => $artifact->path !== 'bootstrap/app.php',
            ));
        });

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('inventory_unexpected_executable', $result->code);
    }

    public function test_parent_directory_traversal_is_rejected(): void
    {
        $this->writeSignedManifest(['../outside.php']);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('unsafe_artifact_path', $result->code);
    }

    public function test_absolute_artifact_path_is_rejected(): void
    {
        $this->writeSignedManifest([str_replace('\\', '/', $this->artifactPath())]);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('unsafe_artifact_path', $result->code);
    }

    public function test_duplicate_manifest_paths_are_rejected(): void
    {
        $this->writeSignedManifest(['bootstrap/application.php', 'bootstrap/application.php']);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('inventory_unexpected_executable', $result->code);
    }

    public function test_unsupported_artifact_file_type_is_rejected(): void
    {
        $this->writeSignedManifest(['bootstrap/application.txt']);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('manifest_invalid', $result->code);
    }

    public function test_symlink_artifact_is_rejected_when_platform_allows_fixture_creation(): void
    {
        $link = $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'outside.php';
        if (! @symlink($this->trustSetPath, $link)) {
            self::markTestSkipped('This Windows environment does not permit creating the isolated symlink fixture.');
        }
        $this->writeSignedManifest(['bootstrap/outside.php']);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('unsafe_artifact_path', $result->code);
    }

    public function test_trust_set_symlink_is_rejected_when_platform_allows_fixture_creation(): void
    {
        $link = $this->tempRoot.DIRECTORY_SEPARATOR.'trust'.DIRECTORY_SEPARATOR.'trust-set-link.json';
        if (! @symlink($this->trustSetPath, $link)) {
            self::markTestSkipped('This Windows environment does not permit creating the isolated symlink fixture.');
        }
        $environment = $this->productionEnvironment;
        $environment['MASTER_CORE_RELEASE_TRUST_SET_PATH'] = $link;

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $environment);

        self::assertSame('trust_set_unavailable', $result->code);
    }

    public function test_windows_junction_component_is_rejected_even_when_is_link_does_not_report_it(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            self::markTestSkipped('This disposable NTFS junction fixture is Windows-specific.');
        }

        $targetDirectory = $this->tempRoot.DIRECTORY_SEPARATOR.'junction-target';
        $junctionDirectory = $this->tempRoot.DIRECTORY_SEPARATOR.'trust-junction';
        mkdir($targetDirectory);
        $targetFile = $targetDirectory.DIRECTORY_SEPARATOR.'trust-set.json';
        copy($this->trustSetPath, $targetFile);
        if (! $this->createDirectoryJunction($junctionDirectory, $targetDirectory)) {
            self::markTestSkipped('This Windows environment did not permit creating the disposable NTFS junction.');
        }

        try {
            $junctionFile = $junctionDirectory.DIRECTORY_SEPARATOR.'trust-set.json';
            self::assertFalse(is_link($junctionDirectory), 'PHP native link detection does not report this NTFS junction on the tested Windows runtime.');
            self::assertSame(realpath($targetDirectory), realpath($junctionDirectory));
            self::assertSame(realpath($targetFile), realpath($junctionFile));

            $environment = $this->productionEnvironment;
            $environment['MASTER_CORE_RELEASE_TRUST_SET_PATH'] = $junctionFile;
            $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $environment);

            self::assertSame('trust_set_unavailable', $result->code);
        } finally {
            @rmdir($junctionDirectory);
        }
    }

    public function test_trust_set_resolving_inside_release_is_rejected(): void
    {
        $path = $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'trust-set.json';
        copy($this->trustSetPath, $path);
        $environment = $this->productionEnvironment;
        $environment['MASTER_CORE_RELEASE_TRUST_SET_PATH'] = $path;

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $environment);

        self::assertSame('trust_set_unavailable', $result->code);
    }

    public function test_missing_active_release_pointer_is_rejected(): void
    {
        unlink($this->activePointerPath);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('active_release_unavailable', $result->code);
    }

    public function test_active_release_pointer_must_match_process_identity(): void
    {
        $this->writeActivePointer('another-release');

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('active_release_identity_mismatch', $result->code);
    }

    public function test_active_release_pointer_must_match_executing_release_root(): void
    {
        $this->writeActivePointer(null, $this->tempRoot);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('active_release_root_mismatch', $result->code);
    }

    public function test_malformed_active_release_pointer_is_rejected(): void
    {
        file_put_contents($this->activePointerPath, '{"release_id":');

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('active_release_invalid', $result->code);
    }

    public function test_active_release_pointer_symlink_is_rejected_when_platform_allows_fixture_creation(): void
    {
        $link = $this->tempRoot.DIRECTORY_SEPARATOR.'trust'.DIRECTORY_SEPARATOR.'active-release-link.json';
        if (! @symlink($this->activePointerPath, $link)) {
            self::markTestSkipped('This Windows environment does not permit creating the isolated symlink fixture.');
        }
        $environment = $this->productionEnvironment;
        $environment['MASTER_CORE_RELEASE_ACTIVE_POINTER_PATH'] = $link;

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $environment);

        self::assertSame('active_release_unavailable', $result->code);
    }

    public function test_unknown_key_id_is_rejected(): void
    {
        $this->writeSignedManifest(null, 'rsa-3072-sha256', 'unknown-key');

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('trusted_key_unknown', $result->code);
    }

    public function test_revoked_key_is_rejected(): void
    {
        $this->writeTrustSet([$this->trustEntry('fixture-key-1', self::$testPublicKey, 'revoked')]);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('trusted_key_revoked', $result->code);
    }

    public function test_trust_key_fingerprint_mismatch_is_rejected(): void
    {
        $entry = $this->trustEntry('fixture-key-1', self::$testPublicKey);
        $entry->fingerprint_sha256 = str_repeat('0', 64);
        $this->writeTrustSet([$entry]);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('trust_key_fingerprint_mismatch', $result->code);
    }

    public function test_trust_set_modification_is_detected(): void
    {
        file_put_contents($this->trustSetPath, file_get_contents($this->trustSetPath).' ');

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('trust_set_integrity_mismatch', $result->code);
    }

    public function test_trust_set_with_unknown_schema_version_is_rejected(): void
    {
        $trustSet = json_decode((string) file_get_contents($this->trustSetPath), false, 64, JSON_THROW_ON_ERROR);
        $trustSet->schema_version = 2;
        $bytes = MasterCoreReleaseIntegrityVerifier::canonicalJson($trustSet);
        file_put_contents($this->trustSetPath, $bytes);
        $this->productionEnvironment['MASTER_CORE_RELEASE_TRUST_SET_SHA256'] = hash('sha256', $bytes);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('trust_set_invalid', $result->code);
    }

    public function test_missing_key_id_in_trust_set_is_rejected(): void
    {
        $this->writeTrustSet([$this->trustEntry('another-key', self::$testPublicKey)]);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('trusted_key_unknown', $result->code);
    }

    public function test_trust_set_duplicate_key_ids_are_rejected(): void
    {
        $first = $this->trustEntry('fixture-key-1', self::$testPublicKey);
        $this->writeTrustSet([$first, clone $first]);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('trust_set_invalid', $result->code);
    }

    public function test_trust_set_version_mismatch_is_rejected(): void
    {
        $environment = $this->productionEnvironment;
        $environment['MASTER_CORE_RELEASE_TRUST_SET_VERSION'] = 'unexpected-version';

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $environment);

        self::assertSame('trust_set_version_mismatch', $result->code);
    }

    public function test_rotation_with_bounded_validity_overlap_accepts_new_key(): void
    {
        $old = $this->trustEntry('fixture-key-1', self::$testPublicKey);
        $new = $this->trustEntry('fixture-key-2', self::$secondaryPublicKey);
        $this->writeTrustSet([$old, $new]);
        $this->writeSignedManifest(null, 'rsa-3072-sha256', 'fixture-key-2', self::$secondaryPrivateKey);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('release_verified', $result->code);
    }

    public function test_rotation_overlap_accepts_old_key_after_new_key_signing(): void
    {
        $old = $this->trustEntry('fixture-key-1', self::$testPublicKey);
        $new = $this->trustEntry('fixture-key-2', self::$secondaryPublicKey);
        $this->writeTrustSet([$old, $new]);
        $this->writeSignedManifest(null, 'rsa-3072-sha256', 'fixture-key-1', self::$testPrivateKey);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('release_verified', $result->code);
    }

    public function test_expired_key_is_rejected_after_rotation_overlap(): void
    {
        $entry = $this->trustEntry('fixture-key-1', self::$testPublicKey);
        $entry->not_after = gmdate('Y-m-d\TH:i:s\Z', time() - 60);
        $this->writeTrustSet([$entry]);

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('trusted_key_outside_validity', $result->code);
    }

    public function test_unsupported_algorithm_is_rejected(): void
    {
        $this->writeSignedManifest(null, 'ed25519');

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('unsupported_algorithm', $result->code);
    }

    public function test_tampered_composer_loader_is_rejected_before_autoload(): void
    {
        file_put_contents($this->releaseRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'autoload_real.php', "<?php file_put_contents(__DIR__.'/../../../../loader-marker', 'ran');\n");

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('artifact_digest_mismatch', $result->code);
        self::assertFileDoesNotExist($this->releaseRoot.DIRECTORY_SEPARATOR.'loader-marker');
    }

    public function test_tampered_laravel_provider_manifest_is_rejected_before_laravel(): void
    {
        $cachePath = $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'packages.php';
        mkdir(dirname($cachePath), 0777, true);
        file_put_contents($cachePath, "<?php return [];\n");
        $this->writeSignedManifest();
        file_put_contents($cachePath, "<?php file_put_contents(__DIR__.'/../../provider-marker', 'ran');\n");

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('artifact_digest_mismatch', $result->code);
        self::assertFileDoesNotExist($this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'provider-marker');
    }

    public function test_tampered_laravel_services_manifest_is_rejected_before_laravel(): void
    {
        $cachePath = $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'services.php';
        mkdir(dirname($cachePath), 0777, true);
        file_put_contents($cachePath, "<?php return [];\n");
        $this->writeSignedManifest();
        file_put_contents($cachePath, "<?php file_put_contents(__DIR__.'/../../services-marker', 'ran');\n");

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('artifact_digest_mismatch', $result->code);
        self::assertFileDoesNotExist($this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'services-marker');
    }

    public function test_tampered_bootstrap_config_cache_is_rejected_before_cache_consumption(): void
    {
        $cachePath = $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'config.php';
        mkdir(dirname($cachePath), 0777, true);
        file_put_contents($cachePath, "<?php return [];\n");
        $this->writeSignedManifest();
        file_put_contents($cachePath, "<?php file_put_contents(__DIR__.'/../../cache-marker', 'ran');\n");

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('artifact_digest_mismatch', $result->code);
        self::assertFileDoesNotExist($this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache-marker');
    }

    public function test_tampered_bootstrap_route_cache_is_rejected_before_cache_consumption(): void
    {
        $cachePath = $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR.'routes-v7.php';
        mkdir(dirname($cachePath), 0777, true);
        file_put_contents($cachePath, "<?php return [];\n");
        $this->writeSignedManifest();
        file_put_contents($cachePath, "<?php file_put_contents(__DIR__.'/../../routes-marker', 'ran');\n");

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('artifact_digest_mismatch', $result->code);
        self::assertFileDoesNotExist($this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'routes-marker');
    }

    public function test_canonical_json_matches_fixed_unicode_integer_and_array_order_vector(): void
    {
        $value = (object) [
            'z' => 'café/東京/😀',
            'a' => (object) ['n' => 17, 'items' => [2, 1]],
        ];

        self::assertSame('{"a":{"items":[2,1],"n":17},"z":"café/東京/😀"}', MasterCoreReleaseIntegrityVerifier::canonicalJson($value));

        self::assertSame('{"max":9223372036854775807,"min":-9223372036854775808}', MasterCoreReleaseIntegrityVerifier::canonicalJson((object) ['max' => PHP_INT_MAX, 'min' => PHP_INT_MIN]));
        self::assertNotSame(
            MasterCoreReleaseIntegrityVerifier::canonicalJson((object) ['value' => "é"]),
            MasterCoreReleaseIntegrityVerifier::canonicalJson((object) ['value' => "e\u{0301}"]),
            'The profile preserves Unicode code points and does not normalize strings.',
        );
    }

    public function test_canonical_json_rejects_float_resource_and_invalid_utf8_values(): void
    {
        try {
            MasterCoreReleaseIntegrityVerifier::canonicalJson((object) ['value' => 1.0]);
            self::fail('Floating-point values must not be canonicalized.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }

        $resource = fopen('php://memory', 'r');
        self::assertIsResource($resource);
        try {
            MasterCoreReleaseIntegrityVerifier::canonicalJson((object) ['value' => $resource]);
            self::fail('Resources must not be canonicalized.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        } finally {
            fclose($resource);
        }

        try {
            MasterCoreReleaseIntegrityVerifier::canonicalJson((object) ['value' => "invalid-\xFF-utf8"]);
            self::fail('Invalid UTF-8 must not be silently substituted.');
        } catch (JsonException) {
            self::assertTrue(true);
        }

        $overflow = json_decode('{"value":9223372036854775808}', false, 16, JSON_THROW_ON_ERROR);
        self::assertIsFloat($overflow->value);
        try {
            MasterCoreReleaseIntegrityVerifier::canonicalJson($overflow);
            self::fail('An integer outside the supported PHP integer range must not be rounded.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        }
    }

    public function test_php_and_openssl_cli_signers_and_verifiers_interoperate(): void
    {
        $openssl = $this->findOpenSslExecutable();
        if ($openssl === null) {
            self::markTestSkipped('OpenSSL CLI is unavailable for cross-runtime signature verification.');
        }

        $message = '{"a":1,"z":"é/東京"}';
        self::assertSame($message, MasterCoreReleaseIntegrityVerifier::canonicalJson((object) ['z' => 'é/東京', 'a' => 1]));
        $messagePath = $this->tempRoot.DIRECTORY_SEPARATOR.'canonical-vector.json';
        $privatePath = $this->tempRoot.DIRECTORY_SEPARATOR.'ephemeral-test-private.pem';
        $publicPath = $this->tempRoot.DIRECTORY_SEPARATOR.'ephemeral-test-public.pem';
        $phpSignaturePath = $this->tempRoot.DIRECTORY_SEPARATOR.'php-signature.bin';
        $cliSignaturePath = $this->tempRoot.DIRECTORY_SEPARATOR.'openssl-signature.bin';
        $generate = $this->runCommand([$openssl, 'genpkey', '-algorithm', 'RSA', '-pkeyopt', 'rsa_keygen_bits:3072', '-out', $privatePath]);
        self::assertSame(0, $generate['exit']);
        $privatePem = file_get_contents($privatePath);
        self::assertIsString($privatePem);
        $privateKey = openssl_pkey_get_private($privatePem);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $privateKey);
        $keyDetails = openssl_pkey_get_details($privateKey);
        self::assertIsArray($keyDetails);
        file_put_contents($messagePath, $message);
        file_put_contents($publicPath, $keyDetails['key']);
        self::assertTrue(openssl_sign($message, $phpSignature, $privateKey, OPENSSL_ALGO_SHA256));
        file_put_contents($phpSignaturePath, $phpSignature);

        $verify = $this->runCommand([$openssl, 'dgst', '-sha256', '-verify', $publicPath, '-signature', $phpSignaturePath, $messagePath]);
        self::assertSame(0, $verify['exit']);
        self::assertStringContainsString('Verified OK', $verify['stdout']);
        self::assertSame('', $verify['stderr']);

        $sign = $this->runCommand([$openssl, 'dgst', '-sha256', '-sign', $privatePath, '-out', $cliSignaturePath, $messagePath]);
        self::assertSame(0, $sign['exit']);
        self::assertSame('', $sign['stderr']);
        $cliSignature = file_get_contents($cliSignaturePath);
        self::assertIsString($cliSignature);
        self::assertSame(1, openssl_verify($message, $cliSignature, $keyDetails['key'], OPENSSL_ALGO_SHA256));
    }

    public function test_manifest_release_identity_mismatch_is_rejected(): void
    {
        $environment = $this->productionEnvironment;
        $environment['MASTER_CORE_RELEASE_ID'] = 'another-release';
        $this->writeActivePointer('another-release');

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $environment);

        self::assertSame('release_identity_mismatch', $result->code);
    }

    public function test_failed_verification_does_not_change_active_pointer(): void
    {
        $pointerBefore = file_get_contents($this->activePointerPath);
        file_put_contents($this->artifactPath(), "<?php return 'tampered';\n");

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('artifact_digest_mismatch', $result->code);
        self::assertSame($pointerBefore, file_get_contents($this->activePointerPath));
    }

    public function test_http_entrypoint_checks_before_maintenance_and_autoload_in_isolated_fixture(): void
    {
        $fixture = $this->createEntrypointFixture();
        copy(dirname(__DIR__, 2).'/public/index.php', $fixture.'/public/index.php');
        $result = $this->runPhp($fixture.'/public/index.php', ['MASTER_CORE_RELEASE_ID' => 'fixture-release-2026-01']);

        self::assertSame(1, $result['exit']);
        self::assertSame("Service Unavailable\n", $result['stdout']);
        self::assertFileDoesNotExist($fixture.'/maintenance-marker');
        self::assertFileDoesNotExist($fixture.'/autoload-marker');
    }

    public function test_artisan_checks_before_autoload_in_isolated_fixture(): void
    {
        $fixture = $this->createEntrypointFixture();
        copy(dirname(__DIR__, 2).'/artisan', $fixture.'/artisan');
        $result = $this->runPhp($fixture.'/artisan', ['MASTER_CORE_RELEASE_ID' => 'fixture-release-2026-01']);

        self::assertSame(78, $result['exit']);
        self::assertSame("Application release verification failed.\n", $result['stderr']);
        self::assertFileDoesNotExist($fixture.'/autoload-marker');
    }

    public function test_local_development_is_distinguishable_from_production_verification(): void
    {
        $this->withLocalDevelopmentEnvironment(function (): void {
            $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot);

            self::assertTrue($result->isDevelopmentUnverified());
            self::assertTrue(MasterCoreReleaseIntegrityVerifier::isIssuedDevelopmentResult($result, $this->releaseRoot));
            self::assertFalse($result->isProductionVerified());
            self::assertNull($result->verifiedEvidence());
            self::assertSame('development_mode', $result->code);
            self::assertNull($result->releaseId);
        });
    }

    public function test_development_mode_preserves_development_composer_workflows(): void
    {
        $composerPath = $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json';
        $composer = json_decode((string) file_get_contents($composerPath), false, 128, JSON_THROW_ON_ERROR);
        $composer->scripts = (object) ['dev' => ['php artisan serve'], 'test' => ['php artisan test']];
        $composer->config = (object) ['allow-plugins' => (object) ['example/dev-tool' => true]];
        file_put_contents($composerPath, json_encode($composer, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $this->withLocalDevelopmentEnvironment(function (): void {
            $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot);
            self::assertTrue($result->isDevelopmentUnverified());
            self::assertSame('development_mode', $result->code);
        });
    }

    public function test_development_result_is_bound_to_issuer_root_and_unchanged_process_environment(): void
    {
        $previousAppEnvironment = getenv('APP_ENV');
        $previousMode = getenv('MASTER_CORE_RELEASE_VERIFICATION_MODE');
        putenv('APP_ENV=local');
        putenv('MASTER_CORE_RELEASE_VERIFICATION_MODE=development');

        try {
            $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot);
            self::assertTrue(MasterCoreReleaseIntegrityVerifier::isIssuedDevelopmentResult($result, $this->releaseRoot));
            self::assertFalse(MasterCoreReleaseIntegrityVerifier::isIssuedDevelopmentResult($result, $this->tempRoot));

            putenv('MASTER_CORE_RELEASE_VERIFICATION_MODE=required');
            self::assertFalse(MasterCoreReleaseIntegrityVerifier::isIssuedDevelopmentResult($result, $this->releaseRoot));

            $forged = new MasterCoreReleaseIntegrityResult('non_production_unverified', 'development_mode');
            self::assertFalse($forged->isDevelopmentUnverified());
            self::assertFalse(MasterCoreReleaseIntegrityVerifier::isIssuedDevelopmentResult($forged, $this->releaseRoot));
        } finally {
            $this->restoreEnvironmentValue('APP_ENV', $previousAppEnvironment);
            $this->restoreEnvironmentValue('MASTER_CORE_RELEASE_VERIFICATION_MODE', $previousMode);
        }
    }

    public function test_local_environment_alone_keeps_verification_required(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, ['APP_ENV' => 'local']);

        self::assertSame('release_identity_mismatch', $result->code);
    }

    public function test_testing_environment_alone_keeps_verification_required(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, ['APP_ENV' => 'testing']);

        self::assertSame('release_identity_mismatch', $result->code);
    }

    public function test_isolated_testing_authorization_is_required_for_testing_mode(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, [
            'APP_ENV' => 'testing',
            'MASTER_CORE_RELEASE_VERIFICATION_MODE' => 'development',
            'MASTER_CORE_RELEASE_TEST_AUTHORIZATION' => 'isolated-test-only',
        ]);

        self::assertSame('isolated_test_mode', $result->code);
    }

    public function test_testing_development_mode_without_test_authorization_fails_closed(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, [
            'APP_ENV' => 'testing',
            'MASTER_CORE_RELEASE_VERIFICATION_MODE' => 'development',
        ]);

        self::assertSame('invalid_verification_configuration', $result->code);
    }

    public function test_invalid_test_authorization_fails_closed(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, [
            'APP_ENV' => 'local',
            'MASTER_CORE_RELEASE_VERIFICATION_MODE' => 'development',
            'MASTER_CORE_RELEASE_TEST_AUTHORIZATION' => 'invalid',
        ]);

        self::assertSame('invalid_verification_configuration', $result->code);
    }

    public function test_development_mode_without_app_environment_fails_closed(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, [
            'MASTER_CORE_RELEASE_VERIFICATION_MODE' => 'development',
        ]);

        self::assertSame('invalid_verification_configuration', $result->code);
    }

    public function test_filesystem_warning_is_converted_to_bounded_failure_without_leaking_paths(): void
    {
        unlink($this->manifestPath());
        ob_start();
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
        $output = ob_get_clean();

        self::assertSame('manifest_missing', $result->code);
        self::assertSame('', $output);
        self::assertStringNotContainsString($this->tempRoot, $output);
    }

    public function test_temporary_filesystem_warning_handler_suppresses_warning_text_and_sets_failure_flag(): void
    {
        $method = new ReflectionMethod(MasterCoreReleaseIntegrityVerifier::class, 'filesystemCall');
        $warning = false;
        $arguments = [static function (): false {
            file_get_contents('C:\\sensitive\\missing-manifest.json');
            return false;
        }, &$warning];

        $result = $method->invokeArgs(null, $arguments);

        self::assertFalse($result);
        self::assertTrue($warning);
    }

    public function test_filesystem_warning_handler_is_restored(): void
    {
        $observed = false;
        $handler = static function (int $severity) use (&$observed): bool {
            if ($severity === E_USER_WARNING) {
                $observed = true;
                return true;
            }

            return false;
        };
        set_error_handler($handler);

        try {
            MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
            trigger_error('handler restoration probe', E_USER_WARNING);
        } finally {
            restore_error_handler();
        }

        self::assertTrue($observed);
    }

    public function test_http_and_cli_entrypoints_keep_local_environment_verification_required(): void
    {
        $httpFixture = $this->createEntrypointFixture();
        copy(dirname(__DIR__, 2).'/public/index.php', $httpFixture.'/public/index.php');
        $http = $this->runPhp($httpFixture.'/public/index.php', ['APP_ENV' => 'local', 'MASTER_CORE_RELEASE_ID' => 'fixture-release-2026-01']);
        self::assertSame(1, $http['exit']);
        self::assertSame("Service Unavailable\n", $http['stdout']);
        self::assertSame('', $http['stderr']);
        self::assertFileDoesNotExist($httpFixture.'/autoload-marker');

        $cliFixture = $this->createEntrypointFixture();
        copy(dirname(__DIR__, 2).'/artisan', $cliFixture.'/artisan');
        $cli = $this->runPhp($cliFixture.'/artisan', ['APP_ENV' => 'local', 'MASTER_CORE_RELEASE_ID' => 'fixture-release-2026-01']);
        self::assertSame(78, $cli['exit']);
        self::assertSame("Application release verification failed.\n", $cli['stderr']);
        self::assertFileDoesNotExist($cliFixture.'/autoload-marker');
    }

    public function test_http_and_cli_hide_filesystem_warnings_for_missing_active_pointer(): void
    {
        $missingPointer = $this->tempRoot.DIRECTORY_SEPARATOR.'trust'.DIRECTORY_SEPARATOR.'missing-active-pointer.json';
        $httpFixture = $this->createEntrypointFixture();
        copy(dirname(__DIR__, 2).'/public/index.php', $httpFixture.'/public/index.php');
        $http = $this->runPhp($httpFixture.'/public/index.php', [
            'MASTER_CORE_RELEASE_ID' => 'fixture-release-2026-01',
            'MASTER_CORE_RELEASE_ACTIVE_POINTER_PATH' => $missingPointer,
        ]);
        self::assertSame(1, $http['exit']);
        self::assertSame("Service Unavailable\n", $http['stdout']);
        self::assertSame('', $http['stderr']);
        self::assertStringNotContainsString($missingPointer, $http['stdout'].$http['stderr']);
        self::assertFileDoesNotExist($httpFixture.'/maintenance-marker');
        self::assertFileDoesNotExist($httpFixture.'/autoload-marker');

        $cliFixture = $this->createEntrypointFixture();
        copy(dirname(__DIR__, 2).'/artisan', $cliFixture.'/artisan');
        $cli = $this->runPhp($cliFixture.'/artisan', [
            'MASTER_CORE_RELEASE_ID' => 'fixture-release-2026-01',
            'MASTER_CORE_RELEASE_ACTIVE_POINTER_PATH' => $missingPointer,
        ]);
        self::assertSame(78, $cli['exit']);
        self::assertSame("Application release verification failed.\n", $cli['stderr']);
        self::assertSame('', $cli['stdout']);
        self::assertStringNotContainsString($missingPointer, $cli['stdout'].$cli['stderr']);
        self::assertFileDoesNotExist($cliFixture.'/autoload-marker');
    }

    public function test_exclusively_locked_trust_set_fails_closed_without_warning_or_bootstrap_disclosure(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            self::markTestSkipped('This disposable sharing-violation fixture requires Windows file sharing semantics.');
        }

        $lock = $this->startExclusiveFileLock($this->trustSetPath);
        try {
            ob_start();
            $verification = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
            $directOutput = ob_get_clean();
            self::assertSame('trust_set_unavailable', $verification->code);
            self::assertSame('', $directOutput);

            $httpFixture = $this->createEntrypointFixture();
            copy(dirname(__DIR__, 2).'/public/index.php', $httpFixture.'/public/index.php');
            $httpPointer = $this->writeFixturePointer('active-http.json', $httpFixture);
            $http = $this->runPhp($httpFixture.'/public/index.php', $this->lockedTrustSetEnvironment($httpPointer));
            self::assertSame(1, $http['exit']);
            self::assertSame("Service Unavailable\n", $http['stdout']);
            self::assertSame('', $http['stderr']);
            self::assertStringNotContainsString($this->trustSetPath, $http['stdout'].$http['stderr']);
            self::assertFileDoesNotExist($httpFixture.'/maintenance-marker');
            self::assertFileDoesNotExist($httpFixture.'/autoload-marker');

            $cliFixture = $this->createEntrypointFixture();
            copy(dirname(__DIR__, 2).'/artisan', $cliFixture.'/artisan');
            $cliPointer = $this->writeFixturePointer('active-cli.json', $cliFixture);
            $cli = $this->runPhp($cliFixture.'/artisan', $this->lockedTrustSetEnvironment($cliPointer));
            self::assertSame(78, $cli['exit']);
            self::assertSame("Application release verification failed.\n", $cli['stderr']);
            self::assertSame('', $cli['stdout']);
            self::assertStringNotContainsString($this->trustSetPath, $cli['stdout'].$cli['stderr']);
            self::assertFileDoesNotExist($cliFixture.'/autoload-marker');
        } finally {
            file_put_contents($lock['release_path'], 'release');
            proc_close($lock['process']);
        }
    }

    public function test_development_mode_cannot_override_production_environment(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, [
            'APP_ENV' => 'production',
            'MASTER_CORE_RELEASE_VERIFICATION_MODE' => 'development',
        ]);

        self::assertSame('invalid_verification_configuration', $result->code);
    }

    public function test_required_mode_cannot_be_downgraded_by_local_development_authorization(): void
    {
        $environment = array_merge($this->productionEnvironment, [
            'APP_ENV' => 'local',
            'MASTER_CORE_RELEASE_VERIFICATION_MODE' => 'required',
            'MASTER_CORE_RELEASE_ID' => 'fixture-release-2026-01',
        ]);
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $environment);

        self::assertSame('release_verified', $result->code);
        self::assertFalse($result->isDevelopmentUnverified());
        self::assertTrue($result->isProductionVerified());
    }

    public function test_required_mode_never_falls_back_after_signature_failure(): void
    {
        $this->rewriteEnvelopeSignature(base64_encode(random_bytes(384)));
        $environment = $this->productionEnvironment;
        $environment['APP_ENV'] = 'local';
        $environment['MASTER_CORE_RELEASE_VERIFICATION_MODE'] = 'required';

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $environment);

        self::assertSame('signature_invalid', $result->code);
        self::assertFalse($result->isDevelopmentUnverified());
    }

    public function test_production_rejects_isolated_test_authorization(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, [
            'APP_ENV' => 'production',
            'MASTER_CORE_RELEASE_VERIFICATION_MODE' => 'development',
            'MASTER_CORE_RELEASE_TEST_AUTHORIZATION' => 'isolated-test-only',
        ]);

        self::assertSame('invalid_verification_configuration', $result->code);
    }

    public function test_stage2_evidence_provenance_and_hostile_objects_fail_closed(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
        $evidence = $result->verifiedEvidence();
        self::assertTrue($result->isProductionVerified());
        self::assertInstanceOf(MasterCoreVerifiedReleaseEvidence::class, $evidence);
        self::assertTrue($evidence->isAuthenticated());

        $forged = new MasterCoreReleaseIntegrityResult('production_verified', 'release_verified', 'fixture-release-2026-01');
        self::assertFalse($forged->isProductionVerified());
        self::assertNull($forged->verifiedEvidence());

        $constructed = new MasterCoreVerifiedReleaseEvidence(
            $evidence->releaseId,
            $evidence->buildIdentity,
            $evidence->classificationSha256,
            $evidence->composerManifestSha256,
            $evidence->composerLockSha256,
            $evidence->installedInventorySha256,
        );
        self::assertFalse($constructed->isAuthenticated());

        self::assertFalse((clone $result)->isProductionVerified());
        self::assertFalse(unserialize(serialize($evidence))->isAuthenticated());
    }

    public function test_failed_verification_has_no_authenticated_evidence(): void
    {
        $environment = $this->productionEnvironment;
        $environment['MASTER_CORE_RELEASE_ID'] = 'different-release';
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $environment);

        self::assertTrue($result->isFailure());
        self::assertFalse($result->isProductionVerified());
        self::assertNull($result->verifiedEvidence());
    }

    public function test_evidence_digest_snapshot_detects_post_verification_mutation(): void
    {
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
        $evidence = $result->verifiedEvidence();
        self::assertInstanceOf(MasterCoreVerifiedReleaseEvidence::class, $evidence);

        file_put_contents($this->installedPath(), str_replace('"dev":false', '"dev": false', (string) file_get_contents($this->installedPath())));
        self::assertNotSame($evidence->installedInventorySha256, hash_file('sha256', $this->installedPath()));

        $second = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
        self::assertSame('artifact_digest_mismatch', $second->code);
    }

    public function test_missing_classification_artifact_fails_closed(): void
    {
        unlink($this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core-dependency-classification.json');
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
        self::assertSame('inventory_incomplete', $result->code);
    }

    public function test_malformed_classification_artifact_fails_closed(): void
    {
        file_put_contents(
            $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core-dependency-classification.json',
            '{"scope":"production"}',
        );
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
        self::assertStringStartsWith('classification_', $result->code);
        self::assertFalse($result->isProductionVerified());
    }

    public function test_lock_installed_reference_mismatch_fails_closed(): void
    {
        $installed = json_decode((string) file_get_contents($this->installedPath()), false, 128, JSON_THROW_ON_ERROR);
        $installed->packages = [(object) [
            'name' => 'example/laravel-master-core-foundation',
            'version' => '0.1.0',
            'type' => 'library',
            'dist' => (object) ['reference' => 'tampered-reference'],
            'extra' => (object) ['laravel' => (object) ['providers' => ['MasterCore\\Foundation\\FoundationServiceProvider']]],
        ]];
        file_put_contents($this->installedPath(), json_encode($installed, JSON_THROW_ON_ERROR));
        $lock = json_decode((string) file_get_contents($this->releaseRoot.DIRECTORY_SEPARATOR.'composer.lock'), false, 128, JSON_THROW_ON_ERROR);
        $lock->packages = [(object) [
            'name' => 'example/laravel-master-core-foundation',
            'version' => '0.1.0',
            'type' => 'library',
            'dist' => (object) ['reference' => 'locked-reference'],
            'require' => new stdClass,
        ]];
        file_put_contents($this->releaseRoot.DIRECTORY_SEPARATOR.'composer.lock', json_encode($lock, JSON_THROW_ON_ERROR));
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
        self::assertContains($result->code, ['composer_reference_mismatch', 'composer_require_edge_mismatch', 'composer_graph_inconsistent']);
    }

    public function test_direct_and_transitive_dependency_edge_mismatch_fails_closed(): void
    {
        $composer = json_decode((string) file_get_contents($this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json'), false, 128, JSON_THROW_ON_ERROR);
        $composer->require = (object) ['acme/missing-dependency' => '^1.0'];
        file_put_contents($this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json', json_encode($composer, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
        self::assertSame('composer_closure_invalid', $result->code);
    }

    public function test_invalid_production_dev_flag_fails_closed(): void
    {
        $installed = json_decode((string) file_get_contents($this->installedPath()), false, 128, JSON_THROW_ON_ERROR);
        $installed->dev = true;
        file_put_contents($this->installedPath(), json_encode($installed, JSON_THROW_ON_ERROR));
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
        self::assertSame('development_package_in_production', $result->code);
    }

    public function test_unclassified_and_unexpected_provider_packages_fail_closed(): void
    {
        $this->writeSignedManifest();
        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
        self::assertTrue($result->isProductionVerified());

        $packages = $this->providerInventory(['acme/unclassified' => ['Acme\\UnclassifiedProvider']]);
        $validated = MasterCoreDependencyClassificationValidator::validate(
            $this->classificationBytes([]),
            $packages,
        );
        self::assertFalse($validated->valid);
        self::assertSame('classification_missing_package', $validated->code);
    }

    public function test_core_runtime_exact_exception_and_package_conditions_are_enforced(): void
    {
        $this->writeSignedManifest();
        MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        $runtime = 'itassistance-bd/laravel-master-core-plugin-runtime';
        $runtimeEntry = (object) [
            'classification' => 'core_dependency',
            'policy' => 'runtime_exact_exception',
            'providers' => ['MasterCore\\PluginRuntime\\Providers\\PluginRuntimeServiceProvider'],
            'reference' => 'fixture-reference',
            'version' => '0.1.0',
        ];
        $runtimeBytes = $this->classificationBytes([$runtime => $runtimeEntry]);
        self::assertTrue(MasterCoreDependencyClassificationValidator::validate(
            $runtimeBytes,
            $this->providerInventory([$runtime => ['MasterCore\\PluginRuntime\\Providers\\PluginRuntimeServiceProvider']]),
        )->valid);

        $lookalikeBytes = $this->classificationBytes(['example/master-core-plugin-runtime' => $runtimeEntry]);
        self::assertSame('classification_plugin_forbidden', MasterCoreDependencyClassificationValidator::validate(
            $lookalikeBytes,
            $this->providerInventory(['example/master-core-plugin-runtime' => ['MasterCore\\PluginRuntime\\Providers\\PluginRuntimeServiceProvider']]),
        )->code);

        $passkeys = (object) [
            'classification' => 'third_party_dependency',
            'policy' => 'fortify_required_transitive',
            'providers' => ['Laravel\\Passkeys\\PasskeysServiceProvider'],
            'reference' => 'fixture-reference',
            'version' => '0.1.0',
        ];
        self::assertSame('classification_condition_unmet', MasterCoreDependencyClassificationValidator::validate(
            $this->classificationBytes(['laravel/passkeys' => $passkeys]),
            $this->providerInventory(['laravel/passkeys' => ['Laravel\\Passkeys\\PasskeysServiceProvider']]),
        )->code);

        $crud = (object) [
            'classification' => 'core_dependency',
            'policy' => 'crud_opt_in',
            'providers' => ['MasterCore\\CrudEngine\\Providers\\CrudEngineServiceProvider'],
            'reference' => 'fixture-reference',
            'version' => '0.1.0',
        ];
        self::assertTrue(MasterCoreDependencyClassificationValidator::validate(
            $this->classificationBytes(['example/laravel-master-core-crud-engine' => $crud]),
            $this->providerInventory(['example/laravel-master-core-crud-engine' => ['MasterCore\\CrudEngine\\Providers\\CrudEngineServiceProvider']]),
        )->valid);

        $tinker = (object) [
            'classification' => 'third_party_dependency',
            'policy' => 'developer_console_risk',
            'providers' => ['Laravel\\Tinker\\TinkerServiceProvider'],
            'reference' => 'fixture-reference',
            'version' => '0.1.0',
        ];
        self::assertTrue(MasterCoreDependencyClassificationValidator::validate(
            $this->classificationBytes(['laravel/tinker' => $tinker]),
            $this->providerInventory(['laravel/tinker' => ['Laravel\\Tinker\\TinkerServiceProvider']]),
        )->valid);
    }

    /** @param array<string, mixed> $packages */
    private function classificationBytes(array $packages): string
    {
        $document = (object) [
            'build_identity' => 'phpunit-fixture',
            'composer_lock_sha256' => hash_file('sha256', $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.lock'),
            'composer_manifest_sha256' => hash_file('sha256', $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json'),
            'installed_inventory_sha256' => hash_file('sha256', $this->installedPath()),
            'packages' => (object) $packages,
            'release_id' => 'fixture-release-2026-01',
            'schema_version' => 1,
            'scope' => 'production',
        ];

        return MasterCoreReleaseIntegrityVerifier::canonicalJson($document);
    }

    private function writeSignedManifest(?array $paths = null, string $algorithm = 'rsa-3072-sha256', string $keyId = 'fixture-key-1', ?OpenSSLAsymmetricKey $signingKey = null): void
    {
        if ($paths === null) {
            $failure = null;
            $inventory = (new ReflectionClass(MasterCoreReleaseIntegrityVerifier::class))
                ->getMethod('scanReleaseInventory');
            $inventory->setAccessible(true);
            $records = $inventory->invokeArgs(null, [$this->releaseRoot, 'bootstrap/release-manifest.json', &$failure]);
            self::assertIsArray($records);
            $artifactRecords = $records['artifacts'];
            $absentArtifacts = $records['absent_artifacts'];
        } else {
            $artifactRecords = [];
            foreach ($paths as $path) {
                $artifactFile = $this->artifactPath();
                $artifactRecords[$path] = [
                    'path' => $artifactFile,
                    'sha256' => hash_file('sha256', $artifactFile),
                    'size' => filesize($artifactFile),
                    'type' => match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                        'php' => 'php', '' => 'entrypoint', default => 'metadata',
                    },
                ];
            }
            ksort($artifactRecords, SORT_STRING);
            $absentArtifacts = [];
        }
        $artifacts = [];
        foreach ($artifactRecords as $path => $record) {
            $artifacts[] = (object) [
                'path' => $path,
                'sha256' => $record['sha256'],
                'size' => $record['size'],
                'type' => $record['type'],
            ];
        }

        $payload = (object) [
            'schema_version' => 2,
            'release_id' => 'fixture-release-2026-01',
            'release_version' => '0.0.1-test',
            'build_identity' => 'phpunit-fixture',
            'source_revision' => null,
            'created_at' => '2026-11-29T00:00:00Z',
            'signature_algorithm' => $algorithm,
            'key_id' => $keyId,
            'artifacts' => $artifacts,
            'absent_artifacts' => $absentArtifacts,
        ];

        $signingKey ??= self::$testPrivateKey;
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $signingKey);
        self::assertTrue(openssl_sign(MasterCoreReleaseIntegrityVerifier::canonicalJson($payload), $signature, $signingKey, OPENSSL_ALGO_SHA256));
        $envelope = (object) ['payload' => $payload, 'signature' => base64_encode($signature)];
        file_put_contents($this->manifestPath(), MasterCoreReleaseIntegrityVerifier::canonicalJson($envelope));
    }

    private function writeComposerFixture(): void
    {
        copy(dirname(__DIR__, 2).'/bootstrap/release_integrity.php', $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'release_integrity.php');
        $files = [
            'bootstrap/app.php' => "<?php return [];\n",
            'public/index.php' => "<?php return [];\n",
            'artisan' => "#!/usr/bin/env php\n",
            'composer.json' => json_encode([
                'name' => 'fixture/host', 'require' => new stdClass, 'require-dev' => new stdClass,
                'autoload' => new stdClass, 'autoload-dev' => new stdClass, 'scripts' => new stdClass,
                'config' => ['allow-plugins' => false],
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'composer.lock' => json_encode([
                'packages' => $this->productionLockPackages(),
                'packages-dev' => [],
            ], JSON_THROW_ON_ERROR),
            'vendor/autoload.php' => "<?php return [];\n",
            'vendor/composer/installed.json' => json_encode([
                'packages' => $this->productionInstalledPackages(),
                'dev' => false,
            ], JSON_THROW_ON_ERROR),
            'vendor/composer/autoload_real.php' => "<?php return [];\n",
            'vendor/composer/autoload_static.php' => "<?php return [];\n",
            'vendor/composer/ClassLoader.php' => "<?php return [];\n",
            'vendor/composer/platform_check.php' => "<?php return [];\n",
            'vendor/composer/autoload_classmap.php' => "<?php return [];\n",
            'vendor/composer/autoload_files.php' => "<?php return [];\n",
            'vendor/composer/autoload_psr4.php' => "<?php return [];\n",
        ];
        foreach ($files as $relative => $contents) {
            $path = $this->releaseRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }
            file_put_contents($path, $contents);
        }
        copy(
            dirname(__DIR__, 2).'/bootstrap/core_dependency_classification_validator.php',
            $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core_dependency_classification_validator.php',
        );
        $this->writeClassificationFixture();
    }

    /** @return list<stdClass> */
    private function productionLockPackages(): array
    {
        $reference = (object) ['reference' => 'fixture-reference'];

        return [
            (object) ['name' => 'example/laravel-master-core-audit-logs', 'version' => '0.1.0', 'type' => 'library', 'dist' => $reference, 'require' => new stdClass],
            (object) ['name' => 'itassistance-bd/laravel-master-core-plugin-runtime', 'version' => '0.1.0', 'type' => 'library', 'dist' => $reference, 'require' => (object) ['example/laravel-master-core-audit-logs' => '^0.1.0']],
            (object) ['name' => 'laravel/passkeys', 'version' => '0.1.0', 'type' => 'library', 'dist' => $reference, 'require' => new stdClass],
            (object) ['name' => 'laravel/fortify', 'version' => '0.1.0', 'type' => 'library', 'dist' => $reference, 'require' => (object) ['laravel/passkeys' => '^0.1.0']],
        ];
    }

    /** @return list<stdClass> */
    private function productionInstalledPackages(): array
    {
        $reference = (object) ['reference' => 'fixture-reference'];
        $providers = [
            'example/laravel-master-core-audit-logs' => ['MasterCore\\AuditLogs\\Providers\\AuditLogsServiceProvider'],
            'itassistance-bd/laravel-master-core-plugin-runtime' => ['MasterCore\\PluginRuntime\\Providers\\PluginRuntimeServiceProvider'],
            'laravel/passkeys' => ['Laravel\\Passkeys\\PasskeysServiceProvider'],
            'laravel/fortify' => ['Laravel\\Fortify\\FortifyServiceProvider'],
        ];
        $required = [
            'itassistance-bd/laravel-master-core-plugin-runtime' => (object) ['example/laravel-master-core-audit-logs' => '^0.1.0'],
            'laravel/fortify' => (object) ['laravel/passkeys' => '^0.1.0'],
        ];
        $packages = [];
        foreach ($this->productionLockPackages() as $locked) {
            $packages[] = (object) [
                'name' => $locked->name,
                'version' => $locked->version,
                'type' => $locked->type,
                'dist' => $reference,
                'require' => $required[$locked->name] ?? new stdClass,
                'extra' => (object) ['laravel' => (object) ['providers' => $providers[$locked->name]]],
            ];
        }

        return $packages;
    }

    /** @return array<string, stdClass> */
    private function classificationPackages(): array
    {
        $reference = 'fixture-reference';
        $version = '0.1.0';

        return [
            'example/laravel-master-core-audit-logs' => (object) ['classification' => 'core_dependency', 'policy' => 'standard', 'providers' => ['MasterCore\\AuditLogs\\Providers\\AuditLogsServiceProvider'], 'reference' => $reference, 'version' => $version],
            'itassistance-bd/laravel-master-core-plugin-runtime' => (object) ['classification' => 'core_dependency', 'policy' => 'runtime_exact_exception', 'providers' => ['MasterCore\\PluginRuntime\\Providers\\PluginRuntimeServiceProvider'], 'reference' => $reference, 'version' => $version],
            'laravel/passkeys' => (object) ['classification' => 'third_party_dependency', 'policy' => 'fortify_required_transitive', 'providers' => ['Laravel\\Passkeys\\PasskeysServiceProvider'], 'reference' => $reference, 'version' => $version],
            'laravel/fortify' => (object) ['classification' => 'third_party_dependency', 'policy' => 'standard', 'providers' => ['Laravel\\Fortify\\FortifyServiceProvider'], 'reference' => $reference, 'version' => $version],
        ];
    }

    /** @param array<string, mixed> $packages */
    private function writeClassificationFixture(?array $packages = null): void
    {
        $document = (object) [
            'build_identity' => 'phpunit-fixture',
            'composer_lock_sha256' => hash_file('sha256', $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.lock'),
            'composer_manifest_sha256' => hash_file('sha256', $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json'),
            'installed_inventory_sha256' => hash_file('sha256', $this->installedPath()),
            'packages' => $packages === null ? (object) $this->classificationPackages() : (object) $packages,
            'release_id' => 'fixture-release-2026-01',
            'schema_version' => 1,
            'scope' => 'production',
        ];
        file_put_contents(
            $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'core-dependency-classification.json',
            MasterCoreReleaseIntegrityVerifier::canonicalJson($document),
        );
    }

    private function installedPath(): string
    {
        return $this->releaseRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json';
    }

    /** @return array<string, array{version:string,reference:string,providers:list<string>}> */
    private function providerInventory(array $packages): array
    {
        $inventory = [];
        foreach ($packages as $name => $providers) {
            $inventory[$name] = ['version' => '0.1.0', 'reference' => 'fixture-reference', 'providers' => $providers];
        }

        return $inventory;
    }

    public function test_unlisted_php_artifact_is_rejected_as_unexpected_executable(): void
    {
        $this->writeSignedManifest();
        file_put_contents($this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'unexpected.php', "<?php return [];\n");

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('inventory_unexpected_executable', $result->code);
    }

    public function test_unsupported_release_file_type_fails_inventory_closed(): void
    {
        $this->writeSignedManifest();
        file_put_contents($this->releaseRoot.DIRECTORY_SEPARATOR.'unexpected.dat', 'unclassified');

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('inventory_unsupported_artifact', $result->code);
    }

    public function test_signed_composer_script_is_rejected_by_build_policy(): void
    {
        $composerPath = $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json';
        $composer = json_decode((string) file_get_contents($composerPath), false, 128, JSON_THROW_ON_ERROR);
        $composer->scripts = (object) ['post-install-cmd' => ['echo unsafe']];
        file_put_contents($composerPath, json_encode($composer, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_script_policy_unavailable', $result->code);
    }

    public function test_enabled_composer_plugin_allowlist_entry_is_rejected_by_build_policy(): void
    {
        $composerPath = $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json';
        $composer = json_decode((string) file_get_contents($composerPath), false, 128, JSON_THROW_ON_ERROR);
        $composer->config = (object) ['allow-plugins' => (object) ['example/unapproved-plugin' => true]];
        file_put_contents($composerPath, json_encode($composer, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_plugin_policy_violation', $result->code);
    }

    public function test_signed_plugin_classmap_entry_is_rejected_before_loader_execution(): void
    {
        $pluginFile = $this->releaseRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'plugins'.DIRECTORY_SEPARATOR.'ghost'.DIRECTORY_SEPARATOR.'Ghost.php';
        mkdir(dirname($pluginFile), 0777, true);
        file_put_contents($pluginFile, "<?php file_put_contents('".$this->releaseRoot.DIRECTORY_SEPARATOR."classmap-marker', 'ran');\n");
        file_put_contents($this->releaseRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'autoload_classmap.php', "<?php return ['Fixture\\\\Ghost' => '/vendor/plugins/ghost/Ghost.php'];\n");
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_generated_artifact_policy_violation', $result->code);
        self::assertFileDoesNotExist($this->releaseRoot.DIRECTORY_SEPARATOR.'classmap-marker');
    }

    public function test_signed_plugin_eager_autoload_file_is_rejected_before_require(): void
    {
        $pluginFile = $this->releaseRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'plugins'.DIRECTORY_SEPARATOR.'ghost'.DIRECTORY_SEPARATOR.'boot.php';
        mkdir(dirname($pluginFile), 0777, true);
        file_put_contents($pluginFile, "<?php file_put_contents('".$this->releaseRoot.DIRECTORY_SEPARATOR."eager-file-marker', 'ran');\n");
        file_put_contents($this->releaseRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'autoload_files.php', "<?php return ['fixture' => '/vendor/plugins/ghost/boot.php'];\n");
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_generated_artifact_policy_violation', $result->code);
        self::assertFileDoesNotExist($this->releaseRoot.DIRECTORY_SEPARATOR.'eager-file-marker');
    }

    public function test_signed_reserved_plugin_package_is_rejected_from_composer_graph(): void
    {
        $lockPath = $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.lock';
        file_put_contents($lockPath, json_encode([
            'packages' => [(object) ['name' => 'vendor/feature', 'version' => '1.0.0', 'type' => 'master-core-plugin']],
            'packages-dev' => [],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_plugin_package_forbidden', $result->code);
    }

    public function test_signed_plugin_psr4_mapping_is_rejected_from_composer_graph(): void
    {
        $composerPath = $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json';
        $composer = json_decode((string) file_get_contents($composerPath), false, 128, JSON_THROW_ON_ERROR);
        $composer->autoload = (object) ['psr-4' => (object) ['Vendor\\Plugin\\' => 'plugins/vendor/feature/src']];
        file_put_contents($composerPath, json_encode($composer, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_autoload_policy_violation', $result->code);
    }

    public function test_signed_plugin_autoload_files_reference_is_rejected_from_composer_graph(): void
    {
        $composerPath = $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json';
        $composer = json_decode((string) file_get_contents($composerPath), false, 128, JSON_THROW_ON_ERROR);
        $composer->autoload = (object) ['files' => ['plugins/vendor/feature/bootstrap.php']];
        file_put_contents($composerPath, json_encode($composer, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_autoload_policy_violation', $result->code);
    }

    public function test_signed_plugin_classmap_reference_is_rejected_from_composer_graph(): void
    {
        $composerPath = $this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json';
        $composer = json_decode((string) file_get_contents($composerPath), false, 128, JSON_THROW_ON_ERROR);
        $composer->autoload = (object) ['classmap' => ['plugins/vendor/feature/src']];
        file_put_contents($composerPath, json_encode($composer, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_autoload_policy_violation', $result->code);
    }

    public function test_clean_root_and_recursively_nested_dependency_manifests_are_verified(): void
    {
        $this->writeNestedComposerManifest('vendor/acme/clean-lib/composer.json', [
            'name' => 'acme/clean-lib',
            'type' => 'library',
            'require' => new stdClass,
            'autoload' => (object) ['psr-4' => (object) ['Acme\\CleanLib\\' => 'src/']],
            'config' => (object) ['allow-plugins' => false],
        ]);
        $this->writeNestedComposerManifest('vendor/acme/clean-lib/resources/nested/composer.json', [
            'name' => 'acme/clean-lib-fixture',
            'type' => 'library',
            'scripts' => new stdClass,
            'autoload' => new stdClass,
        ]);
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertTrue($result->isProductionVerified());
        self::assertSame('release_verified', $result->code);
    }

    public function test_nested_dependency_composer_scripts_are_rejected(): void
    {
        $this->writeNestedComposerManifest('vendor/acme/unsafe-lib/composer.json', [
            'name' => 'acme/unsafe-lib',
            'scripts' => (object) ['post-install-cmd' => ['php -r "unsafe"']],
        ]);
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_script_policy_unavailable', $result->code);
    }

    public function test_nested_dependency_enabled_plugin_grant_is_rejected(): void
    {
        $this->writeNestedComposerManifest('vendor/acme/unsafe-lib/composer.json', [
            'name' => 'acme/unsafe-lib',
            'config' => (object) ['allow-plugins' => (object) ['acme/plugin' => true]],
        ]);
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_plugin_policy_violation', $result->code);
    }

    public function test_nested_composer_plugin_package_and_plugin_class_metadata_are_rejected(): void
    {
        $this->writeNestedComposerManifest('vendor/acme/plugin/composer.json', [
            'name' => 'acme/plugin',
            'type' => 'composer-plugin',
            'extra' => (object) ['class' => 'Acme\\Plugin\\ComposerPlugin'],
        ]);
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_plugin_package_forbidden', $result->code);
    }

    public function test_nested_psr4_plugin_metadata_is_rejected(): void
    {
        $this->writeNestedComposerManifest('vendor/acme/lib/composer.json', [
            'name' => 'acme/lib',
            'autoload' => (object) ['psr-4' => (object) ['Acme\\Plugin\\' => 'plugins/acme/src']],
        ]);
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_autoload_policy_violation', $result->code);
    }

    public function test_nested_classmap_plugin_metadata_is_rejected(): void
    {
        $this->writeNestedComposerManifest('vendor/acme/lib/composer.json', [
            'name' => 'acme/lib',
            'autoload' => (object) ['classmap' => ['plugins/acme/src']],
        ]);
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_autoload_policy_violation', $result->code);
    }

    public function test_nested_autoload_files_plugin_metadata_is_rejected(): void
    {
        $this->writeNestedComposerManifest('vendor/acme/lib/composer.json', [
            'name' => 'acme/lib',
            'autoload' => (object) ['files' => ['plugins/acme/bootstrap.php']],
        ]);
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_autoload_policy_violation', $result->code);
    }

    public function test_unsupported_nested_autoload_metadata_fails_closed(): void
    {
        $this->writeNestedComposerManifest('vendor/acme/lib/composer.json', [
            'name' => 'acme/lib',
            'autoload' => (object) ['unrecognized-execution-map' => ['src/']],
        ]);
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_autoload_policy_violation', $result->code);
    }

    public function test_nested_malformed_composer_manifest_is_rejected(): void
    {
        $this->writeNestedComposerManifestBytes('vendor/acme/broken/composer.json', '{"name":"acme/broken","scripts":');
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_metadata_invalid', $result->code);
    }

    public function test_nested_duplicate_composer_manifest_keys_are_rejected(): void
    {
        $this->writeNestedComposerManifestBytes('vendor/acme/ambiguous/composer.json', '{"name":"acme/ambiguous","scripts":{},"scripts":{"post-install-cmd":[]}}');
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_metadata_invalid', $result->code);
    }

    public function test_composer_json_directory_is_rejected_as_uninspectable_input(): void
    {
        $manifestDirectory = $this->releaseRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'acme'.DIRECTORY_SEPARATOR.'composer.json';
        self::assertTrue(mkdir($manifestDirectory, 0777, true));
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_inventory_incomplete', $result->code);
    }

    public function test_noncanonical_composer_manifest_filename_is_rejected_as_ambiguous(): void
    {
        $this->writeNestedComposerManifestBytes('vendor/acme/case-variant/Composer.json', '{"name":"acme/case-variant"}');
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_metadata_ambiguous', $result->code);
    }

    public function test_candidate_junction_is_rejected_without_traversing_outside_the_release_root(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            self::markTestSkipped('This disposable NTFS reparse-point fixture is Windows-specific.');
        }

        $targetDirectory = $this->tempRoot.DIRECTORY_SEPARATOR.'composer-junction-target';
        $junctionDirectory = $this->releaseRoot.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'acme'.DIRECTORY_SEPARATOR.'redirected';
        self::assertTrue(mkdir($targetDirectory, 0777, true));
        $outsideManifest = $targetDirectory.DIRECTORY_SEPARATOR.'composer.json';
        self::assertNotFalse(file_put_contents($outsideManifest, '{"name":"acme/outside","scripts":{"post-install-cmd":[]}}'));
        $this->writeSignedManifest();
        self::assertTrue(mkdir(dirname($junctionDirectory), 0777, true));
        if (! $this->createDirectoryJunction($junctionDirectory, $targetDirectory)) {
            self::markTestSkipped('This Windows environment did not permit creating the disposable candidate junction.');
        }

        try {
            $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

            self::assertSame('inventory_unsafe_artifact', $result->code);
            self::assertSame('{"name":"acme/outside","scripts":{"post-install-cmd":[]}}', file_get_contents($outsideManifest));
        } finally {
            @rmdir($junctionDirectory);
        }
    }

    public function test_unexpected_nested_composer_manifest_location_is_rejected(): void
    {
        $this->writeNestedComposerManifest('app/metadata/composer.json', [
            'name' => 'app/metadata',
            'scripts' => new stdClass,
        ]);
        $this->writeSignedManifest();

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('composer_manifest_location_invalid', $result->code);
    }

    public function test_missing_root_composer_manifest_fails_closed(): void
    {
        $this->writeSignedManifest();
        self::assertTrue(unlink($this->releaseRoot.DIRECTORY_SEPARATOR.'composer.json'));

        $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);

        self::assertSame('protected_artifact_missing', $result->code);
    }

    public function test_unreadable_nested_composer_manifest_fails_closed_without_path_disclosure(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            self::markTestSkipped('This disposable unreadable-file fixture uses Windows exclusive file-sharing semantics; no ACLs are changed.');
        }

        $relative = 'vendor/acme/locked-lib/composer.json';
        $this->writeNestedComposerManifest($relative, ['name' => 'acme/locked-lib', 'scripts' => new stdClass]);
        $this->writeSignedManifest();
        $manifestPath = $this->releaseRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $lock = $this->startExclusiveFileLock($manifestPath);
        try {
            ob_start();
            $result = MasterCoreReleaseIntegrityVerifier::verify($this->releaseRoot, $this->productionEnvironment);
            $output = ob_get_clean();

            self::assertSame('artifact_read_failed', $result->code);
            self::assertSame('', $output);
            self::assertStringNotContainsString($manifestPath, $output);
        } finally {
            file_put_contents($lock['release_path'], 'release');
            proc_close($lock['process']);
        }
    }

    private function writeNestedComposerManifest(string $relativePath, array $manifest): void
    {
        $bytes = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->writeNestedComposerManifestBytes($relativePath, $bytes);
    }

    private function writeNestedComposerManifestBytes(string $relativePath, string $bytes): void
    {
        $path = $this->releaseRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        self::assertTrue(is_dir(dirname($path)) || mkdir(dirname($path), 0777, true));
        self::assertNotFalse(file_put_contents($path, $bytes));
    }

    private function rewriteEnvelopeSignature(string $signature): void
    {
        $manifest = json_decode((string) file_get_contents($this->manifestPath()), false, 128, JSON_THROW_ON_ERROR);
        $manifest->signature = $signature;
        file_put_contents($this->manifestPath(), MasterCoreReleaseIntegrityVerifier::canonicalJson($manifest));
    }

    private function rewriteSignedManifestPayload(callable $mutator): void
    {
        $envelope = json_decode((string) file_get_contents($this->manifestPath()), false, 128, JSON_THROW_ON_ERROR);
        $mutator($envelope->payload);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, self::$testPrivateKey);
        self::assertTrue(openssl_sign(MasterCoreReleaseIntegrityVerifier::canonicalJson($envelope->payload), $signature, self::$testPrivateKey, OPENSSL_ALGO_SHA256));
        $envelope->signature = base64_encode($signature);
        file_put_contents($this->manifestPath(), MasterCoreReleaseIntegrityVerifier::canonicalJson($envelope));
    }

    private function trustEntry(string $keyId, string $publicKeyPem, string $status = 'active'): stdClass
    {
        $publicKey = openssl_pkey_get_public($publicKeyPem);
        self::assertNotFalse($publicKey);
        $details = openssl_pkey_get_details($publicKey);
        self::assertIsArray($details);
        $derBody = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', $details['key']);
        $der = is_string($derBody) ? base64_decode($derBody, true) : false;
        self::assertIsString($der);

        return (object) [
            'algorithm' => 'rsa-3072-sha256',
            'fingerprint_sha256' => hash('sha256', $der),
            'key_id' => $keyId,
            'not_after' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600),
            'not_before' => gmdate('Y-m-d\TH:i:s\Z', time() - 3600),
            'public_key_pem' => $publicKeyPem,
            'status' => $status,
        ];
    }

    private function writeTrustSet(?array $entries = null): void
    {
        $entries ??= [$this->trustEntry('fixture-key-1', self::$testPublicKey)];
        usort($entries, static fn (stdClass $left, stdClass $right): int => strcmp($left->key_id, $right->key_id));
        $trustSet = (object) [
            'keys' => $entries,
            'schema_version' => 1,
            'trust_set_version' => 'fixture-trust-v1',
        ];
        $bytes = MasterCoreReleaseIntegrityVerifier::canonicalJson($trustSet);
        file_put_contents($this->trustSetPath, $bytes);
        $this->productionEnvironment['MASTER_CORE_RELEASE_TRUST_SET_SHA256'] = hash('sha256', $bytes);
    }

    private function writeActivePointer(?string $releaseId = null, ?string $releaseRoot = null): void
    {
        $pointer = (object) [
            'release_id' => $releaseId ?? 'fixture-release-2026-01',
            'release_root' => realpath($releaseRoot ?? $this->releaseRoot),
            'schema_version' => 1,
        ];
        file_put_contents($this->activePointerPath, MasterCoreReleaseIntegrityVerifier::canonicalJson($pointer));
    }

    private function createEntrypointFixture(): string
    {
        $root = $this->tempRoot.DIRECTORY_SEPARATOR.'entrypoint-fixture-'.bin2hex(random_bytes(4));
        mkdir($root.DIRECTORY_SEPARATOR.'public', 0777, true);
        mkdir($root.DIRECTORY_SEPARATOR.'bootstrap', 0777, true);
        mkdir($root.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework', 0777, true);
        mkdir($root.DIRECTORY_SEPARATOR.'vendor', 0777, true);
        copy(dirname(__DIR__, 2).'/bootstrap/release_integrity.php', $root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'release_integrity.php');
        file_put_contents($root.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'release-manifest.json', '{}');
        file_put_contents($root.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'maintenance.php', "<?php file_put_contents(__DIR__.'/../../maintenance-marker', 'ran');\n");
        file_put_contents($root.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php', "<?php file_put_contents(__DIR__.'/../autoload-marker', 'ran');\n");

        return $root;
    }

    /** @return array{process: resource, release_path: string} */
    private function startExclusiveFileLock(string $path): array
    {
        $powerShell = (getenv('SystemRoot') ?: 'C:\\Windows').'\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
        if (! is_file($powerShell)) {
            self::markTestSkipped('Windows PowerShell is unavailable for the disposable sharing-violation fixture.');
        }
        $scriptPath = $this->tempRoot.DIRECTORY_SEPARATOR.'hold-exclusive-read-lock.ps1';
        $readyPath = $this->tempRoot.DIRECTORY_SEPARATOR.'exclusive-read-lock.ready';
        $releasePath = $this->tempRoot.DIRECTORY_SEPARATOR.'exclusive-read-lock.release';
        file_put_contents($scriptPath, <<<'POWERSHELL'
param([string]$Target, [string]$Ready, [string]$Release)
$handle = [System.IO.File]::Open($Target, [System.IO.FileMode]::Open, [System.IO.FileAccess]::Read, [System.IO.FileShare]::None)
[System.IO.File]::WriteAllText($Ready, 'ready')
try {
    while (-not (Test-Path -LiteralPath $Release)) { Start-Sleep -Milliseconds 25 }
} finally { $handle.Dispose() }
POWERSHELL
        );

        $pipes = [];
        $process = proc_open([
            $powerShell, '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', $scriptPath,
            $path, $readyPath, $releasePath,
        ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        for ($attempt = 0; $attempt < 120; $attempt++) {
            if (is_file($readyPath)) {
                return ['process' => $process, 'release_path' => $releasePath];
            }
            $status = proc_get_status($process);
            if (! $status['running']) {
                self::fail('The disposable sharing-violation process exited before acquiring its file handle.');
            }
            usleep(25_000);
        }

        file_put_contents($releasePath, 'release');
        proc_close($process);
        self::fail('The disposable sharing-violation process did not acquire its file handle in time.');
    }

    private function writeFixturePointer(string $filename, string $releaseRoot): string
    {
        $path = $this->tempRoot.DIRECTORY_SEPARATOR.$filename;
        $pointer = (object) [
            'release_id' => 'fixture-release-2026-01',
            'release_root' => realpath($releaseRoot),
            'schema_version' => 1,
        ];
        file_put_contents($path, MasterCoreReleaseIntegrityVerifier::canonicalJson($pointer));

        return $path;
    }

    private function lockedTrustSetEnvironment(string $pointerPath): array
    {
        return [
            'MASTER_CORE_RELEASE_ID' => 'fixture-release-2026-01',
            'MASTER_CORE_RELEASE_ACTIVE_POINTER_PATH' => $pointerPath,
            'MASTER_CORE_RELEASE_TRUST_SET_PATH' => $this->trustSetPath,
            'MASTER_CORE_RELEASE_TRUST_SET_VERSION' => 'fixture-trust-v1',
            'MASTER_CORE_RELEASE_TRUST_SET_SHA256' => $this->productionEnvironment['MASTER_CORE_RELEASE_TRUST_SET_SHA256'],
        ];
    }

    private function createDirectoryJunction(string $junction, string $target): bool
    {
        $powerShell = (getenv('SystemRoot') ?: 'C:\\Windows').'\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
        if (! is_file($powerShell)) {
            return false;
        }
        $scriptPath = $this->tempRoot.DIRECTORY_SEPARATOR.'create-disposable-junction.ps1';
        file_put_contents($scriptPath, <<<'POWERSHELL'
param([string]$LinkPath, [string]$TargetPath)
New-Item -ItemType Junction -Path $LinkPath -Target $TargetPath -ErrorAction Stop | Out-Null
POWERSHELL
        );
        $result = $this->runCommand([$powerShell, '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', $scriptPath, $junction, $target]);

        return $result['exit'] === 0 && is_string(realpath($junction));
    }

    /** @return array{exit: int, stdout: string, stderr: string} */
    private function runPhp(string $script, array $overrides = []): array
    {
        $environment = ['APP_ENV' => 'production'];
        foreach (['SystemRoot', 'PATH', 'TEMP', 'TMP', 'PHPRC'] as $name) {
            $value = getenv($name);
            if (is_string($value)) {
                $environment[$name] = $value;
            }
        }
        $environment = array_merge($environment, $overrides);

        $pipes = [];
        $process = proc_open([PHP_BINARY, $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return ['exit' => $exit, 'stdout' => $stdout === false ? '' : $stdout, 'stderr' => $stderr === false ? '' : $stderr];
    }

    private function findOpenSslExecutable(): ?string
    {
        $candidates = [dirname(PHP_BINARY).'\\..\\apache\\bin\\openssl.exe'];
        foreach (explode(PATH_SEPARATOR, getenv('PATH') ?: '') as $directory) {
            if ($directory !== '') {
                $candidates[] = rtrim($directory, DIRECTORY_SEPARATOR.'\\').DIRECTORY_SEPARATOR.'openssl.exe';
                $candidates[] = rtrim($directory, DIRECTORY_SEPARATOR.'\\').DIRECTORY_SEPARATOR.'openssl';
            }
        }
        $programFiles = getenv('ProgramFiles') ?: 'C:\\Program Files';
        $candidates[] = $programFiles.'\\Git\\usr\\bin\\openssl.exe';
        $candidates[] = dirname(PHP_BINARY).'\\openssl.exe';

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param list<string> $command
     * @return array{exit:int,stdout:string,stderr:string}
     */
    private function runCommand(array $command): array
    {
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        return [
            'exit' => proc_close($process),
            'stdout' => $stdout === false ? '' : $stdout,
            'stderr' => $stderr === false ? '' : $stderr,
        ];
    }

    private function manifestPath(): string
    {
        return $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'release-manifest.json';
    }

    private function withLocalDevelopmentEnvironment(callable $callback): void
    {
        $previousAppEnvironment = getenv('APP_ENV');
        $previousMode = getenv('MASTER_CORE_RELEASE_VERIFICATION_MODE');
        putenv('APP_ENV=local');
        putenv('MASTER_CORE_RELEASE_VERIFICATION_MODE=development');

        try {
            $callback();
        } finally {
            $this->restoreEnvironmentValue('APP_ENV', $previousAppEnvironment);
            $this->restoreEnvironmentValue('MASTER_CORE_RELEASE_VERIFICATION_MODE', $previousMode);
        }
    }

    private function restoreEnvironmentValue(string $name, string|false $value): void
    {
        putenv($value === false ? $name : $name.'='.$value);
    }

    private function artifactPath(): string
    {
        return $this->releaseRoot.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'application.php';
    }

    private static function opensslConfigPath(): ?string
    {
        $candidates = [];
        $configured = getenv('OPENSSL_CONF');
        if (is_string($configured) && $configured !== '') {
            $candidates[] = $configured;
        }
        $candidates[] = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'apache'.DIRECTORY_SEPARATOR.'conf'.DIRECTORY_SEPARATOR.'openssl.cnf';

        foreach ($candidates as $candidate) {
            $resolved = realpath($candidate);
            if ($resolved !== false && is_file($resolved)) {
                return $resolved;
            }
        }

        return null;
    }
}
