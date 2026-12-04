# Part 17.5 — Controlled Package Synchronization Authorization Preflight

**Date:** 2026-11-28  
**Verdict:** **PARTIAL — PREFLIGHT COMPLETE; PROPOSED OPERATION BLOCKED FOR OWNER CLARIFICATION AND SEPARATE APPROVAL.**

## 1. Executive result

Read-only inspection established the actual package identities and paths, current source/Vendor differences, proposed lock-only refresh and package reinstall commands, package distribution boundary, protected-file hashes, recovery plan, and post-operation checks. The attached request names Runtime as `example/laravel-master-core-plugin-runtime`; that package name does not exist in the root path repositories, lock, or installed metadata. The actual package is `itassistance-bd/laravel-master-core-plugin-runtime`. Owner clarification of this identity is required before an exact approval can be actionable.

The Runtime `.gitattributes` source rules and prior isolated Composer mirror fixture establish that the Publication Migration is excluded while the existing Runtime migration remains included. A future Runtime mirror would remove 26 existing development/test files from the installed directory. Both target package directories therefore need full non-overwriting recovery copies first. This preflight does not authorize or perform any Composer command.

**No Composer command was executed. No Vendor file was synchronized. No autoloader was regenerated. No database was accessed. No migration was executed.**

## 2. Repository baseline

| Item | Observed state |
|---|---|
| Repository | `C:\newserver\xampp2\htdocs\Laravel Master Core` |
| Branch | `main` |
| `git status --porcelain=v1 --ignored=traditional` | 718 entries: 80 tracked modified, 135 untracked, 503 ignored; counts are limited to this exact status mode |
| Staged paths | 0 (`git diff --cached --name-only`) |
| Root Composer files | Both already modified in inherited worktree; preserved without editing |
| `composer.json` SHA-256 | `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB` |
| `composer.lock` SHA-256 | `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD` |
| Composer path repositories | Both package source paths are configured with `symlink: false`, version `0.1.0` |
| Manifest format | Deterministic CSV, sorted by area and repository-relative path, containing size and SHA-256 for 276 files |

The full baseline is in [Stage-17-Part-17-5-Preflight-SHA256-Manifest.csv](Stage-17-Part-17-5-Preflight-SHA256-Manifest.csv), SHA-256 `91D4E8BFF8DD36D45BA2C2ABD12BA307E6A590FE574512E4FD520FC1F02A4C27`. It covers all source and installed package files for both targets, root Composer files, bootstrap/provider-guard/route/migration identity files, `vendor/autoload.php`, and files under `vendor/composer/`.

## 3. Exact package identity and parity

| Field | Audit Logs | Plugin Runtime |
|---|---|---|
| Exact Composer name | `example/laravel-master-core-audit-logs` | `itassistance-bd/laravel-master-core-plugin-runtime` |
| Name in attached request | Exact | `example/laravel-master-core-plugin-runtime` — **not configured or installed** |
| Source | `packages/core/audit-logs` | `packages/core/plugin-runtime` |
| Absolute source | `C:\newserver\xampp2\htdocs\Laravel Master Core\packages\core\audit-logs` | `C:\newserver\xampp2\htdocs\Laravel Master Core\packages\core\plugin-runtime` |
| Installed destination | `vendor/example/laravel-master-core-audit-logs` | `vendor/itassistance-bd/laravel-master-core-plugin-runtime` |
| Absolute destination | `C:\newserver\xampp2\htdocs\Laravel Master Core\vendor\example\laravel-master-core-audit-logs` | `C:\newserver\xampp2\htdocs\Laravel Master Core\vendor\itassistance-bd\laravel-master-core-plugin-runtime` |
| Source/installed version | `0.1.0` / `0.1.0` | `0.1.0` / `0.1.0` |
| Repository / symlink | Path / `false` | Path / `false` |
| Full-tree counts | 34 source; 33 installed; 28 identical; 1 source-only; 5 different; 0 destination-only | 109 source; 76 installed; 68 identical; 33 source-only; 8 different; 0 destination-only |
| Production distribution counts | No package `.gitattributes`; 34 current source files are candidates; 1 add, 5 changed | 75 files after verified exclusions; 46 identical, 25 add, 4 changed; 26 currently installed files are excluded and would be removed |

