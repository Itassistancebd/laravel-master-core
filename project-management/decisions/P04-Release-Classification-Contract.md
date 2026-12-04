# P-04 Release Classification Contract

**Decision ID:** P04-OWNER-DECISION-002 / Decisions E, F, G
**Status:** PROPOSED CONTRACT - PENDING OWNER APPROVAL. Not implemented. Artifact not created.
**Date prepared:** 2026-12-02
**Part:** 17 - Secure Plugin System
**Authorization boundary:** Documentation only. No code, artifact, manifest, Trust Set, signing, cache, Composer, database or Git change.
**Related decisions:** `P04-Provider-Metadata-Policy.md`, `P04-Trusted-Core-Dependency-Classification.md`
**P-04 acceptance:** NO-GO. Plugin activation: DISABLED. Plugin execution: DISABLED.

---

## 1. Purpose

This document defines the proposed contract between:

1. the signed release inventory,
2. the Classification Artifact,
3. the existing `ReleaseIntegrityVerifier`, and
4. the `PluginProviderMetadataGuard`.

It is a design proposal. It does not create the artifact, modify the verifier, modify the guard or authorize implementation.

## 2. Verified baseline

These facts were verified by source inspection on 2026-12-02 and constrain the design.

| Fact | Evidence |
|---|---|
| Signature algorithm is `rsa-3072-sha256`. | `bootstrap/release_integrity.php` line 35. |
| Manifest schema version is 2; manifest path defaults to `bootstrap/release-manifest.json`. | Lines 36 and 130. |
| Trust Set is external, absolute, and pinned by `MASTER_CORE_RELEASE_TRUST_SET_PATH`, `..._VERSION`, `..._SHA256`. | Lines 127-175. |
| Required artifacts are a fixed list. | `REQUIRED_ARTIFACTS` line 44. |
| `bootstrap/cache/` is restricted to `OPTIONAL_ARTIFACTS`. | Lines 61, 462, 641. |
| Inventory scan walks the release root and rejects excluded roots `.git`, `.github`, `node_modules`, `storage`, `tests`. | Lines 42 and 608-660. |
| `.json` maps to artifact type `metadata`; `release/` is not an excluded root. | `artifactType` line 1369; `EXCLUDED_SOURCE_ROOTS` line 42. |
| The guard re-reads `vendor/composer/installed.json` at boot. | `PluginProviderMetadataGuard.php` line 42. |
| The guard copies each non-plugin package's whole `extra.laravel` block. | `PluginProviderMetadataGuard.php` line 203. |
| The guard does not validate `extra.laravel.providers`. | `PluginProviderMetadataGuard.php` lines 104-151. |
| Plugin predicate is duplicated. | Guard lines 154-160; discovery line 236; release `isPluginPackage`; `PluginManifestValidator` line 132; `DataOnlyPluginInstaller` line 46. |
| `executionEnabled` is fixed `false`. | `PluginRuntimeBootstrapResult.php` line 18. |

## 3. Artifact contract

### 3.1 Format

One JSON document, UTF-8, canonical encoding, duplicate keys rejected.

```
{
  "schema_version": 1,
  "packages": {
    "<exact vendor/name>": {
      "environment": "production",
      "providers": ["<exact provider FQCN>"]
    }
  }
}
```

### 3.2 Key rules

- Keys MUST be exact lowercase Composer package names matching the existing pattern `^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$`.
- Keys MUST NOT contain wildcards, globs, prefixes, vendor-wide grants, regular expressions or path segments.
- Keys MUST be unique. Duplicate JSON object keys MUST be rejected before parsing entries.
- A key that matches the plugin predicate MUST be rejected. Classification cannot admit a Plugin Package.

### 3.3 Value rules

- `environment` MUST be exactly `production` or `development`.
- `providers` MUST be a list of non-empty strings, each a fully qualified class name.
- `providers` MUST be set-equal to the installed package's `extra.laravel.providers`. Order is not significant.
- An empty `providers` list is permitted only for a package that genuinely declares no providers. Such a package needs no entry, so an empty entry is discouraged.
- No additional top-level or per-package fields are permitted in schema version 1.

