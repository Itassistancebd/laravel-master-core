# P-04 Stage 2 — Release Integrity Verifier Integration

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** human independent review is removed project-wide; Claude AI-assisted security audit is the accepted review approach. Security testing and audit evidence remain mandatory. Historical reviewer language in this report is not a current blocker.

**Date:** 2026-12-02  
**Verdict:** **PARTIAL PASS** — source integration and syntax are complete; runtime/security tests and a real signed production candidate remain unavailable.  
**Boundary:** Stage 2 only. Stages 3–5 not started. Stage 6 tests and Stages 7–8 production qualification/build/signing remain unauthorized. P-04 remains NO-GO; plugin activation/execution remain DISABLED.

## 1. Executive summary and authorization

**VERIFIED:** Owner Decision Register `docs/architecture/phase17-consolidated-owner-decision-register.md` §§24–26 approves the architecture and Stage 2 source scope. Stage 0 baseline and Stage 1 implementation/closure reports were read, as were the P-04 implementation authorization package, technical resolution and three decision documents. The existing verifier has a signed inventory, canonical manifest, external Trust Set, SHA-256 artifact checks and a result object. This task added the classification artifact and its standalone validator source to required artifacts, invokes the Stage 1 validator only after signed inventory and Composer graph checks, binds the classification's release/build/digest fields, and returns a non-secret evidence object only on success. No production artifact was generated and no live production authenticity is claimed.

## 2. Stage 1 integration and existing verifier architecture

**VERIFIED source:** `bootstrap/core_dependency_classification_validator.php` defines `MasterCoreDependencyClassificationValidator::validate()` and `MasterCoreDependencyClassificationResult`. Its success code is explicitly `classification_schema_valid_unverified`; supplied installed inventory is untrusted until the verifier authenticates it. `bootstrap/release_integrity.php::MasterCoreReleaseIntegrityVerifier::verify()` already validates active release identity, external pinned Trust Set, signed canonical manifest, required artifact paths, per-file hash/size, complete inventory and Composer metadata. The new `verifyDependencyClassification()` runs after those checks. The validator class file itself is required in the signed inventory; the verifier rechecks its bytes before loading it. No independent trust root, signer or signature path was introduced.

## 3. Files changed and required artifact behavior

| Path | Stage 2 change |
| --- | --- |
| `bootstrap/release_integrity.php` | Added both `bootstrap/core-dependency-classification.json` and `bootstrap/core_dependency_classification_validator.php` to `REQUIRED_ARTIFACTS`; added classification verification and `MasterCoreVerifiedReleaseEvidence` result data. |
| `project-management/reports/Part-17-P04-Stage-2-Release-Integrity-Verifier-Integration.md` | Created this report. |

No Stage 1 validator change was made. No HTTP/CLI entrypoint, `bootstrap/app.php`, provider guard, discovery, Composer, Vendor, production manifest/lock, Trust Set or plugin runtime behavior was changed. The classification artifact remains absent from this development workspace. In required verification mode, its absence reaches `validateCompleteInventory()` and returns owner-approved `inventory_incomplete`; development mode still returns `non_production_unverified` before production inventory checks. An unreadable or changed artifact fails through existing artifact read/digest behavior, or the new fixed classification read/digest code if it changes between the inventory pass and classification consumption.

## 4. Classification validation and authenticated evidence handoff

**VERIFIED source design:** `verifyDependencyClassification()` rereads the validator source, classification artifact, `composer.json`, `composer.lock` and `vendor/composer/installed.json` from paths already in the verified inventory. Each read is compared to its signed SHA-256. It refuses a validator class preloaded before this signed-source check. It reads the authenticated installed metadata, requires `dev:false`, extracts exact provider-bearing package version, selected installation reference and provider list, then calls Stage 1 `validate()`. Structural/owner-policy failure returns the validator's fixed failure code and no evidence. A successful schema result is further checked against signed `release_id`, `build_identity`, and manifest/lock/installed SHA-256. The five inputs are hashed again before returning, detecting mutation during the verification sequence. A failed `verify()` result has no evidence.

**Controlled result:** `MasterCoreReleaseIntegrityResult` now has an optional readonly `evidence` property. `MasterCoreVerifiedReleaseEvidence` carries version 1, release ID, build identity and verified SHA-256 digests for classification, production Composer manifest (`composer.json`), lock (`composer.lock`) and installed inventory. It carries no key, signature, credential, raw metadata or path. The current HTTP/CLI entrypoints are intentionally unchanged; Stage 4 must transport the actual verifier-produced result to bootstrap and require digest rechecks at every mutable read before provider manifest publication. The value object is not a signing mechanism and must not be accepted merely because another caller can construct a same-shaped object.

