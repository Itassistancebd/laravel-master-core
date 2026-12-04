# Stage 17 Local Development Environment Health Audit

**Audit date:** 2026-11-27  
**Mode:** Read-only inspection. No Composer operation, database connection, migration, service change, environment/configuration change, project source edit, or process termination was performed.

## Executive assessment

The PC has sufficient current resources and the required local PHP/Node/browser tooling for isolated development and headless browser testing. No extra software installation, upgrade, service disablement, or removal is indicated by this audit.

The outstanding Plugin System and Browser Acceptance blockers are primarily **project-source/package and test/build-state issues**, not evidence of inadequate PC resources. Two local environment cautions remain: `127.0.0.1:8000` already has a PHP listener, and ordinary `php`/Composer resolve to XAMPP1 PHP 8.3.35 while this project’s E2E runner explicitly selects XAMPP2 PHP 8.4.27. The E2E runner avoids the fixed-port conflict by reserving an ephemeral loopback port.

## Method and limits

- Read local project configuration, package metadata, build manifest/assets, PHP modules and ACLs, Playwright configuration, and the E2E runner.
- Read OS version registry values, memory via `GlobalMemoryStatusEx`, disk capacity via .NET `DriveInfo`, and TCP listeners/process images. `systeminfo.exe` and WMI/CIM returned **Access denied**; system identity is therefore reported from available registry/runtime values, and hardware/memory sampling is a point-in-time read.
- Verified PHP extensions using CLI introspection and the existing PHP 8.4 ZIP DLL with `-d extension=zip`; no database was opened.
- Verified Playwright headless launch by opening only `about:blank` in a fresh Playwright-managed context. The sandbox first returned `spawn EPERM`; the same isolated headless probe succeeded outside the sandbox and the Playwright browser was closed normally. No headed browser, user profile, desktop control, or existing debugging session was used.
- Ran `npm.cmd run typecheck` — **PASS** (`vue-tsc --noEmit`). No E2E runner or application server was started for this audit; its previous isolated test evidence is identified as historical evidence below.
- Did not run Composer commands beyond `composer --version`. No `composer validate`, `show`, `install`, `update`, or package synchronization was run.

## Environment inventory

