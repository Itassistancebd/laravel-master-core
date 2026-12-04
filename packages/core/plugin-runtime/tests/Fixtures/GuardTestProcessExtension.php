<?php

namespace MasterCore\PluginRuntime\Tests\Fixtures;

use PHPUnit\Event\TestSuite\Finished;
use PHPUnit\Event\TestSuite\FinishedSubscriber;
use PHPUnit\Event\TestSuite\Started;
use PHPUnit\Event\TestSuite\StartedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

final class GuardTestProcessExtension implements Extension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $scope = new GuardTestProcessScope;
        $facade->registerSubscribers($scope->started(), $scope->finished());
    }
}

final class GuardTestProcessScope
{
    private const GUARD_SUITE = 'MasterCore\\PluginRuntime\\Tests\\Unit\\Bootstrap\\PluginProviderMetadataGuardTest';

    private string|false|null $previous = null;

    public function started(): StartedSubscriber
    {
        return new class($this) implements StartedSubscriber
        {
            public function __construct(private GuardTestProcessScope $scope) {}
            public function notify(Started $event): void { $this->scope->onStart($event); }
        };
    }

    public function finished(): FinishedSubscriber
    {
        return new class($this) implements FinishedSubscriber
        {
            public function __construct(private GuardTestProcessScope $scope) {}
            public function notify(Finished $event): void { $this->scope->onFinish($event); }
        };
    }

    public function onStart(Started $event): void
    {
        if ($event->testSuite()->name() !== self::GUARD_SUITE) {
            return;
        }
        $this->previous = getenv('PLUGIN_PROVIDER_METADATA_GUARD_TEST');
        putenv('PLUGIN_PROVIDER_METADATA_GUARD_TEST=1');
    }

    public function onFinish(Finished $event): void
    {
        if ($event->testSuite()->name() !== self::GUARD_SUITE || $this->previous === null) {
            return;
        }
        $this->previous === false
            ? putenv('PLUGIN_PROVIDER_METADATA_GUARD_TEST')
            : putenv('PLUGIN_PROVIDER_METADATA_GUARD_TEST='.$this->previous);
        $this->previous = null;
    }
}
