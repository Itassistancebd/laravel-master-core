# Phase 17 — Consolidated Owner Decision Register

**Project:** Laravel Master Core
**Historical baseline:** `phase17-owner-approval-matrix.md`
**Current consolidated status authority:** this register, including the owner-approved amendment below.
**Purpose:** Consolidate owner-approved policy and unresolved decisions for Phase 17.
**Boundary:** Approval of architecture or policy is not implementation, migration, configuration, deployment, or production-change authorization.

## 1. Approved owner decisions

| ID | Area | Approved decision | Boundary / evidence caveat |
|---|---|---|---|
| DA-01 | Deployment topology | Support both Single-node and Multi-node architectures depending on deployment requirements. | Target direction only; Multi-node support cannot be claimed before required acceptance tests pass. |
| DB-01 | Production database | MySQL 8+ is the selected production database target. | Run #5 technical evidence was accepted on 2026-11-25 for Oracle MySQL Community Server 8.4.13 with Laravel 12.x and PHP 8.3.37, 8.4.28, and 8.5.12 only. This does not establish unrestricted production support or untested engine behavior. |
| HS-01 | Hosting | Target both Shared Hosting/cPanel and VPS/Dedicated Server environments. | Neither hosting profile is certified by this decision. Capabilities and constraints must be tested and documented. |
| DB-02 | Multi-node database | All application nodes share one authoritative Central MySQL Database for plugin activation state, global generation, deployment coordination, and node-cache readiness records. | Each node has its own local cache and immutable release identity; readiness is verified independently. HA/failover is separately governed by P-01. |
| P-01 | Database HA and failover | **Hybrid:** first release uses one authoritative Primary MySQL database with backup capability. The future architecture remains prepared for Primary + Replica + Failover. | First-release replica provisioning, replication operations and automatic failover are not approved. Backup frequency/schedule, retention, RPO/RTO, restore-drill frequency/criteria, and failover procedures remain unresolved. No HA, replication or automatic failover implementation/test claim. |
| P-02 | Deployment lock provider and topology | **Central MySQL Row-based Lease Lock.** Use shared Central MySQL with DB-backed lock records and transactional row-level locking for the target single- and multi-node architecture. Ownership and fencing protect against stale/superseded operations. Redis is not mandatory. | Architectural direction only. Schema/indexes/migration, code, configuration, deployment are not authorized. DB outage fails closed for plugin execution/routes while Core remains available. |
| P-03 | Lease acquisition, renewal and recovery timing | Lease duration 120 seconds; renew every 30 seconds; Central MySQL server time; renewal verifies owner and fencing token; expired owner cannot renew; each new owner receives a strictly higher monotonic fence; bounded exponential backoff with jitter; loss of verified ownership stops the operation. | Policy/timing only. Expiry makes recovery eligible, not guaranteed within 120 seconds. Explicit recovery verifies previous process stopped and no deployment/cache build/promotion remains in flight; recovery increments fence. Exact retries/delays are implementation acceptance details. No implementation/test claim. |
| P04-01 | P-04 execution and loading boundary | **OWNER APPROVED — Option A: Metadata-only Plugin Architecture.** See Section 14. | Architecture decision only. Implementation is NOT IMPLEMENTED by this approval; P-04 remains NO-GO until full acceptance evidence exists. |
| P04-02 | P-04 provider metadata and trusted package classification | **OWNER APPROVED — Decisions A-G and individual package outcomes (formal recording 2026-12-02).** See Section 24. | Policy/classification approval only. No implementation, Composer/Vendor, signing, artifact creation, tests, activation or execution is authorized. P-04 remains NO-GO. |
| P04-ARCH-OWNER-006 | P-04 technical architecture T-01 through T-09 | **OWNER APPROVED — architecture resolutions recorded in Section 25.** | Architecture approval only. Implementation, tests, builds, signing, deployment, activation and execution remain unauthorized. P-04 remains NO-GO. |
| P-05 | Lifecycle audit contract | **APPROVED — D1-D5 (2026-11-28).** The exact event catalog, allowlisted metadata fields, actor types, transaction/audit atomicity, and access/immutability/retention safeguards are recorded in Section 12. | Policy approval only. Exact metadata types, numeric bounds and maximum string lengths remain implementation-design details. No lifecycle writer, schema, migration, Composer/Vendor operation, activation or execution is authorized. |

### Approval history amendment — P-01, P-02 and P-03

The Project Owner subsequently approved P-01, P-02 and P-03 in decision discussions after the original owner-matrix history was prepared. This register records those approvals as a traceable amendment and is authoritative for their **current consolidated status**. Provenance is the owner decision messages titled “Documentation Update — P-01 Database HA and Failover Policy,” “Documentation Update — P-02 Deployment Lock Provider and Topology,” “P-02 Approval Boundary Consistency Fix,” and “Documentation Update — P-03 Lease Acquisition, Renewal and Recovery Timing” in this project conversation. No approval dates are asserted because dated approval metadata was not supplied. P-02 and P-03 technical selections were delegated to the technical architect; P-01 is the owner's approved Hybrid policy.

The source `phase17-owner-approval-matrix.md` is preserved as the historical baseline and is not silently rewritten by this reconciliation. Its “Pending owner decisions” section contains P-01 through P-03 with APPROVED values despite the section heading; this register resolves that presentation ambiguity. For current status, use this register and its later owner amendment in Section 10. The historical matrix continues to show its earlier P-04 through P-07 statuses; current P-07 evidence acceptance is limited to the exact Run #5 matrix and does not establish broader support.

This amendment records approval of architecture/policy only. It does not approve operational details that remain pending, any proposed schema, implementation, or implementation authorization.

## 2. Pending owner decisions

| ID | Topic | Status | Required decision/evidence before dependent implementation |
|---|---|---|---|
| P-04 | P-04 implementation and acceptance evidence | **OPEN — architecture approved; implementation/acceptance pending** | Option A is approved in Section 14. Complete dependent technical design, implement only under separate authorization, and satisfy the full P-04 acceptance matrix before changing NO-GO. |
| P-05 | Lifecycle audit contract | **APPROVED — D1-D5; implementation design pending** | See Section 12. Exact field types, numeric bounds and maximum string lengths remain unresolved; implementation, schema and lifecycle-writer authorization remain separate. |
| P-06 | Required-node inventory, orchestration and first-release readiness policy | **APPROVED — D1-D8; runtime acceptance pending** | See Section 13. Policy decisions are approved; implementation-design details, implementation, hosting qualification, and runtime acceptance evidence remain outstanding. |
| P-07 | Database support test evidence | **APPROVED — exact Run #5 technical evidence accepted; broader support remains pending** | Accepted only for Oracle MySQL Community Server 8.4.13, Laravel 12.x, PHP 8.3.37/8.4.28/8.5.12, and the recorded 24/24 probes. No unrestricted production support or untested environment is certified. |

## 2.1 Status categories and implementation authorization

- **Approved architecture/policy:** DA-01, DB-01, HS-01, DB-02, P-01, P-02, P-03, P04-01 Option A, P-05 D1-D5 and P-06 D1-D8 as recorded above and in Sections 12-14.
- **Pending operational and implementation details:** P-01 backup/failover operating values; P-02/P-03 lease schema, code and implementation evidence (the lifecycle lock order is approved in §20); P-04; P-05 field-level implementation details; P-06 implementation design and runtime acceptance; and any P-07 support claim beyond the exact matrix accepted in Section 10.
- **Proposed implementation/schema:** designs in the consolidated architecture specification and roadmap. They are proposals only, including every table, field, key, index, constraint and migration.
- **Implementation authorization:** none is granted by these records. Each implementation stage requires separate explicit authorization after its prerequisites and acceptance criteria are reviewed.

## 3. Cross-cutting approved architectural conditions

- Every application node has its own local cache and immutable release identity.
- Node readiness is checked independently; one node's readiness cannot stand in for another's.
- If Central MySQL is unavailable, fail closed for third-party plugin execution and plugin routes while preserving Core availability.
- Multi-node support must not be claimed until deployment coordination, database concurrency, cache publication and all-node readiness pass acceptance tests.
- Newly discovered plugins default inactive; activation is host-owned, DB-authoritative desired state keyed by immutable plugin ID and bound to expected Composer package identity; global generation is monotonically increasing. These activation-state policies are recorded in the approved owner decision record; schema realization is not thereby approved.
- Safe mode `MASTER_CORE_PLUGIN_SAFE_MODE=1` prevents third-party provider execution.
- Discovery never executes providers; plugin packages do not enter Laravel's ordinary provider list. Stage 17.2 metadata guard remains complete and unchanged.
- Arbitrary PHP side effects cannot be guaranteed to roll back or be sandboxed.

## 4. P-01 approved direction and unresolved operations

First release: one authoritative Primary MySQL database and required backup capability. Future architecture: remain prepared for Primary + Replica + Failover. This does not approve first-release replicas, replication operations or automatic failover.

Still unresolved: backup frequency/scheduling; retention period; RPO/RTO targets; restore-drill frequency and acceptance criteria; failover automation and operational procedures. Design must avoid unnecessary choices that prevent a future transition, without claiming that HA/replication/failover is implemented or tested.

## 5. P-02 and P-03 implementation boundary

P-02 selects the Central MySQL row-based lease-lock approach; P-03 approves timing and ownership policy. Neither authorizes schema, indexes, migrations, application code, lock implementation, cache publication, deployment/configuration, or production DB changes. Cache publication remains subject to P-04 and evidence. Stale lease recovery must verify previous process termination and absence of in-flight deployment/cache build/promotion; expiry alone never permits automatic takeover. Every acquisition, renewal, release and recovery validates owner, operation ID and fence. Fencing is enforced at side-effect boundaries.

## 6. Consolidated pending implementation/evidence questions

These are not newly approved decisions. Resolve through the relevant P item and documented acceptance evidence:

1. Exact activation/registry/generation/lease/node/artifact schema, constraints, collations and migration approach.
2. Transactionally consistent activation snapshot semantics on each claimed DB engine.
3. Safe Laravel route/config cache-loading boundary and single-pointer publication protocol (P-04).
4. Implement and verify P-05 D1-D5 without exceeding the approved event/metadata/actor/transaction/access/retention contract; resolve exact field types, numeric bounds and maximum lengths during implementation design.
5. Required nodes, orchestrator, worker draining/restart and all-node barrier (P-06).
6. Any DB/runtime/framework support claim beyond the exact P-07 Run #5 matrix accepted in Section 10.
7. P-01 backup and operational recovery values listed above.
8. Implement and test the approved P-02/P-03 deployment lease policy and the canonical Runtime lifecycle lock order in §20; retry count/delays remain acceptance details.
9. Review and approve the proposed extension/refinement mapping from the earlier three-table proposal; neither schema proposal is approved for implementation.

## 7. Approval boundary

The decisions above approve architecture/policy only. They do not authorize schemas, migrations, implementation, configuration, deployment or production database changes. Stage 17.2 host provider-metadata guard is complete and must be preserved. P-04 remains NO-GO; P-05 D1-D5 policy is approved, while implementation details/authorization remain pending; P-06 D1-D8 policy is approved, while Runtime Acceptance remains pending. P-07 Run #5 technical evidence is accepted only for its stated matrix; this is not unrestricted production support. Proposed schemas and roadmaps in companion documents require review and separate implementation authorization. No plugin route or provider execution is authorized by documentation changes. No multi-node, HA, database portability, cache consistency or production readiness claim may be made without the required acceptance evidence.

## 8. Companion documents

- [Architecture specification](phase17-consolidated-architecture-specification.md)
- [Implementation roadmap](phase17-consolidated-implementation-roadmap.md)
- [Acceptance matrix](phase17-consolidated-acceptance-matrix.md)
- [Authoritative owner approval matrix](phase17-owner-approval-matrix.md)

## 9. Stage 17.2A owner decision worksheet — historical policy review; see Runtime DDL update in §19

**Status:** Historical owner decision worksheet recording the three decisions dated 2026-11-24. The later owner approvals OD-01 through OD-04 are recorded in Section 10, P-05 D1-D5 in §12, P-06 D1-D8 in §13, and Runtime DDL policy in §19. Historical pending wording in this worksheet is superseded only for those policy decisions. None authorizes implementation, migration creation/execution, database access/change, deployment, provider execution, or route exposure. P-04 remains NO-GO; P-05 implementation and P-06 Runtime Acceptance remain pending; P-07 is limited to the specified Run #5 matrix.

### 9.1 Stage 17.2A scope and schema

| Decision item | Proposed position for owner review | Status |
|---|---|---|
| Stage scope | Read-only activation snapshot foundation. No activation writer and no activation records are created in Stage 17.2A; all plugins remain inactive. Active lifecycle behavior cannot be fully validated until a later, separately authorized lifecycle stage. | APPROVED — 2026-11-24. Scope limitation only; no implementation is authorized. |
| Three-table conceptual mapping | Approve the conceptual responsibilities: `master_core_plugins` for immutable plugin identity and manifest binding; `master_core_plugin_runtime` for the global generation singleton; and `master_core_plugin_activations` for desired activation state. Exact schema and DDL are not approved. | APPROVED — 2026-11-24; conceptual mapping only. |
| Registry identity | Review immutable plugin ID to canonical Composer package binding, identity comparison/collation rules, manifest hash requirements, and compatibility metadata. | APPROVED_POLICY (2026-11-30); exact proposal review pending |
| Runtime singleton | Review singleton-row rules, initial generation `0`, proposed schema version `1`, and signed 64-bit generation storage/boundary representation. | APPROVED_POLICY (2026-11-30); exact proposal review pending |
| Activation rows | Review desired-state representation, no-row-means-inactive behavior, generation constraints, actor-reference treatment, and operation correlation. | APPROVED_POLICY (2026-11-30); exact proposal review pending |
| Full DDL contract | Review exact columns, types, nullability/defaults, keys, foreign keys, indexes, CHECK constraints, collation, timestamp and engine requirements before implementation authorization. | POLICY APPROVED; exact DDL proposal not yet accepted |

### 9.2 Snapshot integrity and rejection policy

| Decision item | Proposed position for owner review | Status |
|---|---|---|
| Snapshot consistency | Require the singleton generation and complete activation rows to be read from one verified, engine-specific consistent database snapshot. Exact transaction/isolation strategy and concurrency proof remain required. | POLICY APPROVED (2026-11-30); engine-specific contract/evidence pending |
| Corrupt or mismatched state | Reject the entire snapshot for corruption, unknown identities, invalid bindings, unsupported schema versions, or generation inconsistencies. Per-plugin rejection is not selected. Engine-specific snapshot consistency and transaction/isolation strategy remain pending. | APPROVED — 2026-11-24; policy only, implementation and engine-specific proof remain pending. |
| Generation invariant | Each activation-row generation is no greater than global generation; authorized state change updates affected rows and increments global generation atomically. | POLICY APPROVED (2026-11-30); exact bound/DDL and proof pending |
| Execution boundary | Provider execution and plugin routes remain blocked until P-04's loader/cache boundary and execution interlock are independently resolved and accepted. Snapshot validation or a generation recheck alone is not an execution interlock. | PENDING OWNER DECISION; P-04 remains NO-GO |

### 9.3 Database support and authority

| Decision item | Proposed position for owner review | Status |
|---|---|---|
| Production database target | Existing DB-01 decision remains MySQL 8+ as an architectural direction. Run #5 evidence is accepted only for MySQL 8.4.13 and the stated PHP/Laravel matrix; MySQL 8.0 is not a target, and unrestricted production support is not established. | Broader support claim remains pending under P-07 |
| P-07 CI qualification target | Oracle MySQL Community Server 8.4.13 LTS; Laravel 12.x; PHP 8.3.37, 8.4.28, and 8.5.12; PDO_MYSQL, with actual driver/mysqlnd details captured by CI. This is a CI qualification target only and does not establish production support. MySQL 8.0 is not a support target; PHP 8.2 is excluded from the forward production matrix; local MariaDB 10.11.16 remains development evidence only, not Oracle MySQL qualification. | APPROVED — 2026-11-24 as a CI qualification target only; OD-01 later accepted Run #5 evidence for the exact matrix; broader support remains unapproved. |\n| Preliminary isolated CI evidence authorization | Evidence-only work using a CI-managed ephemeral MySQL 8.4.13 service, unique disposable schema per job, job-scoped credentials, and strict server/host/schema/PDO identity preflight. Limited to CI workflow/harness and standalone probe fixtures for engine semantics, collation, constraints, transaction snapshots, row locks, concurrency, and fail-closed behavior. No product/runtime changes, project Plugin Runtime migration creation/execution, activation writer or lifecycle API, local XAMPP or standalone MySQL access/change, production/shared database access, deployment, provider execution, plugin route exposure, or production support claim is authorized. | APPROVED — 2026-11-24; isolated evidence-only scope. OD-01 later accepted Run #5 evidence for the exact matrix; broader support remains unapproved. |
| P-07 acceptance | Run #5 evidence accepted for the exact matrix in OD-01; any broader engine/version/production support claim requires separate evidence and decision. | APPROVED — 2026-11-25; exact matrix only |
| Database authority/placement | OD-04 approves one authoritative Central MySQL, shared by nodes, the explicit `plugin_runtime` connection with no default-connection fallback, and same Central database/schema as the initial placement default. Credentials/network boundary and any future replica use remain separately governed. | APPROVED — 2026-11-25; placement default only |

### 9.4 Dependencies and separate authorization gates

| Decision item | Required boundary | Status |
|---|---|---|
| P-04 — cache boundary and execution interlock | Remains NO-GO until stale-route bypass is closed and the production loader, guard, publication/readiness protocol, and execution interlock are demonstrated. | PENDING; NO-GO |
| P-05 — lifecycle audit and CLI actor attribution | D1-D5 policy approved in §12; implementation/schema authorization and acceptance remain separate. | APPROVED POLICY; IMPLEMENTATION PENDING |
| P-06 — required-node inventory and orchestration | D1-D8 policy approved in §13; first-release scope is single-node; Runtime Acceptance remains separate. | APPROVED POLICY; RUNTIME ACCEPTANCE PENDING |
| P-07 — database support qualification | Run #5 evidence is accepted for the exact matrix only; broader production support or other engines/versions are not accepted by that evidence. | APPROVED — exact matrix only; broader support pending |
| Full Stage 17.2A implementation authorization | Requires recorded schema/snapshot decisions, accepted P-07 support evidence, reviewed dependencies, and a separate explicit owner authorization naming permitted scope and environment. | NOT AUTHORIZED |
| Migration execution authorization | Separate from implementation authorization; requires exact approved DDL, environment/database identity preflight, verified backup and restore plan, deployment window, and approved recovery procedure. | NOT AUTHORIZED |
| Later activation lifecycle writer | Outside Stage 17.2A. Requires a separate stage, owner decision, P-05 operation/audit contract, and all applicable P-04/P-06/P-07 gates. | NOT AUTHORIZED |

### 9.5 Owner decision record

Record each decision explicitly. Do not infer approval from review, discussion, a prepared document, or a passing documentation check.

| Item | Owner decision (APPROVE / REVISE / DEFER) | Conditions or revision | Decision date |
|---|---|---|---|
| Stage 17.2A read-only scope and inactive-plugin limitation | APPROVE — 2026-11-24 | No activation writer or records in this stage; all plugins remain inactive. Active lifecycle behavior requires a later separately authorized stage. | 2026-11-24 |
| Three-table conceptual responsibilities and mapping | APPROVE — 2026-11-24 | Conceptual mapping only: immutable identity/manifest registry, global generation singleton, and desired activation state. Exact columns and DDL remain pending. | 2026-11-24 |
| Runtime DDL schema-policy principles | APPROVE_POLICY — 2026-11-30 | Preserve the approved conceptual three-table activation mapping and ten-table responsibilities; canonical binding; deterministic generation; whole-snapshot rejection; same-transaction state/audit; fail closed on unsupported semantics; no automatic plugin migrations or plugin code execution. Policy only; exact DDL, migration, DB access, implementation and runtime acceptance not authorized. | 2026-11-30 |
| Full DDL contract and identity/collation rules | POLICY APPROVED — 2026-11-30 | Exact proposal is in `phase17-runtime-ddl-contract-proposal.md`; exact columns, keys, collations and engine-specific proof remain for contract review/acceptance. | 2026-11-30 |
| Snapshot consistency strategy | POLICY APPROVED — 2026-11-30 | Whole snapshot must be consistent and rejected as a whole; specific isolation/locking mechanics remain proposal and require engine-specific evidence. | 2026-11-30 |
| Whole-snapshot rejection policy or evidence-backed alternative | APPROVE — 2026-11-24; reaffirmed by 2026-11-30 DDL policy | Whole-snapshot rejection selected; per-plugin rejection not selected. Engine-specific implementation proof remains pending. | 2026-11-30 |
| Generation invariant and schema-version contract | POLICY APPROVED — 2026-11-30 | Monotonic global generation and deterministic schema version; exact width, overflow ceiling and DDL checks remain proposal review items. | 2026-11-30 |
| P-07 CI qualification target | APPROVE — 2026-11-24 | Oracle MySQL Community Server 8.4.13 LTS; Laravel 12.x; PHP 8.3.37, 8.4.28, and 8.5.12; PDO_MYSQL with actual driver/mysqlnd details captured by CI. CI qualification target only; not production support. MySQL 8.0 not a support target; PHP 8.2 excluded from forward production matrix; MariaDB 10.11.16 is development evidence only. | 2026-11-24 |
| Preliminary isolated CI evidence authorization | APPROVE — 2026-11-24 | Ephemeral MySQL 8.4.13, unique disposable job schema, job-scoped credentials, and strict identity preflight; CI workflow/harness and standalone probes only. No product/runtime changes, project migration, local/shared/production DB, deployment, provider execution, route exposure, or production support claim. | 2026-11-24 |
| Database/schema placement details | — | — | — |
| P-04/P-05/P-06 dependency acceptance and later-stage boundaries | — | Does not override existing NO-GO/pending statuses without evidence and explicit decision | — |
| Full Stage 17.2A implementation authorization | — | Separate explicit authorization required | — |
| Migration execution authorization | — | Separate explicit authorization and backup/restore preconditions required | — |

