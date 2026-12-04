# Phase 17 P-04 B+C Hybrid Runtime Activation Prototype Report

**Project:** Laravel Master Core

**Status:** Isolated safety-boundary prototype updated; P-04 remains **PENDING**.

**Recommendation:** **GO** for the next isolated design/feasibility investigation only; **NO-GO** for production implementation.

**Scope:** Separate PHP fixture only; no production integration.

## 1. Summary

The prototype now tests two Core-controlled boundaries:

1. Plugin provider callbacks run against a staged Laravel route collection. A successful plugin's staged routes are committed; if its `register()` or `boot()` throws, the host router is restored to the previously accepted route collection.
2. Plugin routes in a cached artifact carry a Core route guard and immutable plugin ID metadata. The guard checks the current fake activation snapshot at request dispatch, so cached routes for inactive, missing, stale-generation, safe-mode, or unavailable states return 404 before their handlers run.

Both target safety checks pass **under those explicit boundaries**. The test also confirms that arbitrary non-router PHP side effects cannot be rolled back, and that an untagged stale route bypasses the guard. Therefore safety depends on a future Core-owned, capability-restricted route registration API that makes tagging mandatory and prevents plugin providers from registering directly on the host router. That contract is not implemented or proven here.

The result supports proceeding to another isolated feasibility investigation focused on enforcing the route-registration capability and using Laravel-generated route caches. It does not approve production implementation or establish MySQL, cache-distribution, or multi-node correctness.

## 2. Prototype files

- `docs/architecture/prototypes/phase17-p04-bc/feasibility.php` — isolated Laravel HTTP/Console kernel fixture, fake activation records, route staging, route guard, and cached/uncached scenarios.
- `docs/architecture/phase17-p04-bc-prototype-report.md` — this report.

The script creates unique fixture directories under the OS temporary directory and leaves them intact. It uses installed Laravel dependencies and the existing Stage 17.2 metadata guard against temporary Composer metadata. It does not load the active application's bootstrap or edit host cache files.

## 3. Laravel and repository source inspected

Paths are relative to the repository root; line numbers refer to installed sources in this checkout.

| Source | Finding |
|---|---|
| `vendor/laravel/framework/src/Illuminate/Foundation/Http/Kernel.php:43-50,183-190` | HTTP bootstrappers include provider registration and provider boot; bootstrap completes before request dispatch. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php:120-128,504-523` | Console follows the same provider-registration/boot boundary and bootstraps before Artisan dispatch. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:335-345,368-382` | Laravel dispatches bootstrapped events after each bootstrapper and exposes `afterBootstrapping()`. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/RegisterProviders.php:30-38` | Provider registration completes before its after-bootstrap callback. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/BootProviders.php:15-18` | The following bootstrapper boots the application providers. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:863-873` | Laravel inserts PackageManifest providers into the configured provider list and loads them through ProviderRepository. |
| `vendor/laravel/framework/src/Illuminate/Foundation/PackageManifest.php:67-93,101-138` | Package providers come from Composer package metadata. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Support/Providers/RouteServiceProvider.php:51-66,131-169` | Route caching is selected during route-provider registration; cached routes are loaded by an application-booted callback. |
| `vendor/laravel/framework/src/Illuminate/Database/DatabaseServiceProvider.php:55-75` | The standard database manager binding exists at the tested provider boundary; the fixture made no database connection. |
| `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php:16-75,108-141` | Stage 17.2 validates/refreshes package metadata and rejects Laravel provider auto-discovery for plugin packages. |
| `packages/core/plugin-runtime/src/Discovery/ComposerPluginDiscovery.php:16-22,43-69` | Discovery reads metadata and does not instantiate plugin providers. |
| `packages/core/plugin-runtime/src/Contracts/PluginProvider.php:7-12` | Custom plugin providers expose `register()` and `boot()` callbacks. |
| `packages/core/plugin-runtime/src/Contracts/PluginContext.php:5-16` | Current context contains identity fields only; no route or other entry-point registration API exists. |
| `packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php:9-15` | Production provider binds registry/catalog only; it does not install this candidate adapter. |

