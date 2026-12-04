<?php

namespace MasterCore\PluginRuntime\Routing;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

/** Registers routes from explicitly trusted Core code and records out-of-band ownership. */
final class CoreRouteRegistrar
{
    public function __construct(
        private readonly Router $router,
        private readonly PluginRouteOwnershipRegistry $ownership,
        private readonly object $capability,
    ) {}

    public function get(string $ownershipId, string $uri, mixed $action): Route
    {
        return $this->ownership->createOwnedRoute(
            $ownershipId,
            $this->capability,
            fn (): Route => $this->router->get($uri, $action),
        );
    }

    /** @param list<string> $methods */
    public function match(string $ownershipId, array $methods, string $uri, mixed $action): Route
    {
        return $this->ownership->createOwnedRoute(
            $ownershipId,
            $this->capability,
            fn (): Route => $this->router->match($methods, $uri, $action),
        );
    }
}
