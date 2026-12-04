# Phase 17 Ã¢â‚¬â€ P-04 Final Production Readiness Assessment

**Project:** Laravel Master Core

**Assessment type:** Consolidated, evidence-driven verification; no production implementation

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** human independent review is removed project-wide; Claude AI-assisted security audit is the accepted review approach. Security testing and audit evidence remain mandatory. Historical reviewer language in this report is not a current blocker.

**Decision:** **NO-GO for production implementation**

**Owner decision update — 2026-11-30:** Runtime DDL schema-policy principles are approved, but exact DDL remains an unaccepted proposal; see [Runtime DDL Contract Proposal](phase17-runtime-ddl-contract-proposal.md) and Owner Decision Register §19. This does not change P-04 NO-GO, P04-02C NOT ACCEPTED, P-05 implementation/acceptance pending, P-06 Runtime Acceptance pending, or any R4 position. No database or migration operation is authorized.

**P-04 status:** **PENDING** under the current owner approval matrix

## 1. Executive decision

The architecture is **not ready for production implementation**. Several bounded contract and prototype checks pass, including strict declarative validation, canonical manifest generation, selected actual Laravel 12 lifecycle exercises, and the SQLite snapshot experiment added for this assessment. Those checks do not establish an integrated production runtime.

Production-critical pieces are still absent from the current package: activation persistence and a trusted activation snapshot repository, an active-provider/contribution adapter, route guards in the application, lease locking/fencing, and a production cache publication/readiness protocol. A previous prototype also demonstrated that an untagged stale cached route can execute. MySQL 8+ concurrency, filesystem promotion/crash recovery, genuine multi-node behavior, and either hosting target have not been tested. The current root PHP suite also has one failure in Audit Logs.

This report authorizes no source changes, schema, migrations, deployment, or lifecycle implementation.

## 2. Existing architecture and evidence inventory

### Owner decisions

`docs/architecture/phase17-owner-approval-matrix.md` records DA-01 (single-node and multi-node are target topologies), DB-01 (MySQL 8+), HS-01 (shared hosting/cPanel and VPS/dedicated), DB-02 (one shared Central MySQL for activation, global generation, coordination, and node readiness), P-01 (hybrid backup/future HA direction), P-02 (Central MySQL row-based lease-lock direction), and P-03 (120-second lease, 30-second renewal, server time, fencing, and bounded exponential backoff with jitter) as approved architectural decisions.

P-04 cache-loading feasibility, P-05 audit event catalog/CLI actor, P-06 required-node inventory/orchestration, and P-07 database support evidence remain pending. P-01's backup frequency/schedule, retention, RPO/RTO, restore drills, and failover operations remain unresolved. Policy approval for P-02/P-03 does not mean an implementation has been tested or authorized.

### Current package contracts and Stage 17.2

Source inspection found:

- Composer discovery in `packages/core/plugin-runtime/src/Discovery/ComposerPluginDiscovery.php` selects installed packages whose type is exactly `master-core-plugin`; it reads metadata/manifests as data and does not instantiate provider classes.
- `PluginManifestValidator` checks package/manifest/provider identity and forbids plugin Laravel provider auto-discovery metadata.
- `PluginRegistry` rejects duplicate immutable plugin IDs; `PluginDependencyResolver` orders declared plugin dependencies deterministically. These operations do not activate or persist plugins.
- `PluginDescriptor` defaults to inactive. `PluginProvider` declares `register()` and `boot()` callbacks; `PluginContext` contains identity/version/API data only and provides no registration capability.
- `PluginRuntimeServiceProvider` binds only the registry/catalog. No activation repository, activation snapshot, lifecycle command, lease implementation, artifact publisher, route guard, or active-provider adapter was found in application/package source.
- Stage 17.2 is the existing `PluginProviderMetadataGuard::validateAndRefresh(...)` call in `bootstrap/app.php`. It validates Composer provider metadata and refreshes Laravel's package manifest if needed. It does not query activation state, run plugin callbacks, or select plugin route/config artifacts.

### Existing P-04 evidence reviewed

Reviewed current repository versions of the Phase 16 proposal, Phase 17 implementation plan, owner matrix, activation-state decision record, feasibility/acceptance plan, alternative architecture investigation, B+C prototype report/source, registration-boundary investigation/source, declarative-contributions report/source, and contract-hardening report/source. Generated fixture/cache artifacts were enumerated and retained. Existing P-04 runners were not rerun because they write new fixtures into prior evidence directories; the current reports and source were used as retained evidence instead.

Retained report results, not rerun in this assessment:

| Evidence | Previously reported result | Boundary |
|---|---:|---|
| B+C actual Laravel lifecycle and guarded-route prototype | 11 PASS, 0 FAIL, 1 LIMITATION | Fake activation snapshots; untagged route bypass reproduced; arbitrary PHP side effects remain. |
| Core-owned registration-boundary prototype | 11 PASS, 0 FAIL | Test Router/in-memory ownership; direct RouteCollection insertion bypasses interception, though its synthetic dispatch gate denies unowned execution. |
| Declarative contribution prototype | 16 PASS, 0 FAIL | Includes actual Laravel HTTP, Console, generated route-cache, event-dispatcher and schedule-registration fixtures; activation/handlers are prototype adapters. |
| Contract-hardening conformance prototype | 32 PASS, 0 FAIL | Strict bounded fixture checks; selected Laravel 12 integration; no DB-backed authority or production cache publication. |

These report counts are not added to this task's executed test total because the suites overlap and were not rerun here.

## 3. Lifecycle sequence and production boundary

The following shows the **proposed** trusted runtime sequence alongside the implementation boundary currently present. Bracketed evidence labels distinguish runtime facts from unimplemented steps.

```mermaid
sequenceDiagram
    participant C as Composer discovery
    participant L as Laravel bootstrap
    participant G as Stage 17.2 metadata guard
    participant A as Activation authority
    participant R as Core contribution runtime
    participant P as Plugin handlers
    participant H as HTTP / Console dispatch

    C->>C: Read typed plugin packages and validate manifests as data
    Note over C: Implemented; providers are not executed
    L->>G: Create Application, validate/refresh PackageManifest
    Note over G: Implemented in bootstrap/app.php
    L->>A: Read one consistent desired-state snapshot
    Note over A: Not implemented; only simulated/SQLite fixture evidence
    A->>R: Provide generation-bound active descriptors
    Note over R: Not implemented in host package
    R->>R: Validate schema, handlers, conflicts, safe mode, cache generation
    R->>P: Execute only controlled and active contributions
    Note over P: Prototype-only adapters; no production runtime boundary
    H->>R: Recheck trusted ownership and current guards before dispatch
    Note over H: Prototype-only guard; one prior untagged stale route bypassed it
```

Laravel 12 HTTP and Console bootstrap order, route-cache loading, and callbacks were exercised in isolated prototypes. They used fake activation snapshots or fixture adapters; they did not prove that the current application performs the proposed sequence. The current host does not execute third-party plugin providers, which preserves the existing safe exclusion but does not fulfill a production plugin lifecycle.

## 4. Consolidated assessment matrix

### A. Declarative plugin contract Ã¢â‚¬â€ **PASS (prototype evidence)**

The retained contract-hardening run reports 32 bounded checks covering schema v1, exact fields/types, missing/unknown/null/malformed/oversized input, trusted plugin/package identity, contribution ownership/generation, duplicate IDs, route/command/event/schedule collisions, handler type/version, inactive/package-mismatched plugins, deterministic canonical output, SHA-256, generation/catalog drift, publication failure, and dispatch guards. It rejects unsupported schema versions rather than upgrading them. Queue contributions are not in the tested schema and remain unsupported. This is a prototype contract, not current production behavior.

### B. Registration and execution security Ã¢â‚¬â€ **FAIL for a production-ready boundary**

