# Stage 17 Authentication and Installed Inventory Blocker Investigation

**Date:** 2026-11-27  
**Status:** Targeted login and inventory checks PASS in the isolated workspace-source harness. Full browser acceptance remains **BLOCKED / NOT PASSED**.

## Scope and safety

This investigation followed the authorized headless Playwright policy. It used a generated viewer, dedicated Playwright Chromium, a dedicated loopback PHP server, a unique temporary SQLite file, isolated storage/cache, cookie sessions, and `CACHE_STORE=array`. The E2E runtime sets `DB_CONNECTION=sqlite`, clears `DB_URL`, and pins the Runtime named-connection port to `1` with a disabled test username. The run applied the existing Core test migrations only; no Plugin Runtime migrations ran. No XAMPP MariaDB, production/external database, plugin activation/execution, Composer operation, vendor edit, security-gate change, deployment, or workflow dispatch occurred.

The test source loader maps Plugin Runtime, Audit Logs, and Roles & Permissions implementation to workspace source. It identity-checks and preserves the installed P-04 Provider Guard. Therefore these results prove the isolated workspace-source application path, not complete installed-package parity. The installed Runtime route file and workspace route file both register `GET /installed`; the known installed/workspace route difference is the audit timeline route. No Composer synchronization was attempted.

## Findings

### Viewer login lifecycle

The request leaves Chromium and reaches Laravel. The isolated direct request sequence is `GET /sanctum/csrf-cookie` (**204**), `POST /login` (**200**, JSON; no HTTP `Location` header), then two consecutive authenticated `GET /api/v1/auth/user` requests (**200**, **200**). The login response sets the isolated session cookie and XSRF cookie; values are not logged. Same-origin `Origin` and `Referer` are necessary in the direct API test so Sanctum treats it as a stateful browser request. Without those test-client headers, an earlier probe returned 401 on the subsequent auth-user calls; that was a test-client mismatch, not evidence of lost browser session state.

Three separate headless Chromium viewer-login invocations passed, **1/1 each**, in 27.8 s, 27.9 s, and 31.5 s. Each observed the actual `POST /login` response (**200**), authenticated-user response (**200**), `/app` navigation, and the generated viewer identity in the authenticated shell. The form is not left submitting on these completed flows.

An earlier trace captured a slow login request. Laravel matched Fortify `AuthenticatedSessionController@store`, found the generated user in SQLite in 1.81 ms, then spent **23,699.83 ms** inserting the `auth.login.succeeded` row into the existing `master_core_audit_events` table before returning HTTP **200**. Later isolated repetitions measured that audit insert between **7.35 ms and 40.48 ms**. This places the observed long pending request at the existing AuditLogger write, after user lookup and before the successful response. The cause of the one-off SQLite write latency is not established. No audit writer or event semantics were changed. This can explain a long-lived frontend submitting indicator while the request is pending; it does not establish a persistent login defect.

The frontend login implementation sets loading before the CSRF/login requests and resets it in `finally`; successful browser traces reached the authenticated shell. No successful run left a `/login` or authenticated-user request pending. No login redirect was expected in the HTTP header because Fortify returns the JSON redirect target consumed by the frontend.

### Installed inventory API

An independent authenticated request to `GET /api/v1/plugins/installed` returned HTTP **200** with `data.plugins=[]` in less than 10 seconds. The browser trace matched route `master-core.plugins.installed` and controller `PluginCatalogController@installed`; controller entry and return were both observed with status **200**. The endpoint reads the existing JSON inventory file contract. In the isolated fixture that file is absent, and the existing inventory reader represents that real state as schema version 1 with an empty `packages` list. The observed empty response is not fabricated, and no new database table is needed for this API.

The controller trace showed no inventory database query between controller entry and return. Authentication/permission middleware did query the isolated Core SQLite tables before controller entry. The route exists in both installed Runtime `routes/api.php` and workspace Runtime `routes/api.php`; the test application resolved its controller from workspace source under the explicit loader described above.

