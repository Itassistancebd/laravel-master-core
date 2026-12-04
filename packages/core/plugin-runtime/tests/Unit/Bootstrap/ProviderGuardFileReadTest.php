<?php

declare(strict_types=1);

namespace MasterCore\PluginRuntime\Tests\Unit\Bootstrap;

use MasterCore\PluginRuntime\Bootstrap\PluginProviderMetadataGuard;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

require_once dirname(__DIR__, 6).'/vendor/autoload.php';

final class ProviderGuardFileReadTest extends TestCase
{
    private function read(string $path, ?int $limit = null): string
    {
        return (new ReflectionMethod(PluginProviderMetadataGuard::class, 'readSafeFile'))
            ->invoke(null, $path, 'fixture_unavailable', $limit);
    }

    public function test_existing_installed_metadata_is_fully_read_even_when_predicate_disagrees(): void
    {
        $path = dirname(__DIR__, 6).'/vendor/composer/installed.json';
        $bytes = $this->read($path, 16777216);
        self::assertSame(hash_file('sha256', $path), hash('sha256', $bytes));
        $decoded = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded['packages']);
        self::assertTrue(array_is_list($decoded['packages']));
        self::assertNotEmpty($decoded['packages']);
    }

    public function test_missing_unsafe_and_unopenable_targets_fail_closed(): void
    {
        $path = sys_get_temp_dir().'/guard-read-'.bin2hex(random_bytes(8));
        self::assertFileDoesNotExist($path);
        foreach ([$path, dirname(__DIR__, 6).'/vendor/composer/../composer/installed.json', dirname(__DIR__, 6).'/vendor/composer'] as $target) {
            try {
                $this->read($target);
                self::fail('Unsafe or unopenable target was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('[fixture_unavailable]', $exception->getMessage());
            }
        }
    }

    public function test_empty_and_oversize_content_fail_closed(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'guard-read-');
        self::assertIsString($path);
        try {
            try {
                $this->read($path, 10);
                self::fail('Empty metadata was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('[fixture_unavailable]', $exception->getMessage());
            }
            file_put_contents($path, 'not-json-content');
            try {
                $this->read($path, 10);
                self::fail('Oversize metadata was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('[fixture_unavailable]', $exception->getMessage());
            }
            self::assertSame('not-json-content', $this->read($path, 100));
            json_decode($this->read($path, 100), true);
            self::assertSame(JSON_ERROR_SYNTAX, json_last_error());
        } finally {
            unlink($path);
        }
    }
}
