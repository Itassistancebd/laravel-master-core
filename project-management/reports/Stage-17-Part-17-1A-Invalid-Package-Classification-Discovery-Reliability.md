# Stage 17.1A — Invalid Package Classification and Discovery Reliability

**Date:** 2026-11-27  
**Disposition:** **PARTIAL — workspace implementation and regression checks pass; installed Runtime and browser acceptance remain blocked by explicit scope limits**

## Objective and protected boundaries

This change implements Part 17.1A in workspace Runtime source and Plugin Management UI. It does not restart or redesign the Plugin System. The real store `storage/app/master-core-plugin-packages/` remains empty; no package was installed there.

No Composer operation, root Composer/lockfile change, vendor change, migration, persistent/external database access, activation, execution, publisher-trust update, security-gate change, staging, commit, push, cleanup, or deployment occurred. PHP tests used the Plugin Runtime PHPUnit config's isolated SQLite `:memory:` setting; no migration command ran. P-04 remains **NO-GO**; P-05/P-06 remain **PENDING**; P-07 remains limited to its exact accepted matrix.

## Initial state and source identity

The preceding Part 17.1 report found the real package store directory and accurately rendered empty-catalog behavior. Invalid candidates were still fatal to the workspace catalog scan: `IsolatedPluginPackageDiscovery` threw on a package-level `PluginValidationException`, and `ValidatedPluginPackageCatalog` converted any thrown error into a catalog-wide unavailable state. The controller's `invalid` count was `null`.

The installed package was inspected before editing. Current identity is `itassistance-bd/laravel-master-core-plugin-runtime` **0.1.0**, installed at `vendor/itassistance-bd/laravel-master-core-plugin-runtime`; its recorded source reference remains `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`. Workspace source is `packages/core/plugin-runtime/src`.

After implementation, the installed package is intentionally unchanged and differs from workspace source in these affected areas: five existing source files (`Catalog/ValidatedPluginPackageCatalog.php`, `Discovery/IsolatedPluginPackageDiscovery.php`, `Http/Controllers/PluginCatalogController.php`, `Manifest/ManifestErrorCode.php`, and `Manifest/PluginManifestValidator.php`) and three new workspace files (`Contracts/InvalidPluginPackageCatalog.php`, `Data/InvalidPluginPackage.php`, `Data/PluginPackageDiscoveryResult.php`). No installed Runtime acceptance is claimed.

The P-04 Provider Guard SHA-256 remains identical in workspace and installed source: `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`. Root Composer hashes remain `composer.json` `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB` and `composer.lock` `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD`.

Workspace tests explicitly opt in with `PLUGIN_RUNTIME_TEST_SOURCE=workspace`. The test bootstrap verifies the P-04 Guard is loaded from the installed package, checks its hash against workspace, then maps the other Runtime source classes to workspace and asserts the catalog class path. This prevents silent source substitution. The Guard was not changed.

## Classification and discovery behavior

### Successful bounded scan

`discoverWithClassification()` returns validated descriptors and a separate list of invalid package candidates. `ValidatedPluginPackageCatalog` caches both results. The existing strict `discover()` entry point remains strict: it throws when invalid candidates exist; the Core catalog uses the classification-aware method.

Invalid entries use a Core-owned record with only a safe relative package reference (nullable), version (nullable), and allowlisted reason code. No absolute paths, exception text, stack traces, credentials, or package contents are returned. The catalog response now has `data.invalid_packages`; `data.summary.invalid` is an exact integer when classification is available, `0` for a real empty store, and `null` for sources that cannot classify. A global unavailable catalog still returns HTTP 503 and is not represented as an empty or valid catalog.

The per-candidate boundary catches only `PluginValidationException`. It reports that candidate and continues. Unexpected exceptions, invalid host Composer metadata, an inaccessible store root, or discovery bounds exceeded still fail the whole catalog closed. Duplicate plugin identities are all removed from the valid descriptor set and separately reported as `duplicate_plugin_id`; they cannot silently shadow one another.

