# Database Compatibility Report

**Local development status: VERIFIED on the owner-approved XAMPP2 MariaDB instance.**
**Oracle MySQL 8+ production qualification: NOT TESTED; P-07 remains PENDING OWNER DECISION.**

## Confirmed local environment

- XAMPP path: `C:\newserver\xampp2`.
- Engine: MariaDB 10.11.16.
- Host and port: `127.0.0.1:3306`.
- Database/data directory: `C:\newserver\xampp2\mysql\data`.
- phpMyAdmin authentication configuration: `root`, empty password, `AllowNoPassword=true`.
- Live authentication: XAMPP's `mysql.exe --no-defaults` connected over TCP as `root@localhost` without a password. The server reported MariaDB 10.11.16, port 3306, and the XAMPP2 data directory. This confirms the listener is the selected XAMPP database, not the separately installed MySQL service.
- Grants inspection confirmed the local root account can create the dedicated project databases.

The separately installed `MySQL84` Windows service was not stopped, reconfigured, or used. XAMPP's MariaDB 10.11.16 is accepted for local development by the owner. Oracle MySQL 8+ remains a separate production compatibility target; MariaDB evidence does not satisfy that target.

## Database inventory and configuration

Before creating databases, `SHOW DATABASES` and an exact `INFORMATION_SCHEMA` lookup confirmed that `laravel_master_core` and `laravel_master_core_test` did not exist. Existing unrelated databases were left untouched. The two absent databases were created with `utf8mb4` / `utf8mb4_unicode_ci`:

- `laravel_master_core` — local development database.
- `laravel_master_core_test` — reserved isolated database for explicit MySQL/MariaDB integration tests.

The project `.env` was backed up to `%TEMP%\LaravelMasterCore-env-before-xampp-db-20261124T062334.bak` and updated to use `mysql`, host `127.0.0.1`, port `3306`, database `laravel_master_core`, username `root`, and an empty password. The backup SHA-256 was verified before editing. The old port/database credentials were not printed or used.

Laravel `php artisan db:show` successfully connected and reported MariaDB 10.11.16, the selected database, host, port, and user. At that point both new project schemas had zero tables. The current migration acceptance below has since populated both schemas using only the reviewed Core migration set. `phpunit.xml` remains configured for in-memory SQLite; browser QA continues to use disposable SQLite files, so automated suites do not use either MariaDB database by default.

After updating `.env`, the root PHP suite was rerun: 209 passed / 1,101 assertions. The isolated Plugin Runtime suite was rerun: 28 passed / 86 assertions / 2 skipped. Before migration acceptance, a post-test information-schema check found zero tables in both MariaDB project schemas, confirming those suites did not migrate or mutate them.

## Compatibility evidence

| Engine / environment | Result |
|---|---|
| SQLite in-memory PHPUnit | VERIFIED for root and Plugin Runtime suites. |
| Disposable SQLite browser DB | VERIFIED for the prior 45/45 Playwright run. |
| XAMPP MariaDB 10.11.16 connection/authentication | VERIFIED by direct read-only TCP identity query and Laravel `db:show`. |
| Local development schema | 9 approved Core migrations applied; 15 application tables plus Laravel's `migrations` repository. All 9 migration records are batch 1. |
| Dedicated integration-test schema | Same 9 approved Core migrations applied for isolated MariaDB acceptance; 15 application tables plus `migrations`. Records are batches 1 and 2 (7 base, 2 additive). QA transaction/concurrency probe left no user row. |
| Oracle MySQL 8+ | NOT TESTED; remains the separate approved production target. |
| Concurrent row locking / server-time lease semantics | NOT TESTED on MySQL 8+ or MariaDB. |

`db:show` lists table metadata across schemas on this server; its aggregate count is not the project database table count. Before migration acceptance, targeted checks showed zero tables in each new schema. The final check now shows 16 tables in each schema and zero rows in every application data table (the migration repository contains the 9 expected migration records).

