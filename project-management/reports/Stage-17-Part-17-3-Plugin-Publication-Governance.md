# Stage 17.3 — Plugin Publication Governance & Approval Workflow

**Date:** 2026-11-28  
**Disposition:** **BLOCKED / PARTIAL** — source inspection and bounded regression tests are complete. No safe persistent governance implementation can be completed under the explicit no-migration boundary and current audit/connection decisions. No workflow APIs or UI were fabricated.

## 1. Initial state and scope

Part 17.2 remains **PARTIAL / NOT PASSED**. Its current blocker is `publication_not_approved`; the catalog correctly describes discovered but not approved packages and the install endpoint returns a blocked result. Part 17.3 authorizes investigation, source implementation, isolated tests/browser acceptance and reporting, but expressly excludes migrations/rollbacks, Composer operations/vendor changes, production trust configuration, activation/execution, deployment and gate changes. It also directs work to stop if a required change needs a new migration or owner decision.

Initial inspection read the required Part 17.1/17.1A/17.1B/17.2 reports, progress register, consolidated owner decision register, Runtime/Audit Logs/RBAC source and tests. The current worktree is heavily modified and contains untracked and ignored material. No staging or cleanup was performed. Existing changes were preserved.

## 2. Exact `publication_not_approved` root cause

This is an unconditional fail-closed source rule, not an unavailable or missing database row:

- `packages/core/plugin-runtime/src/Http/Controllers/PluginCatalogController.php`, `present()` (around line 246), unconditionally appends `publication_not_approved` to every plugin’s installation blockers. It reports `publication_status: not_approved` (around line 279). No publication approval provider, repository, record lookup or eligibility decision is injected into the controller.
- The install action calls the same projection and returns HTTP **409** with `plugin_installation_blocked` and `publication_not_approved` before invoking `DataOnlyPluginInstaller`. The existing package browser fixture is unsigned/unpublished; the resulting 409 and `operation_status: rejected` are correct under current policy.
- `PluginCatalogApiTest.php` asserts `publication_status=not_approved`; prior Part 17.2 Playwright evidence observed the actual 409. This Part reran the catalog API tests (evidence below).
- Therefore the blocker cannot be solved safely by changing a boolean or writing a test-only “approved” response. A successful publication decision needs a durable, authoritative, exact package binding and historical decision evidence.

## 3. Publisher identity, signature and package content

- `PluginManifestValidator` accepts a closed manifest key set that currently has no `publisher` field. Publisher/key identity is presently taken from the signed `signature.json` sidecar by `PackageSignatureVerifier`, not from the manifest. Signature verification binds the signed payload to plugin package identity/version and sorted package file hashes, and verifies that the returned trust record matches the sidecar identity.
- `PluginDescriptor` retains `manifestSha256` and `PackageAuthenticity` retains `publisherId`, `keyId`, signature state and trust state. There is no stable general-purpose package content digest exposed for approval binding. Manifest hash alone is insufficient because non-manifest package data files can change.
- The production service provider binds `PublisherTrustStore` to `UnavailablePublisherTrustStore`. It throws “Publisher trust store is unavailable”; this fails signature/trust checks closed. Unit tests use test-local fake trust stores to exercise cryptographic validation, unknown/revoked/unavailable trust and content tampering. They do not establish production publisher trust.
- No trusted publisher display name, identity evidence, production public key, or revocation source exists in current Runtime state. A package claim or valid signature cannot be presented as a Core-verified legal identity or as publication approval.

**Safe design recommendation:** treat the signature sidecar’s `publisher_id`/`key_id` as the cryptographically bound identity when signature verification succeeds. If a manifest publisher claim is later approved as part of the manifest contract, require exact equality with the verified signature identity; otherwise label the claim unverified and do not use it for eligibility. Do not create publisher names or verification state. Publication approval remains independent from signature validity, publisher trust, compatibility, dependencies, activation and execution.

## 4. Existing schema and persistence finding

The current workspace Runtime migration defines ten proposed tables. The existing shape does not provide a publication submission/review model:

- `master_core_plugins` has plugin ID, Composer package/version, manifest SHA-256, compatibility status and validation code. It has no publisher ID/key, full package content hash, submission/review status, reviewer, decision reason, approval timestamp or revocation evidence.
- `master_core_plugin_operations` is shaped for operational state transitions (`operation_type`, plugin ID, from/to state, generation/fencing token, actor, result/reason and created time). It has no package version/content digest/publisher binding, review evidence, required decision reason or separate immutable decision history. Reusing activation/deployment operation rows for publication review would mix domains and misrepresent state.
- The other existing tables describe activation, releases, artifacts, node readiness, contributions and handlers. None provides publication workflow state/history.
- The consolidated owner register states OD-02 approved conceptual table responsibilities only, not exact DDL, columns, constraints, or migration creation/modification/execution. OD-03 and OD-04 likewise do not authorize migration implementation/execution or connection changes. Part 17.3 requires preserving the ten tables; none was changed.
- The existing migration has not been executed in this task. No application database was queried or modified.