## 5. Digest, identity and structured error binding

**VERIFIED source:** Classification `release_id` is compared to the signed manifest payload; build ID likewise. The three embedded Composer digests are compared to the signed inventory. The classification artifact digest is taken from the verified manifest record. `production_verified` is returned only after all checks and contains all evidence fields. `APP_ENV` is not used to establish trust; the existing verifier's required/development mode behavior is retained.

| Condition | Fixed fail-closed code/path |
| --- | --- |
| Required artifact absent | `inventory_incomplete` via existing inventory gate |
| Initial artifact unreadable/modified | Existing `artifact_read_failed` / `artifact_digest_mismatch`; later classification reread uses `classification_artifact_unreadable` / `artifact_digest_mismatch` |
| Schema/policy invalid or duplicate | Stage 1 `classification_*` result returned as verifier failure |
| Release identity differs | `release_identity_mismatch` |
| Build identity differs | `classification_build_identity_mismatch` |
| Manifest digest differs | `classification_manifest_digest_mismatch` |
| Lock digest differs | `classification_lock_digest_mismatch` |
| Installed inventory digest differs | `classification_inventory_digest_mismatch` |
| Missing/preloaded validator or other evidence | `classification_evidence_unavailable`; malformed/development installed view uses `classification_inventory_invalid` |

All failures return only a fixed code with `evidence=null`; no warning-only downgrade is added. The initial signed manifest and Trust Set signature checks still precede classification parsing.

## 6. Security invariant and limitation review

**VERIFIED static boundary:** Required presence, signed digest, same release/build identities, no local `dev:true` substitution, and failure-without-evidence are represented in current source. Stage 1 package allowlist, exact Runtime exception, conditional Passkeys label, CRUD opt-in label, Tinker risk label and execution-disabled policy were not changed. The verifier does not load any plugin package code to classify it. There is no new provider or plugin activation path.

**PARTIALLY VERIFIED / remaining Stage 4–5 obligations:** The installed provider reference extraction uses Composer's indicated installation source or dist reference; Stage 5 must independently prove lock/installed exact reference and dependency closure for a qualified candidate. Provider list ordering is currently exact; Stage 4/5 must settle canonical set handling against authenticated installed metadata without loosening the allowlist. The verifier evidence object is a readonly transport, not unforgeable proof in arbitrary PHP code; Stage 4 must accept it only from the entrypoint's actual `verify()` result and fail on missing/stale values. The between-check-and-use interval cannot be accepted without Stage 4 consumer rechecks and immutable signed-release publication. Full physical immutability is not established by this source change.

**UNVERIFIED production evidence:** No actual signed no-dev candidate, classification artifact, manifest/lock pair, external production Trust Set operation, production loader-set observation, independent security review or final P-04 owner acceptance exists from this task.

## 7. PHP syntax and tests

**VERIFIED syntax-only commands/results:**

- `C:\newserver\xampp2\php\php.exe -l bootstrap/release_integrity.php` → `No syntax errors detected`, exit 0.
- `C:\newserver\xampp2\php\php.exe -l bootstrap/core_dependency_classification_validator.php` → `No syntax errors detected`, exit 0 (unchanged Stage 1 file, checked for integration context).

**NOT RUN:** PHPUnit, Pest, Laravel bootstrap, Composer, application scripts, production verifier fixtures or signing. Stage 6 test execution is not authorized. Syntax results do not prove the validator invocation, specific error codes, package-set equality, race handling or candidate authenticity.

## 8. Stage 3 entry preconditions and final verdict

**PARTIAL PASS:** Stage 2 source wiring follows the approved architecture and syntax is valid, but there is no authorized behavioral test or signed production artifact to establish full acceptance. Before Stage 3, review the verifier/evidence contract, fix any issue found by separately authorized focused tests, preserve the Stage 1 exact policy, and define one canonical plugin predicate with golden vectors and the exact Runtime exception. Stage 3 must not assume this result by itself authorizes provider loading; Stage 4 entrypoint handoff and Stage 5 graph qualification remain separate.

Only the verifier source and this new report changed in this task. No Composer/Vendor, database, production build, manifest generation, signing, Trust Set, deployment, cache publication, plugin installation, activation or execution operation occurred. Existing workspace work was preserved. **P-04 NO-GO; plugin activation/execution DISABLED.**
