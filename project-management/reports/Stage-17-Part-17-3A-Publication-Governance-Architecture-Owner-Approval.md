# Stage 17.3A — Publication Governance Database Architecture & Owner Approval Package

**Prepared:** 2026-11-28  
**Status:** **OWNER DECISIONS RECORDED — IMPLEMENTATION NOT AUTHORIZED.**  
**Scope:** Source/schema analysis and documentation of explicit owner decisions only. No application code, migrations, database connections, Composer/Vendor, RBAC, audit catalog, trust configuration, or security gates were changed.

## 1. Executive decision summary

Part 17.3 identified that `publication_not_approved` is an unconditional, fail-closed rule because no publication state exists. OD-05 approves this minimal durable publication control plane, preserving all existing Runtime tables:

1. `master_core_plugin_publication_submissions`: one immutable package snapshot with a current workflow state and an exact package binding.
2. `master_core_plugin_publication_decisions`: append-only state-transition history, with actor/reason/evidence and a repeated package identity snapshot.

Use the explicit `plugin_runtime` connection for both tables and the existing Core Audit Logs table. OD-06 requires publication audit writes on the *same Laravel connection and exact PDO transaction* as state/history changes, conditional on proof. The current `DatabaseAuditLogger` does not support connection injection; a narrow connection-aware capability needs separate source authorization. This publication decision does not change P-05 generally.

OD-08 confirms that no publisher directory or public-key table is to be created. Publisher/key identity remains from the signature sidecar and the existing read-only `PublisherTrustStore`; verified trust remains independent. Do not add production trust or public keys.

The owner approved OD-05 through OD-09 on 2026-11-28 within the exact terms in §11 and the authoritative register amendment. These decisions approve architecture and policy only; they do not authorize source implementation, migration-file creation/execution, package synchronization, or deployment. P-04 remains NO-GO; P-05/P-06 remain pending; P-07 remains exact Run #5 scope only.

## 2. Source inspection evidence

| Area | Current source evidence | Consequence |
|---|---|---|
| Installation blocker | `PluginCatalogController::present()` unconditionally appends `publication_not_approved`, returns `publication_status: not_approved`, and injects no publication repository/provider. Install returns 409 before calling `DataOnlyPluginInstaller`. | A stored exact approval and a fail-closed lookup must be added before the gate can ever pass. A boolean or fake API result is insufficient. |
| Runtime connection | `config/database.php` defines `database.connections.plugin_runtime` as hard-coded MySQL with the `DB_*` values; `DatabaseActivationSnapshotRepository` explicitly selects `plugin_runtime`, validates configuration/driver, starts its own transaction, and has an isolated `:memory:` SQLite unit-test exception. | Publication writes/reads must explicitly name `plugin_runtime`, never inherit the application default, and fail closed on missing/unavailable schema. |
| Existing Runtime DDL | `2026_11_23_000000_create_master_core_plugin_runtime_tables.php` declares ten tables. `master_core_plugins` holds plugin/package/version/manifest SHA and compatibility/validation. `master_core_plugin_operations` holds operation/state/generation/fence/actor/result/reason. | Neither table stores a publication workflow or exact approval/revocation history. Do not repurpose activation/deployment operations. |
| Package identity/content | `PluginManifestValidator` binds manifest ID/version to canonical package identity/version. `PluginDescriptor` exposes `manifestSha256`, package identity/version and authenticity. `DataOnlyPluginInstaller::treeHash()` hashes sorted relative file paths and each file SHA-256 as canonical JSON, including `signature.json`. | Reuse the installer’s exact full-tree hash algorithm (extract to a shared Core utility later); do not bind approval to manifest hash alone. Store manifest hash separately. |
| Publisher/signature | `PackageSignatureVerifier` reads `signature.json`, verifies RSA-SHA256 over the canonical package payload, obtains publisher/key IDs from the sidecar, compares them against `PublisherKeyRecord`, and distinguishes signature from trust. `UnavailablePublisherTrustStore` is the production default. Manifest v1 has no publisher field. | Sidecar identity is the only current signed publisher identity. Unknown/unavailable/revoked trust remains untrusted. No current evidence establishes a production publisher identity/key. |
| Existing Runtime/audit relationships | Owner register OD-04 selects the same Central MySQL/schema and explicit `plugin_runtime` connection. The Runtime migration has no FK to Core Audit Logs. | Proposed tables and existing Audit Logs rows can share one physical schema, subject to deployment identity preflight. Cross-connection transactions are still not atomic. |
| Audit schema | `master_core_audit_events` is a ULID row with event/category/outcome/source, actor/subject, request context, JSON before/after/metadata, `occurred_at` and `created_at`; indexes cover time, category, event, actor, subject and correlation. No dedicated plugin ID column exists. | Put submission ID in subject fields and exact bounded plugin/package binding in allowlisted metadata. Use the existing table, not a separate audit ledger. |
| Audit writer | `DatabaseAuditLogger::record()` validates a closed catalog and inserts via `DB::table(...)`, therefore using Laravel’s default connection. `master-core-audit-logs.connection` is not present in current package config. The logger generates a ULID and owns the SQL insert. | Calling it while `plugin_runtime` is in a transaction does not prove it joins that transaction. Add a narrowly scoped connection-aware audit capability before publication writers. |
| Audit retention | `PurgeExpiredAuditEventsCommand` deletes all events older than the configured cutoff when the approved/purge flags are enabled; it does not exempt Plugin events. The Audit Logs migration refuses to drop a populated audit table. | OD-06 requires the five approved publication events to be excluded from general purge and retained indefinitely; a narrow purge-rule change needs later source authorization. |
| Event catalog | `AuditEventCatalog` is closed and contains Plugin installation/configuration events only, no publication events. `DatabaseAuditLogger` filters metadata and snapshots through that catalog. | The five publication event names are approved by OD-06 subject to later source authorization and atomicity proof; this does not resolve P-05 generally. |
| RBAC | `roles-permissions` defines code-owned abilities in config, uses `can:`/Gate, and its sync command materializes permission rows without granting them to roles. `RoleAssignmentResolver` gives `core-super-admin` the existing broad bypass. | Add distinct least-privilege publication abilities only after approval; do not grant them to existing roles. Domain checks such as no self-approval must also apply to Super Admin. |
| Transaction precedent | Activation snapshot reads are on `plugin_runtime` inside a named-connection transaction. Role actions use transactions and `lockForUpdate`, normally through the default connection. | Publication state transitions can follow explicit connection transaction + row lock + revision guard, not default `DB::transaction()` unless passed the explicit connection. |
| Existing route/UI | Runtime exposes catalog/detail/inventory/configuration/contributions, install and read-only Audit Timeline. No publication routes, repository, permission, or UI view exists. | Do not add UI/API controls until durable state, audit and implementation scope have been separately authorized. |

