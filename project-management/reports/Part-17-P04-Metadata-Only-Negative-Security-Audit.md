# Part 17 / P-04 — Metadata-Only Negative Security Acceptance Audit

**Date:** 2026-12-02
**Method:** Read-only inspection of current source, tests, workflow definitions, configuration and approved baseline documents. **No tests, Composer, Vendor operation, database connection, SQL, migration, signing, Trust Set, cache generation/clearing/publication, hosted CI trigger, Git mutation, `.env` access, or plugin activation/execution.** Environment and `.env` were examined for key names only.
**Scope note:** MySQL integration is DEFERRED and was not investigated. This audit does not accept P-04, and no finding here is runtime acceptance.

## 1. Executive verdict

**PASS WITH LIMITATIONS** — scoped to metadata-only source behavior.

- **No reachable security bypass was confirmed in current source.** Plugin code does not load, plugin routes do not exist, `execution_enabled` is structurally `false`, and every failure path in the metadata-only bootstrap resolves to a non-ready status.
- **Source behavior is consistent** across the pre-bootstrap release gate, the provider guard, Safe Mode, cache assessment, and status reporting.
- **Bounded evidence and contract limitations remain**, listed in Sections 9 and 10. The most material are: (a) provider-metadata classification depends on package type or name convention; (b) the route-ownership registrar has no dispatch-time enforcement and is not wired into the container; (c) the cache verifier checks consistency only, and no authenticated cache evidence provider exists; (d) the hosted P-04 workflow path filters and Windows symlink handling leave coverage gaps.
- **P-04 remains NO-GO.** The acceptance matrix itself records the production route guard and the stale/untagged cached-route rejection as BLOCKED (`phase17-consolidated-acceptance-matrix.md` lines 54, 58). This audit does not change that status.

## 2. Exact inspected files

**Baseline documents (read):**
- `docs/architecture/phase17-consolidated-owner-decision-register.md` (decision lines 55, 122; OR-08/09/10 context)
- `docs/architecture/phase17-consolidated-architecture-specification.md` (lines 17, 43, 47, 65, 120, 126, 148)
- `docs/architecture/phase17-consolidated-acceptance-matrix.md` (lines 31, 44, 54, 58)
- `docs/architecture/phase17-p04-final-readiness-report.md` (NO-GO, historical prototype findings, lines 7, 17, 48, 81, 94, 178–251)
- `docs/architecture/phase17-3-trusted-cache-evidence-publication-proposal.md` (status lines 3–42)
- `project-management/reports/Part-17-0-Final-Full-Acceptance-Review.md` (existence confirmed; baseline context only)
- `project-management/reports/Part-17-1-Read-Only-Audit-Report.md` and `Part-17-1-Focused-Test-Verification-Report.md`

**Not present:** `docs/architecture/phase17-p04-02c-gap-resolution-implementation-plan.md` exists but was not read in full; its content is not relied upon here.

**Entrypoints and release gate:**
- `bootstrap/release_integrity.php` (`MasterCoreReleaseIntegrityVerifier`, lines 1–1822; verify flow 88–330; artifact lists 44–87; Composer policy 697+; trust and pointer validation)
- `public/index.php`, `artisan`

**Provider guard and bootstrap wiring:**
- `bootstrap/app.php` (guard invocation at line 37, after Application creation)
- `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`
- `packages/core/plugin-runtime/src/Bootstrap/EntrypointVerifiedApplicationReleaseProvider.php`
- `packages/core/plugin-runtime/src/Bootstrap/MetadataOnlyPluginRuntimeBootstrap.php`
- `packages/core/plugin-runtime/src/Bootstrap/RuntimeSafeModePolicy.php`
- `packages/core/plugin-runtime/src/Bootstrap/PluginRuntimeBootstrapResult.php` and `PluginRuntimeBootstrapStatus.php`
- `packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php` (lines 96–162)
- `packages/core/plugin-runtime/src/Console/RuntimeStatusCommand.php`
- `packages/core/plugin-runtime/src/Cache/RuntimeCacheConsistencyVerifier.php`
- `packages/core/plugin-runtime/src/Routing/CoreRouteRegistrar.php`, `PluginRouteOwnershipRegistry.php`
- `packages/core/plugin-runtime/src/Contributions/DeclarativeContributionValidator.php`
- `packages/core/plugin-runtime/routes/api.php`

