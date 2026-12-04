# Stage 17 - Implementation Batch 2H: Plugin Package Isolation

**Date:** 2026-11-26
**Repository:** `C:\newserver\xampp2\htdocs\Laravel Master Core`
**Branch / HEAD:** `main` / `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`
**Verdict:** **PARTIAL - data-only packages are now discovered outside Composer and validated fail-closed; publisher authenticity is not established, the filesystem could not run symlink tests, and Runtime database/MySQL suites were excluded by instruction. Packages remain inactive and plugin execution remains disabled.**

## 1. Architecture implemented

The default read-only package store is `storage/app/master-core-plugin-packages/`, outside `vendor/`. Canonical package directories use:

`<store>/<namespace>/master-core-plugin-<slug>/<version>/plugin.json`

For example, `com.acme/master-core-plugin-crm/1.2.0/plugin.json` binds to manifest identity `com.acme.crm`, version `1.2.0`. Optional `resources/` and `config/` directories contain data only. No package install, upgrade, removal, catalog writer, or lifecycle command was added.

The root `PluginCatalog` binding now lazily builds a `ValidatedPluginPackageCatalog` from the isolated store. Discovery uses Composer installed metadata only to check declared dependencies on ordinary host packages; it rejects plugin-type or reserved plugin package entries in that host graph. It does not enumerate Composer-installed plugins. Invalid or missing store metadata makes the catalog unavailable rather than returning a trusted empty result. Core bootstrap remains available because discovery is lazy and invalid data is rejected when the catalog is requested.

The existing `composerPackage` descriptor property remains as the legacy key used by the existing activation snapshot contract. Its value is now the canonical package identity from the isolated directory, not a Composer-installed package. No Runtime tables or migration were changed.

## 2. Manifest, path, and package validation

Schema version 1 `plugin.json` supports identity, name/description, version, Core API constraint, dependencies, permissions, declarative resource file references, and optional schema-versioned configuration. It has no provider/class field, frontend entrypoint, route, migration, listener, scheduler, queue handler, callback, autoload, or script field. JSON under `config/` must have schema version 1 and a `data` object.

Discovery validates canonical namespace/package/version directory names and exact package-to-manifest identity/version binding. It checks real paths, rejects symlinks and non-canonical paths, keeps the store outside the host vendor directory, limits manifest size (64 KiB), installed metadata (16 MiB), package count (256), files (256), directories (256/depth 8), total package bytes (10 MiB), individual files (2 MiB), and declared resources (128). Allowed data file extensions are JSON, Markdown, text, and raster images; Composer/package metadata files and other extensions are rejected. JSON syntax and duplicate keys are checked for manifests and JSON data resources.

No package code is required, included, autoloaded, or instantiated. A manifest digest remains content identity evidence only; it is not publisher authentication. No signing key, publisher trust, or authenticity lifecycle is claimed.

## 3. Composer isolation evidence

- Root `composer.json` remained SHA-256 `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB`.
- Root `composer.lock` remained SHA-256 `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD`.
- The root installed Composer metadata contained **0** plugin package candidates after synchronization.
- A regression test reads root `composer.json`, `composer.lock`, and Composer generated `autoload_files.php`, `autoload_psr4.php`, and `autoload_classmap.php`; discovery does not change their hashes or add the fixture plugin class/package to the root graph.
- The Runtime Core package was refreshed through normal Composer reinstall, with scripts and plugins disabled. Composer reported only the target Runtime package remove/install. All 43 files in the mirrored installed package matched their workspace counterparts by SHA-256. No root `composer update` or lock change occurred.

## 4. Regression results

All PHPUnit runs used the isolated directory `C:\Users\mhamu\AppData\Local\Temp\codex-batch2h-20261126\phpunit` and `--do-not-cache-result`.

