# Stage 17 Implementation Authorization Package

**Project:** Laravel Master Core Plugin System
**Prepared:** 2026-11-27
**Purpose:** Request bounded implementation authorization without changing the current owner decisions or security gates.
**Disposition at preparation:** **NO Stage 17 implementation authorization was recorded. This document was a proposal only.** See the dated authorization and execution update at the end of this report.

## 1. Decision boundary

The authoritative source is `docs/architecture/phase17-consolidated-owner-decision-register.md`. It approves policy and architecture directions in defined areas, but Section 2.1 explicitly says implementation authorization is not granted. Sections 5 and 7 preserve separate implementation, schema, migration, database, configuration, deployment, and production-change gates.

This package does not authorize any of those actions. The current task made documentation changes only. The ten-table Runtime migration in `packages/core/plugin-runtime/database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php` is present as proposed source and is not evidence of approved DDL, an executed migration, or durable operation history. It already names `master_core_plugin_operations`; do not create a second operation table before an owner-approved purpose/schema mapping. Preserve all ten table definitions if a later approved design uses them.

P-04 remains **NO-GO**. P-05 and P-06 remain **PENDING**. P-07 is accepted only for its recorded Run #5 matrix: Oracle MySQL Community Server 8.4.13, Laravel 12.x, PHP 8.3.37/8.4.28/8.5.12, and 24/24 recorded probes. This is not multi-node, broad MySQL, or Runtime-schema acceptance.

## 2. Evidence reviewed and current findings

Reviewed the owner register; the implementation progress register through its 2026-11-27 root Plugin Management section; Batch 1B Catalog/MySQL Acceptance; Batch 2K P-04 boundary verification; the P-04 final readiness report; the Plugin Runtime and security acceptance reports; and the current package, Audit Logs, RBAC, API, UI, and proposed migration source. Historical test counts below are retained report evidence, not rerun for this documentation-only task.

Verified current source facts:

- The installer returns an immediate `PluginInstallationResult` and enum status. The file-backed inventory records installed package facts, not attempted, running, failed, interrupted, or recovered operation history.
- The management UI has a history tab for the latest request in the browser session and explicitly says persistent history is unavailable. The diagnostics tab renders a limited projection of dependency, compatibility, installation, and blocker codes.
- The management API has seven documented plugin routes for catalog, installed inventory, details, configuration read/write, contributions, and install requests. It has no persistent history or dedicated diagnostics endpoint. It returns unavailable counts as `null` rather than fabricating zero.
- `PluginCatalogController` already calls the Core `AuditLogger` for install and configuration events. `AuditEventCatalog` already defines `plugin.installation.requested`, `.validation_rejected`, `.completed`, `.failed`, `.recovered`, `.duplicate`, and `plugin.configuration.changed`. The focused API tests use an in-memory `AuditLogger` double; the progress register does not claim database-backed plugin audit persistence acceptance.
- `DatabaseAuditLogger` persists through the existing Audit Logs table and validates event names, outcome, bounded metadata, and payload size. Its contract requires synchronous persistence. The generic Audit Logs read API supports category, event, actor, subject and other filters, but has no plugin-ID metadata filter. Existing authorization includes `view-audit-logs`.
- Installation is a filesystem operation while audit events are written through the application database. They do not share an atomic transaction. Today an install can complete before recording the final audit event; if that audit write fails, the controller returns an unavailable error even though the installer may have changed files. A future status contract must represent this ambiguity honestly and define safe retry/reconciliation behavior; it must not report an unconfirmed success or imply rollback.
- Plugin API feature tests define Gate decisions directly. They verify route gates/throttles, but do not prove persisted role-to-ability assignment through the database. The current UI has retained Vitest evidence and typecheck evidence in the progress register; authenticated browser acceptance remains unverified.
- No production lease/fencing writer, required-node inventory/barrier, lifecycle writer, active-provider adapter, or multi-node operation is evidenced. The prepared manual MySQL repository workflow is a snapshot-reader integration suite, not multi-node acceptance.

## 3. Authorization matrix

“Safe” below means the proposed group does not require a production database, migration, root Composer/vendor edit, or external system. It still requires explicit implementation authorization because the owner register grants none. No group in this matrix is authorized by this package.

### A. Source-only work without DB, migration, protected Composer, or external-system changes

