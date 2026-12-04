# Part 17.0 — Complete Evidence Reconstruction & Acceptance Audit

**Review date:** 2026-12-02  
**Scope:** Read-only reconstruction of current Part 17.0 state and cross-Part contracts 17.0–17.5  
**Verdict:** **BLOCKED — PART 17.0 NOT YET ACCEPTED**  
**Authority:** Existing owner approvals C1–C4 are accepted as recorded. This audit grants no new implementation or protected-operation authority.

## A. Executive verdict

The current repository contains the previously reported Part 17.0 parser, canonical-identity, RBAC, request-field, and documentation work. C1–C4 are recorded as approved policy decisions in the authoritative Owner Decision Register §23. The current source also contains later Runtime Audit migration, writer, and read-path code that older readiness/dashboard text still describes as absent.

Part 17.0 is **not PASS**. The principal unclosed Part 17.0 acceptance item is C4's HTTP-level unknown-field evidence for protected API paths. Existing report records the HTTP attempts as failed/unaccepted, including an unintended read-only `SELECT` to PHPUnit's in-memory SQLite during RBAC authorization. That historical incident is not repeated here; this audit ran no tests and made no database connection. Current controller/source inspection does not substitute for successful HTTP integration evidence.

Current source keeps plugin execution disabled: `PluginRuntimeBootstrapResult` hard-codes `executionEnabled=false` and `cacheReady=false`; `MetadataOnlyPluginRuntimeBootstrap` is metadata-only; no active provider adapter is wired. The cache evidence verifier is registered as a singleton but is not injected into bootstrap. The current safe behavior is therefore unavailable/unverified cache evidence, not trusted cache readiness.

This audit did not modify source, tests, existing documentation, database state, Composer/Vendor, environment, temporary fixtures, processes, release/cache state, or Git state. Only this new report was created. No tests or database operations were run.

## Evidence labels and method

- **VERIFIED (current)** means directly observed in current repository source or authoritative current documentation during this audit.
- **HISTORICAL CLAIM** means a result or observation recorded in an earlier report/test record; it was not rerun in this audit.
- **INFERENCE** means a conclusion drawn from the observed current contracts and wiring; it is labeled as such.
- **NOT VERIFIED** means current physical/runtime/engine evidence is absent or was outside this read-only audit.

Test output cited below is quoted as historical evidence from the existing reports. Test files were inspected for contract and likely side effects. They were not executed because this audit did not need a new test result and several API, lifecycle, feature and integration paths may open database connections, write fixture state, invoke child processes, or migrate isolated schemas.

## B. Historical work reconstruction

### Previously recorded work, compared with current source

