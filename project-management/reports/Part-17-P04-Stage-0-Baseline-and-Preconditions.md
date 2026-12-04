# P-04 Stage 0 — Baseline and Preconditions

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** human independent review is removed project-wide; Claude AI-assisted security audit is the accepted review approach. Security testing and audit evidence remain mandatory. Historical reviewer language in this baseline is not a current blocker.

**Date:** 2026-12-02  
**Scope:** Stage 0 read-only inspection; this report is the only new file. Stages 1–5 were not started.  
**Verdict:** **PASS for Stage 0 baseline only.** This is not implementation acceptance, production qualification or P-04 GO.

## 1. Executive summary

**VERIFIED:** Owner Decision Register §26 authorizes the approved source scope and Stages 0–5, while this task executes Stage 0 alone. The branch, commit, Git status, current source paths, approved architecture and dependency views were inspected. The signed classification artifact, semantic validator, verified digest handoff and exact production provider-set enforcement are absent from current source; these are documented implementation gaps for later stages. Local installed metadata is a `dev:true` installation, not a production candidate. No source contradiction requires an unapproved architectural change; the unimplemented §25 requirements must be added under the separately sequenced stages.

## 2. Owner authorization confirmation

**VERIFIED:** `docs/architecture/phase17-consolidated-owner-decision-register.md` §24 records Option C and package decisions; §25 approves T-01–T-09; §26 formally approves the exact P-04 source scope and Stages 0–5. §26 keeps Stage 6 tests, Stage 7 qualification and Stage 8 build/signing unauthorized; independent security review is required/pending and P-04 is NO-GO. Supporting current documents read: `project-management/reports/Part-17-P04-Implementation-Authorization-Package.md`, `Part-17-P04-Implementation-Readiness-and-Execution-Plan.md`, `Part-17-P04-Technical-Architecture-Resolution.md`, and `project-management/decisions/P04-Provider-Metadata-Policy.md`, `P04-Trusted-Core-Dependency-Classification.md`, `P04-Release-Classification-Contract.md`. Historical Passkeys DEFER and per-package environment proposals in earlier revisions are superseded by register §25.5 and §25.4. No owner identity or signature is inferred beyond the recorded provenance.

## 3. Git and repository baseline

**VERIFIED:** Branch `main`; HEAD `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`. Before creating this report, `git status --porcelain=v1 -uall` returned **579 entries: 86 tracked modifications and 493 untracked paths**. SHA-256 of those lines joined by LF (no terminal newline), encoded UTF-8: `0298a1a62ebafc7dd1d3e87e21c41764d0ccacc4d49bf9567c9287a3e9e36756`. This fingerprint is a baseline aid, not evidence that the worktree is clean. The complete pre-report status listing is preserved in the appendix of this same report; untracked files are treated as user work.

Relevant tracked changes already present: `artisan`, `bootstrap/app.php`, `public/index.php`, `composer.json`, `composer.lock`. Relevant untracked paths already present: `bootstrap/release_integrity.php`, the Plugin Runtime package tree, `docs/architecture/phase17-consolidated-owner-decision-register.md`, the P-04 readiness/authorization/architecture reports and other project work. All 579 pre-existing entries were preserved. No Git mutation was performed.

## 4. Source file baseline

SHA-256 values are of the read-only current files before this report was created. A path being untracked does not make it disposable.

| Exact path (SHA-256) | Current responsibility and security behavior | Limitation / dependent stage |
| --- | --- | --- |
| `bootstrap/release_integrity.php` (`70e26f82399a4fa2134a36d8fbae4259636d7e6fbadf5e2ef3894ce763befb95`) | `MasterCoreReleaseIntegrityVerifier::verify()` checks release pointer/ID, external Trust Set, signed manifest, artifact hashes and Composer graph before autoload. `canonicalJson()`, duplicate-key scanner and `validateCompleteInventory()` exist. | `REQUIRED_ARTIFACTS` omits classification; result has no build/digest channel; production graph accepts local `dev:true`. Stages 1, 2, 3, 5. |
| `public/index.php` (`71135dce9e6f375928e4004927ab17e6419be288013be660dae8cb47d2b89434`) | Verifies before Composer autoload; returns 503 on failure; exports status and verified release ID. | No classification/Composer digest handoff. Stages 2, 4. |
| `artisan` (`d5955aff50d455254f18051ecc6a2c1be96b67ad2d13d27faa52eb4aa3fd3271`) | Verifies before autoload; exit 78 on failure; exports status/release ID. | Same evidence gap. Stages 2, 4. |
| `bootstrap/app.php` (`08a3ebb8fe934f872f80e15a800822ae8ebbdf9a86c85e4954ce259552e8826d`) | Creates Laravel, verifies installed guard class/implementation path, calls `PluginProviderMetadataGuard::validateAndRefresh()` before returning app. | Direct bootstrap lacks authenticated evidence requirement; guard can write before classification proof. Stage 4. |
| `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php` (`240930b6dda1c31e1ee9a8855f78903778ee908a088e9363b2309d07d927b982`) | `validateAndRefresh()` checks vendor/cache paths, reads `installed.json` and root manifest, filters plugin candidates and replaces `bootstrap/cache/packages.php` if needed. | Reread bytes have no verifier digest binding; ordinary provider packages are retained without explicit allowlist. Stages 3, 4. |
| `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php` (`1047d7f104a03ac11e2f8e4bf894809dafd18535ede60d277033d2e8112db2af`) | `discoverWithClassification()` and `hostComposerVersions()` inspect isolated package store and installed graph with a plugin-name/type predicate. | Predicate copy needs canonical agreement and exact Runtime exception evidence. Stage 3. |
| `packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php` (`7b1e6aac95591c72e95b04f4ace890f9f40eef976fd1ca2f711d33eb55732f38`) | `register()` binds Runtime services; `boot()` performs metadata-only inspection after app boot. | Too late to protect earlier Composer/Laravel provider discovery; no Stage 1–5 change justified solely from current evidence. |
| `composer.json` (`127278c594f4405a5a0c2380184b83fd350d451c0e886c53b076444823b452eb`) | Root package/dependency declarations; `extra.laravel.dont-discover: []`. | Defense in depth currently empty; dependency edits are outside Stage 0 and need separate scope. Stages 3, 5 inspect. |
| `composer.lock` (`5e2fbeb2f0233a0d2c4e608c227f04c1b24f9150feaad7936a906eebbb87373d`) | Locked production and dev package records; Runtime→Audit Logs and Fortify→Passkeys edges visible. | Not a generated no-dev production lock; exact candidate parity unknown. Stage 5 inspect. |
| `vendor/composer/installed.json` (`79b78c6d9241a2f72f865201bcb89900e1f2f88a401523341d3d09ab85e39329`) | Local Composer installed inventory, `dev:true`, 147 packages. | Read-only local evidence only, not qualified production installation. Stages 2, 5 inspect. |
| `packages/core/plugin-runtime/composer.json` (`73224650bb41f6f52ed397c2b6381eae6e943fa4c1512a47dd475813c9105ecf`) | Workspace Runtime package declares Audit Logs `^0.1.0`. | Exact candidate edge/reference needs later reconciliation. Stage 5 inspect. |

