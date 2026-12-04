# Stage 17 — Implementation Batch 2: P-04 Security Boundary

**Date:** 2026-11-25

**Repository:** Laravel Master Core

**Branch / HEAD:** `main` / `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`

**Verdict:** **PARTIAL — P-04 remains NO-GO**

## Summary

This batch tightens Composer plugin classification, records route ownership outside Laravel route attributes, and prevents the application from loading compiled route caches whose serialized form cannot carry that ownership proof. Route-cache generation remains available, but runtime bootstrap deliberately ignores its output and loads current Core route sources. Plugin route execution remains disabled for every route.

The route cache, stale-route, direct-registration classification, provider metadata, Core HTTP availability, Runtime suite, and selected Core regressions passed locally. P-04 is not closed: the ownership registry is not a plugin dispatcher or an interlock for arbitrary PHP that has already been loaded; no plugin provider, route, or callback was enabled or executed; and owner acceptance remains required.

## Security Boundary Design

### Composer provider metadata

The bootstrap guard now validates Composer package names as canonical lowercase package identities. It requires the `master-core-plugin` type and the reserved `master-core-plugin-*` package-name form to agree. A plugin-looking name with a non-plugin type, or a plugin type with a conflicting name, fails closed. Duplicate installed package identities remain rejected. Plugin Composer metadata must not contain a non-empty Laravel provider list.

Before Laravel registers package providers, the guard compares the package-manifest cache bytes with the expected manifest derived from current installed metadata. A stale cache is rebuilt and verified; malformed or forbidden plugin metadata stops bootstrap before provider registration. The existing Laravel fixture test confirms an invalid plugin provider is not registered. No plugin provider was instantiated during this batch.

### Route ownership and eligibility

`PluginRouteOwnershipRegistry` records proofs in a `WeakMap` keyed by the actual Laravel `Route` object. `CoreRouteRegistrar` is the only API that can use the registry's private capability to issue a unique `core:` ownership ID. The registry does not inspect route names, URIs, controller classes, namespaces, defaults, or other route-supplied attributes as authorization evidence. Duplicate/conflicting IDs are rejected before a route is added to Laravel's router.

Routes added through the Route facade, Router, or the underlying RouteCollection have no registry proof. Forged route defaults also have no effect. Compiled route loading creates new route objects and therefore cannot inherit a WeakMap proof. `isPluginExecutionEligible()` currently returns false for every route; this batch creates no plugin route execution path.

### Route cache and stale artifacts

Laravel's compiled route cache serializes route attributes but not the external ownership proof. Bootstrap therefore binds `routes.cached` to `false` before Laravel boots its route service provider. Laravel loads the current route source files on every application boot. This intentionally disables runtime use of compiled route caches while retaining Laravel's route-cache generation command.

P-04 tests generated a route cache using Laravel's actual `route:cache` command in a unique temporary application. They then changed the fixture's current route source while preserving the old cache, and confirmed a fresh app served the current Core route and returned 404 for the stale untagged entry. Separate fixtures confirmed that syntactically malformed and structurally malformed route-cache files are ignored. The repository's route-cache files were not written, cleared, or overwritten.

## Test Coverage and Results

| Required area | Evidence |
|---|---|
| Valid Core-owned route | `CoreRouteRegistrar` issues an object-bound proof; plugin eligibility remains false. |
| Direct facade, Router, and RouteCollection registration | Actual Laravel route objects are registered and remain unowned/ineligible. |
| Missing and forged ownership metadata | Unowned routes and forged action defaults do not produce a registry proof. |
| Duplicate/conflicting ownership | Duplicate ownership identity is rejected before the second route is registered. |
| Fresh Core route registration and dispatch | Isolated Laravel fixture app serves the fresh Core route. |
| Route-cache generation | Actual Laravel `route:cache` command succeeds in a temporary app. |
| Stale and untagged cached route | Stale route is not loaded after source changes; current Core route works and stale route returns 404. |
| Malformed route cache | Both malformed PHP and malformed compiled metadata are ignored; fresh Core route works. |
| Forbidden Composer provider metadata | Existing subprocess Laravel bootstrap test verifies the sentinel provider does not register. |
| Stale Composer package manifest | Existing guard test verifies stale provider entries are rebuilt from current package metadata. |
| Runtime unavailable at Core bootstrap | HTTP request to a Core route succeeds with `plugin_runtime` configuration absent. |
| Plugin execution disabled | Ownership registry returns false for Core, unowned, forged, and reconstructed cached routes; no plugin callbacks/providers were executed. |

