# Part 17 / P-04 — Stage 6 Test Authorization and Coverage Assessment

**Task:** P04 Stage 6 read-only test inventory and owner approval proposal
**Date:** 2026-12-02
**Mode:** Read-only inspection and documentation only
**Implementation / test execution authorization:** NOT GRANTED
**P-04 acceptance:** NO-GO
**Plugin activation / execution:** DISABLED
**Final verdict:** **PASS — STAGE 6 TEST PLAN READY FOR OWNER REVIEW**

---

## 1. Current authorization status

Owner Decision Register Section 26 approves Stages 0–5 source work only. Section 26 explicitly records **Stage 6 — Security Regression Tests: NOT AUTHORIZED**. Stage 7 production candidate qualification and Stage 8 production build/signing are also not authorized.

This task does not execute any test or authorize any test execution. It prepares the coverage matrix and an owner approval proposal only.

The current P-04 implementation reports claim source-level completion for Stages 1–5. No runtime, signed-candidate or production evidence exists. Stage 6 test execution must remain a separate, explicit owner decision.

## 2. Existing tests inspected

| File | Methods | Relevance |
|---|---|---|
| `tests/Unit/ReleaseIntegrityVerifierTest.php` | 92 | Signed manifest, Trust Set, inventory, Composer graph, entrypoint ordering, development-mode behavior. |
| `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` | 14 | Guard identity, plugin exclusion, package manifest write and sentinel behavior. |
| `packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php` | 1 | Invalid isolated package does not block Core bootstrap. |
| `packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php` | 1 | Real Composer install and application bootstrap use authoritative guard. |
| `packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php` | 8 | Route ownership and execution-stays-disabled boundary. |
| `packages/core/plugin-runtime/tests/Feature/PluginRuntimeProviderBootstrapTest.php` | 1 | Lazy services and fail-closed bootstrap result. |
| `packages/core/plugin-runtime/tests/Unit/MetadataOnlyPluginRuntimeBootstrapTest.php` | 15 | Metadata-only runtime, evidence-required operations, no execution. |

Configurations inspected:

- `phpunit.xml` — root Unit and Feature suites; `APP_ENV=testing`, SQLite in-memory.
- `packages/core/plugin-runtime/phpunit.xml` — Plugin Runtime Unit/Feature suites.
- `.github/workflows/phase17-p04-security.yml` — isolated PHP 8.4.27 / PHPUnit 11.5.57 run of `tests/Unit/ReleaseIntegrityVerifierTest.php`, Linux and Windows.

## 3. Critical staleness finding

**VERIFIED by source inspection:** `ReleaseIntegrityVerifierTest::writeComposerFixture()` (lines 1070–1090) creates a release fixture with no `bootstrap/core-dependency-classification.json` and no `bootstrap/core_dependency_classification_validator.php`. Stage 2 added both to `REQUIRED_ARTIFACTS`. Therefore the existing "valid production manifest" fixtures no longer represent a valid Stage 2–5 release.

**VERIFIED:** `PluginProviderMetadataGuardTest` calls `validateAndRefresh($manifest)` with no verifier result (lines 65, 78, 90, 100, 138, 149, 160, 169, 197, 215). Stage 4 now requires an authenticated result and fails closed when it is absent. These tests are pre-Stage-4 fixtures and cannot prove current behavior.

**VERIFIED:** no inspected test mentions `verifiedEvidence()`, `isAuthenticated()`, `MasterCoreVerifiedReleaseEvidence`, `MasterCoreReleaseIntegrityResult` construction attacks, `MasterCorePackageClassification`, Stage 5 reference checks, closure fixtures, Passkeys condition, CRUD opt-in or Tinker risk.

Existing names are evidence that a scenario was once intended, not that it currently passes or covers the Stage 1–5 contract.

## 4. Test coverage matrix

Legend: **NONE** = no matching test found; **PARTIAL** = related pre-Stage-6 test exists but is stale or narrower; **STALE** = fixture is known to contradict Stage 2–4 requirements.