## Migration inventory and acceptance

The project/package source inventory contains 11 migration files. Nine ordinary Core migrations were reviewed and applied to both the development DB and the dedicated isolated MariaDB test DB. The two excluded files are not included in either migration command.

| Migration file | Owner / dependency | Decision and result |
|---|---|---|
| `database/migrations/0001_01_01_000000_create_users_table.php` | Laravel host; none | Approved baseline; applied. Creates `users`, password reset tokens, and sessions. Its rollback drops those owned tables. |
| `database/migrations/0001_01_01_000001_create_cache_table.php` | Laravel host; none | Approved baseline; applied. Creates cache and lock tables; rollback drops them. |
| `database/migrations/0001_01_01_000002_create_jobs_table.php` | Laravel host; none | Approved baseline; applied. Creates jobs, batches, and failed jobs; rollback drops them. |
| `packages/core/settings/database/migrations/2026_11_14_000000_create_master_core_settings_table.php` | Settings; none | Approved Core package migration; applied. Unique `(group_name, setting_key)`; rollback drops its table. |
| `packages/core/user-management/database/migrations/2026_11_15_000000_add_account_lifecycle_columns_to_users_table.php` | User Management; requires host `users` | Approved additive migration; applied. Adds active/trash columns and indexes. Rollback refuses if inactive or trashed-user state exists. |
| `packages/core/notifications/database/migrations/2026_11_15_000001_create_master_core_notifications_table.php` | Notifications; none | Approved Core package migration; applied. Recipient timeline/unread indexes; rollback refuses while populated. |
| `packages/core/audit-logs/database/migrations/2026_11_16_000000_create_master_core_audit_events_table.php` | Audit Logs; none | Approved Core package migration; applied. ULID event table and six query indexes; rollback refuses while populated. |
| `packages/core/roles-permissions/database/migrations/2026_11_16_000000_create_master_core_roles_permissions_tables.php` | Roles & Permissions; none | Approved Core package migration; applied. Creates four RBAC tables, unique keys, indexes, and three restrictive FKs. Rollback guards populated data. |
| `packages/core/roles-permissions/database/migrations/2026_11_21_000000_add_soft_deletes_to_master_core_roles.php` | Roles & Permissions; requires roles table | Approved additive migration; applied. Adds `deleted_at` and index; rollback refuses while trashed roles exist. |
| `database/migrations/2026_11_17_000000_create_categories_table.php` | Root/orphaned Categories artifact; no registered Core route/permission owner | EXCLUDED: not approved as an active Core feature; `CategoriesAbsentTest` confirms routes/permissions are absent. |
| `packages/core/plugin-runtime/database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php` | Plugin Runtime; pending Phase 17 schema approval | EXCLUDED: proposed/unapproved lifecycle schema; provider does not auto-discover it. P-04 remains NO-GO; P-05 through P-07 remain pending. |