**Decision boundary:** The three Stage 17.2A decisions do not approve the full DDL contract or snapshot transaction/isolation implementation. OD-01 accepts Run #5 technical evidence for its exact matrix only; it does not establish unrestricted production support. OD-02 approves conceptual table responsibilities and stage mapping only. OD-03 approves a migration policy only. OD-04 approves Central MySQL authority, explicit connection naming/no fallback, and same-schema initial placement only. P-04 remains NO-GO; P-05 and P-06 remain pending; full Stage 17.2A implementation and migration execution remain not authorized. No product/runtime changes, project migration creation/execution, local/shared/production database access/change, deployment, provider execution, or plugin route exposure is authorized.

## 10. Owner approval amendment — OD-01 through OD-04

**Owner approval date:** 2026-11-25. These decisions were explicitly approved by the Project Owner. They amend current decision status only within the exact boundaries below. They do not modify historical decisions or authorize implementation, schema changes, migration execution, deployment, provider execution, plugin route exposure, or production changes.

### 10.1 OD-01 — P-07 Run #5 technical evidence acceptance

| Decision | Approved scope | Boundary |
|---|---|---|
| OD-01 | Accept P-07 technical qualification evidence for Oracle MySQL Community Server 8.4.13, Laravel 12.x, PHP 8.3.37, PHP 8.4.28, and PHP 8.5.12; 24/24 database probes passed. Evidence: commit `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`, GitHub Actions Run `45508670899`. | Matrix-specific evidence acceptance only. It does not grant unrestricted production support, certify untested environments, or authorize implementation or deployment. |

### 10.2 OD-02 — Ten Runtime table preservation and stage mapping

| Table | Approved conceptual responsibility/stage | Conditions |
|---|---|---|
| `master_core_plugins` | Initial Stage 17.2A plugin registry. | Conceptual responsibility approved; exact DDL proposal remains unaccepted. |
| `master_core_plugin_runtime` | Initial Stage 17.2A runtime generation/schema state. | Conceptual responsibility approved; exact DDL proposal remains unaccepted. |
| `master_core_plugin_activations` | Initial Stage 17.2A read-only activation snapshot. | No activation writer or records; exact DDL proposal remains unaccepted. |
| `master_core_plugin_operations` | Later lifecycle operation history and coordination. | Subject to P-05 audit design. |
| `master_core_plugin_deployment_lease` | Later deployment lease and fencing. | Subject to P-02/P-03/P-06 design and authorization. |
| `master_core_plugin_releases` | Later release management. | Exact design and authorization pending. |
| `master_core_plugin_artifact_sets` | Later artifact publication and verification. | Subject to P-04 and separate authorization. |
| `master_core_plugin_node_caches` | Later node cache/readiness. | Subject to P-06 and separate authorization. |
| `master_core_plugin_contributions` | Later contribution contract. | Subject to P-04 and separate authorization. |
| `master_core_plugin_handlers` | Later handler registry. | Subject to approved contribution/handler architecture and separate authorization. |

All ten existing tables must be preserved. OD-02 approves their conceptual responsibility and stage mapping only; it does not approve exact DDL, columns, keys, indexes, constraints, collation, or migration creation/modification/execution. Stage 17.2A remains read-only: no writer and no activation records.

### 10.3 OD-03 — Plugin database migration policy

| Decision | Approved policy | Boundary |
|---|---|---|
| OD-03 | Plugin database migrations will not execute automatically during activation. Use a deployment-controlled migration process with explicit operator approval, backup/recovery preflight, versioned migration tracking, and defined failure/recovery handling. | Policy approval only. It does not authorize migration code, modification of existing DDL, migration execution, or production database changes. Each execution requires its applicable separate deployment/migration authorization. |

### 10.4 OD-04 — Central MySQL connection policy

| Decision | Approved policy | Boundary |
|---|---|---|
| OD-04 | Use one authoritative Central MySQL shared by application nodes; use an explicit Laravel connection named `plugin_runtime`; do not silently fall back to Laravel’s default connection; use the same Central MySQL database/schema as the initial placement default. | A separate schema/database proposal requires explanation of security, transaction, privilege, and operational implications and separate approval. This decision is not permission to change configuration, create schema, run migrations, or deploy. |

Central MySQL unavailability continues to fail closed for plugin execution. Core availability remains an acceptance requirement. This connection policy does not authorize implementation or migration execution.

### 10.5 Status after OD-01 through OD-04

- P-07 technical evidence: **accepted by owner for the exact Run #5 matrix only**; unrestricted production support remains **not approved**.
- P-04: **NO-GO**.
- P-05 D1-D5 policy: **APPROVED**; implementation and acceptance remain pending.
- P-06 D1-D8 policy: **APPROVED**; Runtime Acceptance remains pending.
- Runtime DDL policy: **APPROVED_POLICY** as of 2026-11-30; exact DDL remains a proposal pending review/acceptance.
- Full Stage 17.2A implementation: **NOT AUTHORIZED**.
- Migration execution: **NOT AUTHORIZED**.
- Activation writer/records, provider execution, plugin route exposure, lifecycle API/UI, and production deployment: **NOT AUTHORIZED**.

## 11. Owner approval amendment — OD-05 through OD-09 publication governance

**Owner decision date:** 2026-11-28. The Project Owner explicitly approved OD-05 through OD-09 with the exact scope and conditions recorded below. This amendment is limited to Part 17.3A publication governance; it does not revise historical decisions or authorize implementation.

### 11.1 OD-05 — Publication persistence schema

| Decision | Approved scope | Boundary |
|---|---|---|
| OD-05 | Approve exactly two additive tables, `master_core_plugin_publication_submissions` and `master_core_plugin_publication_decisions`, on explicit `plugin_runtime`. Preserve all ten existing Runtime tables. Bind each submission to exact package identity, version, content SHA-256, manifest SHA-256, publisher ID and key ID. Preserve append-only decision history. No existing-table redesign or additional publication tables. | Architecture/schema decision only. No product implementation, migration-file creation, DB access, migration execution, or deployment is authorized. |

### 11.2 OD-06 — Publication audit atomicity and event subset

| Decision | Approved scope | Boundary |
|---|---|---|
| OD-06 | Use the existing Core Audit Logs table. Publication state, decision history and audit event must use the same `plugin_runtime` Laravel connection and exact same PDO transaction. Preserve existing AuditLogger behavior for other consumers. Retain these events indefinitely and exclude them from general purge: `plugin.publication.submitted`, `plugin.publication.review_started`, `plugin.publication.approved`, `plugin.publication.rejected`, `plugin.publication.revoked`. | Conditional on future proof that Audit Logs and Runtime tables resolve to the same physical schema and exact PDO transaction. If not proven, STOP; do not fall back to default connection or use an outbox absent a new owner decision. Narrow source capability, catalog and purge changes require separate implementation authorization. This does not resolve P-05 generally. |

### 11.3 OD-07 — Submit-only workflow and history

| Decision | Approved policy | Boundary |
|---|---|---|
| OD-07 | No drafts; create submission directly in `submitted`. Allowed transitions: `submitted → under_review`; `under_review → approved` or `rejected`; `approved → revoked`. Rejected/revoked are terminal. Changed package requires new submission. Submission/review/approval/rejection/revocation decisions are append-only. Use request-ID idempotency and row-version concurrency protection. Submitter cannot approve own submission, including Core Super Admin. Rejection/revocation require a reason. Retain decisions indefinitely. Revocation blocks new installation eligibility checks after transaction commit; an installation admitted before revocation may finish its bounded data-only filesystem operation. Do not claim immediate in-flight cancellation. | Workflow policy only; no workflow source, API/UI, RBAC grant, migration, or installation-gate implementation is authorized. |

### 11.4 OD-08 — Publisher identity and trust separation

| Decision | Approved policy | Boundary |
|---|---|---|
| OD-08 | Use signed `signature.json` sidecar publisher ID and key ID as current identity source. No publisher directory or public-key table. No production public keys or trust configuration. Signature validity, publisher trust and publication approval remain independent. Keep production publisher trust store unavailable by default. Defer manifest publisher claims and display names until separately approved. | Identity/trust-separation policy only; no trust configuration, key creation, or source implementation is authorized. |

### 11.5 OD-09 — Migration and rollback policy

| Decision | Approved policy | Boundary |
|---|---|---|
| OD-09 | Future schema change is one additive, versioned migration for the two approved tables; do not alter existing Runtime tables or Audit Logs schema. Rollback only if both new tables and related publication audit evidence are empty. Once evidence exists, preserve data and recover forward. Require verified backup, restore rehearsal, exact target identification and forward-recovery plan. Qualify only against Oracle MySQL 8.4.13 within the exact P-07 accepted scope; MariaDB qualification is not inferred. | Architecture policy only. Does not authorize migration-source creation, DB access, migration execution, rollback, or deployment. Migration execution requires a separate environment-specific authorization. |

### 11.6 Status after OD-05 through OD-09

- OD-05: **APPROVED** — exact two-table architecture only.
- OD-06: **APPROVED, CONDITIONAL ON SAME-SCHEMA / SAME-PDO-TRANSACTION PROOF** — otherwise stop; no default-connection fallback or outbox substitution.
- OD-07: **APPROVED** — submit-only workflow and indefinite append-only history.
- OD-08: **APPROVED** — sidecar identity with trust kept independent and unavailable by default.
- OD-09: **APPROVED AS ARCHITECTURE POLICY ONLY** — implementation, migration source, DB access/execution remain separately unauthorized.
- At the time of this amendment, P-04 was **NO-GO**; P-05/P-06 were **PENDING**; P-07 was accepted only for its exact recorded matrix. The later P-05 status is recorded in Section 12.
- Plugin activation and execution remain **NOT AUTHORIZED**.

## 12. Owner approval amendment — P-05 D1-D5 lifecycle audit contract

**Decision date:** 2026-11-28  
**Authority:** Project Owner, as explicitly supplied in the Part 17 P-05 Consolidated Owner Decision Record request.  
**Status:** **D1-D5 APPROVED at the owner-decision/policy level.** This amendment supersedes earlier P-05 pending statuses. It does not change P-04, P-06, or P-07 status and grants no implementation or operational authorization.

### 12.1 P-05 D1 — Lifecycle Audit Event Catalog

Approve exactly these nine event identifiers:

- `plugin.install`
- `plugin.activation`
- `plugin.deactivation`
- `plugin.upgrade`
- `plugin.rollback`
- `plugin.uninstall`
- `plugin.recovery.requested`
- `plugin.recovery.completed`
- `plugin.recovery.failed`

No additional lifecycle event identifier may be introduced without separate owner approval.

### 12.2 P-05 D2 — Allowlisted Metadata Contract

Approved metadata fields:

- `plugin_id`
- `composer_package`
- `operation_id`
- `release_id` (optional)
- `actor_type`
- `actor_id`
- `expected_generation`
- `observed_generation`
- `fence` (optional)
- `result` (`success`, `failed`, `rejected`)
- `reason_code`

Unknown fields must be rejected. Credentials, tokens, raw request bodies, raw manifest content, stack traces, and arbitrary exception messages must not be recorded. Reason codes must be predefined; fields must be bounded and validated. Exact field types, numeric bounds, and maximum string lengths remain to be specified during implementation design and are not owner-approved by this decision.

### 12.3 P-05 D3 — Actor Identity

Approve exactly these actor types:

- `web_user`: authenticated Laravel user identity.
- `cli_operator`: separately authenticated and authorized CLI Operator identity.
- `system`: explicitly approved automated Core operation.

CLI operations must never be silently attributed to `system`. Missing CLI Operator identity must fail closed for privileged lifecycle operations. An arbitrary `--actor-id` must not be trusted without independent verification. Actor attribution must be preserved for each operation.

### 12.4 P-05 D4 — Transaction and Audit Atomicity

Lifecycle state change and its success audit event must commit in the same transaction, using the same physical database/schema and transaction-capable connection. If atomicity cannot be established, the operation must not be reported as successful. There is no silent fallback to the default connection. An outbox or reconciliation alternative requires separate owner approval.

After operation rollback, attempt a sanitized failure event in a separate bounded transaction. If failure auditing also fails, expose that audit failure and do not claim the event was recorded. Ambiguous outcomes require fail-closed handling and reconciliation.

### 12.5 P-05 D5 — Audit Access, Immutability and Retention

Audit read access is restricted to authorized Core Super Admin users or users with the dedicated audit permission. Plugin code and ordinary administrators must not receive direct audit-write access. Recorded audit events are immutable; plugin lifecycle operations must not delete audit history. Audit export requires separate authorization, and every export must itself be audited. Uninstallation must preserve historical audit events. No automatic audit deletion is allowed until an explicit retention period and policy are approved.

### 12.6 P-05 implementation boundary after D1-D5

- Owner policy is approved, but exact metadata field types, numeric bounds and maximum string lengths remain unresolved implementation-design details.
- The existing general Audit Logs retention setting remains host-configurable; no lifecycle-specific purge implementation is authorized here.
- No PHP/source implementation, operation/audit schema, migration, Composer operation, Vendor synchronization, database access, deployment, plugin activation, or execution is authorized by this amendment.
- P-04 remains **NO-GO**; P-06 policy is **APPROVED — D1-D8**, with runtime acceptance pending; P-07 remains accepted only for the exact Run #5 matrix. Separate implementation and operational approvals remain required.

## 13. Owner approval amendment — P-06 D1-D8 deployment and readiness policy

The Project Owner explicitly approved the following P-06 policy decisions. This amendment records policy only. It does not approve implementation, schema or migration changes, deployment, plugin activation/execution, or runtime acceptance.

### 13.1 P-06 D1 — Supported Deployment Scope

- First Production Release uses a **Single-node deployment profile**.
- Multi-node production support is outside first-release acceptance and requires separate future acceptance.

### 13.2 P-06 D2 — Node Identity and Registration

- Use **Operator-controlled Static Node Registration**; each deployment has a stable, unique node identity.
- Only an authorized Operator may provision and register node identity. Unknown or duplicate identities fail readiness. Replacement requires an authorized registration procedure.
- Ephemeral or automatically changing identities are outside first-release scope.
- Exact authentication credentials and rotation mechanics remain implementation-design details.

### 13.3 P-06 D3 — Deployment Orchestration

- Use **External Operator-controlled Orchestration**, coordinated by CI/CD or an authorized Operator-controlled CLI. Laravel Core is not the deployment coordinator in the first release.
- Any lease/fencing use follows approved P-02/P-03 policies.
- Timeout or failure must never trigger automatic plugin activation.

### 13.4 P-06 D4 — Worker Population and Lifecycle

- First-release population: Laravel Web Application; Database Queue Workers when used; Laravel Scheduler when required by Core tasks; and the Operator-controlled deployment CLI. External or ephemeral workers are unsupported in the first release.
- Deployment stops admission of new background work, allows in-flight jobs a bounded completion period, fails closed if draining cannot be safely completed, and verifies worker and applicable scheduler restart and health.
- Delayed/retry job handling is left to implementation design.

### 13.5 P-06 D5 — Node Readiness and Health Requirements

All mandatory checks must pass before a node is READY: registered/authenticated identity; expected release identity and plugin-state generation; required artifact digest integrity; configuration schema/digest verification; authoritative Central MySQL connectivity; route artifact verification; local cache consistency; required worker health; scheduler health when applicable; and Core health. Readiness evidence identifies node, release, generation, verification time, and individual check results. Stale, missing, or failed mandatory checks produce NOT_READY. Exact freshness duration, digest format, and health-check timeouts remain implementation-design details.

### 13.6 P-06 D6 — Availability and Deployment Barrier

- Enforce a strict single-node readiness barrier. Plugin lifecycle operations are controlled during deployment; new plugin activation and execution are not admitted during the protected deployment interval.
- A new release is not READY until all mandatory checks pass. Any failed or missing required check blocks the barrier; no partial-node success or node exclusion is permitted.
- Preserve Core availability where safe. Plugin routes and execution fail closed when runtime consistency cannot be established.
- The previous release may serve plugin runtime only while its artifacts, configuration, and generation remain authoritative and consistent.

### 13.7 P-06 D7 — Abort, Recovery, and Ambiguous Outcomes

- Recovery is fail-closed and requires Operator authorization. Abort before deployment when preconditions fail; reject invalid artifacts/configuration; stop deployment if worker draining fails; fail closed on database unavailability.
- After a crash, verify authoritative state before resuming. Never guess an ambiguous commit outcome; require reconciliation. Prevent duplicate lifecycle actions on repeated operations.
- Rollback requires a verified previous release with consistent artifacts and configuration. Recovery must not automatically activate or execute plugins. Record recovery attempts/outcomes according to P-05 policy.

### 13.8 P-06 D8 — Hosting Profile and Acceptance Evidence

- First-release target is a **cPanel-compatible Single-node Production Profile**. cPanel use alone does not qualify an environment.
- Target qualification must demonstrate compatible PHP CLI/extensions, supported MySQL connectivity, Operator-controlled deployment/recovery access, required Cron/Scheduler support, management of required queue workers/process lifecycle, and release/config/cache integrity verification.
- Required evidence includes actual-host compatibility; static node registration/authentication; successful Operator-controlled deployment; release/artifact integrity; database connectivity/failure handling; complete readiness; worker drain/restart/health; barrier behavior; abort/recovery/rollback; P-05-compliant lifecycle audit; and resolution/evidence for relevant P-04 security blockers. Mock/fixture tests alone do not establish production acceptance.

### 13.9 P-06 implementation and acceptance boundary

- P-06 D1-D8 are approved owner policy. Runtime acceptance remains **PENDING / BLOCKED** until implementation and required target-environment evidence pass review.
- Authentication/rotation specifics, delayed/retry job handling, freshness duration, digest format, health-check timeouts, and other unspecified mechanics remain implementation-design details; no values are inferred here.
- P-04 remains **NO-GO**. P-05 D1-D5 remain approved policy with implementation separate. P-07 remains limited to the exact accepted Run #5 matrix. Plugin activation/execution remain disabled; multi-node support remains outside first-release scope and requires separate future acceptance.

## 14. P04-01 owner decision — Option A: Metadata-only Plugin Architecture

**Decision ID:** P04-01  
**Selected option:** Option A — Metadata-only Plugin Architecture  
**Decision status:** **OWNER APPROVED**  
**Scope:** P-04 execution and loading boundary  
**Implementation status:** **NOT IMPLEMENTED by this approval**  
**P-04 gate:** **NO-GO until full acceptance evidence exists**

The Project Owner explicitly approved the following architecture:

1. Third-party plugins must not load or execute PHP code inside the Laravel Master Core Host process.
2. Plugin packages must remain outside the Host Composer dependency and autoload graph.
3. Plugin discovery and validation remain metadata-only.
4. Plugins may provide canonical `plugin.json` and approved data assets.
5. Plugin-defined providers, PHP callbacks, event listeners, scheduler callbacks, PHP routes, and serialized executable jobs are prohibited.
6. Plugin capabilities must use validated declarative metadata and fixed Core-owned handlers.
7. No automatic plugin migrations are permitted.
8. Publisher signature validity, publisher trust, and activation authorization remain separate decisions.
9. Unknown or untrusted publishers and unsupported capabilities fail closed.
10. Plugin activation and execution remain disabled while P-04 is NO-GO.

Any prior in-process PHP plugin execution proposal is **SUPERSEDED wherever it conflicts with P04-01**, including the trusted Composer-installed PHP plugin model and provider callback lifecycle described by the earlier lifecycle plan. That plan may be used only for unaffected historical or shared requirements; it does not authorize executable third-party plugins.

This decision resolves the architecture choice only. It does not authorize source changes, Composer changes, Vendor synchronization, tests, activation, execution, deployment, database operations, or migration work. The next roadmap task must design pre-bootstrap enforcement and the metadata-only package boundary; implementation requires separate authorization. P-04 remains NO-GO until all applicable negative tests, runtime evidence, and acceptance review are complete.

## 15. Part 17-A Operator Authority Contract — 2026-11-29

