# Part 17.4C — Controlled Package Synchronization Preflight

**Date:** 2026-11-28  
**Package:** itassistance-bd/laravel-master-core-plugin-runtime  
**Authorization:** Read-only preflight; Composer and Vendor modifications are not authorized.  
**Result:** **BLOCKED — PACKAGE DISTRIBUTION DESIGN MUST BE REVIEWED.**

## 1. Executive summary

The root Composer path repository points to packages/core/plugin-runtime with symlink:false. Composer's local implementation confirms this selects a mirrored copy. The documented reinstall uninstalls and reinstalls the selected package, removes the existing target directory, mirrors package contents, then regenerates Composer autoload metadata unless explicitly suppressed.

The publication migration is under that package path. There is no package archive exclusion and no .gitattributes export-ignore rule. It will be copied by the full package mirror. Runtime's current provider does not call loadMigrationsFrom and no Runtime source registration for this migration was found; merely copying it does not establish Laravel discovery or execution. However, copying the migration violates this task's explicit exclusion requirement. No approved exclusion or production-files-only distribution mechanism exists.

No Composer command was run, no files were copied, and no tests or application boot were performed. The migration distribution blocker is sufficient to stop package synchronization.

## 2. Authorization scope and previous evidence

Read and considered:

1. Stage-17-Part-17-4A-Runtime-Package-Parity-Audit.md
2. Stage-17-Part-17-4B-Provider-Installer-Compatibility-Security-Review.md
3. Stage-17-Part-17-3C-Publication-Governance-Migration-Source-Review.md
4. Stage-17-Part-17-3D-Migration-Execution-Readiness-and-Recovery-Plan.md

Previous reports state 107 workspace files, 76 installed files, 72 identical shared paths, 31 workspace-only paths, four differing shared paths and no installed-only paths. They report identical Provider Guard hashes, Provider SAFE WITH CONDITIONS, Installer BACKWARD COMPATIBLE for trees produced by the constrained installer, and focused test results of 5 tests/28 assertions/3 skips plus 14 tests/172 assertions/1 skip. These test results were reviewed, not rerun. Current file/hash comparison below reconfirms the package counts and relevant source identities.

## 3. Composer package behavior

### Package identity and current metadata

| Evidence | Current value | Status |
|---|---|---|
| Package name | itassistance-bd/laravel-master-core-plugin-runtime | VERIFIED |
| Version | 0.1.0 through root path repository mapping; package composer.json has no explicit version | VERIFIED |
| Root requirement | ^0.1.0 at composer.json line 10 | VERIFIED |
| Root path repository | packages/core/plugin-runtime, symlink:false, version 0.1.0 at composer.json lines 182–188 | VERIFIED |
| Lock entry | version 0.1.0, dist type path, URL packages/core/plugin-runtime, symlink false near composer.lock line 1795 | VERIFIED |
| Installed identity | version 0.1.0, path under vendor/itassistance-bd/laravel-master-core-plugin-runtime in vendor/composer/installed.json | VERIFIED |
| Package production autoload | PSR-4 MasterCore\\PluginRuntime\\ => src/ | VERIFIED |
| Package dev autoload | PSR-4 test namespace => tests/ | VERIFIED |
| Root composer.json SHA-256 | 127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB | VERIFIED snapshot |
| Root composer.lock SHA-256 | 0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD | VERIFIED snapshot |
| Package composer.json SHA-256 | Workspace and installed both 6F07AD992944A33C4BD092EA91B573EC50F0EDE54E333A8425A5DFAF3B108FB8 | VERIFIED |

The root Composer files were already modified in the pre-existing worktree. These are current read-only values, not claims about a prior clean baseline. No .env or secret files were read.

### Documented operation and Composer source inspection

The historical command in the 4A report (line 204) is:

    C:\newserver\xampp2\php\php.exe -d extension=zip C:\ProgramData\ComposerSetup\bin\composer.phar reinstall itassistance-bd/laravel-master-core-plugin-runtime --no-interaction --no-progress --no-scripts --no-plugins

It was not run. The Composer PHAR implementation was inspected as text only:

- src/Composer/Command/ReinstallCommand.php lines 59–62 describe uninstalling and reinstalling named packages; lines 118–120 create uninstall operations; lines 169–170 execute uninstall then install; lines 172–188 regenerate the autoloader unless --no-autoloader is passed.
- src/Composer/Downloader/PathDownloader.php lines 102–107 select the transport strategy and remove the target path; lines 153–160 mirror the source for mirror strategy; lines 275–294 show symlink:false forces mirroring.
- src/Composer/Package/Archiver/ArchivableFilesFinder.php lines 56–63 apply .gitattributes export-ignore and Composer archive exclusions; lines 90–95 ignore VCS metadata, retain dotfiles, and sort the source tree.
- src/Composer/Repository/PathRepository.php lines 166–188 read package composer.json from the configured path and set the path dist URL and transport options.