| Group | Objective and current status | Exact proposed changes / likely files | DB / migration | Composer | Security impact and dependencies | Required authorization and acceptance criteria |
|---|---|---|---|---|---|---|
| A1 — Installation result contract | **PARTIAL.** Installer result and immediate API response exist; durable operation identity/history and clear audit-failure outcome semantics do not. | Define a closed, typed contract for one synchronous installation request and its result/reason codes. Reconcile `PluginInstallationState`/`PluginInstallationResult` and controller response mapping without inventing persisted states. Add focused DB-free tests for each returned result and for “install completed but final audit unavailable.” Likely: `packages/core/plugin-runtime/src/Installation/PluginInstallationState.php`, `PluginInstallationResult.php`, `DataOnlyPluginInstaller.php`, `src/Http/Controllers/PluginCatalogController.php`, their unit/feature tests, API types/tests. | None for this bounded contract; no persistent history. | None. | Must distinguish request acceptance, actual filesystem result, and audit-record result; preserve inactive state and the current publisher-trust gate. Depends on a documented install/audit failure policy. | Explicit owner authorization for this source-only scope. Pass when all result paths are truthful; retries are idempotent or explicitly rejected; no path, secret, or raw exception is returned; API never implies activation. |
| A2 — Structured read-only diagnostics | **PARTIAL.** Detail API and UI show selected status/reason codes. Invalid-package diagnostics are unavailable, and discovery failure remains sanitized/fail-closed. | Add a bounded diagnostic projection to the existing detail response and UI: stable code, severity, subsystem, and safe human-readable summary derived only from validated catalog/inventory/trust/dependency/configuration results. Keep whole-catalog failure behavior; do not turn a corrupt catalog into a partial trusted catalog. Update API types and mock/unit/UI tests. Likely: `PluginCatalogController.php`, `resources/js/admin/plugins/{types.ts,PluginManagementPage.vue,PluginManagementPage.test.ts}`, Runtime API tests and progress evidence. | None; computed from current data only. No diagnostic persistence. | None. | Allowlist codes and fields; omit paths, raw exceptions, manifests’ secret defaults, signatures/private keys, and sensitive configuration. Invalid input must not gain additional execution or route behavior. | Explicit owner authorization for read-only projection only. Pass when known/unavailable/empty states are distinct, response is no-store, unknown codes are safely normalized, and malformed catalog remains unavailable as a whole. |
| A3 — UI status and diagnostics acceptance | **PARTIAL.** UI tests exist; retained progress evidence records typecheck and targeted Vitest pass, but live authenticated browser acceptance is not complete. | Extend existing Vue states for requested/result/error and structured diagnostics; test loading, empty, unavailable, rejection, idempotent result, and safe diagnostic rendering. No new action or activation control. Likely: `resources/js/admin/plugins/PluginManagementPage.vue`, `.test.ts`, `api.ts`, `types.ts`, admin routes tests. | No DB in component tests. | None. | Must label session-only request feedback as such; never fabricate historical events, success, or diagnostic counts. | Explicit owner authorization. Pass when component tests and typecheck pass; browser verification is a later separate group and not implied by mock tests. |

### B. Work requiring explicit implementation authorization and owner-contract decisions

| Group | Objective and current status | Exact proposed changes / likely files | DB / migration | Composer | Security impact and dependencies | Required authorization and acceptance criteria |
|---|---|---|---|---|---|---|
| B1 — Installation AuditLogger semantics | **PARTIAL / integration exists.** Install/configuration events are sent through `AuditLogger`; current plugin API tests use a test logger. Event definitions exist, but database persistence and cross-resource outcome behavior are not accepted. | Review and, only after agreement, adjust the existing install event ordering/outcomes and bounded metadata. Define correlation/operation identity policy and what response is returned when the file operation succeeds but final audit persistence fails. Keep installer idempotency and no code execution. Likely: Plugin Runtime controller/installer and tests; Audit Logs event catalog/tests only if event definitions change. | Runtime request writes the existing audit table through the current logger. No new table assumed. Persistence integration tests require the separate DB-test authorization in C2. No Runtime migration by default. | None. | Audit failure must not be disguised as install failure or success. Avoid secrets/paths. Installation audit events are distinct from lifecycle transitions and do not resolve P-05 for lifecycle writers. | Explicit implementation authorization plus an agreed install/audit failure contract. Pass when event names/outcomes are catalogued, failure and duplicate paths have exact assertions, and test-double evidence is clearly separated from DB persistence evidence. |
| B2 — Audit-event history API and UI | **IMPLEMENTED IN THE AUTHORIZED READ-ONLY SCOPE; see Section 10.** UI session feedback existed; the new timeline reads actual Core Audit Logs rows. | Add a read-only, paginated Plugin-related audit-event query over existing Audit Logs records, filtered at the database query layer by catalogued event/category and exact `metadata.plugin_id`. Label this **audit-event history**, not a transactional operation ledger. Likely: `packages/core/plugin-runtime/routes/api.php`, new controller/request and tests; `resources/js/admin/plugins/*`; permission tests. | Reads existing audit table; no new table/migration. Runtime reads the configured Audit Logs connection; isolated SQLite persistence/query verification is authorized and recorded in Section 10. | None. | Requires both plugin-management and audit-history visibility (`view-plugin-management` plus `view-audit-logs`); no broad global audit data leakage. Filter/paginate in SQL, omit metadata and sensitive context, no-store, deny by default. | Accepted for the scoped read-only endpoint/UI and isolated SQLite verification. Production database persistence and role-assignment verification remain unclaimed. |
| B3 — Database-backed RBAC verification | **UNVERIFIED.** Current plugin endpoint tests define Gate results directly; role-assignment acceptance is not claimed. | Add isolated integration tests that create/use the approved test schema, assign existing plugin/audit abilities through actual Core RBAC persistence, then exercise each API permission boundary. Do not add a production permission or weaken existing gates as part of verification. Likely: `packages/core/plugin-runtime/tests/Feature/*`, `packages/core/roles-permissions/tests` only if a confirmed integration defect exists. | Uses isolated disposable test DB; may require executing existing Core RBAC test migrations. No production DB and no Runtime migration needed for this test by default. | None. | Proves persisted role-to-ability checks rather than a test-defined Gate; test identities and grants remain confined to the isolated test database. | Separate explicit test-database/migration authorization. Pass when anonymous, authenticated-unprivileged, plugin-manager-only, audit-viewer-only, and correctly granted users produce expected 401/403/2xx results through real middleware and persisted assignments. |

