<?php

namespace MasterCore\PluginRuntime\Installation;

use MasterCore\PluginRuntime\Exceptions\PluginValidationException;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use MasterCore\PluginRuntime\Trust\PackageSignatureVerifier;
use Throwable;

/** File-backed data-only installer. It never loads package code or changes Composer state. */
final class DataOnlyPluginInstaller
{
    private const MAX_BYTES = 10485760;
    private const MAX_FILES = 256;

    private readonly CanonicalPackageContentHasher $contentHasher;

    public function __construct(
        private readonly PluginManifestValidator $validator,
        private readonly PackageSignatureVerifier $signatureVerifier,
        private readonly string $store,
        private readonly string $inventory,
        private readonly string $installedJson,
        private readonly string $vendorDirectory,
        ?CanonicalPackageContentHasher $contentHasher = null,
    ) {
        $this->contentHasher = $contentHasher ?? new CanonicalPackageContentHasher;
    }

    public function install(string $source, string $identity, string $version): PluginInstallationResult
    {
        $stage = null;
        $operationLock = null;
        $published = false;
        try {
            $this->assertRoot($this->store, true);
            $this->assertRoot(dirname($this->inventory), true);
            if ($this->within($this->store, dirname($this->inventory)) || $this->within(dirname($this->inventory), $this->store)) throw new PluginValidationException('storage_path_invalid');
            $operationLock = fopen(dirname($this->inventory).DIRECTORY_SEPARATOR.'.plugin-installation.lock', 'c');
            if ($operationLock === false || ! flock($operationLock, LOCK_EX)) throw new \RuntimeException('installation_lock_failed');
            $sourceRoot = realpath($source);
            if ($sourceRoot === false || ! is_dir($sourceRoot) || is_link($source) || $this->within($sourceRoot, $this->store) || $this->within($this->store, $sourceRoot)) {
                return new PluginInstallationResult(PluginInstallationState::ValidationFailed, $identity, $version, 'package_path_invalid');
            }
            if (! preg_match('~^[a-z0-9]+(?:\.[a-z0-9]+)*/master-core-plugin-[a-z0-9]+(?:-[a-z0-9]+)*$~D', $identity) || ! \MasterCore\PluginRuntime\Manifest\VersionConstraint::isVersion($version)) {
                return new PluginInstallationResult(PluginInstallationState::ValidationFailed, $identity, $version, 'package_identity_invalid');
            }
            $stage = $this->store.DIRECTORY_SEPARATOR.'.incoming-'.bin2hex(random_bytes(12));
            if (! mkdir($stage, 0700)) throw new \RuntimeException('stage_create_failed');
            $this->copyTree($sourceRoot, $stage);
            $files = $this->contentHasher->listFiles($stage);
            $descriptor = $this->validator->validate((string) file_get_contents($stage.DIRECTORY_SEPARATOR.'plugin.json'), $identity, $version, $stage, $files, $this->signatureVerifier->verify($stage, $identity, $version, $files));
            $auth = $descriptor->authenticity;
            if ($auth->signature === 'unverifiable' && in_array($auth->publisherTrust, ['unknown', 'unavailable'], true)) return new PluginInstallationResult(PluginInstallationState::TrustPending, $identity, $version, $auth->reason ?? 'publisher_trust_unavailable');
            if ($auth->signature !== 'valid') return new PluginInstallationResult(PluginInstallationState::ValidationFailed, $identity, $version, $auth->reason ?? 'signature_invalid');
            if ($auth->publisherTrust === 'unknown' || $auth->publisherTrust === 'unavailable') return new PluginInstallationResult(PluginInstallationState::TrustPending, $identity, $version, $auth->reason ?? 'publisher_trust_unavailable');
            if ($auth->publisherTrust !== 'trusted') return new PluginInstallationResult(PluginInstallationState::ValidationFailed, $identity, $version, $auth->reason ?? 'publisher_untrusted');
            $this->assertDependencies($descriptor->manifest->dependencies);
            $hash = $this->contentHasher->hash($stage);
            $target = $this->store.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $identity).DIRECTORY_SEPARATOR.$version;
            $this->assertNoSymlinkPath($this->store, str_replace('/', DIRECTORY_SEPARATOR, $identity).DIRECTORY_SEPARATOR.$version);
            $this->assertNoVersionConflict($identity, $version);
            if (file_exists($target) && ! is_dir($target)) throw new PluginValidationException('package_structure_invalid');
            if (is_dir($target)) {
                $existing = $this->contentHasher->hash($target);
                if (hash_equals($existing, $hash)) {
                    $existingRecord = $this->readInventory()['packages'][$identity][$version] ?? null;
                    if (is_array($existingRecord) && (
                        ! hash_equals((string) ($existingRecord['sha256'] ?? ''), $existing) ||
                        ($existingRecord['plugin_id'] ?? null) !== $descriptor->manifest->id ||
                        ($existingRecord['version'] ?? null) !== $version ||
                        ($existingRecord['publisher_id'] ?? null) !== $auth->publisherId
                    )) return new PluginInstallationResult(PluginInstallationState::InstallationFailed, $identity, $version, 'installation_inventory_content_mismatch');
                    $this->writeInventory($identity, $version, $descriptor->manifest->id, $hash, (string) $auth->publisherId);
                    return new PluginInstallationResult(
                        PluginInstallationState::Installed,
                        $identity,
                        $version,
                        null,
                        true,
                        false,
                        is_array($existingRecord)
                            ? PluginInstallationRecoveryStatus::NotRequired
                            : PluginInstallationRecoveryStatus::Recovered,
                    );
                }
                return new PluginInstallationResult(PluginInstallationState::InstallationFailed, $identity, $version, 'duplicate_version_conflict');
            }
            if (! mkdir(dirname($target), 0700, true) && ! is_dir(dirname($target))) throw new \RuntimeException('target_create_failed');
            if (! rename($stage, $target)) throw new \RuntimeException('atomic_publish_failed');
            $published = true;
            $stage = null;
            $this->writeInventory($identity, $version, $descriptor->manifest->id, $hash, (string) $auth->publisherId);
            return new PluginInstallationResult(PluginInstallationState::Installed, $identity, $version);
        } catch (PluginValidationException $e) {
            if ($published) {
                return new PluginInstallationResult(
                    PluginInstallationState::RecoveryRequired,
                    $identity,
                    $version,
                    'installation_inventory_write_failed',
                    false,
                    false,
                    PluginInstallationRecoveryStatus::Required,
                );
            }

            return new PluginInstallationResult(PluginInstallationState::ValidationFailed, $identity, $version, $e->getMessage());
        } catch (Throwable) {
            if ($published) {
                return new PluginInstallationResult(
                    PluginInstallationState::RecoveryRequired,
                    $identity,
                    $version,
                    'installation_inventory_write_failed',
                    false,
                    false,
                    PluginInstallationRecoveryStatus::Required,
                );
            }

            return new PluginInstallationResult(PluginInstallationState::InstallationFailed, $identity, $version, 'installation_failed');
        } finally {
            if ($stage !== null && is_dir($stage)) $this->removeTree($stage);
            if (is_resource($operationLock)) { flock($operationLock, LOCK_UN); fclose($operationLock); }
        }
    }

    private function assertDependencies(array $dependencies): void
    {
        $vendorRoot = realpath($this->vendorDirectory);
        $metadataReal = realpath($this->installedJson);
        if ($vendorRoot === false || $metadataReal === false || is_link($this->installedJson) || ! is_file($metadataReal) || ! $this->isWithinPath($metadataReal, $vendorRoot.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json')) throw new PluginValidationException('package_metadata_invalid');
        $installed = json_decode((string) file_get_contents($metadataReal), true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($installed) || ! is_array($installed['packages'] ?? null)) throw new PluginValidationException('package_metadata_invalid');
        $versions = [];
        foreach (($installed['packages'] ?? []) as $package) if (is_array($package) && is_string($package['name'] ?? null) && is_string($package['version'] ?? null)) $versions[$package['name']] = $package['version'];
        foreach ($dependencies['composer'] as $name => $constraint) {
            $version = $versions[$name] ?? null;
            if ($version === null) throw new PluginValidationException('dependency_missing');
            if (! \MasterCore\PluginRuntime\Manifest\VersionConstraint::satisfies(ltrim($version, 'v'), $constraint)) throw new PluginValidationException('dependency_incompatible');
        }
        $inventory = $this->readInventory();
        foreach ($dependencies['plugins'] as $pluginId => $constraint) {
            $found = null;
            foreach (($inventory['packages'] ?? []) as $versions) foreach ($versions as $record) if (($record['plugin_id'] ?? null) === $pluginId && ($record['state'] ?? null) === PluginInstallationState::Installed->value) $found = $record['version'] ?? null;
            if (! is_string($found)) throw new PluginValidationException('dependency_missing');
            if (! \MasterCore\PluginRuntime\Manifest\VersionConstraint::satisfies($found, $constraint)) throw new PluginValidationException('dependency_incompatible');
        }
    }

    private function assertNoVersionConflict(string $identity, string $version): void
    {
        $state = $this->readInventory();
        foreach (($state['packages'][$identity] ?? []) as $installedVersion => $record) {
            if ($installedVersion !== $version) throw new PluginValidationException('installed_version_conflict');
            if (($record['state'] ?? null) !== PluginInstallationState::Installed->value || ($record['activated'] ?? null) !== false) throw new PluginValidationException('installation_inventory_invalid');
        }
    }

    private function readInventory(): array
    {
        if (! file_exists($this->inventory) && ! is_link($this->inventory)) return ['schema_version' => 1, 'packages' => []];
        if (is_link($this->inventory) || ! is_file($this->inventory)) throw new PluginValidationException('installation_inventory_invalid');
        try { $state = json_decode((string) file_get_contents($this->inventory), true, 32, JSON_THROW_ON_ERROR); }
        catch (Throwable) { throw new PluginValidationException('installation_inventory_invalid'); }
        if (! is_array($state) || ($state['schema_version'] ?? null) !== 1 || ! is_array($state['packages'] ?? null)) throw new PluginValidationException('installation_inventory_invalid');
        return $state;
    }

    private function writeInventory(string $identity, string $version, string $pluginId, string $hash, string $publisher): void
    {
        $dir = dirname($this->inventory); $this->assertRoot($dir, true);
        $lock = @fopen($this->inventory.'.lock', 'c'); if ($lock === false || ! flock($lock, LOCK_EX)) throw new \RuntimeException('inventory_lock_failed');
        try {
            $state = $this->readInventory();
            $state['packages'][$identity][$version] = ['plugin_id' => $pluginId, 'version' => $version, 'sha256' => $hash, 'publisher_id' => $publisher, 'state' => PluginInstallationState::Installed->value, 'activated' => false];
            $temp = $this->inventory.'.tmp-'.bin2hex(random_bytes(8));
            if (file_put_contents($temp, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), LOCK_EX) === false || ! rename($temp, $this->inventory)) throw new \RuntimeException('inventory_write_failed');
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    private function copyTree(string $source, string $target): void
    {
        $sourceRoot=realpath($source);
        if ($sourceRoot===false || !is_dir($sourceRoot) || is_link($source)) throw new PluginValidationException('package_path_invalid');
        $count = 0; $bytes = 0; $directoryCount = 0;
        $walk = function (string $from, string $to, int $depth, string $relative = '') use (&$walk, &$count, &$bytes, &$directoryCount, $sourceRoot): void {
            if ($depth > 8) throw new PluginValidationException('package_content_limit_exceeded');
            foreach (scandir($from) ?: [] as $name) {
                if ($name === '.' || $name === '..') continue;
                if ($name === '' || strlen($name)>255 || str_starts_with($name, '.')) throw new PluginValidationException('package_path_invalid');
                if (str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, ':')) throw new PluginValidationException('package_path_invalid');
                $input = $from.DIRECTORY_SEPARATOR.$name; $output = $to.DIRECTORY_SEPARATOR.$name;
                $child = $relative === '' ? $name : $relative.'/'.$name;
                if (is_link($input)) throw new PluginValidationException('package_symlink_forbidden');
                if (is_dir($input)) { if (($relative === '' && ! in_array($name,['resources','config'],true)) || ++$directoryCount>256 || ! mkdir($output, 0700)) throw new PluginValidationException('package_structure_invalid'); $walk($input, $output, $depth + 1, $child); continue; }
                if (! is_file($input) || ++$count > self::MAX_FILES) throw new PluginValidationException('package_content_limit_exceeded');
                $extension = strtolower(pathinfo($name,PATHINFO_EXTENSION));
                if (($relative === '' && ! in_array($name,['plugin.json',PackageSignatureVerifier::SIDECAR],true)) || in_array(strtolower($name),['composer.json','package.json'],true) || ! in_array($extension,['json','md','txt','png','jpg','jpeg','webp'],true)) throw new PluginValidationException('package_executable_metadata_forbidden');
                $size = filesize($input); $bytes += $size === false ? self::MAX_BYTES + 1 : $size;
                if ($bytes > self::MAX_BYTES || $size === false || $size > 2097152) throw new PluginValidationException('package_content_limit_exceeded');
                $before=realpath($input);
                if ($before===false || !$this->pathWithin($before,$sourceRoot)) throw new PluginValidationException('package_path_invalid');
                $data = file_get_contents($input); if (! is_string($data) || file_put_contents($output, $data, LOCK_EX) !== strlen($data)) throw new \RuntimeException('package_copy_failed');
                $after=realpath($input);
                if ($after===false || !$this->pathWithin($after,$sourceRoot) || $after!==$before || is_link($input)) throw new PluginValidationException('package_path_invalid');
                if ($extension === 'json' && $name !== 'plugin.json' && $name !== PackageSignatureVerifier::SIDECAR) {
                    try { $decoded=json_decode($data,true,32,JSON_THROW_ON_ERROR); } catch (Throwable) { throw new PluginValidationException('manifest_json_invalid'); }
                    if (!is_array($decoded) || \MasterCore\PluginRuntime\Support\DuplicateJsonKeyDetector::containsDuplicateKeys($data)) throw new PluginValidationException('manifest_json_invalid');
                    if (str_starts_with($child,'config/') && (($decoded['schema_version']??null)!==1 || !isset($decoded['data']) || !is_array($decoded['data']))) throw new PluginValidationException('configuration_invalid');
                }
            }
        };
        $walk($source, $target, 0);
    }
    private function assertRoot(string $path, bool $create): void
    {
        if ($create && ! is_dir($path)) {
            // Another concurrent installer may create the same shared root after
            // our is_dir() check. Suppress only that expected race warning, then
            // require the resulting path to pass the canonical checks below.
            if (! @mkdir($path, 0700, true) && ! is_dir($path)) {
                throw new \RuntimeException('storage_path_invalid');
            }
        }
        $real=realpath($path);
        $normalize=static fn(string $value):string=>PHP_OS_FAMILY==='Windows'?strtolower(str_replace('\\','/',rtrim($value,'\\/'))):str_replace('\\','/',rtrim($value,'\\/'));
        if ($real===false || is_link($path) || !is_dir($real) || $normalize($real)!==$normalize($path)) throw new \RuntimeException('storage_path_invalid');
    }
    private function within(string $path, string $root): bool { $r=realpath($root); return $r!==false && str_starts_with(strtolower($path.DIRECTORY_SEPARATOR),strtolower(rtrim($r,'\\/').DIRECTORY_SEPARATOR)); }
    private function pathWithin(string $path,string $root): bool { $normalize=static fn(string $v):string=>PHP_OS_FAMILY==='Windows'?strtolower(str_replace('\\','/',$v)):str_replace('\\','/',$v); $root=rtrim($normalize($root),'/').'/'; return str_starts_with($normalize($path).'/', $root); }
    private function assertNoSymlinkPath(string $root,string $relative): void
    {
        $rootReal=realpath($root); if ($rootReal===false || is_link($root)) throw new PluginValidationException('package_path_invalid');
        $current=$rootReal;
        foreach (explode(DIRECTORY_SEPARATOR,$relative) as $segment) {
            if ($segment==='' || $segment==='.' || $segment==='..') throw new PluginValidationException('package_path_invalid');
            $current.=DIRECTORY_SEPARATOR.$segment;
            if (is_link($current)) throw new PluginValidationException('package_symlink_forbidden');
            if (file_exists($current)) { $resolved=realpath($current); if ($resolved===false || !$this->pathWithin($resolved,$rootReal)) throw new PluginValidationException('package_path_invalid'); }
        }
    }
    private function isWithinPath(string $path, string $expected): bool { $normalize=static fn($v)=>PHP_OS_FAMILY==='Windows'?strtolower(str_replace('\\','/',$v)):str_replace('\\','/',$v); return $normalize($path)===$normalize($expected); }
    private function removeTree(string $path): void { if (is_link($path)||!is_dir($path)) { if (file_exists($path)||is_link($path)) unlink($path); return; } foreach (scandir($path) ?: [] as $n) if($n!=='.'&&$n!=='..') $this->removeTree($path.DIRECTORY_SEPARATOR.$n); rmdir($path); }
}
