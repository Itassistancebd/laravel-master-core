<?php

namespace MasterCore\PluginRuntime\Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\DatabaseManager;
use MasterCore\PluginRuntime\Exceptions\RuntimeOperationAdmissionException;
use MasterCore\PluginRuntime\Operations\PersistentRuntimeLeaseManager;
use PHPUnit\Framework\TestCase;

final class PersistentRuntimeLeaseConnectionFailureTest extends TestCase
{
    public function test_connection_failure_is_rejected_without_exposing_driver_diagnostics(): void
    {
        $previous = Container::getInstance();
        $container = new Container;
        $container->instance('config', new Repository(['database' => ['connections' => ['plugin_runtime' => []]]]));
        Container::setInstance($container);

        try {
            $database = $this->createMock(DatabaseManager::class);
            $database->expects(self::once())->method('connection')->with('plugin_runtime')
                ->willThrowException(new \RuntimeException('private database diagnostic'));

            try {
                (new PersistentRuntimeLeaseManager($database))->acquire('operation-1');
                self::fail('The unavailable connection must reject lease acquisition.');
            } catch (RuntimeOperationAdmissionException $exception) {
                self::assertSame('runtime_connection_unavailable', $exception->reasonCode);
                self::assertStringNotContainsString('private database diagnostic', $exception->getMessage());
            }
        } finally {
            Container::setInstance($previous);
        }
    }
}
