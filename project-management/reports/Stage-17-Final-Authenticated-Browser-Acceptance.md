# Stage 17 — Final Authenticated Browser Acceptance

**Date:** 2026-11-27  
**Result:** **PARTIAL — full browser acceptance NOT PASSED**

## Scope and safety

This acceptance used the authorized installed Runtime package and the existing dedicated headless Playwright runner. It used generated admin/viewer credentials, a disposable isolated SQLite database, temporary storage, and a dedicated loopback PHP server. No XAMPP MariaDB, external/production database, Runtime migration, Composer operation, vendor edit, plugin activation/execution, gate change, deployment, or workflow dispatch was performed. The runner stopped only its own PHP server (PID 2888). Browser profile and database artifacts were retained by the runner; no cleanup was performed.

## Runtime and asset identity

- Package: `itassistance-bd/laravel-master-core-plugin-runtime` **0.1.0**, source reference `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`.
- Selected E2E mode: `installed package`; resolved provider and Provider Guard were under `vendor/itassistance-bd/laravel-master-core-plugin-runtime`, not workspace Runtime source. Audit Logs and Roles & Permissions test packages resolve to workspace source.
- The installed Runtime provider registered its API routes. `routes/api.php` includes `/{pluginId}/audit-events`, protected by `can:view-audit-logs`; the browser received actual responses from installed Runtime controllers.
- Installed and workspace Runtime route SHA-256: `950806af79f1f6e53a0da7a5e429a3d0163177cf697ae1582df31da677a21039`.
- Installed Provider Guard SHA-256: `240930b6dda1c31e1ee9a8855f78903778ee908a088e9363b2309d07d927b982` (the recorded synchronized hash).
- Root `composer.json` SHA-256: `127278c594f4405a5a0c2380184b83fd350d451c0e886c53b076444823b452eb`; `composer.lock`: `0630d1460f6dac213eaDEE4c4de7dac456b82d4c9039f8f7d766dec4c26037dd` (case-insensitive hash comparison; exact captured output is also in the progress register). No Composer operation occurred in this acceptance.
- Vite build: `node_modules/.bin/vite.cmd build --emptyOutDir false` passed. Current manifest SHA-256 `865038508f095bb0aeFB710a88436092fa13d1de1de0e21f4e5af58b7b94de2f`; `resources/js/auth.ts` maps to `assets/auth-BjAtEbdE.js`, SHA-256 `fd7e90cd08e0a5fa000eBA1FD41D34FB7EAFC20644C46EFE7189E12E57660773`. The browser loaded that current authentication asset with HTTP 200. The manifest was not restored from an older copy.
- Dedicated runner migration output contained users, cache, jobs, settings, user lifecycle, notifications, Audit Logs, Roles & Permissions, categories, and role soft-delete schemas. No Plugin Runtime migration ran.

## Browser scenario results

The current installed-mode command was:

```powershell
$env:E2E_PLUGIN_RUNTIME_SOURCE='installed'; npm.cmd run test:e2e -- --grep @plugin-management
```

Result: **2 passed, 1 failed**, three selected tests, in approximately 2.8 minutes. Isolated database: `C:\Users\mhamu\AppData\Local\Temp\master-core-playwright-2tUwDL\browser-qa.sqlite`. Artifacts and HTML report: `artifacts/browser-qa/2026-11-27T005316705Z-67c795/`.

