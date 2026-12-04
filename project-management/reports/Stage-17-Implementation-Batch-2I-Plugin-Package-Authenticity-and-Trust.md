# Stage 17 — Implementation Batch 2I: Plugin Package Authenticity and Trust

**Verdict: PARTIAL.** A data-only RSA/SHA-256 signature verifier and a read-only publisher trust boundary now exist. Cryptographic signatures bind publisher/key identifiers, canonical package identity/version, and package file contents. The application uses an unavailable trust store by default, so no publisher is implicitly trusted and every discovered package remains inactive and ineligible. No production trust source or publisher identity is approved/configured; therefore this does not establish production publisher authenticity, close P-04, or establish readiness.

## 1. Initial architecture findings

- Batch 2H established data-only immutable package directories under `storage/app/master-core-plugin-packages/`, with no plugin PHP loading, activation writer, or publisher authentication. The manifest digest was content identity evidence only.
- The adopted security architecture says package digests do not authenticate publishers and that signatures/publisher trust are not assumed. The owner decision register contains no publisher trust source/key approval. P-04 remains NO-GO; P-05/P-06 remain pending.
- No existing signature verifier, trust-store interface, or publisher key lifecycle implementation was found in Plugin Runtime. The host Composer graph remains separate from isolated plugin package data.
- PHP CLI 8.4.27 and 8.3.35 have OpenSSL available; Sodium is unavailable. The implementation uses the established OpenSSL RSA/SHA-256 verification path. Generated test keys use a temporary OpenSSL config because the system default config path is absent in this Windows environment.

## 2. Signature format and canonicalization

The optional data-only sidecar is `signature.json` at the package-version root. It has exactly these supported fields: `schema_version` (integer `1`), `algorithm` (`rsa-sha256-v1`), `publisher_id`, `key_id`, and base64 `signature`. Duplicate JSON keys, unknown/missing fields, malformed base64, and unsupported algorithms fail closed.

The signed bytes are the UTF-8 domain separator `MASTER-CORE-PLUGIN-SIGNATURE-V1\n` followed by compact JSON (unescaped slashes and Unicode) with fields in this fixed insertion order: algorithm, publisher ID, key ID, package identity, package version, files. Package identity and version come from the canonical package directory, not the sidecar. File entries are sorted by normalized `/` relative path and contain each file's SHA-256 digest. `plugin.json` and all validated data files are included. `signature.json` is excluded to avoid self-reference. This detects changed manifest/content bytes and package identity/version substitution. A plain digest is not treated as publisher proof.

The trust record must match the sidecar publisher/key identifiers and provide a valid RSA public key of at least 2048 bits. RSA/SHA-256 is the only accepted algorithm in v1. Cryptographic signature validity and publisher trust are separate outcomes: an active registered key can produce `signature=valid,publisherTrust=trusted`; a revoked/compromised key can be cryptographically valid and still untrusted. Unknown keys and unavailable stores yield `signature=unverifiable`, never valid. Invalid or unsupported envelopes/signatures yield invalid. Private keys are generated inside test fixtures only; none are in package directories or repository files.

## 3. Trust boundary and lifecycle

`PublisherTrustStore` is a read-only interface resolving `(publisherId, keyId)` to a public-key record. `UnavailablePublisherTrustStore` is the application default and throws on lookup; the verifier converts that into an explicit unavailable/unverifiable result. There is no trust-on-first-use, hardcoded trusted publisher, key, or production trust source. Corrupt/mismatched records fail closed. Revoked and compromised publisher/key statuses remain untrusted. Key rotation is represented by independently addressed key IDs; tests prove a new key ID can verify while a signature under a revoked old key remains untrusted.

No registration, rotation, revocation, compromise-response, or trust-store writer was implemented. Before a real trust source is configured, its separately reviewed design must specify authenticated administration, immutable/audited changes, key rotation overlap and cutoff, revocation/compromise response, backup/recovery, record integrity, and availability behavior. This batch does not configure trust administration.

