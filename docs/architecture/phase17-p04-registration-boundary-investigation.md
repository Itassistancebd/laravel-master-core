# Phase 17 P-04 — Core-Owned Plugin Registration Boundary Investigation

**Project:** Laravel Master Core

**Status:** Isolated investigation complete. P-04 remains **PENDING**.
**Decision:** **GO** for the next isolated prototype of a declarative contribution registry; **NO-GO** for production implementation or any claim that arbitrary third-party PHP is sandboxed.

## 1. Objective and scope

This investigation evaluates whether the host can require plugin routes to carry identity and activation metadata, reject direct route registration, and deny stale routes at dispatch. All work is confined to this report and `docs/architecture/prototypes/phase17-p04-registration-boundary/boundary.php`.

The prototype uses Laravel's installed Router, Route facade, HTTP kernel, Console kernel, and provider callback lifecycle. Activation, ownership records, and cache metadata are in-memory fakes. It does not load or modify the production bootstrap and does not connect to a database.

## 2. Candidate designs

| Design | Security boundary | Laravel fit and cache behavior | Hosting/topology | Failure isolation and complexity |
|---|---|---|---|---|
| **A. Scoped Router interception, Core registrar, staged route collection** | Replacing the host Router with an instrumented subclass can reject `Route` facade and Router API calls made while a plugin callback has a trusted plugin scope. A private Core registrar can tag routes with that scope's identity/generation. Dispatch can require a separate trusted ownership record. This does not stop arbitrary PHP from bypassing the subclass, retaining references, mutating other services, or executing code itself. | Uses Laravel Router extension points, but the replacement must be installed before every consumer resolves the normal router. Route ownership must survive route-cache build/load in a separate validated manifest. Cached route metadata alone is not a trusted source. | A single-process implementation could run on shared hosting, but safe initialization and cache handling are complex. A future multi-node deployment still needs central generation and per-node cache readiness checks. | Supported route definitions can be staged and discarded after callback failure. Other PHP side effects are not rolled back. Moderate-to-high integration complexity; no general sandbox. |
| **B. Declarative plugin contribution manifest with Core-owned route/command registries** | Plugins provide data descriptors. Core validates plugin identity and schema, constructs every supported route/command registration, and holds ownership in a Core registry. Missing, forged, mismatched, inactive, stale, or unavailable ownership fails closed. No plugin provider registration callback runs to mutate Laravel during discovery/boot. This is the strongest boundary for the explicitly supported entry points, but it is not a sandbox for arbitrary PHP executed later by a handler. | Most compatible with Laravel if Core compiles descriptors into routes with a versioned ownership manifest and validates the manifest/generation before dispatch. Config contributions can be declarative and validated. Route cache integration still requires a Laravel-generated cache and restart test. | Feasible for single-node shared hosting because it requires no resident daemon. It can be designed for both topologies; multi-node safety remains unproven until central generation, cache publication, and readiness acceptance tests pass. | Invalid contributions can be rejected before registration, and route changes can be built as a complete replacement. Callback side effects are removed from registration. Higher up-front contract work, lower runtime ambiguity. |
| **C. Separate process/OS sandbox for executable plugin bootstrap** | Can isolate process memory and restrict filesystem/network capabilities only when the OS/runtime provides effective user, filesystem, syscall, and network boundaries. A child PHP process alone is not sufficient if it shares credentials and unrestricted host access. | Poor fit with Laravel's normal in-process ServiceProvider lifecycle; would require an RPC/contribution protocol and separate worker operations. Cache publication still needs a trusted Core artifact boundary. | Usually unsuitable for ordinary shared hosting/cPanel; VPS/dedicated deployments could support a separately operated sandbox, but that is outside approved scope. Multi-node adds orchestration and deployment requirements. | Strongest potential isolation but highest operational complexity. Not prototyped and not selected for this project stage. |

### Recommendation

Prototype **Design B** next. Treat plugin package PHP as trusted executable code, not as hostile code that Laravel can sandbox. For the registration boundary, accept only validated declarative contributions and keep provider callbacks out of discovery and route compilation. Do not expose the host Router, event dispatcher, scheduler, queue manager, or mutable container as plugin registration capabilities.

Design A can be a compatibility adapter for a constrained trusted-plugin contract, but it cannot make bypass impossible when arbitrary PHP executes in the same process. Design C would require a separate hosting and operational approval.

## 3. Registration API candidate and bypass results

The prototype API is represented by `P04OwnedRegistrar`. The trusted scope supplies the immutable plugin ID and generation; route methods do not accept a caller-provided owner ID. `P04BoundaryRouter` rejects ordinary route additions during a plugin callback and rejects route additions outside explicit Core/plugin registration scopes. The Core API stamps the route and writes a separate owner record. The dispatcher requires that owner record, checks route metadata against it, and checks the current activation snapshot immediately before invoking the handler.

