# Part 17.2 — Disposable MySQL Test Target Readiness Preflight

**Date:** 2026-12-02
**Method:** Read-only inspection of current source, PHPUnit configuration, environment-variable presence (names only), `.env` key names (no values), and existing documentation. **No database connection, query, DDL/DML, migration, PHPUnit run, Composer command, account change, or provisioning was performed.** Any target that could only be verified by connecting is classified NOT VERIFIED.
**Related reports:** `Part-17-2-MySQL-Integration-Test-Code-Audit.md` (BLOCKED, scoped to audit evidence); `Part-17-2-MySQL-Audit-Fixture-Correction-Report.md` (PASS WITH LIMITATIONS; nothing executed).

## 1. Executive verdict

**NOT READY.**

No explicitly authorized, disposable Oracle MySQL 8.4 target is documented. The restricted "dedicated Integration Test account" that the owner reports is documented against the **MariaDB 10.11.16 XAMPP instance**, which the task and the integration contract both prohibit as a test target. The only Oracle candidate found in documentation is a `MySQL84` Windows service whose database inventory, disposable status, and authorization are undocumented, and it listens on loopback, which the current isolation guard rejects.

This is not classified BLOCKED: no confirmed isolation or security defect was found. The current guard is internally consistent (Section 5). Missing items are configuration, authorization, and target-identity evidence. Nothing in this report authorizes a connection, provisioning, migration, or test execution.

## 2. Existing target evidence

| Candidate | Documented evidence | Evidence class | Status |
|---|---|---|---|
| XAMPP MariaDB 10.11.16 at `127.0.0.1:3306` | Owner-designated local target (`Stage-17-Part-17-3D-Local-Read-only-Preflight.md` line 30, 103). Accepted "for local development" (`docs/reports/database-compatibility-report.md` line 16). Used by the historical MariaDB lock observer (`phase17-runtime-ddl-contract-proposal.md` line 152). | Found in documentation; owner-supplied identity, not independently queried | **Prohibited** as a test target by the task and by the current guard |
| `MySQL84` Windows service (Oracle 8.x) | "Separately installed… not stopped, reconfigured, or used" (`database-compatibility-report.md` line 16; `remaining-owner-decisions.md` line 22). Health audit records a `mysqld` listener on port **3307** (`Stage-17-Local-Development-Environment-Health-Audit.md` lines 39, 94). | Found in documentation; listener historical; not verified now | **Not an authorized target.** No disposable database is designated; version and inventory not verified; loopback listener rejected by the guard |
| Dedicated Oracle "disposable" database and account (`PLUGIN_RUNTIME_ISOLATED_MYSQL_*`) | `phase17-2-database-acceptance-evidence-review.md` line 63 describes preparing one as a **plan** ("This paragraph is a plan, not authority to create or alter it"). `phase17-runtime-ddl-contract-proposal.md` RDDL-09: exact MySQL 8.4.13 results "are absent." | Planned only | **Not documented as created** |
| Any documented, separately authorized disposable target | None found. Searches for authorization language returned only planning and deferral text (OR-08, OR-09, OR-10 deferred 2026-12-01). | Not found | **Absent** |

Do not infer a target from the presence of a name, port, or planning paragraph. No candidate in the table is verified as existing, disposable, or authorized.

## 3. Restricted account evidence (no secrets)

