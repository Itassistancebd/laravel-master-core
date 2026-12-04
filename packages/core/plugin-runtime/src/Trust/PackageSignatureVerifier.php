<?php

namespace MasterCore\PluginRuntime\Trust;

use MasterCore\PluginRuntime\Contracts\PublisherTrustStore;
use Throwable;
use MasterCore\PluginRuntime\Support\DuplicateJsonKeyDetector;

/** Verifies data-only RSA/SHA-256 package signatures; never confers activation. */
final class PackageSignatureVerifier
{
    public const ALGORITHM = 'rsa-sha256-v1';
    public const SIDECAR = 'signature.json';

    public function __construct(private readonly PublisherTrustStore $trustStore) {}

    /** @param list<string> $files @return array{signature:string,publisher:string,publisher_id:?string,key_id:?string,reason:?string} */
    public function verify(string $packageRoot, string $identity, string $version, array $files): array
    {
        $sidecar = $packageRoot.DIRECTORY_SEPARATOR.self::SIDECAR;
        if (! in_array(self::SIDECAR, $files, true) || ! is_file($sidecar)) {
            return $this->result('missing', 'unknown', null, null, 'signature_missing');
        }
        try {
            $json = file_get_contents($sidecar);
            if (! is_string($json) || strlen($json) > 16384 || ! str_starts_with(ltrim($json), '{') || DuplicateJsonKeyDetector::containsDuplicateKeys($json)) {
                return $this->result('invalid', 'unknown', null, null, 'signature_malformed');
            }
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
            if (! is_array($data) || array_diff(array_keys($data), ['schema_version', 'algorithm', 'publisher_id', 'key_id', 'signature']) !== [] ||
                ($data['schema_version'] ?? null) !== 1 || ($data['algorithm'] ?? null) !== self::ALGORITHM ||
                ! is_string($data['publisher_id'] ?? null) || ! preg_match('/^[a-z0-9][a-z0-9._-]{1,127}$/D', $data['publisher_id']) ||
                ! is_string($data['key_id'] ?? null) || ! preg_match('/^[a-zA-Z0-9._-]{1,128}$/D', $data['key_id']) ||
                ! is_string($data['signature'] ?? null)) {
                return $this->result('invalid', 'unknown', is_string($data['publisher_id'] ?? null) ? $data['publisher_id'] : null, is_string($data['key_id'] ?? null) ? $data['key_id'] : null, 'signature_malformed_or_unsupported');
            }
            $signature = base64_decode($data['signature'], true);
            if (! is_string($signature) || $signature === '') {
                return $this->result('invalid', 'unknown', $data['publisher_id'], $data['key_id'], 'signature_malformed');
            }
            $payload = self::canonicalSigningPayload($packageRoot, $identity, $version, $files, $data['publisher_id'], $data['key_id']);
            $valid = false;
            try {
                $record = $this->trustStore->findKey($data['publisher_id'], $data['key_id']);
                if ($record === null) {
                    return $this->result('unverifiable', 'unknown', $data['publisher_id'], $data['key_id'], 'publisher_or_key_unknown');
                }
                $key = openssl_pkey_get_public($record->publicKeyPem);
                $keyDetails = $key === false ? false : openssl_pkey_get_details($key);
                if ($key === false || ! is_array($keyDetails) || ($keyDetails['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || ($keyDetails['bits'] ?? 0) < 2048 ||
                    $record->publisherId !== $data['publisher_id'] || $record->keyId !== $data['key_id'] ||
                    ! in_array($record->publisherStatus, ['active', 'revoked', 'compromised'], true) || ! in_array($record->keyStatus, ['active', 'revoked', 'compromised'], true)) {
                    return $this->result('invalid', 'untrusted', $data['publisher_id'], $data['key_id'], 'trust_record_invalid');
                }
                $valid = openssl_verify($payload, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
                if ($valid && ($record->publisherStatus !== 'active' || $record->keyStatus !== 'active')) {
                    return $this->result('valid', 'untrusted', $data['publisher_id'], $data['key_id'], 'publisher_or_key_revoked_or_compromised');
                }
            } catch (Throwable) {
                return $this->result('unverifiable', 'unavailable', $data['publisher_id'], $data['key_id'], 'trust_store_unavailable_or_corrupt');
            }
            return $this->result($valid ? 'valid' : 'invalid', $valid ? 'trusted' : 'untrusted', $data['publisher_id'], $data['key_id'], $valid ? null : 'signature_invalid');
        } catch (Throwable) {
            return $this->result('invalid', 'unknown', null, null, 'signature_malformed');
        }
    }

    /** @param list<string> $files */
    public static function canonicalSigningPayload(string $root, string $identity, string $version, array $files, string $publisherId, string $keyId): string
    {
        $canonicalRoot = realpath($root);
        if ($canonicalRoot === false || ! is_dir($canonicalRoot) || is_link($root)) {
            throw new \RuntimeException('Package root is not canonical.');
        }
        $entries = [];
        sort($files, SORT_STRING);
        if (count($files) !== count(array_unique($files))) {
            throw new \RuntimeException('Package file list is not unique.');
        }
        foreach ($files as $path) {
            if (! is_string($path) || $path === '' || str_contains($path, '\\') || str_contains($path, ':') || str_contains($path, "\0") || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) ||
                count(array_filter(explode('/', $path), static fn (string $segment): bool => $segment === '' || $segment === '.' || $segment === '..')) > 0) {
                throw new \RuntimeException('Package file path is not canonical.');
            }
            if ($path === self::SIDECAR) continue;
            $resolved = realpath($canonicalRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path));
            $prefix = rtrim($canonicalRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
            $contained = PHP_OS_FAMILY === 'Windows'
                ? str_starts_with(strtolower((string) $resolved), strtolower($prefix))
                : str_starts_with((string) $resolved, $prefix);
            if ($resolved === false || ! $contained || ! is_file($resolved)) {
                throw new \RuntimeException('Package file is missing or outside the package root.');
            }
            $current = $canonicalRoot;
            foreach (explode('/', $path) as $segment) {
                $current .= DIRECTORY_SEPARATOR.$segment;
                if (is_link($current)) throw new \RuntimeException('Package file path contains a symbolic link.');
            }
            $content = file_get_contents($resolved);
            if (! is_string($content)) throw new \RuntimeException('Package content unavailable.');
            $entries[] = ['path' => str_replace('\\', '/', $path), 'sha256' => hash('sha256', $content)];
        }
        return "MASTER-CORE-PLUGIN-SIGNATURE-V1\n".json_encode([
            'algorithm' => self::ALGORITHM,
            'publisher_id' => $publisherId,
            'key_id' => $keyId,
            'package_identity' => $identity,
            'version' => $version,
            'files' => $entries,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function result(string $signature, string $publisher, ?string $publisherId, ?string $keyId, ?string $reason): array
    {
        return ['signature' => $signature, 'publisher' => $publisher, 'publisher_id' => $publisherId, 'key_id' => $keyId, 'reason' => $reason];
    }
}
