<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Contracts\PublisherTrustStore;
use MasterCore\PluginRuntime\Data\PackageAuthenticity;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\PluginManifest;
use MasterCore\PluginRuntime\Trust\PackageSignatureVerifier;
use MasterCore\PluginRuntime\Trust\PublisherKeyRecord;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class PackageSignatureVerifierTest extends TestCase
{
    private string $root;
    private string $privateKey = '';
    private string $publicKey;
    private string $rotatedPrivateKey = '';
    private string $rotatedPublicKey;
    private array $files = ['plugin.json', 'resources/data.json', PackageSignatureVerifier::SIDECAR];

    protected function setUp(): void
    {
        if (! extension_loaded('openssl')) self::markTestSkipped('OpenSSL extension unavailable.');
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'plugin-signature-'.bin2hex(random_bytes(8));
        mkdir($this->root.DIRECTORY_SEPARATOR.'resources', 0777, true);
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'plugin.json', '{"id":"com.acme.crm","version":"1.2.0"}');
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'data.json', '{"hello":"world"}');
        $opensslConfig = getenv('OPENSSL_CONF') ?: dirname(PHP_BINARY, 2).DIRECTORY_SEPARATOR.'apache'.DIRECTORY_SEPARATOR.'conf'.DIRECTORY_SEPARATOR.'openssl.cnf';
        if (! is_file($opensslConfig)) $opensslConfig = null;
        putenv('OPENSSL_CONF='.$opensslConfig);
        $keyOptions = ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];
        if ($opensslConfig !== null) $keyOptions['config'] = $opensslConfig;
        $key = openssl_pkey_new($keyOptions);
        self::assertNotFalse($key);
        self::assertTrue(openssl_pkey_export($key, $this->privateKey, null, ['config' => $opensslConfig]));
        $details = openssl_pkey_get_details($key);
        $this->publicKey = $details['key'];
        $rotatedKey = openssl_pkey_new($keyOptions);
        self::assertNotFalse($rotatedKey);
        self::assertTrue(openssl_pkey_export($rotatedKey, $this->rotatedPrivateKey, null, ['config' => $opensslConfig]));
        $this->rotatedPublicKey = openssl_pkey_get_details($rotatedKey)['key'];
    }

    protected function tearDown(): void
    {
        putenv('OPENSSL_CONF');
        if (! isset($this->root) || ! is_dir($this->root)) return;
        $target = realpath($this->root);
        self::assertNotFalse($target);
        self::assertSame(0, strpos($target, realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR));
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            /** @var SplFileInfo $entry */
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($target);
    }

    public function test_trusted_valid_signature_and_all_bound_content_are_verified(): void
    {
        $verifier = new PackageSignatureVerifier($this->store());
        $this->writeSignature($verifier);
        self::assertFalse(\MasterCore\PluginRuntime\Support\DuplicateJsonKeyDetector::containsDuplicateKeys((string) file_get_contents($this->root.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR)), (string) file_get_contents($this->root.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR));
        $sidecarData = json_decode((string) file_get_contents($this->root.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR), true);
        self::assertSame(PackageSignatureVerifier::ALGORITHM, $sidecarData['algorithm'], json_encode($sidecarData));
        self::assertNotFalse(base64_decode($sidecarData['signature'], true), json_encode($sidecarData));
        $verified = $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files);
        self::assertSame('trusted', $verified['publisher'], json_encode($verified));
        self::assertSame('invalid', $verifier->verify($this->root, 'com.other/master-core-plugin-crm', '1.2.0', $this->files)['signature']);
        self::assertSame('invalid', $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '2.0.0', $this->files)['signature']);
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'plugin.json', 'tampered');
        self::assertSame('invalid', $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['signature']);
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'plugin.json', '{"id":"com.acme.crm","version":"1.2.0"}');
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'data.json', 'tampered');
        self::assertSame('invalid', $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['signature']);
    }

    public function test_missing_unknown_revoked_and_malformed_signature_fail_closed(): void
    {
        $unknown = new PackageSignatureVerifier(new class implements PublisherTrustStore {
            public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord { return null; }
        });
        $this->writeSignature($unknown);
        self::assertSame('unverifiable', $unknown->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['signature']);
        self::assertSame('unknown', $unknown->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['publisher']);
        $verifier = new PackageSignatureVerifier($this->store('revoked'));
        $this->writeSignature($verifier);
        self::assertSame('untrusted', $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['publisher']);
        file_put_contents($this->root.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR, '{bad');
        self::assertSame('invalid', $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['signature']);
        file_put_contents($this->root.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR, json_encode([
            'schema_version' => 1, 'algorithm' => 'unsupported', 'publisher_id' => 'acme-publisher', 'key_id' => 'key-1', 'signature' => 'AA==',
        ], JSON_THROW_ON_ERROR));
        self::assertSame('invalid', $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['signature']);
        $unavailable = new PackageSignatureVerifier(new \MasterCore\PluginRuntime\Trust\UnavailablePublisherTrustStore);
        $this->writeSignature($unavailable);
        self::assertSame('unavailable', $unavailable->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['publisher']);
        unlink($this->root.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR);
        self::assertSame('missing', $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['signature']);
    }

    public function test_key_rotation_uses_the_new_key_id_and_does_not_trust_the_revoked_key(): void
    {
        $rotatedStore = new class($this->rotatedPublicKey) implements PublisherTrustStore {
            public function __construct(private string $pem) {}
            public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord
            {
                return $keyId === 'key-2' ? new PublisherKeyRecord('acme-publisher', 'key-2', $this->pem) : null;
            }
        };
        $verifier = new PackageSignatureVerifier($rotatedStore);
        $this->writeSignature($verifier, 'key-2', $this->rotatedPrivateKey);
        self::assertSame('trusted', $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['publisher']);
        $revokedStore = new class($this->publicKey) implements PublisherTrustStore {
            public function __construct(private string $pem) {}
            public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord
            {
                return new PublisherKeyRecord('acme-publisher', 'key-1', $this->pem, 'active', 'revoked');
            }
        };
        $this->writeSignature(new PackageSignatureVerifier($revokedStore));
        $oldKey = (new PackageSignatureVerifier($revokedStore))->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files);
        self::assertSame('valid', $oldKey['signature']);
        self::assertSame('untrusted', $oldKey['publisher']);
    }

    public function test_revoked_publisher_signature_can_be_valid_but_never_activates(): void
    {
        $revokedPublisher = new class($this->publicKey) implements PublisherTrustStore {
            public function __construct(private string $pem) {}
            public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord
            {
                return new PublisherKeyRecord('acme-publisher', 'key-1', $this->pem, 'revoked', 'active');
            }
        };
        $verifier = new PackageSignatureVerifier($revokedPublisher);
        $this->writeSignature($verifier);
        $result = $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files);
        self::assertSame('valid', $result['signature']);
        self::assertSame('untrusted', $result['publisher']);

        $descriptor = new PluginDescriptor(
            new PluginManifest(1, 'com.acme.crm', 'CRM', null, '1.2.0', '^1.0', ['composer' => [], 'plugins' => []], [], ['files' => []], null),
            'com.acme/master-core-plugin-crm', '1.2.0', $this->root, hash('sha256', 'manifest'), [],
            new PackageAuthenticity(signature: 'valid', publisherIdentified: 'yes', publisherId: 'acme-publisher', keyId: 'key-1', publisherTrust: 'trusted', futureActivationEligibility: 'trust_verified_pending_other_gates'),
        );
        self::assertSame('inactive', $descriptor->status);
        self::assertSame('trust_verified_pending_other_gates', $descriptor->authenticity->futureActivationEligibility);
    }

    public function test_modified_signature_and_corrupt_or_compromised_trust_records_fail_closed(): void
    {
        $verifier = new PackageSignatureVerifier($this->store());
        $this->writeSignature($verifier);
        $sidecarPath = $this->root.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR;
        $sidecar = json_decode((string) file_get_contents($sidecarPath), true, 16, JSON_THROW_ON_ERROR);
        $sidecar['signature'] = ($sidecar['signature'][0] === 'A' ? 'B' : 'A').substr($sidecar['signature'], 1);
        file_put_contents($sidecarPath, json_encode($sidecar, JSON_THROW_ON_ERROR));
        self::assertSame('invalid', $verifier->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['signature']);

        $corruptStore = new class implements PublisherTrustStore {
            public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord
            {
                return new PublisherKeyRecord('some-other-publisher', $keyId, 'not-a-public-key');
            }
        };
        $this->writeSignature($verifier);
        self::assertSame('invalid', (new PackageSignatureVerifier($corruptStore))->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files)['signature']);

        $compromisedStore = new class($this->publicKey) implements PublisherTrustStore {
            public function __construct(private string $pem) {}
            public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord
            {
                return new PublisherKeyRecord('acme-publisher', 'key-1', $this->pem, 'compromised', 'active');
            }
        };
        $this->writeSignature($verifier);
        $compromised = (new PackageSignatureVerifier($compromisedStore))->verify($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files);
        self::assertSame('valid', $compromised['signature']);
        self::assertSame('untrusted', $compromised['publisher']);
    }

    public function test_signing_canonicalization_rejects_traversal_and_noncanonical_paths(): void
    {
        $this->expectException(\RuntimeException::class);
        PackageSignatureVerifier::canonicalSigningPayload($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', ['../outside.json'], 'acme-publisher', 'key-1');
    }

    private function store(string $keyStatus = 'active'): PublisherTrustStore
    {
        return new class($this->publicKey, $keyStatus) implements PublisherTrustStore {
            public function __construct(private string $pem, private string $status) {}
            public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord
            {
                return new PublisherKeyRecord('acme-publisher', 'key-1', $this->pem, 'active', $this->status);
            }
        };
    }

    private function writeSignature(PackageSignatureVerifier $verifier, string $keyId = 'key-1', ?string $privateKey = null): void
    {
        $publisher = 'acme-publisher';
        $payload = PackageSignatureVerifier::canonicalSigningPayload($this->root, 'com.acme/master-core-plugin-crm', '1.2.0', $this->files, $publisher, $keyId);
        self::assertTrue(openssl_sign($payload, $signature, $privateKey ?? $this->privateKey, OPENSSL_ALGO_SHA256));
        file_put_contents($this->root.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR, json_encode([
            'schema_version' => 1, 'algorithm' => PackageSignatureVerifier::ALGORITHM, 'publisher_id' => $publisher,
            'key_id' => $keyId, 'signature' => base64_encode($signature),
        ], JSON_THROW_ON_ERROR));
    }
}
