# Part 17 / P-04 — Provider Metadata Source Compatibility Review

**Task ID:** P04-SOURCE-COMPAT-REVIEW-001
**Date:** 2026-12-02
**Mode:** Read-only source, configuration and document inspection. No tests, no PHP or Composer execution, no database access, no file, Composer, Vendor, `.env`, Trust Set, manifest, cache, release or Git changes.

## 0. Policy-source caveat (read first)

The task cites **P04-POLICY-001 (Option C, APPROVED)** and **P04-IMPL-SPEC-001**. **Neither document exists in this repository.** A search of `docs/` and `project-management/` by both identifiers returned no match. The only documents named "Option C" are unrelated: `phase17-composer-constraint-evaluator-assessment.md` (Composer constraint evaluator) and `Part-17-0-Sanctum-Tokenable-Model-Compatibility-Assessment.md` (Sanctum C4 test path).

The closest approved text found is in the owner register and architecture specification:

- `phase17-consolidated-owner-decision-register.md` line 55: "Discovery never executes providers; plugin packages do not enter Laravel's ordinary provider list."
- `phase17-consolidated-architecture-specification.md` lines 17 and 148: "Plugin providers must not enter Laravel's ordinary provider list" and "Plugin packages stay out of Laravel's normal provider list (Stage 17.2 remains intact)."

Compatibility in this report is therefore assessed against the **constraints listed in the task** (explicit trusted Core Dependency classification, exact identities, no wildcard trust, fail-closed production verification, signed manifest, external Trust Set, exact inventory and digest, existing Plugin Security Policy, no automatic plugin provider registration, no plugin execution). Where a claim depends on the unlisted policy text, it is marked **UNVERIFIED**.

## 1. Executive summary

**Verdict: PARTIALLY COMPATIBLE.**

- **Compliant with existing controls:** the production release gate (signed manifest, external pinned Trust Set, exact inventory and digests, Composer graph policy), plugin exclusion from Laravel discovery, `execution_enabled` fixed at `false`, and no plugin provider registration.
- **Missing:** an explicit classification mechanism for trusted Core Dependencies. Today, trust is implicit: a package is treated as trusted because it is present in `vendor/composer/installed.json` and in the signed release inventory. Its `extra.laravel.providers` are kept without any allowlist.
- **Conflicting or weak:** plugin identity is defined by a regex and type convention that is duplicated in four places. The production release policy checks provider strings only by a heuristic. The guard reads `installed.json` again instead of reusing the bytes the release verifier already verified.
- **Reusable:** the signed-inventory mechanism, the duplicate-key detector, the canonical JSON encoder, the implementation-identity check in `bootstrap/app.php`, and Laravel's own `dont-discover` exclusion.
- **Recommended direction:** a single signed, exact-identity classification artifact, verified by the existing release gate and consumed by the guard, with a shared predicate test. No database tables or migrations.

Effort is modest (one new signed artifact, a verifier extension, guard changes and a negative test set), but it has owner-decision dependencies (Section 11).

## 2. Files and components inspected

**Guard and bootstrap**
- `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` (full file, 262 lines)
- `bootstrap/app.php` (lines 1–37 region read; guard invocation line 37; identity check lines 23–34)
- `public/index.php`, `artisan` (verification order)
- `packages/core/plugin-runtime/src/Bootstrap/EntrypointVerifiedApplicationReleaseProvider.php`, `MetadataOnlyPluginRuntimeBootstrap.php`, `PluginRuntimeBootstrapResult.php`, `RuntimeSafeModePolicy.php`

**Release integrity**
- `bootstrap/release_integrity.php` (artifact lists 44–68; manifest fields 69+; `verify()` 88–330; `validateProductionComposerGraph` 703; `validatePackageRecord` 876; `discoverComposerManifests` 900; `validateComposerSecurityMetadata` 972; `validateAutoloadBlock` 1058; `containsPluginReference` 1125; `isPluginPackage` 1151)

**Plugin identification and discovery**
- `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php` (directory pattern line 91; predicate line 236)
- `packages/core/plugin-runtime/src/Manifest/PluginManifestValidator.php` (identity regex line 132)
- `packages/core/plugin-runtime/src/Installation/DataOnlyPluginInstaller.php` (identity regex line 46)

