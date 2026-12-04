# Phase 17 Plugin Activation State — Proposed Decision Record

**Project:** Laravel Master Core
**Status:** Architectural direction approved in principle; schema and operational details below are proposals pending owner approval.
**Scope:** Contract and stage planning only. No source code, migration, database, Composer, or runtime changes are authorized by this record.

**Status clarification — 2026-11-30:** Runtime DDL schema-policy principles are now owner-approved, while this record's exact column/table proposals and operational mechanics remain unaccepted. The current source-backed proposal is [phase17-runtime-ddl-contract-proposal.md](phase17-runtime-ddl-contract-proposal.md); where older field/table details conflict, the approved conceptual mapping in Owner Decision Register §10.2 and the proposal's explicit unresolved notes control. This status update grants no implementation, migration, or database authorization.

## 1. Decision summary

The approved direction is database-authoritative desired activation state. Newly discovered plugins are inactive; discovery never executes providers; plugin packages do not enter Laravel's ordinary provider list; and `MASTER_CORE_PLUGIN_SAFE_MODE=1` prevents third-party provider execution. If activation state cannot be trusted, Core continues without third-party providers.

This record proposes a portable schema and precise generation, transaction, cache, and recovery rules for review. It does not treat the schema proposal in the Phase 17 plan as an already approved migration contract. The Phase 17 plan assigns persistence to Stage 17.2, but the completed Stage 17.2 change in this checkout is the `PluginProviderMetadataGuard` integration in `bootstrap/app.php`; no activation tables or persistence repository exist. The proposed supplemental stages below preserve that completed work and make the missing prerequisite explicit.

## 2. Existing decisions and contracts reviewed

- [Phase 16 plugin architecture proposal](phase16-plugin-architecture-proposal.md) separates package-owned immutable manifest metadata from host-owned mutable activation state, prohibits provider execution during discovery, and defers exact persistence schema and recovery behavior to Phase 17.
- [Phase 17 lifecycle implementation plan](phase17-plugin-lifecycle-implementation-plan.md) specifies database-authoritative state, inactive-by-default behavior, local Artisan activation/deactivation, a process safe-mode flag, boot-boundary registration, per-plugin error containment, active-route guards, and cache generations. Its schema and node-cache ledger are expressly marked proposed/not implemented.
- Stage 17.0's roadmap exit gate calls for a reviewed API/schema decision record before implementation.
- Stage 17.1's package foundation provides validated descriptors, Composer-only plugin discovery, manifest validation, dependency resolution, an in-memory duplicate-rejecting registry, and a `PluginProvider` contract with `register()` and `boot()` callbacks. Discovery does not load provider classes.
- Stage 17.2 currently validates and refreshes Laravel package-provider metadata before Laravel registers providers. It forbids plugin provider auto-discovery and leaves ordinary Laravel/Core provider registration intact. It does not read activation state or execute plugin providers.

Current package-source observations: `PluginDescriptor` sets status to `inactive`; `ComposerPluginDiscovery` considers only installed Composer packages of type `master-core-plugin`; `PluginRegistry` rejects duplicate IDs; `PluginDependencyResolver` returns deterministic dependency-first order but does not activate or persist plugins; and `PluginRuntimeServiceProvider` currently binds the registry only.

## 3. Proposed persistence schema — requires approval

Use three tables: a per-plugin desired-state table, one global runtime-generation/operation-lock row, and a per-node/per-release cache-readiness ledger. The first two hold activation authority and serialization metadata. The third is operational evidence and never grants activation. Do not persist provider runtime failures in the desired-state row or add a fourth runtime-status table in the first release.

### 3.1 `master_core_plugins`

One row per plugin identity for which an explicit lifecycle decision has been recorded. Discovery itself does not insert rows. A missing row means inactive.

| Column | Proposed portable type | Null/default | Key or constraint | Purpose |
|---|---|---|---|---|
| `plugin_id` | `VARCHAR(190)` | Not null | Primary key; binary/case-sensitive identity | Immutable, canonical lower-case manifest ID; binds host state to the manifest identity. |
| `composer_package` | `VARCHAR(190)` | Not null | Unique; binary/case-sensitive identity | Exact installed Composer package name expected for this plugin ID; prevents state from transferring to a different package. |
| `desired_state` | `VARCHAR(16)` | Not null; default `inactive` | Application-enforced values `active`, `inactive`; index | Host's desired state. No database-specific enum is required. |
| `resolved_version` | `VARCHAR(64)` | Not null | — | Canonical SemVer version explicitly reviewed/activated; compared with the validated manifest and Composer-installed version. |
| `composer_reference` | `VARCHAR(64)` | Nullable | — | Exact Composer source reference at approval time; null is a meaningful value only when both approved and current metadata have no reference. |
| `manifest_sha256` | `CHAR(64)` | Not null | — | Lower-case SHA-256 of the exact validated manifest bytes; any byte change requires explicit revalidation/reactivation. It is not a signature or trust proof. |
| `state_generation` | `BIGINT` unsigned where supported; nonnegative integer in application | Not null; default `0` | Index with `desired_state` if useful | Global generation at which this row last changed; diagnostic consistency marker, not an independent authority. |
| `desired_active_at` | Timestamp UTC | Nullable | — | Time of the latest successful desired-state transition to active. |
| `desired_inactive_at` | Timestamp UTC | Nullable | — | Time of the latest desired-state transition to inactive. |
| `changed_by_type` | `VARCHAR(64)` | Nullable | — | Opaque actor kind for audit correlation; no host user model assumption. |
| `changed_by_id` | `VARCHAR(190)` | Nullable | — | Opaque actor identifier; deliberately no foreign key to a host user table. |
| `last_operation_id` | `CHAR(26)` | Nullable | Unique when non-null | Opaque canonical ULID for the last committed state operation; supports reconciliation after an ambiguous commit without storing executable or sensitive data. |
| `created_at` | Timestamp | Not null | — | Row creation time. |
| `updated_at` | Timestamp | Not null | — | Last persisted state change time. |

