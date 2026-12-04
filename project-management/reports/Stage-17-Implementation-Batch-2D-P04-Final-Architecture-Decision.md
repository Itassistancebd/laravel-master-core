# Stage 17 â€” Implementation Batch 2D: P-04 Final Architecture Decision

**Date:** 2026-11-26
**Repository:** Laravel Master Core
**Branch / HEAD inspected:** `main` / `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`
**Verdict:** **Architecture direction specified; P-04 remains NO-GO and implementation is pending**

## 1. Decisions adopted for the first release

1. Plugins are data-only packages. Their canonical `plugin.json` may declare identity, version/compatibility, dependencies, permission requests, declarative resources/contributions, and schema-versioned configuration. It cannot provide PHP, providers, callbacks, route/controller/listener/scheduler/queue classes, or arbitrary class names.
2. Plugin package files remain outside the root application's executable Composer graph. Installation, discovery, validation, registration, activation eligibility, authorization, and Core handling are separate stages. Package presence does not imply trust or activation.
3. The workspace provider guard is authoritative. Composer generates the installed vendor copy normally; production-bootstrap tests must exercise that actual installed copy. Generated vendor code is never permanently patched by hand.
4. Laravel Core queue jobs continue using Laravel's queue system. Plugin-defined serialized jobs and handlers are prohibited. Any later plugin-related asynchronous operation must use Core-owned jobs, strict scalar/JSON payloads, closed operation IDs, explicit identity/generation/permission checks, and no plugin class deserialization.
5. Compiled Laravel route caches remain disabled for the protected Plugin Runtime bootstrap path. No untrusted sidecar, adjacent hash, or invented signing-key lifecycle is accepted as provenance.
6. Future executable extensions require a separate process/service with separately defined credentials, filesystem/network restrictions, resource limits, authenticated/versioned IPC, timeouts, failure isolation, permissions, and audit. This service is not implemented here.

These decisions define the architecture direction requested for this batch. They do not authorize source/runtime implementation, migrations, database access, deployment, provider execution, plugin routes, or lifecycle writers.

## 2. Evidence supporting the decisions

Batch 2C inspected Composer 2.10.3, Laravel 12.71.0, generated Composer autoload files, the real `bootstrap/app.php`, the guard source/vendor copies, queue configuration, Laravel `CallQueuedHandler` and `Worker`, prior Batch 2/2A/2B evidence, and the consolidated owner decision register.

- Composer's generated `autoload_real.php` requires every `autoload.files` entry before `vendor/autoload.php` returns. `artisan` and `public/index.php` include Composer before Laravel bootstrap. Therefore Laravel's provider guard cannot stop pre-bootstrap Composer file execution.
- PSR-4 and classmap entries register lookup metadata; their files execute when their class is requested, not merely because mappings exist. That still permits execution on a pre-bootstrap class request. Laravel provider discovery happens later and is not an autoload boundary.
- Laravel 12.71.0 `CallQueuedHandler::getCommand()` uses unrestricted `unserialize()` before middleware and handler dispatch. `__unserialize`, `__wakeup`, nested object creation, and autoload can happen before a later ownership check. No safe PHP serialized-command parser was identified or proposed.
- Queue config defaults to database and also supports sync, Beanstalkd, SQS, Redis, deferred, background, and failover. No plugin queue API is present; Laravel's generic queue remains available.
- The main app maps `MasterCore\\PluginRuntime\\` to `vendor/itassistance-bd/laravel-master-core-plugin-runtime/src`. Batch 2C measured different workspace/vendor guard hashes and found tests that explicitly load workspace source. It therefore could not establish that those tests exercise the main application's production guard.
- No plugin package appeared in installed Composer metadata during Batch 2C. This is current-state evidence only, not enforcement.
- Batch 2C changed only its report and ran no tests. Its architecture blockers remain; no new integration-test pass is claimed here.

## 3. Alternatives rejected

