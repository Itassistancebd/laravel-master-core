# P-04 Stage 3 Scope Resolution and Stage 4 Evidence Handoff

**Date:** 2026-12-02  
**Task type:** Read-only source-verified planning. No implementation, PHP execution, tests or Composer commands.  
**Verdict:** **CONDITIONALLY READY — OWNER SCOPE DECISION REQUIRED**. The prior Stage 3 prompt excluded two files needed for complete canonical enforcement; an exact cross-file scope decision is required before source work resumes. P-04 remains NO-GO; plugin activation/execution remain DISABLED.

## 1. Executive summary and current blocker

**VERIFIED:** Owner Decision Register `docs/architecture/phase17-consolidated-owner-decision-register.md` §§24–26 approves Option C, package decisions, T-01–T-09 and source Stages 0–5. The prior Stage 3 report `project-management/reports/Part-17-P04-Stage-3-Canonical-Package-Classification.md` correctly stopped: the security-sensitive release verifier and Stage 1 validator have separate predicates, but that task prohibited editing them; the provider guard cannot receive authenticated evidence until Stage 4 entrypoint/bootstrap wiring. Read current verifier, validator, guard, discovery, Runtime provider, entrypoints, all Stage 1/2 reports, Stage 2 remediation/final closure, Stage 3 report, authorization package, technical architecture and three P-04 decision documents. The current source has not already resolved the gap.

**RECOMMENDATION:** Stage 3 needs narrow permission to edit `bootstrap/release_integrity.php` and `bootstrap/core_dependency_classification_validator.php` along with the guard's **identity-only** calls and isolated discovery. Stage 4 must own any guard enforcement/write-path change and all entrypoint/bootstrap evidence transport. Keep the Stage 1 exact package policy as the sole trust list. No new package or trust decision is needed; the *file scope and sequence* need explicit owner confirmation because the prior Stage 3 task forbade these edits.

## 2. Four-component predicate inventory

| Component and exact source | Current predicate / consumer | Proposed change and stage | Dependency, invariant, acceptance |
| --- | --- | --- | --- |
| `bootstrap/release_integrity.php::MasterCoreReleaseIntegrityVerifier::isPluginPackage()` | Type `master-core-plugin` or `vendor/master-core-plugin-*` regex, called from `validatePackageRecord()` and `validateComposerSecurityMetadata()` before autoload. Uses `i` flag; see current source around lines 1156, 1256, 1276, 1422. | **Stage 3:** replace calls with one canonical pure identity method defined in this already pre-autoload file; remove/delegate the old private heuristic. | New method cannot trust artifact before signature. Reject invalid name/type and plugin-shaped nonconforming identities; exact Runtime exception. Signed release gate must remain fail closed. |
| `bootstrap/core_dependency_classification_validator.php::MasterCoreDependencyClassificationValidator::validate()` | Exact `POLICY` map (17 approved names) and separate plugin-prefix check before map lookup (around lines 25, 108–122). | **Stage 3:** use the same pure identity method for plugin/Runtime identity, while retaining this exact map as the only package trust list. | The validator still parses policy only; it cannot authenticate its bytes or caller inventory. Same identity vectors as verifier. |
| `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php::isPluginPackageCandidate()` | Type/name heuristic used by `validatePackages()` and `expectedManifest()` (around lines 104–159, 195–213). It currently rereads mutable `installed.json` and may replace `packages.php`. | **Stage 3 only if identity-call replacement is isolated:** delegate predicate calls to canonical pure method, preserving all current filtering/write behavior. **Stage 4:** change guard API/logic to require verifier-issued evidence and enforce exact classified providers before write. | A Stage 3 predicate-only edit must fail closed if canonical class unavailable; it must not claim provider allowlisting or begin Stage 4. Stage 4 negative tests must prove no cache write/provider registration on missing evidence. |
| `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php::hostComposerVersions()` | Same type/name heuristic rejects plugin candidates from host Composer versions (around line 210–241). `discoverWithClassification()` also checks isolated directory grammar separately (around line 91). | **Stage 3:** call canonical pure Composer identity API for host graph. Keep isolated package-directory grammar separate because it is a path/manifest contract, not provider trust. | Do not change discovery loading/catalog behavior. Identity vectors must agree with verifier/guard/validator; malformed host metadata fails closed. |