The registration-boundary prototype rejected direct Route facade and Router calls in its instrumented test Router. It also showed that direct `RouteCollection::add()` bypasses registration interception. Its separate synthetic ownership check denied dispatch of that unowned route. However, the B+C cached-route prototype explicitly reproduced an untagged stale route that remained callable after activation rejection. There is no integrated, mandatory Core-owned registrar or production dispatch guard in current source. Therefore it is not established that every route entry point is owned and guarded.

Provider exception tests can discard staged route collections in their fixture. They do not roll back arbitrary same-process effects such as container bindings, globals, listeners, scheduled tasks, filesystem writes, queued work, or external I/O. No sandbox is claimed. Queue registration/dispatch has no approved contribution contract and must be treated as unsupported until separately guarded.

### C. Laravel lifecycle integration Ã¢â‚¬â€ **LIMITATION**

Actual Laravel 12 HTTP and Console kernels were bootstrapped in fixtures. The B+C prototype tested an adapter callback before dispatch and provider boot ordering; the declarative and contract-hardening prototypes used actual `route:cache` and a fresh app to load a generated route artifact. Actual event dispatcher invocation and scheduler registration were also exercised in fixtures. Activation and plugin handlers were fake/Core adapters. No current active-provider adapter exists, and no real plugin provider was executed by these tests. The production lifecycle is therefore not accepted.

### D. Database-backed activation snapshot Ã¢â‚¬â€ **PASS for bounded SQLite fixture; MySQL NOT TESTED**

The new assessment script, `docs/architecture/prototypes/phase17-p04-final-assessment/sqlite-snapshot-assessment.php`, created a unique SQLite WAL database under its own `run-*` directory. It models a subset of the proposed singleton-generation/plugin-row shape; it is not a production schema or migration.

Final SQLite result: **10 PASS, 0 FAIL**. It verifies generation initialization and monotonic increments, atomic multi-plugin state changes within one generation, a two-connection reader snapshot held across a writer commit, a fresh snapshot after commit, rollback after injected failure, duplicate identity/check rejection, malformed and stale-row rejection, package mismatch/unknown identity exclusion, missing singleton fail-closed behavior, and rollback when an uncommitted connection is closed. The reader/writer interleaving uses two SQLite connections in one process with WAL; it is not a separate-process contention test and does not validate production repository code. An earlier harness iteration reported 7 PASS/2 FAIL because of two assessment-script assertion/order mistakes (a strict array comparison and checking state after the intentional corruption fixture). Those harness errors were corrected; the final harness run passed 10/10. The earlier uniquely named fixture databases remain preserved under the assessment directory.

No configured MySQL database was connected to, created, or changed. MySQL 8+ transaction isolation, locking, server time, row-lock contention, deadlock recovery, HA/failover, and MariaDB behavior are **NOT TESTED**. No migration was created or executed.

### E. P-02 lease lock and P-03 fencing Ã¢â‚¬â€ **NOT TESTED as implementation**

The approved policy is documented, and prior fake/sequential prototypes modeled stale-owner rejection. There is no row-based lease implementation in source. No Central MySQL concurrency, 120-second expiration, 30-second renewal, server-time calculation, retry, takeover, fencing at side-effect boundaries, or outage behavior was exercised against a database. Approval of the policy is not test evidence.

### F. Manifest and cache integrity Ã¢â‚¬â€ **LIMITATION**

Prototype tests verify canonical bytes/digest, handler-catalog fingerprints, generation checks, in-process publication pointer retention on injected failure, and an actual Laravel-generated route-cache fixture loaded by a fresh fixture app. This establishes neither filesystem atomic rename nor a database-backed publication pointer. No route/config pair promotion, crash during pair publication, symlink/path attack matrix, immutable artifact provenance, stale release rejection in Laravel, or no-fallback guarantee was tested end to end. In-process atomic selection, filesystem atomic rename, DB pointer atomicity, and distributed publication are distinct and remain unproven.

### G. Single-node and two-node consistency Ã¢â‚¬â€ **NOT TESTED**

No real application node was provisioned. Prior in-memory node/readiness examples are simulations only. There is no two-node shared Central MySQL exercise, independent local cache/release validation, all-node readiness barrier, node outage, or restart/recovery test. No multi-node support claim is justified.

### H. Failure isolation and recovery Ã¢â‚¬â€ **LIMITATION**

Synthetic failures cover inactive/missing/stale/safe-mode/unavailable snapshots, malformed contributions, unknown handlers, build/publication failures, and selected route/handler exceptions. Actual Laravel fixture dispatch proved a prototype stale route can be rejected while a Core route returns 200. These tests do not inject failures through a production adapter, database outage, filesystem writer, provider process boundary, queue handler, or actual deployment recovery. Arbitrary PHP side effects are not rollbackable. Queue dispatch remains unsupported; event and scheduler adapter coverage is fixture-only, and the scheduled callback was registered but not time-executed.

### I. Audit and observability Ã¢â‚¬â€ **NOT TESTED / contract pending**

No activation lifecycle mutation or production audit event was performed. P-05's event catalog and CLI actor attribution remain pending. Sanitized plugin/node/release/generation/stale-owner diagnostic completeness and secret redaction for production lifecycle failures have not been accepted against an implementation. Existing audit history was not modified.

### J. Deployment readiness Ã¢â‚¬â€ **NOT TESTED**

- **Shared hosting/cPanel:** no real environment test for permissions, rename semantics, worker availability, scheduler invocation, interrupted deploys, or Central DB connectivity.
- **VPS/dedicated:** no concurrent workers/deployments, shared Central DB, cache publication, node readiness, restart, or recovery exercise.

Both are approved target environments, not verified support claims. P-01 backup/HA operations also remain partly unresolved; automatic failover, replication, and HA were not tested.

### K. Regression Ã¢â‚¬â€ **FAIL (one unrelated current root PHP test)**

- Plugin Runtime package PHPUnit: **25 tests, 79 assertions; 23 passed, 2 skipped, 0 failed**. Run with `--do-not-cache-result`; the pre-existing `.phpunit.result.cache` hash remained unchanged.
- Root Laravel PHP suite: **206 tests, 1,079 assertions; 205 passed, 1 failed**. Failure: `MasterCore\AuditLogs\Tests\Feature\AuditLogsTest::test_date_only_filters_cover_full_utc_days_with_combined_filters_and_pagination` at `packages/core/audit-logs/tests/Feature/AuditLogsTest.php:331`, expected total 14 but got 15. This assessment did not change or investigate that Audit Logs behavior.
- Commands: `php.exe vendor/phpunit/phpunit/phpunit --configuration packages/core/plugin-runtime/phpunit.xml --do-not-cache-result`; `php.exe vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --do-not-cache-result`; and `php.exe docs/architecture/prototypes/phase17-p04-final-assessment/sqlite-snapshot-assessment.php` (using `C:\newserver\xampp2\php\php.exe`).
- Combined current-run total: **241 test/check cases Ã¢â‚¬â€ 238 PASS, 2 SKIPPED, 1 FAIL** (10 SQLite checks + 25 package tests + 206 root tests). PHPUnit assertion total: 1,158; the SQLite harness uses explicit assertions but does not report an assertion counter.
- UI tests, TypeScript, and production build were not run: this assessment changed no application/frontend source, and no plugin UI exists in the current supported runtime.
- PHP syntax check for the new SQLite assessment script passed. `git diff --check` reported no whitespace errors; Git emitted CRLF-to-LF working-copy warnings for pre-existing modified files.

## 5. Exact status count

This matrix counts 20 decision-relevant acceptance areas once each; it does not add overlapping historical prototype test cases.

