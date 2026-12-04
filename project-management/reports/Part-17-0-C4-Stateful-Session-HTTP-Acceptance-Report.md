# Part 17.0 — C4 Stateful Session HTTP Acceptance Report

**Date:** 2026-12-02  
**Scope:** Seven approved C4 protected HTTP boundaries and authentication controls  
**C4 result:** **PASS for the seven specified HTTP cases; 1 test, 208 assertions, 0 failures, 0 skips.**  
**Part 17.0 result:** **BLOCKED pending full mandatory acceptance review.**

## Files and preflight

- Created `packages/core/plugin-runtime/tests/Feature/C4StatefulSessionHttpTest.php`.
- Created this report. No production source, configuration, Vendor, environment file, Owner Decision Register, dashboard, or generated cache file was changed.
- Project root: `C:\newserver\xampp2\htdocs\Laravel Master Core`.
- The focused C4 test file did not exist before this task.
- `bootstrap/cache/packages.php` SHA-256 before and after the run: `2b84e730f5a510ab857defaa8a6534022992549d197d1b2b274586d533affaa3`, matching the previously verified expected value. No manifest refresh was needed or performed.
- Explicit interpreter: `C:\newserver\xampp2\php\php.exe`; observed PHP version **8.4.27**.
- PHP syntax check: `No syntax errors detected` for the new test file.

## Disposable database boundary

Only the newly created file `C:\Users\mhamu\AppData\Local\Temp\part17-0-c4-session-c781d97516aa4728a21a6f091b6ce093\core-test.sqlite` was used. Its parent was checked to be unique, initially absent, and outside the project and XAMPP directories. Test-process environment explicitly set `DB_CONNECTION=sqlite`, `DB_DATABASE` to that file, `DB_URL` empty, `SESSION_DRIVER=database`, and `SESSION_CONNECTION=sqlite` before application boot. Test-process `MASTER_CORE_PLUGIN_SAFE_MODE=1` kept bootstrap in Safe Mode; workspace Runtime test source was selected without changing Vendor. The test then redirected the named `plugin_runtime` connection configuration to the same disposable file before any query and asserted that no connection had yet been resolved.

Test-only schema created in the disposable file: `users`, `sessions`, `master_core_roles`, `master_core_permissions`, `master_core_role_has_permissions`, and `master_core_model_has_roles`. No migration command was run. Fixtures were one active `App\Models\User` with a test password hash, one ordinary role, eight endpoint permission records and pivots, and the session produced by real Fortify login. No Super Admin role or personal access token was created. The `sessions` table followed the host stock migration shape; RBAC tables followed the Core migration's required columns and foreign-key relationships.

The test attached a query listener before HTTP requests. It asserted every observed query used connection name `sqlite`, that session, user, assignment and permission queries occurred, and that no Runtime Audit, general Audit, Publication or installation business table was queried. It asserted the only resolved connection was `sqlite`; `plugin_runtime` was not opened. These are test-process observations, not evidence for a production database.

## Authentication and C4 HTTP results

The test first received `401` as a guest. It fetched `/sanctum/csrf-cookie`, logged in through Fortify `POST /login`, retained the returned encrypted session cookie, cleared cached guards, and sent the cookie with stateful `Origin`/`Referer` headers on subsequent HTTP requests. It left Sanctum, `EnsureActiveUser`, route throttles, Core Gate, `AuthorizationResolver`, `RoleAssignmentResolver`, FormRequests and controllers in place. No `actingAs()`, bearer token, fake user model, Gate override, disabled middleware or mocked permission result was used. The query assertions show actual user/session/RBAC reads; the source-defined middleware path includes `EnsureActiveUser`'s persisted user reload. The listener aggregated HTTP queries rather than attributing each individual `users` query to a single middleware invocation.