| Work item | Historical record | Current source comparison | Audit finding |
|---|---|---|---|
| Canonical plugin identity | `docs/reports/phase17-0-contract-freeze-final-acceptance-report.md` records the earlier acceptance of a broader manifest ID grammar as a defect and its correction. | `PluginManifestValidator::validateManifest()` and `validateDependencies()` require lowercase dotted reverse-domain IDs; `packages/core/plugin-runtime/routes/api.php` constrains plugin IDs to that same form. | **VERIFIED current source; historical fix remains present.** No stored identities or database rows were inspected. |
| SemVer / bounded constraints | The prior report records replacement of PHP `version_compare()` ordering and later correction of empty comma terms. | `VersionConstraint` contains a dependency-free parser with SemVer precedence and rejects malformed/unsupported forms. Owner decision §23.3 freezes only this source grammar, not all Composer behavior. | **VERIFIED current source;** prior unit counts are historical, not rerun. |
| Manifest and data-only package boundary | Prior report states strict validation, no executable metadata, and data-only install/discovery. | Current validator enforces bounded JSON, duplicate-key detection, strict keys, identity/version binding, resource containment, and forbidden executable metadata; `DataOnlyPluginInstaller` copies bounded data files and records `activated=false`. | **VERIFIED source-level boundary.** This is not a sandbox or complete P-04 execution proof. |
| Runtime Audit RBAC | Prior report records removal of implicit Super Admin access to `view-plugin-runtime-audit`. | `PermissionRegistry::EXPLICIT_ASSIGNMENT_ONLY`, `AuthorizationResolver::allows()`, and role-assignment projection preserve explicit-assignment-only behavior; routes require authentication and both management and Runtime Audit permissions. | **VERIFIED current source.** Database-backed assignment state and end-to-end HTTP pass were not established in this audit. |
| C1–C4 | Earlier proposal wording is retained in the report's first-pass/historical sections; later sections record owner approval on 2026-12-02. | Owner Decision Register §23.1–§23.4 currently states `APPROVED — POLICY ONLY`; the consolidated specification §11 documents them. | **VERIFIED current authority.** No repeat approval is needed or requested. |
| Part 17.2 Runtime Audit implementation | Older architecture readiness/dashboard statements say no dedicated table/read path is implemented. | Current workspace includes `2026_12_02_010000_create_master_core_plugin_runtime_audit_events_table.php`, `DatabaseRuntimeLifecycleWriter`, `RuntimeLifecycleAuditController`, a dedicated permission, and source tests. | **Stale documentation identified.** Source presence does not prove migration application or physical DB acceptance; Part 17.2 remains paused per task boundary. |
| Part 17.3 trusted cache evidence | Earlier reports and current roadmap say the trusted evidence provider is absent. | Verifier exists, but bootstrap constructor has no cache verifier/evidence parameter; the service provider only binds the pure verifier. Result still serializes `cache_evidence_provider_unavailable`, `cache_ready=false`, and `execution_enabled=false`. | **Gap remains in current wiring;** fail-closed behavior is present. No adapter was enabled. |
| HTTP unknown-field acceptance | Final report records failed/unaccepted catalog and audit API attempts, one involving a failed SQLite `SELECT` in a test-only in-memory database. | Current request guards and FormRequests exist, but this audit did not rerun HTTP tests. The report explicitly says those attempts are not acceptance evidence. | **BLOCKED / HISTORICAL INCIDENT.** Do not reinterpret the attempted requests as a pass. |

### Prior test results found in retained records

These numbers are **historical report claims**, not fresh results from this audit:

- Part 17.0 final report §10–12: selected pure unit set **33 tests / 132 assertions / 0 failures / 0 skips**; PHP syntax checks on nine retained files **9 passed**.
- The same report records two unsuccessful HTTP attempts: first filtered catalog attempt **1 test / 14 assertions / 1 failure**; later attempt **2 tests / 28 assertions / 2 failures** (catalog rate limit and audit request failure after the test issued a read-only `SELECT` to PHPUnit `:memory:` SQLite because the expected RBAC table was absent).
- Earlier Part 17.0 report sections record **38 / 225 / 1 skipped** and **102 / 686 / 2 skipped** as passed selections, and **1 / 14** for a filtered route test. These are separate overlapping historical runs and must not be summed.
- Current dashboard records a 17.1-focused historical result of **71 tests / 582 assertions / 5 platform skips** and UI **23 tests**. This audit did not inspect a corresponding live CI run; it treats the dashboard as a report, not independent execution evidence.
- No acceptance conclusion here relies on a test summary alone. Tests were not rerun.

## C. Owner Decision Register verification

`docs/architecture/phase17-consolidated-owner-decision-register.md` is the current decision authority. §23 records:

| Decision | Current register status | Verified meaning / boundary |
|---|---|---|
| §23.1 — Qualified support claims (C1) | **APPROVED — POLICY ONLY — 2026-12-02** | PHP `^8.2` and Laravel `^12.0` are declared package requirements, not qualification for every matching version. P-07 Run #5 evidence is limited to its exact MySQL/Laravel/PHP tuple and recorded probes. |
| §23.2 — Plugin compatibility axes (C2) | **APPROVED — POLICY ONLY — 2026-12-02** | Runtime API `1.0.0`, manifest schema `1`, PHP and Laravel are separate dimensions; no product Core min/max gate. |
| §23.3 — Bounded constraint grammar (C3) | **APPROVED — POLICY ONLY — 2026-12-02** | Keep only the exact `VersionConstraint` grammar; fail closed outside it; do not claim full Composer semantics. |
| §23.4 — API/error evolution (C4) | **APPROVED — POLICY ONLY — 2026-12-02** | Keep endpoint-specific responses and Laravel validation; reject unknown security-sensitive inputs; protect diagnostics/private data; breaking changes versioned and deprecation explicit. |

