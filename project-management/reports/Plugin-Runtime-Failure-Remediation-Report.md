# Plugin Runtime Failure Remediation

## Original result

The prior `Plugin Runtime Unit` run reported 306 tests, 1,976 assertions, 21 errors, 4 failures, 7 skipped, and 1 risky test. The four scoped defects were Guard subprocess bootstrap, C4 session SQLite setup, route-security child verification, and Runtime audit authorization.

## Root causes and changes

1. **Guard subprocess bootstrap.** PHPUnit 11 runs the isolated Guard tests from PHP code supplied on standard input. In that child, `SCRIPT_FILENAME` may be empty; reading it caused all 21 `ValueError` errors. The bootstrap now uses only the explicit Guard environment flag. A PHPUnit test-suite event extension sets that flag before the Guard class's isolated children launch and restores its previous value when the class suite finishes. The other tests keep the signed release fixture selected by `PLUGIN_RUNTIME_TEST_RELEASE=1`. The installed Guard remains authoritative in Guard children.
2. **C4 session fixture.** The test asserted `C4_SQLITE_FILE` without creating it. Its setup now creates one unique temporary SQLite file before Laravel application setup and supplies process-scoped SQLite and database-session configuration. Teardown closes the SQLite connection, restores the prior environment, and removes only that exact test-created file.
3. **Route-security children.** The worker required `bootstrap/app.php` without running the release verifier or passing its issued result to the Provider Guard. The fixture now copies the existing standalone verifier; the worker runs it under explicit local development mode, checks the issued development result, and hands that exact result to the Guard before Laravel bootstrap. Production evidence and Guard behavior were not changed.
4. **Runtime audit permission.** At the original acceptance checkpoint, the installed Roles Permissions support classes differed from workspace source and omitted the explicit-assignment-only rule for `view-plugin-runtime-audit`. The test bootstrap temporarily mapped those classes to workspace source. The package parity follow-up below replaced this temporary override with a targeted Composer reinstall and verified the installed implementation.

## Files modified

- `packages/core/plugin-runtime/phpunit.xml` — register the test-only Guard suite extension.
- `packages/core/plugin-runtime/tests/bootstrap.php` — remove empty-path inspection and load the extension. The temporary Roles Permissions workspace class-map override was removed after package parity was restored.
- `packages/core/plugin-runtime/tests/Fixtures/GuardTestProcessExtension.php` — scope the Guard environment flag to the isolated Guard class suite.
- `packages/core/plugin-runtime/tests/Feature/C4StatefulSessionHttpTest.php` — create and dispose of its own SQLite session fixture.
- `packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php` — give its child worker verifier-issued local development evidence.

The already accepted Timeline release fixture changes were left intact. No migration, production Guard, release verifier, or database schema file was changed.

## Static review

PHP syntax passed for all four changed PHP files. The package PHPUnit XML parsed successfully. The test-only extension restores the previous Guard environment value after its class suite. The C4 test deletes only its own unique temporary file. Route workers require the actual verifier and do not construct a result. Existing Guard signature, digest, and fail-closed checks remain untouched.

## Consolidated acceptance

Command, run from `packages/core/plugin-runtime` with `PLUGIN_RUNTIME_TEST_RELEASE=1`:

```powershell
& 'C:\newserver\xampp2\php\php.exe' '..\..\..\vendor\bin\phpunit' --configuration '.\phpunit.xml' --testsuite 'Plugin Runtime Unit' --no-coverage
```

PHPUnit 11.5.57 on PHP 8.4.27 returned exit code 0: **306 tests, 2,339 assertions, 0 errors, 0 failures, 0 risky, 8 skipped**. No warnings or deprecations were reported in the run summary. Duration: 1 minute 57.389 seconds. The eight skips correspond to Composer installation not authorized, Windows unsafe-filename support, POSIX FIFO availability, and filesystem symlink support (five cases).

## Roles Permissions package parity follow-up

The root `composer.json` declares `example/laravel-master-core-roles-permissions` as a local path repository at `packages/core/roles-permissions` with `symlink:false`. The workspace package is the source of truth; Composer installs a copied mirror under `vendor/example/laravel-master-core-roles-permissions`. Before synchronization, the installed package had 67 files versus 68 in workspace, with no installed-only files. Only four shared files differed: `config/roles-permissions.php` and the Support classes `AuthorizationResolver.php`, `PermissionRegistry.php`, and `RoleAssignmentResolver.php`. The workspace-only file was `tests/Unit/AuthorizationResolverTest.php`.

The exact package-specific command was run from the project root with network disabled, scripts and plugins disabled:

```powershell
$env:COMPOSER_DISABLE_NETWORK = '1'
& 'C:\newserver\xampp2\php\php.exe' -d extension=zip 'C:\ProgramData\ComposerSetup\bin\composer.phar' reinstall example/laravel-master-core-roles-permissions --no-interaction --no-progress --no-scripts --no-plugins
```

Composer exited 0 and reported only removal and mirroring of the target package. It emitted PSR-4 warnings for two unrelated `tests/e2e` and root `tests/Unit` files during autoload generation. No broad update was run. Root `composer.json` and `composer.lock` SHA-256 values remained `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB` and `5E2FBEB2F0233A0D2C4E608C227F04C1B24F9150FEAAD7936A906EEBBB87373D`, respectively.

After reinstall, workspace and installed package each had **68 files**, with **zero missing paths and zero byte differences**. Composer autoload reflection resolved all three Support classes to the installed package. PHP syntax passed for all three installed classes and the edited Plugin Runtime test bootstrap. The unconditional workspace class-map overrides in that bootstrap were removed, so the following focused tests exercised the installed classes:

- Roles Permissions `AuthorizationResolverTest`: **9 tests, 29 assertions, PASS**.
- Plugin Runtime `RuntimeAuditAuthorizationBoundaryTest`: **4 tests, 29 assertions, PASS**.

These tests cover explicit runtime-audit assignment, Host Gate denial without that assignment, and Super Admin permission projection. No persistent database was accessed or changed. The prior 306-test Plugin Runtime run was not repeated after package synchronization; its result remains prior evidence. The package parity and focused authorization verdict is **PASS**. Production signing and deployment qualification remain separate gates.
