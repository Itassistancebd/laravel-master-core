# Phase 17.2A Owner Approval Summary

**Prepared:** 2026-11-24  
**Source:** [Phase 17.2A Activation Persistence and Snapshot Approval Package](../architecture/phase17-stage-17-2a-approval-package.md)  
**Status:** For owner decision only. No implementation, migration, deployment, or database change is authorized.

This summary condenses the technical review package into decisions for the owner. Every Stage 17.2A schema and implementation detail below remains proposed until recorded in the authoritative owner decision register. Existing decision statuses are unchanged. Stage 17.2 is complete and remains intact.

## 1. Proposed schema decisions requiring owner approval

Approve or revise the proposed Stage 17.2A three-table subset and its complete DDL contract:

- `master_core_plugins`: immutable plugin ID to canonical Composer package binding, validated manifest hash and compatibility metadata, with exact column definitions, keys, constraints, collation, and identity comparison rules.
- `master_core_plugin_runtime`: one singleton row, initially generation `0`, proposed schema version `1`, and the signed 64-bit global generation contract.
- `master_core_plugin_activations`: explicit desired state bound to the registry identity, with generation and optional actor reference. No row means inactive.

The decision must cover every column, type, nullability/default, key, foreign key, index, CHECK constraint, collation, timestamp convention, and engine mapping. It must also affirm or revise the deliberate exclusion of `operation_id` from the activation table and the proposed mapping between the earlier three-table concept and the later normalized architecture. All remain proposed.

Stage 17.2A proposes no operations/audit, deployment lease, release, artifact set, node cache, contribution, or handler tables. Those responsibilities require separate stage and schema decisions.

## 2. Snapshot and generation consistency decisions

Approve the proposed read-only snapshot contract and its acceptance conditions:

- Read the singleton generation and all activation rows from one verified database snapshot; do not mix committed revisions.
- Treat missing activation rows as inactive. Validate schema version, identity/package binding, manifest and row integrity, state, and generation before constructing an immutable snapshot.
- Start at generation `0`; a future authorized state change would update affected activation rows and increment the one global generation atomically. No-op changes do not increment it.
- Represent generation losslessly as a canonical decimal string at boundaries and signed `BIGINT` in storage, up to `9,223,372,036,854,775,807`. Refuse exhaustion without wrap or reset; require 64-bit PHP.
- Select and prove the transaction/isolation strategy separately for each supported engine using independent connections and controlled concurrency tests.

The owner must explicitly choose the proposed **whole-snapshot rejection** policy for corruption, unknown identities, or mismatches, or choose per-plugin rejection only with dependency-closure and isolation evidence. A generation recheck alone does not close the time-of-check/time-of-use race; provider execution and plugin routes remain blocked pending a P-04 interlock.

## 3. Database authority and schema placement decisions

The proposal uses one authoritative copy of the three tables and one global generation:

- Single-node: the application's authoritative Primary MySQL is the control-state authority.
- Multi-node: all application nodes use the shared Central MySQL approved by DB-02; no node-local database is an activation authority.
- The proposal interprets multi-node Central MySQL as P-01's authoritative Primary MySQL. P-01's first-release Primary-plus-backup boundary applies; replica, replication, and failover implementation are not authorized here.

Owner decisions are still required for the exact database/schema name, whether these tables share the application schema or use a dedicated schema, credentials and network placement, and any future replica use. These decisions do not grant deployment authority.

## 4. Security and fail-closed policy decisions

Approve or revise the proposed controls:

- Discovery and snapshot loading are metadata/read-only operations; neither runs providers. Composer installation or discovery never activates a plugin or creates activation rows.
- State binds an immutable plugin ID to the expected canonical Composer package. Stored state cannot select provider code, class, or path.
- Safe mode, missing/unavailable state, unsupported schema versions, malformed or corrupt records, invalid identity, and stale or unverifiable state deny third-party execution while preserving Core availability where possible.
- No runtime auto-migration, auto-repair, arbitrary row repair, or use of cached active state as authority. Errors use bounded sanitized reason codes and do not expose secrets or raw exception details.
- The proposed default rejects the entire snapshot on corrupt, unknown, or mismatched activation data. Any narrower policy needs explicit owner choice and supporting dependency-isolation evidence.
- Stage 17.2A is read-only with respect to activation: it creates no activation writer and writes no activation records. All plugins therefore remain inactive until a later, separately authorized lifecycle stage. Active lifecycle behavior cannot be fully validated in Stage 17.2A. The stage grants no provider callbacks, plugin routes, lifecycle UI, or CLI. A generation check is not an execution interlock.