Source facts above were read from workspace source and schema definitions; no application DB was opened. The consolidated owner register states that OD-02 accepts conceptual table responsibilities only, not exact DDL or migration creation/execution. OD-03 is policy only. OD-04 defines database authority but does not authorize connection changes, schema creation, migration, or deployment. P-05 remains pending.

## 3. Owner-approved data model — two new tables, no existing-table edits

The owner-approved architecture is exactly these two additive tables. All ten current Runtime tables and the Audit Logs schema remain untouched. Tables use InnoDB on the explicit `plugin_runtime` database/schema, `utf8mb4` for JSON/text, and byte-exact ASCII identifiers (`CHARACTER SET ascii COLLATE ascii_bin`) for IDs, versions, hashes, status codes and package IDs. Use UTC `DATETIME(6)` values supplied by Core. No FK to installed plugin registry or user tables: packages may be submitted before installation; host user table/model and deletion policy are configurable.

### 3.1 `master_core_plugin_publication_submissions`

**Purpose:** immutable submission facts and the current serialized workflow status for one exact package binding. A row is created directly in `submitted` state; drafts are not persisted. Review/status fields may change only with an appended decision row in the same transaction. Package facts/snapshots never change; changed package content requires a new submission.

| Column | Proposed type | Null/default | Key / validation / meaning |
|---|---|---|---|
| `submission_id` | `CHAR(26) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Primary key; Core-generated ULID. |
| `request_id` | `CHAR(36) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Unique idempotency key for the submitting request; validate UUID form. Retry with same key returns the original submission result. |
| `plugin_id` | `VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Canonical manifest plugin ID. |
| `package_identity` | `VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Canonical isolated package identity, not a Composer install/autoload operation. |
| `package_version` | `VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Exact validated semantic version. |
| `content_sha256` | `CHAR(64) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Lowercase SHA-256 of the exact canonical sorted relative-path/file-hash map used by installer `treeHash()`, including signature sidecar bytes. |
| `manifest_sha256` | `CHAR(64) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | SHA-256 of exact manifest bytes, as currently exposed by `PluginDescriptor`. |
| `binding_sha256` | `CHAR(64) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Core-computed digest over canonical, versioned tuple `(plugin_id, package_identity, package_version, content_sha256, publisher_id, key_id)` with explicit null markers. Recompute and compare components at every read; never trust only a client value. |
| `active_binding_sha256` | `CHAR(64) CHARACTER SET ascii COLLATE ascii_bin` | NULL; no default | Unique nullable index. Equals `binding_sha256` for `submitted/under_review/approved`; NULL for terminal `rejected/revoked`. Prevents two live cases for the same exact binding while allowing a fresh resubmission after rejection/revocation. |
| `publisher_id` | `VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin` | NULL | From signed sidecar only. NULL means no signed publisher identity; never infer it from namespace/display name. |
| `key_id` | `VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin` | NULL | From signed sidecar only. Not a public key or trust record. |
| `signature_status` | `VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Closed values: `valid`, `invalid`, `missing`, `unverifiable`. Invalid/missing signatures cannot be approved. |
| `publisher_trust_status` | `VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Closed values: `trusted`, `untrusted`, `unknown`, `unavailable`; snapshot only, re-check current trust before eligibility. |
| `compatibility_status` | `VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | `compatible` or `incompatible`; snapshot only, re-check against current Core. |
| `dependency_status` | `VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | `satisfied` or `blocked`; snapshot only, re-check current dependency closure. |
| `manifest_snapshot` | `JSON` | NOT NULL | Bounded canonical allowlist (schema version, ID/name/version/core API only); exclude configuration values/secrets and filesystem paths. |
| `dependency_snapshot` | `JSON` | NOT NULL | Canonical declared dependency map, bounded by current manifest limits. |
| `permission_snapshot` | `JSON` | NOT NULL | Sorted declared permission IDs and safe descriptions; no role grants. |
| `status` | `VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Closed values: `submitted`, `under_review`, `approved`, `rejected`, `revoked`. No default: creation supplies `submitted`. |
| `row_version` | `BIGINT UNSIGNED` | NOT NULL, default `0` | Monotonic revision. Increment once for each committed state transition. |
| `submitted_by_type` | `VARCHAR(191)` | NOT NULL | Actor model/type snapshot; no FK. |
| `submitted_by_id` | `VARCHAR(191)` | NOT NULL | Authenticated Core actor ID snapshot; no FK. |
| `reviewer_type` | `VARCHAR(191)` | NULL | Current assigned/acting reviewer type; identity remains in decision history. |
| `reviewer_id` | `VARCHAR(191)` | NULL | Current assigned reviewer ID; no FK. |
| `submitted_at` | `DATETIME(6)` | NOT NULL | Set at submission creation in UTC. |
| `review_started_at` | `DATETIME(6)` | NULL | Set on `submitted → under_review`, UTC. |
| `created_at` | `DATETIME(6)` | NOT NULL | UTC creation. |
| `updated_at` | `DATETIME(6)` | NOT NULL | UTC update for current projection only. |

**Constraints and indexes:** PK `submission_id`; UNIQUE `request_id`; UNIQUE nullable `active_binding_sha256`; index `(plugin_id, package_version, content_sha256)`; index `(status, updated_at)`; index `(publisher_id, status)`. CHECK constraints validate lowercase 64-hex digest fields, allowed status/result tokens, and the `active_binding_sha256` ↔ status relation. Core also validates every field; MySQL check-constraint behavior is qualified against accepted MySQL 8.4.13 before implementation. No cascading deletes.

Submit-only policy: no draft row or draft decision exists. The submission row and its first immutable decision are created together with state `submitted`; all package facts and snapshots are frozen at creation. Changed package identity, version, content, manifest, publisher, or key requires a new submission ID and request ID.

### 3.2 `master_core_plugin_publication_decisions`

**Purpose:** append-only history of each committed publication transition. This table is the durable authority for decision history; the Audit Logs row is its correlated security/audit projection. Application and database permissions must deny UPDATE/DELETE for decision rows; no cascade may erase them.

| Column | Proposed type | Null/default | Key / validation / meaning |
|---|---|---|---|
| `decision_id` | `CHAR(26) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Primary key; Core ULID. Also included in audit metadata for correlation. |
| `request_id` | `CHAR(36) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | UNIQUE idempotency key for approve/reject/revoke/review request. |
| `submission_id` | `CHAR(26) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | FK to submission `submission_id`, `ON DELETE RESTRICT`. |
| `revision` | `BIGINT UNSIGNED` | NOT NULL | UNIQUE with `submission_id`; must equal prior `row_version + 1`. |
| `action` | `VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Closed values: `submitted`, `review_started`, `approved`, `rejected`, `revoked`. |
| `from_state` | `VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin` | NULL | NULL only for the initial submission decision (`NULL → submitted`); otherwise exact previous state. |
| `to_state` | `VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | New state, consistent with action/transition matrix. |
| `plugin_id` | `VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Immutable package identity snapshot, duplicated so the history row carries its binding. |
| `package_identity` | `VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Exact package identity snapshot. |
| `package_version` | `VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Exact version snapshot. |
| `content_sha256` | `CHAR(64) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Exact package content hash snapshot. |
| `binding_sha256` | `CHAR(64) CHARACTER SET ascii COLLATE ascii_bin` | NOT NULL | Exact canonical package binding snapshot. |
| `publisher_id` | `VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin` | NULL | Signed sidecar identity snapshot, not a trust assertion. |
| `key_id` | `VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin` | NULL | Signed sidecar key identifier snapshot. |
| `actor_type` | `VARCHAR(191)` | NOT NULL | Authenticated actor model/type; no FK to configurable host model. |
| `actor_id` | `VARCHAR(191)` | NOT NULL | Authenticated actor ID; no FK. |
| `reason_code` | `VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin` | NULL | Closed Core code; required for reject/revoke. |
| `reason_text` | `VARCHAR(1000)` | NULL | Optional bounded human rationale; required nonblank for reject/revoke if no code is sufficient; never use for credentials/private evidence. |
| `evidence_ref` | `VARCHAR(191)` | NULL | Opaque Core-controlled ticket/evidence reference only; no uploaded secret or private key. |
| `created_at` | `DATETIME(6)` | NOT NULL | Trusted Core UTC decision timestamp. |

