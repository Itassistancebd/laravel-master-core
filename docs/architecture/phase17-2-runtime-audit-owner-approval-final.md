# Part 17.2 — Runtime audit final owner approval choices

**Prepared:** 2026-12-02. **Status:** six **recommendations for owner decision; none is approved by this document**. Owner Register §22.1–22.2 already approves physical `plugin_runtime` placement, same PDO and outer-transaction rejection as design directions. Exact DDL, uniqueness, read access, retention, historical handling and late-guard reconciliation remain unapproved. Part 17.2 is **BLOCKED**; P-04 is **NO-GO**; activation/execution remain disabled.

## Executive decision summary

| # | Exact recommended choice | Current acceptance limit |
| --- | --- | --- |
| 1 | Plugin Runtime-owned, explicit `plugin_runtime` InnoDB table `master_core_plugin_runtime_audit_events` with relational identity/counter fields and bounded P-05 JSON metadata. | No migration exists or exact generated SQL accepted. |
| 2 | One terminal success audit per operation, enforced by a success-only unique key; every audit event has its own ULID. | Generated-key/null semantics need target-engine qualification. |
| 3 | New code-owned `view-plugin-runtime-audit`, additionally requiring authentication and `view-plugin-management` on a read-only API. | No permission, route or grant exists. |
| 4 | Append-only, no Runtime purge or mutation path in first release; general purge remains confined to general Audit Logs. | Database privilege/tamper evidence is not established. |
| 5 | Read-only, separately authorized history inventory before cutover; transfer only if real rows are found and a separate plan is approved. | Real historical row existence is **NOT VERIFIED**. |
| 6 | Entry guard keeps `runtime_outer_transaction_active`; post-admission/lease guard failure reports reconciliation required and preserves caller transaction and persisted operation/lease evidence. | Current late guard throws outside writer catch; recovery path is not implemented. |

