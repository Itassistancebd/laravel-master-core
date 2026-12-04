# Part 17.3D — Migration Execution Readiness & Recovery Plan

**Date:** 2026-11-28  
**Status:** **PARTIAL — READINESS PLAN PREPARED; EXECUTION NOT READY / NOT AUTHORIZED**

## Scope and safety record

This is an operational readiness and recovery plan only. The Part 17.3C migration source was read as text. This task did not execute, include, require, instantiate, or dynamically load it. No database endpoint or credentials were read, no database was connected, and no schema or migration command was run. No tests, Git commands, Composer/Vendor operations, cleanup, or project-source changes were made.

The Part 17.3C status and its static test evidence below are carried forward from [the Part 17.3C source review](Stage-17-Part-17-3C-Publication-Governance-Migration-Source-Review.md); they were not rerun in this task.

## Approved boundaries

- OD-05 permits exactly `master_core_plugin_publication_submissions` and `master_core_plugin_publication_decisions` on explicit `plugin_runtime`; preserve the ten existing Runtime tables.
- OD-06 requires the existing Audit Logs table and publication state to resolve to the same physical `plugin_runtime` database and exact transaction connection. Only isolated same-PDO fixture evidence exists. Deployment proof is pending; no fallback or outbox is allowed.
- OD-07 retains the submit-only transition policy, idempotency, row versions, self-approval prohibition, reasons for rejection/revocation, and append-only decision history.
- OD-08 retains signed-sidecar publisher/key identity and unavailable-by-default production trust.
- OD-09 requires an additive migration, empty-only rollback, forward recovery after evidence exists, MySQL 8.4.13 qualification, verified backup, restore rehearsal, exact target, and forward-recovery plan.
- P-04 remains NO-GO; P-05/P-06 remain pending; P-07 remains only its exact accepted matrix. This plan does not enable installation, activation, execution, or any security gate.

## Current source-level evidence

Migration source under review:

`packages/core/plugin-runtime/database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php`

Part 17.3C reports one versioned migration source for the two approved tables, explicitly pinned to `plugin_runtime`, with named keys, indexes, a restrictive FK, and MySQL checks. Its rollback checks that both publication tables and the five publication audit event types are empty, then drops decisions before submissions. Partial schema, unavailable Audit Logs storage, or any publication evidence blocks rollback.

Part 17.3C reported PHP lint success and **5 static source tests / 83 assertions / 0 failures**. Those tests inspect migration text and the existing ten-table declaration; they do not prove a migration execution, MySQL server behavior, production target identity, or deployment Audit Logs co-location. The existing ten-table migration was left unchanged according to that report.

The `down()` checks are sequential and are not atomic with later DDL. Its own source comment requires a maintenance window with publication writers quiesced. The migration's create/ALTER statements are separate DDL operations; a later statement failure can leave an earlier table or constraint in place. The source rejects a partial schema on rollback, so an operator must stop on any DDL error and prepare forward recovery instead of blindly retrying or rolling back.

## Readiness decision

**Do not execute yet.** The following execution prerequisites are BLOCKED or NOT VERIFIED:

| Prerequisite | Status | Required evidence before a separate execution authorization |
|---|---|---|
| Exact target identity | NOT VERIFIED | Owner-approved environment, server identity, database name, connection name, and operator confirmation that the target is the intended environment. Do not expose credentials in the report. |
| Oracle MySQL 8.4.13 / P-07 matrix | NOT VERIFIED | Redacted, independently observed server product and exact version; acceptance against the exact P-07 matrix. MariaDB is not interchangeable. |
| OD-06 physical schema | **BLOCKED** | Prove the configured Audit Logs table is visible through `plugin_runtime` in the same physical schema and that publication state, decision, and audit writes use the same PDO transaction. The isolated fixture is not deployment proof. |
| Backup | NOT VERIFIED | Complete, consistent backup of the exact target, protected and identified by time, scope, method, storage location, and integrity evidence. Include existing Runtime and Audit Logs data. |
| Restore rehearsal | NOT VERIFIED | Restore the backup into a separate isolated recovery target; verify that the restore is readable and matches recorded schema/data baselines without overwriting the source. |
| Existing schema baseline | NOT VERIFIED | Read-only inventory of all ten Runtime tables and the configured Audit Logs table on the approved target; check for either publication table already existing or conflicting objects. Do not modify conflicts. |
| Append-only DB permissions | NOT VERIFIED | Confirm deployment roles prevent `UPDATE`/`DELETE` of publication decision rows and restrict schema privileges to the migration operator. The migration does not create users or grants. |
| Quiescence and recovery owner | NOT VERIFIED | Named operator, maintenance window, publication writers stopped, monitoring/abort owner, and forward-recovery decision path. Required especially before considering `down()`. |
| Runtime package parity | BLOCKED for end-to-end rollout | Part 17.3B source review found new publication classes absent from the installed Runtime package. Migration execution alone does not install or authorize those classes. Any package synchronization requires separate authorization. |
| Publication feature readiness | NOT READY | No API/UI integration is authorized in these parts; `publication_not_approved` must remain fail-closed. Do not write publication rows or expose a workflow after schema creation without separately authorized implementation and acceptance. |

## Future execution readiness checklist — for a separately authorized stage

### Before requesting execution authorization

