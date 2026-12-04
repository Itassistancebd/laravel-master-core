# Stage 17 — Implementation Batch 2J: Trust-Store Governance and Security Acceptance

**Verdict: PARTIAL.** The read-only trust interface, fail-closed default, and signature verification boundary from Batch 2I remain intact. This batch documents a governance proposal without inventing a publisher or trust source, adds tests for revoked-publisher and no-auto-activation separation, and prepares a focused Ubuntu symlink test workflow. There is still no owner-approved production trust source; the Linux workflow was not dispatched. Production authenticity and P-04 acceptance are therefore not established.

## 1. Batch 2I findings and default availability diagnosis

The Batch 2I report describes RSA/SHA-256 package signatures binding publisher/key IDs, canonical package identity/version, and validated package files. `PublisherTrustStore` is a read-only lookup contract. `UnavailablePublisherTrustStore` is bound by the Runtime provider and returns an unavailable result through the verifier. There is no file, environment, database, Composer, package-metadata, or hardcoded-key fallback.

The default is **intentionally unconfigured under the adopted architecture**, rather than a missing interface implementation: the approved architecture explicitly does not assume publisher signatures/trust, and the current owner decision register does not approve a trust authority or backing source. The trust governance decision remains unresolved. No trust-store source was selected or contacted. Unsigned packages are marked missing; a signed package with no available trust source is unverifiable/unavailable; neither is trusted or eligible.

## 2. Governance architecture proposal

Created `docs/architecture/phase17-publisher-trust-store-governance.md` as a proposal only. It distinguishes cryptographic signature validity, out-of-band publisher identity verification, owner-authorized publisher/key trust approval, and separate host activation authorization. It proposes an owner-designated Core Security Owner, separate trust administrator and approver, publisher identity evidence and proof of key possession, public-key-only records with fingerprints and scoped key IDs, immediate revocation, compromise response, integrity protection, append-only audit, encrypted/versioned backup and restore, and fail-closed unavailable behavior.

The role names and two-person approval model are recommendations, not established people, credentials, or owner decisions. The proposal explicitly requires separate owner approval of the authority, source, identity evidence, audit policy, backup/recovery, rotation, revocation, incident response, and monitoring before a trust source is implemented. It creates no registration writer and names no publisher or key.

Rotation uses a new key ID and independent approval; a bounded overlap requires explicit approval. The current signature format contains no trusted signing timestamp, so old-key revocation takes immediate effect and old signatures cannot claim a pre-revocation signing time. Publisher revocation blocks every associated key. Compromise response revokes the key or publisher, invalidates cached outcomes, retains evidence, and requires a separately reviewed new key. The tests cover new-key verification, old-key revocation, revoked publisher, compromised publisher, and valid signature without trust.

## 3. Tests and security acceptance

Tests used the existing preserved temporary Composer consumer at `C:\Users\mhamu\AppData\Local\Temp\batch2i-composer-ac247d63f2e74cd8978a988ab80a7bc8`. Only the Runtime path package was reinstalled there from workspace source using `composer reinstall itassistance-bd/laravel-master-core-plugin-runtime --working-dir C:\Users\mhamu\AppData\Local\Temp\batch2i-composer-ac247d63f2e74cd8978a988ab80a7bc8 --no-interaction --no-scripts --no-plugins`; root Composer files and root vendor were not installed or updated. `PLUGIN_RUNTIME_TEST_AUTOLOAD` pointed the package unit suite at the consumer's real Composer autoloader. PHPUnit used `--do-not-cache-result`.

| Command/scope | Result |
|---|---|
| `$env:PLUGIN_RUNTIME_TEST_AUTOLOAD='C:\Users\mhamu\AppData\Local\Temp\batch2i-composer-ac247d63f2e74cd8978a988ab80a7bc8\vendor\autoload.php'; C:\newserver\xampp2\php\php.exe vendor/bin/phpunit -c packages/core/plugin-runtime/phpunit.xml --do-not-cache-result --display-skipped packages/core/plugin-runtime/tests/Unit/PackageSignatureVerifierTest.php packages/core/plugin-runtime/tests/Unit/ValidatedPluginPackageCatalogTest.php packages/core/plugin-runtime/tests/Unit/PluginManifestValidatorTest.php packages/core/plugin-runtime/tests/Unit/PluginRegistryTest.php packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` | **PASS:** 50 tests, 285 assertions, 2 symlink skips, 0 failures on the final run. |
| `$env:APP_BASE_PATH='C:\newserver\xampp2\htdocs\Laravel Master Core'; C:\newserver\xampp2\php\php.exe vendor/bin/phpunit -c packages/core/plugin-runtime/phpunit.xml --do-not-cache-result --display-skipped packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php` | **PASS:** 9 tests, 70 assertions, 0 skips/failures, using the repository's already-installed Runtime dependency. |
| `$env:PLUGIN_RUNTIME_TEST_AUTOLOAD='C:\Users\mhamu\AppData\Local\Temp\batch2i-composer-ac247d63f2e74cd8978a988ab80a7bc8\vendor\autoload.php'; C:\newserver\xampp2\php\php.exe vendor/bin/phpunit -c packages/core/plugin-runtime/phpunit.xml --do-not-cache-result --filter test_direct_package_discover_bootstrap_fixture_runs_guard_before_command packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` | **PASS on retry:** 1 test, 2 assertions. |