## 5. Migration and backup/restore decisions

Migration creation and execution are separate future approvals. Before any future execution, the owner must approve the exact DDL and support matrix, packaging and deployment window, environment/database identity preflight, verified backup and restore plan, and fresh-install, upgrade, partial-failure, and rollback procedures.

The proposal initializes only the singleton at generation `0` and schema version `1`; it creates no activation rows and grants no permissions. Existing installs need an explicitly scheduled operation after backup. If migration partially fails, stop and inspect; do not drop, truncate, recreate, or clean data. Runtime must not migrate or repair missing schema. Code rollback preserves activation data; proposed migration `down()` refuses destructive removal. Schema removal requires separate approval, verified backup/export, retention decision, inactive/drained state, and a reviewed plan.

P-01's operational backup details remain unresolved: frequency, retention, RPO/RTO, restore drills, and failover procedure. Existing Core migration acceptance is not permission to rerun or extend migrations.

## 6. P-04, P-05, P-06, and P-07 dependencies

| Dependency | Current status in the package | Decision/evidence still needed |
|---|---|---|
| **P-04 — cache loading/publication and execution interlock** | Pending; production implementation remains **NO-GO**. | Resolve route bypass and production boundaries; prove cache/readiness behavior and an interlock that prevents lifecycle commits racing provider or route execution. Snapshot/generation checks alone are insufficient. |
| **P-05 — audit and actor attribution** | Pending. No Stage 17.2A audit schema or event is proposed. | Approve event catalog, CLI actor attribution, operation identity, idempotency/retry, retention, and audit linkage before a later lifecycle writer or related schema. |
| **P-06 — node inventory and orchestration** | Pending. Per-node cache-readiness state and deployment orchestration are outside this stage. | Approve required-node inventory and orchestration decisions; establish tested multi-node criteria. |
| **P-07 — database support evidence** | Pending despite the approved MySQL 8+ production target. | First, the owner selects the proposed support matrix and may grant narrow preliminary authorization for isolated CI harness/probe work to prepare evidence against the proposed contract. This evidence-only authorization does not permit Stage 17.2A product implementation, project migration creation/execution, or database changes. Prepare engine/DDL semantics, read-snapshot consistency, concurrency primitives, and fail-closed evidence using isolated CI fixtures; assess migration/recovery requirements without creating or running the project migration. Review and record the P-07 support decision. Only afterward may the owner separately authorize full Stage 17.2A implementation and migration work, with migration execution still subject to its approved backup/restore and deployment preconditions. Since this stage has no activation writer or records, it cannot fully validate active lifecycle behavior; that belongs to a later separately authorized lifecycle stage. |

The package reports prior local XAMPP2 MariaDB 10.11.16 Core migration, transaction rollback, and row-lock probe results. They were not rerun for this summary and do not establish Plugin Runtime DDL, snapshot consistency, MySQL 8 compatibility, HA/failover, or multi-node readiness.

## 7. Decisions required before implementation authorization

Before authorizing any Stage 17.2A implementation, record owner decisions in the authoritative register for:

1. Exact three-table schema, constraints, identity/collation behavior, generation contract, schema version, and `operation_id` exclusion.
2. Whole-snapshot versus evidence-backed per-plugin rejection, plus the engine-specific snapshot consistency strategy.
3. Exact database support matrix and accepted P-07 evidence.
4. Database authority and placement details, and the approved deployment topology boundaries.
5. Migration packaging, installation/upgrade/recovery/rollback procedure, verified backup/restore prerequisites, and deployment window.
6. Stage 17.2A's read-only scope and dependency order, without changing completed Stage 17.2; confirm no activation writer exists in this stage and decide the later writer's authority and operation/audit contract with P-05.
7. P-04, P-05, P-06 dependencies and any related HA/failover, deployment-lock, route/cache, and multi-node acceptance decisions needed for the proposed scope.
8. Use two distinct authorization gates: (a) preliminary, scoped authorization for isolated CI evidence preparation only, followed by owner review and a recorded P-07 support decision; then (b) a separate explicit authorization for full Stage 17.2A implementation and migration work, naming the permitted checkout, CI environment, and commands. The preliminary gate does not authorize product implementation or project migration creation/execution. Any migration execution also requires approved backup/restore and deployment preconditions.

**No approval is granted by this summary.** P-04 remains NO-GO; P-05, P-06, and P-07 remain pending. This summary does not authorize code, tests, migrations, database access, bootstrap or Composer changes, deployment, provider execution, route exposure, or production-readiness claims. Stop after owner review; proceed only after decisions are recorded and separate authorization is granted.