- [ ] Name the environment and exact intended server/database without including credentials.
- [ ] Establish Oracle MySQL 8.4.13 identity under the exact P-07 accepted matrix; do not infer MySQL compatibility from MariaDB.
- [ ] Establish that `plugin_runtime` resolves to the named target, and prove the configured Audit Logs table is in the same physical schema on that connection. If this cannot be proven, stop under OD-06.
- [ ] Record the approved migration source path and SHA-256; verify it is the reviewed Part 17.3C source and that no source files changed since review.
- [ ] Capture read-only baseline inventory for all ten existing Runtime tables and the Audit Logs table; record table definitions, engine, constraints, indexes, counts, and publication-event count. Do not copy secrets or personal data into the report.
- [ ] Check whether either publication table or any conflicting named object already exists. If one exists, stop; the migration intentionally refuses ownership of existing publication tables.
- [ ] Produce and identify a complete target backup. Protect it against overwrite and restrict access.
- [ ] Rehearse restoration to a separate isolated target and verify schema and data against the captured baseline.
- [ ] Identify the database principals to run DDL and to operate the application. Confirm least privilege and the decision-table no-update/no-delete boundary through a separately approved grant plan.
- [ ] Schedule a maintenance window and quiesce all writers that could create publication rows or related publication audit events.
- [ ] Prepare monitoring, abort criteria, a named recovery lead, and a forward-recovery plan for any partial DDL result.
- [ ] Obtain a new, explicit owner authorization for Part 17.3E naming the environment, exact migration, backup/restore evidence, timing, operator, rollback/forward-recovery constraints, and permitted verification. Part 17.3D does not grant that authorization.

### During a separately authorized execution

- [ ] Reconfirm target identity and migration source hash immediately before execution.
- [ ] Execute only the one approved migration against the exact named connection; do not run a broad migration batch.
- [ ] On any error, stop immediately. Do not rerun, rollback, drop, or clean partial artifacts until the exact resulting state is reviewed under the execution authorization.
- [ ] Preserve redacted command output and timestamps; keep credentials, DSNs, tokens, and private host data out of logs/reports.
- [ ] Keep publication writers disabled until post-execution checks and all separate application/security gates are satisfied.

### After a separately authorized execution

- [ ] Confirm only the two approved publication tables were added.
- [ ] Confirm all ten existing Runtime tables and the Audit Logs table match the pre-execution baseline.
- [ ] Inspect definitions to verify columns, ASCII/binary identity collations, JSON fields, indexes, unique constraints, restrictive FK, and enforced checks.
- [ ] Confirm the configured Audit Logs table is present through `plugin_runtime`; obtain a separate authorized application-level same-PDO transaction verification. A schema listing alone is not OD-06 proof.
- [ ] Confirm no publication row or audit event was fabricated or seeded by migration verification.
- [ ] Record errors, skipped checks, exact environment identity, backup/restore identifiers, operator, timestamps, and post-check evidence.
- [ ] Keep installation blocked and plugin activation/execution disabled. Migration success does not satisfy P-04, P-05, P-06, or broaden P-07.

## Backup and recovery requirements

1. Back up the exact selected database with a method appropriate to its engine and consistency requirements. Preserve all existing Runtime and Audit Logs data; no table exclusion or destructive replacement is acceptable.
2. Record backup scope, start/end time, destination, size, integrity/checksum evidence, encryption/access controls, retention, and owner. Keep this metadata free of credentials.
3. Restore only to a separate isolated target during rehearsal. Verify that the restore is usable and compare the ten-table Runtime and Audit Logs baselines; do not overwrite the source target during rehearsal.
4. Treat each MySQL DDL statement as independently committed. A migration failure may leave partial DDL even if Laravel does not record the migration as completed. Stop and inventory through an approved read-only procedure; preserve evidence and recover forward.
5. Rollback is permitted by OD-09 only while both publication tables and all related publication audit events are empty. The migration additionally fails closed if the Audit Logs table is missing or inaccessible on `plugin_runtime`.
6. The empty checks and subsequent drops have a race window. Before any separately authorized rollback, quiesce writers, verify emptiness on the exact target, verify backup/restore readiness, and obtain exact rollback approval. Once any publication or related audit evidence exists, do not rollback or purge; preserve data and recover forward.

## Verification classification

- **Reviewed:** existing Part 17.3C source and report; approved OD-05–OD-09 decisions; prior ten-table preservation and static-test report.
- **Not performed in Part 17.3D:** PHP lint, PHPUnit, migration tests, MySQL connection/version verification, target inventory, backup, restore, database grants review, migration execution, package synchronization, or deployment.
- **No DB or migration operation occurred in Part 17.3D.**
- No live evidence exists for target identity, backup state, restore viability, MySQL 8.4.13, grant configuration, or OD-06 deployment co-location.

## Exact next owner decision

Authorize or decline **Part 17.3E — one-time execution of the reviewed Part 17.3C migration on one explicitly identified environment**, only after the checklist has concrete target identity, MySQL 8.4.13/P-07 evidence, verified backup and restore rehearsal, OD-06 same-schema proof, grant plan, quiescence window, operator, and forward-recovery plan. The approval must specify the target and permitted verification actions. It must not imply authorization for Composer/Vendor synchronization, application/API/UI rollout, security-gate changes, installation, activation, execution, or deployment beyond that exact scope.

Until that decision is recorded and every prerequisite is evidenced, status remains **NOT READY / NOT AUTHORIZED FOR EXECUTION**.
