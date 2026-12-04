# P-04 Provider Metadata Policy

**Decision ID:** P04-OWNER-DECISION-002 / Decision A
**Status:** PROPOSED - PENDING OWNER APPROVAL. Not approved. Not implemented.
**Date prepared:** 2026-12-02
**Part:** 17 - Secure Plugin System
**Authorization boundary:** Documentation only. No implementation, test execution, Composer, database, signing, release, cache or Git change.
**Related review:** `project-management/reports/Part-17-P04-Provider-Metadata-Source-Compatibility-Review.md`
**Related decisions:** `P04-Trusted-Core-Dependency-Classification.md`, `P04-Release-Classification-Contract.md`
**P-04 acceptance:** NO-GO. Plugin activation: DISABLED. Plugin execution: DISABLED.

---

## 1. Purpose

This document states the proposed Provider Metadata Policy for P-04. It defines which Composer packages may cause Laravel Service Provider registration, how that permission is proven, and how the system behaves when proof is missing or invalid.

This document is a proposal. It records policy direction only. It does not authorize code, tests, schema, release, Trust Set, configuration or deployment changes.

## 2. Authority and status of prior decisions

Two different decisions are often confused under the label "P-04". They must be kept separate.

| Item | Subject | Repository status |
|---|---|---|
| P04-01 | P-04 execution and loading boundary: **Option A, Metadata-only Plugin Architecture** | **APPROVED** in `docs/architecture/phase17-consolidated-owner-decision-register.md` (Section 1). Architecture approval only; implementation is not authorized. |
| P04-POLICY-001 | Provider metadata policy: **Option C, Explicit Provider Allowlisting** | **NOT FOUND in the repository.** The decision package states it was approved "in conversation". No repository document records that approval. |

Verified facts:

- The identifiers `P04-POLICY-001` and `P04-IMPL-SPEC-001` do not exist anywhere under `docs/` or `project-management/`.
- The only documents in the repository that use the phrase "Option C" are unrelated: `docs/architecture/phase17-composer-constraint-evaluator-assessment.md` and `docs/architecture/Part-17-0-Sanctum-Tokenable-Model-Compatibility-Assessment.md`.
- The owner decision register records **Option A** for the P-04 execution/loading boundary, not provider allowlisting.

**Consequence:** Decision A in this package is recorded as **PENDING**. The owner's stated intention to confirm Option C is preserved as an assertion, but it is not treated as an approved repository decision. Approving this document would create the missing repository record.

## 3. Definitions

- **Core Package:** a Composer package shipped and maintained as part of Laravel Master Core.
- **Trusted Core Dependency:** a package explicitly listed, by exact Composer name, in the signed classification artifact, with an exact provider set. Being a Core Package or a popular dependency does not by itself make a package a Trusted Core Dependency.
- **Plugin Package:** a package matching the existing Plugin Security Policy identity rule (Composer `type` equal to `master-core-plugin`, or a name matching `^[a-z0-9][a-z0-9._-]*/master-core-plugin-`).
- **Unclassified Package:** any installed package that is not a Trusted Core Dependency and not an Approved Plugin Package.
- **Classification Artifact:** the signed JSON document that maps exact package names to exact provider sets and environment scope.
- **Provider Metadata:** the `extra.laravel.providers` value of a Composer package, plus any equivalent provider declaration that Laravel package discovery would consume.

## 4. Policy rules

The following rules are **PROPOSED**. Each rule is normative only after owner approval.

### R1 - Explicit classification
Every package whose provider metadata may be registered MUST be explicitly classified as a Trusted Core Dependency in the signed Classification Artifact.

### R2 - Exact identity only
Classification MUST use exact Composer package names (`vendor/name`) validated against the existing lowercase name pattern. Wildcards, globs, prefixes, vendor-wide grants, regular expressions and pattern matching MUST NOT grant trust.

### R3 - Names and types do not establish trust
A package name prefix, Composer `type`, lock-file presence, vendor namespace, popularity or Core metapackage membership MUST NOT by itself establish trust.

### R4 - Unclassified packages must not declare providers
An Unclassified Package MUST NOT declare `extra.laravel.providers` in a verified production release. If it does, verification MUST fail closed.