| Status | Count | Areas |
|---|---:|---|
| **PASS** | 4 | Declarative schema validation; canonicalization/handler checks; SQLite snapshot fixture; Plugin Runtime package tests (with 2 skipped). |
| **FAIL** | 2 | Untagged stale route execution in prior synthetic cache prototype; current root PHP suite's Audit Logs test failure. |
| **NOT TESTED** | 10 | MySQL; actual lease/fencing implementation; production activation runtime; filesystem/DB cache promotion and crash recovery; real two-node consistency; lifecycle audit/observability; cPanel; VPS; actual host safe-mode behavior; UI/TypeScript/build. |
| **LIMITATION** | 4 | Arbitrary PHP side effects; actual Laravel lifecycle uses fake adapters; prototype cache artifacts are not production publication; event/schedule/queue dispatch coverage is incomplete or unsupported. |
| **Total** | **20** |  |

Test-run counts above are separate: 238 pass, 2 skipped, 1 fail, across 241 test/check cases. The status matrix includes architecture criteria and should not be summed with test totals.

## 6. Failure isolation, audit, and recovery conclusions

Validated declarative data can be rejected before a prototype handler is called, and the fixture can retain the previous in-process manifest pointer when candidate construction/publication fails. The B+C prototype also showed that staging route registration is insufficient to roll back arbitrary PHP state changes. Recovery from actual plugin activation failures is not implemented. The Phase 17 plan's safe-mode runbook, operator lease recovery, all-node readiness, process restarts, and sanitized audit requirements remain proposed and untested.

No sensitive environment configuration was read for this assessment. No real user, role, permission, settings, audit, or plugin state was accessed or changed.

## 7. Required owner decisions and production blockers

Before implementation or a support claim, resolve and approve together:

1. **P-04:** implement and verify the owner-approved P04-01 Option A metadata-only boundary, exact Laravel cache-loading/artifact contract, mandatory ownership enforcement, and acceptance criteria after the known untagged-route failure. The architecture choice is approved; design, implementation, and acceptance evidence remain outstanding.
2. **P-05:** lifecycle audit event catalog, transaction semantics, and CLI/non-user actor attribution.
3. **P-06:** authoritative required-node inventory and orchestration/readiness barrier.
4. **P-07:** tested DB/framework/PHP support matrix and database-specific evidence.
5. Exact persistence schema, immutable identity/collation rules, migration/rollback/recovery plan, activation API/CLI boundaries, and stage reconciliation; the activation-state schema remains proposed.
6. P-01 operational backup schedule/frequency, retention, RPO/RTO, restore-drill acceptance, and future failover operations.
7. Identity/version/reference/hash change and reactivation policy; diagnostic retention/redaction policy; explicit support or exclusion for long-lived workers and any future Octane use.

Implementation acceptance must then include: real disposable MySQL 8+ concurrency tests; current-host HTTP and Console adapters; mandatory route/command/event/scheduler/queue policy; guarded fresh-process route/config cache consumption; crash and stale-fence side-effect tests; and at least two isolated nodes on each claimed deployment/hosting topology. SQLite and one-process simulations cannot satisfy those acceptance gates.

## 8. Final GO/NO-GO recommendation

**NO-GO for production implementation and production-readiness claims.** A confirmed untagged-route bypass, absent production activation/runtime/lease/cache components, untested MySQL and multi-node behavior, untested deployment environments, unresolved owner decisions, and one current root PHP test failure prevent a GO decision.

**P-04 remains PENDING.** The assessment provides evidence for review; it does not create another implementation roadmap or authorize migrations, bootstrap changes, production cache commands, lifecycle APIs, provider execution, or deployment automation.

## 10. P04-01 owner decision update

The Project Owner subsequently approved **P04-01 Option A Ã¢â‚¬â€ Metadata-only Plugin Architecture**. The consolidated owner decision register, Section 14, is authoritative for the complete decision. This supersedes the earlier statement that the P-04 architecture choice itself is pending. It does not change the **P-04 NO-GO** recommendation: implementation, entrypoint enforcement, negative security tests, installed-package/runtime verification, and independent acceptance evidence remain outstanding. In-process third-party PHP plugin proposals are superseded wherever they conflict with P04-01. No implementation or operational action is authorized by this update.

## 9. Assessment files and preservation record

Created for this task:

- `docs/architecture/prototypes/phase17-p04-final-assessment/sqlite-snapshot-assessment.php` Ã¢â‚¬â€ isolated SQLite-only snapshot/persistence harness.
- `docs/architecture/prototypes/phase17-p04-final-assessment/run-*/` Ã¢â‚¬â€ unique SQLite database files retained for each run, including initial harness iterations and the final passing run. No cleanup was performed.
- `docs/architecture/phase17-p04-final-readiness-report.md` Ã¢â‚¬â€ this consolidated report.

Only these new assessment artifacts were created by this task. Production source, `bootstrap/app.php`, Composer files, dependencies, vendor files, migrations, configured databases, real application data, and all earlier evidence artifacts were left unchanged. The Stage 17.2 package-cache hashes and pre-existing package PHPUnit cache hash matched their pre-test values. No database connection to MySQL, migration, seeder, stage, commit, push, reset, clean, or deletion was performed.

## 11. P04-02A release-integrity design update Ã¢â‚¬â€ 2026-11-29

The canonical security architecture now contains the P04-02A release-integrity and trust-anchor design. It specifies a signed complete release inventory, Composer graph and generated-artifact policy checks, pre-bootstrap ordering for HTTP and CLI, fail-closed recovery, isolated local/CI negative fixtures, production-only controls, and the N01Ã¢â‚¬â€œN18 proposed negative acceptance matrix. RSA-3072/SHA-256 is recorded as a technical recommendation only; no new owner decision or approval is inferred.

**Design disposition:** DESIGN COMPLETE Ã¢â‚¬â€ READY FOR IMPLEMENTATION AUTHORIZATION, WITH BLOCKED HOST DEPENDENCIES. P04-02B through P04-02E remain **NOT STARTED / AWAITING SEPARATE IMPLEMENTATION AUTHORIZATION**. P04-01B remains **DEFERRED Ã¢â‚¬â€ UNTIL HOSTING QUALIFICATION**. Host key custody, active-release authority, independently protected verification trust anchor, immutable release controls, OPcache/process lifecycle, and recovery remain unverified and cannot be established by local Windows/XAMPP evidence. The application-level verifier is not a PHP sandbox and cannot protect itself where its code, key, active pointer, or PHP runtime is mutable.

This design does not change P-04 **NO-GO**, enable plugin activation/execution, or claim implementation, test, deployment, or production acceptance. No code, Composer, Vendor, tests, database, migration, hosting setting, or Git state was changed; no tests or operational commands were run.

## 13. Part 17-A approved Operator Authority Contract â€” 2026-11-29

The owner approved six policy decisions: role-based authority may be held by one person while responsibilities remain logically separate (no people are named); the operator-controlled Trust Set stays outside the release, is not writable by PHP-FPM/workers/runtime, receives integrity verification through an independent protected channel, and cannot be selected by arbitrary manifest key path; release signing is separate from runtime and private signing keys stay outside repository/runtime; key rotation is operator-controlled with pretrusted new keys, bounded overlap, and fail-closed revocation; deployment and runtime identities have separate duties, with actual identities/permissions awaiting host evidence; and cPanel qualification/provider contact remain deferred to the approved Hosting phase while local XAMPP/CI work continues.

These decisions satisfy the **policy-decision portion only** of R1-03 prerequisite step 1. R1-03 remains **NOT IMPLEMENTED OR ACCEPTED**. Production names, key IDs/fingerprints/locations, trust-set version/digest, identities, permissions, and host capabilities remain unresolved. Maintain the approved R4 sequence: operator/hosting design evidence; R1-03; R1-05; R1-04; P04-02C; R1-02 focused tests; R1-06/R1-07; P04-02D/E; independent P-04 review; P-06 Runtime Acceptance. The standalone P04-02B-R4 file was not found; the detailed dated decision addendum is in the canonical security architecture.

