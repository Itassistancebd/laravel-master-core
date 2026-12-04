# Part 17.0 — Contract Freeze & Architecture Finalization

**Review date:** 2026-12-02  
**Scope:** Current workspace source and documentation; Part 17.0 only  
**Decision:** **PASS — BOUNDED PART 17.0 CONTRACT FREEZE** (final 2026-12-02 sign-off below; earlier BLOCKED sections remain historical)

## Executive result

This report began as a first-pass review. Original RBAC findings, failed HTTP attempts and the unintended SQLite SELECT below remain historical evidence. The later authorized C4 stateful-session run passed seven protected routes (1 test, 208 assertions), and the final provider–consumer sign-off found no implemented source mismatch. The current Part 17.0 verdict is **PASS for bounded contract freeze and architecture finalization**. Downstream Parts 17.2 and 17.3 remain separate; P-04 remains NO-GO. See the final dated section below for the superseding decision.

The prior SemVer precedence, canonical plugin identity and RBAC corrections remain in the current workspace and their focused evidence is recorded below. P-04 remains **NO-GO**; plugin activation and execution remain disabled. Part 17.2 remains paused, and no other Part was started.

## Authoritative sources and precedence

- `docs/architecture/phase17-development-roadmap-dashboard.md` is the current status view. Its Part 17.0 row now records the bounded **PASS** after the later C4 and contract sign-off; earlier BLOCKED wording below is retained as dated history.
- `docs/architecture/phase17-consolidated-owner-decision-register.md` is authoritative for current decisions. P04-01 approves metadata-only architecture and leaves P-04 **NO-GO**. Sections 22.3–22.8 remain unchanged; C1–C4 are separately recorded in §23 as policy approvals only.
- `docs/architecture/phase17-consolidated-architecture-specification.md` §11 and `docs/architecture/phase17-consolidated-acceptance-matrix.md` §8 record the Part 17.0 contract and current bounded acceptance status; lifecycle/security/activation documents remain source authorities for their respective boundaries.
- `docs/architecture/phase16-plugin-architecture-proposal.md` contains historical provider-execution proposals. Those assumptions are superseded by the later approved P04-01 metadata-only direction; they were not silently treated as current authority.

The initial first-pass review did not edit the Owner Decision Register. This final owner-authorized closure appends §23 only; §§22.3–22.8 are unchanged.

## Implementation alignment matrix

