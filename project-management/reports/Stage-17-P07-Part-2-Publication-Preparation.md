# P-07 Part 2: Publication Preparation and Change Isolation

**Review date:** 2026-11-25
**Repository:** `C:/newserver/xampp2/htdocs/Laravel Master Core`
**Verdict:** **NOT READY**

## Current Git state

- Branch: `main`
- HEAD: `78552521cf0d50b9190c419b099830ba0bd4d45c`
- `origin/main`: `78552521cf0d50b9190c419b099830ba0bd4d45c` (verified with a read-only remote query)
- Before this report was created: 76 tracked modified files, 192 untracked files, and 0 staged files.
- Staged paths: none.
- The requested report is newly created by this task. After its creation, the untracked count increases by one; no other worktree path was changed.
- P-07 work already present before this review: four modified tracked files and the new build script. `ProbeSuite.php` and `self-test.php` are clean relative to HEAD.

### Complete excluded worktree paths

The unrelated tracked modifications are excluded from the publication manifest:

- `bootstrap/app.php`
- `composer.json`
- `composer.lock`
- `package-lock.json`
- `package.json`
- `packages/core/audit-logs/resources/js/pages/AuditLogsPage.test.ts`
- `packages/core/audit-logs/resources/js/pages/AuditLogsPage.vue`
- `packages/core/audit-logs/src/Http/Controllers/AuditEventController.php`
- `packages/core/audit-logs/src/Support/AuditEventCatalog.php`
- `packages/core/audit-logs/tests/Feature/AuditLogsTest.php`
- `packages/core/auth/resources/js/src/auth.css`
- `packages/core/auth/resources/js/src/pages/AuthPage.test.ts`
- `packages/core/auth/resources/js/src/pages/AuthPage.vue`
- `packages/core/auth/resources/views/app.blade.php`
- `packages/core/module-manager/resources/js/pages/ModulesPage.test.ts`
- `packages/core/module-manager/resources/js/pages/ModulesPage.vue`
- `packages/core/notifications/resources/js/pages/NotificationCenterPage.test.ts`
- `packages/core/notifications/resources/js/pages/NotificationCenterPage.vue`
- `packages/core/roles-permissions/resources/js/api.ts`
- `packages/core/roles-permissions/resources/js/index.ts`
- `packages/core/roles-permissions/resources/js/pages/AccessDeniedPage.vue`
- `packages/core/roles-permissions/resources/js/pages/PermissionsPage.vue`
- `packages/core/roles-permissions/resources/js/pages/RolesPage.vue`
- `packages/core/roles-permissions/resources/js/pages/RolesPermissionsPages.test.ts`
- `packages/core/roles-permissions/resources/js/pages/UserRolesPage.vue`
- `packages/core/roles-permissions/resources/js/routes.test.ts`
- `packages/core/roles-permissions/resources/js/routes.ts`
- `packages/core/roles-permissions/resources/js/types.ts`
- `packages/core/roles-permissions/routes/api.php`
- `packages/core/roles-permissions/src/Actions/RoleManager.php`
- `packages/core/roles-permissions/src/Http/Controllers/RolesController.php`
- `packages/core/roles-permissions/src/Models/Role.php`
- `packages/core/roles-permissions/src/Providers/RolesPermissionsServiceProvider.php`
- `packages/core/roles-permissions/tests/Feature/RolesPermissionsTest.php`
- `packages/core/settings/resources/js/SettingsApp.test.ts`
- `packages/core/settings/resources/js/SettingsApp.vue`
- `packages/core/settings/resources/js/types.ts`
- `packages/core/settings/resources/views/settings.blade.php`
- `packages/core/settings/src/Services/SettingsManager.php`
- `packages/core/system-health/resources/js/pages/SystemHealthPage.test.ts`
- `packages/core/system-health/resources/js/pages/SystemHealthPage.vue`
- `packages/core/ui/src/components/forms/CoreMultiSelect.test.ts`
- `packages/core/ui/src/components/forms/CoreMultiSelect.vue`
- `packages/core/ui/src/components/forms/CoreSearchSelect.test.ts`
- `packages/core/ui/src/components/forms/CoreSearchSelect.vue`
- `packages/core/ui/src/components/tables/CoreDataTable.test.ts`
- `packages/core/ui/src/components/tables/CoreDataTable.vue`
- `packages/core/ui/src/styles/forms.css`
- `packages/core/user-management/package.json`
- `packages/core/user-management/resources/js/pages/UserDetailsPage.vue`
- `packages/core/user-management/resources/js/pages/UserFormPage.vue`
- `packages/core/user-management/resources/js/pages/UserImportDialog.test.ts`
- `packages/core/user-management/resources/js/pages/UserImportDialog.vue`
- `packages/core/user-management/resources/js/pages/UserListPage.test.ts`
- `packages/core/user-management/resources/js/pages/UserListPage.vue`
- `packages/core/user-management/resources/js/pages/UserManagementLayout.vue`
- `packages/core/user-management/resources/js/pages/UserTrashPage.vue`
- `packages/core/user-management/tests/Feature/UserManagementTest.php`
- `packages/tools/project-generator/resources/profiles/master-core-v1.json`
- `packages/tools/project-generator/src/Installation/ProjectInstaller.php`
- `packages/tools/project-generator/tests/ProjectGeneratorTest.php`
- `resources/css/admin.css`
- `resources/css/app.css`
- `resources/js/admin/AdminIcon.vue`
- `resources/js/admin/AdminShell.vue`
- `resources/js/auth.ts`
- `resources/js/settings.ts`
- `scripts/run-playwright-e2e.mjs`
- `tests/browser/admin-responsive.spec.ts`
- `tests/browser/core-completion.spec.ts`
- `tests/browser/phase15-users.spec.ts`
- `tests/browser/support.ts`

