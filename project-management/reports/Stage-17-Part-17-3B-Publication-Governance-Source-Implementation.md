# Part 17.3B — Publication Governance Source Implementation

**Date:** 2026-11-28  
**Status:** **PARTIAL — SOURCE CONTRACTS IMPLEMENTED; PERSISTENT SCHEMA AND INSTALLATION INTEGRATION NOT AUTHORIZED**

## Scope and authorization

Implemented within the owner's Part 17.3B authorization and its supplied continuation. The implementation follows OD-05 through OD-09 without changing their meanings. No Part 17.3C work was started.

The authorization permits bounded source implementation and tests but expressly prohibits database connections, migration source or execution, schema changes, root Composer changes or Composer operations, Vendor changes, API/routes/UI, permission grants, plugin activation/execution, and security-gate changes. No durable schema was created. Runtime persistence fails closed when either approved publication table or the configured Audit Logs table is absent from the explicitly named `plugin_runtime` connection.

## Components implemented

### Shared package-content hash

Added `CanonicalPackageContentHasher` and changed `DataOnlyPluginInstaller` to use it. The implementation preserves the existing tree-hash algorithm: sort canonical relative file paths, map each path to the file's SHA-256, JSON encode with `JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR`, then SHA-256 the JSON. The signature sidecar remains included. Path containment, symlink, unsafe path, and non-regular-file checks fail closed. Runtime provider binding shares the hasher with the installer and publication fact factory.

The comparison test computes the legacy installer result independently and proves equality and determinism. Content, manifest, sidecar, and path changes affect the digest.

### Publication contracts, facts, binding, and workflow

Added typed action/status/reason/actor/decision/submission/facts/eligibility value objects, authorizer and repository contracts, a Gate-backed authorizer, package-facts factory, workflow service, and publication-specific eligibility service.

Bindings use a versioned canonical JSON tuple of plugin ID, package identity/version, full content SHA-256, publisher ID, and key ID. Explicit `is_null` markers distinguish absent publisher/key values. Reads recalculate the digest and compare each binding component. The fact factory rehashes before and after validation, checks the descriptor's manifest digest, verifies the current signature and trust result, and snapshots only bounded manifest/dependency data and sorted permission IDs with sanitized descriptions.

The status transition rules encode `submitted → under_review → approved/rejected → revoked` only as allowed by OD-07; rejection/revocation require a closed reason code, row versions are checked, request IDs are idempotent, and submitter self-approval is rejected by actor identity regardless of role. No permission was granted or synchronized.

### Two-table repository

Added a repository pinned to `plugin_runtime`. It writes submission and initial decision rows in one explicit transaction; transitions lock rows where supported and use compare-and-update row versions. It enforces the unique active binding in application logic and maps unique-index races to a conflict. It validates the two approved table names and the configured audit table on that same connection. Database failures are sanitized as unavailable; no default-connection fallback exists. Decision rows are append-only through this repository.

The source uses only the two OD-05 publication table names; it does not add or change Runtime tables. **No migration exists or was created by this task.** No test loaded or executed a publication migration.

### Connection-aware audit and retention

Added `ConnectionAwareAuditLogger::recordOn(Connection, array)` and implemented it in `DatabaseAuditLogger`. Existing `record()` continues to use its previous default-connection behavior. Publication audit recording checks the exact `plugin_runtime` connection object and an active transaction, then passes the same object directly to `recordOn`; it cannot silently fall back to the default connection.

Added only the five OD-06 publication event names under `plugin_publication`, with bounded metadata keys, and excluded exactly those names from the existing general purge. No other event-writing behavior or unrelated retention policy was changed by these additions.

## Architecture and dependency map

