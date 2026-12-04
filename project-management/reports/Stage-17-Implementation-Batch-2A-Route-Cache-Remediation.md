# Stage 17 â€” Implementation Batch 2A: P-04 Route Cache Remediation

**Date:** 2026-11-25
**Repository:** Laravel Master Core
**Branch / HEAD:** `main` / `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`
**Verdict:** **PASS â€” safe cache-disabled policy retained; P-04 remains NO-GO**

## 1. Summary

Batch 2A evaluated whether compiled route caches can be consumed without weakening the Core-owned route boundary. No secure, maintainable provenance mechanism is established by the current repository: there is no trusted signing-key lifecycle, independently protected integrity record, or accepted Core-controlled cache loader that binds an artifact to the ownership proof and its freshness context. An adjacent manifest or hash would not provide authenticity because an actor able to replace the route artifact could replace that record too.

The existing fail-closed policy is therefore retained: `bootstrap/app.php` binds Laravel's `routes.cached` decision to `false`, so application boot loads current route sources and does not load a compiled route artifact. Laravel route-cache generation remains available, but generated artifacts are not consumed at runtime. This preserves security at a performance cost.

No implementation source or test file was changed in Batch 2A. The only file created is this report.

## 2. Existing Batch 2 Findings Reused

- `PluginRouteOwnershipRegistry` stores ownership proofs in a `WeakMap` keyed by the actual in-memory Laravel `Route` object. A serialized/reconstructed route is a different object and has no such proof.
- `CoreRouteRegistrar` is the trusted Core registration path. Direct Router, Route facade, and RouteCollection registrations do not receive ownership proofs.
- `isPluginExecutionEligible()` returns `false` for every route. No provider, plugin callback, or plugin route execution is enabled.
- `PluginProviderMetadataGuard` validates installed Composer metadata before provider registration. It does not create a route-cache trust mechanism.
- Batch 2's isolated Laravel fixtures generated actual Laravel route caches, then verified that stale and malformed artifacts were ignored and fresh Core routes remained available.
- The prior Batch 2 report records Runtime and selected Core regression results and their Windows symlink skips. This batch reran the complete Plugin Runtime PHPUnit suite; results are below.

## 3. Route-Cache Options Evaluated

| Option | Assessment |
|---|---|
| Core-controlled cache plus adjacent ownership manifest | Rejected as an authorization mechanism by itself. Artifact and manifest can be replaced together; a hash stored beside the artifact does not establish a trusted origin. |
| Signed or cryptographically bound cache | Not implementable safely from current repository evidence. No trusted key provisioning, storage, rotation, revocation, or compromise lifecycle is defined. A key embedded in source or shipped artifact would not be a suitable trust root. |
| Core-owned compilation and validated loading | Potential future design, but not proven here. It would need to control both compilation and loading, bind the exact artifact digest to Core/runtime compatibility, ownership metadata, catalog/generation, and freshness, and validate before executing/loading the artifact. Laravel's existing `route:cache` output does not carry the current object-bound proof. No accepted independent provenance/freshness source is present. |
| Continue disabling compiled-cache consumption | **Selected.** This is already implemented and tested. It prevents a stale, modified, malformed, or forged compiled artifact from being loaded by this application bootstrap. |

The missing trust root and artifact lifecycle are concrete blockers to selecting one of the cache-consuming designs; this is not an assumption that a custom manifest is sufficient.

## 4. Chosen Design and Security Rationale

At bootstrap, the application binds `routes.cached` to `false`. Laravel 12.71.0's `Application::routesAreCached()` returns a bound value when present; `RouteServiceProvider` then chooses source-route loading instead of `loadCachedRoutes()`. The setting is established before the application boots its route service provider.

Consequently, route artifact bytes, adjacent metadata, and ownership claims in a cache are not inputs to route registration. Current route sources continue to register the Core routes. The ownership registry remains process-local, and plugin execution eligibility remains false. No route artifact can supply or revive plugin eligibility in this stage.