§23's boundary says these are policy approvals, not Composer, DB, migration, release, trust-material, deployment, activation, or execution authorization. The task's Part 17.2 pause remains in force. Owner decisions elsewhere, including Part 17.3 Option A, remain separate and are not converted by this report into P-04, P-05, P-06 or GO acceptance.

## D. Part 17.0 acceptance matrix

| Criterion | Status | Current source / authority | Existing test evidence | Missing evidence / reason |
|---|---|---|---|---|
| C1 support claims frozen accurately | **PASS — policy record only** | Owner Register §23.1; architecture specification §11.1. | P-07 Run #5 is cited in authoritative docs; not rerun here. | No broader claim can be inferred; any new engine/host tuple needs independent qualification. |
| C2 API/schema/PHP/Laravel axes and mismatch behavior | **PASS — bounded source/policy** | `PluginApiVersion`, `PluginManifestValidator::validateManifest()`, `VersionConstraint`; spec §11.2. | Manifest/version tests are recorded in earlier reports; not rerun. | No product Core version gate is implemented or authorized; broader support remains unverified. |
| C3 grammar and SemVer behavior | **PASS — bounded source/policy** | `VersionConstraint`; Owner Register §23.3; spec §11.3. | Historical 33/132 selection included `VersionConstraintTest`; not rerun. | Full Composer semantics are explicitly out of contract. |
| Canonical identity consistency | **PASS — source-level** | `PluginManifestValidator`, dependency validation and route constraints. | Historical manifest and route test results in final report. | Stored/live data compatibility not checked; no database access allowed. |
| Manifest validation, dependencies and declarative inputs | **PASS — bounded source-level** | `PluginManifestValidator`, `DeclarativeContributionValidator`, `PluginDependencyResolver`, `IsolatedPluginPackageDiscovery`. | Historical manifest/dependency selections (including platform skips) in final report and dashboard. | Not a signed production artifact, complete Composer graph, or P-04 acceptance. |
| Data-only install/discovery boundary | **PASS — source review only** | `DataOnlyPluginInstaller`, `IsolatedPluginPackageDiscovery`, manifest validator; no active adapter bound. | Prior report records selected installer/bootstrap tests; not rerun. | Static review cannot prove isolation against every generic host subsystem or arbitrary PHP sandboxing. |
| Trust/signature/publication gates separated | **PASS — fail-closed source behavior; production trust NOT VERIFIED** | `PackageSignatureVerifier`, `UnavailablePublisherTrustStore`, `PublicationEligibilityService`, `PublicationWorkflowService`. | Historical verifier/publication tests in prior reports; not rerun. | Default trust store is deliberately unavailable; no Trust Set inspection/change and no production signature authority acceptance. |
| Runtime Audit explicit authorization/privacy | **PASS — source-level; HTTP/DB acceptance BLOCKED** | `PermissionRegistry`, `AuthorizationResolver`, route middleware, `RuntimeLifecycleAuditController`, spec §11.4. | Resolver tests included in historical 33/132; API attempt failed as documented. | No current passing HTTP test or physical database authorization evidence. |
| C4 unknown-field API behavior | **BLOCKED** | `RequestFieldGuard`, catalog/publication controllers, audit FormRequests; spec §11.4 allowlists. | Pure guard/FormRequest tests historically passed; HTTP attempts failed/unaccepted. | A safe accepted HTTP regression must cover each protected API boundary. Prior attempt's unintended in-memory SQLite read must remain disclosed. |
| Safe Mode and metadata-only bootstrap | **PASS — source-level behavior; test result historical** | `RuntimeSafeModePolicy`, `MetadataOnlyPluginRuntimeBootstrap`, `PluginRuntimeBootstrapResult`, provider boot callback. | Historical `MetadataOnlyPluginRuntimeBootstrapTest` selection reported; not rerun. | No production release/database/cache/host acceptance implied. |
| Cache trust and execution disabled | **PASS — fail-closed state; trusted readiness NOT VERIFIED** | `PluginRuntimeBootstrapResult` hard-codes false flags; current provider/bootstrap wiring lacks evidence provider. | Cache verifier and bootstrap tests historically reported. | No provider supplies independently verified evidence; `cache_ready` cannot become true. This is an open Part 17.3 item, separate from C4. |
| Part 17.2/17.3 boundaries stated correctly | **BLOCKED — documentation has stale claims** | Owner Register, architecture spec §11.5, current migrations/controllers/provider wiring, current roadmap. | No tests run in audit. | Dashboard/readiness docs still say no Runtime Audit table/read path despite current source; reconcile in a later authorized documentation task. Trusted cache-provider absence is accurately stated. |
| Whole Part 17.0 mandatory acceptance | **BLOCKED** | Combined criteria above and final report. | No tests run in this audit; prior HTTP results failed. | C4 HTTP-level evidence remains unaccepted; no basis for whole-stage PASS. |