### 3.4 Canonical encoding

The artifact MUST be encoded with the same canonical JSON rules already used by the release pipeline, and MUST reject duplicate keys. The existing duplicate-key detector and canonical encoder are reusable; this contract does not require a new JSON implementation.

## 4. Artifact location

### 4.1 Proposed location

The decision package proposes `release/trust/provider-classification.json`.

### 4.2 Verification against the current architecture

- `release/` **does not exist** in the repository today.
- `release/` is not in `EXCLUDED_SOURCE_ROOTS`, so a `.json` file there would be scanned into the inventory and typed `metadata`.
- The inventory scan walks the whole release root, so a new file is included automatically without editing a directory list.
- `REQUIRED_ARTIFACTS` is a fixed list. A file not listed there is still inventory-verified when present, but its **absence** is not caught by that list. Decision E requires missing classification to fail, so the new validator MUST require the path explicitly, or the path MUST be added to `REQUIRED_ARTIFACTS`.

### 4.3 Conflict to resolve

The real Trust Set is deliberately **external** to the release and pinned by environment variables (`bootstrap/release_integrity.php` lines 127-175). Placing a directory named `trust/` **inside** the release root is semantically misleading: it suggests a trust anchor inside the artifact being trusted. The Classification Artifact is an inventory artifact, not a trust anchor.

**Recommendation (PENDING):** place the artifact inside the release but outside any `trust/` name, for example `bootstrap/core-dependency-classification.json` or `config/provider-classification.json`. Do **not** place it under `bootstrap/cache/`, which would fail as `unapproved_cache_artifact`.

The final location is an **UNRESOLVED OWNER DECISION**. No directory or file was created.

## 5. Validation algorithm

Validation MUST run in this order, after the existing manifest signature, Trust Set, inventory and digest checks:

1. **Presence:** the artifact exists at the approved path and is a regular file within the release root.
2. **Digest:** its bytes match the signed inventory digest. A mismatch fails as `artifact_digest_mismatch` before parsing.
3. **Canonical form:** bytes are canonical and contain no duplicate keys.
4. **Schema:** `schema_version` is exactly `1`; top-level shape is exact; unknown fields fail.
5. **Identity:** every key matches the exact Composer name pattern; no wildcards.
6. **Plugin exclusion:** no key matches the plugin predicate.
7. **Installed set:** every key is present in `vendor/composer/installed.json`; every installed package that declares providers is present in the artifact.
8. **Provider set equality:** each listed provider set equals the installed provider set exactly.
9. **Environment:** `production` entries are permitted in production; `development` entries are permitted only when the release input is a development installation.
10. **Result:** success returns the verified artifact bytes or their digest to the caller. Failure returns a fixed code and no bytes.

## 6. Failure codes

Proposed fixed codes. They MUST NOT disclose filesystem paths, package secrets or provider internals beyond the package name.

| Code | Condition |
|---|---|
| `classification_missing` | Artifact absent in production. |
| `classification_invalid` | Malformed JSON, bad schema, wildcard, non-exact identity, or unknown field. |
| `classification_duplicate_key` | Duplicate JSON object key. |
| `classification_duplicate_package` | Same package name listed more than once through a non-duplicate-key path. |
| `classification_stale` | Listed package is not installed. |
| `classification_missing_package` | Installed package declares providers but is absent from the artifact. |
| `classification_conflict` | Listed provider set differs from installed metadata. |
| `classification_plugin_forbidden` | Listed package matches the plugin predicate. |
| `classification_environment_mismatch` | `development` entry in a production-only release input. |
| `artifact_digest_mismatch` | Existing digest failure; reused. |
| `classification_unsigned` | Artifact present but not covered by the signed inventory. |

## 7. Guard consumption contract

### 7.1 Requirement

The guard MUST make trust decisions only from bytes or digests authenticated by the release verifier. It MUST NOT independently re-read unverified package metadata to decide trust.

### 7.2 Current gap

