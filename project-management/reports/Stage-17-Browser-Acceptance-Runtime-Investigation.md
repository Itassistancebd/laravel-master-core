# Stage 17 Browser Acceptance Runtime Investigation

**Date:** 2026-11-27  
**Status:** Login/logout smoke is reproducible; full Plugin Management browser acceptance remains **BLOCKED / NOT PASSED**.

## Scope and safety

This investigation used the existing Playwright runner, a dedicated headless Chromium process, generated `example.test` credentials, and unique temporary SQLite files. It did not use XAMPP MariaDB, production/external databases, a personal browser profile, desktop input control, Plugin Runtime migrations, Composer, vendor edits, plugin activation/execution, deployment, or workflow dispatch. The runner's migration output contained the existing Core migrations only. It retained SQLite and browser artifacts under their temporary/artifact paths; no cleanup or destructive operation was performed. Only the exact child PHP server created by each runner was stopped by its runner. Playwright closed its own Chromium process.

P-04 remains **NO-GO**; P-05/P-06 remain **PENDING**; P-07 retains its exact accepted scope.

## Runtime and package identity

The installed package metadata reports `itassistance-bd/laravel-master-core-plugin-runtime` version `0.1.0`, source reference `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`, copied at `vendor/itassistance-bd/laravel-master-core-plugin-runtime`. Its API route file SHA-256 is `09A6A5679374CBAE7E337214C679E92875CEDD9CBE5A98B5C75D24C2A8C1D435` and does **not** register `/{pluginId}/audit-events`.

The current workspace Runtime at `packages/core/plugin-runtime` has route file SHA-256 `950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039` and does register that timeline route. The installed package is therefore a stale copied snapshot relative to current workspace source for this route. The evidence does not establish whether the copy is intentionally pinned or simply not synchronized since the workspace change.

The test-only `tests/e2e/autoload-workspace-packages.php` explicitly maps Runtime, Audit Logs, and Roles & Permissions class paths to workspace source. The browser app's providers/routes are consequently workspace code during this runner, not the installed Runtime package. The runner now emits this identity before migration/test setup. Tests using the loader must be described as workspace-source tests; they are not representative of the installed Runtime package's route surface.

The loader preserves the installed P-04 Provider Guard. The Runtime provider resolves from the workspace, while `PluginProviderMetadataGuard` resolves from the installed vendor package. Both guard files have identical SHA-256 `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`; implementation ID: `itassistance-bd/laravel-master-core-plugin-runtime:provider-guard-v1`. The identity reporter fails closed if the guard path/hash or expected source mapping differs. No guard was weakened or bypassed.

No Composer synchronization was run because Composer/vendor changes are outside the current authorization. A historical package-specific synchronization mechanism exists in the Stage 17 Batch 2F report, but this task did not execute it. Installed-package parity remains unresolved pending separate authorization or owner direction.

## Asset identity and stale manifest

The initial browser app served stale built assets: the manifest pointed to older hashed bundles while current workspace `resources/js/admin/AdminShell.vue` and Plugin Management route source were newer. The stale admin bundle lacked the Plugin Management navigation feature; the current already-existing hashed bundle contained it. This explains the missing navigation observed with the old bundle, independently of the installed Runtime route mismatch.

With the owner's existing browser authorization, a current Vite build succeeded using `node_modules/.bin/vite.cmd build --emptyOutDir false`. The run used current manifest assets (`admin-riwPVpLT.js`, `auth-BG07G4My.js`, `admin-DH2S-dYY.css`). The prior manifest was backed up before the run and restored in `finally`. Before/after SHA-256 for `public/build/manifest.json` and the saved original are both `2EF8CDBC9ABEAF2E90F0B25F74A86B8F06DD5B489669F9D911BD8374417962A7`. The build did not empty the output directory. Current built bundles remain as local generated assets; no product source was changed for this investigation.

## Dedicated server and navigation findings

The test runner uses `C:\newserver\xampp2\php\php.exe` (PHP 8.4.27), binds an ephemeral port to `127.0.0.1`, and starts one dedicated PHP built-in server child with a unique temporary router, cookie, cache/view/storage paths, generated test credentials, and a unique SQLite file. It logs the child PID, readiness response, per-request status/duration, and exact child shutdown. Readiness consumes the response body before Chromium starts. The isolated server does not use XAMPP MariaDB or an external DB.

Across three repeated smoke invocations, each selected two scenarios and passed **2/2**: administrator login, authenticated app, logout, then protected auth endpoint returns 401; viewer login and authenticated auth endpoint returns 200. One retained representative run:

- Artifact directory: `artifacts/browser-qa/2026-11-26T215007543Z-f14faa/`.
- Temporary SQLite: `C:\Users\mhamu\AppData\Local\Temp\master-core-playwright-GnbEZ4\browser-qa.sqlite`.
- Dedicated PHP server PID **24664**, loopback port **50788**; shutdown via runner's child handle with SIGTERM.
- Dedicated headless Chromium PID **24024**; Playwright exited it normally (code 0). No existing browser profile/session was used.
- `GET /login` returned **200**; readiness measurements across runs were approximately **1.9–3.4 seconds**. PHP per-request log measurements were typically about **1.7–2.4 seconds**.
- Auth flow observed `GET /api/v1/auth/user` **401** before authentication, `GET /sanctum/csrf-cookie` **204**, `POST /login` **200**, authenticated `/api/v1/auth/user` **200**, and authenticated dashboard **200**. Logout returned **204**, followed by protected auth endpoint **401**.