**Composer and configuration**
- `composer.json` (`scripts` line 192, `extra.laravel.dont-discover` line 230, `config.allow-plugins` line 237; `repositories` path entries for workspace Core packages)
- `composer.lock` (111 `packages`, 36 `packages-dev`; `laravel/framework` locked at `v12.71.0`)
- `vendor/composer/installed.json` (147 packages, root `dev` flag `true`; names, types and provider class names only)
- `packages/core/*/composer.json` (provider declarations of workspace Core packages)
- `vendor/laravel/framework/src/Illuminate/Foundation/PackageManifest.php` (public `basePath`, `vendorPath`, `manifestPath`)

**Tests (source inspection only, not executed)**
- `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` (14 test methods)
- `tests/Unit/ReleaseIntegrityVerifierTest.php` (92 test methods, including nested composer-policy cases)
- `packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php` (1; runs Composer, excluded from execution)

**Workflows:** `.github/workflows/phase17-p04-security.yml`, `plugin-runtime-symlink-security.yml` (read in the prior audit; not re-inspected).

**Documentation:** `phase17-consolidated-owner-decision-register.md`, `phase17-consolidated-architecture-specification.md`, `phase17-consolidated-acceptance-matrix.md`, `phase17-p04-final-readiness-report.md`, `Part-17-P04-Metadata-Only-Negative-Security-Audit.md`.

**Not present:** P04-POLICY-001 and P04-IMPL-SPEC-001 (Section 0).

## 3. Current architecture

**Pre-bootstrap release gate.** `public/index.php` (lines 7–10) and `artisan` (lines 7–10) require `bootstrap/release_integrity.php` and verify before Composer autoload and Laravel bootstrap. Only a `production_verified` result defines `MASTER_CORE_VERIFIED_RELEASE_ID`, which `EntrypointVerifiedApplicationReleaseProvider` reads.

**Provider guard.** `bootstrap/app.php` lines 23–34 verify the loaded guard file and its `IMPLEMENTATION_ID`. Line 37 calls `PluginProviderMetadataGuard::validateAndRefresh($app->make(PackageManifest::class))`. The guard reads `vendor/composer/installed.json` (line 42), validates package names and `extra.laravel` shape (`validatePackages`, line 104), excludes plugin candidates (line 122), reads the root `extra.laravel.dont-discover` (`rootPackagesToIgnore`, line 163–180), builds a filtered manifest (`expectedManifest`, lines 195–211), and atomically writes `bootstrap/cache/packages.php` via `Filesystem::replace` (line 75).

**Release verifier Composer policy.** `validateProductionComposerGraph` (line 703) decodes `composer.json`, `composer.lock` and `vendor/composer/installed.json`, checks every discovered manifest, rejects plugin-classified packages (`validatePackageRecord` line 885), applies security metadata rules (`validateComposerSecurityMetadata` line 972, plugin check 985, `extra` check 1020–1025, `allow-plugins` check 1036), and requires that the locked and installed package sets match exactly (name and record equality).

**Plugin catalog.** `IsolatedPluginPackageDiscovery` (line 236) fails discovery with `PACKAGE_EXECUTABLE_METADATA_FORBIDDEN` on any plugin-classified `installed.json` entry. Plugin packages are never treated as Core.

**Core packages.** Workspace Core packages are registered as path repositories in root `composer.json` (`repositories`, `options.symlink: false`), with placeholder `versions` (`0.1.0`). None is classified by any list. All 11 Core packages that declare providers do so through ordinary `extra.laravel.providers`.

## 4. Existing classification mechanism