| Area | Classification | Observation and relevance |
|---|---|---|
| OS | **WARNING** | Registry/runtime report `Win32NT 10.0.26200.0`, `DisplayVersion 25H2`, build `26200`, AMD64; `ProductName` says `Windows 10 Pro`. The product label conflicts with the modern build/release values. WMI/CIM and `systeminfo` were denied, so the precise branded OS identity was not independently confirmed. |
| System resources | **HEALTHY** | 12 logical processors; memory sample 31.9 GB total, 18.23 GB available, 42% in use; C: 478.49 GB total, 237.46 GB free. This sample does not indicate resource exhaustion explaining prior hangs. |
| PHP CLI selected by project | **HEALTHY** | `C:\newserver\xampp2\php\php.exe`, PHP **8.4.27**, x64, CLI SAPI; `.php-runtime.local.json` selects this executable and requests `zip`. `scripts/php-runtime.mjs` validates PHP 8.4+ and optional requested extensions. |
| Generic PHP resolution | **WARNING** | `Get-Command php` resolves `C:\newserver\xampp1\php\php.exe`; that directory is on PATH and XAMPP2 PHP is not. The project-local runtime file correctly pins E2E to XAMPP2 PHP 8.4.27, but unrelated shell/Composer commands can use a different PHP. |
| PHP extensions | **HEALTHY / WARNING** | PHP 8.4.27 has `pdo_sqlite`, `pdo_mysql`, `session`, `openssl`, `curl`, `mbstring`, `fileinfo`, `dom`, `xml`, and other Laravel-relevant extensions. PDO reports `mysql,sqlite`. `zip` is not loaded by default in this CLI; `php_zip.dll` exists and loading with `-d extension=zip` succeeds. The project runner’s configured extension option loads it for that runner. |
| PHP built-in web server | **HEALTHY** | PHP CLI supports `php -S`; previous isolated browser runs started their dedicated server and independently observed `/login` HTTP 200 readiness responses. The current audit did not start a server. |
| PHP session/filesystem access | **HEALTHY** | PHP native session handler is `files`, `session.save_path=C:\newserver\xampp2\tmp`; directory exists and ACL includes Modify for Authenticated Users. Laravel project session directory exists and grants the project user Modify. E2E instead uses Laravel cookie sessions. |
| Composer | **HEALTHY / WARNING** | Composer **2.10.3**, executable `C:\ProgramData\ComposerSetup\bin\composer.bat`; it reports PHP **8.3.35** at `C:\newserver\xampp1\php\php.exe`. Static installed metadata identifies Runtime 0.1.0/reference `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`; the package is present in `vendor/composer/installed.json` and `installed.php`. This verifies installed metadata, not full dependency graph health. Existing `composer.json` and `composer.lock` are dirty in the shared worktree and were preserved. |
| Node/frontend | **HEALTHY** | Node **v24.15.0**, npm **11.12.1**, Vite **7.3.8**, Vue TypeScript checker `vue-tsc` **3.3.14**. Dependencies resolve from existing `node_modules`; TypeScript check passed. |
| Build manifest | **BLOCKED** | `public/build/manifest.json` SHA-256 `2EF8CDBC9ABEAF2E90F0B25F74A86B8F06DD5B489669F9D911BD8374417962A` references existing `assets/auth-CBpgZBTN.js` (asset SHA-256 `0DBCD456E6E8EA90CFE4747BC6645E6931B72384AF02FBFB3978BE0644342BED`). That bundle still contains the static `X-CSRF-TOKEN` assignment; current `resources/js/auth.ts` SHA-256 `F521860F4C87D8BFD31E0491C9259FEB2D458644502D87C08DB1A45CE57DE416` does not. Thus the referenced assets exist, but the manifest is semantically stale relative to current source and can mask the logout source correction. |
| Playwright | **HEALTHY** | Playwright and `@playwright/test` **1.65.1** resolve. Chromium executable exists at `C:\Users\mhamu\AppData\Local\ms-playwright\chromium-1255\chrome-win64\chrome.exe`; headless Chromium **159.0.8154.6** launched and opened `about:blank`. First launch attempt was sandbox `spawn EPERM`; isolated launch succeeded when run with process-spawn permission. No additional browser package is needed. |
| Playwright configuration | **HEALTHY** | `playwright.config.ts`: Chromium, `headless:true` unless explicitly overridden, one worker, 60-second test timeout, 15-second action timeout, default base URL `127.0.0.1:8000`. E2E runner overrides base URL with an ephemeral `127.0.0.1` port, uses a unique SQLite file and isolated storage, and waits up to 30 seconds for `/login` HTTP success plus the expected auth mount point. |
| Database configuration | **WARNING** | `.env` says `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `SESSION_DRIVER=file`, and `CACHE_STORE=database`; database name and URL values were withheld. The configured local MySQL endpoint has a listener, but no connection was attempted. The E2E runner overrides connection to a unique temporary SQLite database, clears `DB_URL`, sets the Runtime named connection port to 1, and uses cookie sessions/array cache. `pdo_sqlite` and `pdo_mysql` are available. |
| Isolated SQLite evidence | **HEALTHY** | The project’s approved E2E harness has previously created and migrated disposable SQLite databases and completed targeted browser/API scenarios. This audit did not inspect or open any existing test DB. No persistent database or XAMPP MariaDB was accessed. |
| Relevant TCP listeners | **WARNING** | `127.0.0.1:8000` is occupied by XAMPP2 `php.exe`, PID **26380**. No listeners were found on 8001–8003, 5173, or 4173 in the audit sample. MySQL-named listeners were present at `0.0.0.0:3306` (PID 13112) and `127.0.0.1:3307` (PID 7248). No process was stopped; no database endpoint was contacted. |

## Runtime package parity

Installed package identity is `itassistance-bd/laravel-master-core-plugin-runtime` **0.1.0**, lock source reference `3de70dff96fa720e1ecaa47c3601261f6c9e5b9e`. Composer metadata points to the path repository `packages/core/plugin-runtime`; the installed `vendor` directory is a regular directory, not a symlink.

| File | Workspace | Installed | Result |
|---|---|---|---|
| `routes/api.php` | SHA-256 `950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039` | SHA-256 `09A6A5679374CBAE7E337214C679E92875CEDD9CBE5A98B5C75D24C2A8C1D435` | Different; workspace has the Timeline route; installed route does not. |
| `src/Bootstrap/PluginProviderMetadataGuard.php` | SHA-256 `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982` | Same SHA-256 | Identical Guard implementation. |

Recursive comparison found 73 workspace files and 67 installed files: **14 workspace files are missing or differ** in installed package, with no installed-only files. The 14 are:

- Different: `routes/api.php`; `src/Http/Controllers/PluginCatalogController.php`; `src/Installation/DataOnlyPluginInstaller.php`; `src/Installation/PluginInstallationResult.php`; `src/Installation/PluginInstallationState.php`; `tests/bootstrap.php`; `tests/Feature/PluginCatalogApiTest.php`; `tests/Unit/Installation/DataOnlyPluginInstallerTest.php`.
- Workspace-only: `src/Http/Controllers/PluginAuditTimelineController.php`; `src/Http/Requests/IndexPluginAuditEventsRequest.php`; `src/Installation/PluginInstallationRecoveryStatus.php`; `tests/Feature/PluginAuditTimelineApiTest.php`; `tests/Feature/PluginTimelineDatabaseRbacTest.php`; `tests/Unit/Installation/PluginInstallationResultTest.php`.

No Composer synchronization or package modification was attempted. The package discrepancy is a project/vendor snapshot issue, not missing local software. A separate explicit owner authorization remains required before synchronization because it writes vendor package files and uses Composer.

## Known blocker correlation

| Known problem | Classification | Evidence-based conclusion |
|---|---|---|
| Installed Runtime lacks Timeline route | **BLOCKED — project/package** | Workspace/installed route hashes differ; only workspace registers `audit-events`. The E2E test loader maps workspace providers/routes and pins the installed Guard, so its Timeline results do not prove installed package parity. PC software is not the cause. |
| Earlier PHP/Chromium navigation timeouts | **WARNING — test harness/sandbox, not resource exhaustion** | Prior isolated runs showed PHP readiness `/login` 200; current PHP executable and Chromium are installed. A current `about:blank` headless launch succeeded after sandbox `spawn EPERM`. Prior failures included wait-condition/synchronization problems and old build assets. The project runner uses a 30-second explicit HTTP readiness probe and ephemeral port. No current evidence indicates hardware starvation. |
| AuditLogger 23.7-second isolated SQLite insert | **NOT VERIFIED — cause** | A previous trace measured one `master_core_audit_events` insert at 23,699.83 ms, while later isolated runs measured roughly 7–40 ms and more recently 878–1,185 ms. It occurred against isolated SQLite, not MariaDB. Current machine resources are adequate, but no storage/AV/lock trace identifies the outlier cause. Do not attribute it to the PC or alter audit semantics without further evidence. |
| Installed inventory timeout | **WARNING — earlier test synchronization** | A prior independent installed inventory request returned HTTP 200 with the real empty inventory; the targeted UI test later passed 1/1 and left loading state. Earlier timeouts were associated with browser navigation/bootstrap synchronization and a short response deadline. This is not evidence that software is missing. Installed package `/installed` route exists in both snapshots. |
| Stale build manifest | **BLOCKED — project build state** | Current manifest references an auth bundle that still sets a static CSRF header even though source no longer does. Earlier current-source browser runs passed logout only after rebuilding current hashed assets. Rebuild the frontend from current source before browser acceptance; this does not require installing software. |
| Login/logout synchronization | **RESOLVED for focused auth tests; full suite still blocked** | The old helper could time out without proving whether a request occurred. The prior viewer logout helper also discarded its HTTP status. Current focused admin/viewer UI tests observed login 200, logout 204, and post-logout auth 401 after using the current-source bundle. Plugin Management full UI acceptance remains incomplete for separate reasons. |

## Recommendations by action class

### A. No action required

- Do not install or upgrade PHP, Composer, Node, npm, Playwright, or Chromium; all required tooling is present and the headless Chromium probe passed.
- Do not disable or remove any service/process. The MySQL listeners were not used by this audit; leave them untouched. No cache clean or package cleanup is needed.
- Continue using the dedicated isolated E2E runner for browser/API verification. It selects XAMPP2 PHP, temporary SQLite, a unique port, and isolated storage rather than the application `.env` MySQL configuration.

### B. Configuration adjustment

- **Generic PHP selection:** for manual project commands, use `C:\newserver\xampp2\php\php.exe` explicitly or the project runtime resolver. If a persistent PATH change is desired, obtain owner approval first; this audit made no PATH change. Composer currently uses XAMPP1 PHP 8.3.35, so do not infer its runtime from the project’s E2E PHP selection.
- **ZIP extension:** the DLL is installed and the project runner loads it explicitly. If ordinary PHP CLI workflows require ZIP, consider a separately approved PHP configuration adjustment; no DLL installation is required based on this evidence.
- **Build bundle:** regenerate Vite output from current source before acceptance and use the resulting manifest during the test. The current manifest is stale, although its referenced file exists. Preserve the original manifest/build state when running controlled tests.
- **Port 8000:** use the runner’s ephemeral port. If a task needs fixed port 8000, identify the current listener owner first; do not stop it blindly.

### C. Software installation required

- **None identified.**

### D. Software upgrade required

- **None identified.** Current Playwright and Chromium successfully launched headlessly; no version defect was observed.

### E. Service or port conflict requiring investigation

- Port **8000** is occupied by PHP PID 26380. This only conflicts with another app fixed to port 8000; the approved E2E runner allocates an ephemeral port. Investigate ownership if a fixed-port run is needed; no action is necessary for the current runner.
- Ports **3306** and **3307** have `mysqld` listeners. The project `.env` targets 3306, but this audit did not connect to either listener. Do not disable either service for this work; continue isolated SQLite tests and require explicit authorization before any database access.
- Vite ports **5173/4173** and alternate PHP ports **8001–8003** had no listeners at sample time.

### F. Project source or package issue, not a PC issue

- Installed Runtime is behind workspace source in 14 files and lacks the Timeline route. The Guard is byte-identical. Obtain separate explicit approval for a package-specific Composer synchronization; do not treat architecture approval as implementation approval.
- Refresh the stale Vite manifest/assets before UI verification.
- Continue targeted diagnosis of the installation UI request and the unexplained SQLite AuditLogger latency. The latter is not sufficient evidence to tune Windows, disable antivirus, or change audit semantics.
- Keep P-04 **NO-GO**, P-05/P-06 **PENDING**, and P-07 only within its exact accepted matrix.

## Final answers

1. **Is the PC environment ready?** Yes for source work and isolated headless Playwright, with the stated PHP selection, stale manifest, and occupied fixed port cautions. It is not enough to claim full Browser Acceptance while package parity and project UI assertions remain blocked.
2. **Is additional software needed?** No.
3. **Does anything need to be disabled?** No. Do not disable PHP or either MySQL service.
4. **Does anything need to be removed?** No.
5. **Which problems are project-caused?** The installed Runtime/vendor snapshot mismatch; stale Vite manifest; prior test synchronization/response waiting defects; and unresolved Plugin Management UI/API workflow behavior. The isolated SQLite latency outlier is unexplained and cannot currently be assigned to the PC or application alone.
6. **Safest next action?** Request the already documented, narrowly scoped owner authorization for Runtime package synchronization, while independently rebuilding the current frontend bundle for the next headless acceptance run. First resolve the installation UI timeout and ensure browser tests use the intended installed/workspace runtime identity; then run focused scenarios before considering the full suite.

No Git staging, commits, pushes, cleanup, deletion, Composer, vendor modification, database connection, migration, or process termination occurred during this audit. Existing worktree changes were preserved. The owner decision register and security gates were not changed.