| Boundary | HTTP result and response assertion |
|---|---|
| Catalog unknown query | `422`, `success=false`, `error.code=plugin_query_invalid` |
| Publication list unknown query | `422`, `errors.request.0=Unsupported fields were supplied.` |
| Publication submit unknown body field | `422`, same generic request error |
| Installation unknown body field | `422`, `error.code=plugin_install_request_invalid` |
| Configuration unknown body field | `422`, `error.code=plugin_configuration_request_invalid` |
| Runtime Lifecycle Audit unknown query | `422`, generic request error with both management and explicit Runtime Audit grants present |
| Plugin Audit Timeline unknown query | `422`, generic request error with management and Audit Logs grants present |

Each response also asserted that `DO_NOT_ECHO_C4_SENTINEL` was absent. After the seven requests, revoking the disposable Runtime Audit permission pivot produced `403` for that route; revoking the management permission pivot produced `403` for catalog. Those controls demonstrate actual persisted grants are needed. All requests stayed below route throttles; no `429` occurred.

The test bound narrow `PluginCatalog` and `PublicationRepository` mocks only to assert that catalog reads and publication listing/submission were not reached after field rejection. Authentication, active-user checks, Gate and RBAC were not mocked. Controller source checks unknown fields before installer/configuration operations; the HTTP run did not independently fingerprint all application storage files. No activation or execution path was invoked.

## Exact execution and result

The focused selection ran with process-local variables `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=<disposable file above>`, `DB_URL=''`, `SESSION_DRIVER=database`, `SESSION_CONNECTION=sqlite`, `CACHE_STORE=array`, `MASTER_CORE_PLUGIN_SAFE_MODE=1`, `PLUGIN_RUNTIME_TEST_SOURCE=workspace`, `C4_SQLITE_FILE=<same disposable file>`, and `BCRYPT_ROUNDS=4`:

```powershell
& 'C:\newserver\xampp2\php\php.exe' 'vendor/phpunit/phpunit/phpunit' --no-configuration --bootstrap 'packages/core/plugin-runtime/tests/bootstrap.php' --no-coverage --do-not-cache-result --stop-on-failure 'packages/core/plugin-runtime/tests/Feature/C4StatefulSessionHttpTest.php'
```

Output: `OK (1 test, 208 assertions)`; runtime PHP 8.4.27; 0 failures and 0 skips. The prior 33-test/132-assertion DB-free selection was **not rerun** because its precise current test list and bootstrap side effects were not revalidated in this task. Its old result remains historical evidence, not a current-run result. No broad suite was run.

## CSRF and cleanup limits

The real stateful middleware stack remained enabled and the test sent a CSRF token header. Laravel's PHPUnit environment automatically exempts CSRF token validation; this result **does not establish CSRF rejection acceptance**. No production CSRF behavior was changed.

After the PHP test process exited, the temporary root was canonically resolved again. It contained only the new `core-test.sqlite` file. That exact file and then the empty exact directory were removed with nonrecursive `Remove-Item -LiteralPath`; the directory no longer exists. No previous temp fixture or project file was deleted. The package manifest hash remained unchanged after cleanup.

## Acceptance boundary and remaining work

The seven specified C4 unknown-field HTTP cases and 401/403 controls passed under the approved stateful session test architecture. This establishes focused C4 HTTP evidence with real session authentication and persisted RBAC in isolated SQLite. It does not establish CSRF rejection, MariaDB/Oracle MySQL behavior, physical Runtime Audit persistence, release/deployment readiness, or plugin execution eligibility.

The prior Part 17.0 acceptance reports contain historical test attempts and an unintended in-memory SQLite read. Those records remain unchanged and are not relabeled by this result. A full mandatory Part 17.0 acceptance matrix must still reconcile this new C4 result with the older bounded test evidence, contract and architecture gates, and any still-unverified criteria. Until that review is complete, **Part 17.0 remains BLOCKED**. Part 17.2 remains PAUSED; P-04 remains NO-GO; plugin activation and execution remain disabled.