## E. 17.0–17.5 Contract Compatibility Matrix

| Provider Part | Consumer Part | Interface / contract | Input → output | Security boundary | Current implementation evidence | Compatibility result | Missing evidence / unresolved issue |
|---|---|---|---|---|---|---|---|
| 17.0 | 17.1 | C1–C3 support, API and manifest compatibility policy | PHP/Laravel requirements, manifest schema/API constraint → package compatibility/validation outcome | No inferred Core min/max; invalid or unsupported syntax fails closed | Owner Register §23.1–23.3; `PluginApiVersion`; `PluginManifestValidator`; `VersionConstraint` | **Compatible at bounded source/policy level** | P-07 support matrix remains exact; no wider engine/runtime support inferred. Historical tests not rerun. |
| 17.1 | 17.2 | `PluginCatalog`, `InvalidPluginPackageCatalog`, `PluginDescriptor`, package hasher, dependency assessment | Package files/manifest/inventory → validated descriptor, identities and digests | Strict identity, bounded data-only manifest, dependencies and content hashes | `Contracts/PluginCatalog.php`; `ValidatedPluginPackageCatalog`; `PluginManifestValidator`; `PluginDependencyResolver`; `CanonicalPackageContentHasher` | **Source-compatible** | Signature trust uses unavailable default; installed package parity and live package inventory unverified. |
| 17.1 | 17.2 publication eligibility | `PublicationPackageFactsFactory`, publication eligibility/workflow/repository contracts | Descriptor + signed package facts + actor/request/version → submission or transition result | Authz and separate signature, publisher trust, compatibility, dependency, approval checks | `PublicationWorkflowService`; `PublicationEligibilityService`; `PublicationRepository`; `PublicationAuthorizer`; `DatabasePublicationRepository` | **Contract and source present; acceptance open** | Default publisher trust unavailable; DB migration/physical publication workflow not verified here. |
| 17.1/17.2 | 17.2 | `RuntimeLifecycleRequest`, `RuntimeLifecycleEligibilityVerifier`, admission and lifecycle writer | Operation ID/type, plugin/package hashes, release identity and expected generation → typed eligible/rejected/unavailable and lifecycle result | Rechecks package/release/publication/inventory; transaction, lease/fence, audit, actor identity | `RuntimeLifecycleRequest`; `DatabaseRuntimeLifecycleEligibilityVerifier`; `DatabaseRuntimeOperationAdmission`; `DatabaseRuntimeLifecycleWriter` | **Source contracts align at API shape; physical acceptance open** | Current implementation is present despite older docs saying not implemented. No database, concurrency, same-PDO physical acceptance run in this audit. |
| 17.2 | 17.3 | `ActivationSnapshotProvider::snapshot()` → `ActivationSnapshot` | Current authoritative generation and activation rows → snapshot | Snapshot rows validated against registry identity and canonical generation; failure unavailable/blocked | `DatabaseActivationSnapshotRepository`; `ActivationSnapshot`; provider binding in `PluginRuntimeServiceProvider` | **Source compatible** | Physical `plugin_runtime` schema/engine and cross-connection behavior not verified. |
| 17.2 | 17.3 | `RuntimeLifecycleEligibilityVerifier::verify()` | Active plugin request bound to release/generation → eligible/rejected/unavailable | Bootstrap does not interpret DB state as sufficient; revalidates gates | `DatabaseRuntimeLifecycleEligibilityVerifier`; called by metadata bootstrap for active snapshot rows | **Source compatible; fail-closed** | Default trust makes positive eligibility unavailable; physical DB acceptance separate. |
| 17.3 release verifier | 17.2/17.3 | `VerifiedApplicationReleaseProvider::verifiedReleaseId()` | Entrypoint release-verification constants → verified release ID or null | Requires `PRODUCTION_VERIFIED` status and canonical ID | `EntrypointVerifiedApplicationReleaseProvider`; used by eligibility, snapshot repository and bootstrap | **Source contract consistent** | Does not itself prove signed inventory; that assurance is upstream in root entrypoint release verification and was not exercised in this audit. |
| 17.3 | 17.3 | `RuntimeCacheEvidence` → `RuntimeCacheConsistencyVerifier::assess()` → `RuntimeCacheAssessment` | Expected/observed release, generation, digests, packages, trust/inventory/readiness claims → Ready/Invalidate/Unavailable/Blocked | Shape and equality/digest checks; never publishes or clears caches | `Cache/RuntimeCacheEvidence.php`; `RuntimeCacheConsistencyVerifier.php`; unit tests named below | **Verifier contract internally coherent but evidence provenance absent** | Evidence is caller-supplied values; verifier does not acquire/authenticate inventory or hash actual cache files. No trusted provider. |
| 17.3 | Core bootstrap | `MetadataOnlyPluginRuntimeBootstrap::inspect()` and `PluginRuntimeBootstrapResult` | Safe Mode value, catalog/snapshot/release/eligibility → metadata status and safe projection | Never loads providers or plugin code; all failures fail closed; execution/cache flags fixed false | `MetadataOnlyPluginRuntimeBootstrap`; `RuntimeSafeModePolicy`; `PluginRuntimeBootstrapResult`; provider boot hook | **Compatible fail-closed** | Cache verifier is registered but not injected; no cache evidence assessment enters Bootstrap Readiness. |
| 17.3 | 17.4 | `PluginRuntimeBootstrapResult::toSafeArray()` consumed by `plugins:runtime-status` | Assessment → non-sensitive JSON status | No lifecycle invocation; diagnostics are reason codes; execution false | `RuntimeStatusCommand::handle()` | **Source compatible, read-only** | Fresh process/host/CLI behavior not executed in this audit. |
| 17.4 | Laravel loader / deployment | Provider metadata guard and approved immutable cache-pair direction | Composer provider metadata / release cache artifacts → filtered discovery/readiness | Plugin provider metadata excluded; active adapter and publication remain gated | `PluginProviderMetadataGuard`; current tests; Option A in Owner Register §21; 17.3 cache proposal | **Local guard implemented; deployment contract not implemented** | No pointer publisher, publication fence, atomic pair selection, production fresh-process verification or deployment acceptance. |
| 17.4 | 17.5 | Lifecycle/cache operations → regression and release gates | State transition, fence, cache pair and deployment state → acceptance evidence | No activation/execution/release GO without independent gates | Lifecycle tests and architecture acceptance matrix; status CLI is read-only | **Partial; gates defined, not all accepted** | Physical engine concurrency/recovery, trusted cache provider, HTTP and host evidence remain open. |
| 17.5 | all Parts | Test/report evidence contract | Source/test/engine/host evidence → scoped PASS/FAIL/BLOCKED/NOT VERIFIED | No mocks or one engine's results substituted for another's physical acceptance | `phase17-consolidated-acceptance-matrix.md`; package PHPUnit suites and CI workflow files | **Reporting contract present; current evidence incomplete** | CI workflows are declarations unless runs are evidenced; this audit did not execute tests. |

