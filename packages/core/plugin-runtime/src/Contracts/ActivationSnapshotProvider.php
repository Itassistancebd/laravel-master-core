<?php

namespace MasterCore\PluginRuntime\Contracts;

use MasterCore\PluginRuntime\Data\ActivationSnapshot;

interface ActivationSnapshotProvider
{
    public function snapshot(): ActivationSnapshot;
}
