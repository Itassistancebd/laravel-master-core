# Part 17.0 — Protected HTTP Regression Test Architecture Assessment

**Review date:** 2026-12-02  
**Baseline:** `project-management/reports/Part-17-0-Complete-Evidence-Reconstruction-Audit.md`  
**Task type:** Read-only architecture assessment  
**Verdict:** No test strategy was executed; Part 17.0 remains **BLOCKED** pending accepted C4 HTTP evidence.

## Executive recommendation

Use **Strategy A: actual HTTP feature tests against a uniquely named, disposable, file-backed SQLite database**, provisioned only for the test run and located outside the repository and all application/release directories. Keep the real Laravel route stack, Sanctum authentication, `EnsureActiveUser`, `can:` middleware, Core `AuthorizationResolver`, `RoleAssignmentResolver`, FormRequests/controllers, and request guards. Seed the minimum active user and explicit role grants needed for each endpoint. Use a non-stateful bearer-token request and an array cache for rate limiting so the session/cache path does not introduce unrelated database dependencies.

This is the only compared strategy that can demonstrate the complete protected route path with actual authorization assignment queries rather than canned grant answers. A disposable database is therefore **necessary for full-path authorization acceptance under the current architecture**. A direct FormRequest test or HTTP test with mocked grants can provide useful narrower evidence, but cannot replace that acceptance claim.

This assessment did not run tests or connect to any database. The recommended test creation/execution, including DDL/DML in the disposable file and its eventual cleanup, requires a separate explicit implementation/test authorization defining the exact temporary path and operations. No production or project database is part of the recommendation.

## 1. Current source and middleware order

### API group expansion and priority

Current source establishes the following route stack:

1. `bootstrap/app.php` calls `Middleware::statefulApi()`. Laravel's API group therefore begins with Sanctum's `EnsureFrontendRequestsAreStateful` middleware. It applies frontend session/cookie handling only when the request matches a configured stateful domain.
2. `packages/core/user-management/src/Providers/UserManagementServiceProvider.php` appends `EnsureActiveUser` to the finalized `api` middleware group in its `booted` callback. It is present on Plugin Runtime API routes.
3. Plugin Runtime routes declare `auth:sanctum`, one or more `can:<ability>` middleware entries, and explicit `throttle:<limit>,1` entries.
4. Laravel 12's default HTTP Kernel priority places `AuthenticatesRequests` before `ThrottleRequests`, `SubstituteBindings`, and `Authorize`. `Router::gatherRouteMiddleware()` resolves the group/aliases and priority-sorts the flattened stack. For these routes, the source-derived order is:

   `EnsureFrontendRequestsAreStateful` → `auth:sanctum` → explicit route throttle → `SubstituteBindings` → `EnsureActiveUser` → `can:` authorization middleware → controller dispatch/FormRequest resolution → controller method.

   `EnsureActiveUser` is not in the priority map; its API-group position is after `SubstituteBindings` and before route-level `can:` entries. The route ID parameters are strings constrained by route regexes, not Eloquent model bindings.

The order above is derived from current app/package source and installed Laravel framework source; no request was executed to inspect a live expanded middleware stack.

### Endpoint-by-endpoint middleware

| Endpoint family | Route middleware declared in `packages/core/plugin-runtime/routes/api.php` | Permission gates reached before request field validation |
|---|---|---|
| Catalog list, installed, detail, configuration GET, contributions | `api`, `auth:sanctum`, `can:view-plugin-management`, `throttle:30,1` | `view-plugin-management` |
| Plugin Audit Timeline filters | Common catalog group plus `can:view-audit-logs` | `view-plugin-management`, then `view-audit-logs` |
| Runtime Lifecycle Audit filters | Common catalog group plus `can:view-plugin-runtime-audit` | `view-plugin-management`, then `view-plugin-runtime-audit` |
| Publication list/show | Common catalog group plus `can:view-plugin-publications` and `can:view-plugin-publication-history` | `view-plugin-management`, `view-plugin-publications`, `view-plugin-publication-history` |
| Publication submit | `api`, `auth:sanctum`, `can:submit-plugin-publications`, `throttle:10,1` | `submit-plugin-publications` |
| Publication review/approve/reject/revoke | `api`, `auth:sanctum`, `throttle:10,1`, and action-specific `can:` | The action permission: `review-plugin-publications`, `approve-plugin-publications`, `reject-plugin-publications`, or `revoke-plugin-publications` |
| Installation | `api`, `auth:sanctum`, `can:manage-plugin-installations`, `throttle:10,1` | `manage-plugin-installations` |
| Configuration update | `api`, `auth:sanctum`, `can:manage-plugin-configuration`, `throttle:10,1` | `manage-plugin-configuration` |

