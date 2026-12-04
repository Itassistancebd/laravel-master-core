# Stage 17.1 — Plugin Catalog and Package Store Repair

**Date:** 2026-11-27  
**Disposition:** **PARTIAL — catalog integration repaired; browser empty-state acceptance and invalid-package isolation remain unverified/blocked**

## Scope and safety

This work followed the Part 17.1 request and existing Stage 17 owner decisions. It did not access the configured MySQL/XAMPP database, any external or persistent database, or the application URL on port 8000. The isolated browser runner used its own disposable SQLite file and dedicated PHP server. No Plugin Runtime migration, Composer operation, vendor modification, activation, execution, publisher-trust change, security-gate change, staging, commit, cleanup, deletion, or deployment was performed. P-04 remains **NO-GO**; P-05/P-06 remain **PENDING**; P-07 retains only its exact recorded scope.

## Initial symptom and root cause

The requested page showed “The plugin catalog is unavailable. Check its package store and try again.” Inspection of the installed Runtime path established:

1. `PluginRuntimeServiceProvider` binds the package catalog to Laravel's `storage/app/master-core-plugin-packages` path.
2. The installed `IsolatedPluginPackageDiscovery::canonicalDirectory()` requires this store to exist and resolve safely. A missing directory is rejected as a package validation failure; the validated catalog surfaces that as `PluginCatalogUnavailableException`; the controller returns HTTP 503 with `plugin_catalog_unavailable`; the frontend displays the unavailable state.
3. The configured directory did not exist. No canonical `plugin.json` package manifests were present in the project's package store. Thus the observed failure was a missing store directory, not proof of a populated store that the UI failed to render. No request was made to `127.0.0.1:8000`; the progress evidence showed no listener there, and the project's `.env` names MySQL, so that application was intentionally not contacted.

The configured Core-controlled store was provisioned at `storage/app/master-core-plugin-packages`. It is currently empty. The new directory's inherited broad Modify ACL was narrowed on that directory only: owner and Administrators/SYSTEM have Full Control; Authenticated Users have Read & Execute. No existing package data or parent ACL was changed. This gives discovery a safely existing location while accurately leaving the catalog empty until real packages are placed there.

## Runtime identity and integrity

The browser run used the installed package, not the workspace-source loader:

- Package: `itassistance-bd/laravel-master-core-plugin-runtime` **0.1.0**; source ref `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`.
- Runtime source path: `vendor/itassistance-bd/laravel-master-core-plugin-runtime`.
- Provider Guard SHA-256: `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`.
- Installed and workspace route-file SHA-256: `950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039`; both contain the `audit-events` route.
- Root `composer.json` SHA-256: `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB`.
- Root `composer.lock` SHA-256: `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD`.
- The installed/workspace catalog provider, discovery, validated-catalog and controller files were confirmed identical during the investigation (their individual hashes and package synchronization evidence remain in [Stage-17-Targeted-Runtime-Package-Synchronization.md](Stage-17-Targeted-Runtime-Package-Synchronization.md)).
- Fresh Vite manifest SHA-256: `01C71C35DE6400DF6E8CE51E835ACC747CF311B6368F38A67FA4372A3E259C81`. Current auth bundle is `auth-DFY3mRJ9.js`; the browser fetched it with HTTP 200.

## Repair and changed paths

- `storage/app/master-core-plugin-packages/` — created as the existing configured store; empty, no package or fabricated record added.
- `resources/js/admin/plugins/PluginManagementPage.vue` — an actually empty catalog now explains that the catalog is available but has no packages when the API reports `summary.discovered === 0`, with no active search and the all-status filter. Search-empty and status-filter-empty states retain separate accurate copy.
- `resources/js/admin/plugins/PluginManagementPage.test.ts` — covers empty catalog versus filtered no-results behavior.
- `packages/core/plugin-runtime/tests/Feature/PluginCatalogApiTest.php` — covers the available empty store response (`200`, empty `data.plugins`, discovered `0`, invalid `null`, total `0`).
- `packages/core/plugin-runtime/tests/Feature/PluginTimelineDatabaseRbacTest.php` — isolates the catalog dependency in the existing RBAC feature test so it asserts the available empty catalog contract, rather than relying on a missing directory to induce `503`.
- `tests/browser/plugin-management-acceptance.spec.ts` — the catalog scenario asserts real search and status-filter responses using isolated inert package fixtures. A temporary empty-store browser experiment was removed after it proved nondeterministic; the existing seeded browser fixture and prior unrelated work were preserved.
- `tests/e2e/prepare-database.php` continues to prepare only the browser runner's isolated users, inert JSON package fixtures and recorded audit fixtures. A temporary conditional fixture-mode branch was removed; it is back on its seeded test path. `php -l` passes.

No code in the installed Runtime package or vendor directory was changed. Existing `composer.json` and `composer.lock` worktree modifications predated this task and were preserved; their hashes are unchanged from the recorded synchronization baseline. No attempt was made to stage, commit, or clean the extensive pre-existing worktree.

## API, package-store, and browser evidence

