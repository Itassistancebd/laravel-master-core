# Stage 17.1B — Targeted Runtime Synchronization & Browser Acceptance

**Date:** 2026-11-27  
**Disposition:** Targeted package synchronization **PASS**; authorized Plugin Management browser slice **PASS**; full Stage 17 browser acceptance remains **PARTIAL / NOT CLAIMED**.

## Scope and authorization

This report records the owner-authorized targeted synchronization of `itassistance-bd/laravel-master-core-plugin-runtime` from `packages/core/plugin-runtime` and the migration-free, installed-package browser checks. It does not authorize or change database schema, migrations, activation/execution, security gates, deployment, or unrelated Composer packages. Plugin activation and execution remain disabled. P-04 remains **NO-GO**, P-05/P-06 remain **PENDING**, and P-07 remains accepted only for its exact recorded matrix.

## Package synchronization evidence

Before synchronization, Composer identified package `itassistance-bd/laravel-master-core-plugin-runtime`, version `0.1.0`, path repository `packages/core/plugin-runtime`, reference `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`, installed under `vendor/itassistance-bd/laravel-master-core-plugin-runtime`. The installed mirror had 73 files while the workspace package had 76. It lacked `src/Contracts/InvalidPluginPackageCatalog.php`, `src/Data/InvalidPluginPackage.php`, and `src/Data/PluginPackageDiscoveryResult.php`; five package source files also differed. The package manifest and whole-vendor pre-operation inventory were retained under `C:\Users\mhamu\AppData\Local\Temp\lmc-stage-17-1b-20261127-084124-548`.

The exact authorized command was:

```powershell
& 'C:\newserver\xampp2\php\php.exe' 'C:\ProgramData\ComposerSetup\bin\composer.phar' reinstall itassistance-bd/laravel-master-core-plugin-runtime --no-scripts --no-plugins --no-interaction --no-progress --no-ansi
```

Exit code was **0**. Composer removed and installed only the target `0.1.0` path package. The existing PSR-4 warning about `tests/e2e/RequestLifecycleTraceMiddleware.php` was emitted and left unchanged.

After synchronization, workspace and installed Runtime each contained 76 files with **zero file differences**. The complete vendor hash comparison found 17 path changes: 15 target package paths and Composer-generated `vendor/composer/autoload_classmap.php` and `vendor/composer/autoload_static.php`; **zero unrelated vendor files** changed. Root Composer hashes remained:

| File | SHA-256 |
|---|---|
| `composer.json` | `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB` |
| `composer.lock` | `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD` |

Installed Provider Guard SHA-256 is `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`; the workspace Guard is identical. Installed Runtime API route SHA-256 is `950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039`; the installed route includes `audit-events`. The E2E source identity reporter selected **installed** Runtime providers/routes/controllers and resolved the Guard from the installed package; no workspace-source loader was used for these browser runs.

## Migration-free browser harness

The E2E runner now has an opt-in `E2E_MIGRATION_FREE=1` path. It requires `E2E_PLUGIN_RUNTIME_SOURCE=installed` and an approved schema snapshot, verifies the snapshot is a regular SQLite file inside the allowed temporary-root convention, copies it into a fresh unique per-run directory, resets only data rows in that disposable copy, and does not invoke Artisan migrations. The default runner migration path is unchanged. A runtime guard rejects migration commands in migration-free mode. Fixture reset validates SQLite integrity and required existing Core/RBAC/Audit Logs tables; Plugin Runtime tables are not required or created.

Snapshot used: `C:\Users\mhamu\AppData\Local\Temp\master-core-playwright-2tUwDL\browser-qa-baseline.sqlite` (249,856 bytes; SHA-256 `850BCDD4861B80B1FA9784061B52B9A1C874EFFE66753DEDD8CDAF2C0E9EFCE0`). A fresh database copy for the final seeded run was `C:\Users\mhamu\AppData\Local\Temp\master-core-playwright-5A6fYI\browser-qa.sqlite`. It contained 17 existing tables, of which 16 were fixture-reset; no Runtime migration or persistent DB was used. The PHP server and Chromium were dedicated to the test run, Chromium was headless, and the exact PHP server PID was stopped by the runner.

## Browser evidence

Final seeded command and environment:

```powershell
$env:E2E_PLUGIN_RUNTIME_SOURCE='installed'
$env:E2E_MIGRATION_FREE='1'
$env:E2E_SCHEMA_SNAPSHOT_PATH='C:\Users\mhamu\AppData\Local\Temp\master-core-playwright-2tUwDL\browser-qa-baseline.sqlite'
$env:E2E_PLUGIN_CATALOG_FIXTURES='seeded'
npm.cmd run test:e2e -- --grep '@plugin-management'
```

Result: **3 passed, 0 failed** in 3.0 minutes. Artifacts and Playwright HTML report are retained at `artifacts/browser-qa/2026-11-27T030023905Z-15527a/`.