The route declaration order places `can:` before explicit `throttle`; framework priority moves throttling ahead of authorization. Avoid sending enough repeated requests to hit the rate limit. Do not remove throttle middleware in the acceptance tests.

## 2. Complete request and authorization path

### Authentication and active-user check

- `auth:sanctum` resolves the Sanctum guard. With a normal bearer token and no already-authenticated configured web guard, Sanctum looks up the token through its configured personal-access-token model (normally `personal_access_tokens`) and loads the tokenable user. That uses the model's configured database connection.
- `EnsureActiveUser::handle()` then refreshes a model user using `newQuery()->find($user->getAuthIdentifier())`. This performs a user-table read (normally `users`, but the exact model/table is host-configured). A missing/inactive row is rejected; it does not rely on a stale in-memory `is_active` value.
- The existing feature tests commonly use `actingAs()` and/or disable `EnsureActiveUser`. Such a test invokes route middleware but does not fully verify bearer-token persistence or active-user refresh. The proposed acceptance test must leave `EnsureActiveUser` enabled and use an active persisted test user.

### Authorization lookup and prior SQLite failure

`RolesPermissionsServiceProvider::boot()` registers a `Gate::before` callback that delegates to `AuthorizationResolver::resolve()`. `Authorize::handle()` invokes the Gate for the route's `can:` ability.

For `view-plugin-runtime-audit`, `PermissionRegistry` marks the ability explicit-assignment-only. `AuthorizationResolver::resolve()` first checks user eligibility and then calls `RoleAssignmentResolver::hasExplicitPermission()`. That method uses the default `DB` facade connection and builds an `exists()` query from:

- `master_core_model_has_roles AS assignments`
- joined `master_core_roles AS roles`
- joined `master_core_role_has_permissions AS grants`
- joined `master_core_permissions AS permissions`

The query filters the authenticated model type/id, configured guard names and the requested permission name. For ordinary abilities such as `view-plugin-management`, the resolver may check the Super Admin role and, absent that role, call `RoleAssignmentResolver::allows()`, which also queries the role/permission tables.

**Exact previous failure identified by the baseline:** the final Part 17.0 report records a failed read-only SQLite `SELECT` during the explicit Runtime Audit permission check, with SQLite reporting `no such table: master_core_model_has_roles`. The source path responsible is `AuthorizationResolver::resolve()` → `RoleAssignmentResolver::hasExplicitPermission()` → `DB::table('master_core_model_has_roles as assignments')->...->exists()`. The query is a database `EXISTS` selection over the four tables above. The table's absence in the test `:memory:` schema caused the authorization request to error before FormRequest validation. This was not a Plugin Runtime audit-table query.

### Request validation and controller ordering

Once all route middleware allows the request, Laravel resolves controller dependencies and FormRequests before invoking the controller method:

- `IndexPluginAuditEventsRequest::authorize()` and `IndexRuntimeLifecycleAuditRequest::authorize()` return `true`; actual access protection is the route middleware, which has already run. Their `withValidator()` hooks reject unsupported request keys with generic `errors.request` validation errors. Their rules derive allowed event names from `AuditEventCatalog` (in-memory code/config data, not SQL).
- Catalog, installation, configuration, publication, and publication-transition handlers accept `Request` and apply `RequestFieldGuard` inside the controller method. The guard runs before the controller's catalog/repository/installer/configuration side-effect calls.
- A successful unknown-field rejection should therefore stop before Plugin Audit/Runtime Audit controller queries or mutation services. It cannot stop authentication, active-user, rate-limit, or permission-resolution work which necessarily precedes validation.

## 3. Database and other persistence dependencies

