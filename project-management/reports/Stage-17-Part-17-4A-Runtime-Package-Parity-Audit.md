# Part 17.4A — Runtime Package Parity Audit

**Date:** 2026-11-28  
**Verdict:** **BLOCKED — NO APPROVED SYNCHRONIZATION PATH**  
**Additional finding:** Provider and installer differences require separate source/security review.

## 1. Executive summary

Fresh SHA-256 comparison confirms that the workspace and installed Runtime are not at parity. Workspace contains 107 files; installed package contains 76. Of 107 union paths, 72 are byte-identical, 31 exist only in workspace, four exist on both sides but differ, and none exist only in installed package.

Twenty-three workspace-only Runtime files are publication-governance contracts, exceptions, services, repository, and shared content hasher. The publication migration also exists only in workspace. Two differing production files have material scope: the workspace Provider adds publication workflow bindings, while the workspace installer uses the shared `CanonicalPackageContentHasher` instead of the installed copy's local `treeHash()` algorithm. These affect the publication and installation/security boundary. The authorization explicitly requires stopping for separate review when such differences are found.

No approved non-Composer synchronization mechanism was found. The previously documented path is a package-specific Composer `reinstall`, which this authorization explicitly prohibits; direct Vendor copying is also prohibited. No synchronization was attempted. Provider Guard bytes match, but that alone does not establish package parity.

## 2. Authorization scope

This task was limited to fresh package/source audit, dependency and security review, synchronization-mechanism discovery, and this report. The report did not exist before this work. No other file may be changed under the current authorization.

No Composer command, Vendor modification/copy, migration loading/execution, database connection, secret-file read, API/UI implementation, security-gate change, or Git mutation was performed. The current decision register remains unchanged: P-04 NO-GO, P-05/P-06 pending, P-07 exact accepted matrix only; activation and execution remain disabled.

## 3. Fresh workspace/installed inventory

| Measure | Workspace | Installed |
|---|---:|---:|
| Package identity | `itassistance-bd/laravel-master-core-plugin-runtime` | Same |
| Version | `0.1.0` | `0.1.0` |
| Package files, recursive including hidden files | 107 | 76 |
| `src` files | 70 | 47 |
| Relative paths in both trees | 76 | 76 |
| Identical SHA-256 paths | 72 | 72 |
| Content-different paths | 4 | 4 |
| Workspace-only paths | 31 | — |
| Installed-only paths | — | 0 |

The package manifests are byte-identical. Both `routes/api.php` files are byte-identical; neither defines publication governance endpoints. Provider Guard SHA-256 is identical on both sides:

`240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`

The runtime inventory was computed by recursively enumerating both package directories and hashing every corresponding file. It included `.phpunit.result.cache`; that cache is generated/test-environment state and is not a runtime synchronization target.

## 4. Complete file-level comparison

### 4.1 Content differs

| Relative path | Workspace SHA-256 | Installed SHA-256 | Purpose and disposition |
|---|---|---|---|
| `.phpunit.result.cache` | `70BE4220345A6BB0573269F0CACC7DDDE4B6A3C01E36DF6FF8AE964BE89BF630` | `B2888A637F98B2DBB1670726CDBBF1F9D1275A1A6E84A5177907DBDC9BF246A5` | Generated PHPUnit result cache; environment-specific, not product code, exclude from any synchronization. |
| `src/Providers/PluginRuntimeServiceProvider.php` | `B98130B5CA50FE3BF7C6FFD0CA862F0594EB52E214216C7F8D5161462E49DE9D` | `FFEE00A827D69C8CE0BB07C289750F17BA047A8C1E70D201163B2EF212724C86` | Production service bindings differ. Workspace adds publication hasher, authorizer, audit recorder, repository, package-facts factory, workflow and eligibility bindings. Required to resolve those services, but changes Runtime service graph; separate source/security review required. |
| `src/Installation/DataOnlyPluginInstaller.php` | `8C2668BFE1D038FE337954C608491B426743487BF62A006EE51ED81803310D6E` | `3C599E146C8524EBD5BD7BE77BF789A982067562FCE0755674477D36E77FE21F` | Production installer implementation differs. Workspace injects the shared canonical hasher and uses it to list/hash staged and existing packages; installed source computes a local sorted JSON tree hash. This can change content identity and installation/recovery behavior; compatibility and security review required before syncing. |
| `tests/bootstrap.php` | `18833A254791A5AF2C7C39E9B5D735FC6F712484149EEDE4D5FED677F8D7CB5F` | `5F5EC48EB0427518C56E304257CA666D55A952EC319B43428AFDFB74B228E80B` | Test harness only. Workspace adds source mappings, publication fixture mappings and a workspace-source test mode while checking the installed Provider Guard. Not required for production runtime; do not overwrite without separate test-package review. |

