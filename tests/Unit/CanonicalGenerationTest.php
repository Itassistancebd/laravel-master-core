<?php

namespace Tests\Unit;

use MasterCore\PluginRuntime\Support\CanonicalGeneration;
use PHPUnit\Framework\TestCase;

final class CanonicalGenerationTest extends TestCase
{
    public function test_it_parses_only_canonical_nonnegative_signed_64_bit_values(): void
    {
        if (PHP_INT_SIZE !== 8) {
            self::assertNull(CanonicalGeneration::parse('0'));

            return;
        }

        self::assertSame(0, CanonicalGeneration::parse('0'));
        self::assertSame(1, CanonicalGeneration::parse(1));
        self::assertSame(PHP_INT_MAX, CanonicalGeneration::parse((string) PHP_INT_MAX));
        self::assertNull(CanonicalGeneration::parse((string) PHP_INT_MAX.'0'));
        self::assertNull(CanonicalGeneration::parse('01'));
        self::assertNull(CanonicalGeneration::parse('-1'));
        self::assertNull(CanonicalGeneration::parse('+1'));
        self::assertNull(CanonicalGeneration::parse(' 1'));
        self::assertNull(CanonicalGeneration::parse('1.0'));
        self::assertNull(CanonicalGeneration::parse(null));
    }

    public function test_generation_increment_is_monotonic_and_rejects_overflow(): void
    {
        if (PHP_INT_SIZE !== 8) {
            self::assertNull(CanonicalGeneration::increment(0));

            return;
        }

        self::assertSame(1, CanonicalGeneration::increment(0));
        self::assertSame(PHP_INT_MAX, CanonicalGeneration::increment(PHP_INT_MAX - 1));
        self::assertNull(CanonicalGeneration::increment(PHP_INT_MAX));
        self::assertNull(CanonicalGeneration::increment(-1));
    }
}