Signature validity, trust-anchor integrity, release signer identity, publisher trust, release authorization, and plugin activation/execution authorization are distinct. A trusted release signature never authorizes plugin activation or execution. P-04 remains **NO-GO**; activation/execution remain **DISABLED**; cPanel qualification remains deferred.

## 12. P04-02B implementation update Ã¢â‚¬â€ 2026-11-29

The owner authorized bounded implementation of the P04-02B verifier foundation. `bootstrap/release_integrity.php` is directly invoked from `public/index.php` before maintenance PHP/Composer and from `artisan` before Composer. It validates canonical manifest structure, fixed RSA-3072/SHA-256 signature, externally supplied release/key identities, safe declared paths, and declared SHA-256 digests. Required-mode failures stop with generic HTTP 503 or CLI exit 78. Existing `.env` `APP_ENV=local` is recognized before Composer as **NON-PRODUCTION-UNVERIFIED**; it cannot satisfy or report production verification.

Focused validation passed under PHP 8.4.27: **20 tests, 162 assertions, 1 skipped** (Windows did not permit creation of the isolated symlink fixture). Syntax checks passed for the verifier, both entrypoints, and focused test file. The default PHP 8.3.35 PHPUnit attempt stopped at the installed platform guard before tests; the supported 8.4.27 interpreter was then used. No Composer command was run.

**P04-02B disposition: IMPLEMENTATION COMPLETE WITH BLOCKED DEPENDENCIES.** The signed manifest format and verifier are a foundation; no production manifest or independent trust anchor was created. Required mode deliberately rejects with `inventory_policy_unavailable` after cryptographic verification because the complete initial artifact inventory cannot yet be asserted. Complete inventory discovery, Composer graph/generated-artifact enforcement (P04-02C), full negative matrix/CI integration, production key custody, immutable release and active-pointer controls, and host qualification remain outstanding. Current tests do not establish production security. P-04 remains **NO-GO**; plugin activation/execution remain disabled.

Only `bootstrap/release_integrity.php`, `public/index.php`, `artisan`, `tests/Unit/ReleaseIntegrityVerifierTest.php`, and this dated report update were changed in this implementation. Inherited `bootstrap/app.php`, Composer, and other workspace changes were preserved. No Vendor, DB, migration, hosting configuration, deployment, plugin state, or Git history operation occurred.

## 13. P04-02B-R2 security hardening update Ã¢â‚¬â€ 2026-11-29

R2 addresses the bounded R1-01/R1-02 authorization only. `APP_ENV` alone no longer selects unverified mode; an explicit process-level development mode is required, with a separate isolated-test authorization for `APP_ENV=testing`. Invalid/misplaced authorization and production attempts fail closed. Required mode retains precedence. Filesystem calls use a temporary warning handler for one operation, suppress only `E_WARNING`, record a bounded failure condition, and restore the prior handler. HTTP/CLI responses remain generic. Focused PHP 8.4.27 evidence: 33 tests, 267 assertions, 1 Windows symlink-fixture skip; PHP syntax checks passed for the verifier, both entrypoints and the focused test. Permission-based unreadable fixtures were not attempted under this Windows scope. R1-03 through R1-07 remain unresolved/out of scope. The incomplete inventory still causes `inventory_policy_unavailable`; P04-02C and host qualification remain blockers. **P-04 remains NO-GO; no production or deployment acceptance is claimed.**

## 14. R1-03 Trust Anchor Independence implementation update â€” 2026-11-29

A bounded local/CI R1-03 implementation is recorded in the canonical security architecture, Section 12. Trust Set v1 replaces the process-configured public-key path with a protected out-of-release Trust Set, expected version and exact-byte SHA-256 digest from the process configuration channel. It validates canonical bytes, key ID lookup, RSA-3072/SHA-256, DER SubjectPublicKeyInfo fingerprints, revoked status, and UTC key validity intervals. `MASTER_CORE_RELEASE_ID` remains separate from manifest identity and is compared before application bootstrap.

Focused PHP 8.4.27 syntax checks passed for verifier, both entrypoints, and focused tests. PHPUnit passed **45 tests / 515 assertions / 2 skipped**, where both skips were unavailable Windows symlink fixtures. This is fixture evidence only. Protected configuration, actual host permissions, active identity authority, filesystem reparse/TOCTOU behavior, immutable release and process/cache lifecycle remain unverified. Required mode still fails closed with `inventory_policy_unavailable`; P-04 remains NO-GO, plugin activation/execution remain disabled, and cPanel remains deferred. R1-03 has not received independent security acceptance.
## 15. R1-05 bounded active-release identity enforcement â€” 2026-11-29

The standalone verifier now validates an externally configured active pointer before Trust Set/manifest verification. Canonical pointer schema v1 binds a release ID and absolute release root; the ID must match the protected process-supplied `MASTER_CORE_RELEASE_ID`, and the resolved pointer root must equal the executing release root. Invalid, absent, symlinked, stale, or mismatched pointer inputs fail closed before application bootstrap. The focused suite passed **50 tests / 564 assertions / 3 skipped** under PHP 8.4.27; skips were disposable symlink fixtures unavailable on this Windows environment. PHP syntax checks passed for the verifier and focused tests.

R1-05 is **IN PROGRESS**. This did not implement pointer publication, release staging/promotion, immutable runtime permissions, worker drain/restart, OPcache handling, or recovery. Those remain deployment/P-06 and host-evidence work. Complete inventory is still unavailable (`inventory_policy_unavailable`), so safe candidate promotion is blocked until P04-02C. No deployment or protected operation was performed. R1-03 remains unaccepted; P-04 remains NO-GO; plugin activation/execution remain disabled; cPanel remains deferred.

### R1-04 Production Packaging Enforcement â€” 2026-11-29

R1-04 package-local production exclusion rules are implemented in `packages/core/plugin-runtime/.gitattributes`. A complete disposable copy of the current Runtime package, with inert environment, backup, development, script and test leak sentinels, was materialized using Composer's actual `ArchivableFilesFinder` filter. The exact candidate contained 75 files: package metadata, routes, the existing Runtime migration, `.gitattributes`, and 71 `src/` PHP files. All expected paths were present, no unexpected paths appeared, 18 exclusion assertions and 7 required-retention assertions passed, and all included file hashes matched the fixture source. Final assertions: **25/25 passed**; no tested secret/config sentinel was present. The candidate and complete SHA-256 manifest are retained at `%TEMP%/LMC-R1-04-verified-05647820d8c341a996c328c6e10c92a2/`.

The first artifact run demonstrated a development-directory leak. Review of the initial path-specific rules also showed unrecognized root paths lacked deny-by-default protection. The final fixture added both development-directory and unknown-root sentinels; after rules were tightened to deny package paths by default and allow only `.gitattributes`, `composer.json`, `routes/`, `src/`, and the existing Runtime migration, both sentinels were excluded. No Composer command or actual package synchronization, Vendor change, database/migration operation, release action, or host operation occurred. The result is local artifact evidence, not production artifact signing, deployment, or host qualification. R1-05 remains **IN PROGRESS**; P04-02C is still the later R4 position 5. P-04 remains **NO-GO** and plugin activation/execution remain disabled.

### P04-02C Complete Inventory and Composer Graph Enforcement â€” 2026-11-30

The verifier implementation now binds complete discovered inventory records (path, type, size, digest) and explicit optional-cache absence to the signed manifest, rejects unsupported and unexpected executable files, and validates root/package Composer metadata, lock versus installed inventory, reserved plugin identities, autoload declarations/maps, scripts, and Composer plugin policy before autoload. Focused PHP 8.4.27 result: **54 tests / 674 assertions / 3 skipped**; all skips were Windows symlink-fixture creation limitations. Verifier and focused test syntax checks passed.

