# Phase 17 P-04 Alternative Bootstrap Architecture Investigation

**Project:** Laravel Master Core
**Status:** Investigation only; P-04 remains **PENDING**.
**Recommendation:** **NO-GO** for implementation or a claim that any alternative is production-ready.
**Scope:** Read-only source investigation and comparison. No production solution is authorized.

## 1. Decision context and boundaries

The existing P-04 feasibility report evaluated **Pre-Bootstrap Transactional Pointer Resolution + Immutable Cache Artifacts** (Option A) and recommended NO-GO. This investigation evaluates alternatives without forcing that design into the current host bootstrap.

The existing owner decisions remain controlling: MySQL 8+ is the production database target; all nodes in a multi-node deployment use the shared authoritative Central MySQL database; the approved coordination direction is a Central MySQL row-based lease lock; and the approved lease policy uses a 120-second duration, 30-second renewal interval, Central MySQL server time, and fencing. These are architectural decisions, not implementation or deployment approval. P-04 remains pending, and multi-node support must not be claimed until its required acceptance tests pass.

Preserved boundaries:

- Stage 17.2's `bootstrap/app.php` call to `PluginProviderMetadataGuard::validateAndRefresh(...)` remains unchanged.
- The metadata guard, Composer configuration, installed dependencies, Plugin Runtime package, activation-state decision record, and owner approval matrix were inspected but not changed.
- No activation-state read, provider callback, plugin route, schema, migration, deployment, or database operation was performed.
- No alternative below is approved for implementation by this investigation.

## 2. Existing architecture relevant to the alternatives

The current contracts separate package discovery from execution:

- `ComposerPluginDiscovery::discover()` reads Composer's installed metadata and manifests as data. It selects packages with type `master-core-plugin` and does not instantiate providers (`packages/core/plugin-runtime/src/Discovery/ComposerPluginDiscovery.php:16-22, 43-69`).
- `PluginManifestValidator` requires the plugin type and package/manifest identity to match, and rejects non-empty Laravel `extra.laravel.providers` (`packages/core/plugin-runtime/src/Manifest/PluginManifestValidator.php:83-111`).
- `PluginProviderMetadataGuard` rejects Laravel provider auto-discovery metadata for plugin packages (`packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php:108-141`).
- The Stage 17.2 guard runs in `bootstrap/app.php` after the Application is created and before it is returned. It validates/refreshes `PackageManifest`; it does not resolve activation state, select cache artifacts, or execute plugin providers.
- The package's `PluginProvider` contract exposes `register(PluginContext)` and `boot(PluginContext)` (`packages/core/plugin-runtime/src/Contracts/PluginProvider.php:7-12`). `PluginContext` currently carries only plugin ID, version, and API version; its comment says runtime registration capabilities are added only in the bootstrap stage (`packages/core/plugin-runtime/src/Contracts/PluginContext.php:5-16`).
- `PluginRuntimeServiceProvider` currently binds `PluginRegistry` and its `PluginCatalog` alias only (`packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php:9-15`). No active-provider adapter or activation persistence was found.
- `PluginRegistry` rejects duplicate plugin IDs; descriptors default inactive; dependency resolution is deterministic, but discovery/resolution does not activate plugins or execute callbacks.

Accordingly, Composer package discovery is not proof that a plugin is active or eligible to execute. The normal Laravel provider list must continue to contain only framework/Core/ordinary package providers. A runtime adapter, if separately approved, would need to consume validated descriptors plus a trusted activation snapshot and gate every plugin entry point.

## 3. Laravel 12 lifecycle evidence

The installed source in this checkout provides the following order. Line numbers are checkout-specific and may change with a framework update.