| Contract | Authoritative direction | Current implementation and evidence | Finding / action |
|---|---|---|---|
| Plugin identity | Phase 16 identity proposal: immutable lowercase ASCII reverse-domain segments using letters, digits and dots; current Runtime boundaries use canonical dotted IDs. | `PluginManifestValidator` checked a broader grammar allowing a hyphen in the final segment, while `RuntimeLifecycleRequest`, activation snapshot validation, `PublicationBinding` and cache evidence reject it. Runtime API route constraints also admitted the broader form. Registry rejects duplicate IDs. Focused manifest and route tests now cover the canonical form. | **DEFECT — FIXED:** aligned manifest/dependency validation and API route constraints with the existing canonical downstream contract. Identity stability is package/manifest-bound; actual historic migrations or installed data were not queried. |
| Versioning | Lifecycle plan calls for SemVer and Composer-style constraints; `VersionConstraint` explicitly implements a dependency-free, fail-closed subset. | Versions require canonical `major.minor.patch` with optional prerelease/build metadata. Constraint grammar is bounded and unsupported syntax fails closed. PHP `version_compare()` incorrectly ordered numeric prerelease identifiers against text identifiers. A runtime probe showed `1.0.0-1 < 1.0.0-alpha` returned false. Replaced it with SemVer precedence comparison and added prerelease/build/large-number tests. | **DEFECT — FIXED** for SemVer ordering. **DOCUMENTATION/CONTRACT GAP:** supported Composer constraint subset and prerelease range policy need an explicit frozen compatibility contract; this change does not claim full Composer compatibility. |
| Manifest | Current Runtime validator and data-only security architecture. | `PluginManifestValidator` caps JSON at 65,536 bytes, decodes with depth 32 and exceptions, rejects duplicate keys and unknown top-level keys, validates required/schema fields, paths, configuration bounds, permissions, dependencies and declarative contributions, and rejects executable metadata. Unit tests cover malformed JSON, duplicate keys, identity mismatch, invalid metadata and contributions. | **BOUNDED PASS** for inspected validator behavior and focused tests. Complete canonical encoding policy and all structural resource ceilings are not frozen in one Part 17.0 contract. |
| Compatibility | Runtime API is separately versioned in `PluginApiVersion`; the lifecycle plan expects API constraints to be checked before eligibility. | Manifest `core_api` is evaluated against the current API constant; catalog discovery can retain API-incompatible metadata while strict install validation rejects it. The Runtime package declares PHP/Laravel package requirements, but no plugin-manifest PHP/Laravel compatibility range contract was found. | **INSUFFICIENT CONTRACT:** exact supported PHP/Laravel/runtime API ranges, upper-bound policy and boundary-version acceptance remain unresolved. No new compatibility policy was invented. |
| Dependencies | Lifecycle plan and manifest contract require dependency checks without executing package code. | `PluginDependencyResolver` detects duplicate IDs, missing/incompatible Composer and plugin dependencies, cycles and ineligible dependencies; output order is deterministic and dependency-first. Discovery caps packages at 256. Tests cover ordering, missing dependency, cycles, `v` prefix, and unsupported wildcard syntax. Resolver constraints remain a declared subset, not complete Composer semantics. | **BOUNDED PASS** for inspected discovery path and unit evidence. Full Composer graph closure and every constraint form are intentionally outside this Runtime resolver and are not claimed. |
| Data-only boundary | P04-01 approved metadata-only architecture; P-04 remains NO-GO. | Static search of `packages/core/plugin-runtime/src` found no plugin-directed `require/include`, `eval`, `unserialize`, dynamic class construction, callback dispatch, or plugin route/event/scheduler/job registration. Manifest and contribution validators reject executable fields; installer is data-only. The provider registers Core-owned services/routes and only stores a metadata assessment. Focused installer, metadata-bootstrap, and route-boundary tests passed. | **BOUNDED PASS** for inspected Runtime source and tests. This is not a sandbox or production P-04 acceptance claim. |
| Signature, trust, approval and execution separation | P04-01 and Plugin Security Execution Architecture. | `PackageSignatureVerifier` verifies canonical RSA/SHA-256-bound package bytes; unknown/unavailable trust is not trusted. The default `UnavailablePublisherTrustStore` fails closed. Publication governance has separate workflow states. Metadata bootstrap validates release/package/snapshot/eligibility but returns metadata only; its result keeps execution disabled. | **BOUNDED PASS** for reviewed source and selected unit evidence. Production Trust Set, signed production artifacts and P-04 execution acceptance remain unapproved/unverified. |
| RBAC | Owner Decision Register §22.5: `view-plugin-runtime-audit` is dedicated, with no automatic grant or alias, and the API requires authentication plus both plugin-management and Runtime Audit permissions. | The initial review found that the generic Super Admin shortcut bypassed explicit assignment. The scoped continuation corrected the resolver, registry and permission projection; current source requires an explicit Runtime Audit assignment while preserving ordinary Super Admin abilities. Focused resolver and API-boundary evidence is recorded in the continuation section. | **HISTORICAL DEFECT — FIXED:** first-pass finding is superseded by the RBAC remediation section below; no role/user assignments were changed. |
| Lifecycle and Audit | Owner Decision Register §§22.3–22.8; P-05/P-06 policies. | Current source includes lifecycle requests, state machine, admission, writer, lease, audit table contract, outer-transaction guard and recovery outcomes. Selected in-memory/unit lifecycle contract tests passed. The dashboard and Runtime Audit implementation gate continue to mark physical schema/PDO, generated uniqueness, concurrency and recovery acceptance outstanding. | **INSUFFICIENT ACCEPTANCE:** policy/source alignment is partial; this review did not execute database tests, migrations, or historical inventory. No lifecycle redesign or database work was performed. |
| Core/package boundary | Consolidated architecture and package manifests. | Runtime behavior is Core-owned; `PluginProvider` is a contract only and no production active-provider adapter is wired. Package manifests explicitly declare dependencies. The tested workspace mode retains the installed provider-metadata guard hash check. | **BOUNDED PASS** for source-level boundaries. Full installed graph parity and release-artifact graph verification are not established. |
| Deployment/environment | Owner Decision Register DB-01/HS-01/P-06/P-07 and current deployment documentation. | Local CLI test runtime was XAMPP2 PHP 8.4.27. Production DB direction is Oracle MySQL 8+, with accepted technical evidence limited to the exact recorded Run #5 MySQL 8.4.13/PHP/Laravel matrix. MariaDB evidence does not establish Oracle MySQL or cPanel support. Live Apache PHP/OPcache, cPanel, filesystem durability, process/worker recovery and production cache publication were not exercised. | **DEFERRED / NOT VERIFIED:** no environment, deployment or release operation was performed. |

## Defects remediated

### SemVer precedence

`VersionConstraint::satisfies()` previously called PHP `version_compare()`, which does not implement SemVer prerelease identifier ordering. The implementation now compares numeric core components without integer overflow, applies SemVer prerelease precedence (numeric identifiers sort before nonnumeric identifiers; shorter equal prefixes sort first), ranks prereleases below the corresponding release, and ignores build metadata for precedence.

Regression coverage asserts numeric-vs-text identifiers, numeric identifier ordering (`alpha.2 < alpha.10`), prerelease-vs-release, build-metadata equivalence, and large numeric core identifiers.

### Canonical plugin identity

`PluginManifestValidator` and plugin-dependency validation now require the same lowercase dotted ID grammar already enforced by lifecycle, publication, cache and activation snapshot boundaries. Plugin API route constraints now use the same grammar, so invalid one-segment and hyphenated IDs cannot reach the audit/catalog/configuration/install controllers through those routes.

This is a restrictive consistency correction; it does not migrate or inspect stored IDs.

## Files changed by this task

- `packages/core/plugin-runtime/src/Manifest/VersionConstraint.php`
- `packages/core/plugin-runtime/src/Manifest/PluginManifestValidator.php`
- `packages/core/plugin-runtime/routes/api.php`
- `packages/core/plugin-runtime/tests/Unit/PluginDependencyResolverTest.php`
- `packages/core/plugin-runtime/tests/Unit/PluginManifestValidatorTest.php`
- `packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php`
- `docs/reports/phase17-0-contract-freeze-final-acceptance-report.md` (this report)

