# Phase 17.2A — Activation Persistence and Snapshot Approval Package

**Status: proposed for owner review. No implementation or migration is authorized by this document.**

Project: Laravel Master Core
Prepared: 2026-11-24
Scope: prerequisite/approval package for supplemental Stage 17.2A only.

## 1. Purpose and authority

This package makes the proposed activation-state persistence contract reviewable before any Stage 17.2A implementation. The current authoritative owner-status source is [the consolidated owner decision register](phase17-consolidated-owner-decision-register.md). The [original owner approval matrix](phase17-owner-approval-matrix.md) remains historical provenance. The [consolidated acceptance matrix](phase17-consolidated-acceptance-matrix.md) records evidence and acceptance status; it does not grant owner approval.

The [consolidated architecture specification](phase17-consolidated-architecture-specification.md), [activation-state decision record](phase17-activation-state-decision-record.md), and [implementation roadmap](phase17-consolidated-implementation-roadmap.md) supply the technical proposals. Where they propose schema or implementation details, those details remain proposals until the owner explicitly approves them. The Stage 17.2 metadata-guard integration is already complete and must remain intact; Stage 17.2A is not a correction or replacement for it.

### Current decision status

- **Approved architecture/policy:** DA-01, DB-01, HS-01, DB-02, P-01, P-02 and P-03, only within their recorded boundaries. In particular, P-01's first release is one authoritative Primary MySQL plus backup capability; P-02 selects a Central MySQL row-based lease-lock direction; P-03 approves lease timing and ownership policy. These do not approve schema or implementation.
- **Pending:** P-04, P-05, P-06 and P-07. P-04 remains **NO-GO** for production implementation. P-07 remains pending despite the approved MySQL 8+ production target.
- **Proposed:** every table, column, type, key, index, constraint, collation, migration, snapshot implementation, test-floor claim and rollout procedure in this package.
- **Implementation authorization:** not granted. A separate explicit approval is required before implementation, migration creation or execution, deployment, or any production database change.

## 2. Stage 17.2A boundary

Proposed Stage 17.2A is limited to activation identity/state persistence and a trusted, coherent read-only snapshot. It does not include a lifecycle management API, any activation/deactivation writer or CLI, operation management, lease implementation, plugin provider execution, route registration/guards, cache publication, deployment orchestration, or activation UI. No activation records may be written in Stage 17.2A; default state remains inactive. A later separately authorized lifecycle stage must define the only permitted writer. There is no authority here to run the excluded Plugin Runtime migration already present in the repository.

The proposed Stage 17.2A schema subset is the plugin identity registry, global generation singleton and desired activation records described below. Any operation/audit, deployment-lease, release, artifact-set, per-node cache-readiness, declarative contribution or handler tables are **outside this stage**, remain **PROPOSED**, and require their own schema and stage approvals. This boundary reconciles the older three-table proposal with the later normalized proposal: the latter extends/refines conceptual responsibilities but neither proposal is implementation-authoritative until approved.

### Proposed database authority and placement

The three Stage 17.2A tables are proposed to live together in one authoritative plugin-control schema, with one copy of `master_core_plugins`, `master_core_plugin_runtime`, and `master_core_plugin_activations`; per-node copies or split schemas are not proposed. In a **single-node** deployment, the application's one authoritative Primary MySQL database is also the authority for these three tables and their global generation. In a **multi-node** deployment, every application node reads and coordinates through the one shared **Central MySQL Database** approved by DB-02; no node-local database may act as an activation authority.

The proposed interpretation is that DB-02's Central MySQL is the authoritative Primary MySQL described by P-01 for a multi-node installation. P-01's first-release Primary-plus-backup policy therefore applies to this authority; the future Primary + Replica + Failover direction does not authorize replicas, replication operations, or failover implementation in this stage. The same logical schema/table set is proposed for single-node and multi-node topologies, not separate control schemas. Exact database/schema naming, whether the control tables share a schema with application data or use a dedicated schema, credentials and network placement, and how a future replica may be used remain owner decisions. These placement details require explicit approval and must not be inferred as deployment authorization.

## 3. Exact proposed Stage 17.2A schema