## F. Security Boundary Matrix

| Boundary | Current source evidence | Audit result | Limit / unresolved issue |
|---|---|---|---|
| Plugin identity and manifest | `PluginManifestValidator::validateManifest()`, `validatePackageIdentity()`, `assertContainedPath()` | **VERIFIED, bounded** | Live/stored identities not queried; validator limits do not prove safe execution of arbitrary PHP. |
| Version and compatibility | `PluginApiVersion`; `VersionConstraint`; Register §23; spec §11.1–11.3 | **VERIFIED, bounded** | Composer full semantics and unlisted PHP/Laravel/DB tuples are explicitly not claimed. |
| Dependency validation | `PluginDependencyResolver::assess()/resolve()`; catalog discovery | **VERIFIED in source** | Not a complete root Composer graph security proof; full acceptance is historical only. |
| Authentication and authorization | `routes/api.php` uses Sanctum and `can:` middleware | **VERIFIED in route source** | Current HTTP end-to-end behavior not rerun; one prior API attempt failed. |
| Explicit Runtime Audit assignment / Super Admin | `PermissionRegistry`, `AuthorizationResolver`, role assignment projection | **VERIFIED in source** | Stored assignment behavior depends on DB; no assignment inventory or database-backed acceptance performed. |
| Publisher signature | `PackageSignatureVerifier` verifies canonical file digests using RSA/SHA-256 | **VERIFIED implementation exists** | A valid cryptographic signature does not itself mean trusted publisher; default store throws/unavailable. No trust key was inspected or changed. |
| Publication approval | `PublicationWorkflowService`, `PublicationEligibilityService`, repository | **VERIFIED source separation** | Approval state/DB is not inspected; current default publisher trust prevents production eligibility. |
| Activation authorization | `DatabaseRuntimeLifecycleWriter` validates actor, request, release, generation, eligibility and lease/fence | **SOURCE PRESENT; acceptance BLOCKED/NOT VERIFIED** | No activation endpoint is exposed in `routes/api.php`; no writer invocation or activation occurred; no DB acceptance run. |
| Execution eligibility | `DatabaseRuntimeLifecycleEligibilityVerifier`; bootstrap result hard false | **FAIL-CLOSED VERIFIED** | No active-provider adapter is bound or enabled; no plugin PHP execution acceptance exists. |
| Data-only package boundary | Manifest validator forbids Composer/autoload/scripts/classes/callbacks/controllers/routes/scheduler/queue/entrypoint; installer constrains file types and activation status | **VERIFIED static boundary** | No claim of general PHP sandboxing or protection from every host subsystem. |
| Runtime Audit privacy and read authorization | `RuntimeLifecycleAuditController::index()`, API route requiring both permissions, explicit-only resolver | **VERIFIED source shape; acceptance incomplete** | Database-backed route test failed historically; physical table, privacy projection and auth end-to-end not freshly established. |
| Bootstrap Safe Mode | `RuntimeSafeModePolicy::decide()` accepts only `1`/`0`; bootstrap returns immediately in enabled/unavailable states | **VERIFIED source; historical unit tests** | No live application boot test in this audit. |
| Cache evidence/readiness | `RuntimeCacheConsistencyVerifier`; `RuntimeCacheEvidence`; provider binding | **Fail-closed, trusted evidence absent** | Caller-asserted evidence is not independently sourced. Provider does not pass evidence to readiness. `cache_ready=false`. |
| CLI/deployment cache | `RuntimeStatusCommand` is read-only; provider guard excludes unsafe package provider metadata | **VERIFIED bounded source** | No production pointer protocol, deployment fencing, fresh-process verification or host qualification. |

