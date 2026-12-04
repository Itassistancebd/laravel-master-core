# Part 17 / P-04 - Owner Decision Package

**Decision ID:** P04-OWNER-DECISION-002
**Task type:** Documentation and decision-package preparation only
**Date:** 2026-12-02
**Part:** 17 - Secure Plugin System
**Status:** OWNER DECISION REQUIRED
**Implementation:** NOT AUTHORIZED
**P-04 acceptance:** NO-GO. Plugin activation: DISABLED. Plugin execution: DISABLED.

**Companion decisions:**
- `project-management/decisions/P04-Provider-Metadata-Policy.md` (Decision A)
- `project-management/decisions/P04-Trusted-Core-Dependency-Classification.md` (Decisions B, C, D)
- `project-management/decisions/P04-Release-Classification-Contract.md` (Decisions E, F, G)

**Related review:** `project-management/reports/Part-17-P04-Provider-Metadata-Source-Compatibility-Review.md`

---

## 1. Executive summary

This package formalizes the proposed P-04 Provider Metadata Policy, the proposed trusted package inventory, and the proposed signed-classification contract. All three companion documents are written and are marked **PROPOSED - PENDING OWNER APPROVAL**.

**Final verdict: DECISION PACKAGE PREPARED.** Implementation remains **BLOCKED** until the owner records Decisions A through G.

Key verified findings:

1. **The cited prior policy does not exist in the repository.** `P04-POLICY-001` and `P04-IMPL-SPEC-001` are absent. The owner decision register records **P04-01 Option A (metadata-only plugin architecture)** as approved, which is a different decision from **Option C (explicit provider allowlisting)**. Decision A is therefore recorded as PENDING, not approved.
2. **No trusted Core Dependency list exists.** The guard keeps every non-plugin package's `extra.laravel` block and never validates `extra.laravel.providers`.
3. **The proposed artifact location needs revision.** `release/` does not exist, and naming a `trust/` directory inside the release conflicts with the real external Trust Set, which is pinned by environment variables.
4. **The package inventory is verified as present but not as approved.** Exact names and provider class names were read from `installed.json`, `composer.lock` and workspace `composer.json`. Intent is UNVERIFIED for six third-party packages.

## 2. Documents created

| # | Path | Purpose | Status |
|---|---|---|---|
| 1 | `project-management/reports/Part-17-P04-Owner-Decision-Package.md` | This package | Prepared |
| 2 | `project-management/decisions/P04-Provider-Metadata-Policy.md` | Decision A policy text | Proposed, pending |
| 3 | `project-management/decisions/P04-Trusted-Core-Dependency-Classification.md` | Decisions B, C, D inventory | Proposed, unverified, pending |
| 4 | `project-management/decisions/P04-Release-Classification-Contract.md` | Decisions E, F, G contract | Proposed, pending |

The `project-management/decisions/` directory did not exist and was created to hold documents 2-4. No existing file was overwritten. No existing owner decision was edited.

## 3. Evidence basis

Read-only inspection only. No test, PHP script, Composer command, database connection, signing operation or release change was performed.