### R5 - Plugin packages follow the existing Plugin Security Policy
Plugin Packages MUST continue to be excluded from Laravel provider discovery and MUST continue to be rejected by the release Composer policy. Classification MUST NOT admit a Plugin Package. A Plugin Package that also appears in the Classification Artifact is a conflict and MUST fail.

### R6 - Classification is covered by signed release integrity
The Classification Artifact MUST be part of the signed release inventory and MUST be verified by the existing `ReleaseIntegrityVerifier` through the existing manifest signature and Trust Set. No separate, unsigned trust channel is permitted.

### R7 - Fail closed
Missing, malformed, unsigned, stale, duplicated, conflicting, tampered or unauthorized classification MUST fail closed in production. Warning-only fallback is prohibited.

### R8 - No automatic plugin registration or execution
No rule in this policy authorizes automatic plugin provider registration, plugin activation or plugin execution. `execution_enabled` remains `false`.

### R9 - No new persistence
This policy introduces no database table, migration, queue, cache authority or external service. Classification is release metadata.

### R10 - Single documented plugin predicate
Plugin identity MUST have one documented canonical definition. Because the release verifier runs before Composer autoload and must stay dependency-free, copies are permitted, but every copy MUST be pinned by one shared golden-vector test corpus.

## 5. Failure behavior

The authoritative failure matrix is in `P04-Release-Classification-Contract.md`. Summary:

| Condition | Required result |
|---|---|
| Approved Core package with exact providers | PASS |
| Unclassified package with providers | FAIL |
| Unclassified package without providers | PASS, subject to other release checks |
| Duplicate classification (same name, or duplicate JSON key) | FAIL |
| Conflicting classification (provider set differs from installed metadata) | FAIL |
| Missing Classification Artifact in production | FAIL |
| Invalid signature | FAIL |
| Modified Classification Artifact | FAIL |
| Unexpected or stale package identity | FAIL |
| Plugin Package violating Plugin Security Policy | FAIL |
| Any production verification failure | No warning-only fallback |

## 6. Relationship to existing controls

| Existing control | Location | Relationship |
|---|---|---|
| Pre-bootstrap release gate | `bootstrap/release_integrity.php`, invoked from `public/index.php` and `artisan` | Owns signature, Trust Set, inventory and digest verification. Classification is validated here. |
| External Trust Set | `MASTER_CORE_RELEASE_TRUST_SET_PATH`, `..._VERSION`, `..._SHA256` (`bootstrap/release_integrity.php` lines 127-129) | Authenticates the manifest. Classification must not create a second trust anchor. |
| Signed manifest | `bootstrap/release-manifest.json`; `MANIFEST_FIELDS` line 69; inventory scan line 608 | Classification file is an ordinary signed inventory artifact. |
| Provider guard | `PluginProviderMetadataGuard::validateAndRefresh`, called at `bootstrap/app.php` line 37 | Enforces the decision at boot and writes `bootstrap/cache/packages.php`. |
| Plugin predicate | Guard lines 154-160; discovery line 236; release verifier `isPluginPackage` | Must remain aligned by shared vectors. |
| Plugin execution boundary | `PluginRuntimeBootstrapResult` line 18 (`executionEnabled = false`) | Unchanged. |

## 7. Verified current behavior that this policy would change

Verified from source on 2026-12-02:

1. The guard validates package names, duplicate names and the `dont-discover` shape (`PluginProviderMetadataGuard.php` lines 104-151), but it never validates `extra.laravel.providers`.
2. The guard copies the entire `extra.laravel` array into the expected manifest (`PluginProviderMetadataGuard.php` line 203), so any non-plugin package keeps its providers.
3. The release Composer policy checks plugin references through `containsPluginReference` (`bootstrap/release_integrity.php` around lines 1020-1025 and 1125), which is a heuristic, not a provider allowlist.
4. No trusted Core Dependency list exists. Root `composer.json` has an empty `extra.laravel.dont-discover`; that is an exclusion list, not a trust list.
5. The guard re-reads `vendor/composer/installed.json` (`PluginProviderMetadataGuard.php` line 42) after the release verifier has already verified it.