### Undefined or conflicting boundaries

1. **Cache evidence provenance:** `RuntimeCacheEvidence` has a public constructor for expected/observed fields and status strings. The pure verifier checks their shape, match and derived digest, but does not verify the signed inventory, trust source, active pointer or actual cache bytes. No evidence-provider contract/wiring closes this gap. Bootstrap currently prevents a false Ready claim by never receiving evidence and hard-coding `cacheReady=false`.
2. **Documentation/source drift:** the dashboard and older readiness report still state no Runtime Audit table/read path exists; current source includes a forward-only migration, writer, controller and dedicated permission. Conversely, the dashboard's statement that the cache evidence provider is absent agrees with current wiring.
3. **Source versus physical database:** migration and transaction code are not proof the schema was applied, the engine supports generated unique/check constraints, or exact PDO/schema atomicity was accepted. This report makes no such inference.
4. **Provider contract versus execution:** `PluginProvider` defines `register()`/`boot()` callbacks, but the current metadata-only bootstrap does not resolve or invoke it. The presence of the interface does not mean plugin activation/execution is implemented or enabled.
5. **HTTP request validation and authorization:** request validation is in current controllers/FormRequests, while authorization runs earlier at middleware/resolver. The previous test path therefore reached a DB-backed explicit-permission lookup before FormRequest validation. A safe successful HTTP test strategy is unresolved; do not bypass RBAC to obtain a test pass.

