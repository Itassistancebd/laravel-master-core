# Phase 17 — Consolidated Acceptance Matrix

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** mandatory human independent security review and external reviewer appointment are removed project-wide. Claude AI-assisted security audit is the accepted review approach; security testing, vulnerability assessment and audit evidence remain mandatory. Any acceptance-matrix reference to a human independent reviewer is historical and is not a current blocker.

**Project:** Laravel Master Core
**Status vocabulary:** `APPROVED`, `PROPOSED`, `PENDING OWNER DECISION`, `NOT TESTED`, `BLOCKED`, `VERIFIED` only.
**Evidence source:** current reports and retained test evidence as cited; this document does not rerun tests or claim new results.
**Current decision status:** use the [consolidated owner decision register](phase17-consolidated-owner-decision-register.md), including the owner-approved P04-01 Option A metadata-only architecture decision. Approval is not implementation or acceptance evidence.

## 1. How to read this matrix

- **APPROVED** means owner-approved architecture/policy, not implemented.
- **PROPOSED** means a design or criterion awaiting review/implementation authorization.
- **PENDING OWNER DECISION** means the referenced P item is unresolved.
- **NOT TESTED** means no adequate evidence is recorded.
- **BLOCKED** means known evidence prevents acceptance or a required gate cannot pass yet.
- **VERIFIED** means the specific bounded behavior was demonstrated in the named evidence environment; it does not imply broad production support.

Test environments must be isolated fixtures. Configured MySQL, production-like data and real identities are not mutation-test targets. Historical prototype evidence is not silently upgraded into current production verification.

## 2. Owner decisions and architecture gates

| Requirement | Test type / environment | Acceptance criterion | Evidence / source | Status |
|---|---|---|---|---|
| DA-01 single-node and multi-node target | Owner decision review | Both topologies remain target directions; no support claim without tests | Owner matrix | APPROVED |
| DB-01 MySQL 8+ target | Owner decision review | MySQL 8+ is selected production target; exact tested floor still evidenced | Owner matrix | APPROVED |
| HS-01 cPanel and VPS target | Architecture review | Both target profiles documented; platform guarantees not inferred | Owner matrix; readiness report | APPROVED |
| DB-02 shared authoritative Central MySQL and per-node readiness | Architecture/integration | Every node uses same authority; local caches/release identities; independent readiness | Owner matrix | APPROVED |
| P-01 Hybrid Primary+backup first release / future HA direction | Policy review | First release single Primary+backup; no HA/replica/failover implementation claim | Owner matrix | APPROVED |
| P-02 Central MySQL row lease architecture | Policy review | DB row lock direction, lease and fencing concepts, no mandatory Redis | Owner matrix | APPROVED |
| P-03 lease policy | Policy review | 120s duration, 30s renewal, server time, verified owner/fence, monotonic token, bounded backoff | Owner matrix | APPROVED |
| P04-01 metadata-only plugin architecture | Owner decision review | No third-party PHP in Host; plugin packages excluded from Host Composer graph; metadata/data only; fixed Core-owned handlers | Consolidated owner decision register, Section 14 | APPROVED — architecture only |
| P-04 full security acceptance | Laravel/Composer integration + independent owner/security review | Forbidden plugin code cannot enter or execute in Host; every entrypoint fails closed; stale/untagged artifacts rejected before side effects; required negative tests pass | P-04 readiness report, roadmap P04-01A through P04-05 | BLOCKED — P-04 NO-GO |
| P-05 audit catalog and CLI actor | Audit contract review | Closed event catalog, bounded fields, actor and transaction rules | Owner register §12 D1–D5 approved as policy; source/physical acceptance remains separately gated | APPROVED — policy only |
| P-06 required nodes and orchestration | Deployment integration | Inventory and all-node readiness barrier | Owner register §13 D1–D8 approved as policy; Runtime Acceptance remains unverified | APPROVED — policy only; runtime NOT TESTED |
| P-07 database support evidence | Isolated DB integration | Only the stated engine/PHP/Laravel tuples qualify; broader production support requires its own evidence | Owner register accepts Run #5 exact matrix; other engines/versions and production remain unqualified | VERIFIED — exact matrix only |
| Earlier three-table vs expanded schema reconciliation | Architecture review | Identity/state and generation/lease mappings are explicit; no schema is implemented before approval | Activation-state decision record and consolidated architecture spec | PROPOSED |
| Exact activation/lease/node/artifact schema | Schema review | All keys, constraints, collation, indexes, timestamp and rollback decisions approved | Consolidated architecture spec; every listed item remains unapproved | PROPOSED |
| Revised supplemental stage ordering | Roadmap review | Stage 17.2 preserved; dependencies and gates approved before implementation | Consolidated roadmap | PROPOSED |