All definitions in this section are **PROPOSED DDL design**, not approved schema. Types use the consolidated specification's MySQL 8+ notation. Engine-specific mapping and enforcement must be demonstrated in isolated CI before support is claimed. Proposed common conventions: InnoDB on MySQL/MariaDB, UTC `DATETIME(6)`, and signed 64-bit generation values. Generation is represented in the application as a canonical base-10 digit string and in the database as signed `BIGINT`; the agreed maximum is `9,223,372,036,854,775,807`, common to 64-bit PHP integers and signed MySQL/MariaDB/SQLite integer storage. PHP 32-bit is unsupported for this feature and must fail preflight. Validate digit syntax and bounds before conversion or arithmetic; test increment with an explicit exhaustion check. Never cast an out-of-range decimal string, use floating point, wrap, or reset. Identity strings are canonical lowercase ASCII with byte-exact/case-sensitive comparison and application validation in addition to database constraints.

### 3.1 `master_core_plugins` — validated identity/manifest binding

One row per immutable plugin identity recorded by an explicit lifecycle decision. Composer discovery alone must not insert a row. A discovered plugin without a valid activation record remains inactive.

| Column | Proposed type | Null/default | Proposed key/constraint and purpose |
|---|---|---|---|
| `plugin_id` | `VARCHAR(128)` | NOT NULL | Primary key; immutable canonical plugin identity; proposed ASCII binary collation. |
| `composer_package` | `VARCHAR(191)` | NOT NULL | UNIQUE; binds identity to the expected Composer package; proposed ASCII binary collation. |
| `package_version` | `VARCHAR(100)` | NULL | Validated installed version for reconciliation; not executable authority. |
| `manifest_sha256` | `CHAR(64)` | NULL | Lowercase SHA-256 of exact validated manifest bytes. Required and format-validated before activation can be eligible; nullable only for inactive/unvalidated registry records. |
| `compatibility_status` | `VARCHAR(24)` | NOT NULL | Closed proposed allowlist: `compatible`, `incompatible`, `invalid`, `missing`; validated in application and by CHECK where enforced. |
| `validation_code` | `VARCHAR(64)` | NULL | Sanitized closed reason code; no exception text or secrets. |
| `created_at` | `DATETIME(6)` | NOT NULL | Creation time in UTC. |
| `updated_at` | `DATETIME(6)` | NOT NULL | Last validated metadata update time in UTC. |

Proposed constraints/indexes: `PRIMARY KEY (plugin_id)`, `UNIQUE (composer_package)`, `UNIQUE (plugin_id, composer_package)` for the composite activation binding, status CHECK, and optional status/version indexes only if isolated query-plan evidence warrants them. MySQL/MariaDB DDL must use explicit ASCII binary collations for identity fields; the SQLite CI definition must use `BINARY`. Application validation rejects noncanonical uppercase, non-ASCII, trailing-space, or otherwise malformed identifiers before persistence and compares exact bytes without case folding or trimming. Prove equivalent behavior in CI on each claimed engine. Do not silently rewrite stored identity when installed package metadata changes. A changed installed manifest hash blocks activation eligibility until a separately authorized lifecycle operation revalidates and records the new hash; no automatic update or implicit reactivation is allowed.

### 3.2 `master_core_plugin_runtime` — singleton global generation

Exactly one row with `singleton_id = 1`. A separately approved migration would initialize it to generation zero and proposed `schema_version = 1`. It is the serialization anchor for state-changing transactions and the global desired-state revision.

| Column | Proposed type | Null/default | Proposed key/constraint and purpose |
|---|---|---|---|
| `singleton_id` | `TINYINT UNSIGNED` | NOT NULL; value 1 | Primary key and CHECK `singleton_id = 1`; ensures one control row. |
| `generation` | `BIGINT` signed | NOT NULL; default 0 | Global monotonically increasing desired-state revision, restricted to `0..9,223,372,036,854,775,807`. |
| `schema_version` | `SMALLINT UNSIGNED` | NOT NULL | Explicit schema-contract version for compatibility checks. |
| `updated_at` | `DATETIME(6)` | NOT NULL | UTC timestamp for last committed generation change. |