| Attempt | Result | Evidence/limit |
|---|---|---|
| Direct `Route::get()` in plugin provider registration | **PASS — rejected** | Facade resolves to the boundary Router; no route was added. |
| Direct `$router->get()` / `addRoute()` in plugin provider or boot callback | **PASS — rejected** | Both calls throw before route insertion. |
| Plugin route through Core registrar | **PASS — accepted with trusted owner** | Registrar has no owner argument; route default and owner record use the scoped plugin ID/generation. |
| Caller supplies forged route default | **PASS — overwritten** | The trusted API owner replaces caller-supplied plugin identity. |
| Provider direct route attempt followed by boot callback | **PASS — denied; API route allowed** | Direct registration attempts fail; the one route registered through the Core API remains correctly tagged. |
| Late/unscoped Router add or route collection replacement | **PASS — rejected** | The strict prototype requires Core-controlled registration/cache-load/restore scopes. |
| Direct `RouteCollection::add()` bypass | **PASS — handler denied** | The raw route enters the mutable collection, bypassing `addRoute`, but has no trusted owner record; dispatch returns 404 without calling the handler. This is a registration interception bypass, not an execution bypass in this prototype. |
| Cached route predating activation rejection | **PASS — fake cache manifest** | The synthetic cached route remains in the collection but dispatch denies it for inactive, stale-generation, safe-mode, unavailable, and missing activation state. Handler count does not change. |
| Cached route missing trusted owner record | **PASS — denied** | Route dispatch returns 404. |
| Cached route with forged/mismatched owner metadata | **PASS — denied** | Owner manifest says plugin A while route defaults say another identity; dispatch returns 404. |
| Core route registration | **PASS** | Explicit Core-owned route executes while plugin safe mode and snapshot-unavailable flags are set. |

These results apply to this test Router and in-memory ownership manifest. They do not prove the production host can ensure every code path uses this Router or that a cache manifest is authentic. A plugin can execute arbitrary PHP, instantiate another Router, mutate objects it can access, call other container services, or run code directly. In-process controls cannot turn untrusted PHP into a sandbox.

## 4. Arbitrary PHP side effects and staging boundary

The prototype stages the route collection and ownership registry, restoring both when plugin boot throws. A controlled fixture also adds a container instance, changes global state, and registers an event listener before throwing. Route state is restored; those other effects remain. The event listener remains callable after the failure.

| Registration/effect type | Can this route staging discard it? | Required treatment |
|---|---|---|
| Core-owned route descriptors and route ownership records | **Yes, in prototype** | Build in a private candidate registry; publish the complete route/owner generation together only after validation. |
| Direct Router/Facade route calls during scoped callbacks | **Rejected by prototype subclass** | A production design must guarantee the instrumented host Router is the only registration path. This cannot be assumed for arbitrary in-process PHP. |
| Direct route collection mutation | Collection insert can bypass interception; **execution denied** without trusted owner record | Use immutable Core-built registry/dispatch validation. Do not trust route defaults or mutable collection membership alone. |
| Global/static state | **No** | Avoid executing plugin registration code; process isolation is needed for hostile-code containment. |
| Event/listener registration | **No** for direct dispatcher mutation | Accept declarative listener descriptors through a Core registry and dispatch through activation checks. |
| Container bindings/singletons | **No** | Do not permit arbitrary plugin provider binding callbacks as a reversible operation. Use validated service descriptors only where necessary. |
| Scheduled tasks | **No** for arbitrary scheduler mutation | Require a declarative schedule registry and activation check at invocation; otherwise mark unsupported. |
| Queue jobs/workers | **No** for arbitrary queue registration or already dispatched work | Require a Core-owned job registry and activation/generation gate at enqueue and execution; otherwise unsupported. |
| Filesystem or external network/process effects | **No** | Cannot be reliably rolled back. Restrict through OS capabilities for a true sandbox or treat plugin code as trusted. |

Commands, events, schedules, queues, configuration, and other provider side effects are not made safe merely by protecting HTTP routes. The current `PluginContext`/provider architecture does not define these controlled APIs. They must remain unsupported until each has a declarative registration and invocation boundary with tests.

## 5. HTTP and Console lifecycle findings

The isolated probe used actual Laravel 12 HTTP and Console kernels. It observed the after-`RegisterProviders` callback before provider boot, then exercised an HTTP Core route and a Core sentinel Console command. Both lifecycle checks passed; no database connection was made.

