# Stage 17 â€” Implementation Batch 2B: Execution Entrypoint Security

**Date:** 2026-11-25
**Repository:** Laravel Master Core
**Branch / HEAD at inspection:** `main` / `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`
**Verdict:** **BLOCKED â€” P-04 remains NO-GO**

## 1. Summary

This batch reviewed and tested the current Laravel execution surfaces, improved the workspace provider-discovery guard so plugin candidates are omitted from Laravel's package provider manifest, and added a Core console-command regression test. The tests passed, but they do not establish a complete execution interlock. Two material gaps remain: Composer autoload runs before Laravel bootstrap, and Laravel's queue handler deserializes queued command objects without a Core ownership gate. In addition, the application autoloader currently resolves Plugin Runtime from a generated vendor mirror that does not match the edited workspace source. Therefore the source change is not yet proven active in the main application's runtime.

Plugin execution remains disabled by policy and by the route registry. This report does not claim that all possible plugin-controlled execution paths are secured, nor does it close P-04.

## 2. Previously Satisfied P-04 Evidence

The prior Batch 2 and 2A evidence remains useful for these narrow properties:

- Compiled Laravel route caches are disabled by the existing `routes.cached = false` bootstrap binding. Isolated tests generated a real route cache and verified stale and malformed artifacts were not loaded; fresh Core routes continued to work.
- Route ownership is stored out-of-band against in-memory Laravel `Route` objects. Direct Router, Route facade, and RouteCollection registration do not obtain ownership. `isPluginExecutionEligible()` returns `false` for every route.
- The provider metadata guard has tests for stale package manifests and for preventing a sentinel provider from registering through Laravel package discovery.
- Runtime database resolution is lazy. The existing feature test removes the `plugin_runtime` connection configuration and confirms a Core HTTP route still responds.
- Core event-related regression behavior is covered by the Audit Logs suite.

These are limited findings. The consolidated owner decision register still records P-04 as **PENDING / NO-GO** and requires a demonstrated loader boundary and execution interlock.

## 3. Applicable Laravel Entrypoints Found

| Surface | Current repository behavior and evidence | Batch 2B status |
|---|---|---|
| HTTP routes | Core routes are registered from current route source. Direct route registrations remain unowned and never plugin-eligible. Runtime compiled route cache remains disabled. | Covered by existing feature tests; plugin dispatch remains disabled. |
| Console commands | Core commands are registered by Core routes/providers. `routes/console.php` contains the Core `inspire` command; Core package providers register other Core commands. Composer package discovery can register provider commands. | Added a test that `inspire` runs and an unowned plugin sentinel command is absent. The source guard now filters plugin package candidates from the package manifest. The current app uses a different vendor-mirrored guard file, so activation of this source correction is unverified. |
| Events/listeners | Core listeners are registered by Core service providers, including Audit Logs and Notifications. A package provider could register listeners if instantiated. | Core Audit Logs suite passes. The provider guard test confirms the sentinel provider is not instantiated in its isolated fixture. There is no generic plugin listener ownership registry or callback execution interlock. |
| Scheduler | No Core application or package schedule registration was found in `app`, `bootstrap`, `routes`, or `packages/core` source. Laravel's framework scheduler commands exist. | No plugin scheduler API or owner gate exists; unowned scheduled callback execution is not covered. No custom Core scheduled task was present to test. |
| Queue/jobs | No Core `ShouldQueue` job class or plugin queue registration API was found in application/package source. Laravel's framework queue worker is available. `CallQueuedHandler` uses `unserialize()` on the queued `data.command` payload. | No Core job execution path or plugin job ownership gate exists. A queued plugin class can be resolved/deserialized by Laravel if present and autoloadable; this is an unresolved execution path. |
| Providers | `bootstrap/providers.php` lists `AppServiceProvider`; Composer package discovery supplies package providers. The source guard now writes a filtered package manifest and omits candidates based on plugin type or reserved package-name prefix. | The isolated source-level provider tests pass. Package metadata and names are not an independent trust root; the filter is defense in depth, not a sufficient authorization boundary. |
| Composer class resolution/autoload files | `artisan` and `public/index.php` require `vendor/autoload.php` before `bootstrap/app.php`. Composer includes `autoload.files` and establishes class maps/PSR-4 loading before the Laravel metadata guard runs. | **Not secured.** A plugin package installed as a normal Composer dependency could execute its `autoload.files` code before this guard; autoloaded classes also have no Core ownership resolver. No plugin package currently appears in `vendor/composer/installed.json`, but absence today is not an enforcement mechanism. |
| Container bindings/macros/middleware/exception handlers/notifications/broadcast | These can be extended by executing providers or callbacks. The repository has Core-owned middleware, rate limiter, notification and provider registrations; no plugin-specific registration contract was found. | No plugin callback owner gate exists. Provider exclusion is incomplete as long as pre-bootstrap Composer autoload and manually trusted host registrations are outside the guard. No custom broadcast channel or plugin macro registrar was found. |

