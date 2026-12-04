# Laravel Master Core — Master Architecture Planning Review (Parts 4–16)

**Review date:** 2026-11-25
**Repository:** C:\newserver\xampp2\htdocs\Laravel Master Core
**Branch / HEAD observed:** main / 94f69b834885ad5d2bba2a85b1ca8cf5900372fa
**Review type:** Documentation-only source and retained-evidence review
**Decision authority:** [authoritative owner decision register](../../docs/architecture/phase17-consolidated-owner-decision-register.md)

> **সারাংশ:** বর্তমান ভিত্তি হলো metadata-only plugin discovery, package/manifest validation এবং সম্পন্ন Stage 17.2 provider-metadata guard। এটি activation persistence, provider execution, plugin route protection, lease/fencing বা multi-node readiness implement করে না। P-04 এখনো **NO-GO**, P-05/P-06 **PENDING**। OD-01 থেকে OD-04 নির্দিষ্ট technical evidence, conceptual table mapping ও policy অনুমোদন করেছে; source change, migration, database operation বা deployment অনুমোদন করেনি।

এই নথি Parts 4–16 একত্র করে। Verified fact, বর্তমান source, engineering recommendation, owner-approved policy, pending decision এবং not-authorized work আলাদা। প্রস্তাবিত schema/state/API হলো planning input; DDL approval বা implementation permission নয়।

## 1. Executive Summary

The repository contains a partial Plugin Runtime foundation and architecture/prototype documentation, not a production lifecycle system. Composer discovery and manifest checks treat package metadata as data; discovered descriptors default inactive; Stage 17.2 guards Laravel package-provider metadata. No production activation writer, guarded route dispatcher, active provider adapter, lease/fencing service, artifact publisher, required-node inventory, lifecycle API, or admin UI is established by the inspected runtime package.

Two concrete alignment blockers are visible in source:

1. DatabaseActivationSnapshotRepository calls DatabaseManager::connection() without a connection name. That resolves Laravel’s default connection rather than OD-04’s explicit plugin_runtime; it also accepts SQLite on this runtime path. SQLite may be used for isolated tests, but must not become a production fallback.
2. The proposed migration’s down() can drop all ten tables when they are empty and singleton counters remain at zero. OD-02 says all ten tables must be preserved. This migration was not run; its rollback must be reconciled before any migration authorization.

The snapshot source also does not validate schema_version; migration counters are unsigned BIGINT although PHP integers are signed; collation is implicit; and runtime identity is not bound to the current installed manifest hash. These require a closed schema/snapshot contract and repository-level tests.

The safest first release is narrow: reviewed Composer-installed packages, metadata-only discovery, inactive-by-default, Core-owned declarative contributions and dispatch, explicit Central MySQL authority, an accepted snapshot contract, operator-controlled migrations, and single-node deployment first. No arbitrary plugin PHP execution in-process. If P-04 cannot prove all registration and cache dispatch paths are mediated, expose no plugin routes and invoke no plugin callbacks. Arbitrary PHP inside Laravel’s process is trusted code, not a sandbox.

**Readiness verdict: NO-GO** for production implementation/readiness claims pending P-04/P-05/P-06, exact schema approval, backup/restore operations, regression closure, repository-level MySQL evidence and bounded implementation authorization.

## 2. Verified Current Project Status

### 2.1 Repository and evidence limits

At review time the checkout was on main at 94f69b834885ad5d2bba2a85b1ca8cf5900372fa. git status --short --untracked-files=all returned 270 entries; no staged paths were present. The worktree already contains extensive unrelated tracked modifications and untracked source, migration, prototype and report files. Those are preserved; this review changes only this report. This is a live-worktree snapshot, not a claim that all content is committed or deployed.

The ten-table migration and Plugin Runtime package files are present in the worktree as untracked material. Their presence proves source exists in this checkout; it does not prove migration execution or database state. No database was accessed. No test, Artisan, Composer, npm, Docker, workflow, build, migration, or deployment command was run for this report.

### 2.2 Foundation and missing production capabilities

| Area | Current evidence | Status |
|---|---|---|
| Composer discovery | ComposerPluginDiscovery filters installed metadata by master-core-plugin and validates manifests as data; no provider instantiation during discovery. | Foundation; source evidence only. |
| Manifest/identity | PluginManifestValidator, PluginDescriptor, PluginRegistry, PluginDependencyResolver, and VersionConstraint exist. Duplicate identity is rejected; descriptor defaults inactive. | Partial foundation; no lifecycle authorization. |
| Provider metadata | PluginProviderMetadataGuard validates/refreshes Laravel package metadata and keeps plugin providers out of ordinary auto-discovery. Stage 17.2 integration is recorded complete and must be preserved. | Bounded host guard, not execution guard. |
| Activation snapshot | DatabaseActivationSnapshotRepository resolves the default connection, allows mysql and sqlite, reads runtime/activation rows and maps errors to unavailable. | Partial and inconsistent with explicit plugin_runtime; incomplete identity/schema checks. |
| Provider/route execution | Provider and context interfaces exist. Runtime service provider binds catalog/registry and snapshot provider, but does not run plugin callbacks. | No production active-provider adapter or guarded dispatcher. |
| Lifecycle/coordination | No production activation writer, lifecycle commands, lease/fencing service, artifact publisher or node-readiness orchestrator was found in the reviewed package. | Not implemented. |
| P-04 | Retained prototypes are bounded; stale untagged route bypass was reproduced. | NO-GO. |
| Historical tests | Readiness/acceptance documents report bounded package/prototype results and a root Audit Logs failure (expected 14, observed 15). | Retained evidence only; not rerun. |

### 2.3 Owner decisions in force

The authoritative status source is the owner register and its Section 10 amendment, not older companion summaries predating OD-01 to OD-04.

| Decision | Current status and boundary |
|---|---|
| OD-01 | Owner accepted Run #5 P-07 evidence for Oracle MySQL Community 8.4.13, Laravel 12.x, PHP 8.3.37/8.4.28/8.5.12, 24/24 probes only. Commit 94f69b834885ad5d2bba2a85b1ca8cf5900372fa, run 45508670899. Not unrestricted production support. |
| OD-02 | Preserve all ten Runtime tables and conceptual/stage mapping. Not exact DDL or migration authorization. Stage 17.2A creates no activation writer or activation records; plugins remain inactive; active lifecycle cannot be fully validated there. |
| OD-03 | No automatic plugin migrations during activation; deployment-controlled, explicit operator approval, backup/recovery preflight, version tracking and failure/recovery policy. Policy only. |
| OD-04 | One authoritative Central MySQL shared by nodes; explicit Laravel connection plugin_runtime; no silent default fallback; same database/schema as initial placement default. Unavailability fails closed for plugin execution. |
| P-04 | **NO-GO**. |
| P-05 / P-06 | **PENDING**. |
| P-07 | Technical evidence accepted for the exact Run #5 matrix only. Broader support unapproved. |
| Exact DDL / full implementation / migration / provider execution / plugin routes / lifecycle API/UI / deployment | Pending or **NOT AUTHORIZED** per the register. |

