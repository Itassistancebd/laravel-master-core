# Stage 17 Final Browser Acceptance Blocker Resolution

**Date:** 2026-11-27  
**Status:** Focused authentication/logout blockers resolved; full Browser Acceptance remains **BLOCKED / NOT PASSED**.

## Scope and safety

This was a focused blocker investigation, not a rerun of the full acceptance suite. Playwright ran headless Chromium with a dedicated process, temporary browser context, generated `example.test` credentials, isolated temporary SQLite, and a dedicated loopback PHP server. The runner used only the existing Core migrations; no Plugin Runtime migration ran. `DB_URL` was empty and the Runtime named connection used `DB_PORT=1`. No XAMPP MariaDB, external database, production data, plugin activation/execution, Composer command, vendor edit, deployment, staging, or commit was used. Only the exact runner PHP server process was stopped.

## 1. Admin login request observation

The old browser trace showed an entered form with a disabled Sign In button and no observed `POST /login`. It did not establish whether the form had submitted or whether the request listener observed it. The test helper now checks native form validity and button enabled state before clicking, registers response observers before submission, and verifies both the login response and authenticated identity response.

In the current-source focused run, the actual browser emitted `POST /login` with HTTP **200**, followed by `GET /api/v1/auth/user` with HTTP **200** and the authenticated app shell. Generated credentials were not written to reports. The direct HTTP session test also returned CSRF cookie **204**, login **200**, and authenticated identity **200**. This resolves the prior missing-request observation for the current source bundle; it does not certify all browser acceptance scenarios.

## 2. Viewer and admin logout

The old helper called `fetch('/logout')`, discarded its HTTP status, and navigated away, so its timeout could not prove the server-side outcome. Direct HTTP testing proved that a pre-login XSRF token becomes stale after Fortify session regeneration: the stale-token logout returned **419** and the authenticated identity remained **200**. Re-reading the rotated XSRF cookie after login produced logout **204** and identity **401**.

The browser UI logout test then exposed the same **419** for both admin and viewer when served the old built `auth.ts` bundle. Source `resources/js/auth.ts` no longer sets a static `X-CSRF-TOKEN` from the initial page meta tag; it uses Axios's dynamic XSRF cookie handling. The pre-existing `public/build/manifest.json` had SHA-256 `2EF8CDBC9ABEAF2E90F0B25F74A86B8F06DD5B489669F9D911BD8374417962A` and pointed to a stale `auth-CBpgZBTN.js` asset that still contained the static token assignment. This was a stale test/runtime asset issue masking the source correction, not a failed Laravel logout route.

After building current source with `node_modules/.bin/vite.cmd build --emptyOutDir false`, the browser loaded `auth-BjAtEbdE.js`. The focused headless Playwright run passed **3/3** tests:

- Direct viewer HTTP session: CSRF **204**, login **200**, authenticated identity **200**, refreshed XSRF cookie observed, logout **204**, post-logout identity **401**.
- Admin browser UI: `POST /login` **200**, identity **200**, UI `POST /logout` **204**, post-logout identity **401**. Logout request had X-XSRF header present and no X-CSRF header.
- Viewer browser UI: same observed login/logout outcomes and header presence; no authentication rule was changed.

The browser helper now clicks the actual profile-menu Sign out action, waits on the actual POST response, records status and safe header-presence flags without token values, and verifies the protected identity endpoint after logout. This is the verified root cause for the UI logout failure: Chromium had been serving a stale generated bundle, not the changed TypeScript source.

Build safety: the existing manifest was copied to `artifacts/browser-qa/manifest-before-final-blocker-build.json`, Vite used `--emptyOutDir false`, and after tests the original manifest was restored. Its final SHA-256 matches the recorded original hash. Generated hashed assets remain in `public/build/assets`; no cleanup was performed. Type check passed: `npm.cmd run typecheck`.

## 3. Installed Runtime parity

Installed package identity is `itassistance-bd/laravel-master-core-plugin-runtime` **0.1.0**, lock source reference `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`. Package metadata states `symlink:false`; the installed vendor directory is a snapshot, not a live link to workspace source.

The E2E-only source loader maps Plugin Runtime, Audit Logs, and Roles & Permissions providers/routes to workspace source. It preserves and verifies the installed P-04 Provider Guard. Therefore tests using that loader exercise workspace route code plus the installed Guard; they do **not** establish installed-package route parity.

Exact compared route hashes:

| File | Workspace SHA-256 | Installed SHA-256 | Finding |
|---|---|---|---|
| `routes/api.php` | `950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039` | `09A6A5679374CBAE7E337214C679E92875CEDD9CBE5A98B5C75D24C2A8C1D435` | Different; workspace has `/audit-events`, installed copy does not. |

