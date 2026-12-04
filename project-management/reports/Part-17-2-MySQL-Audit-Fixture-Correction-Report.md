# Part 17.2 — MySQL Audit Fixture Correction Report

**Date:** 2026-12-02
**Verdict:** **PASS WITH LIMITATIONS** — the fixture now targets the production Runtime audit contract, and all static checks pass. No MySQL test was executed; physical MySQL acceptance is **not** claimed.
**Reference:** `project-management/reports/Part-17-2-MySQL-Integration-Test-Code-Audit.md` (verdict BLOCKED, scoped to audit-atomicity evidence).

## 1. Original confirmed defect

The MySQL lifecycle suite had three test-only defects:

1. It never applied production migration `2026_12_02_010000`. It created a simplified `master_core_plugin_runtime_audit_events` table with `increments('id')`, no `category`, no `occurred_at`, no CHECK constraints, and no `terminal_success_operation_id` unique constraint.
2. Its audit logger, in both the main test and the worker, was an anonymous double that inserted directly into that simplified table. The production `DatabaseAuditLogger` was never bound.
3. As a result, the audit-atomicity tests did not verify the approved P-05 contract. Against the real migration, the double's inserts would have failed.

## 2. Exact files changed

| File | Change |
|---|---|
| `packages/core/plugin-runtime/tests/Integration/IsolatedRuntimeAuditFixture.php` | **New** test-only fixture. Builds the production `DatabaseAuditLogger`, and binds an authenticated web request identity and an unauthenticated request for negative tests. Performs no database access. |
| `packages/core/plugin-runtime/tests/Integration/IsolatedRuntimeLifecycleMySqlTest.php` | Imports; `require_once` of the fixture; replaced the simplified audit table with the production migration; replaced the audit double with a failure-injecting wrapper around the production logger; strengthened existing assertions; added three tests (duplicate terminal success, CHECK constraint rejection, production logger validation); added a category check to the shared committed-state helper. |
| `packages/core/plugin-runtime/tests/Integration/IsolatedRuntimeLifecycleWorker.php` | Replaced the anonymous audit double with the production logger; bound the authenticated request identity after bootstrap and configuration; `require_once` of the fixture; import cleanup. |

Not changed: production source, production migrations, `IsolatedLifecycleMySqlTarget.php`, `DatabaseActivationSnapshotRepositoryMySqlTest.php`, `phpunit.mysql.xml`, `phpunit.lifecycle-mysql.xml`, `.env`, Composer, Vendor, and Git state (other than the new untracked files).

## 3. Production migration contract compared with the test fixture

Production source: `2026_12_02_010000_create_master_core_plugin_runtime_audit_events_table.php`. The test now calls `require` on this file and then `->up()`. The migration is invoked exactly as written; no table definition is copied.

| Contract element | Production migration | Previous test fixture | Now |
|---|---|---|---|
| `id` | `char(26)` ASCII ULID primary key | `increments` integer | Production ULID |
| `category` | `plugin_runtime`, CHECK-enforced | absent | Production column and CHECK |
| `occurred_at` | `datetime(6)` NOT NULL | absent | Production column |
| `terminal_success_operation_id` | stored generated column with unique index | absent | Production generated column and unique index |
| CHECK constraints (6) | category, event set, outcome/result, reason-code, generation bounds, success shape | none | All six applied by the migration |
| Indexes | timeline and operation indexes | none | Applied by the migration |
| Forward-only `down()` | throws | n/a | Not used |

The migration refuses an existing table (`hasTable`), which is compatible with the existing fresh-schema check that runs before it.

## 4. Production DatabaseAuditLogger wiring

The production class is `MasterCore\AuditLogs\Services\DatabaseAuditLogger` with constructor `(AuditEventCatalog $catalog, ?DatabaseManager $database)`. `AuditEventCatalog` has no constructor.