Local checks used XAMPP2 PHP 8.4.27. PHPUnit commands below used `--do-not-cache-result` for the final run.

| Check | Result |
|---|---|
| P-04 route-security feature tests | PASS — 6 tests, 41 assertions. |
| Plugin Runtime unit + feature suite | PASS — 64 tests, 189 assertions; 2 skipped. |
| Skipped tests | Windows did not permit filesystem symlinks for the provider-cache target and manifest-resource path cases. |
| Focused Composer provider guard tests | PASS — 13 tests, 29 assertions; 1 symlink-related skip. |
| Core Audit Logs regression | PASS — 19 tests, 107 assertions. |
| Core Settings route/API regression | PASS — 11 tests, 42 assertions. |
| PHP syntax checks | PASS — all changed PHP source and test files. |
| `git diff --check` | PASS — Git emitted line-ending normalization warnings for pre-existing unrelated files only. |

No local XAMPP MariaDB, standalone MySQL, production database, or workflow was accessed. The route-cache fixture tests use only unique temporary files outside the repository and remove only their own verified temporary directory.

## Untested Scenarios and Limitations

- Route cache loading is intentionally not enabled. The app verifies generation but bypasses all compiled caches at runtime; this has a performance cost and must remain until a safe serialized ownership proof and cache-integrity protocol are separately accepted.
- The direct registration tests establish that direct routes cannot obtain plugin ownership or plugin eligibility. They do not create an interlock for arbitrary trusted Core route handlers; no plugin execution path currently consumes route registrations.
- No test executes plugin PHP, a plugin provider, callback, event listener, scheduler task, queue handler, or plugin route. No sandbox or rollback guarantee is claimed for arbitrary PHP side effects.
- Windows prevented symlink-based provider-cache and manifest-resource tests. Linux and production-host behavior were not tested.
- Provider guard tests exercise Composer's Laravel package discovery path in isolated fixtures. They do not validate arbitrary manual edits to the host's provider list or code already loaded before bootstrap.
- No route cache or Composer package manifest file in the repository was deliberately modified. PHPUnit's first exploratory invocation did not use `--do-not-cache-result`; the ignored `.phpunit.result.cache` may therefore have been refreshed. No pre-run cache snapshot was recorded, so its byte-for-byte preservation cannot be confirmed. Later validation runs disabled PHPUnit result caching. The ignored file was not manually restored, removed, or overwritten.

## Exact Files Changed

1. `bootstrap/app.php` — force Laravel to load current route source rather than compiled route cache.
2. `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` — reject malformed/conflicting plugin package type and name metadata.
3. `packages/core/plugin-runtime/src/Routing/CoreRouteRegistrar.php` — add the Core-only route registration API.
4. `packages/core/plugin-runtime/src/Routing/PluginRouteOwnershipRegistry.php` — hold non-serializable object-bound ownership proofs and keep execution disabled.
5. `packages/core/plugin-runtime/phpunit.xml` — include the Laravel security feature suite.
6. `packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php` — add direct registration, ownership, Laravel route-cache, and Core-availability tests.
7. `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` — add conflicting package type/name and duplicate identity cases.
8. `project-management/reports/Stage-17-Implementation-Batch-2-P04-Security-Boundary.md` — this report.

At task start the worktree already had 73 tracked modified paths, 208 untracked paths, 281 status entries total, and no staged files. After this batch it has 73 tracked modified paths, 212 untracked paths, 285 status entries total, and still no staged files. The Plugin Runtime package directory was already untracked. The files above identify only this batch's edits/additions; other tracked, untracked, and ignored files were left in place. The P-07 workflow/evidence, Runtime migration, Composer files, and ten Runtime table definitions were not modified.

## Remaining Owner Gates

- **P-04 remains NO-GO** pending integrated review and explicit owner acceptance. Runtime route-cache consumption stays disabled.
- **P-05 remains PENDING.**
- **P-06 remains PENDING.**
- Batch 1B's Oracle MySQL 8.4.13 repository acceptance remains unverified and was outside this batch.

## Recommended Next Batch

Review the route-cache bypass and out-of-band ownership model with the owner. Keep plugin execution disabled. Any future work to consume route caches or dispatch plugin contributions requires a separately approved, serialized ownership proof, artifact freshness protocol, and execution interlock, followed by tests on the supported hosting environments. Do not infer P-04 closure from this partial boundary.
