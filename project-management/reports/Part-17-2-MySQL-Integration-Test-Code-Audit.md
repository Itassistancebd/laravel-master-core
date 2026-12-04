# Part 17.2 — MySQL Integration Test Code Safety and Correctness Audit

**Date:** 2026-12-02
**Method:** Read-only source, test, configuration and document inspection. No tests, database connections, SQL, migrations, DDL/DML, Composer or Vendor operations, source/test/configuration edits, or Git mutations.
**Scope note:** Physical MySQL evidence is not claimed. Nothing in this report is MySQL integration acceptance.

## 1. Executive verdict

**BLOCKED** — scoped to the MySQL audit-atomicity evidence.

- **Isolation controls are internally consistent.** Tracing the complete connection path shows no route to the existing XAMPP MariaDB at `127.0.0.1:3306`, no fallback to `.env`, default connection, URL, or socket, and no path that executes SQL before the opt-in and target guards pass. The prohibited MariaDB mode has been removed and the snapshot suite fails closed before any connection.
- **A material correctness issue blocks the audit evidence.** The MySQL lifecycle suite does not apply or exercise the production Runtime audit schema. It creates its own simplified `master_core_plugin_runtime_audit_events` table, and it replaces the production `DatabaseAuditLogger` with a test double. Its success-path inserts omit columns that the real migration requires. As written, the suite cannot demonstrate audit atomicity against the approved P-05 contract, and it would error rather than pass if the real migration were applied.
- The four new lease tests are sound at the lease-manager level, with timing and coverage limitations listed in Section 4. They do not exercise the writer's commit-boundary gate or any concurrent session.

No prohibited operation occurred during this audit.

## 2. Exact inspected files

Primary test and configuration files:

- `packages/core/plugin-runtime/tests/Integration/IsolatedRuntimeLifecycleMySqlTest.php` (current contents, lines 1–349 read, including the four lease tests)
- `packages/core/plugin-runtime/tests/Integration/IsolatedRuntimeLifecycleWorker.php`
- `packages/core/plugin-runtime/tests/Integration/IsolatedLifecycleMySqlTarget.php`
- `packages/core/plugin-runtime/tests/Integration/DatabaseActivationSnapshotRepositoryMySqlTest.php` (`setUp()`, `tearDown()`, and the class header)
- `packages/core/plugin-runtime/phpunit.mysql.xml`
- `packages/core/plugin-runtime/phpunit.lifecycle-mysql.xml`

Production comparison sources:

- `packages/core/plugin-runtime/src/Operations/DatabaseRuntimeLifecycleWriter.php`
- `packages/core/plugin-runtime/src/Operations/PersistentRuntimeLeaseManager.php`
- `packages/core/plugin-runtime/src/Repositories/DatabaseRuntimeOperationAdmission.php`
- `packages/core/plugin-runtime/src/Support/RuntimeLifecycleAuditTable.php`
- `packages/core/audit-logs/src/Services/DatabaseAuditLogger.php` (lines 1–190)
- `packages/core/plugin-runtime/database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php` (grep-level plus seed section)
- `packages/core/plugin-runtime/database/migrations/2026_12_02_010000_create_master_core_plugin_runtime_audit_events_table.php`
- `config/database.php` (`plugin_runtime` connection block)
- `.env` (key names only; no values read or reported)

Documents:

- `project-management/reports/Part-17-1-Focused-Test-Verification-Report.md`
- `docs/architecture/phase17-2-audit-connection-transaction-contract-review.md` (test-coverage section, acceptance steps)
- `docs/architecture/phase17-2-audit-connection-owner-decision-package.md` (excerpts)

## 3. Four-test correctness matrix (lease tests)

All four tests call the real `PersistentRuntimeLeaseManager` on the `plugin_runtime` connection. They use one session, so none of them exercises concurrency.