### C. Work requiring separate database or migration authorization

| Group | Objective and current status | Exact proposed changes / likely files | DB / migration | Composer | Security impact and dependencies | Required authorization and acceptance criteria |
|---|---|---|---|---|---|---|
| C1 — Persistent operation ledger (conditional) | **NOT IMPLEMENTED.** The current file inventory is not history. The proposed Runtime migration already defines `master_core_plugin_operations`, but exact DDL/purpose is not owner-approved and the migration is not evidence of deployed schema. | First decide whether audit events satisfy installation event history. Only if durable state transitions (including running/interrupted/recovered) are required, review the existing operations table against that use case. Do not create a duplicate table. Propose any schema mapping/change, data retention, idempotency, actor identity, state transition and recovery contract; revise the migration only after a separate implementation/schema authorization. Likely: Runtime migration, operation repository/service/models, tests, API/UI. | New/changed persisted Runtime state; likely migration. Requires separate exact DDL approval, database identity, verified backup and restore/recovery plan before execution. Preserve all ten existing Runtime table definitions and the `plugin_runtime` connection decision. | None by default. | This is authoritative state for operation status only if its transaction/lease/fencing contract is approved. No activation writes, automatic plugin migrations, or execution are included. | Owner decision on purpose/DDL, explicit implementation authorization, then separate migration-execution authorization. Pass after isolated migration/integration tests, idempotency/concurrency/failure/recovery evidence, backup verification, and approved environment migration verification. Stop if any backup/migration/live verification step fails. |
| C2 — Audit persistence acceptance | **PARTIAL.** Isolated SQLite proves the existing `DatabaseAuditLogger` writes catalogued Plugin events to the existing Audit Logs schema and the timeline queries them. Production/runtime persistence is not verified. | Further verification, if authorized, may verify actual Plugin Runtime request-to-logger persistence in an isolated environment; do not change audit writing behavior. Use existing Audit Logs schema; no Runtime table required. | Existing Audit Logs table in the explicitly disposable SQLite in-memory test only. No XAMPP, external, production or application DB. | None. | Preserve existing catalog and writer semantics. Do not claim atomicity between filesystem installation and database audit persistence. | The limited SQLite verification is completed; broader persistence acceptance is not claimed. |
| C3 — Authenticated browser acceptance | **NOT VERIFIED.** The progress register records component/Vitest and typecheck evidence; authenticated browser acceptance is unverified. | Exercise the actual Plugin Management navigation and API through a browser using an approved isolated application/test environment. Cover permitted and denied roles, catalog/detail, diagnostics/history empty/unavailable, install rejection/success result fixtures, configuration redaction, responsive layout, and error/loading states. Likely: `tests/browser/*`, browser support harness, and possibly a test-only fixture; no product-code changes expected unless a defect is found and separately authorized. | Use an isolated test database only if required by the actual auth middleware/fixtures; no local XAMPP, shared, external, or production DB. Any test migration requires the separate authorization in R3. | None. | Verify server-side auth, not only navigation visibility. Prevent browser fixtures from exposing credentials/secrets and never exercise real publisher trust or activation. | Separate browser/test-environment authorization. Pass with recorded viewport/browser, user/role fixture, endpoint statuses, visible states, console/network errors, and clear separation from mocked component tests. |
| C4 — Multi-node Runtime verification | **NOT IMPLEMENTED / NOT VERIFIED.** Approved architecture specifies shared Central MySQL; no node readiness/orchestration implementation is evidenced. Current MySQL suite is a repository snapshot-reader harness, not a multi-node deployment test. | After P-06 resolves required-node inventory and orchestration, implement/verify separate application-node identities, readiness records, coordinated deployment and failure/recovery barriers using the approved Central MySQL lease/fencing policy. Do not call one process/two connections multi-node acceptance. Likely: Runtime coordination/readiness/lease services, isolated MySQL integration fixtures/workflow, deployment-specific harness and reports. | Requires isolated Central MySQL integration; Runtime schema/lease changes may require migration. No live/local/production DB. | No root Composer changes expected; review explicitly before any dependency proposal. | Depends on P-04 for artifact loading, P-06 for node inventory, P-07 only for its exact matrix, and P-01 operational backup details. Fail closed on Central DB loss; no automatic failover claim. | Separate implementation, CI dispatch/environment, and any migration authorization. Pass with independent nodes/processes, contention/fencing and node-failure tests, all-node readiness evidence, exact DB/server identity, and no P-04 bypass. |

### D. Work blocked by unresolved security or architecture gates