Audit Logs source-only file: `src/Contracts/ConnectionAwareAuditLogger.php` (SHA-256 `5323A7B3AB5CEEC462AF08D6492581123090901CEB314CB12F7E5EA2713ADEB3`). The five differing paths, with source SHA-256, are:

| Path | Source SHA-256 | Change area |
|---|---|---|
| `src/Console/PurgeExpiredAuditEventsCommand.php` | `F01240D825D61D6D20AC11E1D9EABC1A27AE19F1DF426CFE20DDF6B6DA7551BC` | Publication audit retention behavior |
| `src/Providers/AuditLogsServiceProvider.php` | `9272F201BA6B60CC9A8AF04636BD3EB3EBA94E0E8033B97EB021565AB2163A9F` | Connection-aware contract binding |
| `src/Services/DatabaseAuditLogger.php` | `EEC7212B359EE196B1504027852282A5834B1F554C3BB0E331E356051B33C9D8` | `recordOn(Connection, event)` implementation |
| `src/Support/AuditEventCatalog.php` | `07B000EACC065F8FD9BD1ADC5EA38989E7C491CE30B5DB5F4EDDA0E32A0D2D79` | Closed publication event catalog entries |
| `tests/Feature/AuditLogsTest.php` | `A17FD2FEDA220EE553541FAC815B3D73B1605C8080A5663502E92F2C8847D3DB` | Package test source |

Runtime's 25 expected additions are:

```text
.gitattributes
src/Contracts/PublicationAuditRecorder.php
src/Contracts/PublicationAuthorizer.php
src/Contracts/PublicationRepository.php
src/Exceptions/PublicationConflictException.php
src/Exceptions/PublicationPackageUnavailableException.php
src/Exceptions/PublicationUnavailableException.php
src/Http/Controllers/PluginPublicationController.php
src/Publication/ConnectionBoundPublicationAuditRecorder.php
src/Publication/GatePublicationAuthorizer.php
src/Publication/PublicationAction.php
src/Publication/PublicationActor.php
src/Publication/PublicationBinding.php
src/Publication/PublicationDecision.php
src/Publication/PublicationEligibilityResult.php
src/Publication/PublicationEligibilityService.php
src/Publication/PublicationEligibilityStatus.php
src/Publication/PublicationPackageFacts.php
src/Publication/PublicationPackageFactsFactory.php
src/Publication/PublicationReasonCode.php
src/Publication/PublicationStatus.php
src/Publication/PublicationSubmission.php
src/Publication/PublicationWorkflowService.php
src/Repositories/DatabasePublicationRepository.php
src/Support/CanonicalPackageContentHasher.php
```

Runtime's four expected production changes are:

| Path | Expected source SHA-256 | Reason |
|---|---|---|
| `composer.json` | `73224650BB41F6F52ED397C2B6381EAE6E943FA4C1512A47DD475813C9105ECF` | Adds the Audit Logs package dependency |
| `routes/api.php` | `931A324F1B240A5B89A2F110D02C64F70EF9605BEC61567A2A05AE7019EAA17F` | Workspace route set includes publication management routes |
| `src/Installation/DataOnlyPluginInstaller.php` | `8C2668BFE1D038FE337954C608491B426743487BF62A006EE51ED81803310D6E` | Publication eligibility integration |
| `src/Providers/PluginRuntimeServiceProvider.php` | `B98130B5CA50FE3BF7C6FFD0CA862F0594EB52E214216C7F8D5161462E49DE9D` | Lazy publication bindings |

The complete source and destination hash rows are in the CSV manifest.

## 4. Runtime distribution boundary

The actual Runtime `.gitattributes` hash is `B2F3B9BB63AC9969BF7118C41F8B1F985A9C3F325BF3321B43D93754255E8FFF`. It excludes the following exact source paths/categories from the Composer distribution; the manifest contains hashes for every current source file:

```text
.phpunit.result.cache
phpunit.xml
phpunit.mysql.xml
PLUGIN_PACKAGES.md
database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php
tests/bootstrap.php
tests/Feature/DatabasePublicationRepositoryTest.php
tests/Feature/IsolatedPluginPackageBootstrapTest.php
tests/Feature/PluginAuditTimelineApiTest.php
tests/Feature/PluginCatalogApiTest.php
tests/Feature/PluginRouteSecurityBoundaryTest.php
tests/Feature/PluginTimelineDatabaseRbacTest.php
tests/Feature/ProviderGuardComposerInstallationTest.php
tests/Feature/PublicationAuditRetentionTest.php
tests/Fixtures/OfflineComposerRepository.php
tests/Fixtures/PluginProviderManifestWorker.php
tests/Fixtures/PluginPublicationTestSchema.php
tests/Fixtures/PublicationPackageFixture.php
tests/Integration/DatabaseActivationSnapshotRepositoryMySqlTest.php
tests/Unit/CanonicalPackageContentHasherTest.php
tests/Unit/DatabaseActivationSnapshotRepositoryTest.php
tests/Unit/PackageSignatureVerifierTest.php
tests/Unit/PluginDependencyResolverTest.php
tests/Unit/PluginManifestValidatorTest.php
tests/Unit/PluginRegistryTest.php
tests/Unit/PublicationContractsTest.php
tests/Unit/PublicationMigrationSourceTest.php
tests/Unit/ValidatedPluginPackageCatalogTest.php
tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php
tests/Unit/Configuration/PluginConfigurationValidatorTest.php
tests/Unit/Contributions/DeclarativeContributionValidatorTest.php
tests/Unit/Contributions/PluginContributionCatalogTest.php
tests/Unit/Installation/DataOnlyPluginInstallerTest.php
tests/Unit/Installation/PluginInstallationResultTest.php
```

The `/scripts/` rule is present; no Runtime `scripts/` source path currently exists. The prior isolated fixture report [Part 17.4E](Stage-17-Part-17-4E-Source-Only-Runtime-Distribution-Rules-and-Isolated-Mirror-Verification.md) verified Composer mirror behavior: package manifest, `.gitattributes`, Provider, Installer, Provider Guard, routes, and the existing Runtime migration were retained with matching fixture hashes, while tests/tooling/docs and the Publication Migration sentinel were excluded. That is isolated fixture evidence, not an execution against this project's Vendor destination.

Exact existing installed files expected to be removed from the Runtime destination on a compliant mirror (26):

```text
.phpunit.result.cache
phpunit.mysql.xml
phpunit.xml
PLUGIN_PACKAGES.md
tests/bootstrap.php
tests/Feature/IsolatedPluginPackageBootstrapTest.php
tests/Feature/PluginAuditTimelineApiTest.php
tests/Feature/PluginCatalogApiTest.php
tests/Feature/PluginRouteSecurityBoundaryTest.php
tests/Feature/PluginTimelineDatabaseRbacTest.php
tests/Feature/ProviderGuardComposerInstallationTest.php
tests/Fixtures/OfflineComposerRepository.php
tests/Fixtures/PluginProviderManifestWorker.php
tests/Integration/DatabaseActivationSnapshotRepositoryMySqlTest.php
tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php
tests/Unit/Configuration/PluginConfigurationValidatorTest.php
tests/Unit/Contributions/DeclarativeContributionValidatorTest.php
tests/Unit/Contributions/PluginContributionCatalogTest.php
tests/Unit/DatabaseActivationSnapshotRepositoryTest.php
tests/Unit/Installation/DataOnlyPluginInstallerTest.php
tests/Unit/Installation/PluginInstallationResultTest.php
tests/Unit/PackageSignatureVerifierTest.php
tests/Unit/PluginDependencyResolverTest.php
tests/Unit/PluginManifestValidatorTest.php
tests/Unit/PluginRegistryTest.php
tests/Unit/ValidatedPluginPackageCatalogTest.php
```

The Publication Migration must remain absent from Vendor; its current source SHA-256 is `54348403AEDF4C833CDDC813AB2762F71DB3A06FA76D019164602892E5AE44E5`. The existing ten-table Runtime migration remains distributable and source SHA-256 is `C111857FF97423554EE17E550A1FC6C271F1374F2A8F9CF9F62605C9CE6E506D`.