| # | Scenario / security requirement | Relevant source | Existing coverage | Missing coverage | Proposed fixture / strategy | Expected result | Isolated disposable env? |
|---|---|---|---|---|---|---|---|
| 1 | Forged verifier result must not establish production verification | `MasterCoreReleaseIntegrityResult`, `isIssuedProductionResult()`; Stage 4 guard `authenticateResult()` | NONE. Existing tests only use `verify()` output. | Construct-by-hand result passed to guard; status string spoof. | Extend `PluginProviderMetadataGuardTest` with public-constructed result fixture and call guard. | Fail `production_verification_required` / `evidence_unauthenticated`; no cache write. | Yes |
| 2 | Separately constructed evidence must be rejected | `MasterCoreVerifiedReleaseEvidence::isAuthenticated()`, Stage 2 issuer registry | NONE | Independent evidence object and field-substituted copy. | Verifier unit test constructing evidence directly; guard test with hand-made result+evidence. | `isAuthenticated()` false; guard fails before write. | Yes |
| 3 | Cloned verifier result must be rejected | Stage 2 `WeakMap` issuer registry | NONE (`clone` only appears for Trust Set keys, line 484) | `clone $result` and guard consumption. | Clone genuine issued result in fixture; pass clone to guard. | `isProductionVerified()` false; fail closed. | Yes |
| 4 | Serialized/unserialized evidence must be rejected | Stage 2 issuer registry | NONE | `serialize`/`unserialize` round-trip of evidence and result. | Serialize genuine evidence, unserialize into new fixture, call guard. | New object identity is unregistered; fail closed. | Yes |
| 5 | Failed verification result has no trusted evidence | `verify()` failure paths; `failure()` | PARTIAL: many tests assert failure codes (e.g. lines 98–101, 751) | Assert `verifiedEvidence() === null` and `isProductionVerified() === false` for each failed branch. | Extend existing negative verifier tests with evidence assertions. | No evidence, no issuance. | Yes |
| 6 | Genuine verifier-issued result succeeds with evidence | `verify()`, `issueProductionResult()` | STALE: lines 96–102, 153–154, 986, 1248 use old fixture | Signed fixture with classification artifact, validator, no-dev installed graph, Stage 5 references/closure. | Build complete Stage 1–5 fixture and assert evidence fields and issuer identity. | `production_verified`, `release_verified`, evidence authenticated and digest fields correct. | Yes |
| 7 | Evidence digest mismatch fails closed | Stage 4 guard digest rechecks | NONE | Change installed/composer/lock/classification bytes after issuance. | Mutate one byte in each protected input after verify; call guard with genuine result. | Fixed `*_digest_mismatch`; no cache write. | Yes |
| 8 | Missing/malformed signed classification artifact fails closed | `REQUIRED_ARTIFACTS`, Stage 1 validator | STALE: fixture has no classification artifact at all | Missing, duplicate keys, unknown fields, wrong schema, wildcard, unauthorized package. | Dedicated classification fixture matrix in verifier tests. | `inventory_incomplete` or specific `classification_*` code. | Yes |
| 9 | Installed inventory mismatch fails closed | Stage 2 classification inventory extraction; Stage 4 guard | PARTIAL: `test_tampered_protected_file_is_rejected` covers generic file tamper | Provider-bearing set mismatch and reference mismatch with authenticated evidence. | Mutate installed provers/reference after signing. | `classification_conflict` / `installed_inventory_digest_mismatch`. | Yes |
| 10 | Lock and installed package mismatch fails closed | Stage 5 `validateProductionDependencyGraph()` | NONE | Name/version/type/reference set mismatch fixtures. | Build signed fixture, alter lock installed pair before verify. | `composer_graph_inconsistent` / `composer_reference_mismatch`. | Yes |
| 11 | Direct dependency edge mismatch fails closed | Stage 5 root `require` closure | NONE | Root requires a package absent from production lock. | Root Composer fixture with missing direct edge. | `composer_closure_invalid`. | Yes |
| 12 | Transitive dependency edge mismatch fails closed | Stage 5 production package `require` closure | NONE | Production package requires unresolved or dev-only package. | Lock fixture with unresolved transitive edge. | `composer_closure_invalid`. | Yes |
| 13 | Invalid production `dev` flag fails closed | Stage 5 `installed.dev === false` | PARTIAL: development-mode tests, not production graph | `dev:true` with signed production fixture; dev package in installed set. | Flip `dev` in installed fixture after signing. | `development_package_in_production`; no evidence issued. | Yes |
| 14 | Unexpected provider-bearing package rejected | Stage 1 validator, Stage 2 classification, Stage 4 guard | PARTIAL: `test_stale_plugin_provider_entry_is_refreshed_before_provider_registration` (stale fixture) | Installed provider package absent from classification. | Add provider-bearing package not in classification map. | `classification_missing_package`; no cache write. | Yes |
| 15 | Unclassified provider package rejected | Stage 3 canonical API, Stage 4 guard | NONE | Ordinary package with undeclared provider. | Installed ordinary package with `extra.laravel.providers`, no classification entry. | `classification_missing_package`. | Yes |
| 16 | Core Runtime exact-name exception preserved | `MasterCorePackageClassification::identity()`, Stage 1 `POLICY` | PARTIAL: `test_core_and_runtime_providers_remain_discoverable` (stale) | Exact Runtime identity accepted; lookalike and broadened prefix cases rejected. | Golden vectors for exact name, `vendor/master-core-plugin-*`, case variants and type disagreement. | Exact Runtime = core exception only; lookalikes plugin or invalid. | Yes |
| 17 | Conditional Passkeys approval enforced | Stage 1 Passkeys policy; Stage 5 Fortify→Passkeys edge | NONE | Passkeys without Fortify; Fortify edge removed; feature activation attempted. | Fixtures with/without Fortify edge and classification entry. | Missing edge/condition fails `classification_condition_unmet` or `composer_conditional_dependency_missing`; no activation. | Yes |
| 18 | CRUD Engine opt-in restriction preserved | Stage 1 `crud_opt_in`; Stage 3 decision mapping | NONE | CRUD entry outside approved opt-in profile; profile-specific inclusion. | Fixture with CRUD Engine classified but excluded/included by profile. | Policy and profile mismatch fail closed; opt-in retained. | Yes |
| 19 | Tinker risk classification preserved | Stage 1 `developer_console_risk`; Stage 5 production inclusion | NONE | Tinker present in production classification set and absent under `--no-dev`. | Production-profile fixture with and without Tinker. | Present only when in approved production set; risk label preserved; no console execution. | Yes |
| 20 | HTTP entrypoint enforcement | `public/index.php`, `bootstrap/app.php`, guard | PARTIAL: `test_http_entrypoint_checks_before_maintenance_and_autoload_in_isolated_fixture` (line 720) | Stage 4 global result handoff and missing-result failure. | Isolated HTTP fixture with valid and missing result; assert no provider registration. | 503 or fail closed before autoload/registration when evidence absent. | Yes |
| 21 | CLI entrypoint enforcement | `artisan`, `bootstrap/app.php`, guard | PARTIAL: `test_artisan_checks_before_autoload_in_isolated_fixture` (line 734) | Same Stage 4 handoff for CLI. | Isolated CLI fixture; assert exit 78 and no provider registration. | Fail closed before autoload/registration. | Yes |
| 22 | Provider registration ordering | `bootstrap/app.php` line 44, guard, `RegisterProviders` | PARTIAL: `test_sentinel_plugin_provider_is_not_instantiated_during_package_discovery` (stale) | Assert guard runs before `registerConfiguredProviders()` on HTTP and CLI. | Sentinel provider fixture plus order probe in isolated app fixture. | No sentinel instantiation; evidence checked first. | Yes |
| 23 | Development / direct-bootstrap compatibility | Stage 4 guard fail-closed, direct bootstrap | PARTIAL: `ProviderGuardComposerInstallationTest` and direct-package-discover guard test (stale) | Direct bootstrap without result now fails closed; development mode cannot confer trust. | Direct `bootstrap/app.php` fixture without verifier result; development-mode result fixture. | Fail closed; no classification trust from `APP_ENV`. | Yes |
| 24 | Missing evidence fails closed | Stage 4 `authenticateResult()` | NONE | Null result, wrong type, non-production result. | Guard unit fixtures with null, fake object, development result. | `verification_result_unavailable` / `production_verification_required`; no cache write. | Yes |