## 4. Discovery and eligibility

Discovery accepts the data-only signature sidecar while retaining package path, extension, file-size, count, and duplicate-key validation. A descriptor carries separate discovery, manifest, signature-presence, signature-result, publisher-identity, publisher-trust, and future-eligibility fields. Missing, malformed, invalid, unknown, revoked, compromised, or unavailable trust outcomes stay `inactive` and `ineligible`. A trusted valid signature is labeled `trust_verified_pending_other_gates`; it does not activate a package. The runtime does not include, require, evaluate, autoload, or instantiate plugin PHP.

## 5. Tests and verification

The source package was installed with Composer into a unique temporary consumer using a path repository, `symlink=false`, and `--no-scripts --no-plugins`. Composer resolved/installed dependencies in that isolated consumer only; no root Composer command was run. The consumer was used to exercise current workspace source via its real installed package copy and `tests/bootstrap.php`, which still checks the installed Provider Guard against authoritative source. Root `composer.json`, `composer.lock`, root vendor, bootstrap cache, and PHPUnit result cache were not changed by this setup.

| Test command/scope | Result |
|---|---|
| `PLUGIN_RUNTIME_TEST_AUTOLOAD=<isolated consumer>/vendor/autoload.php; C:\newserver\xampp2\php\php.exe vendor/bin/phpunit -c packages/core/plugin-runtime/phpunit.xml --do-not-cache-result --display-skipped packages/core/plugin-runtime/tests/Unit/PackageSignatureVerifierTest.php packages/core/plugin-runtime/tests/Unit/ValidatedPluginPackageCatalogTest.php packages/core/plugin-runtime/tests/Unit/PluginManifestValidatorTest.php packages/core/plugin-runtime/tests/Unit/PluginRegistryTest.php packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` | **PASS:** 49 tests, 274 assertions, 2 skips, 0 failures. Skips are the two Windows symlink-creation tests. |
| `APP_BASE_PATH=<repo>; C:\newserver\xampp2\php\php.exe vendor/bin/phpunit -c packages/core/plugin-runtime/phpunit.xml --do-not-cache-result packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php` | **PASS:** 7 tests, 47 assertions, 0 skips/failures. These route boundary tests used the repository's existing installed Runtime package, not the temporary source package. |
| `APP_BASE_PATH=<repo>; C:\newserver\xampp2\php\php.exe vendor/bin/phpunit -c packages/core/plugin-runtime/phpunit.xml --do-not-cache-result packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php` | **PASS:** 1 test, 8 assertions, 0 skips/failures. |
| `APP_BASE_PATH=<repo>; C:\newserver\xampp2\php\php.exe vendor/bin/phpunit -c packages/core/plugin-runtime/phpunit.xml --do-not-cache-result packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php` | **PASS:** 1 test, 15 assertions, 0 skips/failures. |
| PHP 8.4.27 syntax check of 11 changed PHP source/test files | **PASS:** 11 checked, 0 syntax errors. |
| `git diff --check` | **PASS:** no whitespace errors. It emitted only the existing CRLF normalization warnings for unrelated pre-existing files listed in command output. |

An initial mixed run of package-source tests and Laravel feature tests against the isolated Composer consumer produced 8 feature errors because Laravel inferred that temporary consumer as the application root and then rejected the Provider Guard path. No guard bypass was added. The feature suites were rerun against the actual repository app and installed dependency and passed as listed above. The two symlink-dependent tests remain skipped because Windows could not create symlinks.

## 6. Database, migration, and filesystem limits

No migration was edited or executed. No MySQL, XAMPP MariaDB, production database, or database credentials were used. The selected package unit tests are data/filesystem and signature tests. Existing PHPUnit config sets SQLite `:memory:`; no database-dependent Runtime repository/MySQL integration suite was selected. Application feature tests booted the app and exercised route/bootstrap checks only; no external database was configured. No database migration evidence or database suite pass is claimed.