**Decision status: OWNER APPROVED.** The six approved authority decisions are recorded in the [P04-02B-R4 owner authority decision addendum](phase17-plugin-security-execution-architecture.md#p04-02b-r4-owner-authority-decision-addendum--2026-11-29): (1) role-based authority with logically separate responsibilities and no named assignments; (2) protected operator-controlled Trust Set outside the release, runtime read-only, integrity checked over an independent protected channel, with no manifest-selected key path; (3) release signing separate from runtime and private keys excluded from repository/runtime; (4) operator-controlled rotation with pretrusted new keys, bounded overlap, revocation, and fail-closed rejection; (5) separate deployment/runtime identities, with actual identities and permissions awaiting host evidence; and (6) cPanel qualification/provider contact deferred to the approved Hosting phase while local XAMPP/CI work continues.

These approvals satisfy only the policy-decision portion of R1-03's operator/hosting design-evidence prerequisite. They do not implement or accept R1-03, establish production key data or identities, or close host-evidence requirements. Cryptographic signature validity, trust-anchor integrity, signer identity, publisher trust, release authorization, and plugin activation/execution authorization remain separate. A release signature grants no plugin activation or execution authority. P-04 remains **NO-GO**; activation/execution remain **DISABLED**.

## 16. OD-P04-COMPOSER-01 — Production Composer Policy

**Decision ID:** OD-P04-COMPOSER-01  
**Decision status:** **OWNER APPROVED**  
**Policy:** **DENY ALL — NO EXCEPTIONS**

The Project Owner approved the following production release policy:

1. Production release artifacts contain no Composer scripts.
2. Production release artifacts have no enabled Composer plugins.
3. Production release artifacts cannot trigger plugin-defined autoload execution.
4. No build-script or Composer-plugin exceptions are permitted.
5. Any violation fails closed before application autoload.
6. Development Composer workflows remain unchanged.

This decision authorizes the deny-all policy and its bounded production-artifact enforcement. It does not authorize edits to root `composer.json` or `composer.lock`, Composer execution, package installation, Vendor synchronization, database/migration operations, production signing/Trust Set changes, deployment, or release switching. Development manifests may retain their local scripts and developer-tool configuration; they are not compliant production release manifests. A production artifact must contain a separately prepared manifest conforming to the deny-all policy. No production build transformation, release signing, or production acceptance is established by this decision. P-04 remains **NO-GO** until complete independent acceptance evidence exists; plugin activation/execution remain disabled.

### 16.1 Read-only production profile follow-up — owner clarification pending

The 2026-11-30 read-only profile assessment in `phase17-production-build-profile.md` preserves OD-P04-COMPOSER-01 unchanged. It found 24 installed dependency `composer.json` files with non-empty `scripts` sections (20 in the lock `packages` partition and 4 in `packages-dev`), while the current root manifest also has script events and two enabled `allow-plugins` entries. Those dependency script declarations were not executed. The existing production verifier checks the candidate root Composer policy but does not establish absence of script declarations across every vendored package manifest.

OD-P04-COMPOSER-01 remains artifact-wide DENY ALL — NO EXCEPTIONS. No root-script-only interpretation, vendored-script exemption, plugin exception, or plugin-autoload exception is approved. The current evidence finds 24 installed dependency manifests with nonempty `scripts` sections, in addition to root script events. The pending implementation clarification is limited to the compliant enforcement/evidence path that can meet the unchanged literal rule without silently editing package manifests or Vendor. Until an owner-approved compliant path and direct artifact evidence exist, fail closed. Production package selection/mode and matching manifest/lock also remain undecided.

The same assessment found a dependency-graph verification gap relevant to the already approved P04-02C scope: the workspace Plugin Runtime manifest requires Audit Logs, but the current lock and installed Runtime metadata omit that edge. The root separately requires Audit Logs, so package presence does not repair the metadata inconsistency. The verifier compares installed/locked package identity, version and type sets, but does not establish requirement-edge/constraint closure or source-to-lock consistency. Current generated PSR-4 maps also contain root/Core test namespaces and Project Generator mappings from the `dev:true` tree. These are engineering evidence gaps for P04-02C, not new policy decisions; no implementation or build operation was authorized or performed in this assessment.

No application-level release assembler or full application source/export allowlist was found. `prepareProductionArtifact()` copies supported files outside its explicit exclusions and does not apply nested package `.gitattributes`; a raw monorepo copy can therefore retain nested Core development/test content. This is documented as an implementation gap, not a new exclusion decision.

## 17. Pending Production Build Profile decisions — 2026-11-30

The following six entries were approved by the project owner on 2026-11-30, limited to the exact decisions stated below. They do not amend OD-P04-COMPOSER-01, any other approved Part 17 decision, or the R4 sequence, and do not authorize protected implementation or operations except as explicitly stated. Evidence baseline is maintained in [Production Build Profile](phase17-production-build-profile.md) and [Production Build Profile Owner Decision Package](phase17-production-build-owner-decision-package.md).

### 17.1 OD-P04-BUILD-01 — Production package selection

**Decision ID:** OD-P04-BUILD-01  
**Status:** **OWNER APPROVED — 2026-11-30**

- **Owner-approved decision:** Retain `laravel/tinker` in the production package set while it remains a root production requirement. Any later change requires explicit owner approval and verification of the resulting production dependency graph.
- **Current evidence:** Root `require` includes Core/Runtime packages, Laravel Framework, and `laravel/tinker ^2.10.1`. The lock has 111 `packages` and 36 `packages-dev`; installed identities/versions match all 147 lock entries, but this is `dev:true` snapshot evidence only. See the Production Build Profile for package details.
- **Alternatives and risks:** Keep it (may ship developer-console functionality); reclassify to development-only (may remove runtime dependency or invalidate lock if closure is not rebuilt); exclude it from a separate production graph (requires direct evidence that no production path requires it). No silent package removal is permitted.
- **Dependencies/consequences:** This decision controls the lock subset, installed set, vendor contents, and generated loaders; Runtime source-to-lock edge mismatch must also be resolved.
- **Separate authorization:** Any Composer execution, root Composer edit, production manifest/lock creation, or Vendor generation requires separate authorization.

### 17.2 OD-P04-BUILD-02 — Production Composer installation mode

**Decision ID:** OD-P04-BUILD-02  
**Status:** **OWNER APPROVED — 2026-11-30**

- **Owner-approved decision:** Adopt `--no-dev` as the proposed production installation mode, subject to verification of the approved package selection, installed package set, dependency graph, and generated Composer loader metadata.
- **Current evidence:** Installed metadata is `dev:true`, includes all 36 `packages-dev` entries, and generated PSR-4 metadata includes test and Project Generator paths. No non-dev installation or production loader set exists.
- **Dependencies/consequences:** Depends on OD-P04-BUILD-01 and a coherent production manifest/lock. Mode affects package selection and autoload maps. `--no-scripts`/`--no-plugins` do not remove forbidden metadata.
- **Separate authorization:** This approval does not authorize Composer execution or Vendor generation.

### 17.3 OD-P04-BUILD-03 — Production manifest and lock strategy

**Decision ID:** OD-P04-BUILD-03  
**Status:** **OWNER APPROVED — 2026-11-30**

- **Owner-approved decision:** Use separate production Composer manifest and matching lock files to preserve the existing development workflow and maintain a coherent production dependency graph.
- **Current evidence:** Root development manifest has eight script-event sections and two enabled plugin grants; its lock reflects that manifest. Runtime source requires Audit Logs while lock/installed Runtime metadata omit the edge.
- **Dependencies/consequences:** Requires approved package/mode choices and verified source-to-lock graph consistency.
- **Separate authorization:** This approval does not authorize creating or modifying manifest/lock files or running Composer.

### 17.4 OD-P04-BUILD-04 — Dependency closure and generated loader verification

**Decision ID:** OD-P04-BUILD-04  
**Status:** **OWNER APPROVED — 2026-11-30**

- **Owner-approved decision:** Require fail-closed dependency constraint closure verification and generated Composer loader verification against the same approved production candidate graph and installation mode. Any mismatch or unverifiable condition blocks candidate acceptance.
- **Current evidence:** The verifier does not establish root/transitive requirement closure, constraint satisfaction, or source-to-lock edge equality; Runtime/Audit Logs is a concrete mismatch. Existing loader evidence includes development paths and is not semantically bound to an approved production graph.
- **Dependencies/consequences:** Requires approved package/mode/manifest-lock inputs and complete candidate evidence; policy approval alone does not establish P04-02C acceptance.
- **Separate authorization:** Implementation and tests require separate authorization.

### 17.5 OD-P04-BUILD-05 — Application source allowlist and artifact assembler

**Decision ID:** OD-P04-BUILD-05  
**Status:** **OWNER APPROVED — 2026-11-30**

- **Owner-approved decision:** Use a reviewed application source allowlist and a dedicated production application artifact assembler. Verify required and forbidden paths in the assembled candidate.
- **Current evidence:** No application-level assembler or full source allowlist was found. The preparation helper does not apply nested package export rules; a raw monorepo copy may retain Core tests/development files.
- **Dependencies/consequences:** Requires the approved package/graph decisions and candidate artifact checks. This approves the documented design direction only, not unrestricted implementation or deployment.
- **Separate authorization:** Implementation and candidate construction require separate authorization.

### 17.6 OD-P04-BUILD-06 — Build-profile revision and source-revision binding

**Decision ID:** OD-P04-BUILD-06  
**Status:** **OWNER APPROVED — 2026-11-30**

- **Owner-approved decision:** Use immutable build-profile and source-revision identities. Record and bind the applicable manifest, lock, environment, and artifact digests as production provenance evidence.
- **Current evidence:** Schema-v2 includes `source_revision`, but the helper accepts null; no production profile revision, candidate manifest, production signature, or reproducibility result exists.
- **Dependencies/consequences:** Requires controlled profile/schema/verifier and authorized build workflow; provenance is additional to inventory and graph evidence.
- **Separate authorization:** Schema/verifier changes, production build, production key use, and Trust Set operations remain separately authorized.

These six approvals and the pending OD-P04-COMPOSER-01 enforcement-evidence clarification do not alter the approved R4 order. They establish policy/design direction only; production candidate acceptance and all separately protected operations remain subject to their stated evidence and authorizations.

## 18. Isolated dependency verifier — owner decisions recorded — 2026-11-30

The [Isolated Composer Dependency Verifier Owner Decision Package](phase17-isolated-dependency-verifier-owner-decision-package.md) presents the Option C design and the owner's explicit decisions dated 2026-11-30. OD-P04-VERIFIER-01 and OD-P04-VERIFIER-03 are **OWNER APPROVED** within their exact recorded design scopes; OD-P04-VERIFIER-02 and OD-P04-VERIFIER-04 are **DEFERRED**. No decision authorizes implementation or protected operations. OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS**, with no verifier-dependency exemption; OD-P04-BUILD-01 through OD-P04-BUILD-06 and the approved R4 sequence are unchanged.

### 18.1 OD-P04-VERIFIER-01 — Isolated verifier architecture and trust boundary

**Decision ID:** OD-P04-VERIFIER-01  
**Status:** **OWNER APPROVED — 2026-11-30**

- **Question:** Approve a separately governed, isolated verifier outside the production application artifact, running only reviewed verifier code and a pinned constraint parser against an immutable candidate, without Composer CLI, application autoload, scripts, plugins, or arbitrary package-code execution?
- **Recommendation:** Approve the proposed boundary only with explicit policy for the verifier tool artifact/environment and independent review.
- **Evidence/risk:** The existing Runtime parser is incomplete; a parser library still executes third-party code and cannot alone prove graph closure. External opaque results introduce provenance risk.
- **Alternatives:** First-party complete evaluator, separately trusted external service, or no automated closure claim.
- **Dependencies/authorization:** Owner decision, source review, isolation model, compatibility target, and separate implementation/test authorization. No CI or deployment authority is included.
- **Owner-approved scope:** A separately governed dependency verifier outside the production application artifact, running reviewed verifier code and a pinned parser against immutable candidate inputs. It must not run Composer CLI, load application autoloaders, execute Composer scripts or plugins, or execute arbitrary discovered package code. The architecture requires an explicit verifier artifact/tool-environment policy, constrained input/output boundary, independent review, complete dependency graph evaluation around the Semver parser, and deterministic results.
- **Authorization limit:** Architecture approval only. Verifier source implementation, package provisioning, parser installation, CI changes, candidate access, and execution are not authorized.
- **Owner notes/conditions:** None provided beyond the conditions inherent in the approved scope above.

### 18.2 OD-P04-VERIFIER-02 — Exact parser pin and source integrity

**Decision ID:** OD-P04-VERIFIER-02  
**Status:** **DEFERRED — 2026-11-30**

- **Question:** Which exact `composer/semver` release/commit, provenance, digest, licensing, runtime dependency, source review, PHP compatibility, and Composer conformance evidence are required before parser use?
- **Recommendation:** Approve no parser for use based on a mutable “latest” label; any review candidate must be bound to immutable source identity and archive evidence before final approval. The prior 3.5.2 candidate was not selected; the owner subsequently selected 3.6.0 solely as the Review Candidate below.
- **Evidence/risk:** The observed upstream manifest declares `test` and `phpstan` scripts. No scripts, plugins, or other prohibited metadata may be stripped, ignored, or excepted in any policy-governed artifact.
- **Alternatives:** Another reviewed pin, a complete first-party evaluator, or no parser adoption.
- **Dependencies/authorization:** Exact source/provenance review, licensing review, compatibility vectors, and separate authorization for provisioning/execution. This decision creates no production artifact exception.
- **Owner disposition:** The owner explicitly states: “I select composer/semver 3.6.0 only as a Review Candidate.” Accordingly, `composer/semver` 3.6.0 is the sole selected Review Candidate for subsequent source-integrity, provenance, licensing, compatibility, and conformance review. Version 3.5.2 is not selected; no other version is implicitly selected.
- **Decision date:** 2026-11-30.
- **Decision scope and limits:** This is Review Candidate selection only. The parser remains **NOT APPROVED** and the overall OD-P04-VERIFIER-02 status remains **DEFERRED** pending required evidence and a separate final owner decision. No package download, installation, parser execution, Vendor modification, or verifier integration is authorized.
- **Owner notes/conditions:** The candidate selection does not establish source authenticity, archive integrity, publisher identity, license acceptance, PHP/API compatibility, conformance, or parser approval.

### 18.3 OD-P04-VERIFIER-03 — Attestation schema and binding

**Decision ID:** OD-P04-VERIFIER-03  
**Status:** **OWNER APPROVED — 2026-11-30**

- **Question:** Approve a versioned canonical attestation bound to candidate inventory, production manifest/lock, installed graph, Build Profile revision, installation mode, source revision, platform facts, generated loader metadata, verifier/parser identities, and per-edge results?
- **Recommendation:** Require complete input digests, deterministic serialization, explicit result/error states, and fail-closed verification of every identity binding.
- **Evidence/risk:** No production candidate or profile-bound graph exists; omission or canonicalization defects could permit substitution.
- **Alternatives:** Weaker report format or no attestation; neither is sufficient by itself for dependency-closure acceptance.
- **Dependencies/authorization:** Schema/design owner approval, test vectors, independent verification implementation, and separate source/schema implementation authorization.
- **Owner-approved scope:** A versioned deterministic dependency-verification attestation with complete cryptographic digest binding, canonical serialization, and per-dependency-edge results. It binds production artifact identity/inventory; production manifest/lock; installation mode; Build Profile/source revisions; platform profile; installed graph; generated Composer loader metadata; verifier/parser identities; and per-edge results. It rejects missing, stale, ambiguous, or mismatched evidence and independently represents/detects the Runtime-to-Audit-Logs mismatch.
- **Authorization limit:** Attestation design direction only. Implementation, signing, key creation, Trust Set modification, candidate creation, and deployment are not authorized. A valid signature alone does not prove verifier correctness.
- **Owner notes/conditions:** None provided beyond the conditions inherent in the approved scope above.

### 18.4 OD-P04-VERIFIER-04 — CI identity and attestation trust

**Decision ID:** OD-P04-VERIFIER-04  
**Status:** **DEFERRED — 2026-11-30**

- **Question:** Approve separate least-privilege CI runner, attestation signer, and independent verifier roles, including signer authorization/custody, trust anchor, rotation/revocation, and required CI provenance?
- **Recommendation:** Keep verification-attestation signing distinct from production release signing and validate results against an independently governed trust anchor.
- **Evidence/risk:** No signer identity, trust anchor, CI provenance evidence, or hosted result is established. CI compromise, signer misuse, and trust-anchor substitution remain risks.
- **Alternatives:** Manual review of reproducible unsigned results or no trusted automated result; both have reduced origin assurance.
- **Dependencies/authorization:** Separate authorization is required for credentials, CI secrets/settings/permissions, signing keys, Trust Set, and any external service. This pending decision authorizes none of these operations.
- **Owner disposition:** Approval of actual CI runner identity, attestation signer responsibilities, trust-anchor custody, and result-trust arrangements is deferred. No runner, signer, trust anchor, or credential is approved; no hosted CI permission or workflow change is authorized. The proposed separation of runner, attestation signer, independent verifier, and production release signer remains a recommendation, not an approved operational identity configuration.
- **Owner notes/conditions:** None provided.

These decisions do not change OD-P04-COMPOSER-01, the six approvals in §17, P04-02C status, P-04 status, plugin execution restrictions, or the R4 sequence. P04-02C remains **NOT ACCEPTED** and P-04 remains **NO-GO**.

## 19. Runtime DDL schema-policy approval — exact contract remains proposed

**Owner disposition:** **APPROVE_POLICY — 2026-11-30.** The owner approved Runtime DDL architecture/schema-policy principles only. This entry records the latest owner decision and does not alter prior decisions or authorize source implementation or any operation.

### 19.1 Approved policy scope

- Preserve the approved conceptual activation mapping: `master_core_plugins` (canonical plugin identity/package binding), `master_core_plugin_runtime` (one global generation/schema singleton), and `master_core_plugin_activations` (desired state; no row means inactive).
- Preserve all ten Runtime table responsibilities and the separate two-table publication architecture. The seven additional Runtime tables are not alternative activation authority.
- Bind activation to canonical plugin/package identity and exact version/content/manifest/release identity; generation and snapshot identity must be deterministic.
- Read one complete, consistent activation snapshot. Reject partial, stale, malformed, unsupported, mismatched or ambiguous state as a whole.
- Commit lifecycle state and its required success audit record in the same physical schema and transaction boundary. Audit failure prevents state mutation. No default-connection fallback.
- Unsupported engine, collation, transaction, locking or constraint semantics fail closed. Plugin migrations never run automatically during activation.
- Preserve P04-01 metadata-only architecture: no third-party plugin PHP, providers, callbacks or executable plugin-defined classes.

### 19.2 Exact DDL and implementation boundary

The exact DDL is **NOT YET ACCEPTED**. The source-backed proposal is [phase17-runtime-ddl-contract-proposal.md](phase17-runtime-ddl-contract-proposal.md). Its columns, release/package digest binding, collation, keys/FKs, generation ceiling, indexes, engine semantics and migration ordering require technical contract review and evidence. OR-01 in §19.4 approves nullability and activation-eligibility policy principles only; it does not approve a final column-by-column nullability matrix, exact SQL NULL/NOT NULL declarations or CHECK constraints. OD-P17-RUNTIME-CARDINALITY-01 and OD-P17-RUNTIME-LOCK-01 in §20 settle first-release operation cardinality and lifecycle lock order; they do not establish DDL feasibility, implementation, concurrency-test results or Runtime acceptance. Older §9/§10 entries that say exact DDL or snapshot mechanics are pending are superseded only as to policy decisions; exact DDL/evidence and implementation approval remain incomplete.

This owner policy approval does **not** authorize database access/modification, migration creation or execution, table creation/alteration, seeder execution, Runtime lifecycle writes, production DB operations, deployment, activation, or plugin execution. Any source/schema/migration or isolated DB test work requires a separate exact scoped authorization. P-04 remains **NO-GO**; P-05 implementation/acceptance and P-06 Runtime Acceptance remain pending; P-07 remains limited to exact Run #5.

### 19.3 No status changes to other decisions

OD-P04-VERIFIER-02 and OD-P04-VERIFIER-04 remain **DEFERRED**. `composer/semver` 3.6.0 is still only a Review Candidate; no parser is approved or acquired. OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS**. BUILD-01..06, VERIFIER-01/-03, Part 17-A, P-05 D1-D5, P-06 D1-D8, P-07 exact Run #5 and the approved R4 sequence remain unchanged. No implementation or acceptance gate is closed by this policy decision.

The owner reaffirmed **DEFER** for OD-P04-VERIFIER-02 and OD-P04-VERIFIER-04 on 2026-11-30. For VERIFIER-02, source authentication, tag/archive integrity and correspondence, licensing, compatibility and conformance evidence remain outstanding; 3.6.0 is Review Candidate only and 3.5.2 is not selected. No parser acquisition, installation, execution or integration and no Composer/Vendor operation is authorized. For VERIFIER-04, CI runner, attestation signer, independent verifier and trust anchor identities remain unapproved; production release signing remains logically separate; hosted CI evidence remains required. No credential, secret, repository permission, hosted workflow or signing operation is authorized. Detailed status and conditions remain in §18.2 and §18.4.

### 19.4 OR-01 — Column Nullability and Activation Eligibility

**Owner decision:** **APPROVE — 2026-12-01**  
**Owner comment:** No additional comments.

The owner approves these policy principles:

1. Incomplete metadata may exist in the plugin registry; incomplete identity never makes a plugin eligible for activation.
2. Activation eligibility requires complete plugin, package, version, package-content digest, manifest digest and application-release identity.
3. A release treated as verified must have the required verification evidence. A database release row or status value alone does not prove its artifact was independently verified.
4. Nullable and non-nullable operation fields must form valid combinations for each operation state.
5. Lease owner, operation ID and expiry fields must form valid combinations consistent with lease state.
6. Node-cache readiness and release/artifact references must form valid, consistent combinations.
7. Conditional nullable Publication fields remain permissible when consistent with submission and decision lifecycle.

**Approval boundary:** Policy principles only. OR-01 does not approve the final per-column nullability matrix, exact SQL NULL/NOT NULL declarations, new or modified CHECK constraints, FK/index changes, migration modification or execution, PHP source implementation, Oracle MySQL 8.4.13 qualification, lifecycle execution, plugin activation, or Part 17.2 completion. The exact matrix and SQL constraints remain subject to separate exact DDL review and technical qualification. Runtime DDL remains **NOT YET ACCEPTED**; this decision changes no other owner decision or authorization boundary.

### 19.5 OR-02 — Digest Semantics and Canonicalization

**Owner decision:** **APPROVE — 2026-12-01**  
**Owner comment:** No additional comments.

The owner approves these digest policy principles:

1. Every digest identifies a defined content domain. Package-content and manifest digests remain distinct; publication-binding, release manifest-set, route/config artifact, artifact-set, node-cache and contribution-payload digests are not interchangeable.
2. The exact hashed content is defined separately for each digest, including its canonical input and content boundary.
3. Canonicalization, serialization, path ordering and encoding are deterministic; equivalent accepted input produces a stable canonical representation.
4. Invalid or unverifiable digest identity fails closed. A digest is not accepted as proof of content it does not bind.
5. A shared digest algorithm or storage format does not make distinct digest domains equivalent.

**Approval boundary:** Policy principles only. OR-02 does not approve exact canonical byte formats, final hashing-input specifications or serialization schemas, package inventory or signature-file inclusion changes, a particular implementation or hashing-algorithm change, SQL column types/lengths/collations/CHECK constraints, migration modification or execution, PHP source changes, Oracle MySQL 8.4.13 qualification, Runtime lifecycle execution, plugin activation, exact Runtime DDL acceptance or Part 17.2 completion. Canonicalization vectors, hashing-input definitions, storage rules and SQL constraints remain subject to separate technical review and qualification. Runtime DDL remains **NOT YET ACCEPTED**; this decision changes no other owner decision or authorization boundary.

### 19.6 OR-03 — Release Identity and Generation Semantics

**Owner decision:** **APPROVE — 2026-12-01**  
**Owner comment:** No additional comments.

The owner approves these release identity and generation policy principles:

1. Every release has a stable, distinct identity that remains traceable throughout the Runtime lifecycle.
2. Release and activation generation relationships are explicitly defined and validated; generation mismatches are not silently accepted.
3. A release remains bound to its corresponding operation identity; operation identity mismatches fail closed.
4. Release fencing information is consistent with the associated operation's fencing token; stale or mismatched fencing evidence is not accepted.
5. A database release row or its `verified` status alone does not prove artifact verification; verification relies on independent verification evidence.
6. Every activation is bound to the exact verified application-release identity and is not accepted against a different or unverified release.
7. Historical release and activation identities remain traceable and are not silently reinterpreted as current release evidence.
8. Release, activation, operation and generation identity mismatches cause the complete snapshot to be rejected.

**Approval boundary:** Policy principles only. OR-03 does not approve exact release-state transitions, generation increment or equality rules, final historical activation-row behavior, release/operation foreign-key changes, exact SQL constraints or indexes, migration modification or execution, PHP source implementation, artifact-verification implementation, Trust Set or signing-key changes, Oracle MySQL 8.4.13 qualification, Runtime lifecycle execution, plugin activation, exact Runtime DDL acceptance or Part 17.2 completion. Exact state, generation, fencing, FK and SQL rules remain subject to separate contract review and technical qualification. Runtime DDL remains **NOT YET ACCEPTED**; this decision changes no other owner decision or authorization boundary.

### 19.7 OR-04 — Foreign-Key Actions and Referential Integrity

**Owner decision:** **APPROVE — 2026-12-01**  
**Owner comment:** No additional comments.

The owner approves these referential-integrity policy principles:

1. Referenced plugin identity is not deleted or changed in a way that breaks dependent records; integrity preserves the exact plugin identity relationship.
2. Operation history is preserved; referenced operation records are not deleted in a way that orphans lifecycle history.
3. Activation records remain bound to their referenced registry identity, and invalid identity relationships are prevented.
4. Release and activation references remain intact; a referenced release is not deleted in a way that orphans dependent activations.
5. Artifact-set release references remain valid and artifact-set records are not orphaned.
6. Release and artifact references held by node-cache records remain valid and preserve their referenced identities.
7. Contribution records remain bound to an existing plugin identity; invalid or orphaned relationships are rejected.
8. Publication decision history remains bound to its parent submission; deleting a parent submission does not silently orphan decision records.
9. Referenced identity and lifecycle history are protected by restrictive referential-integrity behavior; exact FK delete/update actions remain subject to technical qualification.

**Approval boundary:** Policy principles only. OR-04 does not approve exact `ON DELETE` or `ON UPDATE` declarations for each FK, adding or removing FKs, changing composite FK definitions, column types/lengths/character sets/collations, indexes or unique constraints, migration modification or execution, PHP source changes, Oracle MySQL 8.4.13 qualification, database migration execution, Runtime lifecycle execution, plugin activation, exact Runtime DDL acceptance or Part 17.2 completion. The exact FK action matrix and engine behavior remain subject to separate technical review and Oracle MySQL 8.4.13 qualification. Runtime DDL remains **NOT YET ACCEPTED**; this decision changes no other owner decision or authorization boundary.

### 19.8 OR-05 — Indexes and Uniqueness

**Owner decision:** **APPROVE — 2026-12-01**  
**Owner comment:** No additional comments.

The owner approves these index and uniqueness policy principles:

1. Plugin identity remains protected by appropriate uniqueness constraints; duplicate identities are not silently accepted.
2. The same plugin's identical idempotency key does not create an independently accepted duplicate operation; duplicate delivery follows the approved idempotency contract.
3. The operation/plugin composite identity relationship remains protected by database integrity constraints.
4. Lease operation identity, release operation/fencing identity, and artifact operation/fencing/generation identity preserve their approved uniqueness requirements.
5. Publication request, revision and active-binding uniqueness requirements remain protected.
6. Nullable unique-column behavior is explicitly understood and validated; NULL behavior is not mistaken for duplicate-operation protection.
7. Index selection is based on actual query paths, integrity and concurrency requirements; every accepted secondary index has a documented purpose.
8. An index or unique constraint alone does not prove complete concurrency safety; required concurrency evidence remains separate.

**Approval boundary:** Policy principles only. OR-05 does not approve the final exact index inventory, adding/removing/modifying indexes, exact unique-key definitions or column ordering, exact nullable unique-column behavior on Oracle MySQL, composite foreign-key changes, idempotency implementation changes, migration modification or execution, PHP source implementation, Oracle MySQL 8.4.13 qualification, deterministic concurrency acceptance, Runtime lifecycle execution, plugin activation, exact Runtime DDL acceptance or Part 17.2 completion. The final index inventory, query-path justification, nullable uniqueness behavior and engine-specific enforcement remain subject to technical review and qualification. Runtime DDL remains **NOT YET ACCEPTED**; this decision changes no other owner decision or authorization boundary.

### 19.9 OR-06 — Migration Ordering and Partial-DDL Recovery

**Owner decision:** **APPROVE — 2026-12-01**  
**Owner comment:** No additional comments.

The owner approves these migration ordering and recovery policy principles:

1. Tables are created in foreign-key dependency order, with referenced parents before dependent children.
2. Table, constraint, index and seed dependencies follow an explicit, documented and verifiable order.
3. Migration failure does not trigger destructive rollback or table deletion without separately authorized evidence and approval; recovery prefers evidence-based, non-destructive forward reconciliation.
4. After failure, actual database state is inspected, including partially created tables, constraints, indexes and seed records.
5. Migration repository records are reconciled with actual schema; migration status alone does not prove the complete schema exists.
6. Before recovery, server, schema and environment identity are verified; recovery does not proceed against an uncertain or unintended target.
7. Activation and Runtime operations never automatically execute migrations or destructive recovery; migration and recovery remain deployment-controlled.
8. Recovery readiness requires appropriate backup, schema inspection, failure-state evidence and post-recovery verification. A forward-only `down()` alone does not prove safe partial-DDL recovery.

**Approval boundary:** Policy principles only. OR-06 does not approve an exact migration dependency graph or final ordering specification, partial-DDL recovery implementation, repair/reconciliation script, automatic rollback or table deletion, changes to migration `up()`/`down()` methods, new or modified migrations, database schema/data changes, PHP source implementation, Oracle MySQL 8.4.13 migration qualification, failure-injection testing or database operations, production/hosting migration execution, Runtime lifecycle execution, plugin activation, exact Runtime DDL acceptance or Part 17.2 completion. Exact ordering, failure-injection evidence, recovery procedure and MySQL behavior remain subject to separate technical review and qualification. Runtime DDL remains **NOT YET ACCEPTED**; this decision changes no other owner decision or authorization boundary.

### 19.10 OR-07 — Cross-row Invariants and Enforcement Boundaries

**Owner decision:** **APPROVE — 2026-12-01**  
**Owner comment:** No additional comments.

The owner approves these cross-row integrity and enforcement-boundary policy principles:

1. Runtime singleton existence and generation consistency are validated; missing, duplicate or inconsistent singleton state fails closed.
2. Registry, activation and operation identities remain consistent; identity mismatches are not silently accepted.
3. Activation remains bound to the correct release identity and generation; release or generation mismatches reject the complete affected snapshot.
4. One operation does not produce multiple conflicting lifecycle mutations; operation identity, idempotency and expected-generation requirements are validated.
5. Terminal operation identity and outcome are not arbitrarily changed; reconciliation uses established evidence rather than blind retries.
6. Lease owner, operation identity, expiry and fencing information remain consistent; stale or mismatched ownership/fencing evidence fails closed.
7. Successful lifecycle state mutation and its success audit record commit atomically; audit failure prevents a successful lifecycle result.
8. Cross-row identity, generation, state or reference mismatches reject the complete snapshot; partial acceptance of an inconsistent snapshot is prohibited.
9. Enforcement responsibilities are explicitly separated among database-enforced constraints, application-enforced validation/transaction rules and independent external verification. Database constraints do not prove external facts such as signature validity, artifact integrity or host readiness.

**Approval boundary:** Policy principles only. OR-07 does not approve the final invariant-by-invariant enforcement matrix, new or modified CHECK constraints, triggers, stored procedures, FKs, indexes or migrations, PHP source changes, changes to lifecycle writer/admission/state-machine/lease/audit implementation, any claim that source proves concurrency correctness, Oracle MySQL 8.4.13 qualification, same-schema/PDO audit transaction acceptance, deterministic concurrency acceptance, Runtime lifecycle execution, plugin activation, exact Runtime DDL acceptance or Part 17.2 completion. The exact database/application/external enforcement allocation and its acceptance evidence remain subject to separate technical review and qualification. Runtime DDL remains **NOT YET ACCEPTED**; this decision changes no other owner decision or authorization boundary.

### 19.11 OR-08 — Oracle MySQL 8.4.13 Qualification

**Owner decision:** **DEFER — PENDING TECHNICAL EVIDENCE — 2026-12-01**  
**Owner comment:** No additional comments.

The owner deferred the qualification decision because exact Runtime DDL cannot be accepted from MariaDB 10.11.16 evidence or generic MySQL probes. Oracle MySQL Community Server 8.4.13 qualification evidence is required before exact DDL acceptance. The evidence package must be tied to the exact reviewed DDL and approved environment and cover:

1. Exact generated DDL for all ten Runtime and both Publication tables.
2. CHECK constraints, including NULL behavior.
3. Composite foreign keys and referential-integrity actions.
4. Collation, padding, digest storage and validation behavior.
5. Primary keys, unique constraints, nullable uniqueness and secondary indexes.
6. InnoDB transaction isolation, locking and concurrency behavior.
7. Timestamp and server-time behavior.
8. Migration ordering and partial-DDL failure/recovery behavior.
9. Actual server identity, version, SQL mode, schema, PDO/driver and reproducible test results.

**Decision boundary:** DEFER postpones the qualification decision until the evidence exists. It does not authorize database connections or SQL, migration execution, creation/modification of a qualification database, failure-injection testing, PHP/migration/Composer/Vendor/Trust Set/signing-key changes, production/hosting operations, Runtime lifecycle execution, plugin activation or exact DDL acceptance. MariaDB evidence remains separate and is not Oracle MySQL 8.4.13 qualification. Exact Runtime DDL remains **NOT YET ACCEPTED** and Part 17.2 remains **BLOCKED**; this decision changes no other owner decision or authorization boundary.

### 19.12 OR-09 — Same-Schema / PDO Audit Transaction Integrity

**Owner decision:** **DEFER — PENDING TECHNICAL EVIDENCE — 2026-12-01**  
**Owner comment:** No additional comments.

The high-level atomic audit policy remains approved within the original P-05 and Owner Register boundaries. This decision defers acceptance of actual Runtime audit transaction integrity until technical evidence establishes:

1. Runtime state, generation and success audit records use the same physical database schema; matching connection names alone are insufficient.
2. Runtime mutation and audit insertion use the same actual PDO connection, with connection identity demonstrated rather than inferred from configuration.
3. State mutation, generation update and success audit insertion share one transaction boundary and commit or roll back together.
4. Audit insertion failure prevents successful mutation from committing, and resulting state is verified after rollback.
5. A successful lifecycle result is not returned before transaction commit is confirmed.
6. Failure-audit behavior follows existing approved P-05 policy without unbounded retry or recursive audit paths.
7. An uncertain commit is reconciled using matching operation, state, generation and audit evidence; blind retry is prohibited.

**Decision boundary:** DEFER postpones Runtime transaction acceptance and does not revoke or expand the existing P-05 atomic audit policy. It does not authorize database connections/SQL, schema/data changes, migration execution, audit-table relocation/schema changes, PHP source or lifecycle-writer/audit changes, Composer/Vendor changes, production/hosting operations, Runtime lifecycle execution, plugin activation, exact Runtime DDL acceptance or Part 17.2 completion. Physical schema identity, same-PDO usage, transaction atomicity, audit failure/rollback, response timing, bounded failure audit and ambiguous-commit evidence remain pending. This decision changes no other owner decision or authorization boundary.

### 19.13 OR-10 — Deterministic Concurrency and Lock Observation

**Owner decision:** **DEFER — PENDING TECHNICAL EVIDENCE — 2026-12-01**  
**Owner comment:** No additional comments.

The current MariaDB 10.11.16 Lock Observer remains **NO-GO** because its observer query requires global PROCESS, which the dedicated Integration Test account does not have. Global PROCESS must not be requested or granted as a workaround. Concurrency acceptance is deferred until a deterministic, privilege-compatible observation method or separately approved qualification environment provides direct evidence of:

1. Two distinct database connections, with connection, thread and transaction identities recorded.
2. The expected holder owning the specific Runtime singleton record lock.
3. The expected worker waiting on that same table, record and lock identity.
4. Correlation of the holder and worker connection/thread/transaction identities with the exact ownership and wait evidence.
5. Four independent scenarios: simultaneous Activate, simultaneous Deactivate, conflicting requests and identical idempotency requests.
6. Deterministic proof of actual lock ownership and waiting; timing, sleep, timeout-only assertions, inferred contention and ATTEMPT output are not substitutes.
7. No request or grant of global MariaDB PROCESS; any alternative must meet the same exact lock-identity evidence requirements.

**Decision boundary:** DEFER postpones concurrency acceptance. It does not authorize requesting/granting PROCESS, account/privilege changes, database connections/SQL, schema/data changes, migrations, weakened assertions or timing/timeout-only substitutes, PHP/test/Composer/Vendor changes, Runtime lifecycle execution, plugin activation, Oracle MySQL qualification, exact Runtime DDL acceptance or Part 17.2 completion. The existing Lock Observer finding remains **NO-GO** and all four worker concurrency scenarios remain **BLOCKED**. This decision changes no other owner decision or authorization boundary.

## 20. Runtime lifecycle cardinality and lock-order decisions

These owner decisions were explicitly approved on **2026-11-30**. They complete the policy/contract decisions for operation cardinality and lifecycle lock ordering only. They do not approve exact DDL, source implementation, migration creation or execution, database access, concurrency-test execution, deployment, activation or plugin execution. **Factual source inventory correction:** the inspected checkout contains `DatabaseRuntimeLifecycleWriter`, operation admission, lease/fencing and state-machine components, and bounded SQLite-backed unit tests; the service provider registers the writer as a lazy singleton. The binding makes the writer available to internal code that explicitly resolves it and calls `execute()`, but does not call `execute()` itself. This implementation presence does not grant lifecycle-use authorization or establish runtime acceptance. The provider's booted callback performs metadata inspection and does not invoke the writer; its registered CLI command is read-only, and its routes contain no activate/deactivate lifecycle endpoint. No plugin activation or execution is authorized, and both remain disabled while P-04 is NO-GO.

### 20.1 OD-P17-RUNTIME-CARDINALITY-01 — One Lifecycle Operation — One Plugin Identity — Maximum One Activation Mutation

**Status: APPROVED — 2026-11-30**

**Decision and scope:** For the first-release Plugin Runtime lifecycle contract:

1. Every lifecycle operation identifies exactly one canonical `plugin_id`.
2. An operation may change at most one current activation row; it cannot span multiple plugin identities or mutate multiple activation rows.
3. Multiple lifecycle operations may affect the same plugin over time.
4. An operation may complete without changing an activation row when its lifecycle type does not require an activation-state mutation.
5. An operation ID is neither authorization evidence nor a substitute for the separate P-05 Audit Logs record. Operation history and P-05 audit retain distinct responsibilities.
6. Any request associating one operation with multiple plugin identities or activation mutations fails closed.

**Database integrity direction:** Evaluate a unique key `UNIQUE (operation_id, plugin_id)` on `master_core_plugin_operations` and the matching composite FK `(operation_id, plugin_id)` from activation to operations. An operation without an activation mutation has an operation record and no corresponding activation-row write; this does not require making the activation FK nullable. If the exact MySQL 8.4.13 DDL cannot support the composite relation, retain mandatory transaction-level plugin-identity validation and document the exact limitation. An operation-ID-only FK is not equivalent and must not be presented as proving plugin identity.

**Rationale:** The bounded single-plugin/single-activation-mutation contract avoids cross-plugin ambiguity and unproven multi-plugin transactions while preserving operation and audit histories separately.

**Implementation inventory (not acceptance):** Current source includes a lifecycle writer and admission service; the migration declares `UNIQUE (operation_id, plugin_id)` and the matching activation composite FK; the snapshot reader validates the activation's referenced operation/plugin identity; and the writer accepts one plugin identity in each request and performs at most one activation-row mutation. Focused SQLite-backed unit tests cover bounded admission, replay/conflict handling and writer transaction behavior. These facts do not qualify exact MySQL DDL, establish concurrency/runtime acceptance, or authorize invoking the writer. The approved composite-key and transaction-level cardinality requirements remain acceptance criteria for any future authorized use.

**Authorization boundary:** Contract approval only. No Runtime implementation, migration change, database operation, test execution, activation or plugin execution is authorized.

### 20.2 OD-P17-RUNTIME-LOCK-01 — Canonical Runtime Lifecycle Lock Ordering and Fencing

**Status: APPROVED — 2026-11-30**

**Decision and scope:** Every future authorized lifecycle transaction uses explicit `plugin_runtime` and this sole canonical order:

1. Begin transaction using `plugin_runtime`.
2. Lock the singleton generation row.
3. Lock and validate the deployment lease row.
4. Lock and validate the lifecycle operation row.
5. Lock the affected activation row, if an activation mutation is required.
6. Read and validate canonical registry identity and verified application release under the transaction's consistent database view.
7. Apply the permitted activation mutation.
8. Write the required P-05 success audit event using the same physical schema/PDO transaction.
9. Increment singleton generation exactly once for a successful state mutation.
10. Revalidate fencing and ownership at the commit boundary under the approved fencing contract.
11. Commit.

The singleton is always the first lifecycle row lock; no alternate order or mutation path bypassing singleton serialization is permitted. Validate exact plugin identity, operation identity, owner and fencing token. Expired, replaced or stale tokens fail closed. Lease renewal remains every 30 seconds for the 120-second lease, with Central MySQL server time, owner/operation/fence validation, monotonically increasing tokens and explicit P-02/P-03 stale-owner recovery.

Do not hold this transaction open during external builds, filesystem/network work or deployment. Prepare and verify external work before the short commit transaction, and require explicit fencing/revalidation at every external side-effect boundary so a stale worker cannot perform that effect.

On deadlock or lock timeout, do not retry unboundedly. A retry is permitted only after known rollback and fresh validation of operation identity, expected generation, lease owner and fence. Reuse of an operation ID is idempotently reconciled. Never repeat blindly after an ambiguous commit; reconcile persisted operation ID, resulting generation and P-05 audit evidence. If evidence cannot establish outcome, report an unavailable/unknown result and fail closed.

Successful activation state, singleton generation and P-05 success audit commit atomically. Failure rolls back state, generation and success-audit writes. After known rollback, make one bounded sanitized failure-audit attempt in a separate transaction; if it fails, expose that failure without claiming an audit record. Preserve all nine approved P-05 event IDs and actor types; P-05 Audit Logs remain the authoritative actor record.

The nine event IDs remain exactly `plugin.install`, `plugin.activation`, `plugin.deactivation`, `plugin.upgrade`, `plugin.rollback`, `plugin.uninstall`, `plugin.recovery.requested`, `plugin.recovery.completed`, and `plugin.recovery.failed`. Actor types remain exactly `web_user`, `cli_operator`, and approved `system` under P-05 D1-D3.

**Rationale:** A single order reduces lock-order inversion; singleton-first makes generation serialization explicit; lease and operation validation prevent stale ownership from committing lifecycle state; P-05 success audit remains atomic with successful mutation.

**Implementation inventory (not acceptance):** Current Runtime source includes a lease manager and lifecycle writer with singleton-first locking, lease/operation checks, activation/registry/release reads, and fencing revalidation in its transaction path. Focused SQLite-backed unit tests cover selected writer and lease behaviors. The approved order is not established as MySQL concurrency evidence: the blocked lock-observer scenarios, deadlock/timeout and ambiguous-commit evidence, exact DDL qualification, and Runtime acceptance remain outstanding. Source presence and unit-test coverage do not authorize invoking lifecycle operations, activation, or plugin execution.

**Authorization boundary:** Architecture/contract approval only. No code, migration, database access, tests, CI, deployment, activation or plugin execution is authorized. P-04 remains **NO-GO**; P-05 implementation/acceptance and P-06 Runtime Acceptance remain pending.

## 21. Part 17.3 trusted cache evidence and publication — design-direction decision

### 21.1 OD-P17-3-CACHE-ARCH-01 — Release-contained immutable cache pair

**Status: APPROVED — 2026-12-02**  
**Authority:** Project Owner, by explicit Owner Decision 1.  
**Scope:** Preferred first-release architecture direction for Part 17.3 only; see [the trusted cache evidence and publication proposal](phase17-3-trusted-cache-evidence-publication-proposal.md).

**Decision:** Option A, a release-contained immutable cache pair, is approved as the preferred first-release design direction. Route Cache and Config Cache are treated as one immutable pair. Their bytes are intended to be included in the signed release inventory. The existing release-signing authority and Trust Set are preferred. Option B, a separately attested post-release cache, remains deferred.

**Decision boundary:** This approves design direction only. It does not authorize source implementation, new interfaces or contract changes, database schema or migrations, cache generation or publication, release artifact creation or modification, Trust Set or signing-key changes, deployment or release switching, plugin activation or execution, or P-04 acceptance/GO status. Exact publication, generation, provenance, freshness, fencing and readiness mechanics remain subject to separate decisions and acceptance. P-04 remains **NO-GO**; plugin activation and execution remain disabled. No other owner decision is changed.

### 21.2 OD-P17-3-CACHE-GENERATION-01 — Signed pair per state-changing generation

**Status: APPROVED — DESIGN DIRECTION ONLY — 2026-12-02**  
**Authority:** Project Owner, by explicit Part 17.3 Decision 2 review instruction.  
**Scope:** First-release Option A cache-generation compatibility; see the [Decision 2 technical specification](phase17-3-decision-2-cache-publication-technical-specification.md) and [focused gap addendum](phase17-3-decision-2-generation-pointer-fencing-addendum.md).

**Decision:** Option A remains the preferred first-release architecture direction. Each state-changing Plugin Activate or Deactivate operation advances the canonical plugin-state generation exactly once; a no-op does not advance it. Every resulting generation requires a newly signed release containing a new immutable Route Cache and Config Cache pair before Plugin Runtime can become ready again. A pair is valid only for its exact verified Release ID and plugin-state generation. Its two components are indivisible. A missing component, release mismatch or generation mismatch fails closed, and a previous pair is never reused for a newer generation. Option B remains deferred. Plugin execution remains disabled until separate authorization and acceptance.

**OPEN / NOT APPROVED:** The authoritative release/database-generation association; A1 whole-release pointer promotion versus another mechanism; host-enforced pointer compare-and-swap and fencing at the actual write; stale publisher prevention; publication operation identity and ambiguous-outcome reconciliation evidence; crash recovery before, during and after publication; filesystem atomic replacement and durability; HTTP, CLI, worker and OPcache freshness/revalidation; safe Core-only operation when Plugin Runtime cache readiness is blocked; and exact all-or-nothing signed cache inventory enforcement. These require contract review, failure/race tests, fresh-process and installed-runtime evidence, and target-host proof. A database transaction and filesystem pointer replacement are not one atomic commit.

**Authorization boundary:** Design direction only. This does not authorize source/interfaces/tests, schema/migrations/database data or operations, Composer/Vendor/environment changes, Trust Set/signing-key changes, release creation/signing, cache generation/publication, pointer switching, deployment/recovery, plugin activation or execution, or P-04 acceptance/GO. P-04 remains **NO-GO** and Part 17.3 remains open; blocked stages are not completed. No previous owner decision is changed.

## 22. Part 17.2 Runtime lifecycle audit connection and transaction directions

These two owner selections are recorded from the explicit 2026-12-02 instruction. The [audit connection owner decision package](phase17-2-audit-connection-owner-decision-package.md) records source impact, narrow implementation choices and acceptance gaps. They do not amend OR-08, OR-09, OR-10 or the exact Runtime DDL status.

### 22.1 OD-P17-2-AUDIT-PLACEMENT-01 — Runtime lifecycle audit physical placement

**Status: APPROVED — DESIGN DIRECTION ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit Decision A.

**Decision:** The Runtime Lifecycle Audit table must reside in the same physical database and schema selected by the `plugin_runtime` connection. The Runtime Lifecycle Writer and Audit Logger must continue using the exact same PDO connection for lifecycle state changes and successful audit insertion. This direction applies to Runtime lifecycle audit; it does not move unrelated Audit Logs events or change their existing package behavior by implication.

**Open mechanics and evidence:** The Audit Logs migration currently uses the default Schema connection; Runtime migrations use `plugin_runtime`. The existing Audit Logs table is shared by other packages, models, API and retention paths. Shared-table co-location versus a distinct Runtime lifecycle table, exact table name/DDL, migration/history/read/retention compatibility and physical target evidence remain subject to review. Source-level same-PDO checks do not establish OR-09 acceptance.

**Authorization boundary:** Architecture direction only. No source/interface/test/migration/configuration change, database connection/SQL/schema/data operation, audit-history relocation, Composer/Vendor operation, Trust Set/signing-key/release/cache/deployment operation, plugin activation/execution, exact DDL acceptance or Part 17.2 completion is authorized.

### 22.2 OD-P17-2-RUNTIME-TX-OWNER-01 — Reject caller-owned outer transaction

**Status: APPROVED — DESIGN DIRECTION ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit Decision B.

**Decision:** The Runtime Lifecycle Writer must own its transaction. If a lifecycle operation is invoked while an outer transaction is already active on the relevant `plugin_runtime` PDO, the operation must be rejected safely. It must not silently join that transaction or claim independent commit ownership. Rejection must not commit, roll back or otherwise interfere with the caller's transaction.

**Open mechanics and evidence:** Current `execute()` does not test for an ambient transaction before admission and lease work. Exact prewrite/late guard placement, typed result/error, interaction with bounded failure audit and ambiguous-outcome reconciliation require review and separate implementation authorization. Actual PDO ownership and rollback behavior require isolated database evidence.

**Authorization boundary:** Architecture direction only. No PHP/test/migration or database operation, concurrency experiment, Composer/Vendor or deployment change, lifecycle invocation, plugin activation/execution, OR-09 acceptance, exact DDL approval or Part 17.2 completion is authorized. Part 17.2 remains **BLOCKED** and P-04 remains **NO-GO**; earlier owner decisions are preserved.

### 22.3 OD-P17-2-RUNTIME-AUDIT-DDL-01 — Dedicated Runtime audit storage contract

**Status: APPROVED — DESIGN/POLICY ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit approval of Runtime Audit Decision 1.  
**Scope:** Dedicated Runtime lifecycle audit storage design; see [the final owner approval choices](phase17-2-runtime-audit-owner-approval-final.md#1-exact-ddl-and-ownership).

**Decision:** Approve `master_core_plugin_runtime_audit_events` as a Plugin Runtime-owned InnoDB table on the explicit `plugin_runtime` connection, in the same physical database and schema as Runtime lifecycle state. Approve the proposed relational event fields, `CHAR(26)` ULID event identity, `CHAR(36)` UUID operation identity, event/outcome/result, plugin/package/release identity, generation/fencing data, actor, reason, bounded P-05 JSON metadata, UTC timestamps, nullability, keys, indexes and validation contract in Decision 1 as the implementation target. Preserve the existing default Core Audit Logs table and migrations. A new, forward-only Plugin Runtime-owned migration is the proposed ownership path; no existing migration is rewritten.

**Conditions and evidence:** Exact generated SQL, InnoDB/physical schema, charset/collation, row and index limits, CHECK behavior and target-engine qualification remain unverified. This design approval does not accept Oracle MySQL behavior or authorize migration creation or execution.

### 22.4 OD-P17-2-RUNTIME-AUDIT-SUCCESS-01 — Terminal success event uniqueness

**Status: APPROVED — DESIGN/POLICY ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit approval of Runtime Audit Decision 2.  
**Scope:** Lifecycle operation and audit-event cardinality; see [the final owner approval choices](phase17-2-runtime-audit-owner-approval-final.md#2-success-event-uniqueness-and-duplicate-handling).

**Decision:** Approve at most one committed terminal success audit event per lifecycle operation ID, using a nullable generated `terminal_success_operation_id` key and unique index that applies only to terminal success events. Each event retains its own ULID. `plugin.recovery.requested` and nonterminal failure/rejection events are excluded from this unique key. A duplicate terminal success requires reconciliation against persisted operation, state, generation and matching audit evidence, never a blind retry or reinsert.

**Conditions and evidence:** The P-05 event catalog must classify terminal events explicitly. The exact generated expression, nullable unique-index semantics and duplicate behavior require target-engine SQL and integration acceptance before implementation can be accepted.

### 22.5 OD-P17-2-RUNTIME-AUDIT-READ-01 — Dedicated read permission

**Status: APPROVED — DESIGN/POLICY ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit approval of Runtime Audit Decision 3.  
**Scope:** Least-privilege read access to Runtime lifecycle audit evidence; see [the final owner approval choices](phase17-2-runtime-audit-owner-approval-final.md#3-least-privilege-read-permission).

**Decision:** Approve a new code-owned `view-plugin-runtime-audit` permission, with no automatic grant or alias. A separate bounded, GET-only Runtime audit API must require authentication, `view-plugin-management` and `view-plugin-runtime-audit`, with bounded filters, pagination and safe projection. Raw metadata and actor identity are not exposed. Existing Core Audit Logs and Plugin Audit Timeline permissions and behavior remain unchanged.

**Conditions and evidence:** Authorization, denial, projection/redaction, bounded query behavior and existing API compatibility require focused tests and acceptance. No RBAC, route or API implementation is authorized by this approval.

### 22.6 OD-P17-2-RUNTIME-AUDIT-RETENTION-01 — First-release append-only policy

**Status: APPROVED — DESIGN/POLICY ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit approval of Runtime Audit Decision 4.  
**Scope:** Runtime lifecycle audit retention and immutability; see [the final owner approval choices](phase17-2-runtime-audit-owner-approval-final.md#4-retention-and-immutability).

**Decision:** Runtime lifecycle audit evidence is append-only for the first release, with no automatic update, deletion or purge and no Runtime mutation API. The existing general Audit Logs retention command remains scoped to its existing table. Any future Runtime correction, retention or archive policy requires a separate owner decision and must preserve reconciliation evidence.

**Conditions and evidence:** Restricted insert path, absence of Runtime purge/deletion paths, general-retention isolation and database grants/physical tamper limits require implementation review and technical evidence. Application model restrictions alone do not prove physical immutability.

### 22.7 OD-P17-2-RUNTIME-AUDIT-HISTORY-01 — Historical inventory before cutover

**Status: APPROVED — DESIGN/POLICY ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit approval of Runtime Audit Decision 5.  
**Scope:** Historical Runtime lifecycle audit handling; see [the final owner approval choices](phase17-2-runtime-audit-owner-approval-final.md#5-historical-records-and-cutover).

**Decision:** Require a separately authorized, read-only historical Runtime audit inventory before changing the write path. Neither the presence nor absence of historical rows is assumed. If the authorized inventory verifies no rows, record that evidence and perform no transfer. If rows exist, preserve them and stop write-path cutover until provenance, deduplication and read continuity have a separate owner-approved plan. No default backfill, deletion or reinterpretation is approved.

**Conditions and evidence:** Actual database/schema targets, migration history and historical row counts remain unverified. This policy approval does not authorize database inspection, backfill or cutover; those require separate authorization and evidence.

### 22.8 OD-P17-2-RUNTIME-AUDIT-RECOVERY-01 — Late-guard reconciliation

**Status: APPROVED — DESIGN/POLICY ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit approval of Runtime Audit Decision 6.  
**Scope:** Post-admission and post-lease guard/PDO failures; see [the final owner approval choices](phase17-2-runtime-audit-owner-approval-final.md#6-post-admissionlease-guard-failure-and-reconciliation).

**Decision:** Preserve `runtime_outer_transaction_active` for pre-admission rejection of a caller-owned outer transaction. For a post-admission or post-lease guard/PDO failure, require the `operation_reconciliation_required` outcome and preserve operation, lease and fencing evidence. Do not commit or roll back a caller-owned transaction; do not release a lease, claim a failure audit or claim success without exact independent reconciliation. Recovery must use a fresh verified connection after the caller transaction ends and check the operation, state, generation, lease/fence and matching audit evidence. Lease expiry alone proves neither takeover nor outcome.

**Conditions and evidence:** A bounded fresh-connection recovery procedure, actor/operation limits, stale-owner proof, known-rollback and ambiguous-commit handling require separate source design, tests and database acceptance before lifecycle use. Current late-guard behavior is not accepted as complete by this decision.

### 22.9 Approval and implementation boundary after the six Runtime audit decisions

All six decisions in §§22.3–22.8 are **APPROVED — DESIGN/POLICY ONLY** as of 2026-12-02. They refine the directions in §§22.1–22.2 without changing earlier decisions. They do not authorize PHP source or test implementation, migration creation or execution, database inspection or modification, Composer/Vendor operations, RBAC/route/API implementation, Runtime lifecycle invocation, plugin activation or execution, cache publication, release signing, deployment, Trust Set changes, or Git staging/commit/push. The historical inventory itself requires separate read-only authorization; any nonempty-history continuity/backfill plan requires another owner decision.

The next gate is **separate, exact-scoped implementation authorization** for the reviewed source, test and forward-only migration changes. Before database work, exact DDL/target/account, backup/recovery and isolated acceptance scope require separate authorization. Technical acceptance still requires same physical schema and exact PDO transaction proof (OR-09), generated-column/unique/CHECK and target-engine qualification (OR-08), deterministic concurrency and stale-owner evidence (OR-10), late-guard recovery, audit immutability/read authorization, and a separately authorized historical inventory before cutover. No acceptance test is claimed passed by these approvals. **Part 17.2 remains BLOCKED; P-04 remains NO-GO; plugin activation and execution remain disabled.**

## 23. Part 17.0 contract freeze decisions

The following four policy decisions were explicitly approved by the Project Owner on **2026-12-02** in the final Part 17.0 execution authorization. They freeze contract direction only. They do not authorize changes to Composer metadata, database state, migrations, Vendor, release artifacts, deployment, trust material, plugin activation or execution. The separately supplied Part 17.0 execution authorization permits only the scoped source/documentation/test corrections described in that task; this register does not expand that authority.

### 23.1 OD-P17-0-SUPPORT-01 — Qualified support claims

**Status: APPROVED — POLICY ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit C1 approval in the final Part 17.0 execution authorization.

**Decision:** Root and package Composer constraints remain declared installation compatibility requirements: PHP `^8.2` and Laravel `^12.0`. They do not establish qualification of every matching release. Support claims must identify exact PHP/Laravel/database combinations for which qualification evidence exists. The accepted P-07 Run #5 evidence remains limited to Oracle MySQL Community Server 8.4.13, Laravel 12.x and PHP 8.3.37, 8.4.28 and 8.5.12 with 24/24 recorded probes. Local focused checks on PHP 8.4.27 / Laravel Framework 12.71.0 are local bounded evidence only. No broader engine, hosting or patch-version support is inferred.

**Boundary:** No Composer constraint or lockfile modification, dependency installation, Vendor operation or new support claim without new evidence is authorized.

### 23.2 OD-P17-0-API-COMPAT-01 — Plugin compatibility axes

**Status: APPROVED — POLICY ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit C2 approval in the final Part 17.0 execution authorization.

**Decision:** Runtime API version is the plugin compatibility axis and remains `1.0.0`. The manifest schema version, PHP requirement and Laravel requirement are independent compatibility dimensions. Do not add or infer a plugin Core minimum/maximum version gate from the product version or Composer constraints. A malformed/unsupported `core_api` constraint fails validation; a valid constraint that does not match the Core's current Runtime API makes the package incompatible and ineligible for installation.

**Boundary:** This does not authorize changing the Runtime API version, manifest schema, product version, or package requirements.

### 23.3 OD-P17-0-CONSTRAINT-01 — Bounded version-constraint grammar

**Status: APPROVED — POLICY ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit C3 approval in the final Part 17.0 execution authorization.

**Decision:** Retain the dependency-free bounded parser in `VersionConstraint`; do not claim full Composer constraint compatibility. Only the exact implemented grammar documented in the [consolidated architecture specification](phase17-consolidated-architecture-specification.md#11-part-170-contract-freeze--2026-12-02) is supported. Unsupported or malformed forms fail closed. Version ordering follows SemVer; prereleases are compared directly without Composer stability selection, build metadata does not affect precedence, and inclusive/exclusive bounds follow the same comparator.

**Boundary:** No additional operators, syntax, or stability semantics are authorized by this policy.

### 23.4 OD-P17-0-API-EVOLUTION-01 — API and error evolution

**Status: APPROVED — POLICY ONLY — 2026-12-02**  
**Authority:** Project Owner, explicit C4 approval in the final Part 17.0 execution authorization.

**Decision:** Preserve endpoint-specific success/error structures and Laravel validation behavior; do not introduce a global response envelope. Strict security-sensitive input boundaries reject unsupported or unknown fields without echoing values. Public error identifiers are documented separately from internal diagnostics. Do not expose stack traces, SQL errors, credentials, private filesystem paths, raw metadata or untrusted package contents. Runtime Audit projection continues to omit raw metadata and actor identity under OD-P17-2-RUNTIME-AUDIT-READ-01. Future breaking response changes require a documented, versioned API change; any deprecation must be explicit, documented and version-aware.

**Boundary:** The policy does not authorize a broad response redesign, database operations, changes to publication/audit permissions, or disclosure beyond the separately approved API projections.

## 24. P-04 provider metadata — formal owner decision recording (P04-FORMAL-OWNER-RECORDING-004)

**Recording date:** 2026-12-02  
**Decision IDs:** P04-02-A through P04-02-G  
**Decision status:** **OWNER APPROVED — POLICY/CLASSIFICATION ONLY**  
**Provenance:** Owner task P04-FORMAL-OWNER-RECORDING-004, "P-04 Formal Owner Decision Recording." The owner approval date and signature were not supplied with the task. This section records the decision as directed and does **not** invent an approval date or signature.  
**Implementation status:** **NOT AUTHORIZED**  
**Test execution:** **NOT AUTHORIZED**  
**P-04 acceptance:** **NO-GO**  
**Plugin activation / execution:** **DISABLED**

### 24.1 Scope and precedence

This section formally records the owner's approved P-04 provider-metadata decisions (A-G) and the 17 individual package outcomes. It supplements, and does not replace, P04-01 Option A in Section 14.

- **P04-01 Option A** remains the approved metadata-only plugin architecture.
- **P04-02 Option C** is the explicit provider allowlisting policy recorded here.
- Option A and Option C are different decisions. Option C does not authorize plugin execution or relax Option A.
- This recording is policy/classification approval only. It does not authorize implementation, signing, Composer, Vendor, artifact creation, tests, deployment, activation or execution.

### 24.2 Decisions A-G

| ID | Decision | Owner decision | Boundary |
|---|---|---|---|
| P04-02-A | Provider Metadata Policy | **APPROVED — Option C, Explicit Provider Allowlisting** | Policy only; no implementation. |
| P04-02-B | Trusted Core Dependency inventory | **APPROVED — Core package outcomes in 24.3** | Classification only; each package recorded individually. |
| P04-02-C | Third-party dependency inventory | **APPROVED — third-party outcomes in 24.5; Passkeys DEFERRED** | Classification only; Passkeys excluded pending separate decision. |
| P04-02-D | Development dependency scope | **APPROVED — exclude development dependencies when production actually uses `--no-dev`** | Actual production build remains UNVERIFIED. |
| P04-02-E | Classification failure behavior | **APPROVED — strict fail-closed** | No warning-only fallback in production. |
| P04-02-F | Signed classification artifact | **APPROVED — include the classification artifact in the existing signed release inventory** | Artifact location and related technical details remain open in 24.7. No artifact created. |
| P04-02-G | Implementation architecture | **APPROVED — reuse the existing Release Integrity Verifier architecture** | Architecture direction only; no source changes authorized. |

### 24.3 Core package owner outcomes (11)

| # | Exact package name | Provider FQCN | Owner decision |
|---|---|---|---|
| 1 | `example/laravel-master-core-audit-logs` | `MasterCore\AuditLogs\Providers\AuditLogsServiceProvider` | **APPROVED** |
| 2 | `example/laravel-master-core-auth` | `MasterCore\Auth\Providers\AuthenticationServiceProvider` | **APPROVED** |
| 3 | `example/laravel-master-core-crud-engine` | `MasterCore\CrudEngine\Providers\CrudEngineServiceProvider` | **APPROVED — opt-in constraint** |
| 4 | `example/laravel-master-core-foundation` | `MasterCore\Foundation\Providers\FoundationServiceProvider` | **APPROVED** |
| 5 | `example/laravel-master-core-module-manager` | `MasterCore\ModuleManager\Providers\ModuleManagerServiceProvider` | **APPROVED** |
| 6 | `example/laravel-master-core-notifications` | `MasterCore\Notifications\Providers\NotificationsServiceProvider` | **APPROVED** |
| 7 | `example/laravel-master-core-roles-permissions` | `MasterCore\RolesPermissions\Providers\RolesPermissionsServiceProvider` | **APPROVED** |
| 8 | `example/laravel-master-core-settings` | `MasterCore\Settings\Providers\SettingsServiceProvider` | **APPROVED** |
| 9 | `example/laravel-master-core-system-health` | `MasterCore\SystemHealth\Providers\SystemHealthServiceProvider` | **APPROVED** |
| 10 | `example/laravel-master-core-user-management` | `MasterCore\UserManagement\Providers\UserManagementServiceProvider` | **APPROVED** |
| 11 | `itassistance-bd/laravel-master-core-plugin-runtime` | `MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider` | **APPROVED WITH CONDITION** — see 24.4 |

The `crud-engine` approval retains its opt-in constraint: it remains an opt-in module for consumers and is approved only as part of the current root production set.

### 24.4 Plugin Runtime condition

`itassistance-bd/laravel-master-core-plugin-runtime` is approved **only** as an exact-name Core Dependency exception. The following conditions apply:

1. It must never be classified as an ordinary Plugin Package.
2. Its exact package identity must be used.
3. No wildcard trust is permitted.
4. Its Core Dependency classification must remain covered by signed release verification.
5. This exception must not enable plugin execution or provider auto-registration.

The exact-name exception is required because the package name contains `master-core-plugin-` preceded by `laravel-`. A broadened name-based rule would wrongly classify the Core Runtime as a plugin. The implementation must pin this with a shared golden-vector test.

### 24.5 Third-party package owner outcomes (6)

| # | Exact package name | Provider FQCN | Owner decision | Condition / note |
|---|---|---|---|---|
| 1 | `laravel/fortify` | `Laravel\Fortify\FortifyServiceProvider` | **APPROVED** | Direct Core Auth dependency; used for authentication flows. |
| 2 | `laravel/passkeys` | `Laravel\Passkeys\PasskeysServiceProvider` | **DEFER** | See 24.5.1. |
| 3 | `laravel/sanctum` | `Laravel\Sanctum\SanctumServiceProvider` | **APPROVED** | Direct Core Auth dependency; `auth:sanctum` routes. |
| 4 | `laravel/tinker` | `Laravel\Tinker\TinkerServiceProvider` | **APPROVED — developer-console risk retained** | Root production requirement; risk accepted by the owner. |
| 5 | `nesbot/carbon` | `Carbon\Laravel\ServiceProvider` | **APPROVED** | Laravel Framework transitive dependency. |
| 6 | `nunomaduro/termwind` | `Termwind\Laravel\TermwindServiceProvider` | **APPROVED** | Laravel Framework / Pail / Collision transitive dependency. |

#### 24.5.1 Passkeys condition

`laravel/passkeys` remains **DEFERRED**.

- It must not be classified as trusted.
- It must not be included in the approved provider classification inventory until a separate owner decision resolves its intended usage.
- The dependency must not be removed or modified by this recording.

Until the separate decision is recorded, a strict Option C production classification check would fail on Passkeys. This is a recorded implementation blocker, not an approval.

### 24.6 Development dependency decision

- **Production build mode:** `composer install --no-dev`.
- Development-only dependencies are excluded from production classification scope when the production build actually uses this mode.
- If development dependencies enter a production release, the applicable classification and verification rules apply to them.
- **Actual production build execution remains UNVERIFIED.** Current `vendor/composer/installed.json` reports `dev:true` and includes all 36 `packages-dev` entries. No production install, candidate, loader set or signature exists.
- This recording does not claim that a production build has been performed.

This is consistent with the previously approved OD-P04-BUILD-02 (Section 17.2), which approved `--no-dev` as the proposed production installation mode subject to verification.

### 24.7 Preserved unresolved technical matters

Owner approval of Decisions A-G does not resolve the following. They remain open implementation blockers or pending technical decisions:

| # | Open matter | Status |
|---|---|---|
| 1 | Final classification artifact location | **OPEN** — `bootstrap/core-dependency-classification.json` recommended but not formally approved. |
| 2 | Whether the artifact joins `REQUIRED_ARTIFACTS` | **OPEN** |
| 3 | Authenticated verified-bytes channel to the Provider Guard | **OPEN** |
| 4 | Whether an environment field is required | **OPEN** |
| 5 | Passkeys dependency resolution | **OPEN** — DEFERRED in 24.5.1 |
| 6 | Plugin-shaped package rejection policy | **OPEN** |
| 7 | Opt-in Core module production inclusion | **OPEN** |
| 8 | Tinker long-term production status | **OPEN** — current retention approved; long-term status not decided. |
| 9 | Binding classification to the production manifest and lock | **OPEN** |

These items must remain visible until separately decided and evidenced.

### 24.8 Status and authorization boundary

- **P-04 acceptance remains NO-GO.** This recording does not change the P-04 row in Section 2, which remains OPEN for implementation and acceptance evidence.
- **Implementation is NOT AUTHORIZED.** Package approval is classification approval, not implementation authorization.
- **Test execution is NOT AUTHORIZED.**
- **Plugin activation and execution remain DISABLED.**
- No PHP source, Composer manifest or lock, Vendor file, `.env`, Trust Set, signing key, manifest, cache, release or database change is authorized or performed by this recording.
- No signed classification artifact is created or authorized by this recording.
- The approval boundary in Section 7 and the implementation-authorization rule in Section 2.1 continue to apply.

### 24.9 Referenced records

- `project-management/reports/Part-17-P04-Final-Owner-Decision-Package.md`
- `project-management/reports/Part-17-P04-Provider-Metadata-Source-Compatibility-Review.md`
- `project-management/decisions/P04-Provider-Metadata-Policy.md`
- `project-management/decisions/P04-Trusted-Core-Dependency-Classification.md`
- `project-management/decisions/P04-Release-Classification-Contract.md`

## 25. P-04 technical architecture resolutions (P04-ARCH-OWNER-006)

**Decision ID:** P04-ARCH-OWNER-006  
**Recording date:** 2026-12-02  
**Provenance:** Owner authorization in task P04-ARCH-OWNER-RECORDING-006, based on `project-management/reports/Part-17-P04-Technical-Architecture-Resolution.md`. No approval date, signature or owner identity beyond the task provenance is asserted.  
**Decision status:** **OWNER APPROVED — T-01 THROUGH T-09**  
**Implementation authorization:** **NOT GRANTED**  
**P-04 acceptance:** **NO-GO**  
**Plugin activation / execution:** **DISABLED**

### 25.1 T-01 — Classification artifact location

**OWNER APPROVED:** use exactly `bootstrap/core-dependency-classification.json`.

- The artifact belongs to the release's authenticated signed inventory.
- The external Trust Set remains separate and unchanged.
- Existing bootstrap inventory scanning covers the path.
- Restricted `bootstrap/cache/` paths remain protected.
- No alternate unapproved artifact location is authorized.
- No classification artifact is created by this decision.

### 25.2 T-02 — Required artifact and validator

**OWNER APPROVED:** the classification artifact must be included in `REQUIRED_ARTIFACTS`, validated by a dedicated classification validator, and checked by the existing Release Integrity Verifier.

| Condition | Required result |
|---|---|
| Artifact missing | Fail closed with `inventory_incomplete` |
| Classification invalid | Fail closed with the appropriate classification code |
| Signature or artifact digest invalid | Fail closed through existing release-integrity behavior |

Both presence enforcement and semantic validation are required. Neither replaces the other.

### 25.3 T-03 — Authenticated verified-bytes channel

**OWNER APPROVED:** the Release Integrity Verifier must provide authenticated verification evidence to the Provider Metadata Guard.

- Verification result includes verified SHA-256 digests for the classification artifact and Composer metadata used by the guard.
- Evidence is bound to the exact verified release identity.
- Entrypoint verification precedes Composer autoload and Laravel bootstrap.
- The entrypoint passes authenticated evidence to bootstrap; the guard rejects absent, stale, or mismatched evidence before writing the provider manifest.
- The guard makes no independent trust decision from unverified Composer metadata.
- No plugin code loads during verification.

The concrete result fields/constants and transport remain an implementation detail subject to the approved requirement. No source change is authorized here.

### 25.4 T-04 — Environment binding

**OWNER APPROVED:** no per-package environment field is required in the classification artifact.

- Applicability is derived from authenticated release metadata and separate signed release identities.
- Production and development dependency scopes remain distinguishable through authenticated release evidence.
- `APP_ENV` is not a security trust boundary.
- The approved production `--no-dev` policy remains subject to actual production build evidence.

### 25.5 T-05 — Conditional Passkeys approval

**OWNER APPROVED WITH CONDITION:** `laravel/passkeys` is **CONDITIONALLY APPROVED — REQUIRED TRANSITIVE DEPENDENCY OF APPROVED FORTIFY**. This supersedes its earlier DEFER status in Section 24.5.1 and the prior decision-document revisions; those entries remain as historical records.

Conditions:

1. Fortify remains an approved production dependency.
2. Passkeys remains an exact-name dependency.
3. If its provider is present in the production release, Passkeys must be explicitly represented in the signed classification inventory.
4. Existing package identity, version, source-reference and digest verification apply.
5. Passkeys feature activation remains disabled unless separately authorized.
6. No wildcard trust is permitted.
7. Any future change to the dependency relationship requires a new owner decision.

This decision does not authorize removing, updating, installing or modifying Passkeys.

### 25.6 T-06 — Centralized Plugin Identity Policy

**OWNER APPROVED:** use one canonical plugin identity predicate, preserving the exact-name Core Runtime exception.

- `itassistance-bd/laravel-master-core-plugin-runtime` is an exact-name Core Dependency exception and must never be treated as an ordinary Plugin Package.
- Plugin-shaped but non-conforming packages are rejected during production release verification.
- Unclassified packages declaring providers fail closed.
- Laravel `dont-discover` remains defense-in-depth.
- No automatic plugin provider registration is authorized.

### 25.7 T-07 — Opt-in Core module inclusion

**OWNER APPROVED:** the classification artifact represents the exact installed provider-bearing package set for the target release.

- Approved but uninstalled packages do not appear as installed providers.
- Installed but unapproved provider-bearing packages fail closed.
- Opt-in modules are represented according to the actual release profile.
- Workspace and installed package parity must be verified.
- The CRUD Engine opt-in condition in Section 24.3 remains intact.

### 25.8 T-08 — Tinker production status

**OWNER APPROVED:** retain `laravel/tinker`'s approved classification subject to actual production inclusion.

- No Core component currently requires Tinker.
- Its developer-console risk remains documented.
- If excluded from production under `--no-dev`, it must not appear in the production classification set.
- Any future move to `require-dev` requires a separate dependency-change decision.
- This decision does not authorize removing or modifying Tinker.

### 25.9 T-09 — Production manifest and lock binding

**OWNER APPROVED:** classification evidence binds to the exact production dependency graph.

Required binding fields:

- `release_id`
- `build_identity`
- production manifest digest
- production lock digest
- installed inventory digest

Required validation:

1. Production dependency scope is explicit.
2. `dev:false` is verified.
3. `packages-dev` does not enter the production inventory.
4. Exact package identity, version and source reference are checked.
5. Dependency closure is verified.
6. Manifest, lock, installed inventory and classification agree.
7. Any mismatch fails closed.

No production build is performed or claimed by this approval.

### 25.10 Residual implementation and production blockers

The architecture decisions above do not resolve or satisfy these evidence requirements:

| Blocker | Status |
|---|---|
| Actual production `--no-dev` build execution | **UNVERIFIED** |
| Production candidate creation | **NOT PERFORMED** |
| Production manifest and lock generation | **NOT PERFORMED** |
| Actual production signature verification | **NOT PERFORMED** |
| Runtime/Audit Logs dependency-edge discrepancy | **UNRESOLVED** |
| Installed and workspace Vendor parity | **UNVERIFIED** |
| Production loader-set verification | **NOT PERFORMED** |

### 25.11 Authorization and status boundary

- Section 25 is the controlling owner decision for T-01 through T-09 and supersedes the corresponding OPEN statuses in Section 24.7. Residual production and implementation evidence blockers remain as listed in Section 25.10.
- This is architecture approval only; implementation, tests, production build, signing and deployment remain unauthorized.
- No PHP source, Composer manifest or lock, Vendor file, Trust Set, signing key, classification artifact, manifest, cache, release or database change is authorized by this section.
- P-04 remains **NO-GO** pending implementation and acceptance evidence.
- Plugin activation and execution remain **DISABLED**.

## 26. P-04 source implementation authorization — Stages 0–5

**Decision ID:** P04-IMPLEMENTATION-AUTHORIZATION-STAGES-0-5  
**Provenance:** Project Owner's explicit authorization in the task requesting this formal recording. No signature or approval identity beyond that provenance is asserted.  
**Status:** **OWNER APPROVED — SOURCE SCOPE AND STAGES 0–5 ONLY**  
**Reference scope:** `project-management/reports/Part-17-P04-Implementation-Authorization-Package.md`, Sections C–F, and the approved P-04 architecture in Sections 24–25 of this register.

| Authorization item | Formal decision |
| --- | --- |
| P-04 approved source scope | **APPROVED** |
| Stage 0 — Baseline and Preconditions | **APPROVED** |
| Stage 1 — Classification Artifact Schema and Validator | **APPROVED** |
| Stage 2 — Release Verifier Integration | **APPROVED** |
| Stage 3 — Canonical Package Classification | **APPROVED** |
| Stage 4 — Laravel Bootstrap Enforcement | **APPROVED** |
| Stage 5 — Dependency Graph and Inventory Consistency | **APPROVED** |
| Stage 6 — Security Regression Tests | **NOT AUTHORIZED** |
| Stage 7 — Production Candidate Qualification | **NOT AUTHORIZED** |
| Stage 8 — Production Build and Signing | **NOT AUTHORIZED** |
| Independent Security Review | **REMOVED — SUPERSEDED BY SECTION 30** — Claude AI-assisted security audit replaces mandatory human independent review; security testing and audit evidence remain mandatory. |
| Final P-04 Acceptance | **NOT APPROVED — NO-GO** |

This authorization permits only the proposed source implementation scope and ordered Stages 0–5, subject to the approved architecture and security invariants. It does not itself perform or accept those stages. Stage 6 test creation/execution and Stages 7–8 production operations retain separate owner gates. This recording task is documentation-only and does not authorize source changes during the recording.

The earlier Option C, individual package decisions, conditional Passkeys rule, exact-name Plugin Runtime Core exception, CRUD Engine opt-in, Tinker risk, strict fail-closed policy, signed inventory requirement, Release Integrity Verifier reuse and T-01–T-09 architecture decisions remain unchanged. Section 25's statement that *that section* grants no implementation authority remains historically accurate; this later, narrower Section 26 records the new source authorization. No Composer/Vendor operation, production `--no-dev` build, manifest/lock generation, release creation, signing, Trust Set or key change, deployment, migration, plugin installation, registration, loading, activation or execution is authorized by this decision.

P-04 remains **NO-GO** until separately authorized implementation, verification, documented Claude AI-assisted security audit with required evidence, and final owner acceptance are complete. Mandatory human independent review is removed by Section 30. Plugin activation and execution remain **DISABLED**.

## 27. P-04 Stage 3 expanded file scope — formal owner decision recording

**Decision ID:** P04-STAGE3-SCOPE-EXPANSION-007
**Status:** **OWNER APPROVED — STAGE 3 SCOPE ONLY**
**Provenance:** Project Owner's explicit approval in the task recording the expanded Stage 3 file scope for P-04 Canonical Package Classification. No approval date, signature or owner identity beyond that provenance is asserted.
**Reference scope:** `project-management/reports/Part-17-P04-Stage-3-Scope-Resolution-and-Stage-4-Handoff.md`, read in full for this recording.
**Implementation status:** **NOT AUTHORIZED by this recording.** This section records a file-scope decision only.

### 27.1 Owner decision

The owner approved the expanded Stage 3 file scope for P-04 Canonical Package Classification. This resolves the exact scope ambiguity recorded in the Stage 3 scope-resolution report: the prior narrower Stage 3 task prohibited edits to the release verifier and Stage 1 validator, which are required to consolidate the security-sensitive package identity predicates.

This decision does not change, reopen or replace Sections 24, 25 or 26. It narrows only the file scope of Stage 3 within the already approved Stages 0–5 source authorization.

### 27.2 Exact approved Stage 3 file scope

Stage 3 may modify exactly these four files/components for canonical identity/classification consolidation:

| # | Exact file | Component |
|---|---|---|
| 1 | `bootstrap/release_integrity.php` | Release Integrity Verifier |
| 2 | `bootstrap/core_dependency_classification_validator.php` | Stage 1 Classification Artifact Validator |
| 3 | `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php` | Plugin Discovery |
| 4 | `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | Provider Guard |

All four paths were verified to exist during this recording. No other file is added to the Stage 3 scope by this decision.

### 27.3 Canonical API decision

`MasterCorePackageClassification` is the canonical package classification API.

It is to be defined in the existing pre-autoload verifier file `bootstrap/release_integrity.php`, at the exact path established in `project-management/reports/Part-17-P04-Stage-3-Scope-Resolution-and-Stage-4-Handoff.md`.

The four authorized components may be changed to use this canonical identity/classification logic. The exact Stage 1 policy map remains the sole package trust list. No second allowlist, wildcard trust or new package approval is created by this decision.

### 27.4 Stage 3 exclusions

Stage 3 must not:

- modify HTTP or CLI entrypoints;
- modify bootstrap provider-loading enforcement;
- change provider loading order;
- enable provider registration or plugin activation;
- change plugin execution behavior;
- implement the Stage 4 verifier-evidence handoff;
- implement Stage 5 dependency-graph verification;
- run Stage 6 security or integration tests;
- perform production qualification, release building, signing or deployment.

### 27.5 Stage 4 and Stage 5 boundaries

Stage 4 remains responsible for authenticated verifier-result handoff to the Provider Guard and for enforcement before provider loading. Any guard change beyond pure identity/classification consolidation, including evidence acquisition, digest rechecking, protected cache-write enforcement or direct-bootstrap rejection, belongs to Stage 4.

Stage 5 remains responsible for dependency-graph verification. Stage 6 tests, Stage 7 production qualification and Stage 8 production build/signing remain separately unauthorized.

### 27.6 Preserved decisions and invariants

All previously approved package decisions and exact package identities are preserved:

- ten `example/laravel-master-core-*` Core approvals;
- `itassistance-bd/laravel-master-core-plugin-runtime` as an exact-name Core exception only, never an ordinary Plugin Package, with no wildcard exception;
- approved third-party packages under their recorded individual decisions;
- `laravel/passkeys` conditionally approved only as the required transitive dependency of approved Fortify, subject to its recorded restrictions;
- CRUD Engine opt-in restriction;
- Tinker developer-console risk classification;
- strict fail-closed behavior;
- Laravel `dont-discover` as defense in depth.

No package approval grants plugin execution or provider auto-registration permission.

### 27.7 Status and authorization boundary

- **P-04 final acceptance remains NO-GO.**
- **Plugin activation and execution remain DISABLED.**
- This recording authorizes documentation only. It does not itself modify source, run PHP, run tests, run Composer, generate artifacts, sign, deploy or enable any plugin.
- Exact Stage 3 source changes remain subject to a separate implementation task performed under Section 26 and this scope decision.

## 28. P-04 Stage 6 security and integration test authorization

**Decision ID:** P04-STAGE6-TEST-AUTHORIZATION-008
**Status:** **OWNER APPROVED — STAGE 6 SECURITY AND INTEGRATION TEST EXECUTION**
**Provenance:** Project Owner's explicit approval in the task recording the Stage 6 test authorization. No approval date, signature or owner identity beyond that provenance is asserted.
**Reference scope:** `project-management/reports/Part-17-P04-Stage-6-Test-Authorization-and-Coverage-Assessment.md`.
**Implementation / test execution status:** this section records authorization only; it does not itself implement or execute any test.

### 28.1 Owner decision and precedence

The owner approved Stage 6 Security and Integration Test implementation and execution, bounded to the 24 scenarios documented in the Stage 6 assessment report and to the restrictions recorded in this section.

Section 26's "Stage 6 — Security Regression Tests: NOT AUTHORIZED" entry remains a historical record. This later, narrower decision authorizes Stage 6 test execution only within the explicit scope below. Sections 24, 25, 27, all package decisions, the Stage 3 canonical classification API, the Stage 4 authenticated evidence contract and the Stage 5 dependency verification policy are unchanged.

### 28.2 Approved test scope

The owner approved:

1. implementation and execution of the 24 test scenarios in the Stage 6 assessment;
2. updating only the explicitly authorized test files listed in 28.3;
3. repair of stale test fixtures affected by Stages 1–5;
4. tests for forged, constructed, cloned and serialized verifier evidence;
5. tests for authenticated evidence and digest verification;
6. tests for HTTP and CLI entrypoint enforcement;
7. tests for provider registration ordering;
8. tests for production dependency graph closure and reference consistency;
9. tests for all documented package classification conditions;
10. tests for fail-closed behavior for missing, malformed or inconsistent evidence.

### 28.3 Authorized test-file boundaries

Only these existing test files are authorized for modification:

| # | Exact file |
|---|---|
| 1 | `tests/Unit/ReleaseIntegrityVerifierTest.php` |
| 2 | `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` |
| 3 | `packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php` |
| 4 | `packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php` |
| 5 | `packages/core/plugin-runtime/tests/Feature/PluginRuntimeProviderBootstrapTest.php` |

No production source file, Composer manifest, lockfile, Trust Set, signing key, release artifact, cache, environment file or CI workflow is authorized by this decision. Any additional test file, fixture path or source change requires a separate owner decision.

### 28.4 Mandatory execution restrictions

- Use disposable temporary fixtures only.
- Use temporary directories and ephemeral signing keys.
- Do not use production credentials, keys, databases or release artifacts.
- Do not modify real user project data.
- Run only the filtered PHPUnit commands documented in 28.5.
- Preserve test evidence and execution logs.
- Stop immediately if a test touches an unauthorized path or production resource.
- Do not execute plugin activation or plugin functionality.
- Do not deploy or sign a production release.

### 28.5 Permitted filtered PHPUnit execution

The only approved commands are:

- `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration phpunit.xml --do-not-cache-result --filter ReleaseIntegrityVerifierTest`
- `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration packages\core\plugin-runtime\phpunit.xml --do-not-cache-result --filter PluginProviderMetadataGuardTest`
- `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration packages\core\plugin-runtime\phpunit.xml --do-not-cache-result --filter 'ProviderGuardComposerInstallationTest|IsolatedPluginPackageBootstrapTest|PluginRuntimeProviderBootstrapTest'`

For the plugin-runtime commands, `PLUGIN_RUNTIME_TEST_SOURCE=workspace` may be set for the process only. No Composer command, full unfiltered suite run or additional test target is authorized.

### 28.6 Evidence retention and stop conditions

Test evidence must be retained: command, runtime versions, fixture provenance and hashes, JUnit or log output, failures, errors and skips. Evidence must not include secret material.

Execution stops immediately if:

- a test writes outside its disposable fixture directory;
- a production DB, credential, key, Trust Set, release artifact or host `.env` is accessed;
- plugin activation, plugin loading or plugin execution occurs;
- an unauthorized file is modified;
- an unexplained side effect or target mismatch appears.

### 28.7 Explicit exclusions

The following remain unauthorized:

- CI workflow changes;
- production qualification;
- production release build;
- production signing;
- deployment;
- plugin activation;
- plugin execution;
- changes to package approval policy;
- changes to the canonical classification API;
- changes to the Stage 4 authenticated trust contract;
- changes to the Stage 5 dependency verification policy;
- Stage 7 production candidate qualification;
- Stage 8 production build and signing.

### 28.8 Status boundary

- P-04 final acceptance remains **NO-GO** until all required implementation, test, production, security review and owner-acceptance gates pass.
- Plugin activation and execution remain **DISABLED**.
- Authorization of Stage 6 tests is not evidence that those tests have passed.

## 29. P-04 Stage 7 production qualification decisions

**Decision IDs:** P04-STAGE7-D01 through P04-STAGE7-D12
**Provenance:** Project Owner's explicit decisions supplied in the task recording the Stage 7 qualification decisions. No approval date, signature, custodian identity, reviewer identity, credentials or host endpoint is invented.
**Reference report:** `project-management/reports/Part-17-P04-Stage-7-Owner-Decision-Package.md`
**Status:** **PARTIALLY APPROVED — D-01, D-02, D-03, D-04, D-05, D-08, D-10, D-11, D-12 APPROVED; D-06, D-07, D-09 PENDING**
**Stage 7 execution:** **NOT AUTHORIZED by this section** — a separate execution authorization is still required.
**P-04 acceptance:** **NO-GO**

### 29.1 D-01 — PHP qualification matrix — OWNER APPROVED

- Initial qualification target: **PHP 8.4.28**.
- Remaining qualification targets: **PHP 8.3.37** and **PHP 8.5.12**.
- The full PHP matrix must not be claimed qualified until each version has required evidence.
- The owner's existing PHP installation does not need to be replaced for this decision.

### 29.2 D-02 — Oracle MySQL qualification environment — OWNER APPROVED — REMOTE DISPOSABLE ENVIRONMENT ONLY

**Critical owner constraint:** the owner cannot install Oracle MySQL or another MySQL Server on the local PC. No local installation is requested, approved or performed.

Approved approach:

1. Keep the existing XAMPP MariaDB 10.11.16 environment unchanged for local development.
2. Do not install Oracle MySQL locally.
3. Do not install a separate local MySQL Server.
4. Investigate a temporary hosted runner with a disposable Oracle MySQL 8.4.13 LTS service or container for qualification.
5. Prefer an ephemeral GitHub-hosted environment if it can meet approved isolation and evidence requirements.
6. Do not create or modify CI workflows without separate authorization.
7. Do not purchase or provision a permanent VPS, cloud server or managed database.
8. Do not connect qualification to production databases or credentials.
9. If no approved temporary Oracle MySQL environment can be obtained, Oracle MySQL qualification remains **BLOCKED**.

MariaDB 10.11.16 results must remain separately identified and must never be presented as Oracle MySQL 8.4.13 qualification. The MySQL qualification requirement is not weakened because local installation is unavailable.

### 29.3 D-03 — Composer scripts and plugins policy — OWNER APPROVED

- Strict deny-all policy for Composer scripts and plugins.
- No unapproved Composer plugin or script execution.
- Vendor-internal script requirements must be inspected and documented.
- No exception is silently allowed; any exception requires a separate documented owner decision.

### 29.4 D-04 — Production manifest and lock profile — OWNER APPROVED

- Use a separately reviewed production manifest and matching lock profile.
- Preserve exact package identities, versions and references.
- Do not modify the existing development manifest or lock file as an undocumented workaround.
- Production-profile creation must follow the approved release architecture.

### 29.5 D-05 — Production dependency installation — OWNER APPROVED

- Use production `--no-dev` installation.
- Preserve the approved scripts/plugins restrictions.
- Verify `dev:false`.
- Verify exact dependency identities, versions, references and closure.
- Retain installation evidence.

### 29.6 D-06 — Signing key custody — PENDING — CUSTODIAN IDENTITY REQUIRED

- Controlled signing-key custody is required, but no production signing key is generated.
- No custodian identity is invented.
- The final custodian and access procedure are recorded only after explicit identification and approval.

### 29.7 D-07 — External pinned Trust Set — PENDING — TRUST SET OWNER REQUIRED

- An external pinned Trust Set is required and must remain separate from the candidate release.
- No production Trust Set is created, signed or published by this decision.
- No Trust Set owner or custody arrangement is invented.

### 29.8 D-08 — Candidate and evidence directory — OWNER APPROVED

- Use a dedicated isolated candidate and evidence directory.
- Keep it separate from the working project tree.
- Preserve existing user files and working-tree changes.
- Never use destructive cleanup operations.
- Temporary fixtures and candidate artifacts are confined to the approved isolated directory.

### 29.9 D-09 — Independent security reviewer — SUPERSEDED BY SECTION 30

- Independent security review remains mandatory.
- No reviewer identity is assumed or invented.
- Independent review is not claimed complete.
- The reviewer is recorded only after explicit owner identification and approval.
- **Superseded by Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** mandatory human independent review and reviewer identity are removed project-wide. Claude AI-assisted security audit with documented findings replaces this requirement; security testing and audit evidence remain mandatory. This entry is historical and is not a current blocker.

### 29.10 D-10 — Stage 6 skips and warnings — OWNER APPROVED

- Preserve the existing Stage 6 results.
- Document all platform-specific skips, Composer-install skip, bootstrap skips, warnings and deprecations.
- Resolve applicable gaps through approved isolated qualification checks.
- Do not modify security controls merely to eliminate warnings.
- Do not claim unexecuted scenarios passed.

### 29.11 D-11 — Vendor/workspace guard divergence — OWNER APPROVED

- Investigate the divergence using a verified production-shaped candidate.
- Remove or resolve process-local autoload remapping through the approved candidate architecture.
- Do not modify the existing Vendor directory as a workaround.
- Do not weaken authenticated evidence checks.
- Do not change source files without appropriate implementation authorization.

### 29.12 D-12 — Reproducible builds — OWNER APPROVED

- Require two independent builds from the same approved source revision and build profile.
- Compare required canonical release evidence and artifact digests.
- Document non-deterministic outputs.
- Do not sign or publish production releases during this decision-recording task.

### 29.13 Local environment protection

The owner cannot install Oracle MySQL or a separate MySQL Server locally. The existing XAMPP MariaDB environment remains unchanged. Any Oracle MySQL qualification must use a separately approved disposable remote environment; if unavailable, qualification remains pending. No local MySQL installation is a prerequisite for continuing unrelated Laravel Master Core work.

### 29.14 Authorization and status boundary

- Stage 7 execution is **not** authorized by this section; a separate execution authorization is required.
- Stage 8 production build and signing remain separately unauthorized.
- Deployment remains unauthorized.
- Plugin activation and execution remain **DISABLED**.
- P-04 final acceptance remains **NO-GO**.
- No package approval policy is broadened.
- No Stage 3 canonical classification or Stage 4/5 security contract is weakened.
- No production credentials, keys or databases are used for disposable qualification.
- D-06, D-07 and D-09 remain **PENDING** and are not approved by this section.

## 30. Project-wide security review policy — human independent review removed

**Decision ID:** `P04-HUMAN-REVIEW-REMOVAL-009`
**Status:** **OWNER APPROVED — HUMAN INDEPENDENT REVIEW REMOVED**
**Provenance:** Project Owner's explicit decision supplied in the task recording this project-wide policy change. No approval date, signature, reviewer identity, signer identity or custody arrangement is invented.
**Scope:** Project-wide, including P-04 Plugin System architecture, Stage 7 production qualification, Stage 8 production build/signing and all active acceptance checklists.

### 30.1 Owner decision

1. Mandatory **human independent security review** is removed from the Laravel Master Core project.
2. Appointment of an external human security reviewer is not required.
3. **Claude AI** is the designated AI-assisted security review tool.
4. Security testing, vulnerability assessment and audit evidence remain mandatory under the approved project requirements.
5. Claude AI findings must be documented with severity and affected components.
6. Critical and high-severity findings must be resolved or explicitly accepted by the owner before acceptance.
7. AI-assisted review must not be described as human independent certification.
8. The owner retains final approval authority.
9. Section 29 D-09 (named independent security reviewer) is **superseded** by this decision. It is not a current blocker.
10. All unrelated approved decisions remain unchanged.

### 30.2 Claude AI-assisted review process

- Use a separate Claude AI session from the implementation session.
- Provide relevant source files, architecture decisions and test evidence.
- Request hostile security analysis and bypass attempts.
- Cover verifier authenticity, digest checks, Provider Guard, dependency graph, HTTP/CLI enforcement and release signing.
- Record findings with severity and affected components.
- Require remediation or explicit owner disposition for critical and high findings.
- Preserve the AI-assisted audit report as acceptance evidence.
- Do not claim Claude AI provides human certification or guarantees security.

### 30.3 Effect on stages and acceptance

- Stage 7 entry requirements no longer require a human reviewer identity or external reviewer appointment; they require the documented Claude AI-assisted security audit and preserved audit evidence.
- P-04 acceptance no longer treats human independent review as a gate; it still requires all security testing, vulnerability assessment, audit evidence, remediation/disposition of critical and high findings, and owner approval.
- Stage 8 requirements do not reintroduce the removed human review requirement.
- D-06 signing custodian and D-07 Trust Set owner remain pending under Section 29; this decision does not resolve them.
- Stage 7 execution remains separately unauthorized; P-04 remains **NO-GO** until remaining acceptance requirements are satisfied.
- Plugin activation and execution remain **DISABLED**.

## 31. P-04 Stage 7 D-06 and D-07 owner approval

**Decision IDs:** `P04-STAGE7-D06` and `P04-STAGE7-D07`
**Status:** **OWNER APPROVED**
**Responsible role:** Project Owner
**Provenance:** Project Owner's explicit acceptance of both responsibilities supplied in the task recording this decision. No personal or legal identity, approval date, signature, key location, hardware, secret, password, custody mechanism or Trust Set location is invented.
**Effect:** This section supersedes the PENDING status of D-06 and D-07 in Section 29 and the residual pending reference in Section 30.3. Section 29 and Section 30 text is preserved as historical record.

### 31.1 D-06 — Signing key custodian — OWNER APPROVED

The Project Owner explicitly accepts responsibility for signing key custody and approval of authorized signing operations.

Boundaries:

- Private signing keys must remain protected.
- No private key may be committed to the repository.
- No key generation, import, export, rotation or signing operation is authorized by this decision alone.
- Actual key storage and access arrangements must be documented and verified before any signing operation.
- Signing operations require their own explicit authorization.
- Key compromise, revocation and rotation must follow a documented procedure.

### 31.2 D-07 — External Trust Set owner — OWNER APPROVED

The Project Owner explicitly accepts responsibility for ownership and approval of the External Trust Set.

Boundaries:

- Trust-anchor additions and removals require explicit owner approval.
- Trust Set changes must be versioned and auditable.
- Integrity verification is mandatory.
- Trust Set ownership does not automatically grant signing-key access.
- No Trust Set creation, modification, publication or replacement is authorized by this decision alone.

### 31.3 Preserved decision boundaries

D-06 and D-07 approval does **not** mean:

- Stage 7 execution is authorized;
- CI or GitHub Actions changes are authorized;
- MySQL image provenance has been approved;
- remote runner availability has been verified;
- a production release candidate exists;
- reproducible builds have passed;
- signing or deployment is authorized;
- P-04 is accepted;
- plugin activation or execution is enabled.

These statuses remain separate and must not be inferred from this decision. Stage 7 execution remains separately unauthorized. P-04 remains **NO-GO**. Plugin activation and execution remain **DISABLED**.

## 32. P-04 Stage 7 Docker Hub Official MySQL image source selection

**Decision ID:** `P04-MYSQL-IMAGE-PROVENANCE-APPROVAL-010`  
**Title:** Docker Hub Official MySQL 8.4.13 Image Source Selection  
**Status:** **OWNER APPROVED — CONDITIONAL**  
**Approval basis:** The Project Owner explicitly approved the Docker Hub Official MySQL image `mysql:8.4.13` and explicitly stated that Stage 7 execution is **NOT AUTHORIZED**. This section supersedes the image-source PENDING status recorded before this decision; historical assessments remain unchanged.

### 32.1 Approved selection and unverified evidence

- **Approved source:** Docker Hub Official MySQL Image.
- **Approved repository/tag:** `mysql:8.4.13` (Docker Hub `docker.io/library/mysql:8.4.13`).
- **Exact immutable SHA-256 image digest:** **PENDING VERIFICATION**. No digest is approved or recorded by this decision.
- **Target platform:** **PENDING VERIFICATION**. No platform is approved as an observed image/runner fact by this decision.
- **Publisher/source identity:** **REQUIRED TO VERIFY AND RECORD BEFORE USE**. The prior [image provenance assessment](../../project-management/reports/Part-17-P04-Stage-7-MySQL-Image-Provenance-Assessment.md) identifies Docker Hub's Official Image listing; that listing does not establish an Oracle image signature.
- **Signature, provenance attestation and published SBOM for the exact digest:** **NOT VERIFIED**. Record their presence, absence or inability to verify from actual evidence; do not infer cryptographic authenticity from an Official Image label or a generated SBOM.
- **Image integrity verification:** **REQUIRED BEFORE ANY QUALIFICATION USE**.

### 32.2 Mandatory conditions before qualification use

1. Verify the exact image SHA-256 digest through authoritative read-only registry metadata or a separately authorized controlled retrieval process. Record both the image index and selected-platform manifest digest where applicable; do not copy an unverified digest.
2. Verify and record the target platform and that the selected manifest matches it.
3. Verify and record Docker Hub repository identity, Official Image source and publisher information.
4. Assess available signature, attestation, SBOM and other integrity evidence for the **exact selected digest**, including explicit limitations when evidence is unavailable. Do not claim an Oracle signature without proof.
5. Pin the verified immutable digest in qualification evidence before use. Retain retrieval date, authoritative source, repository, tag, digest, platform, verification method and sanitized supporting metadata.
6. Require a new owner approval if the repository, tag, digest or platform changes. Any mismatch or incomplete prerequisite prevents qualification use.

### 32.3 Authorization boundary

This approval selects **image source and tag only**, subject to §32.2. It does **not** authorize pulling, running or using the image; container creation; registry-credential access; CI/workflow modification or dispatch; Stage 7 execution or MySQL qualification; source, Composer or Vendor changes; signing-key or Trust Set operations; production release build/signing or deployment; P-04 GO; or plugin activation or execution. The approved D-02 remote-disposable-environment restriction in §29.2 remains in force. Stage 7 execution is **NOT AUTHORIZED**; P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.

## 33. Local Core Development Bootstrap Exception

**Decision ID:** `LOCAL-CORE-DEVELOPMENT-BOOTSTRAP-EXCEPTION-011`  
**Title:** Local Core Development Bootstrap Exception  
**Status:** **OWNER APPROVED**  
**Approval basis:** The Project Owner explicitly approved the narrowly scoped development exception in the task recording this decision.

### 33.1 Approved scope and selector

- **Scope:** Normal Laravel Master Core and Admin application bootstrap in the explicitly configured local development environment only.
- **Required selector:** `MASTER_CORE_RELEASE_VERIFICATION_MODE=development`.
- **Required environment:** `APP_ENV=local` together with the explicit development selector. `APP_ENV` alone is never a trust boundary and does not authorize the exception.
- **Required result:** The actual `MasterCoreReleaseIntegrityVerifier` must issue a non-production result for this mode. Only that verifier-issued object, authenticated by object identity and bound to the current local environment, may use this exception.

### 33.2 Preserved security boundaries

- The development result authorizes Core/Admin bootstrap only. It is never production verification evidence and cannot create or satisfy `MasterCoreVerifiedReleaseEvidence`.
- Third-party plugin provider metadata remains excluded from Laravel provider discovery and registration in development mode.
- Plugin activation and execution remain **DISABLED**.
- Production bootstrap continues to require genuine authenticated production evidence and remains fail-closed for missing, invalid, forged, stale or mismatched evidence.
- Changing the explicit selector or local environment after result issuance invalidates development-result acceptance.
- Caller-created, forged, cloned or manually constructed result objects are never accepted.
- No broad exception, wildcard trust, or caller-controlled bypass is authorized. Existing Stage 4 production behavior and release-integrity checks remain unchanged.

### 33.3 Authorization boundary

This decision authorizes only the source and focused test changes necessary to implement and verify this local Core/Admin development path, plus the existing progress-report update. It does not authorize production qualification, Stage 7/8 work, signing, Trust Set changes, deployment, unrelated modules, plugin activation or execution. P-04 remains **NO-GO**.

## 34. Part 17.2 Persistence and Lifecycle Implementation Authorization

**Authorization date:** 2026-12-03  
**Status:** **OWNER AUTHORIZED — BOUNDED IMPLEMENTATION**  
**Authority:** Project Owner, attachment `OWNER AUTHORIZATION — PART 17.2 Persistence & Lifecycle Implementation`.

### 34.1 Authorized scope

The owner authorizes inspection and bounded modification of existing Part 17.2 persistence, repository, service, lease, lifecycle, audit, migration and test files where required by the approved architecture. This includes focused tests for transitions, duplicate/conflicting operations, transaction consistency, lease/concurrency boundaries, audit integrity, failure handling and fail-closed behavior. The existing execution progress report is the sole progress-report destination. Existing package boundaries and public contracts remain in force.

Migration/DDL development is authorized only to the extent that the exact schema choice is already settled by approved architecture. No new schema decision may be inferred. If prior decisions conflict or exact columns/constraints remain ambiguous, implementation must stop at that schema item and record it. This authorization does not itself accept the proposed exact DDL or erase the technical qualification requirements recorded in §19 and the Runtime DDL proposal.

### 34.2 Database and security limits

No migration or other database mutation may target either existing XAMPP database, a production/shared database, or an unverified persistent target. Tests may use isolated in-memory or temporary test-owned resources only. Persistent MySQL/MariaDB acceptance still requires separate authorization, exact target/account scope, verified backup and recovery plan, and approved commands.

Production activation, plugin execution/dispatch, trusted cache publication, production signing/deployment, Trust Set/signing-key changes, Provider Guard or Release Integrity Verifier weakening, forged evidence, implicit trust, and wildcard provider registration remain prohibited. P-04 remains **NO-GO**.

### 34.3 Initial implementation checkpoint

The existing checkout already contains the Part 17.2 snapshot repository, operation admission, lifecycle writer/state machine, persistent lease manager, runtime audit path, Runtime and audit migrations, and focused tests. This source inventory is not acceptance. The exact Runtime DDL proposal still lists unresolved exact nullability/state constraints, digest canonicalization, foreign-key/index details, migration recovery and target-engine behavior (§19 and `phase17-runtime-ddl-contract-proposal.md`). Accordingly, this authorization checkpoint does not invent or change those schema decisions. Local checkpoint evidence: 23 source/contract tests passed (85 assertions); 80 focused Laravel-backed isolated tests passed (326 assertions); PHP syntax passed for 133 scoped files. No persistent database was accessed or mutated. See the execution progress report's Part 17.2 checkpoint for test invocation details and remaining gates.

## 35. Part 17.2 exact DDL decision resolution checkpoint

**Date:** 2026-12-03  
**Current status:** **DDL DESIGN READY FOR IMPLEMENTATION; ENGINE QUALIFICATION AND DATABASE ACCEPTANCE PENDING**  
**Basis:** Owner authorization §34 and the subsequent bounded exact-DDL resolution task.

**Status update:** The pre-authorization recommendations in §§35.1–35.2 are superseded by the explicit owner authorization dated 2026-12-03 and the adopted decisions in §35.3 below. They remain historical rationale only where the selected decision below differs.

This is a technical resolution record, not a new Owner disposition of unresolved OR-01 through OR-10. The owner authorized implementation only where the approved architecture settles the choice and expressly required unresolved conflicts or ambiguity to be reported. Recommendations below are not owner approval. Existing source and the 23 + 80 passing isolated tests from §34.3 are reused; tests were not repeated for this documentation task.

### 35.1 Resolved baseline and recommended exact choices

| Topic | Resolved from current contract/source | Exact recommended DDL/design choice |
|---|---|---|
| Columns, nullability, defaults | Use the ten-table Runtime migration as the current column/type/nullability baseline. It permits incomplete registry metadata, while activation identity is complete/non-null. Operations retain nullable state/result/fence fields; lease owner/operation/expiry are nullable as a tuple; release/artifact verification time and node evidence references are nullable. Singleton generation and lease fence default to zero; handler `enabled` defaults true in current source. | Preserve the declared baseline and seeds `(singleton_id=1,generation=0,schema_version=1)` and `(lease_id=1,owner_id=NULL,operation_id=NULL,expires_at=NULL,fencing_token=0)`. Use application checks for cross-row and per-operation-state shapes. Do not infer new field nullability or CHECKs. Owner must explicitly accept the exact per-column matrix and operation-state/nullability matrix under OR-01. The `enabled=true` default is not execution authority; recommend changing it to false only if the owner confirms the field means dispatch eligibility. Until then keep runtime dispatch absent/disabled and treat this as an explicit unresolved default decision. |
| Lifecycle state vocabulary | `RuntimeOperationType`: `install`, `activate`, `deactivate`, `upgrade`, `rollback`, `uninstall`, `recovery`. `RuntimeOperationStatus`: `admitted`, `running`, `succeeded`, `failed`, `unknown`. Activation: `active`, `inactive`. Actor vocabulary is `web_user`, `cli_operator`, `system`. Existing migration checks operation type/result/actor and activation state. | Preserve only those closed vocabularies and current check constraints. `unknown` is nonterminal and reconciliation-only. Current readers accept only a release row whose state is `verified` and whose verifier evidence matches; a row/status is never independent verification. Exact allowed states for release, artifact set, node readiness and contribution validation are not defined by closed source enums. Recommend no new lifecycle values or writer semantics; leave these as metadata statuses and fail closed in consumers until an owner-approved allowlist exists. OR-01/03 acceptance of state-shape constraints remains open. |
| Digest canonicalization | Package content is SHA-256 over a sorted map of normalized relative paths to each regular file's SHA-256, JSON encoded with `JSON_UNESCAPED_SLASHES`; symlinks/non-files fail closed and `signature.json` is included. Plugin manifest digest is SHA-256 of the exact validated `plugin.json` bytes. Request fingerprint uses the fixed ordered scalar field map in `RuntimeLifecycleRequest::fingerprint()` with `JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE`. Cache evidence digest uses sorted package/record keys and the exact five-key JSON payload in `RuntimeCacheConsistencyVerifier::digest()`. | Keep each digest domain separate. Store SHA-256 digests as lowercase ASCII-binary `CHAR(64)` where already declared; validate lowercase 64-hex in application code. Do not add a digest CHECK until exact MySQL behavior is qualified. The canonical inputs for `manifest_set_sha256`, `route_sha256`, `config_sha256`, `set_sha256`, and `payload_sha256` have no current producer contract; the contribution validator validates data shape but does not canonicalize/hash payloads. Recommended option: do not use or accept those fields as verification evidence until their per-domain byte/serialization contract is separately defined. OR-02 remains unresolved for these fields; no RFC-8785 or other new canonicalization is inferred. |
| Foreign keys/deletion | Current migration declares restrictive-delete FKs: operations→plugin; activation→composite registry identity, release, and `(operation_id,plugin_id)`; artifact set→release; node cache→release/artifact set; contribution→plugin. No cascades or SET NULL actions are declared. Release→operation/fence and lease→operation are currently checked by application/runtime relationships, not FKs. | Preserve all current relationships and never cascade/delete referenced operation, release, registry, artifact or contribution history. Recommendation: explicitly use `ON UPDATE RESTRICT ON DELETE RESTRICT` for every identity FK. Do not add lease/release composite FKs without owner acceptance of exact key shape and nullable-fence behavior; enforce those cross-row identities in the transaction/read path. OR-04 still requires approval of the exact action/key matrix and target-engine proof. |
| Unique keys/indexes | Current migration has the exact PK/unique/index declarations captured in proposal §2.1; they support canonical identity, idempotency, operation/plugin binding, lease operation uniqueness, release operation/fence, artifact operation/fence/generation, activation state/generation, node readiness/release scans, contribution status/kind scans, and handler contract identity. Audit indexes support plugin timeline, operation lookup, and one terminal-success event per operation. | Preserve the current named constraints/indexes; add no speculative performance indexes. Nullable registry identity tuple uniqueness is not a substitute for complete identity: MySQL permits multiple unique-key rows containing NULL, while package uniqueness and application eligibility remain required. Validate exact nullable-unique behavior, index byte limits, generated-column uniqueness and query justification on Oracle MySQL 8.4.13. OR-05 remains unaccepted until this evidence and exact inventory review. |
| Lease and concurrency | Approved §20.2 fixes singleton-first lock order; one global lease row, 120-second lease, renewal every 30 seconds, database UTC time, monotonically increasing fence, owner/operation/fence checks. Existing code refuses to take over any nonempty lease tuple, including an expired lease, until explicit reconciliation. | Keep singleton/fence bounds at signed `PHP_INT_MAX`; require tuple all-null or all-present; expiry alone never authorizes takeover. Never use client clock or timeout-only contention proof. SQLite tests are unit evidence only. OR-10 remains blocked until a privilege-compatible observer directly proves the same singleton record lock and wait edge for all four required races. |
| Audit integrity/append-only | §§22.3–22.6 approve dedicated `master_core_plugin_runtime_audit_events`, same `plugin_runtime` physical schema/PDO transaction, generated nullable terminal-success operation key plus unique index, and first-release append-only/no purge policy. Current migration has bounded event/outcome/result/actor/reason checks and no operation FK. | Preserve the approved table, fields, named connection, unique-success key and no-FK history boundary. Runtime code has insert-only behavior; no Runtime update/delete/purge path. Physical append-only enforcement requires separately reviewed least-privilege database grants; do not modify accounts here. OR-09 same-schema/PDO, rollback, commit and ambiguous-outcome evidence remains deferred. |
| Migration order/recovery | Runtime base migration creates parents before dependent tables and seeds singleton/lease last; Publication is a separate migration; dedicated Runtime audit migration is later and pinned to `plugin_runtime`. Runtime and audit `down()` methods are forward-only. | Preserve filename order: Runtime base `2026_11_23`, Publication `2026_11_28`, Runtime audit `2026_12_02`; do not combine their ownership/rollback. On partial/uncertain MySQL DDL, stop; do not retry or roll back. Under a separate exact target/recovery authorization, inspect server/schema, actual objects/data, migration ledger and dependencies; prepare reviewed additive forward reconciliation, verify exact schema, and reconcile migration status only after physical verification. No automatic repair/drop is approved. OR-06 still requires an exact dependency/failure-recovery specification and qualification. |
| Engine boundary | Migrations pin Runtime tables to InnoDB and `plugin_runtime`; snapshot reads require MySQL or unit-test SQLite and set `REPEATABLE READ`; lease uses `UTC_TIMESTAMP(6)` for MySQL. Current DDL uses JSON, CHECKs, restrictive FKs, `DATETIME(6)`, unsigned integers, and a stored generated column with a unique key. | Production target remains Oracle MySQL 8+; exact qualifying baseline is Oracle MySQL Community Server 8.4.13 per OR-08. MariaDB 10.11.16 evidence is separate and does not qualify MySQL. SQLite is in-memory unit-test-only and does not qualify DDL/locking. Qualification must cover CHECK/NULL behavior, generated-column unique semantics, FK actions, ASCII-binary collation/CHAR padding, JSON, index limits, InnoDB isolation/locks, UTC microseconds, parent-first order and partial-DDL recovery on the exact reviewed DDL. |

**Source map for §35.1:** The exact current column/type/key declarations and Runtime migration order are inventoried in [the dated source reconciliation, §§2.1–2.3](phase17-runtime-ddl-contract-proposal.md). The migration source is `packages/core/plugin-runtime/database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php`; the dedicated audit DDL is `packages/core/plugin-runtime/database/migrations/2026_12_02_010000_create_master_core_plugin_runtime_audit_events_table.php`. State vocabularies are `RuntimeOperationType`, `RuntimeOperationStatus`, and `RuntimeLifecycleEligibilityStatus`; operation-field population is in `DatabaseRuntimeOperationAdmission` and `DatabaseRuntimeLifecycleWriter`. Digest sources are `CanonicalPackageContentHasher`, `MetadataOnlyPluginRuntimeBootstrap`, `RuntimeLifecycleRequest`, and `RuntimeCacheConsistencyVerifier`; the contribution schema validator is `DeclarativeContributionValidator`. Lease timing and ownership are in `PersistentRuntimeLeaseManager` and Owner Register §20.2. Audit ownership, success uniqueness and retention are Owner Register §§22.3–22.6. These source paths establish implementation facts, not engine qualification or owner acceptance of exact DDL.

### 35.2 Pre-authorization open decisions — superseded by §35.3

The following list records the status before the Project Owner's exact-DDL authorization. Owner dispositions for safely derivable choices are now recorded in §35.3. OR-08/09/10 engine and integration evidence remains deferred.

1. **OR-01:** Approve the per-column nullability/default matrix and the exact operation/lease/release/artifact/node state-shape enforcement allocation. Recommended: retain current source nullability and enforce cross-row/state combinations in the fail-closed application path; no unreviewed CHECK expansion. Decide whether `handlers.enabled` is metadata-only availability (retain default) or a dispatch gate (default false; dispatch remains separately prohibited).
2. **OR-02:** Approve the canonical byte/serialization definitions for `manifest_set_sha256`, route/config/set digests, and contribution payload digest. Recommended: leave those domains unusable as verification evidence until the producer contract and deterministic vectors exist; do not invent a canonical JSON standard.
3. **OR-03/04:** Approve the exact release generation meaning/state allowlist and whether release `(operation_id,fencing_token)` and nullable lease `operation_id` gain restrictive FKs or remain transaction/application-enforced. Recommended: preserve current schema and enforce exact equality in the application transaction until the owner accepts a concrete composite-key design; never cascade.
4. **OR-05/06/07:** Approve the exact index inventory, nullable uniqueness behavior, migration dependency/recovery protocol and invariant-by-invariant DB/application/external enforcement allocation. Recommendations are in §35.1; partial MySQL DDL is forward-reconciled only, with no automatic destructive rollback.
5. **OR-08:** Oracle MySQL Community Server 8.4.13 generated-SQL and integration qualification remains deferred and requires separate target/test authorization. No MariaDB substitution.
6. **OR-09/10:** Same-physical-schema/PDO audit transaction evidence and direct, deterministic concurrency/lock identity evidence remain deferred. No database access, PROCESS privilege request, persistent migration, or activation/execution is authorized by this record.

**Historical pre-authorization readiness:** **NOT READY FOR IMPLEMENTATION** as an accepted exact DDL design. This conclusion was superseded by the owner authorization and the final selected design in §35.3. It remains correct that this checkpoint did not authorize persistent database execution.

### 35.3 Owner-authorized final schema selections

**Authority:** Project Owner, `OWNER AUTHORIZATION — PART 17.2 EXACT DDL DECISIONS`, 2026-12-03. This subsection supersedes the prior NOT READY design recommendation in §35.2. It does not supersede deferred engine qualification or authorize database execution.

| Decision | Selected option and source contract | Why safer; compatibility and limitations |
|---|---|---|
| Column nullability/defaults | Retain the exact current Runtime base migration nullability and defaults described in proposal §§2.1–2.3. Registry package version/content/manifest/validation fields remain nullable; activation identity remains wholly required; operation terminal fields retain their existing nullable representation; lease owner/operation/expiry remain an all-null/all-present tuple; verification timestamps and optional node evidence remain nullable. Keep singleton/generation and lease/fence zero defaults and both canonical seed rows. Change only new Core handler rows to `enabled DEFAULT 0` in the new forward migration. | Preserves the accepted incomplete-registry/complete-activation policy (OR-01), current writer inserts and package boundaries. Disabled-by-default handler metadata cannot accidentally become dispatch authority while P-04 is NO-GO. Existing handler rows are not rewritten. The state matrix is enforced by the new operation CHECK where source defines it; cross-row/release verification remains application/evidence controlled. |
| Operation status shape | Add `mc_plugin_operation_state_shape_ck`: `admitted` has null from/to/generation/reason/completion and may or may not yet carry a fence; `running` has null from/to/generation/reason/completion and a non-null fence; `succeeded` is limited to Activate/Deactivate with valid from/to states, required generation/fence/completion and null reason; `failed` requires fence/reason/completion and null from/to/generation. `unknown` remains an accepted status without a synthetic shape because it represents ambiguous/reconciliation evidence and readers fail closed. | Derived from `DatabaseRuntimeOperationAdmission`, `DatabaseRuntimeLifecycleWriter`, `RuntimeOperationStateMachine`, and §20.2. It rejects impossible persisted transitions without inventing a new state. Laravel tests use isolated SQLite but do not qualify MySQL CHECK/NULL semantics; pre-existing rows that violate the new check must cause migration failure, never cleanup. |
| Lifecycle vocabulary | Keep the existing operation types, five operation results, two activation states, three P-05 actor types and current SQL allowlists. Only `activate` and `deactivate` can currently produce `succeeded` activation state rows. No new release/artifact/node/contribution status value is added. | Matches source enums, P-05, and the current writer, which rejects other lifecycle types. Unknown or unsupported metadata status cannot establish readiness or trust; no new business behavior is introduced. |
| Digest canonicalization | Preserve the source-defined package-content, raw-manifest, request-fingerprint, and cache-envelope canonical inputs in §35.1. For `manifest_set_sha256`, route/config/artifact-set digests, and contribution `payload_sha256`, select the explicit conservative rule: the stored values are opaque digest-shaped metadata, are not verification evidence, and cannot authorize release, cache readiness, lifecycle state, activation or execution until a producer-specific canonical input is defined and independently verified. No new canonicalization algorithm or digest CHECK is added. | Honors OR-02 and the owner instruction not to invent digest meaning. It is compatible with current `CHAR(64)` ASCII-binary storage and existing application validation. It intentionally leaves those future digest domains unusable as trust/readiness evidence; this blocks their later producer/consumer acceptance, not the inert metadata schema. |
| Release/fence references | Add a unique operation parent key `(operation_id, application_release_id, fencing_token)` and restrictive FK from release `(operation_id, release_id, fencing_token)` to it. Add the lease’s nullable `operation_id` FK to the operation primary key. Add unique release key `(release_id, operation_id)` and replace activation’s simple release FK with restrictive `(application_release_id, operation_id)` FK. Preserve the existing activation-to-registry composite identity and activation-to-operation/plugin FK. | Enforces OR-03/OR-04 release identity, operation identity and fencing equality directly using existing non-null fields and matching ASCII/length/type definitions. It prevents an activation from pairing a valid release with a different operation and prevents a release from claiming a different operation fence. No `SET NULL` or cascade is used. MySQL/MariaDB FK enforcement, indexes and exact DDL remain to be qualified. |
| FK update/delete actions | Every current identity FK is recreated with explicit `ON UPDATE RESTRICT ON DELETE RESTRICT`; newly added relationships use the same actions. No cascades. | Preserves immutable identity and history under OR-04, and matches existing delete behavior. Requires no PHP contract change. Existing data with broken references fails migration; no repair is performed automatically. |
| Uniqueness/indexes | Preserve all existing PK/unique/query indexes; add only the operation release/fence unique key and release `(release_id,operation_id)` unique key required as FK parents. Preserve release `(operation_id,fencing_token)` and existing idempotency/operation-plugin/artifact uniqueness. | Every added index directly supports a required foreign-key identity; no speculative performance indexes are added. Nullable registry unique semantics remain guarded by canonical package identity and application eligibility; Oracle MySQL behavior remains a qualification item. |
| Lease/concurrency | Preserve one singleton lease row, 120-second duration, renewal every 30 seconds, server UTC time, monotonically increasing signed-64-bit fence, all-or-none owner tuple, and explicit reconciliation before any takeover, including after expiry. | Directly follows §20.2 and `PersistentRuntimeLeaseManager`; no change to timing/business semantics. SQLite unit results do not establish InnoDB locking or deterministic concurrency; OR-10 remains deferred. |
| Audit/append-only | Preserve the separate `master_core_plugin_runtime_audit_events` table, owner-approved fields, success-event generated unique key, no operation FK, and first-release append-only/no-purge rule. No account/grant change is made. | Preserves §§22.3–22.6 and independent audit history. Application insert-only code is not proof of physical immutability; OR-09 evidence and separately authorized DB grants remain outstanding. |
| Migration order/recovery | Keep the historical base and publication/audit migrations unchanged. Add forward-only `2026_12_03_000000_finalize_master_core_plugin_runtime_constraints.php` after them. It preflights the complete Runtime base table set, applies only constraints/default/FK changes, and has a `down()` that throws. On any partial/uncertain MySQL DDL, stop; use read-only target/schema/migration-ledger inspection and a separately reviewed additive forward-recovery plan. Never blind-retry, drop tables, or auto-reconcile migration status. | Avoids rewriting historical migrations and supports installations that already ran them. A failure can leave partial constraints because MySQL multi-statement migration DDL is not treated as atomic; the migration deliberately does not automate repair. Recovery/execution remains separately gated under OR-06. |
| Engine boundary | Keep Runtime on InnoDB and `plugin_runtime`; production profile remains Oracle MySQL 8+. Exact engine qualification target is Oracle MySQL Community Server 8.4.13. MariaDB 10.11.16 is distinct evidence; SQLite is in-memory unit-test-only. | Matches existing approved production target and Laravel 12 schema. CHECK semantics, FKs, generated/unique keys, collation/padding, index limits, isolation/locks, timestamps and migration recovery are not validated by the source test. OR-08 remains DEFERRED pending separately authorized qualification. |

**DDL design status: READY FOR IMPLEMENTATION.** The owner has authorized the selections above and the additive forward-only migration source is implemented. This status applies to the source design only; it is not MySQL qualification, migration execution, Runtime acceptance, or database integration PASS. Undefined digest domains are explicitly excluded from trust use as described above. OR-08/09/10 remain deferred; P-04 remains NO-GO and activation/execution remain disabled.
