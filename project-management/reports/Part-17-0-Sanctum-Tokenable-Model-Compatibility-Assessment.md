# Part 17.0 — Sanctum Tokenable Model Compatibility Assessment

**Review date:** 2026-12-02  
**Task type:** Read-only source and architecture investigation  
**Verdict:** C4 bearer-token acceptance conflicts with the existing authentication architecture; owner direction is required before the C4 test strategy can proceed.

## Executive finding

The current configured web user is `App\Models\User` under `config/auth.php`'s default `web` guard and `users` Eloquent provider. The checked-in `.env` and this shell process do not set `AUTH_MODEL`, so the configured model resolves to the `User::class` default in the current CLI context. A separately running web process's environment was not inspected; an external `AUTH_MODEL` override remains possible.

Sanctum is intentionally used for same-origin, stateful SPA authentication. The current API routes, including Plugin Runtime, use `auth:sanctum`; `bootstrap/app.php` enables `statefulApi()`. However, `App\Models\User` does not use `Laravel\Sanctum\HasApiTokens`. Sanctum 4.4.0's bearer-token guard requires the tokenable model to use that trait. Consequently, a real bearer token whose `tokenable` is the configured `App\Models\User` will not authenticate through the current model contract.

This absence is documented as intentional architecture, not an unexplained omission: `docs/architecture/phase4-auth-setup.md` explicitly says not to add `HasApiTokens`, issue bearer credentials, or publish Sanctum migrations in that phase; `docs/architecture/phase4-auth-host-integration.md` also says not to expose bearer-token endpoints or add Sanctum token tables. No configured alternate tokenable model or Sanctum personal-token model override was found. The vendor package's default `PersonalAccessToken` model is in effect by source default, but the host has no installed/project-owned token-table migration in its checked-in migrations and no supported token issuance path was found.

**Recommendation:** preserve the approved Phase 4 session-only design and obtain owner approval to amend the C4 acceptance criterion to authenticate through the real stateful Sanctum session path (actual login/session and stateful-origin request), if that satisfies C4's purpose. Do not add `HasApiTokens` as a test-only expedient. If bearer-token acceptance is mandatory, the owner must first explicitly revise the no-bearer policy and authorize a complete token-support design, including model capability, persistence, issuance, expiry/revocation, and acceptance coverage. Adding the trait alone is insufficient.

No source, test, environment, database, Composer/Vendor, or Git state was changed. No test or database operation was run, and no disposable SQLite file was created.

## Evidence and findings

### Configured authentication user

- `config/auth.php` sets the default guard to `env('AUTH_GUARD', 'web')` and configures `web` with the `session` driver and provider `users`.
- Provider `users` uses the Eloquent driver and `env('AUTH_MODEL', User::class)`, with `App\Models\User` imported at the top of the file.
- No `AUTH_MODEL` assignment was present in the checked-in `.env`; the current shell process also had no `AUTH_MODEL`. The repository default therefore resolves to `App\Models\User` in this inspection context. The environment of any separately running Apache process was not inspected.
- `app/Models/User.php` extends Laravel's `Authenticatable`, implements `MustVerifyEmail`, and uses `HasFactory`, `Notifiable`, and `SoftDeletes`. It has no Sanctum trait and defines no `tokens`, `createToken`, `withAccessToken`, or `currentAccessToken` methods.
- No other application or Core user subclass was found in the inspected `app`, `packages`, and `database` source roots.

### Sanctum tokenable resolution and guard requirements

- No project `config/sanctum.php` exists. `composer.lock` identifies `laravel/sanctum` as `v4.4.0`; the package requires it as `^4.0`.
- `vendor/laravel/sanctum/src/Sanctum.php` initializes `$personalAccessTokenModel` to `Laravel\Sanctum\PersonalAccessToken`. No project call to `Sanctum::usePersonalAccessTokenModel()` or custom personal-token model was found.
- The default `PersonalAccessToken` resolves its `tokenable` relationship from the stored polymorphic `tokenable_type` and `tokenable_id`; it does not select an alternate user model itself.
- In `vendor/laravel/sanctum/src/Guard.php`, bearer flow finds the token, resolves `$accessToken->tokenable`, calls `supportsTokens()`, and rejects the tokenable unless `HasApiTokens::class` is present in its recursive traits. Only then does it call `withAccessToken()` and return the user. `Guard::__invoke()` has a separate session path: a user returned by the configured guard is returned without `HasApiTokens` when `supportsTokens()` is false. This is why the existing session design remains compatible while real bearer-token authentication does not.
- Sanctum's `SanctumServiceProvider` registers the `sanctum` request guard, adds the CSRF-cookie route, and prepends the stateful-origin middleware priority. It publishes the vendor migration; it does not automatically create a host token table.
- The vendor migration `vendor/laravel/sanctum/database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php` defines the token storage table. The checked-in root migrations do not include that table. The Phase 4 docs explicitly say not to publish the migration.

