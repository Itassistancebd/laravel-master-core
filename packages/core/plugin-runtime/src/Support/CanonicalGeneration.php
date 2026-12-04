<?php

namespace MasterCore\PluginRuntime\Support;

/** Canonical signed-64-bit Runtime generation conversion and increment rules. */
final class CanonicalGeneration
{
    public static function parse(mixed $value): ?int
    {
        if (PHP_INT_SIZE !== 8) {
            return null;
        }

        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (! is_string($value) || ! preg_match('/^(?:0|[1-9][0-9]*)$/D', $value)) {
            return null;
        }

        $maximum = (string) PHP_INT_MAX;
        if (strlen($value) > strlen($maximum)
            || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) > 0)) {
            return null;
        }

        return (int) $value;
    }

    public static function increment(int $generation): ?int
    {
        if (PHP_INT_SIZE !== 8 || $generation < 0 || $generation === PHP_INT_MAX) {
            return null;
        }

        return $generation + 1;
    }
}