**Constraints and indexes:** PK `decision_id`; UNIQUE `request_id`; UNIQUE `(submission_id, revision)`; FK `(submission_id)` → submissions `(submission_id)` with RESTRICT; index `(submission_id, created_at, decision_id)`; index `(plugin_id, package_version, content_sha256, created_at)`; index `(actor_type, actor_id, created_at)`. CHECK allowed actions/states and require a reason for reject/revoke. Publication decision history is retained indefinitely under OD-07.

### 3.3 State transition rules

| Current state | Allowed action | New state | Additional rule |
|---|---|---|---|
| `submitted` | start review | `under_review` | Reviewer must have review permission; record reviewer/time. |
| `under_review` | approve | `approved` | Actor must have approval permission, must not be the submitter (including Core Super Admin), and current signature/trust/compatibility/dependency checks must all pass. |
| `under_review` | reject | `rejected` | Required reason; terminal. A resubmission creates a new submission ID and new snapshot. |
| `approved` | revoke | `revoked` | Required reason; terminal for this submission. Existing package data is not removed/disabled. A later review needs a new submission. |
| Any terminal state | any decision | disallowed | Return conflict; no state or success audit row. |

For initial submission and every transition: start one explicit `plugin_runtime` transaction; for transitions, lock the submission row `FOR UPDATE` and compare expected `row_version`; validate action/actor/state/binding/current eligibility; insert the immutable decision (and for initial submission, create the row directly as `submitted`); update current state/version/active binding as applicable; write the correlated Audit Logs row on the same connection; commit. If any step fails, rollback all writes and return no success. Duplicate `request_id` returns the already committed result. A unique active binding prevents two active cases for the same exact binding. Decision rows are never updated/deleted by application code. The same-PDO requirement remains conditional on implementation proof.

