# P-04 Implementation Authorization Package — Owner Review

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** the independent security reviewer requirement in this package is removed. Claude AI-assisted security audit with documented findings replaces it; security testing and audit evidence remain mandatory.

**Project:** Laravel Master Core, Part 17 P-04  
**Date:** 2026-12-02  
**Verdict:** **CONDITIONALLY READY — OWNER DECISIONS REQUIRED**  
**Boundary:** Planning only. **No implementation authorization has been granted by this task.** P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.

## A. Executive summary

**VERIFIED:** The owner approved Option C exact provider allowlisting, signed inventory inclusion, reuse of the Release Integrity Verifier, the individual package decisions and T-01–T-09. Source inspection shows the verifier and pre-autoload entrypoints exist, while the signed classification artifact, semantic validator, authenticated digest handoff and production provider-set enforcement do not. The current guard reads local installed metadata and can rebuild Laravel's package manifest without verified classification evidence. A distinct implementation authorization is therefore needed. Production `--no-dev` build, signed candidate and loader-set qualification require later, separate authority and evidence.

**RECOMMENDATION:** Authorize bounded source work for Stages 0–5 only after reviewing the precise file scope and schema freeze below; decide test execution, candidate qualification and production build/signing separately. This package records proposals, not owner approvals.

## B. Approved architecture baseline

**VERIFIED authority:** `docs/architecture/phase17-consolidated-owner-decision-register.md` §§24–25, particularly §25.1–25.9, controls newer T-01–T-09 decisions. The older Passkeys DEFER and per-package `environment` proposal in `project-management/decisions/P04-Release-Classification-Contract.md` are superseded by §25.5 and §25.4. `project-management/decisions/P04-Provider-Metadata-Policy.md` records Option C, exact-name classification and strict failure; `P04-Trusted-Core-Dependency-Classification.md` records the ten individual Core approvals, exact-name Runtime Core exception, approved third-party packages and conditions. `project-management/reports/Part-17-P04-Implementation-Readiness-and-Execution-Plan.md` is the most recent readiness assessment; its conditional verdict is supported by the source recheck below. `Part-17-P04-Technical-Architecture-Resolution.md` supplies the technical design later approved in register §25. `Part-17-P04-Owner-Decision-Package.md`, `Part-17-P04-Provider-Metadata-Source-Compatibility-Review.md` and `Part-17-P04-Metadata-Only-Negative-Security-Audit.md` are evidence and historical proposals; they do not grant implementation authority.

The approved baseline is: exact provider allowlisting; signed `bootstrap/core-dependency-classification.json` in `REQUIRED_ARTIFACTS`; verifier-owned semantic checks and non-secret authenticated evidence; one canonical plugin predicate with exact-name `itassistance-bd/laravel-master-core-plugin-runtime` Core exception; conditional `laravel/passkeys` only as Fortify's required transitive dependency; CRUD Engine opt-in; Tinker inclusion conditional with developer-console risk; production `--no-dev` and exact installed provider-set binding; `dont-discover` defense in depth; fail closed; no provider approval granting plugin execution. The ten approved Core packages and third-party approvals remain individual exact-name decisions, not namespace or vendor wildcard grants.

## C. Source-verified implementation scope

**VERIFIED current state:** `bootstrap/release_integrity.php::MasterCoreReleaseIntegrityVerifier::verify()` authenticates active release identity, external Trust Set, canonical signed manifest, inventory hashes and a Composer graph; `MasterCoreReleaseIntegrityResult` exposes only status/code/release ID. `REQUIRED_ARTIFACTS` lacks the classification file. `validateProductionComposerGraph()` accepts a local `dev:true` installed view when it matches lock `packages` plus `packages-dev`. `public/index.php` and `artisan` run verification before autoload and expose status/release-ID constants. `bootstrap/app.php` verifies installed guard identity and invokes `PluginProviderMetadataGuard::validateAndRefresh()` after app creation, before provider registration. The guard reads `installed.json` and root `composer.json` without verified hash evidence and filters plugin-shaped entries before replacing `bootstrap/cache/packages.php`. `composer.json` currently says `dont-discover: []`. This is an unimplemented approved design, not an alternative owner policy.