**Conclusion:** an authoritative current approval plus preserved submissions/reviews/rejections/revocations cannot be represented safely in the existing schema without changing its meaning or adding persistence. A temporary in-memory map, package-file marker, Core configuration file, or fabricated API state would not meet the durable, exact-version/hash, history or concurrency requirements.

## 5. Audit Logs and transaction boundary

- The current closed `AuditEventCatalog` includes Plugin installation and configuration events only. It has no publication submission, review, approve, reject or revoke events or metadata allowlists for their identities, hash, actor/reason and prior/new states.
- `DatabaseAuditLogger::record()` validates against that catalog and inserts through `DB::table(...)` without selecting an explicit connection. In contrast, Runtime’s `DatabaseActivationSnapshotRepository` explicitly selects the named `plugin_runtime` connection. A publication decision written on `plugin_runtime` and an audit event written by the current logger therefore have no demonstrated shared Laravel transaction/atomicity guarantee.
- The current owner register leaves P-05 (lifecycle event catalog/actor/transaction semantics) pending. The Part 17.3 request calls for governance audit records, but it does not amend P-05. No catalog entries or audit-writing behavior were changed here.
- Simply recording workflow state as Audit Logs events would repurpose an audit trail as the authoritative mutable state store and still leave transaction/concurrency semantics unresolved. The existing timeline API is read-only and does not supply publication history or state transitions.

**Conclusion:** before implementing writers, the owner must decide a narrow publication-event contract and how durable state changes and AuditLogger records become atomic. Candidate approaches include a transactional outbox on `plugin_runtime` or an explicitly connection-aware AuditLogger used in the same transaction; either needs an exact approved design. This recommendation does not resolve P-05 generally.

## 6. RBAC, API and UI findings

- Existing configured permissions include `view-plugin-management`, `manage-plugin-installations`, `manage-plugin-configuration`, and `view-audit-logs`. No publication governance permissions exist.
- Runtime API routes expose catalog/detail/installed/configuration/contributions, install and audit timeline. They do not expose submissions, submission detail, review start, approve, reject, revoke or publication history.
- The Vue Plugin Management projection has no publication submissions/review/history section. Existing controls project actual catalog and API results; there are no fake publication actions to reuse.
- The current API route group requires authentication and the existing Plugin Management permission; write operations use their existing narrow abilities. Publication actions need distinct Core permissions, server-side authorization, validation, state-transition checks, conflict handling and actual history. Ordinary users/Viewers must receive none of these privileges by default.

No routes, permissions, UI controls or publication state were added. Implementing UI/API calls without authoritative persistence would create nonfunctional or deceptive controls and was not considered safe.

## 7. Recommended persistence and workflow contract for owner review

The following is a proposal only; it is not approved DDL and no migration was created.

1. Keep publisher trust, publication eligibility, package signature, installation eligibility and activation/execution gates as separate decisions.
2. Bind each submission to `plugin_id`, package identity, semantic version, canonical full package content SHA-256, manifest SHA-256, signed publisher/key IDs (when present), signature/trust result snapshot, Core compatibility/dependency results and requested permissions. Derive a canonical content digest from the validated sorted relative-path/file-hash inventory; never rely on manifest hash alone.
3. Preserve a submission identifier and immutable submission facts. Model `draft`, `submitted`, `under_review`, `approved`, `rejected`, and `revoked` transitions explicitly. Require an authorized reviewer and decision timestamp; require a reason on rejection and revocation; prevent duplicate/conflicting final decisions and invalid transitions.
4. Bind approval to the exact plugin ID, package identity, version, full content hash and publisher/key identity. A different version, changed file, changed publisher/key or different manifest must not inherit approval. Revocation preserves prior approval evidence and blocks new installs; it does not uninstall or disable installed data.
5. Recommended smallest durable design is a current submission/state table plus append-only decision/history rows, on the explicitly named `plugin_runtime` connection. Use a transaction and concurrency/version check for state plus history. Do not repurpose activation-operation tables. Exact DDL, index/unique constraints, state transition serialization and collation still require owner review.
6. Add a narrow, closed set of publication audit event names and metadata allowlists only after the audit decision is approved. Preserve the actual actor and event data; audit failure must not produce a successful publication decision. Agree on same-transaction semantics or transactional outbox and test actual persisted events.
7. Add distinct least-privilege abilities for viewing, submitting, reviewing, approving, rejecting and revoking. Materialize abilities according to existing Core conventions but do not automatically grant any new permission to existing roles. Verify database-backed assignments and Core Super Admin semantics in isolated SQLite.
8. Keep installation blocked if publication state is missing/unavailable, pending, rejected, revoked or bound to different content. Only exact approved binding may clear the publication blocker; all existing signature, trust, compatibility, dependency, inventory and installation checks remain mandatory. P-04 continues to block activation/execution independently.

