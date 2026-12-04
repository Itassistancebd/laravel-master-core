# Remaining Owner Decisions and Release Blockers

**Authority:** `docs/architecture/phase17-consolidated-owner-decision-register.md` is the current authoritative source for consolidated Phase 17 decision status. Historical matrices and readiness reports remain provenance/evidence, not independent approvals.

## Decision state

| Decision | Current status | Boundary |
|---|---|---|
| P-01 â€” first-release primary + backup / future HA direction | APPROVED as policy | Backup operations and HA implementation are not thereby implemented or tested. |
| P-02 â€” Central MySQL row-based lease lock | APPROVED as architecture | Schema, indexes, code and deployment are not authorized by the architecture decision alone. |
| P-03 â€” 120-second lease, 30-second renewal and fencing policy | APPROVED as policy | Implementation, exact retries, deployment changes, and production test evidence remain separate. |
| P-04 â€” Laravel cache boundary and transactional artifact pointer | PENDING OWNER DECISION; current readiness NO-GO | Stale untagged route bypass and missing production guard/adapter/publication protocol block execution. |
| P-05 â€” lifecycle audit contract D1-D5 | APPROVED at owner-decision/policy level (2026-11-28) | Exact metadata types, numeric bounds and maximum string lengths remain implementation-design details; no lifecycle implementation is authorized. See the canonical owner decision register Section 12. |
| P-06 — required-node inventory, orchestration and first-release readiness policy | APPROVED D1-D8 as policy; runtime acceptance PENDING / BLOCKED | First-release target is a cPanel-compatible Single-node profile; actual-host and runtime acceptance evidence remains outstanding. Multi-node production support is out of first-release scope. See the canonical owner register, Section 13.

| P-07 — database support qualification | APPROVED only for exact Run #5 matrix | Broader engine/version/topology or production support remains unqualified; see canonical owner register Section 10.1.

## Operational and environment blockers

- Local database configuration is no longer blocked: owner-confirmed XAMPP2 MariaDB 10.11.16 at `127.0.0.1:3306` was authenticated and Laravel read-only connectivity passed. `.env` now selects the empty `laravel_master_core` development database.
- `laravel_master_core` and `laravel_master_core_test` were confirmed absent before creation. Nine approved Core migrations are now applied to each after verified pre-migration dumps; the proposed Plugin Runtime and unapproved Categories migrations remain excluded. No seed operation ran; unrelated databases/data remain untouched.
- The separately installed MySQL84 service was not used or altered. The exact P-07 Run #5 matrix is accepted; broader Oracle MySQL 8+ production qualification, including untested concurrency/topology claims, remains unverified.
- No cPanel/VPS, backup/restore, HA, replication, failover, or genuine independent-node acceptance test was performed.
- The proposed Plugin Runtime migration remains unapproved and is no longer auto-discovered by the package source provider.

## Phase 17 security blockers

P-04 remains NO-GO. The final readiness record identifies the untagged stale-route bypass, missing production activation repository, route guard, active-provider adapter, artifact publication/readiness protocol, no MySQL concurrency/multi-node evidence, no arbitrary-PHP sandbox/rollback guarantee, and unsupported queue contributions. Documentation or tests do not authorize third-party provider execution.

## Required next evidence

Use the confirmed XAMPP2 MariaDB instance for local development. The reviewed ordinary Core migration set is applied locally; the proposed Plugin Runtime schema remains excluded until approved. Qualify Oracle MySQL 8+ separately. Resolve P-04 and complete P-05/P-06 implementation and acceptance evidence before claiming production readiness. P-07 remains limited to the accepted Run #5 matrix; broader support requires separate evidence. Multi-node production support is outside first-release scope and requires separate future acceptance.


## P-06 owner decision update — 2026-11-28

The Project Owner approved P-06 D1-D8 as policy. The canonical register, Section 13, records the first-release single-node scope, static Operator-controlled node identity, external orchestration, bounded worker drain/restart, mandatory readiness checks and evidence, strict readiness barrier, fail-closed recovery, and cPanel-compatible single-node target/evidence. **P-06 Runtime Acceptance remains PENDING / BLOCKED**: implementation, actual hosting qualification, operational verification, and relevant P-04 security blockers remain outstanding. This approval does not authorize implementation or deployment. Earlier P-06 pending-decision language in historical records is superseded by this dated policy update.