| # | Test | Production path exercised | What the assertions prove | False-positive or gap risk | Verdict |
|---|---|---|---|---|---|
| 1 | `test_mysql_lease_acquisition_fences_and_refuses_occupied_takeover` | `acquire()` with a non-null lease owner returns `lease_reconciliation_required` before any write | Fence 1 on first acquire; operation A fence recorded; second acquire on A and on a different admitted operation B both refused; owner ID unchanged | Refusal reason is the owner check, so the test does not distinguish "occupied" from other owner-related causes. It does not assert that operation B's fencing token stayed NULL or that the fence stayed 1 after refusals. | Sound, with minor gaps |
| 2 | `test_mysql_expired_lease_does_not_authorize_renewal_or_takeover` | `renew()` returns `lease_fence_lost` when `expires_at <= UTC_TIMESTAMP(6)`; `acquire()` still refuses because the owner is set | Expired lease cannot renew; a takeover attempt is refused; owner unchanged | Operation is forced to `running`, so the renew refusal is attributable to expiry. No positive control in this test; the renewal test provides one. Expiry and `updated_at` use DB-side `UTC_TIMESTAMP(6)`, which avoids PHP/DB clock skew. | Sound |
| 3 | `test_mysql_renewal_respects_the_approved_interval_and_keeps_the_same_fence` | `renew()` interval check (`now < updated_at + 30s` → `lease_renewal_too_early`), then success with same fence | Renewal at 29 s refused; at 31 s accepted with same fence; remaining lifetime greater than 40 s | Timing margin is about one second. If more than one second elapses between setting `updated_at` to −29 s and the renew call, the early refusal flips to success and the test fails. This is a flakiness risk, not a false positive. The exact 30 s boundary is not pinned. Owner ID is not asserted after renewal. | Sound, timing-sensitive |
| 4 | `test_mysql_stale_fence_is_rejected_at_the_commit_boundary` | `assertHeldOn()` called inside a live transaction after singleton, lease and operation locks, matching the writer's lock order | Stale token (fence − 1) yields `lease_fence_lost`; the current token passes | This exercises the helper only. The writer's commit-boundary gate (`DatabaseRuntimeLifecycleWriter` line 171) is not executed, and no writer transaction is rolled back, so "stale commit cannot persist" is not proven. The second helper branch (operation fence differs from token while lease matches) is untested. Single session, so no concurrent fence race. | Helper-level only; commit-boundary behavior at writer level is not tested |

Setup and teardown isolation: each test runs the full schema create and drop cycle. Constants `LEASE_OPERATION_A/B` are reused across tests but tables are reset per test, so no test depends on another's state or on execution order. Teardown drops tables in a foreign-key-safe order (activations before releases and operations; node caches before artifact sets; contributions before plugins).

Missing assertions summary: fence unchanged after refused acquires; operation B fencing NULL after refusal; owner unchanged after renewal; the 30 s boundary; the operation-fence mismatch branch; writer-level commit-boundary rejection with rollback; any concurrent-session fence race.

## 4. Worker audit-table compatibility findings

The worker's audit write changed from `master_core_audit_events` to `master_core_plugin_runtime_audit_events`. The table name is now correct, but the schema is not the production contract.

Production contract (`2026_12_02_010000` migration, and `DatabaseAuditLogger::persist()`):

- `id` is `char(26)` primary key with no default. The production logger supplies a ULID.
- `category` (`plugin_runtime`) and `occurred_at` (datetime(6)) are NOT NULL and are populated by the production logger.
- `result`, `outcome`, `event_name`, `actor_type`, `actor_id`, `plugin_id`, `composer_package` and `operation_id` are NOT NULL.
- `reason_code` is required for non-success outcomes, and `release_id`, generations and fencing token are required for success.
- CHECK constraints enforce category, event name set, outcome/result pairing, reason-code shape, generation bounds, and success shape.
- `terminal_success_operation_id` is a stored generated column with a unique index, which enforces at most one success audit per operation.

Test-created table (`IsolatedRuntimeLifecycleMySqlTest::setUp()`):

- `increments('id')` instead of ULID char(26).
- No `category`, `occurred_at`, `reason_code`, CHECK constraints, or `terminal_success_operation_id`.
- The migration `2026_12_02_010000` is never applied by the MySQL suite. The suite applies only the runtime tables migration `2026_11_23` and then creates its own audit table.

Worker and main test: they are compatible with each other, since both use the same simplified shape and column mapping. Both are incompatible with the production schema. Against the real migration, the test double's inserts would fail on the missing `id` and `occurred_at`/`category`, so the suite would error rather than give a false pass. That is a fail-loud defect, but it means the suite's audit path cannot run against the approved schema as written.

