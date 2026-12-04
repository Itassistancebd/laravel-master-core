# Part 17.3D — Local Read-only Preflight

**Date:** 2026-11-28  
**Verdict:** **PARTIAL — ADDITIONAL EVIDENCE REQUIRED**  
**Migration execution:** **NOT AUTHORIZED**

## 1. Executive summary

This preflight inspected the local project/runtime metadata, publication migration source, existing Runtime migration source, publication persistence and audit source contracts, prior Part 17.3B/3C/3D evidence, and installed-vs-workspace Runtime files. It did not connect to any database, read `.env` or other secret files, load or execute a migration, run a database-backed test, or modify existing project files.

PHP CLI is **8.4.27** and `composer.lock` records Laravel Framework **12.71.0**. The owner-designated local database is XAMPP MariaDB **10.11.16**, port **3306**, as stated in this authorization. This was not independently verified by a connection. It is not Oracle MySQL 8.4.13 and is outside the exact P-07 accepted matrix.

Static source review confirms the Part 17.3C migration names the explicit `plugin_runtime` connection and creates only the two OD-05 publication tables. It does not statically establish that the ten existing tables are currently present in the local database. The publication repository and audit recorder use the named connection and one caller-owned transaction; prior isolated SQLite fixtures test the same-PDO and rollback contract. The local physical schema and PDO relationship remain unverified.

Backup integrity, restore rehearsal, live schema baseline, database grants, and operational window/operator remain **NOT VERIFIED**. Workspace/installed package parity is **BLOCKED**: workspace has 107 package files / 70 `src` files and installed v0.1.0 has 76 package files / 47 `src` files. Publication workflow source and the new migration are absent from installed package source. Provider Guard hashes match exactly.

## 2. Authorization scope

The owner authorized a local XAMPP, read-only Part 17.3D evidence preflight only. Migration execution, any database connection, reading `.env`/secrets, backup/restore, migration-backed tests, package synchronization, Composer/Vendor changes, application changes, Git mutations, and later implementation phases remain **NOT AUTHORIZED**. P-04 remains NO-GO; P-05/P-06 remain pending; P-07 retains its exact accepted Oracle MySQL matrix. Plugin installation approval, activation, and execution remain blocked/disabled.

The requested report file did not exist before creation. No other report, progress register, source, configuration, migration, test, or package file was changed.

## 3. Local environment identity

| Finding | Status | Evidence and limit |
|---|---|---|
| Project root | **VERIFIED** | Current working directory: `C:\newserver\xampp2\htdocs\Laravel Master Core`. |
| PHP CLI | **VERIFIED** | `C:\newserver\xampp2\php\php.exe -v` reported PHP 8.4.27 CLI, x64, built with Visual C++ 2022. No database connection was opened. |
| Laravel version | **VERIFIED** | Read-only `composer.lock` inspection reports `laravel/framework` `v12.71.0`; no Composer command ran. |
| Local database system | **PARTIALLY VERIFIED** | This authorization identifies the local target as XAMPP MariaDB 10.11.16 on port 3306. No database client, network request, PDO, or service query was used, so product/version/listener identity was not independently confirmed. |
| Repository default database configuration | **PARTIALLY VERIFIED** | `config/database.php:20` defaults `DB_CONNECTION` to `sqlite`. The MySQL connection defaults to host `127.0.0.1`, port `3306`, database `laravel` at lines 47–54. These are config defaults, not effective local settings. |
| `plugin_runtime` connection | **PARTIALLY VERIFIED** | `config/database.php:67–82` explicitly sets driver `mysql`, host from `DB_HOST`, port from `DB_PORT` (default `3306`), database from `DB_DATABASE`, and credentials from environment references. Effective values were not read; `.env` was not accessed. `DB_URL` may also supply connection details. |
| P-07 relationship | **VERIFIED from owner decision scope; local target NOT QUALIFIED** | The approved matrix is Oracle MySQL Community Server 8.4.13, Laravel 12.x, PHP 8.3.37/8.4.28/8.5.12, with 24/24 probes. Local MariaDB 10.11.16 is not interchangeable and does not inherit P-07 qualification. Owner register: `docs/architecture/phase17-consolidated-owner-decision-register.md:161–165, 240–245`. |

