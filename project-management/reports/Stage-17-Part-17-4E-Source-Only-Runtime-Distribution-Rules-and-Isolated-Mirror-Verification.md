# Part 17.4E — Source-only Runtime Distribution Rules and Isolated Mirror Verification

**Date:** 2026-11-28  
**Scope:** Package-local distribution rules and Composer mirror fixture only.  
**Final verdict:** **PASS — APPROVED DISTRIBUTION BOUNDARY VERIFIED.** (Finalized by owner decision and reverification in Part 17.4E-R1 below.)

## 1. Executive verdict

The package-local export rules were implemented and verified using Composer against a disposable fixture outside the repository. The mirror retained the representative Runtime package manifest, Provider, Installer, Provider Guard and route with identical hashes. It excluded test files, fixtures, PHPUnit configuration, test cache, development documentation, fixture development scripts, and the Publication Migration path. `symlink:false` was recorded in the fixture lock and the installed fixture package was a copied directory, not a link.

Historical first-run note: the initial 17.4E fixture retained the existing Runtime migration path and was marked PARTIAL while that boundary awaited an owner decision. Part 17.4E-R1 explicitly approved that migration for inclusion and required only the Publication Migration to be excluded. The fresh R1 fixture below verifies the resolved boundary; the historical partial result is superseded.

No project Composer command was run. No real Vendor file, Composer manifest, source code, migration, database, or test was modified or accessed for execution. The fixture is retained at the reported temporary path for inspection.

## 2. Preflight findings

| Item | Before implementation | Status |
|---|---|---|
| Repository root | C:\newserver\xampp2\htdocs\Laravel Master Core | VERIFIED |
| Workspace Runtime files | 107 | VERIFIED by fresh recursive enumeration |
| Installed Runtime files | 76 | VERIFIED by fresh recursive enumeration |
| Existing package-local .gitattributes | Absent | VERIFIED |
| Root path repository | packages/core/plugin-runtime, symlink:false, package version 0.1.0 | VERIFIED from composer.json lines 182–188 |
| Package identity | itassistance-bd/laravel-master-core-plugin-runtime | VERIFIED |
| Existing worktree status entries | 415 before this task's new .gitattributes | VERIFIED by read-only git status |
| Target report existed | No | VERIFIED before report creation |

The current inventory matches the 17.4D counts. Workspace source has 70 src files, 29 tests, two PHPUnit configurations, two migrations, one package manifest, one route file, one documentation file and one generated cache: 107 files total. The new package-local .gitattributes adds one file.

Current root composer.json SHA-256 before and after: `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB`.  
Current root composer.lock SHA-256 before and after: `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD`.  
Runtime package composer.json before and after: `6F07AD992944A33C4BD092EA91B573EC50F0EDE54E333A8425A5DFAF3B108FB8`.

No PHP source, route, Composer manifest, migration source, or database architecture change was made.

## 3. File classification and rules

### Production files retained

- All 70 files under src/ (Core Runtime classes), including Provider Guard, catalog/discovery, Runtime services, publication classes, Provider and Installer.
- composer.json, package identity and autoload metadata.
- routes/api.php.
- The existing Runtime migration 2026_11_23_000000_create_master_core_plugin_runtime_tables.php, unchanged. It preserves the existing ten-table schema source and remains available to the package consumer.

The production class files are reachable through the package's PSR-4 src/ mapping. Package autoload-dev for tests is not included as dependency autoload in production. Laravel package discovery may register the Core Runtime provider named by package extra metadata; it does not itself load test files or migration files. Runtime provider source continues to load its route file and does not call loadMigrationsFrom.

### Excluded development and publication files

- tests/ (includes tests, fixtures and test bootstrap/helper files).
- scripts/ directory (no scripts directory exists in the current real Runtime package; the mirror fixture includes a development-only sentinel to prove this category is filtered).
- phpunit.xml and phpunit.mysql.xml.
- .phpunit.result.cache.
- PLUGIN_PACKAGES.md package documentation.
- Only database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php.

No other development scripts, temporary artifacts or resources exist in the current package inventory. The rules do not exclude src/, routes/, package composer.json, or the existing Runtime migration.

