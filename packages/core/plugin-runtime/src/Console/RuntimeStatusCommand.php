<?php

namespace MasterCore\PluginRuntime\Console;

use Illuminate\Console\Command;
use MasterCore\PluginRuntime\Bootstrap\MetadataOnlyPluginRuntimeBootstrap;
use MasterCore\PluginRuntime\Bootstrap\PluginRuntimeBootstrapResult;
use MasterCore\PluginRuntime\Bootstrap\PluginRuntimeBootstrapStatus;
use Throwable;

/** Read-only metadata/runtime inspection; never invokes lifecycle mutation or plugin code. */
final class RuntimeStatusCommand extends Command
{
    protected $signature = 'plugins:runtime-status';

    protected $description = 'Inspect metadata-only Plugin Runtime readiness without executing plugins.';

    public function __construct(private readonly MetadataOnlyPluginRuntimeBootstrap $bootstrap)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $environment = getenv('MASTER_CORE_PLUGIN_SAFE_MODE');
        try {
            $result = $this->bootstrap->inspect(is_string($environment) ? $environment : null);
            $this->line(json_encode($result->toSafeArray(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return $result->status->value === 'no_plugins' ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $result = new PluginRuntimeBootstrapResult(
                PluginRuntimeBootstrapStatus::Unavailable,
                'runtime_status_unavailable',
                null,
                0,
                0,
            );
            $this->line(json_encode($result->toSafeArray(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            return self::FAILURE;
        }
    }
}