## G. Existing test evidence and safety assessment

### Test sources inspected

- `packages/core/plugin-runtime/phpunit.xml` — configured test environment includes SQLite `:memory:`; this alone does not prove every test stays database-free.
- `tests/Unit/PluginManifestValidatorTest.php` — manifest, identity, data-only, package path and contribution cases; it creates filesystem fixtures and consults composer metadata fixtures.
- `tests/Unit/Manifest/VersionConstraintTest.php` — pure parser behavior.
- `tests/Unit/RuntimeCacheConsistencyVerifierTest.php` — synthetic evidence and pure verifier cases; mocks/data do not qualify evidence provenance.
- `tests/Unit/MetadataOnlyPluginRuntimeBootstrapTest.php` — mock-based bootstrap/Safe Mode behavior and temporary package files.
- `tests/Unit/DatabaseRuntimeLifecycleWriterTest.php` — uses Laravel schema and `plugin_runtime` connection plus fixture DDL/DML; database-sensitive and not run.
- `tests/Feature/RuntimeLifecycleAuditApiTest.php` — creates schema and inserts fixture rows; database-sensitive and not run.
- `tests/Feature/RuntimeAuditAuthorizationBoundaryTest.php` — route authorization and database mocking/connection handling; HTTP/RBAC behavior was not run.
- `tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` — modifies isolated provider metadata fixtures and launches PHP child-process tests in selected cases; not run.
- `tests/Integration/*MySqlTest.php`, `tests/Feature/IsolatedPluginPackageBootstrapTest.php`, provider Composer-install tests — not run; these may connect to DB, alter isolated fixtures, or invoke external processes/Composer and are outside this audit.

### Results and skips

No tests were run in this audit, so current-run test count is **NOT RUN**. Historical counts above remain claims from retained reports. The final Part 17.0 report records two Windows symlink-related skips in an earlier selection and separately reports the 33-test final pure selection with no skips. Earlier overlapping selections report one and two skips. Do not combine these counts. The dashboard's five skips for its 17.1-focused run are also a separate historical report. No current skip was produced or independently investigated here.

## H. Missing and conflicting evidence

- C4 has no passing HTTP-level acceptance evidence for all protected unknown-field boundaries. Prior attempted results are explicitly failed/unaccepted.
- The last reported audit HTTP attempt performed a failed in-memory SQLite `SELECT`; although it was not persistent and is disclosed, it breached the then-stated no-database-connection test restriction. Do not erase or relabel the incident.
- The previous acceptance report states 33/132 pure tests and PHP lint passed, but this audit did not rerun them. They remain historical report evidence, not current-run acceptance.
- Part 17.2 docs lag current source: migration/read code now exists, but actual migration state, DB engine, DDL, same physical schema/PDO, uniqueness, rollback, concurrency and recovery remain **NOT VERIFIED** here. Part 17.2 stays paused.
- Part 17.3 cache verifier accepts a constructed evidence object. No independently verified trusted evidence source is wired into Bootstrap Readiness. Active cache pair publication, pointer fencing, fresh process and crash recovery are **NOT VERIFIED**.
- Production trust material, signed release inventory, P-04 activation/execution gates, application HTTP behavior, live Apache, workers, deployment/cache publication and host compatibility were not examined operationally.
- CI workflow YAML is not hosted-run evidence. No browser/build/database test was executed.