| Path element | Possible persistence access | Exact boundary and test implication |
|---|---|---|
| Sanctum bearer auth | `personal_access_tokens`, tokenable user table | Occurs for real bearer tokens if a web guard has not already authenticated the request. Use a disposable DB and a test-only token. |
| Stateful SPA middleware | Session store and possibly session table | `statefulApi()` is configured. Avoid stateful Origin/Referer in the C4 fixture, or explicitly provision the session store. A non-stateful bearer test avoids this path. |
| Active user middleware | Host user table | `EnsureActiveUser` reloads by user ID. Keep it enabled and provision the test user; do not use an unsaved `actingAs()` model for full-path evidence. |
| Permission resolver | `master_core_model_has_roles`, `master_core_roles`, `master_core_role_has_permissions`, `master_core_permissions` | Exact prior failing query path; seed explicit least-privilege grants for the tested route(s). Do not use Super Admin or host `Gate::define()` grants. |
| Route throttling | Configured Laravel cache store; possibly database cache if configured | Set the test's runtime cache driver to `array`, clear the test rate limiter between cases, and keep route throttle middleware enabled. This is test-local configuration, not an environment-file change. |
| Route parameter binding | No model query for these IDs in current routes | Plugin and submission identifiers are scalar strings with regex constraints; no implicit Eloquent binding is declared. |
| Audit FormRequest rules | `AuditEventCatalog` lookup | Catalog is code/config-backed; no DB read occurs in `rules()` or `withValidator()`. |
| Controller business data | Catalog filesystem, publication DB, package configuration/files, audit DB | Should not be reached on unknown-field validation. Bind narrow spies/expectations for business interfaces to ensure no `all/find/list/install/update/record` work occurs after rejection. Do not mock route auth. |
| Laravel application bootstrap | May rewrite `bootstrap/cache/packages.php` | Root `bootstrap/app.php` invokes `PluginProviderMetadataGuard::validateAndRefresh()`, which reads Vendor installed metadata and atomically replaces the Laravel package manifest only if bytes differ. Before any future feature test, perform a read-only preflight confirming this cache already matches the expected filtered manifest. If it would change, stop; do not let the test mutate generated project state or Vendor. |

The `Plugin Runtime` PHPUnit config currently sets `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`. It does not provision the Core Roles & Permissions or user tables needed by the authorization/active-user path. A fresh in-memory SQLite connection is not equivalent to an isolated, schema-ready test database.

## 4. Strategy comparison

| Strategy | Actual HTTP routing? | Authentication middleware? | Actual authorization semantics? | FormRequest/controller validation? | DB activity | Authorization-defect masking risk | Separate owner authorization? |
|---|---|---|---|---|---|---|---|
| **A. Disposable DB-backed HTTP tests (recommended)** | **Yes**, application route and middleware stack | **Yes**. With a real test bearer token, Sanctum credential lookup is exercised too. | **Yes**, Core Gate callback and SQL role/permission lookups use seeded rows. | **Yes**, actual route/controller/FormRequest path. | **Yes**, but only the specifically named temporary SQLite file; token/user/RBAC reads and fixture DDL/DML. Unknown-field rejection should prevent business-table operations. | **Low** if no Gate mocks, no `withoutMiddleware`, and grants are least privilege. Does not qualify production DB engine semantics. | **Yes.** Explicit permission for isolated file/schema creation, fixture writes, test execution and scoped cleanup. No production DB authorization. |
| **B1. Existing-style DB manager/query mock under real route middleware** | **Yes**, if the test calls the actual route | `auth:sanctum` middleware runs, but `actingAs()` bypasses real bearer-token lookup; existing Runtime Audit test also disables `EnsureActiveUser`. | **Partial.** `AuthorizationResolver` and `RoleAssignmentResolver` can run, but `exists()` grant result is canned; table schema, joins and persisted grant state are not exercised. Existing test additionally defines a host management Gate. | **Yes**, if fake grant allows the request through to actual FormRequest/controller. | No real DB connection/query if facade is correctly rebound before request; mocked query builder receives method calls. | **Medium.** Incorrect mock setup, Gate definitions, or disabled user middleware can accidentally authorize; no proof that actual persisted role assignment works. | No persistent DB authorization if strictly using in-memory mocks, but implementation/test edits and execution need their own task authorization. Not sufficient as the sole accepted end-to-end authorization proof. |
| **B2. New injectable permission-assignment repository interface** | **Yes**, actual route remains possible | Can keep middleware; `actingAs()` still does not prove token auth unless real token path used. | Resolver decision logic can remain real while only assignment lookup is faked. Stored permission relation remains untested. | **Yes** | None if repository is fake. | **Medium.** Injection seam can diverge from production repository semantics; current source has no such interface. | **Yes** for adding/changing production source contract; this task grants none. Additional abstraction solely for tests is not currently justified by source. |
| **C. Direct FormRequest/unit or synthetic test route** | **No** (or not the protected production route) | **No** | **No** | FormRequest/guard alone may run, but not the protected HTTP path | None | **High as a substitute**, because it can pass while route auth runs first and blocks before validation. Appropriate supplemental unit coverage only. | No DB permission needed for the unit itself; separate source/test task authorization still required. |
| **Rejected: bypass `Authorize`, `auth:sanctum`, or define permissive Gates** | May route, but middleware path is altered | Partial/No | **No** | May reach validation | Usually no permission DB read | **Unacceptable**; directly hides the boundary under test. | Not an acceptable acceptance strategy. |