The nine approved files create 15 application tables (plus Laravel's `migrations` repository). Both schemas report InnoDB and `utf8mb4_unicode_ci`. Information Schema confirms the declared primary/unique/index structures and three RBAC foreign keys. MariaDB represents JSON columns as `longtext` with JSON validity `CHECK` constraints; Laravel's JSON DDL and these constraints were accepted by MariaDB 10.11.16. The excluded Categories and `master_core_plugin_*` tables are absent. No seeders ran; application data tables are empty.

## Commands, dry-run and execution results

Verified full SQL dumps were taken before migration writes:

- Development: `%TEMP%\LaravelMasterCore-pre-migration-20261124T063528.sql`, 1,659 bytes, SHA-256 `4B102FC8A835E263FE0035C0A9701F33FD92EFCCD63961F6ED4621FAEBAFF9B8`.
- Isolated test: `%TEMP%\LaravelMasterCore-test-pre-migration-20261124T063641.sql`, 1,689 bytes, SHA-256 `95718A781D63E7BF999EAA31758DA8AA7570C764ADB5DBBC73109B5D6A01B454`.

The initial `artisan migrate --pretend` on the empty development schema created only Laravel's `migrations` repository and then stopped when the User Management migration checked for `users`. In pretend mode, Laravel does not execute the preceding DDL, so that prerequisite check correctly sees no `users` table. No application migration ran in that attempt. A 7-file base SQL pretend on the isolated test DB succeeded and its emitted MariaDB DDL was inspected before those base migrations were applied. Laravel's pretend runner also suppresses schema-inspection reads, so the two conditional additive migrations cannot produce a whole-migration pretend SQL listing; their source/Blueprint definitions were reviewed, their MySQL grammar was captured as SQL, and both were executed successfully against the isolated MariaDB schema before the development run. This is a tooling limitation, not a passing pretend result for those two migrations.

The exact development migration command used the XAMPP PHP binary and these nine explicit `--path` entries (no categories/plugin-runtime path):

```powershell
C:\newserver\xampp2\php\php.exe artisan migrate --force --no-interaction `
  --path=database/migrations/0001_01_01_000000_create_users_table.php `
  --path=database/migrations/0001_01_01_000001_create_cache_table.php `
  --path=database/migrations/0001_01_01_000002_create_jobs_table.php `
  --path=packages/core/settings/database/migrations/2026_11_14_000000_create_master_core_settings_table.php `
  --path=packages/core/roles-permissions/database/migrations/2026_11_16_000000_create_master_core_roles_permissions_tables.php `
  --path=packages/core/roles-permissions/database/migrations/2026_11_21_000000_add_soft_deletes_to_master_core_roles.php `
  --path=packages/core/user-management/database/migrations/2026_11_15_000000_add_account_lifecycle_columns_to_users_table.php `
  --path=packages/core/audit-logs/database/migrations/2026_11_16_000000_create_master_core_audit_events_table.php `
  --path=packages/core/notifications/database/migrations/2026_11_15_000001_create_master_core_notifications_table.php
```

Result: 9/9 migrations completed on `laravel_master_core` in batch 1. The same set completed on `laravel_master_core_test` in two explicit dependency stages (7 base migrations in batch 1, 2 additive migrations in batch 2). `artisan migrate:status` reports all 9 as Ran on development. No migration failure occurred during actual execution. No seeder, rollback, `migrate:fresh`, database drop/truncate, or DB recreation ran.

MariaDB transactional acceptance on the isolated test DB passed: Laravel `DB::transaction` rollback left its inserted probe absent; a second PDO connection was blocked by a held InnoDB `SELECT ... FOR UPDATE` and received MariaDB lock-wait timeout 1205; the first transaction rollback preserved the original value. The exact QA user row created for the lock test was deleted by its unique ID/email predicate. This demonstrates basic local InnoDB transaction and row-lock behavior only; it does not verify Plugin Runtime lease/fencing logic or multi-node coordination.

After migration and the full root suite, read-only Information Schema checks confirmed each target has 16 tables total (15 app + migrations), exactly 9 migration records, no excluded tables, and no application records. Root `artisan test --no-coverage` passed 209 tests / 1,101 assertions on its configured in-memory SQLite database. The test DB was used only for the isolated MariaDB migration and transaction/locking acceptance setup; the development database was not used by PHPUnit/browser tests. The project test harness does not currently run its complete feature suite against MariaDB.

## Remaining compatibility limits

Oracle MySQL 8+ was not tested; P-07 remains PENDING OWNER DECISION. The MariaDB lock probe does not qualify activation-generation snapshots, lease/fencing behavior, HA/failover, replica consistency, or real multi-node deployment. Backup restoration, application upgrade and rollback drills, browser API workflows against MariaDB, and production hosting are also unverified. No migration was rolled back. The Plugin Runtime proposed schema remains excluded and unapproved.

