# Part 17 development roadmap dashboard

**Re-baseline:** 2026-12-02, local development scope. This current planning view does not rewrite historical reports or owner decisions. The [original lifecycle plan](phase17-plugin-lifecycle-implementation-plan.md) has exactly six stages, retained below in order. Supplemental 17.1A/B, 17.3A–E, 17.5/17.6 package operations and R4 workstreams are not additional original stages.

## Status meanings

| Status | Meaning |
| --- | --- |
| **ACTIVE** | Required and available for current local development. |
| **IN PROGRESS** | Bounded source implementation or testing exists; stage acceptance is open. |
| **BLOCKED** | A specific unresolved prerequisite prevents an in-scope development task or acceptance claim. |
| **DEFERRED — DEPLOYMENT** | Not needed for current local development; must be revisited before a production deployment/support claim. |
| **NO-GO — SECURITY GATE** | Sensitive capability is prohibited until separate acceptance; unrelated Core/data-only work may continue. |
| **PASS** | Evidence completes only the named bounded scope. |

Older records use PARTIAL, OPEN and PENDING. Their meaning depends on the exact work item; they do not automatically block all local development. Owner approval, source presence, focused tests, installed-package parity, browser acceptance and production acceptance remain separate.

## Current summary

**Part 17 local development: IN PROGRESS.** Workspace source contains manifest/catalog/dependency, data-only installation, publication-management, Admin UI, persistence/lease and metadata-only Safe Mode foundations. The [implementation progress register](../../project-management/reports/Laravel-Master-Core-Plugin-System-Implementation-Progress.md) and [master completion report](../../project-management/reports/Stage-17-Master-Completion-and-Acceptance-Report.md) record bounded historical PHP/UI/browser results. No tests were rerun for this re-baseline. Current full installed parity, complete browser/regression acceptance and exact supported-database acceptance are not established.

The main active-development blocker list excludes production pointer publication, crash durability, signing, cPanel and OPcache/worker recovery qualification. P-04 remains **NO-GO — SECURITY GATE** for plugin PHP execution and activation; it does not stop unrelated Core, metadata-only or data-only Plugin System work. Plugin activation and execution remain disabled.

## Original six stages

| Stage | Exact original name | Local-development status | Evidence and remaining scope |
| --- | --- | --- | --- |
| 17.0 | Contract Freeze | **PASS — bounded contract and architecture acceptance** | Owner C1–C4 policy, source compatibility and seven C4 protected HTTP cases are accepted for Part 17.0. Recorded C4 result: 1 test, 208 assertions, 0 failures/skips with actual Fortify/Sanctum session and disposable SQLite RBAC. Historical failed attempts and unintended SQLite SELECT remain disclosed; PHPUnit CSRF rejection is unverified. Part 17.2 physical database and Part 17.3 trusted cache/publication gates remain separate; P-04 NO-GO and execution disabled. |
| 17.1 | Runtime Contracts and Manifest Validator | **IN PROGRESS** | Workspace has manifest validator, validated catalog, dependency resolver, classification and data-only installer. On 2026-12-02, focused workspace manifest/catalog/dependency/integrity/API checks passed (71 tests, 582 assertions, 5 platform skips), and Plugin Management UI checks passed (23 tests). Nine relevant installed Runtime source files matched workspace bytes. Full installed-package, browser and database-dependent integration acceptance remains open. |
| 17.2 | Persistence and Audit Transaction | **PAUSED; physical database acceptance BLOCKED** | Current source contains the dedicated Runtime Audit migration, writer integration and restricted read path. Their presence does not establish applied DDL, same-PDO transaction, uniqueness, concurrency or recovery acceptance. Part 17.2 remains paused pending Part 17.0 acceptance and separate authorization. |
| 17.3 | Bootstrap Adapter and Safe Mode | **IN PROGRESS** locally; executable adapter **NO-GO — SECURITY GATE** | Provider-metadata guard, metadata-only bootstrap, Safe Mode, read-only status and pure cache verifier exist. Focused database-free workspace checks passed on 2026-12-02, including provider invocation, Safe Mode, integrity and snapshot failure, and Core availability. Result keeps `cache_ready=false` and `execution_enabled=false`; trusted cache evidence provider is absent. Full integration and Part 17.2 database acceptance remain open. Signed pair publication is **DEFERRED — DEPLOYMENT**. |
| 17.4 | CLI Lifecycle and Deployment Cache | **NO-GO — SECURITY GATE** for activation/execution; deployment cache **DEFERRED — DEPLOYMENT** | `plugins:runtime-status` is read-only. Writer source does not authorize invoking lifecycle actions. No accepted activation CLI, publisher or production worker coordination exists. Data-only management can continue under its own scope. |
| 17.5 | Regression and Release Readiness | **ACTIVE** for local regression; production release **DEFERRED — DEPLOYMENT** | Run relevant safe PHP/UI/browser checks for local changes and distinguish workspace, installed and browser evidence. Signing, host and production release qualification remain separate. No stage is newly PASS. |

## Active development and genuine blockers