## 4. Current publication eligibility and security model

At install request time, recompute the full package content hash from the canonical validated package tree. Re-verify signature and current publisher/key trust, current compatibility, current dependency closure and package/inventory binding. Compute the canonical exact binding. Query submissions on `plugin_runtime` and permit only a matching `approved` row with an identical binding. Compare individual binding columns and hashes; a hash is not a replacement for exact field comparison. Missing table, unavailable connection, invalid state, mismatch or failed verification means publication is unavailable/blocked; never fall back to the default connection or interpret storage failure as approval.

| Condition | Publication result | Other gates |
|---|---|---|
| No exact submission / submitted / under review | blocked | unchanged |
| Rejected or revoked | blocked | unchanged |
| Approved but package identity/version/content hash/publisher/key differs | blocked; new review required | unchanged |
| Exact approval, signature invalid/missing/unverifiable | blocked | signature gate still fails |
| Exact approval, publisher trust unknown/unavailable/untrusted/revoked | blocked | trust gate still fails and is rechecked live |
| Exact approval, compatibility/dependencies fail | blocked | compatibility/dependency gates still fail |
| Exact approval and all existing install checks pass | publication-specific gate may pass | only data-only installation may run; activation/execution remain disabled |
| Runtime DB/table unavailable | fail closed, generic unavailable response | Core remains available; no approval inferred |

**Content binding:** current installer `treeHash()` enumerates safe non-symlink files, maps canonical relative paths to SHA-256 values, sorts the map, JSON encodes with unescaped slashes, and hashes the JSON. It includes `signature.json`. Reuse the exact algorithm via a shared Core utility in a future implementation; do not implement a second subtly different digest. Store manifest raw-byte SHA separately. Signature verification currently excludes the signature sidecar bytes from the signed payload but validates the signature over the other file inventory and publisher/key identity; the publication content digest includes the sidecar itself. This lets approval bind to both payload and exact signature envelope.

**Publisher identity:** sidecar `publisher_id`/`key_id` are cryptographic identity inputs. They do not establish independently verified legal identity. A valid signature does not equal trusted publisher; trusted publisher does not equal approved publication; approval does not grant activation/execution. No publisher trust rows/keys are proposed. If a manifest publisher claim is later approved, require exact match against the verified sidecar; absent a claim, display only the signature-derived identity and trust state.

**Revocation semantics (OD-07):** revocation is effective for every installation eligibility check that begins after the revocation transaction commits. An install already admitted through an exact approval check may finish its bounded data-only filesystem operation after a concurrent revocation; revocation does not uninstall or deactivate. Do not claim instantaneous cancellation or immediate cancellation of in-flight installations.

## 5. Audit atomicity design

### 5.1 Options

