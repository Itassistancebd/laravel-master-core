# Part 17.4B — Provider & Installer Compatibility and Security Review

**Review date:** 2026-11-28  
**Scope:** Read-only source review and narrowly scoped, isolated tests under the Part 17.4B authorization.  
**Package:** `itassistance-bd/laravel-master-core-plugin-runtime`

## Executive verdict

- **Provider:** **SAFE WITH CONDITIONS** as source, but not approved for package synchronization. Existing core bindings and the fail-closed publisher trust default are retained. The added publication service graph is lazy, but its behavior is not yet covered by a provider-level boot/resolution test in the inspected targeted suites; the provider source has not been copied or synchronized.
- **Installer:** **BACKWARD COMPATIBLE for packages created by the inspected prior data-only installer**, with a boundary caveat for pre-existing directories that did not satisfy that installer's accepted package shape. The shared hasher preserves the old digest construction and the targeted regression test confirms the algorithm. The workspace installer continues its existing inactive, data-only lifecycle and recovery behavior.
- **Overall:** **PARTIAL — separate package-specific Composer authorization is still required.** This review grants no synchronization authority. The existing package parity report identified production-source differences; this report evaluates their compatibility and does not resolve package parity or installation acceptance.

## Source identities and differences

| Source | SHA-256 |
|---|---|
| Workspace `src/Providers/PluginRuntimeServiceProvider.php` | `B98130B5CA50FE3BF7C6FFD0CA862F0594EB52E214216C7F8D5161462E49DE9D` |
| Installed `src/Providers/PluginRuntimeServiceProvider.php` | `FFEE00A827D69C8CE0BB07C289750F17BA047A8C1E70D201163B2EF212724C86` |
| Workspace `src/Installation/DataOnlyPluginInstaller.php` | `8C2668BFE1D038FE337954C608491B426743487BF62A006EE51ED81803310D6E` |
| Installed `src/Installation/DataOnlyPluginInstaller.php` | `3C599E146C8524EBD5BD7BE77BF789A982067562FCE0755674477D36E77FE21F` |
| Workspace `src/Bootstrap/PluginProviderMetadataGuard.php` | `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982` |
| Installed `src/Bootstrap/PluginProviderMetadataGuard.php` | `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982` |
| Workspace `src/Support/CanonicalPackageContentHasher.php` | `1CC4F5A67F126B2C33E14D8EC8AB0C25021E215A8112B1FF01BBD27C31EAC4F9` |

The Provider and installer are substantive workspace/installed mismatches, consistent with the earlier [Part 17.4A parity audit](Stage-17-Part-17-4A-Runtime-Package-Parity-Audit.md). The P-04 Provider Guard is byte-identical by SHA-256. No files were synchronized or edited.

## Provider review

Workspace provider source: `packages/core/plugin-runtime/src/Providers/PluginRuntimeServiceProvider.php` (reviewed lines 9–90). It retains the existing catalog, activation snapshot, inventory, and configuration services. `PublisherTrustStore` remains bound to `UnavailablePublisherTrustStore` (line 38), so a production trust source is not introduced. It adds singleton bindings for the canonical hasher, publication authorizer, publication audit recorder, publication repository, package-facts factory, workflow, and eligibility service (lines 46–59), and injects the hasher into the installer (lines 60–75). These registrations use Laravel singleton bindings/closures; the publication repository and database manager are not resolved by the registration statements themselves.

The audit dependency is supported by existing source: `packages/core/audit-logs/src/Providers/AuditLogsServiceProvider.php` registers `ConnectionAwareAuditLogger` to `DatabaseAuditLogger` (register method). This confirms a contract binding exists in workspace source; it does **not** establish provider ordering, successful application boot in every deployment, physical schema visibility, or OD-06 same-PDO deployment acceptance. OD-06 remains pending as required.

The Runtime provider's `boot()` continues to load the existing `routes/api.php` only. The reviewed source does not add publication routes or plugin-defined provider registration. The Runtime publication services act on Core contracts and repository abstractions; no plugin activation or execution is enabled by these provider additions. The default publisher trust remains unavailable/fail-closed. The installed provider does not contain the added publication bindings or hasher injection, so installed acceptance cannot be inferred from workspace tests.