**Constraints and indexes:** primary key on `plugin_id`; unique indexes on `composer_package` and non-null `last_operation_id`; index on `(desired_state, state_generation)`; `CHECK desired_state IN ('active','inactive')`; `CHECK state_generation >= 0`; application validation for exact canonical identifiers, SemVer, reference, lower-case SHA-256, ULID, and actor bounds. No foreign keys are proposed: plugin identities are external Composer artifacts, and actor IDs are intentionally opaque. In particular, there is no foreign key to users, roles, permissions, or Core module tables.

**Identity comparison rules:** all identity strings are ASCII and canonical lower-case. Validate `plugin_id` against the manifest ID grammar and `composer_package` against Composer's lower-case package grammar before persistence; compare exact bytes (MySQL/MariaDB `ascii_bin` or equivalent binary collation; SQLite `BINARY`). Do not lowercase values during comparison because that would conceal non-canonical stored data. Compare version as normalized SemVer without a leading `v`; the validator must also establish that manifest version and installed package version are equal under the existing package contract. Compare Composer reference byte-for-byte. Null reference equals only null reference; null-to-value or value-to-null is an identity mismatch requiring explicit review, not an automatic update. Compare the lower-case 64-character manifest hash using constant-time equality. A mismatch disables that plugin and is reported with a sanitized reconciliation code. The database never supplies a provider class, path, manifest, route file, or executable value.

### 3.2 `master_core_plugin_runtime`

Exactly one control row, `id = 1`, initialized by the separately approved migration with generation `0`.

| Column | Proposed portable type | Null/default | Key or constraint | Purpose |
|---|---|---|---|---|
| `id` | Small integer | Not null; value `1` only | Primary key; `CHECK (id = 1)` | Stable row to serialize lifecycle changes and anchor one global generation. |
| `generation` | `BIGINT` unsigned where supported; nonnegative integer in application | Not null; default `0` | — | Monotonic global desired-state revision used by boot snapshots and cache validation. |
| `deployment_lock_owner` | `VARCHAR(128)` | Nullable | — | Unique deployment operation/process identity holding the database-backed lease. |
| `deployment_lock_operation_id` | `CHAR(26)` | Nullable | — | ULID binding the lease to one activation/deployment/cache operation. |
| `deployment_lock_expires_at` | Timestamp UTC | Nullable | — | Lease expiry used for detection; expiry alone never authorizes automatic takeover. |
| `deployment_lock_fencing_token` | Nonnegative `BIGINT` | Not null; default `0` | — | Monotonically increasing token; stale owners cannot commit after a later owner acquires the lock. |
| `updated_at` | Timestamp | Not null | — | Last generation update time. |

No foreign keys. The singleton row is infrastructure, not a plugin activation row. A missing row, invalid ID, malformed lease, negative/non-integer generation/token, or value outside the supported PHP integer range makes the activation snapshot or lock untrusted and disables plugin execution/state mutation as appropriate.

### 3.3 `master_core_plugin_node_caches`

Operational ledger, not an activation source. A node is ready only for its own immutable release and exact global state generation.

| Column | Proposed portable type | Null/default | Key or constraint | Purpose |
|---|---|---|---|---|
| `node_id` | `VARCHAR(128)` | Not null | Part of primary key | Explicit deployment identity from `MASTER_CORE_NODE_ID`; never guessed from request data. |
| `release_generation` | `VARCHAR(128)` | Not null | Part of primary key | Immutable build/release identity from `MASTER_CORE_RELEASE_GENERATION`. |
| `plugin_state_generation` | Nonnegative `BIGINT` | Not null | Index | Global activation generation represented by the local artifacts. |
| `artifact_operation_id` | `CHAR(26)` | Nullable unless `ready` | — | ULID identifying the immutable artifact pair referenced by this ledger row. |
| `promotion_fencing_token` | Nonnegative `BIGINT` | Nullable unless `ready` | — | Lease fencing token authorizing publication of this exact artifact pair. |
| `route_cache_sha256` | `CHAR(64)` | Nullable | — | Digest of this node's route artifact. |
| `config_cache_sha256` | `CHAR(64)` | Nullable | — | Digest of this node's config artifact. |
| `cache_status` | `VARCHAR(16)` | Not null; default `stale` | Application-enforced `ready`, `stale`, `failed`; index | Readiness state for this exact node/release/generation. |
| `built_at` | Timestamp | Nullable | — | Successful local build time. |
| `reported_at` | Timestamp | Not null | — | Latest local readiness report. |
| `last_cache_error_code` | `VARCHAR(64)` | Nullable | — | Sanitized stable cache-build/verification failure code only; not a provider runtime-failure record. |
| `created_at`, `updated_at` | Timestamps | Not null | — | Ledger row timestamps. |

**Constraints and indexes:** primary key `(node_id, release_generation)`; index `(plugin_state_generation, cache_status)`; checks for nonnegative generation/token and `cache_status IN ('ready','stale','failed')`; a `ready` row requires artifact operation ID, fencing token, and both hashes; application validation for identifiers and hashes. No foreign key to activation rows: a ledger row describes a node artifact set, not plugin ownership. No row or a non-`ready` row is fail-closed for plugin routes/providers on that node. Provider callback failures remain in the process-local derived registry and sanitized protected operational logs, with best-effort persistent audit; no fourth table is justified unless a later cross-process status requirement is approved.

## 4. Proposed generation semantics — requires approval