### 4.2 Present only in workspace

`INSTALLED SHA-256` is `—` for every row below because the relative path does not exist in the installed package.

| Relative path | Workspace SHA-256 | Purpose / synchronization relevance |
|---|---|---|
| `database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php` | `54348403AEDF4C833CDDC813AB2762F71DB3A06FA76D019164602892E5AE44E5` | Publication schema source. Required by the future publication feature but migration synchronization/loading is expressly excluded; do not include in a package sync absent separate review/authorization. |
| `src/Contracts/PublicationAuditRecorder.php` | `3CAB1E92173809471B72756B0C17AC24D523ABC6B70952D09F07E94D20BFCC0E` | Publication audit port; required Runtime contract. |
| `src/Contracts/PublicationAuthorizer.php` | `4828430E36710AD140F9C7E85389E65AA366ABCE59D8AF67CD611C52045A0183` | Publication action authorization port; required Runtime contract. |
| `src/Contracts/PublicationRepository.php` | `B8F40EE22844D005668CBB11E06B1F03AC0AEB2462A0FC961319E4F8ECC06C8D` | Persistence port for submissions/decisions; required Runtime contract. |
| `src/Exceptions/PublicationConflictException.php` | `E258E59F2930C88CE57F01DEA5C32B0221DC4DF115E647CB08445B9DC03599A1` | Domain conflict result; required by workflow/repository. |
| `src/Exceptions/PublicationPackageUnavailableException.php` | `28148B184E9B059A447E099D847E090A837FCA6A84099ECDE87FEE8E6911A98B` | Package facts unavailable error; required by publication source. |
| `src/Exceptions/PublicationUnavailableException.php` | `97A0CFB9ACF5F6222D8FABD7A6525D3F2751AFBACE31A1CCB4EA0F1622C580DB` | Fail-closed persistence/audit availability error; required by publication source. |
| `src/Publication/ConnectionBoundPublicationAuditRecorder.php` | `364A28165F14F5FB5C7D0DE4E62B990269E90C7357F723758DB72FC1170C57D6` | Binds audit recording to exact `plugin_runtime` connection and caller transaction; required. |
| `src/Publication/GatePublicationAuthorizer.php` | `D9F6740044EF9C810DEFBA7577EDF1ACF60F66F8F1BD44DC71DE239463CC686F` | Maps approved actions to host authorization checks; required. |
| `src/Publication/PublicationAction.php` | `2148760EF374419FF00A13572F582A94ECA22334C78A311691719DDEB5F8EBA4` | Closed workflow action enum; required. |
| `src/Publication/PublicationActor.php` | `9B956F7345BDEB58C550F7528CB5AD7EC2F682BA1D849394D3A3CE6070DEAAC8` | Bounded actor identity contract; required. |
| `src/Publication/PublicationBinding.php` | `EAFF0142042147438988BBA5F2268D22CE0E365AA82ED0017E6ED8394AFC2872` | Exact versioned package binding; required. |
| `src/Publication/PublicationDecision.php` | `766E883722020B470503FCDF056BE78E1BC2FFDEF8D56C19C15BAB57484E816D` | Immutable decision projection; required. |
| `src/Publication/PublicationEligibilityResult.php` | `6BFF85A6746AA4CECE5448E6CE314808C26FB2FC1A44EC992E0312DA334215A5` | Fail-closed eligibility outcome; required. |
| `src/Publication/PublicationEligibilityService.php` | `4771545F5DB4041647EAE62BCAB7B575DFC72BD6B570195518CC0D9969ACF977` | Rechecks exact package facts and approved/revoked state; required. |
| `src/Publication/PublicationEligibilityStatus.php` | `25D42A18DA51D70929EE53CF7FFDE0CF1D2A67EAA8305F2EA9AD2091CBD968A6` | Closed eligibility state enum; required. |
| `src/Publication/PublicationPackageFacts.php` | `8F9BC751328186C00E81A9E7D20DD883CD747104B484C02D3FDB911B3B7A7DFA` | Bounded package facts snapshot; required. |
| `src/Publication/PublicationPackageFactsFactory.php` | `B5F75A7D865DFC77848F30C7EA1628BC11ADD9099D423F313D6F2CAB6914AF90` | Revalidates manifest, hash, signature, trust, compatibility and dependencies; required. |
| `src/Publication/PublicationReasonCode.php` | `9536A7C41A0C9FE372378134A5518B2E5CD3CB9798DDEEE28C5F2A9D63D87574` | Closed decision-reason vocabulary; required. |
| `src/Publication/PublicationStatus.php` | `5B033639516C54773DB0B5D956F5B36D4F671A529A9E6701DF8633D5AEF3E69E` | Closed state machine status; required. |
| `src/Publication/PublicationSubmission.php` | `33B40BF7C3DF7B88F5539E97EF1D650EAD5B985F3305CB1CCDAEFB1CE172C0B5` | Submission/history projection; required. |
| `src/Publication/PublicationWorkflowService.php` | `C9DB366B19865CA8F64013456CA3FBCD55D8A9A6B252AF61C0632C22707AED0A` | Coordinates authorization, package facts and state transitions; required. |
| `src/Repositories/DatabasePublicationRepository.php` | `DEE4503BA57D9EE3C1AAACD9754EE7CA159ADF0B9EB1D06C40F2E082B5BB719C` | `plugin_runtime` transaction/row-version/idempotency persistence; required. |
| `src/Support/CanonicalPackageContentHasher.php` | `1CC4F5A67F126B2C33E14D8EC8AB0C25021E215A8112B1FF01BBD27C31EAC4F9` | Shared package tree hash/list implementation used by publication and installer; required, but its installer effect is part of the separate review blocker. |
| `tests/Feature/DatabasePublicationRepositoryTest.php` | `9168EE979F363D6962A02ABA650FF7646C06E6011327F96C95DF0FEFB9F6A4B0` | Test-only isolated fixture suite; not a production package dependency. |
| `tests/Feature/PublicationAuditRetentionTest.php` | `E0E38B4AAC68C9A8D764ADB64C946B5B5AE163D2B03E1A3496DA4F91439B8DD5` | Test-only retention suite; not a production package dependency. |
| `tests/Fixtures/PluginPublicationTestSchema.php` | `278F5238668B0DF9065A97B98300C0757987273D85284539E1FA7F4412AE18F0` | Isolated test schema fixture; not a production package dependency. |
| `tests/Fixtures/PublicationPackageFixture.php` | `5460F15307E5CB8D34270E2F334C5ED8F68C9514EE8BF13BD178147821FDDE9D` | Controlled test package/signature fixtures; not a production package dependency. |
| `tests/Unit/CanonicalPackageContentHasherTest.php` | `13CA0EBF3F86E43CB54FE0E95AECDF85DBA6217B16BB5FE6EC93D65F66B7E7EB` | Test-only hasher suite. |
| `tests/Unit/PublicationContractsTest.php` | `F4E3944F69F165F32F984952E4866011BA51A225288324338E31292B1C71F526` | Test-only domain/eligibility suite. |
| `tests/Unit/PublicationMigrationSourceTest.php` | `65678E0D59971601BD17ED89491FDC5BA2FC0595C2ACA2E9092DEE8DC6BB34F7` | Static source test; test-only and not a migration execution. |