## 5. Security gaps

1. **Highest priority:** no current test exercises the Stage 2 issuer-registry trust boundary, including forged, constructed, cloned and serialized objects.
2. No current test supplies the actual verifier result to the guard; all guard fixtures call the old one-argument API.
3. Existing signed-release fixtures omit the now-required classification artifact and validator file, so previously passing verifier tests are stale.
4. No test covers Stage 5 closure, reference equality, dev exclusion or conditional edges.
5. No test covers provider-set enforcement against the signed classification map.
6. Existing HTTP/CLI ordering tests check verification before autoload, not the Stage 4 evidence handoff to the guard.
7. CI workflow path filters do not include `bootstrap/app.php`, `bootstrap/core_dependency_classification_validator.php`, the plugin-runtime guard/discovery source, or most existing P-04 test files.

## 6. Proposed test fixtures

- **Signed release fixture:** complete release tree with manifest, external Trust Set, active pointer, classification artifact, validator source, production-shaped `composer.json`, `composer.lock`, `installed.json`, generated loader/cache artifacts.
- **Ephemeral signing material:** RSA-3072 keys generated inside the disposable fixture; private key never written to project, logged or committed.
- **Production graph fixture:** `installed.dev=false`, exact lock/installed name/version/type/reference parity, resolved direct and transitive edges, production provider-bearing set.
- **Classification fixture:** schema v1, exact 17-package policy map, release/build identity and three digests matching the signed inputs, conditional Passkeys with Fortify edge, CRUD opt-in and Tinker risk labels.
- **Guard evidence fixtures:** genuine issued result; forged constructed result; cloned and serialized result/evidence; dev result; wrong-type value; null.
- **Mutation fixtures:** one-byte changes to installed, lock, manifest and classification bytes after signing.
- **Sentinel provider fixture:** provider class with a detectable side effect to prove no registration before evidence checks.

