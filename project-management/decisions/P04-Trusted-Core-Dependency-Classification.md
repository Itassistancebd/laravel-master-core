# P-04 Trusted Core Dependency Classification

**Decision ID:** P04-OWNER-DECISION-002 / Decisions B, C, D
**Status:** PROPOSED INVENTORY - UNVERIFIED FOR APPROVAL. **No package in this document is approved.**
**Date prepared:** 2026-12-02
**Part:** 17 - Secure Plugin System
**Authorization boundary:** Documentation only. Read-only inspection used to record exact names and declarations.
**Related decisions:** `P04-Provider-Metadata-Policy.md`, `P04-Release-Classification-Contract.md`
**P-04 acceptance:** NO-GO. Plugin activation: DISABLED. Plugin execution: DISABLED.

---

## 1. Purpose

This document records the proposed inventory of Composer packages that declare Laravel Service Providers in the current installation, together with the evidence for each entry. It exists so the owner can approve or reject each package individually.

Every entry is **PROPOSED** and **PENDING OWNER APPROVAL**. Listing a package here does not classify it, trust it, approve it or authorize its provider registration.

## 2. Method and evidence sources

Read-only inspection only. No test, PHP script or Composer command was executed.

| Evidence source | What was read | Notes |
|---|---|---|
| `vendor/composer/installed.json` | `name`, `type`, `extra.laravel.providers`, `dev` flag | 147 installed packages; `dev: true`; 20 packages declare providers |
| `composer.lock` | package names, `packages` vs `packages-dev`, `require` edges | 111 production entries, 36 development entries |
| `composer.json` (root) | `require`, `require-dev`, `extra.laravel.dont-discover` | 15 require entries, 8 require-dev entries |
| `packages/core/*/composer.json` | `name`, `type`, `extra.laravel.providers` | 12 workspace packages; 11 declare providers |
| Application source | provider usage in `app/`, `routes/`, `config/` | Used only to note stated intent; not proof of approval |

Names and provider class names below are copied from those files. None is invented.

## 3. Status legend

| Status | Meaning |
|---|---|
| VERIFIED PRESENT | The declaration was read directly from the named file. |
| UNVERIFIED INTENT | The package is installed, but whether the project intends it as a Core Dependency is not recorded anywhere. |
| PENDING APPROVAL | The owner has not approved the package for classification. |
| REVIEW REQUIRED | The owner must decide classification explicitly. |

## 4. Decision B - Proposed Core package inventory (11 packages)

All 11 entries below:

- declare exactly one provider in both `vendor/composer/installed.json` and their workspace `composer.json`;
- have Composer `type` equal to `library`;
- appear in `composer.lock` under `packages` (production section);
- are present in root `composer.json` `require`.

| # | Exact package name | Type | Provider FQCN (verified) | Lock | Root require | Approval |
|---|---|---|---|---|---|---|
| 1 | `example/laravel-master-core-audit-logs` | library | `MasterCore\AuditLogs\Providers\AuditLogsServiceProvider` | packages | yes | PENDING |
| 2 | `example/laravel-master-core-auth` | library | `MasterCore\Auth\Providers\AuthenticationServiceProvider` | packages | yes | PENDING |
| 3 | `example/laravel-master-core-crud-engine` | library | `MasterCore\CrudEngine\Providers\CrudEngineServiceProvider` | packages | yes | PENDING |
| 4 | `example/laravel-master-core-foundation` | library | `MasterCore\Foundation\Providers\FoundationServiceProvider` | packages | yes | PENDING |
| 5 | `example/laravel-master-core-module-manager` | library | `MasterCore\ModuleManager\Providers\ModuleManagerServiceProvider` | packages | yes | PENDING |
| 6 | `example/laravel-master-core-notifications` | library | `MasterCore\Notifications\Providers\NotificationsServiceProvider` | packages | yes | PENDING |
| 7 | `example/laravel-master-core-roles-permissions` | library | `MasterCore\RolesPermissions\Providers\RolesPermissionsServiceProvider` | packages | yes | PENDING |
| 8 | `example/laravel-master-core-settings` | library | `MasterCore\Settings\Providers\SettingsServiceProvider` | packages | yes | PENDING |
| 9 | `example/laravel-master-core-system-health` | library | `MasterCore\SystemHealth\Providers\SystemHealthServiceProvider` | packages | yes | PENDING |
| 10 | `example/laravel-master-core-user-management` | library | `MasterCore\UserManagement\Providers\UserManagementServiceProvider` | packages | yes | PENDING |
| 11 | `itassistance-bd/laravel-master-core-plugin-runtime` | library | `MasterCore\PluginRuntime\Providers\PluginRuntimeServiceProvider` | packages | yes | PENDING |