### 4.3 Identical files

Every listed path was present on both sides with the same SHA-256. The exact path set is:

```text
composer.json
database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php
phpunit.mysql.xml
phpunit.xml
PLUGIN_PACKAGES.md
routes/api.php
src/Bootstrap/PluginProviderMetadataGuard.php
src/Catalog/ValidatedPluginPackageCatalog.php
src/Configuration/PluginConfigurationStore.php
src/Configuration/PluginConfigurationValidationException.php
src/Configuration/PluginConfigurationValidator.php
src/Contracts/ActivationSnapshotProvider.php
src/Contracts/InvalidPluginPackageCatalog.php
src/Contracts/PluginCatalog.php
src/Contracts/PluginContext.php
src/Contracts/PluginPermissionContributor.php
src/Contracts/PluginProvider.php
src/Contracts/PublisherTrustStore.php
src/Contributions/DeclarativeContributionValidator.php
src/Contributions/PluginContributionCatalog.php
src/Data/ActivationSnapshot.php
src/Data/InvalidPluginPackage.php
src/Data/PackageAuthenticity.php
src/Data/PluginContextData.php
src/Data/PluginDescriptor.php
src/Data/PluginManifest.php
src/Data/PluginPackageDiscoveryResult.php
src/Dependencies/PluginDependencyResolver.php
src/Discovery/IsolatedPluginPackageDiscovery.php
src/Exceptions/ActivationStateUnavailableException.php
src/Exceptions/PluginCatalogUnavailableException.php
src/Exceptions/PluginValidationException.php
src/Http/Controllers/PluginAuditTimelineController.php
src/Http/Controllers/PluginCatalogController.php
src/Http/Requests/IndexPluginAuditEventsRequest.php
src/Installation/PluginInstallationInventory.php
src/Installation/PluginInstallationRecoveryStatus.php
src/Installation/PluginInstallationResult.php
src/Installation/PluginInstallationState.php
src/Manifest/ManifestErrorCode.php
src/Manifest/PluginManifestValidator.php
src/Manifest/VersionConstraint.php
src/PluginApiVersion.php
src/Registry/PluginRegistry.php
src/Repositories/DatabaseActivationSnapshotRepository.php
src/Routing/CoreRouteRegistrar.php
src/Routing/PluginRouteOwnershipRegistry.php
src/Support/DuplicateJsonKeyDetector.php
src/Trust/PackageSignatureVerifier.php
src/Trust/PublisherKeyRecord.php
src/Trust/UnavailablePublisherTrustStore.php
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

## 5. Publication Governance dependency map

The current workspace source dependency path is:

1. `CanonicalPackageContentHasher` provides canonical content/file enumeration for both the installer and publication package facts.
2. `PublicationPackageFactsFactory` combines the hasher with `PluginManifestValidator`, `PackageSignatureVerifier`, compatibility/dependency checks, and bounded snapshots.
3. `PublicationBinding`, package facts, actor, action/status/reason, submission/decision and eligibility DTOs/enums define domain inputs and outputs; publication exceptions represent conflict/unavailable conditions.
4. `PublicationWorkflowService` composes `PublicationRepository`, `PublicationAuthorizer`, and the facts factory.
5. `DatabasePublicationRepository` performs submit/transition/read operations on explicit `plugin_runtime`; `ConnectionBoundPublicationAuditRecorder` passes the exact active connection to `ConnectionAwareAuditLogger`.
6. `PluginRuntimeServiceProvider` binds those services. It is currently different in the installed package. `routes/api.php` currently contains catalog, inventory, audit timeline, configuration and install routes only; no publication routes exist in workspace or installed source.
7. The 17.3C migration is a separate workspace-only schema source and is expressly excluded from synchronization/execution here.

The repository appears at `packages/core/plugin-runtime/src/Repositories/DatabasePublicationRepository.php`; contracts at `src/Contracts/Publication*.php`; implementation at `src/Publication/`; shared hasher at `src/Support/CanonicalPackageContentHasher.php`; provider bindings at `src/Providers/PluginRuntimeServiceProvider.php:46–59`.

## 6. Provider Guard and Installer difference assessment

### Provider

Workspace provider has 91 lines versus installed 65. Workspace imports and binds publication audit, authorization, repository, facts, workflow, eligibility, and the canonical hasher (`packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php:9–28, 46–59`). Installed provider lacks these bindings (`vendor/itassistance-bd/laravel-master-core-plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php:7–20, 24–46`). This is directly required for resolving the existing publication workflow classes and changes application service resolution. It requires owner/source review before any package operation.

### Installer

Workspace installer has 240 lines versus installed 256. Workspace adds an injectable shared hasher (`packages/core/plugin-runtime/src/Installation/DataOnlyPluginInstaller.php:7, 17, 26–29`) and calls its `listFiles()` and `hash()` for staged and installed package content (`:52, 60, 66`). Installed source uses its own `treeHash()` implementation (`vendor/itassistance-bd/laravel-master-core-plugin-runtime/src/Installation/DataOnlyPluginInstaller.php:54, 60, 233`). This may change package identity/hash compatibility and the behavior used for existing installations/recovery. Do not overwrite either copy automatically; owner/source review is required.

### Other differences

The workspace test bootstrap adds source/autoload mappings for new classes and publication fixtures, plus an opt-in workspace-source loader and the installed Guard identity check (`packages/core/plugin-runtime/tests/bootstrap.php:12–22, 42–46, 53–89`). Installed bootstrap lacks some of those test mappings. This is test infrastructure, not production Runtime implementation. `.phpunit.result.cache` is generated state.

## 7. Synchronization mechanism assessment

No standalone non-Composer synchronization script or approved file-copy mechanism was found under `scripts/` or `packages/core/plugin-runtime/`.

The historical package-specific procedure is recorded in `project-management/reports/Stage-17-Targeted-Runtime-Package-Synchronization.md:19–25`:

```powershell
& 'C:\newserver\xampp2\php\php.exe' -d extension=zip 'C:\ProgramData\ComposerSetup\bin\composer.phar' reinstall itassistance-bd/laravel-master-core-plugin-runtime --no-interaction --no-progress --no-scripts --no-plugins
```

Its source is the path package `packages/core/plugin-runtime`; its destination is `vendor/itassistance-bd/laravel-master-core-plugin-runtime`. It is a Composer operation and therefore **prohibited by this Part 17.4A authorization**. Historical evidence says root Composer manifest/lock remained unchanged and scripts/plugins were disabled, but Composer-generated Vendor autoload metadata changed (`...Synchronization.md:18, 25, 38–40`). That historic procedure cannot be run under this authorization. Manual copying into Vendor is expressly prohibited. Therefore no approved synchronization path is available within the current scope.

## 8. Security boundary assessment

Source inspection confirms the workspace publication code currently has these contracts:

- Explicit `plugin_runtime` selection and fail-closed connection validation: `DatabasePublicationRepository.php:279–299`.
- Same exact connection object and active transaction required for audit: `ConnectionBoundPublicationAuditRecorder.php:20–34`; `DatabaseAuditLogger::recordOn()` uses the supplied connection at `packages/core/audit-logs/src/Services/DatabaseAuditLogger.php:24–27`.
- Publication state and decisions are written within transaction callbacks; decision history is inserted and read, not updated/deleted by the repository (`DatabasePublicationRepository.php:39–94, 133–212, 434–478`).
- Idempotent request IDs, row lock/version compare-and-update, and self-approval rejection are implemented in `DatabasePublicationRepository.php:43–60, 133–170, 181–212`.
- Revocation removes an active binding; `findApproved()` and `PublicationEligibilityService` require current approved state (`DatabasePublicationRepository.php:272–276`; `src/Publication/PublicationEligibilityService.php:31–42`).
- Installation remains fail-closed with `publication_not_approved` in `PluginCatalogController.php:246`; no publication routes are registered (`routes/api.php:7–33`).
- Publisher trust remains unavailable by default in the workspace provider (`PluginRuntimeServiceProvider.php:38–40`).
- Workspace and installed Provider Guard hash is unchanged and identical. No guard change or plugin execution behavior was attempted.

These are source-level findings, not a claim of database/deployment acceptance. Syncing the installer/provider without reviewing the specific differences could change hash compatibility and Runtime service behavior; the current authorization explicitly requires stopping for that review.

## 9. Verified findings

1. Fresh inventory is 107 workspace files and 76 installed files; 72 identical, four differing, 31 workspace-only, zero installed-only.
2. Publication implementation files are missing from installed Runtime, while the two production files listed above differ in content.
3. The migration is workspace-only and no publication route exists in either package route file.
4. Provider Guard and route file are byte-identical across workspace/installed copies.
5. Workspace publication source retains the reviewed explicit-connection, audit, idempotency, row-version, self-approval, revocation, and install-blocking contracts.
6. No non-Composer sync path was found; the historical package-specific procedure uses Composer and generated Vendor autoload metadata.
7. No package synchronization or other file modification occurred.

## 10. Blockers and unverified findings

- **BLOCKED:** No synchronization path is authorized here. The only documented path is Composer `reinstall`; manual Vendor edits/copying are prohibited.
- **ADDITIONAL SOURCE REVIEW REQUIRED:** Provider bindings and installer content hashing differ and affect publication/runtime/security behavior.
- Workspace-only migration file must not be synchronized or executed under this scope.
- Publication routes/API/UI are absent; they are excluded from this task and require separate authorization.
- No tests, package boot, routes, database, migration, or acceptance flow were run in this audit. Runtime behavior after synchronization is therefore unverified.
- `.phpunit.result.cache` is generated and environment-specific; no attempt was made to align or clean it.

## 11. Recommended next owner decision

First review and decide whether the workspace `PluginRuntimeServiceProvider.php` bindings and shared-hasher `DataOnlyPluginInstaller.php` behavior are the intended canonical package implementation, including backward compatibility of package hashes and installed inventory/recovery behavior. If approved, issue a separate narrowly scoped authorization for the exact package-specific Composer reinstall, explicitly allowing only `itassistance-bd/laravel-master-core-plugin-runtime`, disabling scripts/plugins, preserving root Composer hashes and the Provider Guard, and permitting verification of generated autoload metadata. Continue to exclude the migration unless separately authorized; do not treat this decision as approval for database access, migration execution, publication API/UI, or security-gate changes.

## Safety record

- No database connection/query, migration load/execution, migration-backed test, or secret-file read occurred.
- No Composer operation, root/package Composer edit, Vendor edit/copy, package synchronization, or generated-file cleanup occurred.
- No product code, API/UI, migration, owner decision, or security gate changed.
- No Git status mutation, staging, commit, push, merge, reset, clean, or destructive cleanup occurred.
- Existing worktree state was preserved.