| Item | Classification | Next local action / evidence limit |
| --- | --- | --- |
| Laravel Core foundation and Admin modules | **ACTIVE** | Continue scoped development and regression. Historical bounded campaign passes remain in [master roadmap](master-roadmap.md). |
| Plugin manifest, dependency, catalog and data-only installer | **IN PROGRESS** | Focused workspace PHP/API and UI checks passed on 2026-12-02 with five platform skips; nine-file installed source comparison matched. Full installed-package and browser acceptance is open. Preserve unavailable-by-default publisher trust and no plugin PHP. |
| Publication management and Admin interfaces | **IN PROGRESS** | Source/API/Vue screen and historical focused tests exist; current installed parity and full browser acceptance are unverified. |
| Runtime snapshot, lifecycle transaction and P-05 audit source | **IN PROGRESS**; exact DB acceptance **BLOCKED** | Exact DDL, same-schema/PDO and lock/concurrency evidence remain. MariaDB Lock Observer requiring global PROCESS is NO-GO; no grant or weaker assertion is a substitute. |
| Metadata-only bootstrap, Safe Mode and cache verifier | **IN PROGRESS** | Focused DB-free workspace paths passed on 2026-12-02; fixture cache evidence is not a trusted production provider. Full installed, database and execution-prevention acceptance remains open. |
| Current installed-package parity and full integration claim | **BLOCKED** for that claim only | Earlier reports show source/installed differences. Refresh read-only comparison; Composer/Vendor needs separate authorization. Workspace development can proceed. |
| Local functional, security-negative and regression tests | **ACTIVE** | Run only authorized safe selections; report pass, skip and not-run precisely. Negative fixture passes do not make P-04 GO. |

No completion percentage is inferred. Historical **PASS** remains limited to exact evidenced slices, such as the Stage 17.2 provider-metadata guard, not a whole original stage.

## Deferred deployment readiness

**DEFERRED — DEPLOYMENT:** Windows production-grade pointer publication; effect-boundary publisher fencing; crash-safe release publication and ambiguous-outcome recovery; host filesystem atomicity/durability; cPanel qualification; production signing/Trust Set custody and release publication; production HTTP/CLI/OPcache/worker freshness/recovery; signed cache pair build/promotion and P-06 Runtime Acceptance. The [publication feasibility review](phase17-3-decision-2-publication-protocol-feasibility-review.md), [local host qualification](phase17-3-local-host-capability-qualification.md) and [isolated follow-up](phase17-3-local-capability-evidence-follow-up.md) preserve the historical evidence and limitations.

The approved [Owner Register §21.1–§21.2](phase17-consolidated-owner-decision-register.md#21-part-173-trusted-cache-evidence-and-publication--design-direction-decision) Option A direction remains: a new signed release and indivisible pair for every state-changing generation. **Option A implementation is deferred until deployment architecture review and separate authorization; Option B remains deferred.** Deferral does not reverse the design decision or authorize another trust mechanism. Before production, all deferred items need named-host and independent security evidence. P-04 NO-GO, P-05/P-06 policy-versus-acceptance, exact P-07 matrix and release gates remain unchanged.

## Future Part handoff standard

Every development Part handoff must be self-contained: **Part name/objective; model recommendation (Sol or Luna); exact checklist; relevant files; tests and acceptance criteria; authorization boundary; required final report; recommended next Part.** Use **Sol** for architecture, security, major implementation, database design and difficult debugging. Use **Luna** for small fixes, routine review, test-report analysis and minor documentation. A handoff is not implicit authorization for protected operations.

### Next concrete handoff: Part 17.3 — local metadata-only Bootstrap Adapter and Safe Mode acceptance

**Model:** Sol. **Objective:** verify current metadata-only bootstrap/Safe Mode, fixing one evidenced local defect only if separately in scope, without trusted-cache or plugin-execution claims.

**Checklist:** (1) inspect current source, tests, status and package identity; (2) trace Safe Mode precedence, empty/invalid catalog, unverified release, snapshot/eligibility failure and safe status serialization; (3) check test setup for migrations, then run focused DB-free workspace tests with explicit compatible PHP and `--do-not-cache-result`; (4) make only a narrowly authorized source/test correction if a real defect is proven; (5) rerun affected checks and report workspace versus installed parity separately. Relevant files: `packages/core/plugin-runtime/src/Bootstrap/{MetadataOnlyPluginRuntimeBootstrap,RuntimeSafeModePolicy,PluginRuntimeBootstrapResult}.php`, `src/Providers/PluginRuntimeServiceProvider.php`, `src/Cache/{RuntimeCacheEvidence,RuntimeCacheConsistencyVerifier}.php`, `src/Console/RuntimeStatusCommand.php`, and corresponding `tests/Unit` files.

**Acceptance:** Safe Mode and unavailable inputs fail closed; metadata-only discovery does not load plugin PHP; `execution_enabled=false` and `cache_ready=false`; no false trusted-cache claim; focused tests pass with exact counts and limitations. **Boundary:** no Composer/Vendor, database/migration, Trust Set/key, release/cache/pointer, activation/execution, deployment or security-gate change. **Final report:** files changed, defect/behavior, commands/results, installed parity and remaining blockers. **Recommended next Part:** Part 17.1 data-only catalog/management integration acceptance, or Part 17.2 exact DDL evidence review if its prerequisites become available; choose after the 17.3 result without starting it automatically.
