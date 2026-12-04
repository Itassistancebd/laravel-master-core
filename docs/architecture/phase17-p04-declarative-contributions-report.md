# Phase 17 P-04 — Declarative Plugin Contributions Feasibility Report

**Project:** Laravel Master Core  
**Status:** Isolated feasibility prototype complete. **P-04 remains PENDING.**  
**Production decision:** **NO-GO** until the contracts, persistence, deployment controls, and acceptance evidence receive separate review and implementation approval.

## 1. Scope and prior findings

The approved registration-boundary report and prototype were read before this work. The previous finding remains: Router interception cannot contain arbitrary same-process PHP; direct `RouteCollection` mutation can bypass interception, and container/global/event side effects are not rolled back after a provider failure. The earlier 11-check prototype was rerun with the checkout-compatible PHP 8.4.27 runtime and passed **11/11**.

This experiment is confined to `docs/architecture/prototypes/phase17-p04-declarative-contributions/` and this report. It did not change production application code, `bootstrap/app.php`, Plugin Runtime source, Composer files, dependencies, databases, or the configured environment. Activation data is an in-memory fake. Plugin declarations are JSON values; no plugin package, provider, or plugin-supplied executable code is loaded.

## 2. Declarative contract and schema tested

The prototype accepts one JSON document with this outer shape:

```json
{
  "schema_version": 1,
  "contributions": [
    {
      "type": "http_route",
      "id": "http.home",
      "schema_version": 1,
      "config": {
        "method": "GET",
        "path": "/plugin/fixture",
        "handler_id": "fixture.http"
      },
      "activation_generation": 9,
      "ownership": {
        "plugin_id": "com.example.fixture",
        "composer_package": "example/master-core-plugin-fixture"
      }
    }
  ]
}
```

The trusted plugin ID and Composer package identity are passed separately by the Core fixture (`P04TrustedPlugin`). A declaration's ownership block must exactly match that trusted descriptor. It cannot choose its own trusted identity. A schema-versioned contribution also has a stable ID, type-specific validated configuration, and the activation generation under which it was staged.

Four data-only contribution types were exercised:

| Type | Tested config | Execution boundary |
|---|---|---|
| `http_route` | GET method, constrained path, Core handler ID | Core-created Laravel route/controller dispatches through the activation guard. |
| `console_command` | fixed command signature, Core handler ID | Core-owned Laravel command calls the activation guard. |
| `event_listener` | allowlisted event name, Core handler ID | Core-owned listener calls the activation guard. |
| `scheduled_task` | constrained cron expression, Core handler ID | Core-owned scheduled callback calls the activation guard. |

Handler IDs resolve only in the prototype's Core-owned handler catalog. Declarations do not carry closures, class names, PHP expressions, serialized objects, provider names, or arbitrary callbacks. Contribution IDs are unique within a plugin document and across that plugin's staged set. Unknown fields and extra type-specific configuration fields are rejected. All validated declarations for a plugin are staged atomically; an invalid declaration leaves none of that document staged.

This is a feasibility schema, not an approved public Plugin API schema. Its example IDs, handler catalog, route path and cron constraints are intentionally fixture-specific.

## 3. Staging, activation, and dispatch behavior

The prototype follows this sequence:

1. Receive parsed declaration bytes plus a trusted Core descriptor and a candidate generation.
2. Decode JSON and reject malformed documents, unsupported versions, unknown fields/types, duplicate IDs, invalid type configuration, generation mismatch, or forged/missing owner metadata.
3. Stage validated declarations in a private Core-owned registry. A plugin's staged declarations are not partially published if its document fails validation.
4. At dispatch, check safe mode, snapshot availability, active state, immutable plugin ID, expected Composer package identity, contribution generation, activation-row generation, and snapshot generation.
5. Only then resolve the allowlisted Core handler ID and invoke it.

An invalid plugin is rejected independently from a healthy plugin. Synthetic checks reject inactive, missing, stale-generation, package-mismatched, safe-mode, and unavailable snapshots before invoking a handler. In the Laravel HTTP fixture, a stale cached route returns 404 while a Core route still returns 200.

The activation snapshot is fake/in-memory. The prototype does not establish database authority, transaction isolation, cache-generation races, or cross-node consistency.

## 4. Laravel 12 integration findings

The fixture used the installed Laravel framework and actual HTTP and Console kernels, with isolated host roots under this prototype directory.

- **Uncached HTTP:** the real HTTP kernel served a Core route and a declared plugin route using a Core-owned controller and handler registry.
- **HTTP fail-closed behavior:** an old generation was rejected with 404 while a Core route remained available.
- **Laravel route cache:** the prototype invoked Laravel's real `route:cache`, confirmed the generated route artifact, loaded it through a fresh fixture application bootstrap, and verified that the stale plugin route returned 404 while the Core route returned 200.
- **Console:** the real Laravel Console kernel resolved and invoked a Core-owned command. Its plugin contribution callback passed through the same runtime guard.
- **Events:** Laravel's `Illuminate\Events\Dispatcher` registered a Core-owned listener adapter and the event dispatch invoked the guarded handler.
- **Scheduling:** Laravel's `Schedule` accepted a Core-owned guarded scheduled-task callback. The time-based scheduler did not execute the task; only declaration/registration was checked.
- **Provider ordering:** no third-party provider registration or boot method is run by this declarative path. The test does not replace or reorder normal Laravel/Core provider registration.

The route-cache test demonstrates this fixture's route-cache loading and dispatch check. It does not prove integrity or safety of a production ownership manifest, atomic multi-artifact promotion, or consistency across PHP-FPM/queue/Octane workers.

## 5. Validation and failure-isolation results

