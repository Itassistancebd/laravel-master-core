# Part 17.1 — Side-Effect-Verified Focused Test Run

**Date:** 2026-12-02
**Reference audit:** `project-management/reports/Part-17-1-Read-Only-Audit-Report.md` (verdict: PASS WITH LIMITATIONS; audit ran no tests)
**Verdict:** **PASS WITH LIMITATIONS**

All selected Composer-free, database-free, PHPUnit-only tests passed (62 passed, 5 skipped by platform, 0 failures, 0 errors). The run is partial evidence: the digest and eligibility-evidence rejection tests that depend on the Laravel/database verifier were excluded by the safety gate. This is not complete Part 17.1 acceptance.

## 1. Selected tests

Runner: PHPUnit 11.5.57 from the existing `vendor\bin\phpunit`, config `packages/core/plugin-runtime/phpunit.xml`. Every selected class extends `PHPUnit\Framework\TestCase` directly and does not boot the Laravel application.

| # | Test file | Scope | Tests | Coverage |
|---|---|---|---|---|
| 1 | `tests/Unit/Manifest/VersionConstraintTest.php` | Version and constraint grammar, SemVer prerelease | 6 | Valid and invalid constraints, prerelease ordering, unknown Runtime API constraint |
| 2 | `tests/Unit/PluginDependencyResolverTest.php` | Dependency assessment and resolution | 6 | SemVer prerelease order, missing or cyclic dependencies, ambiguous Composer version |
| 3 | `tests/Unit/PluginManifestValidatorTest.php` | Manifest validation, canonical identity, permission-related metadata, fail-closed | 32 | Identity and version binding, duplicate JSON keys, executable metadata rejection, unexpected PHP files not loaded, size and count limits |
| 4 | `tests/Unit/CanonicalPackageContentHasherTest.php` | Content digest | 5 | Deterministic digest, digest changes on content, manifest, or path change, unsafe paths |
| 5 | `tests/Unit/ValidatedPluginPackageCatalogTest.php` | Catalog fail-closed, dependency visibility | 8 | Unavailable store is not an empty catalog, invalid candidates classified, missing host dependency blocked |
| 6 | `tests/Unit/Contributions/DeclarativeContributionValidatorTest.php` | Permission declaration validation | 3 | Permission contributions must reference a declared plugin permission |
| 7 | `tests/Unit/Contributions/PluginContributionCatalogTest.php` | Permission revalidation | 4 | Catalog revalidates permission requirements against the manifest |
| 8 | `tests/Unit/RuntimeLifecycleContractTest.php` (filter `test_request_`) | Lifecycle request identity and digest fail-closed | 3 | Deterministic fingerprint, non-canonical digest rejection, identity bounds |

## 2. Test safety classification

Classification was performed before execution by reading each candidate's imports, `setUp`, `tearDown`, and fixture code.

- **Class A (eligible, executed):** PHPUnit-only, no database, no Composer, no child processes. Filesystem fixtures, where present, are created only under a unique `sys_get_temp_dir()` root (`isolated-plugin-store-*`, `plugin-content-hash-*`, `validated-data-plugin-catalog-*`) and removed in `tearDown` with path assertions. The run set `TEMP` and `TMP` to the approved directory `C:\Users\mhamu\AppData\Local\Temp\opencode`, so all fixtures landed there.
- **Class B (excluded, unsafe or out of scope):** see Section 4.

Process-scoped environment for each run: `TEMP`, `TMP` set to the approved temp directory, and `PLUGIN_RUNTIME_TEST_SOURCE=workspace` so the source under review is the one tested. Nothing was persisted to the machine or repository environment.

## 3. Exact commands executed

PHP interpreter: `C:\newserver\xampp2\php\php.exe` (PHP 8.4.27). The default PHP on PATH is 8.3.35, which the installed vendor platform check rejects (requires `>= 8.4.1`). The 8.4 binary is the existing project interpreter. Only its CLI was used; no configuration was changed.

Common form (`--do-not-cache-result` prevents a `.phpunit.result.cache` write):

```
php vendor\bin\phpunit -c packages\core\plugin-runtime\phpunit.xml --do-not-cache-result <target>
```

1. `... tests\Unit\Manifest\VersionConstraintTest.php` → OK (6 tests, 49 assertions)
2. `... tests\Unit\PluginDependencyResolverTest.php` → OK (6 tests, 27 assertions)
3. `... tests\Unit\PluginManifestValidatorTest.php` → OK, 1 skipped (32 tests, 198 assertions)
4. `... tests\Unit\CanonicalPackageContentHasherTest.php` → OK, 3 skipped (5 tests, 28 assertions)
5. `... tests\Unit\ValidatedPluginPackageCatalogTest.php` → OK, 1 skipped (8 tests, 73 assertions)
6. `... tests\Unit\Contributions\DeclarativeContributionValidatorTest.php` → OK (3 tests, 15 assertions)
7. `... tests\Unit\Contributions\PluginContributionCatalogTest.php` → OK (4 tests, 6 assertions)
8. `... --filter test_request_ tests\Unit\RuntimeLifecycleContractTest.php` → OK (3 tests, 8 assertions)
9. Re-run of targets 4, 3, 5 with `--display-skipped` to name the skips (same results, exit 0).

Exit code of every command: 0.

## 4. Tests excluded and reasons