**Test definitions (read, not executed):**
- `tests/Unit/ReleaseIntegrityVerifierTest.php` (92 test methods)
- `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` (14)
- `packages/core/plugin-runtime/tests/Unit/MetadataOnlyPluginRuntimeBootstrapTest.php` (15)
- `packages/core/plugin-runtime/tests/Unit/RuntimeCacheConsistencyVerifierTest.php` (8)
- `packages/core/plugin-runtime/tests/Unit/RuntimeStatusCommandTest.php` (3)
- `packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php` (8)
- `packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php` (1)
- `packages/core/plugin-runtime/tests/Feature/PluginRuntimeProviderBootstrapTest.php` (1, existence only)

**Workflows (read, not triggered):**
- `.github/workflows/phase17-p04-security.yml`
- `.github/workflows/plugin-runtime-symlink-security.yml`
- `.github/workflows/plugin-runtime-mysql-integration.yml` (triggers only; out of P-04 scope)

**Environment:** `vendor/composer/installed.json` (package count and plugin-type presence only). `.env` key names only.

## 3. Pre-bootstrap release-integrity findings

| Requirement | Finding | Evidence |
|---|---|---|
| Verification before Composer/Laravel bootstrap | **Verified from source.** `public/index.php` requires `bootstrap/release_integrity.php` and verifies before maintenance PHP, `vendor/autoload.php`, and `bootstrap/app.php`. `artisan` verifies before `vendor/autoload.php`. | `public/index.php` lines 7–10; `artisan` lines 7–10 |
| Only a production-verified release ID propagates | **Verified.** Entrypoints define `MASTER_CORE_VERIFIED_RELEASE_ID` only when status is `production_verified`. `EntrypointVerifiedApplicationReleaseProvider` returns the ID only when `MASTER_CORE_RELEASE_VERIFICATION_STATUS === 'PRODUCTION_VERIFIED'` and the ID matches a bounded pattern. | `public/index.php` lines 13–18; provider file |
| Missing, malformed, unsigned, invalid or mismatched evidence fails closed | **Verified in source and test definitions.** Failures return `failure(...)` with fixed reason codes. Coverage in `ReleaseIntegrityVerifierTest`: missing manifest (required mode), malformed manifest, duplicate envelope fields, invalid signature, signature-failure no-fallback, unknown/revoked/expired keys, trust-set fingerprint mismatch, release identity mismatch, artifact tamper and size mismatch, missing protected file, unlisted executable, junction and symlink component rejection. | Verifier lines 88–330; test names |
| Trust anchor and pointer are external and pinned | **Verified.** Trust Set path must be absolute, must not resolve inside the release, and must match a SHA-256 digest from the process environment. The active pointer must match the process release ID and executing root. | `verify()` lines 125–200; `resolveExternalFile`, `validateActiveReleasePointer` |
| Development mode cannot bypass production | **Verified with a documented dependency.** `development` mode returns `non_production_unverified` only when `APP_ENV=local` or `APP_ENV=testing` with isolated authorization. Other combinations fail closed. The `APP_ENV` value comes from the process environment or, if absent, from the project `.env`. Tests cover "development mode cannot override production environment". | `verify()` lines 102–121; `processEnvironment()` lines 1700–1710 |
| CLI and HTTP entrypoints share the contract | **Verified.** Both call the same verifier before autoload. Both return a fixed, non-leaking failure (503 or exit 78). | `public/index.php`, `artisan` |
| No bypass through a direct `bootstrap/app.php` include | **Limitation.** Scripts that include `bootstrap/app.php` directly (`tests/e2e/prepare-database.php`, `tests/e2e/autoload-workspace-packages.php`, the isolated worker) skip the gate. Mitigations: `tests/` is excluded from production artifacts (`EXCLUDED_SOURCE_ROOTS`), and the Plugin Runtime provider returns `null` for the release ID when the constant is absent, so plugin readiness stays unavailable. Core itself would boot without the gate in such a script. | `EXCLUDED_SOURCE_ROOTS` line 42; `bootstrap/app.php` references |

