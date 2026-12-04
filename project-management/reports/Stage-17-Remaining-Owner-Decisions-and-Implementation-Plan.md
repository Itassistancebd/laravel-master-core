# Part 17 — Remaining Owner Decisions and Implementation Plan

**Date:** 2026-11-28  
**Disposition:** **PARTIAL / OPEN — do not close Part 17**  
**Purpose:** Consolidate decision requests and implementation evidence needed for P-05, P-06, OD-06, and publication migration readiness without inferring owner approval or crossing protected-operation boundaries.

## 1. Current verified state and boundaries

| Area | Current state | Evidence boundary |
|---|---|---|
| Plugin Runtime package | 109 workspace files / 76 installed files | Latest read-only SHA-256 inventory; not at installed parity. |
| Audit Logs package | 34 workspace files / 33 installed files | Latest read-only SHA-256 inventory; not at installed parity. |
| Recovery set | 130/130 backup copies and originals match; 0 discrepancies | Reverified from the existing manifest; manifest SHA-256 `EBF70F503FC9FC5146A482432D90A82C284A9C82F43F219FC66D75A5573F7451`. No backup changes. |
| P-04 | **NO-GO** | Existing loader/queue boundary findings remain unresolved. |
| P-05 | **APPROVED D1-D5 as policy; implementation design pending** | Exact field-level implementation details and authorization remain separate. |
| P-06 | **APPROVED D1-D8 as policy; Runtime Acceptance PENDING / BLOCKED** | See canonical owner register, Section 13. Implementation, actual hosting qualification, and runtime acceptance evidence remain outstanding. |
| P-07 | **Accepted for exact Run #5 matrix only** | No expanded engine, version, topology, or production claim. |
| OD-06 | **Fixture-only** | Existing isolated SQLite tests; no same-schema/same-PDO production evidence. |
| Publication migration | **Source reviewed; execution not authorized** | Current migration hash `54348403AEDF4C833CDDC813AB2762F71DB3A06FA76D019164602892E5AE44E5`; source declares the two publication tables only. |
| Composer lock refresh | Previously authorized, **blocked** until approved Codex package-registry network mode is available | R8 is final proxy investigation. No further proxy investigation is planned. |
| Vendor synchronization | **Separately unauthorized** | No sync performed. |

This task reviewed the current owner decision register, architecture/roadmap, connection-aware Audit Logs implementation and its report, and the 17.3C/17.3D migration records. No tests were run and no product source was changed.

## 2. P-05 — lifecycle audit contract decision package

The earlier decision package treated P-05 as pending. The Project Owner subsequently approved P-05 D1-D5 as policy on 2026-11-28; see the canonical owner register, Section 12. Exact field-level implementation design and authorization remain separate. Publication-specific OD-06/OD-07 choices do not replace the general lifecycle contract.

| Decision required | What remains for the owner to decide | Evidence or implementation consequence after approval |
|---|---|---|
| Closed lifecycle event catalog | Exact event names and which operation milestones/outcomes each covers: request/admission, start, state change, success, rejection, failure, cancellation, lease recovery, and ambiguous-commit reconciliation. Decide whether operation records and audit events are separate records or one authoritative history. | Freeze names/outcomes in the catalog; reject unknown names; test every allowed event and unknown-event denial. Do not infer a lifecycle catalog from existing installation/publication events. |
| Metadata bounds and validation | Per-event allowed keys, scalar types, normalization, identifier formats, maximum field/serialized sizes, unknown-key behavior, reason-code vocabulary, and treatment of exception details. | Enforce allowlists and size limits before persistence; prove secrets, raw payloads, arbitrary manifest data, and exception traces cannot enter audit metadata. |
| CLI actor identity | Supported actor classes; how a CLI command obtains a trusted actor; whether a stable service principal is required; behavior when identity is missing/invalid; deleted-user representation; audit display semantics. | Require a trusted, non-free-form identity before mutation; test authenticated and missing/invalid actor cases. Current user must explicitly approve the actor model. |
| Transaction boundaries | Which lifecycle state, generation, operation record, and success audit event commit atomically; exact Laravel connection/PDO; whether start/request records precede the mutation transaction; how external side effects are represented. | Prove state/generation/success audit share the approved connection and transaction. No outbox or alternate connection is implied. |
| Failure and rollback behavior | Which failures create events; whether an audit failure blocks a successful mutation; when failure audit is attempted relative to rollback; treatment of rollback failure and ambiguous commit; whether retries reconcile by operation identity. | Verify failed writes roll back state and success audit together; preserve the original operation failure if failure-audit persistence also fails; provide an explicit reconciliation path for ambiguous commit. These are decision points, not adopted defaults. |
| Retention and purge | Lifecycle-event retention duration or indefinite retention; whether lifecycle events are exempt from generic purge; legal/operational holds; purge authority and evidence. | General Audit Logs config is host-configurable and purge is opt-in. OD-06 retains only its five publication events indefinitely and excludes them from general purge; that exception does not decide lifecycle-event retention. |
| Idempotency and deduplication | Whether lifecycle commands require caller-supplied request/operation IDs; uniqueness scope; retry/replay semantics; conflict response for same ID with different intent; retention of dedupe keys; interaction with lease/fencing. | Test duplicate requests, retries after ambiguous commit, conflicting replay, and fencing. OD-07 publication request-ID idempotency is publication-specific and does not decide lifecycle idempotency. |
| Schema and separate authorization | Whether lifecycle operation rows are needed and their relationship to audit events; exact schema is not approved. Confirm that subsequent source/schema work requires a separately bounded implementation authorization. | Do not implement lifecycle mutation writers or operation/audit schema until the decision is recorded and applicable P-04/P-06/P-07 gates and authorization are satisfied. |