**Condition for any later synchronization decision:** a separate package-specific authorization must explicitly include the provider and its dependency files, and acceptance should include an application-container/provider resolution test with Audit Logs registered, while preserving the unavailable trust binding and P-04 guard. This review does not authorize that operation.

## Canonical content hash and installer compatibility

Workspace hasher: `packages/core/plugin-runtime/src/Support/CanonicalPackageContentHasher.php`.

### Algorithm

For each regular file under a canonical package root, the hasher creates a map from normalized relative path (forward slashes) to that file's lowercase SHA-256 hex digest; it sorts map keys with PHP `ksort`, JSON encodes using `JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR`, then SHA-256 hashes those JSON bytes. `signature.json` is included. This matches the old installer's `treeHash()` construction (`ksort`, same JSON flags, same outer SHA-256) and the targeted equivalence test passes.

| Concern | Observed behavior / compatibility impact |
|---|---|
| Sorting and normalization | Relative paths use `/`; rows are `ksort`ed. This matches the former installer for the same path set and file contents. No additional Unicode or case folding occurs. |
| Path rejection | Empty, dot/dot-dot, overlong segments/paths, slash/backslash/colon/NUL segments, absolute/drive paths, and paths that cannot be safely resolved beneath the canonical root fail closed. This is stricter than relying on the former hash method alone, but normal installer staging already validates a constrained tree. |
| Symlinks and non-regular objects | Rejected; no target is followed. This is consistent with the data-only installer security boundary. |
| Hidden files | Hasher would include a hidden regular file if directly presented. The workspace installer's `copyTree()` rejects dot-prefixed filenames, so its accepted staged packages cannot add hidden files. A manually populated or historically nonconforming installed tree is a caveat. |
| Empty directories | Not represented in the digest. This matches the old file-map algorithm; empty directory presence alone does not change the digest. |
| Errors | Failed enumeration, resolution, path checks, or file hashing throw a bounded validation error; they do not silently omit files. |
| Duplicate paths | A normal filesystem traversal cannot yield duplicate relative paths; the implementation has no separate duplicate-collision detector. Case-only collisions are not representable on the usual Windows filesystem. |
| Unicode and case | Bytes are preserved as returned by the filesystem; no Unicode normalization or case folding is performed. Distinct normalized path byte strings remain distinct hash keys. |

### Backward-compatibility questions

1. **Do hashes match for the same accepted package tree?** Yes. The new hasher preserves the prior per-file digest, path-keyed map, key sorting, JSON flags, and final SHA-256. `test_hash_matches_the_original_installer_algorithm_and_is_deterministic` passed.
2. **Are manifest and signature sidecar files included?** Yes; the test explicitly confirms `signature.json`, and `plugin.json` is part of the enumerated tree. This is the existing whole-tree model.
3. **Does file/path modification change the digest?** Yes; the targeted unit test covers content, manifest, signature, and path changes and passed.
4. **Do accepted prior installer packages have a changed path representation?** No: the old `listFiles()` also produced forward-slash relative paths and sorted the same row keys. The new implementation adds defensive validation.
5. **Can a formerly accepted package now fail hashing?** A package that was created through the inspected constrained install path should meet the new path and object rules. A pre-existing or manually altered tree with unsafe names, links, special objects, or unsupported structures may now fail closed; no live installed inventory was inspected.
6. **Does this require inventory hash migration?** No migration is indicated for hash values of the same file trees, because the digest algorithm is preserved. This is not a claim that every arbitrary on-disk legacy tree remains accepted.
7. **Does the new installer replace an existing version on a mismatch?** No. Same content can reconcile inventory; mismatched content returns duplicate-version conflict; binding mismatch returns an installation failure. Targeted regression tests passed.
8. **Are interrupted publish and activation semantics changed?** Publish recovery remains explicit: a package published before inventory failure reports `RecoveryRequired`; a retry can recover inventory. The package remains inactive (`activated=false`), and the installer does not execute plugin code. The targeted tests cover recovery and confirm inactive state.

### Installation boundaries reviewed