Proposed constraints: primary key; singleton CHECK; nonnegative generation CHECK where enforced. The migration's singleton initialization and recovery from an absent/duplicate row require explicit reviewed behavior; runtime must never silently create or repair this row. Runtime accepts only exact `schema_version` values explicitly supported by that code release. The first schema contract is proposed as version `1`; code that supports version 1 accepts exactly 1. Missing, zero, malformed, older unsupported, or newer unknown versions reject the activation snapshot and keep plugins unavailable; Core continues. Schema upgrades require a separately approved migration and compatible reader rollout, never an implicit runtime rewrite.

### 3.3 `master_core_plugin_activations` — explicit desired state

One row per plugin with an explicit activation decision. No row means inactive; package installation or discovery never implies activation.

| Column | Proposed type | Null/default | Proposed key/constraint and purpose |
|---|---|---|---|
| `plugin_id` | `VARCHAR(128)` | NOT NULL | Primary key; part of composite foreign key to registry; proposed same ASCII binary collation as registry. |
| `composer_package` | `VARCHAR(191)` | NOT NULL | Expected package identity repeated with state; part of composite foreign key to prevent divergence; proposed same ASCII binary collation as registry. |
| `state` | `VARCHAR(8)` | NOT NULL | CHECK allowlist `active` or `inactive`; application validates too. |
| `generation` | `BIGINT` signed | NOT NULL | Global generation at which this activation row was last changed, within the same signed 64-bit range. |
| `changed_by_id` | `BIGINT UNSIGNED` | NULL | Optional actor reference value; no user FK until host identity type/deletion policy and P-05 actor contract are approved. |
| `created_at` | `DATETIME(6)` | NOT NULL | UTC row creation time. |
| `updated_at` | `DATETIME(6)` | NOT NULL | UTC last transition time. |

Proposed constraints/indexes: primary key on `plugin_id`; `UNIQUE (plugin_id, composer_package)` on the registry and composite FK `(plugin_id, composer_package)` referencing it, with `ON UPDATE RESTRICT ON DELETE RESTRICT`; `CHECK (state IN ('active','inactive'))`; composite index `(state, generation)`. FK columns must have identical lengths, character sets and collations. No FK to users, roles, permissions, operations, or Core module tables is proposed for Stage 17.2A. Registry identities with activation rows cannot be physically deleted; removal is represented by inactive state and retained identity data pending a separately approved retention/deletion policy.

`operation_id` is deliberately **not a Stage 17.2A activation column**. The earlier proposal made it mandatory, but that is not coherent while the operations table and P-05 audit contract are outside this stage. Stage 17.2A creates no activation records and offers no activation-write path. If a later separately authorized lifecycle stage requires an operation identifier, the proposed contract is: Core generates a UUIDv4 from a cryptographically secure random source when accepting an authorized operation; validate canonical lowercase UUID syntax and uniqueness within the approved operation store; bind it immutably to that operation through completion/reconciliation; never accept an arbitrary caller-provided ID as proof of authority. The operation store, idempotency/retry semantics, retention and audit linkage require separate schema and P-05 approval. Until then, there is no authorized writer and no operation ID to persist.

### 3.4 Responsibilities not included in this migration proposal

The normalized architecture specification also proposes `master_core_plugin_operations`, `master_core_plugin_deployment_lease`, `master_core_plugin_releases`, `master_core_plugin_artifact_sets`, `master_core_plugin_node_caches`, and conditional `master_core_plugin_contributions` / `master_core_plugin_handlers`. Their detailed definitions remain in that specification and remain **PROPOSED**. They are excluded from the Stage 17.2A migration subset because audit attribution (P-05), cache publication (P-04), node inventory (P-06), and lease implementation are separate gates. This package does not approve any of their columns, constraints, indexes or migrations.

## 4. Activation snapshot contract

The runtime must obtain one coherent snapshot consisting of the singleton generation and every activation row needed to decide eligibility. It must not combine a generation from one committed revision with activation rows from another. Snapshot acquisition is read-only and separate from discovery; neither discovery nor snapshot loading executes provider code.

Proposed snapshot validation sequence:

1. If safe mode is enabled, skip third-party plugin selection without reading or executing plugin providers.
2. Begin a read transaction using an explicitly selected, verified snapshot strategy for the engine and driver. Read exactly one valid singleton row and all activation rows from that same snapshot.
3. Validate row shape, allowed state, generation range, canonical plugin ID, exact Composer package binding, and a currently discovered, valid, compatible descriptor. Reject duplicate, unknown, removed, mismatched or corrupt entries; never infer active from an invalid or missing record.
4. Build an immutable in-process snapshot carrying the global generation and validated decisions. Newly discovered plugins with no row resolve to inactive.
5. Stage 17.2A ends after producing the immutable read snapshot; it invokes no provider callbacks and grants no route access. A later stage must validate generation and local cache/readiness at its execution boundary. A generation recheck is only a point-in-time observation: by itself it does **not** close the time-of-check/time-of-use race between the check and a callback or route dispatch. A correct interlock/serialization design that prevents a lifecycle commit from racing execution must be proven under P-04 before provider execution or plugin routes can be approved.

This is a proposed contract. The exact Laravel/PDO transaction mechanism and isolation level are not settled until the CI concurrency tests pass on each claimed engine. A default transaction without demonstrated snapshot semantics is insufficient. The activation snapshot is not an execution authorization token and cannot independently authorize callbacks.

## 5. Generation and consistency rules

- One **global** generation covers the complete desired activation set; it is not per plugin. This matches the approved policy and lets caches represent one coherent set of plugin decisions and dependency eligibility.
- Initial generation is `0`; no activation rows are created by installation or discovery.
- A successful state-changing activation/deactivation commits all affected activation row updates and exactly one generation increment atomically. A no-op does not increment.
- For every committed state, each activation row's `generation` must be less than or equal to the singleton's global `generation`. For a state-changing transaction moving global generation from `G` to `G+1`, every activation row affected by that operation is written with generation exactly `G+1`, in the same transaction as the singleton update. Unaffected rows retain their last-change generation, which must remain `<=` the new global value. No-op operations leave both rows and global generation unchanged.
- Concurrent lifecycle writes serialize on the singleton runtime row using the approved Central MySQL coordination direction, and each committed change receives a strictly greater generation. Exact SQL and locking are implementation decisions requiring acceptance evidence.
- Generation must be represented losslessly as a canonical decimal digit string at boundaries and as signed 64-bit `BIGINT` in supported databases. The maximum is `9,223,372,036,854,775,807`; PHP must be 64-bit. Increment is refused at the maximum before any state write; no wrap or reset is allowed. Third-party execution stays fail-closed pending an approved recovery design.
- Runtime cache/snapshot entries are stale if their generation differs from the authoritative generation. No stale plugin callback or plugin route is allowed after a generation mismatch is observed.
- If generation changes after snapshot read but before the later execution boundary, the later stage must reject the snapshot. A recheck alone cannot guarantee no generation change immediately after checking; an execution/lifecycle interlock is an unresolved P-04 blocker. No claim that Stage 17.2A closes this race is permitted.
- Generation and activation rows must always represent one transactionally consistent revision. Concurrency acceptance criteria are in Section 8.
- Snapshot validation rejects any negative, malformed, out-of-range, or future activation-row generation (`row.generation > snapshot.global_generation`). Any such mismatch rejects the complete snapshot under the proposed initial fail-closed policy; the runtime does not clamp, repair, or skip the offending row.

## 6. Missing, unavailable and corrupted state

| Condition | Required fail-closed behavior for third-party plugins | Core behavior |
|---|---|---|
| Fresh installation before approved migration | Treat every plugin as inactive; no auto-creation of schema. | Normal Core operation. |
| Empty activation table | All discovered plugins inactive. | Normal Core operation. |
| Missing activation table or singleton row | Reject snapshot; no provider execution or plugin routes; do not run migration or repair automatically. | Preserve Core routes/providers where possible. |
| Central DB unavailable, timeout, or read error | Treat activation as unverifiable; no third-party provider callbacks or plugin routes. | Preserve Core availability; sanitized diagnostic only. |
| Duplicate singleton, malformed generation/state, missing required identity, unsupported schema version, or corrupt activation/registry row | Reject the entire snapshot; no provider execution or plugin routes. No arbitrary row repair. | Preserve Core. |
| Unknown plugin ID, package binding mismatch, or manifest hash mismatch | Under the conservative proposed rule, reject the entire snapshot, not just one plugin, until an owner chooses a narrower isolation policy and evidence proves dependency-closure safety. | Preserve Core. |
| Installed package removed | Its activation cannot execute; retain state for explicit reconciliation/retention decision, do not delete automatically. | Preserve Core. |
| Invalid/incompatible manifest or unresolved dependency | Plugin remains unexecuted; dependency dependents are also ineligible according to the existing deterministic resolver. | Preserve Core and healthy independent plugins only after adapter isolation tests. |
| Safe mode on | No third-party provider execution or plugin routes. | Core remains available. |