This is local fixture evidence only. The current root Composer graph contains 8 scripts and two enabled Composer plugins without an approved build allowlist; required verification rejects it. Root Composer files and Vendor were not changed. No production release signing, CI integration, Trust Set/host qualification, or deployment evidence exists. P04-02C is not accepted for production, P-04 remains **NO-GO**, R1-05 remains **IN PROGRESS**, and the approved R4 sequence is unchanged. No protected operation was attempted.

### R1-02 Focused Test Completion â€” 2026-11-30

**Disposition: approved non-ACL test coverage completed; full R1-02 acceptance remains BLOCKED on unreadable-file evidence.** R1-02 is R4 position 6, after P04-02C. Its scoped cases are: missing and unreadable file behavior; HTTP and CLI warning disclosure; maintenance-path handling; generic external failure output; filesystem warning-handler restoration; and deterministic warning injection. No production code redesign was needed; the existing R2 verifier behavior was reused.

The current focused PHP 8.4.27 suite passed **56 tests / 711 assertions / 3 skipped**. Evidence includes missing manifest/trust/artifact cases, isolated HTTP and CLI failures before maintenance/autoload, generic external messages with no path disclosure for a missing active-pointer path, direct deterministic `E_WARNING` injection, and restoration of the prior error handler. PHP lint passed for `bootstrap/release_integrity.php`, `public/index.php`, `artisan`, and the focused test. The 3 skipped tests are symlink fixtures unavailable under this Windows environment's permissions.

Unreadable-file behavior has no direct file-read denial fixture. Creating a Windows ACL/security-setting denial is expressly outside this work authorization. Missing-file failures and deterministic native warning handling are covered, but they do not prove unreadable-file behavior. Do not mark R1-02 accepted or advance the sequence on this evidence alone. No ACL, OS permission, key, Trust Set, Composer, Vendor, database, migration, hosting, deployment, or release operation was performed. P-04 remains **NO-GO**; plugin activation/execution remain disabled.

### R1-02 Closure Evidence and R1-06/R1-07 Execution â€” 2026-11-30

**R1-02 focused test criteria: PASS.** A disposable Windows sharing-violation fixture holds the external Trust Set file open with .NET `FileShare.None`; no ACL or permission is changed. The verifierâ€™s actual Trust Set read fails closed as `trust_set_unavailable`. The same locked fixture is exercised through HTTP and CLI: HTTP returns only `Service Unavailable`, CLI returns only `Application release verification failed.`, and maintenance/autoload marker files remain absent. This supplies direct unreadable-file evidence rather than inferring it from a missing-file test. Existing tests cover missing files, maintenance ordering, generic failure output, warning-handler restoration, and deterministic native warning injection.

**R1-06 bounded work:** The existing custom canonical JSON profile is now formalized without adopting RFC 8785. It recursively sorts object keys using PHP string ordering; preserves array order and Unicode code points without normalization; emits UTF-8 with unescaped slash and Unicode; accepts PHP integers in the supported integer range; and rejects floats, resources, invalid UTF-8, and out-of-range JSON integers that decode as floats. Independent fixed expected-byte tests cover nested key order, array order, Unicode, and integer bounds. A disposable RSA fixture verified both directions between PHP OpenSSL and the independent OpenSSL CLI: PHP signature checked by CLI and CLI signature checked by PHP.

**R1-07 bounded work:** A disposable NTFS junction test compares native `is_link()` with `realpath()` resolution and confirms the Trust Set junction path is rejected as `trust_set_unavailable`. On this PHP 8.4.27 Windows host, `is_link()` did not recognize the junction while `realpath()` resolved its target. The standalone verifier now compares each resolved path component with its resolved parent plus the requested child name; redirected components fail closed. The test and fixtures operate only under the isolated temporary directory. No Linux result is claimed.

**Evidence:** Full focused PHP 8.4.27 suite: **61 tests / 806 assertions / 3 skipped**; skips are pre-existing symlink fixtures that this Windows environment does not permit. The junction fixture passed. PHP lint passed for verifier, HTTP entrypoint, CLI entrypoint, and focused test. `git diff --check` reported only line-ending warnings in unrelated pre-existing files; no whitespace errors were reported for this work.

These results close the bounded R1-02 test gap and complete the specified R1-06 vector/interoperability and R1-07 Windows junction checks. They do not accept R1-03, R1-04 production packaging, R1-05, P04-02C production controls, or P-04. Preserve statuses: R1-03 implemented/not accepted; R1-04 local artifact acceptance passed/production not established; R1-05 IN PROGRESS/not accepted; P04-02C bounded implementation and fixture tests passed/production blocked; P-04 NO-GO; plugin activation/execution disabled. R4 order remains unchanged; P04-02D/E security matrix and CI evidence is the next listed position, subject to its prerequisites and separate approved scope.

**Dependency disposition for the approved R1-06/R1-07 scope:** R1-02's focused-test prerequisite now has direct unreadable-file and entrypoint evidence. R1-03's verifier code is reused, but remains implemented/not accepted; no production Trust Set evidence is inferred. R1-04's local package artifact acceptance is reused, with production acceptance still unestablished. R1-05 remains in progress/not accepted; the junction result is a narrow Windows path-check test, not release immutability or promotion acceptance. P04-02C's verifier implementation is the object of the canonicalization and path fixtures; its production graph/signing/host blockers remain. The R1-06/R1-07 results are bounded local/CI test evidence only and do not qualify any upstream production gate.

Final rerun after adding the explicit Windows `is_link()` versus `realpath()` assertion: **61 tests / 807 assertions / 3 skips**, with no PHPUnit warnings. The skips remain the three disposable symlink fixtures unavailable under this Windows environment. Verifier, `public/index.php`, `artisan`, and the focused test all pass PHP lint. The R1-02 unreadable-file evidence, R1-06 vectors/interoperability, and R1-07 junction guard are included in this result.

### P04-02D/E Security Matrix and CI Evidence â€” 2026-11-30

**Scope and dependencies:** P04-02D implements the canonical N01â€“N18 disposable HTTP/CLI negative-test matrix and records rejection points/absence of execution. It depends on P04-02B/C. P04-02E integrates test-only signing and a fixture workflow; it depends on Bâ€“D and must not use production keys or secrets. The exact architecture excludes production-host claims. Local P04 security verification has used PHP 8.4.27. No P04-specific multi-version support matrix is approved in these records. The owner-approved PHP 8.3.37/8.4.28/8.5.12 values belong to the separate P-07 MySQL qualification and are not extended here. The new CI fixture workflow uses PHP 8.4.27 on Ubuntu 24.04 and Windows 2022 as test environments only, not as a supported-runtime declaration.