### Is Sanctum intended for Plugin Runtime API?

Yes, Sanctum is the intended API authentication middleware: `packages/core/plugin-runtime/routes/api.php` applies `auth:sanctum` to the protected Plugin Runtime routes. `bootstrap/app.php` enables `statefulApi()`, and the Phase 4 host integration documentation describes same-origin session-cookie authentication for API requests. The existing Core Auth README and Phase 4 architecture treat session-backed SPA use as the supported mode.

Current source therefore supports this distinction:

| Capability | Current status |
|---|---|
| Sanctum middleware on Plugin Runtime routes | Present |
| Stateful same-origin session authentication | Intended and compatible with current `User` model |
| Personal bearer-token authentication for configured `User` | Unsupported: required trait absent |
| Sanctum personal-token persistence in the host schema | Not established; the vendor migration is not part of checked-in host migrations |
| Supported bearer-token issuance/revocation lifecycle | Not found |

The route middleware alone does not prove bearer credentials are part of the approved authentication contract.

### Existing User Management and auth evidence

- `packages/core/auth/src/Providers/AuthenticationServiceProvider.php` registers Core Auth routes and Fortify flows; its authentication callback uses the configured `web` guard and user provider.
- `packages/core/auth/routes/api.php` registers `GET /api/v1/auth/user`, sessions, and session revocation routes with `auth:sanctum`.
- `packages/core/auth/tests/Feature/AuthenticationTest.php` covers login, session authentication, `auth:sanctum` API access after login, and session behavior. The tests use database-backed test users and session login; no real bearer-token test or `createToken()` call exists in application source.
- User Management extends authenticated middleware with `EnsureActiveUser`, which reloads the model from persistence and checks its active/deleted state. It does not provide a separate tokenable model or issue Sanctum tokens.
- Plugin Runtime's existing API tests primarily use `actingAs()` and some mock Gate behavior; these are not evidence of bearer-token compatibility. The prior C4 attempts did not reach accepted bearer-token validation evidence.

## Option comparison

| Option | Behavior and compatibility | Risks / required decisions |
|---|---|---|
| **A. Add `HasApiTokens` to `App\Models\User`** | Sanctum's configured tokenable would then satisfy its bearer guard contract. The trait's methods do not conflict with any same-named methods in the current `User` class. | Conflicts with explicit Phase 4 policy not to add the trait or issue bearer tokens. Trait alone does not provide a supported token table, migration, issuance, expiration, revocation, or operational lifecycle. It expands authentication capability. Requires owner approval to revise policy and authorize complete token support; likely impacts `app/Models/User.php`, token persistence/migration design, auth tests/docs, and C4 tests. |
| **B. Use an existing correctly configured tokenable model** | No such application/Core model or configured Sanctum token-model override was found. `config/auth.php` identifies `App\Models\User`; `Sanctum` defaults to the vendor personal-token model, whose morph relation resolves the persisted type. | Not available on current evidence. Selecting or adding another model/provider would introduce a second identity model and require explicit mapping to active-user middleware, RBAC morph identity, login/session behavior, token storage, and lifecycle. No safe source-supported adapter exists to recommend. |
| **C. Keep Sanctum session authentication and revise the C4 test criterion** | Exercises real Laravel HTTP routing, `auth:sanctum`, configured `App\Models\User`, actual stateful-origin handling, real login/session authentication, active-user middleware, Gate/RBAC, request validation, and the unknown-field behavior without introducing personal access tokens. | Requires owner approval because the current C4 execution prompt explicitly requires a bearer token. The HTTP test must use the actual login/session flow and stateful-origin headers, not `actingAs()` or a mocked guard. It should retain the disposable SQLite boundary for user/RBAC/session schema and queries, with narrowly bounded additional schema only if source requires it. |

## Recommended direction

Prefer **Option C**, subject to the owner's explicit approval to amend the C4 acceptance requirement from a bearer token to the existing real Sanctum session mode. It is the smallest architecture-compatible path and preserves the Phase 4 rule that personal bearer tokens are not enabled. The test must obtain an authenticated session by exercising the configured login flow, then call each protected API route with the stateful request conditions; `actingAs()`, a fake guard, and a test-only tokenable model remain unsuitable substitutes.

If the owner retains bearer-token testing as a mandatory acceptance criterion, pause C4 implementation pending a separate bearer-auth architecture decision. Option A cannot be treated as a test-only fixture change: it changes the supported application authentication capability and, by itself, leaves token persistence and lifecycle unsupported.

## Potential file scope after owner direction

### If Option C is approved

