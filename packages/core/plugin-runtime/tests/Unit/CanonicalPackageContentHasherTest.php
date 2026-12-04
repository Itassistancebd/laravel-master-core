<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use MasterCore\PluginRuntime\Exceptions\PluginValidationException;
use MasterCore\PluginRuntime\Support\CanonicalPackageContentHasher;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class CanonicalPackageContentHasherTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'plugin-content-hash-'.bin2hex(random_bytes(8));
        mkdir($this->root.DIRECTORY_SEPARATOR.'resources', 0700, true);
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'plugin.json', '{"id":"com.example.demo","version":"1.0.0"}');
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'signature.json', '{"signature":"fixture"}');
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'readme.txt', 'fixture');
    }

    protected function tearDown(): void
    {
        if (! isset($this->root) || ! is_dir($this->root)) {
            return;
        }

        $target = realpath($this->root);
        $temp = realpath(sys_get_temp_dir());
        self::assertNotFalse($target);
        self::assertNotFalse($temp);
        self::assertStringStartsWith($temp.DIRECTORY_SEPARATOR, $target);
        self::assertStringStartsWith('plugin-content-hash-', basename($target));

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            /** @var SplFileInfo $entry */
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($target);
    }

    public function test_hash_matches_the_original_installer_algorithm_and_is_deterministic(): void
    {
        $hasher = new CanonicalPackageContentHasher;
        $files = $hasher->listFiles($this->root);

        self::assertContains('signature.json', $files);
        self::assertContains('resources/readme.txt', $files);
        self::assertSame($this->originalInstallerHash($files), $hasher->hash($this->root));
        self::assertSame($hasher->hash($this->root), $hasher->hash($this->root));
    }

    public function test_content_manifest_signature_and_path_changes_change_the_hash(): void
    {
        $hasher = new CanonicalPackageContentHasher;
        $original = $hasher->hash($this->root);

        file_put_contents($this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'readme.txt', 'changed content');
        self::assertNotSame($original, $hasher->hash($this->root));
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'readme.txt', 'fixture');

        file_put_contents($this->root.DIRECTORY_SEPARATOR.'plugin.json', '{"id":"com.example.demo","version":"1.0.1"}');
        self::assertNotSame($original, $hasher->hash($this->root));
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'plugin.json', '{"id":"com.example.demo","version":"1.0.0"}');

        file_put_contents($this->root.DIRECTORY_SEPARATOR.'signature.json', '{"signature":"changed"}');
        self::assertNotSame($original, $hasher->hash($this->root));
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'signature.json', '{"signature":"fixture"}');

        rename(
            $this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'readme.txt',
            $this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'notes.txt',
        );
        self::assertNotSame($original, $hasher->hash($this->root));
    }

    public function test_symlinks_are_rejected_without_following_them(): void
    {
        $outside = dirname($this->root).DIRECTORY_SEPARATOR.'outside-'.bin2hex(random_bytes(6)).'.txt';
        file_put_contents($outside, 'outside');
        $link = $this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'link.txt';
        if (! @symlink($outside, $link)) {
            unlink($outside);
            self::markTestSkipped('This filesystem does not permit creating a symlink.');
        }

        try {
            $this->expectException(PluginValidationException::class);
            $this->expectExceptionMessage('package_symlink_forbidden');
            (new CanonicalPackageContentHasher)->hash($this->root);
        } finally {
            if (is_link($link)) {
                unlink($link);
            }
            if (is_file($outside)) {
                unlink($outside);
            }
        }
    }

    public function test_unsafe_relative_paths_are_rejected(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Windows does not permit this unsafe filename fixture.');
        }

        file_put_contents($this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'bad:name.txt', 'unsafe');

        $this->expectException(PluginValidationException::class);
        $this->expectExceptionMessage('package_path_invalid');
        (new CanonicalPackageContentHasher)->hash($this->root);
    }

    public function test_non_regular_objects_are_rejected_when_the_platform_can_create_them(): void
    {
        if (! function_exists('posix_mkfifo')) {
            self::markTestSkipped('This platform does not expose POSIX FIFO creation.');
        }

        $fifo = $this->root.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'pipe';
        if (! posix_mkfifo($fifo, 0600)) {
            self::markTestSkipped('The test filesystem does not permit FIFO creation.');
        }

        $this->expectException(PluginValidationException::class);
        $this->expectExceptionMessage('package_path_invalid');
        (new CanonicalPackageContentHasher)->hash($this->root);
    }

    /** @param list<string> $files */
    private function originalInstallerHash(array $files): string
    {
        $rows = [];
        foreach ($files as $file) {
            $rows[$file] = hash_file('sha256', $this->root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $file));
        }
        ksort($rows);

        return hash('sha256', json_encode($rows, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
