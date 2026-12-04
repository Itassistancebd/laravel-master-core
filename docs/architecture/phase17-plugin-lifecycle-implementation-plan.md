# Part 17 - Historical Plugin Lifecycle Implementation Plan and Bootstrap Prototype

**Status:** Historical proposal and isolated bootstrap prototype. This document does not describe the current implementation or authorize work; P04-01 and the owner decision register control.
**Prerequisite:** Phase 16 proposal approved at [`phase16-plugin-architecture-proposal.md`](phase16-plugin-architecture-proposal.md).
**Repository baseline:** Laravel Master Core `v1.0.0`, commit `58b6f86c011bfa42c8632172c26ea2da32808ce9`.

> **Authority update:** The Project Owner approved P04-01 Option A — Metadata-only Plugin Architecture. This historical plan's trusted Composer-installed PHP plugin model, plugin provider callbacks, and any other third-party PHP execution inside the Host are **SUPERSEDED** wherever they conflict with that decision. Retain this document only for non-conflicting historical context. It does not authorize implementation; P-04 remains NO-GO.

This historical plan recorded the earlier Phase 16 architecture choices, Laravel bootstrap prototype, and proposed staged delivery. It is retained for non-conflicting historical context and is superseded by later owner decisions where inconsistent. It does not change application/package code, dependencies, database schema/data, Super Admin permissions, the release commit, or the `v1.0.0` tag. No migration or seeder was run as part of that planning work.

## 1. Scope and current findings

This plan originally proposed a trusted-code lifecycle for Composer-installed PHP plugins. That proposal is superseded by P04-01 wherever it permits third-party PHP in the Host, plugin packages in the Host Composer graph, or plugin providers/callbacks. Current authoritative scope is metadata-only; see the consolidated owner decision register, Section 14.

Phase 17 will not install packages over HTTP, run migrations automatically, dynamically import arbitrary frontend code, provide a marketplace/updater, or claim that in-process plugins are sandboxed. Phase 18 owns SDK/generator work; Phase 19 owns distribution/provenance/update policy; Phase 20 owns marketplace/advanced capabilities.

The source audit confirmed that `CoreModuleRegistry` and `ConfiguredModuleCatalog` are a code-defined, read-only catalog of ten Core modules. They inspect Composer package presence/provider state but intentionally do not install, enable, disable, migrate, or persist lifecycle state. Existing Core providers are Composer auto-discovered. The Admin Vue router/navigation and Dashboard response are explicit and static. Core roles/permissions are code-registered; database permission rows do not define executable Gates. Audit Logs accepts only catalogued event names and bounded safe metadata.

These boundaries remain. The plugin registry is a separate service and must not change existing Core module behavior.

## 2. Historical architecture decisions — superseded where they permit plugin PHP

