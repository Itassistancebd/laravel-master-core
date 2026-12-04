<?php

namespace MasterCore\PluginRuntime\Support;

use MasterCore\PluginRuntime\Exceptions\PluginValidationException;

/**
 * Produces the canonical SHA-256 binding used by the data-only installer.
 *
 * The digest covers every regular file, including signature.json, keyed by its
 * normalized relative path. Symlinks and non-file filesystem objects fail closed.
 */
final class CanonicalPackageContentHasher
{
    /** @return list<string> */
    public function listFiles(string $root): array
    {
        $canonical = realpath($root);
        if ($canonical === false || ! is_dir($canonical) || is_link($root)) {
            throw new PluginValidationException('package_path_invalid');
        }

        $files = [];
        $this->walk($canonical, $canonical, '', $files);

        return $files;
    }

    public function hash(string $root): string
    {
        $canonical = realpath($root);
        if ($canonical === false || ! is_dir($canonical) || is_link($root)) {
            throw new PluginValidationException('package_path_invalid');
        }

        $rows = [];
        foreach ($this->listFiles($canonical) as $relativePath) {
            $path = $canonical.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            $this->assertRegularFileWithinRoot($canonical, $path);
            $digest = hash_file('sha256', $path);
            if (! is_string($digest)) {
                throw new PluginValidationException('package_path_invalid');
            }
            $rows[$relativePath] = $digest;
        }

        // Keep the original installer encoding and ordering byte-for-byte stable.
        ksort($rows);

        return hash('sha256', json_encode($rows, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** @param list<string> $files */
    private function walk(string $root, string $directory, string $prefix, array &$files): void
    {
        $entries = scandir($directory);
        if ($entries === false) {
            throw new PluginValidationException('package_path_invalid');
        }

        foreach ($entries as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            if (! $this->isSafeSegment($name)) {
                throw new PluginValidationException('package_path_invalid');
            }

            $path = $directory.DIRECTORY_SEPARATOR.$name;
            if (is_link($path)) {
                throw new PluginValidationException('package_symlink_forbidden');
            }

            $relativePath = $prefix === '' ? $name : $prefix.'/'.$name;
            if (! $this->isSafeRelativePath($relativePath)) {
                throw new PluginValidationException('package_path_invalid');
            }

            $resolved = realpath($path);
            if ($resolved === false || ! $this->isWithinRoot($resolved, $root)) {
                throw new PluginValidationException('package_path_invalid');
            }

            if (is_dir($path)) {
                $this->walk($root, $path, $relativePath, $files);
            } elseif (is_file($path)) {
                $files[] = $relativePath;
            } else {
                // Reject sockets, devices, FIFOs, dangling links and other objects.
                throw new PluginValidationException('package_path_invalid');
            }
        }
    }

    private function assertRegularFileWithinRoot(string $root, string $path): void
    {
        if (is_link($path) || ! is_file($path)) {
            throw new PluginValidationException(is_link($path) ? 'package_symlink_forbidden' : 'package_path_invalid');
        }

        $resolved = realpath($path);
        if ($resolved === false || ! $this->isWithinRoot($resolved, $root)) {
            throw new PluginValidationException('package_path_invalid');
        }
    }

    private function isWithinRoot(string $path, string $root): bool
    {
        $prefix = rtrim($root, '\\/').DIRECTORY_SEPARATOR;
        $candidate = $path.DIRECTORY_SEPARATOR;

        return PHP_OS_FAMILY === 'Windows'
            ? str_starts_with(strtolower($candidate), strtolower($prefix))
            : str_starts_with($candidate, $prefix);
    }

    private function isSafeSegment(string $segment): bool
    {
        return $segment !== ''
            && $segment !== '.'
            && $segment !== '..'
            && strlen($segment) <= 255
            && ! str_contains($segment, '/')
            && ! str_contains($segment, '\\')
            && ! str_contains($segment, ':')
            && ! str_contains($segment, "\0");
    }

    private function isSafeRelativePath(string $path): bool
    {
        if ($path === '' || strlen($path) > 512 || str_contains($path, '\\') || str_contains($path, "\0") || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if (! $this->isSafeSegment($segment)) {
                return false;
            }
        }

        return true;
    }
}