| Question | Finding (verified) | Source |
|---|---|---|
| How are Core packages identified? | **Not identified.** No list, allowlist, or registry exists. Core packages are ordinary Composer packages present in `installed.json` and `composer.lock`, with names under `example/laravel-master-core-*` or `itassistance-bd/laravel-master-core-plugin-runtime`. The `example/` and `itassistance-bd/` vendor prefixes are not checked anywhere. | `composer.json` repositories; `installed.json` |
| How are Plugin packages identified? | **By convention, in four places:** `type === 'master-core-plugin'` **or** name matching `^[a-z0-9][a-z0-9._-]*/master-core-plugin-`. Plugin directory names are checked separately (`^master-core-plugin-([a-z0-9]+(?:-[a-z0-9]+)*)$`). Plugin manifest identities must match `namespace/master-core-plugin-slug`. | Guard 154–160; discovery 91, 236; release 1151–1153; `PluginManifestValidator` 132; `DataOnlyPluginInstaller` 46 |
| Is there an explicit trusted Core Dependency mechanism? | **No.** Root `extra.laravel.dont-discover` is an empty array (line 230). It is an exclusion list, not a trust list. | `composer.json` line 230 |
| Does classification rely on name, type, metadata, or other? | Name prefix **or** type. The plugin predicate is a regex on the name and a string compare on `type`. There is no signature, digest, or allowlist component. Provider metadata itself is never classified. | Guard 154–160 |
| Can an unclassified package declare `extra.laravel.providers`? | **Yes.** Any package that is not plugin-classified keeps its providers in the Laravel manifest. The guard test `test_stale_ordinary_package_entry_is_removed_without_plugin_rejection` and the design of `expectedManifest` (line 200) confirm this. The production release policy does not inspect `extra.laravel.providers`, except that `validateComposerSecurityMetadata` (line 1020–1025) applies `containsPluginReference` to the whole `extra` object. That heuristic matches only tokens such as `master-core-plugin-` or a path or namespace segment exactly equal to `plugin`/`plugins`, so `Acme\CrmPlugin\Provider` is not caught. | Guard 200–206; release 1020–1025, 1125–1129 |
| Is there an explicit dependency classification anywhere else? | No. `DatabaseRuntimeLifecycleEligibilityVerifier` and `ValidatedPluginPackageCatalog` consume discovery output only. | Operations and Catalog sources |

## 5. Option C compatibility matrix

Status key: **Compliant**, **Partial**, **Missing**, **Conflicting**, **UNVERIFIED** (policy text absent).

| # | Constraint (task-stated) | Current source | Status | Evidence |
|---|---|---|---|---|
| 1 | Explicit trusted Core Dependency classification | No mechanism; trust is implied by presence in signed inventory and lock | **Missing** | Section 4; `dont-discover` empty |
| 2 | Exact package identities | Names are validated by a lowercase `vendor/name` regex (guard 104–110; release `validComposerPackageName`). No exact allowlist exists to compare against. | **Partial** | Guard `validatePackages`; release 996–1010 |
| 3 | No wildcard trust | No wildcard trust exists. The only wildcard is `dont-discover: ['*']`, which the guard treats as **disable all discovery** (`$ignoreAll`, line 196–207), which is fail-closed in effect. | **Compliant** | Guard 196–207 |
| 4 | Fail-closed production verification | Release gate fails closed with fixed codes. The guard throws on invalid installed metadata, duplicate package names, and unreadable root Composer metadata. | **Compliant** (release gate); **Partial** (guard accepts unclassified providers) | `verify()`; guard 42–75, 104–180 |
| 5 | Existing signed manifest requirements | Manifest fields, canonical JSON, `rsa-3072-sha256` signature, key status and validity window, and complete inventory with `absent_artifacts`. Any new signed file is covered if it is present at build time. | **Compliant** | `MANIFEST_FIELDS` 69+; `verify()` 200–260 |
| 6 | External Trust Set | Trust Set path must be absolute and outside the release, pinned by SHA-256 from the process environment, schema-validated, and fingerprint-checked. | **Compliant** | `verify()` 125–175; `loadTrustSet` |
| 7 | Exact inventory and digest verification | Artifacts are digest- and size-checked. `vendor/composer/installed.json` and `composer.lock` are required artifacts. **The guard re-reads `installed.json` after verification rather than consuming verified bytes**, leaving a time-of-check/time-of-use window (low risk; the release tree is already in the trust boundary). | **Compliant** with hardening note | Required list 44–60; guard line 42 |
| 8 | Existing Plugin Security Policy | Plugin packages are excluded from Laravel discovery, rejected by release policy, and fail discovery. The predicate is duplicated, not shared. | **Compliant** (behavior); **Partial** (single source of truth) | Guard 154–160; release 1151–1153; discovery 236 |
| 9 | No automatic plugin provider registration | Plugin packages are removed from `packages.php`; sentinel test `test_sentinel_plugin_provider_is_not_instantiated_during_package_discovery`. | **Compliant** | Guard 122; test name |
| 10 | No plugin execution activation | `PluginRuntimeBootstrapResult::executionEnabled` is fixed `false`. | **Compliant** | `PluginRuntimeBootstrapResult` constructor |
| 11 | Laravel 12 compatibility | Locked `laravel/framework v12.71.0`. `PackageManifest` exposes public `basePath`, `vendorPath`, `manifestPath` (verified in vendor source). | **Compliant** | `composer.lock`; `PackageManifest.php` 17–45 |
| 12 | No unnecessary database tables or migrations | None proposed in this review. | **Compliant** | n/a |
| 13 | Policy text itself | P04-POLICY-001 and P04-IMPL-SPEC-001 are absent. | **UNVERIFIED** | Section 0 |