These are the behaviors that R1-R7 are intended to replace.

## 8. What this policy does not authorize

- No PHP, Composer, Vendor, `.env`, Trust Set, signing key, manifest, cache, release or Git change.
- No test, PHPUnit, Pest, PHP script or Composer command.
- No database connection, SQL, migration, DDL or DML.
- No creation of the Classification Artifact.
- No plugin installation, activation or execution.
- No change to P-04 acceptance status, which remains NO-GO.

## 9. Owner approval block

| Field | Value |
|---|---|
| Decision A - Confirm Option C explicit provider allowlisting | **PENDING** |
| Approver | Project Owner |
| Approval date | NOT RECORDED |
| Repository record created by this document | No - this document is the proposed record |
| Implementation authorized | No |

## 10. Unverified items

- Whether Option C was formally approved in conversation. **UNVERIFIED in repository.**
- Whether the approved policy text differs from the rules above. **UNVERIFIED** because `P04-POLICY-001` is absent.
- Whether the production build uses `--no-dev`. **UNVERIFIED.** This affects Decision D.
- Final artifact location. **UNRESOLVED.** See `P04-Release-Classification-Contract.md`.

---

## 11. Revision 2 - Final owner decision package (P04-FINAL-OWNER-DECISION-PACKAGE-003)

**Revision date:** 2026-12-02
**Previous content:** Sections 1-10 are preserved unchanged. This section adds the final package state; it does not erase or supersede the earlier history.

### 11.1 Owner-selected directions

The owner has selected the following directions. They are recorded here as **SELECTED / PENDING FORMAL RECORDING**, not as formally approved repository decisions.

| Decision | Selected direction | Recorded status |
|---|---|---|
| A | Option C - Explicit Provider Allowlisting | SELECTED / PENDING FORMAL RECORDING |
| D | Exclude development dependencies when production uses `--no-dev` | SELECTED / PENDING FORMAL RECORDING |
| E | Strict fail-closed | SELECTED / PENDING FORMAL RECORDING |
| F | Include the classification artifact in the existing signed release inventory | SELECTED / PENDING FORMAL RECORDING |
| G | Reuse existing Release Integrity Verifier components | SELECTED / PENDING FORMAL RECORDING |

Decisions B and C are **not selected**. They remain pending individual package approval. See `P04-Trusted-Core-Dependency-Classification.md`, Revision 2.

### 11.2 Supporting evidence found after Revision 1

- `--no-dev` is not merely proposed. It is **owner-approved as the proposed production installation mode** under OD-P04-BUILD-02, dated 2026-11-30 (`docs/architecture/phase17-production-build-owner-approval-sheet.md` lines 31-42; register section 17.2 lines 454-462).
- That approval is explicitly **subject to verification** of the approved package selection, installed set, dependency graph and generated loader metadata. No non-dev install exists. Current `installed.json` is `dev:true` with all 36 `packages-dev` entries.
- `laravel/tinker` retention in the production package set is separately owner-approved under OD-P04-BUILD-01, while it remains a root production requirement.
- `laravel/fortify` is a direct requirement of `example/laravel-master-core-auth`, and that package uses Fortify contracts and configuration extensively. `laravel/sanctum` is also a direct requirement of Core Auth and is used by `routes/api.php`.
- `laravel/passkeys` is required only by `laravel/fortify`, is not referenced by application or Core source, and Core Auth's `config/fortify.php` explicitly keeps passkeys features out of this phase.

### 11.3 Policy effect of the selected directions

The rules R1-R10 in Section 4 remain the proposed normative text. The selected directions confirm:

- explicit allowlisting (R1, R2, R3);
- production fail-closed behavior (R7);
- signed-inventory coverage (R6);
- verifier reuse (R10);
- development exclusion when the approved `--no-dev` mode is actually used.

No rule is changed by this revision. No package is approved.

### 11.4 History preservation

Revision 1 recorded Decision A as PENDING because the repository did not contain `P04-POLICY-001`. That finding remains true. The owner's selection of Option C is now recorded as an owner direction, but the formal repository record is still created only when the owner signs the final approval section. This document does not claim formal approval.

