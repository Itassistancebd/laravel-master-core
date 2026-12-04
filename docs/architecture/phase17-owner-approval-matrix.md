# Phase 17 Owner Approval Matrix

**Project:** Laravel Master Core
**Status:** Owner-approved decisions recorded; listed pending topics remain unresolved.
**Scope:** Architecture decisions only. This document does not authorize implementation, migrations, or deployment changes.

## Owner-approved decisions

| Decision ID | Area | Approved decision |
|---|---|---|
| DA-01 | Deployment topology | Support both Single-node and Multi-node deployment architectures, depending on deployment requirements. |
| DB-01 | Production database | MySQL 8+ is the selected production database target. |
| HS-01 | Hosting | Target both Shared Hosting/cPanel and VPS/Dedicated Server environments. |
| DB-02 | Multi-node database architecture | All application nodes must use one shared authoritative Central MySQL Database for plugin activation state, global generation, deployment coordination, and node-cache readiness records. |
| P-01 | Database HA and failover policy | **Hybrid approach:** first release uses a Single Primary MySQL database with backup capability; the future architecture remains prepared to support Primary + Replica + Failover. This decision does not authorize first-release replicas or failover implementation. |
| P-02 | Deployment lock provider and topology | **Central MySQL Row-based Lease Lock**, selected by the technical architect under the Project Owner's delegation. Use the approved shared Central MySQL Database with database-backed lock records and transactional row-level locking for Single-node and Multi-node coordination. Lease ownership and fencing-token concepts protect against stale or superseded operations; acquisition and ownership changes must be concurrency-safe. Redis is not a mandatory dependency. Database unavailability must preserve the approved fail-closed behavior for third-party plugin execution and plugin routes. This is an architectural direction only; it does not authorize implementation or deployment changes. |

## Architectural conditions

- Each application node has its own local cache and immutable release identity.
- Node readiness is verified independently; one node's readiness does not imply another node is ready.
- A database outage must fail closed for third-party plugin execution and plugin routes while preserving Core availability.
- Multi-node support must not be claimed until deployment coordination, database concurrency, cache publication, and all-node readiness have passed acceptance tests.

### P-01 — First-release and future architecture conditions

- The first release uses one authoritative Primary MySQL database.
- Backup capability is required for the first release.
- Primary + Replica + Failover is an approved future architectural direction.
- Replica provisioning, replication operations, and automatic failover are not required or authorized for the first release.
- First-release design should avoid unnecessary choices that would prevent a future transition to Primary + Replica + Failover.
- Do not claim that high availability, replication, or automatic failover is implemented or tested.

The following operational details remain unresolved and require separate owner approval: backup frequency and scheduling; backup retention period; RPO and RTO targets; restore-drill frequency and acceptance criteria; and failover automation and operational procedures.

### P-02 - Lock approach and boundaries

- The already-approved shared Central MySQL Database is the authoritative coordination backend.
- Deployment and plugin activation coordination use database-backed lock records and transactional row-level locking, supporting both Single-node and Multi-node deployments.
- Lease ownership and fencing-token concepts protect against stale or superseded operations. Lock acquisition and ownership changes must be concurrency-safe.
- Redis is not a mandatory dependency for this coordination mechanism.
- If the authoritative database is unavailable, the system follows the approved fail-closed policy: third-party plugin execution and plugin routes are unavailable while Core remains available.
- This approval selects the architectural approach only. Lease policy and timing are recorded separately under P-03. Exact schema/indexes/migration, implementation details, and deployment changes remain unresolved and unauthorized.

### P-03 - Lease acquisition, renewal, recovery, and retry policy

The technical architect selected and approved this policy under the Project Owner's delegation. It specifies policy and timing values only; it does not claim the lease mechanism is implemented or tested.

- Lease duration is 120 seconds. Renewal interval is 30 seconds.
- Central MySQL server time is authoritative for lease validity and expiry decisions.
- Renewal must transactionally verify the current owner identity and fencing token. An expired lease cannot be renewed by its previous owner.
- Every new ownership acquisition receives a fencing token strictly greater than the previous token; tokens are monotonic and must not be reused or reset.
- Lease recovery uses transactional ownership verification and concurrency-safe acquisition. An expired lease becomes eligible for recovery after its 120-second validity period; this is not a guarantee that recovery completes within 120 seconds. A new owner must still acquire through the transactional ownership protocol.
- Acquisition contention uses bounded exponential backoff with jitter. Retries must be bounded and cannot permit an expired or stale owner to continue operating. Exact retry count and delay parameters remain implementation-level acceptance details unless separately approved.
- If renewal fails or ownership cannot be verified, the operation must stop acting as the lock owner. Fencing must be enforced at each relevant side-effect boundary so a stale operation cannot publish or commit results after a newer owner has acquired the lease.
- Database unavailability follows the approved fail-closed policy: third-party plugin execution and plugin routes remain unavailable while Core availability is preserved.
- P-03 approves these policy and timing values only. It does not authorize database schema/indexes, migrations, application code or lock implementation, cache publication implementation, deployment or production database changes, or a claim of tested Multi-node support. Implementation requires separate authorization and acceptance evidence.

## Pending owner decisions

| ID | Topic | Status |
|---|---|---|
| P-01 | Database High Availability and failover policy | **APPROVED** |
| P-02 | Deployment lock provider and topology | **APPROVED** |
| P-03 | Lease acquisition, renewal, and recovery timing | **APPROVED** |
| P-04 | Laravel cache-loading boundary feasibility for the transactional artifact pointer | **PENDING** |
| P-05 | Audit event catalog and CLI actor attribution | **PENDING** |
| P-06 | Required-node inventory and orchestration | **PENDING** |
| P-07 | Database support test evidence | **PENDING** |

## Approval boundary

The Central MySQL Row-based Lease Lock architectural approach is approved under P-02, and its lease policy and timing values are approved under P-03. These approvals do not authorize database schema or indexes, migrations, application code or lock implementation, configuration, cache publication implementation, deployment, or production database changes. Cache publication mechanisms remain subject to P-04 and required acceptance evidence. Tested Multi-node support must not be claimed until the required deployment coordination, database concurrency, cache publication, and all-node readiness acceptance tests pass. P-04 through P-07 remain pending; those and any other pending decisions require explicit resolution before dependent implementation or support claims.