Choose **one global generation**, not one generation per plugin. A lifecycle mutation can affect dependents, route/config caches, and shared workers; a global revision gives each process and node one unambiguous desired-state snapshot. Per-plugin counters would reduce unrelated invalidations but require dependency-closure and cache-composition logic that the current contracts do not provide.

1. Initialize the singleton generation at `0` in the migration. No plugin is thereby active.
2. Increment once for every **effective committed** activation-state change. A no-op request (already in the requested state with the same identity/version/hash) does not increment. Discovery, validation, list/status reads, failed validation, and failed/rolled-back transactions do not increment.
3. Serialize concurrent lifecycle changes by locking the singleton row inside the same transaction as the state write and audit event. Each successful transaction reads `g`, writes the row's `state_generation = g + 1`, changes the desired state, records audit, and sets the singleton to `g + 1` before commit. Audit failure rolls the whole transaction back.
4. Read one transactionally consistent snapshot of the singleton and activation rows at application boot using the engine-specific strategy in section 7. Do not mix state rows read before and after a generation change. Recheck generation immediately before provider execution and before accepting route/cache readiness. If it differs from the captured value, discard the plugin plan, execute no further plugin callbacks, mark the runtime/cache stale, and keep Core routes available.
5. Each node compares its own cache ledger and local route/config artifact digests against both the immutable release ID and global generation. A different node's `ready` row never makes this node ready. A generation change invalidates route and config artifacts on every node and requires coordinated rebuild/restart.
6. Require 64-bit PHP and an integer range that round-trips the selected database `BIGINT` representation. Reject malformed, negative, non-integer, or non-round-trippable generation values. At `PHP_INT_MAX` (or the lower database maximum), refuse further activation changes with a sanitized operational error; never wrap, reset, or reuse a generation. Recovery requires an explicitly reviewed maintenance procedure.
7. A generation change that races with provider callbacks cannot roll back PHP side effects already performed. The deployment barrier in section 7 is therefore required; generation rechecks are detection/containment, not transactional rollback.

## 5. Execution modes and cache/provider sequence — proposed contract

Safe Mode has precedence over every other mode. It is read from the OS/service process environment before considering plugin providers and cannot be enabled or disabled by a request. In Safe Mode no third-party `register()` or `boot()` callback runs, including during cache generation.

| Mode | Entry and use | Eligible provider execution | Route/cache behavior |
|---|---|---|---|
| **Normal Runtime** | Ordinary web/console/worker application boot; no cache-build flag. | Only after one trusted database snapshot, installed package identity, manifest hash/version/reference, compatibility, dependency closure, desired active state, generation, release, and this node's local cache hashes are verified. The in-memory registry selects only explicitly active descriptors in deterministic dependency-first order. | Cached plugin routes are accepted only when the route guard verifies this node's exact ready ledger/artifact tuple. If any check fails, skip third-party providers and block plugin routes; Core continues. Providers do not re-register cached routes during normal cached startup. |
| **Controlled Cache Build** | Separate maintenance/deployment CLI process, never a web request. Entered only by the reviewed cache command and explicit process mode; traffic and long-lived workers must already be drained. | May execute only the descriptors whose state snapshot is trusted and explicitly `active`, and whose Composer package, manifest, version/reference, dependencies, and generation validate. Inactive, missing, invalid, duplicate, incompatible, or blocked plugins are never executed. Safe Mode overrides this mode and executes none. | Builds route/config artifacts for one immutable release and captured generation in an isolated release-specific staging location. The build process is separate from normal request serving and does not make the live node ready until both artifacts and hashes verify and generation remains unchanged. |
| **Safe Mode** | `MASTER_CORE_PLUGIN_SAFE_MODE=1`, directly from process environment. | No third-party providers, regardless of active rows or cache-build request. Normal Laravel and Core providers remain eligible. | Core routes operate. Plugin routes are unavailable/guarded. Cache build in Safe Mode may produce Core-only artifacts but must never mark plugin caches ready. |

In **Controlled Cache Build**, normal framework/application/Core providers required by Laravel's fresh application boot run normally; the Core Plugin Runtime runner may run only validated and explicitly active third-party providers. In **Normal Runtime**, any configured PHP process that cannot obtain a trusted current DB snapshot executes no third-party provider. A long-lived process that already loaded providers cannot be retroactively revoked by a failed DB read; lifecycle operations therefore require the approved drain/restart barrier, and emergency recovery uses Safe Mode plus process restart.

### Controlled cache build order

1. The deployment orchestrator enters maintenance, stops admitting traffic, drains web traffic and every supported long-lived worker on every required node, then acquires the deployment lease described in section 7. If the lock/barrier cannot be proven, abort without changing state or package files.
2. A separate CLI build process captures generation `G0` and a transactionally consistent activation snapshot, then rediscovers and validates installed Composer metadata/manifests and dependency order. It checks identity against the database before loading any provider class.
3. Build config and route artifacts in an isolated immutable release-specific staging area. Each cache-producing fresh application boot uses Controlled Cache Build mode and the exact same release/state snapshot. It executes only active validated providers. Do not serve web requests from this build process.
4. Re-read generation after each cache artifact and at the end. Require `Gfinal = G0`; verify both artifacts against their own computed hashes, release ID, and plugin-state generation. A changed generation, exception, missing artifact, hash mismatch, or partial build means `failed`/`stale`, not ready.
5. Publish the complete verified artifact pair through the fenced promotion protocol in section 7. The route/config files are immutable and operation-specific; writing or renaming either file does not make it active. The node-cache ledger's single `ready` row is the authoritative pointer to the pair. A transaction must lock the runtime singleton and the node ledger, then verify the current lease owner, operation ID, unexpired lease, fencing token, unchanged generation, and both staged artifact hashes immediately before changing that pointer. Lease recovery and a newer acquisition lock the same singleton, so they serialize against publication. If any check fails, do not publish; plugin routes remain unavailable or continue using a separately verified prior pointer only if that prior tuple is still current and explicitly permitted by the deployment barrier.
6. Write the node/release ledger row as `ready` only as the pointer commit in that promotion transaction. Each ready row records the artifact operation ID, promotion fencing token, generation, release, and both hashes. If a build fails, keep the node not-ready for plugin routes; preserve Core availability. Do not claim provider exception containment rolled back callbacks or sandboxed them.
7. Restart/recreate all relevant workers, verify every required node's own release/generation/artifact-operation/fencing/hash tuple and health, then reopen traffic. One node's ready row cannot authorize any other node. If the platform cannot resolve the ledger pointer before Laravel consumes route/config caches, keep plugin routes and providers disabled until a supported loader/pointer mechanism is implemented and verified.

