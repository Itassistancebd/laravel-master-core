# Part 17.3C — Publication Governance Migration Source Review

**Date:** 2026-11-28  
**Status:** **COMPLETE — SOURCE CREATED AND STATICALLY REVIEWED**  
**Execution status:** **NOT RUN — execution is expressly unauthorized**

## Authorization and scope

This work followed the owner's bounded Part 17.3C authorization and the finalized OD-05 through OD-09 decisions. It created exactly one additive, versioned migration source for the two approved publication tables. No existing migration was edited. The migration pins its own connection to `plugin_runtime`; its schema operations and rollback reads also name that connection explicitly.

The migration was not loaded, included, instantiated, or executed by the test. No application database connection, schema command, migration command, database client, Composer command, Vendor operation, deployment, or Git write operation was performed.

## Migration source

`packages/core/plugin-runtime/database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php`

The migration creates only:

1. `master_core_plugin_publication_submissions`
2. `master_core_plugin_publication_decisions`

Both tables specify InnoDB. Identity and digest columns specify ASCII with `ascii_bin` collation. It adds the approved named primary/unique/index/FK/check constraints and no additional tables.

### Submissions columns

| Column | Definition |
|---|---|
| `submission_id` | `CHAR(26)`, primary key |
| `request_id` | `CHAR(36)`, unique idempotency key |
| `plugin_id` | `VARCHAR(128)` |
| `package_identity` | `VARCHAR(191)` |
| `package_version` | `VARCHAR(100)` |
| `content_sha256` | `CHAR(64)` |
| `manifest_sha256` | `CHAR(64)` |
| `binding_sha256` | `CHAR(64)` |
| `active_binding_sha256` | nullable `CHAR(64)`, unique |
| `publisher_id` | nullable `VARCHAR(128)` |
| `key_id` | nullable `VARCHAR(128)` |
| `signature_status` | `VARCHAR(16)` |
| `publisher_trust_status` | `VARCHAR(16)` |
| `compatibility_status` | `VARCHAR(16)` |
| `dependency_status` | `VARCHAR(16)` |
| `manifest_snapshot` | `JSON` |
| `dependency_snapshot` | `JSON` |
| `permission_snapshot` | `JSON` |
| `status` | `VARCHAR(16)` |
| `row_version` | unsigned `BIGINT`, default `0`, constrained to at least `1` for a persisted submission |
| `submitted_by_type`, `submitted_by_id` | `VARCHAR(191)` each |
| `reviewer_type`, `reviewer_id` | nullable `VARCHAR(191)` each |
| `submitted_at` | `DATETIME(6)` |
| `review_started_at` | nullable `DATETIME(6)` |
| `created_at`, `updated_at` | `DATETIME(6)` each |

Indexes/uniqueness: primary `submission_id`; unique `request_id`; unique nullable `active_binding_sha256`; indexes `(plugin_id, package_version, content_sha256)`, `(status, updated_at)`, and `(publisher_id, status)`.

Checks enforce lowercase 64-hex content/manifest/binding digests, the closed signature/trust/compatibility/dependency/status values, `row_version >= 1`, publisher/key null pairing, and the active-binding invariant: active states require a non-null active digest equal to the binding digest; terminal rejected/revoked states require it to be null.

### Decisions columns

| Column | Definition |
|---|---|
| `decision_id` | `CHAR(26)`, primary key |
| `request_id` | `CHAR(36)`, unique idempotency key |
| `submission_id` | `CHAR(26)`, foreign key to submissions |
| `revision` | unsigned `BIGINT`, unique with `submission_id`, constrained to at least `1` |
| `action` | `VARCHAR(16)` |
| `from_state` | nullable `VARCHAR(16)` |
| `to_state` | `VARCHAR(16)` |
| `plugin_id` | `VARCHAR(128)` |
| `package_identity` | `VARCHAR(191)` |
| `package_version` | `VARCHAR(100)` |
| `content_sha256` | `CHAR(64)` |
| `binding_sha256` | `CHAR(64)` |
| `publisher_id`, `key_id` | nullable `VARCHAR(128)` each |
| `actor_type`, `actor_id` | `VARCHAR(191)` each |
| `reason_code` | nullable `VARCHAR(64)` |
| `reason_text` | nullable `VARCHAR(1000)` |
| `evidence_ref` | nullable `VARCHAR(191)` |
| `created_at` | `DATETIME(6)` |

Indexes/uniqueness: primary `decision_id`; unique `request_id`; unique `(submission_id, revision)`; indexes `(submission_id, created_at, decision_id)`, `(plugin_id, package_version, content_sha256, created_at)`, and `(actor_type, actor_id, created_at)`.

The submission foreign key is explicitly `ON DELETE RESTRICT ON UPDATE RESTRICT`; there is no cascade. Checks enforce digest form, positive revisions, the closed action/reason values, exact action/from/to transition pairs, and a reason code or nonblank reason text for rejection/revocation.

## MySQL 8.4.13 source-level compatibility review

This is a source review, **not** execution or qualification against a MySQL server.