The following table records the earlier proposal for historical context. It is not the current Phase 17 contract. Apply the owner-approved P04-01 Option A in the [consolidated owner decision register](phase17-consolidated-owner-decision-register.md#14-p04-01-owner-decision--option-a-metadata-only-plugin-architecture): plugin packages stay outside the Host Composer dependency/autoload graph; discovery and validation process metadata only; plugin PHP, providers, callbacks, executable handlers and plugin-defined jobs are prohibited; capabilities, if later accepted, use validated declarative data and fixed Core-owned handlers. P-04 remains NO-GO, so activation and execution remain disabled. Signature validity, publisher trust, publication approval and activation eligibility are distinct gates.

| Topic | Phase 17 decision |
|---|---|
| Trust | **SUPERSEDED:** the earlier trusted in-process PHP model conflicts with P04-01. Signature validity, publisher trust, publication approval and activation eligibility remain separate; none by itself grants activation or execution. |
| Identity | Use immutable reverse-domain IDs such as `com.acme.crm`, Composer names `<publisher>/master-core-plugin-<slug>`, and publisher-owned PSR-4 namespaces. Reject an ID/package-name/namespace mismatch and all duplicates. Never infer publisher ownership from the manifest. |
| Manifest | Versioned JSON `master-core-plugin.json`, schema version 1. JSON is data only. Unsupported schema versions, unknown security-sensitive keys, invalid paths, and malformed constraints fail closed. |
| Package eligibility | **SUPERSEDED:** the earlier Host Composer-installed plugin model conflicts with P04-01. Any allowed package discovery is metadata-only and outside the Host Composer dependency/autoload graph; no plugin provider is loaded. |
| Core compatibility | Define Plugin API version `1.0.0` independently of product `VERSION` and internal Composer package versions. The authoritative value is a constant/value object exported by the Plugin Runtime package. Plugin API constraints use Composer SemVer constraints. |
| Registry | A separate in-memory `PluginRegistry` holds validated descriptors and derived runtime status. `CoreModuleRegistry` remains unchanged. Database state never contains executable class names, paths, manifests, or permission definitions. |
| Dependencies | **SUPERSEDED:** Composer-resolved plugin dependencies assume plugins participate in the Host Composer graph. Retain only validated data-level dependency metadata; no plugin code is loaded or executed. |
| Activation | New plugins default inactive. Presence, signature validity, publisher trust, publication approval and lifecycle eligibility do not enable activation. P-04 is NO-GO; activation and execution are disabled. |
| Persistence | The database is the authoritative desired activation state. The runtime reads the small state/control records at application bootstrap, not on every request. A missing/unavailable state table means all third-party plugins are inactive while Core continues to boot. |
| Cache policy | The shared generation is desired plugin-state generation only. Route/config artifacts are local to each node and release; each node must verify its own artifacts against the desired generation. See the technical correction section for the proposed per-node cache ledger and rollout barrier. |
| Migrations | Discovery and activation never run plugin migrations. Phase 17 may add migration discovery/validation output, but schema application is a separately invoked deployment operation with verified target/backup controls. No database migration is executed by this planning task. |
| RBAC | **SUPERSEDED:** plugin-provided permission contributions assume active plugin code. P04-01 permits only validated declarative data and fixed Core-owned handlers; no role grants are inferred. |
| Audit | Approved lifecycle audit policy remains subject to its separate implementation and acceptance gates. Provider boot failure auditing is **SUPERSEDED** because plugin providers do not run. |
| Frontend | Phase 17 is backend/CLI lifecycle only. Plugin frontend code, dynamic navigation, Dashboard widgets, and runtime asset imports are excluded. Any later frontend integration must be statically included by a reviewed build. |
| API | No lifecycle mutation API is accepted. Any catalog/status surface remains read-only and metadata-only. |
| Long-lived processes | **SUPERSEDED:** worker restart instructions for applying in-process plugin code are not current activation authority. Any future accepted data/cache workflow requires its own readiness and deployment evidence. |
| Safe mode | Safe Mode is operator-controlled and fail-closed. It prevents plugin runtime assessment from proceeding; no third-party provider registration exists in the approved architecture. |

## 3. Laravel bootstrap prototype findings

### Runtime and files inspected

The checkout has Laravel Framework `12.71.0`. The prototype used a temporary PHP harness under `%TEMP%` and the checkout's existing `vendor/autoload.php`; it did not write to the repository. Framework behavior was also inspected in:

- `vendor/laravel/framework/src/Illuminate/Foundation/Application.php`
- `vendor/laravel/framework/src/Illuminate/Foundation/ProviderRepository.php`
- `vendor/laravel/framework/src/Illuminate/Foundation/Support/Providers/RouteServiceProvider.php`
- `vendor/laravel/framework/src/Illuminate/Foundation/Console/RouteCacheCommand.php`
- `vendor/laravel/framework/src/Illuminate/Foundation/Console/ConfigCacheCommand.php`
- `vendor/laravel/framework/src/Illuminate/Support/ServiceProvider.php`
- `vendor/laravel/framework/src/Illuminate/Queue/Worker.php`

### Provider registration timing prototype

Laravel's `Application::registerConfiguredProviders()` loads configured application and Composer-discovered providers through `ProviderRepository`. `Application::boot()` first fires registered `booting` callbacks and then calls `bootProvider()` for the registered provider collection. `Application::register()` adds a provider to that collection and calls its `register()` method; if the app is already booted, Laravel immediately calls its `boot()` method too.

The isolated prototype registered a host provider and the Core runtime provider, then registered a fake plugin provider from the runtime provider's `$app->booting(...)` callback. Observed order:

```text
host.register
runtime.register
runtime.booting
plugin.register
host.boot
runtime.boot
plugin.boot
```

**Historical finding — superseded:** The prototype demonstrated Laravel provider ordering for an earlier in-process plugin proposal. Its suggested invocation of plugin `register()`/`boot()` callbacks is prohibited by P04-01 and is not an implementation direction or acceptance criterion. The approved Runtime bootstrap remains metadata-only and invokes no plugin code.

The prototype's provider-registration timing observations are historical only. No plugin provider is registered from any Laravel lifecycle hook, request handler, or other Host path.

### Route cache

Laravel's `RouteServiceProvider` registers an application-booted callback. With a route cache, it requires the cached route file; without one, it loads normal application routes. Laravel's `ServiceProvider::loadRoutesFrom()` deliberately does nothing when `routesAreCached()` is true. `RouteCacheCommand` clears the old route cache, boots a fresh application, serializes the routes present in that fresh app, and writes the cache file.

**Historical proposal — not approved for execution:** Route-cache discussion below originally assumed active plugin route declarations and plugin controllers. Under P04-01, plugin PHP routes/controllers are prohibited. The current [cache verifier](../../packages/core/plugin-runtime/src/Cache/RuntimeCacheConsistencyVerifier.php) only assesses supplied release, generation, artifact digest, package inventory and trust evidence; it does not publish caches, establish readiness, or authorize route dispatch. A future Core-owned declarative route design needs P-04 acceptance before exposure.

### Config cache

Laravel's `ServiceProvider::mergeConfigFrom()` skips package defaults when configuration is already cached. `config:cache` first clears the old cache, boots a fresh app, and serializes the resulting configuration. The following active-plugin behavior was part of the superseded proposal; it is not current behavior.

**Historical proposal — not implemented or accepted:** The earlier lifecycle cache publication and multi-node readiness behavior is not established by the current verifier. Runtime status always reports `cache_ready=false` until a separately accepted evidence provider and publication path exist. Secrets are not included in status output.

### Queue workers and long-running processes

Laravel queue workers boot one application and retain it while processing jobs. `queue:restart` broadcasts a timestamp through the configured cache store; workers detect the changed timestamp in their worker loop and exit so the process supervisor can start a fresh app. The following lifecycle-specific claim is historical: plugin activation changes are disabled.

**Historical proposal — not an activation procedure:** The earlier worker restart instructions assumed in-process plugin lifecycle changes. They do not authorize activation, execution, deployment, or cache publication under the current metadata-only/no-go status.

### Octane

Laravel Octane is not installed in this checkout, so Octane behavior is NOT VERIFIED. The earlier in-process lifecycle/reload discussion is superseded. No Octane support claim follows from this plan.

### Safe mode and route/config recovery

Safe Mode is read from the operating-system process environment. In the current implementation, Safe Mode or an unavailable setting prevents catalog, snapshot and eligibility assessment; it does not switch between plugin execution modes. Runtime status always states that execution and cache readiness are false. Core availability remains independent of plugin metadata assessment.

The earlier provider-failure/cache-rebuild scenario is historical and does not describe current behavior: no plugin provider is loaded. Safe Mode does not clear or publish cache artifacts, delete plugin data, run migrations, or grant lifecycle authority.

### Historical provider failure prototype — superseded

The following earlier prototype explored containment for plugin PHP provider callbacks. P04-01 prohibits those callbacks, so the proposed runner is superseded and must not be implemented.

The prototype's conclusion that PHP callbacks cannot be sandboxed or rolled back remains a limitation of that superseded model; it does not imply that any plugin PHP execution is allowed.

## 4. Historical lifecycle state machine — superseded where it implies activation or execution

This proposed state machine is not current operational behavior. P04-01 is metadata-only; P-04 remains NO-GO; activation and execution are disabled. The states below are retained only as historical design context and must not be read as authorization or implemented as a provider lifecycle.

Separate package presence, validation, desired activation, and runtime outcome. Persist only the desired state and version identity; derive the rest on each boot.

```text
not_installed
    | Composer deployment installs package
    v
installed -> invalid_manifest
    |
    | manifest + identity + dependency + Core API checks pass
    v
validated -> incompatible / dependency_blocked / duplicate_id
    |
    | explicit, audited CLI activation
    v
active_requested -> active
    |                 |
    | provider failure| explicit, audited CLI deactivation
    v                 v
boot_failed       inactive
    |
    | operator repair/deactivate; no automatic retry loop
    v
validated / inactive

Composer uninstall -> not_installed (persisted row/history is retained for reconciliation)
```

- `active_requested` is persisted. `active`, `invalid_manifest`, `incompatible`, `dependency_blocked`, and `boot_failed` are runtime-derived statuses.
- Validation and discovery never mutate activation state. An installed plugin is inactive unless an authorized activation operation has committed.
- A failed plugin is quarantined for the current application process. It is not silently retried during each request; operator repair/deactivation and a new process bootstrap are required.
- Deactivation removes runtime contributions on new workers and invalidates caches; it does not uninstall code, delete plugin-owned rows/files, roll back migrations, or remove role grants.
- Uninstall is a Composer/deployment operation. Orphan activation rows are reported for explicit reconciliation and are not silently deleted or remapped to a replacement package.

## 5. Historical database schema proposal (not implemented; superseded unless separately approved)

This proposed schema belongs to the earlier lifecycle design. Its presence does not approve exact Runtime DDL or authorize a migration. The current approved metadata-only policy keeps plugin execution disabled.

No schema change is part of this planning task. Phase 17 should propose and test the following two-table design before adding a migration.

### `master_core_plugins`

One row per stable plugin ID:

| Column | Proposed type | Purpose |
|---|---|---|
| `plugin_id` | `VARCHAR(190)` primary key | Immutable manifest ID, such as `com.acme.crm`. |
| `composer_package` | `VARCHAR(190)` unique | Binds persisted state to the expected installed package identity. |
| `desired_state` | `VARCHAR(16)` default `inactive` | Application-validated values `active` or `inactive`; avoid database-specific enum requirements. |
| `resolved_version` | `VARCHAR(64)` nullable | Last reviewed/activated package version. |
| `composer_reference` | `VARCHAR(64)` nullable | Optional Composer source reference/hash. |
| `manifest_sha256` | `CHAR(64)` nullable | Detects a changed manifest for the reviewed version; not a signature or trust proof. |
| `state_generation` | unsigned `BIGINT` | Generation at which this desired state last changed. |
| `activated_at`, `deactivated_at` | nullable timestamps | Lifecycle history summary. |
| `changed_by_type`, `changed_by_id` | nullable strings | Opaque actor references; no foreign key to a host user model. |
| `last_failure_code` | nullable `VARCHAR(64)` | Stable sanitized diagnostic code only; no stack trace or raw exception. |
| `created_at`, `updated_at` | timestamps | Standard state record timestamps. |

Add an index for `desired_state` and `state_generation` if query profiling supports it. Use ASCII/binary comparison for `plugin_id` and Composer identity if portable in the supported MySQL/SQLite versions; enforce canonical lower-case identifiers in the application validator. Database constraints should be portable, while the application validates the allowed state values.

### `master_core_plugin_runtime`

One control row (`id = 1`), created only by the migration:

| Column | Proposed type | Purpose |
|---|---|---|
| `id` | unsigned tiny integer primary key | Fixed singleton row identifier. |
| `generation` | unsigned `BIGINT` | Monotonic generation incremented in every activation-state transaction. |
| `updated_at` | timestamp | Last lifecycle/cache coordination update. |

Every lifecycle transaction locks the singleton row, validates the target package/manifest/dependencies, updates the plugin state, increments `generation`, and synchronously writes the approved Audit Logs event on the same database transaction/connection. If the audit table/logger is absent or the insert fails, roll back the state change. The command then marks node caches stale and requires the deployment-wide worker barrier. This shared row does not claim cache readiness.

### `master_core_plugin_node_caches` (revised proposal)

Proposed per-node/per-release ledger keyed by `(node_id, release_generation)`, with `plugin_state_generation`, `route_cache_sha256`, `config_cache_sha256`, `cache_status`, `built_at`, `reported_at`, and `last_error_code`. Node ID and immutable release ID are explicit deployment inputs. A node trusts only its own row and local cache sidecars. This ledger cannot prove that workers were drained or restarted.

The migration must not seed an active plugin, create or alter Core roles, grant a permission, create Super Admin records, or inspect/change host user rows. Actor IDs remain opaque, without host foreign keys. No separate plugin event table is proposed; lifecycle history uses the existing Audit Logs package.

### Bootstrap read behavior

At application bootstrap, the runtime reads the control generation and desired active rows once, validates the corresponding installed package/version/manifest hashes, then holds the resulting registry in memory for that application instance. In FPM this is per request; in queue/Octane it is per worker boot. A shared cache may later memoize the validated immutable plan, but the control generation must still be checked so revocation is not hidden behind a long-lived stale cache.

If the control table is absent during first install or the database is unavailable, no third-party plugin is loaded and Core continues without plugin execution. The earlier proposal for stale plugin-route middleware and making routes available after cache rebuild is not established by current source; route/cache dispatch remains subject to P-04 acceptance.

## 6. Historical provider registration and operational recovery strategy — superseded

The provider registration procedures below describe the earlier executable-provider proposal. P04-01 prohibits plugin contract instantiation, callbacks, provider execution, and active-plugin runtime. No procedure below authorizes activation or execution.

### Bootstrap sequence

1. **SUPERSEDED:** Host Composer installation/discovery of plugin packages is not permitted by P04-01.
2. Laravel registers framework, application, and approved Core providers normally.
3. The Core Plugin Runtime provider registers only Core-owned metadata assessment and read-only status services.
4. Safe Mode is checked before plugin catalog, snapshot, or eligibility assessment. Missing or unsupported Safe Mode fails closed.
5. Package and activation data, when assessed, is validated as metadata; invalid, duplicate, incompatible, dependency-blocked, stale, or unavailable state is reported blocked or unavailable.
6. **PROHIBITED:** no plugin contract is instantiated; no plugin `register()`/`boot()` callback, PHP route, handler, or job is loaded or invoked.
7. Current bootstrap results always have `execution_enabled=false` and `cache_ready=false`; assessment does not authorize dispatch or establish readiness.
8. Route/cache dispatch remains subject to P-04 acceptance; no production plugin-active route middleware is established by this plan.

### Cache build and generation coordination

The following cache publication procedure is a historical proposal, not an accepted command or deployment procedure. None of these steps is implemented or authorized by the current metadata-only contract:

1. Validates all requested active plugins and captures the current control generation.
2. Clears Laravel config and route caches.
3. Builds config and route caches using fresh application boots with that activation generation.
4. Verifies that the generation did not change during the build.
5. Writes that node/release ledger row as `ready` only after both artifacts and hashes verify and the shared generation still matches.
6. On any failure, marks that node/release `failed` or `stale` and reports that plugin routes are unavailable until an operator rebuilds. It never rolls back database schema or plugin data.

Ordinary Laravel cache commands retain their framework behavior. This plan does not define an accepted plugin cache wrapper, plugin cache generation, activation/deactivation invalidation, or deployment rollout procedure. The current Runtime cache verifier only evaluates supplied evidence and always leaves readiness false.

### Safe-mode recovery runbook

1. Set `MASTER_CORE_PLUGIN_SAFE_MODE=1` in the OS/service/maintenance process environment, not through a request or user-editable setting.
2. Safe Mode prevents metadata assessment; it does not clear or rebuild Laravel caches or recover from provider exceptions (no plugin providers run).
3. `plugins:runtime-status` is read-only. The historical `master:plugins:status`, `master:plugins:validate`, and lifecycle commands are not accepted by this plan.
4. Do not infer cache readiness or plugin dispatch permission from Safe Mode or a cache rebuild.
5. Runtime status continues to report execution and cache readiness false; remove Safe Mode only according to operator policy, without treating that as activation authority.

The preceding recovery steps apply only to ordinary Laravel process startup problems. They do not prescribe cache clearing or plugin recovery. The current Safe Mode path is status/assessment-only and does not repair caches or provider failures.

## 7. Historical CLI/API security policy

The lifecycle and cache commands below describe an earlier proposal only. Current CLI status is read-only; `plugins:runtime-status` reports execution and cache readiness as false. No activation, cache publication, deployment, or worker-coordination command is accepted by this plan.

### Phase 17 commands

Proposed initial commands:

- `master:plugins:discover` - read-only installed-package inventory and manifest validation.
- `master:plugins:validate {plugin?}` - read-only manifest, compatibility, dependency, and cache-generation checks.
- `master:plugins:status` - safe allowlisted status summary; never displays absolute paths, raw manifest, provider class, secrets, or stack trace.
- `master:plugins:activate {plugin}` and `master:plugins:deactivate {plugin}` - explicit local operations with interactive confirmation by default; non-interactive mode requires a deliberate `--yes` flag and exact plugin ID.
- `master:plugins:cache` - validate/build config and route caches for a stable generation; no activation mutation.
- `master:plugins:recover --safe-mode` - documents/validates safe-mode recovery; it does not run destructive cleanup or migrations.

The commands never run `composer require`, fetch package code, run plugin migrations, assign roles, materialize permissions, delete plugin data, or force an activation. OS/deployment access to Artisan is the authority boundary. Every state-changing command requires a concrete plugin ID, checks dependencies and compatibility, and writes an audit event before commit. Concurrent operations use a DB transaction and lock the runtime generation row.

### HTTP/API policy

Phase 17 adds no HTTP lifecycle endpoints and no activation UI. This avoids turning a web request into Composer, filesystem, provider-load, migration, or permission-management authority. All plugin route actions remain authenticated and server-authorized using their own registered ability. The route guard runs before controller resolution and denies routes for inactive, unavailable, or stale plugins.

A future read-only catalog endpoint may use a dedicated `view-plugins` ability after separate review. Any future mutation API would require a distinct `manage-plugins` ability, CSRF/session protections, recent reauthentication, explicit confirmation, audit transactions, and deployment cache/worker coordination; it is not part of Phase 17's first implementation.

## 8. Historical RBAC and audit integration proposal

Any plugin-provided permission contribution or provider-boot audit described below is superseded. P04-01 allows only validated declarative data and fixed Core-owned handlers; lifecycle audit remains subject to its separate approved policy and implementation gates.

### RBAC

- Validate permission names as `<plugin-id>.<ability>`; plugin ID is immutable and a plugin cannot register Core abilities or another plugin's namespace.
- Contribute permissions through a Core-owned typed interface before the `PermissionRegistry` singleton is first resolved. The contribution set includes only compatible active plugins from the current generation.
- Preserve `PermissionRegistry`'s rule that database rows cannot define executable permissions. Registration does not materialize permission rows or grant them to roles.
- Do not update existing role grants, Super Admin ID 1, or any existing user-role assignment during discovery, activation, deactivation, or package updates.
- Use explicit `manage-permissions` authorization for any later permission materialization and the existing approved role-grant flow for assignment. Plugin lifecycle permissions, if needed, are separately code-defined and are not auto-granted.
- Each plugin route and action checks its required ability on the server. Hiding a navigation item is not authorization.

### Audit events

Extend the closed Audit Logs event catalog with bounded names such as:

- `plugins.activation.requested` / `plugins.activation.succeeded` / `plugins.activation.failed`
- `plugins.deactivation.requested` / `plugins.deactivation.succeeded` / `plugins.deactivation.failed`
- `plugins.validation.rejected`
- `plugins.provider.boot_failed`
- `plugins.cache.rebuilt`

Use only allowlisted metadata: plugin ID, Composer package name, resolved version, manifest digest, prior/new desired state, lifecycle outcome, generation, and stable error code. Do not record raw manifests, provider paths, exception messages, credentials, command environment, or arbitrary plugin payloads. Keep actor identity as the authenticated CLI/operator actor when available; use an explicit system/console source when no application user exists.

Activation/deactivation audit writes are mandatory and transactionally coupled to the state update. A missing audit logger/table or audit insert failure rolls back the state change. Boot-time provider failures are also written to sanitized operational logs; Audit Logs recording is best effort because blocking every Core request when optional audit storage is unavailable would expand the failure domain. The plugin is quarantined regardless of audit availability.

## 9. Historical testing and verification plan for implementation

Tests proposed below for plugin provider callbacks or activation execution are superseded by P04-01 and must not be used to authorize those behaviors.

All automated DB tests use isolated SQLite `:memory:` or a dedicated disposable test database. Never inherit the application's `.env` database for test mutations. Migration files may be tested against isolated SQLite and a separate disposable MySQL database later, but must not be executed against live/project data without separate authorization.

### Manifest, discovery, dependency tests

- Valid schema, required metadata, supported schema version, size/encoding limits, SemVer/Composer constraints, package type and ID/package-name/namespace correspondence.
- Missing/malformed/oversized JSON; unknown security-sensitive fields; invalid IDs; path traversal; symlinks escaping package root; unreadable or changed manifest.
- Installed Composer inventory excludes regular packages and current Core modules; no arbitrary directory scan; provider class is not autoloaded during discovery.
- Duplicate IDs/package identities/permission names; Core namespace collisions; missing/incompatible Composer and plugin dependencies; cycle detection; deterministic topological order.
- Core Plugin API compatibility including unsupported major versions and product `VERSION` versus package version independence.

### Bootstrap and cache tests

- Isolated Laravel 12 bootstrap test asserting the prototype order: normal providers register, runtime booting callback validates/registers plugins, then provider boot pass.
- Reject registration after `Application::isBooted()`; ensure no request-triggered provider loading.
- Active/inactive/invalid plugins with no route cache and with route cache; plugin routes included in cache for the matching generation and no duplicate registration on cached startup.
- Per-node route/config cache ledger match and mismatch across two simulated nodes; lifecycle generation change; stale route returns 404/503 before controller resolution; Core routes remain usable.
- `config:cache` includes defaults from active plugins; `config:clear` and rebuild reflect activation changes; no plugin secret leaks to cached/public status output.
- Safe mode with cached and uncached routes skips third-party providers, allows Artisan recovery, and rebuilds a Core-only cache if requested.
- Concurrent activation commands serialize on the runtime row; per-node readiness updates only after successful local cache builds and verification.

### Provider failure and lifecycle tests

- New packages are inactive; validation/discovery does not load provider classes or run migrations.
- Provider register/boot success, ordinary `Throwable` during register/boot, dependent quarantine, unrelated plugin continuation, safe operational logs, redacted audit metadata, and no automatic retry loop.
- Partial provider side effects are documented and not represented as rolled back; safe-mode process restart skips provider code.
- Activation/deactivation confirmation, invalid IDs, incompatibility, dependency refusal, audit failure rollback, cache invalidation, and orphan reconciliation.
- No install/uninstall Composer operation, package fetch, migration, seeder, permission materialization, role grant, or Super Admin mutation from lifecycle commands.

### RBAC, audit, route, and integration regressions

- Permission prefix validation, duplicate prevention, no Core/other plugin namespace registration, no automatic permission materialization or role grants, and backend 401/403 tests.
- Audit allowlist validation, transaction rollback when lifecycle audit write fails, provider failure redaction, no duplicate event, and best-effort behavior when startup audit storage fails.
- Inactive plugin route blocked before handler/controller resolution; active plugin route still enforces Auth/Gate independently.
- Regress existing Core Module Manager, Foundation, Auth, Roles & Permissions, Settings, User Management, Audit Logs, Notifications, CRUD Engine, System Health, Dashboard, project generator, current route/config caches, and existing frontend tests/build.
- Queue lifecycle integration confirms `queue:restart` is issued after activation/cache rebuild; old process exits between jobs and the new process loads the new generation.
- If Octane is in the supported deployment matrix: verify workers boot with the current generation, `octane:reload` replaces all workers, no hot unload occurs, and old workers are drained. The current checkout lacks Octane, so this check is presently unavailable.

## 10. Staged implementation plan

| Stage | Work | Exit gate |
|---|---|---|
| **17.0 - Contract freeze** | Reconcile package identity, manifest, lifecycle status, metadata-only bootstrap, Safe Mode, and cache evidence contracts with P04-01. The historical executable-provider assumptions elsewhere in this plan are superseded. | Owner-approved contract decision record; implementation and execution authority remain separate gates. |
| **17.1 - Runtime contracts and manifest validator** | Historical stage scope. Current metadata validation may inspect only approved metadata; no plugin provider, executable manifest field, or plugin code loading is allowed. | Existing focused tests cover metadata rejection and fail-closed bootstrap; broader stage acceptance remains subject to its recorded gates. |
| **17.2 - Persistence and audit transaction** | Historical stage scope. The proposal below does not authorize schema changes, lifecycle mutation, or audit catalog changes. | Requires its own approved and verified implementation evidence; not established by this plan. |
| **17.3 - Bootstrap adapter and safe mode** | Current bootstrap is metadata-only; Safe Mode or unavailable policy prevents assessment, and result/status flags keep execution and cache readiness false. | No plugin PHP is loaded; Safe Mode remains fail-closed. Cache evidence does not authorize dispatch. |
| **17.4 - CLI lifecycle and deployment cache command** | Historical stage scope. Current `plugins:runtime-status` is read-only; activation, deactivation, plugin cache publication, and worker coordination are not authorized or established. | No lifecycle/deployment command acceptance is claimed. |
| **17.5 - Regression and release readiness** | Historical stage scope; do not infer release readiness from the proposals or prototype evidence below. | Requires completed, recorded verification and the applicable owner gates before release. |

Each stage is independently reviewable. Do not combine Phases 18-20 into these stages.

## 11. Acceptance criteria

The following acceptance list is the original plan's historical criteria. Any criterion that requires plugin providers, callbacks, plugin PHP routes, plugin execution, Composer-installed plugin discovery, activation, or active plugin controllers is superseded by P04-01 and cannot be used to claim current acceptance. Current architecture acceptance must instead preserve metadata-only discovery and the approved P-04 security boundary.

Phase 17 implementation is acceptable only when:

1. Only the approved metadata catalog/inputs are considered; plugin packages remain outside the Host Composer dependency and autoload graph.
2. Metadata validation does not execute plugin code. No provider is loaded, regardless of validity, compatibility, or status.
3. Signature validity, publisher trust, publication approval, and activation eligibility remain distinct. P-04 remains NO-GO; activation and execution are disabled.
4. Validate supported plugin/package identity, metadata paths, and data-level declarations; provider namespaces and executable routes are not part of the approved contract.
5. Plugin API version `1.0.0` is independent of product `VERSION` and existing `0.1.0` internal package versions.
6. **SUPERSEDED:** plugin provider registration and provider lifecycle callbacks are prohibited. The Host provider-metadata guard must keep plugin provider metadata out of ordinary Laravel auto-discovery.
7. **SUPERSEDED:** plugin provider exception containment is not a permitted execution mechanism. Safe Mode is fail-closed and does not assess or enable plugin execution.
8. The existing verifier may report cache evidence status only. It does not establish cache readiness, publish artifacts, or authorize plugin routes; stale/untagged route rejection remains a P-04 acceptance requirement and is not yet accepted.
9. No plugin worker reload or hot-unload behavior is established. Ordinary host worker behavior remains governed by deployment policy.
10. Activation state is persisted with no executable metadata, no host-user foreign key, and no automatic permission or role grant. The migration is tested only against isolated DB targets.
11. Any future authorized lifecycle state mutation and its required audit event must be atomic and fail closed on audit failure. Provider boot behavior is superseded because plugin providers do not run.
12. No HTTP lifecycle mutation endpoints, Composer installer, remote code fetch, migration runner, or marketplace is exposed.
13. Existing Core modules, Dashboard, User Management, Authentication/RBAC, published npm package versions, and project generation retain their contracts; regression evidence must be reported separately and only when run.
14. Documentation explains metadata-only package boundaries, trust and publication distinctions, disabled activation/execution, cache-verifier limits, migration/recovery gates, and that a manifest or valid signature is not a security certification or activation grant.

## 12. Historical risks and remaining verification from the superseded proposal

- The prototype and lifecycle-specific risk items below belong to the superseded executable-plugin proposal; they are not current implementation requirements or behavior claims.
- Current implementation and acceptance status must be established from the owner decision register, current source, and recorded verification, not inferred from this historical list.
- Proposed database/cache behavior and lifecycle audit writers remain unimplemented and unauthorized unless separately approved; no production database migration is authorized by this plan.
- Existing local release work must be preserved: `package.json` remains modified locally for the excluded publisher-helper integration, and `scripts/publish-npm-batch.mjs` remains untracked. This plan does not stage or alter either.

## Technical Correction Review — superseded executable-plugin proposal

The correction and prototype findings below were produced for the superseded in-process plugin execution design. They are retained as historical evidence only; they do not authorize plugin PHP, providers, callbacks, activation, or execution.

This entire technical-correction section documents a superseded executable-plugin proposal. Its provider-runner, plugin RBAC callback, lifecycle transaction, schema, cache-ledger, deployment barrier, test results, and acceptance details are historical and are not current contracts, current evidence, or implementation instructions. P04-01 controls wherever any detail conflicts. This remains historical plan/prototype material only.

### Issue 1 — Provider failure containment

**Framework behavior verified:** Laravel Framework 12.71.0 `Illuminate\\Foundation\\Application::boot()` fires `booting` callbacks, walks the registered Laravel provider list calling each provider's `boot()`, marks the application booted, then fires `booted` callbacks. `Application::register()` invokes a Laravel service provider's `register()` immediately and, if the application is already booted, immediately invokes its `boot()`. Laravel does not put a per-provider exception boundary around either call. A plugin registered as an ordinary Laravel service provider would therefore be able to abort the framework's provider walk on a thrown exception.

**Historical prototype detail — superseded:** This callback order was demonstrated for the earlier provider-execution proposal only. P04-01 prohibits instantiating a plugin contract or invoking `register()`/`boot()` callbacks. The current Runtime bootstrap performs metadata assessment only and never executes plugin PHP.

No per-plugin Illuminate `ServiceProvider` wrapper is required with this contract. The runner itself is the lifecycle boundary. If implementation later requires plugins to subclass Laravel `ServiceProvider`, each wrapper must itself guard delegated callbacks; simply wrapping a provider object while Laravel still directly invokes its lifecycle methods is insufficient.

**Prototype evidence:** An isolated executable harness using the checkout's Laravel 12.71.0 framework was run from `%TEMP%` against a fresh `Illuminate\\Foundation\\Application`. It placed a Core provider before and after the runtime provider, then exercised a plugin throwing `RuntimeException` in `register()`, a second plugin throwing `LogicException` in `boot()`, and a healthy plugin. Results:

```text
PASS Laravel 12.71.0: Throwable from plugin register and boot isolated; Core providers and following healthy plugin completed.
PASS plugin register ran after Core register and plugin boot after Core boot.
PASS partial container instances and route mutation remained after boot exception; no rollback claimed.
TRACE coreA.register > coreB.register > runtime.booting > bad-register.register > bad-register.register.caught:RuntimeException > bad-boot.register > good.register > coreA.boot > runtime.boot > coreB.boot > bad-boot.boot > bad-boot.boot.caught:LogicException > good.boot
```

The throwing boot callback registered a real `Illuminate\\Routing\\Router` route and an application container instance before throwing. Both remained present after the exception. This is evidence of exception containment, **not rollback**. The runner can continue only after an ordinary catchable `Throwable`; it is not a sandbox and cannot contain process termination, memory exhaustion, native faults, infinite loops, or malicious code. Container bindings, route registrations, listeners, static state, and other side effects made before a failure can persist in that process. The implementation should prefer staged `PluginContext` declarations committed after a callback returns, but direct Laravel APIs used by trusted plugin PHP can bypass staging. On any provider failure, quarantine the plugin and its dependents, stop serving its routes for that process where guards permit, emit best-effort diagnostics, and require safe mode plus process/cache recovery if partial mutations make continued service uncertain.

### Issue 2 — Multi-node cache generation

The former singleton `route_cache_generation` and `config_cache_generation` fields are insufficient and are removed from the proposal. Laravel route/config cache files are local artifacts. A successful build on node A says nothing about node B; it also does not prove old PHP-FPM, queue, scheduler, Horizon, or Octane workers have exited. Concurrent deployments and a partial build can leave different nodes on different artifacts while one global marker appears current.

**Revised proposed schema (still not implemented):** Keep `master_core_plugin_runtime.generation` as the shared monotonic desired activation-state generation. Add a `master_core_plugin_node_caches` ledger keyed by `(node_id, release_generation)` with `plugin_state_generation`, `route_cache_sha256`, `config_cache_sha256`, `cache_status` (`ready`, `stale`, or `failed`), `built_at`, `reported_at`, and a stable `last_error_code`. `node_id` comes from explicit deployment configuration `MASTER_CORE_NODE_ID`; `release_generation` is an immutable deployment/build identifier from `MASTER_CORE_RELEASE_GENERATION`. A node trusts only its own ledger row and its own local cache sidecar/digests. No node can mark another node ready. Both cache hashes and the state/release generation must match before that node registers plugin providers or dispatches plugin routes.

Build into immutable release-specific cache locations or otherwise serialize writes so concurrent deployments cannot overwrite the same files. A node reports `ready` only after both config and route caches build and verify, and only if the shared desired generation is unchanged at the final check. Partial failure records `failed`/`stale`; it never advances a ready marker. On mismatch, skip plugin provider registration and deny plugin routes with a safe unavailable response while Core routes remain available.

**Supported lifecycle rollout boundary:** Phase 17 will not support rolling activation/deactivation or plugin package changes. Use a deployment-wide maintenance/barrier: stop admitting traffic, drain web and all long-lived workers on every node, serialize lifecycle mutation/deployment with a distributed lock, commit desired state, build and verify caches on every node for the same immutable release and state generation, restart/recreate all workers, verify each node's local ledger and health, then reopen traffic. A DB row cannot prove old workers were drained; the deployment orchestrator owns that evidence. Code-only deployments that do not change plugin state may roll only under a separately verified compatibility policy. A failed deployment lock is not auto-cleared until operators establish the owning deployment has stopped.

### Issue 3 — RBAC registration timing

The actual `RolesPermissionsServiceProvider::register()` binds `PermissionRegistry` as a singleton; its `boot()` registers a lazy Gate callback. Neither resolves the registry during provider registration/boot. `AuthorizationResolver` takes `PermissionRegistry` through lazy container construction, and current application/controller/service usages resolve it on demand. No existing Core provider inspected resolves it before the runtime provider's booting callback. `CoreModuleRegistry` is a read-only module catalog and does not resolve `PermissionRegistry`.

**Prototype evidence:** A separate temporary harness bootstrapped the actual application and installed an `Application::beforeResolving(PermissionRegistry::class, ...)` detector. The Runtime booting contribution callback ran before the first explicit registry resolution. It merged one valid permission from an active plugin and rejected inactive and invalid contributions. The resolved registry preserved existing Core permission names and aliases. The harness also checked that no catalog materialization service or role manager was resolved and that no DB queries occurred:

```text
PASS plugin_contribution_callback_ran_before_first_resolution
PASS active_valid_permission_registered
PASS inactive_permission_rejected
PASS invalid_permission_rejected
PASS core_permission_preserved
PASS core_alias_preserved
PASS no_catalog_materialization_service_resolved
PASS no_role_manager_resolved
PASS no_database_queries_during_registry_resolution
```

**Decision:** Keep contribution at the Runtime `$app->booting(...)` boundary, before the first `PermissionRegistry` resolution. Add a regression test that fails if `beforeResolving` fires before the contribution callback; gather and validate all contributions first, then merge only valid, active, compatible plugin permissions into the existing `master-core-roles-permissions.extensions` config while preserving Core `abilities` and `aliases`. Reject duplicate/cross-namespace definitions. If a future Core provider starts resolving the singleton earlier, do not rely on callback order: change the integration boundary to an explicit `PluginPermissionContributionRegistry` consumed by `PermissionRegistry` (or an equivalent lazy provider) and gate implementation on a new timing test. Neither boundary may automatically materialize permission rows or grant roles; only the existing explicit catalog/role workflows may do so.

### Issue 4 — Audit transaction consistency

Source inspection confirms `AuditLogger::record()` is documented to persist synchronously on the current connection. `DatabaseAuditLogger::record()` inserts with `Illuminate\\Support\\Facades\\DB::table(...)`, which uses Laravel's current default database connection. Lifecycle state must likewise use `DB::connection()` with no alternate connection name (the configured default); then a surrounding `DB::transaction(...)` encloses both state mutation and the audit insert on the same connection. The proposed schema/runtime must not permit the plugin-state repository to use a separate connection. A host override of `AuditLogger` that writes elsewhere breaks this proof and must fail preflight unless a future connection-aware transactional contract is designed. This is source-level connection verification; no database connection or query was made during this review.

The existing `AuditEventCatalog` is a closed allowlist and `DatabaseAuditLogger` rejects unknown event names/fields, sanitizes metadata against each event definition, and accepts only `succeeded`, `failed`, or `denied` outcomes. Do not open the catalog or bypass the logger. Before lifecycle commands are implemented, add a narrowly scoped reviewed catalog definition for terminal plugin lifecycle events (including a bounded operation/correlation ID if approved); retain existing Audit Logs catalog and transaction semantics.

**Revised event/transaction policy:**

1. Authorization and input validation happen before mutation. A denied operation emits at most one terminal `denied` event in its own transaction and changes no state.
2. A valid activation/deactivation runs one default-connection transaction: lock the runtime generation row, check current state and dependencies, update desired state and generation with an operation ID, then synchronously write exactly one catalogued `...succeeded` event through the existing `AuditLogger`. Commit only if both succeed. Audit insert failure rolls back state. A desired-state no-op does not emit another success event.
3. If that transaction fails and is known rolled back, write exactly one corresponding `...failed` event in a separate transaction after rollback, reusing the operation ID. If recording that failure also fails, write only sanitized protected operational diagnostics and report that the failure could not be durably audited; do not claim it was audited.
4. If the client/connection error makes commit outcome ambiguous, reread state and the operation ID on a fresh connection. If committed, retain the success event and do not emit failure. If outcome remains uncertain, report `outcome_unknown`, do not automatically retry, and require reconciliation; do not create contradictory success/failure events.
5. Provider boot failures are not lifecycle state transactions. Their audit is best effort so an optional audit outage cannot abort unrelated/Core boot; sanitized protected operational logging is the fallback. This does not weaken mandatory atomic audit for explicit state mutation.

Do not introduce `requested` plus `succeeded` events for a single operation. No lifecycle success/failure names become valid until explicitly registered in the closed catalog with bounded metadata. Preserve its current event allowlist, default connection semantics, and synchronous insert behavior.

### Revised schema and decisions summary

- `master_core_plugin_runtime`: `id`, shared desired-state `generation`, deployment-operation lock/lease metadata with safe expiry/owner rules, and `updated_at`; remove global route/config cache generation columns.
- `master_core_plugin_node_caches`: proposed per-node/per-release cache verification ledger described above. Ledger entries are evidence for that node's local artifacts only, never a substitute for worker drain/restart verification.
- `master_core_plugins`: retain the prior per-plugin desired-state proposal and add `last_operation_id` (opaque ULID) for ambiguous-commit reconciliation. No provider class, executable manifest, or permission payload is persisted.
- Explicit support excludes rolling lifecycle changes. Activation/deactivation requires an all-node/all-worker barrier.
- RBAC callback ordering is currently safe in Laravel 12.71.0, with a first-resolution test as a release gate.
- Provider runner catches per-plugin `Throwable` but makes no transactional rollback or sandbox claim.
- State and success audit are atomic only when both use the same default connection; provider failure audit remains best effort.

### Historical acceptance criteria — superseded

The following requirements were proposed for the superseded executable-plugin design. Do not use them as current requirements or acceptance criteria:

6. Plugin lifecycle callbacks use the Core runner and narrow provider contract. Register callbacks run from the Runtime booting boundary after ordinary Core/host registration; boot callbacks run after ordinary Core/host provider boots and preserve plugin topological order. Per-plugin `Throwable` isolation is proven for both callbacks; no `ServiceProvider` bypass or late registration occurs.
7. Tests demonstrate that a failed plugin cannot stop a later healthy plugin or unrelated Core provider boots, and explicitly demonstrate that container/router side effects made before an exception remain. Documentation never calls those effects rolled back. Safe mode/restart remains required where partial side effects may be unsafe.
8. Shared generation identifies desired plugin state only. Every node verifies its own route/config artifacts by immutable release ID, state generation, and local hashes; a partial build cannot mark ready. Lifecycle changes require the documented all-node and all-worker drain/rebuild/restart barrier; no rolling lifecycle support is claimed.
11. Successful lifecycle state mutation and its terminal audit record commit atomically on the same default DB connection. Known rollback failure audit occurs once after rollback; ambiguous outcomes are reconciled without duplicate/contradictory events. Provider boot-failure audit is best effort. Existing closed AuditEventCatalog validation and logger semantics remain intact.

Add explicit gates: (a) Laravel 12.71.0 isolated tests for register and boot exceptions, route/container partial mutations, Core continuation, and ordering; (b) cache ledger tests with two simulated nodes, mismatched local hashes, partial failure, concurrent deployment lock, and old-worker barrier; (c) a first-resolution spy proving RBAC contributions precede `PermissionRegistry` resolution and never materialize/grant; and (d) default-connection transaction tests proving state/success-audit atomicity, one post-rollback failure record, ambiguous commit reconciliation, and best-effort provider diagnostics.

### Remaining limitations

- Provider callbacks execute trusted in-process PHP; ordinary exception catches do not sandbox or revert mutations.
- The provider prototype used the installed Laravel 12.71.0 only; supported patch/minor versions need CI coverage.
- RBAC prototype covers current provider timing and registry behavior only. The implementation must retain the early-resolution tripwire as Core evolves.
- Cache readiness is local artifact evidence, not proof that the orchestrator drained every old worker; deployment infrastructure must supply that barrier.
- Octane remains uninstalled and unverified. Either add a supported integration matrix later or explicitly mark it unsupported for the first lifecycle release.
- Audit connection atomicity depends on the default connection and the current synchronous `DatabaseAuditLogger`; alternate-connection logger overrides are unsupported until a transactional contract exists.
- No migration, database connection/query, project test suite, application/package code change, dependency change, or release action was performed for this correction review.

## 14. Historical prototype audit actions and status

Checks executed for this correction review were read-only source inspection, `php artisan --version` in the prior planning pass, an isolated Laravel 12.71.0 provider failure harness, and an isolated actual-application RBAC first-resolution harness under `%TEMP%`. The provider harness passed register/boot `Throwable` containment, Core and healthy plugin continuation, approved ordering, and persistence of partial container/router side effects. The RBAC harness passed the first-resolution tripwire and rejected invalid/inactive contributions without materialization/grants. Audit source inspection confirmed synchronous DB facade insertion on the current default connection and closed catalog enforcement. Multi-node cache behavior was evaluated against Laravel's local cache artifacts; no deployment nodes were mutated or contacted. Octane is absent and was not executed.

No full test suite, Composer/npm dependency operation, migration, seeder, database query against the project database, role/permission mutation, package/source implementation, Git staging, commit, push, tag, or release action was performed. The existing `v1.0.0` commit/tag and prior local work remain unchanged. This planning document is the only repository path changed by this correction review.

**Phase 17 status:** technical correction review and isolated prototypes complete. Full lifecycle implementation has not started and requires explicit owner approval.