| Approach | Atomicity | Failure/retry/recovery | Duplicate prevention | Multi-node and cost | Disposition |
|---|---|---|---|---|---|
| **A. Existing Audit Logs table written on the same `plugin_runtime` Laravel connection** | State row, decision row and audit row commit/rollback in one InnoDB transaction if the table is in the same physical DB/schema and the exact same connection/PDO is used. | Any insert failure rolls back the decision. Retry uses unique request ID; after an ambiguous client response, query committed decision by request ID. No asynchronous recovery queue. | Unique request ID on submission/decision; one decision per submission revision; audit ID generated once inside the transaction. | One Central MySQL authority; row locks serialize writers across nodes. Lowest operational complexity. Requires new connection-aware AuditLogger capability and a verified same-schema deployment preflight. **RECOMMENDED.** |
| **B. Transactional outbox in Runtime DB, later relay to Audit Logs** | State + immutable decision + outbox intent are atomic; Audit Logs delivery is asynchronous, so audit projection is not atomic/visible at decision response time. | Relay retries pending records and needs monitoring/replay/dead-letter policy. Process crash after audit insert but before marking delivered must not duplicate. | Requires deterministic outbox/event ID to be accepted as AuditEvent primary ID or a unique idempotency key at destination. Current logger generates its own ID and audit table has no unique event-id field; current design does not supply that guarantee. | Shared DB allows multiple workers but requires lease/claim/retry coordination, lag alerting, and likely another table or additional immutable decision delivery state. Higher complexity. Fallback if same-connection logging cannot be approved/implemented. |
| **C. Current AuditLogger default connection called outside `plugin_runtime` transaction** | Not atomic even if both connection configurations point to the same DB/schema: separate Laravel connection sessions and transaction scopes. Audit may commit while state rolls back, or state may commit without audit. | Partial outcomes are ambiguous; retries may create duplicates or missing evidence. No safe deterministic repair from current interface. | None at present. | Cross-node inconsistency and manual reconciliation. **REJECT.** |
| **D. Put workflow solely in Audit Logs events** | Appends rows but supplies no current-state uniqueness, state-transition lock, or trusted decision query contract; audit retention may purge them. | Reconstructing state after partial/duplicate/reordered records is ambiguous. | No per-binding active uniqueness or transition version. | Treats audit journal as a mutable state database and conflicts with retention. **REJECT.** |

### 5.2 Recommended same-connection implementation contract

Retain the existing `AuditLogger` behavior for current Core consumers. Add a narrow connection-aware capability for callers already inside an authorized transaction (for example, a `ConnectionAwareAuditLogger::recordOn(Connection $connection, array $event)` interface implemented by `DatabaseAuditLogger`). The implementation must reuse the closed catalog, allowlists, actor/subject resolution and redaction, but execute its insert through the supplied connection. Governance service must require this capability and fail closed if unavailable; it must not fall back to `DB::table()` on default. The audit row and state/decision writes then share the exact `plugin_runtime` transaction.

Before production enablement, deployment must verify `master_core_audit_events` exists in the same Central MySQL schema reached by `plugin_runtime`; source config points both at DB environment values but runtime target identity was not inspected in this documentation-only task. No cross-schema FK is proposed. If exact same-schema visibility or logger connection injection cannot be guaranteed, choose Option B with a reviewed destination idempotency design, not Option C.

**Approved publication event subset (OD-06):** `plugin.publication.submitted`, `plugin.publication.review_started`, `plugin.publication.approved`, `plugin.publication.rejected`, and `plugin.publication.revoked` in category `plugin_publication`. Bounded metadata: decision/submission ID, plugin ID, package identity, version, content SHA-256, manifest SHA-256, publisher/key IDs, previous/new states, reason code. Do not put raw reason/evidence, secrets, signature bytes, filesystem paths or user agent into metadata. Use authenticated Core actor; subject is the persisted submission. Implementation remains unauthorized until separate source authorization and must prove the same physical schema and exact same PDO transaction. This does not approve activation lifecycle/CLI events and does not resolve P-05 globally.

**Retention (OD-06/OD-07):** authoritative submission/decision rows and the five approved publication audit event types are retained indefinitely. Existing Core Audit Logs retention is opt-in but can purge old rows once enabled; publication events must be excluded by a narrowly scoped purge rule under later source authorization. No purge setting or code changed here.

## 6. ER diagram (proposed)

```mermaid
erDiagram
    master_core_plugin_publication_submissions ||--o{ master_core_plugin_publication_decisions : "has immutable revisions"
    master_core_plugin_publication_submissions {
        char26 submission_id PK
        char36 request_id UK
        varchar plugin_id
        varchar package_identity
        varchar package_version
        char64 content_sha256
        char64 manifest_sha256
        char64 binding_sha256
        char64 active_binding_sha256 UK
        varchar publisher_id
        varchar key_id
        json manifest_snapshot
        json dependency_snapshot
        json permission_snapshot
        varchar status
        bigint row_version
    }
    master_core_plugin_publication_decisions {
        char26 decision_id PK
        char36 request_id UK
        char26 submission_id FK
        bigint revision UK
        varchar action
        varchar from_state
        varchar to_state
        char64 content_sha256
        char64 binding_sha256
        varchar actor_type
        varchar actor_id
        varchar reason_code
        varchar reason_text
        datetime created_at
    }
    master_core_audit_events {
        char26 id PK
        varchar event_name
        varchar category
        varchar actor_type
        varchar actor_id
        varchar subject_type
        varchar subject_id
        json metadata
        datetime occurred_at
    }
    master_core_plugin_publication_decisions }o..o{ master_core_audit_events : "correlated by decision_id metadata; no FK"
```

`master_core_audit_events` is existing and has no relational FK to submissions/decisions. Audit correlation is by decision ID metadata/subject fields. The logical relationship is not a cross-database constraint.

## 7. RBAC proposal

Use code-owned abilities and existing `can:` middleware/Gate behavior. Ability materialization is not assignment; the existing sync command’s `--apply` registers permission rows without changing role grants. Do not assign any new ability to ordinary roles or existing roles automatically. Existing Core Super Admin will pass normal Gate checks through its current bypass; enforce separation-of-duties in the governance service even for Super Admin.