**VERIFIED mismatch risk:** The verifier's name regex is case-insensitive while guard/discovery are case-sensitive. The validator uses a third literal exception/prefix expression. Valid Composer names are lowercase in the verifier, yet the predicates are not themselves identical for arbitrary input. Treat equivalence as **UNVERIFIED** until one implementation or shared golden vectors cover all relevant inputs.

## 3. One canonical classification API design

**RECOMMENDATION:** Define `final class MasterCorePackageClassification` in the existing dependency-free `bootstrap/release_integrity.php`, alongside the pre-autoload verifier. This avoids executing a newly introduced PHP file before its signed hash is checked and avoids a Composer/Laravel/Plugin Runtime dependency in the verifier. The class has two layers under one API, never a second allowlist:

1. `public static function identity(string $packageName, ?string $composerType): string` is pure and returns a closed identity kind: `plugin_package`, `core_runtime_exact`, `ordinary_package`, or `invalid_identity`. It validates lowercase exact Composer names and type shape; rejects wildcard/path/ambiguous inputs; recognizes only the literal `itassistance-bd/laravel-master-core-plugin-runtime` as the Core Runtime exception. Name/type disagreement cannot grant trust. `plugin_package` indicates exclusion from provider loading, **not** permission to execute it.
2. `public static function classify(string $packageName, ?string $composerType, MasterCoreReleaseIntegrityResult $result): MasterCorePackageClassificationDecision` consumes only `$result->verifiedEvidence()` plus a verifier-issued immutable normalized package classification map. It returns one closed status: `trusted_core_dependency`, `approved_third_party_dependency`, `conditional_dependency`, `opt_in_core_package`, `plugin_package`, `unclassified`, or `invalid_evidence`, with a fixed reason code and no raw metadata. A result not issued by `verify()`, missing map/digest/identity, or a stale/mismatched release fails `invalid_evidence`. An unclassified package with a provider must later be rejected by Stage 4. The result never grants plugin execution or provider registration by itself.

The `MasterCorePackageClassificationDecision` may be a small readonly value object in the same `bootstrap/release_integrity.php`; no new trust root or second policy map is justified. The exact Stage 1 `POLICY` table remains the authoritative individual package-policy source. `classify()` must read the normalized entries produced by its validator from the verifier-issued evidence, not reparse a caller's artifact or infer approval from package prefixes. `MasterCoreVerifiedReleaseEvidence` currently carries digests/IDs but no package map; Stage 3 must extend it with a private immutable scalar-only classification snapshot (arrays of exact strings, no mutable nested `stdClass`) produced after `MasterCoreDependencyClassificationValidator::validate()` succeeds. `isIssuedEvidence()` must bind the snapshot to its issuer registry as well as the existing release/build/digest fields. Return copies or readonly decisions, not mutable internal references. This is a **proposed** source contract; no class or method was added in this task.

## 4. Dependency direction and verifier/validator scope

**RECOMMENDATION dependency order:** the existing `bootstrap/release_integrity.php` defines the pure canonical API and verifier before Composer autoload. Its pure `identity()` may be used while verifying Composer metadata because it derives no trust. The verifier authenticates the signed manifest, required artifact paths and bytes, including the Stage 1 validator source and classification JSON. Only then does it include the validator, pass checked bytes and verified installed facts, compare release/build/digests, and issue an evidence object with an immutable validated package snapshot. The validator may call the already loaded pure `identity()` for exact Runtime/plugin decisions but cannot call `classify()` or mark evidence authenticated. The evidence-backed `classify()` checks `verifiedEvidence()` and snapshot provenance; it does not authenticate the artifact itself. This breaks the apparent cycle: **pure identity → authenticated verifier → policy validator → verified evidence → trusted classification decision**.

**Stage 3 exact verifier edit:** `bootstrap/release_integrity.php` — add the canonical class/decision, replace three `isPluginPackage()` call sites, retain or delegate any legacy wrapper temporarily, extend `MasterCoreVerifiedReleaseEvidence` and its issuance snapshot with normalized validated policy entries. Preserve `REQUIRED_ARTIFACTS`, signature/Trust Set sequence and failure codes. No entrypoint or guard write-path change.