The original navigation timeout was not caused by `/login` failing to respond: direct readiness and repeated browser navigation return the expected login page. The stable synchronization now waits for `DOMContentLoaded` on login navigation and for the actual successful authenticated-user API response after submit, instead of waiting for a full `load` lifecycle that can be held by unrelated resources. The runner independently verifies server readiness before opening Chromium. The smoke's repeated results establish this corrected test path, not full application acceptance.

## Targeted Plugin Management run after smoke stabilization

After the smoke tests passed, the two tests selected by `npm.cmd run test:e2e -- --grep '@plugin-management'` were run with current built assets and the isolated workspace-source loader. The final run used temporary SQLite `C:\Users\mhamu\AppData\Local\Temp\master-core-playwright-BxNav9\browser-qa.sqlite`, dedicated PHP PID **24832**, loopback port **53638**, and a headless Playwright worker. The readiness GET `/login` returned **200 in 2,884 ms**. The only migrations shown were the ten existing Core migrations; no Runtime migration ran. The runner stopped PID 24832 and restored the manifest byte-for-byte (hash above).

Result: **2 selected, 0 passed, 2 failed**. These failures prevent acceptance:

1. The administrator test failed waiting for the catalog response. The browser diagnostics contain pre-authentication **401** responses, no page errors, and no request failures. The PHP log showed login-page/assets, expected unauthenticated calls, and CSRF-cookie **204**, but no `POST /login` before the wait expired. The failure screenshot shows the login form and a disabled submit button. The exact cause of the missing login POST in this test remains unconfirmed. This is intermittent relative to the successful repeated smoke path and is not evidence of a product authentication defect.
2. The viewer authenticated successfully, received catalog **200**, and the timeline authorization probe returned **403**. The browser rendered the empty Plugin fixture detail and received detail/configuration **200**. The test then timed out while its logout helper awaited browser-side fetch; no completed logout/CSRF request appears after that point in the PHP log. The exact cause is unresolved. Browser diagnostics show expected pre-authentication 401 and timeline 403, one aborted settings request, and no page errors.

The first observed test-harness issues were also corrected: API response listeners now begin before the possible post-login redirect (which can initiate catalog requests before a later navigation click), and the viewer test clears the timeline request list after its deliberate direct 403 authorization probe so it only checks UI-generated calls. These corrections did not make the latest broad run pass. No acceptance claim is inferred from API responses or screenshots alone.

Retained final-run evidence:

- `artifacts/browser-qa/2026-11-26T221517193Z-0a4038/test-results/` includes both failure screenshots, diagnostics JSON attachments, and Playwright error-context files.
- PHP server startup/readiness/request/shutdown details are in the runner output for the final run.
- Earlier broad attempt `artifacts/browser-qa/2026-11-26T221057023Z-89da3c/` also had 2 failures; its permissions/timeline assertion included the explicit API probe until the test correction above.

## Checks and disposition

- Repeated isolated headless login/logout smoke: **PASS, 2/2 each in three runs**.
- Current-source Vite build: **PASS** outside the sandbox after the sandboxed build attempt returned `spawn EPERM`; manifest restoration hash verified.
- `npm.cmd run typecheck`: **PASS**.
- `node --check scripts/run-playwright-e2e.mjs`: **PASS**.
- `C:\newserver\xampp2\php\php.exe -l tests/e2e/report-runtime-source-identity.php`: **PASS**, no syntax errors.
- `git diff --check`: **PASS**; Git emitted line-ending normalization warnings for pre-existing modified files only.
- Plugin Management browser scenarios: **BLOCKED / NOT PASSED**. Catalog/detail/diagnostics/installation-result/timeline UI acceptance, full auth/permission matrix, empty/unavailable/error states, pagination, and browser-level logout are not accepted by this run. Some APIs and pages were reached, but both tests failed before completing their assertions.

No product-code change, migration, persistent database access, Composer/vendor edit, activation, execution, gate change, deployment, staging, commit, push, cleanup, or deletion was performed. The only test harness changes are in `scripts/run-playwright-e2e.mjs`, `tests/e2e/report-runtime-source-identity.php`, `tests/browser/support.ts`, `tests/browser/runtime-navigation-smoke.spec.ts`, and `tests/browser/plugin-management-acceptance.spec.ts`; the latter additionally records the two response-listener/request-accounting corrections described above. Existing worktree edits were preserved.

## Next safe step

Keep the full browser acceptance marked **BLOCKED / NOT PASSED**. Diagnose the intermittent login submit and browser-side logout stalls using the retained network/page evidence, without increasing timeouts absent evidence. Separately obtain owner authorization before synchronizing the installed Runtime package or modifying vendor state. Any later browser run must log whether it tests installed package code or workspace source; the current loader tests workspace Runtime while preserving the exact installed P-04 guard. P-04/P-05/P-06/P-07 remain unchanged.