## 7. Disposable environment requirements

- Unique temporary directory per test, with verified containment under the system temp root; cleanup limited to that directory.
- No connection to XAMPP/MariaDB, MySQL, production DB or network.
- No use of project `.env`, real Trust Sets, real signing keys or deployment pointers.
- No Composer install/update/dump-autoload, no Vendor mutation, no production build, no signing or deployment.
- No plugin installation, activation, registration, loading or execution; sentinel classes are inert markers.
- Fixture PHP execution must be restricted to isolated files that do not bootstrap the real application outside an explicitly authorized fixture.
- Cross-platform fixtures must account for Windows symlink/junction limitations; skips must be recorded, not treated as passes.

## 8. Proposed execution commands

Not executed. Subject to owner approval:

| Purpose | Proposed command |
|---|---|
| Verifier and Stage 1–5 graph tests | `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration phpunit.xml --do-not-cache-result --filter ReleaseIntegrityVerifierTest` |
| Provider Guard tests | `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration packages\core\plugin-runtime\phpunit.xml --do-not-cache-result --filter PluginProviderMetadataGuardTest` |
| Isolated bootstrap / feature fixtures | `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration packages\core\plugin-runtime\phpunit.xml --do-not-cache-result --filter 'ProviderGuardComposerInstallationTest|IsolatedPluginPackageBootstrapTest|PluginRuntimeProviderBootstrapTest'` |
| Workspace source mode for plugin-runtime tests | Set `PLUGIN_RUNTIME_TEST_SOURCE=workspace` for the process only; installed vendor source diverges from workspace. |

CI proposal: extend `.github/workflows/phase17-p04-security.yml` path filters and add a separate isolated job for plugin-runtime guard/bootstrap fixtures. Workflow changes require their own owner authorization.

## 9. Test data and isolation strategy

- Each test builds its own release tree and Trust Set under a random temp directory.
- Fixture manifests are signed in-process with ephemeral keys; no host key material is read.
- Fixture digest bindings are recomputed from the exact bytes written, then independently mutated for negative cases.
- Assertions must cover fixed failure codes, absence of evidence, absence of cache writes and absence of provider instantiation.
- Tests must not write to `bootstrap/cache/`, `vendor/`, `composer.json`, `composer.lock`, `.env` or the real Trust Set directory.
- Test doubles must not substitute for the verifier's issuer registry; forged evidence must be tested as a negative, not accepted.

## 10. Risks and limitations