- **Main test (`setUp`)**: `IsolatedRuntimeAuditFixture::productionLogger(app('db'))` builds the real logger on the same `DatabaseManager` that the writer uses. The writer's `plugin_runtime` connection therefore matches the logger's authoritative connection (`DatabaseAuditLogger` persist lines 91–96).
- **Worker**: `IsolatedRuntimeAuditFixture::productionLogger($app->make('db'))`, using the same `DatabaseManager` instance as the writer.
- **Failure injection**: `DatabaseAuditLogger` is `final`, so the test wraps it in an anonymous class that implements `ConnectionAwareAuditLogger`. The wrapper throws only for `outcome === 'succeeded'` when `failSuccess` is set, and otherwise delegates to the production logger. It never replaces audit persistence.

**Identity source.** `DatabaseAuditLogger::authenticatedRuntimeActorId()` accepts a `web_user` actor only from an authenticated HTTP request, and it rejects CLI and system actors (its docblock says they "fail closed until their trusted resolvers exist"). A plain console test process would therefore fail every success path. The fixture supplies the approved identity source through Laravel's own `Request`:

- `Request::create` with a user resolver returning an `Authenticatable` whose identifier is `42`, matching the writer's `RuntimeActorProvider`.
- A route resolver returning a named `Route`, because `persist()` only treats a request as HTTP when `route()` is non-null.
- The request is bound with `app()->instance('request', …)`, so `request()` returns it.

This does not bypass the production check. The production logger still compares the identifier, validates the metadata allowlist, required keys, result/outcome mapping, and generation and fence types, and enforces the same-PDO and active-transaction checks.

## 5. Audit atomicity assertions reviewed

| Requirement | Coverage | Status |
|---|---|---|
| 1. Successful operation persists the expected production audit event | `test_real_mysql_activation_deactivation_generation_audit_and_replay`: row `id` length 26, `category` `plugin_runtime`, `event_name` `plugin.activation`, `operation_id` equals the operation's ID, `reason_code` null, `occurred_at` within 300 seconds of `UTC_TIMESTAMP(6)`. Existing deactivation and replay assertions retained. | Covered (not executed) |
| 2. Audit insertion failure rolls back the lifecycle transaction | `test_audit_failure_rolls_back_activation_and_success_audit`: generation 0, no activation, no success audit, operation `failed`. Added: a bounded failure audit exists with `result` `failed`, `reason_code` `audit_unavailable`, and `event_name` `plugin.activation`. | Covered; injection is at the wrapper (limitation below) |
| 3. Terminal-success operation cannot produce a duplicate success audit | `test_duplicate_terminal_success_audit_is_rejected_by_the_production_unique_constraint`: a second success row for the same operation is inserted directly and must fail with MySQL error 1062; the count stays 1. | Covered (not executed) |
| 4. Unique terminal-success constraint enforced | Same test (generated column `terminal_success_operation_id` with unique index). | Covered (not executed) |
| 5. Invalid audit data rejected by the real schema | `test_invalid_audit_rows_are_rejected_by_the_production_check_constraints`: a success row with a reason code and an unapproved category must each fail with MySQL error 3819. | Covered (not executed) |
| 5b. Invalid audit data rejected by the production logger | `test_production_logger_rejects_unauthenticated_and_unapproved_runtime_audit`: an unauthenticated actor and an unapproved `result` each raise `ValidationException`, and no row is written. | Covered (not executed) |
| 6. Operation identity, category and timestamp correct | Assertions in item 1 above. | Covered (not executed) |
| 7. Lifecycle state and audit transactionally consistent | `assertCommittedLifecycle()` (existing): generation, activation state, operation result, success audit count and operation-ID set. Added: every success audit has category `plugin_runtime`. | Covered (not executed) |

No existing assertion was weakened. The two error codes (1062, 3819) reflect MySQL 8.4 behavior and have not been observed.

## 6. Isolation and fail-closed verification

Verified by reading the source; no database was contacted.

