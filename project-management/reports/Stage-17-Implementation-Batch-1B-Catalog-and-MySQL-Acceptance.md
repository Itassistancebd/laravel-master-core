# Stage 17 — Implementation Batch 1B: Catalog and MySQL Acceptance

**Date:** 2026-11-25

**Repository:** Laravel Master Core

**Branch / HEAD:** `main` / `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`
**Verdict:** **PARTIAL**

## Verdict

The Composer discovery-to-catalog path is now wired lazily and fails closed. Manifest validation, package identity checks, dependency resolution, and snapshot binding all use the current checkout source. Focused and regression tests pass on isolated in-memory SQLite.

Repository-level MySQL tests and a separate manual-only MySQL 8.4.13 workflow are prepared. They were not run or dispatched, so actual MySQL transaction/snapshot acceptance is still unverified. No project database was connected to or changed.

## Catalog Wiring and Eligibility Boundaries

`PluginRuntimeServiceProvider` binds `PluginCatalog` to `ValidatedComposerPluginCatalog`. The binding itself is lazy: registering the provider does not read Composer metadata, instantiate a plugin, connect to Runtime storage, or prevent Core from booting when those resources are unavailable.

On first catalog access, the implementation performs these separate steps:

1. **Package discovery:** reads Composer's installed package metadata and package manifests as data, with existing path containment and size checks.
2. **Manifest validation:** validates manifest shape, package-to-plugin identity, provider metadata constraints, resource paths, and Core API compatibility. It never loads the provider class.
3. **Dependency validation:** resolves declared Composer and plugin dependencies against installed package versions and discovered plugin descriptors. Missing, incompatible, duplicate, or cyclic entries fail catalog construction.
4. **Validated catalog membership:** stores the complete result only after every discovered plugin passes. Duplicate plugin IDs and duplicate Composer package identities are rejected. A successfully discovered installation with no plugin packages is a valid empty catalog; discovery errors are not converted into an empty catalog.
5. **Database activation state:** the snapshot repository reads desired activation rows separately from catalog membership and validates row/package/version/manifest-digest bindings against the current descriptors.
6. **Execution eligibility:** remains outside this batch. Descriptors remain `inactive` by default; no provider is instantiated and no routes, handlers, callbacks, events, services, writers, or execution dispatch were added.

Catalog construction errors are replaced by a fixed exception without a retained cause. The repository requests the full catalog inside its sanitized fail-closed path, validates catalog identities and duplicate packages, then reads Runtime, registry, and activation rows from its explicit `plugin_runtime` connection and one transaction. A malformed or unmatched record rejects the complete snapshot.

## MySQL Integration Test Preparation

The existing workflows were inspected. The only MySQL workflow was the separately approved P-07 qualification workflow, which this batch leaves unchanged. A new workflow, `.github/workflows/plugin-runtime-mysql-integration.yml`, is therefore prepared with `workflow_dispatch` as its only trigger, Ubuntu 24.04, and an ephemeral `mysql:8.4.13` service. It uses a run-and-attempt-specific schema and job-scoped user credentials. It does not alter or reuse the P-07 workflow.

The dedicated `phpunit.mysql.xml` suite targets only `tests/Integration`. Before any fixture DDL, each test verifies CI opt-in, the named MySQL connection, exact database identity, exact server version `8.4.13`, internal port `3306`, the expected run-unique schema name, and that the schema is empty. It creates only three minimal repository-contract fixture tables in that ephemeral schema and drops those fixture tables during teardown. The existing Runtime migration is never invoked. The suite includes an independent second connection that commits a coordinated generation, registry-digest, and activation update after the reader establishes its REPEATABLE READ snapshot.

The integration suite contains seven tests for explicit connection selection, missing tables, singleton failures, unsupported schema and malformed registry data, whole-snapshot rejection, transaction snapshot visibility, sanitized connection failure, and provider boot behavior. The current test run used only `--list-tests` to validate discovery; the test bodies and fixture DDL did not execute.

**MySQL acceptance:** NOT RUN. The exact service version is configured but has not been observed in a hosted run. No transaction-isolation, MySQL DDL, or repository acceptance result is claimed.

## Validation Results

Runtime used for local PHP checks: XAMPP2 PHP 8.4.27. The PATH `php` executable is 8.3.35 and Composer's platform check rejects it (`>= 8.4.1` required); no PHPUnit tests ran under that executable. All successful PHP checks below used the explicit PHP 8.4.27 executable.