Whole-snapshot rejection for malformed, corrupt, unknown, or mismatched activation identity is the proposed default for the first implementation. The owner must explicitly approve this fail-closed scope or choose per-plugin rejection with dependency-closure and isolation acceptance evidence; it is not silently settled by this document.

## 7. Transaction and recovery proposal

### State change transaction

No authorized activation writer exists in Stage 17.2A. Activation rows are not inserted by discovery, migration, a page, direct SQL instruction, or ad hoc CLI. Only a later separately authorized lifecycle service may write them. Its proposed transaction should validate immutable identity and dependency closure before mutation; begin a transaction on the authoritative Central MySQL connection; lock and verify the singleton generation row; re-read the target identity/state; write activation row(s); increment generation once; write any approved same-transaction audit record on that same connection; and commit atomically. Roll back all database changes on a known failure. Audit contract and event catalog remain subject to P-05; this package creates no audit schema or event.

Lease policy P-02/P-03 is approved as architecture/policy, not implementation. The approved policy specifies a Central MySQL row-based lease, 120-second duration, renewal every 30 seconds using Central server time, owner/operation/fencing checks, bounded exponential backoff with jitter, and fail-closed behavior when ownership cannot be verified. Expiry alone does not permit takeover; stale recovery requires explicit operator verification that the old process is stopped and no deployment/cache build/promotion is in flight, and recovery must advance the fencing token. Lease schema and code remain out of scope for 17.2A.

### Snapshot read transaction

For each candidate engine, choose and document the exact isolation or equivalent snapshot strategy before implementation. Tests must use two independent connections and controlled commit barriers. Prove that the runtime reads generation and activation rows from a single consistent revision under concurrent commit, and prove stale generation is detected before callback execution. Do not infer behavior from engine defaults or SQLite-only results.

### Recovery

On transaction failure with known rollback, leave prior committed state and generation intact. If commit outcome is ambiguous, a future authorized lifecycle service must reconcile using its approved durable operation/idempotency contract before retry; Stage 17.2A has no operation store and cannot safely perform or retry writes. On missing/corrupt schema or unavailable DB, do not auto-migrate, repair or use cached active state as authority. Preserve Core and keep all third-party plugins inactive until an operator-approved recovery and a verified fresh snapshot succeed.

## 8. Acceptance and evidence plan

No compatibility or production-support claim is made by this package. Each engine is an isolated test target, and only explicitly approved engines can enter the eventual support matrix.

### 8.1 CI-based Oracle MySQL 8+ evidence — required for P-07 review

Use a CI-managed ephemeral MySQL service/container, separate from developer XAMPP and any standalone local MySQL service. Pin the exact MySQL 8 minor/build in CI configuration after owner review. Create a uniquely named disposable schema with credentials scoped to that CI job. Assert server identity/version and PDO driver at test start; abort if database name/host is not the isolated target. No local configured database, production data or reusable shared database may be used. Run CI setup/migrations only after schema and implementation are separately authorized.

Required evidence:

1. DDL/schema acceptance: column type/range, primary/unique keys, FKs, CHECK enforcement, ASCII binary comparison, trailing-space/case behavior, `DATETIME(6)`, index definitions and query plans where relevant.
2. Migration acceptance: fresh install, singleton initialization at zero, repeat/idempotency behavior if promised, partial failure inspection, and non-destructive rollback/recovery. No activation of discovered packages.
3. Snapshot concurrency: independent connections and barriers for snapshot-before-commit and snapshot-after-commit; generation/rows never mixed; after-commit snapshot sees the committed revision; generation drift before provider execution blocks every further callback.
4. Lifecycle concurrency: simultaneous transitions serialize, produce strictly increasing generations, and do not lose updates; transaction rollback leaves both activation state and generation unchanged.
5. Failure cases: DB unavailable, missing table/row, corrupt records, identity mismatch, generation exhaustion, and ambiguous commit all fail closed without leaking secrets or disrupting Core paths.
6. Repeat the tests against every exact server version and driver that will be claimed. Preserve CI logs/results as evidence and identify skipped cases.

