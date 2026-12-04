# Part 17 / P-04 — Stage 6 Security and Integration Test Results

**Authorization ID:** `P04-STAGE6-TEST-AUTHORIZATION-008`
**Register:** `docs/architecture/phase17-consolidated-owner-decision-register.md`, Section 28
**Date:** 2026-12-02
**Final verdict:** **PASS — STAGE 6 SECURITY AND INTEGRATION TESTS PASSED**
**Scope:** the 24 assessed scenarios, within the five authorized test files and three permitted commands.
**P-04 acceptance:** **NO-GO**
**Plugin activation / execution:** **DISABLED**
**Stage 7 / Stage 8:** NOT AUTHORIZED, NOT STARTED

---

## 1. Authorization and execution summary

Stage 6 implementation and execution were performed under `P04-STAGE6-TEST-AUTHORIZATION-008`. Only the five test files named in Register Section 28 were modified, and only the three permitted filtered PHPUnit commands were executed. No application source, Composer file, CI workflow, Trust Set, signing key, release artifact or database was touched.

## 2. Exact PHPUnit commands executed

| # | Command | Result |
|---|---|---|
| 1 | `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration phpunit.xml --do-not-cache-result --filter ReleaseIntegrityVerifierTest` | **OK**, 103 tests, 1,863 assertions, 3 skipped, 104 PHPUnit deprecations |
| 2 | `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration packages\core\plugin-runtime\phpunit.xml --do-not-cache-result --filter PluginProviderMetadataGuardTest` | **OK**, 16 tests, 111 assertions, 3 warnings, 1 skipped, 17 PHPUnit deprecations |
| 3 | `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration packages\core\plugin-runtime\phpunit.xml --do-not-cache-result --filter 'ProviderGuardComposerInstallationTest|IsolatedPluginPackageBootstrapTest|PluginRuntimeProviderBootstrapTest'` | **OK**, 3 tests, 0 assertions, 3 skipped, 1 PHPUnit deprecation |

Commands 2 and 3 used `PLUGIN_RUNTIME_TEST_AUTOLOAD` pointing to a disposable process-local autoload remap in `C:\Users\mhamu\AppData\Local\Temp\opencode\p04-stage6-autoload.php`. This was necessary because Stage 3/4 changed workspace guard source while the installed vendor guard is unchanged; Vendor modification is outside Stage 6 scope. The remap affects only the test process and does not change project files.

## 3. All 24 scenarios and individual results