### 4.1 Classification note for entry 11

`itassistance-bd/laravel-master-core-plugin-runtime` is the Plugin Runtime itself, not a plugin package. Its name does not match the plugin prefix regex because `laravel-` precedes `master-core-plugin-`. It is currently excluded from plugin classification only by that accident of naming.

This is a reason the policy must not depend on name shape alone. It does **not** approve the package. Approval remains PENDING.

### 4.2 Workspace packages not in this inventory

| Package | Type | Providers | Reason not listed |
|---|---|---|---|
| `example/laravel-master-core` | metapackage | none | Declares no providers; nothing to classify. |
| `example/laravel-master-core-project-generator` | require-dev | none | Development-only; declares no providers. |

## 5. Decision C - Proposed third-party production inventory (6 packages)

All six appear in `composer.lock` under `packages` and in `vendor/composer/installed.json`. None is a direct root `require` except `laravel/tinker`. Each is **REVIEW REQUIRED** and **PENDING**.

| # | Exact package name | Provider FQCN (verified) | Reverse dependency evidence | Application evidence | Intended as Core Dependency? | Approval |
|---|---|---|---|---|---|---|
| 1 | `laravel/fortify` | `Laravel\Fortify\FortifyServiceProvider` | required by `example/laravel-master-core-auth` | None found directly in `app/`, `routes/`, `config/` | UNVERIFIED INTENT | PENDING |
| 2 | `laravel/passkeys` | `Laravel\Passkeys\PasskeysServiceProvider` | required by `laravel/fortify` | None found directly | UNVERIFIED INTENT | PENDING |
| 3 | `laravel/sanctum` | `Laravel\Sanctum\SanctumServiceProvider` | required by `example/laravel-master-core-auth` | `routes/web.php` line 16 uses `auth:sanctum` | UNVERIFIED INTENT (usage present) | PENDING |
| 4 | `laravel/tinker` | `Laravel\Tinker\TinkerServiceProvider` | no lock package requires it | None found | UNVERIFIED INTENT (direct root require) | PENDING |
| 5 | `nesbot/carbon` | `Carbon\Laravel\ServiceProvider` | required by `laravel/framework` | `app/Http/Controllers/DashboardController.php` lines 7, 68, 71 use `Illuminate\Support\Carbon` | UNVERIFIED INTENT (framework transitive) | PENDING |
| 6 | `nunomaduro/termwind` | `Termwind\Laravel\TermwindServiceProvider` | required by `laravel/framework`, `laravel/pail`, `nunomaduro/collision` | None found | UNVERIFIED INTENT (framework transitive) | PENDING |

### 5.1 Observations for the owner

- `laravel/fortify` and `laravel/passkeys` are the two entries the decision package singled out. Neither is a direct root requirement. Fortify is pulled in by the Core Auth package; Passkeys is pulled in by Fortify.
- `laravel/sanctum` has actual application usage (`auth:sanctum` in `routes/web.php` line 16), but that proves usage, not classification approval.
- `nesbot/carbon` and `nunomaduro/termwind` are Laravel framework transitive dependencies. Treating them as Core Dependencies means approving a framework-internal choice. Rejecting them would break normal Laravel provider discovery.
- `laravel/tinker` is a direct root requirement but has no reverse dependency. It is a developer convenience tool, yet it sits in `packages`, not `packages-dev`.
- Current `bootstrap/cache/packages.php` already contains provider entries for all six. That file is a generated cache and was not modified.

## 6. Decision D - Proposed development-only inventory (3 packages)