Some older architecture and acceptance documents still call P-07 pending. They are historical evidence; the owner register controls current status. Their warning that general production support is not established remains correct.

## 3. Part 4 — Database Schema and Snapshot Contract

### 3.1 Existing ten-table migration review

The current migration defines the following source-level shape. This is **not approved DDL** and does not confirm that any table exists in a database. Collation, generated SQL, constraint enforcement and migration behavior were not run against an engine.

| Table | Current migration shape | Review finding / stage |
|---|---|---|
| master_core_plugins | plugin_id VARCHAR(128) PK; unique composer_package VARCHAR(191); nullable package version, manifest SHA-256 and validation code; status defaults compatible; created/updated DATETIME(6); status index. | Stage 17.2A registry concept approved. Require canonical lowercase ASCII and byte-exact collation. Nullable manifest digest cannot prove execution binding. Default-compatible is unsafe before validation; use closed status and fail closed. |
| master_core_plugin_runtime | singleton_id TINYINT UNSIGNED PK; generation BIGINT UNSIGNED; schema_version SMALLINT UNSIGNED; update time; seed row ID 1, generation 0, schema 1. | Stage 17.2A concept approved. PK does not enforce ID=1; add engine-verified check/repository invariant. Reject missing/unsupported singleton and validate schema version. |
| master_core_plugin_activations | Plugin ID PK; package, state, unsigned generation, operation ID, nullable changed_by_id, timestamps; FK plugin to registry; indexes (state,generation) and package. | Stage 17.2A snapshot concept only; no writer/rows in that stage. No operation FK or closed-state constraint is declared. Bind package and manifest to current installed facts. |
| master_core_plugin_operations | Operation ID PK; type, plugin/package, nullable from-state, to-state, generation, fence, actor type/nullable ID, result, nullable reason, created time; FK plugin; plugin/time, generation and result/time indexes. | Later, subject to P-05. Operation journal is not replacement for Core Audit Logs. Define append-only semantics, vocabularies and actor contract. |
| master_core_plugin_deployment_lease | Lease ID PK; nullable owner/op/expiry; unsigned fence; update time; unique operation ID, expiry index; seed (1,null,null,null,0). | Later lease concept. PK permits IDs other than 1; no operation FK. Validate null-field combinations; expiry alone never authorizes takeover. |
| master_core_plugin_releases | Release ID PK; unsigned generation; operation ID/fence; manifest-set hash; state; created/nullable verified time; generation/state index; unique operation/fence. | Later release concept. Bind immutably to exact packages/manifests/runtime; define closed state and operation relationship. |
| master_core_plugin_artifact_sets | Artifact-set ID PK; release/generation/op/fence; route/config references and hashes; aggregate hash/state; created/nullable verified times; FK release; unique op/fence/generation and generation/state/release indexes. | Later, subject to P-04. References must be immutable, confined and non-plugin-controlled. Publish a whole set through one pointer. |
| master_core_plugin_node_caches | Node ID PK; nullable release/artifact set, generation, readiness, nullable observed fence/digest/error/verified time; updated time; FKs release/artifact; readiness/generation and release/generation indexes. | Later, subject to P-06. One row is only latest observation, not required-node roster or history. |
| master_core_plugin_contributions | Composite PK (plugin_id,contribution_id); kind, schema version, JSON payload/hash, generation, validation status, created time; FK plugin; kind/generation and status/generation indexes. | Later/conditional, subject to P-04. Closed versioned data only; no executable class/path/callback authority. |
| master_core_plugin_handlers | Handler ID PK; kind/version; enabled defaults true; timestamps; unique kind/handler/version. | Later Core-owned catalog. Default-enabled is risky; recommend compiled Core allowlist/default-deny. Plugins cannot write/select implementation. |

Across the migration, identity strings inherit connection/table collation; explicit case-sensitive identity collation is absent. Enum-like fields lack visible DB CHECKs. unsignedBigInteger exceeds PHP’s signed integer range. FK coverage is partial: operation IDs in activation/lease/release are not consistently linked. These are review findings, not permission to edit the migration.

**Preservation conflict:** migration down() checks whether later tables contain rows and checks generation/fence only in singleton tables, then calls Schema::dropIfExists() for all ten. If they are empty and counters are initial, rollback drops all ten. This conflicts with OD-02. Before implementation approval, use an explicitly forward-only/no-drop policy or separately approved archival process. Do not run this down() as ordinary rollback. It was not executed here.

### 3.2 Proposed logical contract (not schema approval)

- master_core_plugins: immutable ID ↔ exact Composer package, validated manifest digest and compatibility. Identity is canonical lowercase ASCII and byte-exact. A registry row does not itself authorize execution.
- master_core_plugin_runtime: one global generation/schema-version authority; singleton ID exactly 1; fresh approved initialization at generation 0.
- master_core_plugin_activations: desired state only; missing row means inactive. Stage 17.2A has no writer or activation rows.
- master_core_plugin_operations: operation/idempotency/reconciliation metadata. Core Audit Logs remains the audit system.
- Lease/release/artifact/node-cache are later capabilities, not Stage 17.2A authorization. Contributions are data; handler IDs resolve only to Core-owned implementations.
- Same Central MySQL database/schema is the initial placement default. Code must explicitly resolve plugin_runtime; absent/unavailable must never fall back.

Exact columns, types, nullability/defaults, collations, constraints, FKs, indexes and engine-specific DDL remain pending. Recommend signed BIGINT within PHP’s signed range for counters consumed as PHP integers, or decimal-string arithmetic end-to-end. Reject overflow before arithmetic; do not infer safety after integer cast.

### 3.3 Read-only snapshot contract

**Authority:** explicitly named Laravel connection plugin_runtime to Central MySQL. Core remains available if it fails; plugin execution/routes do not.