| Question | Evidence-based answer | Status |
|---|---|---|
| Replace entire package directory? | Yes. The target is removed before the mirror copy; this is not a selected-file overlay. | VERIFIED |
| Source and destination? | packages/core/plugin-runtime to vendor/itassistance-bd/laravel-master-core-plugin-runtime. | VERIFIED |
| Recursive copy? | Yes, Composer mirrors archivable package contents. | VERIFIED |
| Copy migration? | Yes. No matching archive exclusion or export-ignore rule exists. | VERIFIED |
| Copy tests, fixtures, PHPUnit config, cache and docs? | Yes where present and not explicitly archive-excluded. No package archive.exclude exists; finder retains dotfiles. | VERIFIED |
| Regenerate autoload metadata? | Yes, by default; the documented command does not set --no-autoloader. | VERIFIED |
| Can unrelated Vendor files change? | The selected package install targets its own directory. Global generated vendor/composer autoload metadata is rewritten and may change. Exact after-state requires a future authorized comparison. | PARTIALLY VERIFIED |
| Can root Composer files change? | No solver/update path was found in the reinstall source and historic reports state hashes stayed unchanged. Still require before/after hash verification in any separately authorized run. | PARTIALLY VERIFIED |
| Scripts/plugins disabled? | The documented command includes --no-scripts and --no-plugins; reinstall disables plugins when requested. | VERIFIED for that invocation |
| Path points to current workspace? | Yes, root repository and lock point to packages/core/plugin-runtime. | VERIFIED |
| Can exact outcome be predicted without execution? | Target, mirror behavior, archive filters, migration inclusion, and default autoload regeneration are established. Generated bytes and interruption outcome cannot be known without execution. | PARTIALLY VERIFIED |

A mirror reinstall is not atomic: Composer removes the installed directory before copying. An interruption can leave a missing or partial target. No backup was created; recovery requires a separately authorized plan.

## 4. Migration distribution and exclusion analysis

Migration path: packages/core/plugin-runtime/database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php  
SHA-256: 54348403AEDF4C833CDDC813AB2762F71DB3A06FA76D019164602892E5AE44E5

The migration defines the two approved publication tables and pins its operations to plugin_runtime. It remains workspace-only. This preflight inspected its path and metadata only; it did not load or execute it.

| Question | Finding | Status |
|---|---|---|
| Is the migration distributed by documented reinstall? | Yes, it is inside the mirrored path and not excluded. | VERIFIED |
| Is it automatically discovered only by being in Vendor? | No. Runtime provider boot loads routes only; no Runtime loadMigrationsFrom call or explicit reference to the publication migration path was found. | VERIFIED by source search |
| Does Composer reinstall run it? | No. The inspected command performs package installation and autoload generation, not Artisan migration execution. | VERIFIED |
| Could it be executed by separate operator action? | A separate migration command with a registered/explicit migration path would be needed. That remains unauthorized. | VERIFIED scope boundary |
| Is there an approved exclusion mechanism? | None in current package metadata or .gitattributes; creating one or inventing a production-only sync path is outside this authorization. | BLOCKED |

**BLOCKED — MIGRATION SOURCE CANNOT BE SAFELY EXCLUDED UNDER THE CURRENT PACKAGE DISTRIBUTION DESIGN.**

Do not treat lack of automatic migration loading as permission to distribute the migration.

## 5. Proposed production file manifest

Fresh recursive comparison: 107 workspace files, 76 installed files, 72 identical shared paths, four differing shared paths, 31 workspace-only paths, and zero installed-only paths. W is Workspace SHA-256; I is Installed SHA-256; — means no installed path.

### Group 1 — Required production Runtime files (proposed only)

