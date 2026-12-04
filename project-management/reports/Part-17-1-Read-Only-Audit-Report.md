# Part 17.1 — Read-Only Runtime Contracts and Manifest Validator Audit

**Date:** 2026-12-02  
**Method:** Current workspace source, contracts, tests and documentation inspection only. No tests or database access in this task.  
**Verdict:** **PASS WITH LIMITATIONS** for the source-level Part 17.1 provider contracts. This is not physical Part 17.2 acceptance or Plugin Runtime execution approval.

## 1. Executive summary

The inspected source supplies canonical identity, bounded manifest and version validation, deterministic dependency assessment, declared permissions, typed error identifiers and fail-closed catalog results. The current Part 17.2 consumers reject absent or inconsistent digest, identity, dependency, publication or inventory evidence. No source-level provider/consumer type or naming contradiction was identified. The evidence is bounded: this task ran no tests; previously recorded test results are historical; production Trust Set, installed package parity, database transaction behavior and deployment/cache acceptance are outside this audit. The Part 17.0 bounded PASS remains the policy baseline.

## 2. Scope and inspected files

Authoritative baseline read: `project-management/reports/Part-17-0-Final-Full-Acceptance-Review.md`, `project-management/reports/Part-17-0-Provider-Consumer-Contract-Signoff.md`, `docs/reports/phase17-0-contract-freeze-final-acceptance-report.md`, `docs/architecture/phase17-consolidated-architecture-specification.md`, `docs/architecture/phase17-consolidated-acceptance-matrix.md`, `docs/architecture/phase17-development-roadmap-dashboard.md`, `docs/architecture/phase17-consolidated-implementation-readiness-assessment.md`, `docs/architecture/phase17-consolidated-implementation-roadmap.md`, and `docs/architecture/phase17-consolidated-owner-decision-register.md` (especially §23).

Current source read: `packages/core/plugin-runtime/src/Manifest/{PluginManifestValidator,VersionConstraint,ManifestErrorCode}.php`, `src/Exceptions/PluginValidationException.php`, `src/Dependencies/PluginDependencyResolver.php`, `src/Data/{PluginDescriptor,PluginPackageDiscoveryResult}.php`, `src/Contracts/{PluginCatalog,InvalidPluginPackageCatalog,PublicationRepository}.php`, `src/Catalog/ValidatedPluginPackageCatalog.php`, `src/Discovery/IsolatedPluginPackageDiscovery.php`, `src/Installation/DataOnlyPluginInstaller.php`, `src/Contributions/{DeclarativeContributionValidator,PluginContributionCatalog}.php`, `src/Bootstrap/{MetadataOnlyPluginRuntimeBootstrap,PluginRuntimeBootstrapResult}.php`, `src/Publication/{PublicationPackageFacts,PublicationPackageFactsFactory,PublicationEligibilityService,PublicationWorkflowService}.php`, `src/Operations/{RuntimeLifecycleRequest,DatabaseRuntimeLifecycleEligibilityVerifier}.php`, `src/Repositories/{DatabaseActivationSnapshotRepository,DatabasePublicationRepository}.php`, `src/Http/Controllers/{PluginCatalogController,PluginPublicationController}.php`, and `packages/core/roles-permissions/src/Support/{PermissionRegistry,AuthorizationResolver,RoleAssignmentResolver}.php`.

Test definitions inspected: `tests/Unit/{PluginManifestValidatorTest,Manifest/VersionConstraintTest,PluginDependencyResolverTest,ValidatedPluginPackageCatalogTest,DatabaseRuntimeLifecycleEligibilityVerifierTest,Contributions/DeclarativeContributionValidatorTest,Contributions/PluginContributionCatalogTest}.php`, `tests/Feature/PluginCatalogApiTest.php`, and the Part 17.0 C4 test description and recorded acceptance in the baseline reports. Read-only `git status --short` showed extensive pre-existing modified and untracked work; it was preserved.

## 3. Frozen baseline applied

Owner register §23 approves **C1** qualified support claims (declared PHP `^8.2` and Laravel `^12.0` are not blanket qualification), **C2** independent Runtime API `1.0.0`, schema and platform axes, **C3** the implemented bounded SemVer grammar rather than full Composer grammar, and **C4** endpoint-specific response formats, strict unknown-field rejection and separate public error identifiers. These are policy decisions, not production or execution acceptance. The prior provider-consumer sign-off records a bounded Part 17.0 PASS and labels the descriptor-to-lifecycle and publication paths compatible with limitations; this audit checked the corresponding current source rather than adopting that conclusion alone.

## 4. Findings A–G

### A. Identity and manifest validation — source-compatible

