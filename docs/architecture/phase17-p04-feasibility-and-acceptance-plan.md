# Phase 17 P-04 Feasibility and Acceptance Test Plan

**Project:** Laravel Master Core  
**Status:** Feasibility investigation complete; P-04 remains **PENDING**.  
**Recommendation:** **NO-GO** for implementation of the current, unqualified route/config artifact-pair proposal.  
**Scope:** Isolated prototype and acceptance planning only. No production architecture or implementation is approved here.

## 1. Architecture under investigation

Option A is **Pre-Bootstrap Transactional Pointer Resolution + Immutable Cache Artifacts**. A trusted pointer would identify one immutable route/config artifact pair using at least node identity, release identity, activation generation, operation identity, fencing token, and artifact digests. A node would verify the complete pointer and both artifact bytes before making plugin routes/configuration available. Invalid or unavailable pointer state must fail closed for third-party plugin behavior while Core remains available.

This prototype separates the pointer verifier from artifact storage and Laravel. Most pointer and fencing scenarios use in-memory fakes. A separate isolated fixture boots the installed Laravel 12 bootstrap classes with a sentinel ordinary package provider. It uses a temporary config cache and Composer package manifest, does not load a Master Core plugin provider, and does not connect to a database.

P-04 remains pending in the owner approval matrix. The prototype does not authorize changes to the Stage 17.2 bootstrap guard, schema, migrations, production configuration, deployment, or cache publication.

## 2. Laravel source evidence and lifecycle findings

Inspected source paths are relative to the repository root. Line references identify the installed source in this checkout and may shift with a later framework update.

