# P-04 Stage 2 — Closure Review and Security Verification

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** human independent review is removed project-wide; Claude AI-assisted security audit is the accepted review approach. Security testing and audit evidence remain mandatory. Historical reviewer language in this closure review is not a current blocker.

**Date:** 2026-12-02  
**Verdict:** **BLOCKED** — authenticated evidence can be represented by caller-constructed objects without running the verifier.  
**Scope:** Read-only Stage 2 closure and PHP syntax checks. No source correction or Stage 3 work.

## 1. Executive summary and authorization

**VERIFIED:** Owner Decision Register `docs/architecture/phase17-consolidated-owner-decision-register.md` §§24–26 approves the P-04 architecture and Stages 0–5; this task authorizes only Stage 2 read-only closure. Inspected `bootstrap/release_integrity.php`, `bootstrap/core_dependency_classification_validator.php`, Stage 1 implementation/closure and Stage 2 implementation reports, the P-04 technical architecture, and the three decision documents. The required artifact, signature/digest sequence and Stage 1 invocation are represented in current source. However, the result/evidence objects can be constructed publicly, and `isProductionVerified()` trusts a caller-supplied status string. This contradicts the approved T-03 requirement that only authenticated verifier evidence be exposed as trusted. Per the stop condition, no fix was attempted. Stage 2 closure is blocked.

## 2. Required artifact and signed-byte flow

**VERIFIED source:** `MasterCoreReleaseIntegrityVerifier::REQUIRED_ARTIFACTS` in `bootstrap/release_integrity.php` lines 60–70 includes both `bootstrap/core-dependency-classification.json` and `bootstrap/core_dependency_classification_validator.php`. `verify()` checks the external Trust Set and signed manifest (roughly lines 140–276), per-artifact SHA-256/size (lines 283–328), required inventory (`validateCompleteInventory()`), then Composer graph and `verifyDependencyClassification()` (lines 331–347). Missing required classification reaches `inventory_incomplete`; initial unreadable/modified files fail before classification parsing. The Stage 1 validator source is therefore subject to the same inventory check before the verifier includes it.

**VERIFIED source:** `verifyDependencyClassification()` (lines 906–1058) rereads the five recorded paths and compares SHA-256 to verified inventory records (lines 908–938). It refuses an already loaded validator class (lines 940–949), then passes the checked classification bytes to `MasterCoreDependencyClassificationValidator::validate()` (lines 1006–1009), rather than using `validateFile()` to independently read an unverified path. The source and classification/Composer files are hashed again before evidence return (lines 1034–1047). This is a source-level check of the intended flow; no race or runtime acceptance is inferred from it.

## 3. Digest, release and build identity review

**VERIFIED source:** The manifest payload is signature-checked and its release ID is compared to the expected active release identity in `verify()` (lines 226–276). `verifyDependencyClassification()` compares classification `release_id` and `build_identity` to that signed payload (lines 1014–1022) and the embedded Composer manifest, lock and installed inventory SHA-256 values to signed artifact records (lines 1023–1032). On the success path, it creates `MasterCoreVerifiedReleaseEvidence` with release/build identities and four digests (lines 1049–1057). The classification digest comes from the signed artifact record. Stage 1 `validate()` rejects malformed schema/policy and returns the explicit code `classification_schema_valid_unverified`; the verifier performs additional authenticated binding before returning `production_verified`.

**PARTIALLY VERIFIED limit:** `verifyDependencyClassification()` requires `installed.dev === false` (lines 952–960), so the current local `dev:true` inventory cannot satisfy this source path. Full lock/installed reference equality, dependency closure, provider ordering and production candidate qualification remain later gates. No signed production candidate was inspected or executed in this review.

## 4. Fail-closed and evidence-object trust review

**VERIFIED normal failure flow:** `verify()` returns `MasterCoreReleaseIntegrityResult('failed', code)` through `failure()` and does not attach evidence when inventory, signature, classification, identity or digest checks fail. `verifyDependencyClassification()` returns `null` on its checked failures, and `verify()` maps that to a failure result (lines 341–347). Fixed codes avoid releasing keys or raw package data. Existing Trust Set, signature and inventory checks remain in place.

**CONFIRMED SECURITY DEFECT — forged trusted result:** `MasterCoreVerifiedReleaseEvidence::__construct()` is public (`bootstrap/release_integrity.php` lines 35–46) and accepts arbitrary strings as purported release/build IDs and digests. `MasterCoreReleaseIntegrityResult::__construct()` is also public (lines 8–16) and accepts that evidence plus any status string. `isProductionVerified()` tests only `status === 'production_verified'` (lines 23–26). Thus another caller can create a result shaped like a successful verification without invoking `MasterCoreReleaseIntegrityVerifier::verify()`; no provenance or constructor boundary prevents it. This is a source-level construction path, not a claim that an exploit was executed. It directly fails the task's requirement that evidence objects cannot be forged or constructed through an untrusted path. Even though current entrypoints call `verify()`, Stage 4 consumers must not be asked to trust this object type until the provenance boundary is corrected and verified.

**Other boundaries:** The evidence fields contain no signing key, credential, signature, raw manifest or path. `APP_ENV` is not used in `verifyDependencyClassification()` as a trust decision. The current public object construction defect is sufficient to stop this closure; no claim is made that every other security edge has been exhaustively tested.

## 5. PHP syntax results

Syntax-only commands used the explicit available PHP CLI, without executing the application:

| Command | Result | Exit |
| --- | --- | --- |
| `C:\newserver\xampp2\php\php.exe -l bootstrap/release_integrity.php` | `No syntax errors detected in bootstrap/release_integrity.php` | 0 |
| `C:\newserver\xampp2\php\php.exe -l bootstrap/core_dependency_classification_validator.php` | `No syntax errors detected in bootstrap/core_dependency_classification_validator.php` | 0 |

PHP syntax success does not establish runtime trust, signed-release behavior or race safety. No PHPUnit/Pest test, Composer command, Laravel bootstrap or production verification ran.

## 6. Production evidence and Stage 3 entry readiness

**UNVERIFIED / still missing:** a qualified no-dev production installed set; production classification artifact; signed candidate manifest and lock; real Trust Set/signature result; exact dependency closure/reference parity; production loader set; independent security review. `bootstrap/core-dependency-classification.json` remains absent from the current development checkout by design. P-04 remains NO-GO.

**BLOCKED for Stage 3 entry:** Correct the Stage 2 evidence-result provenance defect under a separate implementation instruction, then perform an authorized focused verification of both genuine and forged-result paths. Define how a Stage 4 consumer receives only the verifier's actual authenticated result. This report does not authorize that correction or Stage 3 implementation.

Only this new closure report was created. No source, existing report, entrypoint, provider guard, Composer/Vendor, release, Trust Set, database or deployment file was changed. No production build or signing occurred. Plugin activation and execution remain **DISABLED**.