The route-registration prototype itself uses an actual Laravel `Router` and `Route` facade instance, but it is a fixture router, not a Router replacement integrated into production `bootstrap/app.php`. It does not prove all Laravel providers, packages, aliases, or route-cache consumers would use the replacement instance.

Provider `register()` and `boot()` callbacks in the existing B+C proposal run before Laravel's configured Core provider `boot()` callbacks. A plugin dependency on services initialized only during Core provider boot is therefore not supported without a revised ordering/contract. Console command dispatch lifecycle was exercised for a Core command only; plugin Console contributions remain unsupported.

## 6. Cache and activation-guard findings

The synthetic cache test preserves a route ownership manifest independently from route defaults. At dispatch, the candidate guard checks trusted ownership, matching route identity/generation, and current fake activation state. Inactive, missing, stale-generation, safe-mode, and unavailable states return 404 without executing the plugin handler. A Core route remains available.

The cache fixture is assembled from Laravel Route objects and a fake ownership manifest; it is **not** produced by Laravel's `route:cache` command and is not a separate application process. No database-backed activation snapshot, manifest signature, cache generation race, restart behavior, or distributed consistency was tested. A cache file's plugin identity metadata cannot itself be treated as authoritative without a verified Core-owned manifest/pointer and generation check.

Config overlays are not validated by this investigation. The previous P-04 prototype showed that an after-RegisterProviders overlay is too late for values already consumed during provider registration. Configuration must use a separate declarative contract and cache tests.

## 7. Test results

Prototype: `docs/architecture/prototypes/phase17-p04-registration-boundary/boundary.php`

- PHP syntax check: passed.
- Isolated boundary runner: **11 PASS, 0 FAIL, 11 total checks**.
- Coverage includes Route facade, Router calls from provider/boot, trusted API identity, forged/missing owner, collection mutation, cached stale state, safe mode, unavailable snapshot, failed-plugin route restoration, Core route availability, and actual Laravel HTTP/Console callback order.
- Activation and cache ownership are fake/in-memory. No MySQL, SQLite, migration, seeder, concurrent process, Laravel-generated route cache, or production bootstrap was used.
- The test proves the API/router prototype behavior, not resistance to malicious same-process PHP or every possible Laravel registration path.

## 8. Remaining limitations and risks

1. Arbitrary PHP can access framework services and cannot be rolled back or sandboxed by a Router subclass.
2. The production app cannot yet prove it replaces the Router before every provider/package resolves it.
3. Cached route ownership is only represented by an in-memory fake manifest; Laravel-generated cache publication, integrity, process restart, and stale generation are unverified.
4. The prototype's route fingerprint and manifest are feasibility fixtures, not an approved artifact format or cryptographic integrity design.
5. Multi-node generation, central database consistency, per-node cache readiness, deployment fencing, and cache publication remain untested.
6. Plugin Console commands, event listeners, schedules, queue jobs/workers, config contributions, and other entry points remain unsupported.
7. Shared-hosting/cPanel compatibility is architectural assessment only; no deployment environment was tested.

## 9. Recommended next isolated prototype

Prototype **Design B: declarative contribution manifest** in a new isolated fixture stage. It should:

1. Parse a fake plugin manifest as data without executing provider code.
2. Resolve its immutable plugin ID and Composer package identity from trusted discovery data.
3. Reject unknown fields, forged ownership, duplicate routes, missing handlers, invalid dependencies, and incompatible versions.
4. Compile a private Core-owned route registry and owner manifest from validated descriptors.
5. Test active/inactive/stale/missing/unavailable state against both uncached routes and a Laravel-generated `route:cache` artifact in a separate fixture process.
6. Verify Core routes remain callable and rejected plugin handlers do not execute.
7. Keep commands, events, schedules, queues, and config contributions explicitly unsupported unless the same declarative activation boundary is separately prototyped.

The next prototype must not change production bootstrap, plugin package source, database schema, Composer files, or activation persistence without separate authorization.

## 10. GO/NO-GO decision and preservation

**GO** to the next isolated investigation of declarative contributions and Laravel-generated cache behavior. The prototype demonstrates a useful Core API and dispatch gate, but also proves that Route facade interception alone is insufficient: `RouteCollection` can be mutated directly, and arbitrary PHP side effects survive failures.

**NO-GO** for production registration-boundary implementation. No production Router replacement, provider contract, cache manifest, database activation integration, or deployment design has been approved or proven. P-04 remains **PENDING** pending owner review and separate implementation authorization.

Only the dedicated report and prototype under the approved P-04 prototype area were created for this investigation. Existing Stage 17.2, previous P-04 prototype/report, application source, bootstrap, Composer files, database, user/security/audit/plugin data, branding files, and other worktree changes were preserved. No migration, seeder, dependency operation, database connection, stage, commit, or cleanup was performed.
