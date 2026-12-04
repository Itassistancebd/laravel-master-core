# Part 17.4F-A2 — Audit Logs Connection-Aware Capability Implementation

**Date:** 2026-11-28 (Asia/Dhaka)  
**Authorization:** Owner authorization, Part 17.4F-A2.  
**Verdict:** **PARTIAL — IMPLEMENTATION COMPLETE, WITH PACKAGE LOCK AND DEPLOYMENT EVIDENCE PENDING.**

## 1. Executive summary

The connection-aware Audit Logs capability was already present in workspace source at preflight, so no duplicate Audit Logs contract, writer, or provider implementation was created. Focused tests were added to the existing isolated Runtime publication test file to verify legacy recording, both container bindings, Runtime integration, fail-closed resolution when the capability binding is absent, exact connection use, caller transaction ownership/rollback, and write-failure propagation.

The missing Runtime package dependency was added to the **workspace Runtime package manifest only**: `example/laravel-master-core-audit-logs:^0.1.0`. Root `composer.json`, root `composer.lock`, and installed Vendor manifests were not changed. Since Composer operations and root lock changes were prohibited, the existing root lock entry was not regenerated to record this package-level dependency. The package metadata update is therefore source-complete but not yet confirmed through a Composer lock resolution.

Focused verification passed: **12 tests, 77 assertions** using the package PHPUnit configuration and isolated in-memory SQLite fixtures. PHP syntax checks passed for the test and existing connection-aware Audit Logs source files. No migration or real database was accessed. Deployment-level database/schema co-location remains unverified, and installed package synchronization was not authorized.

## 2. Preflight findings

Fresh read-only preflight before editing found:

- The workspace Audit Logs capability already exists:
  - `ConnectionAwareAuditLogger` extends legacy `AuditLogger` and accepts `Illuminate\Database\Connection` in `recordOn()`.
  - `DatabaseAuditLogger` implements both APIs; legacy `record()` continues to use `DB::connection()`, while `recordOn()` passes the exact supplied object to shared persistence.
  - `AuditLogsServiceProvider` binds both interfaces to `DatabaseAuditLogger`.
- Runtime publication code already depends on the new interface and forwards the exact `plugin_runtime` connection. Runtime package `composer.json` lacked the Audit Logs package requirement.
- Workspace Runtime tests already use an explicit `plugin_runtime` SQLite `:memory:` configuration and create their approved fixture schema directly. They do not execute migrations.
- Audit Logs’ broad `AuditLogsTest` uses Laravel `RefreshDatabase`; it was not run. Relevant compatibility behavior was covered by the isolated focused Runtime fixture instead.
- The Part 17.4F-A1 finding about installed Audit Logs package mismatch remains current. This task did not synchronize Vendor packages.

## 3. Files inspected

- `project-management/reports/Stage-17-Part-17-4F-A1-Audit-Logs-Contract-Compatibility-Investigation.md`
- `packages/core/audit-logs/composer.json`
- `packages/core/audit-logs/src/Contracts/AuditLogger.php`
- `packages/core/audit-logs/src/Contracts/ConnectionAwareAuditLogger.php`
- `packages/core/audit-logs/src/Services/DatabaseAuditLogger.php`
- `packages/core/audit-logs/src/Providers/AuditLogsServiceProvider.php`
- `packages/core/audit-logs/src/Support/AuditEventCatalog.php`
- `packages/core/audit-logs/tests/Feature/AuditLogsTest.php` (inspection only; not run)
- `packages/core/plugin-runtime/composer.json`
- `packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php`
- `packages/core/plugin-runtime/src/Publication/ConnectionBoundPublicationAuditRecorder.php`
- `packages/core/plugin-runtime/src/Repositories/DatabasePublicationRepository.php`
- `packages/core/plugin-runtime/tests/Feature/DatabasePublicationRepositoryTest.php`
- `packages/core/plugin-runtime/tests/Fixtures/PluginPublicationTestSchema.php`
- `packages/core/plugin-runtime/tests/bootstrap.php`
- `packages/core/plugin-runtime/phpunit.xml`
- Root `composer.json` and `composer.lock` as text only

The installed Runtime and Audit Logs files were not edited or synchronized. Workspace Audit Logs production source was already modified/untracked before this task; that existing work was preserved.

## 4. Files changed