### P-05 owner response record

This response instruction applied before the P-05 D1-D5 approval recorded in the dated update below. P-05 policy is now approved; lifecycle mutation remains outside implementation acceptance absent implementation authorization and evidence.

## 3. P-06 — required-node and orchestration decision package

At the time this decision package was drafted, P-06 was pending. The Project Owner approved P-06 D1-D8 as policy on 2026-11-28; see the decision update below and canonical owner register Section 13. Runtime acceptance and implementation remain pending. The architecture proposal describes readiness for a matching release/generation and complete artifact pair; it does not itself authorize implementation.

| Decision required | What remains for the owner to decide | Evidence or implementation consequence after approval |
|---|---|---|
| Authoritative required-node inventory | Inventory source and authority; static deployment manifest versus dynamic control plane; scope by environment/release; required process roles; membership freeze point; behavior during autoscaling or maintenance. | Identify one authoritative source and produce a deterministic inventory for each rollout. Never infer “required” from a heartbeat table or cache unless explicitly approved. |
| Node identity and registration | Stable node ID format, provisioning/registration authority, authentication of readiness reports, identity rotation/replacement, duplicate/unknown node behavior, and treatment of ephemeral nodes. | Demonstrate unique authenticated identities and reject stale, duplicate, unregistered, or wrong-release reports. |
| Orchestration responsibilities | Single writer/leader, deployment coordinator, lease/fence use, phase ordering, retries/timeouts, operator controls, abort and recovery authority, and whether external CI/CD or an in-product service owns orchestration. | Specify a state machine and prove stale coordinators cannot publish or release a newer generation. No orchestrator or node schema is approved by this report. |
| Worker handling and failure behavior | Which queue/scheduler/CLI workers are in scope; stop-fetching and drain semantics; in-flight job deadline; treatment of delayed/retried jobs; restart/supervisor ownership; behavior if a worker will not drain or restart. | Demonstrate graceful drain and restart on the selected host profile, then verify worker process identity and loaded release before readiness. No worker restart was performed here. |
| Readiness and health criteria | Required checks and freshness window: release ID, generation, artifact/config digests, schema compatibility, cache load/validation, routes, worker health, database reachability, and Core health. | Define exact readiness payload and independent checks; stale/missing/mismatched evidence must not count as ready. Health criteria must preserve Core availability and keep third-party execution blocked under P-04 NO-GO. |
| Partial availability and recovery | All-required-node barrier versus approved exclusions; whether old release can continue serving; abort/forward recovery/rollback rules; node quarantine; behavior on DB outage, timeout, or post-commit crash. | Test missing/stale node, partial rollout, worker failure, coordinator crash, DB outage, and recovery. Do not claim multi-node readiness until the approved barrier passes on a named topology. |
| Operational acceptance | Supported hosting profile, monitoring/alerting, operator runbook, timeout values, retry budget, escalation and recovery ownership. | Separate deployment acceptance from unit/source tests. P-07 Run #5 does not qualify node orchestration or hosting topology. |