Provider Guard SHA-256 is identical in both locations: `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`, identity `itassistance-bd/laravel-master-core-plugin-runtime:provider-guard-v1`. Both installed and workspace route files include `/installed`. No Composer synchronization or vendor write was performed.

Additional differing package-source files found in the prior read-only comparison are listed in the authorization request below. Installed-package browser acceptance for the Timeline remains blocked until explicit package synchronization approval and parity verification.

## 4. Focused acceptance outcomes

| Scenario | Result | Evidence/limitation |
|---|---|---|
| Admin browser login | **PASS** | Current-source UI POST `/login` 200 and authenticated identity 200. |
| Viewer browser login | **PASS** | Viewer UI flow completed in the focused session test. |
| Viewer browser logout | **PASS** | UI POST `/logout` 204; following protected identity request 401. |
| Admin browser logout | **PASS** | UI POST `/logout` 204; following protected identity request 401. |
| Catalog API | **PASS, API only** | Authenticated `/api/v1/plugins` returned 200 in focused Plugin Management attempt; current UI suite did not finish catalog-to-detail acceptance. |
| Timeline denied without Audit Logs permission | **PASS, API only** | Viewer request to workspace-loader Timeline endpoint returned 403. The denied response was observed in browser network/server logs. |
| Timeline access with required permissions | **NOT VERIFIED** | The current focused Plugin Management browser run did not complete its Timeline access assertions. Installed package lacks the Timeline route. |
| Installed inventory | **PASS** | Prior targeted headless browser test passed 1/1: `/api/v1/plugins/installed` 200, actual empty inventory rendered, loading state cleared. It exercised workspace loader for Runtime routes, not installed package parity. |
| Plugin Management page acceptance | **BLOCKED** | Current-source focused `@plugin-management` run: 0/2 passed. One flow timed out in the test's page-evaluated installation API request at 60 seconds; the other reached viewer permission denial 403 but failed before History UI assertions. See retained report/artifacts below. |

The focused Plugin Management attempt was not the full suite. Current run ID: `2026-11-26T233940782Z-fbfb0f`; Playwright HTML report and screenshots are retained under `artifacts/browser-qa/2026-11-26T233940782Z-fbfb0f/`. The browser-runner's two failures prevent a claim of complete catalog/details/diagnostics/installation/timeline UI acceptance. A separate earlier targeted inventory run passed 1/1 under run ID `2026-11-26T232410898Z-23000c`.

## 5. Remaining blocker classification

- **Resolved product-source issue:** static CSRF header assignment in the then-built login bundle overrode dynamic, rotated XSRF token handling. Source code already removed that static assignment; updating the local built bundle for verification caused admin and viewer UI logout to pass. Authentication and CSRF validation remain enabled.
- **Resolved test/runtime issue:** existing manifest referenced a stale Vite bundle, so previous browser runs did not exercise current source. Build used non-clearing mode; original manifest was restored after verification.
- **Unresolved test/UI acceptance issue:** current focused Plugin Management spec timed out during an installation API evaluation and could not reach several intended UI assertions. It also did not reach successful Timeline access. No root cause is asserted for these failures from current evidence.
- **Installed-package mismatch / authorization blocker:** vendor Runtime snapshot lacks the workspace Timeline route and has other source differences. Synchronization requires separate owner approval because it writes package files under `vendor` and invokes Composer.
- **Security gates:** P-04 remains **NO-GO**; P-05/P-06 remain **PENDING**; P-07 retains only its exact recorded accepted matrix. No gate or Provider Guard was weakened.

## 6. Narrow package synchronization authorization request

**Decision requested:** May the operator run the existing package-specific synchronization mechanism for `itassistance-bd/laravel-master-core-plugin-runtime` so the installed `vendor` snapshot matches the current workspace package for subsequent installed-runtime acceptance?

**Recommendation:** Approve only the exact package-specific reinstall, with before/after hashes and a rollback copy. Do not authorize root dependency changes or security-gate changes.

**Files likely to change under installed vendor package** (workspace versus installed source differs):

