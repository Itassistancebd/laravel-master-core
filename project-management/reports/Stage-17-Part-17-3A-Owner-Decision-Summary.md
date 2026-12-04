# Part 17.3A — Owner Decision Summary

**Decision date:** 2026-11-28  
**Final status:** **OWNER DECISIONS RECORDED — IMPLEMENTATION NOT AUTHORIZED**

## Recorded decisions

| Decision | Status | Owner-approved result |
|---|---|---|
| OD-05 — Publication schema | **APPROVED** | Exactly two additive tables on `plugin_runtime`; preserve the existing ten Runtime tables; bind submissions to exact package identity/version/content hash/manifest hash/publisher/key; append-only history. |
| OD-06 — Audit atomicity | **APPROVED, CONDITIONAL ON PROOF** | Use Core Audit Logs; publication state, decision and event must share the same physical schema, `plugin_runtime` connection and exact PDO transaction. Five named publication events are retained indefinitely and excluded from general purge. If proof fails, stop; no default-connection fallback or outbox. |
| OD-07 — Workflow | **APPROVED** | Submit-only; no drafts. Approved transition matrix, append-only decisions, request idempotency, row-version concurrency, no self-approval including Super Admin, required reject/revoke reasons, indefinite history; revocation blocks new checks after commit but does not cancel an already admitted bounded install. |
| OD-08 — Identity/trust | **APPROVED** | Publisher/key IDs come from signed sidecar; no publisher/key tables or production keys/trust configuration. Signature, trust and publication approval stay independent; default production trust remains unavailable. |
| OD-09 — Migration policy | **APPROVED AS ARCHITECTURE POLICY ONLY** | Future additive versioned migration for those two tables only; empty-only rollback, then preserve-forward; backup/restore and exact-target preflight; qualify only MySQL 8.4.13 in exact P-07 scope. |

The authoritative amendment is [phase17-consolidated-owner-decision-register.md](../../docs/architecture/phase17-consolidated-owner-decision-register.md#11-owner-approval-amendment--od-05-through-od-09-publication-governance). The reconciled architecture package is [Stage-17-Part-17-3A-Publication-Governance-Architecture-Owner-Approval.md](Stage-17-Part-17-3A-Publication-Governance-Architecture-Owner-Approval.md).

## Remaining requirements and authorization

OD-06 implementation is blocked until same-schema and same-PDO transaction identity are proven. Failure of that proof requires stopping and returning for another owner decision. P-04 remains NO-GO; P-05/P-06 remain pending; P-07 retains its exact accepted matrix; plugin activation/execution remain unauthorized.

The next required authorization is a **separate bounded source implementation authorization**. It must explicitly scope application source, audit catalog/purge behavior, RBAC, API/UI, tests and any migration-file creation. No database access or migration execution is authorized; that requires a separate environment-specific approval after source review, backup/restore verification and forward-recovery planning.

No application code, migration, database, Composer/Vendor, RBAC, API/UI, trust configuration, or security gate was changed for this decision-recording task. No tests, DB access, Git staging, commit, push, or deployment occurred.