The unrelated untracked files are excluded from the publication manifest:

- `.impeccable/config.json`
- `docs/architecture/phase16-plugin-architecture-proposal.md`
- `docs/architecture/phase17-activation-state-decision-record.md`
- `docs/architecture/phase17-consolidated-acceptance-matrix.md`
- `docs/architecture/phase17-consolidated-architecture-specification.md`
- `docs/architecture/phase17-consolidated-implementation-readiness-assessment.md`
- `docs/architecture/phase17-consolidated-implementation-roadmap.md`
- `docs/architecture/phase17-consolidated-owner-decision-register.md`
- `docs/architecture/phase17-owner-approval-matrix.md`
- `docs/architecture/phase17-p04-alternative-architecture-investigation.md`
- `docs/architecture/phase17-p04-bc-prototype-report.md`
- `docs/architecture/phase17-p04-contract-hardening-report.md`
- `docs/architecture/phase17-p04-declarative-contributions-report.md`
- `docs/architecture/phase17-p04-feasibility-and-acceptance-plan.md`
- `docs/architecture/phase17-p04-final-readiness-report.md`
- `docs/architecture/phase17-p04-registration-boundary-investigation.md`
- `docs/architecture/phase17-plugin-lifecycle-implementation-plan.md`
- `docs/architecture/phase17-stage-17-2a-approval-package.md`
- `docs/architecture/prototypes/phase17-p04-bc/feasibility.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/conformance.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/app.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/cache/routes-v7.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/bootstrap/providers.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/composer.json`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/config/app.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-0f09b256/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/app.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/cache/routes-v7.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/bootstrap/providers.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/composer.json`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/config/app.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-120cc6f3/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/app.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/cache/routes-v7.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/bootstrap/providers.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/composer.json`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/config/app.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-76845e8b/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/app.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/cache/routes-v7.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/bootstrap/providers.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/composer.json`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/config/app.php`
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-a6a45aee/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/app.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/cache/routes-v7.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/bootstrap/providers.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/composer.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/config/app.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d-routecache/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/bootstrap/providers.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/composer.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/config/app.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-489fbd3d/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/composer.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/config/app.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317-routecache/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/bootstrap/providers.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/composer.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/config/app.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-5c2a5317/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/app.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/cache/routes-v7.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/bootstrap/providers.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/composer.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/config/app.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296-routecache/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/bootstrap/providers.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/composer.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/config/app.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host-e9065296/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/bootstrap/cache/.keep`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/bootstrap/cache/packages.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/bootstrap/cache/services.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/bootstrap/providers.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/composer.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/config/app.php`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/fixture-host/vendor/composer/installed.json`
- `docs/architecture/prototypes/phase17-p04-declarative-contributions/prototype.php`
- `docs/architecture/prototypes/phase17-p04-final-assessment/sqlite-snapshot-assessment.php`
- `docs/architecture/prototypes/phase17-p04-registration-boundary/boundary.php`
- `docs/architecture/prototypes/phase17-p04/feasibility.php`
- `docs/audits/authenticated-crud-integration-verification.md`
- `docs/audits/post-fix-verification.md`
- `docs/design/DESIGN-IMPLEMENTATION-ROADMAP.md`
- `docs/design/MASTER-DESIGN-SYSTEM.md`
- `docs/design/MODULE-DESIGN-MAPPING.md`
- `docs/reports/core-regression-report.md`
- `docs/reports/database-compatibility-report.md`
- `docs/reports/hosting-compatibility-report.md`
- `docs/reports/master-core-final-implementation-report.md`
- `docs/reports/phase17-stage-17-2a-owner-approval-summary.md`
- `docs/reports/plugin-runtime-implementation-report.md`
- `docs/reports/release-readiness-report.md`
- `docs/reports/remaining-owner-decisions.md`
- `docs/reports/security-acceptance-report.md`
- `packages/core/plugin-runtime/composer.json`
- `packages/core/plugin-runtime/database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php`
- `packages/core/plugin-runtime/phpunit.xml`
- `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`
- `packages/core/plugin-runtime/src/Contracts/ActivationSnapshotProvider.php`
- `packages/core/plugin-runtime/src/Contracts/PluginCatalog.php`
- `packages/core/plugin-runtime/src/Contracts/PluginContext.php`
- `packages/core/plugin-runtime/src/Contracts/PluginPermissionContributor.php`
- `packages/core/plugin-runtime/src/Contracts/PluginProvider.php`
- `packages/core/plugin-runtime/src/Data/ActivationSnapshot.php`
- `packages/core/plugin-runtime/src/Data/PluginContextData.php`
- `packages/core/plugin-runtime/src/Data/PluginDescriptor.php`
- `packages/core/plugin-runtime/src/Data/PluginManifest.php`
- `packages/core/plugin-runtime/src/Dependencies/PluginDependencyResolver.php`
- `packages/core/plugin-runtime/src/Discovery/ComposerPluginDiscovery.php`
- `packages/core/plugin-runtime/src/Exceptions/ActivationStateUnavailableException.php`
- `packages/core/plugin-runtime/src/Exceptions/PluginValidationException.php`
- `packages/core/plugin-runtime/src/Manifest/ManifestErrorCode.php`
- `packages/core/plugin-runtime/src/Manifest/PluginManifestValidator.php`
- `packages/core/plugin-runtime/src/Manifest/VersionConstraint.php`
- `packages/core/plugin-runtime/src/PluginApiVersion.php`
- `packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php`
- `packages/core/plugin-runtime/src/Registry/PluginRegistry.php`
- `packages/core/plugin-runtime/src/Repositories/DatabaseActivationSnapshotRepository.php`
- `packages/core/plugin-runtime/tests/Fixtures/PluginProviderManifestWorker.php`
- `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php`
- `packages/core/plugin-runtime/tests/Unit/DatabaseActivationSnapshotRepositoryTest.php`
- `packages/core/plugin-runtime/tests/Unit/PluginManifestValidatorTest.php`
- `packages/core/plugin-runtime/tests/bootstrap.php`
- `packages/core/roles-permissions/database/migrations/2026_11_21_000000_add_soft_deletes_to_master_core_roles.php`
- `packages/core/roles-permissions/resources/js/pages/RoleTrashPage.test.ts`
- `packages/core/roles-permissions/resources/js/pages/RoleTrashPage.vue`
- `packages/core/roles-permissions/resources/js/pages/RolesPermissionsIcon.vue`
- `packages/core/roles-permissions/resources/js/pages/RolesPermissionsSecondaryPages.test.ts`
- `packages/core/roles-permissions/src/Console/CreateSuperAdminCommand.php`
- `packages/core/user-management/resources/js/pages/UserDetailsPage.test.ts`
- `packages/core/user-management/resources/js/pages/UserFormPage.test.ts`
- `resources/fonts/OFL.txt`
- `resources/fonts/inter-latin-ext.woff2`
- `resources/fonts/inter-latin.woff2`
- `resources/js/admin/branding.ts`
- `scripts/publish-npm-batch.mjs`
- `tests/browser/account-security-design.spec.ts`
- `tests/browser/audit-logs-design.spec.ts`
- `tests/browser/auth-login-design.spec.ts`
- `tests/browser/module-manager-structure.spec.ts`
- `tests/browser/notification-center-design.spec.ts`
- `tests/browser/part12-authenticated-workflows.spec.ts`
- `tests/browser/part12b-role-workflows.spec.ts`
- `tests/browser/part12c-settings-workflows.spec.ts`
- `tests/browser/part12d-notification-workflows.spec.ts`
- `tests/browser/part12e-audit-logs-workflows.spec.ts`
- `tests/browser/part12f-module-manager-workflows.spec.ts`
- `tests/browser/part12g-system-health-workflows.spec.ts`
- `tests/browser/permissions-nav-active.spec.ts`
- `tests/browser/permissions-overflow.spec.ts`
- `tests/browser/permissions-toast.spec.ts`
- `tests/browser/phase4c-accessibility.spec.ts`
- `tests/browser/roles-form-width.spec.ts`
- `tests/browser/roles-permissions-responsive.spec.ts`
- `tests/browser/roles-trash.spec.ts`
- `tests/browser/settings-design.spec.ts`
- `tests/browser/system-health-design.spec.ts`

These two untracked P-07 review reports are also excluded because they are supporting review artifacts and are not workflow dependencies:

- `project-management/reports/Stage-17-P07-Part-1-1-Grant-Validation-Fix.md`
- `project-management/reports/Stage-17-P07-Part-1-Final-Technical-Review.md`

No unrelated file was staged or modified during this review. The P-07 files listed in the manifest are dedicated P-07 artifacts and do not mix P-07 changes with unrelated implementation changes. In particular, `composer.json`, `composer.lock`, and the other broad application worktree changes are excluded.

## P-07 publication manifest

| Path | Classification | Current state | Reason and concern |
|---|---|---|---|
| `.github/workflows/p07-mysql-qualification.yml` | REQUIRED FOR PUBLICATION | Modified, tracked | Defines manual dispatch, Ubuntu 24.04, PHP matrix, ephemeral MySQL service, execution, and artifact upload. Its checked-in diff replaces setup-php with the source-build script. |
| `scripts/p07/build-php.sh` | REQUIRED FOR PUBLICATION | New, untracked | The workflow invokes this script; without it the new workflow step fails. It downloads the version-selected official PHP archive, checks the pinned SHA-256 before extraction, builds into a per-run temporary prefix, verifies version/extensions/mysqlnd/PDO_MYSQL, and appends its `bin` directory to `GITHUB_PATH`. Compilation was not run locally. |
| `scripts/p07/Identity.php` | REQUIRED FOR PUBLICATION | Modified, tracked | Supplies runner and job identity checks, PDO preflight, grant policy, diagnostics, and DB-free checks. **Blocker:** the current mixed-case schema fixture duplicates the uppercase fixture; the previously reported Part 1.1 distinct fixture is absent in the current file. The self-test passes because it does not assert fixture distinctness. The observed account host is parsed but not compared; `CURRENT_USER()` is checked only by username prefix. |
| `scripts/p07/run.php` | REQUIRED FOR PUBLICATION | Modified, tracked | Enforces ordered preflight before probes, initializes all eight probes as `NOT RUN`, aggregates results, emits JSON and Markdown from the same report data, returns nonzero on `FAIL`/`BLOCKED`, and uses safe diagnostic fields. It also serializes allowlisted runner/workflow/image metadata and `php_uname()`; it does not serialize the database password or DSN. |
| `scripts/p07/ProbeSuite.php` | ALREADY PUBLISHED AND UNCHANGED | Tracked, clean relative to HEAD and remote | Contains the same eight probes and per-probe cleanup/error handling; no current worktree changes. |
| `scripts/p07/self-test.php` | ALREADY PUBLISHED AND UNCHANGED | Tracked, clean relative to HEAD and remote | Invokes `Identity::selfChecks()` and reports their results; the changed grant fixtures and checks live in `Identity.php`. |
| `docs/reports/phase17-p07-ci-evidence-preparation.md` | REQUIRED FOR PUBLICATION | Modified, tracked | Documents the new diagnostic and source-build workflow. **Blocker:** it still records 41 DB-free checks, while the current run reports 48. It also says raw environment values are omitted, while `run.php` places selected raw environment metadata in evidence. |

The proposed P-07-only publication set is the five REQUIRED files above. Do not include either supporting P-07 review report or any other worktree path. The manifest is not ready to stage until the identified inconsistencies are resolved and reviewed. No file currently mixes P-07 and unrelated edits; no split operation is proposed.

## Combined implementation review

1. **PHP matrix and runner:** the workflow has exactly PHP `8.3.37`, `8.4.28`, and `8.5.12`, runs on `ubuntu-24.04`, and uses `mysql:8.4.13`. The only trigger is `workflow_dispatch`.
2. **PHP source build:** the build script has an allowlist mapping each matrix version to a pinned SHA-256. It downloads from `https://www.php.net/distributions/`, checks the digest before tar extraction, builds under a unique `RUNNER_TEMP` prefix, and does not replace system PHP. It enables/checks the listed Laravel CLI extensions, PDO_MYSQL, and mysqlnd. The workflow's next step calls `php`; the build script first validates that its binary is first on the current PATH, then writes the same isolated `bin` path to `GITHUB_PATH` for subsequent steps.
3. **Database isolation and identity:** the service uses a dynamically mapped host port. The workflow passes that same mapped port as connection and expected host port, while separately requiring internal server port 3306. Schema, username, root password, and database password values are generated from run ID, attempt, and matrix suffix, yielding distinct per-job values. Identity validation checks the GitHub-hosted Linux/Ubuntu environment, expected PHP/server versions, schema/user/run identity, PDO driver, server identity, and InnoDB before probes.
4. **Grant policy:** the current validator normalizes whitespace and accepts only complete anchored forms for global `USAGE` and the required schema-scoped `ALL PRIVILEGES`; other privilege/scope forms, duplicate lines, and any suffix such as `WITH GRANT OPTION` are rejected. Schema matching is case-insensitive. The fixture defect means the current source does not actually provide the claimed distinct mixed-case coverage. The grantee host is not bound to the workflow's expected `%` account host.
5. **Preflight and probes:** `run.php` evaluates policy checks, runner configuration, exact PHP version, Laravel lock version, connection, and observed database identity before it invokes `ProbeSuite`. On caught preflight failure it retains all eight initialized probe entries as `NOT RUN`, labels the outcome `BLOCKED`, and still attempts evidence writing. The suite contains eight sequentially invoked probes only after successful preflight. Individual probe and cleanup failures mark results `FAIL`; final aggregation produces `FAIL` when any probe is non-PASS.
6. **Evidence and exit behavior:** JSON and Markdown serialize the same report array; the workflow uploads `artifacts/p07/*` under `if: always()` with 90-day retention. The process exits 0 only for `PASS`, 1 for `FAIL` or `BLOCKED`, and 3 if evidence writing fails. Upload is configured to warn if no artifact exists, so an evidence-write failure cannot guarantee an artifact.
7. **Sensitive data:** the inspected report path does not add the password or DSN to JSON/Markdown and the code does not print those values. It does include selected raw runner/workflow/image environment values and operating-system metadata, plus validated database identity fields. These are not passwords, but conflict with the documentation's blanket statement that raw environment values are omitted. The report policy should describe precisely which allowlisted identity metadata is emitted, or the serialization policy should be narrowed before publication.