## 4. Original failures and root causes

The prior prototype run produced **8 PASS, 2 FAIL**:

| Original failure | Reproduction and root cause |
|---|---|
| Failed plugin route remained registered | A provider added a route directly to Laravel's shared Router during `register()`, then threw during `boot()`. Catching the exception did not reverse mutations to the shared `RouteCollection`. Exception containment alone is not rollback. |
| Stale cached route remained available | Laravel loaded the synthetic cached route file after the adapter rejected the inactive plugin. The cached route had no per-plugin activation gate, so callback rejection did not remove or guard that route. |

The updated runner retains explicit reproductions: check 07 shows the legacy direct-registration route still exists after the simulated failure; check 12 shows an untagged stale route can still dispatch despite inactive state.

## 5. Architectural changes tested

### 5.1 Staged route registration

Before each plugin's custom callbacks, the harness keeps the currently accepted route collection as the baseline and installs a candidate collection containing cloned route definitions. The fake plugin's `register()` and `boot()` callbacks run against the candidate. On success, the candidate remains installed. On either callback exception, the baseline collection is restored.

This prevents failed plugins' newly registered routes and route-definition mutations from entering the host route collection. The fixture verifies Core and a healthy peer's routes remain registered and callable after another plugin fails.

This is only a route-registry boundary. The fixture deliberately increments a non-router fake side effect before a provider throws; that effect remains. No rollback claim is made for arbitrary PHP effects such as container bindings, event listeners, filesystem writes, global state, or external I/O. The safe alternative is to limit providers to staged Core-owned capabilities and prohibit arbitrary host mutation, or to treat providers as fully trusted code and state clearly that only supported registrations are isolated.

### 5.2 Cached-route activation guard

The candidate guard reads plugin identity metadata from the route and consults the current in-memory fake snapshot immediately before the route handler. It fails closed with 404 if safe mode is on, the snapshot is unavailable, the plugin descriptor is missing/inactive/invalid/incompatible, dependencies are invalid, or generation/fencing values differ from the expected fixture values.

This demonstrates dispatch-time rejection for routes that were registered through the guarded capability and whose plugin identity survives into the cached route definition. A route remains present in the route collection but its handler is not invoked when rejected. Core routes remain callable.

An untagged stale route bypasses this route-specific guard. Thus a production design must enforce that every plugin route is created through a Core-owned registrar that attaches immutable ownership metadata and the guard; direct access to Laravel's host Router cannot be considered safe. The current `PluginContext` does not provide this capability, and this prototype does not enforce that providers cannot bypass it.

## 6. Updated regression results

The latest isolated run reports **11 PASS, 0 FAIL, 1 LIMITATION, 12 total checks**.

| Check | Result | Evidence and limits |
|---|---|---|
| HTTP kernel lifecycle | **PASS** | Actual Laravel HTTP kernel; adapter callback occurs after provider registration and before provider boot and router dispatch. |
| Console kernel lifecycle | **PASS** | Actual Laravel Console kernel; callback precedes provider boot and sentinel command dispatch. |
| Stage 17.2 provider boundary | **PASS** | Ordinary package provider remains registered; plugin provider is absent from Laravel's PackageManifest provider list using fixture metadata and the real guard. |
| Active identity-matched callbacks | **PASS** | Fake descriptor invokes custom `register()` then `boot()`. |
| Inactive/unknown/invalid/incompatible/dependency-invalid/stale generation/stale fence | **PASS (fake)** | Rejected providers receive no callbacks. |
| Safe mode and unavailable snapshot | **PASS (fake)** | Plugin callbacks are blocked while Core boots. |
| Provider exception containment | **PASS for route state; arbitrary effects limited** | Legacy direct route mutation remains after failure; staged boot-failing plugin route is removed; Core and healthy peer routes remain callable. One fake non-router side effect is deliberately retained. |
| Config cache ordering | **PASS for order observation; configuration safety unproven** | Cached and uncached fixtures show Core register sees baseline config before adapter overlay. Overlay is too late for values already consumed. |
| Uncached route behavior | **PASS** | Active guarded route dispatches; inactive route is absent; Core route returns 200. |
| Cached activation guard | **PASS (synthetic cache, fake snapshot)** | Guarded cached route returns 404 for inactive, missing, stale-generation, safe-mode, and unavailable states. Cached Core route returns 200 for each. |
| Active cached route | **PASS (synthetic cache, fake snapshot)** | Active fake state permits the guarded route handler. |
| Untagged stale route | **LIMITATION reproduced** | An untagged route in the synthetic cached artifact bypasses the guard and remains callable. Mandatory Core-owned route registration is required before this architecture can be considered safe. |