| Exact file | Current responsibility | Proposed change and reason | Dependency, invariant, risk, verification |
| --- | --- | --- | --- |
| `bootstrap/release_integrity.php` | Standalone pre-autoload verifier, result, `REQUIRED_ARTIFACTS`, inventory/Composer graph, canonical JSON and duplicate-key scanner | **Confirmed required:** require and semantically validate classification, enforce production graph/reference/closure, expose authenticated digest/build evidence; implements T-01–T-03/T-09 | Freeze schema first. Keep verifier dependency-free, external Trust Set and current signature policy. Risk: rejects older releases, parsing/regression. Unit positive/negative signed fixtures and exact failure codes. |
| `public/index.php` | HTTP verification before autoload; 503 on failure | **Confirmed required:** pass authenticated result/evidence to bootstrap, fail on absent production evidence | Depends on result contract. No raw metadata/secret output; HTTP entrypoint negative fixture. |
| `artisan` | CLI verification before autoload; exit 78 on failure | **Confirmed required:** same evidence handoff and failure rule | Depends on result contract. CLI entrypoint negative fixture. |
| `bootstrap/app.php` | Creates app, checks installed guard class/path, refreshes package manifest | **Confirmed required:** require verified production evidence before guard write or protected provider registration; reject direct bootstrap bypass | Depends on entrypoints/result and guard. Risk: development bootstrap regression; targeted direct-bootstrap and development-mode checks. |
| `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | Filters plugin candidates, reads mutable installed/root metadata, writes filtered `packages.php` | **Confirmed required:** consume only verifier-bound evidence; hash actual read bytes, enforce exact provider classification and denial before cache write; preserve plugin exclusion | Depends on schema/verifier handoff. Risk: provider load or cache regression; guard unit/bootstrap tests. |
| `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php` | Classifies plugin packages in installed graph for isolated metadata discovery | **Confirmed required for T-06:** align predicate with canonical policy and exact Runtime exception | Depends on normative predicate/golden vectors. Risk: catalog identity drift; discovery regression vectors. |
| `composer.json` | Root dependencies and `extra.laravel.dont-discover: []` | **Possible later change only after inspection/approval:** add exact `dont-discover` defense-in-depth entries if needed; do not alter dependencies in Stages 0–5 | Composer root mutation is separately restricted; no claim that `dont-discover` grants trust. Check Laravel discovery behavior before scope approval. |
| `packages/core/plugin-runtime/composer.json` | Declares Runtime→Audit Logs `^0.1.0` | **Inspect/reconcile only:** compare edge with root, lock and candidate installed graph; no automatic edit | Any dependency edit requires separate Composer/lock authority; exact parity test in a later candidate. |

**Possible additional source:** If a separate dependency-free canonical predicate module is selected, its exact new path must be reviewed and included in signed required inventory before authorization; it is **not** assumed to exist. The smallest authorized proposal can instead use one normative specification and shared golden-vector tests for verifier/guard/discovery copies, because the verifier runs before Composer autoload.

**Files to remain untouched under this package:** production manifest/lock, `vendor/`, Trust Set and keys, release artifacts, `.env`, database/migrations, plugin package code, generated cache and deployment pointer. Test files are a proposed Stage 6 scope, not authorized now.

## D. Stage-based implementation proposal

The ordered stage definitions below specify prerequisites, tasks, positive/negative acceptance, evidence, failure and rollback. **None is currently authorized for execution.** The Stage 0 baseline is planning here; a future implementation baseline still requires the owner's scoped authorization.

| Stage | Objective; exact expected files; prerequisites and tasks | Security invariant; positive/negative acceptance and retained evidence | Failure handling, rollback, authorization |
| --- | --- | --- | --- |
| **0 — Baseline and preconditions** | Read-only snapshot of `bootstrap/release_integrity.php`, entrypoints, `bootstrap/app.php`, guard, discovery, root/package Composer manifests, lock and installed inventory; record Git status and §25 decisions; resolve any true source/decision contradiction before edits. | Source hashes/paths, package edge and current test/fixture side effects recorded. Positive: complete baseline. Negative: missing source, contradictory decision or unsafe test target stops. Retain source/Git evidence without secrets. | Stop with no edit; preserve all work. **Planning only now; later baseline execution needs separate scope.** |
| **1 — Classification schema and validator** | `bootstrap/release_integrity.php` plus proposed `tests/Unit/ReleaseIntegrityVerifierTest.php` fixtures; freeze schema v1 against §25, add `REQUIRED_ARTIFACTS`, canonical/duplicate/closed-field and exact provider-set parser. Requires Stage 0 and explicit schema approval. | Positive: canonical complete approved set. Negative: missing, malformed, duplicate, wildcard, unauthorized, plugin-shaped and unknown fields. Retain fixture bytes, fixed result codes and assertions. | `inventory_incomplete` when missing; distinct `classification_*` semantic failures; no partial trust. Revert only scoped future edits with owner-controlled review, never a signed release. **NOT AUTHORIZED.** |
| **2 — Verifier integration/evidence** | Extend result and `verify()` in `bootstrap/release_integrity.php`; amend `public/index.php`, `artisan` and focused verifier tests. Requires Stage 1. Bind release/build IDs and classification, manifest, lock and installed SHA-256. | Positive: digests only on `production_verified`; negative: signature/digest/identity mismatch and absent evidence. Retain exact fixture/result evidence; no reread trusted without digest. | Fail before autoload; HTTP 503/CLI 78. Do not downgrade to development. Controlled source rollback only. **NOT AUTHORIZED.** |
| **3 — Canonical classification** | Verifier predicate, `PluginProviderMetadataGuard.php`, `IsolatedPluginPackageDiscovery.php`; golden-vector test corpus at existing verifier/guard/discovery test locations. Requires Stages 1–2. Exact Runtime exception, approved package list, Passkeys conditional rule. | Positive: approved exact providers, Runtime exception, Fortify→Passkeys. Negative: wildcard, plugin-shaped, unclassified provider, predicate drift. Retain vectors and per-consumer outputs. | Fail before provider cache write; never infer trust from name/type alone. Controlled scoped rollback. **NOT AUTHORIZED.** |
| **4 — Laravel bootstrap enforcement** | `public/index.php`, `artisan`, `bootstrap/app.php`, guard; focused bootstrap fixture tests. Requires Stages 2–3. Cover direct/alternate entrypoints and cached package manifest. | Positive: authenticated evidence reaches guard before registration. Negative: direct bootstrap, forged/stale evidence, changed installed bytes, unsafe cache. Retain entrypoint status/exit and no-provider-load assertions. | Fail closed before protected providers; no partial manifest publication. Preserve development metadata-only flow. **NOT AUTHORIZED.** |
| **5 — Graph and inventory consistency** | `bootstrap/release_integrity.php` and its unit fixtures; inspect `composer.json`, `composer.lock`, `vendor/composer/installed.json` and Runtime package manifest without modifying dependency artifacts. Requires Stages 1–4. Check `dev:false`, no dev packages, exact names/versions/references, dependency closure and set equality. | Positive: isolated production-shaped fixture and exact conditional inclusions. Negative: dev package, missing edge, reference/version/digest/provider mismatch. Retain graph comparison and fixed errors. | Reject candidate; do not repair or build under this stage. **NOT AUTHORIZED.** |
| **6 — Security regression tests** | Proposed extensions to `tests/Unit/ReleaseIntegrityVerifierTest.php`, existing `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php`, existing `packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php`, and focused bootstrap fixture. Requires separately scoped test authorization and safe fixture preflight. | T-01–T-16 and extra §25 conditions, positive/negative cases, no plugin execution; retain command, environment, fixture hashes, results/skips. Historical tests are not fresh acceptance. | Stop on unexpected write/target or bypass; do not weaken tests. Preserve fixtures except explicitly authorized temporary cleanup. **NOT AUTHORIZED.** |
| **7 — Production candidate qualification** | No current file edits authorized; future isolated candidate manifest, lock, installed inventory, classification, release verifier and loader-set evidence. Requires Stages 1–6 acceptance and separate candidate authority. | Positive signed exact no-dev graph and loader set; negative tamper, omitted provider, stale identity and bypass. Retain complete candidate/verification evidence. | Quarantine failed candidate; keep prior release. **NOT AUTHORIZED.** |
| **8 — Production build/signing** | Separate operator-controlled `--no-dev` build, manifest/lock generation, inventory signing and release approval under an exact future authorization; no current file scope. Requires Stage 7 plan and owner/operator/independent review. | Positive signed candidate with external Trust Set verification; negative any mismatch blocks publication. Retain operator, target, artifact digests and approval evidence without secret material. | Never modify signed bytes in place; no switch on failure. **NOT AUTHORIZED.** |

## E. Stage authorization matrix

| Stage | Proposed scope | Current authorization |
| --- | --- | --- |
| Stage 0 | Baseline and preconditions | Planning only |
| Stage 1 | Artifact schema and validator | NOT AUTHORIZED |
| Stage 2 | Verifier integration | NOT AUTHORIZED |
| Stage 3 | Canonical classification | NOT AUTHORIZED |
| Stage 4 | Bootstrap enforcement | NOT AUTHORIZED |
| Stage 5 | Dependency consistency | NOT AUTHORIZED |
| Stage 6 | Security regression tests | NOT AUTHORIZED |
| Stage 7 | Production qualification | NOT AUTHORIZED |
| Stage 8 | Production build and signing | NOT AUTHORIZED |

## F. Mandatory security invariants

**Owner-approved requirements, not implementation claims:** Missing or invalid classification fails closed; every provider-bearing installed package needs an exact approved classification; no plugin-shaped package gains Core trust through a wildcard; the Runtime exception matches only `itassistance-bd/laravel-master-core-plugin-runtime`; identity, version, reference and digest match authenticated release bytes; the classification is in the signed inventory; consumers cannot trust mutable unverified `installed.json`; production excludes dev dependencies; Passkeys stays conditional on Fortify's required transitive edge; provider metadata approval never grants execution; every HTTP/CLI/direct bootstrap path enforces the same production release policy; any verification failure prevents protected provider loading. The external Trust Set remains outside the release and no `APP_ENV` value establishes trust. These boundaries are from owner register §§24–25 and `bootstrap/release_integrity.php`/entrypoint architecture.

## G. T-01–T-16 security-test mapping

**RECOMMENDATION only; tests not run.** R = `tests/Unit/ReleaseIntegrityVerifierTest.php`; G = `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php`; D = `packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php`; B = proposed focused bootstrap-level fixture. D is a feature test and requires separate side-effect review. Source-compatibility review §10 is the scenario baseline; a named historical test is not classification acceptance.

| ID | Threat and expected result | Stage; proposed test and level; required evidence |
| --- | --- | --- |
| T-01 | Approved Core provider lost: exact set retained | 1/3/6; R+G unit, B bootstrap; signed fixture and cached set |
| T-02 | Unclassified provider-bearing package: reject before cache write | 1/3/6; R+G unit; fixed code and no-write assertion |
| T-03 | Provider-free unclassified package: allowed without grant | 1/6; R+G unit; no provider registration |
| T-04 | Duplicate package key or provider: reject | 1/6; R unit; duplicate-key and set assertions |
| T-05 | Classification/installed provider conflict: reject | 1/5/6; R+G unit; exact set mismatch |
| T-06 | Artifact absent: `inventory_incomplete` | 1/2/6; R unit; required-artifact fixture |
| T-07 | Artifact tampered: digest failure before parse | 2/6; R unit; signed fixture/tamper result |
| T-08 | Plugin package provider enters Core discovery: reject | 3/6; R+G unit and D feature; no instantiation |
| T-09 | Predicate copies drift: identical golden-vector results | 3/6; R+G unit and D feature; same corpus, all outputs |
| T-10 | Wildcard/vendor grant: reject | 1/6; R unit; invalid classification code |
| T-11 | Uppercase/path/nonexact name: reject | 1/6; R unit; identity failure |
| T-12 | Plugin-named Core listing: reject; exact Runtime exception retained | 3/6; R+G unit; paired vector results |
| T-13 | Heuristic FQCN bypass: unclassified package rejected | 3/6; R+G unit; no cache write |
| T-14 | Dev dependency in production: reject | 5/6; R unit; `dev:true`/dev-set result |
| T-15 | Classification passes but execution activates: impossible | 4/6; G+B integration; `executionEnabled=false`, no plugin provider load |
| T-16 | Installed metadata changed after verification: reject | 2/4/6; R+G+B bootstrap; digest mismatch before write |

Additional negative coverage: conditional Passkeys without Fortify edge or exact classification, wrong Runtime identity, version/reference mismatch, production manifest/lock/inventory digest mismatch, release/build ID mismatch, direct-bootstrap bypass, forged evidence, stale package cache and failed signature. Record exact commands, outputs, fixture provenance and skips only after separate authorization.

## H. Outstanding blockers

**VERIFIED source snapshot:** `composer.json` declares Runtime and ten Core packages; CRUD is installed locally despite opt-in classification. `packages/core/plugin-runtime/composer.json` and `composer.lock` show Runtime→Audit Logs `^0.1.0`; this alone does not close owner register §25.10's production-edge discrepancy. Local `vendor/composer/installed.json` says `dev:true` and has 147 packages; lock has 111 production plus 36 dev packages. Counts are not exact identity/reference parity or a production build. The inspected verifier result lacks build/digest evidence; no classification artifact is present in required artifacts.

| Blocker | Missing resolution and stage affected | Gate |
| --- | --- | --- |
| Actual production `--no-dev` build | Authorized isolated build and retained graph evidence; 7–8 | Production qualification |
| Production manifest/lock generation | Exact candidate pair and authenticated digests; 7–8 | Production qualification |
| Production signature verification | Real candidate signature, external pinned Trust Set and independent check; 7–8 | Final P-04 |
| Runtime–Audit Logs dependency edge | Reconcile source/root/lock/installed references and closure on actual candidate; 0/5/7 | Candidate qualification; source change only if mismatch confirmed |
| Workspace/lock/Vendor parity | Exact identity/version/reference/provider comparison, not count; 5/7 | Production qualification |
| Production Laravel loader set | Actual boot and provider list from qualified candidate; 4/6/7 | Final P-04 |
| Release/build binding | Implement result evidence and negative tests; 2/4/6 | Implementation acceptance |
| Independent security review | Review T-01–T-16, entrypoints, route/cache and fail-closed evidence; 6–7 | Final P-04 |
| Final owner acceptance | Complete acceptance matrix and explicit owner GO, currently absent | Final P-04 |

**PARTIALLY VERIFIED:** source extension points and local dependency declarations. **UNVERIFIED:** candidate exact graph, actual production signature, provider set and independent acceptance. The absence of currently unimplemented §25 mechanisms is a known implementation gap, not permission to weaken the approved architecture.

## I. Risks and rollback boundary

**RECOMMENDATION:** Provider classification can break legitimate Core loading; verifier changes can reject older release formats; direct bootstrap may bypass entrypoint evidence; lock/installed drift or Passkeys condition can misclassify providers. Before each future stage, retain source and fixture baseline; require positive Core provider preservation and negative rejection tests. Any mismatch stops before provider registration or cache write. Do not switch release on a failed candidate. A verified prior release may remain selected under a separately authorized release procedure, but never edit signed release bytes or weaken the classifier to force boot. Keep Trust Set, keys and previous evidence untouched. No destructive rollback commands are proposed.

## J. Owner approval checklist — each item independent

These statements are proposed for explicit owner **approve / reject / defer** decisions. None is approved by this report.

1. **Implementation scope:** Approve, reject or defer only the exact source scope in Section C and the §25-compliant schema/evidence contract; any new file or dependency artifact edit requires separate review.
2. **Stages 0–5:** Approve, reject or defer bounded source implementation and isolated fixture creation for Stages 0–5, excluding Composer, Vendor, production build, signing, deployment and activation.
3. **Stage 6:** Separately approve, reject or defer exact safe security-test commands, disposable fixture boundary, expected side effects and stop conditions before execution.
4. **Stage 7:** Separately approve, reject or defer production candidate qualification against a named isolated target after implementation/test acceptance.
5. **Stage 8:** Separately approve, reject or defer the named operator, environment, manifest/lock build, `--no-dev`, signing material boundary, release artifact and publication sequence.
6. **Independent review:** Approve, reject or defer an independent security reviewer and required evidence scope before final P-04 consideration.
7. **Final acceptance:** Reserve P-04 GO/NO-GO to a later explicit owner decision after all implementation, negative tests, production loader-set, signature, route/cache and independent security evidence is available.

## K. Final verdict and safety declaration

**CONDITIONALLY READY — OWNER DECISIONS REQUIRED.** The source and approved design support an actionable bounded implementation proposal, but the exact schema and test authority need owner review, and production/independent evidence remains outstanding. **No implementation authorization has been granted by this task.** P-04 is **NO-GO**. Plugin activation and execution remain **DISABLED**. Part 17.2's paused status is not changed.

This task read the nine mandatory decision/report documents, current verifier, entrypoints, bootstrap, guard, discovery, Runtime provider and Composer metadata. It created only this report. No existing file was changed; no PHP/bootstrap command, test, Composer operation, database operation, Vendor edit, production build, signing, deployment, plugin registration, activation or execution occurred. Existing Git/workspace state was preserved.