Existing project reason codes are reused. The newly distinct missing-manifest code is `manifest_missing`. Tests exercise `manifest_json_invalid`, `manifest_missing`, `manifest_schema_unsupported`, `package_identity_mismatch`, `package_path_invalid`, `package_executable_metadata_forbidden`, and `duplicate_plugin_id`; the safe reason-code list is constrained to `ManifestErrorCode::all()`.

### Other classifications remain distinct

- **Valid metadata:** still appears as discovered/validated data-only catalog records.
- **Dependency blocked:** valid descriptors remain present with existing `dependency_status` and the actual dependency issue codes, including missing and incompatible dependency cases.
- **Untrusted:** signature and publisher trust projections are unchanged; signature validity does not establish trust or eligibility.
- **Core API incompatible:** catalog-only validation now retains a structurally valid package whose syntactically valid Core API constraint does not match this Core. The existing response projects `compatibility_status=incompatible`, adds the `core_api_incompatible` installation blocker, and reports `installation_eligible=false`. The installer still calls strict `PluginManifestValidator::validate()` and rejects that package with `api_incompatible`; a regression test verifies no installation inventory or package is published.
- **Unavailable:** remains the fail-closed HTTP 503 state. A missing store is not turned into an empty store.

### Filesystem safety and bounds

The configured Core package-store path is unchanged. Existing canonical root resolution, path normalization, no-symlink directory checks, package-tree symlink rejection, executable-file prohibitions, and manifest validation remain in force. Individual namespace/package/version directory enumeration and file validation are isolated where a safe candidate boundary exists; the store root and host Composer metadata remain global prerequisites.

Discovery remains bounded by existing package/file/byte/depth limits, plus a maximum of 512 entries per scanned directory. Candidate versions and invalid classifications are capped by the existing 256-package bound. A top-level store read failure or exceeded global bound stays unavailable; a bounded per-package content/path failure becomes an invalid candidate. Windows symlink-dependent tests were skipped because this filesystem did not allow link creation. A denied-read ACL scenario was not independently induced on this host.

## UI, API, and test changes

The list API keeps its existing routes, auth, permission middleware, valid package pagination, and plugin response shape. It adds the separately classified invalid entries and truthful count. An API test proves a valid record remains visible beside invalid JSON, and that returned reason data contains no temporary absolute path. Empty responses report `invalid_packages=[]` and invalid count `0`; unavailable test doubles retain `null` classification rather than fabricated zero.

The Vue page now uses the required empty copy **“No plugins have been discovered yet.”** only when the catalog is available, zero valid packages and zero invalid candidates are reported, the search is empty, and status is All. Invalid entries have their own section showing a safe relative package identity when available and the actual Core reason code. If all candidates are invalid, the page says there are no valid plugins and points to those entries. When classification is unavailable it says so; unavailable statistics are not rendered as zero. Existing valid-record rows continue to show dependency, compatibility, trust, and disabled activation information.

Changed paths:

- Runtime source: `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php`, `src/Catalog/ValidatedPluginPackageCatalog.php`, `src/Manifest/PluginManifestValidator.php`, `src/Manifest/ManifestErrorCode.php`, `src/Http/Controllers/PluginCatalogController.php`, and the three new contract/data files listed above.
- UI: `resources/js/admin/plugins/types.ts`, `api.ts`, `PluginManagementPage.vue`, and `PluginManagementPage.test.ts`.
- Tests: `packages/core/plugin-runtime/tests/bootstrap.php` (explicit workspace-source opt-in with Guard identity assertion), `tests/Unit/ValidatedPluginPackageCatalogTest.php`, `tests/Unit/PluginManifestValidatorTest.php`, `tests/Unit/Installation/DataOnlyPluginInstallerTest.php`, `tests/Feature/IsolatedPluginPackageBootstrapTest.php`, and `tests/Feature/PluginCatalogApiTest.php`.
- Browser preparation only: `tests/e2e/prepare-database.php` has explicit `seeded`, `mixed`, and `empty` isolated fixture modes; `tests/browser/plugin-management-acceptance.spec.ts` has empty-store and mixed valid/invalid/dependency-blocked scenarios. Those browser scenarios were not run under this task's no-migrations restriction.

