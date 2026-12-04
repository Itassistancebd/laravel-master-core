# P-04 Stage 2 — Authenticated Evidence Construction Remediation

**Date:** 2026-12-02  
**Verdict:** **PASS for source-level remediation**, bounded to ordinary application calls and static/syntax review. No runtime or production acceptance is claimed.  
**Boundary:** Stage 2 only. Stages 3–5 not started; Stage 6 tests and Stages 7–8 production work remain unauthorized. P-04 remains NO-GO and plugin activation/execution remain DISABLED.

## 1. Confirmed vulnerability and root cause

`project-management/reports/Part-17-P04-Stage-2-Closure-Review.md` identified that `MasterCoreReleaseIntegrityResult::__construct()` and `MasterCoreVerifiedReleaseEvidence::__construct()` were public, while `isProductionVerified()` checked only `status === 'production_verified'`. An ordinary caller could therefore create a same-shaped result and evidence without running `MasterCoreReleaseIntegrityVerifier::verify()`. A status string was incorrectly treated as verification provenance.

## 2. Affected classes and call sites

**VERIFIED:** In `bootstrap/release_integrity.php`, `MasterCoreReleaseIntegrityResult` carries status/code/release ID and optional evidence, `MasterCoreVerifiedReleaseEvidence` carries non-secret release/build IDs and four SHA-256 digests, and `MasterCoreReleaseIntegrityVerifier::verify()` is the genuine issuance path. The searched construction sites outside `vendor/` are in this verifier file: development results, failed results, and the successful verified result/evidence. `public/index.php` and `artisan` call `verify()` and then `isProductionVerified()`; the relevant release verifier unit tests also call `isProductionVerified()`. No inspected call site reads the former public evidence property directly. No entrypoint or provider guard file was changed.

## 3. Security design and files changed

**VERIFIED source change:** `bootstrap/release_integrity.php` is the only source file modified. `MasterCoreReleaseIntegrityResult::$evidence` is now private. `isProductionVerified()` calls `MasterCoreReleaseIntegrityVerifier::isIssuedProductionResult($this)` rather than comparing a status string. `verifiedEvidence()` returns evidence only when that check passes. `MasterCoreVerifiedReleaseEvidence::isAuthenticated()` similarly consults the issuer. The verifier holds private process-local `WeakMap` registries keyed by the *exact object identities* of issued results and evidence. Their snapshots include the release/build IDs and all four digests; a field mismatch fails the check. The only normal registration call is the private `issueProductionResult()` at the end of `verify()` after signature, inventory, Composer and classification verification have succeeded.

The new report `project-management/reports/Part-17-P04-Stage-2-Trust-Boundary-Remediation.md` is the only other file created. Stage 1 validator, existing reports and owner decisions were not changed. This adds no signer, secret, Trust Set, database or release artifact.

## 4. Construction restrictions and provenance

**VERIFIED static behavior:** Public constructors can still create *untrusted* objects for failure/development compatibility, but cannot insert those objects into either private issuer registry. A manually constructed result with `status='production_verified'` returns false from `isProductionVerified()` and null from `verifiedEvidence()`. A separately constructed evidence object returns false from `isAuthenticated()`. `issueProductionResult()` checks release ID, build ID, evidence version and 64-hex digest shape, then registers the result/evidence object identities and field snapshots. It is called only after the successful verifier path; failure/development paths return unregistered objects and cannot expose trusted evidence. The result's private evidence field is not directly available to ordinary consumers.

**Identity binding:** `isIssuedProductionResult()` requires the issued object identity, `production_verified` status, `release_verified` code, matching registered evidence identity, registered evidence fields and matching release ID. `isIssuedEvidence()` requires the issued evidence identity and exact release/build/digest snapshot. `verifiedEvidence()` therefore gates the non-secret digest handoff on actual verifier issuance. Existing HTTP/CLI calls to `isProductionVerified()` remain signature-compatible.

## 5. Reflection, serialization and cloning

**VERIFIED language-boundary assessment:** Cloning or unserializing a genuine result/evidence creates a new PHP object identity that has no `WeakMap` entry; the reconstructed object's trust checks return false. Public construction likewise has no registry entry. PHP Reflection or bound closures executing arbitrary code in the same process can inspect or invoke private members, including the private issuance method or registry. PHP visibility and a process-local registry cannot defend against hostile PHP code already executing with the same process privileges. The P-04 boundary must continue to prevent untrusted plugin PHP from loading before verification; this remediation is an application API/provenance control, not a sandbox against malicious trusted Core code. Stage 4 must consume only the entrypoint's actual `verify()` result and call `isProductionVerified()`/`verifiedEvidence()`, not trust a copied status constant or raw object fields alone.

## 6. `isProductionVerified()` guarantees and limits

**VERIFIED source:** A status string alone can no longer make it true. It requires that this exact result and its exact evidence were registered by `issueProductionResult()` following successful verification, with release/build/digest fields unchanged. Failed verifier paths call `failure()` and never register evidence. The evidence contains no private signing key, signature, credential, raw manifest or secret material.

**UNVERIFIED runtime:** No test execution was authorized, so source-level reasoning and syntax do not prove the PHP `WeakMap` behavior in every fixture, the complete signed-release flow or external process integrity. The trusted-code/Reflection limitation above remains. No production classification artifact or signed no-dev candidate exists in this task.

## 7. PHP syntax results and deferred tests

| Syntax-only command | Result | Exit |
| --- | --- | --- |
| `C:\newserver\xampp2\php\php.exe -l bootstrap/release_integrity.php` | `No syntax errors detected in bootstrap/release_integrity.php` | 0 |
| `C:\newserver\xampp2\php\php.exe -l bootstrap/core_dependency_classification_validator.php` | `No syntax errors detected in bootstrap/core_dependency_classification_validator.php` | 0 |

No PHPUnit, Pest, Composer, Laravel bootstrap or application script was run. A separately authorized Stage 6 test must assert forged public construction, fake status, independent evidence, clone and serialize/unserialize all fail trust checks; a genuine signed fixture succeeds; every failed verifier branch has null trusted evidence; entrypoints still fail closed; release/build/digest changes are rejected. Such tests must not be replaced by syntax success.

## 8. Stage 2 closure readiness and final verdict

**PASS for the narrow source remediation:** Static inspection shows no ordinary public path to mint a *trusted* result or authenticated evidence. Existing entrypoint and test call signatures are compatible. **Stage 2 closure may be reconsidered in a separate review**, subject to authorized behavioral evidence and the PHP same-process limitation. This report does not approve Stage 3 and does not claim P-04 acceptance.

Only the verifier source and this report changed. No Composer/Vendor, database, production manifest/lock, Trust Set, signing, build, deployment, cache publication, plugin installation, activation or execution operation occurred. Existing workspace changes were preserved. **P-04 NO-GO; plugin activation/execution DISABLED.**