`PluginProviderMetadataGuard.php` line 42 re-reads `vendor/composer/installed.json`. `bootstrap/app.php` line 37 calls the guard after the release gate, but no verified digest or snapshot is passed to it.

### 7.3 Proposed channel

The release gate already defines `MASTER_CORE_VERIFIED_RELEASE_ID` for a `production_verified` result. A parallel, non-secret verified digest for `installed.json` and for the Classification Artifact may be defined by the same gate. The guard then:

- in production, requires the verified digests to be present and to match the files it reads;
- fails closed if they are absent or differ;
- in development, applies the same validation but records a development-only status and never upgrades trust.

The exact channel is an implementation design detail and is **NOT AUTHORIZED** by this document.

## 8. Plugin invariants

The following MUST remain true after any future implementation:

1. Plugin Packages are excluded from Laravel provider discovery before classification is consulted.
2. A Plugin Package can never be admitted by the Classification Artifact.
3. Discovery still fails on plugin-classified installed packages.
4. No plugin provider is registered automatically.
5. `execution_enabled` remains `false`.
6. No plugin installation, activation or execution is enabled.

## 9. Trust Set and manifest interaction

- The Classification Artifact adds no manifest field and no Trust Set field.
- It is an ordinary signed inventory artifact. Its digest is covered by the existing manifest signature.
- The Trust Set continues to authenticate the manifest only.
- Classification does not authorize execution, deployment or activation.

## 10. Laravel 12 compatibility

The design depends on:

- `Illuminate\Foundation\PackageManifest` public properties `basePath`, `vendorPath`, `manifestPath` (verified in `vendor/laravel/framework/src/Illuminate/Foundation/PackageManifest.php`);
- locked `laravel/framework v12.71.0`;
- Laravel's existing `extra.laravel.dont-discover` behavior.

No private Laravel API is required.

## 11. Persistence

No database table, migration, queue, cache authority or external service is introduced. The artifact is release metadata validated at boot.

## 12. Acceptance criteria for a future implementation

A future implementation may claim acceptance only when all of the following have evidence:

1. The artifact exists, is signed, and is inventory-verified.
2. Missing, malformed, duplicate, stale, conflicting, tampered and plugin entries all fail closed.
3. The guard consumes verified bytes or digests and does not trust a re-read.
4. All T-01 to T-16 scenarios are mapped to passing tests, or explicitly marked not applicable with a reason.
5. The shared predicate golden-vector test passes across every predicate copy.
6. Plugin execution remains disabled and no plugin provider is registered.
7. The P-04 acceptance matrix is updated with evidence, not assertion.

This document does not claim any of these. P-04 remains NO-GO.

## 13. Open questions for the owner

| # | Question | Status |
|---|---|---|
| 1 | Is the artifact location `release/trust/provider-classification.json` confirmed, or replaced to avoid confusion with the external Trust Set? | UNRESOLVED |
| 2 | Is the artifact added to `REQUIRED_ARTIFACTS`, or required only by the new validator? | UNRESOLVED |
| 3 | Is `environment` a required field, or is the production/development split handled by the `--no-dev` build? | UNRESOLVED |
| 4 | Which verified-bytes channel is acceptable to the owner? | UNRESOLVED |
| 5 | Should plugin-shaped non-conforming packages be rejected at release time or only excluded from providers? | UNRESOLVED |
| 6 | Does the production build use `--no-dev`? | UNVERIFIED |

---

## 14. Revision 2 - Final artifact architecture (P04-FINAL-OWNER-DECISION-PACKAGE-003)

**Revision date:** 2026-12-02
**Previous content:** Sections 1-13 are preserved unchanged. This section records the final location recommendation and the verified-bytes design.

### 14.1 Location comparison

