# Stage 17 â€” Implementation Batch 2E: Authoritative Provider Guard

**Date:** 2026-11-26
**Repository:** Laravel Master Core
**Branch / HEAD inspected:** `main` / `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`
**Verdict:** **PARTIAL â€” isolated Composer and bootstrap acceptance passed; current root vendor copy is stale, so the main checkout and regressions fail closed**

## 1. Summary

The workspace package is now the explicit source of truth for the Provider Guard. It exports a stable implementation identity. The main bootstrap verifies that the autoloaded class has that identity and that Reflection resolves it from the expected installed Composer package path before validating Laravel's package manifest. A missing, incompatible, or stale installed copy stops bootstrap with a clear exception instead of skipping the guard.

The test bootstrap no longer injects the workspace `src/` path into Composer's loader. It loads an installed Composer autoloader and checks the guard identity and installed-file hash against the workspace source. A new isolated integration test installs the real workspace package with Composer, checks Composer update and reinstall, and exercises a copy of the actual root `bootstrap/app.php` through that installed package.

The isolated Composer consumer and production-style bootstrap scenario passed. The main application's existing generated vendor file remains an older implementation. It was not edited or refreshed, as required. Consequently the root application now fails safely at the compatibility check, and tests that boot the root app cannot pass until a separately authorized normal Composer refresh updates the installed package. This result is PARTIAL; P-04 remains NO-GO.

## 2. Authoritative package and source identity

- **Authoritative package:** `packages/core/plugin-runtime`
- **Authoritative source:** `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`
- **Implementation ID:** `itassistance-bd/laravel-master-core-plugin-runtime:provider-guard-v1`
- **Installed path required by the main app:** `vendor/itassistance-bd/laravel-master-core-plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`
- **Source SHA-256 at integration-test time:** `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`

The reason for the prior mismatch is confirmed in the existing files: workspace source filters plugin package candidates from the Laravel provider manifest and atomically writes the filtered result; the generated vendor copy still calls Laravel's unfiltered `$manifest->build()` and does not filter plugin candidates. The workspace implementation had been edited after the copy was generated. No second production implementation was added. The stale vendor copy was left untouched; its SHA-256 at final verification remained `77A73EB3AF8F97DB995EB47FA7CE2376B24229BA4E7DB66C78C0896BABBE244E`.

## 3. Runtime versions and isolated installation

- Composer: **2.10.3**.
- Composer subprocess PHP: **8.4.27**, XAMPP2 PHP. The ZIP DLL was enabled for that subprocess only because it exists but is disabled in `php.ini`; the main PHP configuration was not edited.
- PHPUnit: **11.5.57**.
- Isolated consumer resolved Laravel **12.74.0** under `^12.0`; the root checkout currently has Laravel **12.71.0**.

The integration test creates a unique temporary project and Composer home/cache, with a local path repository pointing to the actual workspace package and `symlink: false`. It invokes real Composer `install`, `update itassistance-bd/laravel-master-core-plugin-runtime`, and `reinstall itassistance-bd/laravel-master-core-plugin-runtime` with `--no-scripts --no-plugins`. The consumer has its own vendor directory and lock file. The main root composer manifest/lock and `vendor/` were not touched.

The test compares the Composer-installed guard's SHA-256 with the workspace source after install, update, and reinstall; verifies the Composer-loaded class path and implementation ID; and checks the actual copied root bootstrap source invokes it. The package update/reinstall did not restore the older implementation.

## 4. Production-style bootstrap behavior

The isolated Laravel structure uses a byte-for-byte copy of the main `bootstrap/app.php` with minimal routes/config and the real Composer-generated autoloader. It seeds a stale package manifest containing a forbidden plugin provider, then boots through the copied application bootstrap.

Results:

- Normal Laravel/Core bootstrap succeeded using the Composer-installed guard.
- The guard replaced the stale package manifest before provider registration.
- Valid Core Plugin Runtime provider metadata remained in the manifest, and the Laravel console kernel booted.
- A forbidden plugin provider was absent from the filtered manifest and its sentinel constructor/registration did not run.
- The bootstrap process had no `plugin_runtime` database configuration and no database was accessed; lazy Core provider bootstrap succeeded without Runtime DB availability.
- Removing the guard package through Composer made bootstrap fail with `The installed Plugin Runtime provider guard is missing, stale, or incompatible.`
- Installing a separate, deliberately incompatible fixture package through Composer made bootstrap fail with the same explicit message.

This is isolated consumer evidence. The current root app's installed vendor package is stale, so the root bootstrap intentionally stops at that same compatibility gate until its package is refreshed through normal Composer installation.

## 5. Test results