### Finding about the existing injection boundary

There is no dedicated permission-assignment repository interface today. `AuthorizationResolver` receives the concrete `RoleAssignmentResolver`, while `RoleAssignmentResolver` calls the `DB` facade directly. Existing `RuntimeAuditAuthorizationBoundaryTest` replaces the `DatabaseManager` and mocks a query builder. This preserves route middleware and much of the resolver call path, but fakes the stored permission result; it also uses `actingAs()` and disables `EnsureActiveUser`. It is useful bounded test evidence and not equivalent to Strategy A.

## 5. Recommended isolated database boundary and exact permission fixtures

For the next separately authorized test task:

- Use a unique file such as `%TEMP%\part17-0-c4-http-<random>\core-test.sqlite`, with the resolved path verified to be outside the repository, active release, and application database directories before any connection.
- Force only the test application's default connection to that file before the first database resolution. Do not read or fall back to `.env` database targets. Do not configure `plugin_runtime` unless the acceptance case truly needs that database; rejected Runtime Audit requests should not reach the audit controller query.
- Create only the schema needed for actual auth/RBAC: host `users`; Sanctum `personal_access_tokens` if bearer authentication is exercised; `master_core_roles`; `master_core_permissions`; `master_core_model_has_roles`; `master_core_role_has_permissions`. Use source migrations where compatible or explicit test-only DDL after approval. No production schema or historical records are needed.
- Insert one active test user, one ordinary test role, and only the ability grants required for each request. Do not assign Super Admin. For Runtime Audit include explicit `view-plugin-runtime-audit` as well as `view-plugin-management`; for Plugin Audit include `view-audit-logs` plus `view-plugin-management`; use endpoint-specific publication/install/configuration abilities listed below.
- Use a bearer token associated with that user and non-stateful request origin. Do not call `withoutMiddleware()` for auth, active-user, throttle or `can:` middleware. Do not define permissive host Gates. Use `cache.default=array` for test rate limiting and reset the rate limiter between tests.
- Before booting the test application, check (read-only) that root `bootstrap/cache/packages.php` already matches `PluginProviderMetadataGuard`'s expected output. The root app bootstrap can write that generated manifest if mismatched. A mismatch is a stop condition for the future test run, not permission to refresh it.
- Attach a test query listener and assert expected auth/RBAC tables were read, while no business tables, publication mutations, audit event tables, package installation, configuration write, activation, or execution were reached for rejected input.
- Permit cleanup only for the newly created uniquely named temp directory/database file, after verifying the canonical path is still within that exact temp root. No project fixtures or existing temp files are candidates for cleanup.

### Minimal route grants

| Case | Required real database grant(s) |
|---|---|
| Catalog list | `view-plugin-management` |
| Publication list | `view-plugin-management`, `view-plugin-publications`, `view-plugin-publication-history` |
| Publication submit | `submit-plugin-publications` |
| Publication transition (if included) | Only corresponding `review-plugin-publications`, `approve-plugin-publications`, `reject-plugin-publications`, or `revoke-plugin-publications` |
| Installation | `manage-plugin-installations` |
| Configuration update | `manage-plugin-configuration` |
| Plugin Audit Timeline | `view-plugin-management`, `view-audit-logs` |
| Runtime Lifecycle Audit | `view-plugin-management`, explicit `view-plugin-runtime-audit` |

## 6. Minimum C4 HTTP cases and exact assertions

Each case must use the real route, a persisted active test user, real middleware and the minimum stored grants above. Use an unmistakable unknown key and value such as `c4_unknown_field=DO_NOT_ECHO_C4_SENTINEL`.