| Candidate | Admissible in inventory | Advantages | Problems | Recommendation |
|---|---|---|---|---|
| `release/trust/provider-classification.json` | Yes: `.json` is `metadata`; `release` is not an excluded root | Matches the original owner proposal | `release/` does not exist; creates a new top-level directory; the name `trust/` conflicts with the real external Trust Set (`MASTER_CORE_RELEASE_TRUST_SET_PATH`, `_VERSION`, `_SHA256`) | Reject as final location |
| `bootstrap/core-dependency-classification.json` | Yes: `bootstrap/` is scanned; `.json` is `metadata`; not under restricted `bootstrap/cache/` | Inside the release root; no new top-level directory; no confusion with the external Trust Set; adjacent to the release gate | Slightly expands the `bootstrap/` surface | **Recommended** |

**Final recommendation:** `bootstrap/core-dependency-classification.json`.

### 14.2 Required artifacts

The artifact SHOULD be added to `REQUIRED_ARTIFACTS` (`bootstrap/release_integrity.php` line 44). Verified behavior:

- `validateCompleteInventory` requires every `REQUIRED_ARTIFACTS` entry (lines 581-586).
- `validateProductionComposerGraph` also requires every entry (lines 706-711).
- `verify()` returns early for `development` mode before these checks (lines 115-120), so adding the entry enforces production only and does not break the development workflow.

This makes a missing classification artifact fail closed with `inventory_incomplete` in required mode.

### 14.3 Digest and signature

- The artifact is an ordinary inventory artifact. Its SHA-256 and size are recorded in the signed manifest.
- The manifest signature (`rsa-3072-sha256`) and the external pinned Trust Set authenticate the inventory.
- Any byte change to the artifact changes its digest, which fails inventory verification before parsing.
- Re-signing requires the authorized signing workflow. No signing was performed here.

### 14.4 Verified-bytes channel to the guard

Current state: `MasterCoreReleaseIntegrityResult` exposes only `status`, `code` and `releaseId` (lines 8-15). `public/index.php` lines 17-22 and `artisan` lines 16-21 define `MASTER_CORE_RELEASE_VERIFICATION_STATUS` and, only on production verification, `MASTER_CORE_VERIFIED_RELEASE_ID`.

Recommended minimal extension:

1. Add optional readonly `classificationSha256` and `installedJsonSha256` fields to `MasterCoreReleaseIntegrityResult`, populated only on `production_verified`.
2. In `public/index.php` and `artisan`, define `MASTER_CORE_VERIFIED_CLASSIFICATION_SHA256` and `MASTER_CORE_VERIFIED_INSTALLED_JSON_SHA256` only when production-verified, mirroring the existing release-ID pattern.
3. In the guard, when the verification status is production, require both constants, hash the files it reads, and compare with `hash_equals`. If either is absent or differs, fail closed.
4. In development, apply the same classification rules but never upgrade trust.

This closes the time-of-check/time-of-use gap created by the guard re-reading `installed.json` at `PluginProviderMetadataGuard.php` line 42.

### 14.5 Invalidation

- Editing the artifact after signing fails inventory digest verification.
- Editing `installed.json` after verification fails the guard's digest comparison.
- Replacing the artifact requires a new manifest inventory and signature.
- A stale release identity or Trust Set mismatch fails the existing gate before the guard runs.

### 14.6 Failure contract confirmation

The failure matrix in Sections 5 and 6 is confirmed as the final proposed contract. Production failures are terminal: HTTP `503` in `public/index.php` and exit `78` in `artisan`. No warning-only fallback is proposed.

### 14.7 History preservation

Revision 1 left the location UNRESOLVED. This revision recommends a location but does not create the artifact or change the verifier. The location still requires owner approval.

---

## 15. Revision 3 - Formal owner recording (P04-FORMAL-OWNER-RECORDING-004)

**Recording date:** 2026-12-02
**Provenance:** Owner task P04-FORMAL-OWNER-RECORDING-004. Owner approval date and signature were not supplied; none is asserted.
**Repository record:** `docs/architecture/phase17-consolidated-owner-decision-register.md` Section 24.

### 15.1 Formal decision status

| Decision | Status after formal recording |
|---|---|
| E - Failure behavior | **APPROVED** - strict fail-closed |
| F - Signed classification artifact | **APPROVED** - included in the existing signed release inventory |
| G - Implementation architecture | **APPROVED** - reuse the existing Release Integrity Verifier architecture |