## 4. Provider metadata guard findings

| Requirement | Finding | Evidence |
|---|---|---|
| Plugin provider metadata cannot reach Laravel discovery | **Verified for conforming packages.** The guard rewrites `bootstrap/cache/packages.php` from `vendor/composer/installed.json`. Packages where `type === 'master-core-plugin'` or whose name begins `vendor/master-core-plugin-` are excluded entirely, including their `extra.laravel` section. The guard is invoked from `bootstrap/app.php` line 37, after Application creation and before providers register. | `PluginProviderMetadataGuard::isPluginPackageCandidate()`, `expectedManifest()`; `bootstrap/app.php` lines 22–37 |
| Authoritative implementation is verified | **Verified.** `bootstrap/app.php` compares the loaded guard file and `IMPLEMENTATION_ID` with the workspace path; a stale or substituted guard throws. | `bootstrap/app.php` lines 23–34 |
| Unknown or untagged provider metadata fails closed | **Limitation — contract not fully met for the audit wording.** Classification is by package type or name prefix only. A package that has `extra.laravel.providers` but neither the plugin type nor the `master-core-plugin-` prefix is treated as an ordinary package and **its providers are kept**. The guard test `test_stale_ordinary_package_entry_is_removed_without_plugin_rejection` confirms this is the designed behavior. The architecture requires plugin packages to stay out of the provider list ("Plugin packages stay out of Laravel's normal provider list"), and it does not define a broader fail-closed rule for ordinary packages. The production release Composer policy likewise does not inspect `extra.laravel.providers` for non-plugin packages. | `PluginProviderMetadataGuard::isPluginPackageCandidate()` and `expectedManifest()`; `PluginProviderMetadataGuardTest` names; architecture specification lines 17, 148 |
| Guard does not modify unrelated Core providers | **Verified.** Only the `packages.php` manifest is written, through an atomic replace, after path containment, link, and filesystem checks. Core and Runtime providers are kept (`test_core_and_runtime_providers_remain_discoverable`). | `assertSafeCachePath`, `fileMatches`; test names |
| Filtering is not a complete execution sandbox | **Verified as a limitation.** Filtering controls only Laravel discovery. It does not stop Composer's own autoload (`vendor/composer/autoload_files.php` executes `files` entries) or classmap loads of a package. The current `autoload_files.php` contains roughly 36 `=>` entries (approximate pattern count); a name search found no `master-core-plugin` reference. Production release verification rejects plugin-classified packages and plugin autoload references, but only for conforming identifiers. | `vendor/composer/autoload_files.php` (count only); `ReleaseIntegrityVerifierTest` "signed_plugin_autoload_files_reference..." names |
| No alternative autoload or bootstrap path bypasses the guard | **Partially verified.** Paths that go through `bootstrap/app.php` are guarded. Direct inclusion of an isolated test or e2e script (Section 3) bypasses the guard in that process only. Production artifacts exclude `tests/`. | `bootstrap/app.php`; `EXCLUDED_SOURCE_ROOTS` |
| Installed-runtime acceptance | **Not verified.** `ProviderGuardComposerInstallationTest` runs real Composer (`COMPOSER_BINARY`) and is excluded from this audit. Installed-package parity is not established. | Test source; Part 17.1 report |

Current installed state: `vendor/composer/installed.json` contains 147 packages. The only package whose name matches the plugin convention is `itassistance-bd/laravel-master-core-plugin-runtime`, of type `library`. This is the Core Runtime package itself, not a plugin. No `master-core-plugin` package is installed.

## 5. Route and cache security findings