| Check | Result |
|---|---|
| Focused catalog and registry tests | PASS — 7 tests, 14 assertions. |
| Focused snapshot repository tests | PASS — 24 tests, 53 assertions; in-memory SQLite only. |
| Full Plugin Runtime unit suite | PASS — 56 tests, 146 assertions, 2 skipped. |
| Skipped tests | Windows did not permit symlink creation for the provider-cache symlink and manifest-resource symlink cases. |
| Audit Logs feature regression suite | PASS — 19 tests, 107 assertions. |
| PHP syntax checks | PASS — all 13 changed PHP source, test, and bootstrap files. |
| MySQL PHPUnit configuration discovery | PASS — all seven integration tests were listed without executing them. |
| Workflow YAML and structure | PASS — Symfony YAML parsed it; `workflow_dispatch` is the only trigger and service image is `mysql:8.4.13`. |
| `git diff --check` | PASS — Git emitted line-ending normalization warnings for pre-existing unrelated files only. |
| Explicit trailing-whitespace scan | PASS — all new/changed text files in this batch. |

SQLite tests are unit/regression evidence only. They do not substitute for MySQL acceptance.

## Exact Files Changed in This Batch

1. `.github/workflows/plugin-runtime-mysql-integration.yml` — new manual-only isolated MySQL test workflow.
2. `packages/core/plugin-runtime/phpunit.mysql.xml` — new integration-suite configuration with no default SQLite override.
3. `packages/core/plugin-runtime/src/Catalog/ValidatedComposerPluginCatalog.php` — new lazy all-or-nothing catalog.
4. `packages/core/plugin-runtime/src/Exceptions/PluginCatalogUnavailableException.php` — new sanitized catalog failure.
5. `packages/core/plugin-runtime/src/Discovery/ComposerPluginDiscovery.php` — resolve declared dependencies from installed metadata after manifest discovery.
6. `packages/core/plugin-runtime/src/Manifest/ManifestErrorCode.php` — add duplicate Composer package error code.
7. `packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php` — bind the lazy validated catalog without bootstrap discovery.
8. `packages/core/plugin-runtime/src/Registry/PluginRegistry.php` — reject duplicate Composer package bindings.
9. `packages/core/plugin-runtime/src/Repositories/DatabaseActivationSnapshotRepository.php` — validate the full catalog, duplicate package identities, and activation bindings in the snapshot failure boundary.
10. `packages/core/plugin-runtime/tests/bootstrap.php` — ensure PHPUnit loads the current checkout source ahead of Composer's optimized mirrored package class map.
11. `packages/core/plugin-runtime/tests/Unit/DatabaseActivationSnapshotRepositoryTest.php` — verify catalog construction failure rejects a snapshot.
12. `packages/core/plugin-runtime/tests/Unit/PluginManifestValidatorTest.php` — provide the declared installed Composer dependency in the discovery fixture.
13. `packages/core/plugin-runtime/tests/Unit/PluginRegistryTest.php` — cover duplicate plugin and Composer package identities.
14. `packages/core/plugin-runtime/tests/Unit/ValidatedComposerPluginCatalogTest.php` — cover inactive valid membership, empty-success versus failure, and missing/incompatible dependencies.
15. `packages/core/plugin-runtime/tests/Integration/DatabaseActivationSnapshotRepositoryMySqlTest.php` — new isolated MySQL repository integration cases.
16. `project-management/reports/Stage-17-Implementation-Batch-1B-Catalog-and-MySQL-Acceptance.md` — this report.

The `packages/core/plugin-runtime/` directory was already untracked before this batch. The files listed above identify this batch's additions and edits within that directory; no attempt was made to stage or normalize the pre-existing package tree. No unrelated existing worktree files were edited.

## Migration, Database, and Workflow Boundaries

- The existing Runtime migration was inspected read-only and was not edited or executed.
- No database connection or command was made. No database tables were created, dropped, renamed, altered, or truncated during this task.
- No P-07 workflow or P-07 evidence file was changed. The new MySQL workflow was not dispatched.
- No application lifecycle writer, command, provider execution, route/handler exposure, lease, API, UI, or multi-node behavior was added.
- No file was staged; no commit, push, merge, or deployment occurred.
- The ten existing Runtime table definitions in the migration remain untouched. Since no database was accessed, no live database preservation claim is made.

## Remaining Owner Gates and Limitations

- **P-04:** remains **NO-GO**; the production cache-loading boundary and execution interlock remain unaccepted.
- **P-05:** remains **PENDING**; lifecycle audit events and CLI actor attribution remain undecided.
- **P-06:** remains **PENDING**; required-node inventory and orchestration remain undecided.
- **P-07:** the owner register limits acceptance to its exact previously accepted Run #5 matrix. This new repository workflow does not expand that support claim.
- The prepared MySQL tests have not been executed on Oracle MySQL 8.4.13. They establish no concurrency-safety or production-support claim.
- The fixture tables intentionally cover only the three tables read by this snapshot repository and do not validate the existing ten-table migration or its DDL.

## Recommended Next Step

Review this change set, then separately authorize one manual dispatch of the new `Plugin Runtime MySQL repository integration` workflow. Review the hosted evidence before describing MySQL snapshot behavior as accepted. Keep P-04, P-05, and P-06 gates in force and do not add lifecycle execution as part of that acceptance.