Audit Logs has no `.gitattributes` file. Its current package source files are all candidates under the inspected Composer archive behavior (including package tests); this is why Audit Logs currently differs by one source-only file and five changed files. No unrelated file filtering is proposed. Required production Audit Logs files include existing `src/Contracts/AuditLogger.php`, the new `src/Contracts/ConnectionAwareAuditLogger.php`, `src/Services/DatabaseAuditLogger.php`, `src/Support/AuditEventCatalog.php`, and `src/Providers/AuditLogsServiceProvider.php`, along with current package metadata. These are existing project source contracts, not invented paths.

## 5. Lock refresh analysis — proposed only

Root `composer.json` directly requires both exact installed package names as `^0.1.0`. Audit Logs source and lock requirements agree (`php:^8.2`, `laravel/framework:^12.0`). Runtime source now additionally requires Audit Logs `^0.1.0`; the locked Runtime package requirement map lacks this edge. The Audit Logs `0.1.0` lock entry already exists. Both path repository versions are pinned to `0.1.0` by root repository configuration.

Candidate lock-only operation, **not run**:

```powershell
& 'C:\newserver\xampp2\php\php.exe' -d extension=zip 'C:\ProgramData\ComposerSetup\bin\composer.phar' update example/laravel-master-core-audit-logs itassistance-bd/laravel-master-core-plugin-runtime --no-install --no-autoloader --no-scripts --no-plugins --no-interaction --no-progress
```

- `update` resolves the selected package constraints into `composer.lock`.
- Both names are the actual root-required package identities; the name in the request must first be corrected/confirmed.
- `--no-install` prevents package installation/synchronization during this lock refresh.
- `--no-autoloader`, `--no-scripts`, and `--no-plugins` constrain side effects; no Composer script/plugin execution or autoloader generation is intended.
- `--no-interaction` and `--no-progress` make the command noninteractive and its output stable.
- No `-w` / `--with-dependencies` or `-W` / `--with-all-dependencies` is proposed. If the solver requires unlocking other packages, it should fail rather than broaden the update.

Expected lock diff: Runtime lock entry's `require` map adds `example/laravel-master-core-audit-logs:^0.1.0`; Audit Logs remains at `0.1.0` with its existing requirements; root `content-hash` is expected to remain unchanged because root `composer.json` is unchanged. This exact diff is a source-based expectation, **not a proven Composer resolution**. Composer may refresh path reference metadata or report solver constraints differently. No claim is made that a package-targeted update guarantees zero unrelated lock changes. Before any subsequent package reinstall, an owner-approved lock diff must be reviewed; if any unapproved package, version, reference, or root field changes, stop without installing.

Then, only under a separate explicit owner approval that accepts the actual Runtime identity and reviewed lock diff, the candidate package copy command is:

```powershell
& 'C:\newserver\xampp2\php\php.exe' -d extension=zip 'C:\ProgramData\ComposerSetup\bin\composer.phar' reinstall example/laravel-master-core-audit-logs itassistance-bd/laravel-master-core-plugin-runtime --no-autoloader --no-scripts --no-plugins --no-interaction --no-progress
```

This command is also proposed only. `reinstall` removes/replaces the named targets and mirrors the path packages; `--no-autoloader` avoids regeneration, and no scripts/plugins are intended. It does not refresh the lock entry, hence the distinct prior lock-only step. The command's two target names and option support must be rechecked against the actual Composer version at execution time. It must not be run until owner authorization explicitly covers both steps.

## 6. Recovery plan

Unique proposed non-destructive backup directory, checked absent (`Test-Path` returned `False`; not created):

`C:\Users\mhamu\AppData\Local\Temp\LMC-Stage17-5-Sync-Recovery-20261128-7D89A2B37B0A4EE2A6AF1D390E4F7A21`

