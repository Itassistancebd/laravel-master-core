# Part 17 / P-04 — Stage 4 Authenticated Evidence Handoff and Provider-Loading Enforcement

**Task:** P-04 Stage 4 implementation
**Authorization:** existing P04-02 owner decisions, Register Sections 24–27, Stage 3 scope-resolution report Section 7
**Stage 3 report:** `project-management/reports/Part-17-P04-Stage-3-Canonical-Package-Classification-Implementation.md`
**Date:** 2026-12-02
**Final verdict:** **PASS — STAGE 4 IMPLEMENTATION COMPLETE**
**P-04 acceptance:** **NO-GO**
**Plugin activation / execution:** **DISABLED**
**Stage 5 / 6 / 7 / 8:** NOT STARTED, NOT AUTHORIZED BY THIS TASK

---

## 1. Exact Stage 4 handoff contract implemented

The contract documented in `Part-17-P04-Stage-3-Scope-Resolution-and-Stage-4-Handoff.md`, Section 6, is implemented as follows:

| Contract item | Implementation |
|---|---|
| Issuer and type | The guard accepts the actual `MasterCoreReleaseIntegrityResult` object issued by `MasterCoreReleaseIntegrityVerifier::verify()` and requires `isProductionVerified()`. |
| Evidence object | `verifiedEvidence()` must return a non-null `MasterCoreVerifiedReleaseEvidence` whose `isAuthenticated()` is true. |
| Identity | The evidence release ID is compared with `MASTER_CORE_VERIFIED_RELEASE_ID` when defined; the classification record's `release_id` and `build_identity` are compared with the evidence fields. |
| Digests | `classificationSha256`, `composerManifestSha256`, `composerLockSha256` and `installedInventorySha256` are compared against rehashed files and against the classification record. |
| Validated map | The signed classification bytes are revalidated with the Stage 1 validator; the exact `POLICY` map remains the sole trust list. No mutable copied map is accepted. |
| Acquisition | `public/index.php` and `artisan` place the actual result into a process-local `$GLOBALS` handoff immediately after `verify()` and before Composer autoload. |
| Ownership/lifetime | The handoff is one request/CLI process only. No persistence, cache write of evidence, database write or cross-process transfer exists. |
| Failure | Any missing, forged, stale, mismatched or non-production result fails closed with a fixed error before the package manifest is written. |
| Core Runtime exception | Preserved as the exact-name exception through the Stage 3 canonical API; never treated as a plugin or wildcard grant. |

No status string, constant, caller boolean, reconstructed object or mutable `installed.json` is used as trust evidence.

## 2. Actual verifier-result handoff

**HTTP (`public/index.php`, line 29):** after successful verification and constant definition, the actual result object is assigned to `$GLOBALS['master_core_verified_release_result']` before Composer autoload and `bootstrap/app.php`.

**CLI (`artisan`, line 25):** the same handoff is performed after `verify()` and before Composer autoload.

**Bootstrap (`bootstrap/app.php`, lines 37–44):** the global is read, type-checked against `MasterCoreReleaseIntegrityResult`, and passed to `PluginProviderMetadataGuard::validateAndRefresh($manifest, $verifiedReleaseResult)`. A non-null value of the wrong type throws before the guard call.

**Guard (`PluginProviderMetadataGuard.php`, line 24):** the method signature now accepts the result as a second parameter and authenticates it as its first operation (line 26).

Direct bootstrap paths that do not perform this handoff pass `null` and fail closed in the guard. No plugin code is loaded to perform the handoff.

## 3. Evidence authenticity and identity checks

`PluginProviderMetadataGuard::authenticateResult()` (line 183) enforces:

1. result not null and `MasterCoreReleaseIntegrityResult` defined;
2. result is the exact issued type and `isProductionVerified()` is true;
3. `MASTER_CORE_RELEASE_VERIFICATION_STATUS`, when defined, equals `PRODUCTION_VERIFIED`;
4. `verifiedEvidence()` returns an authenticated `MasterCoreVerifiedReleaseEvidence`;
5. `MASTER_CORE_VERIFIED_RELEASE_ID`, when defined, equals the evidence release ID.

These use the Stage 2 issuer-registry checks. A separately constructed, forged, cloned, serialized or status-only object cannot satisfy them by ordinary PHP API use.

`validatedClassification()` additionally compares the classification record's `release_id` and `build_identity` with the evidence values, failing with `release_identity_mismatch` or `classification_build_identity_mismatch`.

## 4. Digest snapshot verification

`readVerifiedFile()` (line 208) rehashes each file and compares with `hash_equals` before use:

- `vendor/composer/installed.json` against `installedInventorySha256`;
- root `composer.json` against `composerManifestSha256`;
- `composer.lock` against `composerLockSha256`;
- `bootstrap/core-dependency-classification.json` against `classificationSha256`.

The classification record's embedded `composer_manifest_sha256`, `composer_lock_sha256` and `installed_inventory_sha256` are also compared with the evidence fields. Any change after verification fails closed with a fixed digest-mismatch code.

## 5. Provider-loading enforcement before registration

`validateAndRefresh()` now:

1. authenticates the result and evidence;
2. rechecks all four digests;
3. rejects `installed.dev !== false` as `development_package_in_production`;
4. revalidates the classification artifact using the Stage 1 validator and the exact installed provider-bearing inventory;
5. enforces that every provider-bearing package is classified, plugin-shaped provider packages are rejected, provider sets match exactly, and no stale classified entry remains;
6. builds `bootstrap/cache/packages.php` only from packages present in the signed classification set (`array_intersect_key`, line 417);
7. verifies the written cache bytes before returning.