| ID | Threat / failure | Enforcement and expected failure | Existing/local test evidence | CI and status |
|---|---|---|---|---|
| N01 | Missing release manifest | Pre-bootstrap rejection; no maintenance/autoload | `test_missing_manifest_is_rejected_in_required_mode`, HTTP and CLI entrypoint tests | Included in workflow; hosted run pending â€” TESTED LOCALLY |
| N02 | Invalid signature | Signature validation rejects before artifacts load | `test_invalid_signature_is_rejected` | Included; hosted run pending â€” TESTED LOCALLY |
| N03 | Modified signed artifact | Digest mismatch before autoload | `test_tampered_protected_file_is_rejected` | Included; hosted run pending â€” TESTED LOCALLY |
| N04 | Existing required PHP omitted from inventory | Complete-inventory rejection | `test_manifest_omitting_an_existing_required_php_artifact_fails_inventory` | Included; hosted run pending â€” TESTED LOCALLY |
| N05 | New/unlisted executable PHP | Unexpected executable rejection | `test_unlisted_php_artifact_is_rejected_as_unexpected_executable` | Included; hosted run pending â€” TESTED LOCALLY |
| N06 | Reserved plugin package in Composer graph | Package identity/type policy rejection | `test_signed_reserved_plugin_package_is_rejected_from_composer_graph` | Included; hosted run pending â€” TESTED LOCALLY |
| N07 | Plugin PSR-4 mapping | Autoload policy rejection | `test_signed_plugin_psr4_mapping_is_rejected_from_composer_graph` | Included; hosted run pending â€” TESTED LOCALLY |
| N08 | Plugin classmap entry | Generated-map policy rejection; marker must remain absent | `test_signed_plugin_classmap_entry_is_rejected_before_loader_execution` | Included; hosted run pending â€” TESTED LOCALLY |
| N09 | Plugin eager `autoload.files` entry | Generated-map policy rejection before require; marker absent | `test_signed_plugin_eager_autoload_file_is_rejected_before_require` | Included; hosted run pending â€” TESTED LOCALLY |
| N10 | Composer loader tampering | Signed digest mismatch before Composer | `test_tampered_composer_loader_is_rejected_before_autoload`; loader marker absent | Included; hosted run pending â€” TESTED LOCALLY |
| N11 | Laravel provider/package manifest tampering | Signed digest mismatch before Laravel | `test_tampered_laravel_provider_manifest_is_rejected_before_laravel`; marker absent | Included; hosted run pending â€” TESTED LOCALLY |
| N12 | Bootstrap config cache tampering | Signed digest mismatch before cache consumption | `test_tampered_bootstrap_config_cache_is_rejected_before_cache_consumption`; marker absent | Included; hosted run pending â€” TESTED LOCALLY |
| N13 | Maintenance executes before verification | HTTP verifier precedes maintenance include | `test_http_entrypoint_checks_before_maintenance_and_autoload_in_isolated_fixture` | Included; hosted run pending â€” TESTED LOCALLY |
| N14 | HTTP entrypoint bypass | Generic unavailable response before application includes | HTTP invalid-release and warning-disclosure subprocess tests | Included; hosted run pending â€” TESTED LOCALLY |
| N15 | Artisan entrypoint bypass | Nonzero generic CLI failure before Composer | Artisan subprocess and warning-disclosure tests | Included; hosted run pending â€” TESTED LOCALLY |
| N16 | Unknown/revoked key or Trust Set tampering | Trust Set/key/fingerprint policy fails closed | Unknown, revoked, fingerprint mismatch, digest/version and key-rotation tests | Included; hosted run pending â€” TESTED LOCALLY |
| N17 | Stale active release identity | External identity mismatch rejects release | `test_manifest_release_identity_mismatch_is_rejected` and active-pointer identity tests | Included; hosted run pending â€” TESTED LOCALLY |
| N18 | Recovery selects an unverified prior release | Recovery must reverify candidate and leave pointer unchanged | `test_failed_verification_does_not_change_active_pointer` proves verifier failure does not mutate the pointer only | **BLOCKED:** no recovery implementation exists in this approved scope; R1-05 remains in progress and recovery/P-06 work is not authorized here. No recovery acceptance claimed. |

Cross-cutting local coverage also includes fixed canonical JSON vectors and PHP/OpenSSL CLI signature interoperability (R1-06), Windows NTFS junction/path-component behavior (R1-07), unreadable Trust Set behavior via a disposable exclusive-sharing fixture (R1-02), generic errors, test-only ephemeral keys, metadata-only plugin restrictions, and no activation/execution. No production key, CI secret, database, Composer command, or Vendor operation is used by the matrix.

**P04-02E workflow:** `.github/workflows/phase17-p04-security.yml` runs the focused test file on `ubuntu-24.04` and `windows-2022`, PHP 8.4.27, with test-only PHPUnit 11.5.57, read-only repository permission, and sanitized JUnit artifacts. It does not invoke Composer or require repository secrets. The YAML parsed locally. The workflow has not run on GitHub Actions; hosted CI results are therefore **PENDING**, not PASS. Local equivalent run: Windows 10.0.26200, PHP 8.4.27, PHPUnit 11.5.57; **68 tests, 904 assertions, 3 skipped**, no PHPUnit warnings. Skips are the three symlink fixtures unavailable under local Windows permissions; the separate NTFS junction fixture passed. PHP lint passed for verifier, both entrypoints and the focused test.

**Independent P-04 review prerequisites remain open:** reviewer must assess source and full negative tests, installed-package parity, actual production package artifact exclusions, production Trust Set/signing custody and active identity authority, release immutability and recovery, executed CI evidence on the approved environments, and production-host qualification. Current evidence is source/local fixture plus an unexecuted CI workflow only. R1-03 remains implemented/not accepted; R1-04 local artifact acceptance passed/production unestablished; R1-05 in progress/not accepted; P04-02C bounded implementation/tests passed/production blocked; R1-02 focused test criteria evidenced; R1-06 bounded local pass; R1-07 Windows junction pass/Linux absent. P-04 remains **NO-GO** and plugin activation/execution remain disabled.

**Current P04-02D/E status (supersedes earlier dated planning text):** P04-02D is **PARTIAL**: N01â€“N17 have focused local fixture coverage; N18 recovery evidence is blocked because no recovery implementation is present in scope and R1-05/P-06 boundaries prohibit adding it early. P04-02E workflow definition is **IMPLEMENTED, hosted CI evidence PENDING**; no workflow result is claimed. P04-02D/E are not accepted. The next R4 position is independent P-04 review, but it is not ready while N18, hosted CI, and the preceding production/host evidence remain open.

Final P04-02D local rerun after adding both Laravel `services.php` and route-cache tampering cases: **70 tests / 934 assertions / 3 skips**, no PHPUnit warnings; PHP lint passed for verifier, HTTP/CLI entrypoints, and test file. N11 now covers both `packages.php` and `services.php`; N12 covers config and route cache artifacts. The CI workflow remains unexecuted on hosted runners, so P04-02E evidence is still pending.

### P04-02D/E recovery, hosted CI, and independent-review gap update â€” 2026-11-30

This addendum corrects the earlier wording that characterized all recovery work as out of R1-05 scope. The approved R1-05 criterion does include recovery to a previously fully verified release, with fail-closed rejection of unverified/ambiguous candidates and preservation of active identity and pointer integrity. Recovery cannot safely be implemented/evidenced against the current verifier state: `bootstrap/release_integrity.php` returns `inventory_policy_unavailable` when complete inventory policy is unavailable. It therefore cannot prove that a prior candidate's signature, complete artifact set, and Composer graph are all valid. Recovery now remains blocked by this exact prerequisite; do not bypass it or claim N18 PASS. The existing pointer-unchanged-on-verification-failure test does not demonstrate recovery. Host pointer switching, deployment/runtime identity separation, worker lifecycle and OPcache behavior remain P-06/host evidence.

The workflow has only push and pull-request triggers and no manual dispatch. Its file is untracked in the current working tree and absent from the current GitHub branch revision. No hosted run can evidence this working-tree revision without an authorized revision publication or an authorized repository-side mechanism. No stage/commit/push, repository setting, secret, or external permission change was performed. Hosted status remains **PENDING**; local YAML parsing and local test evidence are not reported as hosted results.

| Independent-review evidence | Current evidence | Remaining prerequisite | Status |
|---|---|---|---|
| Installed-package parity | Source/local fixture evidence | Separately authorized package parity/synchronization and verification; no Composer/Vendor action in this review | OPEN |
| Production release artifact | R1-04 disposable local artifact acceptance | Actual production package artifact, provenance, and deployed identity | OPEN |
| Signing and Trust Set custody | Test-only ephemeral signing; approved operator policy | Production signer/custody authorities and actual protected Trust Set/configuration evidence | OPEN |
| Immutability/runtime writes | Active identity source checks | Host identities, permissions, immutable release/pointer/Trust Set controls and TOCTOU evidence | OPEN |
| Linux/platform filesystem behavior | Windows evidence, including junction pass; three symlink fixture skips | Actual Ubuntu workflow results and platform-specific filesystem evidence | OPEN |
| Host/workers/OPcache | None | P-06 actual-host qualification, worker/scheduler lifecycle, OPcache and readiness evidence | OPEN; R4 position 10 |
| Recovery/N18 | Failure-only pointer non-mutation test | P04-02C must first prove a complete canonical inventory and Composer policy for candidate releases; then direct local recovery fixtures and review | BLOCKED |
| Independent P-04 review | N01â€“N17 local coverage and workflow source | All preceding evidence plus actual hosted CI results; independent reviewer assessment | NOT READY; R4 position 9 |