**MySQL recommendation:** InnoDB; begin a read transaction at verified REPEATABLE READ; set isolation before transaction start; use ordinary consistent SELECTs only; first read runtime singleton then registry/activation rows in the same transaction. Do not mix locking reads into this snapshot reader. MySQL documents that InnoDB consistent reads in a REPEATABLE READ transaction share the snapshot established by the first read. This is a design premise requiring repository-level tests, not a conclusion from primitive P-07 probes. [MySQL 8.4 isolation](https://dev.mysql.com/doc/refman/8.4/en/innodb-transaction-isolation-levels.html)

Validation: (1) explicitly resolve plugin_runtime, verify supported driver/server/schema identity; (2) require exactly one row with ID 1 and a supported schema version; (3) validate canonical non-negative generation and PHP-supported ceiling; (4) read all identities/states in that snapshot; (5) bind each activation to known registry and current locked package/manifest facts; (6) require closed state and row generation ≤ global generation; (7) treat missing activation as inactive; (8) reject the **whole snapshot** on corruption, unknown identity, invalid binding, unsupported schema or generation inconsistency, per approved policy.

Outage, missing table/singleton, unsupported schema, malformed value, package rebind, inconsistency or timeout means zero eligible third-party plugins. Safe mode dominates all stored state. No request-time migration or repair.

**TOCTOU:** A snapshot is coherent at one point in time; it does not freeze state after transaction end. A second generation check narrows but does not eliminate the race or undo running PHP effects. Deactivation must deny new calls after the state/generation commit and define bounded drain for in-flight work. If a safe execution interlock cannot be proven, keep callbacks/routes disabled (P-04 NO-GO).

**Observed source gaps:** repository uses the default connection, allows SQLite on this runtime path, does not validate schema_version, and compares package/status without binding current manifest hash. It casts generation to PHP integer. Repository-level evidence must use the actual Laravel repository, independent MySQL connections/processes, concurrent writer/reader boundaries, transaction isolation/reset, connection loss/timeouts, malformed/missing/unsupported state, identity rebind and numeric boundaries. P-07’s eight probes do not establish these contracts.

## 4. Part 5 — Secure Plugin Execution Architecture (P-04)

### 4.1 Threat model and first-release boundary

Assets: Core availability, credentials, authorization, route/cache state, activation, release artifacts, identity and audit. Threats: malformed/compromised installed package, stale worker, unauthorized operator, forged cache, DB outage/corruption and concurrent lifecycle operation.

Composer install is a supply-chain trust event. PHP loaded into Laravel’s process can access credentials, mutate container/routes/globals, write files and call external processes/networks. Exceptions/DB transactions cannot sandbox or roll back these effects. Never claim same-process arbitrary PHP is sandboxed.

Recommend: keep Composer discovery data-only; do not instantiate plugin providers; no ordinary provider auto-discovery; accept a strict versioned declarative contribution schema only. Core validates identity, contribution kind, method/path/name/middleware allowlists, permissions, generation and digest. Input cannot supply PHP classes, closures, arbitrary middleware, SQL, paths or callbacks. Core owns fixed dispatcher routes and handlers; immediately before dispatch check snapshot, package/manifest, compatibility, dependency, safe mode, generation, artifact and permission. Cached routes must carry Core-generated provenance; untagged, forged or stale entries reject before handler execution. Test every registration path: Route facade/router, providers, events, console, scheduler, queue and direct collection/cache mutation. If any bypass exists, no plugin execution/routes. Safe mode and Central DB failure disable plugin paths while preserving Core.

If arbitrary PHP is required later, use a separate process with separate credentials, restricted filesystem/network, resource limits and authenticated IPC. That is a future architecture, not implemented or approved.

### 4.2 P-04 bypass and acceptance matrix

| Test class | Required scenarios | Pass condition |
|---|---|---|
| Provider metadata | Fresh/cached/stale/malformed Composer metadata; removed package; duplicate; symlink/unsafe path. | Guard rejects/rebuilds only verified metadata; plugin provider never enters ordinary list. |
| Route ownership | Direct facade/router registration from provider/event/callback; forged/duplicate owner ID. | No unmediated registration; Core provenance required. |
| Cached bypass | Untagged stale route from old activation; stale route cache; old generation/hash. | Reject before plugin code. Prior prototype reproduced this bypass; production closure is absent. |
| Package eligibility | Inactive, invalid, incompatible, missing, rebound, dependency cycle/version mismatch. | No callback/route; sanitized fixed reason. |
| Snapshot/safe mode | Missing/corrupt/unsupported snapshot, DB outage/timeout, safe-mode flag. | Plugin fail-closed; no default connection; Core remains available. |
| Generation race | Pause between snapshot and dispatch; activate/deactivate concurrently; stale worker. | New dispatch denied; in-flight policy followed; do not claim recheck removes TOCTOU. |
| Framework entrypoints | HTTP, Console, Event, Scheduler, Queue independently. | Only explicitly supported guarded paths execute; unsupported contributions rejected. |
| Failure isolation | Handler throws before/after side effect; plugin failure while Core/healthy plugin runs. | Sanitized containment; no arbitrary rollback claim; Core unaffected where integrity is intact. |
| Core availability | Combine plugin failure, DB outage, corrupt artifact and Core route. | Trusted Core functionality survives where its own dependencies are healthy. |

**P-04 closure:** actual Laravel mandatory boundary passes all cold/warm cache, stale route, direct registration, framework entrypoint and concurrency tests; no untagged bypass; accepted in-flight/deactivation semantics; safe mode and error isolation proved; owner closes P-04. Until then P-04 remains **NO-GO**.

## 5. Part 6 — Runtime Consistency and Activation Control

| Responsibility | Contract | Status |
|---|---|---|
| Read-only snapshot | One authoritative validated snapshot. | Stage 17.2A concept only; no writer/records. |
| Lifecycle writer | Atomic desired state, generation, operation and approved audit. | Later; not authorized. |
| Runtime authorization | Safe mode, identity, compatibility, dependency, generation, artifact and route checks. | No production interlock. |
| Provider/handler execution | Only accepted Core handler or separately trusted callback. | No production adapter; unauthorized. |
| Release coordinator | Bind generation to immutable artifact and node readiness. | Later P-04/P-06 gate. |

Proposed states are not approved persisted names:

~~~mermaid
stateDiagram-v2
  [*] --> Discovered: Composer metadata only
  Discovered --> Validated: manifest and identity pass
  Discovered --> Rejected: invalid metadata
  Validated --> Registered: explicit Core registry sync
  Registered --> DesiredInactive: default
  DesiredInactive --> ActivationPending: separately authorized operation
  ActivationPending --> DesiredActive: atomic state + generation
  ActivationPending --> DesiredInactive: failure/abort
  DesiredActive --> ExecutionEligible: dependencies + snapshot + artifacts + P-04
  DesiredActive --> Ineligible: drift, outage, safe mode or incompatibility
  ExecutionEligible --> DesiredInactive: deactivate then drain
  Ineligible --> ExecutionEligible: fresh verified state and readiness
~~~

Desired active is not equivalent to executable. Discovery writes nothing. New packages stay inactive. Future writer preconditions: exact approved schema, explicit connection, P-04 execution interlock, P-05 audit/CLI actor, valid package/dependency closure, DB health, lease/fence, verified backup plan, operator permission/confirmation, idempotency key, and separate implementation/migration authorizations.

Writer transaction: lock runtime singleton; check expected generation/state/op/fence; write approved desired state and operation; increment global generation exactly once for real change; write success audit on same connection/transaction if P-05 requires atomicity. No-op does not increment. Ambiguous commit is reconciled by operation ID, not retried as new work. Stale generation returns conflict. Overflow fails closed. Deactivation denies new starts and waits for bounded in-flight drain; timeout is pending, not success.

Tests: default inactive; discovery read-only; package rename/rebind; dependency closure; concurrent mutations; duplicate/idempotent request; stale generation; crash before/after commit; ambiguous commit; overflow; audit atomicity; fence loss before each effect; safe mode; drain timeout; Core availability.

## 6. Part 7 — Deployment Lease and Fencing

**Approved policy:** Central MySQL row lease; 120-second lease; renewal every 30 seconds; Central MySQL time; owner/operation validation; monotonic fence; bounded exponential backoff with jitter. Expiry makes recovery eligible, not automatic. Recovery verifies old process stopped and no deployment/cache build/promotion remains in flight, then increments fence. Loss of verified ownership stops effects.

**Recommended mechanics, not approved DDL:** InnoDB singleton row; SELECT FOR UPDATE; server UTC time; compare owner, operation UUID, token and expiry on renew/release; increment token on new ownership; overflow fails closed. Build immutable artifacts before promotion; fence-check every durable mutation and authoritative pointer commit. MySQL pointer is authority because filesystem rename and DB commit are not atomic. A stale fence must not commit; uncertain commit is reconciled by operation/fence.

Recommended acceptance defaults (P-03 implementation details still pending): 3-second DB connect timeout; 10-second acquire budget; 5 acquire attempts with 100/200/400/800 ms bases, full jitter and 2-second cap; renewal as approved; 15-minute initial per-step operation deadline with heartbeat; no automatic takeover loop. Retry only transient contention/transport, never invalid identity/authorization.

| Failure | Required response |
|---|---|
| DB unavailable before acquire | No side effects; Core remains available. |
| Lease busy | Bounded retry, then busy; no takeover. |
| Renewal/owner/fence mismatch | Stop new effects; do not release another owner’s lease. |
| Crash/expiry | Verify old process/in-flight state; explicit recovery; increment fence. |
| Lost commit acknowledgment | Reconcile operation/pointer; do not blindly retry. |
| Stale fence at promotion | Reject; preserve last verified pointer or disable plugin paths. |
| Fence/generation overflow | Fail closed; controlled repair only. |

Concurrency tests need independent MySQL connections/processes: simultaneous acquire, renew-vs-recovery, stale release, crash, fence change during build, deadlocks, lost acknowledgment and idempotent reconciliation. No lease service is implemented.

## 7. Part 8 — Multi-Node Readiness (P-06)

P-06 is **PENDING**. node_caches is an observation ledger, not a required-node inventory. It cannot say whether a missing node is required, intentionally removed, or still serving an old worker.

Recommended contract: explicit versioned deployment roster controlled by an orchestrator/operator; stable node ID plus separate worker/process/boot/release identity; authenticated readiness acknowledgment reporting exact release, generation, artifact hashes and fence; stale node remains required until approved inventory change. Drain HTTP/queue/scheduler, publish immutable artifacts, restart workers, then require every node and required worker role to report exact release/generation/hash/fence. Missing or mismatched node blocks promotion/plugin execution. Partial rollout may retain prior release only if every serving node can safely serve it; otherwise disable plugin routes and recover under operator control. Manual override requires explicit permission, reason, expiry and audit; it cannot bypass P-04.

| Hosting target | Recommendation | Qualification needed |
|---|---|---|
| cPanel shared host | Candidate single node only, conditional. | PHP CLI/web parity, cron, permissions, atomic files, process limits, backup restore and drain capability. Unsupported if required controls are unavailable. |
| VPS/dedicated single node | Recommended first target after qualification. | systemd/worker restart, queues, immutable release directories, DB, backup/restore, monitoring and recovery. |
| Future multi-node + Central MySQL | Not qualified. | Inventory, barrier, partitions, stale workers, artifact distribution, concurrency and recovery. |

P-06 tests: roster add/remove, missing/stale/duplicate node, old queue worker, host replacement, clock skew, hash mismatch, DB partition, partial rollout, readiness race with new fence and override. No multi-node support claim until representative end-to-end evidence passes.

## 8. Part 9 — Permissions and Audit (P-05)

P-05 is **PENDING**. Reuse Core PermissionRegistry, Gate/Policy and AuditEventCatalog; do not create parallel general systems.

Permission recommendation: immutable namespace such as plugins.<plugin-id>.<capability>; manifest requests capabilities but cannot create Gate closures or grants. Core owns definitions; operator grants through existing RBAC. Unknown permission denies; UI hiding is not security. Upgrade preserves grants only for identical immutable capability IDs; new capabilities default denied. Deactivation does not erase grants or audit. Uninstall preserves history by default; cleanup requires explicit policy.

Candidate closed audit events: install, activation, deactivation, upgrade, rollback, uninstall and recovery requested/completed/failed. Names await P-05. Allowlisted metadata only: plugin/package ID, operation/release IDs, expected/observed generation, fence, actor type/ID, fixed result/reason. Never log credentials, raw manifest/payload, request body or stack trace.

Actor types: authenticated web user from configured guard; CLI operator or explicitly provisioned deployment identity; system identity only for approved reconciliation. Never silently attribute CLI to system. Success audit commits atomically with state only if both stores share the same transaction-capable connection. If not, use approved outbox/reconciliation design; do not claim atomicity. Failure audit after rollback uses separate bounded transaction and sanitized outcome. Admin-only audit read, retention/export/immutability need approval.

Tests: unknown permission, namespace collision, unauthorized/spoofed web/CLI/system actor, upgrade grant preservation, new grant default deny, deactivation history retention, idempotent operation, success atomicity, failed/ambiguous commit, redaction, audit access and retention.

## 9. Part 10 — Complete Plugin Lifecycle

State names are proposals. Discovery never activates. Plugins remain inactive by default.

| Transition | Preconditions / authority | Mutation / audit | Failure and retry |
|---|---|---|---|
| Discover | Composer install is separately controlled. | Metadata read only; no DB write/callback. | Fixed diagnostic; Core continues. |
| Validate | Canonical manifest, package binding, API/runtime compatibility. | Validation result only. | Reject package; no provider/route. |
| Resolve dependencies | Deterministic graph, compatible versions, no cycle. | Eligibility only. | Block dependent; no auto-install/activation. |
| Register | Explicit approved registry sync. | Immutable identity; generation semantics require approval. | Idempotent; reject rebinding. |
| Prepare | Operator authorization, lease/fence, migration/backup preflight, artifact and dependencies. | Operation record; remains inactive. | No partial live publish; reconcile by op ID. |
| Activate | P-04/05/07, schema and exact prerequisites pass. | Atomic desired state + generation + approved audit; then eligibility. | Failed check leaves inactive; stale generation conflict. |
| Execute | Fresh authority, identity/dependency/safe-mode/artifact/permission checks. | No lifecycle write. | Deny plugin on uncertainty; preserve Core. |
| Deactivate | Authorized actor, op/fence and generation match. | Commit inactive + generation, then deny new calls/drain. | Timeout is pending; same operation ID to reconcile. |
| Upgrade | Reviewed immutable release, dependencies, backup and separate migration if needed. | Candidate artifacts; preserve prior release; controlled promotion. | No automatic DB rollback; forward recovery. |
| Rollback | Prior artifact verified and compatible with current data. | New fenced operation/generation as approved. | Block if data incompatibility; recovery migration. |
| Uninstall | High privilege, deactivated/drained, dependency and data plan. | Preserve audit/history; removal only per approved retention. | No implicit table/data deletion; idempotent. |
| Recover | Operator, safe mode, backup/artifact/DB and fence verified. | Recovery operation/audit; higher fence. | No force bypass; stop if outcome unknown. |

Separate proposed permissions: view, validate, lifecycle operator, migration operator, emergency recovery, audit viewer and system reconciler. Split install/upgrade/activation/deactivation/migration/uninstall. Require re-authentication/confirmation for high-impact actions. Tests cover duplicate commands, stale generation, missing dependencies, identity rebind, partial migration, missing backup, lost fence, lost commit response, stale artifact, drain timeout, missing node, audit failure, safe mode and incompatible rollback.

## 10. Part 11 — Plugin Migration and Recovery

OD-03: plugin migrations **never execute automatically during activation**. First release should use a deployment-controlled, explicit operator-approved migration step. Activation refuses to proceed until required schema version is verified; it does not run DDL inline.

Preconditions: exact migration package/version/hash and target connection/database/schema; explicit operator approval for the named environment; verified restorable backup and isolated restore rehearsal; approved RPO/RTO/retention; lease/fence and operation ID; writer/drain plan; ordered/versioned ledger; idempotency or forward repair; sanitized audit/logging. Failure stops later migrations and activation.

MySQL DDL commonly implicitly commits and must not be treated as one rollbackable application transaction. [MySQL 8.4 implicit commits](https://dev.mysql.com/doc/refman/8.4/en/implicit-commit.html) Partial DDL requires inspection and forward repair or an approved restore, never assumed down() rollback.

| Failure | Safe response |
|---|---|
| Backup absent/unverified or restore test fails | Stop before DDL. |
| Wrong connection/server/schema | Stop; never use default fallback. |
| Approval/lease/fence invalid | Stop and preserve evidence. |
| Partial DDL | Block activation; inspect exact state; reviewed forward fix or incident restore. |
| Connection lost during DDL | Outcome unknown; inspect read-only before any retry. |
| App release fails after migration | Keep plugin inactive; compatible code recovery or reviewed forward fix. |
| Restore requested | Verify exact target/backup in isolation; no source overwrite without separate approval. |

cPanel may lack privileged CLI, long jobs or atomic release directories; unsupported controls mean unsupported plugin lifecycle operations there. VPS controls still need qualification. Manual work is safe only with the same identity, approval, audit and restore evidence. No migration is created or run here.

## 11. Part 12 — Release and Artifact Management

An immutable release binds release ID to locked Composer packages/versions, canonical manifest set/hash, API/runtime compatibility, dependency graph, desired generation, operation ID, fence, artifact-set hash and build provenance. No mutable latest authority.

Route/config artifacts are Core-generated, immutable and content-addressed under an approved release root. Verify path confinement, no symlink/traversal, hashes, schema version and generation. Manifest contains type, canonical relative reference, SHA-256, size and generation. Build candidate in isolated staging; validate contributions; hash and verify; create immutable release; wait for node readiness; then conditionally commit one authoritative pointer under current fence. Artifacts first, DB pointer last: filesystem rename and MySQL transaction are not atomic. Orphan candidates remain inert. Ambiguous pointer state disables plugin routes.

Retain current and at least one previous verified release while recovery policy is established; exact retention period/count pending. Rollback only to a release compatible with current data; database downgrade is not implied. Garbage collection is a separate explicit retention task proving no pointer/worker/audit reference. First release needs local artifact integrity and safe single-node promotion. Defer marketplace, remote installation/public distribution and multi-region distribution. Test tamper, truncation, symlink, path traversal, mixed hash/generation, crashes at each step, stale fence, missing node, incompatible rollback and orphan recovery.

## 12. Part 13 — Plugin SDK and Developer Standards

Minimal proposed package:

~~~text
vendor/acme/example-plugin/
  composer.json
  plugin.json                 # versioned data-only manifest
  src/                        # no Laravel provider auto-discovery
  routes/                      # declarative data only, only if P-04 accepts
  resources/                  # localized/static assets under packaging rules
  tests/
  README.md
~~~

Composer type remains master-core-plugin; manifest binds canonical plugin ID/package, schema version, API range, Core/Laravel/PHP constraints, dependency ranges, requested permissions and contribution IDs. Validate against composer.lock; reject unknown keys, duplicate/noncanonical identity, provider auto-discovery, executable config or incompatible API. Manifest, API and package versions are distinct.

Rules: no auto-activation; no migrations during activation; no unguarded route/event/scheduler/queue registration; no secrets; no dynamic file loading; no sandbox claims. Until P-04 accepts contributions, SDK has no executable extension surface. Future event/scheduler/queue hooks, install hooks, callbacks, online install, marketplace, per-plugin DB schema and hot reload remain deferred. Documentation plan: normative manifest schema, compatibility/deprecation, threat model, lifecycle, permissions, local harness, sample and security-reporting guide. No SDK files created.

## 13. Part 14 — Plugin Management API

Future API uses existing configured authentication and server-side Core Gates/policies; exact guard/middleware must be verified before implementation. No generic class execution, arbitrary manifest upload, migration path or direct state update endpoint.

| Endpoint family (proposed) | Action | Authorization / contract |
|---|---|---|
| GET /api/core/plugins | List | view-plugins; paginated safe identity/status. |
| GET /api/core/plugins/{id} | Details | Manifest hash/schema, dependencies, readiness, last operation; no secret/path leak. |
| POST /api/core/plugins/{id}/validate | Read-only validation | manage-plugins; bounded schema, no activation. |
| GET /api/core/plugin-operations/{id} | Status | view-plugin-operations; sanitized fixed codes. |
| POST .../{id}/prepare | Prepare | manage-plugin-lifecycle; operation/release ID; no migration/activation. |
| POST .../{id}/activate | Future activate | Separate activate-plugins; expected generation, idempotency, lease/fence/audit/readiness; disabled until gates pass. |
| POST .../{id}/deactivate | Future deactivate | deactivate-plugins; expected generation and drain status. |
| POST .../{id}/upgrade | Future upgrade | upgrade-plugins; immutable target, compatibility/backup proof; migration separate. |
| POST .../{id}/rollback | Future rollback | rollback-plugins; verified release and data compatibility. |
| POST .../{id}/uninstall | Future uninstall | uninstall-plugins; retention/export confirmation, dependency/drain checks. |
| POST /api/core/plugin-operations/{id}/recover | Recovery | recover-plugin-operations; reason/evidence, never force bypass. |
| GET .../{id}/audit | Audit | view-plugin-audit; closed catalog, redacted and paginated. |

Mutation contract: authenticate/authorize, validate bounded JSON, require idempotency key and expected generation, create operation identity, lease/fence before side effects, audit per P-05; long operations return 202 and operation resource. Stable errors: validation, forbidden, conflict-generation, dependency-blocked, identity-mismatch, snapshot-unavailable, lease-busy, readiness-blocked, migration-not-prepared, operation-uncertain. No raw exception/SQL/secret. Replay same key returns same result; same key/different payload rejects. Acceptance includes auth, CSRF/guard, identity, request limits, replay, stale generation, contention, redaction, audit and deactivation race.

## 14. Part 15 — Plugin Management Admin UI

Future Vue 3 + TypeScript screens follow Core design: deep navy sidebar, white header/cards, pale blue-grey canvas, restrained borders/shadows, blue primary accent, Inter typography.

| Screen | Purpose and actions | Required states/security |
|---|---|---|
| Installed Plugins | Identity, compatibility, desired vs effective state. | Loading, empty, DB-unavailable, stale-generation; view-plugins. |
| Details / Manifest | ID/package/hash/schema/API. | Safe rendering; no raw payload/secrets. |
| Dependencies | Graph, resolved version, blocked reason. | No automatic installation. |
| Active/Inactive | Desired state, readiness, generation. | Distinguish desired from effective; guarded confirmation. |
| Release | Immutable ID, hashes, provenance, generation. | Integrity-failure state; no latest assumption. |
| Node Readiness | Required roster and worker release/hash/fence. | Missing/stale node blocks; P-06 pending. |
| Permissions | Requested vs granted capabilities/roles. | Core Gate; requested is not granted. |
| Audit / Operations | Actor, operation, result, reason, progress. | Redacted/paginated; viewer permission. |
| Prepare/Install | Package/release validation and prerequisites. | No remote arbitrary package URL; explicit operator confirmation. |
| Activate/Deactivate | Exact target, impact, generation, drain. | Re-auth/typed confirm for high risk; timeout remains pending. |
| Upgrade/Rollback | From/to release and schema compatibility. | Migration separate; disable rollback when compatibility unknown. |
| Uninstall | Dependents, data/export/retention. | Explicit confirmation; no silent deletion. |
| Runtime diagnostics | Fixed failure codes, safe-mode and last verified state. | No stack trace, credentials or raw environment data. |

All sensitive actions require backend authorization; button visibility is not security. Common requirements: keyboard/focus/contrast, responsive tables, cancellation, duplicate-action prevention, generation staleness banner and exact environment/release confirmation. Browser matrix includes authorized/unauthorized, lost network, stale state, replay/double-click, DB outage, partial readiness, long-running operation, cancellation and redaction.

## 15. Part 16 — Qualification and Production Readiness

| Gate | Required evidence | Current status |
|---|---|---|
| P-07 engine matrix | Oracle MySQL Community 8.4.13 + Laravel 12.x + PHP 8.3.37/8.4.28/8.5.12, PDO_MYSQL/mysqlnd; owner accepted 24/24 Run #5 probes. | Exact technical matrix accepted only; not production certification. |
| Schema/DDL | Approved exact ten-table-preserving schema, collation/constraints/ranges, generated DDL and forward recovery. | Pending; rollback conflict identified. |
| Repository snapshot | Real repository concurrency/isolation, invalid schema, identity/hash, removal/rebind and integer boundaries. | Not established by primitive P-07 probes. |
| P-04 security | Provider/route/cache bypass, framework entrypoints, safe mode, stale generation and drain. | NO-GO; stale route bypass retained. |
| P-05 RBAC/audit | Permission ownership, actors, transaction/failure semantics and redaction. | Pending. |
| P-06 topology | Required inventory, all-node barrier, worker restart, partial rollout recovery. | Pending; no multi-node claim. |
| Migration recovery | Backup and restore drill, partial DDL, forward repair, hosting runbook. | Not established. |
| Runtime entrypoints | HTTP, console, event, scheduler, queue and worker behavior accepted or excluded. | No production adapter. |
| Regression | PHP/JS/TS/browser tests; close Audit Logs expected 14/actual 15 failure in retained report. | Historical failure; not rerun. |
| Hosting | Representative cPanel and VPS profiles, then multi-node. | Targets only, not certified. |
| Operations | Monitoring, alerts, backup/restore, runbooks and support matrix. | Pending. |

Release requires all applicable gates, separate owner acceptance, bounded implementation/migration/deployment authorization, no unresolved critical/high bypass, and documented recovery. A passing unit suite alone is insufficient.

Proposed sanitized metrics: snapshot success/failure by fixed code and latency; desired/eligible counts; stale-generation rejection; artifact/hash failure; safe-mode state; operation duration/result; lease renewal/fence loss; node readiness lag; migration version; backup/restore drill time. No secrets, raw payloads or traces. Alert on authority loss, unsupported schema, overflow, stale fence, required node missing, artifact mismatch, repeated operation failure and overdue restore drill.

Set numeric latency/throughput SLOs from a plugin-disabled baseline and representative workload before release; this review invents no performance claim. Load tests must include Central MySQL latency and recovery, not only in-memory handlers.

## 16. Cross-Phase Architecture Consistency

| Check | Finding / resolution |
|---|---|
| Central MySQL | OD-04 authority; default-connection use conflicts. Require explicit plugin_runtime, no fallback. |
| OD-01–04 | Preserve exact-matrix evidence, ten tables, migration policy and connection rule; do not expand approvals. |
| Stage 17.2 | Preserve current metadata guard; it is not activation/execution guard. |
| Stage 17.2A | Read-only; no writer/activation records; all inactive; active lifecycle not fully validated. |
| Schema | DDL pending. Migration down() can drop empty tables, contrary to OD-02; no-drop/forward recovery needed before authorization. |
| P-04 | No path/cache/entrypoint may bypass Core authorization. Unresolved bypass means no execution. |
| P-05 | Reuse Core RBAC/AuditEventCatalog; actor and event behavior pending. |
| P-06 | Cache observations do not replace required-node roster/barrier; pending. |
| Lease/fence | Same operation/owner/fence for lifecycle, release/recovery; expiry alone never takeover. |
| Generation | One global revision proposed; mutations atomic; reader snapshot coherent; dispatch recheck does not erase TOCTOU. |
| API/UI | Same backend authorization and idempotency contract; UI never grants authority. |
| Migration | OD-03 forbids migration during activation; explicit deployment operation and backup/restore proof required. |
| Hosting/support | cPanel/VPS are targets. OD-01 is exact technical evidence only; no general production/multi-node claim. |

## 17. Recommended First-Release Scope

| Capability | Recommendation | Reason/gate |
|---|---|---|
| Reviewed Composer-installed packages | Include; immutable package identity. | Supply-chain control; no remote arbitrary install. |
| Manifest/dependency validation | Include metadata-only. | Existing foundation. |
| Central MySQL | Required, explicit connection. | OD-04; no default fallback. |
| Read-only snapshot | Only after DDL and repository acceptance. | Stage 17.2A, no writer/rows. |
| Inactive by default | Required. | Composer presence is not activation. |
| Secure execution boundary | Required before callbacks/routes; without P-04, none exposed. | Prevent stale/direct bypass. |
| Core-owned constrained handlers | Preferred after P-04. | Avoid arbitrary same-process code. |
| Permissions/audit | Required for mutation after P-05. | Reuse Core systems. |
| Lifecycle | Defer until P-04/05/07 and exact schema pass. | No unsafe writer. |
| Operator-approved migration | Required policy, separate from activation. | OD-03 and backup/restore. |
| Release/artifact integrity | Include only for guarded execution. | Hash-bound immutable set. |
| Single-node | First qualification topology. | Smaller operational surface, still needs profile tests. |
| Marketplace/remote install/auto migration/arbitrary PHP sandbox claim/unsupported multi-node/distributed infrastructure | Defer or exclude. | No first-release need/evidence. |

## 18. Consolidated Implementation Roadmap

This dependency-ordered plan is not authorization. Every stage requires named scope, environment, owner approval, and separate implementation/migration/deployment authorization as applicable. All preserve Central MySQL, fail-closed plugin behavior, Core availability and ten-table preservation.

| Order | Objective/current status | Dependencies and work | Security/DB/tests | Acceptance/evidence and gates |
|---|---|---|---|---|
| 1. Schema + snapshot | Stage 17.2A read-only; exact DDL pending. | Reconcile ten-table schema, explicit connection, schema version, identity/collation/range; no writer/rows. | Isolated MySQL repository snapshot, corruption, concurrency, rebind, overflow. | Approved DDL/contract and tests; separate implementation and migration authorizations. |
| 2. P-04 | NO-GO. | Prove Core-owned route/cache boundary and in-flight policy. | HTTP/Console/cache/provider/event/schedule/queue bypass matrix. | Stale route rejected in production integration; owner closes P-04 before execution. |
| 3. Runtime/activation | Not implemented/authorized. | State machine, generation, operation/idempotency, drain. | Atomicity, CAS, crash and fault tests. | Concurrency/failure tests; explicit bounded stage authorization. |
| 4. Lease/fencing | Policy approved; service absent. | Implement 120s/30s Central MySQL lease and recovery. | Deadlock, stale owner, lost commit, fence at each effect. | Monotonic fence/runbook; separate schema/code authorization. |
| 5. P-06 readiness | Pending. | Authoritative roster, worker identity, rollout barrier. | Missing/stale node and partial rollout tests. | Owner-approved roster and representative topology before multi-node claim. |
| 6. P-05 permissions/audit | Pending. | Namespace, event catalog, CLI actor and transaction contract. | Existing Gate/Audit; redaction and failure tests. | Owner approves before writer. |
| 7. Lifecycle | Not implemented. | Define all transitions and recovery. | Per-transition auth, fence, audit, idempotency and failure tests. | Accepted state/permission matrix; no auto migration. |
| 8. Migration/recovery | Policy approved; execution unauthorized. | Ledger, backup/restore, forward repair, operator approval. | Partial DDL and restore drills; no destructive rollback. | Verified RPO/RTO/runbook; separate migration/environment authorization. |
| 9. Release/artifacts | Design needed. | Immutable release/hash set and fenced pointer. | Path/tamper/crash/mixed-pair tests. | Reproducible evidence; P-04/P-06 prerequisites. |
| 10. SDK | Proposed. | Versioned data-only manifest and docs/sample. | Package/supply-chain tests, no arbitrary callback. | Compatibility and extension-surface acceptance. |
| 11. API | Not implemented. | Read-only endpoints, operation resource, guarded mutations later. | Auth, replay, redaction, stale generation tests. | API/auth review and separate implementation authority. |
| 12. Admin UI | Not implemented. | Screens, progress, readiness, audit and confirmation. | Backend authorization; browser/accessibility tests. | Design/API acceptance; separate implementation authorization. |
| 13. Qualification | Not reached. | Full compatibility/security/hosting suites. | Resolve Audit Logs regression; repository and hosting tests. | Signed matrix; OD-01 does not replace other gates. |
| 14. Production acceptance | Not reached. | Monitoring, runbooks, backup, rollback, training. | One topology at a time. | Explicit owner acceptance, support matrix and deployment authorization. |

Each phase approval covers only its named deliverable. Roadmap inclusion does not authorize code, migration, DB access, deployment, provider execution, route exposure or support claims.

## 19. Owner Decision Package

OD-01–OD-04 remain recorded approvals and are not reopened. Recommendations are not approved until the owner records them.

### A. Recommended for approval now — direction only

| Decision | Recommendation and reason | Alternatives/risks | Limits |
|---|---|---|---|
| First-release boundary | Reviewed Composer packages, metadata-only, inactive-by-default, single node; Core handlers only after P-04. | Broader arbitrary PHP increases supply-chain/process risk; safest fallback is no execution. | Architecture direction only; no implementation/DB/migration/deployment. |
| Fail-closed rule | Uncertainty disables plugin paths while preserving Core; no default DB fallback or automatic repair. | Fail-open can run stale/unauthorized code. | Policy clarification; no implementation authorization. |
| Forward-only Runtime recovery | No-drop/forward-repair for all ten tables per OD-02. | Current rollback conflicts; archival retirement needs separate decision. | Policy only; no migration edit/execution. |
| In-flight deactivation | Commit denies new work; completion waits for bounded drain; timeout remains pending. | Cannot undo already-running PHP effects; indefinite drain harms availability. | Policy only; P-04/P-05 and implementation gates remain. |

### B. Pending until prerequisites

| Decision | Prerequisite | Approval scope |
|---|---|---|
| Exact DDL/collation/constraints/migration | MySQL DDL review, repository snapshot tests, preservation fix. | Exact schema only; implementation/migration authorization still separate. |
| P-04 closure/execution surface | Production Laravel stale-route/provider/cache bypass and drain evidence. | Allowed handlers/entrypoints; no implementation by itself. |
| P-05 audit/CLI/atomicity | Core Audit integration and same-connection behavior tested. | Event/actor/metadata policy only. |
| P-06 inventory/readiness | Representative topology and roster/barrier/recovery tests. | Node policy; support claim still requires qualification. |
| P-01 backup operational values | Backup/restore drill and hosting constraints. | Schedule/retention/RPO/RTO/failover policy. |
| Broader production support | Full runtime/hosting qualification. | Exact named versions/topology only. |

### C. Must not be approved yet

- Full Stage 17.2A implementation or exact migration execution before schema/snapshot approval and tests.
- Activation writer, provider adapter, plugin routes, lifecycle API/UI or arbitrary callbacks while P-04 is NO-GO and P-05/P-06 pending.
- Production deployment, multi-node, automatic failover/replication, or general support from P-07 primitive evidence alone.
- Automatic migration during activation, destructive table rollback, or blanket rollback-all-DDL claims.
- Any claim that same-process PHP is sandboxed or generation recheck reverses in-flight effects.

Owner approval, implementation authorization, migration authorization and deployment authorization are distinct records.

## 20. Approval and Authorization Matrix

| Capability | Architecture / owner status | Implementation | Migration/deployment |
|---|---|---|---|
| OD-01 tested P-07 matrix | **Approved**; exact technical evidence only. | Not implied. | Not implied; no broad support. |
| OD-02 table preservation/mapping | **Approved**, conceptual. | Not implied. | Exact DDL/migration not approved. |
| OD-03 migration policy | **Approved** policy. | Tooling not authorized. | Each execution separately authorized. |
| OD-04 Central MySQL/connection | **Approved** direction. | Config/code change not authorized. | Not authorized. |
| P-04 | **NO-GO**. | Not authorized. | Not authorized. |
| P-05 / P-06 | **PENDING**. | Writer/orchestrator not authorized. | Multi-node deployment not authorized. |
| P-07 tested matrix | Owner-accepted technical evidence only. | No product implementation authorization. | No support/deployment authorization. |
| Exact ten-table DDL | Proposed; pending approval. | Not authorized. | Not authorized. |
| Full Stage 17.2A | Read-only concept only. | **NOT AUTHORIZED**. | **NOT AUTHORIZED**. |
| Activation writer/provider/routes | Later stage. | **NOT AUTHORIZED**. | **NOT AUTHORIZED**. |
| Lifecycle API/UI | Future design. | **NOT AUTHORIZED**. | Not authorized. |
| Production deployment / unrestricted support | Not established / not approved. | Not authorized. | **NOT AUTHORIZED**. |

## 21. Risks and Unresolved Questions

1. Snapshot code uses the default connection rather than required plugin_runtime.
2. Migration down() can drop empty tables, contradicting ten-table preservation; it was not run.
3. Snapshot reader omits schema-version validation.
4. Runtime package binding must include current locked manifest hash, not only package string/status.
5. Unsigned BIGINT and PHP signed integer boundaries need exact contract/tests.
6. Explicit byte-sensitive identity collation and closed DB constraints are absent from visible migration.
7. Operation/audit relationship is incomplete; operation log cannot replace Core Audit Logs.
8. P-04 stale/untagged cached route bypass remains unresolved.
9. In-flight PHP effects cannot be retroactively revoked.
10. P-05/P-06 and P-01 operational details remain pending.
11. Backup, RPO/RTO, restore cadence, cPanel/VPS and failover are unqualified.
12. Retained readiness report records Audit Logs expected 14 / actual 15; cause/current state not revalidated.
13. OD-01 does not prove repository behavior, filesystem publication, hosting or production support.
14. Many implementation files are untracked in this checkout; findings describe the worktree, not necessarily pushed/deployed code.

## 22. Final Recommended Next Action

Do not begin lifecycle implementation. First reconcile exact ten-table DDL and the default-connection/schema-version/identity gaps against OD-02/OD-04 in a bounded, read-only design review; prepare exact schema and repository snapshot acceptance criteria. In parallel close P-04 with actual Laravel stale-route/cache bypass evidence and keep plugin execution disabled. Resolve P-05/P-06 before lifecycle mutation or multi-node readiness. Return only Section 19B decisions to the owner after prerequisites have evidence. Any implementation, migration execution, database access or deployment needs separate explicit authorization naming files, environment and operation.

## 23. Verification Record

- Requested report exists and covers Parts 4–16, cross-phase consistency, first-release scope, roadmap, owner package and authorization matrix.
- All ten table names are represented and reconciled to OD-02.
- OD-01 through OD-04 and current P-04/P-05/P-06/P-07 statuses are preserved.
- This report is the only file created or modified for this task; no source or migration changed.
- No database, test, workflow, Docker, Composer/npm, application command, commit or push was used.
- This is architecture planning, not implementation approval, migration authorization or production-readiness certification.

## References

- [Authoritative owner register](../../docs/architecture/phase17-consolidated-owner-decision-register.md)
- [Consolidated architecture specification](../../docs/architecture/phase17-consolidated-architecture-specification.md)
- [Consolidated readiness assessment](../../docs/architecture/phase17-consolidated-implementation-readiness-assessment.md)
- [Consolidated acceptance matrix](../../docs/architecture/phase17-consolidated-acceptance-matrix.md)
- [Consolidated implementation roadmap](../../docs/architecture/phase17-consolidated-implementation-roadmap.md)
- [Plugin lifecycle plan](../../docs/architecture/phase17-plugin-lifecycle-implementation-plan.md)
- [P-04 final readiness report](../../docs/architecture/phase17-p04-final-readiness-report.md)
- [Plugin Runtime migration source](../../packages/core/plugin-runtime/database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php)
- [Snapshot repository source](../../packages/core/plugin-runtime/src/Repositories/DatabaseActivationSnapshotRepository.php)
- [MySQL 8.4 InnoDB transaction isolation](https://dev.mysql.com/doc/refman/8.4/en/innodb-transaction-isolation-levels.html)
- [MySQL 8.4 implicit commits](https://dev.mysql.com/doc/refman/8.4/en/implicit-commit.html)