This resolves the apparent cache/provider cycle: Controlled Cache Build is the only mode allowed to execute validated active providers before that node's plugin cache tuple is ready. Normal Runtime requires readiness before plugin execution/routing. A failed build leaves the node unavailable for plugin routes rather than falling back to stale plugin routes.

The node-cache ledger is **mandatory for any first release that enables third-party providers or plugin routes**. If deployment cannot supply valid `MASTER_CORE_NODE_ID` and `MASTER_CORE_RELEASE_GENERATION`, plugin execution/routes remain disabled. Provision `MASTER_CORE_NODE_ID` once as a stable, unique opaque identifier per node; inject `MASTER_CORE_RELEASE_GENERATION` from the deployment system as an immutable release/build identifier, not a request value or mutable branch name. Do not derive either from an absolute filesystem path. A ledger row has no time-based TTL: it becomes stale immediately when release ID, desired generation, local artifact hash, or required status differs. Local artifact bytes must be rehashed and compared on boot/route guard; a matching row alone is insufficient. A node becomes `ready` only after both staged artifacts are promoted and re-read/hash-verified against the captured generation/release. The exact required-node inventory comes from the deployment orchestrator, not from whichever rows happen to exist in the ledger.

## 6. Fail-closed state and boot behavior — proposed contract

| Condition | Proposed behavior |
|---|---|
| First installation, before the approved migration | Core boots normally; no third-party provider executes. Sanitized operational warning may state plugin state is unavailable. |
| Tables exist but there are no plugin rows | All discovered plugins are inactive. No discovery writes or implicit activation. |
| Activation table missing | Treat all third-party plugins as inactive; Core continues. Plugin routes fail closed. |
| Database unavailable or snapshot read fails | Treat all plugin state as untrusted; execute no third-party provider. Do not fall back to a prior active cache. |
| Runtime singleton missing/duplicated/invalid or generation corrupt | Treat the entire activation snapshot as untrusted; execute no third-party provider and block plugin routes. |
| A single activation row is malformed or has an unsupported state | That plugin is inactive/invalid and cannot execute. If malformed data prevents a complete, deterministic snapshot, disable all plugins for that boot. Never coerce unknown state to active. |
| Unknown `plugin_id` in storage | Do not map it to another descriptor or execute it. Retain row for explicit reconciliation and report a sanitized orphan status. |
| `plugin_id` matches but Composer identity/version/reference/hash differs | Do not execute that descriptor. Retain state for review; do not transfer it to a replacement package or silently rewrite identity. |
| Composer package removed | Retain activation history/state; report orphan/not installed; do not delete row or run provider. Explicit reconciliation only. |
| Manifest invalid, duplicate ID, incompatible API, missing/incompatible dependency, cycle, or dependency not active | Do not execute affected provider. Block dependents as well. Keep discovery separate and do not change persisted desired state automatically. |
| Normal Runtime has active desired state but node cache is missing/stale/failed or release differs | Skip provider registration and deny plugin routes with the planned safe unavailable response; Core routes remain available. Controlled Cache Build is the sole exception and may execute only active, fully validated providers to produce a fresh artifact pair. |
| `MASTER_CORE_PLUGIN_SAFE_MODE=1` | Skip all third-party provider `register()` and `boot()` callbacks independent of DB state. Preserve normal Laravel/Core providers. Guard plugin routes; safe mode is process/deployment controlled, not request controlled. |

The runtime may expose sanitized derived statuses (`inactive`, `active`, `invalid_manifest`, `duplicate_id`, `dependency_blocked`, `incompatible`, `boot_failed`, `not_installed`, `cache_stale`) but persisted state remains only `active`/`inactive`. Status output must omit provider paths/classes, raw manifests, exception traces, environment values, and secrets.

## 7. Deployment locking, transactions, and boot snapshot — proposed contract

