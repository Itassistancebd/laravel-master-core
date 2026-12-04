<?php

namespace MasterCore\PluginRuntime\Tests\Fixtures;

use MasterCore\PluginRuntime\Contracts\PublisherTrustStore;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Dependencies\PluginDependencyResolver;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use MasterCore\PluginRuntime\Trust\PackageSignatureVerifier;
use MasterCore\PluginRuntime\Trust\PublisherKeyRecord;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class PublicationPackageFixture
{
    public const IDENTITY = 'com.example/master-core-plugin-demo';

    public const PLUGIN_ID = 'com.example.demo';

    public const VERSION = '1.0.0';

    public string $root;

    private string $privateKey;

    private string $publicKey;

    public function __construct()
    {
        if (! extension_loaded('openssl')) {
            throw new \RuntimeException('OpenSSL is required by this test fixture.');
        }

        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'plugin-pub-fixture-'.bin2hex(random_bytes(8));
        mkdir($this->root.DIRECTORY_SEPARATOR.'resources', 0700, true);
        $opensslConfig = getenv('OPENSSL_CONF') ?: dirname(PHP_BINARY, 2).DIRECTORY_SEPARATOR.'apache'.DIRECTORY_SEPARATOR.'conf'.DIRECTORY_SEPARATOR.'openssl.cnf';
        if (! is_file($opensslConfig)) {
            $opensslConfig = null;
        }
        if ($opensslConfig !== null) {
            putenv('OPENSSL_CONF='.$opensslConfig);
        }

        $options = ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];
        if ($opensslConfig !== null) {
            $options['config'] = $opensslConfig;
        }
        $key = openssl_pkey_new($options);
        $privateKey = '';
        if ($key === false || ! openssl_pkey_export($key, $privateKey, null, $opensslConfig !== null ? ['config' => $opensslConfig] : [])) {
            throw new \RuntimeException('Could not create isolated signing fixture.');
        }
        $this->privateKey = $privateKey;
        $this->publicKey = (string) (openssl_pkey_get_details($key)['key'] ?? '');
        $this->writePackage('^1.0');
    }

    public function descriptor(
        string $coreApi = '^1.0',
        array $dependencies = ['composer' => [], 'plugins' => []],
        string $publisherStatus = 'active',
        string $keyStatus = 'active',
        bool $trustUnavailable = false,
        bool $tamperSignature = false,
    ): PluginDescriptor {
        $this->writePackage($coreApi, $dependencies);
        if ($tamperSignature) {
            $sidecar = $this->root.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR;
            $data = json_decode((string) file_get_contents($sidecar), true, 16, JSON_THROW_ON_ERROR);
            $data['signature'] = base64_encode('not-a-valid-signature');
            file_put_contents($sidecar, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }

        $trustStore = new class($this->publicKey, $publisherStatus, $keyStatus, $trustUnavailable) implements PublisherTrustStore {
            public function __construct(
                private string $pem,
                private string $publisherStatus,
                private string $keyStatus,
                private bool $unavailable,
            ) {}

            public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord
            {
                if ($this->unavailable) {
                    throw new \RuntimeException('Fixture trust store unavailable.');
                }
                return new PublisherKeyRecord('test-publisher', 'test-key', $this->pem, $this->publisherStatus, $this->keyStatus);
            }
        };
        $verifier = new PackageSignatureVerifier($trustStore);
        $hasher = new CanonicalPackageContentHasher;
        $files = $hasher->listFiles($this->root);
        $json = (string) file_get_contents($this->root.DIRECTORY_SEPARATOR.'plugin.json');
        $verified = $verifier->verify($this->root, self::IDENTITY, self::VERSION, $files);
        $descriptor = (new PluginManifestValidator)->validateForCatalog($json, self::IDENTITY, self::VERSION, $this->root, $files, $verified);

        return (new PluginDependencyResolver)->assess([$descriptor])[0];
    }

    public function signatureVerifier(
        string $publisherStatus = 'active',
        string $keyStatus = 'active',
        bool $unavailable = false,
    ): PackageSignatureVerifier {
        $store = new class($this->publicKey, $publisherStatus, $keyStatus, $unavailable) implements PublisherTrustStore {
            public function __construct(private string $pem, private string $publisherStatus, private string $keyStatus, private bool $unavailable) {}
            public function findKey(string $publisherId, string $keyId): ?PublisherKeyRecord
            {
                if ($this->unavailable) {
                    throw new \RuntimeException('Fixture trust store unavailable.');
                }
                return new PublisherKeyRecord('test-publisher', 'test-key', $this->pem, $this->publisherStatus, $this->keyStatus);
            }
        };

        return new PackageSignatureVerifier($store);
    }

    public function clean(): void
    {
        if (! is_dir($this->root)) {
            return;
        }
        $target = realpath($this->root);
        $temp = realpath(sys_get_temp_dir());
        if ($target === false || $temp === false || ! str_starts_with($target, $temp.DIRECTORY_SEPARATOR)
            || ! str_starts_with(basename($target), 'plugin-pub-fixture-')) {
            throw new \RuntimeException('Refusing to remove a path outside this test fixture.');
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            /** @var SplFileInfo $entry */
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($target);
    }

    private function writePackage(string $coreApi, array $dependencies = ['composer' => [], 'plugins' => []]): void
    {
        $manifest = [
            'schema_version' => 1,
            'id' => self::PLUGIN_ID,
            'name' => 'Demo Plugin',
            'version' => self::VERSION,
            'core_api' => $coreApi,
            'dependencies' => $dependencies,
            'permissions' => [
                'com.example.demo.view' => ['group' => 'Demo', 'description' => 'View demo records'],
            ],
            'resources' => ['files' => []],
        ];
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'plugin.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'readme.txt', 'fixture content');
        $this->sign();
    }

    private function sign(): void
    {
        $files = (new CanonicalPackageContentHasher)->listFiles($this->root);
        $payload = PackageSignatureVerifier::canonicalSigningPayload($this->root, self::IDENTITY, self::VERSION, $files, 'test-publisher', 'test-key');
        if (! openssl_sign($payload, $signature, $this->privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Could not sign isolated package fixture.');
        }
        file_put_contents($this->root.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR, json_encode([
            'schema_version' => 1,
            'algorithm' => PackageSignatureVerifier::ALGORITHM,
            'publisher_id' => 'test-publisher',
            'key_id' => 'test-key',
            'signature' => base64_encode($signature),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
