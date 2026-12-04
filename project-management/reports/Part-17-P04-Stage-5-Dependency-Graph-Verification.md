# Part 17 / P-04 — Stage 5 Dependency Graph Verification

**Task:** P-04 Stage 5 implementation
**Authorization:** Register Section 26 (`P04-IMPLEMENTATION-AUTHORIZATION-STAGES-0-5`) and Section 25 T-09
**Scope source:** `project-management/reports/Part-17-P04-Implementation-Authorization-Package.md`, Sections C–D
**Date:** 2026-12-02
**Final verdict:** **PASS — STAGE 5 IMPLEMENTATION COMPLETE**
**P-04 acceptance:** **NO-GO**
**Plugin activation / execution:** **DISABLED**
**Stage 6 / 7 / 8:** NOT STARTED, NOT AUTHORIZED BY THIS TASK

---

## 1. Approved Stage 5 requirements and source decisions

| Requirement | Authority |
|---|---|
| Exact package identities, versions and source references between lock and installed inventory | Register Section 25 T-09; `Part-17-P04-Technical-Architecture-Resolution.md` Section 3.9 |
| Dependency closure for root and transitive `require` edges | OD-P04-BUILD-04; Register Section 17.4 |
| Production scope: `dev:false`, no dev packages in production | Register Section 24 A/D; T-04/T-09 |
| Conditional dependencies: Fortify→Passkeys and Runtime→Audit Logs | Register Section 25 T-05; Section 27 package conditions |
| Provider-bearing set consistency | Register Sections 24–25; Stage 1 validator and Stage 2 evidence |
| No second trust list; use canonical `MasterCorePackageClassification` | Register Section 27; Stage 3 implementation |
| Evidence-bound verification; no runtime acceptance from static checks | Register Sections 25–26; Stage 4 implementation |

The authorization package Stage 5 row authorizes `bootstrap/release_integrity.php` and explicitly says to inspect `composer.json`, `composer.lock`, `vendor/composer/installed.json` and the Runtime manifest **without modifying dependency artifacts**. That is the only source file changed in this task.

## 2. Dependency graph architecture

Stage 5 extends the signed pre-autoload release gate. `MasterCoreReleaseIntegrityVerifier::verify()` still verifies the external Trust Set, manifest signature, complete inventory and digests, then the Composer graph, then the classification artifact. The new Stage 5 validator is called inside `validateProductionComposerGraph()` after name/version/type set comparison and before generated-artifact policy checks.

A successful graph validation is therefore part of the same verification path that issues `MasterCoreReleaseIntegrityResult` and `MasterCoreVerifiedReleaseEvidence` in Stage 2. Stage 4's guard continues to recheck the resulting digests before publishing `packages.php`. No new trust root, service or persistence layer was introduced.

## 3. Direct and transitive dependency verification

New helper `validateProductionDependencyGraph()` (`bootstrap/release_integrity.php`, line 1097):

- builds the production package map from `composer.lock` `packages` only;
- resolves `require` edges through exact production package names plus `provide`/`replace` aliases;
- skips only platform requirements (`php`, `ext-*`, `lib-*`, `composer-*`);
- verifies root `composer.json` `require` edges and every production package's `require` edges resolve to production packages or aliases;
- compares normalized `require` maps (name and constraint) between each installed package and its locked counterpart, failing on any added, removed or changed edge;
- rejects unresolved or unexpected edges with `composer_closure_invalid` or `composer_require_edge_mismatch`.

`provide`/`replace` aliases are derived only from production lock packages. Development package names are not used as closure aliases.

## 4. Production/dev dependency handling

- `installed.dev !== false` fails with `development_package_in_production`.
- A package present in both lock `packages-dev` and lock `packages` fails with `development_package_in_production`.
- The installed package set must exactly equal lock `packages` when `dev:false`; dev packages cannot enter the production graph.
- Stage 4's guard independently rejects `dev:true` before cache publication.

## 5. Provider-bearing package verification

Stage 5 does not create a new provider policy. The Stage 1 exact `POLICY` map and Stage 2 classification validator remain authoritative. Stage 2 compares the exact provider-bearing installed set to the signed classification artifact; Stage 4's guard revalidates those bytes against evidence and enforces them before `packages.php` is written. Stage 5 adds only graph-level consistency for the packages that declare providers.

No provider is registered, instantiated or loaded during graph inspection.

## 6. Canonical classification integration

`MasterCorePackageClassification` from Stage 3 is preserved unchanged. Stage 5 uses the existing `validComposerPackageName()` delegation to the canonical `validName()` for exact, case-sensitive package names. No wildcard, namespace-prefix, substring or case-insensitive identity rule was added.

Preserved without change:

- exact Core Runtime exception `itassistance-bd/laravel-master-core-plugin-runtime`;
- conditional Passkeys approval;
- CRUD Engine opt-in restriction;
- Tinker developer-console risk classification;
- all individually approved Core and third-party packages.

## 7. Authenticated evidence integration

Stage 5 runs inside `verify()` before evidence issuance. It consumes only bytes already authenticated by the signed inventory through the verifier's `$read()` helper. It never accepts a caller-supplied dependency graph or status string. The resulting evidence digests cover the same `composer.json`, `composer.lock` and `installed.json` bytes that Stage 5 compares. Stage 4's guard rechecks those digests before use.