| Source | Facts used |
|---|---|
| `vendor/composer/installed.json` | 147 packages; `dev: true`; 20 packages declare providers |
| `composer.lock` | 111 `packages`, 36 `packages-dev`; reverse-dependency edges |
| `composer.json` (root) | 15 require, 8 require-dev; empty `extra.laravel.dont-discover` |
| `packages/core/*/composer.json` | 11 provider declarations |
| `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | Classification and manifest behavior |
| `bootstrap/release_integrity.php` | Signature, Trust Set, inventory, artifact typing |
| `bootstrap/app.php` | Guard invocation line 37 |
| `bootstrap/cache/packages.php` | Current generated provider cache (read only) |
| `tests/Unit/ReleaseIntegrityVerifierTest.php` | Existing negative coverage names |
| `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` | Existing guard test names |

## 4. Decision A - Provider Metadata Policy

**Proposed:** confirm Option C, explicit provider allowlisting.

The full normative text is in `P04-Provider-Metadata-Policy.md`. Summary of proposed rules:

- Trusted Core Dependencies are explicitly classified by exact Composer name.
- Unclassified packages must not declare providers.
- Names, types, prefixes and popularity do not establish trust.
- Wildcards are prohibited.
- Classification is covered by the signed release inventory.
- Missing, invalid, conflicting or unauthorized classification fails closed.
- Plugin packages remain excluded and cannot be admitted by classification.
- Plugin execution remains disabled.
- No new database tables or migrations.

**Status: PENDING.** The repository does not currently record Option C as approved. Approving Decision A would create that record.

## 5. Decision B - Core package inventory

The full table is in `P04-Trusted-Core-Dependency-Classification.md`, Section 4. Summary: **11 packages**, all verified present in root `require`, `composer.lock` `packages`, and `installed.json`, each declaring exactly one provider in both installed metadata and workspace `composer.json`.

| Package | Provider |
|---|---|
| `example/laravel-master-core-audit-logs` | `MasterCore\AuditLogs\Providers\AuditLogsServiceProvider` |
| `example/laravel-master-core-auth` | `MasterCore\Auth\Providers\AuthenticationServiceProvider` |
| `example/laravel-master-core-crud-engine` | `MasterCore\CrudEngine\Providers\CrudEngineServiceProvider` |
| `example/laravel-master-core-foundation` | `MasterCore\Foundation\Providers\FoundationServiceProvider` |
| `example/laravel-master-core-module-manager` | `MasterCore\ModuleManager\Providers\ModuleManagerServiceProvider` |
| `example/laravel-master-core-notifications` | `MasterCore\Notifications\Providers\NotificationsServiceProvider` |
| `example/laravel-master-core-roles-permissions` | `MasterCore\RolesPermissions\Providers\RolesPermissionsServiceProvider` |
| `example/laravel-master-core-settings` | `MasterCore\Settings\Providers\SettingsServiceProvider` |
| `example/laravel-master-core-system-health` | `MasterCore\SystemHealth\Providers\SystemHealthServiceProvider` |
| `example/laravel-master-core-user-management` | `MasterCore\UserManagement\Providers\UserManagementServiceProvider` |
| `itassistance-bd/laravel-master-core-plugin-runtime` | `MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider` |

**Status: PENDING.** No package is approved. The Plugin Runtime entry is especially sensitive: its name does not match the plugin prefix regex only because `laravel-` precedes `master-core-plugin-`. That accident is not a classification basis.

## 6. Decision C - Third-party packages

The full table is in `P04-Trusted-Core-Dependency-Classification.md`, Section 5. Summary: **6 production-lock packages**, all **REVIEW REQUIRED**, none approved.

| Package | Provider | Reverse dependency | Intent |
|---|---|---|---|
| `laravel/fortify` | `Laravel\Fortify\FortifyServiceProvider` | `example/laravel-master-core-auth` | UNVERIFIED |
| `laravel/passkeys` | `Laravel\Passkeys\PasskeysServiceProvider` | `laravel/fortify` | UNVERIFIED |
| `laravel/sanctum` | `Laravel\Sanctum\SanctumServiceProvider` | `example/laravel-master-core-auth` | UNVERIFIED (usage: `routes/web.php` line 16) |
| `laravel/tinker` | `Laravel\Tinker\TinkerServiceProvider` | none (direct root require) | UNVERIFIED |
| `nesbot/carbon` | `Carbon\Laravel\ServiceProvider` | `laravel/framework` | UNVERIFIED |
| `nunomaduro/termwind` | `Termwind\Laravel\TermwindServiceProvider` | `laravel/framework`, `laravel/pail`, `nunomaduro/collision` | UNVERIFIED |

**Status: PENDING.** Fortify and Passkeys need explicit confirmation. Carbon and Termwind are framework transitive dependencies; rejecting them would break ordinary Laravel discovery, which is itself an owner decision.

## 7. Decision D - Development package scope

**3 dev-only packages:** `laravel/pail`, `laravel/sail`, `nunomaduro/collision`. All are root `require-dev`, all appear in `composer.lock` `packages-dev`, all declare providers.

Verified context: the current `installed.json` has `dev: true`, so the current vendor tree is a development installation. The production build procedure is **UNVERIFIED**; no Composer command was run.

**Proposed:** exclude development-only packages from classification unless the production release actually includes the development vendor tree or inventory. If included, they require the same classification and verification.

**Status: PENDING.**

## 8. Decision E - Failure behavior

The authoritative matrix is in `P04-Release-Classification-Contract.md`, Sections 5 and 6.

| Condition | Required result |
|---|---|
| Approved Core package with valid providers | PASS |
| Unclassified package with providers | FAIL |
| Unclassified package without providers | PASS, subject to other checks |
| Duplicate classification | FAIL |
| Conflicting classification | FAIL |
| Missing classification artifact | FAIL |
| Invalid signature | FAIL |
| Modified classification artifact | FAIL |
| Unexpected package identity | FAIL |
| Plugin package violating Plugin Security Policy | FAIL |

No warning-only fallback is permitted in production.

**Status: PENDING.**

## 9. Decision F - Signed artifact design

The contract is in `P04-Release-Classification-Contract.md`, Sections 3, 4 and 5.

**Proposed:** one signed JSON classification artifact, exact names, no wildcards, exact provider matching, covered by the existing signed inventory and verified by the existing `ReleaseIntegrityVerifier`. The guard consumes only verified bytes or digests.

**Proposed location:** `release/trust/provider-classification.json`.

**Verified conflict:** `release/` does not exist. A `.json` file there would be admissible as inventory `metadata`, but the real Trust Set is deliberately external and pinned by `MASTER_CORE_RELEASE_TRUST_SET_PATH`, `..._VERSION`, `..._SHA256` (`bootstrap/release_integrity.php` lines 127-129). A `trust/` directory inside the release is semantically misleading.

**Recommendation:** use a path inside the release but outside a `trust/` name, such as `bootstrap/core-dependency-classification.json`. Do not use `bootstrap/cache/`, which is restricted to `OPTIONAL_ARTIFACTS`.

**Additional verified constraint:** `REQUIRED_ARTIFACTS` is a fixed list. Absence of the new artifact is not caught by that list unless the path is added there or the new validator requires it explicitly. Decision E requires missing classification to fail.

**Status: PENDING. Location UNRESOLVED.**

## 10. Decision G - Implementation architecture

**Reuse (verified available):**

- Signed inventory and manifest (`bootstrap/release-manifest.json`, `MANIFEST_FIELDS`, inventory scan line 608).
- External Trust Set and signature verification (`bootstrap/release_integrity.php` lines 127-260).
- Duplicate-key detection and canonical JSON in the release verifier.
- `bootstrap/app.php` implementation-identity check (lines 23-37).
- Laravel `dont-discover` behavior.
- Existing plugin exclusion in the guard (lines 122 and 200).

**Required changes (future, not authorized):**

- Centralize the plugin identity predicate into one documented definition, with copies pinned by a shared golden-vector test. The release verifier must remain standalone because it runs before Composer autoload, so duplication is structural, not accidental.
- Make the guard consume verified bytes or digests rather than re-reading `installed.json` at line 42.
- Add a classification validator after `validateProductionComposerGraph` in `bootstrap/release_integrity.php`.
- Extend `PluginProviderMetadataGuardTest` and `ReleaseIntegrityVerifierTest`.

**No database table or migration** is introduced.

**Status: PENDING.**

## 11. Negative test matrix

No test was executed. "Existing coverage" names are verified method names read from source. "Required new" is a proposal.

| ID | Scenario | Expected result | Existing coverage | Required new coverage | Acceptance evidence |
|---|---|---|---|---|---|
| T-01 | Approved Core package with providers | PASS; provider kept | Partial: `test_core_and_runtime_providers_remain_discoverable` | Classification-aware pass case | Passing test + artifact fixture |
| T-02 | Unclassified package with providers | FAIL `classification_missing_package` | None | New release + guard test | Passing test |
| T-03 | Unclassified package without providers | PASS; no entry needed | None direct | New no-provider case | Passing test |
| T-04 | Duplicate classification | FAIL `classification_duplicate_key` / `_package` | Partial: `test_duplicate_installed_composer_package_identity_fails_closed`; `test_duplicate_manifest_paths_are_rejected` | Artifact duplicate-key and duplicate-name tests | Passing test |
| T-05 | Conflicting classification | FAIL `classification_conflict` | None | New provider-set mismatch test | Passing test |
| T-06 | Missing classification source | FAIL closed | Partial: `test_missing_manifest_is_rejected_in_required_mode` | Classification-specific missing test | Passing test |
| T-07 | Tampered classification | FAIL `artifact_digest_mismatch` | Partial: `test_tampered_protected_file_is_rejected`; `test_trust_set_modification_is_detected` | Classification artifact tamper test | Passing test |
| T-08 | Plugin package compatibility | FAIL and excluded | Yes, partial: `test_plugin_provider_metadata_is_excluded_without_blocking_core_discovery`; `test_plugin_name_with_non_plugin_type_is_still_excluded_from_laravel_discovery`; `test_signed_reserved_plugin_package_is_rejected_from_composer_graph` | Artifact-level plugin rejection test | Passing test |
| T-09 | Predicate drift | Identical result across copies | None | Shared golden-vector corpus | Passing test |
| T-10 | Wildcard rejection | FAIL `classification_invalid` | None | New wildcard test | Passing test |
| T-11 | Non-exact identity | FAIL `classification_invalid` | Partial: installed-name validation only | Artifact key validation test | Passing test |
| T-12 | Plugin-named Core listing | FAIL at plugin predicate | Partial: `test_plugin_name_with_non_plugin_type_is_still_excluded_from_laravel_discovery` | Artifact listing test | Passing test |
| T-13 | Heuristic bypass (`Acme\CrmPlugin\Provider`) | FAIL as unclassified | None | New bypass test | Passing test |
| T-14 | Dev-only package in production | FAIL `classification_environment_mismatch` | Partial: `test_development_mode_preserves_development_composer_workflows` | New environment mismatch test | Passing test |
| T-15 | Execution remains disabled | `execution_enabled=false`; no plugin provider instantiated | Partial: `test_sentinel_plugin_provider_is_not_instantiated_during_package_discovery` | Classification-aware invariant test | Passing test |
| T-16 | Verified bytes reuse | Guard rejects changed `installed.json` | None | New TOCTOU test | Passing test |

Coverage is currently **incomplete**. T-02, T-05, T-06, T-07, T-09, T-10, T-11, T-13, T-14 and T-16 have no classification-specific test.

## 12. Owner decision register

| Decision | Recommended selection | Owner status |
|---|---|---|
| A - Provider Policy | Confirm Option C | **PENDING** |
| B - Core Inventory | Individual approval of 11 packages | **PENDING** |
| C - Third-party Packages | Individual classification | **PENDING** |
| D - Dev Package Scope | Exclude unless production input | **PENDING** |
| E - Failure Behavior | Strict fail-closed | **PENDING** |
| F - Signed Artifact | One signed JSON artifact; location to confirm | **PENDING** |
| G - Architecture | Reuse existing verification components | **PENDING** |

### 12.1 Decisions already approved (context only)

| ID | Decision | Relevance to this package |
|---|---|---|
| P04-01 | Option A - Metadata-only Plugin Architecture | Approved architecture boundary. Does not approve provider allowlisting or implementation. |
| P-05 | Lifecycle audit contract D1-D5 | Not part of this package. |
| P-06 | Required-node inventory D1-D8 | Not part of this package. |
| P-07 | Exact Run #5 MySQL evidence | Not part of this package. |

None of Decisions A-G is approved.

## 13. Dependencies, blockers and unresolved questions

### 13.1 Blockers to implementation

1. Owner must approve Decisions A-G.
2. Owner must approve or reject each package individually.
3. Artifact location must be finalized, and the external Trust Set naming conflict resolved.
4. The verified-bytes channel from release gate to guard must be designed.
5. The production build procedure (`--no-dev`) must be confirmed.
6. Signed release inventory must be regenerated and signed under the authorized signing workflow after implementation.

### 13.2 Unresolved architectural questions

| # | Question | Status |
|---|---|---|
| 1 | `release/trust/provider-classification.json`, or a non-`trust` path inside the release? | UNRESOLVED |
| 2 | Add the artifact to `REQUIRED_ARTIFACTS`, or require it only in the new validator? | UNRESOLVED |
| 3 | Is `environment` a required artifact field, or is the split handled by `--no-dev`? | UNRESOLVED |
| 4 | Which verified-bytes channel is acceptable? | UNRESOLVED |
| 5 | Reject plugin-shaped non-conforming packages at release time, or only exclude their providers? | UNRESOLVED |
| 6 | Does the production build use `--no-dev`? | UNVERIFIED |
| 7 | Are `laravel/fortify` and `laravel/passkeys` intended Core Dependencies? | UNVERIFIED |
| 8 | Is `laravel/tinker` a production dependency or misplaced in `packages`? | UNVERIFIED |

## 14. Package inventory verification status

| Group | Count | Names/providers verified | Intent verified | Approved |
|---|---|---|---|---|
| Workspace Core packages | 11 | Yes | Yes (workspace ownership) | **No** |
| Third-party production packages | 6 | Yes | **No** | **No** |
| Development-only packages | 3 | Yes | Partial (dev scope) | **No** |

No package is approved. Any statement that a package is "classified" before owner approval is incorrect.

## 15. Final verdict and safety statement

**Verdict: DECISION PACKAGE PREPARED.** Implementation is **BLOCKED** pending owner approval of Decisions A-G.

- No PHP source, Composer manifest, lock, Vendor file, `.env`, Trust Set, signing key, manifest, cache, release or Git state was modified.
- No Classification Artifact was created.
- No test, PHPUnit, Pest, PHP script or Composer command was run.
- No database connection, SQL, migration, DDL or DML was performed.
- No plugin was installed, activated or executed.
- No plugin execution was enabled.
- No secrets were read or exposed. Only package names, types, provider class names and dependency edges were read.
- No P-04 or Part 17 acceptance is claimed. P-04 remains **NO-GO**; Part 17.2 remains **PAUSED**; Part 17.3 remains **OPEN**; activation and execution remain **DISABLED**.

This package stops at documentation. No implementation may begin until the owner records the decisions above.