- Direct installed-catalog probe, using the project's designated PHP 8.4.27 and installed Composer autoload without Laravel database bootstrap: source resolved under the installed vendor package; the real project store returned `status=available`, `count=0`.
- API feature test against a temporary store: empty catalog returns the stable available-empty response described above. A missing/unavailable store remains distinct and fail-closed.
- Focused installed-Runtime Playwright command:

  ```powershell
  $env:E2E_PLUGIN_RUNTIME_SOURCE='installed'; npm.cmd run test:e2e -- --grep @plugin-catalog
  ```

  First attempt was stopped before launch by sandbox `spawnSync ... EPERM`; the same approved test command then ran in the isolated process context. Result: **1 passed**, 1.2 minutes. The runner reported installed Runtime identity and Guard hash above; database was disposable SQLite at `C:\Users\mhamu\AppData\Local\Temp\master-core-playwright-UR5UXM\browser-qa.sqlite`; PHP server PID 23600 was started by the harness and stopped by that harness. No Runtime migration ran.
- The browser test used two clearly identified inert, unsigned fixture manifests in the runner's temporary storage, not the project's persistent store. It verified actual API catalog records, search results, available-status filtering, plugin details, actual diagnostics, a real installation rejection (HTTP 409, `plugin_installation_blocked`, `activated=false`), and actual recorded timeline event data and pagination. No package was installed, activated, or executed. Screenshots: `artifacts/browser-qa/2026-11-27T014007716Z-468bc7/plugin-management-catalog.png`, `plugin-management-diagnostics.png`, and `plugin-management-audit-timeline.png`.
- Browser diagnostics recorded **no page JavaScript errors**. Console/network HTTP errors were expected unauthenticated probes (401) and the deliberately rejected installation (409). One `net::ERR_ABORTED` occurred for `/api/v1/settings/public` during route navigation; the test completed and its plugin requests returned bounded responses. This is reported rather than hidden.
- Browser verification of the actual persistent project store's empty state is **NOT VERIFIED**: the empty-store Playwright experiment did not reliably synchronize, despite server traces showing 200 catalog/inventory responses in one attempt. It was removed rather than left as flaky test code. The direct installed-catalog probe, API feature test, and Vue unit test do verify empty semantics independently.
- Browser verification against `http://127.0.0.1:8000/app/plugins` is **NOT VERIFIED**. Port 8000 had no listener during the health evidence, and connecting the app would use its configured MySQL DB. The isolated installed-Runtime browser acceptance is not represented as testing that URL.

## Tests and verification

| Check | Result |
|---|---|
| Full Plugin Runtime PHPUnit suite: `& 'C:\newserver\xampp2\php\php.exe' vendor/bin/phpunit --configuration packages/core/plugin-runtime/phpunit.xml --do-not-cache-result --display-warnings` | **PASS** — 137 tests, 918 assertions, 0 failures, 3 skips. Windows symlink-dependent cases are skipped. |
| Focused catalog/discovery tests | **PASS** — 28 tests, 259 assertions, 0 failures. |
| `npm.cmd run typecheck` | **PASS** (`vue-tsc --noEmit`). |
| `npm.cmd run test:ui -- resources/js/admin/plugins` | **PASS** — 2 files, 20 tests. One sandbox esbuild `spawn EPERM` attempt was retried in the authorized isolated process context. |
| `node_modules/.bin/vite.cmd build --emptyOutDir false` | **PASS** — preserves existing output while writing current manifest/assets. |
| PHP lint for `tests/e2e/prepare-database.php` and catalog feature test | **PASS**. |
| Installed-Runtime Playwright `@plugin-catalog` | **PASS** — 1 test; scenario limits and one aborted settings request noted above. |
| Empty-store Playwright UI scenario | **NOT VERIFIED** — flaky navigation/response synchronization; not counted as pass. |

The first full Plugin Runtime suite after creating the empty store had two failures because RBAC tests implicitly expected the missing directory to trigger 503. The test fixture was corrected to provide an explicit empty catalog; subsequent full run passed. No product authorization semantics were altered. The empty-store browser experiment had failures/timeouts and was removed; it is not represented as passing.

## Remaining limitations and next dependency-ready work

The installed Runtime's current catalog discovery is all-or-nothing for invalid package manifests: invalid entries can make the validated catalog unavailable rather than be separately listed alongside valid packages. The controller's `invalid` summary is currently `null`. Meeting Part 17.1's stronger “invalid packages separate from valid packages” criterion requires a Runtime source change and the authorized targeted package synchronization path; this task's restriction against vendor/package synchronization prevents that change. No invalid package was introduced to the real store. This remains a **Runtime implementation limitation**, not a PC environment diagnosis.

Next safe action: owner may authorize a narrowly scoped Runtime change that returns safely classified invalid entries separately while preserving canonical-path and fail-closed protections, then authorize/package-synchronize only that Runtime package under the previously established guard/hash and Composer-file preservation checks. Separately, run the browser empty-state scenario against a deterministic isolated fixture after its harness synchronization is corrected. Do not claim Part 17.1 complete: invalid-entry separation, real-page verification, and browser empty-state acceptance remain outstanding.
