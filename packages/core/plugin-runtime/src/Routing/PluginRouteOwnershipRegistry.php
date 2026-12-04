<?php

namespace MasterCore\PluginRuntime\Routing;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use LogicException;
use WeakMap;

/**
 * Keeps route ownership outside Laravel route attributes. The proof is bound to the
 * in-memory Route object and therefore cannot be forged or carried by a route cache.
 */
final class PluginRouteOwnershipRegistry
{
    /** @var WeakMap<Route, array{ownership_id: string, proof: string}> */
    private WeakMap $ownedRoutes;

    /** @var array<string, true> */
    private array $ownershipIds = [];

    private object $capability;

    public function __construct()
    {
        $this->ownedRoutes = new WeakMap;
        $this->capability = new \stdClass;
    }

    public function coreRegistrar(Router $router): CoreRouteRegistrar
    {
        return new CoreRouteRegistrar($router, $this, $this->capability);
    }

    public function isCoreOwned(Route $route): bool
    {
        return isset($this->ownedRoutes[$route]);
    }

    public function ownershipId(Route $route): ?string
    {
        return $this->ownedRoutes[$route]['ownership_id'] ?? null;
    }

    /** Plugin dispatch remains disabled until a separately authorized lifecycle stage. */
    public function isPluginExecutionEligible(Route $route): bool
    {
        return false;
    }

    public function createOwnedRoute(string $ownershipId, object $capability, callable $register): Route
    {
        if ($capability !== $this->capability) {
            throw new LogicException('Core route ownership proof is invalid or conflicting.');
        }
        if (! preg_match('/^core:[a-z0-9][a-z0-9._:-]{0,190}$/D', $ownershipId)
            || isset($this->ownershipIds[$ownershipId])) {
            throw new LogicException('Core route ownership proof is invalid or conflicting.');
        }

        // Reserve before touching Laravel's Router, so duplicate/forged ownership IDs
        // cannot leave a newly registered but unowned route in the live collection.
        $this->ownershipIds[$ownershipId] = true;
        $route = $register();
        if (! $route instanceof Route || isset($this->ownedRoutes[$route])) {
            throw new LogicException('Core route ownership proof is invalid or conflicting.');
        }

        $this->ownedRoutes[$route] = [
            'ownership_id' => $ownershipId,
            'proof' => bin2hex(random_bytes(32)),
        ];

        return $route;
    }
}