P-07 remains pending until the owner accepts the tested support matrix and evidence. A successful CI job does not itself approve implementation, migration, deployment, or broader multi-node support.

### 8.2 Local MariaDB evidence already available

The completed local Database Migration Acceptance used XAMPP2 MariaDB **10.11.16** at `127.0.0.1:3306`. The approved ordinary Core migration set was accepted there. The Plugin Runtime migration was excluded. The isolated MariaDB test schema also passed a basic Laravel transaction rollback probe and an InnoDB row-lock contention probe. The configured development and test databases were reported empty of application records after acceptance; no seeders ran.

These are existing reported results, not rerun or independently re-verified in this documentation task. They establish local Core migration/connection behavior and basic InnoDB primitives only. They do **not** establish the proposed Plugin Runtime DDL, activation snapshot consistency, lease/fencing semantics, concurrency safety for plugin state, MySQL 8 compatibility, HA/failover, or multi-node readiness. Do not use the standalone MySQL service or disturb XAMPP MariaDB. The local MariaDB version is accepted for development, while Oracle MySQL 8+ remains the separate production target.

### 8.3 Test matrix

| Area | Acceptance case | Expected result |
|---|---|---|
| Defaults | Fresh migrated schema, no plugin activation rows | Generation 0; every discovered plugin inactive. |
| State validity | Active/inactive valid rows; invalid state and malformed identity | Valid row accepted only when identity binds; invalid/untrusted state fails closed. |
| Identity | Package mismatch, unknown ID, removed package, changed manifest | No activation inheritance or provider execution; sanitized status. |
| Snapshot | Transaction commits before snapshot begins | Snapshot includes the new generation and corresponding full activation set. |
| Snapshot | Snapshot begins before lifecycle transaction commits | Snapshot sees the old generation and old activation rows as one revision. |
| Mixed revision | Commit races with snapshot read | No generation/row mixture on every claimed engine. |
| Execution race boundary | Generation changes between snapshot/recheck and callback | Stage 17.2A executes no callbacks; later provider execution remains blocked until P-04 proves an interlock that closes the TOCTOU race. |
| Generation exhaustion | Current generation is maximum supported value | Reject state change before writes; no wrap/reset; plugin execution remains fail-closed pending approved recovery design. |
| Schema compatibility | Missing, malformed, or unsupported `schema_version` | Reject snapshot; Core remains available. |
| Write concurrency | Two independent lifecycle writers | Serialized increments, no lost update, monotonic global generation. |
| Rollback | State write or approved audit write fails | Transaction rollback leaves prior state and generation. |
| Missing/unavailable | Missing table/control row, DB outage, timeout | No third-party execution; Core remains available; no auto-repair. |
| Boundaries | Discovery, Composer, Stage 17.2 bootstrap | Discovery executes no providers; Stage 17.2 guard unchanged; no plugin in Laravel ordinary provider list. |

Acceptance must include exact engine/build, PHP/PDO/Laravel versions, isolation strategy, command/test identifiers, counts, and retained evidence. No result is asserted here for unrun tests.

## 9. Security acceptance criteria

Before any later runtime stage can be considered:

- Discovery remains metadata-only; no provider execution during Composer discovery or bootstrap metadata validation.
- No discovered plugin is auto-activated. Missing activation row means inactive.
- State is keyed by immutable plugin ID and bound to the expected canonical Composer package identity; stored data cannot choose provider class/path/code.
- Invalid, incompatible, duplicate, stale, mismatched, unknown or unavailable activation state cannot authorize callbacks.
- Safe mode blocks third-party providers and plugin routes while Core remains available.
- Snapshot and generation checks alone do not close the TOCTOU race. Provider callbacks and plugin routes remain prohibited until P-04 defines and verifies an execution interlock and route/cache guard.
- Fencing is checked at state and artifact side-effect boundaries in later lease/publication work; no stale owner may publish.
- Core and healthy independent plugin isolation must be proven, while arbitrary same-process PHP side effects are not claimed to be rollbackable or sandboxed.
- Errors and logs contain bounded reason codes, never credentials, secrets, environment values, raw exception traces or sensitive settings.
- No plugin route/provider execution is authorized by this package. P-04 remains NO-GO until the actual route bypass and production boundaries are resolved and accepted.

