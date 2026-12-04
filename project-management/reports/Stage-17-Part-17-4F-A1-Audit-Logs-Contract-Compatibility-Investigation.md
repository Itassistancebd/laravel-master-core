# Part 17.4F-A1 — Audit Logs Contract Compatibility Investigation

**Date:** 2026-11-28 (Asia/Dhaka)  
**Authorization:** Read-only investigation. No implementation or package operation authorized.  
**Verdict:** **COMPATIBILITY RESOLUTION IDENTIFIED — READY FOR SEPARATE IMPLEMENTATION AUTHORIZATION.**

## 1. Executive verdict

The mismatch is confirmed and bounded. Workspace Runtime publication audit code expects `MasterCore\AuditLogs\Contracts\ConnectionAwareAuditLogger::recordOn(Connection, array)`. That interface and implementation exist in workspace Audit Logs, but are absent from the installed Audit Logs package. The installed package exposes only the legacy `AuditLogger::record(array)` interface and a `DatabaseAuditLogger` that writes through `DB::connection()`.

The Runtime provider registers the publication recorder through a lazy container closure. Missing `ConnectionAwareAuditLogger` should therefore not itself prevent Runtime service-provider registration, but resolving `PublicationAuditRecorder` (and the publication repository chain) will fail against the installed Audit Logs package. This was established by source and container-binding inspection; no application boot or service resolution was run.

The safest source-compatible resolution is a coordinated, backward-compatible Audit Logs capability delivery plus an explicit Runtime-to-Audit-Logs package dependency declaration. Preserve the legacy `AuditLogger::record()` implementation and binding semantics; the connection-aware API should be additive and must persist through the exact caller-supplied `plugin_runtime` connection. Do not treat this as permission to synchronize either package. Deployment-level Audit Logs table co-location remains unproven: the Audit Logs migration uses the default schema connection while the publication migration explicitly uses `plugin_runtime`.

## 2. Exact contract gap

| Item | Workspace | Installed |
|---|---|---|
| Missing contract | `MasterCore\AuditLogs\Contracts\ConnectionAwareAuditLogger` | Absent |
| Method | `recordOn(Illuminate\Database\Connection $connection, array $event): void` | Absent |
| Implementation | `MasterCore\AuditLogs\Services\DatabaseAuditLogger` implements it | Installed class implements only `AuditLogger` |
| Binding | `AuditLogsServiceProvider` binds `ConnectionAwareAuditLogger` to `DatabaseAuditLogger` | No such binding |
| Existing contract | `MasterCore\AuditLogs\Contracts\AuditLogger::record(array)` | Present |

Relevant files and lines:

- [ConnectionAwareAuditLogger.php](../../packages/core/audit-logs/src/Contracts/ConnectionAwareAuditLogger.php:8): interface extends `AuditLogger`; line 11 declares `recordOn(Connection, array)`.
- [DatabaseAuditLogger.php](../../packages/core/audit-logs/src/Services/DatabaseAuditLogger.php:15): workspace implementation implements the new interface; lines 19–26 preserve `record()` and delegate the additive `recordOn()` to shared persistence; line 90 inserts through the supplied `$connection`.
- [AuditLogsServiceProvider.php](../../packages/core/audit-logs/src/Providers/AuditLogsServiceProvider.php:27): workspace binds the legacy `AuditLogger` at line 28 and adds the connection-aware binding at line 29.
- Installed `vendor/example/laravel-master-core-audit-logs/src/Contracts/AuditLogger.php:5-14` has only the legacy contract.
- Installed `vendor/example/laravel-master-core-audit-logs/src/Services/DatabaseAuditLogger.php:14-19` implements only `AuditLogger`; `record()` persists through `DB::connection()`.
- Installed `vendor/example/laravel-master-core-audit-logs/src/Providers/AuditLogsServiceProvider.php:26-28` binds only `AuditLogger`.