The executable prototype is `docs/architecture/prototypes/phase17-p04-declarative-contributions/prototype.php`.

**Result: 16 PASS, 0 FAIL, 16 total checks.** PHP 8.4.27 syntax validation passed. Coverage:

- Supported versioned declaration document and all four contribution types.
- Missing owner, unknown type, unsupported schema, forged owner, unsupported executable callback, and unexpected-field rejection.
- Duplicate identifier rejection without partial staging.
- Invalid-plugin isolation from a separate healthy plugin.
- Six fail-closed activation/identity modes.
- Actual Laravel HTTP and Console kernels.
- Actual Laravel-generated route cache and fresh application bootstrap.
- Actual Laravel event dispatcher and scheduler registration adapters.
- Core route availability during stale, safe-mode, and unavailable activation checks.

The validator tests are prototype logic checks. HTTP/Console/cache/event/scheduler checks use actual Laravel 12.71.0 framework components in isolated fixtures. No configured database was connected and no migrations or seeders ran. `git diff --check` completed with no whitespace errors; Git emitted only existing CRLF-to-LF working-copy warnings on unrelated modified files.

## 6. Arbitrary PHP execution boundary

The experiment shows that these four contribution kinds can be represented as data and registered by Core without invoking plugin provider `register()` or `boot()` callbacks. It does **not** sandbox plugin PHP. A plugin's eventual HTTP handler or other application code remains executable PHP and can still use any framework capability available to it, including:

- Container bindings and global/static state.
- Direct event registration outside this contribution registry.
- Filesystem, network, process, database, queue, and other service APIs.
- Direct Laravel or PHP APIs not routed through a declarative contribution.

Declarative registration narrows and makes auditable the supported registration surface. It is not a hostile-code isolation boundary. Plugin code must be treated as trusted host code unless a separately approved OS/process isolation design is implemented.

Additional limits:

- Event dispatch was tested in an actual dispatcher, but durable listener composition and listener cache behavior were not tested.
- A schedule declaration was registered, but scheduler invocation, overlap locks, and task failure isolation were not tested.
- The command is a Core-owned fixture command; dynamic public command naming, argument/options contracts, and command cache/listing behavior need a separate contract.
- Dependency graph resolution is not part of this contribution prototype; it remains governed by the existing Plugin Runtime resolver and requires integration acceptance tests.
- No application activation database, MySQL concurrency, multi-node deployment, all-node readiness, or shared-host deployment was exercised.

## 7. Architecture comparison

| Candidate | Boundary strength | Laravel compatibility | Hosting/topology | Cache behavior | Failure isolation | Complexity |
|---|---|---|---|---|---|---|
| **A. Declarative contributions with Core-owned registration and dispatch** | Strongest of these choices for the explicitly allowlisted contributions; no plugin provider callback is needed for registration. Still not a process sandbox for handler code. | Fits Laravel route, command, event, and scheduler APIs through Core-owned adapters; each requires a narrow contract and lifecycle-specific tests. | Compatible in principle with single-node/shared hosting because it needs no daemon. Can be designed for future multi-node, but activation and cache consistency remain unproven. | HTTP route cache passed a fixture test with stale dispatch rejection. Other cache artifacts and production atomic promotion remain unverified. | Invalid declaration isolation is strong at staging; runtime callback errors still require Core containment. | Highest contract/adapter work up front; registration behavior is explicit. |
| **B. Restricted plugin API with scoped Router interception** | Weaker: prior prototype caught facade/router calls, but direct collection mutation bypassed interception; arbitrary side effects persist. | Uses Laravel internals/extensions and needs strict boot timing. | Could run in-process on both target hosting types, but cannot enforce arbitrary PHP behavior. | Synthetic ownership checks passed; production cache and generation publication remain open. | Can isolate some route mutations, not general framework side effects. | Moderate initial effort but continuing bypass and rollback complexity. |
| **C. Process isolation for arbitrary plugin execution** | Potentially strongest only with real OS capability, filesystem, credential and network boundaries; a child process alone is insufficient. | Requires RPC/IPC and separate lifecycle from Laravel's in-process providers. | Poor fit for shared hosting; more plausible on controlled VPS/dedicated infrastructure. Multi-node orchestration would add requirements. | Requires a separate trusted artifact and dispatch protocol. | Strongest potential fault isolation when correctly configured. | Highest operations and deployment complexity. |

## 8. Recommendation and decision

**GO** for a further isolated Design A contract prototype that defines each contribution's public schema, namespacing/collision rules, dependency interaction, handler signature, authorization expectations, and safe failure response. Add acceptance tests for event/schedule execution, command input contracts, malicious/unknown fields, registry serialization/integrity, and fresh-process cache loading.

**NO-GO** for production implementation. Do not add lifecycle persistence, migrations, APIs, activation UI, provider booting, or claims of multi-node safety based on this report. P-04 remains **PENDING** until the owner reviews this evidence and separately authorizes implementation.

## 9. Exact artifacts and preservation

Created the prototype at:

- `docs/architecture/prototypes/phase17-p04-declarative-contributions/prototype.php`

The prototype also created isolated fixture-host files and Laravel-generated `packages.php`, `services.php`, and `routes-v7.php` cache artifacts under the same dedicated prototype directory. They were preserved in place; the runner uses unique fixture-host names and refuses to overwrite differing fixture files.

Created this report at:

- `docs/architecture/phase17-p04-declarative-contributions-report.md`

No other source, test, Composer, bootstrap, environment, database, user/security/audit data, branding image, or prior QA artifact was modified. Existing staged, modified, and untracked worktree changes were left untouched. No dependency operation, database operation, migration, seeder, stage, commit, push, reset, clean, or deletion was performed.