## 6. Proposed trusted Core Dependency inventory

Every item below is **PROPOSED**. None is approved. Every entry requires owner approval. Names and provider classes were read from `vendor/composer/installed.json` and `composer.lock`; they are not invented. "Lock section" is where the package appears in `composer.lock`. "Root require" is whether the package is in root `composer.json` `require`.

### 6.1 Workspace Core packages (declare providers, path-repository, `example/` or `itassistance-bd/` vendor)

| Package | Provider (installed.json) | Lock section | Root require | Evidence | Classification reason | Approval |
|---|---|---|---|---|---|---|
| `example/laravel-master-core-foundation` | `MasterCore\Foundation\Providers\FoundationServiceProvider` | packages | Yes | `installed.json`; `packages/core/foundation/composer.json` | Core module | **Required** |
| `example/laravel-master-core-auth` | `MasterCore\Auth\Providers\AuthenticationServiceProvider` | packages | Yes | Same | Core module | **Required** |
| `example/laravel-master-core-settings` | `MasterCore\Settings\Providers\SettingsServiceProvider` | packages | Yes | Same | Core module | **Required** |
| `example/laravel-master-core-user-management` | `MasterCore\UserManagement\Providers\UserManagementServiceProvider` | packages | Yes | Same | Core module | **Required** |
| `example/laravel-master-core-roles-permissions` | `MasterCore\RolesPermissions\Providers\RolesPermissionsServiceProvider` | packages | Yes | Same | Core module | **Required** |
| `example/laravel-master-core-audit-logs` | `MasterCore\AuditLogs\Providers\AuditLogsServiceProvider` | packages | Yes | Same | Core module | **Required** |
| `example/laravel-master-core-module-manager` | `MasterCore\ModuleManager\Providers\ModuleManagerServiceProvider` | packages | Yes | Same | Core module | **Required** |
| `example/laravel-master-core-system-health` | `MasterCore\SystemHealth\Providers\SystemHealthServiceProvider` | packages | Yes | Same | Core module | **Required** |
| `example/laravel-master-core-notifications` | `MasterCore\Notifications\Providers\NotificationsServiceProvider` | packages | Yes | Same | Core module | **Required** |
| `example/laravel-master-core-crud-engine` | `MasterCore\CrudEngine\Providers\CrudEngineServiceProvider` | packages | Yes | Same | Core module | **Required** |
| `itassistance-bd/laravel-master-core-plugin-runtime` | `MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider` | packages | Yes | `installed.json`; `packages/core/plugin-runtime/composer.json` | Core Runtime. **Note:** its name is close to the plugin convention but does not match the prefix regex (`laravel-` precedes `master-core-plugin-`). Classification must stop depending on this accident. | **Required** |

Also noted: `example/laravel-master-core` (metapackage, no providers) and `laravel/framework` (no `extra.laravel.providers` in `installed.json`) do not need provider classification.

### 6.2 Third-party provider-bearing packages (Laravel ecosystem)

| Package | Provider (installed.json) | Lock section | Root require | Evidence | Classification reason | Approval |
|---|---|---|---|---|---|---|
| `laravel/fortify` | `Laravel\Fortify\FortifyServiceProvider` | packages | No (transitive) | `installed.json`; lock | Authentication library; **UNVERIFIED** whether it is intended as a Core Dependency for this project | **Required** |
| `laravel/passkeys` | `Laravel\Passkeys\PasskeysServiceProvider` | packages | No (transitive) | `installed.json`; lock | Authentication library; **UNVERIFIED** intended use | **Required** |
| `laravel/sanctum` | `Laravel\Sanctum\SanctumServiceProvider` | packages | No (transitive) | `installed.json`; lock | Used by Plugin Runtime routes (`auth:sanctum`) | **Required** |
| `laravel/tinker` | `Laravel\Tinker\TinkerServiceProvider` | packages | Yes | `composer.json` require | Direct dependency | **Required** |
| `nesbot/carbon` | `Carbon\Laravel\ServiceProvider` | packages | No (transitive) | `installed.json`; lock | Date library | **Required** |
| `nunomaduro/termwind` | `Termwind\Laravel\TermwindServiceProvider` | packages | No (transitive) | `installed.json`; lock | CLI rendering | **Required** |
| `laravel/pail` | `Laravel\Pail\PailServiceProvider` | packages-dev | No | `installed.json`; lock | Development log tail | **Required only if dev vendor is a production input** |
| `laravel/sail` | `Laravel\Sail\SailServiceProvider` | packages-dev | No | `installed.json`; lock | Development container tool | **Required only if dev vendor is a production input** |
| `nunomaduro/collision` | `NunoMaduro\Collision\Adapters\Laravel\CollisionServiceProvider` | packages-dev | No | `installed.json`; lock | Development error reporter | **Required only if dev vendor is a production input** |