## 4. Migration static inspection

Inspected `packages/core/plugin-runtime/database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php` as text only. It was not included, required, instantiated, dynamically loaded, linted, or executed during this preflight.

| Check | Status | Source evidence |
|---|---|---|
| Explicit connection | **VERIFIED statically** | Connection constant `plugin_runtime` and migration connection property: lines 10, 24–25; `Schema::connection(...)`: line 29; rollback also uses that name at lines 118–119. |
| Exactly two new table declarations | **VERIFIED statically** | Only `master_core_plugin_publication_submissions` and `master_core_plugin_publication_decisions` are named at lines 12–14 and created at lines 34 and 71. No existing Runtime table is altered by this migration source. |
| Submission binding fields | **VERIFIED statically** | Submission ID/request ID, plugin ID, package identity/version, content/manifest/binding digests, active binding digest, publisher/key IDs, state/evidence snapshots, row version, actor/reviewer and timestamps: lines 37–64. |
| Submission indexes/uniqueness | **VERIFIED statically** | Unique request ID and nullable unique active binding digest at lines 38 and 45; plugin/version/hash, state/time, and publisher/state indexes at lines 66–68. |
| Decision history fields and constraints | **VERIFIED statically** | Decision ID, unique request, submission ID, revision, action/from/to states, exact package binding, publisher/key, actor, reason/evidence, timestamp: lines 74–97. Restrictive FK and decision-history indexes: lines 98–105. |
| State/digest/reason constraints | **VERIFIED statically** | Explicit MySQL `CHECK ... ENFORCED` statements constrain digest formats, allowed states/actions/transitions, active binding state, publisher/key pairing, positive revision, and rejection/revocation reason: lines 149–162. Server-level enforcement is **NOT VERIFIED**. |
| Fail-closed rollback | **VERIFIED statically** | `down()` refuses partial schema, missing audit table, publication audit events, or publication rows before dropping decisions then submissions: lines 116–146. Empty check/drop race and MySQL DDL partial-progress limitations remain as documented in the existing source review. |
| OD-05/OD-09 scope | **PARTIALLY VERIFIED** | Static source matches the two-table additive scope and empty-only rollback policy. It does not prove target schema state, server behavior, privileges, or execution readiness. The approved policy is recorded at `docs/architecture/phase17-consolidated-owner-decision-register.md:212–245`. |

Prior Part 17.3C static review reports **5 tests / 83 assertions / 0 failures**, source-only, with no migration execution (`project-management/reports/Stage-17-Part-17-3C-Publication-Governance-Migration-Source-Review.md:121`). Those tests were not rerun here.

## 5. Existing Runtime table preservation assessment

The existing Runtime migration declares the expected ten names in its static list at `packages/core/plugin-runtime/database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php:10–21`; its create declarations are at lines 25, 37, 44, 64, 74, 88, 101, 121, 138, and 154. The Part 17.3C source test also previously checked the ten-name list as text (`packages/core/plugin-runtime/tests/Unit/PublicationMigrationSourceTest.php:119` and prior report lines 107–121).

**Current local database state: NOT VERIFIED.** Neither the migration source nor a static test establishes that those ten tables currently exist in the XAMPP database, that their definitions match the source, or that either publication table is absent. Database inspection is expressly prohibited by this authorization.

## 6. OD-06 same-connection evidence assessment

### What source proves