### .gitattributes contents

```text
# Production Runtime mirror exclusions; keep these paths out of Composer distribution.
/tests/ export-ignore
/scripts/ export-ignore
/phpunit.xml export-ignore
/phpunit.mysql.xml export-ignore
/.phpunit.result.cache export-ignore
/PLUGIN_PACKAGES.md export-ignore
/database/migrations/2026_11_28_000000_create_master_core_plugin_publication_tables.php export-ignore
```

The rules are anchored to the package root. The scripts exclusion is safe for the current inventory because there is no Runtime scripts/ directory; scripts placed there are classified as development-only. If a future production script is introduced, its placement and distribution rule must be reviewed rather than assuming it will be shipped.

The existing migration source hashes remain unchanged:

- Runtime schema migration: `C111857FF97423554EE17E550A1FC6C271F1374F2A8F9CF9F62605C9CE6E506D`.
- Publication Migration: `54348403AEDF4C833CDDC813AB2762F71DB3A06FA76D019164602892E5AE44E5`.

The package-wide migration directory was not excluded. The Publication Migration has an exact file rule so the existing Runtime migration remains distributable. No migration source was copied into the fixture; the fixture used inert placeholder files only, which were never loaded or executed.

## 4. Isolated Composer fixture

### Fixture identity and location

- Fixture root: `C:\Users\mhamu\AppData\Local\Temp\LMC-Stage17-4E-3045e307ccdd4542af66423047a933e6`
- Fixture package source: `C:\Users\mhamu\AppData\Local\Temp\LMC-Stage17-4E-3045e307ccdd4542af66423047a933e6\source\packages\core\plugin-runtime`
- Fixture project: `C:\Users\mhamu\AppData\Local\Temp\LMC-Stage17-4E-3045e307ccdd4542af66423047a933e6\project`
- Mirror destination: `C:\Users\mhamu\AppData\Local\Temp\LMC-Stage17-4E-3045e307ccdd4542af66423047a933e6\project\vendor\itassistance-bd\laravel-master-core-plugin-runtime`

The fixture used a minimal package manifest with the real package name, version 0.1.0, production PSR-4 mapping and Laravel provider metadata. It included byte-identical copies of the actual .gitattributes, Provider, Installer, Provider Guard and routes/api.php. Test/tooling/docs/script sentinels and inert migration-path placeholders represented excluded content. The fixture source and destination were wholly outside the repository and real Vendor tree.

The Composer home and cache were isolated under the fixture root, and `COMPOSER_DISABLE_NETWORK=1` was set. No real project package was a Composer target.

### Composer commands and results

The first isolated `composer install` attempt failed before package installation because Windows PowerShell wrote a UTF-8 BOM into the temporary fixture composer.json. This was a fixture-only harness error. The two temporary fixture manifests were rewritten as UTF-8 without BOM, then the isolated install succeeded:

```powershell
C:\newserver\xampp2\php\php.exe -d extension=zip C:\ProgramData\ComposerSetup\bin\composer.phar install --no-scripts --no-plugins --no-interaction --no-progress
```

Output: lock operation 1 install / 0 updates / 0 removals; installed only the local path fixture; mirrored from ../source/packages/core/plugin-runtime; exit 0. No network access was enabled.

After adding the scripts exclusion, the fixture source received the current .gitattributes and the exact target package was reinstalled inside the fixture only:

```powershell
C:\newserver\xampp2\php\php.exe -d extension=zip C:\ProgramData\ComposerSetup\bin\composer.phar reinstall itassistance-bd/laravel-master-core-plugin-runtime --no-scripts --no-plugins --no-interaction --no-progress
```

Output: removed and installed only itassistance-bd/laravel-master-core-plugin-runtime (0.1.0), “Mirroring from ../source/packages/core/plugin-runtime”; exit 0. No scripts/plugins ran.

An initial fixture verification flagged scripts/dev-only.ps1 as not excluded. The package-local /scripts/ rule was added, and the final isolated reinstall and verification passed that exclusion. This was a fixture/rule iteration, not a product source defect.

## 5. Mirror verification results

