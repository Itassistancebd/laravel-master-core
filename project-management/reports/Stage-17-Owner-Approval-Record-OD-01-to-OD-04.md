# Phase 17 Owner Approval Record — OD-01 to OD-04

**Decision date:** 2026-11-25
**Authority:** Project Owner
**Authoritative register:** [`docs/architecture/phase17-consolidated-owner-decision-register.md`](../../docs/architecture/phase17-consolidated-owner-decision-register.md)

This report records the four owner decisions in Section 10 of the authoritative register. Each approval is limited to the scope stated below. These approvals do not authorize implementation, migration creation or execution, configuration changes, database access or changes, deployment, provider execution, or plugin route exposure.

## OD-01 — P-07 Run #5 technical evidence

**APPROVED:** Accept the P-07 technical qualification evidence for Oracle MySQL Community Server 8.4.13, Laravel 12.x, and PHP 8.3.37, 8.4.28, and 8.5.12, with all 24 of 24 database probes passing. The evidence is tied to commit `94f69b834885ad5d2bba2a85b1ca8cf5900372fa` and GitHub Actions Run `45508670899`.

This is acceptance of that exact test matrix only. It does not establish unrestricted production support or certify untested versions, engines, or environments.

## OD-02 — Preservation and conceptual stage mapping of ten Runtime tables

**APPROVED:** Preserve the ten existing Runtime tables and their conceptual responsibilities and stage mapping:

| Table | Approved conceptual responsibility/stage |
|---|---|
| `master_core_plugins` | Initial Stage 17.2A plugin registry. |
| `master_core_plugin_runtime` | Initial Stage 17.2A runtime generation/schema state. |
| `master_core_plugin_activations` | Initial Stage 17.2A read-only activation snapshot. |
| `master_core_plugin_operations` | Later lifecycle operation history and coordination; subject to P-05. |
| `master_core_plugin_deployment_lease` | Later deployment lease and fencing; subject to P-02/P-03/P-06. |
| `master_core_plugin_releases` | Later release management. |
| `master_core_plugin_artifact_sets` | Later artifact publication and verification; subject to P-04. |
| `master_core_plugin_node_caches` | Later node cache/readiness; subject to P-06. |
| `master_core_plugin_contributions` | Later contribution contract; subject to P-04. |
| `master_core_plugin_handlers` | Later handler registry, subject to approved contribution/handler architecture. |

This is conceptual approval only. Exact DDL, columns, keys, indexes, constraints, collation, and migrations remain unapproved. Stage 17.2A remains read-only: it creates no activation writer and no activation records; all plugins remain inactive. Active lifecycle behavior cannot be fully validated in this stage.

## OD-03 — Plugin database migration policy

**APPROVED:** Plugin database migrations will not run automatically during activation. Migrations must use a deployment-controlled process with explicit operator approval, backup and recovery preflight, versioned migration tracking, and defined failure and recovery handling.

This is policy approval only. It does not authorize migration code, changes to existing DDL, migration execution, or production database changes. Execution requires separate applicable authorization.

## OD-04 — Central MySQL connection policy

**APPROVED:** Use one authoritative Central MySQL shared by application nodes. Use an explicit Laravel connection named `plugin_runtime`, with no silent fallback to the default connection. The same Central MySQL database/schema is the initial placement default. A separate schema/database requires an explanation of security, transaction, privilege, and operational implications and separate approval.

Central MySQL unavailability must fail closed for plugin execution. Core availability remains an acceptance requirement. This decision does not authorize configuration changes, schema creation, migration, or deployment.

## Status and authorization boundaries

- P-04 remains **NO-GO**.
- P-05 and P-06 remain **PENDING**.
- Exact ten-table DDL remains **PENDING approval**.
- Full Stage 17.2A implementation remains **NOT AUTHORIZED**.
- Migration execution remains **NOT AUTHORIZED**.
- Activation writer or records, provider execution, plugin route exposure, lifecycle API/UI, and production deployment remain **NOT AUTHORIZED**.
- P-07 evidence is accepted only for the exact Run #5 matrix above; unrestricted production support is not approved.

## Change and verification scope

The owner decisions were added to Section 10 of the authoritative register, preserving its historical sections and decisions. This report is the companion record. No code, migrations, database, runtime, or workflow were accessed or changed; no tests or application commands were run; nothing was staged, committed, or pushed. All pre-existing worktree changes were preserved.