Windows traversal/canonical path tests remain available and are covered in existing manifest/package validation tests. Symlink escape behavior is not proven locally because this Windows environment rejects link creation. No weaker validation or workflow dispatch was used. A Linux symlink-capable CI run remains outstanding.

## 7. Preservation evidence

At initial inspection, `git status --porcelain=v1` showed 159 entries: 73 tracked modifications, 86 untracked entries, and 0 staged entries. At report creation it shows 160 entries: 73 tracked modifications, 87 untracked entries, and 0 staged entries; the single additional untracked entry is this report. The Plugin Runtime directory was already untracked from Batch 2H. No pre-existing worktree content was removed or overwritten, and nothing was staged.

Root preservation hashes remain equal to the recorded baseline:

- `composer.json`: `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB`
- `composer.lock`: `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD`
- `bootstrap/cache/packages.php`: `2B84E730F5A510AB857DEFAA8A6534022992549D197D1B2B274586D533AFFAA3`
- `bootstrap/cache/services.php`: `22131C97C145D214B4CBFAAE9B7737C11DED1A0F04E51CB72D29783486EF76DA`
- `.phpunit.result.cache`: `D6DEFAA83671EF08AF1431875D4F1A7B5B041951C34D815FA9E6AE77ED777C90`
- Workspace and installed Provider Guard SHA-256 both remain `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982`.

The isolated Composer test consumer resides under the unique `%TEMP%` path `batch2i-composer-ac247d63f2e74cd8978a988ab80a7bc8`; its cleanup command was rejected by the execution policy. It contains only the test consumer and generated Composer dependencies, outside the repository. Temporary package test fixtures, including generated private keys, use test-owned temporary directories and are removed by their fixture teardown.

## 8. Exact repository paths created or changed

Created in this batch:

- `packages/core/plugin-runtime/src/Contracts/PublisherTrustStore.php`
- `packages/core/plugin-runtime/src/Data/PackageAuthenticity.php`
- `packages/core/plugin-runtime/src/Trust/PackageSignatureVerifier.php`
- `packages/core/plugin-runtime/src/Trust/PublisherKeyRecord.php`
- `packages/core/plugin-runtime/src/Trust/UnavailablePublisherTrustStore.php`
- `packages/core/plugin-runtime/tests/Unit/PackageSignatureVerifierTest.php`
- `project-management/reports/Stage-17-Implementation-Batch-2I-Plugin-Package-Authenticity-and-Trust.md`

Changed within the pre-existing untracked Batch 2H Runtime package tree:

- `packages/core/plugin-runtime/PLUGIN_PACKAGES.md`
- `packages/core/plugin-runtime/src/Data/PluginDescriptor.php`
- `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php`
- `packages/core/plugin-runtime/src/Manifest/PluginManifestValidator.php`
- `packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php`
- `packages/core/plugin-runtime/tests/Unit/ValidatedPluginPackageCatalogTest.php`

No root Composer file, generated vendor source, Runtime migration, Runtime table, workflow, or production trust configuration was changed.

## 9. Remaining blockers and next batch

- No owner-approved trust source or production publisher/key exists. All packages therefore remain ineligible.
- Trust administration/audit persistence and key lifecycle writers are intentionally absent.
- Windows symlink escape tests need a Linux-capable run.
- The implementation relies on OpenSSL RSA-SHA-256; supported key provisioning and operational key protection remain for a separately authorized trust-source design.
- P-04's route/cache/execution interlock and unrelated Composer pre-bootstrap/queue-deserialization blockers remain unresolved. No P-04 closure or production readiness is claimed.

Recommended next batch: independently review and approve a trust-store source and its administration/audit/key lifecycle contract, then add integration tests for authenticated trust records and failure/recovery semantics. Keep production trust unconfigured until that decision is recorded. Separately obtain Linux symlink evidence and continue the existing P-04 interlock remediation plan.

**Plugin execution remains disabled. P-04 remains NO-GO.**