No tests were rerun during this bounded evidence review. The preserved prior local evidence is Windows 10.0.26200, PHP 8.4.27, PHPUnit 11.5.57: **70 tests / 934 assertions / 3 symlink-fixture skips** (local Windows permission limitation; junction fixture passed). No production, host, key, Trust Set, permission, database, Composer/Vendor, deployment, release-pointer, or Git-history operation was performed. P04-02D/E remain not accepted; P-04 remains **NO-GO**; R1-05 remains **IN PROGRESS / NOT ACCEPTED**; plugin activation/execution remain disabled. R4 sequence is unchanged.

### P04-02C Composer policy investigation addendum â€” 2026-11-30

Read-only root manifest/lock inspection found eight nonempty root Composer script events and two `allow-plugins: true` entries (`pestphp/pest-plugin`, `php-http/discovery`). Current lock has 111 production and 36 development package records; installed metadata has 147 packages and `dev=true`. There are no locked `composer-plugin` types or reserved plugin identities, and neither enabled plugin name is in the current lock. These remain unsafe policy grants; absence from the current graph does not approve future execution. Script/plugin policy sections match `HEAD`; pre-existing root manifest/lock worktree changes were preserved.

Verifier order distinguishes the codes: inventory validation/fallback (`inventory_policy_unavailable`) occurs before Composer graph validation; root scripts and enabled plugins fail later as `composer_script_policy_unavailable` and `composer_plugin_policy_violation`. No production-signed release was available to reproduce the earlier inventory code. Minimum safe production policy is an empty script/plugin allowlist. Owner must decide whether a separate reviewed production manifest removes scripts and disables plugins or propose exact build exceptions. Any exception must identify package, event/command, inputs, side effects, environment, and invocation controls; current verifier implements deny-all, so exceptions need separate policy and verifier authorization. No policy approval is inferred.

Added a disposable test proving enabled `allow-plugins` entries fail closed: **1 test / 18 assertions**, PHP 8.4.27; PHP lint passed. No full suite rerun and no Composer/Vendor operation. Root Composer policy remains blocking; P04-02C and P-04 are not accepted. N18 cannot proceed until complete verification passes for a recovery candidate.

### OD-P04-COMPOSER-01 policy implementation update â€” 2026-11-30

Owner Decision Register Â§16 now records the approved **DENY ALL â€” NO EXCEPTIONS** production Composer policy. Production manifests must have no scripts, no enabled Composer plugins, and no plugin-defined autoload references; violations reject before application autoload. Development Composer workflows remain unchanged. The verifier calls the explicit production validator only after required-mode release inventory verification; its local development branch returns before production Composer checks. Root `composer.json`, `composer.lock`, Vendor, and development workflows were not changed. A separately prepared production manifest is required; no production manifest builder or signed candidate is present.

Focused evidence now includes a valid deny-all production manifest, nonempty script rejection, enabled plugin rejection, plugin PSR-4/classmap/`autoload.files` reference rejection, and local development-mode fixture acceptance with dev scripts/plugin config. The full focused suite result is recorded in the current completion entry. This does not establish a complete signed candidate or P04-02C acceptance. R1-05 remains **IN PROGRESS**, N18 **BLOCKED**, P-04 **NO-GO**, and activation/execution disabled.

### Production artifact preparation follow-up â€” 2026-11-30

The canonical production artifact is a complete, assembled release-root directory. Required entrypoints, Composer manifest/lock/installed inventory and generated loader maps, optional signed caches, supported artifact types, and excluded/forbidden paths are defined in the architecture's P04-02C contract. The inventory includes supported regular files except `.git`, `node_modules`, `storage`, and `tests`; `.env*`, links/reparse points, unsupported files, and unapproved cache artifacts fail closed. R1-04 Runtime package-local export rules remain limited to that package.

The production graph comes from the exact candidate `composer.json`, lock and `vendor/composer/installed.json`; installed identities must match the exact package subset selected by an explicitly approved build profile and its declared `dev` mode. This does not authorize silently dropping `require-dev`, package references or locked dependencies and does not mandate `dev:false`. Production Composer metadata must preserve approved dependencies while denying scripts, enabled plugins and plugin-defined autoload. The root development workflow is unchanged. Existing `createSignedManifest()` binds canonical schema-v2 inventory, optional absence list, release/build identity, source revision, timestamp and key ID using caller-supplied key material. Test signing is disposable only; production provenance, independent reproducibility and trust remain unproven.

Aligned inventory generation with verification exclusions and added a disposable signed-candidate test with a forbidden `tests/unapproved.php` sentinel. The focused suite result is recorded in the completion report. A real candidate remains unavailable: current installed metadata is development-mode (`dev:true`), and producing the coherent production lock/install/autoload graph requires separate authorization for a controlled isolated Composer build. No Composer/Vendor or production key operation was performed.

Preparation tooling is now implemented as `MasterCoreReleaseIntegrityVerifier::prepareProductionArtifact()`. It copies an already assembled source tree to a new external candidate path without rewriting dependencies or invoking Composer. It applies exact root `.gitattributes` exclusions (`.github`, `CHANGELOG.md`, `.styleci.yml`) and forbidden-root exclusions (`.git`, `node_modules`, `storage`, `tests`), rejects unsafe/unsupported/unapproved files and verifies complete inventory plus the deny-all Composer graph before publishing the candidate directory. The release scanner now rejects candidates that still contain those excluded paths. Focused suite: **76 tests / 1,025 assertions / 3 skips**; lint passed; current completion report records platform details. Development-script rejection and temp-stage cleanup are tested. This prepares structurally valid disposable candidates only; it does not create a production dependency graph or provenance. A real candidate requires separately authorized Composer execution with explicit approved dependency/package selection and `dev` mode, approved production manifest/lock inputs, and protected signing/Trust Set/host steps. This policy does not infer `--no-dev` or authorize dropping dependencies.

### Production Build Profile read-only assessment â€” 2026-11-30

The current dependency snapshot is 147 installed packages matching the lock by name/version (111 `packages`, 36 `packages-dev`); installed metadata says `dev:true`. This is not production-candidate evidence. The root manifest has eight non-empty Composer script event sections and two enabled `allow-plugins` entries. Twenty-four installed dependency package manifests also declare scripts. Under the literal artifact-wide wording of OD-P04-COMPOSER-01, this is a policy blocker because the verifier does not inspect every vendored package manifest for script declarations. Owner clarification is pending; no package metadata was removed and no exception is presumed.

The profile records all installed package versions, lock partition, Core transitive consumers, package-script/plugin/autoload metadata findings, proposed artifact structure, and build/authorization gates. `--no-dev` is a proposed option only; production package selection, mode, and a matching production manifest/lock require owner approval. No Composer command ran. P04-02C remains **NOT ACCEPTED** and P-04 remains **NO-GO**.

The Core source manifest comparison found the Runtime source requires Audit Logs while both lock and installed Runtime metadata omit the edge (the root separately requires Audit Logs). The verifier currently does not establish `require` constraint closure or source-to-lock edge consistency. Generated autoload PSR-4 metadata contains root/Core test namespaces and Project Generator paths from the `dev:true` install. These are direct P04-02C graph and loader evidence gaps. They require bounded verifier/build-profile work after the authorized production package selection and build inputs are resolved; this assessment changed documentation only.