- `routes/api.php`
- `src/Http/Controllers/PluginAuditTimelineController.php` (workspace-only)
- `src/Http/Requests/IndexPluginAuditEventsRequest.php` (workspace-only)
- `src/Installation/PluginInstallationRecoveryStatus.php` (workspace-only)
- `src/Http/Controllers/PluginCatalogController.php`
- `src/Installation/DataOnlyPluginInstaller.php`
- `src/Installation/PluginInstallationResult.php`
- `src/Installation/PluginInstallationState.php`
- `tests/bootstrap.php`
- `tests/Feature/PluginAuditTimelineApiTest.php` (workspace-only)
- `tests/Feature/PluginTimelineDatabaseRbacTest.php` (workspace-only)
- `tests/Feature/PluginCatalogApiTest.php`
- `tests/Unit/Installation/PluginInstallationResultTest.php` (workspace-only)
- `tests/Unit/Installation/DataOnlyPluginInstallerTest.php`

Exact workspace-only hashes are recorded in the previous runtime investigation and source diff; the API route hashes and Guard hash are in this report. The Guard file itself is present on both sides and hashes identically (`240930…927b982`). Acceptance must verify that it remains byte-identical after synchronization.

- **Package identity:** Composer lock package `itassistance-bd/laravel-master-core-plugin-runtime`, version `0.1.0`, source ref `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`; repository path is `packages/core/plugin-runtime`; installed copy is a non-symlink snapshot.
- **Existing synchronization mechanism:** a prior report records `composer reinstall itassistance-bd/laravel-master-core-plugin-runtime --no-interaction --no-progress --no-scripts --no-plugins` as the package-specific approach. No Composer command was run in this task.
- **Composer impact:** expected package-specific vendor reinstall and generated Composer installation metadata only. Prior recorded execution left root `composer.json` and `composer.lock` hashes unchanged. Approval should explicitly prohibit any root manifest/lock changes and halt if Composer proposes them.
- **What will not change:** root Composer files/lock, source workspace files, database/schema/migrations, audit semantics, plugin activation/execution, publisher trust, P-04 Provider Guard, or any security gate.
- **Risks:** package reinstall can replace the current installed snapshot and package metadata; broad or unexpected dependency operations would exceed this request.
- **Rollback:** first preserve an exact copy/hash inventory of the installed package directory and package installation metadata. If post-check fails, restore only that exact package snapshot and metadata using a package-specific rollback, with root Composer files/lock hashes rechecked. Do not remove unrelated vendor files.
- **Verification plan:** record root Composer hashes before/after; compare installed package source to workspace; verify Guard identity/hash unchanged; inspect registered installed `/audit-events` and `/installed` routes; run only authorized targeted installed-package API/DB-free tests and report exact results. Do not activate or execute a plugin.

This is a request for a distinct implementation authorization. It does not treat architecture approval or this current browser task as Composer/vendor authorization.

At report time, `composer.json` and `composer.lock` are already marked modified in the shared worktree with the Plugin Runtime path-package declaration and lock entry. They were not edited by this task and remain untouched; their current dirty state is preserved. A future package-sync approval must use current before/after hashes rather than assume those files are clean.

## 7. Verification commands and evidence

- `npm.cmd run typecheck` — **PASS** (`vue-tsc --noEmit`).
- `node_modules/.bin/vite.cmd build --emptyOutDir false` — **PASS**, Vite 7.3.8; 125 modules transformed. First sandbox attempt failed with `spawn EPERM`; the authorized focused build was rerun outside the sandbox. Original manifest was restored and final SHA-256 verified as `2EF8CDBC9ABEAF2E90F0B25F74A86B8F06DD5B489669F9D911BD8374417962A`.
- `npm.cmd run test:e2e -- --grep @final-acceptance-blockers` — **PASS**, 3 selected, 3 passed. Dedicated isolated SQLite; generated credentials; real headless UI for admin/viewer login and logout plus direct viewer HTTP session test.
- `npm.cmd run test:e2e -- --grep @plugin-management` — **FAIL**, 2 selected, 0 passed. Current-run ID `2026-11-26T233940782Z-fbfb0f`; details above. This focused acceptance failure was retained, not hidden by a rerun of the full suite.
- Earlier `npm.cmd run test:e2e -- --grep 'Plugin Management installed inventory page exits loading state'` — **PASS**, 1/1, recorded in the prior authentication/inventory investigation; current Runtime route loader means installed-package parity remains unproven.
- Final `git diff --check` — **PASS** (Git emitted existing CRLF normalization warnings only). Final check confirmed manifest SHA-256 `2EF8CDBC9ABEAF2E90F0B25F74A86B8F06DD5B489669F9D911BD8374417962A` and installed Guard SHA-256 `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`.
- `git diff --check` and final progress/report review should be recorded with this update.

No persistent database was accessed or modified. SQLite test databases and browser artifacts remain in isolated temporary/artifact locations. No staging, commit, push, cleanup, deletion, or deployment occurred.