This does not claim that arbitrary trusted Core PHP is sandboxed. It preserves the defined route registration boundary and the present policy that plugins are not executed.

## 5. Performance Implications

Laravel's compiled route cache is not used at runtime, so each application boot loads and registers current route source files. This has a startup/runtime performance cost compared with consuming a compiled cache. The actual production impact was not benchmarked in this batch. Security takes priority until a trusted artifact generation and verification lifecycle is designed and separately accepted.

## 6. Tests and Results

Executed with XAMPP2 PHP 8.4.27 and the repository's installed Laravel 12.71.0 dependencies:

| Check | Result |
|---|---|
| P-04 route-security feature suite | PASS â€” 6 tests, 41 assertions. |
| Plugin Runtime unit and feature suite | PASS â€” 64 tests, 189 assertions; 2 skipped. |
| Skips | Two existing platform-dependent tests were skipped; the prior Batch 2 report identifies Windows symlink limitations for those cases. |
| `git diff --check` | PASS â€” no whitespace errors. Git emitted line-ending normalization warnings for pre-existing unrelated files. |

The route-security suite covers Core route registration, direct registration remaining unowned, duplicate ownership rejection, proof loss after Laravel route compilation/reconstruction, actual route-cache generation in an isolated fixture, stale cached-route exclusion, malformed cache exclusion, and continued availability of the fresh Core route. The fixtures use unique temporary applications/cache files and clean only their own fixture directory.

No custom manifest, signature, or cache loader was selected. Tests for modifying such a manifest, mismatching its digest, stale version/generation fields, or invalid signing keys are therefore not applicable to the retained design: there is no such trust mechanism to validate. Those cases would become required tests before any later cache-consuming design could be accepted.

## 7. Untested Scenarios and Limitations

- Runtime consumption of a secure Core-generated compiled route cache is intentionally not implemented or tested.
- No production-host startup benchmark or Linux/production behavior test was run in this batch.
- Windows prevented the two existing symlink-dependent suite cases from running.
- The tests establish behavior of this Laravel 12.71.0 installation and isolated fixture apps; they do not establish compatibility with untested Laravel/framework versions.
- No plugin provider, callback, route dispatch, activation writer, or lifecycle behavior is enabled or validated.

## 8. Exact Files Changed

Created by this batch:

- `project-management/reports/Stage-17-Implementation-Batch-2A-Route-Cache-Remediation.md` â€” records the route-cache design evaluation, retained policy, validation evidence, limitations, and owner boundaries.

No implementation files were modified in this batch. Existing pre-task tracked modifications and untracked files were preserved. The working tree already contained extensive unrelated work: 73 tracked modified paths and 77 untracked status entries at the time of the final pre-report status check; no staged paths were present. `git diff --check` also reported line-ending normalization warnings on several pre-existing unrelated files, with no whitespace errors.

## 9. Plugin Execution and Remaining P-04 Blockers

Plugin execution remains disabled: `isPluginExecutionEligible()` returns false, and this batch added no provider instantiation, callback execution, route dispatch, or activation behavior.

**P-04 remains NO-GO.** This result only retains and validates the safe cache-disabled policy. It does not satisfy other P-04 closure criteria or replace explicit owner acceptance. P-05 and P-06 remain pending. No migration, database, workflow, P-07, deployment, commit, or push activity occurred.

## 10. Recommended Next Batch

Keep compiled route-cache consumption disabled. A future cache architecture proposal should first define a trusted artifact production and loading boundary, independently protected provenance, exact Core/runtime compatibility, ownership metadata, catalog/generation binding, freshness and invalidation, and a key lifecycle if signatures are used. It must then test tampering and stale/missing/forged metadata before any separate owner authorization to enable cache consumption. Keep plugin execution disabled until its own authorization and execution-boundary requirements are satisfied.