## 5. Approved architecture verification

| Approved requirement (§25) | Current evidence | Stage 0 classification |
| --- | --- | --- |
| Option C explicit provider allowlisting | Guard retains ordinary providers after metadata shape checks; no classification file | **BLOCKED for implementation**, mapped to Stages 1/3/4 |
| Exact `bootstrap/core-dependency-classification.json` | File absent; path absent from required list | **UNVERIFIED as implemented**, Stage 1 |
| Required artifact and semantic validation | `REQUIRED_ARTIFACTS`/inventory checks exist; no classification validator | **PARTIALLY VERIFIED foundation**, Stage 1 |
| Authenticated digest/release/build evidence | Signed artifact digest checks and release ID exist; result lacks build/artifact digests | **PARTIALLY VERIFIED foundation**, Stage 2 |
| Exact-name Runtime exception; canonical predicate | Verifier, guard and discovery have similar separate name/type predicates; current name does not match ordinary plugin prefix | **PARTIALLY VERIFIED**, Stage 3 golden vectors |
| Strict failure | Verifier failures are terminal in HTTP/CLI; no classification failure yet | **PARTIALLY VERIFIED**, Stages 1–4 |
| HTTP/CLI enforcement | Both entrypoints verify before autoload; `bootstrap/app.php` guard runs before app return | **PARTIALLY VERIFIED**; direct/alternate bootstrap needs Stage 4 proof |
| Workspace/lock/installed consistency | Verifier compares installed names/version/type to lock; no approved classification/reference/closure proof | **PARTIALLY VERIFIED**, Stage 5 |
| Production dev exclusion | Local `installed.dev=true`; verifier accepts this local graph form | **BLOCKED for production**, Stage 5 plus authorized build |
| `dont-discover` defense in depth | Root array is empty; guard processes ignore list | **PARTIALLY VERIFIED** mechanism, exact production configuration open |

**Source contradiction assessment:** The source does not implement several approved future requirements, but no existing behavior requires reversing the approved §25 architecture. The earlier report's proposed per-package `environment` field is superseded by §25.4; it must not be carried into Stage 1. The current `dev:true` allowance is a Stage 5 hardening target, not production compliance. No fix was made.

## 6. Package and dependency baseline

**VERIFIED distinct views:** Root `composer.json` requires the ten individually approved `example/laravel-master-core-*` Core packages, Runtime, Tinker and framework; CRUD Engine appears in the root require set but its approved policy remains opt-in. Workspace `packages/core/plugin-runtime/composer.json` requires `example/laravel-master-core-audit-logs:^0.1.0`. `composer.lock` has 111 `packages` and 36 `packages-dev`, records Runtime→Audit Logs `^0.1.0` and Fortify→Passkeys `^0.2.0`. Local `vendor/composer/installed.json` has 147 packages, `dev:true`; by count it matches 111+36, which is **not** exact parity or no-dev evidence. The installed view contains providers for the ten Core packages, Runtime, Fortify, Passkeys, Sanctum, Tinker, Carbon and Termwind. The installed Runtime record is version `0.1.0` and uses a path repository; an absent source reference there is not by itself a mismatch conclusion. Actual production installation is **UNVERIFIED**.

**Approved classification conditions:** `laravel/passkeys` is conditionally approved only as Fortify's required transitive dependency; the workspace lock contains that edge, and feature activation remains unapproved. CRUD Engine is opt-in, so approval does not require inclusion in every production profile. Tinker remains included locally/root-required and carries the documented developer-console risk; a future move to `require-dev` is not authorized by Stage 0. Development-only packages must be absent from a qualified production installed set. Runtime→Audit Logs appears in workspace manifest and lock, but the owner register still lists production-edge reconciliation as unresolved; Stage 5 must compare actual candidate identity/version/reference/closure before closing it.

## 7. Security invariant baseline

**VERIFIED owner requirements, not achieved implementation:** no missing/invalid or unclassified provider metadata may pass; no plugin-shaped package receives wildcard Core trust; only exact Runtime name is exceptional; signed inventory authenticates classification; every consumer uses release-bound evidence rather than mutable unverified `installed.json`; production `dev:false` and no dev package; Passkeys conditional; provider approval does not permit plugin execution; HTTP/CLI/direct bootstrap must fail before protected provider loading. The present verifier/entrypoint design supports these controls, but signed classification and evidence handoff are not yet present. P-04 remains NO-GO and plugin activation/execution disabled.

## 8. Preconditions satisfied and outstanding blockers

**VERIFIED satisfied for Stage 0:** §26 authorization; current branch/commit/status; all mandatory decision documents; source file paths; pre-autoload verifier and entrypoints; reusable canonical JSON, duplicate-key, inventory and digest code; existing guard and isolated discovery locations; approved package-policy baseline. Existing changes were preserved.

| Blocker | Current evidence | Missing evidence / required resolution | Gate |
| --- | --- | --- | --- |
| Production `--no-dev` build | Local `installed.dev=true` | Separate authorized candidate build; no dev package | Production qualification |
| Production manifest/lock | Workspace root/lock only | Exact generated production candidate pair/digests | Production qualification |
| Signature verification | Verifier source exists | Real candidate signed-manifest result and Trust Set evidence | Final P-04 |
| Runtime–Audit Logs edge | Workspace manifest and lock show `^0.1.0` | Candidate installed reference/closure comparison | Stage 5/candidate |
| Exact installed parity | Local counts 147 vs 111+36 only | Full name/version/reference/provider comparison | Stage 5/candidate |
| Production loader set | Guard source only | Actual qualified Laravel provider-set observation | Final P-04 |
| Release/build binding | Result has release ID only | Stage 2 authenticated build/digest channel and tests | Stage 2–4 acceptance |
| Independent security review | Requirement in §26 | Named review and complete negative evidence | Final P-04 |

**BLOCKED for production acceptance:** all production-specific items above. They do not prevent Stage 1 source design/implementation under the separately sequenced §26 authorization, provided its schema is frozen and Stage 6 tests are not run without their own approval.

## 9. Stage 1–5 entry criteria (not executed)

| Stage | Concrete entry criteria and dependency order |
| --- | --- |
| 1 — Schema/validator | Stage 0 report accepted; §25.1–25.9 controlling; exact v1 schema/field normalization reviewed against real root/lock/installed metadata; `bootstrap/core-dependency-classification.json` absent today; no superseded per-package `environment`; preservation of existing work. Do not generate production artifact. |
| 2 — Verifier/evidence | Stage 1 implementation reviewed; required path and semantic failures distinct; result fields and release/build binding defined; pre-autoload dependency-free behavior retained. No Stage 6 test execution until separately authorized. |
| 3 — Canonical classification | Stage 1 schema and Stage 2 evidence contract stable; exact Runtime exception, package allowlist/Passkeys/CRUD/Tinker conditions and golden-vector corpus specified; no wildcard trust. |
| 4 — Bootstrap enforcement | Stage 2/3 evidence transport and predicate stable; HTTP, CLI, direct/alternate bootstrap inventory complete; guard write ordering and development-mode behavior specified; no protected provider loaded before check. |
| 5 — Graph consistency | Stages 1–4 source contracts stable; workspace, lock and local installed views separately identified; exact reference/closure and dev-exclusion rules specified; Runtime→Audit edge reconciled on a candidate only when later build authorization exists. No Composer/Vendor mutation. |

