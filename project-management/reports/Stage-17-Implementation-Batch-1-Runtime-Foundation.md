# Stage 17 — Implementation Batch 1: Runtime Foundation

**Date:** 2026-11-25
**Repository:** Laravel Master Core
**Branch / HEAD:** main / 94f69b834885ad5d2bba2a85b1ca8cf5900372fa
**Verdict:** **PARTIAL**

## Executive Verdict

The read-only snapshot path now requests the explicitly named Central MySQL connection, rejects incomplete or non-MySQL runtime configuration, and fails closed with a sanitized exception. Snapshot reads validate the singleton, supported schema version, integer range, registry identities, activation states/generations, and current catalog/package/manifest binding. Focused tests and the Plugin Runtime package suite pass on isolated in-memory SQLite; the related Core Audit Logs regression suite also passes.

This is **PARTIAL**, not PASS: production Oracle MySQL execution and repository-level MySQL consistency were not tested, and the current Runtime service provider does not populate the catalog from Composer discovery. An activation row therefore remains ineligible until the current validated descriptor is present in the catalog. This batch adds no discovery bootstrap, writer, provider execution, route dispatch, lease, lifecycle API/UI, or migration.

## Exact Files Changed

1. config/database.php — added a named plugin_runtime MySQL connection using existing DB_* / DB_URL environment conventions, independent of the default driver.
2. packages/core/plugin-runtime/src/Repositories/DatabaseActivationSnapshotRepository.php — explicit connection, fail-closed checks and snapshot validation.
3. packages/core/plugin-runtime/tests/Unit/DatabaseActivationSnapshotRepositoryTest.php — isolated connection and snapshot regression tests.
4. project-management/reports/Stage-17-Implementation-Batch-1-Runtime-Foundation.md — this report.

The Plugin Runtime source and test files were already untracked in the worktree at task start; they remain untracked. config/database.php was clean at task start and is now modified. No other file was edited for this batch.

## Explicit Connection Contract

- Repository calls DatabaseManager::connection('plugin_runtime'); it never requests the default connection.
- config/database.php defines plugin_runtime with driver mysql regardless of DB_CONNECTION. Connection values come from existing environment variables; no credentials were added to source.
- Before connecting, the repository requires a usable named MySQL configuration. Missing/invalid configuration becomes the same sanitized Runtime-unavailable exception.
- SQLite is allowed only when Laravel is running unit tests and the named connection is exactly the in-memory database. A production runtime path rejects SQLite.
- No alternate connection is attempted, no missing table is created, and no migration is run.

The dedicated test connection is a distinct in-memory SQLite connection while the application default remains a separate in-memory connection. The snapshot test passes with Runtime tables absent from the default connection, exercising the no-fallback behavior.

## Snapshot Validation and Fail-Closed Behavior

The repository now:

- Reads through plugin_runtime and, for MySQL, sets REPEATABLE READ before opening the transaction. Runtime, registry and activation reads occur inside that transaction.
- Requires exactly one runtime row with singleton ID 1 and supported schema version 1, matching the existing migration’s schema value.
- Accepts only canonical non-negative integer values within PHP_INT_MAX. Malformed, negative, noncanonical or overflowing values reject the snapshot before integer conversion.
- Validates registry plugin IDs and Composer package syntax; rejects malformed registry identities across the snapshot.
- Accepts only the existing activation states active and inactive. A missing activation row remains inactive.
- Requires activation package identity to match the registry, activation generation not to exceed global generation, registry compatibility to be compatible, and registry package version/manifest hash to be present and valid for an activation.
- Binds an activation to a current PluginCatalog descriptor with matching plugin ID, Composer package, Composer version and SHA-256 manifest digest. Any mismatch rejects the whole snapshot.
- Maps missing connection/tables/singleton, unsupported schema, corrupt identities/state, SQL/driver failures, timeouts and unexpected exceptions to the stable generic ActivationStateUnavailableException. Driver messages and previous exceptions are not exposed.

The current activation table has no manifest digest column. The repository compares its package identity to the registry, then compares the registry digest/version to the currently discovered descriptor. If the descriptor is absent or differs, the entire snapshot is unavailable. The current provider does not yet populate PluginCatalog from discovery, so this is intentionally fail-closed and is a prerequisite for any later activation eligibility work.