| File | Change |
|---|---|
| `packages/core/plugin-runtime/composer.json` | Added `example/laravel-master-core-audit-logs:^0.1.0` to the Runtime package `require` map. Package identity unchanged. |
| `packages/core/plugin-runtime/tests/Feature/DatabasePublicationRepositoryTest.php` | Added isolated tests for legacy default-connection behavior, provider/container resolution without new connections, missing binding fail-closed behavior, caller transaction level/rollback, supplied-connection isolation, and propagated write errors. |
| `project-management/reports/Stage-17-Part-17-4F-A2-Audit-Logs-Connection-Aware-Capability-Implementation.md` | Added this implementation/evidence report. |

No Audit Logs source implementation needed changing; its contract, implementation and provider binding already satisfied the authorized source-level design. No source or migration in installed Vendor was changed.

## 5. Capability and backward compatibility

Verified workspace implementation:

- `packages/core/audit-logs/src/Contracts/AuditLogger.php:5-14` remains the legacy contract.
- `packages/core/audit-logs/src/Contracts/ConnectionAwareAuditLogger.php:8-11` adds the `recordOn(Connection $connection, array $event): void` capability as a child interface.
- `packages/core/audit-logs/src/Services/DatabaseAuditLogger.php:19-26` leaves `record()` on its pre-existing `DB::connection()` behavior and adds `recordOn()` that delegates to shared persistence with the caller’s exact connection.
- Shared persistence performs catalog validation and metadata filtering, then writes using `$connection->table(...)` at line 90. The connection-aware method does not resolve a new connection, open a transaction, commit, or roll back.
- `packages/core/audit-logs/src/Providers/AuditLogsServiceProvider.php:27-29` retains the legacy binding and adds the connection-aware binding to the same implementation.

No event catalog semantics or legacy caller behavior was changed in this task.

## 6. Provider and Runtime integration

The added provider test manually registers the workspace Audit Logs and Runtime providers, resolves both interfaces and the Runtime `PublicationAuditRecorder`, and asserts that the `DatabaseManager`’s already-created connection set remains unchanged. This confirms source-level registration and resolution without opening another database connection.

The added failure test removes the connection-aware binding before resolving `PublicationAuditRecorder` and expects Laravel `BindingResolutionException`. This verifies fail-closed behavior at the container seam; it does not simulate a Composer installation with the contract file physically absent.

The workspace Runtime package manifest now declares `example/laravel-master-core-audit-logs:^0.1.0`. This matches the root path-repository package identity/version mapping inspected read-only. Root `composer.json` and `composer.lock` remain untouched. Composer was not run, so dependency solver acceptance and updated lock metadata remain pending for separately authorized Composer work.

## 7. Same-connection transaction tests

The focused tests use the existing `PluginPublicationTestSchema` fixture. The Runtime test setup explicitly configures `plugin_runtime` to SQLite `:memory:` and creates tables through that exact connection; it does not invoke migrations.

Assertions exercised:

1. Runtime publication recorder and connection-aware logger resolve when the workspace Audit Logs provider is registered.
2. The database manager has the same established connection set before and after provider registration and resolution.
3. Legacy `record()` writes to a separate default SQLite `:memory:` connection; the Runtime fixture’s audit table remains empty.
4. `recordOn($runtime, ...)` writes an event visible on the Runtime fixture connection, while the separate default connection has no audit table to receive a fallback write.
5. Transaction level remains unchanged after `recordOn()`; caller rollback removes the audit row.
6. A failed write to a deliberately absent fixture table propagates `QueryException` and leaves caller transaction level unchanged; the test owner then rolls back.
7. The Runtime recorder rejects a different or inactive connection; existing assertion remains in the focused test.

These results establish isolated SQLite source/fixture behavior only. They do not prove MySQL deployment table placement, physical database identity or deployment same-PDO operation.

## 8. Test and syntax results

PHP runtime: **8.4.27**. PHPUnit: **11.5.57**.

Final focused command (rerun with PHPUnit result caching disabled):

```powershell
& 'C:\newserver\xampp2\php\php.exe' 'vendor/phpunit/phpunit/phpunit' --configuration 'packages/core/plugin-runtime/phpunit.xml' --do-not-cache-result 'packages/core/plugin-runtime/tests/Feature/DatabasePublicationRepositoryTest.php'
```

Result: **12 tests, 77 assertions, 0 failures** (6.213 seconds).

Syntax checks:

```text
php -l packages/core/plugin-runtime/tests/Feature/DatabasePublicationRepositoryTest.php              PASS
php -l packages/core/audit-logs/src/Contracts/ConnectionAwareAuditLogger.php                          PASS
php -l packages/core/audit-logs/src/Services/DatabaseAuditLogger.php                                  PASS
php -l packages/core/audit-logs/src/Providers/AuditLogsServiceProvider.php                            PASS
```

The Runtime package manifest parsed successfully with PowerShell `ConvertFrom-Json` and reports the intended dependency constraint. The broad Audit Logs feature suite, full Runtime suite, Composer validation, migrations, and installed-package tests were not run.

### PHPUnit result-cache side effect

The first focused test invocation omitted `--do-not-cache-result` and updated ignored PHPUnit cache files. They were left in place; no cleanup or restoration was attempted.

| Ignored cache | Prior evidence | Post-test SHA-256 |
|---|---|---|
| `.phpunit.result.cache` | Initial hash was not captured during this task | `D6DEFAA83671EF08AF1431875D4F1A7B5B041951C34D815FA9E6AE77ED777C90` |
| `packages/core/plugin-runtime/.phpunit.result.cache` | Part 17.4F-A recorded `5B228108E3F90332A2C940600E86165A7C4EADB7032E0DCA268C4DDF69F011C3` | `10009E4D41E4342D24DB9BE2D9B69AC5252EC3E738B94E316B128EBAFB073B63` |

Both paths are ignored by `.gitignore`. The second test run used `--do-not-cache-result`; its cache file hashes remained unchanged from the first run. This cache mutation is the only test-run filesystem side effect identified beyond the authorized source/test/report edits.

## 9. Protected hashes and worktree preservation

Root Composer hashes before and after the task remained:

| Protected path | SHA-256 before and after |
|---|---|
| Root `composer.json` | `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB` |
| Root `composer.lock` | `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD` |
| Audit Logs package `composer.json` | `D482A4522ED8ECD4DC0FDF99C618EDE0045B53B91DE8C1084AD6B124D709094A` |
| Existing AuditLogger contract | `A1727A3801FBEDBB2A82CF64168F471F0FDF709E29C3094513E529AD69CB5EA9` |
| Existing connection-aware contract | `5323A7B3AB5CEEC462AF08D6492581123090901CEB314CB12F7E5EA2713ADEB3` |
| Existing DatabaseAuditLogger | `EEC7212B359EE196B1504027852282A5834B1F554C3BB0E331E356051B33C9D8` |
| Existing Audit Logs provider | `9272F201BA6B60CC9A8AF04636BD3EB3EBA94E0E8033B97EB021565AB2163A9F` |

Workspace Runtime manifest hash is expected to differ because the authorized dependency declaration was added. Runtime Provider Guard, Provider implementation, root Composer files and installed package manifests were not edited. Existing tracked, untracked and ignored work remains present; no Git staging, commit, push, cleanup, reset or deletion was performed.

## 10. Security and architecture boundaries

No security boundary, activation rule, trust source, route, migration, schema, Publisher Guard or existing Runtime table was changed. P-04 remains NO-GO; P-05/P-06 remain pending; P-07 remains limited to its exact approved matrix. Plugin activation/execution remains disabled. No claim of host-process PHP sandboxing is made.

No Composer command, package synchronization, Vendor modification, database connection, migration execution, or production configuration change occurred. Root `composer.json` and `composer.lock` remain at their pre-task hashes.

## 11. Remaining limitations and next phase

- Root lock metadata still reflects the old Runtime dependency list because Composer operations and root lock changes were prohibited. Resolve/revalidate package lock metadata only under separate explicit authorization.
- Installed Audit Logs still lacks the connection-aware contract and binding; no package synchronization was authorized.
- Audit Logs migration still uses the default schema connection, while publication tables are pinned to `plugin_runtime`. Deployment co-location and same-schema proof remain unresolved and must be handled under OD-06/operational authorization.
- No migration or persistent database test was performed.
- PHPUnit cache files were modified by the first test invocation; they were preserved after the run and are documented above.

Recommended next phase: **Part 17.4F-A3 — Recovery, Composer Autoloader Protection & Synchronization Preflight Revalidation**, under separate owner authorization. A3 must explicitly include the updated Runtime dependency metadata, current Audit Logs package contract, lock-file handling boundary, protected root hashes, target recovery, autoload protection, and exact Vendor preservation checks. Do not synchronize packages or proceed to A3 automatically.