## 3. Existing package and prototype evidence

| Requirement | Test type / environment | Acceptance criterion | Evidence | Status |
|---|---|---|---|---|
| Composer discovery allowlist and metadata-only behavior | Package tests/source inspection | Only type `master-core-plugin`; no provider execution during discovery | Runtime contracts and package tests summarized in P-04 readiness | VERIFIED |
| Manifest identity/provider auto-discovery validation | Package tests | Invalid identity/provider metadata rejected; plugin provider excluded from Laravel auto-discovery | Contract-hardening report: 32 bounded checks | VERIFIED |
| Duplicate plugin ID rejection | Package test | Registry rejects duplicate immutable IDs | Runtime package tests/readiness report | VERIFIED |
| Deterministic dependency ordering | Package test | Declared dependencies ordered deterministically; invalid closure rejected | Runtime package tests/readiness report | VERIFIED |
| Descriptor default inactive | Package test/source | Newly discovered descriptor is inactive by default | Runtime contract/readiness report | VERIFIED |
| Stage 17.2 host metadata guard | Host bootstrap test | Guard validates/refreshes PackageManifest after Application creation; normal providers retained | Stage 17.2 integration and retained smoke evidence | VERIFIED |
| Declarative schema/handler canonical validation | Prototype tests | Strict schema, identity, digest, conflicts and generation checks reject invalid contribution data | Contract-hardening report: 32 bounded prototype checks | VERIFIED |
| Selected Laravel HTTP/Console and route-cache lifecycle fixtures | Integration prototype | Fixture lifecycle, route cache, events and schedule registration behave as reported | Declarative prototype report: 16 fixture checks; activation/handlers use adapters | VERIFIED |
| SQLite activation snapshot interleaving | Isolated SQLite WAL harness | Reader snapshot coherent across writer commit; fresh snapshot sees next generation | Final assessment: 10 checks passed; custom SQLite harness, not production repository | VERIFIED |
| Core-owned registration boundary is mandatory in production | Security integration | Every route registration path and cached dispatch has trusted owner/activation guard | Prior bypass reproduced; no production boundary | BLOCKED |
| Production activation repository and trusted snapshot | Host integration | Reads one consistent authoritative state/generation snapshot and fails closed | Readiness report: no production repository | BLOCKED |
| Production route guard | Laravel HTTP/Console integration | Current authority rejects stale, untagged, missing, inactive and invalid routes before execution | Readiness report: no production route guard | BLOCKED |
| Production active-provider adapter | Laravel lifecycle integration | Runs only explicitly active validated contributions in safe mode and dependency order | Readiness report: no production adapter | BLOCKED |
| Production artifact publication/readiness protocol | Cache/deployment integration | Fenced complete route/config set and per-node readiness; mixed set remains unavailable | P-04 remains pending; no production publisher | BLOCKED |
| Arbitrary PHP rollback/sandbox | Security model | No unsupported rollback/sandbox guarantee | Same-process side effects demonstrated as limitation | BLOCKED |
| Stale/untagged cached plugin route rejection in production | Laravel route-cache integration | Rejected plugin never executes via prior route artifact | Untagged stale route bypass was reproduced in earlier prototype | BLOCKED |
| Queue contributions | Contract/security review | No queue contribution is treated as supported or executable without an approved guarded contract | Readiness report: queue contributions unsupported | BLOCKED |
| Central MySQL 8+ snapshot/locking/fencing | Isolated MySQL integration | Coherent snapshot and transactional lease/fence under concurrency | No production MySQL integration evidence in readiness report | NOT TESTED |
| MariaDB support | Isolated integration | Explicitly supported only if included and fully verified | No approval/evidence recorded | NOT TESTED |
| Real multi-node cache publication/readiness | Multi-node deployment test | No stale node promotes; all required nodes report same release/generation | Not exercised | NOT TESTED |
| cPanel and VPS target qualification | Platform acceptance | Safe behavior verified on each claimed hosting profile | Not exercised | NOT TESTED |
| Audit lifecycle catalog and CLI actor contract | Audit/security review | Approved events and actor attribution with bounded metadata | Owner register §12 D1–D5; dedicated Runtime Audit source exists, physical acceptance pending | APPROVED — policy; physical NOT TESTED |

