# Part 17.0 — C4 Stateful Session Test Feasibility

**Review date:** 2026-12-02  
**Task type:** Read-only source and architecture investigation  
**Recommendation:** **FEASIBLE WITH CONDITIONS**  
**Acceptance status:** No C4 test was created or run; Part 17.0 remains BLOCKED.

## Executive finding

The repository's approved authentication mode is Sanctum's same-origin stateful session path. Laravel's `web` guard uses the configured Eloquent `App\Models\User`; Fortify authenticates credentials through that provider and stores the authenticated user in the session. `bootstrap/app.php` enables Sanctum's `statefulApi()` middleware. Plugin Runtime endpoints use `auth:sanctum`, so an actual login followed by a same-origin API request can exercise the real Sanctum stateful middleware without `HasApiTokens`, bearer tokens, `actingAs()`, an alternate user model, or mocked authorization.

The C4 request-validation cases are technically reachable after this login flow. A database-backed session driver can persist the login across simulated HTTP requests using only the disposable SQLite database. In addition to the already identified `users` and four Core RBAC tables, that approach requires a test-only `sessions` table and session record writes. The previously approved C4 SQLite schema was bearer-oriented and did not include `sessions`; the scope should therefore be explicitly amended to authorize the session-based strategy and that exact test-only table/fixture. Alternatively, the test process could use Laravel's `array` session driver, but that is weaker evidence for persistence across requests and differs from the application's default database session configuration.

Stateful mutating HTTP requests also require the normal CSRF-cookie/header sequence. Laravel's standard PHPUnit testing environment automatically exempts CSRF token validation; therefore a C4 suite can exercise the stateful middleware stack and supply normal CSRF headers, but cannot claim that CSRF rejection itself was verified. C4 unknown-field acceptance does not require a CSRF-security claim. If that claim is required, it needs a separate non-PHPUnit/browser acceptance method.

## Actual authentication architecture

### Configured user and guards

- `config/auth.php` defines default guard `web`, whose driver is `session` and provider is `users`.
- Provider `users` uses Eloquent and `env('AUTH_MODEL', User::class)`. `App\Models\User` is the checked-in default. As recorded in the preceding read-only assessment, no `AUTH_MODEL` setting was found in the checked-in `.env` or inspection shell. A separately running web-server environment was not inspected.
- `app/Models/User.php` extends Laravel `Authenticatable`, implements `MustVerifyEmail`, and uses `HasFactory`, `Notifiable`, and `SoftDeletes`. It casts `is_active` to boolean and does not use Sanctum `HasApiTokens`.
- Project `config/sanctum.php` is absent. Sanctum package defaults set `guard` to `['web']`, and the stateful-domain default includes `localhost`, `localhost:3000`, `127.0.0.1`, `127.0.0.1:8000`, `::1`, and the current application URL/port. Do not assume a live Apache process uses these defaults without runtime evidence.
- Sanctum bearer support remains explicitly outside Phase 4 architecture. This feasibility path does not add it.

### Real login/session flow

1. Core Auth's `AuthenticationServiceProvider` loads Fortify routes and configures `Fortify::authenticateUsing()` to use Fortify's configured `web` guard and its configured Eloquent user provider.
2. Fortify's login route is `POST /login`, using the `web` middleware group and the configured `master-core-auth-login` rate limiter. The provider validates credentials, then delegates eligibility to `LoginEligibility`; User Management binds this to `HostUserLoginEligibility`, which requires an Eloquent model with SoftDeletes support and `is_active=true`.
3. On success, Fortify's authenticated-session controller logs the user into the session guard. Core's `LoginResponse` returns the established JSON redirect response for JSON requests. The login flow rotates the session ID as documented in Phase 4.
4. The test client retains the returned session cookie and sends it on the subsequent API request. It must use a host/origin listed in `sanctum.stateful` (for example `localhost` under the package default) and send `Origin` or `Referer`; Sanctum prefers `Referer` when both exist.
5. `EnsureFrontendRequestsAreStateful` wraps requests matching the stateful host with cookie encryption, queued-cookie handling, `StartSession`, CSRF validation, and session authentication middleware. Sanctum's `auth:sanctum` request guard first checks its configured `web` guard, so the cookie-backed session authenticates the existing `App\Models\User` without `HasApiTokens`.
6. User Management appends `EnsureActiveUser` to the API middleware group. It reloads the authenticated model by key and rejects inactive, missing, or soft-deleted users before the route-level permission gate.
7. The route's `can:` middleware invokes the existing Laravel Gate `before` resolver registered by Roles & Permissions. `AuthorizationResolver` consults `PermissionRegistry`; `RoleAssignmentResolver` reads actual persisted role assignments and permission grants. Runtime Audit has a separate explicit-assignment requirement.
8. Controller dispatch and FormRequest/controller field validation then handle the unknown-field request. A valid grant therefore reaches the same real Plugin Runtime route and request-validation behavior as production.

