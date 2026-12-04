# Part 17 / P-04 — Stage 3 Canonical Package Classification Implementation

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** human independent review is removed project-wide; Claude AI-assisted security audit is the accepted review approach. Security testing and audit evidence remain mandatory. Historical reviewer language in this report is not a current blocker.

**Task:** P-04 Stage 3 implementation — Canonical Package Classification
**Owner decision:** `P04-STAGE3-SCOPE-EXPANSION-007`, Register Section 27
**Scope report:** `project-management/reports/Part-17-P04-Stage-3-Scope-Resolution-and-Stage-4-Handoff.md`
**Date:** 2026-12-02
**Final verdict:** **PASS — STAGE 3 IMPLEMENTATION COMPLETE**
**P-04 acceptance:** **NO-GO**
**Plugin activation / execution:** **DISABLED**
**Stage 4 / 5 / 6 / 7 / 8:** NOT IMPLEMENTED, NOT AUTHORIZED BY THIS TASK

---

## 1. Canonical API location and responsibilities

**IMPLEMENTED:** `MasterCorePackageClassification` is defined in `bootstrap/release_integrity.php`, line 74, immediately after `MasterCoreVerifiedReleaseEvidence` and before `MasterCoreReleaseIntegrityVerifier`.

This is the exact pre-autoload, dependency-free location established in the Stage 3 scope-resolution report. No second classifier was introduced.

| Method | Line | Responsibility |
|---|---|---|
| `MasterCorePackageClassification::validName(string $name): bool` | 94 | Exact lowercase Composer package-name validation; no wildcards, paths, prefixes or case-insensitive matching. |
| `MasterCorePackageClassification::identity(string $name, ?string $type): string` | 104 | Pure, deterministic identity kind: `plugin_package`, `core_runtime_exact`, `ordinary_package`, `invalid_identity`. Exact-name Core Runtime exception; plugin type or `vendor/master-core-plugin-*` name means plugin; conflicting Core Runtime metadata fails closed. |
| `MasterCorePackageClassification::decision(string $name, ?string $type, string $classification, string $policy): string` | 132 | Pure mapping of an exact owner-policy tuple to a closed status: approved Core, approved Core Runtime exception, approved opt-in Core, approved third party, conditional Passkeys transitive, approved Tinker developer console, plugin forbidden, invalid identity, or unauthorized classification. It is not a trust list and not release-authenticity evidence. |

The sole package trust list remains the exact `POLICY` map in `bootstrap/core_dependency_classification_validator.php`, line 25. The canonical API does not duplicate package names as an allowlist. It makes no provider-loading, plugin-execution or release-authenticity decision.

## 2. Exact source files modified

Only the four files authorized by Section 27 were modified:

1. `bootstrap/release_integrity.php`
2. `bootstrap/core_dependency_classification_validator.php`
3. `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php`
4. `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`

Plus the required report at `project-management/reports/Part-17-P04-Stage-3-Canonical-Package-Classification-Implementation.md`.

No other source, configuration, Composer, Vendor, manifest, lockfile, Trust Set, signing, cache, release, environment, database or plugin file was modified by this task.

## 3. Duplicate predicates removed or delegated

| Component | Before | After |
|---|---|---|
| Release Integrity Verifier | Own `isPluginPackage()` with case-insensitive plugin-name regex and own `validComposerPackageName()` regex. | Both delegate to `MasterCorePackageClassification` (`bootstrap/release_integrity.php` lines 1522, 1527). The case-insensitive shortcut is removed from the package identity path. |
| Stage 1 Classification Artifact Validator | Independent literal Runtime exception, plugin-prefix regex and name regex; no policy-tuple classification check. | Requires the canonical class (line 75), delegates package identity (lines 114, 157) and policy-tuple decisions (line 128). Exact `POLICY` map retained unchanged. |
| Plugin Discovery | Own type/name predicate in `hostComposerVersions()`. | Requires canonical class (line 231), delegates identity (line 240). Plugin-package identity fails with `PACKAGE_EXECUTABLE_METADATA_FORBIDDEN`; invalid identity fails with `PACKAGE_METADATA_INVALID`. |
| Provider Guard | Own `isPluginPackageCandidate()` with its own regex plus local `PLUGIN_TYPE` constant. | `isPluginPackageCandidate()` delegates to canonical identity (lines 152–163); local `PLUGIN_TYPE` constant removed. Guard fails closed with `canonical_classification_unavailable` if the canonical class is absent. |