- `DatabasePublicationRepository` starts a transaction on its resolved connection and performs submission/decision writes inside it (`packages/core/plugin-runtime/src/Repositories/DatabasePublicationRepository.php:39–94, 133–212`). Its connection resolver explicitly requests `plugin_runtime`, rejects invalid/unavailable configuration, and has no default fallback (`.../DatabasePublicationRepository.php:279–299`).
- `ConnectionBoundPublicationAuditRecorder` requires the `plugin_runtime` named connection, the exact authoritative connection object, and an active transaction before calling `recordOn` (`packages/core/plugin-runtime/src/Publication/ConnectionBoundPublicationAuditRecorder.php:12–34`).
- `DatabaseAuditLogger::record()` preserves the ordinary default-connection behavior for existing consumers, while `recordOn(Connection, ...)` passes the supplied connection to persistence (`packages/core/audit-logs/src/Services/DatabaseAuditLogger.php:19–27, 30–35, 90`).
- The configuration declares `plugin_runtime` as a named MySQL connection (`config/database.php:67–82`). This establishes intended connection selection, not the effective resolved endpoint or physical schema.

### What existing fixtures prove

Prior Part 17.3B tests explicitly configure an independent in-memory SQLite connection, build fixture tables, assert the same PDO object, test audit insert failure rollback, and reject a different/default connection (`packages/core/plugin-runtime/tests/Feature/DatabasePublicationRepositoryTest.php:37–55, 75–92, 185–237`). The prior report records **68 tests / 531 assertions / 0 failures / 5 platform skips**, including these isolated connection/transaction contracts (`project-management/reports/Stage-17-Part-17-3B-Publication-Governance-Source-Implementation.md:60, 114`). These fixture results are source-level contract evidence only.

### What remains unverified

**BLOCKED / NOT VERIFIED:** Whether the actual local `master_core_audit_events` table and publication tables resolve through `plugin_runtime` to the same physical MariaDB schema and exact PDO transaction. No database was queried; no live local or deployment-level OD-06 claim is made. OD-06 requires this proof and says to stop if it cannot be established (`docs/architecture/phase17-consolidated-owner-decision-register.md:218–222, 245`).

## 7. Backup and recovery evidence

**NOT VERIFIED.** The existing readiness report explicitly marks exact target identity, backup, restore rehearsal, schema baseline, database privilege boundary, and named operational/quiescence requirements as NOT VERIFIED (`project-management/reports/Stage-17-Part-17-3D-Migration-Execution-Readiness-and-Recovery-Plan.md:39–46`). It records no live evidence for backup state or restore viability at lines 97–99. This preflight did not search secret locations or create/inspect backups, restore data, or rehearse recovery. The rollback guard and forward-recovery constraints remain as described at migration lines 112–146 and readiness report lines 85–92.

## 8. Workspace vs installed Runtime parity

Read-only comparison of package files and installed metadata:

| Measure | Workspace | Installed package |
|---|---:|---:|
| Package files | 107 | 76 |
| `src` files | 70 | 47 |
| Package identity/version | `itassistance-bd/laravel-master-core-plugin-runtime` 0.1.0 (`packages/core/plugin-runtime/composer.json`) | Same package, version 0.1.0 (`vendor/composer/installed.json`) |
| Package `composer.json` | SHA-256 contents equal | SHA-256 contents equal |
| `routes/api.php` | Present | Present; byte-identical |
| Provider Guard | Present | Present; both SHA-256 `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982` |
| `PluginRuntimeServiceProvider.php` | Present | Present; differs |
| `DataOnlyPluginInstaller.php` | Present | Present; differs |
| Publication migration | Present | Missing |
| Publication hasher/workflow/repository | Present | Missing |

Installed `src` lacks the publication contracts (`PublicationAuditRecorder`, `PublicationAuthorizer`, `PublicationRepository`), publication exceptions/services, `CanonicalPackageContentHasher`, and `DatabasePublicationRepository`. The current route files match, but there are no publication workflow routes in either route file. The package identity matches while current implementation parity does not.

**Runtime synchronization remains REQUIRED for installed-package use and is NOT AUTHORIZED here.** No package file was copied or modified. The local package manifests require PHP `^8.2` and Laravel `^12.0`; the corresponding workspace and installed package manifests are equal. This is not proof that all runtime code dependencies are installed/autoloadable from the current installed snapshot.

## 9. Verified findings