| Requirement | Result | Evidence |
|---|---|---|
| Package identity | PASS | Installed fixture metadata: itassistance-bd/laravel-master-core-plugin-runtime@0.1.0. |
| symlink:false | PASS | Fixture composer.lock transport option is false; destination is not a reparse point. |
| Package manifest included | PASS | Fixture composer.json SHA-256 source/mirror both `B31B2B97F6B6B523A3EF82231CE9F8106124356D624C6D1FCDD04D80C6F50149`. |
| .gitattributes included | PASS | Fixture mirror hash equals source: `B2F3B9BB63AC9969BF7118C41F8B1F985A9C3F325BF3321B43D93754255E8FFF`. |
| Provider included | PASS | Source/mirror `B98130B5CA50FE3BF7C6FFD0CA862F0594EB52E214216C7F8D5161462E49DE9D`. |
| Installer included | PASS | Source/mirror `8C2668BFE1D038FE337954C608491B426743487BF62A006EE51ED81803310D6E`. |
| Provider Guard included and unchanged | PASS | Source/mirror `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`. |
| Runtime routes included | PASS | Source/mirror `950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039`. |
| Tests, fixtures and test bootstrap excluded | PASS | tests/ absent from mirror. |
| PHPUnit config and generated test cache excluded | PASS | phpunit.xml, phpunit.mysql.xml and .phpunit.result.cache absent. |
| Development docs and script sentinel excluded | PASS | PLUGIN_PACKAGES.md and scripts/ absent. |
| Publication Migration path excluded | PASS | publication migration sentinel absent; exact path rule matched. |
| Migration boundary (final R1 decision) | PASS | Existing Runtime migration is included; Publication Migration is excluded, as explicitly authorized. |

Fixture mirror contained seven files: package composer.json, .gitattributes, the four production PHP/route files, and the existing Runtime migration placeholder. The publication migration placeholder was absent. No actual migration source was copied into fixture source or destination.

## 6. Preservation evidence

Before fixture Composer activity, a read-only SHA-256 baseline was captured for all **11,044 files** under real Vendor. After both fixture Composer operations, all 11,044 file paths and hashes matched: no additions, removals or content changes. This includes the real installed Runtime package, unrelated Vendor packages and generated vendor/composer metadata.

Protected before/after SHA-256 checks matched:

| Protected item | Before/after result |
|---|---|
| Root composer.json | `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB` — unchanged |
| Root composer.lock | `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD` — unchanged |
| Runtime package composer.json | `6F07AD992944A33C4BD092EA91B573EC50F0EDE54E333A8425A5DFAF3B108FB8` — unchanged |
| Workspace Provider Guard | `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982` — unchanged |
| Installed Provider Guard | `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982` — unchanged |
| Existing Runtime migration | `C111857FF97423554EE17E550A1FC6C271F1374F2A8F9CF9F62605C9CE6E506D` — unchanged |
| Publication Migration source | `54348403AEDF4C833CDDC813AB2762F71DB3A06FA76D019164602892E5AE44E5` — unchanged |

The preflight recorded 415 Git status entries; after the single new .gitattributes file and before this report, status showed 416. After this report was created, status showed 417, accounting for the two authorized new repository files. No Git write operation was run. The temporary fixture is outside the repository and remains at the exact path above. Nothing was cleaned or deleted.

## 7. Limitations and unresolved risks

1. The broad no-migration-file acceptance criterion conflicts with retaining the existing Runtime schema migration in the Runtime package. The current rule excludes only the Publication Migration as authorized and preserves the earlier Runtime migration. Do not broaden exclusions without owner authorization and compatibility review.
2. The fixture uses a minimal representative package tree, not all 70 Runtime source files. It validates Composer's real mirror filter behavior, path identity, selected production byte integrity and excluded path behavior, not whole-package synchronization.
3. The actual installed Composer version/source at C:/ProgramData/ComposerSetup/bin/composer.phar was used against the fixture only. No real installed-package sync was performed.
4. The separate versioned Publication Migration artifact is not created. Its channel, provenance, authorization and deployment procedure remain future work.
5. OD-06 deployment same-schema/same-PDO proof remains pending. No database was accessed.
6. P-04 remains NO-GO; P-05/P-06 remain pending; P-07 retains only its exact accepted matrix. Plugin activation and execution remain disabled.
7. No full Runtime tests or database-backed tests were run or changed.