**Dev/production split.** Root `installed.json` has `dev: true`, so this vendor tree is a development installation. A production build would use `--no-dev`, excluding the `packages-dev` entries. The release verifier allows dev packages only when `installed.json.dev` is `true` (`$allowDev` in `validateProductionComposerGraph`). This split is **UNVERIFIED** against the production build procedure, which is not in scope.

**Not classified here:** packages without declared providers (the remaining 127 installed packages). They need no entry unless they later declare providers.

## 7. Confirmed gaps

**Verified against source:**

1. **No explicit trusted Core Dependency classification** (Section 4).
2. **Unclassified packages keep their providers.** Guard 200–206 keeps every non-plugin package's `extra.laravel` section. The release policy does not check it.
3. **Provider-string check is a heuristic.** `containsPluginReference` (release 1125–1129) matches `master-core-plugin-` tokens and exact `plugin`/`plugins` path or namespace segments. It is not a provider allowlist.
4. **Plugin predicate duplicated in four places** (guard 154–160; discovery 236; release 1151–1153; release 1125–1129 via regex). Divergence is possible without a test.
5. **Guard does not consume verified bytes** (guard line 42 re-reads `installed.json`).
6. **Release composer check does not compare provider declarations to any list** (no list exists).
7. **No exact-identity test corpus** shared across guard, discovery and release predicates.
8. **Dev and production vendor distinction is not expressed** in any classification.

**Inferred from source, needs owner confirmation:**

9. The approved Option C text is not in the repository (Section 0).

## 8. Potential security risks

| Risk | Severity (source-based) | Scenario | Existing control |
|---|---|---|---|
| Plugin-shaped package evades classification by using a non-conforming name and type `library` with `extra.laravel.providers` | **Medium** (requires a signed release or a dev vendor containing it) | Package provider class is loaded by Laravel at boot | Release signature and reviewed lock; no provider check |
| Plugin predicate drift between guard, discovery and release | **Medium** | A future edit updates one predicate; a plugin-typed package is then admitted by one component | Behavior is identical today; no shared test |
| Provider string heuristic bypass (`Acme\CrmPlugin\Provider`) | **Low–Medium** | Plugin-named class is not flagged by release policy | Guard does not inspect provider names |
| TOCTOU between release verification and guard read of `installed.json` | **Low** | Modification after release verification but before guard | Release tree writable only by trusted operators |
| Development mode admits unverified vendor (`APP_ENV=local`) | **Low–Medium** | Dev host with production-like data | Plugin runtime still fails closed without release ID |
| `dont-discover` used as a silent exclusion for a Core package | **Low** | Owner error in root Composer | Root Composer is signed in production |
| Unauthenticated bypass of the guard | **None identified** | — | `bootstrap/app.php` identity check and release gate |

## 9. Recommended minimal implementation design

**Principle:** one signed, exact-identity classification artifact. Its data, not a name convention, decides which packages may declare Laravel providers. Plugin packages remain excluded regardless of classification. No database and no migration.

**Where it lives.** A new JSON file, for example `bootstrap/core-dependency-classification.json`, included in the signed release inventory. `artifactType` already classifies `.json` as `metadata`, so it needs no verifier change beyond the manifest build step. It is not placed in `bootstrap/cache/`, which is restricted to optional known artifacts.

**Content (schema v1, canonical JSON, duplicate keys rejected):**

```
{
  "schema_version": 1,
  "packages": {
    "<exact vendor/name>": {
      "environment": "production" | "development",
      "providers": ["<exact provider FQCN>", ...]
    }
  }
}
```