| Proposed ability | Permitted action/API | Intended actor |
|---|---|---|
| `view-plugin-publications` | List submissions and view exact submission details. | Assigned governance observer/reviewer. |
| `submit-plugin-publications` | Create a candidate submission; cannot approve/reject it. | Publisher-facing authorized submitter or Core operator. |
| `review-plugin-publications` | Start/assign a review and view review material. | Assigned reviewer. |
| `approve-plugin-publications` | Approve an exact binding only after all approval checks. | Authorized approver distinct from submitter (recommended). |
| `reject-plugin-publications` | Reject an in-review submission with required reason. | Authorized reviewer/approver with explicit rejection power. |
| `revoke-plugin-publications` | Revoke an approved exact binding with required reason. | Governance incident/approval authority. |
| `view-plugin-publication-history` | View immutable decisions and correlated actual audit rows. | Auditor/governance reviewer; no write. |

Keep these distinct from `view-plugin-management`, `manage-plugin-installations`, `manage-plugin-configuration`, and `view-audit-logs`; publication visibility/actions are not implied by general catalog visibility. Routes must separately require Sanctum authentication and the exact ability. Unknown/unregistered abilities fail closed. Submission data and secret configuration must not be exposed through publication detail responses.

## 8. Failure, concurrency and recovery behavior

| Failure/race | Required behavior |
|---|---|
| Submission interrupted before commit | Roll back submission/first decision/audit together; retry same request ID returns one submission. |
| Approval interrupted before commit | Roll back current status, decision and audit; return no success. If commit outcome is uncertain, query unique request ID and return the committed result only if complete. |
| Audit write fails | Same-connection transaction rolls back the entire state transition. No success response or eligibility change. No fallback connection. |
| Duplicate submission | Same idempotency key returns original result. A new key for an already-active exact binding conflicts on unique active binding and returns its existing review status without creating history. Re-submit after rejected/revoked uses a new submission ID. |
| Concurrent approve/reject | Lock submission and compare row version; first commit wins; second sees invalid terminal state/version conflict and records no decision-success event. |
| Concurrent revoke/installation | Revocation blocks eligibility checks after revoke commit. An installation already admitted before revocation can finish the data-only file publish; no claim of mid-flight cancellation. Stronger barrier requires a separately approved coordination contract. |
| Publisher/key revoked during review | Signature/trust is re-evaluated at approval and again at install. Any non-trusted/unavailable state blocks approval/install. Historical trust snapshot remains for explanation only. |
| Package file/manifest changes | Recomputed content hash/binding differs; exact approval is not found and installation remains blocked. New package review is required. |
| Runtime DB unavailable/missing table/invalid row | Generic unavailable/fail-closed response; Core remains available; no default connection fallback or guessed state. |
| Multi-node read/write | All nodes use Central MySQL `plugin_runtime`; transactions/unique constraints serialize write conflicts; no local cache for current eligibility. A stale node/network partition cannot grant from cached approval. |
| Audit projection removed/retention | Decision table remains authoritative. OD-06 requires publication events retained indefinitely and excluded from general purge. Restore from verified backup; no destructive rollback. |
| Partial migration DDL failure | MySQL DDL may auto-commit; inspect exact schema, repair forward under approved runbook; do not broad rollback/drop. |

## 9. Migration and rollback plan (future only)

No migration file is created by this Part, and this plan does not authorize one or its execution.

1. Only after separate source and migration-file implementation authorization, prepare one additive, versioned Runtime migration after the existing Runtime and Audit Logs definitions.
2. Create submissions first; create decisions second with FK to submissions. Use explicit InnoDB, `utf8mb4` JSON/text and byte-exact ASCII identifiers/hashes. Do not alter any existing ten tables or Audit Logs schema.
3. Do not seed an approval, publisher, key or role grant. Empty/missing governance tables mean no publication is approved.
4. Preflight requires exact central server/schema/driver identity, supported MySQL version, table engine/charset/collation, FK/index capacity, backup evidence, restore rehearsal, deployment/maintenance window, and rollback/recovery authority. No DB use is permitted until a later separate migration execution authorization names environment and target.
5. Oracle MySQL 8+ is the architectural target, but accepted P-07 evidence is only Oracle MySQL Community Server 8.4.13 with Laravel 12.x/PHP 8.3.37, 8.4.28 and 8.5.12 and 24/24 probes. This is not unrestricted support. Local MariaDB is development evidence only; qualify exact DDL/JSON/check/collation/locking semantics in isolated MySQL 8.4.13 CI. Run MariaDB compatibility as a separate non-qualification test if desired.
6. Deploy schema before code which reads/writes it. Old code continues to block. New code treats absent schema as unavailable. Roll back application code first while preserving tables/data.
7. A `down()` may drop tables only when both are empty and no related publication audit evidence exists. Once any submission, decision, or related audit evidence exists, migration rollback must refuse. Preserve and recover forward; do not erase approval/revocation evidence to restore old code.
8. The five approved publication audit event types are retained indefinitely and excluded from general purge. No audit evidence may be removed by schema rollback.

