# Stage 17 Plugin Management Browser Acceptance Report

**Date:** 2026-11-27  
**Result:** Browser acceptance **BLOCKED / NOT PASSED**. This report records partial browser evidence and the test-environment blockers. It does not claim full browser acceptance.

## Scope and safety

- Used the existing Playwright Test setup with `browserName: chromium`, `headless: true`, one worker, and a dedicated Playwright-launched browser context. No user Chrome/Edge profile, existing debugging session, desktop control, mouse/keyboard simulation, or input driver was used.
- `node_modules/@playwright/test` was present; the local Playwright Chromium executable existed at `C:\Users\mhamu\AppData\Local\ms-playwright\chromium-1255\chrome-win64\chrome.exe`.
- Reused `scripts/run-playwright-e2e.mjs`. It creates a unique temporary SQLite file, random `example.test` credentials, isolated app storage/cache/view paths, a loopback PHP server, an isolated cookie name, and retained test artifacts. It stops only its own PHP server child; Playwright owns the headless Chromium lifecycle.
- The runner's migration output listed exactly: `0001_01_01_000000_create_users_table`, `0001_01_01_000001_create_cache_table`, `0001_01_01_000002_create_jobs_table`, `2026_11_14_000000_create_master_core_settings_table`, `2026_11_15_000000_add_account_lifecycle_columns_to_users_table`, `2026_11_15_000001_create_master_core_notifications_table`, `2026_11_16_000000_create_master_core_audit_events_table`, `2026_11_16_000000_create_master_core_roles_permissions_tables`, `2026_11_17_000000_create_categories_table`, and `2026_11_21_000000_add_soft_deletes_to_master_core_roles`. No Plugin Runtime migration ran.
- The initial Vite manifest was backed up to a unique temporary file; Vite built with `--emptyOutDir false` so prior hashed assets were retained. The previous manifest was restored after each run. No Composer, vendor, production, XAMPP MariaDB, deployment, or Plugin activation/execution changes occurred.
- The E2E-only autoload helper preloads and verifies the installed P-04 `PluginProviderMetadataGuard` path, implementation ID, and workspace hash before mapping current workspace Plugin Runtime, Audit Logs, and Roles & Permissions classes for the test process. It does not modify Composer autoload files or vendor code.

## Browser test added

Added `tests/browser/plugin-management-acceptance.spec.ts` with two Playwright scenarios under `@plugin-management`. The runner fixture provisions inert unsigned JSON-only package fixtures in its unique temporary storage, a viewer role with only `view-plugin-management`, and Plugin audit rows in the isolated SQLite database. The real installation request is designed to return the existing publication/trust rejection before installer execution. It asserts that installation remains blocked and activation remains disabled.

The test scenarios cover authentication/logout, management permission denial, catalog/detail API and UI, diagnostics, rejected installation API result, audit timeline loading/empty/unavailable/error/pagination, and actual recorded timeline events. The unavailable/error cases use explicit Playwright route failure injection and do not claim those injected responses came from the application API.

## Results and blockers

### First headless run: partial UI/API evidence, 2 tests failed

Command (run through the existing isolated runner):

```powershell
npm.cmd run test:e2e -- --grep '@plugin-management'
```

- Playwright selected **2 tests**; **0 passed, 2 failed**. The CLI does not report an aggregate assertion count, so none is inferred.
- The first scenario completed the unauthenticated API check, authenticated the generated Super Admin test user, received **200** from catalog/detail/installed endpoints, and rendered the real Plugin detail view. The screenshot shows the unsigned fixture as **Installation blocked**, **Activation disabled**, with the expected missing-signature, untrusted-publisher, and publication blockers. No install button was available.
- The diagnostics tab rendered **“Diagnostic data is unavailable from the current API response.”** The expected structured diagnostic message was absent because the installed PHP package loaded by the unmodified application did not expose the current workspace diagnostics projection.
- The viewer scenario authenticated and received **200** for the Plugin catalog, but the direct audit timeline request returned **404**, rather than the expected **403**. Inspection showed the installed Plugin Runtime package did not have the new workspace timeline route, and its installed Audit Logs catalog did not register the current Plugin event names. The fixture audit writes consequently raised “The audit event is not registered.”
- Browser diagnostics recorded expected guest-bootstrap **401** responses on `/api/v1/auth/user`, plus **404** on `/api/v1/plugins/qa.example.browser-fixture/audit-events`. `pageErrors` was empty.

Screenshot evidence: [Plugin detail and diagnostics state](../../artifacts/browser-qa/2026-11-26T205646585Z-12a6b5/test-results/plugin-management-acceptan-ba98e--timeline-plugin-management/test-failed-1.png). The image is an actual headless Chromium screenshot, not a mock.

### Current-workspace source runs: navigation timeout, 2 tests failed per run

The E2E-only source loader was added after verifying the installed P-04 guard matches the workspace implementation. Fixture preparation then completed without the audit-catalog registration error, and the listed migrations still excluded Plugin Runtime.

Three subsequent runs each selected **2 tests**, with **0 passed and 2 failed**. Both scenarios timed out at `page.goto('/login')` after **60 seconds**, first waiting for `load`, then after the test-only change to `domcontentloaded`. The browser diagnostics attachments contained **0 console errors, 0 HTTP errors, 0 request failures, and 0 page errors**; no scenario assertions were reached in those runs. A final readiness-probe change that consumes the isolated server's response did not resolve the timeout. Those browser runs were stopped by Playwright's test timeout, and the existing runner shut down its own local PHP server.