## DB-free validation

- `scripts/p07/self-test.php`: **48 checks, 48 PASS, 0 FAIL**; the output states no database connection was attempted. This does not detect that the uppercase and mixed-case fixtures are identical.
- PHP syntax: `Identity.php`, `run.php`, `ProbeSuite.php`, and `self-test.php` : PASS.
- Bash syntax: `bash -n scripts/p07/build-php.sh` : PASS.
- YAML: parsed with the installed `Symfony\Component\Yaml\Yaml`; structural checks for manual-only trigger, Ubuntu 24.04, three PHP targets, and MySQL 8.4.13 : PASS. PyYAML and actionlint were unavailable.
- `git diff --check`: exit 0, PASS; Git emitted CRLF normalization warnings for existing worktree files but no whitespace errors.
- No source compilation, PHP archive download/hash execution, database connection, or MySQL probe was run in this review. Actual GitHub-hosted compilation and MySQL integration remain unverified.

## Findings and resolution needed

1. Correct the mixed-case fixture to a distinct value, and add/assert fixture distinctness so the 48-check suite cannot pass with duplicate case fixtures.
2. Update the evidence-preparation document from 41 to the current validated count and reconcile its raw-environment statement with the allowlisted metadata actually emitted.
3. Decide whether the account host must be checked exactly against the service-created account (expected `%`); current validation checks only the username prefix and does not compare the parsed grant host.
4. Preserve the remaining evidence boundary: the source build, artifact upload on a hosted runner, and all MySQL probes are unverified until a later authorized workflow dispatch. This review does not claim MySQL qualification or production support.