Migration DDL for MySQL is not generally transactional; migration execution must assume partial DDL on failure. Backup, restore and forward-repair plans are required before any execution authorization.

## 10. Test and acceptance plan (future, no tests run for this documentation Part)

| Suite | Required proof |
|---|---|
| Schema/constraints | Apply proposed schema to disposable SQLite fixture for fast contract checks and isolated MySQL 8.4.13 for accepted-engine semantics; assert explicit connection, exact fields, keys/checks/indexes/FKs and fail-closed missing-schema behavior. Never use XAMPP or production. |
| Content binding | Same bytes yield same full-tree hash; any file/path/manifest/signature-sidecar/version/package/publisher/key change yields a different binding or mismatch. Recompute on submit, approve, and install. |
| Submission | Valid submission, idempotent retry, duplicate active binding conflict, invalid manifest/signature rejection, valid signature with untrusted publisher behavior, bounded snapshots, no secret/path retention. |
| State/history | Every valid transition writes one current-state update, one immutable decision and one correlated audit row; invalid/replayed transition rejected; reject/revoke reason required; separate resubmission gets new ID; no decision update/delete. |
| Approval binding | Exact tuple only; different version/hash/publisher/key fails; changed content never inherits approval; revoked cannot authorize install; current trust/compatibility/dependencies rechecked. |
| Concurrency | Parallel submit, approve/reject conflict, duplicate request, revoke/install race, deadlock/lock timeout and lost response after commit; verify single winner, idempotent recovery and no double audit row. |
| Audit atomicity | Inject writer insert/commit failure and process interruption before commit; verify state, decision and audit all rollback together. Assert writer uses same resolved `plugin_runtime` connection object; no default fallback. Verify decision-to-event correlation and no secret metadata. |
| RBAC | DB-backed permission assignments and HTTP responses for each proposed permission; no implicit grant to ordinary roles; existing Super Admin route behavior plus service-level no-self-approval; unauthenticated 401/permission 403. |
| Installation | API permits publication gate only for exact approved binding and every other existing check passes; missing/pending/rejected/revoked/mismatch/untrusted/invalid/incompatible/dependency-blocked remains blocked. Assert installed inventory binds to the same full-tree hash; activation stays false. |
| Browser | Installed Runtime only after separately authorized targeted synchronization; disposable SQLite schema fixture, migration-free runner, authenticated submit/review/approve/reject/revoke UI, permission-denied, loading/empty/unavailable/error/history states; capture actual requests/results; never activate/execute. |
| Regression | Runtime unit/API, audit logger, RBAC, Vue tests, typecheck, lint, installed Runtime parity/Provider Guard/root Composer preservation. Any MySQL claim limited to the exact P-07 matrix. |

The implementation acceptance report must distinguish SQLite behavioral tests, MySQL 8.4.13 engine qualification, API/UI tests and installed-package browser evidence. None substitutes for production publisher trust approval.

## 11. Owner decision record — OD-05 through OD-09 approved 2026-11-28

| Decision | Owner-approved scope | Owner direction | Conditions / security implications | Authorization boundary |
|---|---|---|---|---|
| **OD-05 — APPROVED** | Exactly the two tables in §3 on explicit `plugin_runtime`; preserve all ten existing Runtime tables; exact package identity/version/content SHA-256/manifest SHA-256/publisher ID/key ID binding; append-only decisions; no extra publication tables or redesign. | Owner approved this schema architecture. | Requires exact binding checks, backup/restore and accepted-engine qualification before any later implementation. | Architecture decision only; does not authorize product code, migration file, DB access or migration execution. |
| **OD-06 — APPROVED, CONDITIONAL ON PROOF** | Existing Core Audit Logs table; state, decision and audit event must use the same `plugin_runtime` Laravel connection and exact same PDO transaction. Preserve other AuditLogger behavior. Approved events: `plugin.publication.submitted`, `plugin.publication.review_started`, `plugin.publication.approved`, `plugin.publication.rejected`, `plugin.publication.revoked`. Retain those events indefinitely and exclude them from general purge. | Implement only after proving the audit table is in the same physical schema and the exact same PDO transaction is used. If proof fails, STOP; no default-connection fallback and no outbox without a new owner decision. | Publication-only decision; does not resolve P-05 lifecycle/CLI semantics generally. Audit write failure must roll back state and decision together. | Architecture/event policy only. A narrow connection-aware source capability still needs separate source authorization; no catalog/purge code is authorized here. |
| **OD-07 — APPROVED (SUBMIT-ONLY)** | Create directly in `submitted`; transitions `submitted→under_review→approved/rejected`, `approved→revoked`; rejected/revoked terminal; changed package gets new submission; append-only decisions; request-ID idempotency; row-version concurrency; submitter cannot approve self, including Core Super Admin; rejection/revocation require reason; retain decisions indefinitely. Revocation blocks new eligibility checks after commit; an already-admitted bounded data-only filesystem operation may finish. | No drafts. Do not claim immediate cancellation of in-flight installations. | No self-approval is a domain invariant even under Super Admin route bypass. | Workflow policy only; implementation still requires separate source authorization. |
| **OD-08 — APPROVED** | Current identity source is signed `signature.json` sidecar publisher ID and key ID. No publisher directory or public-key table. No production keys/trust configuration. Signature validity, trust and publication approval remain independent. Production trust store remains unavailable by default; manifest publisher claims/display names deferred. | Recheck signature and current trust independently at approval/install. | No trust expansion, key creation, or implied trust from identity/approval. | Identity policy only; no trust configuration or source implementation authorization. |
| **OD-09 — APPROVED AS ARCHITECTURE POLICY ONLY** | Future change is one additive, versioned migration for exactly the two approved tables; do not alter existing Runtime or Audit Logs schema. Rollback only if both tables and related publication audit evidence are empty; after any evidence exists, preserve and recover forward. Require verified backup, restore rehearsal, exact target identity and forward-recovery plan. Qualify only Oracle MySQL 8.4.13 within exact accepted P-07 scope; MariaDB qualification is not inferred. | No automatic migration. Migration execution needs later environment-specific authorization. | MySQL DDL may partially apply; schema rollback must not erase approval evidence. | Architecture policy only. Does not authorize migration source, execution, DB access, deployment, Composer/Vendor, or rollback. |

