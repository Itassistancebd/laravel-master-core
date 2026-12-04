<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use InvalidArgumentException;
use MasterCore\PluginRuntime\Operations\RuntimeLeaseToken;
use PHPUnit\Framework\TestCase;

final class RuntimeLeaseTokenTest extends TestCase
{
    public function test_preserves_opaque_identities_and_nonnegative_fence_boundaries(): void
    {
        $zero = new RuntimeLeaseToken('owner-1', 'operation-1', 0);
        $maximum = new RuntimeLeaseToken('owner-2', 'operation-2', PHP_INT_MAX);

        self::assertSame('owner-1', $zero->ownerId);
        self::assertSame('operation-1', $zero->operationId);
        self::assertSame(0, $zero->fencingToken);
        self::assertSame(PHP_INT_MAX, $maximum->fencingToken);
    }

    public function test_rejects_incomplete_identity_and_negative_fencing(): void
    {
        foreach ([
            ['', 'operation-1', 1],
            ['  ', 'operation-1', 1],
            ['owner-1', '', 1],
            ['owner-1', "\t", 1],
            ['owner-1', 'operation-1', -1],
        ] as [$ownerId, $operationId, $fencingToken]) {
            try {
                new RuntimeLeaseToken($ownerId, $operationId, $fencingToken);
                self::fail('An incomplete Runtime lease token was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Invalid Runtime lease token.', $exception->getMessage());
            }
        }
    }
}
