<?php

namespace MasterCore\PluginRuntime\Operations;

use Illuminate\Contracts\Auth\Authenticatable;
use MasterCore\PluginRuntime\Contracts\RuntimeActorProvider;

final class WebRequestRuntimeActorProvider implements RuntimeActorProvider
{
    public function currentActor(): ?RuntimeActor
    {
        if (! app()->bound('request')) {
            return null;
        }

        $request = request();
        $user = $request->route() ? $request->user() : null;
        if (! $user instanceof Authenticatable) {
            return null;
        }

        $id = $user->getAuthIdentifier();
        if (! is_string($id) && ! is_int($id)) {
            return null;
        }

        try {
            return new RuntimeActor('web_user', (string) $id);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
