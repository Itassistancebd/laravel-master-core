# Part 17 / P-04 — Stage 3 Expanded Scope Owner Decision

**Task ID:** P04-STAGE3-SCOPE-OWNER-RECORDING
**Decision ID:** P04-STAGE3-SCOPE-EXPANSION-007
**Date:** 2026-12-02
**Mode:** Documentation only
**Decision status:** **OWNER APPROVED — STAGE 3 SCOPE ONLY**
**Register entry:** `docs/architecture/phase17-consolidated-owner-decision-register.md`, Section 27
**Reference scope:** `project-management/reports/Part-17-P04-Stage-3-Scope-Resolution-and-Stage-4-Handoff.md`
**Implementation:** **NOT AUTHORIZED by this task**
**P-04 acceptance:** **NO-GO**
**Plugin activation / execution:** **DISABLED**

**Final verdict: PASS — OWNER SCOPE DECISION RECORDED.**

---

## 1. Decision summary

The owner approved the expanded Stage 3 file scope for P-04 Canonical Package Classification. This resolves the exact ambiguity recorded in the Stage 3 scope-resolution report: Section 26 of the Owner Decision Register approved Stages 0–5, but the prior narrower Stage 3 task prohibited edits to the release verifier and Stage 1 validator, which are required to consolidate the security-sensitive package identity predicates.

The owner approved:

- one canonical package classification API named `MasterCorePackageClassification`;
- its placement in the existing pre-autoload verifier file at the exact path established by the Stage 3 scope-resolution report;
- modification of four named files/components for Stage 3 identity/classification consolidation;
- a Stage 4 handoff contract to be documented, not implemented, in Stage 3.

This decision does not reopen, replace or change Sections 24, 25 or 26. It narrows only the Stage 3 file scope within the already approved Stages 0–5 source authorization.

**No approval date, signature or owner identity beyond the task provenance was invented.**

## 2. Exact approved Stage 3 file scope

Stage 3 may modify exactly these four files/components:

| # | Exact path | Component | Verified to exist |
|---|---|---|---|
| 1 | `bootstrap/release_integrity.php` | Release Integrity Verifier | Yes |
| 2 | `bootstrap/core_dependency_classification_validator.php` | Stage 1 Classification Artifact Validator | Yes |
| 3 | `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php` | Plugin Discovery | Yes |
| 4 | `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | Provider Guard | Yes |

No other file is added to Stage 3 scope by this decision. Files explicitly outside Stage 3 include HTTP and CLI entrypoints, bootstrap provider-loading enforcement, Composer manifests and lockfiles, Vendor, Trust Sets, signing material and production artifacts.

## 3. Canonical API decision

`MasterCorePackageClassification` is the canonical package classification API.

It is to be placed in `bootstrap/release_integrity.php`, the existing dependency-free pre-autoload release-integrity verifier file. This is the exact location established in `project-management/reports/Part-17-P04-Stage-3-Scope-Resolution-and-Stage-4-Handoff.md`, Sections 3–4.

The four authorized components may be changed to use the canonical identity/classification logic. The exact Stage 1 policy map remains the sole package trust list. This decision creates no second allowlist, no wildcard trust and no new package approval.

## 4. Stage 3 exclusions

Stage 3 must not:

- modify HTTP or CLI entrypoints;
- modify bootstrap provider-loading enforcement;
- change provider loading order;
- enable provider registration or plugin activation;
- change plugin execution behavior;
- implement the Stage 4 verifier-evidence handoff;
- implement Stage 5 dependency-graph verification;
- run Stage 6 security or integration tests;
- perform production qualification, release building, signing or deployment.

Any guard change beyond pure identity/classification consolidation, including evidence acquisition, digest rechecking, protected cache-write enforcement or direct-bootstrap rejection, belongs to Stage 4.

## 5. Stage 4 and Stage 5 boundaries

| Stage | Responsibility | Status in this decision |
|---|---|---|
| Stage 4 | Authenticated verifier-result handoff to the Provider Guard and enforcement before provider loading | Separate stage; contract documented in Stage 3, not implemented |
| Stage 5 | Dependency-graph verification | Separate stage; not implemented |
| Stage 6 | Security regression tests | Not authorized |
| Stage 7 | Production candidate qualification | Not authorized |
| Stage 8 | Production build and signing | Not authorized |

## 6. P-04 and plugin status

- **P-04 final acceptance remains NO-GO.**
- **Plugin activation remains DISABLED.**
- **Plugin execution remains DISABLED.**
- No package approval grants plugin execution or provider auto-registration permission.

## 7. Preserved package decisions

The new scope decision does not change any approved package decision:

- ten `example/laravel-master-core-*` Core packages retain individual approval;
- `itassistance-bd/laravel-master-core-plugin-runtime` remains an exact-name Core exception only, never an ordinary Plugin Package, with no wildcard exception;
- approved third-party packages retain individual approval;
- `laravel/passkeys` remains conditionally approved only as the required transitive dependency of approved Fortify, subject to its recorded restrictions and with feature activation disabled unless separately authorized;
- `example/laravel-master-core-crud-engine` retains its opt-in restriction;
- `laravel/tinker` retains its developer-console risk classification;
- strict fail-closed behavior and Laravel `dont-discover` defense in depth remain intact.

## 8. Conflict review

Documents reviewed for conflict:

- `docs/architecture/phase17-consolidated-owner-decision-register.md`, Sections 1 and 24–27;
- `project-management/reports/Part-17-P04-Stage-3-Scope-Resolution-and-Stage-4-Handoff.md`;
- `project-management/reports/Part-17-P04-Stage-3-Canonical-Package-Classification.md`;
- `project-management/reports/Part-17-P04-Implementation-Authorization-Package.md`;
- `project-management/decisions/P04-Provider-Metadata-Policy.md`;
- `project-management/decisions/P04-Trusted-Core-Dependency-Classification.md`;
- `project-management/decisions/P04-Release-Classification-Contract.md`.

No conflict with a previously approved decision was found. Section 26 approved Stage 3 in general; the Stage 3 reports recorded that the then-current narrower file scope blocked predicate consolidation. This decision resolves that scope question without changing the package decisions, architecture T-01–T-09, stage ordering or authorization boundaries.

## 9. Exact files changed

Documentation files changed by this task:

1. `docs/architecture/phase17-consolidated-owner-decision-register.md` — appended Section 27, `P-04 Stage 3 expanded file scope — formal owner decision recording`.
2. `project-management/reports/Part-17-P04-Stage-3-Expanded-Scope-Owner-Decision.md` — created this report.

No other file was edited, created, deleted, renamed or overwritten by this task. Pre-existing tracked and untracked working-tree changes were preserved. No approval date or signature was invented.

## 10. Operational safety confirmation

- No application source, verifier, validator, discovery, provider guard, entrypoint, bootstrap, Composer, Vendor, Trust Set, signing key, manifest, cache, release, migration, database or plugin file was modified.
- No PHP script, PHP syntax check, test, Composer command, migration, database operation, build, signing or deployment was run.
- No destructive Git command was run; nothing was cleaned, reset, stashed, restored, checked out or deleted.
- No plugin was installed, activated, registered, loaded or executed.
- No source implementation was begun.

The next action requires a separate Stage 3 implementation task under Section 26 and this scope decision. This report does not authorize that work.