## 10. Migration safety and deployment boundary

The proposed Stage 17.2A migration must be a separately reviewed deployment artifact, never invoked by Composer discovery, application bootstrap, provider callback or plugin activation. It must not be run until (a) the owner approves the exact schema/support matrix and (b) a separate implementation/migration authorization is granted.

Before any future execution, require a verified backup and restore plan, explicit environment/database identity preflight, maintenance/deployment plan, review of all DDL and rollback behavior on the exact engine, and confirmation that no unapproved Plugin Runtime migration is included. The currently completed Core migration acceptance is not permission to rerun or extend migrations.

Fresh installations before migration run Core with plugins inactive. After an approved migration, initialize only the singleton row at generation zero and schema version 1; create no activation rows and grant no permissions. Existing installations require an explicitly scheduled operation after backup; never infer activation from Composer installation. If migration partially fails, stop and inspect; do not drop/truncate/recreate tables or clean data. If schema is missing after deploy, keep plugins inactive and Core available; no request-time migration or auto-repair. Code rollback must preserve activation data. The proposed migration rollback is non-destructive by default: its `down()` path must refuse to drop these tables or rows and direct the operator to a reviewed forward repair. Any future schema removal requires separate owner approval, verified backup/export, retention decision, confirmed inactive/drained plugins, and a reviewed plan; no automatic rollback may delete activation history or the singleton generation record.

## 11. Explicit owner decisions required

No item below is approved by this package. Record decisions in the authoritative owner register before implementation.

1. **Exact Stage 17.2A schema:** approve or revise the three-table subset, every column/type/nullability/default/key/FK/index/CHECK/collation, `operation_id` exclusion from the activation table, singleton initialization/schema-version rules, and the proposed extension/refinement mapping from the earlier three-table proposal.
2. **Snapshot corruption scope:** approve the proposed whole-snapshot rejection rule, or explicitly select per-plugin rejection only with dependency-closure/isolation evidence. Approve the concrete consistency/isolation strategy only after engine-specific tests pass.
3. **Database support evidence (P-07):** decide exact MySQL 8 minor/build and any additional claimed engine/version/PHP/PDO/Laravel floors. MariaDB 10.11.16 is local development evidence, not MySQL 8 qualification.
4. **Migration safety:** approve migration packaging, fresh/upgrade/partial-failure/rollback procedure, backup prerequisites and deployment window. Operational backup details under P-01 (frequency, retention, RPO/RTO, restore drills and failover procedure) remain unresolved.
5. **Scope/stage graph and write authority:** approve the supplemental 17.2A read-only boundary and dependency ordering without retroactively redefining completed Stage 17.2. Confirm activation writes remain unavailable until a separately approved lifecycle stage; decide that stage's authorized actor, operation-ID source/validation/retention, and only permitted write interface alongside P-05.
6. **Implementation authorization:** separately authorize code/schema/migration work and specify the permitted checkout, test database, CI environment and commands. No such authorization is granted here.
7. **Later-stage dependencies:** P-04 cache-loading/publication and execution-interlock feasibility remains pending and NO-GO for production; P-05 audit event catalog/CLI actor attribution remains pending; P-06 required-node inventory/orchestration remains pending. None may be treated as resolved by Stage 17.2A preparation.
8. **Other unresolved approved-register items:** database HA/failover implementation details, deployment-lock implementation topology/operations within P-02/P-03 boundaries, route/cache loader feasibility and acceptance, and tested multi-node criteria remain subject to their recorded decisions and evidence.

## 12. Approval boundary and stop condition

This document is an approval package only. It does not authorize schema finalization, source changes, tests, migrations, database operations, bootstrap changes, Composer operations, configuration changes, deployment, lifecycle API/UI, provider execution, route exposure, or production-readiness claims. It does not approve P-04, P-05, P-06 or P-07. P-04 remains NO-GO; P-05 through P-07 remain pending. Stage 17.2 remains complete and unchanged. No proposed Plugin Runtime migration was executed as part of this task.

**Stop after owner review of this package. Stage 17.2A implementation requires separate explicit approval.**