The two-table proposal is intentionally not converted into code: exact DDL and migration-source work are outside this Part’s explicit authority. If the owner prefers a different schema, audit atomicity, or publisher identity contract, that decision must precede implementation.

## 8. Current package and security identity

Read-only identity checks at this task’s inspection:

| Evidence | Result |
|---|---|
| Installed package | `itassistance-bd/laravel-master-core-plugin-runtime` `0.1.0`, source ref `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e` (current Composer metadata/report) |
| Workspace / installed file counts | 76 / 76; prior exact path/content comparison reported no differences |
| Workspace / installed Runtime route SHA-256 | `950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039` / same |
| Workspace / installed Provider Guard SHA-256 | `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982` / same |
| Root `composer.json` SHA-256 | `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB` |
| Root `composer.lock` SHA-256 | `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD` |

No Composer command or Vendor edit occurred. Root Composer files were already modified in the pre-existing worktree; they were not changed for this task. No synchronization was attempted. Workspace Runtime source remains the target for future authorized source changes; an installed-Runtime browser run of those changes will require a separate package-sync authorization because this Part expressly excludes Composer operations.

P-04 remains **NO-GO**. P-05/P-06 remain **PENDING**. P-07 remains accepted only for the exact recorded Run #5 matrix. No trust store, public keys, installation gate, activation or execution behavior was changed.

## 9. Verification performed

Exact focused regression command:

```powershell
& 'C:\newserver\xampp2\php\php.exe' 'vendor\bin\phpunit' --configuration 'packages\core\plugin-runtime\phpunit.xml' --do-not-cache-result --display-warnings 'packages\core\plugin-runtime\tests\Feature\PluginCatalogApiTest.php' 'packages\core\plugin-runtime\tests\Unit\PluginManifestValidatorTest.php' 'packages\core\plugin-runtime\tests\Unit\PackageSignatureVerifierTest.php'
```

Result: **54 tests, 461 assertions, 1 skipped, 0 failures**, exit 0, PHP 8.4.27 / PHPUnit 11.5.57. The skip is the platform-dependent symlink case. The test configuration explicitly selects SQLite `:memory:` and clears `DB_URL`; tests exercise the catalog’s not-approved projection, manifest validation and signature/trust fail-closed behavior. These are unit/API checks, not publication workflow acceptance.

Not run: Runtime migrations, Audit Logs package migration-refresh suite, Composer-launching tests, API/UI publication workflow tests (routes/state do not exist), browser governance acceptance (no workflow exists), database-backed production trust, XAMPP MariaDB, external DB, package install/activation/execution. No current task implementation source changed, so no Vite build, frontend test or Runtime synchronization was performed.

## 10. Completion status and exact approvals needed

Part 17.3 is **BLOCKED / PARTIAL**. The publication workflow cannot be represented by current authoritative state, and the necessary persistence and audit contracts cross explicit no-migration/P-05 boundaries. All independent source, schema, trust, audit, route, RBAC and UI inspections and the focused existing regressions were completed. No incomplete mock workflow was introduced.

### Decision 1 — Publication persistence schema and migration source

- **Exact decision requested:** approve or revise the proposed two-part publication submission/current-state plus append-only decision/history schema, including exact identity/hash fields, state/transition rules, unique/concurrency controls, indexes, explicit `plugin_runtime` connection and audit atomicity approach; separately authorize creation of the resulting migration source. Migration execution remains a later, separate approval.
- **Recommendation:** approve a separately reviewed exact DDL package first; preserve all existing ten Runtime table definitions and add narrowly scoped publication tables only after exact review. No live/production DB operation is included.
- **Why:** current tables cannot store an exact publisher/version/content-bound approval and preserved review/revocation history without semantic abuse.
- **Changes if approved:** new workspace Runtime models/repository/services and approved migration source, isolated SQLite schema tests, state transition/API/RBAC tests. No production data or schema changes under this decision.
- **Will not change:** existing ten table definitions, publisher trust configuration/keys, P-04, activation/execution, Composer/vendor, or deployed databases.
- **Risks:** bad binding fields or weak serialization could authorize changed content or conflicting decisions; migration rollback cannot discard decisions. Roll forward; preserve approval/history rows.
- **Verification:** schema contract review, SQLite fixture constraints/state tests, concurrent conflicting decision tests, binding/replay/revocation tests, migration source lint and isolated apply/upgrade tests. Actual migration execution requires separate environment/backup/restore authorization.