### P-06 owner response record — superseded by approval below

This response instruction was superseded by the P-06 D1-D8 approval recorded below. P-06 Runtime Acceptance remains **PENDING / BLOCKED**; no deployment or runtime acceptance is established by policy approval.

## 4. OD-06 — production proof preparation

### Existing source/fixture evidence

The workspace implementation has a connection-aware `recordOn(Connection, event)` capability. `ConnectionBoundPublicationAuditRecorder` requires the named `plugin_runtime` connection and an active caller-owned transaction, then passes that same Laravel connection to the Audit Logs writer. `DatabaseAuditLogger::recordOn` persists through the supplied connection and does not open, commit, or roll back a transaction. `DatabasePublicationRepository` wraps publication writes in a transaction on that connection.

The existing 4F-A2 report records **12 tests / 77 assertions** against isolated in-memory SQLite fixtures, including explicit transaction-level and rollback assertions. This establishes source/fixture behavior only. It does not prove production database placement or deployment PDO identity; this report did not rerun the suite.

### Evidence still required

| Claim | Required future evidence | Current status / boundary |
|---|---|---|
| Same physical schema | Under a separately authorized named non-production target, record the redacted target identity and `plugin_runtime` connection name; from that connection verify server/database identity and that the existing Audit Logs table and relevant Runtime tables resolve in the same physical schema. No default-connection fallback. | **Not verified.** No database endpoint/credentials were read in this task. A configuration string alone is insufficient. |
| Same PDO connection | In an authorized disposable verification, capture object identity for the connection/PDO used by the Runtime repository and the `recordOn` call; for MySQL also record the server connection ID from that PDO. Verify no second/default connection was opened. | **Fixture-only.** Production PDO identity is unverified. |
| Atomic commit | In a disposable schema, write a controlled publication state/decision and audit event inside one `plugin_runtime` transaction; commit; independently verify all expected rows are present and share the transaction’s target. | **Not verified on deployment database.** Must not write persistent data. |
| Rollback removes audit event | In the same disposable target, write state/decision plus audit event, deliberately abort before commit, then verify through an observer connection that neither the state nor audit row persisted. Also test an audit-write error and confirm the state mutation cannot commit without its required audit evidence. | **Isolated fixture only.** No production rollback proof. |
| Target and authorization | Name a non-production disposable target, operator, permitted read/write/rollback proof, bounded fixture identifiers, cleanup/retention plan, and explicit authorization. Preserve credentials outside reports. | **Missing.** No database operation is authorized by this plan. |

Schema listing alone is not OD-06 proof. If target tables are absent or the connection cannot prove co-location, stop; no default-connection fallback or outbox is authorized by OD-06.

## 5. Publication migration readiness

The reviewed Part 17.3C source is `packages/core/plugin-runtime/database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php`, current SHA-256 `54348403AEDF4C833CDDC813AB2762F71DB3A06FA76D019164602892E5AE44E5`. It defines only `master_core_plugin_publication_submissions` and `master_core_plugin_publication_decisions`, explicitly on `plugin_runtime`. It remains excluded from Runtime Composer distribution. Part 17.3C source review is not migration execution or MySQL qualification.

Before requesting a **separate** execution authorization, complete and record every prerequisite:

1. Name the exact non-production environment, operator, Oracle MySQL server/version, database/schema, and Laravel connection. Verify against P-07’s exact accepted MySQL 8.4.13 matrix; MariaDB development evidence is not interchangeable.
2. Reconfirm the migration source hash and prepare the separately versioned, integrity-checked operator artifact; do not rely on an excluded/uninstalled package file being deployed.
3. Obtain separate authorization for read-only target identity/schema inspection and OD-06 proof. Inventory the ten existing Runtime tables, Audit Logs table, engines/constraints/indexes, migration history, and conflicting objects. Stop if either publication table already exists or ownership is ambiguous.
4. Complete a consistent backup of the exact target, including Runtime and Audit Logs data; record scope, time, protected location, size, integrity evidence and access controls. Rehearse restore to a separate isolated target and compare schema/data baselines. The 130-file Composer recovery backup is not a database backup.
5. Verify a least-privilege DDL/operator/application grant plan, including append-only publication decisions and no application DDL authority.
6. Name the maintenance window, operator, writer-quiescence procedure, monitors, abort criteria, recovery lead, and forward-recovery plan for each independently committed MySQL DDL statement.
7. Obtain explicit one-time authorization naming only this migration, target, connection, permitted checks, backup/restore evidence, operator, and rollback/forward-recovery boundary. No broad migration batch.
8. On any error, stop. Do not retry, rollback, drop, or clean partial DDL until the exact target state is reviewed under the authorization. Rollback remains empty-only, writer-quiesced, and separately approved; otherwise recover forward.
9. After any authorized run, verify only the two approved tables were added; all ten existing Runtime tables and Audit Logs baseline remain; no publication rows/events were fabricated; and OD-06 remains a separate application-level same-PDO proof.