- **Recommended strategy:** use a DB-backed deployment lease in the shared `master_core_plugin_runtime` singleton as the cross-process/cross-node lifecycle-and-package-change lock, plus a short database row lock on that same singleton for each state transaction. Do not use database advisory locks as the primary mechanism because support and connection-scoped lifetime vary by engine. The orchestrator must acquire/renew the lease before activation, deactivation, plugin package deployment, or cache build and must also prove traffic/worker drain; the DB lease alone cannot drain workers.
- The current supported deployment topology is not declared. This recommendation is viable across nodes only if they share the same authoritative database and every deployment actor honors the lease. If that is false, the owner must select and test an external orchestrator lock service before multi-node lifecycle support is claimed. No lock-service outage may fall back to an unlocked mutation.
- **Lease state machine:** `owner = NULL` is unowned and can be acquired normally. `owner != NULL` with an unexpired lease is owned/busy. `owner != NULL` with an expired lease is still owned/stale and cannot be automatically taken over; expiry is a signal for operator recovery, not ownership transfer. Recovery is an explicit operator action and is allowed only after verifying that the previous owner process is stopped, traffic/workers are drained, and no deployment, cache build, or promotion remains in flight. In one transaction, recovery locks the singleton and verifies the exact recorded owner, operation ID, and fencing token for the stale lease; it then clears owner/operation/expiry, increments the fencing token, and records the recovery in an approved protected operational record. A subsequent operation must acquire normally using the resulting unowned row and the observed token. An uncertain process or operation means recovery is refused. Recovery audit storage/contract remains pending approval as noted in section 9.
- **Lease operation checks:** every acquisition, renewal, release, and recovery must lock/read the singleton and verify the expected owner, operation ID, and fencing token. Acquisition requires owner, operation ID, and expiry all null and the fencing token equal to the value observed for that unowned row; it then increments the token and atomically writes a new owner, operation ID, and expiry. Renewal succeeds only for the exact owner/operation/token while the lease is still unexpired; an expired lease must go through explicit recovery. Release clears ownership only for the exact owner/operation/token and does not decrement or reset the fence. Every state commit and artifact-pointer promotion also verifies the exact lease tuple and expiry in its final transaction. These compare-and-update checks make delayed operations with an old token stale.
- Proposed acquisition timeout is a bounded 60 seconds; initial lease duration proposal is 5 minutes with heartbeat/renewal every 60 seconds. Long builds must renew and fail closed on renewal uncertainty. These timings are proposals requiring deployment-specific approval/load testing and are not validated for this deployment.
- Lock acquisition or state storage unavailable means lifecycle mutation/cache promotion aborts. A fresh Normal Runtime boot whose snapshot cannot be read executes no third-party provider and blocks plugin routes. A process that was already running cannot be retroactively revoked by a failed read; lifecycle operations therefore require the drain/restart barrier and emergency Safe Mode.
- Lifecycle mutations are explicit local Artisan operations as described in the Phase 17 plan. No lifecycle HTTP API is included in this proposal. If an API is later requested, it needs a separate contract for authentication, authorization, CSRF, audit, concurrency, and deployment barriers.
- Activation/deactivation runs in one DB transaction: acquire the singleton generation row lock; rediscover and validate the exact installed package and manifest; validate compatibility and the complete dependency closure; enforce identity binding; write the new desired state and row generation; synchronously write the approved lifecycle audit event on the same connection; increment global generation; commit. Any failure rolls back all DB changes. No provider executes inside this transaction.
- A change to a dependency's desired state must validate active dependents. The default proposed policy is to refuse deactivation while active dependents require it, unless the same explicit operation includes a reviewed cascade plan. No silent cascade is allowed.
- **Consistent snapshot strategy (required, not yet verified):** use one database connection and one explicit read transaction for the singleton generation and the complete activation-row set. For MySQL and MariaDB, require InnoDB for these tables and set/verify `REPEATABLE READ` before beginning the transaction; the first ordinary consistent `SELECT` establishes the MVCC snapshot, and all subsequent reads must use that same transaction/connection (no locking reads, replica switch, or second connection). For SQLite, begin an explicit read transaction on one connection and make the first ordinary `SELECT` establish the read snapshot; read the singleton and activation rows on that same transaction/connection. Do not infer snapshot behavior from defaults. If the deployed SQLite journal mode or engine behavior cannot retain a stable read snapshot while a writer commits, retry the whole read after the writer completes or fail closed; never combine results from separate attempts. The lifecycle writer must update activation row(s) and singleton generation in one transaction. Under these rules, a snapshot established before commit sees the old generation and old rows; one established after commit sees the new generation and new rows. A snapshot must never observe a mixed revision. Any required engine/isolation setup failure disables plugin execution for that boot. These strategies and the listed database versions remain proposals until isolated concurrency tests pass for each supported engine/version.
- **Snapshot concurrency acceptance tests:** (a) establish the read snapshot before a lifecycle transaction commits, then prove it returns the complete pre-commit generation and activation rows; (b) establish it after commit, then prove it returns the complete post-commit pair; (c) force concurrent changes and assert no result combines generation from one revision with rows from another; (d) change generation after snapshot capture but before provider execution and prove no subsequent plugin callback runs. Run with isolated MySQL, MariaDB, and SQLite databases/connections and representative supported journal/isolation settings. Until each engine passes, mark it unverified and do not claim support for that engine.
- Bootstrap validates the snapshot against freshly discovered descriptors. It does not write state or hold a database row lock while executing provider PHP. Immediately before the first provider callback and between callbacks, it re-reads the generation; a mismatch invalidates the plan and stops all further callbacks. Recheck again before queued `boot()` callbacks. A mismatch stops remaining callbacks and makes plugin routes unavailable. The deployment drain/lease barrier is still required because no database check can undo callback side effects or eliminate a commit racing after the final check. Already-run callbacks may have left partial side effects; do not claim rollback or sandboxing.
- Provider `register()` and `boot()` each run inside their own `catch (Throwable)` boundary. A failed plugin is quarantined for that process; its dependents are also blocked. Independent healthy plugins may continue only if generation and route/cache state remain valid. Failure details are sanitized; raw exceptions are not returned to clients. Best-effort boot-failure audit/logging must not prevent healthy Core from booting.
- **Fenced cache-promotion protocol:** route and config artifacts are written as a pair under immutable paths keyed by node, release, generation, operation ID, and fencing token. They are fully written, flushed where supported, parsed/validated, and hashed before publication. They are never promoted by replacing two live cache files in sequence. After verification, a short transaction locks the runtime singleton and target node-ledger row, then revalidates owner, operation ID, fencing token, unexpired lease, current generation, release, staged pair identity, and hashes. This final check and the ledger pointer update are serialized with explicit stale-lease recovery and newer lease acquisition because all lock the same singleton row. Only the committed ledger pointer makes a pair eligible; a stale process with an obsolete token cannot commit a pointer after newer ownership/recovery. The runtime/route guard must resolve one ready ledger tuple and verify both referenced immutable files and hashes before exposing plugin routes. If the loader cannot safely resolve this pointer before framework route/config cache consumption, fail closed; do not fall back to sequential file replacement.
- **Crash behavior and acceptance tests:** a crash before pointer commit leaves the previous valid pointer unchanged (or the node unavailable if invalidated) and only unreferenced immutable staged files; a crash during/after commit is reconciled by rereading the ledger tuple and verifying both hashes. A missing, mixed, partial, or hash-mismatched pair is never ready and plugin routes remain unavailable. Tests must race an operation with token N against recovery/new ownership with token N+1 and prove N cannot publish; crash before pointer update; crash immediately after commit; simulate missing/corrupt half-pairs; verify route guard fails closed; and verify old/new pointer visibility is one ledger revision. Run on isolated supported databases and each supported filesystem/deployment platform before claiming support. The database/filesystem pair has no cross-resource atomic transaction; immutable artifacts plus a single transactional pointer is the proposed equivalent. If that pointer mechanism cannot be implemented at the Laravel cache-loading boundary, plugin route/provider execution remains disabled pending a separately approved safe mechanism.
- Before any activation/deactivation or package deployment, use a deployment-wide maintenance/barrier: stop admitting traffic, drain web and long-lived workers on every node, serialize lifecycle/deployment operations with the lease, commit desired state, build and verify local route/config caches for the same release and generation on every node, restart workers, verify all node ledgers, then reopen traffic. The exact lock provider/orchestrator, deployment topology, and timings remain owner-approval items. No implementation or operational test result is claimed by this decision record.