- Keys are exact lowercase Composer names matching the existing regex. Wildcards (`*`, `vendor/*`, pattern or glob syntax) are rejected.
- A name is rejected if it matches the plugin predicate (type `master-core-plugin` or prefix `master-core-plugin-`). The predicate is checked at load time.
- Provider lists must match `installed.json`'s `extra.laravel.providers` exactly (set equality, same order not required). A package listed with a different or missing provider is a **conflict**.
- Duplicate names in the file are rejected by the existing duplicate-key detector (`hasDuplicateJsonKeys` in the release verifier; `DuplicateJsonKeyDetector` in plugin-runtime).

**Where validation happens.**

1. **Release verifier (production, build-time and boot-time).** After `validateProductionComposerGraph` (line 703), validate the classification file: schema, canonical bytes, duplicates, wildcard rejection, plugin predicate rejection, and set-equality of providers against `installed.json`. Any installed package with `extra.laravel.providers` that is absent from the file fails with a new fixed code (for example `provider_classification_missing`). Any file entry not installed fails with `provider_classification_stale`. The verifier must expose the verified bytes or their digest so the guard does not re-read them (addresses risk 7 in Section 7).
2. **Guard (every boot).** Accepts only the verified classification. In production, if the release-verified digest is absent, the guard fails closed. In development, the guard reads the file and enforces the same rules, but a development-only label is recorded and the guard never upgrades trust.
3. **Shared predicate.** The release verifier must remain standalone (it runs before autoload). The guard and discovery must keep their own copies. Consolidate the predicate definition into one documented function, then pin all copies with one shared golden-vector test (Section 10, T-09).

**Failure behavior.** Missing, malformed, unsigned, stale, conflicting, or tampered classification fails closed in production with `503` (HTTP) or exit `78` (CLI), matching the existing gate. In development, the guard fails the boot with a clear fixed reason rather than silently including providers.

**Interaction with signed manifest and Trust Set.** The classification file is an ordinary signed inventory artifact. It adds no manifest field and needs no Trust Set change. Its digest is covered by the release signature through the inventory. The Trust Set still authenticates the manifest; classification does not authorize execution.

**Plugin security.** Plugin packages are excluded from Laravel discovery before the classification check, so classification cannot admit them. Discovery continues to fail on plugin-classified packages. `PluginRuntimeBootstrapResult` keeps `executionEnabled=false`. No plugin provider is registered automatically. No plugin execution is enabled.

**Effort and files likely affected (for later implementation, not performed here):**

- New: the classification JSON file and its schema notes.
- `bootstrap/release_integrity.php`: new validator after line 703, one new fixed failure code set, verified-digest export.
- `bootstrap/app.php` (around line 37) or `PluginProviderMetadataGuard`: verified-input path.
- `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`: classification gate in `validatePackages` and `expectedManifest`.
- `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php`: predicate shared-test only.
- Tests in `tests/Unit/ReleaseIntegrityVerifierTest.php` and `PluginProviderMetadataGuardTest.php`.

**Dependencies:** owner decisions (Section 11); signed release inventory regeneration for the new artifact; no Composer change is needed if `installed.json` already carries provider declarations, which it does.

## 10. Proposed negative test matrix

Expected results are described; nothing was executed.

| ID | Scenario | Setup | Expected result |
|---|---|---|---|
| T-01 | Approved Core package with providers | Classification lists `example/laravel-master-core-auth` with its exact provider | Guard keeps the provider; release passes; no warning |
| T-02 | Unclassified package with providers | `vendor/acme-crm` (type library) declares a provider; not in file | Release fails `provider_classification_missing`; guard fails boot; `packages.php` not rewritten |
| T-03 | Unclassified package without providers | `vendor/acme-util` declares no `extra.laravel` | Release passes; no entry required; not in `packages.php` |
| T-04 | Duplicate classification | Same name twice, or a duplicate JSON key | Fails `duplicate_key` before any entry is read |
| T-05 | Conflicting classification | Listed provider set differs from `installed.json` | Fails `provider_classification_conflict` |
| T-06 | Missing classification source | File absent in production | Fails closed (503 / exit 78); development fails boot with fixed reason |
| T-07 | Tampered classification | Byte edit after signing | Fails `artifact_digest_mismatch` before parse |
| T-08 | Plugin package compatibility | `type: master-core-plugin` in installed and listed in file | Fails classification (plugin predicate) and is excluded from providers; discovery still fails |
| T-09 | Predicate drift | One fixture corpus fed to guard, discovery, and release predicates | All three return identical classification for every corpus entry |
| T-10 | Wildcard rejection | Key `*` or `vendor/*` | Fails `classification_invalid` |
| T-11 | Non-exact identity | Uppercase or path-like name | Fails `classification_invalid` |
| T-12 | Plugin-named Core listing | `example/master-core-plugin-x` listed as Core | Fails at plugin predicate, not at provider check |
| T-13 | Heuristic bypass | Provider `Acme\CrmPlugin\Provider` in an unclassified package | T-02 result: fails as missing classification |
| T-14 | Dev-only package | `laravel/sail` (packages-dev) with `environment: production` | Fails `classification_environment_mismatch` in production build |
| T-15 | Execution remains disabled | Any passing classification | `executionEnabled=false`; no provider from a plugin package is instantiated |
| T-16 | Verified bytes reuse | Modify `installed.json` between release verification and guard read | Guard rejects against the verified digest |