The final unit set covers trusted test keys, unknown publisher/key, malformed and invalid signature, content/manifest/identity/version tampering, unsupported algorithm, invalid/mismatched trust records, unavailable/missing trust, key rotation, revoked key/publisher, compromised publisher, traversal rejection, and inactive status despite trusted-signature evidence. Existing catalog and Provider Guard tests cover data-only discovery, no provider instantiation, and Composer graph isolation. Plugin execution remains disabled.

The first full unit attempt hit a Windows `rename(...packages.php): Access is denied` in the existing subprocess Provider Guard test: 50 tests, 284 assertions, 1 failure, 2 symlink skips. The failing subprocess test passed alone on retry, and the full set then passed with 50 tests and 285 assertions. This transient lock failure is retained here for audit.

The route/bootstrap/Composer feature command boots the repository app. Its PHPUnit XML supplies SQLite `:memory:` settings, but the selected tests are route/bootstrap and isolated Composer tests; no DB-dependent suite, migration, MySQL, XAMPP MariaDB, or production database was invoked. No database credentials or external DB connection was configured. This does not claim Runtime repository or database test coverage.

## 4. Symlink security acceptance and CI

The two Windows skips remain: resource symlink escape in `PluginManifestValidatorTest` and provider package-cache symlink rejection in `PluginProviderMetadataGuardTest`. Existing path/traversal validation remains unchanged; the Batch 2I canonical signing path traversal test and manifest relative-path rules provide platform-independent canonical/traversal checks.

The repository already uses `ubuntu-24.04` runners, but the existing Linux workflows are manually dispatched MySQL qualification jobs and are not an appropriate no-database symlink check. Added `.github/workflows/plugin-runtime-symlink-security.yml`, scoped to pull requests/pushes affecting Composer inputs, Plugin Runtime, or that workflow. It installs the locked graph with scripts/plugins disabled and runs only the two symlink boundary tests. `PLUGIN_RUNTIME_REQUIRE_SYMLINK_TESTS=true` turns inability to create a link into a failure in this Linux job, preventing a skipped test from appearing green. This workflow was not dispatched and has no local Linux execution evidence. Symlink escape protection therefore remains unverified locally and awaits its normal CI trigger.

## 5. Preservation evidence

At Batch 2J start, `git status --porcelain=v1` showed 160 entries: 73 tracked modifications, 87 untracked entries, and 0 staged entries. At report creation it shows 163 entries: 73 tracked modifications, 90 untracked entries, and 0 staged entries. The three additional untracked entries are the governance proposal, focused workflow, and this report; edits under the pre-existing untracked Plugin Runtime tree do not discard or overwrite baseline work. No pre-existing worktree item was removed.

No root Composer or vendor files were edited. Root `composer.json` and `composer.lock` SHA-256 remain the recorded Batch 2I values:

- `composer.json`: `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB`
- `composer.lock`: `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD`
- Workspace and installed Provider Guard match at `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`.
- `bootstrap/cache/packages.php`, `bootstrap/cache/services.php`, and `.phpunit.result.cache` remain unchanged at the hashes recorded in Batch 2I. PHPUnit was always run with `--do-not-cache-result`.

No migration or Runtime schema was changed, no migration was executed, and no external database was accessed. The existing temporary Composer consumer was preserved as explicitly required. No workflow was dispatched, and no unrelated worktree content was deleted or overwritten. Nothing was staged.

## 6. Exact files changed

Created:

- `.github/workflows/plugin-runtime-symlink-security.yml`
- `docs/architecture/phase17-publisher-trust-store-governance.md`
- `project-management/reports/Stage-17-Implementation-Batch-2J-Trust-Store-Governance-and-Security-Acceptance.md`

Changed within the pre-existing untracked Plugin Runtime package tree:

- `packages/core/plugin-runtime/tests/Unit/PackageSignatureVerifierTest.php` — added revoked-publisher and trusted-signature/inactive assertions.
- `packages/core/plugin-runtime/tests/Unit/PluginManifestValidatorTest.php` — Linux-required symlink mode fails if link creation is unavailable; default Windows behavior still skips.
- `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` — same Linux-required symlink behavior for the package cache target test.

No trust verifier, trust interface, production trust binding, root Composer file, vendor source, Runtime migration, table, database configuration, existing workflow, or P-04/P-05/P-06/P-07 decision record was changed.

## 7. Remaining gaps and verdict

- There is no approved trust authority, concrete trust source, or production publisher/key. The default correctly stays unavailable; production publisher trust is not established.
- Governance is a proposal pending owner decisions, not a production policy implementation.
- Linux symlink tests are prepared but not run; this Windows environment skips the two symlink cases.
- Trust administration, audit persistence, backup/recovery, and operational monitoring are not implemented.
- P-04's independent route/cache/execution interlock and other previously reported blockers remain open. P-05/P-06 remain pending.

**Plugin execution remains disabled. P-04 remains NO-GO. This batch does not claim P-04 closure, production trust configuration, or production readiness.**