| Source | Evidence and implication |
|---|---|
| `bootstrap/app.php:1-25` | The existing Stage 17.2 code creates the Application, invokes `PluginProviderMetadataGuard::validateAndRefresh($app->make(PackageManifest::class))`, then returns the Application. This integration was inspected and left unchanged. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:234-245, 289-291` | `Application::configure()` creates the builder and registers configured bootstrap components. `PackageManifest` is container-bound with the application base path and package-cache path. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Configuration/ApplicationBuilder.php:489-492` | `create()` returns the Application; it does not run the HTTP or console kernel bootstrappers. Thus the current Stage 17.2 guard runs before kernel bootstrap begins. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Http/Kernel.php:43-50` | HTTP boot order is `LoadEnvironmentVariables`, `LoadConfiguration`, `HandleExceptions`, `RegisterFacades`, `RegisterProviders`, then `BootProviders`. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php:120-128` | Console boot has the corresponding sequence, with `SetRequestForConsole` between facades and provider registration. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:335-345, 354-382` | The Application dispatches bootstrapped events after each bootstrapper and exposes `afterBootstrapping()`. An isolated hook after `LoadConfiguration` can run before later bootstrappers. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/LoadEnvironmentVariables.php:20-30` | Laravel loads `.env` unless configuration is cached; with cached configuration it returns early. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/LoadConfiguration.php:28-67` | The normal Laravel config cache is required at lines 41-45, before the `LoadConfiguration` completion hook. The config repository is installed after that read. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/RegisterFacades.php:18-28` | Package aliases are read from `PackageManifest` before provider registration. The existing plugin validator forbids plugin provider auto-discovery but does not, by itself, prove a selected plugin artifact pair is applied here. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/RegisterProviders.php:30-37` and `Application.php:863-873` | Configured and package-discovered providers are loaded at this boundary. `Application::registerConfiguredProviders()` obtains package providers from `PackageManifest` and hands the list to `ProviderRepository`. |
| `vendor/laravel/framework/src/Illuminate/Foundation/PackageManifest.php:101-138` | The package manifest is lazily required or built from Composer `installed.json`; its provider/alias arrays are then consumed by Laravel. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Support/Providers/RouteServiceProvider.php:51-66, 141-152` | Route cache selection occurs through `routesAreCached()` during route-provider registration; the cached routes file is required from an application `booted` callback. This is later than provider registration, but no selected-pair loading integration was exercised. |
| `vendor/laravel/framework/src/Illuminate/Foundation/Application.php:299-305` and `vendor/laravel/framework/src/Illuminate/Database/DatabaseServiceProvider.php:41-67` | The Application constructor registers base event/log/context/routing providers. The database manager/factory bindings are registered by `DatabaseServiceProvider`, which is part of configured provider registration, not available as the normal `db` service at the proposed after-config/pre-provider hook. A pre-provider database read would need an explicitly designed bootstrap connection path; that was not implemented or tested. |
| `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | Stage 17.2 validates installed Composer metadata and refreshes Laravel's package provider manifest. It is filesystem/metadata validation, not activation-pointer resolution, DB access, or route/config artifact selection. |
| `packages/core/plugin-runtime/src/Discovery/ComposerPluginDiscovery.php` and `PluginManifestValidator.php` | Discovery reads installed plugin metadata and manifests as data, selects only `master-core-plugin` packages, and does not instantiate provider classes. Validation forbids Laravel provider auto-discovery. |

### Lifecycle conclusion

The installed Laravel lifecycle offers a real **ordering slot** after environment/configuration loading and before facades/provider registration. The isolated fixture demonstrates that an `afterBootstrapping(LoadConfiguration::class, ...)` hook executes before a package provider's `register()` callback.

That ordering result does not make the full Option A feasible by itself. Laravel has already selected and required its ordinary global config cache before the hook. Also, Laravel's usual database manager has not yet been registered. Therefore a pointer that chooses Laravel's global config cache cannot be resolved at the demonstrated hook and then retroactively select that file. A pre-provider DB read would require an explicit bootstrap-safe connection strategy or a different artifact contract. Neither has been approved or tested. A plugin-specific config overlay and a route-cache path selection may be possible, but their exact loading and trust boundaries are not defined or demonstrated.

## 3. Prototype structure and execution

Prototype file: `docs/architecture/prototypes/phase17-p04/feasibility.php`

It contains:

- An in-memory immutable artifact store with content hashes.
- A fake pointer resolver that validates status, node, release, generation, fence, artifact presence, and digests.
- A fake publisher that validates owner, operation, fence, and generation before a single pointer assignment.
- An isolated Laravel fixture that uses the installed framework's `LoadEnvironmentVariables`, `LoadConfiguration`, `HandleExceptions`, `RegisterFacades`, and `RegisterProviders` bootstrappers. A temporary config cache and Composer manifest are generated under a unique OS temporary directory. The sentinel is an ordinary test provider, not a plugin provider.

Run command:

```powershell
& 'C:\newserver\xampp2\php\php.exe' 'docs/architecture/prototypes/phase17-p04/feasibility.php'
```

The prototype does not read application `.env` values, connect to MySQL, load application configuration, execute the real plugin runtime, alter real cache files, create migrations, or mutate application records. The isolated temporary Laravel fixture is retained outside the repository; the script does not delete it.

## 4. Prototype scenario results

| # | Scenario | Result | Evidence class / limitation |
|---:|---|---|---|
| 1 | Valid pointer selects matching immutable route/config pair | **PASS** | In-memory fake only. |
| 2 | Stale generation rejected | **PASS** | In-memory fake only. |
| 3 | Stale fencing token rejected | **PASS** | In-memory fake only. |
| 4 | Missing artifact fails closed | **PASS** | In-memory fake only. |
| 5 | Corrupted artifact fails digest verification | **PASS** | In-memory fake only. |
| 6 | Invalid/incomplete pointer fails closed | **PASS** | In-memory fake only. |
| 7 | Pointer resolution failure does not fall back to an unverified artifact | **PASS** | Fake control flow only; production fallback behavior not exercised. |
| 8 | Core availability is distinct from blocked plugin availability | **PASS** | Fake state model only; actual HTTP/console error handling not exercised. |
| 9 | Stale owner cannot publish after a newer fencing token is accepted | **PASS** | Sequential fake only; no database transaction or concurrent process. |
| 10 | Incomplete route/config pair cannot replace the single published pointer | **PASS** | Single-process fake assignment only; no filesystem or database atomicity proven. |
| 11 | Node readiness is independently bound to node identity | **PASS** | In-memory fake only; no actual nodes. |
| 12 | Laravel hook after config and before package provider registration | **PASS** | Actual installed Laravel 12 classes in an isolated fixture; observed order was pointer-check hook, then sentinel provider registration. No MySQL or plugin provider involved. |

Prototype result: **12/12 scenarios passed**. These results are not evidence of transactional MySQL concurrency, shared-database behavior, filesystem publication atomicity, production cache loading, or multi-node support.

## 5. Acceptance matrix

| Area | Required acceptance test | Current status |
|---|---|---|
| Bootstrap ordering | Boot isolated app with a hook after configuration and prove it runs before package provider registration; repeat for HTTP and console kernels. | **PARTIAL PASS:** HTTP-style bootstrapper sequence was exercised; console sequence only source-inspected. Add a separate console fixture test. |
| Pointer schema/validation | Reject missing fields, unknown schema versions, malformed node/release IDs, negative generation/fence, and incomplete artifact tuples. | **PARTIAL PASS:** basic incomplete pointer tested with fake; production pointer contract/schema not approved. |
| Artifact integrity | Verify both immutable artifacts before exposing either; reject digest mismatch, symlink/path escape, missing files, or changed bytes. | **PARTIAL PASS:** in-memory digest and missing-file checks passed; real filesystem path and symlink checks are unverified. |
| Generation consistency | Read generation and pointer in one authoritative DB snapshot; force pre/post commit interleavings and prove no mixed revision. | **NOT VERIFIED:** requires isolated MySQL concurrency tests. |
| Fencing/ownership | Race stale owner N against successful acquisition N+1; prove every publish/commit boundary rejects N after N+1. | **NOT VERIFIED:** fake sequential check passed; transactional/concurrent enforcement is unverified. |
| Cache selection | Prove the exact selected route/config pair is what Laravel loads, before plugin provider callbacks, with no fallback or time-of-check/time-of-use gap. | **NOT VERIFIED:** no production-like cache-loader adapter or artifact pair was exercised; global config cache is read before the demonstrated DB-ready hook. |
| Fail closed | Inject DB timeout, malformed pointer, missing artifact, and digest failure; verify Core routes remain available and plugin providers/routes do not load. | **PARTIAL PASS:** fake plugin/Core state separation passed. Actual Laravel HTTP/console failure behavior is unverified. |
| Safe mode | Enable safe mode and prove zero third-party provider callbacks across normal boot and cache build. | **NOT VERIFIED:** no runtime adapter exists in this stage. |
| Crash recovery | Crash before pointer commit, during pointer update, after commit, and between artifact writes; restart and prove only a verified old/new complete pair is reachable. | **NOT VERIFIED:** fake incomplete-pair behavior only; no crash injection or persistent store. |
| Single-node | Repeat pointer resolve, stale generation/fence, and failure behavior on an isolated single-node host. | **NOT VERIFIED:** no application integration test. |
| Multi-node | Use at least two isolated app nodes sharing an isolated Central MySQL database, with independent local caches/releases; test concurrent acquire/promote/recovery and node readiness. | **NOT VERIFIED:** no database or nodes used. |
| Hosting matrix | Demonstrate the supported mechanism under cPanel/shared-hosting constraints and VPS/dedicated deployment. | **NOT VERIFIED:** hosting behavior not exercised. |

## 6. Required future acceptance tests

### MySQL concurrency and transaction tests

Use a dedicated disposable MySQL 8+ database, never the configured application database. Use at least two independent connections/processes and barriers to test:

1. Snapshot starts before activation commits and returns the complete prior generation and pointer.
2. Snapshot starts after commit and returns the complete new generation and pointer.
3. No snapshot combines a generation from one transaction with artifacts or activation rows from another.
4. Competing lease acquisition, renewal, expiry, recovery, and fencing updates serialize correctly using Central MySQL server time.
5. A stale operation loses ownership and cannot publish an artifact pointer or commit related state after a higher fencing token is accepted.
6. Renewal at/after expiry is rejected; database outage/timeout produces fail-closed behavior.

### Laravel loader integration tests

In a separate Laravel host fixture with the real proposed adapter (not the active application's bootstrap):

1. Exercise HTTP and console boot separately and verify pointer resolution after base configuration is available but before package provider registration.
2. Prove which database connection is available at that hook and document how it is created without loading third-party providers.
3. Test normal Laravel global config cache behavior. Explicitly prove whether the selected plugin config is a separate overlay or the global cached config; do not conflate the two.
4. Prove Laravel consumes the selected route artifact and any plugin config artifact, not merely that the pointer parser returns paths.
5. Assert invalid/missing pointer failures block plugin providers and plugin routes while Core routes remain available.
6. Assert no unverified fallback path is read and no package provider is auto-discovered.
7. Repeat with cached and uncached config, cached and uncached routes, console `package:discover`, and normal framework/Core providers.

### Multi-node and crash tests

Use at least two isolated application nodes sharing only a disposable Central MySQL database. Each node must use a distinct node ID, local immutable artifact directory, and release identity. Test:

- One node ready while another is missing/corrupt/stale; readiness must remain node-local.
- Concurrent promotion, stale fencing token rejection, explicit stale lease recovery, and database failover/outage behavior.
- Process termination before artifact completion, after both immutable files are written, before DB pointer commit, during/after commit, and before readiness report.
- Restart recovery from each crash point and proof that neither mixed pairs nor stale-owner artifacts become available to plugin routes.
- Required-node inventory checks before traffic is reopened.

No such tests were run in this feasibility task.

## 7. Security and stale-owner requirements

- Treat the pointer as untrusted input until its schema, identity, generation, owner/fence, and both artifact digests validate.
- Artifact identifiers must resolve only beneath a controlled immutable artifact root; reject symlinks, traversal, mutable aliases, and untrusted PHP files.
- A digest proves byte identity, not provenance. Only artifacts created by an approved trusted build path may be selected.
- The final ownership/fencing check must be at the side-effect boundary that changes the authoritative pointer or commits state, serialized with lease recovery/acquisition. A prior check alone is insufficient.
- After ownership loss or renewal uncertainty, the process must stop publication and state commits. It must not continue under a stale local belief.
- Missing/unavailable state, DB errors, generation mismatch, incomplete artifacts, and unknown pointer versions fail closed for third-party plugins while preserving Core availability.
- Never execute third-party provider code during Composer discovery or pointer validation.

## 8. Known limitations and recommendation

### Demonstrated

- Installed Laravel source places configuration loading before facades/provider registration.
- Laravel exposes an after-`LoadConfiguration` hook, and an isolated actual Laravel 12 fixture proved that hook precedes package provider registration.
- Laravel reads its global config cache within `LoadConfiguration`, before that hook.
- Laravel's ordinary database manager bindings are added by the database service provider during configured provider registration; they are not shown to be available through the normal `db` service at the after-config/pre-provider hook.
- Laravel's route cache is required later through `RouteServiceProvider` after providers are registered.
- The isolated fake pointer model passed 11 pointer/fencing/pair/readiness scenarios.

### Not demonstrated

- A bootstrap-safe connection to the authoritative Central MySQL database before providers.
- MySQL transaction isolation, concurrent lease fencing, server-time expiry, or failover behavior.
- Selection and consumption of a real immutable route/config pair by Laravel.
- Whether the config artifact is a plugin-only overlay or Laravel's global config cache, and how it is selected safely.
- Filesystem immutability/atomicity, crash recovery, route guard behavior, actual Core availability, cPanel hosting, or any multi-node operation.

### Recommendation: NO-GO for current Option A implementation

The ordering hook itself is feasible, but that is insufficient to approve the selected end-to-end artifact architecture. Laravel's global config cache has already been selected and loaded before the demonstrated DB-ready hook, while the normal database manager is not yet registered. The prototype also does not show Laravel consuming a pointer-selected pair. Until the owner-approved artifact definition explains how configuration selection works at this boundary and an isolated Laravel integration test proves exact pair consumption with fail-closed behavior, do not implement Option A or claim P-04 feasibility. A revised proposal may separately evaluate a plugin-only config overlay, but that is an unresolved design option, not an approved change.

P-04 remains **PENDING**. This recommendation is not an authorization to modify `bootstrap/app.php`, add an adapter, create schema/migrations, or deploy.

## 9. Files and safety record

Created for this task:

- `docs/architecture/prototypes/phase17-p04/feasibility.php` - isolated fake scenarios and Laravel bootstrap fixture.
- `docs/architecture/phase17-p04-feasibility-and-acceptance-plan.md` - this evidence and future acceptance plan.

No application source, existing tests, Stage 17.2 integration, Composer files, configuration, migrations, databases, plugin state, users, permissions, settings, or audit history were changed. No Composer operation, migration, seeder, or database connection was used. The prototype creates a unique temporary Laravel fixture outside the repository and leaves it in place.