- **Documented:** a "dedicated Integration Test account" exists on MariaDB 10.11.16 (`phase17-consolidated-owner-decision-register.md` section 19.13; `phase17-runtime-ddl-contract-proposal.md` line 152). The lock observer failed for this account with SQLSTATE `42000`, error 1227 (PROCESS required).
- **Owner direction (recorded):** global `PROCESS` must not be requested or granted. The account's full privilege set is not documented.
- **Target association:** the observer ran against MariaDB 10.11.16, which the project identifies as the XAMPP instance on port 3306. This association is documented, not verified.
- **Current environment:** no `PLUGIN_RUNTIME_ISOLATED_*` variables are set in this process. `.env` contains only `DB_*` key names (`DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). Values were not read or reported.
- **Conclusion:** the restricted account is documented against the prohibited target. It cannot satisfy the Oracle 8.4 isolation contract, and it is not a disposable-target authorization. It was not used, and this preflight did not verify whether it exists now.

## 4. MySQL version qualification status

| Requirement | Source | Status |
|---|---|---|
| Oracle MySQL Community Server **8.4.13** exact evidence | OR-08, `phase17-runtime-ddl-contract-proposal.md` RDDL-09 | **NOT VERIFIED.** No 8.4.13 target evidence is recorded. |
| MariaDB cannot substitute for the Oracle DDL matrix | OR-08 owner disposition; `phase17-2-database-acceptance-evidence-review.md` | Confirmed by documentation |
| Guard accepts any `8.4.<n>` (`IsolatedLifecycleMySqlTarget::assertServerIdentity`, line 27) | Source | **Gap.** The guard does not pin the patch version the owner requires. Tightening to `8.4.13` is a test-only change that needs owner direction. |
| Guard rejects `MariaDB` in the version string | Source | Verified in source |

## 5. Host and port isolation assessment

Source-verified rules in `IsolatedLifecycleMySqlTarget::assertAuthorized()` (oracle mode, the only accepted mode):

- Host must be an IPv4 literal and must not start with `127.` or `0.` (loopback and unspecified rejected).
- Port must be 1024–65535 and must not equal `3306`.
- `PLUGIN_RUNTIME_ISOLATED_MYSQL_CONFIRM_HOST` must equal the host.
- The MariaDB mode, which allowed `127.0.0.1:3306`, was removed in the earlier correction and has no accepted value.

Assessment:

- **Port 3306 (XAMPP MariaDB):** excluded by the port rule and by the removed mode. Verified in source.
- **Port 3307 (`MySQL84` listener, historical):** the guard would accept a non-loopback IPv4 address on that port, but the historical listener is on loopback. The guard rejects `127.x`, so the only documented Oracle candidate cannot currently be targeted without a policy change. That change would need owner approval; it must not be made to force a run.
- **`.env` fallback:** `config/database.php` builds the `plugin_runtime` connection from `DB_*` values, but the test configures `plugin_runtime` only from isolated variables and denies `DB_*` before bootstrap. Verified in source.
- **Known remaining risk:** the isolated variables are not verified to originate from the process environment rather than `.env`. Currently `.env` contains no such keys (names only), so there is no present exposure.

## 6. Disposable database naming and confirmation requirements

Source-verified requirements:

- Database name must match `^plugin_runtime_disposable_[a-z0-9]{12,32}$`.
- `PLUGIN_RUNTIME_ISOLATED_MYSQL_CONFIRM_DATABASE` must equal the database name.
- `PLUGIN_RUNTIME_ISOLATED_MYSQL_CONFIRM_HOST` must equal the host.
- `PLUGIN_RUNTIME_ISOLATED_MYSQL=1` and `PLUGIN_RUNTIME_ISOLATED_MYSQL_ALLOW_DDL=1` are both required.
- The user must be non-empty and not `root`, and a password must be non-empty.

Gaps:

- Confirmation variables are self-referential (double entry), not independent verification. The server identity check is the only server-side control.
- Oracle mode does not restrict the user name to a pattern. The MariaDB branch did, but it is removed. An operator could supply a broader shared account. Recommendation: require a dedicated, pattern-matched test user for the future run, by owner direction.
- The server identity check verifies `VERSION()`, `@@port`, and `DATABASE()` only. It does not verify grants, `sql_mode`, storage engine defaults, or whether the database is shared with other applications.

## 7. Required privilege boundary

Derived from source (migrations, fixture, teardown) and the test flow. Not verified against any server.

| Scope | Privileges required | Basis |
|---|---|---|
| The named disposable database only | `CREATE`, `ALTER`, `DROP`, `INDEX`, `REFERENCES`, `SELECT`, `INSERT`, `UPDATE`, `DELETE` | Runtime migrations create tables, foreign keys, and CHECK constraints (`ALTER TABLE ... ADD CONSTRAINT CHECK`); tests insert, update, and delete; teardown uses `DROP` |
| Metadata reads | `SHOW FULL TABLES`, `information_schema` reads for the same database | `assertFreshSchema()`, teardown |
| `GET_LOCK` / `RELEASE_LOCK` | None beyond normal session use | Schema serialization |
| `performance_schema` (lock-wait observer) | **Unverified.** `SELECT` on `performance_schema` tables is needed. Whether MySQL 8.4 requires `PROCESS` for the observed fields was not verified, and the MariaDB observer failed on `PROCESS`. | `IsolatedRuntimeLifecycleMySqlTest::assertWorkersWaitingOnSingleton` |
| Global `PROCESS`, `SUPER`, `FILE`, global `GRANT OPTION`, other schemas | **Prohibited** | Owner decisions OR-08/09/10; task restrictions |

Unresolved risk: if the MySQL 8.4 observer needs `PROCESS`, the four concurrency scenarios cannot run under the owner's restriction, and an alternative observation method must be separately approved. Not verified.

## 8. Production migration and logger fixture status

Verified from current source (read only; files were not modified in this task):

- Production migration `2026_12_02_010000_create_master_core_plugin_runtime_audit_events_table.php` exists, and the integration test invokes it after the identity and fresh-schema checks.
- `DatabaseAuditLogger` (`MasterCore\AuditLogs\Services`) is bound in the main test and the worker through `IsolatedRuntimeAuditFixture::productionLogger()`.
- The simplified audit table and the anonymous audit double are gone from the Integration folder.
- Authenticated identity is supplied through Laravel's `Request`, which the production logger requires for `web_user` actors.
- `IsolatedLifecycleMySqlTarget` contains no MariaDB mode and no XAMPP port acceptance.
- `phpunit.mysql.xml` still references the retired `DatabaseActivationSnapshotRepositoryMySqlTest.php`, which fails closed in `setUp()` by design. Running that configuration produces errors, not passes.
- `phpunit.lifecycle-mysql.xml` references `IsolatedRuntimeLifecycleMySqlTest.php` and sets `PLUGIN_RUNTIME_TEST_SOURCE=workspace` only.

Not verified: that the production migration and logger work together on a real MySQL server. This is the blocking audit evidence.

## 9. Remaining prerequisites for a future integration run

1. **Documented owner authorization** naming one disposable Oracle MySQL 8.4 target: endpoint, database name, user, and the statement that the XAMPP MariaDB (port 3306) and the MariaDB restricted account are excluded.
2. **Target existence and identity** verified by the owner outside the test process: Oracle MySQL 8.4.13 (or owner-approved patch), InnoDB, `sql_mode`, `performance_schema` enabled, and a database that does not yet exist or is verified empty.
3. **Target location policy**: the only documented Oracle listener is on loopback. The owner must either provide a non-loopback IPv4 endpoint for it or explicitly approve a guard change. Neither is authorized by this report.
4. **Version pin decision**: either tighten the guard to `8.4.13`, or accept the owner's `8.4.x` policy in writing.
5. **Dedicated test user** with the privilege boundary in Section 7, no global privileges, and a name pattern decided by the owner.
6. **Lock-observer decision**: verify the performance-schema observer works without `PROCESS`, or obtain a separately approved alternative. The four concurrency scenarios stay BLOCKED until this is resolved.
7. **Backup and recovery plan** for the disposable target, owner-approved.
8. **Retire or rewire `phpunit.mysql.xml`** so it does not reference the fail-closed snapshot suite. This is a documentation and configuration task for a later authorized change.
9. **Independent re-audit** of the target evidence and the guard before any connection.

## 10. Exact actions that require separate owner authorization

- Any database connection, including read-only identity checks, to any MySQL, MariaDB, or XAMPP instance.
- Creating, altering, or dropping any database or account, or changing grants.
- Starting, stopping, or reconfiguring the `MySQL84` service or any XAMPP service.
- Running migrations, DDL, DML, or the integration suite.
- Changing the isolation guard (port, host, version pin, user pattern).
- Requesting or granting `PROCESS`, `SUPER`, `FILE`, or any global privilege.
- Installing Oracle MySQL or provisioning a disposable target.

## 11. Operational safety declaration

- No database, MySQL, MariaDB, or SQLite connection was made. No SQL, DDL, or DML was executed. No database, user, or grant was created, modified, or dropped.
- No migration, PHPUnit run, integration test, or Composer command was executed. Vendor was not modified.
- No production source, test code, configuration, `.env`, environment variable, XAMPP, Apache, PHP, or MariaDB setting was changed. No secret, password, token, or connection string was printed or recorded. `.env` was read for key names only.
- No Oracle MySQL installation, service change, or provisioning occurred.
- No Trust Set, signing key, release pointer, deployment configuration, or cache changed. No plugin was activated or executed.
- No Git mutation occurred. No file, directory, fixture, or process was deleted.
- Preserved status: Part 17.0 bounded PASS; Part 17.1 PASS WITH LIMITATIONS; Part 17.2 PAUSED; Part 17.3 trusted-cache acceptance OPEN; P-04 NO-GO; plugin activation DISABLED; plugin execution DISABLED.

**Evidence classes used above:**

- **Verified from current source:** Section 5 guard rules, Section 6 naming and confirmation rules, Section 7 derived privilege requirements, Section 8 fixture status, and the absence of any `PLUGIN_RUNTIME_ISOLATED_*` variable in this process.
- **Found in existing configuration or documentation:** the XAMPP MariaDB target, the restricted MariaDB account, the `MySQL84` service and port 3307 listener, the OR-08/09/10 deferrals, and the 8.4.13 requirement.
- **Reported historically but not independently verified:** the MariaDB lock-observer failure, the `mysqld` listeners, and the MySQL84 listener.
- **Not verified because database access was prohibited:** the existence and identity of any target, the restricted account's current existence and privileges, the MySQL version, grants, `performance_schema` behavior under the restricted account, and whether any target is empty or disposable.