Before any separately authorized operation, create this directory only if it still does not exist; never merge with or overwrite an existing backup. Copy, do not move, all files under both full Vendor destination directories; root `composer.json` and `composer.lock`; all of `vendor/composer/`; `vendor/autoload.php`; and `bootstrap/cache/packages.php` as a defensive recovery target. Include the baseline CSV and produce a backup manifest with repository-relative/original path, backup-relative path, byte size and SHA-256. Verify each copied hash; stop at the first missing/mismatched file. Source package files are already inventoried and must not be modified by synchronization; do not copy over source or use a backup to replace source.

Restoration, if later separately approved, is file-scoped: restore only the two named package destinations and only metadata files shown to have changed from the approved manifest. Do not replace unrelated `vendor/` packages. Preserve the failed post-operation tree and evidence; never delete or broad-clean. Existing user changes are protected through their baseline state and per-file backup; no pre-existing source or worktree changes may be discarded.

## 7. Composer autoload and Provider Guard review

Both package runtime autoload declarations are PSR-4 only (`MasterCore\\AuditLogs\\` and `MasterCore\\PluginRuntime\\` to `src/`). No runtime `autoload.files` or classmap declaration exists. Their test mappings are `autoload-dev` only and do not become dependency autoload mappings. New production classes fall under existing namespace prefixes; no plugin-defined PHP namespace, classmap, file include, or Composer autoload path is introduced. Root Composer has `optimize-autoloader: true`; no `classmap-authoritative` entry was observed.

Both Provider Guard copies currently hash to `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`. `bootstrap/app.php` verifies the class is loaded from the installed Runtime path and calls `PluginProviderMetadataGuard::validateAndRefresh(PackageManifest)` before the application returns to Laravel's provider boot/discovery sequence. Runtime Composer metadata advertises only the Core-owned Runtime Service Provider. The Runtime's standard Laravel `extra.laravel.providers` metadata is subject to the existing guard. No `autoload.files` entry exists that could preempt the guard by loading Runtime code. A separate owner-approved verification must still compare pre/post Guard hashes and provider-discovery order; this inspection does not resolve P-04.

With the proposed `--no-autoloader` reinstall, generated autoload files should remain byte-identical. Current generated metadata inventory and hashes are in the CSV, including `autoload_real.php`, `autoload_static.php`, `autoload_psr4.php`, `autoload_classmap.php`, `autoload_files.php`, `ClassLoader.php`, `installed.json`, `installed.php`, `InstalledVersions.php`, `platform_check.php`, and `vendor/autoload.php`. The install metadata files `vendor/composer/installed.json` and `installed.php` may change to describe package installation state even when generated autoload maps do not. Because scripts/plugins are disabled, Laravel package discovery scripts should not run; verify `bootstrap/cache/packages.php` unchanged. If any generated/autoload/discovery file changes outside the subsequently approved expected manifest, stop. Other Composer operations without `--no-autoloader` can regenerate global metadata and potentially change files for unrelated packages; none is authorized here.

## 8. Future post-sync verification plan — not run

1. Recheck exact Composer package identities and `0.1.0` versions in lock, `installed.json`/`installed.php`, and both destination manifests.
2. Compare installed files with the filtered source distribution; require Audit Logs connection-aware contract, existing logger/catalog/provider implementations, and Runtime production classes/routes/provider/installer to match source hashes. Require the Publication Migration, tests, fixtures, PHPUnit configuration/cache, and documentation to be absent from Runtime Vendor.
3. Confirm the existing Runtime migration remains present and unchanged; confirm exactly the two authorized tables have no schema/database action in package sync.
4. Compare Provider Guard source, installed file, and pre-sync hashes; inspect `bootstrap/app.php` ordering and package provider metadata; verify no plugin executable autoload path, activation route, or execution route was added.
5. Compare Runtime route source/destination and review each changed route's authentication and permission middleware. Preserve P-04 NO-GO; package sync cannot be used as a gate change.
6. Compare the whole pre/post manifest for unrelated Vendor packages; any added, changed, or missing path outside the two targets and approved Composer metadata stops verification. Do not repair unrelated files automatically.
7. Review `composer.lock` against the exact approved diff. Confirm root `composer.json` hash is unchanged; `composer.lock` changes only as expressly approved.
8. Verify generated autoload maps and `vendor/autoload.php` unchanged if `--no-autoloader` is used; inspect `installed.json`/`installed.php` changes against expected install metadata; require `bootstrap/cache/packages.php` unchanged.
9. Run only separately approved DB-free focused tests against the installed Runtime and Audit Logs packages. No migration, database connection, plugin activation/execution, or production publisher trust test is part of this synchronization verification.
10. Compare Git status before/after; do not stage or commit. Any unexpected worktree delta remains preserved and is reported.