- New focused C4 HTTP test under `packages/core/plugin-runtime/tests/Feature/` (or the specific test location chosen by the authorized test task).
- The scoped C4 test-runner configuration and temporary database artifacts only, within the explicitly authorized disposable root.
- Append a dated evidence section to `docs/reports/phase17-0-contract-freeze-final-acceptance-report.md` after successful evidence is obtained.
- Update the Part 17.0 dashboard only if the evidence justifies a status change.
- No production authentication source change is expected.

### If bearer support is approved instead

- `app/Models/User.php` for the `HasApiTokens` capability, if the configured host model remains the target.
- A separately approved token-table migration/schema ownership decision; no such host migration currently exists.
- Core Auth documentation and focused auth/token lifecycle tests, including token issuance, ability policy, expiry, revocation, active-user enforcement, and data exposure.
- C4 tests using an actual persisted Sanctum token and production-configured user provider.
- Exact database/migration authorization must be handled separately; this investigation authorizes none.

No exact migration filename or DDL is proposed here because bearer-token policy and storage ownership are unapproved and outside this read-only investigation.

## Compatibility and regression risks

- Adding the trait alone could make bearer authentication appear supported in application code while the personal-access-token table and lifecycle remain unavailable.
- Introducing token persistence would add a credential store and require decisions about issuance, abilities, expiration, revocation, rotation, retention, and operational protection.
- A separate tokenable model can diverge from the host `App\Models\User`; `EnsureActiveUser`, Core RBAC's `model_type` assignment, and current-user identity responses must all resolve consistently.
- Changing `AUTH_MODEL` for tests or using a test-only subclass would hide the production model incompatibility and would not be accepted as evidence for the configured host model.
- Option C must use actual login/session middleware semantics. Setting a request user directly would bypass the authentication path the C4 test is intended to cover.
- No schema, PDO, migration, or runtime behavior was experimentally verified in this investigation.

## Focused tests required after authorization

### Option C — stateful-session C4 test path

1. Unauthenticated protected route returns `401` through real `auth:sanctum`.
2. Real Core Auth login authenticates the single disposable ordinary user, creates the expected session, and respects normal login eligibility.
3. Same-origin/stateful API request resolves that session through `EnsureFrontendRequestsAreStateful` and `auth:sanctum` using the configured `App\Models\User`.
4. `EnsureActiveUser` reloads the active user; inactive and soft-deleted users remain denied.
5. Persisted ordinary role grants produce actual authorization; missing grants return `403`; Runtime Audit still requires its explicit assignment and does not use Super Admin.
6. All seven C4 unknown-field cases return their current endpoint-specific `422` response; sentinels are absent; narrow business spies show no forbidden downstream work.
7. Query listener confirms all auth/session/RBAC reads and writes use only the disposable SQLite file; no `plugin_runtime` or other connection is opened.
8. Existing required DB-free regression suite remains green. Record this separately from C4 HTTP evidence.

### Option A — only if separately approved

1. Configured `App\Models\User` supports Sanctum token creation and bearer resolution through real `auth:sanctum` middleware.
2. Token storage exists only on the explicitly authorized schema and stores token digests, not plaintext tokens.
3. Expired, revoked, malformed, wrong-user, and wrong-ability tokens fail closed.
4. `EnsureActiveUser` and RBAC apply to the bearer-authenticated user exactly as to session-authenticated users.
5. Token issuance/revocation is authorized, audited where required, rate-limited, and never exposes raw tokens beyond the one-time issuance response.
6. All C4 request tests execute via a real persisted token without auth mocks or alternate user models.

These tests have **not** been run and are acceptance criteria, not results.

## Exact next owner authorization required

The owner should approve one of these mutually exclusive directions before C4 implementation resumes:

**Recommended approval — preserve the existing architecture:**

> **APPROVED — C4 authentication evidence shall use Laravel Master Core's existing Sanctum stateful session path with the configured `App\\Models\\User`. The prior requirement for a Sanctum bearer token is replaced for C4 acceptance only. No `HasApiTokens` trait, personal-access-token table, bearer issuance, or bearer-auth feature is authorized. Actual login/session middleware, `EnsureActiveUser`, route throttles, Gate, persisted RBAC, FormRequests, and controllers must remain active.**

**Alternative approval — authorize a new bearer-token capability:**

> **APPROVED — Revise the Phase 4 session-only authentication policy to support Sanctum personal bearer tokens for the configured host user model. Authorize a separate technical design for token persistence, issuance, expiry, revocation, abilities, and migration ownership before any source, test, or database implementation. The C4 bearer-token acceptance run remains blocked until that design and its implementation are separately authorized.**

Neither statement is recorded as approved. No Owner Decision Register entry was changed. Part 17.0 remains **BLOCKED** and this assessment grants no implementation authorization.