## 10. Stage 0 acceptance checklist

| Criterion | Result |
| --- | --- |
| §26 owner authorization verified | **VERIFIED** |
| Git branch, HEAD, tracked/untracked baseline recorded | **VERIFIED** |
| Pre-existing work preserved | **VERIFIED** for this task's operations |
| Relevant source paths/classes and limits verified | **VERIFIED** |
| Approved architecture mapped to source and gaps | **VERIFIED** |
| Historical/superseded proposal conflict documented | **VERIFIED** |
| Stage 1–5 prerequisites and ordering identified | **VERIFIED** |
| No unauthorized operation | **VERIFIED** |

## 11. Final verdict and operational safety

**Stage 0 PASS. Stage 1 entry: READY for a separate, scoped execution task under §26 after exact schema review; Stage 1 was not started here.** The PASS certifies baseline/precondition recording only. Implementation and production acceptance remain unverified. Stages 6–8 remain unauthorized; P-04 remains NO-GO; plugin activation/execution remain DISABLED.

Only read-only file, Git and metadata inspection plus creation of this report occurred. No existing source/document was modified; no Composer command, PHP script, Laravel boot, test, database operation, Vendor edit, classification artifact, production build, manifest/lock generation, signing, Trust Set change, deployment or plugin operation occurred.

## Appendix — complete pre-report Git status

The lines below are the output of `git status --porcelain=v1 -uall` before this report was created. They are recorded as baseline evidence, not cleanup candidates.