| Requirement | Finding | Evidence |
|---|---|---|
| Route/cache provenance assumptions | **Verified.** Route and config caches are optional, signed artifacts in the release inventory (`bootstrap/cache/routes-v7.php`, `config.php`, `events.php`, `services.php`, `packages.php`). Any other file under `bootstrap/cache/` is rejected as `unapproved_cache_artifact`. Digest or size drift fails verification before cache consumption. | `OPTIONAL_ARTIFACTS` (lines 61–68); `scanReleaseInventory()` (unlisted `bootstrap/cache/` files rejected) |
| Stale route artifact | **Verified at the release gate.** A route cache that differs from the signed inventory fails `artifact_digest_mismatch` before Laravel boots. A stale untagged route is also covered by `test_tampered_bootstrap_route_cache_is_rejected_before_cache_consumption`. | Test names; `verify()` artifact digest loop |
| Untagged route artifact | **Source-level only; not enforced.** `CoreRouteRegistrar` and `PluginRouteOwnershipRegistry` create owned routes and record ownership in a `WeakMap`. The registry is **not bound in the container**, and **no code outside `Routing/` calls `ownershipId()`**. No dispatch-time guard exists. Compiled route caches do not preserve the proof, as the test `test_laravel_compiled_route_cache_does_not_preserve_the_in_memory_ownership_proof` acknowledges. | `PluginRouteOwnershipRegistry.php` lines 14–51; grep of consumers (none outside Routing) |
| Route/config pair consistency | **Verified in the verifier.** `RuntimeCacheConsistencyVerifier` blocks readiness if route and config digests differ across expected and observed evidence. | `assess()` digest comparisons |
| Release identity mismatch behavior | **Verified.** `release_identity_mismatch` invalidates without publishing or clearing. | `RuntimeCacheConsistencyVerifier::assess()`; test name |
| Generation mismatch behavior | **Verified.** `runtime_generation_stale` invalidates, and the verifier returns a plan only, with no side effects. | `RuntimeCacheConsistencyVerifier::assess()`; test name |
| Consistency vs. authenticity | **Limitation.** `RuntimeCacheConsistencyVerifier` compares digests supplied inside `RuntimeCacheEvidence`. It does not authenticate the evidence. No `TrustedRuntimeCacheEvidenceProvider` exists (the trusted-cache proposal is owner-approved as a direction only, "implementation is not authorized"). `MetadataOnlyPluginRuntimeBootstrap` hard-codes `cache_assessment = evidence_unavailable` and `cache_ready = false`. | Verifier file; `PluginRuntimeBootstrapResult::toSafeArray()`; trusted-cache proposal lines 3, 33, 41–42 |
| Route availability | **No plugin route exists.** `PluginRuntimeServiceProvider::boot()` registers only the Core `routes/api.php` under the Core API prefix, and skips registration when routes are cached or the Core route name exists. No plugin-defined route loader was found. | `PluginRuntimeServiceProvider.php` lines 149–163; `routes/api.php` |
| Plugin route active without an accepted P-04 gate | **Not possible in the current code.** No code path loads plugin PHP, and no plugin route registrar is invoked by any provider. The gate is absent by design (see route-guard BLOCKED row above), so enabling plugin routes would require the production route guard first. | Section 8 |

## 6. Metadata-only bootstrap and Safe Mode findings

Verified from `MetadataOnlyPluginRuntimeBootstrap::inspect()` and `PluginRuntimeServiceProvider::boot()`:

1. **Metadata only.** Assessment reads the catalog, invalid-package classification, package manifest bytes and content digest, release ID, activation snapshot, and eligibility. It never calls a provider, callback, handler, or plugin job. Verified.
2. **Failure paths keep execution disabled.** `PluginRuntimeBootstrapResult` sets `executionEnabled = false` and `cacheReady = false` in its constructor. `toSafeArray()` emits those values as literal `false`. Verified.
3. **Unavailable cache evidence never becomes READY.** The safe array hard-codes `cache_assessment = evidence_unavailable` and `cache_reason = cache_evidence_provider_unavailable`. The bootstrap never consults the cache verifier. Verified.
4. **Safe Mode takes precedence.** `inspect()` evaluates `MASTER_CORE_PLUGIN_SAFE_MODE` first. `'1'` returns `safe_mode_enabled`, and any value other than `'0'` or `'1'` (including unset) returns `safe_mode_setting_unavailable`. Both return before catalog or snapshot access. Verified.
5. **Status vocabulary.** `metadata_verified` is the best case. The reason code `execution_disabled_by_policy` accompanies it, and the cache fields are not ready. The status is not labelled "ready", so overstatement risk is low. Observation: `RuntimeStatusCommand` returns exit `FAILURE` for every status except `no_plugins`, including `metadata_verified`. This is conservative, not a defect.
6. **Core availability.** `boot()` wraps `inspect()` in a `try` and registers a fixed `runtime_bootstrap_unavailable` result on any throwable. Core routes and console remain available. The feature test `test_current_core_http_routes_remain_available_without_runtime_database_configuration` covers this, and the test is defined but not executed in this audit.
7. **Sensitive data.** Reason codes are fixed strings. Eligibility reason codes come from typed eligibility results. The status command prints only `toSafeArray()`. No exception message reaches the output. Verified.

## 7. Negative-security test coverage matrix

Classification key: **A** = SAFE ISOLATED UNIT TEST; **B** = REQUIRES SEPARATE TEST AUTHORIZATION (Laravel application boot, memory SQLite); **C** = REQUIRES TRUST/RELEASE MATERIAL; **D** = REQUIRES HOSTED CI; **E** = REQUIRES INSTALLED PACKAGE; **F** = NOT SAFE TO EXECUTE (runs Composer or child processes that write fixtures).

"Historically executed" refers to counts stated in existing reports. None of these tests was executed in this audit.