**Retained non-identity patterns (deliberately not consolidated):**

- `IsolatedPluginPackageDiscovery.php` line 91 validates the isolated *directory* grammar `master-core-plugin-<slug>`. That is a package-store path and manifest contract, not a Composer provider-trust identity.
- `release_integrity.php` `containsPluginReference()` remains a broad string scanner for plugin path/namespace tokens in arbitrary metadata values. It is defense-in-depth metadata inspection, not a package identity decision and not a trust grant.

No conflicting duplicate package identity predicate remains in the four authorized components.

## 4. Package identity and classification behavior

**VERIFIED source behavior:**

- Identity is exact and case-sensitive. Uppercase names, wildcard names, path-like names, empty names and ambiguous type/name combinations fail closed.
- The exact name `itassistance-bd/laravel-master-core-plugin-runtime` is the only Core Runtime exception. A conflicting plugin type or plugin-shaped marker on that exact identity returns `invalid_identity`, not a plugin grant and not Core trust.
- `vendor/master-core-plugin-*` names and `type: master-core-plugin` identities classify as `plugin_package`, meaning exclusion from provider loading, never permission to execute.
- Ordinary packages remain subject to the Stage 1 exact policy map; no prefix, substring, namespace or case-insensitive shortcut grants trust.
- Conditional Passkeys, CRUD opt-in and Tinker developer-console risk remain encoded in the exact Stage 1 policy map and are mapped by the canonical `decision()` method without broadening.
- `APP_ENV` is not read by the canonical API and does not affect identity or classification.
- The API has no provider loading, plugin registration, cache write or execution side effects.

## 5. Approved package policies preserved

**VERIFIED:** The exact `POLICY` map in `bootstrap/core_dependency_classification_validator.php` lines 25–43 is unchanged. It still contains:

- ten individually approved `example/laravel-master-core-*` packages;
- `itassistance-bd/laravel-master-core-plugin-runtime` as `core_dependency` / `runtime_exact_exception`;
- individually approved third-party packages including Fortify, Sanctum, Tinker, Carbon and Termwind;
- `laravel/passkeys` as `third_party_dependency` / `fortify_required_transitive`;
- `example/laravel-master-core-crud-engine` as `core_dependency` / `crud_opt_in`;
- `laravel/tinker` as `third_party_dependency` / `developer_console_risk`.

No package was added, removed, broadened or reclassified. Signed inventory requirements, strict fail-closed behavior and `dont-discover` defense in depth are unchanged. No package identity alone establishes production authenticity.

## 6. Fail-closed behavior

- Validator: absent canonical class returns `classification_identity_unavailable`; invalid identity returns `classification_invalid`; plugin identity returns `classification_plugin_forbidden`; unauthorized tuple returns `classification_unauthorized_package`.
- Discovery: absent canonical class fails with `PACKAGE_METADATA_INVALID`; plugin identity fails with `PACKAGE_EXECUTABLE_METADATA_FORBIDDEN`; invalid identity fails with `PACKAGE_METADATA_INVALID`.
- Guard: absent canonical class fails with `canonical_classification_unavailable`; malformed installed name/type fails with `installed_package_invalid`.
- Verifier: existing signature, inventory, Composer and classification failure codes are unchanged.

Direct bootstrap paths that load `bootstrap/app.php` without first defining the canonical class now fail closed at the guard. This is intentional per the Stage 3 scope-resolution report and is a behavior change for such non-release-direct fixtures; no direct bootstrap or application execution was performed here.

## 7. Stage 4 authenticated evidence handoff requirements (documented, not implemented)

Stage 3 added no evidence handoff and no provider-loading enforcement. The exact Stage 4 contract, as recorded in the scope-resolution report, remains:

| Field / lifecycle item | Required Stage 4 contract |
|---|---|
| Issuer and type | `MasterCoreReleaseIntegrityVerifier::verify()` returns `MasterCoreReleaseIntegrityResult`; only `isProductionVerified() === true` with non-null `verifiedEvidence()` is accepted. |
| Evidence object | `MasterCoreVerifiedReleaseEvidence::isAuthenticated()` must be true for the exact issued object; a clone, unserialized copy or caller-constructed object is rejected. |
| Identity | `releaseId` and `buildIdentity` must match the signed manifest and active release context. |
| Digests | `classificationSha256`, `composerManifestSha256`, `composerLockSha256` and `installedInventorySha256` must be signed-inventory-derived and checked against any guard reread. |
| Validated map | Stage 2's validated classification snapshot must be issuer-bound and immutable; no mutable nested objects; no second trust list. |
| Acquisition | `public/index.php` and `artisan` must obtain the same result by invoking `verify()` before Composer autoload and pass the actual object through a controlled process-local handoff. Constants or reconstructed objects are not sufficient. |
| Ownership/lifetime | One request/CLI process boot owns its result; no persistence, cache, database write or cross-process transfer. |
| Failure | Verifier failure, non-production mode, forged/stale evidence, digest mismatch, invalid map or identity mismatch must prevent protected provider loading and cache publication with fixed non-secret errors. |
| Core Runtime exception | Must be consumed only as an exact Core exception; never as plugin permission or wildcard trust. |