### Decision 2 — Publication audit events and atomicity

- **Exact decision requested:** approve the closed publication-only audit event names and allowlisted metadata (`plugin.publication.submitted`, `.review_started`, `.approved`, `.rejected`, `.revoked`) and specify whether publication state/history and audit use a same-connection transaction or transactional outbox. This request does not resolve P-05 generally or authorize lifecycle/CLI event changes.
- **Recommendation:** authorize only this enumerated HTTP governance event subset, exact metadata fields (submission ID, plugin ID, version, content SHA-256, publisher/key IDs, previous/new state, reason code), actor attribution from authenticated Core user and timestamp; keep secret/evidence payloads out. Approve an atomicity design before writer implementation.
- **Why:** existing catalog is closed and has no publication events; DatabaseAuditLogger writes using the default connection, while Runtime state must use `plugin_runtime`; current atomicity is not established.
- **Changes if approved:** only the listed catalog entries/metadata and the minimal connection/outbox integration required by the chosen contract, with isolated persistence and failure-injection tests.
- **Will not change:** existing event semantics, general P-05 status, other event categories, production DB config, activation/deactivation audit, or user personal data capture.
- **Risks:** partial state/audit commits or overbroad metadata can misrepresent approvals or leak evidence. Preserve decisions and fail closed; do not “undo” history by deletion.
- **Verification:** assert allowlists, authenticated actor attribution, persist/re-read actual isolated SQLite rows, rollback/failure cases and no successful state transition when required audit persistence fails.

### Decision 3 — Publisher identity field and display contract

- **Exact decision requested:** confirm the signature sidecar’s verified publisher ID/key as the authoritative publisher identity, and decide whether the canonical manifest may optionally declare a publisher identity/display claim that must exactly match the verified signature identity.
- **Recommendation:** keep the sidecar authoritative; if a manifest claim is allowed, make it optional for backward compatibility, exact-match it when signature verification is valid, and label any display name as publisher-asserted until independently verified by a separately approved trust process. Do not register production keys.
- **Why:** current strict manifest schema has no publisher field; current production trust store is unavailable by design.
- **Changes if approved:** targeted workspace manifest/data/API projection tests. A change to the installed Runtime package would require a separate narrowly scoped Composer synchronization authorization before installed-package browser acceptance.
- **Will not change:** production publisher trust, signature algorithm, public keys, manifest signature requirements, activation or execution.
- **Risks:** identity spoofing or mistaken “verified” UI language. Fail closed on mismatch and distinguish claimed, cryptographically bound and independently trusted states.
- **Verification:** signed and unsigned manifests, matching/mismatching identities, unknown/revoked keys, modified content, redaction, current installed/workspace parity.

### Decision 4 — Separate installed package synchronization

- **Exact decision requested:** after approved workspace Runtime code and passing focused tests exist, authorize or defer the exact path-package synchronization of `itassistance-bd/laravel-master-core-plugin-runtime` so browser acceptance can run the installed code.
- **Recommendation:** defer until the migration/audit/identity contracts are approved and the workspace changes are reviewable. Any later operation must preserve root Composer hashes, exact Provider Guard hash and unrelated vendor paths.
- **Why:** Part 17.3 prohibits Composer operations, and its browser acceptance requires the installed Runtime source.
- **Changes if approved:** target package only and unavoidable generated Composer autoload metadata, exact files/hashes enumerated before/after.
- **Will not change:** root Composer manifests/lock, unrelated packages, databases/migrations, trust or gates.
- **Risks:** package drift or unintended vendor changes. Rollback by restoring a captured target-package/autoload snapshot under separate exact authorization; no general Composer update.
- **Verification:** complete package file/hash parity, route/controller resolution, Provider Guard identity/hash, root Composer hashes, and then isolated installed-Runtime Playwright governance flows.

Until the required schema/audit/identity decisions are recorded, publication submission/review APIs, UI actions and approval-based install eligibility remain unimplemented and installation stays blocked. No owner decision is inferred from this report.