The workspace installer stages and validates data before publishing; validates signature/trust, compatibility and dependencies; hashes both stage and existing target with the shared hasher; does not replace a version with different bytes; atomically renames a staged package into place; then records inventory. If inventory writing fails after publish, it returns recovery-required and retries can reconcile. Temporary stage cleanup is limited to the per-operation stage path in `finally`. The existing tests exercise success/idempotency, invalid identity/content, duplicate versions, corrupt/mismatched inventory, dependency failures, incomplete publish recovery, inventory-write failure/recovery, and concurrent install serialization. The concurrency test uses test-created temporary files and child PHP processes; it does not connect to a database or run plugin code.

The former installed `treeHash()` uses the same digest construction over its `listFiles()` output. The newly shared implementation centralizes that algorithm and applies explicit path/object checks. No code is changed to reconcile existing inventory records.

## Security and scope review

- Publisher trust remains unavailable by default; no trust keys or records are introduced.
- P-04 Provider Guard is unchanged and hash-identical between workspace and installed package.
- Installation remains data-only and inactive. Tests assert `activated=false`; a test fixture containing PHP verifies it is rejected and not executed.
- Root Composer files and Vendor source were not modified by this review. No Composer command was run.
- The provider changes do not add routes, role grants, activation behavior, plugin-defined autoloading, or provider registration.
- No database or migration was accessed or executed. OD-06 deployment-level physical-schema/same-PDO evidence remains outstanding.
- The working tree already contains extensive unrelated tracked/untracked changes. They were preserved. This review adds only the authorized report; no staging or commit occurred.

## Test inspection and results

The selected suites are PHPUnit unit tests using per-test random directories under the system temp directory. Their teardown checks the canonical temp root and a test-specific prefix before removing only those directories. The test bootstrap loads the existing Composer autoloader, verifies workspace/installed Provider Guard hashes, and sets up in-process source mappings; it does not establish a database connection. The installer concurrency test starts only its own PHP workers against its generated temporary fixture. Feature suites that create Laravel database connections or schema were not run.

| Exact command | Result |
|---|---|
| `C:\newserver\xampp2\php\php.exe vendor/bin/phpunit --configuration packages/core/plugin-runtime/phpunit.xml --filter CanonicalPackageContentHasherTest --display-skipped` | **5 tests, 28 assertions, 0 failures; 3 skipped.** Skips: symlink fixture unsupported by this Windows filesystem; unsafe colon filename unavailable on Windows; POSIX FIFO API unavailable. |
| `C:\newserver\xampp2\php\php.exe vendor/bin/phpunit --configuration packages/core/plugin-runtime/phpunit.xml --filter DataOnlyPluginInstallerTest --display-skipped` | **14 tests, 172 assertions, 0 failures; 1 skipped.** Skip: Windows filesystem does not permit creating symlink. |

An initial attempt with PATH PHP (`C:\newserver\xampp1\php\php.exe`, PHP 8.3.35) did not run tests: Composer's platform check requires PHP `>=8.4.1`. The supported XAMPP2 PHP 8.4.27 was then used successfully. No broad Runtime suite, migration test, feature/database test, browser test, or application bootstrap was run.

## Files and worktree

**Created:** `project-management/reports/Stage-17-Part-17-4B-Provider-Installer-Compatibility-Security-Review.md` only.

`git status --short --untracked-files=all` showed numerous pre-existing modifications and untracked files across the project; they were not changed by this review. The status output is intentionally not reproduced in full because it is unrelated to this package review. No staging or commit occurred.

## Final recommendation and next owner decision

The targeted DB-free tests support digest compatibility and installer recovery behavior for packages produced through the constrained installer. Provider source review supports retaining the new bindings without weakening the trust default or Provider Guard, subject to a provider-resolution regression check. Package synchronization itself remains a separate, explicit decision because installed production source still differs and prior parity review stopped at those exact files.

**Exact next owner decision:** authorize or decline a narrowly scoped, package-specific synchronization of the reviewed workspace Runtime Provider and installer plus their required production source dependencies into `vendor/itassistance-bd/laravel-master-core-plugin-runtime`, explicitly stating whether Composer may be used, requiring root `composer.json`/`composer.lock` and Provider Guard hashes to remain unchanged, and requiring post-sync package-hash/provider-resolution/installer regression evidence. No such synchronization was performed or authorized by this review.