Current status: **NOT READY / NOT AUTHORIZED**. No database was contacted and no migration was loaded or executed in this work.

## 6. Composer, parity, and protected actions

R8 remains the final proxy investigation. The targeted lock refresh is previously authorized but blocked until an approved Codex package-registry network mode is available. Do not retry through a proxy override or alternate route. The latest verified package inventory remains Runtime 109/76 and Audit Logs 34/33; installed parity is not established. Vendor synchronization requires its separate authorization and a fresh exact manifest/recovery preflight after the lock diff is accepted.

| Action | Current status |
|---|---|
| Targeted Composer lock refresh | Previously authorized; blocked pending approved Codex network mode and successful required preflight. |
| Vendor synchronization | Separately unauthorized. |
| Composer autoloader regeneration | Protected; not authorized. |
| Database access / migration execution | Not authorized by this plan; separate named-environment authorization required. |
| Plugin activation/execution / deployment | Not authorized; P-04 remains NO-GO; P-05 D1-D5 and P-06 D1-D8 are approved policy, while their implementation/acceptance boundaries remain open. |
| Git stage/commit/push/merge/cleanup | Prohibited for this task; none performed. |

## 7. Acceptance state distinctions

| Dimension | Status |
|---|---|
| Implemented work | Existing authorized workspace features are present; this task added decision/readiness documentation only. |
| Verified tests | Existing fixture/source test results are cited with their reports. No tests were run in this task. |
| Installed package parity | **Not established**; workspace and installed counts differ. |
| Deployment evidence | **Not accepted**; OD-06 and migration readiness remain open. |
| Security acceptance | **Open**; P-04 NO-GO, P-05/P-06 policy approved but implementation/acceptance pending, P-07 exact matrix only. |
| Final Part 17 acceptance | **BLOCKED / OPEN — do not close.** |

No owner decision is recorded by this document. The authoritative register must be updated only after explicit owner responses. No Part 18 work was changed or expanded.

## P-05 D1-D5 owner decision update — 2026-11-28

The Project Owner explicitly approved P-05 D1-D5 at the policy level. The canonical owner register now records the exact nine event identifiers, metadata allowlist and security constraints, three actor types and CLI fail-closed rules, transaction/audit atomicity and failure handling, and audit access/immutability/retention rules in Section 12. The earlier pending P-05 status in this plan is superseded by that canonical amendment. Exact metadata field types, numeric bounds and maximum string lengths remain implementation-design details; no lifecycle implementation is authorized. P-04 remains NO-GO; P-06 was subsequently approved as policy in the dated update below, with Runtime Acceptance still pending; P-07 remains limited to its accepted exact matrix.

### P-06 D1-D8 owner decision update — 2026-11-28

The Project Owner explicitly approved all eight P-06 decisions as policy. The canonical decision text is recorded in the existing [Phase 17 Consolidated Owner Decision Register](../../docs/architecture/phase17-consolidated-owner-decision-register.md), Section 13. In summary: first-release scope is a cPanel-compatible single-node profile; node identity is statically registered by an authorized Operator; external Operator-controlled orchestration coordinates deployments; the defined first-release workers are drained and verified after restart; readiness requires all mandatory identity, release/generation, artifact/configuration, database, route/cache, worker/scheduler, and Core checks; a strict barrier blocks readiness on missing/failed checks; ambiguous outcomes require reconciliation and Operator-authorized fail-closed recovery; acceptance requires actual-host evidence and resolution of relevant P-04 blockers.