## 4. Security and failure acceptance plan

The following are required criteria, not completed results:

| Requirement | Test type / environment | Acceptance criterion | Status |
|---|---|---|---|
| Fail closed on absent/unavailable/corrupt activation state | Isolated integration + failure injection | No third-party callback or route; Core remains available; no secret leakage | PROPOSED |
| Inactive, unknown, incompatible, identity-mismatched plugin | Unit/integration | Provider never executes; route dispatch denied | PROPOSED |
| Safe mode precedence | HTTP and Console integration | `MASTER_CORE_PLUGIN_SAFE_MODE=1` prevents all third-party callbacks/routes | PROPOSED |
| Generation/activation snapshot coherence | Concurrent DB integration | Snapshot wholly before or wholly after a lifecycle commit; never mixed | PROPOSED |
| Generation changes before callbacks | Runtime integration | Stop remaining plugin callbacks and reject stale route generation | PROPOSED |
| Lease expiry and renewal | MySQL concurrency integration | Expired owner cannot renew; owner/op/fence validated; strictly greater new fence | PROPOSED |
| Stale lease recovery | Operator/concurrency test | Explicit process/in-flight operation verification; recovery increments fence | PROPOSED |
| Fenced artifact promotion | Race/crash test | Obsolete fencing token cannot commit pointer after newer ownership | PROPOSED |
| Pair publication crash recovery | Fault-injection test | Mixed/missing/hash-mismatched route/config pair is never ready | PROPOSED |
| Provider failure isolation | HTTP and Console integration | Failure is contained per plugin; Core and healthy plugins remain where integrity is intact; no arbitrary rollback claim | PROPOSED |
| Audit confidentiality | Security/API test | No secret, raw trace or sensitive settings in client response/audit metadata | PROPOSED |
| Permission enforcement | Authenticated feature tests | Unauthorized lifecycle action denied server-side; UI hiding is not relied upon | PROPOSED |

## 5. Consolidated test execution record and known blocker

The current `phase17-p04-final-readiness-report.md` records:

- Final isolated SQLite snapshot harness: 10 of 10 checks passed. Two SQLite connections in WAL mode; bounded model only, not production repository or separate-process deployment.
- Plugin Runtime package suite: 25 tests / 79 assertions reported, 23 passed and 2 skipped.
- Root PHP suite: 206 tests / 1,079 assertions, with 1 failure. Failure: `packages/core/audit-logs/tests/Feature/AuditLogsTest.php:331`, expected 14 but got 15.
- Combined reported total: 241 checks/tests, 238 passed, 2 skipped, 1 failed (suites overlap; this is the report's accounting, not a newly recomputed total).
- No MySQL configured database was accessed. No migrations or seeders were run for this assessment.
- UI suite, TypeScript and production build were not rerun for that assessment because application source was not changed in that task.

The Audit Logs failure is a **BLOCKED** regression gate for broader qualification. It is separate from P-04 and must remain separately tracked. Determine its cause under a separately authorized test-only/application correction task; do not alter Audit Logs as part of a plugin design document.

## 6. Release and support gates

Do not claim production readiness, plugin isolation, multi-node support, MySQL concurrency support, cache consistency, HA/failover, or hosting compatibility until:

1. P-04 through P-07 are resolved with owner decisions and evidence.
2. Registration/cache bypasses are eliminated and tested against real Laravel dispatch paths.
3. MySQL 8+ isolated snapshot, lease, fencing and crash tests pass; any additional engine is tested separately.
4. Per-node publication and required-node readiness pass on every claimed topology.
5. cPanel and VPS profiles pass their own acceptance suite, or unsupported guarantees are clearly excluded.
6. Security, failure, permissions, audit and recovery acceptance criteria pass.
7. The known Audit Logs root PHP regression is resolved and the relevant suite passes.
8. A separately authorized implementation and release review accepts the evidence.

## 7. Companion documents

- [Architecture specification](phase17-consolidated-architecture-specification.md)
- [Owner decision register](phase17-consolidated-owner-decision-register.md)
- [Implementation roadmap](phase17-consolidated-implementation-roadmap.md)
- [Current detailed readiness report](phase17-p04-final-readiness-report.md)

## 8. Part 17.0 contract freeze review — 2026-12-02

This section is the current bounded Part 17.0 adjudication. It does not supersede the separate acceptance rows for P-04 through P-07 or the technical acceptance gates of Parts 17.2 and 17.3.

| Requirement | Test type / environment | Acceptance criterion | Current evidence | Status |
|---|---|---|---|---|
| C1 — qualified support claims | Owner decision + source/document review | Composer requirements are not represented as tested support; exact qualified tuples and local evidence are separated. | Owner Register §23.1; P-07 Run #5 remains exact MySQL 8.4.13 / Laravel 12.x / PHP 8.3.37, 8.4.28, 8.5.12; local focused run PHP 8.4.27 / Laravel 12.71.0 is bounded only. | APPROVED — POLICY; documentation recorded |
| C2 — compatibility axes | Source/document review + bounded unit evidence | Runtime API 1.0.0, manifest schema 1, PHP and Laravel compatibility remain separate; no product Core min/max gate; mismatch fails closed. | `PluginApiVersion`, manifest validator and `VersionConstraint` source; API mismatch is ineligible. Added unknown/future-range unit assertions. | APPROVED — POLICY; source verified |
| C3 — constraint grammar | Unit tests and exact source review | Only implemented bounded syntax; SemVer prerelease/build/bounds documented; malformed and unsupported syntax fails closed. | `VersionConstraintTest` plus dependency/SemVer/lifecycle unit selection: 33 tests, 132 assertions, 0 failures, 0 skips. Corrected empty comma-term acceptance. | VERIFIED — bounded parser contract |
| C4 — API/error policy | Unit tests, source review and isolated HTTP acceptance | Seven approved protected unknown-field routes return their endpoint-specific 422; anonymous 401 and missing-grant 403; sentinel suppressed. | Current `C4StatefulSessionHttpTest.php` and recorded 1 test / 208 assertions pass with real session/RBAC; historical failed attempts and unintended SQLite SELECT remain disclosed. PHPUnit does not verify CSRF rejection. | VERIFIED — bounded seven-case HTTP scope |
| RBAC explicit Runtime Audit access | Unit source and focused regression | Core Super Admin ordinary grants remain; Runtime Audit requires explicit assignment and cannot be implicitly granted/aliased; API still requires both abilities. | Resolver, registry and assignment resolver; prior focused test record plus current resolver unit selection. No user/role assignments changed. | VERIFIED — bounded source/unit scope |
| Data-only boundary and trust separation | Static Runtime source review + unit evidence | Plugin code is not loaded/executed; signature, trust, approval, activation, cache readiness and execution remain separate. | Current Runtime source has no plugin-directed include/eval/dynamic class/callback/queue/migration registration path; strict manifest keys exclude executable metadata. Bootstrap result fixes cache/execution false. | VERIFIED — source contract only; not P-04 acceptance |
| Downstream dependency classification | Architecture review | Part 17.2 and 17.3 acceptance stays separate from Part 17.0; no technical acceptance is inferred. | Exact dependency boundary recorded in architecture specification §11.5. | VERIFIED — documentation boundary only |
| Whole Part 17.0 100% acceptance | Combined policy, source compatibility and bounded safe regression evidence | All mandatory 17.0 contract-freeze criteria evidenced; downstream physical/operational gates remain separate. | Owner register §23; historical focused tests; seven-case C4 pass; `Part-17-0-Provider-Consumer-Contract-Signoff.md` source matrix and dated documentation reconciliation. | VERIFIED — PART 17.0 PASS, bounded contract freeze only |

At the earlier review point, the Part 17.0 report recorded failed HTTP attempts and an unintended failed read-only query against PHPUnit's in-memory SQLite database. No persistent database query, migration, DDL or DML occurred then. The later isolated C4 acceptance and contract sign-off are recorded in the current rows and dated update below.

**2026-12-02 final evidence update:** The preceding incident narrative remains historical. The later stateful-session C4 run passed seven protected cases plus 401/403 controls (1 test, 208 assertions); PHPUnit CSRF rejection remains unverified. Current provider–consumer sign-off found no implemented contract mismatch. **Part 17.0 PASS is bounded to contract freeze and architecture finalization.** Current Runtime Audit migration/read source exists; physical acceptance remains a paused Part 17.2 gate. Trusted cache publication and P-04 remain downstream, NO-GO; execution stays disabled.