| Alternative | Reason rejected |
|---|---|
| Keep plugins as ordinary root Composer dependencies and rely on Laravel's provider guard | `autoload.files` executes before Laravel; class loads can also happen before the guard. |
| Manually filter/edit generated Composer files | Regeneration or install can restore entries; generated files are not a maintainable source of truth. |
| Treat PSR-4/classmap metadata as automatically executed | Technically incorrect; mappings execute a class file only when requested. They remain risky if a pre-bootstrap request occurs. |
| Put plugin packages in another directory but add it to autoload/include paths | A directory by itself is not isolation; Composer/PHP loading would still execute package code. |
| Trust an adjacent hash or invent a source-controlled signing key | An adjacent hash is replaceable with the artifact; no trusted key provisioning/rotation/revocation lifecycle is approved. |
| Run a Core authorization middleware after Laravel deserializes the queued command | Too late to prevent object hooks or class autoload during unrestricted `unserialize()`. |
| Replace Laravel's whole queue system now or parse PHP serialization to recover class identity | Unnecessary for the data-only first release, risks Core compatibility, and unsafe parsing is explicitly excluded. |
| Execute PHP callbacks in the Laravel host process and call it sandboxed | Ordinary PHP host-process execution has no sandbox guarantee. Future executable code needs a separate process boundary. |

## 4. Required control boundaries

The architecture document contains the full boundary matrix with trusted/untrusted inputs, validation and authorization, fail-closed behavior, and required integration evidence for Composer/build, bootstrap, discovery, manifest validation, catalog, activation snapshot, contribution registration, HTTP, console, events, scheduler, queue, and future external execution.

Key failure policy: invalid plugin inputs make plugin contributions unavailable; Core routes and unrelated Core work continue. A missing/incompatible mandatory provider guard or prohibited plugin dependency in the root graph fails bootstrap/build visibly rather than silently bypassing the control. Runtime DB failure disables plugin eligibility without disabling Core.

## 5. Exact implementation sequence and tests

Proceed in this order, without enabling plugin execution during implementation:

### Step 1 â€” Authoritative provider guard and installed-package coverage

- Treat `packages/core/plugin-runtime` as source; refresh vendor only through the normal, reviewed Composer path-package installation process.
- Add a clean temporary consumer install test with no test-only source classmap override. Boot it through actual `vendor/autoload.php` and assert the resolved guard source path/version and source-to-installed artifact match.
- Test missing, stale, and incompatible guard package failures before package provider registration. Test a sentinel provider remains absent and normal Core providers/bootstrap remain operational.
- Add a drift-prevention build check. Do not manually modify vendor.

### Step 2 â€” Root Composer isolation

- Define reserved plugin package type/name rules and enforce them in root requirement/lock/installed package checks. Keep normal Core packages and dependency autoload files unaffected.
- Build isolated Composer fixture projects: normal Core autoload; a normal Core dependency `autoload.files` sentinel; plugin `autoload.files` candidate; plugin PSR-4 and classmap metadata; forbidden Laravel provider metadata; stale installed manifest; Composer regeneration/install attempts that must reject the root plugin graph.
- Assert the plugin sentinels never execute and that PSR-4/classmap mappings alone do not count as file execution.

### Step 3 â€” Metadata-only discovery and validation

- Implement safe package-store path/archive handling and strict versioned JSON schema. Store immutable package/version/digest evidence separate from Composer. Never include package PHP or resolve class names.
- Test malformed JSON/schema, traversal, duplicate/case-conflicting identity, digest mismatch, executable declarations/files, unsupported versions, dependency errors, permissions, and valid data-only manifests. Prove no sentinel PHP runs.

### Step 4 â€” Core-controlled contribution registration

- Map only closed contribution IDs/shapes to Core-owned typed handlers. Reject arbitrary classes/callbacks and conflicts.
- Test valid contribution execution through Core handler, duplicate/forged/executable fields, direct unowned Laravel registration, and rejection without partial registration.

### Step 5 â€” HTTP, console, events, scheduler, and queue restrictions