## 8. Future migration artifact — design only

A future artifact must have an immutable version identity, a manifest with the exact migration source SHA-256, approved Runtime compatibility range, and the two OD-05 table names. It must be delivered through an owner-approved controlled channel, require explicit operator authorization, and not be a Runtime Composer dependency or Laravel auto-discovered migration provider.

Before any migration execution, require exact target/schema baseline, Oracle MySQL 8.4.13 qualification under the approved P-07 matrix, backup integrity and restore rehearsal, OD-06 same physical schema/same-PDO proof, maintenance window and operator confirmation. Record migration execution evidence. Follow OD-09 empty-only rollback and forward-only recovery after durable evidence exists. None of those actions is authorized here.

## 9. Exact next phase requiring owner decision

Part 17.4E did not meet its literal “No migration file is copied” acceptance condition because the existing Runtime migration remains distributable. Before Part 17.4F, obtain an owner decision on whether the existing Runtime schema migration may remain in the Runtime mirror while only the Publication Migration is excluded, or whether all Runtime migrations must be moved to separately controlled artifacts. Do not remove the existing migration from the Runtime distribution absent that decision.

If the owner accepts the existing Runtime migration as an exception and confirms the Publication Migration exclusion is the intended requirement, the next phase may be Part 17.4F — Controlled Runtime Package Synchronization Preflight and Owner Authorization. Do not execute it automatically.

## 10. Final safety record

| Action | Result |
|---|---|
| Package-local .gitattributes created | YES; SHA-256 B2F3B9BB63AC9969BF7118C41F8B1F985A9C3F325BF3321B43D93754255E8FFF; exact seven rules listed above |
| Isolated Composer install/reinstall | YES; fixture only, no scripts/plugins, network disabled |
| Real project Composer operation | NO |
| Real Runtime Vendor package changed | NO; whole Vendor inventory 11,044/11,044 unchanged |
| Unrelated Vendor packages changed | NO; whole Vendor inventory unchanged |
| Root/package Composer manifests changed | NO |
| Migration source moved, loaded, copied or executed | NO |
| Database connected or modified | NO |
| Product PHP/routes/guard/security gates changed | NO |
| Tests created or modified | NO |
| Git staged/committed/pushed/cleaned | NO |
| Existing worktree changes preserved | YES |
| Fixture cleanup performed | NO; retained for review at the recorded isolated temp path |
| Report created | YES; this report plus the authorized package-local .gitattributes file |




## 11. Part 17.4E-R1 — Owner decision and fresh reverification

### Owner-approved boundary

The owner explicitly decided: existing Runtime schema migrations remain in the Runtime package distribution; only the Publication Migration is excluded. That decision supersedes the ambiguity recorded after the initial Part 17.4E fixture. The package-local .gitattributes already implemented the exact boundary; no rule change was required in R1.

### Fresh preflight

- Current package identity: itassistance-bd/laravel-master-core-plugin-runtime.
- Workspace package files: 108 (107 prior files plus the approved .gitattributes); installed package files: 76. No synchronization was attempted.
- Current .gitattributes SHA-256: B2F3B9BB63AC9969BF7118C41F8B1F985A9C3F325BF3321B43D93754255E8FFF.
- Runtime migration source SHA-256: C111857FF97423554EE17E550A1FC6C271F1374F2A8F9CF9F62605C9CE6E506D.
- Publication Migration source SHA-256: 54348403AEDF4C833CDDC813AB2762F71DB3A06FA76D019164602892E5AE44E5.
- Root composer.json SHA-256: 127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB.
- Root composer.lock SHA-256: 0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD.
- Runtime package composer.json SHA-256: 6F07AD992944A33C4BD092EA91B573EC50F0EDE54E333A8425A5DFAF3B108FB8.
- Provider Guard SHA-256 in workspace and real installed package: 240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982.
- Git status count before R1 run: 417; no status change was expected or observed from the temporary fixture operation.

### Fresh isolated fixture