| Relative path | W SHA-256 | I SHA-256 | Proposed action and reason / risk |
|---|---|---|---|
| src/Contracts/PublicationAuditRecorder.php | 3CAB1E92173809471B72756B0C17AC24D523ABC6B70952D09F07E94D20BFCC0E | — | Include only with approved publication runtime; audit port depends on OD-06. |
| src/Contracts/PublicationAuthorizer.php | 4828430E36710AD140F9C7E85389E65AA366ABCE59D8AF67CD611C52045A0183 | — | Required Core authorization port; no role grant is added. |
| src/Contracts/PublicationRepository.php | B8F40EE22844D005668CBB11E06B1F03AC0AEB2462A0FC961319E4F8ECC06C8D | — | Required persistence contract; calls may access DB when invoked. |
| src/Exceptions/PublicationConflictException.php | E258E59F2930C88CE57F01DEA5C32B0221DC4DF115E647CB08445B9DC03599A1 | — | Required domain conflict behavior. |
| src/Exceptions/PublicationPackageUnavailableException.php | 28148B184E9B059A447E099D847E090A837FCA6A84099ECDE87FEE8E6911A98B | — | Required fail-closed package-facts error. |
| src/Exceptions/PublicationUnavailableException.php | 97A0CFB9ACF5F6222D8FABD7A6525D3F2751AFBACE31A1CCB4EA0F1622C580DB | — | Required fail-closed persistence/audit error. |
| src/Publication/ConnectionBoundPublicationAuditRecorder.php | 364A28165F14F5FB5C7D0DE4E62B990269E90C7357F723758DB72FC1170C57D6 | — | Requires approved connection-bound audit contract; deployment same-PDO proof remains pending. |
| src/Publication/GatePublicationAuthorizer.php | D9F6740044EF9C810DEFBA7577EDF1ACF60F66F8F1BD44DC71DE239463CC686F | — | Required workflow authorization mapping; needs provider-resolution test. |
| src/Publication/PublicationAction.php | 2148760EF374419FF00A13572F582A94ECA22334C78A311691719DDEB5F8EBA4 | — | Required closed workflow action enum. |
| src/Publication/PublicationActor.php | 9B956F7345BDEB58C550F7528CB5AD7EC2F682BA1D849394D3A3CE6070DEAAC8 | — | Required bounded actor identity. |
| src/Publication/PublicationBinding.php | EAFF0142042147438988BBA5F2268D22CE0E365AA82ED0017E6ED8394AFC2872 | — | Required exact package binding. |
| src/Publication/PublicationDecision.php | 766E883722020B470503FCDF056BE78E1BC2FFDEF8D56C19C15BAB57484E816D | — | Required immutable decision projection. |
| src/Publication/PublicationEligibilityResult.php | 6BFF85A6746AA4CECE5448E6CE314808C26FB2FC1A44EC992E0312DA334215A5 | — | Required fail-closed eligibility projection. |
| src/Publication/PublicationEligibilityService.php | 4771545F5DB4041647EAE62BCAB7B575DFC72BD6B570195518CC0D9969ACF977 | — | Uses approved submission/current facts; trust, schema and OD-06 remain gates. |
| src/Publication/PublicationEligibilityStatus.php | 25D42A18DA51D70929EE53CF7FFDE0CF1D2A67EAA8305F2EA9D2091CBD968A6 | — | Required closed eligibility state enum. |
| src/Publication/PublicationPackageFacts.php | 8F9BC751328186C00E81A9E7D20DD883CD747104B484C02D3FDB911B3B7A7DFA | — | Required bounded package facts. |
| src/Publication/PublicationPackageFactsFactory.php | B5F75A7D865DFC77848F30C7EA1628BC11ADD9099D423F313D6F2CAB6914AF90 | — | Revalidates package facts and uses shared hasher. |
| src/Publication/PublicationReasonCode.php | 9536A7C41A0C9FE372378134A5518B2E5CD3CB9798DDEEE28C5F2A9D63D87574 | — | Required closed reason vocabulary. |
| src/Publication/PublicationStatus.php | 5B033639516C54773DB0B5D956F5B36D4F671A529A9E6701DF8633D5AEF3E69E | — | Required closed publication state enum. |
| src/Publication/PublicationSubmission.php | 33B40BF7C3DF7B88F5539E97EF1D650EAD5B985F3305CB1CCDAEFB1CE172C0B5 | — | Required submission and decision-history projection. |
| src/Publication/PublicationWorkflowService.php | C9DB366B19865CA8F64013456CA3FBCD55D8A9A6B252AF61C0632C22707AED0A | — | Adds workflow capability when bound; persistence/authorization gates remain. |
| src/Repositories/DatabasePublicationRepository.php | DEE4503BA57D9EE3C1AAACD9754EE7CA159ADF0B9EB1D06C40F2E082B5BB719C | — | Uses plugin_runtime tables/transactions; do not invoke absent approved schema/deployment proof. |
| src/Support/CanonicalPackageContentHasher.php | 1CC4F5A67F126B2C33E14D8EC8AB0C25021E215A8112B1FF01BBD27C31EAC4F9 | — | Required shared hash implementation; 17.4B focused regression passed. |
| src/Providers/PluginRuntimeServiceProvider.php | B98130B5CA50FE3BF7C6FFD0CA862F0594EB52E214216C7F8D5161462E49DE9D | FFEE00A827D69C8CE0BB07C289750F17BA047A8C1E70D201163B2EF212724C86 | Replace only if separately approved; adds lazy publication bindings, keeps trust unavailable. Provider-resolution test is pending. |
| src/Installation/DataOnlyPluginInstaller.php | 8C2668BFE1D038FE337954C608491B426743487BF62A006EE51ED81803310D6E | 3C599E146C8524EBD5BD7BE77BF789A982067562FCE0755674477D36E77FE21F | Replace only if separately approved; shared hash/recovery behavior supported by 17.4B tests for constrained trees. |