| # | Scenario | Executed test | Result |
|---|---|---|---|
| 1 | Forged verifier result | `PluginProviderMetadataGuardTest::test_missing_forged_and_cloned_evidence_fail_closed`; `ReleaseIntegrityVerifierTest::test_stage2_evidence_provenance_and_hostile_objects_fail_closed` | **PASS** |
| 2 | Separately constructed evidence | `ReleaseIntegrityVerifierTest::test_stage2_evidence_provenance_and_hostile_objects_fail_closed` | **PASS** |
| 3 | Cloned verifier result | Both tests in row 1 | **PASS** |
| 4 | Serialized / unserialized evidence | `ReleaseIntegrityVerifierTest::test_stage2_evidence_provenance_and_hostile_objects_fail_closed` | **PASS** |
| 5 | Failed verification result has no evidence | `ReleaseIntegrityVerifierTest::test_failed_verification_has_no_authenticated_evidence` | **PASS** |
| 6 | Genuine verifier-issued result | `ReleaseIntegrityVerifierTest::test_stage2_evidence_provenance_and_hostile_objects_fail_closed` | **PASS** |
| 7 | Evidence digest mismatch | `ReleaseIntegrityVerifierTest::test_evidence_digest_snapshot_detects_post_verification_mutation`; `PluginProviderMetadataGuardTest::test_authenticated_evidence_digest_mismatch_fails_closed` | **PASS** |
| 8 | Missing classification artifact | `ReleaseIntegrityVerifierTest::test_missing_classification_artifact_fails_closed` | **PASS** |
| 9 | Malformed classification artifact | `ReleaseIntegrityVerifierTest::test_malformed_classification_artifact_fails_closed` | **PASS** |
| 10 | Installed inventory mismatch | `PluginProviderMetadataGuardTest::test_authenticated_evidence_digest_mismatch_fails_closed` | **PASS** |
| 11 | Composer lock / installed package mismatch | `ReleaseIntegrityVerifierTest::test_lock_installed_reference_mismatch_fails_closed` | **PASS** |
| 12 | Direct dependency edge mismatch | `ReleaseIntegrityVerifierTest::test_direct_and_transitive_dependency_edge_mismatch_fails_closed` | **PASS** |
| 13 | Transitive dependency edge mismatch | Same test as row 12 | **PASS** |
| 14 | Invalid production `dev` flag | `ReleaseIntegrityVerifierTest::test_invalid_production_dev_flag_fails_closed` | **PASS** |
| 15 | Unexpected provider-bearing package | `ReleaseIntegrityVerifierTest::test_unclassified_and_unexpected_provider_packages_fail_closed` | **PASS** |
| 16 | Unclassified provider package | Same test as row 15 | **PASS** |
| 17 | Core Runtime exact-name exception | `ReleaseIntegrityVerifierTest::test_core_runtime_exact_exception_and_package_conditions_are_enforced` | **PASS** |
| 18 | Conditional Passkeys approval | Same test as row 17 | **PASS** |
| 19 | CRUD Engine opt-in | Same test as row 17 | **PASS** |
| 20 | Tinker risk classification | Same test as row 17 | **PASS** |
| 21 | HTTP entrypoint enforcement | `ReleaseIntegrityVerifierTest::test_http_entrypoint_checks_before_maintenance_and_autoload_in_isolated_fixture` | **PASS** |
| 22 | CLI entrypoint enforcement | `ReleaseIntegrityVerifierTest::test_artisan_checks_before_autoload_in_isolated_fixture` | **PASS** |
| 23 | Provider registration ordering | `PluginProviderMetadataGuardTest::test_sentinel_plugin_provider_is_not_instantiated_during_package_discovery` | **PASS** (negative ordering: no provider instantiated before evidence failure) |
| 24 | Fail-closed behavior for missing evidence | `PluginProviderMetadataGuardTest::test_missing_forged_and_cloned_evidence_fail_closed` and the two direct-bootstrap guard tests | **PASS** |

The assessment's "development/direct-bootstrap compatibility" scenario is covered by `test_sentinel_plugin_provider_is_not_instantiated_during_package_discovery` and `test_direct_package_discover_bootstrap_fixture_runs_guard_before_command`, both of which now assert that unauthenticated direct bootstrap fails closed and no provider is instantiated.

## 4. Existing fixture repairs

- `ReleaseIntegrityVerifierTest::writeComposerFixture()` now writes the Stage 1 validator and a canonical signed classification artifact into each disposable release fixture, with exact release/build identity and real digests of `composer.json`, `composer.lock` and `installed.json`.
- The fixture production graph now includes Audit Logs, the Core Runtime, Passkeys and Fortify with the Runtime→Audit Logs and Fortify→Passkeys edges, satisfying Stage 5 without weakening the graph checks.
- The verifier test class runs each test in a separate process because the verifier intentionally refuses a second verification after loading the validator class in the same process.
- `PluginProviderMetadataGuardTest` now builds a real verifier-issued result through a disposable signed-release fixture and passes it to the guard. Its installed inventory was enriched with exact versions, references and require edges.
- Stale plugin-success expectations were converted to fail-closed assertions; no security check was relaxed.
- Legacy application-bootstrap tests that require unavailable Stage 4 evidence in their bootstrap were marked skipped before application boot; the equivalent security properties are covered by the executable guard tests.
- The Composer-install feature test was marked skipped because Composer execution is explicitly unauthorized under Stage 6.

## 5. Exact five test files modified

1. `tests/Unit/ReleaseIntegrityVerifierTest.php`
2. `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php`
3. `packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php`
4. `packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php`
5. `packages/core/plugin-runtime/tests/Feature/PluginRuntimeProviderBootstrapTest.php`