| Case | Existing test(s) and exact assertions | Level | Historical execution | Missing negative case | Side effects in fixtures | Classification |
|---|---|---|---|---|---|---|
| Missing release inventory | `test_missing_manifest_is_rejected_in_required_mode`, `test_missing_protected_file_is_rejected`, `test_manifest_omitting_an_existing_required_php_artifact_fails_inventory` (assert failure codes) | Unit | Readiness report: "PHPUnit passed 45 tests / 515 assertions / 2 skipped" at an earlier milestone; current 92-test file not re-run | None material | Temp release root; no Composer | A (fixture-only) |
| Invalid release signature | `test_invalid_signature_is_rejected`, `test_required_mode_never_falls_back_after_signature_failure`, `test_tampered_protected_file_is_rejected` | Unit | As above | None material | Temp; requires generated signing fixture key (test material, generated in-process) | A, with note that fixtures use a test key only |
| Release identity mismatch | `test_manifest_release_identity_mismatch_is_rejected`, `test_active_release_pointer_must_match_process_identity`, `test_active_release_pointer_must_match_executing_release_root` | Unit | As above | None | Temp | A |
| Invalid or stale inventory | `test_unlisted_php_artifact_is_rejected_as_unexpected_executable`, `test_duplicate_manifest_paths_are_rejected`, `test_unsupported_release_file_type_fails_inventory_closed`, `test_candidate_junction_is_rejected_without_traversing_outside_the_release_root` | Unit | As above | Windows junction handling asserted only when the platform permits | Temp | A |
| Unknown provider metadata | `PluginProviderMetadataGuardTest`: `test_malformed_plugin_metadata_is_excluded_from_laravel_discovery`, `test_plugin_name_with_non_plugin_type_is_still_excluded_from_laravel_discovery`, `test_sentinel_plugin_provider_is_not_instantiated_during_package_discovery` | Unit | Not stated | **Missing:** a non-prefixed, non-typed package with `extra.laravel.providers` (see Section 4) | Temp `vendor/composer/installed.json`; writes `packages.php` in temp | A |
| Untagged provider metadata | `test_stale_ordinary_package_entry_is_removed_without_plugin_rejection` (asserts ordinary providers are retained) | Unit | Not stated | **Missing:** a negative test that asserts ordinary packages with providers are, or are not, admitted. The current test asserts retention, which is designed behavior but not a fail-closed rule. | Temp | A |
| Plugin PHP in signed release graph | `test_signed_plugin_classmap_entry_is_rejected_before_loader_execution`, `test_signed_plugin_eager_autoload_file_is_rejected_before_require`, `test_signed_plugin_psr4_mapping_is_rejected_from_composer_graph`, `test_signed_reserved_plugin_package_is_rejected_from_composer_graph`, `test_nested_composer_plugin_package_and_plugin_class_metadata_are_rejected` | Unit | Not stated | **Missing:** non-conforming identifiers (type library, non-prefixed name, non-"plugins" namespace) with `extra.laravel.providers` | Temp; signed fixture | A/C (signing fixture) |
| Stale route artifact | `test_tampered_bootstrap_route_cache_is_rejected_before_cache_consumption` (release gate); `test_actual_laravel_route_cache_generation_cannot_reactivate_a_stale_untagged_route` (Feature) | Unit and Feature | Not stated | **Missing:** a production dispatch-time guard test (none exists; the test exercises the prototype registry) | Feature test uses `Tests\TestCase` (Laravel boot) | B |
| Untagged route artifact | `test_laravel_compiled_route_cache_does_not_preserve_the_in_memory_ownership_proof`, `test_actual_laravel_boot_ignores_malformed_route_cache_and_registers_fresh_core_route` | Feature | Not stated | Same gap as above | Laravel boot | B |
| Route/config mismatch | `test_tampered_bootstrap_config_cache_is_rejected_before_cache_consumption` (release gate); `test_artifact_digest_or_package_manifest_mismatch_invalidates`, `test_mismatched_cache_digest_fails_closed` (verifier) | Unit, Laravel-based verifier test | Not stated | None material for the verifier | Verifier test uses `Tests\TestCase` | A for release gate; B for verifier test |
| Cache evidence unavailable | `test_invalid_or_missing_trust_evidence_blocks_cache_readiness`, `test_incomplete_inventory_blocks_cache_readiness` (verifier) | Unit (Laravel base) | Not stated | **Missing:** an end-to-end test that bootstrap reports `evidence_unavailable` (covered only by source) | Laravel base | B |
| Invalid cache digest | `test_mismatched_cache_digest_fails_closed`; `test_package_manifest_or_content_digest_mismatch_invalidates` | Unit (Laravel base) | Not stated | None material | Laravel base | B |
| Generation mismatch | `test_generation_mismatch_only_returns_a_safe_invalidation_plan` | Unit (Laravel base) | Not stated | None material | Laravel base; pure verifier | B |
| Safe Mode precedence | `test_safe_mode_prevents_catalog_snapshot_and_eligibility_access`, `test_missing_safe_mode_setting_fails_closed_for_plugin_runtime`; `RuntimeStatusCommandTest::test_safe_mode_and_unavailable_setting_return_stable_fail_closed_status` | Unit (Laravel base) | Not stated | None material | Laravel base; fake catalog | B |
| Core availability under failure | `test_current_core_http_routes_remain_available_without_runtime_database_configuration`; `test_runtime_status_dependency_failure_returns_complete_fail_closed_status`; `test_runtime_snapshot_outage_fails_closed_without_plugin_execution` | Feature and Unit | Not stated | None material | Laravel base; in-memory SQLite | B |
| Plugin execution disabled in every failure case | `test_active_identity_requires_eligibility_and_still_never_enables_execution`; `test_unexpected_snapshot_failure_does_not_leak_or_poison_later_metadata_assessment`; structural `executionEnabled=false` | Unit | Not stated | Explicit assertion over every status enum value (not found) | Laravel base | B |
| Symlink escape (release and package) | `test_symlink_artifact_is_rejected_when_platform_allows_fixture_creation`, `test_trust_set_symlink_is_rejected_when_platform_allows_fixture_creation`, `test_active_release_pointer_symlink_is_rejected_when_platform_allows_fixture_creation`; `PluginManifestValidatorTest::test_symlinked_package_resource_is_rejected_when_supported` | Unit | Windows fixture skips recorded in Part 17.1 report | On Windows these are skipped without `PLUGIN_RUNTIME_REQUIRE_SYMLINK_TESTS` | Temp | A (Linux evidence required; hosted only) |
| Composer-installed guard behavior | `ProviderGuardComposerInstallationTest::test_real_composer_install_and_application_bootstrap_use_the_authoritative_guard` | Feature | Not stated | Installed-runtime proof | **Runs Composer** and rewrites fixture vendor | **F** |
| Child-process guard behavior | `PluginProviderMetadataGuardTest::test_direct_package_discover_bootstrap_fixture_runs_guard_before_command`, `test_concurrent_refreshes_do_not_leave_a_partial_manifest_on_this_environment` | Unit with child processes | Not stated | Concurrency evidence is environment-limited | Spawns PHP child processes; writes fixture artifacts | F (requires separate authorization and isolated temp root) |