## 8. Stage boundary reconciliation — proposed re-baseline

This sequence preserves completed Stage 17.2 metadata-guard work; it does **not** relabel that work as persistence or silently replace the approved stage history.

| Proposed work item | Scope | Exit gate |
|---|---|---|
| **17.2 (completed; retain historical name): Host provider-metadata guard** | Keep the existing `bootstrap/app.php` call and package guard unchanged. It protects Laravel's normal provider manifest and blocks plugin auto-discovery. | Existing Stage 17.2 tests/contract remain green. |
| **17.2A (supplemental prerequisite): Activation persistence** | After schema approval, add migrations and a repository for desired state, operation IDs, global generation and DB lease. No discovery writes, seeds, or provider execution. | Fresh/upgrade migration and fail-closed behavior pass on approved isolated DB engines; configured host DB untouched. |
| **17.2B (supplemental prerequisite): Audited lifecycle mutation path** | Add transaction service and the minimal explicit local activate/deactivate command needed to produce desired state before runtime can execute active plugins. State, generation, operation ID and success audit share the default connection. No lifecycle HTTP API. | Concurrent operations, lease fencing, audit rollback, known rollback/ambiguous commit, no-op, identity/dependency checks and CLI authorization pass. |
| **17.3A: Safe mode and route guards** | Implement process safe-mode precedence and guard plugin routes before any plugin route can be served. Preserve normal Laravel/Core providers and routes. | Safe Mode excludes providers in every mode; inactive, stale, missing-cache and unauthorized plugin routes fail closed; Core continues. |
| **17.3B: Controlled Cache Build and generation validation** | Implement separate CLI-only build mode, staged release artifacts, per-node ledger and before/after generation checks. It may execute only explicitly active, validated providers; Safe Mode still wins. | Inactive/invalid providers never execute; only a complete, hash-verified artifact pair for unchanged generation becomes ready; failed build leaves plugin routes unavailable. |
| **17.3C: Normal Runtime active-provider adapter** | At Laravel's `Application::booting` boundary, consume a trusted activation snapshot and ready local cache tuple; deterministic dependency order; per-plugin `register()` and queued `boot()` containment. Discovery stays provider-free. | Timing, order, duplicate execution prevention, inactive/invalid/dependency-blocked exclusion, safe mode, cache mismatch and provider failure tests pass. |
| **17.4: Deployment and operator tooling** | Complete discover/validate/status/cache/recovery commands, deployment barrier integration, worker restart procedures and runbook. Activation commands introduced in supplemental 17.2B remain the only state mutation interface. | No Composer install, migration execution, grant changes, ambiguous identity operations or unlocked deployment; all required nodes verified before reopening traffic. |

```text
Phase 16 architecture
        |
Stage 17.1 validated discovery/contracts
        |
Stage 17.2 host metadata guard (COMPLETE; unchanged)
        |
17.2A persistence
        |
17.2B audited mutation path + explicit local activation command
        |
17.3A safe mode + route guards
        |
17.3B Controlled Cache Build + generation/ledger validation
        |
17.3C Normal Runtime active-provider adapter
        |
Stage 17.4 deployment/operator tooling + full lifecycle acceptance
```

The 17.2A/17.2B labels and the placement of the minimal activation command are proposed supplemental work items, not retroactive changes to the completed Stage 17.2. Stage 17.3 is split into explicit prerequisites so cache generation and route protection are available before normal active-provider execution. Owner approval is required to adopt this revised sequence and scope before implementation.

## 9. Audit event contract — proposed; catalog changes require separate approval

The current closed [AuditEventCatalog](../../packages/core/audit-logs/src/Support/AuditEventCatalog.php) contains no plugin lifecycle events. The current `DatabaseAuditLogger` accepts only catalogued event names, outcomes `succeeded`/`failed`/`denied`, and metadata keys explicitly allowlisted per event. Therefore none of the event names below is currently persistable; each requires a reviewed, separately approved addition to the closed catalog. Do not bypass the catalog.