| Suite | Result | Evidence |
|---|---|---|
| Isolated package, catalog, registry, and bootstrap subset | **PASS with one skip** | 31 tests, 186 assertions, 1 symlink-dependent skip. |
| DB-free Plugin Runtime test set | **PASS with two skips** | 53 tests, 280 assertions, 2 skips, no failures. Seven test files ran, including the route security, Composer guard integration, new package discovery, and bootstrap tests. |
| Focused Provider Guard suite | **PASS with one skip** | 14 tests, 32 assertions, 1 symlink-dependent skip. |

The full Plugin Runtime suite was not run: `DatabaseActivationSnapshotRepositoryTest.php` directly executes a Runtime migration, and `DatabaseActivationSnapshotRepositoryMySqlTest.php` requires MySQL integration/DDL. Both files were excluded. No database was accessed, no Runtime migration was executed, and no MySQL/MariaDB connection was attempted.

Audit Logs and Settings were not rerun; they were not requested in this batch.

## 5. Skips and untested boundaries

The package resource symlink test and existing Provider Guard cache symlink test were skipped because this Windows environment does not permit creating the required symlinks. The implementation rejects symlinked paths and canonical path redirects, but symlink behavior lacks a passing runtime test on this filesystem. Publisher authenticity is also intentionally unimplemented; package presence and the manifest SHA-256 do not make a package trusted. These boundaries keep discovered packages inactive and ineligible for plugin execution.

No package archive ingestion/promotion, lifecycle writer, trust-key management, activation writer, plugin callback, route, provider, event, scheduler, or queue execution was implemented. Composer pre-bootstrap execution isolation and queue deserialization remain separate P-04 blockers.

## 6. Changed files

Workspace source/documentation/tests changed in this batch:

- Added `packages/core/plugin-runtime/src/Support/DuplicateJsonKeyDetector.php`.
- Added `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php` and `src/Catalog/ValidatedPluginPackageCatalog.php`.
- Changed `src/Manifest/PluginManifestValidator.php`, `src/Manifest/ManifestErrorCode.php`, `src/Data/PluginManifest.php`, `src/Data/PluginDescriptor.php`, and `src/Providers/PluginRuntimeServiceProvider.php`.
- Removed the Composer plugin discovery/catalog implementations `src/Discovery/ComposerPluginDiscovery.php` and `src/Catalog/ValidatedComposerPluginCatalog.php`.
- Replaced the Composer-based manifest/catalog unit tests with isolated package discovery/catalog tests; added `tests/Feature/IsolatedPluginPackageBootstrapTest.php`; updated `tests/Unit/PluginRegistryTest.php` and the two Runtime repository test constructors for the provider-free manifest DTO.
- Removed `tests/Unit/ValidatedComposerPluginCatalogTest.php` and added `tests/Unit/ValidatedPluginPackageCatalogTest.php`.
- Added `packages/core/plugin-runtime/PLUGIN_PACKAGES.md` and this report.
- Composer refreshed the installed target package under `vendor/itassistance-bd/laravel-master-core-plugin-runtime/`; no manual vendor edits were made.

The Plugin Runtime package tree was already untracked before this batch. Root worktree status at batch start was 158 porcelain entries (73 tracked modifications, 85 untracked, none staged). Existing tracked, untracked, ignored, and staged work was preserved; no files were staged or committed. Root `bootstrap/cache/packages.php`, `bootstrap/cache/services.php`, and `.phpunit.result.cache` retained their recorded hashes. `git diff --check` reported only pre-existing CRLF normalization warnings in unrelated files.

## 7. Security status and next batch

Plugin execution remains disabled. Discovery yields inactive metadata only and does not register a provider or confer trust, activation, or authorization. P-04 remains **NO-GO**; this batch does not claim P-04 closure or production readiness.

Recommended next batch: obtain symlink-capable integration evidence for the package store and define a separately reviewed package intake/promotion and publisher trust policy before package authenticity can be claimed. Continue the separate Composer pre-bootstrap and queue-deserialization P-04 work. Keep every package inactive until its independent trust and lifecycle gates are approved.