| Check | Result |
|---|---|
| Real isolated Composer install/update/reinstall and bootstrap integration | **PASS** â€” 1 test, 15 assertions. |
| Focused Provider Guard suite, run inside the isolated test against the installed workspace package | **PASS** â€” 14 tests, 32 assertions; 1 platform-dependent symlink skip. |
| PHP syntax for changed PHP source/test files | **PASS** â€” all checked files. |
| Main root Plugin Runtime suite | **FAIL/BLOCKED by stale vendor** â€” 67 tests, 89 assertions, 40 errors, 2 failures, 2 skipped. Existing root bootstrap tests report the installed guard is stale/incompatible; old vendor guard behavior also fails new source assertions. |
| P-04 route security suite on root app | **BLOCKED** â€” 7 tests, 0 assertions; all stop at the stale guard compatibility check. |
| Core Audit Logs suite on root app | **BLOCKED** â€” 19 tests, 0 assertions; all stop at the stale guard compatibility check. |
| Core Settings suite on root app | **BLOCKED** â€” 11 tests, 0 assertions; all stop at the stale guard compatibility check. |
| `git diff --check` | **PASS for tracked diffs** â€” only pre-existing CRLF normalization warnings were reported. New untracked files were also checked separately for trailing whitespace. |

The three root regression results do not indicate failures in their feature assertions; the framework app could not start because the installed guard copy does not meet the required identity. They remain unverified and must be rerun after a normal Composer refresh. No database was accessed by the isolated integration test or the SQLite-configured regression invocations.

## 6. Failure behavior and limits

Bootstrap checks guard class existence and compatibility before invoking it. It verifies the implementation ID and real installed file path. Missing, stale, or incompatible guard code fails closed before package provider discovery; there is no fallback to workspace source, a duplicated implementation, or an unguarded bootstrap.

The application bootstrap necessarily autoloads Composer before this guard. This batch does not solve Composer `autoload.files` execution by untrusted packages or root dependency isolation. It does not prove the entire Composer graph is safe and does not close queue deserialization. Those remain separate P-04 architecture implementation gates. Plugin execution remains disabled.

## 7. Untested scenarios

- The main root app after a normal Composer refresh of `itassistance-bd/laravel-master-core-plugin-runtime`; the user explicitly prohibited modifying root vendor in this batch.
- Full Plugin Runtime, P-04 route, Audit Logs, and Settings regressions with the refreshed root install.
- Linux/production-host Composer and filesystem behavior.
- All Composer script/plugin combinations in the root build. The isolated integration install deliberately suppresses scripts/plugins.
- Composer `autoload.files` plugin execution and plugin package isolation. Provider Guard validation is not evidence that this separate architecture gate is complete.
- Queue execution-order/deserialization boundary.

## 8. Exact files changed

1. `bootstrap/app.php` â€” assert installed guard identity and expected Composer package path before manifest validation.
2. `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` â€” define the authoritative implementation ID.
3. `packages/core/plugin-runtime/tests/bootstrap.php` â€” use Composer-installed autoload only; fail on missing, stale, or source-divergent guard.
4. `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` â€” assert installed package identity/path; remove source loading overrides in subprocess fixtures.
5. `packages/core/plugin-runtime/tests/Fixtures/PluginProviderManifestWorker.php` â€” use the supplied Composer autoloader without injecting workspace source.
6. `packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php` â€” real temporary Composer install/update/reinstall and Laravel bootstrap/failure integration.
7. `project-management/reports/Stage-17-Implementation-Batch-2E-Authoritative-Provider-Guard.md` â€” this report.

No vendor file, root Composer manifest/lock, Runtime migration/table, database, P-07 evidence, or workflow was changed. No files were staged or committed.

## 9. Pre-existing worktree and preservation

The worktree already contained extensive tracked and untracked application/UI, Composer, workflow, Runtime, and report changes before Batch 2E edits. Those unrelated changes were preserved. Only the seven files listed above were changed or created by this batch. Temporary Composer consumer projects were isolated under the operating-system temporary directory and removed by integration-test teardown; the separate task-specific Composer cache was also removed after testing. No XAMPP MariaDB, standalone MySQL, Docker, workflow dispatch, deployment, or external service was accessed.

## 10. Plugin execution and remaining P-04 status

Plugin execution remains disabled. The only plugin provider was an isolated negative-test sentinel; it was never instantiated. No plugin callback, route, event listener, scheduler action, queue handler, activation writer, or lifecycle command was enabled.

P-04 remains **NO-GO**. The guard's isolated installed-package identity is established, but the current root vendor copy has not been refreshed, root regressions remain blocked, Composer pre-bootstrap execution/isolation remains unresolved, and queue deserialization remains unresolved. No production readiness or full P-04 closure is claimed.

## 11. Recommended next batch

Authorize a controlled normal Composer update/install of the Plugin Runtime path package in the main checkout (with scripts disabled for the package refresh, followed by the reviewed Laravel package discovery step). Verify the resulting root vendor hash matches the workspace source, then rerun root bootstrap, focused guard, Plugin Runtime, P-04 route, Audit Logs, and Settings tests. After that, proceed to the separately scoped root Composer plugin-package isolation work. Do not edit vendor manually, execute migrations, or enable plugin execution.