Workspace and installed Audit Logs manifests are byte-identical (SHA-256 `D482A4522ED8ECD4DC0FDF99C618EDE0045B53B91DE8C1084AD6B124D709094A`). Both identify `example/laravel-master-core-audit-logs`, version `0.1.0` from the root path repository, autoload `MasterCore\AuditLogs\` to `src/`, and discover the same Audit Logs service provider. Workspace `ConnectionAwareAuditLogger.php` SHA-256 is `5323A7B3AB5CEEC462AF08D6492581123090901CEB314CB12F7E5EA2713ADEB3`. The installed package has no file at that relative path.

## 3. All Runtime Audit Logs references

Workspace Runtime references the Audit Logs package in these source locations:

| Runtime file | Lines | Contract/use |
|---|---:|---|
| `packages/core/plugin-runtime/src/Http/Requests/IndexPluginAuditEventsRequest.php` | 9, 21 | `AuditEventCatalog` |
| `packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php` | 28, 48–52 | Imports connection-aware contract; lazy publication recorder binding resolves it at line 50 |
| `packages/core/plugin-runtime/src/Http/Controllers/PluginCatalogController.php` | 8 | Existing `AuditLogger` |
| `packages/core/plugin-runtime/src/Http/Controllers/PluginAuditTimelineController.php` | 8–9, 32, 52 | `AuditEvent` model and `AuditEventCatalog` |
| `packages/core/plugin-runtime/src/Publication/ConnectionBoundPublicationAuditRecorder.php` | 7, 17, 32 | Missing contract typed dependency; forwards the exact connection to `recordOn` |

The installed Runtime tree has no publication classes and its Provider has no connection-aware reference. Its other Audit Logs dependencies (`AuditLogger`, `AuditEventCatalog`, `AuditEvent`) are available from installed Audit Logs. The mismatch is therefore not an entirely absent package; it is the new connection-bound capability needed by publication persistence.

## 4. Version and dependency analysis

- Audit Logs workspace and installed package both identify as version `0.1.0`; current lock/installed metadata use reference `e66cf9f752abdeb43a1a6c48c268035f1f12fec2`.
- Runtime workspace and installed package both identify as version `0.1.0`; current lock/installed metadata use reference `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`.
- The root `composer.json` requires both packages and defines path repositories with `symlink:false`.
- Runtime's own `composer.json` requires only PHP and `laravel/framework`; it does not declare `example/laravel-master-core-audit-logs`, despite existing Runtime controllers already depending on Audit Logs and the new publication implementation adding the connection-aware dependency.
- The package manifests remain equal; the source trees differ under the same package name and version. A locked path reference does not encode current uncommitted workspace file contents. The same lock/install references paired with different file contents are consistent with an installed mirror made before later workspace changes or otherwise not refreshed; exact synchronization chronology is **not verified**.

The undeclared package dependency is a Runtime packaging defect. Because the root application happens to require Audit Logs independently, that root-level requirement may mask the missing transitive declaration in this application, but it does not make the Runtime package self-describing for other consumers.

## 5. Provider resolution implications

Workspace [PluginRuntimeServiceProvider.php](../../packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php:35) registers publication bindings at lines 46–58. The `PublicationAuditRecorder` singleton factory is a closure (lines 48–51); `$app->make(ConnectionAwareAuditLogger::class)` is inside that closure. Container `singleton()` registration stores the factory without invoking it. The PHP `use` declaration and `::class` name are strings and do not by themselves instantiate or require the interface.

Consequently:

1. **Provider registration/boot:** source indicates it can register without resolving this missing contract. This was not dynamically tested.
2. **Publication audit service resolution:** against the installed Audit Logs version, the deferred factory asks the container for an unbound interface whose class file is absent; the publication recorder/repository path is expected to fail at resolution. This is the functional compatibility failure.
3. **Existing catalog and timeline services:** their Audit Logs dependencies are present in the installed package. This investigation found no evidence that the new interface alone breaks those existing services.

## 6. Transaction compatibility

### Workspace source-level contract

- Runtime [DatabasePublicationRepository.php](../../packages/core/plugin-runtime/src/Repositories/DatabasePublicationRepository.php:23) is pinned to `plugin_runtime`; its transaction starts at line 43 and passes the same connection into the audit recorder within the transaction (repository tests cover transaction rollback).
- Runtime [ConnectionBoundPublicationAuditRecorder.php](../../packages/core/plugin-runtime/src/Publication/ConnectionBoundPublicationAuditRecorder.php:20) checks the named `plugin_runtime` configuration, exact connection name and identity against `$database->connection('plugin_runtime')`, and an active transaction (lines 23–29); it then forwards that same object to `recordOn()` (line 32). Exceptions fail closed.
- Workspace `DatabaseAuditLogger::recordOn()` passes the supplied `Connection` to shared persistence (lines 24–30); the final insert at line 90 uses `$connection->table(...)`, without default-connection fallback. Legacy `record()` continues to use `DB::connection()` at line 21.
- Existing source test `packages/core/plugin-runtime/tests/Feature/DatabasePublicationRepositoryTest.php` asserts same PDO at line 90, and lines 203–211 reject a different/default connection. Lines 215–242 exercise `recordOn`, transaction scope, and closed-catalog rejection. Part 17.3B report lines 60 and 133–135 record isolated SQLite same-PDO, rollback-on-audit-failure, and default-connection rejection evidence. These tests were inspected, not run in this investigation.

### Installed behavior

Installed `DatabaseAuditLogger` has no `recordOn()` method and its only persistence entry point uses `DB::connection()`. It cannot meet the caller-supplied connection contract as installed. No safe adapter can call that legacy method and guarantee it writes through the exact `plugin_runtime` connection.

### Schema/deployment boundary

The Audit Logs migration at `packages/core/audit-logs/database/migrations/2026_11_16_000000_create_master_core_audit_events_table.php:17` calls `Schema::create(...)` without selecting `plugin_runtime`; its rollback similarly uses default `Schema`/`DB` calls at lines 50–54. In contrast, the Publication Migration explicitly uses `Schema::connection('plugin_runtime')` at line 29 and `DB::connection('plugin_runtime')` at lines 118–119.

Thus same-PDO writer capability is source-compatible in workspace and has isolated fixture evidence, but the installed package lacks it, and the Audit Logs schema migration does not itself guarantee the audit table is created on `plugin_runtime`. No database was connected or inspected. Actual same-physical-database/table availability and deployment transaction atomicity remain **NOT VERIFIED** under OD-06.

## 7. Resolution options

| Option | Assessment | Authorization needed |
|---|---|---|
| **A. Restore/distribute the Audit Logs contract and implementation** | Recommended component. The approved additive interface, shared persistence implementation and service-provider binding already exist in workspace. Delivering the compatible Audit Logs package is required; retain legacy `AuditLogger::record()` behavior and add focused provider-resolution and same-connection regression evidence. | Separate source/package implementation and synchronization authorization; any migration connection policy adjustment requires its own authorization. |
| **B. Runtime-local adapter/bridge** | Not recommended. The installed legacy `AuditLogger::record()` uses `DB::connection()` and accepts no connection. An adapter around it cannot prove same-PDO atomicity. Reimplementing catalog/redaction/serialization in Runtime would duplicate and bypass the Audit Logs implementation. | Would require new architecture authorization and still would not meet OD-06 safely without a proper connection-aware writer. |
| **C. Declare the Runtime package dependency/version constraint** | Required companion to A. Runtime already depends on Audit Logs contracts/models in its source but its manifest declares no Audit Logs package requirement. Add a compatible lower bound/version contract after choosing the Audit Logs release. This is a package manifest and lock metadata change; root Composer files are protected in current sync work and must not be altered without exact authorization. | Separate package metadata/lock authorization; no root Composer change unless specifically approved. |
| **D. Outbox/default connection/other fallback** | Rejected under current owner decision. OD-06 forbids silent default-connection fallback and transactional outbox without a new owner decision. | New explicit owner architecture decision required; not recommended. |

**Recommendation:** authorize a coordinated, backward-compatible Audit Logs capability release (A) and explicit Runtime dependency declaration (C), with source-only tests for legacy behavior, container binding resolution, exact connection identity, fail-closed missing dependency, and transaction rollback. Then separately authorize targeted package distribution. Keep the Audit Logs migration’s default-connection placement as a distinct OD-06 deployment prerequisite; do not claim same-schema acceptance until an approved operational proof exists.

## 8. Composer and worktree preservation

Current root hashes (verified without executing Composer):

| File | SHA-256 |
|---|---|
| `composer.json` | `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB` |
| `composer.lock` | `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD` |

The existing root diff adds the Runtime package requirement and its `packages/core/plugin-runtime` path repository; the lock diff adds Runtime v0.1.0 and changes root content hash. No root Composer changes were made. This existing change is related to Runtime installation but does not update the installed Runtime source or Audit Logs package contents. Audit Logs already appears in root requirements and lock as v0.1.0.

Future preservation requirements:

- Capture these root hashes immediately before and after an explicitly authorized operation; stop if either changes unless separately approved.
- Inspect the exact Composer version and command implementation as text; do not assume reinstall behavior.
- Previous 17.4C evidence found reinstall uninstalls then reinstalls the package, removes the target before mirroring, and regenerates autoload metadata by default. The old documented command lacked `--no-autoloader`; it is therefore not acceptable if generated Composer metadata must remain unchanged.
- `--no-scripts --no-plugins --no-autoloader` is the likely constrained flag set to evaluate in a future authorization, but the exact command and effects must be freshly reviewed before use. No Composer command ran here.
- Preserve a verified recovery copy of the exact installed package, and compare full unrelated Vendor plus `vendor/composer` hashes before/after. No recovery copy was created here.

## 9. Future synchronization readiness prerequisites

Before any separately authorized synchronization:

1. Resolve or explicitly accept the Audit Logs v0.1.0 source/installed mismatch and undeclared Runtime dependency.
2. Review whether the Audit Logs migration must explicitly target `plugin_runtime`; if so, obtain separate source and deployment authorization. Do not execute it.
3. Capture current exact package/file manifests and root/lock/autoload hashes.
4. Create and verify a non-destructive recovery copy of the exact installed Runtime and, if coordinated, Audit Logs package destinations; do not overwrite existing work or backup files.
5. Define exact package order, Composer executable/version, command flags, target-only impact and stop/rollback procedure.
6. After the later authorized sync, compare package manifests and hashes, root Composer hashes, provider bindings, generated autoload metadata, and unrelated Vendor files; run separately authorized DB-free tests only.
7. Do not claim OD-06 deployment acceptance without same-schema and same-PDO evidence from an explicitly authorized environment.

## 10. Boundaries and unverified claims

- **Verified:** workspace/installed source differences, exact interface/method, bindings and writer code, package manifests, lock references, hashes, lazy provider binding shape, source-level connection checks, source test assertions, and Audit Logs migration’s default schema call.
- **Not run:** provider boot/resolution test, PHPUnit, PHP lint, Composer, package synchronization, application requests, database access, or migration action.
- **Not verified:** actual container failure text, whether any deployment manually configures the default and `plugin_runtime` connections to the same PDO/schema, current production/deployment table placement, and lockfile behavior of a future metadata change.
- P-04 remains NO-GO; P-05/P-06 remain pending; P-07 remains within its exact approved matrix. No trust, activation, execution, or security gate changed.

## 11. Exact next owner authorization required

Authorize **Part 17.4F-A2 — Coordinated Audit Logs Contract Compatibility Source and Metadata Plan** to cover only:

1. additive `ConnectionAwareAuditLogger` support in the Audit Logs package, with legacy `AuditLogger::record()` behavior preserved;
2. a Runtime package dependency declaration on the compatible Audit Logs package version;
3. DB-free tests for legacy behavior, service-provider bindings, connection pass-through, fail-closed behavior, and transaction contract;
4. source-level review of whether the Audit Logs migration connection contract can safely target `plugin_runtime`, with no migration execution or database access;
5. a separate synchronization manifest and recovery plan for both package destinations, with root Composer files and generated autoload metadata protected unless separately authorized.

This investigation authorizes none of those implementation or synchronization steps. Deployment-level OD-06 proof and migration execution require separate authorization. Stop here; do not proceed to Part 17.4F-B.

## 12. Safety record

| Action | Result |
|---|---|
| Source/configuration/report evidence inspected | Yes |
| Product source or package file changed | No |
| Composer executed or manifests modified | No |
| Package synchronized or Vendor modified | No |
| Database accessed or migration executed | No |
| Tests executed | No |
| Git staged/committed/pushed/cleaned | No |
| Existing worktree changes preserved | Yes |