| Event name proposed | Outcome | Proposed bounded metadata keys | Persistence rule |
|---|---|---|---|
| `plugin.activated` | `succeeded` | `operation_id`, `plugin_id`, `composer_package`, `package_version`, `manifest_sha256`, `generation` | Exactly one terminal success event in the same transaction as state and generation. No event for a no-op. |
| `plugin.deactivated` | `succeeded` | Same as activation | Exactly one terminal success event in the same transaction as state and generation. |
| `plugin.activation.denied` | `denied` | `operation_id`, `plugin_id` when valid, `reason_code` from a fixed allowlist | At most one terminal denial event in a separate transaction; no state change. |
| `plugin.deactivation.denied` | `denied` | Same as activation denial | At most one terminal denial event in a separate transaction; no state change. |
| `plugin.activation.failed` | `failed` | `operation_id`, `plugin_id` when valid, `reason_code` | After a known rollback, one separate failure event. If commit is ambiguous, reread operation ID/state first; never emit contradictory success/failure events. |
| `plugin.deactivation.failed` | `failed` | Same as activation failure | Same known-rollback/ambiguous-commit rule. |
| `plugin.provider_boot_failed` | `failed` | `plugin_id`, `composer_package`, `package_version`, `generation`, `phase` (`register` or `boot`), `failure_code` | Best-effort persistent audit only; audit outage must not stop unrelated/Core boot. |

Use category `plugin_runtime` (within the audit category length). Do not include raw exceptions, traces, file paths, secrets, provider class names, arbitrary manifest data, or request payloads. For plugin events, keep subject null unless a reviewed typed subject contract is added; identify the plugin through allowlisted metadata. HTTP-triggered operations can use the request's authenticated model as the audit actor. The existing logger does not derive an operator actor from a console process; whether to add a bounded CLI actor context or accept null actor fields for CLI mutations is an unresolved owner decision. Do not invent attribution.

The existing `AuditLogger::record()` contract says synchronous persistence on the current connection; `DatabaseAuditLogger` inserts through `DB::table()` on Laravel's default connection. Atomic success auditing is supported only if activation persistence also uses that exact default connection and the same surrounding transaction. An alternate-connection logger override must fail lifecycle preflight until a transaction-aware contract is approved. Provider failure audit is outside the activation transaction and best effort; sanitized protected operational logs are the fallback. Persistent events and logs are distinct: logs are operational diagnostics, not a substitute for audit history.

## 10. Database portability and migration requirements — proposed support floor

The repository declares PHP `^8.2`; the inspected checkout uses Laravel Framework `12.71.0`. It does not declare a complete production DB support matrix. Proposed first-release matrix, pending CI and owner approval: **64-bit PHP only; MySQL 8.0.16+; MariaDB 10.6+; SQLite 3.37+ for isolated tests. PostgreSQL is out of scope unless separately added to the matrix.** These are proposed test floors, not a claim of verified support. Verify the actual PDO driver, server version, collation, check-constraint enforcement, transactions, and lock semantics in CI before release.

- Use `BIGINT` for generations and fencing tokens. Require `PHP_INT_SIZE === 8`; store/parse as a nonnegative integer and refuse overflow at `PHP_INT_MAX` or the database maximum, whichever is lower. Never silently cast a larger decimal string or wrap.
- Enforce exact state/status values with `CHECK` constraints on engines that enforce them and repeat validation in application code. Keep portability by using bounded `VARCHAR`, not database enums. Require MySQL 8.0.16+ for enforced checks; verify the proposed MariaDB/SQLite floors in CI.
- Compare plugin IDs and Composer names byte-exactly with case-sensitive collations (`ascii_bin`/equivalent on MySQL/MariaDB, `BINARY` on SQLite). Canonical lowercase ASCII validation is mandatory regardless of DB collation. Verify unique-index behavior and trailing-space rejection on each supported engine.
- Store all lifecycle, lease, cache, and audit timestamps in UTC. Application writes UTC instants; serialized output includes UTC offset. Do not rely on server-local timezone.
- SQLite `:memory:` tests can validate schema checks and single-process transactions, but they do not prove MySQL/MariaDB row-lock concurrency, DDL rollback, collation, or multi-connection behavior. MySQL/MariaDB integration must use a separate disposable database, never configured project data.
- SQLite can transactionally test migration rollback where its DDL supports it; MySQL/MariaDB DDL may implicitly commit. Migrations must be idempotence-aware and preflight for existing tables/columns. For partial DDL failure, stop and inspect; use a reviewed forward repair, never broad cleanup.
- Rollback is not an automatic `down()` that drops populated activation history. Code rollback may leave tables untouched and keep providers disabled. Schema removal requires explicit approval, backup/export, drained workers/routes, and a reviewed data-retention decision.

## 11. Migration and recovery strategy — proposed

### Migration introduction

1. Review and approve the schema, supported Laravel/database versions, collation choices, and backup/deployment procedure first.
2. Deliver migrations as an explicit deployment artifact. Never run them from Composer discovery, application bootstrap, provider callbacks, or plugin activation.
3. Fresh installation: after the host explicitly runs the approved migration, create only the singleton generation row at `0`; create no plugin rows and grant no permissions. Before migration, Core runs with all plugins inactive.
4. Existing installation: migration is a separately scheduled maintenance operation after verified backup and target confirmation. It creates schema/control row only, does not inspect users, roles, permissions, or application data, and does not auto-activate installed plugins.
5. After migration, Composer-installed plugins still remain inactive until explicitly activated. The first activation is an audited local CLI operation under the deployment barrier.

### Missing schema and rollback