**Stage 3 exact validator edit:** `bootstrap/core_dependency_classification_validator.php` — replace the independent plugin-name/Runtime exception branch with canonical pure `identity()` calls; retain exact `POLICY` entries, closed schema, provider checks and unverified success status. A standalone validator invocation without the canonical class must fail closed, never fall back to its old regex. Source-only integration does not qualify signed production bytes.

## 5. Discovery and provider-guard integration boundary

**RECOMMENDATION Stage 3:** Replace the host Composer candidate test in `IsolatedPluginPackageDiscovery::hostComposerVersions()` with `MasterCorePackageClassification::identity()`. Replace only the guard's `isPluginPackageCandidate()` implementation (or its two call sites) with the same pure API. These edits must not change `validateAndRefresh()`'s cache-write order, package allowlisting, provider acceptance or read behavior; if a predicate-only guard edit cannot preserve those paths, defer that edit to Stage 4 and mark Stage 3 acceptance conditional on a documented adapter. The guard should fail closed when the canonical class is unavailable, especially on direct bootstrap. It must not treat the Stage 3 pure predicate as authenticated provider approval.

**RECOMMENDATION Stage 4:** Change the guard signature/behavior so it receives an actual verifier-issued production result/evidence and the exact release root, checks `isProductionVerified()` and `verifiedEvidence()`, rehashes any classification/installed/root Composer bytes it rereads against the evidence, applies the validated package map to the exact installed provider-bearing set, and rejects unclassified or plugin-shaped provider packages before writing `bootstrap/cache/packages.php` or allowing protected provider registration. Development `non_production_unverified` remains metadata-only and cannot confer production classification. Do not use raw status constants, caller booleans or mutable `installed.json` as trust. If evidence or any digest mismatches, abort without publishing a new package manifest. Actual guard side effects and production loading evidence belong to Stage 4/6/7, not this planning report.

## 6. Stage 4 authenticated evidence handoff contract

| Field or lifecycle item | Required contract |
| --- | --- |
| Issuer and type | `MasterCoreReleaseIntegrityVerifier::verify()` returns `MasterCoreReleaseIntegrityResult`; only `isProductionVerified() === true` and non-null `verifiedEvidence()` may be used. `MasterCoreVerifiedReleaseEvidence::isAuthenticated()` remains true for that exact issued object. |
| Identity | `releaseId` and `buildIdentity` from the signed manifest and validated classification must match the active release/entrypoint context. No independent caller identity string establishes trust. |
| Digests | `classificationSha256`, `composerManifestSha256`, `composerLockSha256`, `installedInventorySha256` are signed-inventory-derived, versioned and checked against any guard reread. The validated package map is issuer-bound and immutable. |
| Acquisition | `public/index.php` and `artisan` obtain the same type of result by invoking `verify()` before Composer autoload. They pass the actual object through a controlled process-local bootstrap handoff; do not reconstruct it from constants or serialize it. |
| Ownership/lifetime | One request/CLI process boot owns its result; no persistence, cache, database write or cross-process transfer. A clone/unserialized copy is not issuer-registered. All protected loading requires live evidence. |
| Failure | Verifier failure, non-production-unverified mode, null/forged/stale evidence, digest mismatch, invalid map or wrong release/build identity prevents protected provider loading and cache publication with fixed non-secret errors. Core failure handling remains as approved; no plugin execution path opens. |

**VERIFIED current gap:** `public/index.php` and `artisan` presently define status/release-ID constants only, and `bootstrap/app.php` calls `PluginProviderMetadataGuard::validateAndRefresh()` with `PackageManifest` alone. The guard rereads `installed.json` without Stage 2 evidence. The handoff above requires Stage 4 changes; this report makes none. The PHP same-process Reflection limitation in the Stage 2 final closure remains: issuer identity is not a sandbox against hostile code already running with Core privileges.

## 7. Exact source scopes and ordered implementation sequence