This is **policy approval only**. P-06 Runtime Acceptance remains **PENDING / BLOCKED** until implementation and the approved actual-host evidence are reviewed. Authentication credentials/rotation, delayed/retry-job semantics, freshness duration, digest format, health-check timeouts, and unspecified mechanics remain implementation-design details; no values are inferred. P-04 remains **NO-GO**; P-05 D1-D5 remain approved policy with implementation separate; P-07 remains limited to exact Run #5. Plugin activation/execution remain disabled. Multi-node production support is outside first-release scope and requires separate future acceptance. The prior request for owner decisions is superseded by this update; no implementation or deployment is authorized.

## P04-02A release-integrity design update — 2026-11-29

The P04-02A design is maintained in Section 12 of the canonical [Plugin Security and Execution Architecture](../../docs/architecture/phase17-plugin-security-execution-architecture.md), with task sequencing in the [consolidated implementation roadmap](../../docs/architecture/phase17-consolidated-implementation-roadmap.md). It covers signed release inventory, independent trust-anchor protection, Composer and generated-artifact policy checks, pre-bootstrap HTTP/CLI flow, fail-closed recovery, isolated local/CI negative cases, host-only controls, and limitations. RSA-3072/SHA-256 is a recommendation only; no additional owner decision is recorded.

**Status:** P04-02A **DESIGN COMPLETE — READY FOR IMPLEMENTATION AUTHORIZATION, WITH BLOCKED HOST DEPENDENCIES**. P04-02B–P04-02E remain **NOT STARTED / AWAITING SEPARATE IMPLEMENTATION AUTHORIZATION**. P04-01B remains **DEFERRED — UNTIL HOSTING QUALIFICATION**. Production key custody, independently protected trust anchor, active-release identity authority, release immutability, process/cache lifecycle, and recovery remain unverified. P-04 remains **NO-GO**; no activation/execution, implementation, testing, deployment, or production acceptance is claimed. No source or operational work is authorized by this design update.

### P04-02B implementation status — 2026-11-29

The owner separately authorized bounded P04-02B implementation. `bootstrap/release_integrity.php` is integrated before maintenance/Composer in HTTP and before Composer in Artisan. Focused evidence: PHP 8.4.27, 20 tests, 162 assertions, 1 skipped Windows symlink fixture; syntax checks pass for all four modified PHP files. The manifest contract and exact limits are in canonical security architecture Section 12.11. Required mode deliberately returns `inventory_policy_unavailable` after signature and declared-digest verification because complete inventory discovery is not implemented. This does not establish production trust custody, Composer graph enforcement, package parity, or P-04 acceptance. P04-02C and subsequent CI/negative matrix remain outstanding; P04-01B remains deferred until hosting qualification. P-04 remains NO-GO.

### P04-02B-R2 security hardening — 2026-11-29

Bounded R2 remediation is complete for R1-01/R1-02: APP_ENV alone cannot enable unverified mode; explicit development authorization is limited to local or separately authorized isolated testing, rejected in production, and cannot downgrade required mode. Scoped filesystem warning handling restores the prior PHP handler and prevents raw filesystem warning/path output. Focused PHP 8.4.27 result: **33 tests, 267 assertions, 1 skipped** for unavailable Windows symlink fixture; no warnings/risky tests. Syntax checks passed for all four PHP paths. Permission-based unreadable-file tests were not attempted because safely changing Windows ACLs was outside scope. R1-03 through R1-07 remain unresolved/outside this authorization. P04-02C complete inventory and Composer graph enforcement, P04-02D/E, and P04-01B hosting qualification remain blockers. The production inventory block is preserved. No Composer, Vendor, database, migration, deployment, activation, or Git index/history action occurred. P-04 remains **NO-GO**.

### Part 17-A Operator Authority Contract — 2026-11-29

The owner has approved the six authority decisions captured in the canonical security architecture’s P04-02B-R4 owner authority decision addendum. They satisfy only the policy-decision portion of R1-03 step 1; R1-03 is NOT STARTED, NOT IMPLEMENTED, and NOT ACCEPTED. The exact sequence remains: (1) operator/hosting design evidence; (2) R1-03; (3) R1-05; (4) R1-04; (5) P04-02C; (6) R1-02 focused tests; (7) R1-06 and R1-07; (8) P04-02D/E; (9) independent P-04 review; (10) P-06 Runtime Acceptance. Actual people are unassigned; production key and trust-set values remain operator inputs; runtime/deployment identities, permissions, filesystem controls, and hosting capabilities require host evidence. cPanel qualification and provider contact remain deferred. P-04 remains NO-GO; plugin activation/execution remain disabled.