- **Order in `setUp()`**: `assertAuthorized()` → denied `DB_*` environment → `parent::setUp()` → `configure()` (dedicated `plugin_runtime`, no URL or socket, default connection sqlite) → server identity check → `GET_LOCK` → fresh-schema check → runtime tables migration → production audit migration → seeds. Migrations run only after every identity and authorization check has passed.
- **Worker order**: `assertAuthorized()` before bootstrap → denied environment → bootstrap → `configure()` → identity check → request and logger binding → writer. The worker never creates schema.
- **Target helper**: unchanged. The MariaDB mode remains removed; port 3306, loopback, root, non-disposable names, and confirmation mismatches still fail closed.
- **Teardown**: unchanged. It drops only the 11 named tables, and only after reasserting authorization and identity. The production audit table is in the list.
- **No double bypasses persistence**: a grep for the removed anonymous audit writer, the simplified table name, and the `master_core_audit_events` table returns no matches in the Integration folder.
- **No fallback path**: the fixture performs no database access. `IsolatedRuntimeAuditFixture` uses only container and request objects. It does not read `.env`, `config`, or connection names.

## 7. PHP lint results

`php -l` with `C:\newserver\xampp2\php\php.exe` (PHP 8.4.27) on the four Integration files:

- `IsolatedRuntimeAuditFixture.php`: No syntax errors.
- `IsolatedRuntimeLifecycleMySqlTest.php`: No syntax errors.
- `IsolatedRuntimeLifecycleWorker.php`: No syntax errors.
- `IsolatedLifecycleMySqlTarget.php`: No syntax errors.

Lint parses only; it does not run bootstrap or application code.

## 8. Tests intentionally not executed

- All tests in `IsolatedRuntimeLifecycleMySqlTest.php` (including the three new tests and the four lease tests).
- `IsolatedRuntimeLifecycleWorker.php` (spawned only by the MySQL test).
- `DatabaseActivationSnapshotRepositoryMySqlTest.php` (retired, fails closed by design).
- All PHPUnit runs, Composer, and any SQL or migration.

## 9. Remaining physical MySQL evidence

Still unverified, all requiring an explicitly authorized disposable target:

- Singleton-first lock contention and the lock-wait harness on `performance_schema`.
- Concurrent activate/deactivate cardinality and replay under contention.
- Audit atomicity on real MySQL with the production logger and migration applied together.
- Audit rollback on the success path with injected failure.
- The duplicate-success (1062) and CHECK (3819) behavior on MySQL 8.4.
- The production logger's rejection behavior through a real transaction.
- All four lease tests and the new audit tests.
- Lease fencing under concurrent sessions and writer-level commit-boundary rollback.
- Information-schema verification of engine and schema.

Limitations of this correction:

- **Failure injection is at the wrapper**, not the database. A real insert-level failure in the production logger is not injected.
- **The authenticated request is simulated** through Laravel's `Request`. Production identity originates from a real web session, which is not exercised.
- **Mockery expectations are not explicitly closed** in `tearDown()`. This is unchanged from before.

## 10. Operational safety declaration

No database connection, SQL, migration, DDL or DML, database creation or provisioning, test execution, PHPUnit run, or Composer operation occurred. Production source, production migrations, production dependencies, Vendor, `.env`, environment configuration, Trust Set, signing keys, deployment caches, plugin eligibility, RBAC, and security gates were not changed. No plugin was activated or executed. No Git mutation occurred (no add, commit, push, reset, checkout, or stash). No file was deleted. Existing workspace modifications and untracked files were preserved.

Preserved project status:

- Part 17.0: bounded PASS.
- Part 17.1: PASS WITH LIMITATIONS.
- Part 17.2: PAUSED.
- Part 17.3 trusted-cache acceptance: OPEN.
- P-04: NO-GO.
- Plugin activation: DISABLED.
- Plugin execution: DISABLED.

This report does not claim MySQL integration acceptance and does not authorize MySQL provisioning, migration execution, physical database acceptance, Composer or Vendor synchronization, deployment, activation or execution.