### 15.2 What is approved and what remains open

- **Approved:** the artifact is covered by the existing signed release inventory; production failures are terminal with no warning-only fallback; the existing verifier components are the reuse basis.
- **Not approved:** the final artifact location. `bootstrap/core-dependency-classification.json` remains a recommendation only.
- **Not approved:** whether the artifact joins `REQUIRED_ARTIFACTS`, the exact verified-bytes channel, the environment-field decision, the Passkeys resolution, the plugin-shaped package rejection policy, the opt-in module production set, Tinker's long-term status, and binding to the separate production manifest/lock. These remain open in register Section 24.7.
- **Not created:** no classification artifact, no verifier change, no guard change, no signature.

### 15.3 Authorization boundary

This recording is policy/architecture approval only. It does not authorize implementation, Composer, Vendor, signing, Trust Set changes, artifact creation, tests, deployment, activation or execution. P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.

---

## 16. Revision 4 - Technical architecture decisions (P04-ARCH-OWNER-RECORDING-006)

**Recording date:** 2026-12-02  
**Provenance:** Owner authorization in task P04-ARCH-OWNER-RECORDING-006. No approval date, signature or owner identity beyond the task provenance is asserted.  
**Repository record:** `docs/architecture/phase17-consolidated-owner-decision-register.md` Section 25.

### 16.1 Approved T-01 through T-09

| Item | Current formal decision |
|---|---|
| T-01 | **APPROVED:** exact location `bootstrap/core-dependency-classification.json`; signed inventory coverage; external Trust Set remains separate; restricted cache paths unchanged. |
| T-02 | **APPROVED:** include in `REQUIRED_ARTIFACTS` and require dedicated semantic validation in the existing verifier. Missing artifact is `inventory_incomplete`; invalid classification, signature or digest fails closed. |
| T-03 | **APPROVED:** verifier result carries SHA-256 digests bound to exact release identity; entrypoints pass authenticated evidence; guard rejects stale/mismatched bytes and does not trust unverified Composer metadata. |
| T-04 | **APPROVED:** no per-package environment field; authenticated release metadata and separate signed identities determine applicability; `APP_ENV` is not a trust boundary. |
| T-05 | **APPROVED WITH CONDITION:** Passkeys is a required transitive dependency of approved Fortify; exact-name and signed-inventory rules apply when its provider is present; feature activation remains disabled absent separate authorization. |
| T-06 | **APPROVED:** one canonical plugin identity predicate; exact-name Core Runtime exception; reject plugin-shaped non-conforming packages and unclassified provider packages at production verification; `dont-discover` is defense-in-depth. |
| T-07 | **APPROVED:** artifact equals exact installed provider-bearing set for the release; verify workspace/installed parity; preserve CRUD Engine opt-in. |
| T-08 | **APPROVED:** Tinker classification is conditional on production inclusion; retain developer-console risk note; exclusion under `--no-dev` means it is absent from the production classification set. |
| T-09 | **APPROVED:** bind `release_id`, `build_identity`, production manifest digest, production lock digest and installed inventory digest; require explicit production scope, `dev:false`, no `packages-dev`, exact identity/version/reference, dependency closure and set agreement. |

### 16.2 Previous open questions superseded

Revision 3's unresolved location, REQUIRED_ARTIFACTS, verified-bytes, environment and Passkeys entries are superseded by these formal decisions. Implementation details must satisfy the exact requirements above; they are not reopened by this revision.

### 16.3 Remaining evidence blockers

The following remain unverified or unperformed and block production acceptance:

- actual production `--no-dev` build execution;
- production candidate creation;
- production manifest and lock generation;
- actual production signature verification;
- Runtime/Audit Logs dependency edge discrepancy;
- installed/workspace Vendor parity;
- production loader-set verification.

Architecture approval does not authorize any of these operations. No code, Composer/Vendor, artifact, manifest, cache, release, signing key, Trust Set or database change is authorized. P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.