## I. Previously completed work that must not be repeated

Subject to current source verification above, do not redo without evidence of regression:

1. C1–C4 owner approval recording; the decisions are already in Owner Register §23.
2. SemVer prerelease comparator correction and rejection of empty malformed comma terms.
3. Canonical dotted plugin ID alignment across manifest/dependencies/routes.
4. Explicit-only Runtime Audit permission behavior and alias protection; no role/user assignment changes are needed for the source fix.
5. Request-field guard and endpoint-specific unknown-field handling source implementation.
6. Existing metadata-only bootstrap, Safe Mode, read-only status command and `executionEnabled=false` / `cacheReady=false` defaults.
7. Existing Runtime Audit migration/source implementation. Do not infer it has been executed or accepted physically.
8. Existing historical isolated test runs and preserved fixtures/processes. Do not rerun broad tests just to recreate counts or clean temporary artifacts.

## J. Exact remaining work required for Part 17.0 acceptance

1. Obtain **accepted HTTP-level evidence** for C4 across catalog filters, publication filters/transitions, installation/configuration input, and both audit filter endpoints. It must exercise actual route middleware and request validation without weakening authorization or violating database restrictions. If valid HTTP coverage requires an isolated DB fixture, that requires a separately safe and authorized test boundary; this audit does not create it.
2. Reconcile the legacy Part 17.0 report's HTTP-test incident, already disclosed, with any future approved test evidence. No source or documentation correction is made by this audit.
3. Verify the C4 public error and privacy behavior against the exact current API source/tests once the protected HTTP path can be safely exercised.
4. Re-evaluate the entire mandatory Part 17.0 acceptance matrix after that evidence exists. Record PASS only for each criterion with direct evidence; no percentage is assigned.
5. Keep Part 17.2 paused, P-04 NO-GO, and activation/execution disabled during this work. Part 17.2 database acceptance and Part 17.3 trusted-cache evidence remain separate downstream gates and must not be silently folded into this Part 17.0 pass claim.

## K. Final PASS / BLOCKED verdict

**BLOCKED — PART 17.0 NOT YET ACCEPTED.** C1–C4 policy approvals and several bounded source corrections are verified in current repository state. C4's protected HTTP unknown-field acceptance evidence remains unaccepted. Historical failed test results, the in-memory SQLite read incident, stale cross-Part documentation, and current-source implementation differences are distinguished above. No tests were run and no operational or Git changes were made in this audit.

Part 17.2 remains **PAUSED** while the Part 17.0 phase lock is active. P-04 remains **NO-GO**. Plugin activation and execution remain disabled. No next Part is started by this report.

## Evidence index

Primary current evidence inspected:

- `docs/architecture/phase17-consolidated-owner-decision-register.md` §§21–23.
- `docs/architecture/phase17-consolidated-architecture-specification.md` §§1–11.
- `docs/architecture/phase17-consolidated-acceptance-matrix.md` §§3–8.
- `docs/architecture/phase17-development-roadmap-dashboard.md` original stages and current status rows.
- `docs/reports/phase17-0-contract-freeze-final-acceptance-report.md` historical report and final owner-authorized closure sections.
- `docs/architecture/phase17-consolidated-implementation-readiness-assessment.md` and `docs/architecture/phase17-consolidated-implementation-roadmap.md` for historical readiness/proposal boundaries.
- Runtime source paths named in Sections D–G, especially `PluginManifestValidator`, `VersionConstraint`, `PluginDependencyResolver`, `PackageSignatureVerifier`, `PublicationWorkflowService`, `DatabaseRuntimeLifecycleWriter`, `DatabaseActivationSnapshotRepository`, `MetadataOnlyPluginRuntimeBootstrap`, `PluginRuntimeBootstrapResult`, `RuntimeCacheEvidence`, `RuntimeCacheConsistencyVerifier`, `PluginRuntimeServiceProvider`, `RuntimeStatusCommand`, Runtime Audit controller/routes, and the Runtime Audit migration.

**Workspace effect:** this report is the only file created by this audit. No existing source, tests, docs, database, configuration, Git state, temporary fixtures, or processes were changed.