This order and behavior are source-derived; this investigation did not boot the application or make an HTTP request.

## Minimum disposable SQLite schema and fixtures

For the recommended database-backed session test, use only the newly authorized, unique file-backed SQLite database. Configure the test process before first DB resolution so both the default connection and session connection point to that SQLite file. Do not consult or fall back to `.env` database settings.

| Table | Need and source basis |
|---|---|
| `users` | Exact host user table from Laravel's initial migration: integer primary ID, name, unique email, nullable email verification timestamp, password, remember token, timestamps. Add `is_active` boolean default true and nullable `deleted_at` plus indexes as in `packages/core/user-management/database/migrations/2026_11_15_000000_add_account_lifecycle_columns_to_users_table.php`. |
| `sessions` | Required when using the default `SESSION_DRIVER=database` behavior for a real persisted session. Use the exact stock Laravel session schema: string primary `id`, nullable indexed `user_id`, nullable `ip_address` (45), nullable `user_agent`, `payload`, indexed integer `last_activity`. The existing host migration defines this table. Point `SESSION_CONNECTION` to the disposable default SQLite connection if a session connection is explicitly configured in the test process. |
| `master_core_roles` | Exact four-table Core RBAC schema from `packages/core/roles-permissions/database/migrations/2026_11_16_000000_create_master_core_roles_permissions_tables.php`. |
| `master_core_permissions` | Same migration; only needed registered abilities should be seeded. |
| `master_core_role_has_permissions` | Same migration; grants the minimum endpoint abilities to the ordinary test role. |
| `master_core_model_has_roles` | Same migration; associates the configured user's morph type and ID to the ordinary role. |

Do **not** create `personal_access_tokens`, `password_reset_tokens`, or any Runtime/Publication/Audit table for this C4 path. The supported login path only needs the user password and active-state lookup. Password reset, email verification, and token issuance are not used.

Use one active ordinary user with a test-only password hash, one ordinary role, and explicit permission rows for the routes under test: `view-plugin-management`; publication list grants `view-plugin-publications` and `view-plugin-publication-history`; submit requires `submit-plugin-publications`; install requires `manage-plugin-installations`; configuration update requires `manage-plugin-configuration`; Runtime Audit additionally requires explicit `view-plugin-runtime-audit`; Plugin Audit Timeline additionally requires `view-audit-logs`. A negative permission control can temporarily remove and restore the relevant pivot grant in the disposable database. No Super Admin assignment is needed.

If the test harness selects the existing PHPUnit `SESSION_DRIVER=array` setting instead, no SQLite `sessions` table is needed; the array handler retains state only in the current process. That alternative must not be described as evidence of durable database sessions.

## C4 test feasibility and request requirements

All seven C4 unknown-field routes are feasible after the real session login and persisted RBAC grants:

| C4 request | Real route/security path | Request validation reached |
|---|---|---|
| Catalog unknown query | Session-authenticated Sanctum → active user → `view-plugin-management` → route throttle | Yes; current catalog-specific 422 response |
| Publication list unknown query | Same, plus `view-plugin-publications` and `view-plugin-publication-history` | Yes; generic unsupported-field 422 |
| Publication submit with unknown body field | Session-authenticated Sanctum → active user → `submit-plugin-publications` → throttle | Yes; generic unsupported-field 422 |
| Installation with unknown body field | Session-authenticated Sanctum → active user → `manage-plugin-installations` → throttle | Yes; current installation 422 response |
| Configuration update with unknown body field | Session-authenticated Sanctum → active user → `manage-plugin-configuration` → throttle | Yes; current configuration 422 response |
| Runtime Audit unknown query | Session-authenticated Sanctum → active user → management and explicit Runtime Audit grants → throttle | Yes; generic unsupported-field 422 before Runtime connection access |
| Plugin Audit Timeline unknown query | Session-authenticated Sanctum → active user → management and `view-audit-logs` grants → throttle | Yes; generic unsupported-field 422 before AuditEvent query |

The existing C4 checks remain applicable: exact endpoint-specific 422 response shape; sentinel not echoed; required permission boundary reached; narrow business-service expectations show no operation after validation rejection; no Runtime/Publication/installation/audit business table queries or writes; no `plugin_runtime` connection opened; 401 guest and 403 missing-grant controls; Runtime Audit explicit grant denial/acceptance; rate limiting remains enabled; and the existing 33-test/132-assertion DB-free suite remains a separate regression run.

### Session, cookie, Origin/Referer, CSRF, and throttling

- Set the test request host and `Origin`/`Referer` to a stateful-domain value. The package defaults include `localhost`; use the exact configured/default host and do not wildcard domains.
- Obtain the CSRF cookie through `/sanctum/csrf-cookie`, then carry the session and XSRF cookies from the real login response. Send the matching `X-XSRF-TOKEN` header on Fortify login and stateful API `POST`/`PUT` requests. GET requests do not require a CSRF token, but must still carry the stateful host and session cookie to exercise session authentication.
- The Phase 4 integration contract requires CSRF for state-changing browser requests; Fortify login also uses `web` middleware. The Laravel PHPUnit environment bypasses CSRF token enforcement by its normal testing behavior. Supplying the normal cookie/header sequence is appropriate for this C4 suite, but CSRF rejection itself remains unverified. Do not alter middleware to force a different result.
- Use the database session driver against the disposable file to demonstrate a session stored and loaded across requests. If a session connection is set explicitly, point it only at that file. No session-store connection may resolve to an application database.
- Keep route throttles enabled. The Plugin Runtime routes apply 30/minute to management reads and 10/minute to submit/install/configuration routes. Core login applies five/minute per username/IP and fifty/minute per IP. Use a test-local array cache if authorized to isolate limiter counters; reset only test-process limiter state between test cases.
- Sanctum's stateful middleware forces secure session-cookie attributes `HttpOnly=true` and `SameSite=lax`; whether `Secure` is set depends on the test-local HTTPS/session configuration. The localhost test transport should be internally consistent and must not weaken production configuration. No cookie or session identifiers should be printed in reports.

## Comparison with the previously authorized bearer-token setup

| Concern | Previously authorized bearer setup | Proposed stateful-session setup |
|---|---|---|
| Authentication prerequisite | Requires `HasApiTokens` on configured User, which conflicts with Phase 4 policy | Uses configured session guard and current User model as designed |
| Token table | `personal_access_tokens` fixture/table would be needed; prohibited by Phase 4 design | Not used |
| Session table | Not needed for bearer auth | Needed for database-backed session driver; can be avoided only with test-process array session storage |
| Middleware | `auth:sanctum` plus bearer token resolution | `auth:sanctum` plus stateful frontend middleware, cookies, session guard, and `EnsureActiveUser` |
| Session and CSRF behavior | Not exercised | Login and same-origin session are exercised; PHPunit CSRF enforcement remains automatically exempt |
| Applicable C4 tests | Route, RBAC, unknown field, response, and no-business-side-effect assertions | Same request cases and assertions; replace bearer construction with real login/session/cookie setup |
| Required scope clarification | Existing plan authorized token-specific schema and DML, but not production token support | Amend test strategy to session auth; authorize exact disposable `sessions` DDL and session fixture DML if database-backed session is selected |