These source and test paths are workspace-untracked in the current Git status. A per-path status baseline was not retained before editing, so Git status cannot establish their pre-edit tracking state or provide a content diff for them. Their existing content was preserved and only the changes described above were applied. No dashboard or owner-decision file was changed.

## Tests and verification

All tests used `C:\newserver\xampp2\php\php.exe` and the existing Plugin Runtime PHPUnit config (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`). Workspace source mode was enabled only inside the PHP test process with `putenv`; no persistent environment configuration was changed.

1. Focused manifest and dependency tests: **38 tests, 225 assertions, 1 skipped; passed**.
2. Selected Composer-free Plugin Runtime unit regressions (manifest, dependency, registry, signature, metadata bootstrap, lifecycle contracts/results, cache verifier, audit storage contract, contribution validator, data-only installer and configuration validator): **102 tests, 686 assertions, 2 skipped; passed**.
3. Filtered API route identity constraint test: **1 test, 14 assertions; passed**.
4. `php -l` on all six modified PHP files: **6 passed**.
5. A read-only trailing-whitespace search over all six changed PHP files returned no matches. `git diff --check` cannot validate their contents because these paths are untracked and Git has no tracked diff for them.

The complete Plugin Runtime unit/feature suite was started but **not accepted as a result**: it showed failures/errors before it was interrupted, and inspection showed the suite includes a real Composer consumer installation/update/reinstall test, which is expressly prohibited by the task. The whole `PluginRouteSecurityBoundaryTest` file also contains a Composer-install fixture; that file was interrupted after its first six tests, before it completed. The new route-constraint test was subsequently run alone with a PHPUnit filter and passed. The attempted broad runs are not PASS evidence; exact failing traces were not retained because the test process was interrupted at the safety gate.

Those test cases create isolated fixtures under the system temporary directory and ordinarily remove them in `tearDown()`. Because the prohibited test process was interrupted, a temporary fixture may remain outside the repository; it was not manually cleaned or deleted. The inspected tests place Composer's consumer working directory and cache under those disposable temporary roots, not the project Vendor tree. No Composer command was intentionally run directly. The incidental Composer invocation through the isolated test harness is recorded here rather than represented as compliant verification.

No MySQL/MariaDB tests, root broad suite, migrations, database queries, static analysis, browser tests, or deployment checks were run.

## Security and preservation confirmation

- Metadata-only discovery and data-only installation remain in force.
- No plugin-provided PHP, provider, route, event, scheduled callback, job, or migration execution was enabled.
- Signature validity, publisher trust, publication approval, activation and execution remain separate.
- Missing/unavailable trust remains fail-closed.
- P-04 remains **NO-GO**; activation and execution remain disabled; `execution_enabled` remains false.
- No database or migration operation, Trust Set/key change, release/cache publication, deployment, service restart, Owner Decision Register edit, or Git mutation was performed.
- Existing unrelated work was not reset, restored, staged, committed, cleaned, or overwritten.

## Remaining blockers and acceptance decision

1. Resolve the `view-plugin-runtime-audit` Super Admin automatic-authorization mismatch under a separately authorized narrow Runtime Audit/RBAC implementation scope, then prove explicit permission assignment and denial cases.
2. Freeze the supported plugin compatibility contract: exact Plugin API range, PHP/Laravel range or explicit non-metadata policy, constraint subset, prerelease range behavior, and boundary tests.
3. Complete the remaining Part 17.0 API/schema/error compatibility and exact Runtime DDL/cache-publication contract decisions recorded as open in the current dashboard. Existing approvals remain policy/design only.
4. Complete the appropriate isolated database/engine acceptance and recovery evidence under separate authorization; no physical database claims are made here.
5. Run the authorized broader regression suites only after excluding or separately authorizing tests that invoke Composer or database migrations. Do not count the interrupted full-suite attempts as passing.
6. Close deployment-specific PHP/Apache, filesystem, cache durability, worker and supported-host evidence before making host or production claims.

The existing dashboard is intentionally not marked PASS because the evidence does not satisfy its exit criteria. Verified completion is **not 100%**; an overall percentage is not meaningful while mandatory contract and acceptance gates remain open.

## Part 17.0 scoped continuation — RBAC remediation and contract closure evidence (2026-12-02)

This earlier continuation superseded the original RBAC row and defect finding. At that continuation point, it did not revise the historical Part 17.0 verdict and had not edited the Owner Decision Register or dashboard; the present owner-authorized closure below records C1–C4 and updates both authoritative records.

### RBAC defect and correction

**Root cause:** `AuthorizationResolver` used the generic Core Super Admin shortcut for every registered permission. `RoleAssignmentResolver::allows()` and `effectivePermissionNames()` also treated Super Admin as all registered abilities, so changing only one Gate path would have left other authorization/projection paths inconsistent.

**Correction:** `PermissionRegistry` centrally marks `view-plugin-runtime-audit` explicit-assignment-only. `AuthorizationResolver` checks the stored grant without the Super Admin bypass before granting that permission. A compatibility-mode host Gate or Policy remains an additional decision after Core assignment; it cannot grant access when the assignment is absent. Other registered permissions retain the previous Super Admin behavior. `effectivePermissionNames()` no longer projects Runtime Audit as implicitly granted, but includes it when explicitly assigned. The registry rejects aliases both to that reserved permission and from its reserved name. No role or user assignment was changed.

The Runtime Audit GET route already requires `auth:sanctum`, `view-plugin-management`, and `view-plugin-runtime-audit`. Added API tests prove unauthenticated rejection, denial when either permission is absent, rejection even when a host Runtime Audit Gate returns true but Core assignment is absent, and reaching the read path only when the explicit assignment exists. The positive test stubs the controller's database connection to throw before database access and expects the existing fail-closed 503; this is authorization-path evidence, not database acceptance.

### Exact files changed in this continuation

- `packages/core/roles-permissions/src/Support/PermissionRegistry.php`
- `packages/core/roles-permissions/src/Support/AuthorizationResolver.php`
- `packages/core/roles-permissions/src/Support/RoleAssignmentResolver.php`
- `packages/core/roles-permissions/tests/Unit/AuthorizationResolverTest.php` (new)
- `packages/core/plugin-runtime/tests/Feature/RuntimeAuditAuthorizationBoundaryTest.php` (new)
- `packages/core/plugin-runtime/tests/bootstrap.php` (workspace-mode classmap now resolves the touched RBAC classes from workspace source)
- `packages/core/plugin-runtime/src/Manifest/VersionConstraint.php` (exclusive range upper bounds now use the existing SemVer comparator)
- `packages/core/plugin-runtime/tests/Unit/ValidatedPluginPackageCatalogTest.php` (fixtures use canonical IDs and matching package slugs while preserving the identity-mismatch case)
- This report.

At the time of this RBAC-only continuation, no Owner Decision Register, dashboard, migration, configuration, environment, installed Vendor, or database file was changed. The later final closure is limited to Owner Register §23, the Part 17.0 documents/dashboard, and the scoped Runtime source/tests listed in the final update below.

### Compatibility contract evidence and C1–C4 owner approvals

Source declarations establish **package requirements**, not a complete tested support promise:

- Root, Plugin Runtime, and Roles & Permissions Composer metadata declare PHP `^8.2` and Laravel `^12.0`.
- `config/master-core.php` exposes environment-overridable `MASTER_CORE_VERSION` (default `1.0.0`) and API path version (default `v1`). These are not used as minimum/maximum Core-version gates for plugin manifests.
- Plugin Runtime separately fixes `PluginApiVersion::VERSION` at `1.0.0`. The required `core_api` manifest constraint is checked against that version. Catalog discovery retains structurally valid incompatible metadata; strict installation validation rejects it.
- P-07 technical qualification evidence is limited to its recorded MySQL 8.4.13 and PHP 8.3.37, 8.4.28, and 8.5.12 matrix. It does not qualify every version allowed by Composer metadata, MariaDB, or another host.

**C1 is APPROVED — POLICY ONLY (2026-12-02):** PHP `^8.2` and Laravel `^12.0` remain package installation requirements; each support claim is limited to exact qualification evidence. No Composer constraint or lockfile change is authorized.

**C2 is APPROVED — POLICY ONLY (2026-12-02):** Runtime API `1.0.0` remains the plugin compatibility axis. Manifest schema, PHP and Laravel requirements are independent. No product Core minimum/maximum manifest gate is introduced; unsupported or mismatched `core_api` values fail closed.

**C3 is APPROVED — POLICY ONLY (2026-12-02):** retain the existing dependency-free bounded parser, document its exact source grammar in architecture specification §11.3, use SemVer ordering, ignore build metadata for precedence, and fail closed on unsupported syntax. Do not claim full Composer semantics. The implementation also now rejects empty comma terms that were previously skipped during tokenization.

### API, schema, and error contract review

- API path version is `v1`; plugin compatibility uses Runtime API `1.0.0`; manifest schema is integer `1`. These version axes are separate.
- Manifest schema version is exactly integer `1`; required fields include `schema_version`, `id`, `name`, `version`, and `core_api`. Unknown top-level fields are rejected. Versioned configuration is schema `1` and rejects unknown fields in its bounded structures.
- Catalog/publication errors use endpoint-specific `{success:false,error:{code}}` structures. Runtime Audit and Plugin Audit Timeline validation retain Laravel's standard JSON validation response; storage failure is `503` with `runtime_audit_unavailable`. Authentication/authorization preserve Laravel's `401`/`403` responses. Source-defined public identifiers and bounded package reason codes are documented in architecture specification §11.4; they are distinct from internal exceptions.
- Runtime Audit's bounded GET route and projection match approved §22.5. The new resolver behavior enforces the permission boundary centrally.

Strict manifest/configuration schemas already reject unknown fields. The scoped correction now rejects unknown fields at security-sensitive Runtime API query/body boundaries without returning supplied keys or values. API schemas remain endpoint-specific; no global response envelope was introduced.

**C4 is APPROVED — POLICY ONLY (2026-12-02):** preserve endpoint-specific responses and Laravel validation behavior; reject unknown fields at security-sensitive boundaries; do not expose internal diagnostics; future breaking changes must be versioned and any deprecation explicit, documented and version-aware. The current policy does not authorize a response-envelope redesign.

### Runtime DDL and cache-publication boundary

- **Runtime schema readiness:** migration source or SQLite fixtures do not prove a target database has the accepted physical schema. Part 17.0 documents the interface and boundary only; no database or migration acceptance is claimed.
- **Audit transaction acceptance:** same-schema/PDO, uniqueness semantics, target-engine behavior, concurrency, and ambiguous-outcome recovery are separate Part 17.2 evidence. Part 17.2 stays paused; the RBAC/API tests do not establish these facts.
- **Cache generation/publication:** Owner Register §§21.1–21.2 approve a release-contained immutable Route/Config pair and a newly signed pair for every state-changing generation; Option B is deferred. These are design directions. Publication, fencing, crash recovery, signed-inventory inclusion, and host durability remain unaccepted.
- **Cache consistency/readiness:** trusted `RuntimeCacheEvidence` remains a Part 17.3 dependency; the provider/bootstrap wiring gap is not implemented here. Bootstrap readiness remains fail-closed; `cacheReady=false`, `executionEnabled=false`, and Safe Mode behavior are preserved.
- **Activation/execution:** metadata-only discovery remains separate from activation and execution. P-04 remains **NO-GO**; no active-provider adapter was enabled, and plugin activation/execution remain disabled.

### Interrupted Composer-test safety incident

Source inspection confirms `PluginRouteSecurityBoundaryTest::test_actual_laravel_route_cache_generation_cannot_reactivate_a_stale_untagged_route()` calls `createFixtureApplication()`, which starts a Symfony Process for `composer install` in a temporary consumer. The observed command was `C:\newserver\xampp2\php\php.exe C:\ProgramData\ComposerSetup\bin\composer.phar install --no-interaction --prefer-dist --no-progress --no-scripts --no-plugins`; working directory, Composer home/cache, and consumer were under the fixture root. The malformed-route-cache test also uses this Composer-backed setup. `ProviderGuardComposerInstallationTest` additionally invokes install/update/reinstall and remains prohibited; it was not run in this continuation.

Two prior interrupted roots remain outside the project and were not cleaned or changed:

- `C:\Users\mhamu\AppData\Local\Temp\p04-route-cache-c0a3bd2ac6345d72` — last observed 2026-12-02 04:27:53; prior read-only inventory counted 3,728 files and 533 directories.
- `C:\Users\mhamu\AppData\Local\Temp\p04-route-cache-4cdefb5028dc095c` — last observed 2026-12-02 04:23:34; prior read-only inventory counted 2,799 files and 382 directories.

Previously inspected contents included fixture `vendor`, `composer.json`/`composer.lock`, isolated Composer home/cache, and Laravel bootstrap/routes/storage; no worker file was present. Exact mapping of each root to repeated individual test invocations is not retained. No cleanup occurred. At this continuation's process check, two XAMPP PHP processes (PIDs 3276 and 22900, path `C:\newserver\xampp2\php\php.exe`) were active with reported start time 2026-12-01 22:33:21, earlier than the fixture-root timestamps. A read-only CIM command-line query returned Access Denied, so their purpose cannot be conclusively established. They were not terminated. No Composer process was reported by the process-name query. The fixtures and processes remain preserved and their purpose remains unknown. No security or integrity risk was demonstrated by the recorded fixture inventory; they are operational housekeeping observations, not Part 17.0 acceptance criteria.

Earlier attempted broad tests are not acceptance evidence. Initial focused attempts exposed installed-classmap selection and a database-backed throttle-cache path; one attempted only the configured in-memory SQLite cache table and failed because that table was absent. No persistent database write occurred. Subsequent runs selected workspace RBAC classes explicitly, disabled only throttle middleware in the API test, and used mocked permission/Runtime connection access. No Composer-backed test was rerun.

For transparent accounting, the non-passing diagnostic attempts were: **25 tests / 124 assertions, 8 failures, 1 error, 6 risky** (installed RBAC classes plus throttle-cache SQLite access); **26 / 139, 3 failures, 0 errors, 3 risky** (the throttle-cache path remained); and **25 / 126, 0 failures, 2 errors, 2 risky** (unmet mock call expectations in denied API cases). These were harness/expectation failures, not accepted results. The package bootstrap now selects the workspace RBAC classes in workspace test mode, and denied API cases assert no read-path connection/query. Final repeated results below supersede these diagnostics.

### Final focused verification and updated acceptance matrix

All PHP commands used `C:\newserver\xampp2\php\php.exe`; workspace source and test cache settings were process-local; PHPUnit result caching was disabled. Final results:

- RBAC, Runtime Audit API boundary, manifest validator, dependency/SemVer resolver, lifecycle contract, and validated catalog: **68 tests, 375 assertions, 2 skipped; passed**.
- Canonical dotted plugin API route constraint, filtered from the Composer-bearing route test file: **1 test, 14 assertions; passed**.
- PHP syntax checks on the eight changed PHP files: **8 passed**.

The two skips were `PluginManifestValidatorTest::test_symlinked_package_resource_is_rejected_when_supported` and `ValidatedPluginPackageCatalogTest::test_package_symlink_is_rejected_without_hiding_an_unrelated_valid_package_when_supported`; Windows did not permit the fixture symlink. The final test runs had **0 failures and 0 errors**.

The two platform skips are reported, not counted as passes. No full Runtime suite, Composer test, SQLite DDL/DML suite, MySQL/MariaDB connection, or migration was run in final verification. The earlier in-memory SQLite read is disclosed above.

| Acceptance item | Status | Evidence / blocker |
|---|---|---|
| Runtime Audit non-auto-grant and no alias | **PASS — focused source/tests** | Explicit assignment required; alias-to/from reserved name rejected; projection excludes implicit grant. |
| Existing Super Admin permissions preserved | **PASS — bounded** | General behavior unchanged; regression covers `view-plugin-management`. |
| Runtime Audit API authentication and both permissions | **PASS — focused mocked path** | Guest, each missing grant, host Gate override, and explicit-grant path covered; no DB-backed authorization acceptance. |
| Manifest identity, dependency, SemVer affected regressions | **PASS — focused** | Selected manifest/catalog/dependency/lifecycle/route suites pass. |
| PHP/Laravel/Core/API compatibility policy | **PASS — policy recorded** | C1–C2 approved as policy only and recorded in Owner Decision Register §23 and architecture specification §11. |
| API/schema/error evolution contract | **PASS — policy recorded** | C4 approved as policy only; strict unknown-field boundary behavior and evolution rules are documented. HTTP-level regression evidence remains a separate blocker. |
| Runtime DDL and audit transaction acceptance | **BLOCKED — Part 17.2 dependency** | No target DB/PDO, engine, concurrency, or recovery evidence in this scope. |
| Trusted cache evidence/publication and readiness | **BLOCKED — Part 17.3 dependency** | Trusted evidence provider remains absent from bootstrap wiring; publication/host acceptance remains open. |
| Interrupted Composer fixture/process disposition | **NOT AN ACCEPTANCE BLOCKER** | Two temp roots and two PHP processes were preserved; command-line details were unavailable. No cleanup or termination was authorized/performed. |
| Whole Part 17.0 acceptance | **BLOCKED** | The focused HTTP unknown-field regression did not produce a passing result within the no-database-connection boundary. |

Except for the accidental read-only SQLite `SELECT` disclosed above, no protected operation was performed: no Composer command, Vendor synchronization, migration, Trust Set/key edit, release/cache publication, deployment, activation/execution, Git mutation, cleanup, or Owner Decision Register edit. That query targeted PHPUnit's in-memory SQLite database, failed because the RBAC table was absent, and changed no persistent database or workspace state.

**Updated Part 17.0 verdict: BLOCKED — NOT 100% VERIFIED PASS.** Part 17.2 remains **PAUSED**. P-04 remains **NO-GO**, and `execution_enabled` remains false. Stop after this Part 17.0 scope; no subsequent Part was started.

**Final decision: BLOCKED — PART 17.0 NOT YET ACCEPTED.** Keep the phase lock in force. The remaining acceptance blocker is passing HTTP-level unknown-field regression evidence for protected API boundaries without violating the database-operation restrictions; the attempted SQLite authorization query is disclosed below. Do not start another Part until this evidence and the complete contract, implementation and acceptance evidence agree.

## Final owner-authorized closure update — 2026-12-02

**Current verdict: BLOCKED — PART 17.0 NOT YET ACCEPTED.** This update supersedes older proposal/status wording above. It does not alter the historical record of the initial SemVer, identity or RBAC findings.

### 1–2. C1–C4 owner decision record

The Project Owner explicitly approved all four decisions on 2026-12-02. They are recorded in Owner Decision Register §23 and remain policy approvals, not broad downstream-operation approvals:

| Decision | Final approved direction | Evidence record |
|---|---|---|
| C1 — Support claims | PHP `^8.2` and Laravel `^12.0` are declared package compatibility constraints, not blanket qualification. Claim only exact qualified combinations. P-07 Run #5 remains Oracle MySQL 8.4.13 / Laravel 12.x / PHP 8.3.37, 8.4.28, 8.5.12 / 24 of 24 probes. Local PHP 8.4.27 / Laravel 12.71.0 focused checks are local bounded evidence. | Owner Register §23.1; architecture specification §11.1. |
| C2 — Compatibility axes | Runtime API `1.0.0` is the plugin compatibility axis; manifest schema `1`, PHP and Laravel requirements remain separate. No product Core min/max gate. Invalid or mismatched `core_api` cannot qualify. | Owner Register §23.2; architecture specification §11.2; current `PluginApiVersion` and manifest validator. |
| C3 — Constraint semantics | Keep the bounded dependency-free parser; exact grammar and behavior are in architecture specification §11.3. SemVer precedence applies, build metadata is ignored for precedence, unsupported syntax fails closed, and full Composer semantics are not claimed. | Owner Register §23.3; `VersionConstraintTest`; dependency/SemVer regression tests. |
| C4 — API/error policy | Preserve endpoint-specific responses and Laravel validation. Reject unknown fields at strict security-sensitive boundaries. Do not expose internal diagnostics or sensitive package/payload data. Breaking changes must be versioned; deprecation is explicit, documented and version-aware. | Owner Register §23.4; architecture specification §11.4; scoped Runtime request guards. |

Policy approval alone does not authorize Composer/Vendor, database, migration, release, Trust Set, key, deployment, activation or execution changes. The separate execution authorization in this turn allowed only the scoped Part 17.0 code/documentation/test corrections recorded here.

### 3–6. Support, compatibility, grammar and API contracts

The support matrix distinguishes package constraints, accepted P-07 Run #5 evidence, local focused test versions, and workflow declarations. CI workflow configuration is not itself evidence of a successful run. The matrix and its limits are in architecture specification §11.1.

Runtime API, manifest schema, PHP and Laravel compatibility are independent. `core_api` is checked against `PluginApiVersion::VERSION`; unsupported syntax fails validation and a valid nonmatching range is incompatible. No product Core version gate was introduced.

The documented parser grammar enumerates supported version syntax, exact/partial numeric terms, terminal wildcards, comparator bounds, caret/tilde ranges, conjunction, `||`, SemVer prereleases/build metadata, and malformed/unsupported forms. A confirmed parser defect that silently skipped empty comma terms was corrected; malformed leading, trailing and repeated comma terms now fail closed.

API success/error envelopes remain endpoint-specific. Source-defined public error identifiers and manifest reason codes are listed in architecture specification §11.4, separately from internal exceptions. Laravel 422 validation and standard 401/403 behavior remain unchanged. Runtime Audit response projection continues to omit raw metadata and actor identity. Validated allowlisted package metadata may appear in authorized catalog/publication projections; raw package files and complete request payloads are not returned. Unknown-field input policy and per-endpoint allowlists are documented in §11.4.

### 7. RBAC and security boundary

The old RBAC bypass finding is **fixed**, not pending. Current `PermissionRegistry` reserves `view-plugin-runtime-audit` as explicit-assignment-only and rejects aliases to or from it. `AuthorizationResolver` requires the explicit stored grant before returning an allow; the Super Admin shortcut still applies to ordinary registered abilities. Effective permission projection omits the Runtime Audit ability unless assigned. The Runtime Audit route requires authentication, `view-plugin-management` and `view-plugin-runtime-audit`. No user or role assignment was changed. Current `AuthorizationResolverTest` is included in the passing pure unit selection below; database-backed assignment acceptance was not run.

Static review of current Plugin Runtime source found no plugin-directed require/include/evaluation, dynamic class creation, arbitrary plugin callback dispatch, plugin route/event/scheduler/job registration, automatic plugin migrations, or Composer process invocation. The manifest validator rejects provider/autoload/scripts/class/callback/handler/route/scheduler/queue/entrypoint metadata. The data-only installer is not a Composer installer. Signature verification, publisher trust, publication approval, activation eligibility, cache readiness and execution remain distinct. P-04 remains **NO-GO**; no active-provider adapter, Trust Set, key, activation or execution change occurred. Bootstrap result remains `cache_ready=false` and `execution_enabled=false`.

This is a bounded source review; it does not establish sandboxing, production Composer graph integrity, complete P-04 acceptance or the absence of execution through every generic Laravel host subsystem.

### 8. Part 17.2 and 17.3 dependency classification

Physical DDL, same-schema/exact-PDO atomicity, engine semantics, generated uniqueness, concurrency, fencing, recovery and migration acceptance remain Part 17.2 work. Trusted cache evidence-provider wiring, cache publication and Bootstrap Readiness/Safe Mode integration acceptance remain Part 17.3 work. Part 17.0 now documents those boundaries; it neither performs nor claims their technical acceptance. Part 17.2 remains **PAUSED**. Parts 17.1–17.5 dashboard statuses were not changed.

### 9. Fixtures and processes

The two temporary fixture directories remain present with the previously recorded file/directory counts and timestamps. Their contents were not modified. PHP PIDs 3276 and 22900 remain present at `C:\newserver\xampp2\php\php.exe`, with the previously recorded start time 2026-12-01 22:33:21. Command lines remain inaccessible, so purpose is unknown. Neither process was terminated; no fixture was deleted or moved. No demonstrated risk makes these housekeeping items a Part 17.0 acceptance prerequisite.

### 10–12. Implementation, test evidence and protected-operation accounting

Scoped source behavior now rejects unsupported keys before catalog/publication data access, rejects unknown top-level installation/configuration fields, restricts publication transition fields by action, and adds generic unsupported-field validation to both audit filter FormRequests without reflecting supplied keys or values. Existing endpoint-specific response styles are retained. The new shared guard is pure and does not implement a trust or authorization mechanism.

Final safe verification:

- Explicit XAMPP2 PHP 8.4.27, workspace Runtime source, existing PHPUnit config, no result cache; selected pure request-guard/FormRequest, VersionConstraint, dependency resolver, lifecycle contract and RBAC resolver tests: **33 tests, 132 assertions, 0 failures, 0 skips**.
- PHP syntax check on the nine retained changed PHP files: **9 passed**.
- No full Runtime suite or Composer-bearing test was run. No migration, DDL or DML was intentionally run.

**HTTP integration test attempts did not pass and are not acceptance evidence.** The first filtered catalog request test returned its expected validation responses, but I added a test-only assertion that expected Laravel to have no database connection object; PHPUnit instead showed a lazily configured SQLite `:memory:` connection wrapper whose PDO property was still a `Closure`. That run ended **1 test / 14 assertions / 1 failure**. I removed that invalid assertion and kept the response checks.

A subsequent Safe Mode test attempt ran two HTTP tests. The catalog test hit a **429** rate limit before its full response matrix. The audit test reached the Core explicit-permission check before FormRequest validation and executed a read-only `SELECT` against the PHPUnit-only SQLite `:memory:` connection; the expected RBAC table was absent, so the request returned 500. This was an unintended database read during the attempted test run. **No persistent database was targeted, no row was read, and no write, schema change or migration occurred.** I stopped feature-test execution immediately and removed the newly drafted audit feature test because it necessarily traversed the database-backed RBAC check. No further HTTP tests were run. The remaining catalog API regression test is retained but not accepted as passing evidence.

Protected-operation accounting: no Composer command, Vendor synchronization, persistent database operation, migration, release/cache publication, deployment, Trust Set/key change, plugin activation/execution, process termination, fixture cleanup, or Git mutation occurred. PHPUnit feature bootstrap did instantiate a logical in-memory SQLite connection and the second attempt issued the failed read-only `SELECT` described above. That is disclosed as a restriction breach; it had no persistent effect.

### 13–15. Current files, blockers and dashboard status

Files created or changed by this final owner-authorized closure:

- `docs/architecture/phase17-consolidated-owner-decision-register.md` — appended §23 only; §§22.3–22.8 preserved.
- `docs/architecture/phase17-consolidated-architecture-specification.md` — added §11 with support matrix, compatibility axes, exact grammar, API/error policy and downstream boundary.
- `docs/architecture/phase17-consolidated-acceptance-matrix.md` — added current Part 17.0 review section §8.
- `docs/architecture/phase17-development-roadmap-dashboard.md` — changed only Stage 17.0 to **BLOCKED — final acceptance evidence**; Stage 17.1–17.5 rows remain unchanged.
- This report — corrected the stale RBAC/policy statements and recorded this final review.
- `packages/core/plugin-runtime/src/Http/RequestFieldGuard.php` (new), `src/Manifest/VersionConstraint.php`, `src/Http/Controllers/PluginCatalogController.php`, `src/Http/Controllers/PluginPublicationController.php`, `src/Http/Requests/IndexPluginAuditEventsRequest.php`, `src/Http/Requests/IndexRuntimeLifecycleAuditRequest.php`.
- `packages/core/plugin-runtime/tests/Unit/Http/RequestFieldGuardTest.php` (new), `tests/Unit/Manifest/VersionConstraintTest.php` (new), and `tests/Feature/PluginCatalogApiTest.php`.

A temporary draft `PluginAuditUnknownFieldApiTest.php` was removed after its HTTP path demonstrated that Core RBAC authorization opens the test SQLite connection before request validation. It is not part of the final file set.

Remaining blocker: a passing HTTP-level unknown-field regression for every protected API boundary cannot be established under this run's no-database-connection restriction using the current application bootstrap/RBAC path. The pure request guard and FormRequest tests pass, source ordering was reviewed, but that does not replace accepted HTTP integration evidence. The attempted SQLite read also must remain disclosed. C1–C4, support documentation, compatibility policy, grammar, RBAC correction and downstream classification are complete; Part 17.0 as a whole is not 100% accepted.

**Updated roadmap:** Part 17.0 **BLOCKED — final acceptance evidence**. C1–C4 policy and contract documentation are complete; the missing accepted HTTP regression result remains. Part 17.2 is **PAUSED**; P-04 remains **NO-GO**; plugin activation and execution remain disabled. No Part 17.1–17.5 work was started by this closure.

**Final verdict: BLOCKED — PART 17.0 NOT YET ACCEPTED.**

## 2026-12-02 — Subsequent C4 stateful-session evidence and final matrix review

The historical failed HTTP attempts and unintended in-memory SQLite `SELECT` above remain accurate records of those earlier runs. A later, separately authorized disposable SQLite run used real Fortify login and Sanctum stateful sessions. The seven approved C4 protected unknown-field cases, guest 401 and missing-permission 403 controls passed: **1 test, 208 assertions, 0 failures, 0 skips**. See `project-management/reports/Part-17-0-C4-Stateful-Session-HTTP-Acceptance-Report.md` and the current test source. PHPUnit automatically exempts CSRF token validation; this run does not prove CSRF rejection. The disposable database was removed and the package manifest hash was unchanged, as recorded in that report.

The earlier statement that no accepted C4 HTTP result exists is superseded for the seven named cases. This does not retroactively turn the failed attempts into passes. At this intermediate review point, the whole-Part verdict was **BLOCKED** pending contract compatibility sign-off and documentation reconciliation; the final sign-off immediately below supersedes that point. Current source contains the dedicated Runtime Audit migration and read path; physical Part 17.2 acceptance is unverified and remains paused. P-04 remains NO-GO; plugin activation and execution remain disabled.

## 2026-12-02 — Final provider–consumer and documentation sign-off

The immediately preceding BLOCKED verdict was the state before the final source trace. `project-management/reports/Part-17-0-Provider-Consumer-Contract-Signoff.md` records the implemented producer/consumer types, identity and failure checks, and separately identifies the unwired trusted cache evidence input as downstream Part 17.3. No implemented Part 17.0 source mismatch remains. Current acceptance matrix, architecture specification, dashboard, readiness assessment and implementation roadmap carry the reconciled status. **Part 17.0 PASS — bounded contract freeze and architecture finalization.** This does not establish CSRF rejection, Part 17.2 physical database acceptance, Part 17.3 trusted cache publication, P-04, deployment, activation or execution. Part 17.2 remains PAUSED; P-04 remains NO-GO; execution remains disabled.