- Existing tests are stale; a Stage 6 run without fixture updates may fail for reasons unrelated to security behavior.
- No production `--no-dev` candidate exists; all production-shape evidence remains simulated in isolated fixtures.
- Stage 5 implements edge-presence closure, not full Composer constraint solving; Stage 6 can test edge equality and reference parity but not prove resolver correctness.
- PHP Reflection or hostile same-process code remains outside this boundary, as documented in Stage 2.
- Windows symlink/junction tests may skip; skips must be recorded.
- CI currently exercises only one test file and has incomplete path filters.

## 11. Exact files inspected

Decision and report records:

- `docs/architecture/phase17-consolidated-owner-decision-register.md`
- `project-management/decisions/P04-Provider-Metadata-Policy.md`
- `project-management/decisions/P04-Trusted-Core-Dependency-Classification.md`
- `project-management/decisions/P04-Release-Classification-Contract.md`
- `project-management/reports/Part-17-P04-Stage-1-Classification-Artifact-and-Validator-Implementation.md`
- `project-management/reports/Part-17-P04-Stage-1-Closure-Review.md`
- `project-management/reports/Part-17-P04-Stage-2-Trust-Boundary-Remediation.md`
- `project-management/reports/Part-17-P04-Stage-2-Final-Closure-Review.md`
- `project-management/reports/Part-17-P04-Stage-3-Canonical-Package-Classification-Implementation.md`
- `project-management/reports/Part-17-P04-Stage-4-Authenticated-Evidence-Handoff.md`
- `project-management/reports/Part-17-P04-Stage-5-Dependency-Graph-Verification.md`
- `project-management/reports/Part-17-P04-Technical-Architecture-Resolution.md`

Test files and configuration:

- `tests/Unit/ReleaseIntegrityVerifierTest.php`
- `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php`
- `packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php`
- `packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php`
- `packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php`
- `packages/core/plugin-runtime/tests/Feature/PluginRuntimeProviderBootstrapTest.php`
- `packages/core/plugin-runtime/tests/Unit/MetadataOnlyPluginRuntimeBootstrapTest.php`
- `phpunit.xml`, `packages/core/plugin-runtime/phpunit.xml`
- `.github/workflows/phase17-p04-security.yml`

Source files:

- `bootstrap/release_integrity.php`
- `bootstrap/core_dependency_classification_validator.php`
- `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`
- `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php`
- `public/index.php`, `artisan`, `bootstrap/app.php`

## 12. Confirmation of no execution or modification

No PHPUnit, Pest or other test was run. No PHP script was executed. No Composer command, migration, database operation, build, signing or deployment was performed. No plugin was installed, activated or executed.

No application source, existing test file, Composer manifest, lockfile, Trust Set, signing key, cache or release artifact was modified. Only this report was created. A read-only Git baseline was recorded outside the project; no destructive Git command was used, and existing tracked and untracked work was preserved.

## 13. Precise owner approval proposal

The owner should approve a separately scoped Stage 6 task with:

1. **Authority:** test-file creation/modification only for the listed verifier, guard and isolated bootstrap test files; no production source changes without a documented defect decision.
2. **Environment:** disposable temp directories only, ephemeral RSA-3072 test keys, no DB, no network, no host `.env`, no Trust Set or signing key from the project.
3. **Commands:** the exact filtered PHPUnit commands in Section 8, with PHP 8.4.27 / PHPUnit 11.5.57 and `--do-not-cache-result`.
4. **Coverage:** all 24 matrix scenarios, with explicit fixed-code, no-cache-write and no-provider-instantiation assertions.
5. **Stop conditions:** any attempt to write outside the disposable fixture, any real DB/network access, any plugin execution, or any unexplained stale-test failure stops the run and is reported.
6. **Evidence retained:** command output, JUnit XML in a sanitized artifact directory, fixture hashes, skips and exact failure codes.
7. **CI decision:** separately approve workflow path-filter and job changes before any hosted CI change.
8. **Boundary:** Stage 7 production qualification, Stage 8 build/signing, plugin activation/execution and final P-04 acceptance remain outside this approval.

## 14. Final verdict

**PASS — STAGE 6 TEST PLAN READY FOR OWNER REVIEW.**

The test inventory, coverage gaps, fixture strategy and approval proposal are documented from actual source and test inspection. Stage 6 execution remains unauthorized. P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.