## Verification results

| Verification | Result |
|---|---|
| Full Runtime PHPUnit suite, explicit workspace source mode, command below | **PASS** — 143 tests, 999 assertions, 0 failures, 4 skips. Four symlink-dependent cases skip on this Windows filesystem. No PHP warnings in the final run. |
| Focused classification/API/strict installer tests | **PASS** — 71 tests, 643 assertions after correcting an assertion that assumed the Core API blocker would appear before the existing signature blocker. |
| Concurrent installer test rerun in isolation | **PASS** — 1 test, 13 assertions. The first final-suite run had a transient JSON parse error in its concurrent worker output; this did not reproduce in isolation or in the final full suite. |
| Plugin Vue tests | **PASS** — 2 files, 22 tests. Initial assertion expected humanized dependency text while the UI intentionally displays the raw stable code; the assertion was corrected to the actual `dependency_missing` code. |
| TypeScript | **PASS** — `npm.cmd run typecheck`. |
| Vite | **PASS** — `node_modules/.bin/vite.cmd build --emptyOutDir false`; existing output was not cleared. Manifest SHA-256 `CAD5915D34B1DFDE8DBF294D695AB5F192E29AAE0E64954ED2CA1F84A182472C`; auth asset `assets/auth-ByqMNb-W.js`. |
| PHP lint | **PASS** — changed Runtime source, fixture/bootstrap, API and Runtime tests. |
| Browser acceptance | **BLOCKED / NOT VERIFIED** — no listener was found on `127.0.0.1:8000`. The available E2E runner invokes `artisan migrate`; this task expressly forbids migrations, so it was not run. No browser screenshots, browser network assertions, or browser pass are claimed. |

Full suite command:

```powershell
$env:PLUGIN_RUNTIME_TEST_SOURCE='workspace'; & 'C:\newserver\xampp2\php\php.exe' vendor/bin/phpunit --configuration packages/core/plugin-runtime/phpunit.xml --do-not-cache-result --display-warnings
```

The Plugin Runtime PHPUnit configuration selects `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`. The suite did not run `artisan migrate` or access XAMPP/external/production databases. The isolated focused command was the same, with these files passed explicitly: `ValidatedPluginPackageCatalogTest.php`, `PluginManifestValidatorTest.php`, `DataOnlyPluginInstallerTest.php`, `IsolatedPluginPackageBootstrapTest.php`, and `PluginCatalogApiTest.php`.

The initial focused run without `PLUGIN_RUNTIME_TEST_SOURCE=workspace` resolved optimized Composer class maps from the installed package. That confirmed the installed source is behind this workspace change; subsequent source tests used the explicit mode and path assertion. No test command or report treats the installed package as having these changes.

## Browser and installation limits

The new browser scenarios are prepared but **not verified**. The isolated runner currently performs migrations during setup; running it would violate this request's explicit prohibition. The user's `127.0.0.1:8000` page was not contacted: there was no listener, and the project environment is configured for MySQL. Do not interpret PHP API tests or Vue component tests as browser acceptance.

No activation or execution occurred. No plugin was installed. Existing Admin/Viewer API authorization was covered by the full Runtime feature tests; the new code did not alter route middleware, RBAC contracts, publisher trust, Audit Logs behavior, or P-04.

## Remaining blockers and next dependency-ready work

1. **Installed Runtime parity:** the running installed package does not contain this implementation. A separately scoped package-only synchronization authorization is required before installed-package acceptance. Root Composer files and the Guard must remain unchanged.
2. **Browser acceptance:** requires a safe isolated browser setup that does not execute migrations, or separate explicit approval for only the required isolated test-schema setup. The browser URL on port 8000 is unavailable in the evidence collected here.
3. **Filesystem edge cases:** denied-read behavior was not induced on Windows; symlink tests are skipped where link creation is unsupported. The code remains fail-closed and bounded, but those host-specific cases need a filesystem that can exercise them.

Do not mark Part 17.1A complete or production ready. P-04 remains **NO-GO**; P-05/P-06 remain **PENDING**; P-07 retains its exact approved scope; activation and execution remain disabled.
