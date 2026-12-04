# P-04 Stage 3 — Canonical Package Classification Scope Review

**Date:** 2026-12-02  
**Verdict:** **BLOCKED** — the required canonical security predicate and authenticated consumer path cannot be completed within this task's file restrictions.  
**Action taken:** Read-only source/decision review, syntax-only checks and this report. No Stage 3 source implementation or Stage 4/5 work.

## 1. Executive summary and authorization

**VERIFIED:** Owner Decision Register `docs/architecture/phase17-consolidated-owner-decision-register.md` §§24–26 approves Option C, exact package decisions, T-01–T-09 and source Stages 0–5. This task authorizes Stage 3 alone and expressly prohibits changing the Release Integrity Verifier, Stage 1 validator, HTTP/CLI entrypoints and Stage 4 provider-guard execution behavior. All mandatory Stage 0–2 reports, the implementation authorization package, technical architecture and three P-04 decision documents were present and read. The target report did not exist. Current source still contains security-sensitive plugin predicates in multiple places, including the prohibited verifier file, and the Stage 2 evidence object is not passed to the provider guard. The stated stop conditions therefore apply before any source edit.

## 2. Existing detection architecture and duplicate heuristic inventory

| Exact path / symbol | Current rule and security role | Stage 3 disposition |
| --- | --- | --- |
| `bootstrap/release_integrity.php::isPluginPackage()` | Type `master-core-plugin` or `vendor/master-core-plugin-*` name; called by `validatePackageRecord()` and `validateComposerSecurityMetadata()` during pre-autoload production verification. | **Security-sensitive.** Must use or be pinned to the canonical predicate. This task forbids changing the verifier. |
| `bootstrap/core_dependency_classification_validator.php::validate()` | Exact approved `POLICY` map and a separate plugin-prefixed rejection with literal Runtime exception. | **Security-sensitive.** Package trust policy must remain exact; this task forbids changing Stage 1 validator. |
| `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php::isPluginPackageCandidate()` | Same type/name heuristic; used by `validatePackages()` and `expectedManifest()` before writing filtered `packages.php`. | **Security-sensitive.** Predicate consolidation is conceptually in scope, but evidence-consuming provider behavior and entrypoint handoff are reserved for Stage 4. |
| `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php::hostComposerVersions()` | Rejects type/name plugin candidates from host Composer versions. | **Security-sensitive.** Can consume a canonical predicate only after the pre-autoload verifier/validator relationship is specified. |
| `IsolatedPluginPackageDiscovery::discoverWithClassification()` | Validates isolated package-directory shape `master-core-plugin-*`; this is a store-path/manifest rule, not a Composer provider trust grant. | Remains separate with a documented purpose; do not replace with a Composer package-name shortcut. |

**PARTIALLY VERIFIED:** The current type/name predicates are similar but separately encoded; the verifier uses a case-insensitive name regex while guard/discovery use case-sensitive regexes. The Stage 1 validator also has its own literal exception branch. Source review therefore cannot establish one canonical policy by treating them as already equivalent. The exact Runtime name `itassistance-bd/laravel-master-core-plugin-runtime` does not match the current `vendor/master-core-plugin-*` name pattern, but a lookalike or future rule change needs shared golden vectors. None were executed or added under this task.

## 3. Approved predicate and package-policy design boundary

**VERIFIED owner policy:** Ten individual `example/laravel-master-core-*` Core approvals; exact-name `itassistance-bd/laravel-master-core-plugin-runtime` Core exception; individual Fortify, Sanctum, Tinker, Carbon and Termwind approvals; conditional `laravel/passkeys` only as Fortify's required transitive dependency; CRUD Engine opt-in; Tinker developer-console risk retained. The Stage 1 validator encodes these exact names and policy labels. The classification artifact is required by the Stage 2 verifier and must be signed inventory data. Package identity, provider classification and plugin execution permission are separate. No wildcard or prefix-based trust is approved.

**RECOMMENDATION, not implemented:** Define one dependency-free canonical Composer plugin-identity predicate with exact Runtime exception semantics, usable before autoload by the verifier and after autoload by guard/discovery, and pin all consumers with one golden-vector corpus. Keep the Stage 1 exact package allowlist as the sole package *trust* policy; a shared identity predicate must not become a second trust list. If source duplication is unavoidable across the pre-autoload boundary, require mechanical equivalence and a common vector contract rather than claiming one implementation. This task cannot edit the verifier or Stage 1 validator to complete that change.

## 4. Authenticated evidence consumption and stop condition

**VERIFIED:** `bootstrap/release_integrity.php::MasterCoreReleaseIntegrityResult::verifiedEvidence()` returns evidence only for a verifier-issued result; `isProductionVerified()` checks process-local issuance. However `public/index.php` and `artisan` currently expose only status and release-ID constants. `bootstrap/app.php` invokes the guard without passing the result/evidence, and `PluginProviderMetadataGuard::validateAndRefresh()` rereads `installed.json` and root metadata without Stage 2 digest binding. `bootstrap/core-dependency-classification.json` is absent in the current development checkout. Under this task's prohibition on entrypoint/bootstrap/guard behavior changes, a Stage 3 classifier cannot require the authenticated evidence at its actual provider-loading use site. It cannot safely treat raw status strings, mutable installed metadata or a caller-constructed evidence object as trust.

**BLOCKED dependency:** Completing T-06 across all security-sensitive consumers requires a separately scoped verifier/validator predicate-consolidation change (or an explicitly approved equivalence mechanism) and Stage 4's entrypoint-to-guard handoff. Both are outside this task's allowed edits. Implementing only a new classifier or changing guard/discovery while leaving the verifier's own predicate would falsely claim canonical enforcement. The user-provided stop rule requires reporting this rather than making a partial, misleading source change.

## 5. Files created or modified; syntax results

Only `project-management/reports/Part-17-P04-Stage-3-Canonical-Package-Classification.md` was created. No source, validator, verifier, guard, discovery, entrypoint, Composer/Vendor or existing report file was modified. Syntax-only review of the current files returned exit 0 in each case:

| Command | Result |
| --- | --- |
| `C:\newserver\xampp2\php\php.exe -l bootstrap/release_integrity.php` | No syntax errors detected; exit 0 |
| `C:\newserver\xampp2\php\php.exe -l bootstrap/core_dependency_classification_validator.php` | No syntax errors detected; exit 0 |
| `C:\newserver\xampp2\php\php.exe -l packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` | No syntax errors detected; exit 0 |
| `C:\newserver\xampp2\php\php.exe -l packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php` | No syntax errors detected; exit 0 |

No PHPUnit/Pest, Composer command, Laravel boot, production build, signing or deployment was run. Syntax checks do not prove predicate equivalence or security behavior.

## 6. Stage 3 limitations, Stage 4 entry and final verdict

**BLOCKED:** Stage 3 acceptance requires a canonical predicate at all relevant security-sensitive sites and verified evidence at the classification consumer. The first requires a verifier/validator scope exception; the second depends on Stage 4 handoff. Stage 4 should not be entered on a claim that Stage 3 is complete. The next narrowly defined action is an owner-scoped instruction permitting the exact pre-autoload predicate integration and specifying whether Stage 4 handoff may proceed subsequently; keep test execution separately gated under Stage 6. No new package trust decision is proposed.

**UNVERIFIED:** Golden-vector equivalence, forged/missing evidence negatives, Passkeys dependency-edge proof, production installed set and signed candidate remain untested. P-04 remains **NO-GO**. Plugin activation and execution remain **DISABLED**. Existing tracked and untracked work was preserved.