## 9. Risks, blockers, and decision requests

### Owner decisions required before synchronization

1. **Resolve Runtime package identity:** confirm that the requested `example/laravel-master-core-plugin-runtime` means the actual `itassistance-bd/laravel-master-core-plugin-runtime`, or provide another intended package path/name. No package rename is proposed.
2. **Authorize lock-only refresh:** exact decision requested: may the candidate `composer update ... --no-install --no-autoloader --no-scripts --no-plugins ...` run for the two actual package names, with expected lock diff limited to the Runtime `require` edge, and with a stop if the diff exceeds that expectation?
3. **Authorize Vendor synchronization separately:** exact decision requested: may the candidate named `composer reinstall` run for the same two exact packages, after successful lock review and hash-verified backup, with `--no-autoloader --no-scripts --no-plugins`, accepting the listed target additions/changes and 26 Runtime excluded-file removals, while requiring no unrelated Vendor changes?

Each is a separate protected operation. Architecture/distribution approval and previous Runtime-only synchronization authorization do not themselves authorize this current two-package lock refresh and synchronization.

### What would change if later authorized

- `composer.lock`: expected Runtime package dependency metadata edge; exact resolution must be reviewed first.
- Audit Logs target: one added contract; five changed files listed above.
- Runtime target: 25 additions and four changed production files listed above; 26 old excluded files removed; no Publication Migration copied.
- `vendor/composer/installed.json` and `installed.php` may change; generated autoload maps are expected unchanged with `--no-autoloader`.

### What will not change

No root `composer.json`, database, schema, migration, Vendor file outside the two named targets and approved Composer metadata, Provider Guard implementation, API authorization semantics beyond already present source, publisher trust, P-04/P-05/P-06/P-07 decisions, plugin activation/execution state, deployment, or workflow dispatch.

### Risks and rollback

- Wrong Runtime package name in the request makes blanket command approval ambiguous.
- Composer's lock solver can produce a wider diff than expected; lock must be reviewed before package reinstall.
- A reinstall removes its named target before mirroring. Interruption may leave it missing/partial; verified backups are mandatory.
- 26 existing Runtime test/development files will disappear from the installed package as a consequence of the approved distribution boundary; preserve them in the backup.
- Audit Logs catalog and retention files contain publication-specific changes; review these exact source deltas under the governing Part 17.3B/OD decisions.
- Global Composer metadata is protected; unexpected changes must stop and be restored only under a separately approved file-scoped recovery plan.
- OD-06 deployment same-schema/same-PDO proof remains pending. This package preflight does not prove deployment persistence or authorize a database operation.

## 10. Preservation and actions taken

- Read-only source/Vendor/package/Composer/report/Git inspection and SHA-256 hashing only.
- Created this report and its deterministic CSV manifest.
- No Composer command, package sync, lock edit, autoloader generation, Vendor edit, database access, migration load/execution, product source change, staging, commit, push, cleanup, deletion, or deployment occurred.
- Root Composer hashes, Guard/route hashes, and all existing worktree changes were preserved.
- The previous Master Completion report incorrectly compared the Publication Migration to the hash of the existing Runtime migration. The current paths have distinct hashes: Runtime migration `C111857F...E506D`; Publication Migration `54348403...AE44E5`. The progress register is corrected by this preflight addendum; the earlier report itself is retained as historical evidence and must not be treated as a current unresolved hash discrepancy.

**Exact next owner decision:** resolve the Runtime package-name mismatch and separately authorize (a) the scoped lock-only refresh, followed by diff review, and (b) the exact two-package Vendor reinstall only after the reviewed diff and verified backup pass. No protected operation is authorized while awaiting that decision.