### Installed inventory page and former browser blocker

The initial diagnostic test did not observe an inventory request and remained on `/app`. It interacted with the sidebar before confirming that the authenticated viewer shell and persisted permission projection had settled, then used a 15-second response wait. A follow-up full-document navigation was also initiated while page bootstrap was active; browser evidence recorded aborted auth/permission requests. The dedicated PHP server is single-process and observed request handling was roughly 1.8–2.4 seconds per request, with each of five page assets taking roughly 1.8–2.0 seconds in these runs. The 15-second deadline could therefore expire before bootstrap and route guard work completed. These failed probes are test synchronization failures; they did not demonstrate an inventory controller or frontend loading-state defect.

The targeted browser test was corrected to wait for the authenticated Viewer button and the Plugin Management link (which the shell reveals after its permissions response), then click the actual SPA link. On **2026-11-27**, the test passed **1/1** in 49.6 seconds. It observed:

- `GET /api/v1/roles-permissions/permissions/me` with HTTP **200** for the persisted viewer permission projection and route guard.
- `GET /api/v1/plugins` with HTTP **200**.
- `GET /api/v1/plugins/installed` with HTTP **200**, resolved by `PluginCatalogController@installed`.
- Rendered “Installed packages” heading and the actual “No packages are installed.” empty state; the plugin-loading indicator was absent.
- No remaining pending request for `/api/v1/plugins/installed` after the response.

The browser diagnostics for this run contained zero page errors. The initial unauthenticated bootstrap request to `/api/v1/auth/user` returned the expected **401** before login. One `/api/v1/settings/public` browser request was recorded as `net::ERR_ABORTED`, while the PHP server also completed a settings/public request with HTTP **200**; the evidence does not establish the relationship or exact reason for the aborted request. It is retained as a non-inventory network observation, not silently counted as a clean network run. No plugin was installed, activated, or executed.

## Test-environment and source identity evidence

- PHP runtime: `C:\newserver\xampp2\php\php.exe`, PHP **8.4.27**.
- Each E2E run used a unique `master-core-playwright-*` temporary directory and disposable SQLite database, with a pristine baseline copy for test isolation.
- Successful inventory UI run: isolated DB `C:\Users\mhamu\AppData\Local\Temp\master-core-playwright-qoMfXG\browser-qa.sqlite`; PHP PID **14736**, loopback port **51808**. The runner stopped that exact PHP child with `SIGTERM` after the test. Playwright owned its dedicated headless Chromium lifecycle.
- Installed Runtime: `itassistance-bd/laravel-master-core-plugin-runtime` **0.1.0**, source reference `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`.
- Installed P-04 Provider Guard SHA-256: `240930b6dda1c31e1ee9a8855f78903778ee908a088e9363b2309d07d927b982` (unchanged).
- Workspace Runtime route SHA-256: `950806af79f1f6e53a0da7a5e429a3d0163177cf697ae1582df31da677a21039`; installed Runtime route SHA-256: `09a6a5679374cbae7e337214c679e92875cedd9cbe5a98b5c75d24c2a8c1d435`.
- The Vite source build was needed because the existing manifest points at stale assets. Builds used `vite build --emptyOutDir false`; the original manifest was restored in a `finally` block each time. SHA-256 before and after each run was `2EF8CDBC9ABEAF2E90F0B25F74A86B8F06DD5B489669F9D911BD8374417962A7`. Hashed build outputs remain in the worktree as existing build artifacts; the manifest is unchanged.
- One sandboxed Vite build and one sandboxed Vitest invocation failed with `spawn EPERM` when esbuild attempted to start its child process. The same Vite build and the requested focused Vitest run then succeeded with the isolated approved invocation; no packages were installed.

## Commands and results