Fixture root: C:\Users\mhamu\AppData\Local\Temp\LMC-Stage17-4E-R1-81dd22090cbf40aab949df9f1c6e43b5  
Fixture package source: C:\Users\mhamu\AppData\Local\Temp\LMC-Stage17-4E-R1-81dd22090cbf40aab949df9f1c6e43b5\source\packages\core\plugin-runtime  
Fixture project: C:\Users\mhamu\AppData\Local\Temp\LMC-Stage17-4E-R1-81dd22090cbf40aab949df9f1c6e43b5\project  
Mirror destination: C:\Users\mhamu\AppData\Local\Temp\LMC-Stage17-4E-R1-81dd22090cbf40aab949df9f1c6e43b5\project\vendor\itassistance-bd\laravel-master-core-plugin-runtime

The fixture used the current package-local .gitattributes and representative byte-identical production Provider, Installer, Provider Guard and routes. It included inert path sentinels for the existing Runtime migration and Publication Migration, plus test, fixture, bootstrap, PHPUnit config/cache, documentation and dev-script sentinels. Migration sentinels are plain fixture markers; neither migration source was copied into the fixture, loaded or executed.

Composer home/cache were isolated under the fixture root, and COMPOSER_DISABLE_NETWORK=1. Exact command:

```powershell
C:\newserver\xampp2\php\php.exe -d extension=zip C:\ProgramData\ComposerSetup\bin\composer.phar install --no-scripts --no-plugins --no-interaction --no-progress
```

Composer installed one local path package, itassistance-bd/laravel-master-core-plugin-runtime (0.1.0), with zero updates/removals, reported “Mirroring from ../source/packages/core/plugin-runtime”, generated fixture autoload files and exited 0. No project directory was the Composer working directory or target.

### R1 acceptance matrix

| Requirement | Result | Evidence |
|---|---|---|
| Production PHP/source, Provider, Installer, Guard and routes included | PASS | All present; source/mirror SHA-256 identical. Provider B98130B5CA50FE3BF7C6FFD0CA862F0594EB52E214216C7F8D5161462E49DE9D; Installer 8C2668BFE1D038FE337954C608491B426743487BF62A006EE51ED81803310D6E; Guard 240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982; routes 950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039. |
| Package manifest and identity | PASS | Fixture installed identity itassistance-bd/laravel-master-core-plugin-runtime@0.1.0. |
| symlink:false | PASS | Fixture lock transport option false; mirror destination is not a reparse point. |
| Existing Runtime schema migration included | PASS | Inert sentinel at 2026_11_23_000000_create_master_core_plugin_runtime_tables.php present and byte-identical to fixture source. |
| Publication Migration excluded | PASS | Sentinel at 2026_11_28_000000_create_master_core_plugin_publication_tables.php absent. |
| Tests, fixtures, bootstrap, PHPUnit files/cache, docs and dev scripts excluded | PASS | All corresponding paths absent from mirror. |
| Root/package Composer files and protected sources unchanged | PASS | Root composer.json/lock, package composer.json, .gitattributes, both Guard files and both migration source hashes match preflight. |
| Real Vendor and unrelated package files unchanged | PASS | SHA-256 comparison of all 11,044 Vendor files: 11,044 before / 11,044 after; 0 added, removed or changed. |
| Database access/migration execution | PASS | None performed. |

The previous phrase “No migration file is copied” is resolved by this R1 owner decision and acceptance matrix: the existing Runtime migration is explicitly included, while the Publication Migration alone is excluded.

### R1 safety and status

No .gitattributes change was necessary in R1. No root or package Composer manifest changed. No Composer command targeted the real project. No Vendor file changed. No actual migration was copied, loaded or executed; no database was accessed. No PHP/routes/security source changed; no test file was created or modified in the repository. The isolated fixture and its evidence remain in the recorded temporary directory; no cleanup was run. Existing worktree changes were preserved. P-04 remains NO-GO, P-05/P-06 remain pending, P-07 retains its exact approved scope, and plugin activation/execution remain disabled.

**Final Part 17.4E verdict after R1: PASS — APPROVED DISTRIBUTION BOUNDARY VERIFIED.** This authorizes no real package synchronization. The next phase is a separate Part 17.4F authorization request only.