`bootstrap/app.php` invokes the guard at line 44, before `return $app`. Laravel provider registration occurs later in `RegisterProviders::bootstrap()` via `registerConfiguredProviders()`. No provider, including a plugin provider, is registered before the guard completes.

## 6. Exact files modified

Only the four Stage 4-authorized files were modified:

1. `public/index.php`
2. `artisan`
3. `bootstrap/app.php`
4. `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`

Plus the required report at `project-management/reports/Part-17-P04-Stage-4-Authenticated-Evidence-Handoff.md`.

Stage 3's `MasterCorePackageClassification` in `bootstrap/release_integrity.php`, the Stage 1 validator and all policy maps are unchanged. No Composer manifest, lockfile, Vendor file, Trust Set, signing key, release artifact, cache, environment file, database or plugin file was modified.

## 7. Approved policy preserved

Unchanged and enforced:

- exact-name-only `itassistance-bd/laravel-master-core-plugin-runtime` Core exception;
- explicit provider allowlisting through the Stage 1 exact policy map;
- conditional `laravel/passkeys` classification;
- CRUD Engine opt-in restriction;
- Tinker developer-console risk classification;
- strict fail-closed behavior;
- signed release inventory requirements;
- Laravel `dont-discover` defense in depth.

No package was added, removed, broadened or reclassified. The Stage 3 canonical API was not replaced by a second classifier or trust list.

## 8. Fail-closed behavior

| Condition | Fixed failure code |
|---|---|
| No result or canonical verifier class absent | `verification_result_unavailable` |
| Wrong result type or non-production result | `production_verification_required` |
| Missing/unauthenticated evidence | `evidence_unauthenticated` |
| Wrong release identity | `release_identity_mismatch` |
| Installed inventory digest mismatch | `installed_inventory_digest_mismatch` |
| Composer manifest digest mismatch | `composer_manifest_digest_mismatch` |
| Lock digest mismatch | `composer_lock_digest_mismatch` |
| Classification artifact digest mismatch | `classification_artifact_digest_mismatch` |
| Development inventory in production | `development_package_in_production` |
| Classification invalid / plugin / unauthorized / stale / conflicting | Stage 1 validator codes and `classification_*` guard codes |
| Plugin-shaped provider-bearing package | `plugin_provider_forbidden` |
| Cache build or verification failure | `manifest_rebuild_failed` / `manifest_verification_failed` |

No warning-only fallback exists. Failures occur before `packages.php` publication and before provider registration.

## 9. Verification results

Syntax-only checks with the project-approved local PHP executable `C:\newserver\xampp2\php\php.exe`:

| File | Result |
|---|---|
| `public/index.php` | No syntax errors detected; exit 0 |
| `artisan` | No syntax errors detected; exit 0 |
| `bootstrap/app.php` | No syntax errors detected; exit 0 |
| `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | No syntax errors detected; exit 0 |

Syntax checks are not runtime security acceptance. No PHP application code was executed.

**Behavior change:** local development and direct-bootstrap paths that do not supply an authenticated production result now fail closed at the guard. This follows the approved Stage 4 contract; fixture compatibility must be evaluated under Stage 6.

## 10. Tests and Composer operations not performed

No PHPUnit, Pest, integration or security test suite was run. No Composer install, update, require, remove or dump-autoload was run. No migration, database operation, production build, signing, deployment, plugin installation, activation or execution occurred.

## 11. Git baseline and final changed-file inventory

A pre-edit `git status --porcelain` baseline was recorded outside the project (`C:\Users\mhamu\AppData\Local\Temp\opencode\p04-stage4-baseline.txt`) with 315 entries. The final status also has 315 entries with no added or removed status lines before this report was created. The four authorized files were already tracked-modified or inside the untracked `packages/core/plugin-runtime/` tree, so content edits did not alter their status lines.

No destructive Git command was used; nothing was cleaned, reset, stashed, restored, checked out, deleted, moved or renamed. Existing tracked and untracked work was preserved.

## 12. Remaining Stage 5 and Stage 6 requirements

- **Stage 5:** exact lock/installed source reference normalization, dependency closure, no-dev scope and profile-specific inclusion remain to be implemented and evidenced.
- **Stage 6:** security and integration tests remain unauthorized. Required future coverage includes forged/constructed/cloned/serialized evidence, missing handoff, direct-bootstrap bypass, digest mismatches, release/build identity mismatch, classification conflicts, plugin-shaped providers, Passkeys condition, CRUD opt-in, Tinker risk, and genuine signed-fixture success.
- **Unverified:** no production `--no-dev` candidate, signed classification artifact or Trust Set-backed release exists locally. Runtime behavior, Laravel provider registration order and the signed production flow are not proven by this task's syntax checks.
- **Independent security review and final owner acceptance remain pending.**

## 13. Final verdict

**PASS — STAGE 4 IMPLEMENTATION COMPLETE.**

The verifier-issued result is handed off on both HTTP and CLI paths, authenticated evidence is required before the guard publishes provider metadata, all four digest fields and classification identity are rechecked, provider registration is gated by the guard, and only the four authorized source files plus this report were changed.

P-04 remains **NO-GO**. Plugin activation and execution remain **DISABLED**. Stage 5 was not started.