| Command / scenario | Result |
|---|---|
| `npm.cmd run test:e2e -- --grep "direct viewer login response and session persistence"` | **PASS**, direct login and two authenticated-user responses; disposable SQLite. |
| `npm.cmd run test:e2e -- --grep "authenticated installed inventory API returns bounded isolated data"` | **PASS**, HTTP 200, actual empty inventory array, response under 10 seconds. |
| `npm.cmd run test:e2e -- --grep "viewer browser login completes repeatedly with response and session evidence"` | **PASS** in three separate invocations, each 1/1; actual browser request/response/session evidence. |
| `npm.cmd run test:e2e -- --grep 'Plugin Management installed inventory page exits loading state'` | Initial 15-second sync probe **FAILED** without reaching inventory; premature direct-navigation probe **FAILED** with aborted bootstrap request; synchronized SPA navigation **PASS**, 1/1, 49.6 seconds. |
| `npm.cmd run typecheck` | **PASS**, `vue-tsc --noEmit`, exit 0. |
| `npm.cmd run test:ui -- resources/js/admin/plugins` | Sandboxed first attempt **FAILED** at config startup with `spawn EPERM`; authorized isolated rerun **PASS**, 2 files / 19 tests. |
| `node --check scripts/run-playwright-e2e.mjs` | **PASS**. |
| `C:\newserver\xampp2\php\php.exe -l tests/e2e/RequestLifecycleTraceMiddleware.php` | **PASS**, no syntax errors. |
| `git diff --check` | **PASS**; Git emitted pre-existing CRLF-to-LF working-copy warnings for several dirty files, no whitespace errors. |

The request trace records method/path, response status, controller entry/return, elapsed time, database connection/query duration and SHA-256. For login POST it logs only the static SQL template with parameter bindings omitted. It does not log passwords, session values, XSRF values, or request secrets.

### Retained browser and request evidence

- Repeated login runs: `artifacts/browser-qa/2026-11-26T224526743Z-fc691d/`, `artifacts/browser-qa/2026-11-26T224606559Z-e47ffa/`, and `artifacts/browser-qa/2026-11-26T224647287Z-660388/`.
- Direct login and authenticated inventory API runs: `artifacts/browser-qa/2026-11-26T223512187Z-6bd386/` and `artifacts/browser-qa/2026-11-26T223546119Z-468337/`.
- Successful targeted inventory UI run: `artifacts/browser-qa/2026-11-26T225607971Z-ec329c/`; safe browser diagnostics are in `test-results/auth-inventory-blocker-dia-b56fa--auth-inventory-diagnostics/browser-diagnostics.json` and the Playwright HTML report is in `playwright-report/index.html`.
- Failed pre-fix UI synchronization evidence: `artifacts/browser-qa/2026-11-26T224814201Z-700582/`. Premature full-navigation retry evidence: `artifacts/browser-qa/2026-11-26T225412403Z-7d4562/`. These are retained as failures and are not counted as acceptance passes.

## Changes made for this investigation

Only test harness and diagnostic test code changed: `scripts/run-playwright-e2e.mjs`, `tests/e2e/RequestLifecycleTraceMiddleware.php`, and `tests/browser/auth-inventory-blocker-diagnostics.spec.ts`. Changes add safe request lifecycle instrumentation, isolate the Runtime named DB connection away from XAMPP, check the actual login HTML at readiness, preserve the exact installed P-04 guard, and synchronize the UI test with the authenticated/permission-ready SPA state. No product source/configuration or audit behavior was changed. All pre-existing worktree modifications were preserved; no stage, commit, push, cleanup, deletion, or deployment occurred.

## Disposition and remaining blockers

The targeted login and inventory objectives now have reproducible passing evidence for the isolated workspace-source harness. The one extreme AuditLogger SQLite latency outlier remains unexplained; subsequent writes were fast. The aborted settings/public request remains a non-inventory browser network observation without an established cause. Full authenticated browser acceptance has **not** been repeated and remains **BLOCKED / NOT PASSED**; this focused success is not full acceptance. Installed package parity is not proven by the workspace-source loader. P-04 remains **NO-GO**; P-05 and P-06 remain **PENDING**; P-07 remains accepted only for its exact recorded matrix. No security gate or authorization scope changed.