| Group | Blocker / current status | Exact work held | Files/packages likely affected | DB / migration / Composer | Required resolution and acceptance |
|---|---|---|---|---|---|
| D1 — P-04 execution/loading interlock | **NO-GO.** Composer `autoload.files` executes before Laravel bootstrap; queue job deserialization precedes middleware; stale/untagged route-cache bypass and safe artifact loading/publication are not accepted. | No activation writer, active-provider adapter, plugin routes/callbacks, or claims of secure execution. Keep route-cache consumption disabled and plugins inactive. | Bootstrap/Plugin Runtime loader, route and queue boundaries, architecture and adversarial tests. | Potentially root build/Composer graph changes; protected root Composer changes require separate explicit authorization. Any DB/schema needs separate approval. | Demonstrate an owner-reviewed pre-bootstrap/build graph boundary, pre-deserialization queue policy, stale-route rejection, complete artifact pair loading/publication and execution interlock; then obtain explicit P-04 owner acceptance. Do not weaken or bypass the gate. |
| D2 — Production publisher trust/publication | **UNAVAILABLE / NOT APPROVED.** Current provider binds `UnavailablePublisherTrustStore`; signature validity is separated from trust. | No production trust keys/source, publisher approval/revocation, or marking packages installation-eligible based on test keys. | Trust store, governance, catalog/publication services and tests. | No DB assumed initially; production trust persistence/configuration would need separate approval. | Owner approves trust-source governance, key lifecycle/revocation, approver authorization and audit contract; independent trust verification before production publisher acceptance. |
| D3 — P-05 lifecycle audit contract | **PENDING.** Existing install/config event catalog does not decide lifecycle event names, CLI actor attribution, bounded metadata, transaction semantics, or failure policy for lifecycle writes. | No activation/deactivation/lease/recovery writer or lifecycle operation audit claim. | Audit event catalog, Plugin Runtime lifecycle repository/services, RBAC, tests. | Likely shares transaction/schema design with the approved Runtime authority; requires separate database/migration authorization if persisted state changes. | Owner must decide the closed event catalog, actor identity for CLI, same-transaction semantics and failure behavior, then separately authorize implementation. |
| D4 — P-06 topology/orchestration | **PENDING.** Required nodes, workers, drain/restart and all-node readiness barrier are not defined. | No multi-node deployment/readiness acceptance or support claim. | Runtime node inventory/readiness, deployment orchestration and integration harness. | Shared Central MySQL; possible schema/migration and workflow dispatch. | Owner defines authoritative required-node inventory and readiness proof. Then authorize a bounded implementation/test plan. |

## 4. Prioritized implementation sequence at package preparation

1. **Owner decision first:** authorize the bounded A1/A2/A3 source-only slice described in Request R1 below. Keep audit persistence, activation, publisher trust, and database writes out of scope.
2. **Implement A1 then A2/A3 together:** settle immediate install result semantics, add safe diagnostic projection, and update the existing Vue screen and DB-free tests. This is one cohesive source/API/UI slice; do not split into needless batches. It creates no durable history.
3. **Decide the install audit failure contract, then B1:** use the existing `AuditLogger` and event catalog; test in-memory logger behavior first. Do not claim DB persistence or transaction atomicity.
4. **Authorize C2 and B3 test scope:** verify plugin event persistence and actual RBAC assignment in an isolated disposable database. This does not require a new Runtime migration by itself. Keep test migration authorization separate from runtime migration authorization.
5. **Choose history semantics:** if an audit event timeline is sufficient, authorize B2 and query existing `master_core_audit_events`, gated by both `view-plugin-management` and `view-audit-logs`. If durable operation state is required, pause for C1's purpose/DDL decision; reuse or revise the already-proposed operation table only after approval. Do not create duplicate tables by default.
6. **Browser acceptance:** after API authorization and isolated fixture are approved, verify navigation, role-gated access, event filters/pagination, diagnostics, errors, loading and empty/unavailable states. Keep browser evidence separate from component tests.
7. **Multi-node work only after P-06 and P-04 prerequisites:** decide required nodes and resolve loader/execution gates first. Then request scoped isolated MySQL/CI and any migration authorization. A successful single-node or repository snapshot test cannot substitute.
8. **Keep D1/D2 closed:** no plugin execution, activation, production trust, or multi-node readiness claim until the specified owner decisions and adversarial acceptance evidence are complete.

Dependencies that can proceed independently after R1: A1, A2/A3 and mock-based API/UI tests. B1's install-event review can be designed in parallel, but changing its event contract depends on the audit failure decision. B2 and B3 depend on explicit DB/test authorization. C1 is conditional, not an assumed requirement. C3 depends on P-06 and P-04; it is not a near-term batch.

## 5. Approval requests

### R1 — Bounded source-only implementation authorization (recommended next decision)

- **Decision requested:** authorize A1/A2/A3 only: synchronous installation result semantics, safe read-only structured diagnostics, existing Plugin Management API/UI projections, and DB-free tests.
- **Recommended decision:** approve with the exact boundaries below.
- **Why:** these address truthful request outcomes and diagnostics without waiting for persistence contracts or changing Runtime authority.
- **Will change:** only the listed Plugin Runtime source/API tests and admin plugin UI/types/tests.
- **Will not change:** databases, migrations, audit event catalog/persistence, root Composer/lock, vendor, workflows, publisher trust, activation, execution, routes for plugins, Runtime schema, or security gates. No persistent history is claimed.
- **Risks:** filesystem install and database audit cannot be made atomic by this group; the response must expose an unknown/unavailable audit outcome honestly and rely on the existing idempotency boundary.
- **Rollback:** revert only the authorized source/API/UI files; no data/schema rollback is needed. Preserve existing worktree modifications and inspect exact paths before any revert.
- **Verification:** targeted PHP unit/API tests with fakes and no DB, Vue tests, TypeScript check, `git diff --check`; no browser/DB/migration claim.

### R2 — P-05 audit event and actor contract