No implementation or workflow repair was made in this part. These findings require correction and a fresh read-only review before publication authorization.

## Commands executed

```text
git rev-parse --show-toplevel
git branch --show-current
git rev-parse HEAD
git status --short
git status --porcelain=v1 -uall
git diff --cached --name-status
git diff --name-status
git diff --cached --name-status
git rev-parse --verify origin/main
git ls-remote origin refs/heads/main
git ls-files --error-unmatch .github/workflows/p07-mysql-qualification.yml scripts/p07/Identity.php scripts/p07/run.php scripts/p07/ProbeSuite.php scripts/p07/self-test.php docs/reports/phase17-p07-ci-evidence-preparation.md
git diff --stat -- .github/workflows/p07-mysql-qualification.yml scripts/p07/Identity.php scripts/p07/run.php docs/reports/phase17-p07-ci-evidence-preparation.md
git diff -- .github/workflows/p07-mysql-qualification.yml docs/reports/phase17-p07-ci-evidence-preparation.md scripts/p07/Identity.php scripts/p07/run.php
Get-Content .github/workflows/p07-mysql-qualification.yml
Get-Content scripts/p07/build-php.sh
Get-Content scripts/p07/Identity.php
Get-Content scripts/p07/run.php
Get-Content scripts/p07/ProbeSuite.php
Get-Content scripts/p07/self-test.php
Get-Content docs/reports/phase17-p07-ci-evidence-preparation.md
Get-FileHash -Algorithm SHA256 .github/workflows/p07-mysql-qualification.yml,scripts/p07/build-php.sh,scripts/p07/Identity.php,scripts/p07/run.php,scripts/p07/ProbeSuite.php,scripts/p07/self-test.php,docs/reports/phase17-p07-ci-evidence-preparation.md
& 'C:\newserver\xampp2\php\php.exe' -l scripts/p07/Identity.php
& 'C:\newserver\xampp2\php\php.exe' -l scripts/p07/run.php
& 'C:\newserver\xampp2\php\php.exe' -l scripts/p07/ProbeSuite.php
& 'C:\newserver\xampp2\php\php.exe' -l scripts/p07/self-test.php
& 'C:\newserver\xampp2\php\php.exe' scripts/p07/self-test.php
& 'C:\Program Files\Git\bin\bash.exe' -n scripts/p07/build-php.sh
Symfony YAML parse using Symfony\Component\Yaml\Yaml::parseFile plus trigger/runner/matrix/MySQL assertions (PHP code piped to PHP CLI)
git diff --check
```

No files were staged, committed, pushed, or dispatched. This review made no implementation or workflow repair.

NOT READY — RESOLUTION REQUIRED