## 4. Exact Security Change Implemented

`PluginProviderMetadataGuard` now identifies plugin candidates by plugin package type or the reserved package-name prefix and excludes those packages from the Laravel package-discovery manifest. It writes the expected filtered manifest atomically using Laravel's filesystem replacement method instead of calling `PackageManifest::build()`, because Laravel's stock builder would reintroduce provider metadata from all installed packages. Non-plugin package metadata continues through the existing structural validation. The installed package catalog remains a separate data input.

This change prevents recognized plugin candidates from publishing Composer `extra.laravel.providers` into Laravel's package-discovery cache. It does **not** prove package identity from a trusted source and does not prevent Composer autoload code from running before bootstrap. It is not a complete plugin execution boundary.

The provider guard fixture was updated to load the workspace source implementation directly. This avoids accidentally testing the stale generated vendor copy. A Core console command test was added alongside the existing route and bootstrap tests.

## 5. Tests and Results

All PHPUnit invocations used `--do-not-cache-result`; route/provider fixtures use isolated temporary directories. Test configuration uses SQLite `:memory:` where needed.

| Check | Result |
|---|---|
| Plugin Runtime unit + feature suite | PASS â€” 65 tests, 192 assertions; 2 skipped. |
| Provider metadata guard tests | Included in the suite; 13 tests, 30 assertions, 1 symlink-related skip. |
| P-04 route/security and Core console feature tests | Included in the suite; 7 tests, 43 assertions. |
| Core Audit Logs suite | PASS â€” 19 tests, 107 assertions. |
| Core Settings suite | PASS â€” 11 tests, 42 assertions. |
| PHP syntax | PASS â€” `PluginProviderMetadataGuard.php`, `PluginProviderMetadataGuardTest.php`, and `PluginRouteSecurityBoundaryTest.php`. |
| `git diff --check` | PASS â€” no whitespace errors; Git reports line-ending normalization warnings on unrelated pre-existing files. |

The Runtime suite includes stale Composer package-manifest handling, rejected provider discovery, Core route availability without Runtime DB configuration, direct route registration classification, compiled route-cache bypass, and the new Core command check. The Audit Logs tests exercise current Core event behavior. These tests do not prove that arbitrary queued jobs, scheduled callbacks, Composer autoload files, or arbitrary autoloaded plugin classes are denied.

## 6. Required Test Matrix: Coverage and Gaps

| Requested scenario | Result |
|---|---|
| Core HTTP route | PASS in route-security feature suite. |
| Unowned plugin HTTP route | Route object remains unowned/ineligible; plugin execution itself remains disabled. |
| Direct Router registration | PASS: no ownership proof or eligibility. |
| Direct Route facade registration | PASS: no ownership proof or eligibility. |
| Core console command | PASS: `inspire` exits successfully. |
| Unowned plugin console command | PASS for absence of an unowned sentinel command in the current application; no generic command ownership interlock exists. |
| Core event listener | Core event behavior covered by Audit Logs regression suite. |
| Unowned plugin event listener | No plugin event registrar exists; provider suppression was tested, but a general listener gate is absent. |
| Core scheduled task | NOT PRESENT in current app/package source. |
| Unowned plugin scheduled task | No plugin scheduler API exists; generic Laravel scheduling is not ownership-gated. |
| Core queue job | NOT PRESENT in current app/package source. |
| Unowned plugin queue job | No Core ownership gate. Laravel's queue handler unserializes command payloads; unresolved. |
| Unapproved provider metadata | PASS in isolated source fixture: sentinel provider is not instantiated and package discovery command succeeds. |
| Stale Composer package manifest | PASS in existing guard tests. |
| Plugin class-resolution attempt | No Core plugin class resolver exists; Composer autoload is active before bootstrap. Unresolved. |
| Runtime Central DB unavailable | PASS in existing feature test: Core HTTP route remains available with `plugin_runtime` configuration absent. |
| Compiled route cache disabled | PASS in existing isolated Laravel route-cache tests. |
| Plugin execution disabled across all cases | Route eligibility is hard-disabled; provider suppression is narrow. Queue/autoload paths prevent a global claim. |