| # | Exact package name | Provider FQCN (verified) | Lock | Root require-dev | Current approval |
|---|---|---|---|---|---|
| 1 | `laravel/pail` | `Laravel\Pail\PailServiceProvider` | packages-dev | yes | PENDING |
| 2 | `laravel/sail` | `Laravel\Sail\SailServiceProvider` | packages-dev | yes | PENDING |
| 3 | `nunomaduro/collision` | `NunoMaduro\Collision\Adapters\Laravel\CollisionServiceProvider` | packages-dev | yes | PENDING |

Verified context:

- Root `vendor/composer/installed.json` has `dev: true`, so the current vendor tree is a development installation.
- The release verifier permits development packages only when the installed manifest's `dev` flag is true (`$allowDev` in `validateProductionComposerGraph`).
- The production build procedure is **UNVERIFIED**. It is not recorded in the inspected source, and no Composer command was run.

**Proposed policy (PENDING):** development-only packages are excluded from classification unless the production release actually includes the development vendor tree or development package inventory. If they are included, they require the same classification and verification as production packages.

## 7. Packages intentionally not classified

The remaining 127 installed packages declare no `extra.laravel.providers`. They require no classification entry unless they later declare providers.

Also excluded from classification:

- `example/laravel-master-core` (metapackage, no providers).
- `laravel/framework` (no provider declaration in `installed.json`).

## 8. Duplicate and conflicting classification

Proposed handling (PENDING, defined in the contract):

- The same exact package name appearing twice in the artifact is a duplicate and MUST fail.
- A duplicate JSON object key MUST be rejected before any entry is read.
- A listed provider set that differs from `installed.json` is a conflict and MUST fail.
- A package listed in the artifact but not installed is stale and MUST fail.
- An installed package with providers but absent from the artifact is missing classification and MUST fail in production.

## 9. Owner approval record

The owner must record one outcome per row. No row is pre-filled.

| Decision | Recommended selection | Owner status | Owner initials / date |
|---|---|---|---|
| B - 11 Core packages | Approve individually after identity review | PENDING | |
| C - 6 third-party packages | Classify individually | PENDING | |
| D - 3 dev packages | Exclude unless production input | PENDING | |

## 10. Limitations

- This inventory reflects the current installed vendor tree and lock file only. It is not a statement about a future release.
- No runtime evidence was gathered. Provider classes were not instantiated.
- No production build was inspected. The `--no-dev` question is UNVERIFIED.
- No package is approved by this document. Any claim that a package is "classified" before owner approval would be false.

---

## 11. Revision 2 - Final package recommendations (P04-FINAL-OWNER-DECISION-PACKAGE-003)

**Revision date:** 2026-12-02
**Previous content:** Sections 1-10 are preserved unchanged. This section adds final recommendations and new evidence; it does not erase earlier records.

### 11.1 Status of this revision

Every recommendation below is a **RECOMMENDATION**, not an approval. The owner approval column in the final package is blank for every row. Package names and provider FQCNs were re-verified on 2026-12-02 against `vendor/composer/installed.json`, `composer.lock` and workspace `composer.json`.

### 11.2 Decision B - Core package recommendations

| Package | Internal dependencies (source manifest) | Purpose | Production Core required | Recommendation |
|---|---|---|---|---|
| `example/laravel-master-core-foundation` | none (php, framework) | Reusable foundation services | Yes; required by 8 packages | APPROVE |
| `example/laravel-master-core-auth` | foundation, fortify, sanctum | Authentication and security integration | Yes; required by user-management | APPROVE |
| `example/laravel-master-core-user-management` | foundation, auth | Host user account management | Yes; required by roles-permissions | APPROVE |
| `example/laravel-master-core-roles-permissions` | foundation, user-management | Gate-backed roles and permissions | Yes; required by notifications, system-health | APPROVE |
| `example/laravel-master-core-notifications` | foundation, roles-permissions | Recipient-scoped in-app notifications | Yes; root require | APPROVE |
| `example/laravel-master-core-system-health` | foundation, roles-permissions | Authenticated read-only readiness checks | Yes; root require | APPROVE |
| `example/laravel-master-core-audit-logs` | none (php, framework) | Append-only security audit history | Yes; required by runtime | APPROVE |
| `example/laravel-master-core-module-manager` | foundation | Read-only module inventory | Yes; root require | APPROVE |
| `example/laravel-master-core-settings` | foundation | Application settings | Yes; root require | APPROVE |
| `example/laravel-master-core-crud-engine` | none (php, framework) | Opt-in CRUD contracts and query primitives | Yes for current root set; optional for consumers | APPROVE (with note) |
| `itassistance-bd/laravel-master-core-plugin-runtime` | audit-logs (source manifest) | Trusted-code plugin discovery and lifecycle contracts | Yes; P-04 Core runtime | APPROVE WITH CONDITION (see 11.3) |