Existing tests that already cover parts of this: `test_plugin_name_with_non_plugin_type_is_still_excluded_from_laravel_discovery`, `test_stale_ordinary_package_entry_is_removed_without_plugin_rejection`, `test_sentinel_plugin_provider_is_not_instantiated_during_package_discovery`, `test_signed_reserved_plugin_package_is_rejected_from_composer_graph`, and `test_nested_composer_plugin_package_and_plugin_class_metadata_are_rejected` (names from source). T-02, T-05, T-06, T-07, T-09, T-10, T-11, T-13 and T-16 are not covered by existing names.

## 11. Dependencies and blockers

**Owner decisions required (unresolved):**

1. **Approve the policy text.** Supply P04-POLICY-001 and P04-IMPL-SPEC-001, or confirm that the task-stated constraints are the approved Option C text.
2. **Approve each third-party provider package** in Section 6.2, including whether `laravel/fortify` and `laravel/passkeys` are intended Core Dependencies.
3. **Approve the Core workspace packages** in Section 6.1 as trusted Core Dependencies.
4. **Decide the dev and production scope:** whether `packages-dev` packages must be classified at all, and whether the production build is `--no-dev`.
5. **Decide the failure mode** for missing classification in production (`503` or exit `78`, as proposed) and in development.
6. **Decide artifact location** (`bootstrap/` as proposed, or another folder), and whether classification is signed inventory-only or also a manifest field.
7. **Decide whether plugin-shaped non-conforming packages** should be rejected at release time (proposed) or merely excluded from providers.

**Technical blockers and dependencies:**

- Release inventory regeneration and signing for the new artifact (authorized signing workflow; not performed here).
- The release verifier must stay standalone and dependency-free, so the predicate is duplicated rather than imported. The golden-vector test (T-09) is the control for that duplication.
- The guard's use of verified bytes needs an entrypoint-to-guard channel that does not exist yet.
- Hosted CI does not run the guard or release tests beyond the release file (prior audit); classification tests would need the P-04 workflow path filters widened.
- P-04 remains NO-GO; no part of this design authorizes execution.

## 12. Recommended next single task

**Owner decision package:** present Section 6 (inventory), Section 9 (design), and Section 11 (owner decisions) for approval, with the P04-POLICY-001 and P04-IMPL-SPEC-001 texts supplied or the constraint list confirmed. No implementation begins until those decisions are recorded.

## 13. Operational safety statement

- No file, directory, Composer manifest, lock, Vendor, `.env`, Trust Set, signing key, manifest, cache, release, or Git state was modified, created, deleted, or moved.
- No test, PHPUnit, Pest, PHP script, or Composer command was run. `vendor/composer/installed.json`, `composer.lock`, `composer.json`, `PackageManifest.php` and the Core `composer.json` files were **read only**, for names, types and provider class names. No values from `.env` or environment variables were read or reported.
- No database connection, SQL, migration, or DDL/DML.
- No plugin was installed, activated, or executed. No plugin execution was enabled.
- Compatibility conclusions are based on source reading, not on runtime evidence. Nothing in this report accepts P-04 or Part 17.2.
- Preserved status: Part 17.0 bounded PASS; Part 17.1 PASS WITH LIMITATIONS; Part 17.2 PAUSED (MySQL DEFERRED); Part 17.3 trusted-cache acceptance OPEN; P-04 NO-GO; plugin activation DISABLED; plugin execution DISABLED.