| Boundary and representative request | Expected pass assertions | Expected fail conditions |
|---|---|---|
| Catalog filters: `GET /api/v1/plugins?c4_unknown_field=DO_NOT_ECHO_C4_SENTINEL` | HTTP **422**; exact existing response `{success:false,error:{code:"plugin_query_invalid"}}`; sentinel absent from body. `PluginCatalog::all()`/`invalidPackages()` not called. Auth, user refresh and `view-plugin-management` assignment reads are evidenced. | Any 2xx/3xx, 401/403 for the properly provisioned authorized fixture, 5xx/429, different public error shape, echoed key/value, or catalog access. |
| Publication query: `GET /api/v1/plugins/publications?c4_unknown_field=DO_NOT_ECHO_C4_SENTINEL` | HTTP **422**; Laravel JSON validation body has `errors.request[0] == "Unsupported fields were supplied."`; sentinel absent. `PublicationRepository::list()` not called. Required three stored read grants are evidenced. | Any 2xx/3xx, wrong permission path, 5xx/429, repository call, or reflected input. |
| Publication body: `POST /api/v1/plugins/publications` with valid `plugin_id`, valid `request_id`, and unknown sentinel field | HTTP **422**; generic `errors.request`; no catalog lookup, workflow submission, repository write or publication audit. `submit-plugin-publications` is an actual stored grant. | Any success, data lookup/workflow/repository/audit call, leaked sentinel, or middleware bypass. |
| Installation body: `POST /api/v1/plugins/com.example.crm/install` with a syntactically valid allowed `version` plus unknown sentinel field | HTTP **422**; exact `{success:false,error:{code:"plugin_install_request_invalid"}}`; no catalog read, installer call, inventory write or install audit. `manage-plugin-installations` stored grant observed. | Any install/data operation, 2xx/3xx, unexpected response, or leaked value. |
| Configuration body: `PUT /api/v1/plugins/com.example.crm/configuration` with `data:{}` plus unknown sentinel field | HTTP **422**; exact `{success:false,error:{code:"plugin_configuration_request_invalid"}}`; no catalog/configuration/audit calls or file writes. `manage-plugin-configuration` stored grant observed. | Any configuration read/write/audit call, 2xx/3xx, unexpected response, or leaked value. |
| Runtime Audit filter: `GET /api/v1/plugins/com.example.crm/runtime-audit-events?c4_unknown_field=DO_NOT_ECHO_C4_SENTINEL` | HTTP **422**; JSON `errors.request[0]` generic message; sentinel absent. Both `view-plugin-management` and explicitly stored `view-plugin-runtime-audit` were read; controller's `plugin_runtime` connection/table was not accessed. | Any 2xx/3xx, 401/403 for properly granted user, 5xx, audit table access, leaked input, or any implicit Super Admin/host Gate path. |
| Plugin Audit Timeline filter: `GET /api/v1/plugins/com.example.crm/audit-events?c4_unknown_field=DO_NOT_ECHO_C4_SENTINEL` | HTTP **422**; generic `errors.request`; sentinel absent. Actual `view-plugin-management` + `view-audit-logs` grants read; `AuditEvent` query not executed. | Any 2xx/3xx, authorization bypass, `AuditEvent` query, 5xx, or reflected input. |

Additionally, each protected family should have an anonymous **401** control and an authenticated-but-missing-required-grant **403** control. These prove middleware remains active and authorization precedes request validation. Do not assert those controls using middleware removal or Gate overrides. No allowed-input “success” request is required for the unknown-field acceptance; valid controls can be limited to field-free request-validation/controller dependency spies if needed.

## 7. Additional owner authorization and boundaries

**Separate authorization is required before implementation or test execution.** The present instruction is assessment-only and explicitly prohibits tests and DB connections. The next authorization should explicitly permit only:

1. Test-only changes to the named HTTP test file(s) and any minimal isolated test bootstrap needed; no production auth/RBAC changes or new permission abstraction unless separately justified and approved.
2. Creation/use of the exact uniquely named temp database file outside the repository and active release; exact test-only schema DDL and fixture inserts for the tables listed above; no `laravel_master_core`, XAMPP2 MariaDB, or unspecified database target.
3. A read-only preflight for test target and `bootstrap/cache/packages.php` parity; stop if the target is ambiguous or the app bootstrap guard would rewrite the package manifest.
4. Execution of only the named HTTP test selection, with no Composer, migrations against persistent schemas, source package install, activation, plugin execution, trust/key changes, release/cache publication, or deployment.
5. Cleanup authority limited to the newly created canonical temp root after its resolved path has been verified; no deletion or alteration of pre-existing fixtures or workspace files.