Note: `crud-engine` is described as "opt-in". It is nevertheless in the current root `require`, so it belongs to the current production package set. Removing it is a separate dependency change.

### 11.3 Special review - Plugin Runtime

`itassistance-bd/laravel-master-core-plugin-runtime` is a **Core** package, not a plugin package. It must be classified as a Trusted Core Dependency so its own provider can register. Its name does not match the plugin predicate only because `laravel-` precedes `master-core-plugin-`.

Condition of approval: the implementation must use an **exact-name Core exception** for this package, not a broadened "contains `master-core-plugin-`" rule. A golden-vector test must prove that this exact package is Core while `vendor/master-core-plugin-*` and `type: master-core-plugin` packages remain plugins.

### 11.4 Decision C - Third-party recommendations

| Package | Direct/transitive | Core component | Necessary | Recommendation |
|---|---|---|---|---|
| `laravel/fortify` | direct require of Core Auth | `example/laravel-master-core-auth` | Yes; used for login/reset/email-verification flows | APPROVE |
| `laravel/passkeys` | transitive via Fortify | `laravel/fortify` | Not referenced; features disabled in Core Auth config | DEFER |
| `laravel/sanctum` | direct require of Core Auth | `example/laravel-master-core-auth` | Yes; `auth:sanctum` API routes | APPROVE |
| `laravel/tinker` | direct root require | none (no reverse dependency) | Owner-approved retention in production set (OD-P04-BUILD-01) | APPROVE (risk noted) |
| `nesbot/carbon` | transitive via Laravel Framework | `laravel/framework` | Yes; framework date provider | APPROVE |
| `nunomaduro/termwind` | transitive via Framework, Pail, Collision | `laravel/framework` | Yes; framework/CLI rendering provider | APPROVE |

**Passkeys DEFER rationale:** it is installed because Fortify requires it, but no application or Core code references it and Core Auth explicitly excludes passkeys features. The owner must decide whether to classify it as a transitive Core Dependency or authorize a future dependency change. Until then, production classification cannot be completed without failing Option C.

**Tinker risk:** it ships developer-console functionality. The owner already approved retaining it while it is a root production requirement. Moving it to `require-dev` is a separate dependency-graph change, not part of this package.

### 11.5 Decision D - Development packages

Verified: `laravel/pail`, `laravel/sail` and `nunomaduro/collision` are root `require-dev`, appear in `composer.lock` `packages-dev`, and declare providers. `--no-dev` is owner-approved as the proposed production mode, but no actual non-dev production install exists (`installed.json` is `dev:true`).

Recommendation: **exclude** all three from production classification when the production build actually uses `--no-dev`. If any appears in a production inventory, it must be classified or the build must fail. The actual production build execution remains **UNVERIFIED**.

### 11.6 History preservation

Revision 1 recorded the inventory as unverified for approval. That remains true. This revision adds recommendations and the `--no-dev` approval evidence. It does not approve any package.

---

## 12. Revision 3 - Formal owner package outcomes (P04-FORMAL-OWNER-RECORDING-004)

**Recording date:** 2026-12-02
**Provenance:** Owner task P04-FORMAL-OWNER-RECORDING-004. Owner approval date and signature were not supplied; none is asserted.
**Repository record:** `docs/architecture/phase17-consolidated-owner-decision-register.md` Section 24.

### 12.1 Core package outcomes