The cache fixture uses a synthetic Laravel cached-route file loaded by Laravel's RouteServiceProvider. It is not output from Laravel's `route:cache` command. Activation is in-memory fake state; no database, concurrent process, generation store, or fencing service is involved.

## 7. Bootstrap and provider ordering

Laravel's installed HTTP and Console kernel bootstrapper lists place environment loading and configuration before `RegisterProviders`, with `BootProviders` after the provider-registration completion event. Exception and facade bootstrappers also run before provider registration. The harness observes provider callbacks and dispatch directly; it does not instrument each earlier bootstrapper.

In the tested B+C candidate, custom plugin `register()` and `boot()` callbacks both execute in the after-RegisterProviders event, before Laravel's configured Core providers' `boot()` callbacks. Plugins depending on Core services initialized only during provider boot are therefore not supported by this ordering and need an explicit dependency/lifecycle contract.

## 8. Entry-point support boundary

| Entry point | Current finding |
|---|---|
| HTTP routes | Guarded synthetic routes can fail closed at dispatch. Production route support is **NOT_SUPPORTED** until a Core-owned registrar makes ownership metadata mandatory and provider access to the host Router is controlled. |
| Console commands | Only a Core sentinel command was dispatched. No plugin command API or activation guard exists. **NOT_SUPPORTED.** |
| Event listeners | No plugin API or activation-aware dispatch guard found. **NOT_SUPPORTED.** |
| Scheduled tasks | No plugin schedule API or activation filter found. **NOT_SUPPORTED.** |
| Queue jobs/workers | No plugin registration or worker generation boundary found. **NOT_SUPPORTED.** |
| Other provider side effects | Arbitrary PHP can mutate container/global/filesystem/external state. Route collection restoration does not roll those back. No general sandbox or rollback is established. **NOT_SUPPORTED as an isolation guarantee.** |

## 9. Remaining unverified work

- Core-owned route-registration capability that cannot be bypassed by plugin providers.
- Laravel-generated `route:cache` artifacts, cache rebuild/restart, and stale-generation behavior across process restarts.
- Actual database-backed activation snapshots and MySQL 8+ transaction consistency.
- Central MySQL outage handling, generation/fencing races, and concurrent lifecycle changes.
- Multi-node cache publication/readiness, crash recovery, or distributed consistency.
- Config overlays and services that resolve configuration before/after adapter execution.
- Safe, tested behavior for commands, events, schedules, queues, and other entry points.
- Any application-host middleware/authorization path or real plugin callback execution.

No claim is made for MySQL, multi-node operation, cache invalidation, atomic publication, or distributed consistency.

## 10. Recommendation and safety

**GO for the next isolated investigation stage only:** define and test an enforceable Core-owned plugin route capability, then build/test a Laravel-generated route cache and process-restart scenario. Keep provider callbacks and activation fake-backed until those boundaries are demonstrated.

**NO-GO for production implementation.** The two original route safety checks now pass only for staged/guarded registrations. The untagged-route bypass and unrollbackable arbitrary PHP side effects show that the host boundary is not yet enforced. P-04 remains **PENDING**; Stage 17.2 is unchanged.

Only the isolated prototype and its dedicated report were updated for this task. No production source, bootstrap, Stage 17.2 integration, Composer file, database, user/role/permission/settings/audit/plugin state, or branding artifact was modified. No migration, seeder, Composer operation, deployment, staging, commit, or cleanup was performed.