- **Decision requested:** approve or revise the lifecycle audit catalog, bounded metadata allowlist, CLI actor representation, same-transaction requirements, and behavior if audit persistence fails.
- **Recommended decision:** decide this contract before any lifecycle writer. Keep installation request events distinct from activation lifecycle events. Treat filesystem-install status as non-atomic with database audit and require an explicit reconciliation outcome rather than claiming cross-resource rollback.
- **Why:** P-05 is a recorded dependency for lifecycle operations; existing `AuditLogger` alone does not settle lifecycle semantics.
- **Will change after approval:** later event catalog and producer design, then separately authorized code.
- **Will not change:** no lifecycle writer, operation DDL, migration, trust store, or plugin execution as a consequence of policy approval alone.
- **Risks:** if audit failure semantics are ambiguous, the UI can report the wrong operation outcome or retries can obscure what happened.
- **Rollback:** policy decision is documentary. Later code rollback must preserve append-only audit records and cannot imply a persisted state transition was undone.
- **Verification:** closed-catalog tests, metadata redaction/bounds, HTTP/CLI actor tests, same-transaction tests on the approved DB, and explicit injected audit-failure tests.

### R3 — Isolated database verification authorization (partially authorized for timeline only; see Section 10)

- **Decision requested:** authorize a uniquely scoped disposable test database and the exact existing test migrations needed for plugin AuditLogger persistence and database-backed RBAC verification.
- **Recommended decision:** authorize only isolated test DB use with strict DB identity preflight; prohibit local XAMPP, external/shared, and production connections. Specify whether existing Core Audit Logs/RBAC test migrations may run. This is not Runtime migration execution authorization.
- **Why:** current tests mock Gate decisions and AuditLogger; they do not prove persisted role assignments or plugin event rows.
- **Will change after approval:** test harness/fixtures and possibly DB-free tests; no product schema by default.
- **Will not change:** no Runtime lifecycle migration, no data in a shared application DB, no permission weakening, and no production user/role changes.
- **Risks:** a misconfigured test could target a non-disposable database; identity preflight and unique schema checks are mandatory.
- **Rollback:** drop only uniquely named disposable test schema objects created by the test after confirming exact DB/schema identity; preserve all other state.
- **Verification:** report exact driver/server/schema identity, migrations run, tests/assertions/failures, and prove the intended DB was isolated.

### R4 — History source decision and conditional Runtime DDL

- **Decision requested:** choose whether Plugin Management needs (a) an audit-event timeline over existing Audit Logs rows, or (b) a durable operation state ledger with explicit state transitions across requests/nodes. Separately decide whether the proposed `master_core_plugin_operations` table is intended for that second purpose and approve exact DDL only after review.
- **Recommended decision:** first implement only an audit-event timeline using existing Audit Logs persistence if that satisfies operator needs. Keep it labeled event history. Do not add a new table. If lifecycle/durable state is required, use the existing proposed ten-table mapping as the review baseline, not as approved DDL; require exact owner approval before any migration.
- **Why:** current Audit Logs events already persist when the DB logger is used, while the Runtime migration already proposes an operations table. Creating another table before mapping these contracts risks duplicate and inconsistent sources of truth.
- **Will change after audit-timeline choice:** read-only query/API/UI over existing audit records. After ledger/DDL approval: the approved Runtime schema/repository only.
- **Will not change:** no migration execution, no table deletion/renaming, no operation ledger claim from audit rows alone, no automatic plugin migrations.
- **Risks:** audit rows do not currently provide a stable cross-request operation ID or full state-transition ledger; existing generic query lacks plugin-ID metadata filtering. Runtime operations DDL remains unapproved.
- **Rollback:** read endpoint/UI code can be reverted without data changes. A populated operation ledger needs a reviewed non-destructive rollback; do not drop populated tables automatically.
- **Verification:** contract review, exact DDL matrix, isolated schema migration tests, query scoping/authorization tests, idempotency and recovery tests. Migration execution requires a separate authorization with verified backup and recovery plan.

### R5 — P-06 required-node inventory decision

- **Decision requested:** define authoritative required application nodes/workers, node identity and how each node proves cache/release readiness before declaring a multi-node rollout complete.
- **Recommended decision:** specify fail-closed behavior when a required node is missing or stale; decide worker drain/restart and operator recovery requirements. Do not infer a node list from whichever nodes happened to report.
- **Why:** DB-02 approves shared Central MySQL architecture but not the inventory or orchestration contract.
- **Will change after decision:** a reviewed node/readiness/orchestration design and later scoped implementation request.
- **Will not change:** no deployment, workflow dispatch, node registration, DB schema, or support claim from this decision alone.
- **Risks:** incomplete inventory can report rollout success while a required node serves stale artifacts.
- **Rollback:** policy decision only; future deployments require a non-destructive abort/restore plan.
- **Verification:** independent per-node release/cache identity, stale/missing node, timeout, recovery, and all-node barrier tests.

### R6 — P-04 loader/security boundary

