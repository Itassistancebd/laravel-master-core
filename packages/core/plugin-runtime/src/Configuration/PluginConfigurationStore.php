<?php

namespace MasterCore\PluginRuntime\Configuration;

use Illuminate\Contracts\Encryption\Encrypter;
use RuntimeException;
use Throwable;

/** Core-owned, encrypted, file-backed configuration for data-only plugin packages. */
final readonly class PluginConfigurationStore
{
    public function __construct(
        private string $directory,
        private Encrypter $encrypter,
        private PluginConfigurationValidator $validator,
    ) {}

    /** @return array<string, mixed> */
    public function read(string $pluginId, array $schema): array
    {
        $this->assertSchema($schema);
        $this->assertDirectory();
        $path = $this->dataPath($pluginId);
        if (!is_file($path)) {
            if (is_link($path)) throw new RuntimeException('plugin_configuration_unavailable');
            return $this->validated($schema, [], false);
        }
        if (is_link($path) || filesize($path) === false || filesize($path) > 1048576) throw new RuntimeException('plugin_configuration_unavailable');

        try {
            $document = json_decode($this->encrypter->decryptString((string) file_get_contents($path)), true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new RuntimeException('plugin_configuration_unavailable');
        }
        if (!is_array($document) || ($document['schema_version'] ?? null) !== 1 || !is_array($document['data'] ?? null)) throw new RuntimeException('plugin_configuration_unavailable');

        return $this->validated($schema, $document['data'], true);
    }

    /**
     * Updates selected values under an exclusive lock. Audit must succeed after the
     * atomic file replacement; on audit failure the previous encrypted file is restored.
     *
     * @param array<string, mixed> $changes
     * @param callable(list<string>, array<string, mixed>): void $afterPersist
     * @return array{data:array<string, mixed>,changed_keys:list<string>}
     */
    public function update(string $pluginId, array $schema, array $changes, callable $afterPersist): array
    {
        $this->assertSchema($schema);
        $this->assertDirectory();
        $path = $this->dataPath($pluginId);
        $lockPath = $this->directory.DIRECTORY_SEPARATOR.'.'.hash('sha256', $pluginId).'.lock';
        if (is_link($lockPath)) throw new RuntimeException('plugin_configuration_unavailable');
        $lock = fopen($lockPath, 'c+b');
        if ($lock === false || !flock($lock, LOCK_EX)) throw new RuntimeException('plugin_configuration_unavailable');

        try {
            $oldBytes = null;
            if (is_file($path)) {
                if (is_link($path) || filesize($path) === false || filesize($path) > 1048576) throw new RuntimeException('plugin_configuration_unavailable');
                $oldBytes = file_get_contents($path);
                if (!is_string($oldBytes)) throw new RuntimeException('plugin_configuration_unavailable');
                $oldData = $this->read($pluginId, $schema);
            } else {
                if (is_link($path)) throw new RuntimeException('plugin_configuration_unavailable');
                $oldData = $this->validated($schema, [], false);
            }

            $validated = $this->validator->validate($schema, array_replace($oldData, $changes));
            if (!$validated['valid']) {
                throw new PluginConfigurationValidationException($validated['errors']);
            }
            $newData = $validated['data'];
            $changed = [];
            foreach ($schema as $key => $_definition) {
                if (array_key_exists($key, $newData) && (!array_key_exists($key, $oldData) || $oldData[$key] !== $newData[$key])) $changed[] = $key;
            }
            if ($changed === []) return ['data' => $newData, 'changed_keys' => []];

            $this->replace($path, $this->encrypter->encryptString(json_encode(['schema_version' => 1, 'data' => $newData], JSON_THROW_ON_ERROR)));
            try {
                $afterPersist($changed, $newData);
            } catch (Throwable) {
                if ($oldBytes === null) {
                    if (is_file($path) && !unlink($path)) throw new RuntimeException('plugin_configuration_restore_failed');
                } else {
                    $this->replace($path, $oldBytes);
                }
                throw new RuntimeException('plugin_configuration_audit_unavailable');
            }

            return ['data' => $newData, 'changed_keys' => $changed];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function assertDirectory(): void
    {
        if (is_link($this->directory)) throw new RuntimeException('plugin_configuration_unavailable');
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) throw new RuntimeException('plugin_configuration_unavailable');
        $real = realpath($this->directory);
        if ($real === false || is_link($this->directory) || !is_dir($real)) throw new RuntimeException('plugin_configuration_unavailable');
        @chmod($real, 0700);
    }

    private function dataPath(string $pluginId): string
    {
        if (!preg_match('/^[a-z0-9]+(?:\.[a-z0-9-]+)*$/D', $pluginId)) throw new RuntimeException('plugin_configuration_unavailable');
        return $this->directory.DIRECTORY_SEPARATOR.hash('sha256', $pluginId).'.enc';
    }

    private function replace(string $path, string $bytes): void
    {
        $temporary = $path.'.tmp-'.bin2hex(random_bytes(8));
        if (file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes)) {
            if (is_file($temporary)) unlink($temporary);
            throw new RuntimeException('plugin_configuration_unavailable');
        }
        @chmod($temporary, 0600);
        if (!rename($temporary, $path)) {
            if (is_file($temporary)) unlink($temporary);
            throw new RuntimeException('plugin_configuration_unavailable');
        }
        @chmod($path, 0600);
    }

    private function assertSchema(array $schema): void
    {
        if ($schema === [] || $this->validator->validateSchema($schema) !== []) throw new RuntimeException('plugin_configuration_schema_unavailable');
    }

    /** @return array<string, mixed> */
    private function validated(array $schema, array $data, bool $enforceRequired): array
    {
        $result = $this->validator->validate($schema, $data, $enforceRequired);
        if (!$result['valid']) throw new RuntimeException('plugin_configuration_unavailable');
        return $result['data'];
    }
}
