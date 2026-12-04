# Stage 17 — Implementation Batch 2G: Test Fixture and Regression Recovery

**Date:** 2026-11-26
**Repository:** `C:\newserver\xampp2\htdocs\Laravel Master Core`
**Branch / HEAD:** `main` / `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`
**Verdict:** **PARTIAL — all four prior route-fixture failure reports are resolved; the corrected P-04 route suite, Provider Guard tests, DB-safe Plugin Runtime subset, Audit Logs, and Settings pass. The entire Plugin Runtime suite was intentionally not run because it includes a prohibited Runtime migration test and MySQL integration tests.**

## 1. Summary and root cause

Batch 2F observed two unique failing methods, each failing in both the full Plugin Runtime invocation and the focused P-04 route invocation (four failure reports total):

- `test_actual_laravel_route_cache_generation_cannot_reactivate_a_stale_untagged_route`
- `test_actual_laravel_boot_ignores_malformed_route_cache_and_registers_fresh_core_route`

The temporary applications copied the strict production `bootstrap/app.php`, but wrote an empty `vendor/composer/installed.json` and ran workers through the root test bootstrap/autoloader. As a result, the copied application had no Composer-installed guard at its expected `<fixture>/vendor/itassistance-bd/...` path. The production guard correctly stopped bootstrap before route-cache assertions.

## 2. Fixture correction and identity

Only `packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php` was changed. Each temporary application now:

1. Creates its own Composer project under its unique `p04-route-cache-*` temporary root.
2. Requires Laravel Framework `^12.0` and `itassistance-bd/laravel-master-core-plugin-runtime` `^0.1.0` from the authoritative workspace path repository with `symlink:false`.
3. Runs Composer `install` with scripts and plugins disabled, and with a private Composer home/cache inside that fixture directory.
4. Verifies the installed guard file SHA-256 equals the authoritative workspace file before copying and invoking the production bootstrap.
5. Runs each worker through that fixture's own `vendor/autoload.php`.

No guard code was mocked, manually copied, bypassed, or weakened. The production bootstrap still enforces package identity and the expected installed path. Each fixture owns its Composer files, package manifest cache, route cache, and temporary storage; teardown remains bounded to that fixture's unique temp root.

## 3. Test results

Commands used PHP 8.4.27 and isolated PHPUnit cache directory `C:\Users\mhamu\AppData\Local\Temp\codex-batch2g-20261126\phpunit`, always with `--do-not-cache-result`.

| Test set | Result | Evidence |
|---|---|---|
| Focused `PluginProviderMetadataGuardTest` | **PASS** | 14 tests, 32 assertions, 1 skip because this Windows environment does not permit the file symlink needed by that test. |
| P-04 `PluginRouteSecurityBoundaryTest.php` | **PASS** | 7 tests, 47 assertions; both previously failing route-cache subprocess cases now pass. |
| Plugin Runtime suite, excluding prohibited DB tests | **PASS** | 43 tests, 160 assertions, 2 skips. Six test files ran. Excluded `DatabaseActivationSnapshotRepositoryTest.php`, which explicitly executes a Plugin Runtime migration, and `DatabaseActivationSnapshotRepositoryMySqlTest.php`, which requires MySQL integration/DDL. |
| Audit Logs | **PASS** | 19 tests, 107 assertions. |
| Settings | **PASS** | 11 tests, 42 assertions. |
| Relevant Core bootstrap/provider coverage | **PASS within the above runs** | Focused Provider Guard tests and `ProviderGuardComposerInstallationTest` ran in the 43-test Plugin Runtime set. |

The corrected route suite is included in the 43-test run as well as its separate 7-test run.

An initial broad Plugin Runtime invocation included the MySQL integration file and reported 7 setup assertion failures (50 tests, 167 assertions, 2 skips). Each failure was the first `CI=true` safety assertion in `assertDisposableMySqlIdentity()`; execution stopped before the test's first database query. No MySQL connection or DDL occurred. The clean 43-test run excludes that file.

## 4. Audit Logs and Settings database isolation

The root `phpunit.xml` sets `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, and an empty `DB_URL`. For both suite invocations, the test process also explicitly set those values and blanked `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`, `DB_SOCKET`, and `MYSQL_ATTR_SSL_CA`; MySQL integration opt-in variables were blank. Both suites use `RefreshDatabase`, so their package migrations and assertions ran only against each test process's in-memory SQLite connection. The passing runs confirm PDO SQLite was available. No local XAMPP MariaDB, standalone MySQL, production credentials, or user database was accessed.

The Plugin Runtime service provider does not register Runtime migrations (`boot()` explicitly leaves the proposed schema undiscovered). Its repository test that directly calls the Runtime migration's `up()` method was excluded and not run.

## 5. Repository safety and changed files

At Batch 2G start, Git reported 157 porcelain entries: 73 tracked modifications, 84 untracked entries, and none staged. The complete pre-existing dirty/untracked work was preserved. The Plugin Runtime package directory was already untracked before this batch; the fixture test edit is within that existing untracked tree.

Batch 2G changes:

- Modified `packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php` (fixture correction).
- Created this report.

No other workspace source was changed. No files were staged or committed. The root `composer.lock` remained unchanged with SHA-256 `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD`. Root `bootstrap/cache/packages.php`, `bootstrap/cache/services.php`, and `.phpunit.result.cache` remain at their recorded pre-test hashes. `git diff --check` produced only existing CRLF normalization warnings in unrelated files.

## 6. Security status and next batch

Plugin execution remains disabled. The corrected fixture now validates the same authoritative package implementation under the copied production bootstrap, but it does not resolve the separate Composer pre-bootstrap execution/isolation concerns or the queue deserialization boundary documented in Batch 2E. The full Plugin Runtime suite also remains unrun because explicit restrictions prohibited executing its Runtime migration test and MySQL integration tests.

P-04 remains **NO-GO**; no production readiness or P-04 closure is claimed. Recommended next batch: continue the separately scoped P-04 Composer pre-bootstrap and queue deserialization work, preserving plugin execution as disabled until the complete acceptance evidence is established.