- **Decision requested:** do not approve execution now. Request a technical evidence package for a feasible pre-bootstrap Composer/build boundary, queue pre-deserialization policy, stale-route rejection, artifact loading/publication, and execution interlock; decide P-04 only after review of that proof.
- **Recommended decision:** retain **NO-GO** and all current disabled states until the complete evidence and acceptance are available.
- **Why:** Composer `autoload.files` and queue deserialization occur before Laravel middleware/Provider Guard; existing route-cache and provider filters are defense in depth, not the missing interlock.
- **Will change after future approval:** only the independently approved security design and tests, then separately authorized implementation.
- **Will not change:** no execution/activation, no Composer graph modification under this package, no route-cache re-enable, no P-04 downgrade.
- **Risks:** any post-bootstrap-only guard leaves pre-bootstrap code execution outside the boundary.
- **Rollback:** preserve provider-free behavior, leave route cache unavailable for Plugin Runtime, and keep all plugins inactive.
- **Verification:** adversarial Composer sentinel, queue payload execution-order fixtures, stale-route bypass tests, production-loader proof, artifact pair consistency/fencing tests, and owner acceptance.

### R7 — Manual isolated MySQL workflow dispatch (only when needed)

- **Decision requested:** if the current authorized Run #5 evidence does not cover the specific Plugin Runtime query under review, separately authorize dispatch of the prepared manual-only `Plugin Runtime MySQL repository integration` workflow, within the previously described ephemeral schema/job credential boundary.
- **Recommended decision:** dispatch only after reviewing the workflow and confirming its identity preflight/fixture DDL; do not treat it as multi-node acceptance or migration authorization.
- **Why:** an unrun workflow proves test preparation only. The existing 24/24 Run #5 acceptance covers only its exact recorded matrix and probes.
- **Will change:** external CI run evidence only.
- **Will not change:** source, database schema outside the ephemeral job, P-07 scope, production support claims, or migration authorization.
- **Risks:** workflow changes or credentials outside the defined disposable service would exceed the evidence scope.
- **Rollback:** terminate the job if identity/preflight fails; ephemeral job resources expire with CI. Preserve logs as evidence.
- **Verification:** capture run ID, service version, actual PDO/server/schema identity, test names/results and teardown; report skipped/failed probes accurately.

### R8 — Authenticated browser acceptance

- **Decision requested:** authorize a bounded browser run of the existing Plugin Management flow in an isolated test environment, including isolated auth/role fixtures and an isolated database only if the actual middleware requires it.
- **Recommended decision:** approve only after R3 defines the exact test database/migration boundary; keep real publisher trust, package activation and plugin execution disabled.
- **Why:** component tests and typecheck do not prove rendered navigation, server-side role enforcement, or end-to-end API/UI state.
- **Will change:** browser test evidence and, if separately approved, test-only harness fixtures. Any discovered product defect requires its own code authorization.
- **Will not change:** product data, live XAMPP/shared/production databases, migrations outside the approved isolated fixture, trust state, activation, execution, or deployment.
- **Risks:** a test harness can accidentally bind to a configured non-test database; strict environment and identity preflight are required.
- **Rollback:** stop before requests if the environment identity is wrong; remove only unique test fixtures created by the approved harness. No broad cleanup.
- **Verification:** record browser/version/viewport, authenticated role fixture, API request and response status, navigation/permission behavior, loading/empty/unavailable states, console/network errors, and teardown. Report browser results separately from mocked Vitest results.

## 6. Exact next owner decision at preparation

Recommended next decision text:

> **Authorize Stage 17 source-only Group A1/A2/A3** to refine synchronous installation result semantics, add a bounded read-only diagnostics projection to the existing Plugin Management API/UI, and add DB-free PHP/Vue/TypeScript tests. Scope is limited to Plugin Runtime source/API tests and `resources/js/admin/plugins` files. Exclude all database access, migrations, durable operation history, AuditLogger/event-catalog changes, root Composer/lock/vendor changes, workflows, publisher trust, activation, plugin execution, plugin route exposure, and any change to P-04/P-05/P-06/P-07 status. Acceptance must distinguish the filesystem outcome from audit availability, avoid fabricated history/diagnostics, protect secrets/paths, and leave every plugin inactive. Approval applies to implementation only; it does not authorize a later database or migration operation.**

At preparation time, if R1 were declined or deferred, no source changes would be made. After R1, the next policy decision before lifecycle audit writers should be R2 (P-05 contract); database and migration approvals remain separate. The later owner authorization is recorded below and is limited to A1/A2/A3.

## 7. Evidence and limits

- `project-management/reports/Laravel-Master-Core-Plugin-System-Implementation-Progress.md` is the current implementation status register. Its 2026-11-27 root integration section records seven API routes, API and UI implementation, historical DB-free PHP/Vitest/typecheck evidence, and the remaining unverified browser/database-backed authorization acceptance.
- `project-management/reports/Stage-17-Implementation-Batch-1B-Catalog-and-MySQL-Acceptance.md` records MySQL integration preparation, not an executed Runtime MySQL acceptance run.
- `project-management/reports/Stage-17-Implementation-Batch-2K-P04-Consolidated-Security-Boundary-Verification.md` records Composer pre-bootstrap and queue deserialization blockers and explicitly retains P-04 NO-GO.
- `docs/reports/plugin-runtime-implementation-report.md` and `docs/reports/security-acceptance-report.md` distinguish implemented data-only foundations from blocked production execution.
- At preparation time, no tests, browser session, database, migration, Composer command, workflow dispatch, or product-code operation was performed. Those preparation-time status claims were source/report reconciliation, not fresh acceptance evidence. Later A1/A2/A3 verification is recorded in Section 9.