```text
 M artisan
 M bootstrap/app.php
 M composer.json
 M composer.lock
 M config/database.php
 M docs/architecture/master-roadmap.md
 M package-lock.json
 M package.json
 M packages/core/audit-logs/resources/js/pages/AuditLogsPage.test.ts
 M packages/core/audit-logs/resources/js/pages/AuditLogsPage.vue
 M packages/core/audit-logs/src/Console/PurgeExpiredAuditEventsCommand.php
 M packages/core/audit-logs/src/Http/Controllers/AuditEventController.php
 M packages/core/audit-logs/src/Providers/AuditLogsServiceProvider.php
 M packages/core/audit-logs/src/Services/DatabaseAuditLogger.php
 M packages/core/audit-logs/src/Support/AuditEventCatalog.php
 M packages/core/audit-logs/tests/Feature/AuditLogsTest.php
 M packages/core/auth/resources/js/src/auth.css
 M packages/core/auth/resources/js/src/pages/AuthPage.test.ts
 M packages/core/auth/resources/js/src/pages/AuthPage.vue
 M packages/core/auth/resources/views/app.blade.php
 M packages/core/module-manager/resources/js/pages/ModulesPage.test.ts
 M packages/core/module-manager/resources/js/pages/ModulesPage.vue
 M packages/core/notifications/resources/js/pages/NotificationCenterPage.test.ts
 M packages/core/notifications/resources/js/pages/NotificationCenterPage.vue
 M packages/core/roles-permissions/config/roles-permissions.php
 M packages/core/roles-permissions/resources/js/api.ts
 M packages/core/roles-permissions/resources/js/index.ts
 M packages/core/roles-permissions/resources/js/pages/AccessDeniedPage.vue
 M packages/core/roles-permissions/resources/js/pages/PermissionsPage.vue
 M packages/core/roles-permissions/resources/js/pages/RolesPage.vue
 M packages/core/roles-permissions/resources/js/pages/RolesPermissionsPages.test.ts
 M packages/core/roles-permissions/resources/js/pages/UserRolesPage.vue
 M packages/core/roles-permissions/resources/js/routes.test.ts
 M packages/core/roles-permissions/resources/js/routes.ts
 M packages/core/roles-permissions/resources/js/types.ts
 M packages/core/roles-permissions/routes/api.php
 M packages/core/roles-permissions/src/Actions/RoleManager.php
 M packages/core/roles-permissions/src/Http/Controllers/RolesController.php
 M packages/core/roles-permissions/src/Models/Role.php
 M packages/core/roles-permissions/src/Providers/RolesPermissionsServiceProvider.php
 M packages/core/roles-permissions/src/Support/AuthorizationResolver.php
 M packages/core/roles-permissions/src/Support/PermissionRegistry.php
 M packages/core/roles-permissions/src/Support/RoleAssignmentResolver.php
 M packages/core/roles-permissions/tests/Feature/RolesPermissionsTest.php
 M packages/core/settings/resources/js/SettingsApp.test.ts
 M packages/core/settings/resources/js/SettingsApp.vue
 M packages/core/settings/resources/js/types.ts
 M packages/core/settings/resources/views/settings.blade.php
 M packages/core/settings/src/Services/SettingsManager.php
 M packages/core/system-health/resources/js/pages/SystemHealthPage.test.ts
 M packages/core/system-health/resources/js/pages/SystemHealthPage.vue
 M packages/core/ui/src/components/forms/CoreMultiSelect.test.ts
 M packages/core/ui/src/components/forms/CoreMultiSelect.vue
 M packages/core/ui/src/components/forms/CoreSearchSelect.test.ts
 M packages/core/ui/src/components/forms/CoreSearchSelect.vue
 M packages/core/ui/src/components/tables/CoreDataTable.test.ts
 M packages/core/ui/src/components/tables/CoreDataTable.vue
 M packages/core/ui/src/styles/forms.css
 M packages/core/user-management/package.json
 M packages/core/user-management/resources/js/pages/UserDetailsPage.vue
 M packages/core/user-management/resources/js/pages/UserFormPage.vue
 M packages/core/user-management/resources/js/pages/UserImportDialog.test.ts
 M packages/core/user-management/resources/js/pages/UserImportDialog.vue
 M packages/core/user-management/resources/js/pages/UserListPage.test.ts
 M packages/core/user-management/resources/js/pages/UserListPage.vue
 M packages/core/user-management/resources/js/pages/UserManagementLayout.vue
 M packages/core/user-management/resources/js/pages/UserTrashPage.vue
 M packages/core/user-management/tests/Feature/UserManagementTest.php
 M packages/tools/project-generator/resources/profiles/master-core-v1.json
 M packages/tools/project-generator/src/Installation/ProjectInstaller.php
 M packages/tools/project-generator/tests/ProjectGeneratorTest.php
 M public/index.php
 M resources/css/admin.css
 M resources/css/app.css
 M resources/js/admin/AdminIcon.vue
 M resources/js/admin/AdminShell.vue
 M resources/js/admin/routes.test.ts
 M resources/js/admin/routes.ts
 M resources/js/auth.ts
 M resources/js/settings.ts
 M scripts/run-playwright-e2e.mjs
 M tests/browser/admin-responsive.spec.ts
 M tests/browser/core-completion.spec.ts
 M tests/browser/phase15-users.spec.ts
 M tests/browser/support.ts
 M tests/e2e/prepare-database.php
?? .github/workflows/phase17-p04-security.yml
?? .github/workflows/plugin-runtime-mysql-integration.yml
?? .github/workflows/plugin-runtime-symlink-security.yml
?? .impeccable/config.json
?? bootstrap/release_integrity.php
?? docs/architecture/phase16-plugin-architecture-proposal.md
?? docs/architecture/phase17-2-audit-connection-owner-decision-package.md
?? docs/architecture/phase17-2-audit-connection-transaction-contract-review.md
?? docs/architecture/phase17-2-database-acceptance-evidence-review.md
?? docs/architecture/phase17-2-runtime-audit-implementation-authorization-package.md
?? docs/architecture/phase17-2-runtime-audit-implementation-compatibility-gate.md
?? docs/architecture/phase17-2-runtime-audit-owner-approval-final.md
?? docs/architecture/phase17-2-runtime-audit-remaining-owner-decisions.md
?? docs/architecture/phase17-2-runtime-audit-storage-final-owner-review.md
?? docs/architecture/phase17-2-runtime-audit-storage-transaction-design.md
?? docs/architecture/phase17-2-runtime-ddl-owner-approval-package.md
?? docs/architecture/phase17-3-decision-2-cache-publication-technical-specification.md
?? docs/architecture/phase17-3-decision-2-generation-pointer-fencing-addendum.md
?? docs/architecture/phase17-3-decision-2-publication-protocol-feasibility-review.md
?? docs/architecture/phase17-3-local-capability-evidence-follow-up.md
?? docs/architecture/phase17-3-local-host-capability-qualification.md
?? docs/architecture/phase17-3-trusted-cache-evidence-publication-proposal.md
?? docs/architecture/phase17-activation-state-decision-record.md
?? docs/architecture/phase17-composer-constraint-evaluator-assessment.md
?? docs/architecture/phase17-consolidated-acceptance-matrix.md
?? docs/architecture/phase17-consolidated-architecture-specification.md
?? docs/architecture/phase17-consolidated-implementation-readiness-assessment.md
?? docs/architecture/phase17-consolidated-implementation-roadmap.md
?? docs/architecture/phase17-consolidated-owner-decision-register.md
?? docs/architecture/phase17-deferred-verifier-evidence-assessment.md
?? docs/architecture/phase17-deferred-verifier-owner-decision-package.md
?? docs/architecture/phase17-development-roadmap-dashboard.md
?? docs/architecture/phase17-full-consolidated-audit-and-completion-master-plan.md
?? docs/architecture/phase17-generated-composer-loader-verification-specification.md
?? docs/architecture/phase17-generated-loader-static-parser-contract.md
?? docs/architecture/phase17-generated-loader-static-parser-design.md
?? docs/architecture/phase17-isolated-dependency-verifier-owner-approval-sheet.md
?? docs/architecture/phase17-isolated-dependency-verifier-owner-decision-package.md
?? docs/architecture/phase17-master-verifier-and-p04-02c-progression-assessment.md
?? docs/architecture/phase17-owner-approval-matrix.md
?? docs/architecture/phase17-p04-02c-gap-resolution-implementation-plan.md
?? docs/architecture/phase17-p04-alternative-architecture-investigation.md
?? docs/architecture/phase17-p04-bc-prototype-report.md
?? docs/architecture/phase17-p04-contract-hardening-report.md
?? docs/architecture/phase17-p04-declarative-contributions-report.md
?? docs/architecture/phase17-p04-feasibility-and-acceptance-plan.md
?? docs/architecture/phase17-p04-final-readiness-report.md
?? docs/architecture/phase17-p04-registration-boundary-investigation.md
?? docs/architecture/phase17-parser-acquisition-integrity-authorization-package.md
?? docs/architecture/phase17-parser-acquisition-integrity-owner-approval-sheet.md
?? docs/architecture/phase17-plugin-lifecycle-implementation-plan.md
?? docs/architecture/phase17-plugin-security-execution-architecture.md
?? docs/architecture/phase17-production-build-owner-approval-sheet.md
?? docs/architecture/phase17-production-build-owner-decision-package.md
?? docs/architecture/phase17-production-build-profile.md
?? docs/architecture/phase17-publisher-trust-store-governance.md
?? docs/architecture/phase17-runtime-ddl-contract-proposal.md
?? docs/architecture/phase17-runtime-ddl-technical-evidence-plan.md
?? docs/architecture/phase17-stage-17-2a-approval-package.md
?? docs/architecture/prototypes/phase17-p04-bc/feasibility.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/conformance.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/app.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/cache/routes-v7.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/providers.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/composer.json
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/config/app.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/app.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/cache/routes-v7.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/providers.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/composer.json
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/config/app.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/app.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/cache/routes-v7.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/providers.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/composer.json
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/config/app.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/app.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/cache/routes-v7.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/providers.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/composer.json
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/config/app.php
?? docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/app.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/cache/routes-v7.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/providers.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/composer.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/config/app.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/bootstrap/providers.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/composer.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/config/app.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/composer.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/config/app.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/bootstrap/providers.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/composer.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/config/app.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/app.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/cache/routes-v7.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/providers.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/composer.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/config/app.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/bootstrap/providers.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/composer.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/config/app.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/bootstrap/cache/.keep
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/bootstrap/cache/packages.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/bootstrap/cache/services.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/bootstrap/providers.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/composer.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/config/app.php
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/vendor/composer/installed.json
?? docs/architecture/prototypes/phase17-p04-declarative-contributions/prototype.php
?? docs/architecture/prototypes/phase17-p04-final-assessment/sqlite-snapshot-assessment.php
?? docs/architecture/prototypes/phase17-p04-registration-boundary/boundary.php
?? docs/architecture/prototypes/phase17-p04/feasibility.php
?? docs/audits/authenticated-crud-integration-verification.md
?? docs/audits/post-fix-verification.md
?? docs/design/DESIGN-IMPLEMENTATION-ROADMAP.md
?? docs/design/MASTER-DESIGN-SYSTEM.md
?? docs/design/MODULE-DESIGN-MAPPING.md
?? docs/reports/core-regression-report.md
?? docs/reports/database-compatibility-report.md
?? docs/reports/hosting-compatibility-report.md
?? docs/reports/master-core-final-implementation-report.md
?? docs/reports/phase17-0-contract-freeze-final-acceptance-report.md
?? docs/reports/phase17-stage-17-2a-owner-approval-summary.md
?? docs/reports/plugin-runtime-implementation-report.md
?? docs/reports/release-readiness-report.md
?? docs/reports/remaining-owner-decisions.md
?? docs/reports/security-acceptance-report.md
?? packages/core/audit-logs/src/Contracts/ConnectionAwareAuditLogger.php
?? packages/core/plugin-runtime/.gitattributes
?? packages/core/plugin-runtime/PLUGIN_PACKAGES.md
?? packages/core/plugin-runtime/composer.json
?? packages/core/plugin-runtime/database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php
?? packages/core/plugin-runtime/database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php
?? packages/core/plugin-runtime/database/migrations/2026_12_02_010000_create_master_core_plugin_runtime_audit_events_table.php
?? packages/core/plugin-runtime/phpunit.lifecycle-mysql.xml
?? packages/core/plugin-runtime/phpunit.mysql.xml
?? packages/core/plugin-runtime/phpunit.xml
?? packages/core/plugin-runtime/routes/api.php
?? packages/core/plugin-runtime/src/Bootstrap/EntrypointVerifiedApplicationReleaseProvider.php
?? packages/core/plugin-runtime/src/Bootstrap/MetadataOnlyPluginRuntimeBootstrap.php
?? packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php
?? packages/core/plugin-runtime/src/Bootstrap/PluginRuntimeBootstrapResult.php
?? packages/core/plugin-runtime/src/Bootstrap/PluginRuntimeBootstrapStatus.php
?? packages/core/plugin-runtime/src/Bootstrap/RuntimeSafeModeDecision.php
?? packages/core/plugin-runtime/src/Bootstrap/RuntimeSafeModePolicy.php
?? packages/core/plugin-runtime/src/Cache/RuntimeCacheAssessment.php
?? packages/core/plugin-runtime/src/Cache/RuntimeCacheAssessmentStatus.php
?? packages/core/plugin-runtime/src/Cache/RuntimeCacheConsistencyVerifier.php
?? packages/core/plugin-runtime/src/Cache/RuntimeCacheEvidence.php
?? packages/core/plugin-runtime/src/Catalog/ValidatedPluginPackageCatalog.php
?? packages/core/plugin-runtime/src/Configuration/PluginConfigurationStore.php
?? packages/core/plugin-runtime/src/Configuration/PluginConfigurationValidationException.php
?? packages/core/plugin-runtime/src/Configuration/PluginConfigurationValidator.php
?? packages/core/plugin-runtime/src/Console/RuntimeStatusCommand.php
?? packages/core/plugin-runtime/src/Contracts/ActivationSnapshotProvider.php
?? packages/core/plugin-runtime/src/Contracts/InvalidPluginPackageCatalog.php
?? packages/core/plugin-runtime/src/Contracts/PluginCatalog.php
?? packages/core/plugin-runtime/src/Contracts/PluginContext.php
?? packages/core/plugin-runtime/src/Contracts/PluginPermissionContributor.php
?? packages/core/plugin-runtime/src/Contracts/PluginProvider.php
?? packages/core/plugin-runtime/src/Contracts/PublicationAuditRecorder.php
?? packages/core/plugin-runtime/src/Contracts/PublicationAuthorizer.php
?? packages/core/plugin-runtime/src/Contracts/PublicationRepository.php
?? packages/core/plugin-runtime/src/Contracts/PublisherTrustStore.php
?? packages/core/plugin-runtime/src/Contracts/RuntimeActorProvider.php
?? packages/core/plugin-runtime/src/Contracts/RuntimeLifecycleEligibilityVerifier.php
?? packages/core/plugin-runtime/src/Contracts/VerifiedApplicationReleaseProvider.php
?? packages/core/plugin-runtime/src/Contributions/DeclarativeContributionValidator.php
?? packages/core/plugin-runtime/src/Contributions/PluginContributionCatalog.php
?? packages/core/plugin-runtime/src/Data/ActivationSnapshot.php
?? packages/core/plugin-runtime/src/Data/InvalidPluginPackage.php
?? packages/core/plugin-runtime/src/Data/PackageAuthenticity.php
?? packages/core/plugin-runtime/src/Data/PluginContextData.php
?? packages/core/plugin-runtime/src/Data/PluginDescriptor.php
?? packages/core/plugin-runtime/src/Data/PluginManifest.php
?? packages/core/plugin-runtime/src/Data/PluginPackageDiscoveryResult.php
?? packages/core/plugin-runtime/src/Dependencies/PluginDependencyResolver.php
?? packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php
?? packages/core/plugin-runtime/src/Exceptions/ActivationStateUnavailableException.php
?? packages/core/plugin-runtime/src/Exceptions/PluginCatalogUnavailableException.php
?? packages/core/plugin-runtime/src/Exceptions/PluginValidationException.php
?? packages/core/plugin-runtime/src/Exceptions/PublicationConflictException.php
?? packages/core/plugin-runtime/src/Exceptions/PublicationPackageUnavailableException.php
?? packages/core/plugin-runtime/src/Exceptions/PublicationUnavailableException.php
?? packages/core/plugin-runtime/src/Exceptions/RuntimeOperationAdmissionException.php
?? packages/core/plugin-runtime/src/Http/Controllers/PluginAuditTimelineController.php
?? packages/core/plugin-runtime/src/Http/Controllers/PluginCatalogController.php
?? packages/core/plugin-runtime/src/Http/Controllers/PluginPublicationController.php
?? packages/core/plugin-runtime/src/Http/Controllers/RuntimeLifecycleAuditController.php
?? packages/core/plugin-runtime/src/Http/RequestFieldGuard.php
?? packages/core/plugin-runtime/src/Http/Requests/IndexPluginAuditEventsRequest.php
?? packages/core/plugin-runtime/src/Http/Requests/IndexRuntimeLifecycleAuditRequest.php
?? packages/core/plugin-runtime/src/Installation/DataOnlyPluginInstaller.php
?? packages/core/plugin-runtime/src/Installation/PluginInstallationInventory.php
?? packages/core/plugin-runtime/src/Installation/PluginInstallationRecoveryStatus.php
?? packages/core/plugin-runtime/src/Installation/PluginInstallationResult.php
?? packages/core/plugin-runtime/src/Installation/PluginInstallationState.php
?? packages/core/plugin-runtime/src/Manifest/ManifestErrorCode.php
?? packages/core/plugin-runtime/src/Manifest/PluginManifestValidator.php
?? packages/core/plugin-runtime/src/Manifest/VersionConstraint.php
?? packages/core/plugin-runtime/src/Operations/DatabaseRuntimeLifecycleEligibilityVerifier.php
?? packages/core/plugin-runtime/src/Operations/DatabaseRuntimeLifecycleWriter.php
?? packages/core/plugin-runtime/src/Operations/PersistentRuntimeLeaseManager.php
?? packages/core/plugin-runtime/src/Operations/RuntimeActor.php
?? packages/core/plugin-runtime/src/Operations/RuntimeLeaseToken.php
?? packages/core/plugin-runtime/src/Operations/RuntimeLifecycleEligibilityResult.php
?? packages/core/plugin-runtime/src/Operations/RuntimeLifecycleEligibilityStatus.php
?? packages/core/plugin-runtime/src/Operations/RuntimeLifecycleExecutionResult.php
?? packages/core/plugin-runtime/src/Operations/RuntimeLifecycleRequest.php
?? packages/core/plugin-runtime/src/Operations/RuntimeOperationAdmissionResult.php
?? packages/core/plugin-runtime/src/Operations/RuntimeOperationStateMachine.php
?? packages/core/plugin-runtime/src/Operations/RuntimeOperationStatus.php
?? packages/core/plugin-runtime/src/Operations/RuntimeOperationType.php
?? packages/core/plugin-runtime/src/Operations/UnavailableRuntimeLifecycleEligibilityVerifier.php
?? packages/core/plugin-runtime/src/Operations/WebRequestRuntimeActorProvider.php
?? packages/core/plugin-runtime/src/PluginApiVersion.php
?? packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php
?? packages/core/plugin-runtime/src/Publication/ConnectionBoundPublicationAuditRecorder.php
?? packages/core/plugin-runtime/src/Publication/GatePublicationAuthorizer.php
?? packages/core/plugin-runtime/src/Publication/PublicationAction.php
?? packages/core/plugin-runtime/src/Publication/PublicationActor.php
?? packages/core/plugin-runtime/src/Publication/PublicationBinding.php
?? packages/core/plugin-runtime/src/Publication/PublicationDecision.php
?? packages/core/plugin-runtime/src/Publication/PublicationEligibilityResult.php
?? packages/core/plugin-runtime/src/Publication/PublicationEligibilityService.php
?? packages/core/plugin-runtime/src/Publication/PublicationEligibilityStatus.php
?? packages/core/plugin-runtime/src/Publication/PublicationPackageFacts.php
?? packages/core/plugin-runtime/src/Publication/PublicationPackageFactsFactory.php
?? packages/core/plugin-runtime/src/Publication/PublicationReasonCode.php
?? packages/core/plugin-runtime/src/Publication/PublicationStatus.php
?? packages/core/plugin-runtime/src/Publication/PublicationSubmission.php
?? packages/core/plugin-runtime/src/Publication/PublicationWorkflowService.php
?? packages/core/plugin-runtime/src/Registry/PluginRegistry.php
?? packages/core/plugin-runtime/src/Repositories/DatabaseActivationSnapshotRepository.php
?? packages/core/plugin-runtime/src/Repositories/DatabasePublicationRepository.php
?? packages/core/plugin-runtime/src/Repositories/DatabaseRuntimeOperationAdmission.php
?? packages/core/plugin-runtime/src/Routing/CoreRouteRegistrar.php
?? packages/core/plugin-runtime/src/Routing/PluginRouteOwnershipRegistry.php
?? packages/core/plugin-runtime/src/Support/CanonicalGeneration.php
?? packages/core/plugin-runtime/src/Support/CanonicalPackageContentHasher.php
?? packages/core/plugin-runtime/src/Support/DuplicateJsonKeyDetector.php
?? packages/core/plugin-runtime/src/Support/RuntimeLifecycleAuditTable.php
?? packages/core/plugin-runtime/src/Trust/PackageSignatureVerifier.php
?? packages/core/plugin-runtime/src/Trust/PublisherKeyRecord.php
?? packages/core/plugin-runtime/src/Trust/UnavailablePublisherTrustStore.php
?? packages/core/plugin-runtime/tests/Feature/C4StatefulSessionHttpTest.php
?? packages/core/plugin-runtime/tests/Feature/DatabasePublicationRepositoryTest.php
?? packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php
?? packages/core/plugin-runtime/tests/Feature/PluginAuditTimelineApiTest.php
?? packages/core/plugin-runtime/tests/Feature/PluginCatalogApiTest.php
?? packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php
?? packages/core/plugin-runtime/tests/Feature/PluginRuntimeProviderBootstrapTest.php
?? packages/core/plugin-runtime/tests/Feature/PluginTimelineDatabaseRbacTest.php
?? packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php
?? packages/core/plugin-runtime/tests/Feature/PublicationAuditRetentionTest.php
?? packages/core/plugin-runtime/tests/Feature/RuntimeAuditAuthorizationBoundaryTest.php
?? packages/core/plugin-runtime/tests/Feature/RuntimeLifecycleAuditApiTest.php
?? packages/core/plugin-runtime/tests/Fixtures/OfflineComposerRepository.php
?? packages/core/plugin-runtime/tests/Fixtures/PluginProviderManifestWorker.php
?? packages/core/plugin-runtime/tests/Fixtures/PluginPublicationTestSchema.php
?? packages/core/plugin-runtime/tests/Fixtures/PublicationPackageFixture.php
?? packages/core/plugin-runtime/tests/Fixtures/metadata-package/plugin.json
?? packages/core/plugin-runtime/tests/Integration/DatabaseActivationSnapshotRepositoryMySqlTest.php
?? packages/core/plugin-runtime/tests/Integration/IsolatedLifecycleMySqlTarget.php
?? packages/core/plugin-runtime/tests/Integration/IsolatedRuntimeAuditFixture.php
?? packages/core/plugin-runtime/tests/Integration/IsolatedRuntimeLifecycleMySqlTest.php
?? packages/core/plugin-runtime/tests/Integration/IsolatedRuntimeLifecycleWorker.php
?? packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php
?? packages/core/plugin-runtime/tests/Unit/CanonicalPackageContentHasherTest.php
?? packages/core/plugin-runtime/tests/Unit/Configuration/PluginConfigurationValidatorTest.php
?? packages/core/plugin-runtime/tests/Unit/Contributions/DeclarativeContributionValidatorTest.php
?? packages/core/plugin-runtime/tests/Unit/Contributions/PluginContributionCatalogTest.php
?? packages/core/plugin-runtime/tests/Unit/DatabaseActivationSnapshotRepositoryTest.php
?? packages/core/plugin-runtime/tests/Unit/DatabaseRuntimeLifecycleEligibilityVerifierTest.php
?? packages/core/plugin-runtime/tests/Unit/DatabaseRuntimeLifecycleWriterTest.php
?? packages/core/plugin-runtime/tests/Unit/DatabaseRuntimeOperationAdmissionDependencyFailureTest.php
?? packages/core/plugin-runtime/tests/Unit/DatabaseRuntimeOperationAdmissionTest.php
?? packages/core/plugin-runtime/tests/Unit/Http/RequestFieldGuardTest.php
?? packages/core/plugin-runtime/tests/Unit/Installation/DataOnlyPluginInstallerTest.php
?? packages/core/plugin-runtime/tests/Unit/Installation/PluginInstallationResultTest.php
?? packages/core/plugin-runtime/tests/Unit/Manifest/VersionConstraintTest.php
?? packages/core/plugin-runtime/tests/Unit/MetadataOnlyPluginRuntimeBootstrapTest.php
?? packages/core/plugin-runtime/tests/Unit/PackageSignatureVerifierTest.php
?? packages/core/plugin-runtime/tests/Unit/PersistentRuntimeLeaseConnectionFailureTest.php
?? packages/core/plugin-runtime/tests/Unit/PersistentRuntimeLeaseManagerTest.php
?? packages/core/plugin-runtime/tests/Unit/PluginDependencyResolverTest.php
?? packages/core/plugin-runtime/tests/Unit/PluginManifestValidatorTest.php
?? packages/core/plugin-runtime/tests/Unit/PluginRegistryTest.php
?? packages/core/plugin-runtime/tests/Unit/PublicationContractsTest.php
?? packages/core/plugin-runtime/tests/Unit/PublicationMigrationSourceTest.php
?? packages/core/plugin-runtime/tests/Unit/RuntimeCacheConsistencyVerifierTest.php
?? packages/core/plugin-runtime/tests/Unit/RuntimeLeaseTokenTest.php
?? packages/core/plugin-runtime/tests/Unit/RuntimeLifecycleAuditStorageTest.php
?? packages/core/plugin-runtime/tests/Unit/RuntimeLifecycleContractTest.php
?? packages/core/plugin-runtime/tests/Unit/RuntimeLifecycleExecutionResultTest.php
?? packages/core/plugin-runtime/tests/Unit/RuntimeMigrationSourceTest.php
?? packages/core/plugin-runtime/tests/Unit/RuntimeStatusCommandTest.php
?? packages/core/plugin-runtime/tests/Unit/ValidatedPluginPackageCatalogTest.php
?? packages/core/plugin-runtime/tests/bootstrap.php
?? packages/core/roles-permissions/database/migrations/2026_11_21_000000_add_soft_deletes_to_master_core_roles.php
?? packages/core/roles-permissions/resources/js/pages/RoleTrashPage.test.ts
?? packages/core/roles-permissions/resources/js/pages/RoleTrashPage.vue
?? packages/core/roles-permissions/resources/js/pages/RolesPermissionsIcon.vue
?? packages/core/roles-permissions/resources/js/pages/RolesPermissionsSecondaryPages.test.ts
?? packages/core/roles-permissions/src/Console/CreateSuperAdminCommand.php
?? packages/core/roles-permissions/tests/Unit/AuthorizationResolverTest.php
?? packages/core/user-management/resources/js/pages/UserDetailsPage.test.ts
?? packages/core/user-management/resources/js/pages/UserFormPage.test.ts
?? project-management/decisions/P04-Provider-Metadata-Policy.md
?? project-management/decisions/P04-Release-Classification-Contract.md
?? project-management/decisions/P04-Trusted-Core-Dependency-Classification.md
?? project-management/reports/Laravel-Master-Core-Plugin-System-Implementation-Progress.md
?? project-management/reports/Part-01-to-16-Completion-Evidence-and-Remaining-Work-Assessment.md
?? project-management/reports/Part-01-to-16-Corrected-Roadmap-Mapping-and-Completion-Assessment.md
?? project-management/reports/Part-17-0-C4-Stateful-Session-HTTP-Acceptance-Report.md
?? project-management/reports/Part-17-0-C4-Stateful-Session-Test-Feasibility.md
?? project-management/reports/Part-17-0-Complete-Evidence-Reconstruction-Audit.md
?? project-management/reports/Part-17-0-Final-Full-Acceptance-Review.md
?? project-management/reports/Part-17-0-Protected-HTTP-Test-Architecture-Assessment.md
?? project-management/reports/Part-17-0-Provider-Consumer-Contract-Signoff.md
?? project-management/reports/Part-17-0-Sanctum-Tokenable-Model-Compatibility-Assessment.md
?? project-management/reports/Part-17-1-Focused-Test-Verification-Report.md
?? project-management/reports/Part-17-1-Read-Only-Audit-Report.md
?? project-management/reports/Part-17-2-Disposable-MySQL-Target-Readiness-Preflight.md
?? project-management/reports/Part-17-2-MySQL-Audit-Fixture-Correction-Report.md
?? project-management/reports/Part-17-2-MySQL-Integration-Test-Code-Audit.md
?? project-management/reports/Part-17-P04-Final-Owner-Decision-Package.md
?? project-management/reports/Part-17-P04-Implementation-Authorization-Package.md
?? project-management/reports/Part-17-P04-Implementation-Readiness-and-Execution-Plan.md
?? project-management/reports/Part-17-P04-Metadata-Only-Negative-Security-Audit.md
?? project-management/reports/Part-17-P04-Owner-Decision-Package.md
?? project-management/reports/Part-17-P04-Provider-Metadata-Source-Compatibility-Review.md
?? project-management/reports/Part-17-P04-Technical-Architecture-Resolution.md
?? project-management/reports/Stage-17-Architecture-Batch-2L-P04-Critical-Blocker-Resolution-and-Loader-Design.md
?? project-management/reports/Stage-17-Authentication-and-Inventory-Blocker-Investigation.md
?? project-management/reports/Stage-17-Browser-Acceptance-Runtime-Investigation.md
?? project-management/reports/Stage-17-Final-Authenticated-Browser-Acceptance.md
?? project-management/reports/Stage-17-Final-Browser-Acceptance-Blocker-Resolution.md
?? project-management/reports/Stage-17-Implementation-Authorization-Package.md
?? project-management/reports/Stage-17-Implementation-Batch-1-Runtime-Foundation.md
?? project-management/reports/Stage-17-Implementation-Batch-1B-Catalog-and-MySQL-Acceptance.md
?? project-management/reports/Stage-17-Implementation-Batch-2-P04-Security-Boundary.md
?? project-management/reports/Stage-17-Implementation-Batch-2A-Route-Cache-Remediation.md
?? project-management/reports/Stage-17-Implementation-Batch-2B-Execution-Entrypoint-Security.md
?? project-management/reports/Stage-17-Implementation-Batch-2C-Composer-and-Queue-Security.md
?? project-management/reports/Stage-17-Implementation-Batch-2D-P04-Final-Architecture-Decision.md
?? project-management/reports/Stage-17-Implementation-Batch-2E-Authoritative-Provider-Guard.md
?? project-management/reports/Stage-17-Implementation-Batch-2F-Composer-Synchronization-and-Regression-Recovery.md
?? project-management/reports/Stage-17-Implementation-Batch-2G-Test-Fixture-and-Regression-Recovery.md
?? project-management/reports/Stage-17-Implementation-Batch-2H-Plugin-Package-Isolation.md
?? project-management/reports/Stage-17-Implementation-Batch-2I-Plugin-Package-Authenticity-and-Trust.md
?? project-management/reports/Stage-17-Implementation-Batch-2J-Trust-Store-Governance-and-Security-Acceptance.md
?? project-management/reports/Stage-17-Implementation-Batch-2K-P04-Consolidated-Security-Boundary-Verification.md
?? project-management/reports/Stage-17-Local-Development-Environment-Health-Audit.md
?? project-management/reports/Stage-17-Master-Architecture-Planning-Review-Parts-4-to-16.md
?? project-management/reports/Stage-17-Master-Audit-Logs-Compatibility-Acceptance.md
?? project-management/reports/Stage-17-Master-Completion-State-Audit.md
?? project-management/reports/Stage-17-Master-Completion-and-Acceptance-Report.md
?? project-management/reports/Stage-17-Master-Execution-Final-Report.md
?? project-management/reports/Stage-17-Master-Execution-Initial-Audit.md
?? project-management/reports/Stage-17-Owner-Approval-Record-OD-01-to-OD-04.md
?? project-management/reports/Stage-17-P07-Part-1-1-Grant-Validation-Fix.md
?? project-management/reports/Stage-17-P07-Part-1-Final-Technical-Review.md
?? project-management/reports/Stage-17-P07-Part-2-1-Publication-Blocker-Resolution.md
?? project-management/reports/Stage-17-P07-Part-2-2-Final-Publication-Readiness.md
?? project-management/reports/Stage-17-P07-Part-2-Publication-Preparation.md
?? project-management/reports/Stage-17-P07-Part-3-1-Run-3-Grant-Failure-Investigation.md
?? project-management/reports/Stage-17-P07-Part-3-2-Diagnostic-Publication-and-Run-4.md
?? project-management/reports/Stage-17-P07-Publication-and-Run-3-Execution.md
?? project-management/reports/Stage-17-Part-17-1-Plugin-Catalog-Package-Store-Repair.md
?? project-management/reports/Stage-17-Part-17-1A-Invalid-Package-Classification-Discovery-Reliability.md
?? project-management/reports/Stage-17-Part-17-1B-Installed-Runtime-Synchronization-Browser-Acceptance.md
?? project-management/reports/Stage-17-Part-17-2-Plugin-Management-Full-Acceptance.md
?? project-management/reports/Stage-17-Part-17-3-Plugin-Publication-Governance.md
?? project-management/reports/Stage-17-Part-17-3A-Owner-Decision-Summary.md
?? project-management/reports/Stage-17-Part-17-3A-Publication-Governance-Architecture-Owner-Approval.md
?? project-management/reports/Stage-17-Part-17-3B-Publication-Governance-Source-Implementation.md
?? project-management/reports/Stage-17-Part-17-3C-Publication-Governance-Migration-Source-Review.md
?? project-management/reports/Stage-17-Part-17-3D-Local-Read-only-Preflight.md
?? project-management/reports/Stage-17-Part-17-3D-Migration-Execution-Readiness-and-Recovery-Plan.md
?? project-management/reports/Stage-17-Part-17-4A-Runtime-Package-Parity-Audit.md
?? project-management/reports/Stage-17-Part-17-4B-Provider-Installer-Compatibility-Security-Review.md
?? project-management/reports/Stage-17-Part-17-4C-Controlled-Package-Synchronization-Preflight.md
?? project-management/reports/Stage-17-Part-17-4D-Package-Distribution-Architecture-Review.md
?? project-management/reports/Stage-17-Part-17-4E-Source-Only-Runtime-Distribution-Rules-and-Isolated-Mirror-Verification.md
?? project-management/reports/Stage-17-Part-17-4F-A-Controlled-Runtime-Synchronization-Preflight.md
?? project-management/reports/Stage-17-Part-17-4F-A1-Audit-Logs-Contract-Compatibility-Investigation.md
?? project-management/reports/Stage-17-Part-17-4F-A2-Audit-Logs-Connection-Aware-Capability-Implementation.md
?? project-management/reports/Stage-17-Part-17-5-Controlled-Package-Synchronization-Authorization-Preflight.md
?? project-management/reports/Stage-17-Part-17-5-Preflight-SHA256-Manifest.csv
?? project-management/reports/Stage-17-Part-17-6-Controlled-Lock-Refresh-and-Recovery-Report.md
?? project-management/reports/Stage-17-Part-17-6-Package-Parity-Delta.csv
?? project-management/reports/Stage-17-Part-17-6-Pre-Execution-Git-Status.txt
?? project-management/reports/Stage-17-Part-17-6-Pre-Execution-SHA256-Baseline.csv
?? project-management/reports/Stage-17-Part-17-6-R1-Targeted-Lock-Refresh-Retry.md
?? project-management/reports/Stage-17-Part-17-6-R2-Read-only-Proxy-Origin-Investigation.md
?? project-management/reports/Stage-17-Part-17-6-R3-Post-WARP-Proxy-Recheck.md
?? project-management/reports/Stage-17-Part-17-6-R4-Fresh-Session-Lock-Refresh-Report.md
?? project-management/reports/Stage-17-Part-17-6-R5-Proxy-Source-Investigation.md
?? project-management/reports/Stage-17-Part-17-6-R6-Authorized-Lock-Refresh.md
?? project-management/reports/Stage-17-Part-17-6-R6-Pre-Execution-Git-Status.txt
?? project-management/reports/Stage-17-Part-17-6-R6-Rerun-Preflight-Git-Status.txt
?? project-management/reports/Stage-17-Part-17-6-R7-Codex-Proxy-Provenance.md
?? project-management/reports/Stage-17-Part-17-6-R8-Final-Proxy-Investigation.md
?? project-management/reports/Stage-17-Plugin-Management-Browser-Acceptance-Report.md
?? project-management/reports/Stage-17-Remaining-Owner-Decisions-and-Implementation-Plan.md
?? project-management/reports/Stage-17-Targeted-Runtime-Package-Synchronization.md
?? project-management/reports/Stage-18-Plugin-System-Workspace-Implementation-Report.md
?? resources/fonts/OFL.txt
?? resources/fonts/inter-latin-ext.woff2
?? resources/fonts/inter-latin.woff2
?? resources/js/admin/branding.ts
?? resources/js/admin/plugins/PluginManagementPage.test.ts
?? resources/js/admin/plugins/PluginManagementPage.vue
?? resources/js/admin/plugins/PluginPublicationsPage.test.ts
?? resources/js/admin/plugins/PluginPublicationsPage.vue
?? resources/js/admin/plugins/api.test.ts
?? resources/js/admin/plugins/api.ts
?? resources/js/admin/plugins/types.ts
?? scripts/publish-npm-batch.mjs
?? tests/Unit/CanonicalGenerationTest.php
?? tests/Unit/ReleaseIntegrityVerifierTest.php
?? tests/Unit/RuntimeLifecycleAuditPolicyTest.php
?? tests/browser/account-security-design.spec.ts
?? tests/browser/audit-logs-design.spec.ts
?? tests/browser/auth-inventory-blocker-diagnostics.spec.ts
?? tests/browser/auth-login-design.spec.ts
?? tests/browser/final-acceptance-blockers.spec.ts
?? tests/browser/module-manager-structure.spec.ts
?? tests/browser/notification-center-design.spec.ts
?? tests/browser/part12-authenticated-workflows.spec.ts
?? tests/browser/part12b-role-workflows.spec.ts
?? tests/browser/part12c-settings-workflows.spec.ts
?? tests/browser/part12d-notification-workflows.spec.ts
?? tests/browser/part12e-audit-logs-workflows.spec.ts
?? tests/browser/part12f-module-manager-workflows.spec.ts
?? tests/browser/part12g-system-health-workflows.spec.ts
?? tests/browser/permissions-nav-active.spec.ts
?? tests/browser/permissions-overflow.spec.ts
?? tests/browser/permissions-toast.spec.ts
?? tests/browser/phase4c-accessibility.spec.ts
?? tests/browser/plugin-management-acceptance.spec.ts
?? tests/browser/roles-form-width.spec.ts
?? tests/browser/roles-permissions-responsive.spec.ts
?? tests/browser/roles-trash.spec.ts
?? tests/browser/runtime-navigation-smoke.spec.ts
?? tests/browser/settings-design.spec.ts
?? tests/browser/system-health-design.spec.ts
?? tests/e2e/RequestLifecycleTraceMiddleware.php
?? tests/e2e/autoload-workspace-packages.php
?? tests/e2e/report-runtime-source-identity.php
?? tests/e2e/reset-isolated-sqlite-fixtures.php
```