Stage 4 must not treat the new `MasterCorePackageClassification::decision()` status as proof of signed release authenticity.

## 8. Stage 5 / Stage 6 / Stage 7 / Stage 8 boundaries

- Stage 5 dependency-graph verification is not implemented here.
- Stage 6 security/integration tests are not authorized and were not run.
- Stage 7 production qualification and Stage 8 production build/signing are not authorized and were not performed.
- No Composer install/update/dump-autoload, migration, database operation, production build, signing, deployment, plugin installation, activation or execution occurred.

## 9. Syntax-only verification

The project-approved local PHP executable `C:\newserver\xampp2\php\php.exe` was used for syntax-only checks:

| File | Result |
|---|---|
| `bootstrap/release_integrity.php` | No syntax errors detected; exit 0 |
| `bootstrap/core_dependency_classification_validator.php` | No syntax errors detected; exit 0 |
| `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php` | No syntax errors detected; exit 0 |
| `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | No syntax errors detected; exit 0 |

Syntax checks do not prove predicate equivalence, security behavior, runtime acceptance or production readiness. No PHP application code was executed.

## 10. Git baseline and final changed-file inventory

**VERIFIED:** A pre-edit `git status --porcelain` baseline was recorded outside the project (`C:\Users\mhamu\AppData\Local\Temp\opencode\p04-stage3-baseline.txt`) with 314 entries. A post-edit status had the same 314 entries with no added or removed status entries before this report was created.

The four authorized source files are untracked in this working tree (`bootstrap/release_integrity.php`, `bootstrap/core_dependency_classification_validator.php`, and the untracked `packages/core/plugin-runtime/` tree), so content edits did not change their status lines. No destructive Git command was run; nothing was cleaned, reset, stashed, restored, checked out, deleted, moved or renamed.

Current SHA-256 values of the modified files:

| File | SHA-256 |
|---|---|
| `bootstrap/release_integrity.php` | `B6946BE2BBC94DE5ADEDA09517296A9D60C42A1A886C0891714232A485B12679` |
| `bootstrap/core_dependency_classification_validator.php` | `0E15A0D2E02313052BAA183D5E1A8DCE4A353D600B61F69482AC7253A51C5B25` |
| `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php` | `E97E00751ACDABF70E5A96C5875F73F3806E1CF02BBA9C4F23A105C6A99A6065` |
| `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | `156811D363B4798B597993B92A866106F7553F21AA0BEA14DE12A02855085441` |

The installed vendor copies of the guard and discovery remain unchanged and now diverge from the workspace sources. Vendor synchronization is outside Stage 3 scope.

## 11. Remaining limitations and blockers

- Golden-vector equivalence across verifier, validator, guard and discovery is not proven; Stage 6 tests are not authorized here.
- No signed production candidate, `--no-dev` installed inventory or production loader set exists.
- Stage 2 evidence is not yet handed to the guard; Stage 4 remains required before provider-loading enforcement.
- Stage 5 still must establish exact lock/installed reference, dependency closure, no-dev scope and profile-specific inclusion.
- Direct bootstrap paths without the canonical class now fail closed; fixture impact must be evaluated under Stage 6.
- P-04 final acceptance remains **NO-GO** pending implementation evidence, Stage 4/5 completion, Stage 6 tests, independent security review and owner acceptance.
- Plugin activation and execution remain **DISABLED**.

## 12. Final verdict

**PASS — STAGE 3 IMPLEMENTATION COMPLETE.**

One canonical API exists in the authorized pre-autoload file. All four authorized components use it for package identity/classification decisions. No conflicting duplicate identity predicate remains in those components. Package decisions are unchanged. No Stage 4 enforcement, Stage 5 verification, Stage 6 test, production build or signing was performed. Only the four authorized source files plus this report were changed.