- Use actual isolated Laravel dispatch/CLI/event/scheduler/worker paths, not only helper tests.
- Cover valid Core route/command/event/schedule/job regressions; unknown and unauthorized plugin identities; stale generation; Runtime DB unavailable; malformed or executable manifest declarations; and unrelated Core availability.
- Queue tests must demonstrate the policy boundary: no plugin `ShouldQueue`/handler is registered, plugin class payloads are never supported or dispatched by Core, no plugin hook runs, and unrelated Core jobs still run. Do not add an unsafe serialized-string parser or break existing Core Laravel payloads.

### Step 6 â€” Central MySQL snapshot integration

- Integrate the validated catalog with the existing read-only activation snapshot using the explicit `plugin_runtime` connection, no default fallback, and Central MySQL authority.
- Test consistent snapshot, binding/generation/schema rejection, and Runtime outage while Core remains available. Do not create/modify/execute Runtime migrations without separate authorization and verified backup conditions.
- Do not claim broad MySQL repository acceptance from this architecture work. Batch 1B remains PARTIAL until its specified CI acceptance is complete; owner acceptance of an exact evidence matrix does not expand that scope.

### Step 7 â€” P-04 regression matrix

- Run Composer/provider tests; P-04 route security; Plugin Runtime; Audit Logs; Settings; relevant Core queue, bootstrap/provider, HTTP, console, event, and scheduler tests.
- Use isolated temporary Composer projects, cache directories, databases where permitted, and PHPUnit result caches. Record actual command, runtime, assertions, skips, and failures. No database connection outside explicitly authorized isolated test services.

### Step 8 â€” Owner acceptance evidence

- Assemble exact tested boundaries, unsupported cases, host/dependency assumptions, performance/availability impacts, and recovery procedure.
- Keep plugin execution disabled and P-04 NO-GO until explicit owner acceptance. Do not infer closure from tests alone.

P-05 and P-06 work is not part of this sequence.

## 6. Remaining approvals and unknowns

- The architecture direction is provided by this task; implementation authorization is still separate. No application source change is authorized in Batch 2D.
- Any package-store installer, catalog writer, activation writer, lifecycle command/API, new Runtime schema, migration creation/execution, or production/CI database use requires its respective implementation/environment authorization. Migration execution requires its own approval and backup/recovery preflight.
- Publisher authenticity is not established by a hash. If a publisher trust requirement is added, the owner must approve a trust root, key custody, rotation, revocation, and recovery design before implementation.
- Detailed package archive limits, filesystem permissions, catalog location, retention/garbage collection, and operator recovery are implementation decisions to document within the approved data-only boundary.
- External executable plugin service is a future architecture proposal requiring separate authorization.
- P-04 remains NO-GO; P-05 and P-06 remain pending. Preserve the existing ten Runtime tables. No schema or migration change is approved.
- Per the supplied Batch 2D status, Batch 1B remains PARTIAL until CI acceptance is completed. No MySQL repository acceptance is claimed here.

## 7. Files created and preservation

Created:

1. `docs/architecture/phase17-plugin-security-execution-architecture.md` â€” implementation-ready first-release architecture, boundary matrix, threat model, failure behavior, and upgrade/recovery design.
2. `project-management/reports/Stage-17-Implementation-Batch-2D-P04-Final-Architecture-Decision.md` â€” decisions, evidence, rejected alternatives, implementation sequence/tests, and owner gates.

No application source, vendor, Composer manifest/lock, Runtime migration, database, P-07 evidence, or workflow was modified. No tests or database operations were run. The pre-existing extensive tracked, untracked, ignored, and staged state was preserved; no staging or commit was performed. Plugin execution remains disabled.

## 8. Recommended first implementation batch

Authorize **Batch 2E: Provider Guard Package Consistency** as a bounded first step. It should use an isolated temporary Composer consumer to install the workspace package normally, bootstrap the real consumer autoloader, fail on missing/stale/incompatible guard copies, and prove the installed implementation suppresses forbidden provider metadata. Include a clean regeneration/drift-prevention check and normal Core bootstrap regression. Do not edit vendor manually, add plugin package execution, alter the Runtime schema, or touch a database. After that evidence, proceed to root Composer isolation as a separate bounded step.