## 8. Exact references and conditional edges

`composerReference()` extracts a non-empty `dist.reference`, falling back to `source.reference`, from both lock and installed records. Each installed package's reference must equal its locked counterpart via `hash_equals`; missing or mismatched references fail with `composer_reference_invalid` or `composer_reference_mismatch`.

Verified by read-only inspection before implementation: all 147 installed packages have a `dist.reference`, all corresponding lock entries have a `dist.reference`, and 0 reference mismatches were observed in the current tree.

Explicit conditional edges are enforced in both lock and installed metadata:

- `itassistance-bd/laravel-master-core-plugin-runtime` requires `example/laravel-master-core-audit-logs`;
- `laravel/fortify` requires `laravel/passkeys`.

Missing edges fail with `composer_conditional_dependency_missing`.

## 9. Fail-closed cases

| Condition | Fixed failure code |
|---|---|
| `installed.dev` not false | `development_package_in_production` |
| Dev package also in production lock | `development_package_in_production` |
| Malformed or duplicate production package identity | `composer_metadata_invalid` / `composer_graph_inconsistent` |
| Root or transitive `require` edge unresolved | `composer_closure_invalid` |
| Lock/installed `require` set or constraints differ | `composer_require_edge_mismatch` |
| Missing source/dist reference | `composer_reference_invalid` |
| Reference mismatch | `composer_reference_mismatch` |
| Installed/locked production set mismatch | `composer_graph_inconsistent` |
| Runtime→Audit Logs or Fortify→Passkeys edge absent | `composer_conditional_dependency_missing` |
| Any Stage 1–4 failure | Existing fixed codes, unchanged |

No warning-only fallback was added.

## 10. Exact files modified

Only one source file was modified:

- `bootstrap/release_integrity.php` — added Stage 5 graph verification call, `validateProductionDependencyGraph()`, `productionRequireEdgesResolved()`, `normalizeRequires()` and `composerReference()`.

Plus the required report at `project-management/reports/Part-17-P04-Stage-5-Dependency-Graph-Verification.md`.

No Composer manifest, lockfile, Vendor file, Trust Set, signing key, release artifact, cache, environment file, database or plugin file was modified. Stage 3 classification API, Stage 1 validator, Stage 2 evidence contract, Stage 4 entrypoints and guard are unchanged.

## 11. Verification performed and results

- Syntax-only check: `C:\newserver\xampp2\php\php.exe -l bootstrap/release_integrity.php` returned **No syntax errors detected**, exit **0**.
- Read-only static inventory check of current lock/installed references: 147 installed packages, 147 lock production entries at check time context, 0 reference mismatches and 0 missing references.
- No PHP application code was executed. Syntax and static inspection do not establish runtime security acceptance or production qualification.

## 12. Tests and Composer operations not performed

No PHPUnit, Pest, integration or security test suite was run. No Composer install, update, require, remove or dump-autoload was run. No migration, database operation, production `--no-dev` build, signing, deployment, plugin installation, activation or execution occurred.

## 13. Initial and final Git status

Initial baseline: `C:\Users\mhamu\AppData\Local\Temp\opencode\p04-stage5-baseline.txt`, 316 entries. Final status before creating this report: 316 entries, with no added or removed status lines. `bootstrap/release_integrity.php` was already untracked, so the content edit did not change its status line. After this report is created, the only new status entry is this report.

No destructive Git command was used; nothing was cleaned, reset, stashed, restored, checked out, deleted, moved or renamed. Existing tracked and untracked work was preserved.

## 14. Remaining Stage 6 requirements

Stage 6 remains separately unauthorized. Required future evidence includes:

- T-01–T-16 negative and positive security tests;
- forged/constructed/cloned/serialized evidence, missing handoff and direct-bootstrap bypass;
- digest, release/build identity, provider-map and cache-write failures;
- exact graph fixtures for dev package leakage, missing edges, reference/version mismatch, conditional Passkeys, CRUD opt-in and Tinker risk;
- genuine signed fixture success and no-provider-instantiation assertions;
- documented commands, fixture provenance, results and skips.

## 15. Unresolved risks and limitations

- No production `--no-dev` candidate, production manifest/lock, signed classification artifact or Trust Set-backed release exists locally.
- Version-constraint satisfaction is not solved by a Composer semver engine; Stage 5 verifies edge presence, identity, version, reference and edge equality. Full constraint solving remains a production-candidate concern.
- Workspace source parity and generated loader-set verification remain Stage 7 requirements.
- Runtime behavior of the new checks is unverified without Stage 6 tests.
- Independent security review and final owner acceptance remain pending.

## 16. Final verdict

**PASS — STAGE 5 IMPLEMENTATION COMPLETE.**

The documented Stage 5 graph requirements are implemented in the single authorized source file, using existing authenticated bytes and the canonical classification API. Existing package decisions and security boundaries are preserved. No unauthorized implementation, test, build, signing or deployment occurred.

P-04 remains **NO-GO**. Plugin activation and execution remain **DISABLED**. Stage 6 was not started.