Rejected callback attempts were not all tested individually because the repository has no plugin command, event, scheduler, or queue registrar to exercise. Their absence does not secure Laravel's generic queue deserialization or Composer autoload behavior.

## 7. Untested Scenarios and Runtime Mismatch

- The main application autoloader maps `MasterCore\\PluginRuntime\\` to `vendor/itassistance-bd/laravel-master-core-plugin-runtime/src`. The workspace guard file and this generated vendor mirror have different hashes. The tests intentionally load workspace source, but no vendor synchronization was performed; therefore the changed guard has not been verified as active in the main app.
- `artisan` and `public/index.php` load Composer autoload before Laravel bootstrap. The metadata guard cannot prevent `autoload.files` code from executing first.
- Laravel's `CallQueuedHandler` deserializes queue command payloads without a Core-owned class allowlist or ownership token check.
- No production Linux/worker process tests were run. Two symlink-dependent tests were skipped on this Windows host.
- No plugin package is currently listed in the installed package metadata. This is a snapshot, not a policy preventing future installation or execution.
- No scheduled Core task or Core queue job exists in the inspected application/package sources, so those Core behaviors could not be regression-tested.

## 8. Exact Files Changed in Batch 2B

1. `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` â€” exclude plugin package candidates from Laravel provider discovery and write the filtered manifest atomically.
2. `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` â€” exercise provider exclusion, malformed candidate metadata, Core discovery preservation, and the source implementation in subprocess fixtures.
3. `packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php` â€” verify the Core console command runs and an unowned plugin sentinel command is absent.
4. `project-management/reports/Stage-17-Implementation-Batch-2B-Execution-Entrypoint-Security.md` â€” this report.

The Plugin Runtime directory was already untracked before this batch; its contents are pre-existing work. At initial inspection, Git showed 73 tracked modified paths, 77 untracked status entries, and no staged paths. No unrelated file was modified by this batch. No Runtime table or migration was changed.

## 9. Plugin Execution, Owner Decisions, and Remaining P-04 Blockers

Plugin route eligibility remains hard-disabled. No plugin provider or callback is intentionally executed. No activation writer, lifecycle command, lease/fencing behavior, P-05 integration, or P-06 orchestration was added. Central Runtime DB access remains lazy and no fallback to the default connection was added.

P-04 remains **NO-GO** because:

1. Composer autoload may execute plugin package files before Laravel's guard.
2. Composer class resolution has no independent plugin ownership boundary.
3. Queue command deserialization has no Core-owned allowlist/interlock.
4. Scheduler and generic event/callback registration are not governed by a complete plugin ownership gate.
5. The source correction is not active in the generated vendor mirror used by the main app.
6. The current plugin candidate filter uses package metadata heuristics and cannot serve as the sole trusted authorization proof.

P-05 and P-06 remain pending. P-04 status in the authoritative owner register was not changed. No database, Docker, workflow, CI, staging, commit, push, or deployment activity occurred.

## 10. Recommended Next Batch

Define a trusted plugin installation boundary before adding more Laravel hooks. Plugin code must not enter the application's Composer autoload set; plugin payloads should be handled as non-executable data until a separately accepted lifecycle stage. Then define explicit Core-owned command/event/scheduler/queue registrars or keep those surfaces unavailable, and ensure queued payloads cannot deserialize unowned classes. Synchronize and test the shipped package/runtime source rather than a separate workspace copy. Re-run the full entrypoint matrix on isolated Laravel applications and a supported Linux worker before asking the owner to reconsider P-04.
