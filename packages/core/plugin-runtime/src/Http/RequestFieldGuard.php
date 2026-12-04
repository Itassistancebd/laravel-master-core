<?php

namespace MasterCore\PluginRuntime\Http;

/** Rejects fields outside a Core-owned request contract without echoing input keys. */
final class RequestFieldGuard
{
    /** @param array<array-key, mixed> $input @param list<string> $allowed */
    public static function containsOnly(array $input, array $allowed): bool
    {
        foreach (array_keys($input) as $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true)) {
                return false;
            }
        }

        return true;
    }
}