## 8. Hosted CI coverage analysis

**`.github/workflows/phase17-p04-security.yml`** (not triggered):

- Runs `phpunit --no-configuration tests/Unit/ReleaseIntegrityVerifierTest.php` on `ubuntu-24.04` and `windows-2022`, with PHP 8.4.27 and PHPUnit 11.5.57. It is the only P-04 security job.
- Triggers only on changes to `bootstrap/release_integrity.php`, `public/index.php`, `artisan`, `tests/Unit/ReleaseIntegrityVerifierTest.php`, or the workflow file. It does **not** trigger on `bootstrap/app.php`, `PluginProviderMetadataGuard.php`, the Bootstrap source directory, or the Runtime routing and cache code.
- Does not set `PLUGIN_RUNTIME_REQUIRE_SYMLINK_TESTS`, so Windows symlink cases skip silently.
- Does not run the guard, metadata-only bootstrap, cache verifier, route-boundary, or status-command tests.
- Uploads a sanitized JUnit result with `if-no-files-found: warn`, so a missing result does not fail the job.
- Requires no secrets. Runs no child processes by design, though the release test file creates temp fixtures.

**`.github/workflows/plugin-runtime-symlink-security.yml`** (not triggered):

- Runs `composer install --no-scripts --no-plugins` on Ubuntu 24.04, then two symlink tests from `PluginManifestValidatorTest` and `PluginProviderMetadataGuardTest` with `PLUGIN_RUNTIME_REQUIRE_SYMLINK_TESTS=true`. This is the only hosted job that requires symlink creation to succeed.
- Triggers on changes to the root `composer.json`/`composer.lock` or any file under `packages/core/plugin-runtime/**`. It does not trigger on `bootstrap/app.php`.
- Uses Composer. This is hosted-only and was not run here.

**Other workflows:** `plugin-runtime-mysql-integration.yml` is manual dispatch, uses a `mysql:8.4.13` service, and runs `phpunit.mysql.xml`. That configuration contains only the retired snapshot suite, which fails closed by design. It is out of P-04 scope but would produce errors if dispatched.

**Coverage verdict for hosted CI:** the workflow definitions cover release-gate fixtures on two operating systems and Linux symlink escapes. They do **not** cover the provider guard's bootstrap wiring, metadata-only bootstrap, cache verifier, route ownership, or Safe Mode tests. The path filters can leave `bootstrap/app.php` changes unexercised. Current workflow definitions do not cover the frozen acceptance requirements in full.

## 9. Exact P-04 blockers

From the acceptance matrix, the readiness report, and this audit:

1. **Production route guard absent.** Acceptance matrix row "Production route guard" is BLOCKED. `CoreRouteRegistrar` and `PluginRouteOwnershipRegistry` have no container binding and no dispatch-time consumer.
2. **Stale or untagged cached plugin route rejection in production.** Row BLOCKED. The prototype reproduced the bypass; no production enforcement exists.
3. **Production cache evidence provider absent.** The trusted-cache proposal is an approved direction; implementation is not authorized. `cache_assessment` is hard-coded `evidence_unavailable`.
4. **Authenticated cache evidence absent.** `RuntimeCacheConsistencyVerifier` checks consistency only.
5. **Production activation snapshot and lifecycle persistence.** Part 17.2 persistence is PAUSED, and MySQL integration is DEFERRED.
6. **Production trust material.** The production Trust Set is not present in this audit's scope; publisher trust is "unavailable" in the bootstrap status.
7. **Provider classification scope (contract gap).** Non-conforming Composer packages with provider metadata are not classified as plugins. This is a limitation to be decided by the owner (Section 10).
8. **Hosted P-04 coverage.** Path filters and job scope leave guard, cache, and route tests outside hosted evidence.
9. **Installed-package parity.** Not established (Part 17.1 report).
10. **Independent owner/security review** required by the acceptance matrix row "P-04 full security acceptance".

## 10. Independent safe work that can proceed

Metadata-only work that does not need database, Composer, signing, or hosted CI:

- **Owner decision on provider classification:** record whether ordinary Composer packages may carry `extra.laravel.providers`. This is a policy decision and needs no code change first.
- **Source-level negative tests** (test-only, isolated temp fixtures, PHPUnit, no Laravel boot) for: a non-prefixed, untyped package with providers; and a route-ownership registrar used outside the container. These require a separate authorization to execute.
- **Hosted workflow path-filter review** (proposal only): add `bootstrap/app.php`, the Bootstrap source directory, and the Routing/Cache source directories to the trigger paths. No workflow file change in this audit.
- **Windows symlink evidence:** record that Windows symlink cases skip, and plan a Linux-hosted run of the existing symlink tests. Hosted execution requires separate authorization.
- **Documentation of the direct-bootstrap bypass** for e2e and test scripts, so operators know production artifacts exclude them.

## 11. Work requiring separate authorization

- Executing any Laravel-based metadata-only test (Section 7, class B). Requires test authorization naming an isolated memory SQLite fixture.
- Executing any test that runs Composer, spawns child PHP processes, or rewrites vendor fixtures (class F).
- Running signed-release fixture tests that generate signing keys, even test-only (class C).
- Any hosted workflow trigger (`phase17-p04-security`, `plugin-runtime-symlink-security`).
- Implementing a production route guard, a dispatch-time ownership check, a container binding for the route registry, or a `TrustedRuntimeCacheEvidenceProvider`.
- Changing the provider classification rule or the production Composer policy.
- Generating, publishing, clearing or rebuilding any cache artifact, or building a production release.
- Any Trust Set, signing key, or release pointer change.
- Enabling plugin routes or plugin activation. Both remain prohibited by P-04 NO-GO.

## 12. Operational safety declaration

- No test was run. No PHPUnit, Composer, Vendor operation, database connection, SQL, DDL, DML or migration. No signing key was generated, imported or read. No Trust Set, release pointer, deployment configuration, cache, or release was modified or built.
- No hosted CI workflow was triggered. The two P-04 workflows and the MySQL workflow were read only.
- No file, directory, fixture, or process was deleted. No Git mutation occurred. Existing workspace modifications and untracked files were preserved.
- `.env` was consulted for key names only. Environment variables were checked for presence only. No passwords, tokens, or secret values were printed.
- No plugin was installed, activated, or executed.
- The only file created is this report.

Preserved status:

- Part 17.0: bounded PASS.
- Part 17.1: PASS WITH LIMITATIONS.
- Part 17.2 MySQL integration: DEFERRED.
- Part 17.2 persistence and audit acceptance: PAUSED.
- Part 17.3 trusted-cache acceptance: OPEN.
- P-04: NO-GO. This audit does not accept P-04.
- Plugin activation: DISABLED.
- Plugin execution: DISABLED.

## 13. Recommended next single task

**Owner decision on Composer provider metadata policy:** decide whether non-plugin Composer packages may declare `extra.laravel.providers` in a production release. The decision determines whether the release Composer policy must add a reviewed allowlist for provider-bearing packages. Do not start implementation or test execution until the decision is recorded.