### Group 2 — Existing production files that must remain unchanged

| Relative path / set | Current evidence | Required action / risk |
|---|---|---|
| src/Bootstrap/PluginProviderMetadataGuard.php | Workspace and installed both 240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982 | Preserve exact hash; P-04 protection. |
| routes/api.php | Workspace and installed both 950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039 | Preserve exact hash; no new routes. |
| database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php | C111857FF97423554EE17E550A1FC6C271F1374F2A8F9CF9F62605C9CE6E506D | Preserve; existing Runtime schema/tables untouched. |
| Existing catalog, discovery/validation, activation snapshot and Runtime security files in the 72 identical paths | 72 shared file hashes currently match; full comparison is recorded in the 4A report | Preserve all hashes; no activation/security changes. |
| Package composer.json | Both sides 6F07AD992944A33C4BD092EA91B573EC50F0EDE54E333A8425A5DFAF3B108FB8 | Preserve autoload/package metadata. |

### Group 3 — Tests and non-production files (exclude from production package)

| Relative path | W SHA-256 | I SHA-256 | Reason / risk |
|---|---|---|---|
| tests/bootstrap.php | 18833A254791A5AF2C7C39E9B5D735FC6F712484149EEDE4D5FED677F8D7CB5F | 5F5EC48EB0427518C56E304257CA666D55A952EC319B43428AFDFB74B228E80B | Differs; includes test source-loader behavior. |
| tests/Feature/DatabasePublicationRepositoryTest.php | 9168EE979F363D6962A02ABA650FF7646C06E6011327F96C95DF0FEFB9F6A4B0 | — | Test-only database fixtures. |
| tests/Feature/PublicationAuditRetentionTest.php | E0E38B4AAC68C9A8D764ADB64C946B5B5AE163D2B03E1A3496DA4F91439B8DD5 | — | Test-only. |
| tests/Fixtures/PluginPublicationTestSchema.php | 278F5238668B0DF9065A97B98300C0757987273D85284539E1FA7F4412AE18F0 | — | Test-only schema fixture. |
| tests/Fixtures/PublicationPackageFixture.php | 5460F15307E5CB8D34270E2F334C5ED8F68C9514EE8BF13BD178147821FDDE9D | — | Test-only controlled fixture. |
| tests/Unit/CanonicalPackageContentHasherTest.php | 13CA0EBF3F86E43CB54FE0E95AECDF85DBA6217B16BB5FE6EC93D65F66B7E7EB | — | Test-only. |
| tests/Unit/PublicationContractsTest.php | F4E3944F69F165F32F984952E4866011BA51A225288324338E31292B1C71F526 | — | Test-only. |
| tests/Unit/PublicationMigrationSourceTest.php | 65678E0D59971601BD17ED89491FDC5BA2FC0595C2ACA2E9092DEE8DC6BB34F7 | — | Test-only static source check, not a production dependency. |
| phpunit.xml | Shared path | Shared path | Test configuration, not a production dependency. |
| .phpunit.result.cache | W 5B228108E3F90332A2C940600E86165A7C4EADB7032E0DCA268C4DDF69F011C3; I B2888A637F98B2DBB1670726CDBBF1F9D1275A1A6E84A5177907DBDC9BF246A5 | Different | Generated cache; Composer finder retains dotfiles unless excluded. |
\n
### Group 4 — Excluded files

- Publication migration listed above.
- Tests, fixtures, PHPUnit configuration/cache, docs and environment-specific files from production distribution.
- Unrelated Runtime files not explicitly required by an approved production manifest.
- All unrelated package/Vendor files.

Under the current mirror design, Group 3 and the migration are not actually excluded. This is why the full reinstall is blocked.

## 6. Provider acceptance test design

For a future separately authorized review, the minimum DB-free provider test should:

1. Build a fresh temporary Laravel Application/container with a test-only plugin_runtime configuration but never request a connection; register Audit Logs and Runtime providers in both orders; do not run migrations or invoke provider boot paths that load them.
2. Resolve PublisherTrustStore and assert UnavailablePublisherTrustStore.
3. Resolve CanonicalPackageContentHasher, PublicationAuthorizer, PublicationAuditRecorder, PublicationRepository, PublicationPackageFactsFactory, PublicationWorkflowService, PublicationEligibilityService, and DataOnlyPluginInstaller; assert expected concrete types and singleton behavior.
4. Assert the installer receives the registered hasher (constructor spy or narrow reflection) without invoking install().
5. Assert ConnectionAwareAuditLogger resolves to DatabaseAuditLogger without calling logging or opening a connection.
6. Assert Runtime route registration stays limited to the existing route file and no plugin-defined provider is loaded or executed.
7. Compare Provider Guard hash to the fixed digest.

Ordering concern: publication recorder resolution depends on the Audit Logs contract being registered. Lazy binding means Runtime registration itself should not require it, but both provider registration orders must be tested. This test would not prove OD-06 physical schema or same-PDO deployment behavior. No test was created or run under 17.4C.

## 7. Preservation and verification plan for future separately authorized synchronization

No operation in this plan is authorized now. If later separately authorized, record these before/after:

- Root composer.json and composer.lock hashes; current baseline values are in section 3 and both files are pre-existing modified files.
- Workspace/installed Provider Guard hash (fixed digest above).
- Existing Runtime migration hash, publication migration absence, and routes/api.php hashes.
- Package identity/version; recursive target package path/hash inventory including hidden files.
- Recursive unrelated vendor package hashes and vendor/composer generated-file hashes.
- Full Git/worktree status including tracked, untracked, ignored, staged and temporary files.
- Required production class presence/hashes; explicit absence of migration, tests, fixtures, cache and unapproved docs.
- Installed package metadata and generated autoload maps.
- Pre-inspected DB-free test outcomes; do not connect to DB, load migration, or execute plugin code.
- If a before/after condition fails, stop and use only an explicitly approved rollback. Do not broad-update Composer or manually copy Vendor files.

The target is removed before mirror installation; a separately authorized verified backup/recovery plan is necessary. None was created here.

## 8. Security boundaries

P-04 remains NO-GO; P-05/P-06 remain pending; P-07 remains only its exact Oracle MySQL 8.4.13 matrix. The Provider Guard is unchanged. Publisher trust remains unavailable by default. Plugin activation and execution remain disabled. OD-06 deployment same-schema/same-PDO evidence remains pending. No database, migration, Composer, Vendor, API, UI, RBAC, or security-gate work is authorized by this preflight.

## 9. Risks and blockers

1. **BLOCKED:** full path mirror copies the explicitly excluded migration; no approved exclusion exists.
2. **WARNING:** package target removal precedes mirror copy; interruption may leave package absent or partial.
3. **WARNING:** Composer autoload metadata is regenerated globally unless --no-autoloader is provided; verify all Composer-generated files and unrelated package contents after any future approved operation.
4. **PARTIALLY VERIFIED:** historical root Composer hashes and unrelated package source were unchanged after earlier targeted reinstalls, but future exact deltas require comparison.
5. **NOT VERIFIED:** provider boot/resolution regression test has not been created/run.
6. **NOT VERIFIED / BLOCKED:** OD-06 deployment-level same-schema/same-PDO proof remains pending.

## 10. Recommended synchronization outcome

**BLOCKED — PACKAGE DISTRIBUTION DESIGN MUST BE REVIEWED.**

A full package reinstall is unsafe for this scope because it distributes the migration and non-production files. Production-files-only manual Vendor copying has no approved mechanism and is expressly prohibited. Do not sync.

## 11. Exact next owner decision

Authorize a separate package-distribution design review to define and verify an approved way to exclude the publication migration and non-production files from the production Runtime package, without executing the migration, editing protected Composer files, or manually changing Vendor. Until that design is approved and demonstrated, do not authorize synchronization.

If migration distribution is instead intended, that requires an explicit separate owner decision changing the exclusion requirement; it still would not authorize migration discovery, database access, or migration execution.

## 12. Final safety record

| Action | Result |
|---|---|
| Composer executed | NO |
| Vendor modified/copied/deleted/synchronized | NO |
| Database connected | NO |
| Migration loaded or executed | NO |
| Migration synchronized | NO |
| Product code changed | NO |
| Tests created or modified | NO |
| Tests run | NO; 17.4B results were reviewed only |
| Existing worktree changes preserved | YES |
| Unrelated package files modified | NO |
| Git staging or commit | NO |

Only this report was created. Extensive existing tracked/untracked work, including modified root Composer files, was preserved.



