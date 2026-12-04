<?php

namespace MasterCore\PluginRuntime\Contracts;

use MasterCore\PluginRuntime\Operations\RuntimeActor;

interface RuntimeActorProvider
{
    public function currentActor(): ?RuntimeActor;
}