```text
DataOnlyPluginInstaller ─┐
                         ├─ CanonicalPackageContentHasher
PublicationPackageFactsFactory ─ manifest validator + signature verifier + current trust store
PublicationWorkflowService ─ PublicationAuthorizer + FactsFactory + PublicationRepository
PublicationEligibilityService ─ FactsFactory + PublicationRepository (publication-specific result only)
DatabasePublicationRepository ─ explicit plugin_runtime connection + PublicationAuditRecorder
ConnectionBoundPublicationAuditRecorder ─ exact active plugin_runtime Connection + ConnectionAwareAuditLogger
DatabaseAuditLogger::recordOn ─ supplied Connection + closed AuditEventCatalog
```

The production trust store remains `UnavailablePublisherTrustStore`. No public key or publisher trust record was added. `publication_not_approved` remains unchanged in the actual installation endpoint. The eligibility service is not wired into an API or installer, because API/lifecycle changes are outside this authorization and the persistent schema is not available. No installation can be treated as approved based on this service alone.

## OD-05 through OD-09 status

| Decision | Implementation status | Evidence / limit |
|---|---|---|
| OD-05 — exactly two publication tables | **SOURCE CONTRACT IMPLEMENTED; STORAGE NOT AVAILABLE** | Repository references only the approved submission and decision tables. No migration, live schema inspection, or actual Runtime table was created. DB-free and isolated-fixture tests do not qualify MySQL DDL. |
| OD-06 — same-connection audit atomicity | **ISOLATED SQLITE CONTRACT PASS; RUNTIME SCHEMA NOT VERIFIED** | Tests create all three fixture tables on one dedicated `:memory:` connection, assert the same PDO, prove the audit insert joins the transaction, prove an audit insert failure rolls back submission and decision rows, and prove a different/default connection is rejected. This demonstrates the authorized source/test connection contract. It does not claim that a live Core deployment's Audit Logs table is physically co-located; no real DB was accessed. |
| OD-07 — state machine/history | **SOURCE CONTRACT IMPLEMENTED; PARTIAL QUALIFICATION** | Tests cover submit, review, approval, rejection, revocation, terminal/reason rules, replay, active-binding release, row-version conflict, and self-approval denial. No two-connection MySQL concurrency test or durable-history retention test ran. |
| OD-08 — sidecar identity and fail-closed trust | **SOURCE CONTRACT IMPLEMENTED; TRUST REMAINS UNAVAILABLE BY DEFAULT** | Facts are derived from the signature verifier's publisher/key identity; eligibility requires valid signature and current trusted publisher/key. No production trust source was enabled. |
| OD-09 — migration and rollback policy | **NOT IMPLEMENTED BY DESIGN** | No migration source or execution was authorized. No rollback or persistent database operation occurred. |

The repository and test schema are not MySQL-qualified. SQLite's `lockForUpdate()` does not establish MySQL concurrent approval/rejection behavior. No host-process sandbox or plugin execution capability was added.

## Files created or changed for this implementation

Runtime source:

- `packages/core/plugin-runtime/src/Support/CanonicalPackageContentHasher.php`
- `packages/core/plugin-runtime/src/Installation/DataOnlyPluginInstaller.php`
- `packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php`
- `packages/core/plugin-runtime/src/Contracts/PublicationAuditRecorder.php`
- `packages/core/plugin-runtime/src/Contracts/PublicationAuthorizer.php`
- `packages/core/plugin-runtime/src/Contracts/PublicationRepository.php`
- `packages/core/plugin-runtime/src/Exceptions/PublicationConflictException.php`
- `packages/core/plugin-runtime/src/Exceptions/PublicationPackageUnavailableException.php`
- `packages/core/plugin-runtime/src/Exceptions/PublicationUnavailableException.php`
- `packages/core/plugin-runtime/src/Publication/` — publication actions, statuses, facts, binding, actor, workflow, eligibility, and connection-bound audit recorder
- `packages/core/plugin-runtime/src/Repositories/DatabasePublicationRepository.php`

Audit Logs source:

- `packages/core/audit-logs/src/Contracts/ConnectionAwareAuditLogger.php`
- `packages/core/audit-logs/src/Services/DatabaseAuditLogger.php`
- `packages/core/audit-logs/src/Support/AuditEventCatalog.php` — publication event additions only; all pre-existing edits were preserved
- `packages/core/audit-logs/src/Console/PurgeExpiredAuditEventsCommand.php` — publication-event exclusion only

Tests/fixtures:

- `packages/core/plugin-runtime/tests/bootstrap.php` — additive workspace test class mappings; existing Provider Guard identity check retained
- `packages/core/plugin-runtime/tests/Fixtures/PluginPublicationTestSchema.php` — disposable in-memory fixture, hand-built from approved table and existing Audit Logs definitions; never invokes a migration
- `packages/core/plugin-runtime/tests/Fixtures/PublicationPackageFixture.php` — isolated generated signing identity and package fixture
- `packages/core/plugin-runtime/tests/Unit/CanonicalPackageContentHasherTest.php`
- `packages/core/plugin-runtime/tests/Unit/PublicationContractsTest.php`
- `packages/core/plugin-runtime/tests/Feature/DatabasePublicationRepositoryTest.php`
- `packages/core/plugin-runtime/tests/Feature/PublicationAuditRetentionTest.php`

No net change was made to root Composer files or the Runtime package Composer manifest. No Composer command, script, autoload dump, Vendor edit/synchronization, route/API/UI change, permission grant, trust-store change, or migration-file change was performed.

The focused tests load the new publication classes from workspace source through additive test autoload mappings. Read-only inspection found the installed Runtime package does **not** contain `CanonicalPackageContentHasher.php`, `PublicationWorkflowService.php`, or `DatabasePublicationRepository.php`. Thus these tests verify workspace implementation, not installed-package acceptance. No synchronization was attempted because Vendor synchronization is explicitly outside this authorization.

## Test commands and actual results

PHP runtime: `C:\newserver\xampp2\php\php.exe` 8.4.27. PHPUnit 11.5.57.

Final focused command:

```powershell
& 'C:\newserver\xampp2\php\php.exe' vendor\bin\phpunit --configuration packages/core/plugin-runtime/phpunit.xml --display-skipped packages/core/plugin-runtime/tests/Unit/CanonicalPackageContentHasherTest.php packages/core/plugin-runtime/tests/Unit/Installation/DataOnlyPluginInstallerTest.php packages/core/plugin-runtime/tests/Unit/PackageSignatureVerifierTest.php packages/core/plugin-runtime/tests/Unit/PluginDependencyResolverTest.php packages/core/plugin-runtime/tests/Unit/PluginManifestValidatorTest.php packages/core/plugin-runtime/tests/Unit/PublicationContractsTest.php packages/core/plugin-runtime/tests/Feature/DatabasePublicationRepositoryTest.php packages/core/plugin-runtime/tests/Feature/PublicationAuditRetentionTest.php
```

**PASS:** 68 tests, 531 assertions, 0 failures/errors, 5 platform skips.

Skips:

1. Canonical hash symlink fixture — Windows filesystem did not permit symlink creation.
2. Unsafe colon path fixture — Windows does not permit the fixture filename.
3. Non-regular FIFO fixture — POSIX FIFO API is unavailable on this platform.
4. Installer symlink escape fixture — Windows filesystem did not permit symlink creation.
5. Manifest resource symlink fixture — filesystem did not permit symlink creation.

PHP lint command scanned all `*.php` under `packages/core/plugin-runtime/src`, `packages/core/plugin-runtime/tests`, and `packages/core/audit-logs/src`: **110 files passed**.

Repository-specific evidence in the focused suite:

- Idempotent submission replay creates no duplicate row/event.
- Duplicate active binding conflicts; rejected binding can be submitted again.
- Review, approve, reject, and revoke transitions append revisions; revoke replay is idempotent.
- Missing rejection reason, invalid transition, stale row version, mismatched request replay, and submitter self-approval are rejected.
- `findApproved` identifies the approved exact binding and returns no approved record after revocation.
- Audit insert failure rolls back both submission and decision rows.
- The in-memory Runtime and Audit Logs fixture tables are visible on one exact named connection/PDO, and publication writes do not create tables on the default connection.
- Connection-aware audit uses the supplied connection, closed event catalog, metadata allowlist, and transaction rollback; injected secret-like metadata is not persisted.
- The general purge retains all five old publication event types while purging an expired unrelated authentication event.
- Facts capture checks signature/trust/compatibility/dependency states and bounded allowlisted snapshots; pending/unavailable publication state remains blocked/unavailable.

### Broad suite attempt and deviation

A broad Runtime PHPUnit command was started. Its first reported progress marker was 126/153; after further progress it was interrupted before the suite completed. The broad command produced no final suite result and is **not** counted as a pass.

The same suite also includes `DatabaseActivationSnapshotRepositoryTest`, whose existing `setUp()` directly loads and executes the Runtime migration on a disposable in-memory SQLite connection. That test ran before the broad command was interrupted. This was an inadvertent scope deviation: no persistent database was touched, but an existing test did execute that migration against its isolated in-memory test connection despite this authorization's no-migration condition. The final pre-existing test in the interrupted ordering is `ProviderGuardComposerInstallationTest`; it was not reached. No additional broad suite or migration-bearing test was run. This exception is disclosed rather than represented as an authorized acceptance result.

## Not run / unresolved evidence

- No MySQL qualification, concurrent multi-connection transition race, migration, durable history, or production schema verification. These require distinct authorization and a safe environment-specific plan.
- No full Runtime suite result: broad run interrupted, with the deviation above.
- No Audit Logs full feature suite: it uses `RefreshDatabase` and project migration execution.
- No browser, Vue, TypeScript, API, or UI tests; Part 17.3B explicitly excludes API/UI/routes and no such publication interface was implemented.
- No installation endpoint integration. Existing `publication_not_approved` remains fail-closed.
- Installed Runtime parity for the new Part 17.3B source remains absent/unverified; its Vendor package files were not changed.
- No external or persistent database was connected or modified. No activation or plugin code execution occurred.

## Security and preservation evidence

- P-04 remains **NO-GO**; P-05/P-06 remain **PENDING**; P-07 remains accepted only for its exact recorded matrix.
- Production publisher trust remains unavailable by default. Plugin activation and execution remain disabled. Existing ten Runtime tables and all root Composer/Vendor state were left untouched.
- Provider Guard SHA-256 matches workspace and installed source: `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`.
- Root file hashes observed after work (not a before/after claim): `composer.json` `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB`; `composer.lock` `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD`. Both were already dirty in the inherited worktree and were not edited by this task.
- `git diff --cached --name-only` returned no paths at inspection; no staging or commit was performed. The inherited worktree contains extensive modified and untracked work (198 status entries at the final status count); none was cleaned, reset, or deleted. `git diff --check` reported only existing CRLF-to-LF warnings in unrelated files.

## Remaining blockers and next authorization

Part 17.3B remains **PARTIAL**. The source repository has no persistence until its two approved tables exist; the production install endpoint remains blocked by `publication_not_approved`; the conditional OD-06 proof is demonstrated only against an isolated schema fixture and the actual deployment's physical-schema configuration was not inspected.

Next owner authorizations required, in order: (1) a separate, narrowly scoped authorization for **creation and review of one additive migration source defining only the two OD-05-approved publication tables on `plugin_runtime`**, with exact approved fields/indexes/constraints and no migration execution; (2) after source review, a separate bounded authorization for targeted Runtime package synchronization so installed source parity can be verified. A later, separate environment-specific authorization is required for backup/restore rehearsal and migration execution. MySQL 8.4.13 qualification must follow only the exact P-07 accepted matrix. No authorization to bypass installation blocking, enable trust, change P-04/P-05/P-06/P-07, add APIs/UI, activate/execute plugins, or start Part 17.3C is implied.