- Laravel's installed MySQL grammar provides column charset/collation modifiers and the Blueprint APIs used for named primary, unique, index, and foreign-key definitions. The migration pins `InnoDB` and uses matching ASCII/collation definitions on the parent/child FK columns.
- The raw check-constraint statements use MySQL `ALTER TABLE ... ADD CONSTRAINT ... CHECK (...) ENFORCED`. The MySQL 8.4 Reference Manual documents that syntax, enforced checks, and the 64-character check-name limit. All names in this source are shorter than that limit. [MySQL 8.4 `ALTER TABLE` check syntax](https://dev.mysql.com/doc/refman/8.4/en/alter-table.html#alter-table-check-constraints), [MySQL 8.4 check constraints](https://dev.mysql.com/doc/refman/8.4/en/create-table-check-constraints.html).
- MySQL's character-column syntax accepts explicit character set and collation clauses; the selected `ascii`/`ascii_bin` values are specified at the column level. [MySQL 8.4 character set and collation](https://dev.mysql.com/doc/refman/8.4/en/charset-column.html).
- InnoDB supports foreign keys and `RESTRICT`; the referenced primary key and child index are explicitly present. [MySQL 8.4 foreign keys and referential actions](https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html).
- MySQL 8.4 atomic DDL makes each supported InnoDB DDL statement atomic, but DDL implicitly commits and a sequence of creates/alters is **not one transactional unit**. If a later statement fails, earlier DDL can remain. The source preflights name collisions; its guarded rollback refuses a partial schema and directs forward recovery. An execution plan must account for this behavior. [MySQL 8.4 atomic DDL](https://dev.mysql.com/doc/refman/8.4/en/atomic-ddl.html), [statements that implicitly commit](https://dev.mysql.com/doc/refman/8.4/en/implicit-commit.html).

No SQLite or MariaDB compatibility is claimed. The raw enforced-check syntax targets the approved Oracle MySQL 8.4 line. This source review did not establish exact server patch behavior, installed collation availability, current connection/database selection, privileges, or live schema placement; these require the separately authorized execution/qualification plan.

## Rollback and append-only limitations

`down()` uses `DB::connection('plugin_runtime')` and `Schema::connection('plugin_runtime')` only. It refuses rollback if the two publication tables are partial, the configured Audit Logs table is unavailable on that same named connection, any of the five approved publication audit events exists, or either publication table contains rows. When all evidence is absent, it drops the decisions table first and submissions second. This matches OD-09's preserve-and-recover-forward rule.

Rollback counts and DDL are not atomic together, and concurrent application writes could race the empty checks. Any separately authorized rollback therefore requires the OD-09 verified backup/restore rehearsal, exact target confirmation, a maintenance window with publication writers quiesced, and forward recovery ready. The migration cannot itself prove those operational conditions.

Unique request/revision constraints, action/state checks, the restrictive FK, and the Part 17.3B repository's insert-only decision-history contract preserve history through normal application operations. A database administrator or account with direct table privileges could still issue `UPDATE`/`DELETE`; the migration does not provision database users/grants or add unapproved triggers. The required database privilege boundary must be established in a separately authorized deployment plan. No claim of administrator-proof immutability is made.

## Existing Runtime table preservation

The existing `2026_11_23_000000_create_master_core_plugin_runtime_tables.php` was inspected but not modified or executed. The static test reads its declared table list and asserts the same ten existing names: plugins, Runtime singleton, operations, deployment lease, activations, releases, artifact sets, node caches, contributions, and handlers. The new source names exactly the two OD-05 publication tables and contains no existing Runtime table alteration/drop.

## Verification evidence

PHP runtime: `C:\newserver\xampp2\php\php.exe` 8.4.27. PHPUnit: 11.5.57.

Commands:

```powershell
& 'C:\newserver\xampp2\php\php.exe' -l packages/core/plugin-runtime/database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php
& 'C:\newserver\xampp2\php\php.exe' -l packages/core/plugin-runtime/tests/Unit/PublicationMigrationSourceTest.php
& 'C:\newserver\xampp2\php\php.exe' vendor\bin\phpunit --do-not-cache-result --configuration packages/core/plugin-runtime/phpunit.xml packages/core/plugin-runtime/tests/Unit/PublicationMigrationSourceTest.php
```

Results: both PHP lint commands reported no syntax errors. Static migration-source test: **5 tests, 83 assertions, 0 failures**. It reads migration files as text; it does not include or instantiate the migration, run schema builders, or access a database. It checks the explicit connection, exactly two create calls/table names, approved event list, key columns/indexes/checks/FK behavior, evidence guards before rollback drops, and the existing ten-table declaration.

No broader suite was run. No migration file was executed. No database connection was opened by this task.

## Git and protected-state evidence

- Added files: the migration source at the path above and `packages/core/plugin-runtime/tests/Unit/PublicationMigrationSourceTest.php`.
- Updated report and authoritative progress register only. No existing migration, owner decision register, root/package Composer manifest or lockfile, Vendor file, route/API/controller/UI, RBAC grant, publisher trust, security gate, or Plugin Runtime table was modified.
- No Git staging, commit, push, merge, cleanup, deletion, or deployment was performed. Existing staged, untracked, ignored, temporary, and modified work was preserved.
- OD-06 remains only the previously accepted isolated same-PDO fixture evidence. This task makes no deployment-level same-schema or same-PDO claim.
- P-04 remains **NO-GO**; P-05/P-06 remain **PENDING**; P-07 remains limited to its exact accepted matrix. Plugin activation and execution remain disabled.

## Disposition and next boundary

Part 17.3C source creation and static review are **COMPLETE**. Migration execution, MySQL patch/runtime qualification, schema inspection, backup/restore rehearsal, DB grants, Vendor/package synchronization, and deployment remain outside this authorization and require their own bounded authorization. Part 17.3D was not started.