---

## 12. Revision 3 - Formal owner recording (P04-FORMAL-OWNER-RECORDING-004)

**Recording date:** 2026-12-02
**Provenance:** Owner task P04-FORMAL-OWNER-RECORDING-004. Owner approval date and signature were not supplied; none is asserted.
**Repository record:** `docs/architecture/phase17-consolidated-owner-decision-register.md` Section 24.

### 12.1 Formal decision status

| Decision | Status after formal recording |
|---|---|
| A - Provider Metadata Policy (Option C) | **APPROVED** |
| B - Core package inventory | **APPROVED** per package outcomes (see `P04-Trusted-Core-Dependency-Classification.md`, Revision 3) |
| C - Third-party package inventory | **APPROVED** per package outcomes; `laravel/passkeys` **DEFERRED** |
| D - Development dependency scope | **APPROVED** - exclude dev dependencies when production actually uses `--no-dev` |
| E - Failure behavior | **APPROVED** - strict fail-closed |
| F - Signed classification artifact | **APPROVED** - include in the existing signed release inventory |
| G - Implementation architecture | **APPROVED** - reuse the existing Release Integrity Verifier architecture |

### 12.2 Effect and limits

- The earlier "SELECTED / PENDING FORMAL RECORDING" status in Section 11 is historical. The formal record now exists in register Section 24.
- Decision A approval is policy approval only. It does not authorize implementation, Composer, Vendor, signing, artifact creation, tests, deployment, activation or execution.
- The unresolved technical matters listed in register Section 24.7 remain open, including the final artifact location and the Passkeys dependency resolution.
- P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.

---

## 13. Revision 4 - Technical architecture owner approval (P04-ARCH-OWNER-RECORDING-006)

**Recording date:** 2026-12-02  
**Provenance:** Owner authorization in task P04-ARCH-OWNER-RECORDING-006. No approval date, signature or owner identity beyond the task provenance is asserted.  
**Repository record:** `docs/architecture/phase17-consolidated-owner-decision-register.md` Section 25.

### 13.1 Formal T-01 through T-09 status

**OWNER APPROVED — all nine technical architecture resolutions.** The detailed binding requirements are recorded in register Section 25 and the architecture proposal `project-management/reports/Part-17-P04-Technical-Architecture-Resolution.md`.

| Item | Formal decision |
|---|---|
| T-01 | **APPROVED:** use `bootstrap/core-dependency-classification.json`; include it in the authenticated release inventory; keep the external Trust Set separate. |
| T-02 | **APPROVED:** include the artifact in `REQUIRED_ARTIFACTS` and validate it with a dedicated validator in the existing Release Integrity Verifier. |
| T-03 | **APPROVED:** verifier supplies digest evidence bound to exact release identity; guard accepts only authenticated evidence and rejects stale or mismatched bytes. |
| T-04 | **APPROVED:** no per-package environment field; derive scope from authenticated release metadata and separate signed release identities; `APP_ENV` is not a trust boundary. |
| T-05 | **APPROVED WITH CONDITION:** Passkeys is conditionally approved as the required transitive dependency of approved Fortify, subject to register Section 25.5. |
| T-06 | **APPROVED:** one canonical plugin identity predicate; exact-name Core Runtime exception; reject plugin-shaped non-conforming packages at production verification. |
| T-07 | **APPROVED:** classification represents the exact installed provider-bearing set and verifies workspace/installed parity; preserve CRUD Engine opt-in. |
| T-08 | **APPROVED:** retain Tinker classification only when present in the production release; retain developer-console risk note. |
| T-09 | **APPROVED:** bind classification to release/build identity and production manifest, lock and installed inventory digests; verify production scope and dependency closure. |

### 13.2 Superseded open status and boundary

Revision 3's statement that artifact location, REQUIRED_ARTIFACTS integration, verified-bytes channel, environment handling and Passkeys resolution remained open is historical. Those architecture decisions are now approved in register Section 25.

This approval does not authorize implementation, tests, builds, signing, deployment, artifact creation, Composer/Vendor changes, activation or execution. The residual production evidence blockers in register Section 25.10 remain. P-04 remains **NO-GO**.