These explicit owner decisions are recorded in the consolidated owner decision register amendment dated 2026-11-28. Architecture and policy approval is not implementation authorization. P-04 remains NO-GO; P-05/P-06 remain pending; P-07 remains accepted only for its exact recorded matrix.

## 12. Risks, unresolved questions and boundaries

1. **Connection identity:** source configuration points default and `plugin_runtime` at environment `DB_*` values, but this documentation task did not inspect runtime config values or connect to any DB. Same Central schema must be confirmed in the future deployment preflight.
2. **Audit capability:** current AuditLogger cannot accept a connection. OD-06 approves the publication event subset and exact transaction requirement, but a narrow API extension, catalog entries and purge exclusion still need separate source authorization and must not alter other consumers or resolve P-05 generally.
3. **Content hash ownership:** tree hash is currently a private installer method and inventory format. Future source work should extract a single tested shared service and retain the exact algorithm; migration DDL must not duplicate or approximate it.
4. **Publisher verification:** production trust store remains unavailable. A submission can preserve a signature/trust snapshot, but approval cannot manufacture trust or make an untrusted publisher installable.
5. **Signature rotation:** key ID is in binding; rotating keys changes exact binding. A newly signed package requires applicable review even when content files are otherwise identical.
6. **Permission grants:** code-owned definitions do not grant them; operational assignment/role matrix and separation of submitter/reviewer/approver must be explicitly approved. Core Super Admin bypass remains existing behavior, with service-level self-approval prohibition if selected.
7. **Revocation and installation:** OD-07 specifies commit linearization that blocks new eligibility reads after revoke commit; an install already admitted may complete. Stronger cancellation/fencing requires a separate operation-coordination design.
8. **Retention/tamper evidence:** application append-only behavior is not protection against privileged DB modification. Database grants, backups, audit retention and tamper monitoring need operations review. No system can promise immutable evidence against a DB administrator without separately approved controls.
9. **Database qualification:** current accepted P-07 evidence is exact MySQL 8.4.13 matrix only; no MariaDB or broader production claim is inferred.
10. **Package delivery:** future Runtime source changes require a separate target package synchronization authorization before installed-Runtime browser acceptance; no Composer/Vendor change is authorized here.

## 13. Next dependency-aware sequence

1. Owner decisions OD-05 through OD-09 are recorded. No further architecture decision is required unless implementation discovery reveals incompatibility with an approved condition; stop and seek a new decision in that case.
2. Obtain a separate explicit source implementation authorization naming files, tests, and boundaries before product source, audit catalog, purge behavior, RBAC, API/UI, or migration-file changes.
3. Under that authorization, implement and test the shared package content hash and submit-only repository/state machine using disposable test infrastructure; qualify schema/locking/JSON/collation on isolated Oracle MySQL 8.4.13 only within the exact P-07 matrix.
4. Implement the narrow same-connection AuditLogger capability and approved publication events only within that authorization; prove same schema and exact same PDO transaction. If proof fails, stop. Do not fall back to default connection or switch to an outbox without a new owner decision.
5. Add scoped RBAC/API and UI after schema, audit and state contracts are stable; no automatic grants. Verify actual persisted role assignments and all conflict/denial responses.
6. Integrate exact publication eligibility at install request; recheck trust/signature/content/dependency/compatibility and package/inventory binding. Keep activation/execution disabled under P-04.
7. Obtain separate targeted Runtime package synchronization authorization, then run installed-package browser acceptance with headless Chromium and isolated fixtures.
8. Request database migration execution authorization separately after source review, with exact environment identity, verified backup/restore, maintenance window and forward-recovery plan. Do not infer it from OD-05, OD-09 or P-07.

Publication governance remains unimplemented. OD-05 through OD-09 settle architecture/policy choices, but no source implementation, migration-file creation/execution, Composer/Vendor change, RBAC grant, API/UI change, trust configuration, deployment, activation or execution is authorized. The next required authorization is a separate bounded source implementation authorization; migration execution remains separate again.