`PluginManifestValidator::validate()` requires schema version 1, ID, name, version and `core_api`; it bounds JSON size and depth, detects duplicate JSON keys, rejects unsupported top-level and executable metadata keys, and validates canonical lowercase dotted IDs. It binds manifest ID to the Composer namespace/slug and manifest version to package version. It rejects missing, malformed, unsupported and unsafe resource/configuration/contribution data with typed `PluginValidationException` codes. `validateForCatalog()` can retain a structurally valid but API-incompatible descriptor for visibility; installation uses strict `validate()`, and eligibility rejects incompatible input. Catalog visibility is not permission to install or activate.

### B. Version and compatibility — source-compatible, bounded grammar

`VersionConstraint` validates SemVer versions and a bounded constraint grammar with comparison operators, caret, tilde, supported wildcards, comma conjunction and OR alternatives. Its comparator orders prereleases and ignores build metadata for precedence. Unsupported syntax fails validation. `core_api` is checked against the independent `PluginApiVersion::VERSION` (`1.0.0`); schema and declared PHP/Laravel compatibility remain separate axes. There is no evidence that every PHP/Laravel version allowed by Composer metadata was qualified, and no claim of full Composer stability selection is made.

### C. Dependencies — source-compatible

The validator checks dependency keys and constraints and rejects self-dependency. `PluginDependencyResolver::assess()` checks duplicate descriptor IDs, missing or incompatible Composer/plugin dependencies and cycles, propagates blocked status, and returns deterministic ordering and issue codes. `resolve()` refuses an unsatisfied graph. Assessment is metadata only; it does not install dependencies or execute code. A duplicate dependency key in raw JSON is rejected by duplicate-key detection rather than silently overwritten.

### D. Permission and execution boundary — source-compatible

Manifest permission names are bounded, plugin-prefixed declarations. `DeclarativeContributionValidator` restricts contribution types/fields and rejects executable/markup metadata. Declaration does not create an RBAC grant: `PermissionRegistry::EXPLICIT_ASSIGNMENT_ONLY` includes `view-plugin-runtime-audit`, and `AuthorizationResolver`/`RoleAssignmentResolver` require the stored assignment, including for Super Admin. Publisher trust/signature and publication approval are separate predicates in `PublicationEligibilityService`. `PluginRuntimeBootstrapResult` initializes `executionEnabled=false`; the metadata-only bootstrap never authorizes execution. These source checks do not qualify the full P-04 loader/deployment boundary.

### E. Provider-consumer alignment — compatible with downstream proof obligations

`PluginDescriptor` carries canonical identity, Composer package/version, manifest digest, nullable content digest, compatibility, authenticity and dependency state. `IsolatedPluginPackageDiscovery` computes a content digest and dependency assessment before catalog exposure; malformed candidates are classified. `ValidatedPluginPackageCatalog` exposes `all()`, `find()` and nullable `invalidPackages()` and throws a typed unavailable exception when discovery fails. Part 17.2's `RuntimeLifecycleRequest` requires a non-null 64-hex digest and release/generation identity; `DatabaseRuntimeLifecycleEligibilityVerifier` recomputes and compares the digest and rejects catalog ambiguity/unavailability, mismatched identity, blocked dependencies, publication ineligibility and missing inventory. The nullable descriptor digest is a deliberate untrusted intermediate value; consumers fail closed rather than accepting it. Database and release evidence remain separately required.

### F. API and errors — compatible within inspected boundaries

`ManifestErrorCode` and `PluginValidationException::$errorCode` provide stable machine identifiers without making internal exception detail the public contract. The catalog controller projects bounded descriptor/invalid-package data, and publication uses its endpoint-specific projection. The Part 17.0 C4 report records real protected HTTP unknown-field 422 checks for seven boundaries; it does not prove CSRF rejection. This audit found no source basis for claiming a global response-envelope change or raw stack/SQL/secret publication. A full live API disclosure review was not performed here.

### G. Test evidence — inspected, not rerun

Unit test definitions cover valid/invalid manifests, canonical identity, duplicate keys, version operators and prerelease ordering, dependency order/missing/incompatible/cyclic results, contribution rejection, catalog failure, and lifecycle identity/digest fail-closed paths. The historical dashboard records Part 17.1 test results; the Part 17.0 sign-off records focused 33 tests/132 assertions and C4 1 test/208 assertions/0 failures/0 skips. Those are prior recorded results, not executions in this audit. `PluginCatalogApiTest` includes tests that bypass middleware or replace Gate behavior, so those alone cannot establish the real protected HTTP authorization path; the separately recorded C4 stateful-session test supplies bounded HTTP evidence. No test was run because the read-only task prohibits fixture mutation and test bootstrap/side-effect safety was not established for a new run.