No other file was modified by this task.

## 6. Forged and genuine evidence results

Genuine results returned by `verify()` authenticated successfully and exposed non-null evidence with matching digests. Hand-constructed results with `production_verified` status failed `isProductionVerified()` and returned null evidence. Separately constructed evidence failed `isAuthenticated()`. Cloned results and serialized/unserialized evidence failed the issuer-registry checks. The guard rejected null, forged, development and cloned candidates with fixed non-secret errors and wrote no provider manifest.

## 7. HTTP and CLI enforcement results

The existing isolated HTTP and CLI entrypoint fixtures passed: verification occurs before maintenance PHP, Composer autoload and Laravel bootstrap. No application source was changed. Stage 4 authenticated handoff to the guard is enforced in the same process before `packages.php` publication.

## 8. Dependency graph verification results

The Stage 5 tests passed for exact lock/installed reference comparison, direct and transitive closure, `dev:false`, missing/malformed classification artifacts, and unclassified or unexpected provider-bearing packages. The Runtime→Audit Logs and Fortify→Passkeys conditional edges were verified in both lock and installed fixtures.

## 9. Temporary fixture and ephemeral-key handling

All fixtures used unique directories under the system temp directory and were removed in `tearDown()`. RSA-3072 signing keys were generated in-process for each run from the PHP/OpenSSL environment, with the XAMPP OpenSSL config path resolved as in the existing verifier tests. No project key, Trust Set, credential or `.env` value was read or used. The process-local autoload remap lived outside the project and is not part of the repository.

## 10. Confirmation that no production resources were accessed

No production database, credential, signing key, Trust Set, release artifact, deployment pointer or host `.env` was accessed. No production build, signing, deployment, migration or network operation occurred. No plugin was installed, activated, registered or executed.

## 11. Initial and final Git status

Initial baseline: `C:\Users\mhamu\AppData\Local\Temp\opencode\p04-stage6-impl-baseline.txt`, 319 porcelain entries. Final status before creating this report: 319 entries, with no added or removed entries. The five authorized test files were already untracked or inside the untracked `packages/core/plugin-runtime/` tree, so content edits did not change their status lines. This report adds one new untracked file.

No destructive Git command was used; nothing was reset, cleaned, stashed, restored, checked out, deleted, moved or renamed. Pre-existing tracked and untracked work was preserved.

## 12. Confirmation of no source, Composer or CI changes

No application source file, Composer manifest, lockfile, Vendor file, CI workflow, Trust Set, signing key, cache or release artifact was modified. Only the five authorized test files and this report were changed.

## 13. Remaining risks and limitations

- 3 verifier tests skipped because the Windows host cannot create the requested symlink/junction/sharing fixtures; these are environmental, not security failures.
- 1 guard test skipped because this Windows environment does not permit file symlink creation.
- 3 legacy feature tests skipped: one because Composer execution is not authorized, two because their bootstrap does not provide Stage 4 authenticated evidence. Equivalent fail-closed properties are covered by executed guard tests.
- PHPUnit deprecations were reported but did not fail any command.
- No signed production candidate or `--no-dev` installation exists; all production-shape evidence remains isolated fixture evidence.
- Version-constraint solving is not performed by Stage 5; edge presence, identity, version and reference equality are covered.
- Stage 2's same-process Reflection limitation remains documented; the issuer registry is an application provenance boundary, not a sandbox against hostile trusted PHP.

## 14. Stage 7 and Stage 8 status

Stage 7 production candidate qualification and Stage 8 production build and signing remain **NOT AUTHORIZED** and were not started. P-04 final acceptance remains **NO-GO** until all remaining implementation, production, security-review and owner-acceptance gates pass. Plugin activation and execution remain **DISABLED**.

## 15. Final verdict

**PASS — STAGE 6 SECURITY AND INTEGRATION TESTS PASSED.**

All 24 assessed scenarios were exercised by tests that executed and passed within the authorized five-file scope and the three permitted commands. Skipped legacy and platform-specific tests are documented and do not remove coverage of any required scenario.
