<?php

namespace MasterCore\PluginRuntime\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use MasterCore\PluginRuntime\Publication\PublicationAction;

interface PublicationAuthorizer
{
    public function authorize(Authenticatable $actor, PublicationAction $action): void;
}