The filesystem preparation helper is not an application source exporter: it copies supported files except explicit exclusions and does not apply nested package `.gitattributes`. No application-level release assembler/allowlist was found. Preparing from the monorepo root could retain nested package test/development content, so a curated source profile is required before a real artifact can be assembled.


### Production build owner decision entries — 2026-11-30
OD-P04-BUILD-01 (package selection), OD-P04-BUILD-02 (Composer mode), OD-P04-BUILD-03 (production manifest/lock), OD-P04-BUILD-04 (dependency closure and generated loader verification), OD-P04-BUILD-05 (source allowlist/assembler), and OD-P04-BUILD-06 (profile revision/source-revision binding) are all PENDING OWNER DECISION. OD-P04-COMPOSER-01 remains OWNER APPROVED, DENY ALL - NO EXCEPTIONS. Its pending enforcement-evidence clarification creates no root or vendor exception. The approved R4 sequence is unchanged. P04-02C remains NOT ACCEPTED and P-04 remains NO-GO.

### Production Build owner decision update — 2026-11-30

The owner approved OD-P04-BUILD-01 through OD-P04-BUILD-06; see [Owner Decision Register §17](phase17-consolidated-owner-decision-register.md#17-production-build-decisions--owner-approved-2026-11-30) and the [Approval Sheet](phase17-production-build-owner-approval-sheet.md). This supersedes the preceding pending-status note for those six decisions. Approval does not close the inventory/Composer graph, vendored script-declaration evidence, candidate artifact, signature/provenance, reproducibility, host, or independent-review gaps. OD-P04-COMPOSER-01 remains unchanged and its enforcement-evidence clarification remains pending. R4 order is unchanged; P04-02C remains NOT ACCEPTED and P-04 remains NO-GO.

### P04-02C bounded gap-resolution plan — 2026-11-30

`docs/architecture/phase17-p04-02c-gap-resolution-implementation-plan.md` records the ordered plan for artifact-wide deny-all evidence, dependency constraint closure, generated-loader equivalence, allowlisted application assembly, provenance/reproducibility, integrated candidate verification, and later independent-review readiness assessment. Planning only; no implementation, Composer/Vendor operation, candidate build, or test was performed. OD-P04-COMPOSER-01 remains literal DENY ALL — NO EXCEPTIONS with enforcement-evidence clarification pending. P04-02C remains NOT ACCEPTED; P-04 remains NO-GO.

### Composer constraint evaluator assessment — 2026-11-30

The discovery-only [technical assessment](phase17-composer-constraint-evaluator-assessment.md) recommends owner review of an isolated reproducible build verifier using a pinned, reviewed `composer/semver` parser, kept outside the production artifact. No parser or verifier was implemented or executed, no Composer/package/Vendor operation occurred, and no dependency closure evidence was produced. The recommendation does not modify OD-P04-COMPOSER-01 (**DENY ALL — NO EXCEPTIONS**) or authorize verifier execution, signing, or CI trust changes. P04-02C remains **NOT ACCEPTED**; P-04 remains **NO-GO**.

### Isolated dependency verifier owner decisions — 2026-11-30

The [owner decision package](phase17-isolated-dependency-verifier-owner-decision-package.md) and [approval sheet](phase17-isolated-dependency-verifier-owner-approval-sheet.md) record the owner-approved design scopes OD-P04-VERIFIER-01 and -03 and deferred decisions OD-P04-VERIFIER-02 and -04 in Register §18. No implementation or protected operation is authorized by the design approvals. OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS**, with no verifier-dependency exemption. No dependency closure evidence exists; P04-02C remains **NOT ACCEPTED** and P-04 remains **NO-GO**.

The [deferred-decision evidence package](phase17-deferred-verifier-owner-decision-package.md) classifies parser-integrity and CI/signer-trust evidence and compares alternatives. VERIFIER-02 and VERIFIER-04 remain DEFERRED; no parser, runner, signer, trust anchor, or provider has been selected or authorized.

The [Deferred Verifier Evidence Assessment](phase17-deferred-verifier-evidence-assessment.md) records the read-only public-source observations and unresolved archive/provenance, conformance, CI identity, signer, and trust-anchor gaps. It does not change deferred statuses or establish P04-02C/P-04 acceptance.

The [Master Verifier and P04-02C Progression Assessment](phase17-master-verifier-and-p04-02c-progression-assessment.md) reconciles current recursive Composer scanner source/tests with older status text and maps the remaining ordered P04-02C blockers. P04-02C remains NOT ACCEPTED, P-04 remains NO-GO, and no production candidate or hosted CI result is claimed.

The documentation-only [Generated Composer Loader Verification Specification](phase17-generated-composer-loader-verification-specification.md) defines Step 3 evidence and tests while preserving its Step 2 dependency. No loader implementation, candidate, or acceptance evidence was produced; P04-02C remains NOT ACCEPTED and P-04 remains NO-GO.

The [Step 3.1 Static Parser Design](phase17-generated-loader-static-parser-design.md) records a bounded non-executing grammar proposal and current token-allowlist limitations. It does not constitute implementation or acceptance; Step 2 and production candidate evidence remain prerequisites.

The [Step 3.2 Final Static Parser Contract](phase17-generated-loader-static-parser-contract.md) specifies exact symbolic handling of the two Composer `dirname` preamble forms while rejecting other calls. It is documentation only; Step 2, candidate, and implementation evidence remain outstanding.

The [Parser Acquisition and Integrity Authorization Package](phase17-parser-acquisition-integrity-authorization-package.md) records candidate evidence gaps and the staged future acquisition/conformance process; its [Owner Approval Sheet](phase17-parser-acquisition-integrity-owner-approval-sheet.md) leaves all approvals unchecked. OD-P04-VERIFIER-02 remains DEFERRED; P04-02C remains NOT ACCEPTED and P-04 NO-GO.

Owner decision update — 2026-11-30: the owner selected `composer/semver` 3.6.0 only as the Review Candidate; parser approval remains withheld and OD-P04-VERIFIER-02 remains DEFERRED. No download/installation or execution is authorized. P04-02C remains NOT ACCEPTED; P-04 remains NO-GO.

### Runtime DDL policy decision update — 2026-11-30

Owner Decision Register §19 now records the owner’s `APPROVE_POLICY` disposition for Runtime DDL. The approved principles preserve the three-table activation mapping, canonical package/release binding, deterministic generation, whole-snapshot rejection, atomic state/audit and fail-closed engine behavior. Exact DDL is still **NOT YET ACCEPTED**; see `phase17-runtime-ddl-contract-proposal.md`. The decision authorizes no database, migration, schema, runtime-write, activation or execution operation. P-04 remains **NO-GO**; P04-02C remains **NOT ACCEPTED**; P-05 implementation/acceptance and P-06 Runtime Acceptance remain pending; plugin activation/execution remain disabled. OD-P04-VERIFIER-02/-04 remain DEFERRED and R4 order is unchanged. No tests or protected operations occurred in this update.

### Runtime lifecycle decisions — 2026-11-30

OD-P17-RUNTIME-CARDINALITY-01 and OD-P17-RUNTIME-LOCK-01 are now **APPROVED** in Owner Decision Register §20. They settle one-plugin/at-most-one-activation-mutation cardinality and the canonical singleton-first lock order for future lifecycle implementation. They do not establish source implementation, composite-FK engine evidence, concurrency-test results, P-05 acceptance, Runtime acceptance, or P-04 readiness. Current Runtime source still lacks lifecycle mutation and lease/fencing writers. The exact DDL remains **NOT YET ACCEPTED**; no code, tests, migration or database operation occurred. P-04 remains **NO-GO**, P-05 implementation/acceptance and P-06 Runtime Acceptance remain pending, and plugin activation/execution remain disabled.