| Package | Formal owner outcome |
|---|---|
| `example/laravel-master-core-audit-logs` | **APPROVED** |
| `example/laravel-master-core-auth` | **APPROVED** |
| `example/laravel-master-core-crud-engine` | **APPROVED - opt-in constraint** |
| `example/laravel-master-core-foundation` | **APPROVED** |
| `example/laravel-master-core-module-manager` | **APPROVED** |
| `example/laravel-master-core-notifications` | **APPROVED** |
| `example/laravel-master-core-roles-permissions` | **APPROVED** |
| `example/laravel-master-core-settings` | **APPROVED** |
| `example/laravel-master-core-system-health` | **APPROVED** |
| `example/laravel-master-core-user-management` | **APPROVED** |
| `itassistance-bd/laravel-master-core-plugin-runtime` | **APPROVED WITH CONDITION** - exact-name Core exception only |

### 12.2 Third-party package outcomes

| Package | Formal owner outcome |
|---|---|
| `laravel/fortify` | **APPROVED** |
| `laravel/passkeys` | **DEFER** - must not be classified or included in the approved inventory until a separate owner decision |
| `laravel/sanctum` | **APPROVED** |
| `laravel/tinker` | **APPROVED - developer-console risk retained** |
| `nesbot/carbon` | **APPROVED** |
| `nunomaduro/termwind` | **APPROVED** |

### 12.3 Effect and limits

- The earlier recommendations in Revision 2 are now formal owner outcomes, but package approval is **not** implementation authorization.
- The Plugin Runtime condition remains: exact identity, never an ordinary plugin, no wildcard trust, signed-release coverage, and no execution or provider auto-registration.
- Passkeys remains deferred. Its dependency must not be removed or modified.
- The unverified items in Section 10 remain unverified. No production build, production signature or production classification artifact exists.
- P-04 remains **NO-GO**; activation and execution remain **DISABLED**.

---

## 13. Revision 4 - Technical architecture outcomes (P04-ARCH-OWNER-RECORDING-006)

**Recording date:** 2026-12-02  
**Provenance:** Owner authorization in task P04-ARCH-OWNER-RECORDING-006. No approval date, signature or owner identity beyond the task provenance is asserted.  
**Repository record:** `docs/architecture/phase17-consolidated-owner-decision-register.md` Section 25.

### 13.1 Core package decisions preserved

The 11 Core package outcomes in Revision 3 remain unchanged:

- Ten `example/laravel-master-core-*` packages remain APPROVED, with CRUD Engine retaining its opt-in constraint.
- `itassistance-bd/laravel-master-core-plugin-runtime` remains APPROVED WITH CONDITION as an exact-name Core Dependency exception. It must never be treated as an ordinary Plugin Package; no wildcard trust; signed-release coverage; no plugin execution or provider auto-registration.

### 13.2 Third-party package decisions

| Package | Current formal status |
|---|---|
| `laravel/fortify` | **APPROVED** |
| `laravel/passkeys` | **CONDITIONALLY APPROVED — REQUIRED TRANSITIVE DEPENDENCY OF APPROVED FORTIFY** |
| `laravel/sanctum` | **APPROVED** |
| `laravel/tinker` | **APPROVED — developer-console risk retained; conditional on production inclusion** |
| `nesbot/carbon` | **APPROVED** |
| `nunomaduro/termwind` | **APPROVED** |

The Passkeys status **supersedes** the DEFER outcome in Revision 3, which is retained as historical decision history. Conditions are:

1. Fortify remains an approved production dependency.
2. Passkeys uses its exact package identity.
3. If its provider is present in production, it is included explicitly in the signed classification inventory.
4. Existing identity, version, source-reference and digest checks apply.
5. Passkeys feature activation remains disabled unless separately authorized.
6. No wildcard trust.
7. A future dependency-edge change requires a new owner decision.

No dependency is removed, updated, installed or modified by this decision.

### 13.3 Release-set rule and boundary

The artifact represents the exact installed provider-bearing package set of the target release. Approved-but-uninstalled packages are absent; installed-but-unapproved provider-bearing packages fail. Workspace/installed parity is required. Tinker appears only when included in the production release under its approved dependency decision.

Actual production build, candidate, production manifest/lock, signature verification, Runtime/Audit Logs edge resolution, Vendor parity and production loader-set verification remain blockers (register Section 25.10). Package approval is not implementation authorization; P-04 remains **NO-GO**.