| Scenario | Result and actual evidence |
|---|---|
| Admin catalog, search/status filter, details and diagnostics | **PASS**. Browser received installed API data; catalog/detail/configuration/contributions returned 200. Diagnostics rendered. |
| Installation result | **PASS for rejection semantics only**. An inert data-only fixture install request returned 409 and the UI showed rejection/recovery. No successful installation, activation, or execution was attempted. |
| Actual audit timeline | **PASS**. Admin opened the fixture’s actual seeded audit entries and exercised pagination; installed timeline API returned 200. |
| Viewer authorization, catalog and timeline | **PASS**. Viewer’s Plugin Management catalog access worked. The audit timeline API returned the expected 403 and no protected entries were rendered. |
| Viewer logout and protected endpoint | **PASS**. `POST /logout` returned 204; subsequent `/api/v1/auth/user` requests returned 401. |
| Admin empty, unavailable, and error timeline states | **PASS**. Each distinct state rendered in its dedicated scenario. |
| Browser runtime and asset delivery | **PASS**. Installed Runtime route/controller were used. Current `auth-ByqMNb-W.js` was requested and returned 200; manifest SHA-256 was `CAD5915D34B1DFDE8DBF294D695AB5F192E29AAE0E64954ED2CA1F84A182472C`. |

Two additional installed-runtime browser runs also passed independently:

- Empty catalog run: 1/1 passed, artifact directory `artifacts/browser-qa/2026-11-27T025404571Z-abdd05/`.
- Mixed classification run: 1/1 passed, artifact directory `artifacts/browser-qa/2026-11-27T025519734Z-e3429c/`; actual valid, dependency-blocked, invalid-JSON, and missing-manifest fixtures were distinguished. No invalid reason leaked an absolute package path.

Browser diagnostics for the final seeded run recorded **zero page errors** and **zero pending requests** in each scenario. Expected HTTP/console error events were the initial unauthenticated auth-user 401s, Viewer timeline 403, and post-logout 401s. Each scenario also recorded one `net::ERR_ABORTED` for `/api/v1/settings/public` during navigation; the PHP server logged a 200 response for that route. No unexplained pending request remained. Screenshots include `plugin-management-catalog.png`, `plugin-management-diagnostics.png`, `plugin-management-audit-timeline.png`, `plugin-management-audit-unavailable.png`, and `plugin-management-audit-error.png` in the artifact directory.

The earlier seeded attempt had 2 passes and one Viewer timeout at the harness's 60-second default. Server evidence showed the permission 403, logout 204, and post-logout 401 completed; the scenario's sequential authenticated shell requests exceeded that timeout. The Viewer scenario timeout was set to 90 seconds based on this measured flow. The rerun passed all three tests; no product authorization rule was changed.

## Regression checks

| Check | Result |
|---|---|
| `npm.cmd run typecheck` | **PASS** (`vue-tsc --noEmit`, exit 0) |
| `npm.cmd run test:ui -- resources/js/admin/plugins` | **PASS**, 2 files / 22 tests. First sandboxed start failed before tests with esbuild `spawn EPERM`; same command passed in the authorized local execution context. |
| `php.exe vendor/bin/phpunit --configuration packages/core/plugin-runtime/phpunit.xml --do-not-cache-result --display-warnings` | **PASS**, 143 tests / 999 assertions / 0 failures / 4 skipped. SQLite `:memory:` configured by the package test config; no Runtime migrations. |
| `node --check scripts/run-playwright-e2e.mjs` | **PASS** |
| PHP lint for `tests/e2e/reset-isolated-sqlite-fixtures.php` and `tests/e2e/prepare-database.php` | **PASS** |

No Audit Logs test suite using `RefreshDatabase` was run: it can invoke the project migration lifecycle and would exceed the migration-free authorization. Runtime timeline/API and database-backed RBAC feature tests in the Runtime suite ran against in-memory SQLite. Four PHPUnit cases were skipped by their declared platform/environment conditions; these are not represented as passed. The pre-existing PSR-4 warning remains unresolved and was not suppressed.

## Test-harness source changes

The only source changes for this task were test infrastructure and browser synchronization:

- `scripts/run-playwright-e2e.mjs`: isolated migration-free opt-in path and safety guards.
- `tests/e2e/reset-isolated-sqlite-fixtures.php`: reset fixture rows only in the fresh temporary SQLite copy.
- `tests/e2e/prepare-database.php`: adds inert missing-manifest classification fixture.
- `tests/browser/plugin-management-acceptance.spec.ts`: uses the initialized management navigation path for selected scenarios, asserts invalid-package states, and sets evidence-based Viewer test timeout.

No product Runtime source, database schema, migration, audit-writing semantics, Composer root file, vendor file other than the authorized targeted package mirror/generated autoload maps, security gate, or production configuration was edited. No Git staging, commit, push, cleanup, deletion, deployment, or plugin activation/execution occurred.

## Acceptance boundary and follow-up

The installed Runtime package parity and the authorized Plugin Management browser slice pass. This report does **not** claim every scenario from the broader authenticated browser acceptance is complete. Successful installation/recovery is intentionally absent because safe fixtures are rejected by the current trust/install policy; activation and execution remain disabled. Broader permission matrix cases and any scenario not named above remain unverified unless covered by a separately recorded test. Continue only within existing owner authorization; do not alter P-04/P-05/P-06/P-07 or infer approval for additional groups.