1. Project root and local CLI PHP/Laravel metadata are identified from the live working directory, PHP executable, and lockfile.
2. The owner-designated database target is MariaDB 10.11.16 on port 3306; that identity is owner-supplied and was not independently queried.
3. The repository default may be SQLite, while Runtime is explicitly configured as named MySQL `plugin_runtime`; effective host/database values remain unknown without forbidden environment-secret inspection.
4. The migration source is additive for exactly two named publication tables and pins its schema/rollback operations to `plugin_runtime`.
5. The existing Runtime migration source still declares the ten expected tables; their live presence/definitions are unknown.
6. Source and prior isolated fixture evidence establish the intended same-connection transaction contract, not local physical-schema co-location.
7. Workspace and installed package source are not at publication-governance parity; Provider Guard bytes are equal.
8. No product source, configuration, migration, test, Composer file, or Vendor file was changed.

## 10. Unverified findings

- Effective `DB_CONNECTION`, `DB_URL`, host, port override, database name, and resolved `plugin_runtime` target; `.env` and secrets were not read.
- Independent confirmation that a listener at the supplied endpoint is MariaDB 10.11.16.
- Current local presence/definition of the ten Runtime tables, Audit Logs table, or either publication table.
- Local same physical schema/PDO for publication state and audit events.
- Backup recency, integrity, scope, storage protection, and successful isolated restore rehearsal.
- Actual deployment DB grants preventing mutation/deletion of decision history.
- MySQL 8.4.13 execution/qualification of this migration. Local MariaDB is not accepted as a substitute.
- Installed package parity for publication source and any end-to-end publication API/UI behavior.

## 11. Blockers

1. **Database and migration:** database access and migration execution are prohibited; live schema baseline and duplicate/conflict checks cannot be made.
2. **Engine qualification:** local MariaDB 10.11.16 is outside P-07. An Oracle MySQL 8.4.13 target and approved evidence plan are still required for OD-09 qualification.
3. **OD-06:** local/deployment same-schema and same-PDO proof cannot be established from source/SQLite fixtures alone.
4. **Backup/recovery:** no backup/restore evidence is recorded; no such operation is authorized here.
5. **Package parity:** publication source files and the migration are missing from installed package; synchronization is expressly prohibited in this authorization.
6. **Operations:** named operator, maintenance window, writer quiescence, grant plan, abort criteria, and forward-recovery plan remain outstanding.

## 12. Part 17.3D readiness verdict

**PARTIAL — ADDITIONAL EVIDENCE REQUIRED.** Source-level checks and existing test-fixture evidence are available, but the local live schema, target identity, OD-06 deployment condition, backup/restore, grants, and execution prerequisites are not. The owner-specified local MariaDB version does not meet the exact Oracle MySQL P-07/OD-09 qualification. This verdict is not permission to execute the migration.

## 13. Recommended next owner decision

Identify whether the eventual migration qualification target is an Oracle MySQL Community Server **8.4.13** environment within the exact P-07 matrix. If yes, issue a separate narrowly scoped authorization naming that environment and permitting only the minimum read-only target/version/schema and OD-06 verification needed there. Separately provide/authorize backup integrity and isolated restore-rehearsal evidence, DB grants review, operator/window/quiescence and forward-recovery planning. Only after those prerequisites are evidenced should the owner decide on a distinct, exact Part 17.3E migration-execution authorization.

Do not authorize migration execution against local MariaDB by treating it as P-07 qualified. Runtime package synchronization also remains a separate authorization. P-04 remains NO-GO; P-05/P-06 remain pending; P-07 remains limited to the accepted Oracle MySQL matrix.

## Checks not performed and safety record

- No database connection of any kind, PDO attempt, MySQL CLI request, Laravel DB command, schema query, or test database connection.
- No `.env`, credential, secret, private key, or password file was read.
- No migration load/execute, migration-backed test, backup, restore, or recovery rehearsal.
- No Composer operation, package/Vendor synchronization, or Vendor edit.
- No product code, application configuration, migration, test, progress register, or prior report edit.
- No Git status/mutation, staging, commit, push, merge, reset, cleanup, or destructive filesystem operation.
- No existing project changes were overwritten, deleted, cleaned, or reorganized.