The isolated SQLite test can establish the C4 route/auth/authorization/request-validation behavior for that test stack. It does **not** qualify MariaDB/Oracle MySQL behavior, physical Runtime Audit schema acceptance, production token/session topology, or deployment cache behavior. No such claims should be added to Part 17.0.

## 8. Next task implementation sequence

1. Reconfirm the report baseline, current route and permission source, test bootstrap, Laravel middleware priority, and exact temporary target; do not repeat the failed HTTP tests from the prior report.
2. Read-only preflight the generated Laravel package manifest guard to ensure application bootstrap will not rewrite `bootstrap/cache/packages.php`; verify the test database path is unique, disposable and outside protected directories.
3. Add a focused HTTP feature test using the actual routes and middleware with bearer auth, active persisted user, an ordinary least-privilege role and real permission pivots. Do not set Gates for the abilities under test and do not disable `EnsureActiveUser`, `Authorize`, `auth:sanctum`, or route throttles.
4. Provision only the authorized disposable SQLite-file schema and fixtures; no migrations or connections to any persistent application DB. Keep query capture scoped and redact token hashes/identifiers from test output.
5. Cover catalog, publication list+submit, installation, configuration, Runtime Audit and Plugin Audit filters with the exact 422 assertions above; add anonymous 401 and missing-grant 403 controls; assert no business service/query runs after unknown-field rejection.
6. Run only the named tests with the project's explicit PHP executable and no result cache. Stop immediately on any unexpected target, persistent DB attempt, package-manifest rewrite, 429, query outside the temporary DB, or test failure. Do not retry with middleware bypass or broader suites.
7. Record exact command, PHP/Laravel/test identity, database path (no secret), schema operations, query boundaries, results, any skip, and cleanup verification. Keep the Part 17.0 final verdict **BLOCKED** until all mandatory acceptance criteria are re-evaluated against the accepted evidence.

## Remaining technical blocker

The source has no explicit permission-assignment repository interface; permission reads are directly implemented through the `DB` facade. Thus a zero-database mock strategy cannot prove real stored-grant semantics. A disposable DB-backed route test is technically viable and is the recommended full acceptance method. It remains blocked on separate exact-scope authorization for test code, disposable DB DDL/DML/cleanup, and a preflight ensuring application bootstrap cannot mutate the generated package manifest.

## Evidence inspected

- Baseline: `project-management/reports/Part-17-0-Complete-Evidence-Reconstruction-Audit.md`.
- Routes and fields: `packages/core/plugin-runtime/routes/api.php`, `src/Http/RequestFieldGuard.php`, `src/Http/Controllers/PluginCatalogController.php`, `src/Http/Controllers/PluginPublicationController.php`, `src/Http/Requests/IndexPluginAuditEventsRequest.php`, `src/Http/Requests/IndexRuntimeLifecycleAuditRequest.php`.
- Authz: `packages/core/roles-permissions/src/Providers/RolesPermissionsServiceProvider.php`, `src/Support/AuthorizationResolver.php`, `src/Support/RoleAssignmentResolver.php`, `src/Support/PermissionRegistry.php`.
- User/API group: `packages/core/user-management/src/Providers/UserManagementServiceProvider.php`, `src/Http/Middleware/EnsureActiveUser.php`, root `bootstrap/app.php`.
- Framework source, read-only: Laravel `Illuminate/Foundation/Http/Kernel.php`, `Illuminate/Foundation/Configuration/Middleware.php`, `Illuminate/Routing/Router.php`, `Illuminate/Routing/SortedMiddleware.php`, `Illuminate/Auth/Middleware/Authorize.php`, `Illuminate/Routing/Middleware/ThrottleRequests.php`; Sanctum `Guard.php`, `PersonalAccessToken.php`, `EnsureFrontendRequestsAreStateful.php`.
- Test records/setup: `packages/core/plugin-runtime/phpunit.xml`, `tests/Feature/RuntimeAuditAuthorizationBoundaryTest.php`, `tests/Feature/PluginCatalogApiTest.php`, `tests/Feature/RuntimeLifecycleAuditApiTest.php`, test bootstrap and root `tests/TestCase.php`.
- Application bootstrap side effect: `PluginProviderMetadataGuard::validateAndRefresh()` in `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`.

**Workspace effect:** this assessment created only this report. No source/test/existing documentation, database, environment, Composer/Vendor, generated cache, fixture, process, or Git state was changed. No tests were run and no database connection or SQL query was made.