| Step | Stage / exact file scope | Dependency and acceptance boundary |
| --- | --- | --- |
| 1. Canonical API | **Stage 3:** `bootstrap/release_integrity.php` | Pure identity and closed decision type; no trust list; no artifact read or provider load. |
| 2. Validator integration | **Stage 3:** `bootstrap/core_dependency_classification_validator.php` | Use pure identity only; preserve 17 exact policy entries and unverified status. |
| 3. Verifier integration | **Stage 3:** `bootstrap/release_integrity.php` | Replace predicate calls; issue immutable validated package snapshot only after signed verification; bind it in issuer registry. |
| 4. Discovery integration | **Stage 3:** `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php` | Same identity decisions on host Composer graph; isolated directory grammar separate. |
| 5. Guard identity integration | **Stage 3 if predicate-only:** `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | Delegate pure identity without changing provider cache/write behavior; otherwise defer entire guard edit to Stage 4 and report conditional Stage 3 status. |
| 6. Handoff contract | **Stage 3 design only:** no entrypoint edit | Freeze evidence type, snapshot and failure semantics above. |
| 7. Entrypoint enforcement | **Stage 4:** `public/index.php`, `artisan`, `bootstrap/app.php`, `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | Real result handoff, direct-bootstrap rejection, pre-registration guard and digest checks. `PluginRuntimeServiceProvider.php` is inspected but not a justified enforcement location because it runs later. |

No Composer manifest/lock, Vendor, Trust Set, signing, database, plugin activation or execution file is in this proposed scope. The Stage 1 validator map is not copied into another source file. Exact source changes and acceptance still require the owner to resolve the prior Stage 3 prompt's narrower prohibition before implementation.

## 8. Future Stage 6 security-test mapping

**RECOMMENDATION, not executed:** Extend `tests/Unit/ReleaseIntegrityVerifierTest.php`, `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php`, and `packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php` only under a separate Stage 6 test authorization. A shared golden-vector corpus must assert verifier, validator, guard and discovery agree on valid/invalid names, type disagreement, lookalikes, upper/lower case and the exact Runtime exception. Negative fixtures must prove unclassified provider-bearing packages, plugin-shaped providers, conditional Passkeys without Fortify edge, CRUD outside opt-in profile, Tinker outside its approved inclusion/risk terms, forged/missing evidence, release/build/digest mismatch, HTTP/CLI handoff mismatch and direct guard bypass fail closed. Positive cases must show individually approved Core/third-party provider sets survive without enabling plugin execution. Record exact commands, fixture provenance, expected fixed errors and real results; no such test has run in this task.

## 9. Authorization matrix and remaining risks

| Activity | Current status |
| --- | --- |
| Owner architecture T-01–T-09 and package decisions | APPROVED, with exact conditions |
| Stages 0–5 general source scope (§26) | APPROVED; prior Stage 3 task's narrower file restrictions unresolved |
| This read-only scope-resolution report | AUTHORIZED |
| Expanded Stage 3 edits to verifier/validator | **OWNER SCOPE DECISION REQUIRED** before execution under a new task |
| Stage 4 entrypoint/guard handoff | NOT STARTED; separate Stage 4 task required |
| Stage 6 tests | NOT AUTHORIZED |
| Stages 7–8 candidate/build/signing | NOT AUTHORIZED |
| Independent security review | REQUIRED — PENDING |
| P-04 final acceptance | NO-GO |

**PARTIALLY VERIFIED risks:** A Stage 3 identity-only guard edit could change development/direct-bootstrap behavior before Stage 4 handoff; fail closed and defer if this cannot be isolated. A mutable nested map inside evidence would undermine snapshot integrity; normalize to scalar arrays and bind every field to the issuer. Stage 5 still must establish exact lock/installed reference, dependency closure, no-dev scope and profile-specific inclusion. Stage 6 tests and an actual signed production candidate remain unavailable. No classification approval grants plugin execution or Passkeys feature activation.

## 10. Final verdict and operational safety

**CONDITIONALLY READY — OWNER SCOPE DECISION REQUIRED.** The source locations, dependency direction and Stage 4 handoff are explicit and architecture-compatible, but the previous Stage 3 prompt prohibited verifier/validator edits required for a single canonical security predicate. Resolve that exact scope first. This report does not implement, authorize, test or approve Stage 3/4. P-04 remains **NO-GO**; plugin activation/execution remain **DISABLED**.

Only this report was created. No source, existing report, test, Composer/Vendor, production artifact, manifest/lock, Trust Set, signing, database, entrypoint, provider loading or deployment change occurred. No PHP script, test suite or Composer command was executed. Existing tracked and untracked work was preserved.
