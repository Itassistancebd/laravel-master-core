<?php

namespace MasterCore\PluginRuntime\Publication;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use MasterCore\PluginRuntime\Contracts\PublicationAuthorizer;

/** Uses the host Core Gate contract; this package does not grant or sync permissions. */
final class GatePublicationAuthorizer implements PublicationAuthorizer
{
    public function authorize(Authenticatable $actor, PublicationAction $action): void
    {
        Gate::forUser($actor)->authorize($action->permission());
    }
}
