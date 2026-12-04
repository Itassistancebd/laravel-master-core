<?php

namespace MasterCore\PluginRuntime\Installation;

/** Read-only projection of the installer JSON inventory. */
final readonly class PluginInstallationInventory
{
    public function __construct(private string $path) {}

    /** @return list<array{plugin_id:string,identity:string,version:string,sha256:string,publisher_id:string,installation_status:string,activation_status:string,activated:false}>|null */
    public function all(): ?array
    {
        $state = $this->read();
        if ($state === null) return null;

        $items = [];
        foreach ($state['packages'] as $identity => $versions) {
            if (!is_string($identity) || !is_array($versions)) return null;
            foreach ($versions as $version => $record) {
                if (!is_string($version) || !is_array($record) ||
                    !is_string($record['plugin_id'] ?? null) ||
                    !is_string($record['sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $record['sha256']) ||
                    !is_string($record['publisher_id'] ?? null) ||
                    ($record['version'] ?? null) !== $version ||
                    ($record['state'] ?? null) !== PluginInstallationState::Installed->value ||
                    ($record['activated'] ?? null) !== false) {
                    return null;
                }
                $items[] = [
                    'plugin_id' => $record['plugin_id'],
                    'identity' => $identity,
                    'version' => $version,
                    'sha256' => $record['sha256'],
                    'publisher_id' => $record['publisher_id'],
                    'installation_status' => 'installed',
                    'activation_status' => 'disabled',
                    'activated' => false,
                ];
            }
        }

        usort($items, static fn (array $left, array $right): int => [$left['plugin_id'], $left['version']] <=> [$right['plugin_id'], $right['version']]);

        return $items;
    }

    public function status(string $pluginId, string $identity, string $version): string
    {
        if (!is_file($this->path)) return is_link($this->path) ? 'unavailable' : 'not_installed';
        $state = $this->read();
        if ($state === null) return 'unavailable';
        $record=$state['packages'][$identity][$version]??null;
        if (!is_array($record)||($record['state']??null)!==PluginInstallationState::Installed->value) return 'not_installed';
        return ($record['plugin_id']??null)===$pluginId && ($record['activated']??null)===false ? 'installed' : 'unavailable';
    }

    /** @return array{schema_version:int,packages:array}|null */
    private function read(): ?array
    {
        if (!is_file($this->path)) return is_link($this->path) ? null : ['schema_version' => 1, 'packages' => []];
        if (is_link($this->path)) return null;
        try { $state=json_decode((string)file_get_contents($this->path),true,32,JSON_THROW_ON_ERROR); }
        catch (\Throwable) { return null; }
        if (!is_array($state)||($state['schema_version']??null)!==1||!is_array($state['packages']??null)) return null;
        return $state;
    }
}