## 8. Worktree and preservation

At package preparation, changes were limited to this authorization package and its reference in the existing implementation progress register. Later scoped A1/A2/A3 changes are listed in Section 9. No staging, committing, cleanup, overwriting, or removal was performed. Root Composer files, vendor, migrations, application databases, Runtime activation/execution state, workflows, and historical reports remain untouched.

## 9. Owner authorization and A1/A2/A3 execution update — 2026-11-27

### Scoped authorization recorded

The owner subsequently explicitly authorized **A1 Installation Result Semantics**, **A2 Read-only Diagnostics**, and **A3 Plugin Management API/UI Projection** for source-only implementation and DB-free tests. This later decision supersedes the preparation-time disposition only for those three groups. It does not amend the consolidated owner-decision register, authorize any B/C/D group, or alter P-04/P-05/P-06/P-07.

The authorization excludes database access or modification, migrations, schema or table changes, AuditLogger or audit-catalog semantics, persistent operation history, a history API, root Composer files, vendor edits, plugin activation/execution, publisher trust, security-gate changes, workflow dispatch, and deployment.

### Implemented within the authorization

- **A1:** Added a typed `recovery_required` result and closed recovery status (`not_required`, `required`, `recovered`). The data-only installer reports inventory persistence failure after atomic package publication as recovery-required, reconciles an exactly verified package/inventory gap idempotently, and rejects mismatched inventory bindings. API result projection exposes allowlisted machine reason codes, request result and recovery state, and always reports `activated: false`. A known installer outcome remains visible if the existing final AuditLogger call is unavailable; audit event names, order, and catalog semantics were not changed.
- **A2:** Added a structured, allowlisted, read-only diagnostics projection to the existing detail/catalog API and Vue type contract. The projection derives only from current signature, trust, dependency, compatibility, and inventory results; it does not include raw exception text, package paths, secrets, or persisted diagnostics. `available` with an empty item list is distinct from an unavailable response.
- **A3:** Extended the existing Vue management view to render structured diagnostics states and the latest request result in the current browser session, including rejection, recovery and audit-unavailable cases. Rejection does not gain synthetic recovery or reason data. Persistent history remains explicitly unavailable. No activation or execution control was added.

### Verification evidence and limits

- PHP 8.4.27 / PHPUnit 11.5.57 DB-free selection: **33 tests, 344 assertions, 1 platform skip, 0 failures**. Selection: installer, result projection, and Plugin Catalog API tests. It does not run Runtime migration/MySQL tests. The single skip is the filesystem-dependent symlink case.
- Focused Vue/Vitest selection: **2 files, 16 tests, 0 failures**. The run required execution outside the child-process sandbox because in-sandbox Vite/esbuild startup failed with Windows `spawn EPERM` before collection.
- `npm.cmd run typecheck`: **PASS**.
- A warning from the deliberately unavailable inventory-lock fixture was removed by suppressing the expected `fopen` warning; the installer continues to return the typed failure result. The final PHP run had no warnings.
- The successful installation HTTP path remains unreachable under the current `publication_not_approved`/publisher trust gates. Those gates were not weakened; the HTTP rejection and diagnostics paths were tested, and installer/result semantics were tested DB-free in the package suite. Therefore no claim is made that an approved publisher installation succeeded end-to-end through HTTP.
- No database, migration, Composer operation, vendor edit, browser session, workflow, activation, or plugin execution was performed. Browser acceptance, DB-backed RBAC, and AuditLogger persistence remain unverified.

### Current disposition and next decision

A1/A2/A3 are implemented and their stated checks pass. The owner later selected Option A (existing Audit Logs timeline); this resolves the source-choice question in R4 and explicitly rejects a separate durable ledger. The scoped B2 timeline and SQLite verification are implemented in Section 10. Remaining database-backed RBAC verification and browser acceptance are still separately gated. P-04 remains **NO-GO**, P-05/P-06 remain **PENDING**, and P-07 remains accepted only for its exact recorded matrix.

## 10. Owner decision and read-only Plugin Audit Timeline implementation — 2026-11-27

### Owner decision and scope

The owner selected **Option A — a read-only Plugin audit-event timeline over existing Core Audit Logs records** and rejected a separate durable Plugin Operation Ledger. The owner authorized inspection, the timeline contract, authenticated API, Vue display, and verification on an isolated disposable SQLite database only.

This authorization does not permit table/schema or migration changes, any Runtime migration, audit catalog or writer semantics, Composer/vendor changes, activation/execution, publisher trust changes, security-gate changes, production/external/application DB access, workflows, or deployment. No event writer was changed. The consolidated owner decision register and P-04/P-05/P-06/P-07 remain unchanged.

### Evidence from the existing Audit Logs package