Event semantics: the fake forwards `event_name`, `outcome`, `result`, `fence`, generations and metadata in the same shape as the writer emits (`DatabaseRuntimeLifecycleWriter` lines 144–159 and 302–311). The fake does not validate event names, the outcome/result mapping, the metadata allowlist, or actor identity. The production `DatabaseAuditLogger::persist()` does all of these, plus the same-PDO and active-transaction checks (lines 91–104), and the production `recordRuntimeOn` insert path (lines 160–179).

Transaction boundary: the fake checks `$connection->getPdo() === $mutationPdo` and `inTransaction()`, which mirrors the production same-PDO check. The test still proves only that the writer and the double share one transaction. It does not prove the production logger's behavior.

## 5. MySQL target isolation analysis

Traced path (`IsolatedRuntimeLifecycleMySqlTest::setUp()` and the worker's startup):

1. `IsolatedLifecycleMySqlTarget::assertAuthorized()` runs first, before Laravel boots or any connection is resolved. It requires `PLUGIN_RUNTIME_ISOLATED_MYSQL=1` and `PLUGIN_RUNTIME_ISOLATED_MYSQL_ALLOW_DDL=1`.
2. `mode()` now accepts only `oracle_mysql_8_4` (or empty, which defaults to it). The former `mariadb_10_11_16_xampp` mode, which permitted `127.0.0.1:3306`, is removed. Any other value throws.
3. Host must be an IPv4 literal and must not start with `127.` or `0.`. Port must be 1024–65535 and must not be `3306`. This rejects loopback and the XAMPP port regardless of host.
4. Database name must match `^plugin_runtime_disposable_[a-z0-9]{12,32}$` exactly.
5. User must be non-empty and not `root`. A password must be non-empty.
6. Confirmation variables `PLUGIN_RUNTIME_ISOLATED_MYSQL_CONFIRM_DATABASE` and `..._CONFIRM_HOST` must equal the database and host values.
7. `bindGuardedEnvironment()` sets `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, and denied DB_HOST/DB_USERNAME/DB_PASSWORD values before Laravel boots, so the default application connection cannot use project credentials.
8. `configure()` builds the `plugin_runtime` connection only from the isolated variables: `url => null`, `unix_socket => ''`, no `.env` read, and default connection set to sqlite. `DatabaseManager::purge('plugin_runtime')` drops any cached instance.
9. `assertServerIdentity()` then checks the live server: `VERSION()` must match `8.4.<n>` with no `MariaDB` substring, `@@port` must equal the configured port (not 3306), and `DATABASE()` must equal the configured name.
10. `assertFreshSchema()` requires the database identity to match and `SHOW FULL TABLES` to be empty before the migration runs. A `GET_LOCK` on `plugin_runtime_test_<db>` serializes schema work.
11. Teardown reasserts authorization, identity, `DATABASE()`, driver, and that no tables exist outside the 11-name `TABLES` list, then drops only those names. Teardown is skipped if `created` is false, which is deliberate to preserve ambiguous schema for review.

Findings and residual risks (none confirmed as a defect):

- **Confirmation variables are self-referential.** `CONFIRM_DATABASE` and `CONFIRM_HOST` must equal their primary variables. They prove operator double-entry, not independent target verification. The server identity check (step 9) is the only server-side verification.
- **User restriction is weaker in oracle mode.** The `plugin_runtime_test_*` user pattern applies only to the removed MariaDB branch. In oracle mode, any non-root user with a password is accepted. An operator could supply a privileged shared account. Schema operations are still bound to the named database, so this is an operator-discipline risk rather than a code path to other databases.
- **Isolated variables could come from `.env`.** `.env` currently contains only `DB_*` keys. Laravel's loader would expose `.env` values through `getenv()`, and `assertAuthorized()` is re-called in teardown after the app boots. The variables are currently absent from `.env`, so no present risk, but the guard does not verify that the isolated keys came from the process environment.
- **Server identity check is version-based.** A non-MariaDB MySQL 8.4 server on another port or host is accepted if all other checks pass. The port check excludes the known XAMPP endpoint.
- **Teardown assertion does not cover users or grants.** The check is name-scoped and does not verify the database user cannot reach other schemas.
- **No code path found that silently connects to the XAMPP MariaDB instance.** The only path to `127.0.0.1:3306` (the MariaDB mode and the snapshot suite) is closed, and the worker re-runs `assertAuthorized()` before bootstrap.

## 6. Snapshot test fail-closed analysis

`DatabaseActivationSnapshotRepositoryMySqlTest::setUp()` now throws `\LogicException` as its first statement, before `parent::setUp()` and before any `DB::connection()`, `SHOW FULL TABLES`, or migration. Verified by reading the source; no run was performed.

- **No SQL or migration executes before the throw.** Confirmed in the source.
- **`tearDown()` is safe after a failed `setUp()`.** It is gated by `$this->fixtureReady` (false, never set) and `isset($this->packageRoot)` (never set). PHPUnit's exact teardown-after-setup-failure behavior was not run; the statically safe outcome holds either way.
- **Unreachable code follows the throw.** The remaining `setUp()` lines, including `assertDisposableMySqlIdentity()`, are dead code. This is a readability issue only.
- **`phpunit.mysql.xml` still references the class.** Running that configuration produces one error per test by design. It does not produce a pass.
- **Misleading-impression risk: low, but present.** The class name and the retained test bodies (including the `127.0.0.1` and port-3306 assertions) could be read as expected behavior. The retirement comment and the thrown message say explicitly that the suite is retired and never connects. The Part 17.2 review document still describes this class as "addressing snapshot behavior on an opt-in isolated target", which is now out of date and should be corrected in a future documentation task.
- **Retired class still reads `.env`-style settings.** Its body references `env('PLUGIN_RUNTIME_MYSQL_TEST_*')`. Those reads are now unreachable. Note that `env()` can read `.env`, so the retired body was itself a `.env`-dependent path.

## 7. Remaining physical MySQL evidence

Source-level confidence (static reading, no execution):

- Lock order in the writer: singleton, lease, operation, activation, registry, release. Admission locks the singleton first, then the idempotency row. Consistent with the approved contract.
- At most one activation-row write per operation; no write on a no-op; generation incremented once for a real change. Confirmed in writer lines 104–142.
- Same-transaction success audit: the writer calls `recordRuntimeOn` on the mutation connection inside `transaction()`. Confirmed at line 144.
- Commit-boundary fencing gate: `assertHeldOn` at line 171, inside the transaction before commit. Confirmed.
- Lease manager ownership and renewal rules match the SQLite tests and the design text.

Physical MySQL evidence — **all unverified**:

- Singleton-first lock contention: the lock-wait harness has never run; it depends on `performance_schema.data_lock_waits` on MySQL 8.4 and on the holder and worker thread mapping.
- Concurrent activate/deactivate cardinality (one succeeded, one rejected, generation 1 or 2).
- Idempotent replay under contention (one operation row, one success audit, replayed flag).
- Conflicting-fingerprint rejection under contention (`operation_admission_unavailable`).
- Audit atomicity on real MySQL, against the production audit table and production logger. **Not evidenced, and currently not testable as written** (Section 4).
- Audit failure rollback of activation and generation.
- Lease fencing under concurrent sessions (not covered by any test).
- All four lease tests (Section 3): none has been executed.
- Writer commit-boundary rejection with rollback (not covered).
- Transaction isolation levels and phantom/gap behavior under InnoDB (not explicitly tested).
- Engine and schema verification in `information_schema` (required by the Part 17.2 review, step 1, not implemented).
- The production `DatabaseAuditLogger` on the `plugin_runtime` connection with the real audit migration applied to the same schema (required by the Part 17.2 review, step 2, not implemented).

## 8. Confirmed defects and risks

**Confirmed material correctness issue (blocks audit evidence):**

1. **Audit schema divergence.** The MySQL suite never applies migration `2026_12_02_010000` and creates a non-production audit table. Its success-path double omits `id`, `category` and `occurred_at`, which the real table requires. The production `DatabaseAuditLogger` is replaced by a test double in both the main test and the worker. The `terminal_success_operation_id` uniqueness and the CHECK constraints are never exercised. The audit-atomicity tests therefore do not verify the approved P-05 contract.

**Confirmed test-quality gaps (not defects in production):**

2. Lease test 3 has a roughly one-second timing margin (flakiness risk).
3. Lease test 4 tests the helper, not the writer's commit-boundary gate.
4. The lease tests are single-session. No concurrent fencing evidence exists.
5. `runConcurrent()` requires `performance_schema` access, which is an unstated prerequisite.
6. Mockery expectations are created in `setUp()` but no explicit `\Mockery::close()` appears in `tearDown()`. Whether Laravel's base test case closes them was not verified.

**Production observations (not changed; for owner awareness only):**

7. `DatabaseRuntimeLifecycleWriter::execute()` releases the lease outside the transaction after a successful commit (line 195). If release throws, the caller receives a failure after the state change has committed. The success path has no separate committed-evidence return for that case. This is a production semantics question, not a test defect, and is not covered by any test.
8. `DatabaseRuntimeOperationAdmission` returns `unavailable` for a generation mismatch at admission, so concurrent stale requests are rejected at admission rather than in the writer. The MySQL test's "rejected" set accepts this, which is correct for the current design.

**Isolation risks (no confirmed defect):**

9. Confirmation variables are self-referential (Section 5).
10. Oracle mode does not restrict the database user to a pattern.
11. Isolated variables are not verified to come from the process environment rather than `.env`.

## 9. Exact prerequisites for a future authorized MySQL test run

No authorization is granted by this audit. Before any MySQL run, all of the following must be satisfied and independently recorded:

1. **Separate written owner authorization** naming one disposable target, its endpoint, database name, and user, and stating that the existing XAMPP MariaDB is excluded.
2. **Target verification by the owner, outside the test process**, showing: Oracle MySQL 8.4.x, InnoDB, `performance_schema` enabled, an endpoint that is not `127.0.0.1:3306` or any XAMPP endpoint, a database that does not yet exist or is verified empty, and a user with no privileges outside that database.
3. **Backup and recovery plan** for the disposable target.
4. **Audit fixture correction (test-only):** apply the real `2026_12_02_010000` audit migration in the MySQL suite, and bind the production `DatabaseAuditLogger` as the `ConnectionAwareAuditLogger` for the `plugin_runtime` connection. Update the worker to the same binding. Remove the simplified test-created audit table. This is the single blocking correction.
5. **Information-schema verification** of engine, schema and tables, per the Part 17.2 review step 1, added to the fixture.
6. **Lock-wait prerequisites:** the holder account must have `SELECT` on `performance_schema`, and the test must record the thread-ID mapping.
7. **Lease test timing:** widen the renewal margin (for example, 25 s and 35 s) or inject a clock, and add the 30 s boundary assertion.
8. **Writer commit-boundary test:** add a writer-level test that forces a stale fence before commit and verifies rollback of all state and audit.
9. **Process-environment-only isolated variables:** read the `PLUGIN_RUNTIME_ISOLATED_*` keys from the process environment before Laravel bootstrap, and fail if they are absent from `$_SERVER` or present in `.env`.
10. **Operator reporting:** record connection IDs, server version, `DATABASE()`, and the exact commands, without secrets.
11. **Run only `phpunit.lifecycle-mysql.xml`** with the isolated variables supplied by the process environment. `phpunit.mysql.xml` must not be used because it still references the retired snapshot class.
12. **Independent re-audit** of the corrected fixture before the run.

## 10. Operational safety declaration

This audit was read-only. I read the files listed in Section 2. I read `.env` for key names only; no values were printed or recorded. I did not run tests, connect to any database, execute SQL, migrations, DDL or DML, run Composer, modify Vendor, modify source, tests, configuration or documentation (other than creating this single authorized report), change `.env` or environment configuration, create or provision databases or users, change MySQL target restrictions, touch Trust Set, signing keys, deployment caches or plugin eligibility, activate or execute plugins, or mutate Git. No file, directory, fixture or process was deleted.

Preserved status:

- Part 17.0: bounded PASS.
- Part 17.1: PASS WITH LIMITATIONS.
- Part 17.2: PAUSED.
- Part 17.3 trusted-cache acceptance: OPEN.
- P-04: NO-GO.
- Plugin activation: DISABLED.
- Plugin execution: DISABLED.

This audit does not authorize database provisioning, migration execution, Composer or Vendor synchronization, activation, execution, or MySQL integration acceptance.

**Recommended next single task:** Correct the MySQL audit fixture to the production audit contract (Section 9, item 4), as a test-only change, and then re-run this read-only audit before any authorized MySQL execution.