| Scenario | Result and evidence |
|---|---|
| Admin: catalog, details, diagnostics, installation rejection, real timeline, pagination | **PASS.** Catalog and installed inventory returned 200. The inert fixture displayed signature missing, publisher trust unknown, compatible dependencies, not-installed inventory, activation disabled. Details exposed blocked installation and disabled activation. A real install request was rejected with 409 `plugin_installation_blocked`, `operation_status=rejected`, `activated=false`; no package was installed. Diagnostics showed actual signature/trust status. Timeline displayed actual records produced by the isolated fixture and real rejection event; API returned pages 1 and 2, and Next obtained page 2 with 200. Screenshot attachments include catalog, diagnostics, and timeline. |
| Viewer: timeline authorization | **PARTIAL / TEST FAILED.** Direct authenticated API probe returned catalog 200 and timeline 403. The UI flow did not complete its History assertions before the 60-second Playwright test timeout. Browser diagnostics recorded expected 403 and no page JavaScript errors. Its logout cleanup did execute: POST `/logout` returned 204 and subsequent `/api/v1/auth/user` returned 401. This is not a successful UI acceptance result. |
| Admin: empty, unavailable, error timeline states and logout | **PASS.** Actual empty fixture showed the empty state. Browser-injected 503 and 500 transport responses exercised unavailable/error presentation. Logout returned 204 and the authenticated endpoint returned 401. |
| Admin and Viewer login/logout/session persistence | **PASS in the dedicated `@final-acceptance-blockers` run:** 3/3 focused scenarios passed in the earlier final blocker resolution. The current Plugin Management run also logged successful admin and viewer UI logins (POST `/login` 200, authenticated identity 200), and admin logout. |
| Plugin catalog search/filter | **NOT VERIFIED.** No stable browser assertion was completed for search/filter behavior. |
| Viewer without Plugin Management permission; broader combined permission matrix; cross-plugin leakage and timeline filters | **NOT VERIFIED in browser.** Existing DB-backed RBAC HTTP tests are separate evidence and do not substitute for browser acceptance. |
| Successful installation/recovery UI | **NOT VERIFIED.** Safe unsigned/untrusted fixture was rejected before installation; activation/execution remained disabled. |

The latest run's diagnostics JSON is retained at `artifacts/browser-qa/2026-11-27T005316705Z-67c795/test-results/plugin-management-acceptan-079f4-striction-plugin-management/attachments/browser-diagnostics-json-bedc342ab10b3d264ea192320a54c6a5d95c8afc.json`. It recorded zero `pageErrors`; expected HTTP 401/403 authorization responses; and one `net::ERR_ABORTED` while `/api/v1/settings/public` was interrupted during navigation. Console “Failed to load resource” entries corresponded to expected 401/403 responses. The Viewer test timeout itself remains unresolved, so the acceptance criterion requiring no unexplained pending requests is not met.

## Regression checks

- `npm.cmd run typecheck` — **PASS** (`vue-tsc --noEmit`).
- `npm.cmd run test:ui -- resources/js/admin/plugins` — first sandboxed attempt failed to start esbuild with `spawn EPERM`; escalation retry passed: **2 files, 19 tests**.
- Focused PHP regression command:

  ```powershell
  & 'C:\newserver\xampp2\php\php.exe' vendor/bin/phpunit --configuration packages/core/plugin-runtime/phpunit.xml --filter 'PluginInstallationResultTest|PluginProviderMetadataGuardTest' --no-coverage --cache-directory "$env:TEMP\lmc-final-browser-phpunit" --do-not-cache-result
  ```

  **PASS:** 16 tests, 36 assertions, 1 skip. The skip is symlink-dependent and unsupported by this Windows filesystem.
- Vite build — **PASS**, with fresh manifest and current auth bundle as identified above.
- The current E2E attempt itself began with sandbox `spawn EPERM` when the PHP runtime check launched PHP; the existing command succeeded on its authorized isolated-process retry. The browser suite then produced the 2/3 result above.
- Existing PSR-4 warning from the prior targeted package synchronization concerns `tests/e2e/RequestLifecycleTraceMiddleware.php` declaring `MasterCore\E2E\RequestLifecycleTraceMiddleware` while root Composer maps `Tests\` to `tests/`. It was inspected separately and left unchanged; no Composer operation was run to suppress it.

## Disposition

The installed package, synchronized Timeline route, Provider Guard, and current frontend assets were exercised. Admin and Viewer authentication, catalog/details/diagnostics, rejected installation semantics, timeline records/pagination, empty/unavailable/error states, and admin logout have meaningful passing evidence. However, the current Viewer management UI test timed out, and search/filter, successful installation/recovery, and some authorization matrix cases were not verified in the browser. **Do not mark authenticated browser acceptance as passed.**

P-04 remains **NO-GO**; P-05/P-06 remain **PENDING**; P-07 retains its exact accepted scope. Plugin activation and execution remain disabled. No code or authorization scope was expanded as part of acceptance.