The read transaction gives a consistent point-in-time snapshot under the configured MySQL isolation behavior; it does not remove TOCTOU after the transaction or protect in-flight callbacks. No callback or route execution was introduced.

## Tests and Validation

Runtime used: XAMPP2 PHP 8.4.27. An initial baseline attempt with XAMPP1 PHP 8.3.35 stopped before PHPUnit because Composer requires PHP >= 8.4.1; no database connection occurred during that failed attempt.

| Check | Result |
|---|---|
| Pre-change focused snapshot baseline | PASS — 3 tests, 7 assertions. |
| Focused DatabaseActivationSnapshotRepositoryTest | PASS — 23 tests, 50 assertions. |
| Full Plugin Runtime package suite | PASS — 48 tests, 129 assertions, 2 skipped. |
| Core Audit Logs feature regression suite | PASS — 19 tests, 107 assertions. |
| PHP syntax: config/database.php | PASS. |
| PHP syntax: snapshot repository | PASS. |
| PHP syntax: snapshot repository tests | PASS. |
| git diff --check | PASS; Git printed line-ending normalization warnings for pre-existing unrelated files. |

The focused tests cover explicit named-connection behavior and no fallback; missing/incomplete connection config; production SQLite rejection; missing, duplicate and wrong singleton; unsupported schema; malformed and out-of-range generation; PHP_INT_MAX boundary; missing activation; invalid state; package/manifest/catalog mismatch; future generation; unavailable DB; missing tables; sanitized unexpected errors; and provider registration without a Runtime DB connection.

The tests use in-memory SQLite only as a unit-test fixture. They are not evidence of MySQL snapshot isolation, row locks, concurrency, DDL behavior or production qualification. No local XAMPP MariaDB, standalone MySQL or other database was accessed.

## Migration, Table, and Authorization Boundaries

- The existing ten-table migration was not modified, executed or otherwise accessed through a database.
- No table was created, dropped, renamed, truncated or altered in a database. Test migrations ran only against isolated in-memory SQLite inside PHPUnit and were not persisted.
- No activation/deactivation writer, provider execution, route/handler registration, lease, lifecycle command, API, UI or orchestration was added.
- No tests/workflows were dispatched, and no commit, push or deployment occurred.
- P-04 remains NO-GO; P-05 and P-06 remain PENDING. P-07 remains accepted only for its exact previously qualified matrix. Production readiness is not claimed.

## Git and Worktree Preservation

At task start: branch main, HEAD 94f69b834885ad5d2bba2a85b1ca8cf5900372fa, 72 tracked modified paths, 199 untracked paths, and no staged paths. At completion: 73 tracked modified paths, 200 untracked paths, and 424 ignored entries reported by Git's ignored-matching status. The net visible count increase is the config/database.php modification and this new report; the Runtime package files remain within the pre-existing untracked package. Unrelated tracked, untracked and ignored work was preserved. No staging was performed.

## Remaining Limitations and Next Batch

1. The `plugin_runtime` values currently reuse DB_URL/DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD, while forcing the MySQL driver. Deployment must provide values identifying the same approved Central MySQL database/schema; absent values fail closed.
2. Runtime schema version 1 is the only supported version because that is the version declared by the existing migration. No persisted state was added.
3. Live manifest binding requires an already populated PluginCatalog. Discovery remains metadata-only and is not wired into this snapshot repository in this batch.
4. Oracle MySQL 8.4.13 repository-level isolation and concurrent writer/reader behavior remain unverified. The next authorized batch should first specify and test safe catalog population plus actual MySQL repository snapshot consistency without adding activation writes or provider execution.
5. The earlier owner architecture review identified that the existing migration down() can drop empty Runtime tables, conflicting with OD-02 preservation. This batch left that migration untouched; migration design/execution remains separately gated.

**Recommended next implementation batch:** prepare a narrowly scoped discovery-to-catalog integration and isolated CI MySQL repository test plan. Keep it read-only, preserve explicit plugin_runtime/no-fallback behavior, and stop before any activation writer or provider/route execution until P-04/P-05/P-06 and exact schema authorization are resolved.