- The existing package-owned table is `master_core_audit_events`, configured by `master-core-audit-logs.table`. The existing Audit Logs migration defines an append-only ULID row with event name, category, outcome, source, actor/subject identifiers, correlation and request context, JSON before/after values and metadata, and UTC occurrence/creation timestamps. Existing indexes support time, category, event, actor, subject, and correlation queries. No Plugin table is needed.
- `AuditEvent` is a read-only representation: model updates/deletes throw; timestamps use the existing UTC cast. `AuditLogsServiceProvider` binds `AuditLogger` to `DatabaseAuditLogger` and loads the existing schema. `DatabaseAuditLogger` accepts only closed-catalog events, filters metadata through event-specific allowlists, and inserts into the configured existing table.
- Neither `DatabaseAuditLogger` nor `AuditEvent` pins a separate connection in source; they use Laravel's default connection unless the host explicitly configures otherwise. The isolated test forces and asserts SQLite `:memory:` before writing/querying.
- The existing catalog registers seven Plugin events: `plugin.installation.requested`, `.validation_rejected`, `.completed`, `.failed`, `.recovered`, `.duplicate`, and `plugin.configuration.changed`. The Plugin Runtime controller has writer call sites for request/rejection and the post-installer completed/failed/duplicate results, plus configuration changes. The completed/failed/duplicate branch remains unreachable while the current `publication_not_approved` blocker is present. `.recovered` is catalogued but has no current Plugin Runtime writer call site. None of this changes audit-writing behavior.
- Every registered Plugin event declares `plugin_id` in its allowed metadata. The Plugin Runtime controller supplies that field in the existing writer calls. The generic Audit Logs list request does not allow Plugin categories and has no `metadata.plugin_id` filter; returning its general-purpose resource would also expose metadata and request context. The timeline therefore performs exact server-side JSON-path scoping and projects only selected safe fields.
- No application, XAMPP, external, or production audit records were read. The test below proves existing writer/table/query behavior with actual rows in isolated SQLite memory; it does not prove production data currently exists or that production audit persistence is operational.

### Implemented contract

- Added `GET /api/v1/plugins/{pluginId}/audit-events` under the existing Plugin API. It requires Sanctum authentication, `view-plugin-management`, and `view-audit-logs`, with the existing 30-per-minute throttle.
- The query is read-only and matches only registered Plugin event names with their catalogued Plugin category and exact `metadata.plugin_id`. It never matches by broad text search or leaks another Plugin's records. The endpoint does not depend on the current catalog, so records remain queryable for a syntactically valid Plugin ID even if its package is no longer discovered.
- The stable response contains `plugin_id`, and each actual row's `id`, `event_name`, Core-generated `description`, `category`, `outcome`, `source`, and UTC ISO-8601 `occurred_at`; pagination metadata follows the existing API shape. Metadata, actor IDs, IP, user-agent, request details, before/after snapshots, hashes, and other audit payload are omitted.
- Filters: `from`, `to` (application timezone, bounded to the configured 90-day maximum), catalogued `event_name`, and `outcome`; `page` and `per_page` are validated (`10`, `25`, `50`, or `100`). Rows sort by occurrence time and ULID descending. A valid empty query returns 200 with `events: []` and total 0. Query/storage failures return a generic no-store 503 `plugin_audit_timeline_unavailable`.
- The Vue History tab now displays actual timeline events, accurate event codes/descriptions/timestamps, loading, empty, unavailable, permission/error states, and pagination. The latest request summary remains clearly session-only and distinct from the persisted audit-event timeline. The view does not synthesize records or absent fields.

### Verification and limits

- `PluginAuditTimelineApiTest` explicitly asserts SQLite driver and `:memory:` database identity, then invokes only the existing Audit Logs migration `up()` definition to create the authorized audit table in that disposable in-memory database. It does not run Plugin Runtime migrations or connect to any other database. It calls the workspace `DatabaseAuditLogger`, confirms rows were persisted and decoded, then queries them through the API.
- Isolated timeline API/persistence suite: **4 tests, 63 assertions passed**. It covers actual logger persistence, exact Plugin scoping, unrelated event exclusion, category/event filtering, pagination, timestamps, omitted sensitive fields, empty vs missing-table 503 behavior, auth and both permission gates, input bounds, and no-store behavior.
- Combined Plugin Runtime regression selection (installer, result, catalog API, timeline API): **37 tests, 408 assertions, 1 platform skip, 0 failures**. The skip is a symlink-platform case. No Runtime migration or MySQL integration suite ran.
- Focused Vue/Vitest: **2 files, 19 tests passed**. `npm.cmd run typecheck`: **PASS**. PHP syntax checks for the new controller, request, and test bootstrap/test passed.
- The isolated test uses the existing Audit Logs schema and actual database writer, so it proves SQLite persistence/query behavior for the tested fixture. It does not establish production MySQL persistence, existing non-test event rows, database-backed role-to-ability assignment, or authenticated browser acceptance. No generic full-resource audit serialization is exposed by the new endpoint.
- No Audit Logs package production source, event catalog, AuditLogger behavior, schema, or migration was changed. No Runtime migration, root Composer change, vendor modification, application database access, browser session, workflow, activation, execution, trust change, or deployment occurred.

### Remaining dependency-ready work assessment

- No other implementation group is dependency-ready and authorized by this decision. The durable operation ledger is explicitly declined; its DDL/migration work remains unapproved. Audit semantic changes remain excluded and P-05 remains pending. Database-backed RBAC verification requires a separate test authorization. Browser acceptance requires a bounded browser/auth fixture decision. Multi-node work remains blocked by P-04/P-06 and the other recorded prerequisites.
- **Recommended next owner decision:** separately authorize or defer database-backed RBAC verification using a disposable SQLite test database and only the existing RBAC schema/test fixtures. This timeline authorization must not be reused as authorization for RBAC, migrations, lifecycle writers, or browser automation.