| Source | Observed behavior | Consequence |
|---|---|---|
| `vendor/laravel/framework/src/Illuminate/Foundation/Http/Kernel.php:43-50` | HTTP bootstrappers run `LoadEnvironmentVariables`, `LoadConfiguration`, `HandleExceptions`, `RegisterFacades`, `RegisterProviders`, `BootProviders`. | Environment/config are ready before providers; provider registration is a distinct boundary before provider boot. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php:120-128` | Console has the same broad order, with `SetRequestForConsole` before `RegisterProviders`. | Any adapter must cover both HTTP and CLI; a web-only callback is insufficient. |
| `Application.php:335-345, 368-382` | `bootstrapWith()` dispatches `bootstrapping:` and `bootstrapped:` events around each bootstrapper. `beforeBootstrapping()` and `afterBootstrapping()` subscribe to these events. | Laravel exposes an after-`RegisterProviders`, before-`BootProviders` hook, provided a trusted Core provider registers the callback in time. |
| `Bootstrap/LoadConfiguration.php:28-67` | Laravel requires the cached global config file at lines 41-45, then creates the config repository and sets the timezone before the bootstrapper completes. | Any after-config pointer check is too late to select Laravel's global config cache for that boot. A plugin-only overlay would be a separate design and still needs proof about consumers already registered. |
| `Bootstrap/RegisterProviders.php:30-38` | `registerConfiguredProviders()` runs during `RegisterProviders`. | A callback after this bootstrapper observes that configured providers' `register()` callbacks have run. Thus no untrusted plugin provider can be admitted at this point; plugin providers must remain outside that list. |
| `DatabaseServiceProvider.php:55-75` | The standard `db.factory`, `db`, and connection bindings are registered by `DatabaseServiceProvider::registerConnectionServices()`. | If the database provider is present in the configured provider set, its bindings exist by the after-`RegisterProviders` boundary. This proves binding order, not successful connectivity, transaction isolation, or that resolving `db` is safe in every host. |
| `Bootstrap/BootProviders.php:15-18` | The next bootstrapper calls `$app->boot()`. | An after-`RegisterProviders` adapter can run before provider `boot()` callbacks; an after-`BootProviders` adapter is later and cannot prevent earlier provider code. |
| `Foundation/PackageManifest.php:67-93, 101-138` | `providers()` reads the package manifest; if missing, `getManifest()` builds it from Composer `installed.json`, mapping `extra.laravel`. | Customizing this manifest to include or conditionally filter third-party providers risks normal Laravel provider discovery and is not needed for the current separate plugin catalog. |
| `Support/Providers/RouteServiceProvider.php:51-66, 141-169` | The route provider schedules route loading through provider/application booted callbacks; cached routes are required from an application booted callback. | A provider gate alone does not prove that dynamic plugin routes are compatible with route caching. The exact route-cache selection/pair boundary remains unresolved. |
| `DatabaseServiceProvider.php:60-69` | The DB manager is container-bound lazily. | Service binding availability at the after-provider-registration event does not mean Central MySQL has been contacted or that unavailable storage fails closed without blocking Core. That must be an explicit adapter behavior and tested. |

The previous isolated feasibility prototype (scenario 12) demonstrated only that an `afterBootstrapping(LoadConfiguration::class, ...)` callback ran before a sentinel ordinary provider's `register()` callback. It did **not** test an activation DB read or plugin execution. No prototype was run for these alternatives in this task. The ordering observations above are source inspection, not alternative acceptance results.

### Facts relevant to the early bootstrap problem

The active PHP runtime reports PDO drivers `mysql` and `sqlite`. This is a local extension capability check only; no connection was made. The existence of PDO MySQL does not supply trustworthy Central DB credentials before Laravel loads environment/configuration, nor establish server TLS, timeout, failover, or shared-hosting behavior.

At an after-`LoadConfiguration` hook, Laravel's global config cache has already been required. At an after-`RegisterProviders` hook, the standard DB manager should be bound if its provider was registered, but every configured provider's `register()` method has already run. Because the Stage 17.2 contract keeps third-party plugin providers out of Laravel's provider list, that later boundary can potentially gate **custom PluginProvider callbacks** without registering them as Laravel service providers. The distinction is important: it does not make a provider allowed to enter Laravel's ordinary provider list.

## 4. Alternative comparison

### Alternative A — Pre-Laravel standalone pointer resolver

**Candidate integration point:** Before `LoadEnvironmentVariables`/`LoadConfiguration`, either in the host front controller before kernel bootstrap or in an explicitly approved pre-kernel bootstrap component. The exact location would need to cover both HTTP and console entry points; editing `bootstrap/app.php` alone does not prove console parity.

**Potential benefit:** If it could safely obtain the authoritative snapshot before Laravel builds its provider list, it could reject unsafe third-party providers before provider callbacks. It could validate generation, release identity, and fencing before a chosen artifact is exposed.

**Observed limitations and risks:**

- PDO MySQL is installed in this PHP runtime, but `.env` loading has not yet occurred and Laravel's config repository/global cache is not yet loaded. A standalone resolver therefore needs a separately defined credential/config source. Reading `getenv()` only works if the deployment guarantees those variables; parsing `.env` or manually requiring Laravel's config cache duplicates Laravel bootstrap semantics and introduces precedence, validation, and executable-config risks.
- It would need independent connection timeout, TLS, authentication, server-time, error-redaction, and Central MySQL HA behavior. Those concerns cannot be inferred from PDO availability.
- Shared hosting/cPanel support for setting secure process environment values and maintaining a stable Central MySQL connection has not been demonstrated.
- Resolving the pointer early still does not show how Laravel consumes a different global config cache or route cache without a race. Config is loaded later by `LoadConfiguration`; provider discovery later uses `PackageManifest`.
- An early snapshot can become stale before provider execution. Generation/fencing must be revalidated at a serialized publication boundary and/or immediately before the plugin execution boundary, with well-defined handling if it changes during boot.

**Single-node / multi-node:** The same Central MySQL authority can conceptually serve either topology, but no deployment or concurrency behavior was tested. Multi-node requires per-node release/cache readiness and Central MySQL transaction evidence.

**Assessment:** Technically possible only with a separately approved early credential contract and end-to-end artifact loader. Not currently shown safe or maintainable. **Rank: 3 (not recommended without a new bootstrap contract).**

### Alternative B — Custom provider-discovery boundary

**Candidate integration point:** Keep Laravel's `PackageManifest` for framework, Core, and normal Composer packages. Keep plugin discovery in the separate `ComposerPluginDiscovery`/`PluginRegistry` boundary. The existing Stage 17.2 metadata guard and manifest validator already prohibit third-party plugin providers from Laravel auto-discovery.

**Potential benefit:** This is the narrowest provider-safety boundary. It avoids treating every Composer package as a plugin and prevents plugin providers from being registered by Laravel before activation is checked. It preserves the usual Laravel/Core provider list and the existing package discovery mechanism.

**Limitations:**

- This boundary is substantially present already; it does not by itself determine which discovered plugin is active, read the central activation snapshot, run active callbacks, or guard routes/commands/listeners.
- Replacing/subclassing `PackageManifest`, changing Laravel's provider repository, or filtering providers conditionally would entangle plugin state with Laravel's package manifest and risk normal provider consistency. No such customization is demonstrated or recommended.
- The `PluginContext` currently exposes identity only, so safe capability-limited registration APIs for plugin entry points are not yet defined.
- A manifest-only boundary does not solve the global config-cache selection or Laravel route-cache artifact pair.

**Single-node / multi-node:** It can remain topology-neutral because discovery is local metadata and activation authority would remain Central MySQL. It provides no evidence of node coordination or cache readiness.

**Assessment:** Necessary invariant and preserve as the security foundation, but insufficient as the complete P-04 architecture. **Rank: 2 (required component, not standalone solution).**

### Alternative C — Controlled runtime activation boundary

**Candidate integration point:** A trusted Core `PluginRuntimeServiceProvider` can register an `Application::afterBootstrapping(RegisterProviders::class, ...)` callback during its own `register()` method. Laravel dispatches the `bootstrapped: RegisterProviders` event after all configured provider registrations return and before `BootProviders` begins. The callback could, in a future approved design, read one consistent Central MySQL activation snapshot, validate safe mode and each discovered descriptor, then invoke only the custom `PluginProvider` callbacks for explicitly active, identity-matched plugins. This is a candidate, not implemented behavior.

**Why this is promising:**

- Stage 17.2 prevents third-party plugin providers from entering Laravel's PackageManifest provider sequence.
- The configured Laravel/Core providers have registered before this hook, so the ordinary DB manager binding is available if `DatabaseServiceProvider` is in the host provider set. This removes the need for the resolver itself to parse `.env` or manually implement a PDO configuration path.
- The hook is before Laravel's `BootProviders` phase, so a controlled plugin `register()` callback could run before Core provider `boot()` callbacks; plugin `boot()` ordering and dependencies still need an explicit contract.
- Per-plugin exceptions could be caught at the adapter boundary so one plugin's failure does not abort unrelated Core provider boot, while marking that plugin unavailable and denying its entry points.

**Hard limits / risks:**

- It is too late to prevent any code run from ordinary provider `register()` methods. Safety therefore depends on the existing and continuing rule that plugin providers are not in Laravel's normal provider list; only trusted framework/Core providers may execute before the gate.
- A provider `boot()` phase may be expected to occur after Core providers boot. Running both plugin callbacks before `BootProviders` could violate dependencies; splitting plugin `register` and `boot` across boundaries adds ordering and partial-failure states that need definition. Running plugin boot callbacks after all Laravel providers boot is too late to prevent those provider callbacks and can be too late for route cache loading.
- The precise mechanism for plugin routes, cached routes, commands, console routes, listeners, scheduled work, and other entry points is not defined. A route middleware alone cannot undo provider code that has already run and does not protect non-route entry points.
- Global config has already loaded. Applying plugin configuration after all provider `register()` callbacks may be too late for providers/services that read config while registering. A plugin-only overlay needs a defined namespace/merge contract and tests against already-resolved services.
- Laravel's cached route loading uses application booted callbacks. The ordering and merge/replacement behavior for routes registered by the custom adapter versus cached routes must be proven in both cached and uncached modes. No selected route/config pair consumption is currently demonstrated.
- Safe mode, DB timeout/outage, generation recheck, and per-plugin error containment must fail closed for plugin callbacks and all plugin entry points while preserving Core availability.

**Single-node / multi-node:** The same adapter can be topology-independent if every node reads Central MySQL and publishes/validates node-local artifacts tied to release and generation. This is a design possibility, not tested support. Multi-node remains blocked on lease/fencing, snapshot, promotion, and all-node readiness acceptance tests.

**Assessment:** Best candidate for a future controlled custom-provider runtime, when combined with Alternative B. It is not yet safe as a full P-04 architecture because route/config cache consumption and callback ordering are unresolved. **Rank: 1 (candidate for a prototype, not approved for implementation).**

## 5. Comparative summary

| Criterion | A: standalone pre-Laravel resolver | B: custom provider-discovery boundary | C: controlled runtime activation boundary |
|---|---|---|---|
| Earliest candidate slot | Before environment/config bootstrap | Existing Composer metadata guard / separate plugin catalog | After `RegisterProviders`, before `BootProviders` |
| DB manager available | No; independent connection required | Not inherently relevant; no activation read by discovery | Bound if the DB provider was registered; connectivity still must be verified |
| Global config cache already loaded | No, but credentials/config source must be defined independently | Yes, normal Laravel behavior remains | Yes |
| `PackageManifest` already loaded | No, but Laravel later loads it normally | Yes at provider registration; keep it for ordinary packages | Yes; plugins remain excluded from provider metadata |
| Can prevent plugin provider callback before state validation? | Potentially, if all entry points and provider list are gated earlier | Prevents Composer auto-registration; does not itself execute active plugin providers | Potentially for custom plugin callbacks only; normal trusted Core provider registration already happened |
| Config/route artifact pair proven consumed | No | No | No |
| Central DB unavailable behavior | Must fail closed before Laravel bootstrap, with Core fallback architecture designed | Not addressed by discovery | Candidate can block plugins after trusted Core registration; Core survivability must be tested |
| Single-node / multi-node | Conceptually both, untested | Discovery is local; no coordination proof | Conceptually both with central state and node-local caches; untested |
| Main blocker | Early credentials/config contract and loader integration | Not a complete runtime activation design | Config/route cache timing, callback ordering, full entry-point guards |
| Overall status | Not recommended | Required security invariant, insufficient alone | Preferred investigation candidate; **NO-GO pending prototype and acceptance** |

## 6. Recommended direction

**Recommend a hybrid of B + C for the next feasibility prototype, not production implementation.** Retain the current custom Composer discovery/catalog boundary and Stage 17.2 prohibition on plugin auto-discovery. Prototype a trusted Core-controlled activation adapter at the after-`RegisterProviders`, before-`BootProviders` event, gated by one authoritative, transactionally consistent activation snapshot and safe mode.

This is the most promising route because Laravel's ordinary database manager is registered by then, while third-party plugin providers remain outside Laravel's provider list. It avoids inventing a direct pre-Laravel credential/config path. However, a GO recommendation is **not** warranted until tests prove that the adapter can load every permitted plugin entry point, maintain expected provider dependencies, and consume configuration/routes consistently under cached and uncached modes. If those tests fail, keep P-04 NO-GO and revisit a separately specified early-credential architecture or a core-only/deferred route design.

No implementation is authorized. P-04 stays **PENDING** in the unchanged approval matrix.

## 7. Required next-stage acceptance tests

All tests below require an isolated host fixture and, for Central MySQL behavior, a disposable MySQL 8+ database. Do not use the configured application database.

### Bootstrap and provider boundary

1. Run actual HTTP and console kernel boot independently. Record callback order for `LoadConfiguration`, `RegisterProviders`, activation snapshot validation, `BootProviders`, and first request/command dispatch.
2. Prove ordinary Laravel/Core providers register and boot when safe mode is enabled, Central MySQL is unavailable, or plugin metadata is invalid.
3. Prove a plugin provider class is never instantiated/autoloaded/called when inactive, missing, corrupt, incompatible, unknown, or untrusted.
4. Prove no third-party provider appears in `PackageManifest::providers()` or Laravel's loaded-provider list; preserve normal framework/Core/ordinary package providers.
5. Inject one plugin `register()` and one plugin `boot()` exception separately. Verify the failing plugin alone becomes unavailable, other eligible plugins and Core continue, and logs/API diagnostics contain no secrets.
6. Test safe mode in HTTP, console, route cache build, and normal boot. Assert zero plugin callback invocations.

### Activation, consistency, and fencing

1. With two independent connections, read snapshot before and after a committed activation change. Generation and plugin rows must reflect one revision, never a mixed revision.
2. Force a generation/fencing change after snapshot validation but before callbacks. Verify no further plugin callbacks begin, or define and prove the exact serialized check boundary.
3. Test concurrent activation/deactivation, lease renewal/expiry/recovery, and stale-owner rejection using Central MySQL server time and the approved 120s/30s policy.
4. Simulate DB timeout, unavailable table, malformed row, package-identity mismatch, dependency invalidity, unknown plugin, and stale generation. Verify each fails closed for plugins and Core remains available.

### Config, route, and all entry points

1. Test Laravel config cache on/off. Prove when plugin configuration becomes available relative to provider registration and service resolution; reject claims that a post-config overlay affects services already constructed.
2. Test uncached and cached route loading. Prove exact active plugin route set is loaded, inactive routes are unreachable, and route cache generation/release match the activation snapshot.
3. Exercise route, console command, event listener, scheduled task, queue/job, and any other entry points actually supported by the runtime contract. If an entry point is unsupported, explicitly forbid it rather than leave a bypass.
4. Change generation during a running node boot and between artifact build and publication. Verify stale artifacts cannot be consumed and no fallback selects an unverified pair.
5. Crash at each publication step; after restart, only a complete, digest-verified artifact set is reachable. Verify Core routes remain usable while plugin routes stay unavailable.

### Deployment topology and readiness

1. Single-node: exercise the full isolated lifecycle, restart, cache build, stale generation, and DB outage behavior.
2. Multi-node: two or more isolated app nodes use one disposable Central MySQL database but distinct node IDs, release identities, and local cache directories. Exercise concurrent promotions/recovery and independently verify each node's readiness.
3. Demonstrate required-node inventory and prevent traffic/plugin-route readiness claims until every required node reports the exact expected release, generation, and artifact digests.
4. Do not claim cPanel/shared-hosting or VPS/dedicated support without environment-specific acceptance results. Do not claim Central DB HA/failover behavior until its pending owner decision and tests are complete.

## 8. Risks and unresolved questions

- Does the after-`RegisterProviders` hook meet the required security boundary if all trusted Core provider `register()` callbacks already ran? This is acceptable only while plugin package providers remain structurally excluded and Core providers are trusted.
- Should custom plugin `register()` run before Core `boot()`, and how can custom plugin `boot()` run after dependencies without losing the pre-entry-point gate? A precise lifecycle order and failure isolation contract is required.
- Is plugin config limited to lazy runtime lookups, or must it influence Laravel provider registration/config cache? The latter is not supported by the demonstrated post-config boundary.
- How are plugin routes represented in `route:cache` and consumed against the same activation generation? Route cache callback order and atomic artifact-pair publication remain unproven.
- What exact runtime capabilities are permitted in `PluginContext`? The current interface has identity only; adding route/command/listener APIs requires a separate contract decision.
- How is activation snapshot validity enforced after boot and during long-running workers? A generation change must invalidate/stop stale plugin execution, not merely hide routes on new requests.
- P-03 defines lease timing policy but does not supply implementation/schema. P-04 cannot rely on a lock or snapshot until their separately authorized implementation passes concurrency tests.
- Shared-hosting support for Central MySQL access, secure credentials, worker lifecycle, cache publication, and node readiness has not been tested.
- No alternative was exercised against MySQL, multiple app nodes, route cache, plugin callbacks, or production deployment.

## 9. Evidence and validation record

Inspected installed Laravel 12 source and current repository contracts listed in sections 2 and 3. PDO driver enumeration reported `mysql` and `sqlite`; no connection was attempted. Reviewed the existing P-04 feasibility plan and its NO-GO findings.

No new prototype was necessary to establish the comparison: the existing feasibility prototype already demonstrated the earlier after-configuration ordering only, while current Laravel source establishes the provider registration/boot boundary. The after-`RegisterProviders` alternative has **not** been integration-tested; it remains an acceptance requirement, not a passing result.

No tests, Composer validation, build, migration, seeder, database connection, or application mutation was run for this documentation-only investigation. Documentation validation is limited to checking the reviewed source paths and the final Git diff/status. The current worktree contains many pre-existing modified and untracked files; they were preserved. Only this new investigation document is intended to be added by this task.

## 10. Final recommendation

**NO-GO for P-04 implementation.** Preserve Option B's current provider-discovery exclusion as a required invariant and investigate a B+C controlled runtime adapter next. Do not implement the adapter until an isolated Laravel HTTP/console prototype proves callback order, DB failure behavior, active-provider isolation, config and route cache semantics, generation/fencing checks, all entry-point guards, and Core availability. If those acceptance tests cannot be met, stop and return to architecture review. P-04 remains **PENDING**; no multi-node support is claimed.