The latest run's disposable database was `C:\Users\mhamu\AppData\Local\Temp\master-core-playwright-yEyk8m\browser-qa.sqlite`; its baseline copy and all test artifacts were retained by the existing runner. The latest report directory is `artifacts/browser-qa/2026-11-26T211110528Z-6f07be/`.

## Scenario status

| Scenario | Evidence |
|---|---|
| Authentication and login | Partial pass in first run: guest API returned 401; generated admin and viewer sessions authenticated. Later source-mapped runs timed out before requests. |
| Logout and post-logout denial | Not reached. |
| Plugin Management permission restriction | Partial: viewer catalog API allowed; timeline request was 404 under installed package, so the expected 403 was not established in that run. |
| Plugin catalog and details | Partial pass: real isolated package fixture appeared and detail view rendered in first run. |
| Installation result | Not accepted: current workspace API was not reached by a completed browser test. No installation or activation was performed. The fixture remains blocked under current trust/publication policy. |
| Structured diagnostics | Not accepted: installed API returned unavailable diagnostic data; later workspace-source browser runs timed out before reaching the page. |
| Audit timeline and pagination | Not accepted: installed endpoint returned 404; later source-mapped runs timed out before navigation. |
| Loading, empty, unavailable, and error UI states | Not accepted in browser. Unit/API coverage is separate evidence and does not substitute for browser acceptance. |
| API integration | Partial only: catalog/detail/installed API returned 200 in first run; timeline API returned 404 from stale installed package. |
| Browser console/network | First run: expected guest 401 and stale timeline 404; no page errors. Latest run: no console/HTTP/request/page errors because no navigation request was observed before timeout. |

## Exact run/test evidence

The successful frontend source build command was:

```powershell
node_modules/.bin/vite.cmd build --emptyOutDir false
```

The isolated Playwright command was:

```powershell
npm.cmd run test:e2e -- --grep '@plugin-management'
```

The first run failed at `tests/browser/plugin-management-acceptance.spec.ts:56` because the structured diagnostic message was absent, and at line 109 because timeline authorization expected 403 but received 404. Later runs failed at line 29 and `tests/browser/support.ts` login navigation due to the 60-second navigation timeout. No run passed the complete browser suite. Runner-emitted diagnostics and screenshots remain in their per-run artifact directories.

## Next safe step

Keep browser testing headless and isolate a minimal Playwright-to-loopback PHP navigation probe around the runner's reset/restart lifecycle. Then rerun the same two scenarios after that harness issue is corrected. Browser testing must use the current workspace source with the installed P-04 guard still pinned; do not fall back to desktop control or alter trust/activation gates. No new owner scope is needed to diagnose the isolated test harness. Do not claim browser acceptance until all required scenarios pass.

## Follow-up isolated run — 2026-11-27

The permission/timeline scenario was rerun by itself with a newly provisioned disposable SQLite database, fresh test credentials, and a dedicated headless Chromium process:

```powershell
npm.cmd run test:e2e -- --grep "permission restriction and timeline states"
```

The runner completed the same ten existing Core migrations listed above, and did not execute any Plugin Runtime migration. Playwright selected **1 test; 0 passed, 1 failed**. The browser loaded `/login`, submitted the generated viewer credentials, and remained on `/login` with the Sign In button still in its submitting/disabled state; it did not reach the scenario's catalog or timeline assertions. Browser diagnostics recorded only the expected unauthenticated `/api/v1/auth/user` **401**, with **0 request failures** and **0 page errors**. Because the login submission had no completed navigation/observed HTTP result in the recorded test window, its cause is unconfirmed; no application defect or successful authorization outcome is inferred. This isolated reproduction means the viewer-login blocker persists independently of the first scenario's pending installed-inventory fetch.

Run-specific evidence:

- Disposable SQLite: `C:\Users\mhamu\AppData\Local\Temp\master-core-playwright-TQ1s6M\browser-qa.sqlite` (retained by runner).
- Artifacts: `../../artifacts/browser-qa/2026-11-26T212314718Z-226106/`.
- Screenshot: [viewer login remained submitting](../../artifacts/browser-qa/2026-11-26T212314718Z-226106/test-results/plugin-management-acceptan-a1782-ne-states-plugin-management/test-failed-1.png).
- Browser diagnostics: [isolated run diagnostics](../../artifacts/browser-qa/2026-11-26T212314718Z-226106/test-results/plugin-management-acceptan-a1782-ne-states-plugin-management/attachments/browser-diagnostics-json-6de18d69518f522a0aebb02136c4faf83449cebc.json).

Focused frontend regression checks completed in this follow-up: `npm.cmd run typecheck` **PASS**; `npm.cmd run test:ui -- resources/js/admin/plugins` **PASS**, 2 files and 19 tests. These are not browser acceptance evidence. No plugin activation/execution occurred. Full browser acceptance remains **BLOCKED / NOT PASSED** pending diagnosis of the isolated test login/request lifecycle and the separate installed-inventory request hang; actual logout, timeline, error-state, and other browser scenarios remain unverified.