| Test | Reason |
|---|---|
| `Unit/DatabaseRuntimeLifecycleEligibilityVerifierTest.php` | Extends Laravel `Tests\TestCase`, uses `app('db')`. Database-dependent. This is the primary evidence for eligibility-evidence and release-identity rejection, so those cases are **not** verified here. |
| `Unit/RuntimeCacheConsistencyVerifierTest.php` | Extends `Tests\TestCase` (Laravel boot). Covers cache digest mismatch, not run. |
| `Unit/MetadataOnlyPluginRuntimeBootstrapTest.php` | Extends `Tests\TestCase`. Bootstrap and snapshot behavior, not run. |
| `Unit/PublicationContractsTest.php` | Uses `PublicationPackageFixture`, which reads the XAMPP `apache/conf/openssl.cnf` through `OPENSSL_CONF` and generates signing material. Excluded as an external configuration read and trust-material fixture. |
| `Unit/PackageSignatureVerifierTest.php` | Same OpenSSL configuration dependency; trust and signature verification is outside Part 17.1 scope. |
| `Unit/Installation/DataOnlyPluginInstallerTest.php` | Spawns child PHP processes, writes installed-inventory and store fixtures, and exercises the installer. Install is not in scope. |
| `Unit/Bootstrap/PluginProviderMetadataGuardTest.php` | Spawns child `artisan package:discover` processes and writes a bootstrap cache. Unsafe under the execution gate. |
| `Feature/*` (including `PluginCatalogApiTest`) | HTTP and database-backed. |
| `tests/Integration/*` | Opt-in MySQL suites; never run here. |
| Other `RuntimeLifecycleContractTest` methods | Lifecycle state-machine tests belonging to Part 17.2, not 17.1. |

## 5. Results

| Metric | Value |
|---|---|
| Tests run | 67 |
| Passed | 62 |
| Skipped (platform) | 5 |
| Failures | 0 |
| Errors | 0 |
| Assertions | 404 |

Skipped tests and reasons (environment, not test defects):

1. `CanonicalPackageContentHasherTest::test_symlinks_are_rejected_without_following_them`: this filesystem does not permit creating a symlink.
2. `CanonicalPackageContentHasherTest::test_unsafe_relative_paths_are_rejected`: Windows does not permit this unsafe filename fixture.
3. `CanonicalPackageContentHasherTest::test_non_regular_objects_are_rejected_when_the_platform_can_create_them`: this platform does not expose POSIX FIFO creation.
4. `PluginManifestValidatorTest::test_symlinked_package_resource_is_rejected_when_supported`: this filesystem does not permit creating a resource symlink.
5. `ValidatedPluginPackageCatalogTest::test_package_symlink_is_rejected_without_hiding_an_unrelated_valid_package_when_supported`: this Windows filesystem does not permit creating a symlink.

The symlink-escape protections are therefore **not** exercised on this host. The `PLUGIN_RUNTIME_REQUIRE_SYMLINK_TESTS=true` mode was not set, so the skips are not promoted to failures.

## 6. Temporary artifacts and cleanup

- Approved temp directory `C:\Users\mhamu\AppData\Local\Temp\opencode`: 0 entries before the run, 0 entries after. Test fixtures created and removed their own roots; no residual fixture was found.
- No pre-existing file or directory was deleted, modified, or read for mutation.
- `.phpunit.result.cache` at the repository root predates this run (last written 03:13 today, gitignored). `--do-not-cache-result` prevented any write to it.

## 7. Boundary confirmation

- **Database:** no connection to MariaDB, MySQL, or SQLite. No migration, DDL, or DML. The MySQL integration suites were not run. Excluded tests that would use the Laravel database were not run.
- **Composer:** no Composer command. Vendor autoloader was loaded read-only by PHPUnit.
- **Vendor:** not modified.
- **Git:** no add, commit, push, merge, rebase, reset, checkout, or stash. No Git mutation.
- **Production code and existing tests:** not modified.
- **Trust Set, signing keys, release pointers, deployment:** not touched. Plugin activation, installation, and execution: not performed.
- **Environment:** only process-scoped `TEMP`, `TMP`, and `PLUGIN_RUNTIME_TEST_SOURCE`. Nothing persisted.

## 8. Git status

- Before this run: 291 entries (86 unstaged modified, 205 untracked, 0 staged).
- After this run and before this report was written: 291 entries (same counts).
- After this report: 292 entries (206 untracked), the one addition being this authorized report.

## 9. Updated evidence assessment

- **Demonstrated by fresh execution:** manifest validation, canonical identity, bounded version grammar, SemVer prerelease ordering, dependency assessment and resolution, permission contribution validation, content-digest determinism and change detection, catalog fail-closed behavior, and lifecycle request identity and digest validation.
- **Not demonstrated:** database-backed eligibility evidence and release-identity rejection (`DatabaseRuntimeLifecycleEligibilityVerifierTest`), cache digest mismatch (`RuntimeCacheConsistencyVerifierTest`), bootstrap and snapshot fail-closed behavior, symlink-escape protections on this host, and the trust and installer chain.
- The audit's medium-severity evidence risk ("no test rerun") is reduced for the selected source contracts only.
- Installed-package parity is not established. During a separate SQLite check without workspace mode, the installed `vendor\itassistance-bd\laravel-master-core-plugin-runtime` copy diverged from workspace source (10 of 12 `DatabaseRuntimeLifecycleWriterTest` cases failed against it; all 12 pass in workspace mode). The installed copy must not be treated as current source evidence until it is independently reconciled.

## 10. Preserved status

- Part 17.0: bounded PASS (unchanged).
- Part 17.1: PASS WITH LIMITATIONS (this run adds focused test evidence; it is not complete acceptance).
- Part 17.2: PAUSED.
- Part 17.3 trusted-cache acceptance: OPEN.
- P-04: NO-GO.
- Plugin activation: DISABLED.
- Plugin execution: DISABLED.

This run does not authorize Part 17.2 implementation, physical database acceptance, plugin activation, or execution.