- If schema is missing after deployment, runtime stays fail-closed: Core is available, all plugin providers are skipped, and plugin routes are unavailable. Do not auto-create tables or run migrations during request/bootstrap.
- Rolling back only the adapter/runtime code is safe if it restores the prior provider-free behavior and leaves the activation tables untouched. Dropping activation tables is not an automatic rollback: it destroys lifecycle state/history. A schema rollback requires explicit owner approval, a verified backup/export, plugins drained/disabled, plugin routes blocked, and a reviewed rollback plan. The application must never infer active state from package presence after rollback.
- If a migration partially fails, leave schema/data for inspection; do not run destructive cleanup. Use the database vendor's verified transactional-DDL behavior or a documented forward repair. MySQL/SQLite DDL and locking behavior require separate integration verification.

### Failed plugin recovery

1. Set `MASTER_CORE_PLUGIN_SAFE_MODE=1` in the maintenance/service process environment and keep traffic/workers drained.
2. Clear and rebuild Laravel route/config caches in safe mode through explicit operator commands; do not delete arbitrary caches or application data.
3. Inspect sanitized status and logs, identify the exact plugin ID/package, and repair or explicitly deactivate it using the audited lifecycle operation. If the app cannot boot, use the approved maintenance CLI path without loading plugins.
4. Rebuild and verify this node's route/config artifacts for the approved release and current generation; repeat on every node; restart/recreate all long-lived workers.
5. Confirm Core health/auth routes, plugin route guards, node ledger readiness, and generation consistency. Remove safe mode only after the offending plugin is inactive/repaired and all nodes are verified.

## 12. Compatibility with existing contracts

- Composer discovery remains limited to installed packages with exact type `master-core-plugin` and validated package manifests. It never includes arbitrary Composer packages.
- The manifest remains immutable package metadata; activation state is host-owned and never stored in the manifest.
- No plugin provider is placed in `extra.laravel.providers` or Laravel's normal provider list. Stage 17.2's metadata guard remains the first boundary.
- The existing typed `PluginProvider::register(PluginContext)` and `boot(PluginContext)` contract is retained. Providers execute only through the Core runner after identity, compatibility, dependency, activation, safe-mode, and cache checks.
- The current descriptor's `inactive` default, registry duplicate rejection, and dependency-first resolver align with the proposed fail-closed model. They do not yet implement persisted activation, quarantine, or generation behavior.
- CoreModuleRegistry, Core module lifecycle, role grants, permission materialization, user records, and existing Laravel/Core provider registration remain outside this contract.

## 13. Risks and unresolved approval items

1. **Schema adoption:** table/column definitions above are proposals; approve exact schema, collation/case rules for immutable IDs, indexes, timestamp timezone policy, and supported database versions.
2. **Stage reconciliation:** approve supplemental 17.2A/17.2B prerequisites and the split 17.3 sequence while retaining the completed Stage 17.2 guard as-is.
3. **Deployment topology and lock:** confirm whether all supported nodes share one activation DB and identify the orchestrator/maintenance mechanism that can drain all nodes. Approve lease timeout/renewal values, operator stale-lease recovery, and fencing behavior. If there is no shared DB or every deploy actor cannot honor the lease, select an external distributed lock before claiming multi-node support.
4. **Cache promotion:** approve the immutable staging/promotion mechanism on each supported OS/filesystem/deployment platform. Test that route/config artifacts promote as one verifiable set; otherwise keep plugin routes disabled.
5. **Audit contract:** approve catalog event names/metadata and CLI actor attribution before mutations are implemented. Success event must share the activation transaction; known rollback and ambiguous commit follow the exact audit reconciliation policy. Provider failure audit remains best effort.
6. **Node inventory:** define the authoritative list of required nodes and how the orchestrator proves every node is ready. The database ledger alone cannot establish that all nodes/workers were drained or restarted.
7. **Database/PHP matrix:** approve MySQL/MariaDB/SQLite floors, tested Laravel 12 versions, 64-bit PHP requirement, binary collations, and check constraints. The proposed floors are not verified support claims.
8. **Identity changes:** approve explicit reactivation rules for version/reference/hash changes and operator treatment of null Composer references. Do not silently rebind state.
9. **Failure diagnostics:** provider runtime failures remain process-local + protected logs + best-effort audit; node ledger stores cache failures only. A persistent cross-node provider status needs a demonstrated requirement and separate schema approval.
10. **Octane:** the current checkout does not include Octane. Either exclude it from the supported matrix or add a separate worker-reload acceptance job.
11. **Trust boundary:** per-plugin exception containment is not sandboxing. Trusted PHP can mutate process state before throwing; safe mode and worker/cache recovery remain necessary.

## 14. Recommended implementation order

1. Approve schema, identity, database/PHP matrix, generation, audit events/actor policy, lock topology/lease, cache promotion, node inventory, migration/rollback, and revised stage graph.
2. Implement supplemental **17.2A persistence** on isolated SQLite and separate disposable MySQL/MariaDB integration targets; no configured DB. Test constraints, fail-closed reads and migration partial-failure/rollback plans.
3. Implement supplemental **17.2B transaction service and explicit local activation/deactivation path**, same-default-connection audit, operation IDs, fencing and concurrency. Do not add lifecycle HTTP endpoints.
4. Implement **17.3A Safe Mode and route guards** before exposing plugin routes.
5. Implement **17.3B Controlled Cache Build**, immutable staging/promotion, node ledger, artifact hashes and before/after generation checks. Prove failure leaves plugin routes unavailable.
6. Implement **17.3C Normal Runtime active-provider adapter** only after all previous gates; preserve provider-free Composer discovery and Stage 17.2 guard. Verify a fresh consistent snapshot and local cache readiness before provider execution.
7. Complete **Stage 17.4 deployment/operator tooling**, all-node barrier, cache/recovery commands, worker restart documentation and full regression acceptance. Do not claim topology support until every required node is verified.

**Stop condition:** This document is a proposed contract only. No migration, persistence code, lifecycle command/API, provider adapter, route middleware, cache command, bootstrap change, Composer operation, or database operation is authorized or performed here.