The earlier disposable SQLite authorization is sufficient for the already named users and RBAC fixtures, and its general authorization allows test-only DDL/DML in a disposable file. However, the specific prior schema list was bearer-oriented and did not enumerate `sessions`; because the session design also changes the authentication strategy, obtain an explicit scope amendment confirming `POST /login`-based stateful authentication and the `sessions` test table/records before implementing/running it. No production session schema change is proposed; the table is already part of the host's stock migration contract.

## Security risks and mitigations

- **Authentication shortcut risk:** avoid `actingAs()`, direct guard `setUser()`, mocked user providers, fake auth middleware, and test-only user subclasses. Seed the configured `App\Models\User` in the isolated schema and authenticate through the real login route.
- **Wrong-origin session risk:** use a specific stateful host matching Sanctum's configured domain rules and verify middleware path from source. Do not use wildcard stateful domains.
- **Cross-target persistence risk:** route both default database and session connection to the exact disposable SQLite file before the first database resolution. A query listener must confirm no other connection name or target is used.
- **Login throttle / API throttle risk:** include bounded requests and test-local rate-limit storage; any `429` is a failure requiring stop, not a reason to disable throttling.
- **CSRF evidence overclaim:** PHPunit's automatic CSRF exemption means this suite cannot establish CSRF rejection. Keep Phase 4 CSRF middleware unchanged; separately verify CSRF behavior only under a suitable authorized browser/runtime procedure if needed.
- **Cookie and credential disclosure:** never print password, cookie, session ID, XSRF token, or request authorization headers.
- **Unexpected side effects:** use narrow spies only for post-validation business services; keep the real auth, session, active-user, Gate, and RBAC database path intact.

## Owner authorization and prerequisites

No new production authentication or schema change is needed to use stateful sessions. The test itself is still a meaningful change from the previously specified bearer-token C4 strategy. Before the C4 implementation/test task resumes, record explicit owner authorization for the following scoped adjustment:

> **APPROVED — For Part 17.0 C4 HTTP acceptance only, replace the Sanctum bearer-token setup with the existing architecture-approved Fortify login and Sanctum stateful-session path using the configured `App\\Models\\User`. Authorize creation/use of the `sessions` table and session records only inside the already designated unique disposable SQLite test database, together with the previously authorized users and RBAC fixtures. Keep real HTTP routing, login, Sanctum stateful middleware, `EnsureActiveUser`, throttles, Core Gate/RBAC, FormRequests and controllers active. Do not add `HasApiTokens`, personal-access-token persistence, bearer issuance, production schema/source changes, or any production database access.**

If the earlier broad DDL/DML authorization is deemed sufficient for the disposable `sessions` table, the owner still needs to approve the test-strategy change from bearer token to real session login. This assessment records no approval and authorizes no implementation. No Owner Decision Register or roadmap status was changed.

## Evidence limits and final status

- Current source and documentation establish the supported design and a technically valid request path. No app boot, database connection, SQL, test, or runtime session experiment was performed.
- Actual live environment values for Apache's `AUTH_MODEL`, `SESSION_DRIVER`, `SESSION_CONNECTION`, stateful domains, cookie security, and limiter/cache backends were not inspected. The recommended test must set its own isolated process configuration and must not infer production runtime values from PHPUnit defaults.
- Full C4 HTTP acceptance remains **NOT RUN**. CSRF token rejection evidence remains outside this PHPUnit-based C4 proposal.
- **Feasibility verdict: FEASIBLE WITH CONDITIONS.** Obtain the strategy/schema scope amendment, then implement and run only the authorized focused tests. Part 17.0 remains **BLOCKED** until all mandatory acceptance evidence passes and is recorded. Part 17.2 remains paused; P-04 remains **NO-GO**; plugin activation and execution remain disabled.