## 5. Provider-consumer compatibility matrix

| Provider → consumer | Contract and output | Current evidence | Result / remaining proof |
| --- | --- | --- | --- |
| Manifest validator → isolated discovery | Validated descriptor or typed validation error; strict package identity | `PluginManifestValidator`, `IsolatedPluginPackageDiscovery` | Compatible; installed graph parity not rerun |
| Discovery → catalog | Descriptors, invalid candidates, unavailable signal | `discoverWithClassification()`, `ValidatedPluginPackageCatalog` | Compatible; failure is not silently empty |
| Version parser → dependency resolver | Bounded version/constraint evaluation | `VersionConstraint`, `PluginDependencyResolver` | Compatible within C3 grammar |
| Descriptor → publication facts | Identity, version, digest, compatibility, trust and dependency status | `PublicationPackageFactsFactory`, `PublicationEligibilityService` | Compatible; physical approval/trust evidence separate |
| Catalog → lifecycle eligibility | Exact descriptor plus candidate classification | `PluginCatalog`, `DatabaseRuntimeLifecycleEligibilityVerifier` | Compatible; nullable digest rejected until proven |
| Declared permission → Core RBAC | Declaration only; explicit assignment for restricted audit permission | `PermissionRegistry`, resolver classes | Compatible; database grant behavior not exercised here |
| Metadata bootstrap → readiness/execution | Metadata result, execution disabled | `MetadataOnlyPluginRuntimeBootstrap`, `PluginRuntimeBootstrapResult` | Compatible for metadata only; Part 17.3 trusted-cache evidence remains open |

## 6. Part 17.2 readiness matrix

| Input needed by 17.2 | 17.1 guarantee | Readiness boundary |
| --- | --- | --- |
| Canonical identity | Dotted lowercase ID, package identity/version binding | Source-ready; runtime recheck required |
| Validated manifest | Strict validated descriptor, typed rejection | Source-ready; no unvalidated metadata promoted |
| Version/compatibility | Bounded SemVer and independent API/schema axes | Source-ready within C1–C3 limits |
| Resolved dependencies | `satisfied`/`blocked`, issues, deterministic order | Source-ready; consumer must require satisfied |
| Permission declarations | Validated names/contributions, no grant inference | Source-ready; actual grants remain RBAC-owned |
| Stable outcomes | Error code and unavailable/invalid classification | Source-ready; endpoint projection remains consumer-owned |
| Trusted content/release/publication evidence | Nullable descriptor digest, separate release/inventory/approval checks | **Not supplied by manifest alone**; Part 17.2 and later gates must verify independently |

## 7. Security risks and missing evidence

No confirmed mandatory Part 17.1 source-level security blocker was found. **Medium, bounded evidence risk:** no test rerun or current installed package parity check; historical results cannot establish a fresh run. **High downstream acceptance boundary:** production publisher trust/signature verification, physical same-PDO/database behavior, release identity, trusted cache pair and P-04 execution interlock are unaccepted; none may be inferred from Part 17.1. **Low contract ambiguity if misused:** a catalog-visible, API-incompatible descriptor or nullable content digest is not an eligible package; consumers currently reject those states. Full API disclosure and every platform/version combination were not verified in this audit.

## 8. Next actions, in priority order

1. Keep Part 17.2 paused under the current phase lock. When resumed by the owner, consume only strict, reverified descriptor, digest, dependency and publication facts; do not treat catalog presence as eligibility.
2. In a separately authorized test task, establish safe bootstrap/fixture side effects before any focused Part 17.1 rerun; record exact commands and fresh results.
3. Complete separately authorized Part 17.2 physical database/transaction acceptance and Part 17.3 trusted-cache evidence acceptance before any broader readiness claim.

## 9. Operational safety and final status

Only read-only file inspection, search and `git status --short` were used before writing this single requested report. **Tests executed: none.** No database connection/SQL, Composer or Vendor operation, source/test/existing-document change, environment change, Git mutation, temporary cleanup, plugin installation/activation/execution, trust/signing change, cache publication or deployment occurred. Existing workspace modifications and untracked files were preserved.

**Final verdict: PASS WITH LIMITATIONS.** Current Part 17.1 source contracts align with the inspected frozen policy and Part 17.2 consumer interfaces, but historical test outcomes and static inspection do not constitute fresh physical or production acceptance. **Part 17.0: bounded PASS. Part 17.2: PAUSED. Part 17.3 trusted-cache acceptance: OPEN. P-04: NO-GO. Plugin activation: DISABLED. Plugin execution: DISABLED.** This report grants no permission to start Part 17.2 or any protected operation.