This document refines [the six-decision draft](phase17-2-runtime-audit-remaining-owner-decisions.md), [compatibility gate](phase17-2-runtime-audit-implementation-compatibility-gate.md), [final design review](phase17-2-runtime-audit-storage-final-owner-review.md), [transaction design](phase17-2-runtime-audit-storage-transaction-design.md) and [Owner Register §22](phase17-consolidated-owner-decision-register.md#22-part-172-runtime-lifecycle-audit-connection-and-transaction-directions). It leaves those documents and the Owner Decision Register unchanged.

## 1. Exact DDL and ownership

**Verified behavior:** Runtime ten-table migration uses `Schema::connection('plugin_runtime')`; the existing Audit Logs migration uses default `Schema` and creates the general `master_core_audit_events` envelope. `DatabaseAuditLogger` currently inserts Runtime events into the globally configured general table through the supplied Runtime connection. The writer's reconciliation queries use the same global table setting. The dedicated table is absent.

**Alternatives:** mirror the broad Audit Logs envelope, with operation identity buried in JSON; or use a dedicated Runtime envelope with indexed relational identities and bounded JSON. The mirror minimizes logger changes but weakens exact indexed reconciliation and invites accidental general-table routing. The dedicated shape duplicates selected metadata, requiring equality validation.

**Recommendation — proposed exact contract:** add a new versioned migration owned by `packages/core/plugin-runtime/database/migrations/`, explicitly using `plugin_runtime` and InnoDB. Table name: `master_core_plugin_runtime_audit_events`. No alteration of either existing migration. Columns (all `NOT NULL` unless marked nullable):

| Column(s) | Proposed type and constraint |
| --- | --- |
| `id` | `CHAR(26)` ASCII/`ascii_bin`, PK; Core ULID event identity. |
| `operation_id` | `CHAR(36)` ASCII/`ascii_bin`; exact lifecycle operation UUID. |
| `event_name` | `VARCHAR(40)` ASCII/`ascii_bin`; nine P-05 names only. |
| `category` | `VARCHAR(24)` ASCII/`ascii_bin`; fixed `plugin_runtime`. |
| `outcome`, `result` | Each `VARCHAR(16)` ASCII/`ascii_bin`; allowed pairs (`succeeded`,`success`), (`failed`,`failed`), (`denied`,`rejected`). |
| `plugin_id`, `composer_package` | `VARCHAR(128)`, `VARCHAR(191)` ASCII/`ascii_bin`; exact request/package identities. |
| `release_id` | Nullable `VARCHAR(191)` ASCII/`ascii_bin`; mandatory on committed success under current writer contract. |
| `expected_generation`, `observed_generation`, `fencing_token` | Nullable `BIGINT UNSIGNED`; success requires all; each at most 9223372036854775807. |
| `actor_type`, `actor_id` | `VARCHAR(16)`, `VARCHAR(191)` ASCII/`ascii_bin`; approved P-05 actor types, with current logger accepting authenticated `web_user` only. |
| `reason_code` | Nullable `VARCHAR(64)` ASCII/`ascii_bin`; null on success, approved bounded code on failure/rejection. |
| `metadata` | `JSON` bounded by the existing 16 KiB payload policy; exact allowlisted P-05 keys, no arbitrary fields. Relational fields and metadata values must agree. |
| `occurred_at`, `created_at` | `DATETIME(6)` UTC; no implicit default. |
| `terminal_success_operation_id` | Nullable generated `CHAR(36)` ASCII/`ascii_bin`: `operation_id` only for terminal `outcome='succeeded'` events; otherwise NULL. Exact expression/charset requires generated-SQL review. See Decision 2. |

Primary key `id`; proposed indexes `(plugin_id,occurred_at,id)` for authorized timeline and `(operation_id,occurred_at,id)` for reconciliation, plus the Decision 2 unique key. Proposed CHECKs: fixed category, nine-name allowlist, allowed outcome/result pairs, null/non-null reason shape, nonnegative bounded counters, and complete success release/generation/fence shape. No FK to operations is proposed before failure/recovery cardinality and history are qualified. Source validation remains necessary for actor provenance, signatures, release verification and metadata equality; SQL CHECK cannot prove those. Compatibility needs exact generated SQL, row-size/index limits, nullable unique/generated-column behavior and application projection tests on the target engine. The ten-table Runtime schema is not redesigned by this proposal.

**Proposed owner approval wording:** “Approve `master_core_plugin_runtime_audit_events` as a Plugin Runtime-owned, explicit `plugin_runtime` InnoDB table and approve the column, nullability, key, index and validation contract in Decision 1 as the implementation target. Keep the existing default Audit Logs table and migrations unchanged. This approves source design, not migration execution, physical schema acceptance or Oracle MySQL qualification.”

## 2. Success-event uniqueness and duplicate handling

**Verified behavior:** P-05 event IDs include `plugin.recovery.requested`, `plugin.recovery.completed` and `plugin.recovery.failed`; requested and completed can be distinct events for one recovery operation. The current writer's Activate/Deactivate replay reads an operation/state/generation/matching success audit and does not insert a second event. Audit ULID and operation UUID serve different identities. No DB uniqueness currently guarantees one success event.

**Alternatives:** blanket `UNIQUE(operation_id,event_name,outcome)` risks suppressing legitimate repeated request/failure evidence; no uniqueness beyond ULID leaves duplicate success possible; a terminal-success-only unique key protects the required invariant while retaining distinct nonterminal records.

**Recommendation:** `terminal_success_operation_id` is generated as `operation_id` only when `outcome='succeeded'` and `event_name` is a terminal event; specifically exclude `plugin.recovery.requested`, and require the Audit Event Catalog to classify terminal names explicitly. Otherwise it is NULL. Declare a unique index on this generated column. MySQL permits multiple NULLs in a unique index, so nonterminal events retain distinct ULIDs; exact target behavior must be tested, not assumed from MariaDB or SQLite. A second terminal success for the same operation must fail closed and trigger exact persisted reconciliation, never a blind reinsert. A rejected/failure event may coexist with a later terminal success only if the approved state machine permits that sequence; no inferred history rewrite. Current Activate/Deactivate writer remains one operation to one terminal success.

**Proposed owner approval wording:** “Approve at most one committed terminal success audit event per lifecycle operation ID, enforced by a success-only generated nullable key and unique index after exact SQL qualification. Keep a distinct ULID for every event; exclude `plugin.recovery.requested` and nonterminal failures/rejections from that unique key. Duplicate success is reconciled against persisted operation, state, generation and audit evidence, not retried blindly.”

## 3. Least-privilege read permission

**Verified behavior:** `packages/core/roles-permissions/config/roles-permissions.php` registers code-owned abilities. Existing Plugin API routes use `auth:sanctum`, `view-plugin-management` and throttling. The current Plugin Audit Timeline additionally requires `view-audit-logs` and deliberately reads only installation/configuration events from the default AuditEvent model. Publication history has its own permissions.

**Alternatives:** reuse `view-audit-logs`, giving its existing grantees access to lifecycle history, or add a narrower Runtime ability with no automatic grants. The latter fits the current code-owned permission registry and Publication precedent.

**Recommendation:** register `view-plugin-runtime-audit` in the existing ability configuration, without aliases or automatic role grants. A separate GET-only Runtime lifecycle audit route requires `auth:sanctum`, `view-plugin-management`, `view-plugin-runtime-audit` and the existing bounded read throttle. Limit exact plugin ID, P-05 event/outcome and date filters; cap page size and sort by `(occurred_at,id)`. Return safe fields only: event ID/name/outcome, plugin/operation/release IDs, counters/fence, bounded reason and UTC time. Do not return raw JSON, secrets, package paths or actor ID until a separate visibility decision. Preserve current Plugin Timeline/general Audit Logs APIs unchanged; unavailable storage fails closed with a generic response.

**Proposed owner approval wording:** “Approve code-owned `view-plugin-runtime-audit` as an additional, non-auto-granted permission for a separate bounded read-only Runtime lifecycle audit API, combined with authentication and `view-plugin-management`. Keep existing Audit Logs and Plugin Audit Timeline permissions and behavior unchanged; raw metadata and actor identity are not exposed.”

## 4. Retention and immutability

**Verified behavior:** `PurgeExpiredAuditEventsCommand` targets the globally configured general Audit Logs table on default connection and is opt-in. `AuditEvent` rejects model updates/deletes, but that does not prevent direct SQL mutation. Runtime audit has no dedicated storage, model, purge or immutable DB controls yet. Publication events are already excluded from generic purge.

**Alternatives:** indefinite append-only Runtime evidence for the first release, or an explicit bounded retention/archive policy. Automatically reusing general purge would risk deleting operation-reconciliation evidence.

**Recommendation:** no Runtime UPDATE/DELETE API, no generic or scheduled purge reference to the dedicated table, and no automatic deletion in first release. Only the restricted Runtime audit writer may insert. A dedicated read path performs no mutation. Review DB grants/operational access separately; do not claim immutable physical storage from Eloquent alone. Later correction/retention/archive needs an explicit owner policy preserving event and operation evidence.

**Proposed owner approval wording:** “Approve append-only Runtime lifecycle audit evidence with no automatic deletion, update or purge in the first release. Keep the generic Audit Logs retention command scoped to its existing table. Any Runtime correction, retention or archive requires a separate owner decision and must preserve reconciliation evidence.”

## 5. Historical records and cutover

**Verified evidence limit:** source shows the current writer *could* have written P-05 events to the general configured table. Source, fixtures and documents do not prove that it ran against a real database. This task forbids database queries; **whether any historical Runtime lifecycle audit rows exist is NOT VERIFIED**.

**Alternatives:** assume no rows; unconditional transfer; or inspect the exact physical targets under separate read-only authorization and decide based on actual records. The first risks omission and the second risks duplicate or misattributed evidence.

**Recommendation:** before routing changes are enabled, perform separately authorized read-only inventory of default and `plugin_runtime` physical schemas, migration histories and general audit rows limited to the nine P-05 names, with sanitized counts/operation IDs. If verified empty, document that result and perform no transfer. If nonempty, stop cutover; preserve rows and seek a separate idempotent provenance/deduplication/read-continuity approval. Do not backfill, delete or reinterpret data by default.

**Proposed owner approval wording:** “Require a separately authorized read-only historical Runtime audit inventory before cutover. Do not presume rows exist or are absent and do not authorize backfill by this decision. If rows exist, preserve them and require a separate owner-approved continuity and migration plan before changing the write path.”

## 6. Post-admission/lease guard failure and reconciliation

**Verified behavior and risk:** the entry guard checks Laravel depth and exact `plugin_runtime` PDO transaction state before actor/eligibility or writes; tests assert `runtime_outer_transaction_active` and untouched caller transaction. Later `assertConnectionAvailable()` checks occur before admission, before lease and **after lease acquisition but before the writer's `try`**. Admission and lease have separate transactions that can commit. A late guard exception therefore bypasses the writer's `committedEvidence()`, `confirmedNotCommitted()`, `recordFailure()` and normal lease release. Operation `admitted` and lease owner/fence may persist. A PDO/connection swap is also possible. Neither late condition proves lifecycle commit, rollback or a written failure audit.

**Alternatives:** auto-release lease, mark operation failed/write failure audit immediately, or return a distinct reconciliation-required state while preserving caller ownership. The first two may act through a caller-owned PDO or mistake an uncertain outcome for known rollback. The third is fail closed but needs a bounded recovery contract.

**Recommendation:** retain `runtime_outer_transaction_active` for an entry rejection with no admission/lease. After an admission or lease has committed, classify a guard/PDO-identity failure as `operation_reconciliation_required` (or a distinct reviewed code) with the operation ID in an internal safe diagnostic record. Do not return `RuntimeLifecycleExecutionResult` (success-only), claim a success/failure audit, commit/rollback the caller transaction, or release the lease through its PDO. Keep persisted admission/lease/fence unchanged until an independent authorized reconciler, on a fresh verified connection after the caller transaction ends, checks exact operation ID/fingerprint/actor, lease owner/fence, singleton generation, activation state and matching success audit in the dedicated table. Only complete committed evidence supports success; only complete known-noncommit evidence and live fence ownership support a bounded failure record or release. Otherwise remain unavailable/unknown and preserve lease evidence. Expiry alone is never takeover or success evidence. A connection swap reports connection unavailable plus reconciliation required; it is not a confirmed writer rollback. The reconciler's actor, limits and stale-owner proof remain an implementation contract to accept before lifecycle use.

**Proposed owner approval wording:** “Approve `runtime_outer_transaction_active` for pre-admission caller-owned transaction rejection. For any post-admission or post-lease guard/PDO failure, require `operation_reconciliation_required` and preserve operation/lease/fence evidence. No caller transaction may be committed or rolled back; no lease release, failure audit or success claim follows without exact independent reconciliation. Define and test the bounded fresh-connection recovery procedure and stale-owner proof before lifecycle use.”

## Compatibility, implementation sequence and acceptance evidence

The six choices preserve the current general Audit Logs migration, logger `record()` path, AuditEvent model/API, Plugin installation/configuration timeline and generic retention behavior. Dedicated Runtime writes require updating only `recordRuntimeOn()` routing and writer success/failure/reconciliation lookups to one authoritative table definition; no default-connection fallback or independent audit PDO is allowed. New read access must not auto-grant existing users. The Runtime audit table does not authorize plugin execution or create a new trust mechanism.

After **explicit owner decisions**, sequence a separately authorized source task: (1) freeze exact DDL and event cardinality, (2) add a forward-only Plugin Runtime-owned migration without editing applied migration history, (3) route production strict Runtime audit writes and writer reconciliation to the dedicated table, (4) implement stage-aware late-guard classification/recovery, (5) add code-owned permission and GET-only safe read path, (6) test ordinary Audit Logs/Publication compatibility and retention isolation, and (7) review source before any database operation. No step is approved merely by this document.

**Required acceptance:** focused unit and local integration tests using the production `DatabaseAuditLogger` for exact same PDO, no default fallback, operation/event uniqueness, outer Laravel and raw-PDO rejection, caller transaction integrity, late guard after admission/lease, known rollback, ambiguous commit, authorization, pagination/redaction and generic-audit regression. Later, separately authorized isolated MariaDB 10.11.16 tests must verify actual physical schema/InnoDB/SQL, independent-connection visibility, state/generation/success-audit atomic commit, audit-failure rollback, failure-audit bounds, generated unique-key behavior and evidence-based recovery. No database operation was performed here. MariaDB does not qualify Oracle MySQL 8.4.13 under OR-08; OR-09 same-schema/PDO and OR-10 deterministic lock observation remain open. No global `PROCESS`, `SUPER` or `FILE` privilege is proposed.

**Unresolved evidence:** physical schema and PDO transaction behavior; generated-column/unique/CHECK behavior; real historical rows; late-guard recovery and stale-owner proof; exact target-engine migration ordering/recovery; and owner approval of all six recommendations. Until those are resolved, Part 17.2 remains **BLOCKED**.
