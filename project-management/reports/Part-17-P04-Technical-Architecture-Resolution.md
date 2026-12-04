# Part 17 / P-04 - Technical Architecture Resolution

**Task ID:** P04-TECHNICAL-ARCH-RESOLUTION-005
**Date:** 2026-12-02
**Part:** 17 - Secure Plugin System
**Mode:** Read-only architecture investigation
**Owner decisions:** P04-02 A-G formally recorded (register Section 24)
**Implementation authorization:** NOT GRANTED
**P-04 acceptance:** NO-GO
**Plugin activation / execution:** DISABLED

**Verdict: READY FOR OWNER ARCHITECTURE APPROVAL.**
The nine technical questions are resolved into one proposed architecture. Implementation is not authorized and remains blocked by the remaining owner decisions in Section 13 and by the absence of an actual production build.

**Evidence legend used throughout:**

- **VERIFIED** - read directly from the current source, manifest, lock or documented owner decision.
- **PROPOSED** - architecture recommendation requiring owner approval.
- **UNVERIFIED** - cannot be established from the current repository or without an authorized production build.

---

## 1. Executive Summary

The approved A-G decisions require one signed, exact-name provider classification artifact that the existing release gate verifies and the existing provider guard consumes. This report resolves the nine open technical questions into a coherent design.

### 1.1 Resolution summary

| ID | Question | Resolution |
|---|---|---|
| T-01 | Artifact location | **PROPOSED:** `bootstrap/core-dependency-classification.json`. `release/trust/` is rejected because it conflicts with the external Trust Set and creates a new top-level directory. |
| T-02 | `REQUIRED_ARTIFACTS` integration | **PROPOSED:** add the artifact to `REQUIRED_ARTIFACTS` **and** validate it with a dedicated validator. Presence and content are both enforced. |
| T-03 | Verified-bytes channel | **PROPOSED:** extend the release result with verified SHA-256 digests; entrypoints define non-secret constants; the guard compares file hashes and release identity, failing closed. |
| T-04 | Environment field | **PROPOSED:** no per-package environment field. The artifact is production-scoped; applicability is derived from authenticated release metadata and separate signed release identities. `APP_ENV` is not a trust boundary. |
| T-05 | Passkeys | **VERIFIED:** Fortify hard-requires `laravel/passkeys ^0.2.0`; Passkeys declares a provider and is present in the production lock. It cannot remain unclassified under strict Option C. **Owner decision required.** |
| T-06 | Plugin-shaped rejection | **PROPOSED:** one canonical predicate plus exact-name Core exception; reject non-conforming and unclassified provider packages at release time. `dont-discover` remains defense-in-depth only. |
| T-07 | Opt-in modules | **PROPOSED:** artifact lists exactly the installed provider-bearing set. Approved-but-uninstalled packages are absent; installed-but-unapproved packages fail. Workspace/installed parity is verified. |
| T-08 | Tinker | **VERIFIED:** no Core component requires it; it is a developer convenience. **PROPOSED:** keep the approved classification conditional on production inclusion; a future dependency change may move it to `require-dev`. |
| T-09 | Manifest/lock binding | **PROPOSED:** artifact binds `release_id`, `build_identity`, production manifest digest, production lock digest and installed inventory digest; production requires `dev:false`, no `packages-dev`, exact identity/version/reference and closure. |

### 1.2 Bottom line

- The existing release gate, external Trust Set, signed manifest, inventory digest checks and provider guard are sufficient foundations. The design adds one artifact, one validator, one digest channel and one canonical plugin predicate.
- No database table or migration is needed.
- Two issues cannot be closed by architecture alone: **Passkeys** (owner decision) and the **actual production build** (not executed; `installed.json` is `dev:true`).

---

## 2. Approved Decision Baseline

The following are already approved and are not reopened here.

| Decision | Approved direction | Preserved condition |
|---|---|---|
| A | Option C - explicit provider allowlisting | Exact names, no wildcards, fail closed. |
| B | 11 Core packages approved individually | CRUD Engine retains opt-in constraint. |
| C | 6 third-party packages approved individually | Passkeys **DEFERRED**. |
| D | Production `--no-dev` scope | Actual production build **UNVERIFIED**. |
| E | Strict fail-closed | No warning-only production fallback. |
| F | Artifact in existing signed release inventory | Location and binding details resolved here as proposals. |
| G | Reuse Release Integrity Verifier | Minimal extension, no parallel verifier. |

Package-specific conditions preserved:

- `itassistance-bd/laravel-master-core-plugin-runtime` is an **exact-name Core exception** and must never be treated as an ordinary Plugin Package.
- `laravel/passkeys` remains **DEFERRED** and must not be classified or included in the approved inventory.
- `example/laravel-master-core-crud-engine` remains **opt-in**.
- `laravel/tinker` retains its **developer-console risk** note.

**VERIFIED source of record:** `docs/architecture/phase17-consolidated-owner-decision-register.md` Section 24.

---

## 3. T-01 through T-09 Resolution

### 3.1 T-01 - Classification artifact location

**VERIFIED current architecture:**

- The release root is scanned recursively; excluded roots are `.git`, `.github`, `node_modules`, `storage`, `tests` (`bootstrap/release_integrity.php` line 42; scan at line 608).
- `.json` maps to artifact type `metadata` (`artifactType`, line 1369).
- `bootstrap/cache/` is restricted to `OPTIONAL_ARTIFACTS`; any other cache file fails as `unapproved_cache_artifact` (lines 61, 462, 641).
- `resolveReleaseFile` rejects empty segments, `..`, absolute paths, backslashes, `.env*`, excluded roots, symlinks, redirected path components, and files outside the root (lines 1295-1362).
- The real Trust Set is **external** and pinned by `MASTER_CORE_RELEASE_TRUST_SET_PATH`, `_VERSION`, `_SHA256` (lines 127-175). `resolveExternalFile` requires it outside the release root.

**PROPOSED comparison:**

| Candidate | Inventory-admissible | Path safety | Trust Set conflict | Verdict |
|---|---|---|---|---|
| `bootstrap/core-dependency-classification.json` | Yes: `bootstrap/` scanned, `.json` = `metadata`, not under `bootstrap/cache/` | Safe under `resolveReleaseFile` | None | **Recommended** |
| `release/trust/provider-classification.json` | Yes: `release` not excluded, `.json` = `metadata` | Safe, but new top-level directory | **Yes:** a `trust/` directory inside the release is semantically confused with the external Trust Set | Reject |
| `config/provider-classification.json` | Yes | Safe | None | Acceptable, but config may be cached/published and is more environment-sensitive | Not preferred |
| `bootstrap/cache/provider-classification.json` | No | n/a | n/a | Rejected by `unapproved_cache_artifact` |

**Recommendation (PROPOSED):** use exactly `bootstrap/core-dependency-classification.json`.

**Rationale:** it is inside the signed release root, adjacent to the release gate, outside the restricted cache directory, and does not imply a second trust anchor. Path traversal and symlink risks are already handled by the existing resolver and scanner.

**Do not create the artifact in this task.**

### 3.2 T-02 - `REQUIRED_ARTIFACTS` integration

**VERIFIED:**

- `REQUIRED_ARTIFACTS` is a fixed list (`bootstrap/release_integrity.php` line 44).
- `validateCompleteInventory` requires every entry (lines 581-586).
- `validateProductionComposerGraph` also requires every entry (lines 706-711).
- `verify()` returns early for `development` mode before those checks (lines 115-120).
- Missing required artifacts fail as `inventory_incomplete`.

**PROPOSED options:**

| Option | Missing-file behavior | Content validation | Verdict |
|---|---|---|---|
| `REQUIRED_ARTIFACTS` only | Fails closed | None beyond digest/type | Insufficient |
| Dedicated validator only | Depends on call order; could be skipped | Yes | Insufficient alone |
| Both | Fails closed | Yes | **Recommended** |

**Recommendation (PROPOSED):** add the artifact to `REQUIRED_ARTIFACTS` and validate it with a dedicated validator after `validateProductionComposerGraph`.

**Behavior:**

- Missing file: `inventory_incomplete` in `required` mode.
- Malformed or unauthorized file: `classification_invalid` or a specific classification code.
- Development mode: unaffected, because `verify()` returns `non_production_unverified` before inventory checks.

**Backward compatibility:** any existing production release that lacks the artifact must be rebuilt and re-signed. No production release currently exists. Development workflows are not broken because development mode returns early.

### 3.3 T-03 - Verified-bytes channel

**VERIFIED current state:**

- `MasterCoreReleaseIntegrityResult` exposes only `status`, `code` and `releaseId` (`bootstrap/release_integrity.php` lines 8-15).
- `public/index.php` lines 17-22 and `artisan` lines 16-21 define `MASTER_CORE_RELEASE_VERIFICATION_STATUS` and, only on production verification, `MASTER_CORE_VERIFIED_RELEASE_ID`.
- `bootstrap/app.php` line 37 calls the guard after Laravel is created.
- The guard re-reads `vendor/composer/installed.json` (line 42) and root `composer.json` (line 171) without a verified digest.
- The guard writes `bootstrap/cache/packages.php` (line 75) after rebuilding a filtered manifest.

**PROPOSED smallest design:**

1. Extend `MasterCoreReleaseIntegrityResult` with optional readonly digests:
   - `classificationSha256`
   - `installedJsonSha256`
   - `composerJsonSha256`
   - `productionLockSha256` (when a separate production lock exists)
   Populate them only on `production_verified`.
2. In `public/index.php` and `artisan`, define non-secret constants only when production-verified:
   - `MASTER_CORE_VERIFIED_CLASSIFICATION_SHA256`
   - `MASTER_CORE_VERIFIED_INSTALLED_JSON_SHA256`
   - `MASTER_CORE_VERIFIED_COMPOSER_JSON_SHA256`
   - `MASTER_CORE_VERIFIED_PRODUCTION_LOCK_SHA256` (optional)
   - `MASTER_CORE_VERIFIED_RELEASE_ID` (already exists)
3. In the guard:
   - If `MASTER_CORE_RELEASE_VERIFICATION_STATUS === 'PRODUCTION_VERIFIED'`, require every constant, hash the exact files it reads, and compare with `hash_equals`.
   - Require the classification artifact's `release_id` and `build_identity` to match the verified manifest values.
   - If any constant or digest is absent or mismatched, fail closed before writing `packages.php`.
   - If status is `NON_PRODUCTION_UNVERIFIED`, run in development mode: enforce plugin exclusion and metadata shape, but never grant production trust or claim classification readiness.
4. Bootstrap ordering is explicit: entrypoint verification -> constants -> Composer autoload -> `bootstrap/app.php` -> guard. No plugin code is loaded at any point.

**Why this is the smallest design:** it reuses the existing result object, the existing constant pattern and the existing guard entrypoint. It adds no service container binding, no new provider and no database state.

**Stale or mismatched evidence:** digest comparison plus release identity comparison fails closed. A file changed after verification cannot be trusted.

### 3.4 T-04 - Environment field

**VERIFIED:**

- `verify()` has `required` and `development` modes (`bootstrap/release_integrity.php` lines 103-120).
- Development mode returns `non_production_unverified` without signature or inventory verification.
- `MASTER_CORE_RELEASE_VERIFICATION_MODE` defaults to `required` (line 103).
- The production build mode is `--no-dev` (OD-P04-BUILD-02), but no production build exists.
- A separate production manifest and lock are approved direction (OD-P04-BUILD-03).

**PROPOSED evaluation:**

| Approach | Assessment |
|---|---|
| Required per-package `environment` field | Redundant and error-prone. It invites drift between artifact entries and the actual release. |
| Derived from authenticated release metadata | **Recommended.** The artifact is production-scoped and valid only when verified as part of a `production_verified` release. |
| Separate signed release identities | **Required in addition.** Production and development releases must not share an identity. A production artifact cannot be replayed into development to gain trust; a development artifact cannot satisfy production verification. |

**Recommendation (PROPOSED):**

- No `environment` field in schema version 1.
- The artifact is valid only under `production_verified`.
- Development mode is explicitly non-trusting and never upgrades to production.
- If future signed non-production releases need classification, add a top-level `scope` field in schema version 2.
- Do **not** use `APP_ENV` as a trust boundary. Use the authenticated verification status and signed release identity.

### 3.5 T-05 - Passkeys resolution

**VERIFIED:**

- `laravel/fortify` requires `laravel/passkeys ^0.2.0` (`vendor/laravel/fortify/composer.json`).
- `laravel/passkeys` declares `Laravel\Passkeys\PasskeysServiceProvider` (`vendor/laravel/passkeys/composer.json`).
- Passkeys is in `composer.lock` `packages` and in `installed.json`.
- No application or Core source references Passkeys.
- Core Auth explicitly excludes passkeys features: `packages/core/auth/config/fortify.php` line 17 comment and the features list containing only `resetPasswords` and `emailVerification`.
- Fortify and Sanctum are approved; Core Auth depends on them.

**Policy analysis:** under strict Option C, an installed package that declares providers must be classified or the release must fail. Passkeys cannot remain unclassified in a production release that includes Fortify. Since Fortify hard-requires Passkeys, excluding Passkeys requires a Fortify/dependency change, not a classification decision.

**PROPOSED options for a separate owner decision:**

| Option | Effect | Assessment |
|---|---|---|
| 1. Approve Passkeys as a transitive Core Dependency | Minimal; matches the installed graph; provider registered but features disabled by Core Auth config | **Recommended if Fortify stays** |
| 2. Authorize a dependency change to remove/replace Fortify/Passkeys | Removes unused surface; requires Composer graph rebuild and Core Auth redesign | Larger, separate authorization |
| 3. Add a policy exception for unused installed providers | Avoids classification but weakens Option C | Not recommended |

**Recommendation (PROPOSED):** the owner records a separate decision. If Fortify remains approved, approve Passkeys as a transitive Core Dependency with the explicit note that it is unused and its features remain disabled. Do not classify it in this task.

### 3.6 T-06 - Plugin-shaped package rejection

**VERIFIED current predicate:**

- Guard: `type === 'master-core-plugin'` or name matches `^[a-z0-9][a-z0-9._-]*/master-core-plugin-` (`PluginProviderMetadataGuard.php` lines 154-160).
- Discovery: same predicate (`IsolatedPluginPackageDiscovery.php` line 236).
- Release verifier: `isPluginPackage` (line 1151) and `containsPluginReference` (line 1125).
- Plugin directory and manifest identities use separate regexes (`PluginManifestValidator` line 132; `DataOnlyPluginInstaller` line 46).

**PROPOSED canonical predicate:**

```
isPlugin(name, type):
  if name === 'itassistance-bd/laravel-master-core-plugin-runtime': return false  // exact Core exception
  if type === 'master-core-plugin': return true
  if name matches ^[a-z0-9][a-z0-9._-]*/master-core-plugin-: return true
  return false
```

**PROPOSED centralized implementation:** one dependency-free canonical definition, required by the release gate and injected into the guard through `bootstrap/app.php` (for example, an optional predicate callable). The guard keeps a default copy only for standalone use; the host always injects the canonical predicate. A shared golden-vector corpus pins every copy.

**PROPOSED rejection policy:**

| Case | Release-time result |
|---|---|
| Properly classified Plugin Package | Reject from the Host Composer graph. P04-01 keeps plugins outside the Host graph. |
| Plugin-shaped package with unexpected metadata | Reject. |
| `type: master-core-plugin` with no approved Plugin Policy | Reject. |
| Name with `master-core-plugin-` prefix, not the exact Core Runtime | Reject. |
| Package declaring providers without approved classification | Reject. |
| Exact Core Runtime exception | Allowed only with exact identity and signed classification. |

**Recommendation (PROPOSED):** reject entirely at release time, not merely exclude from provider registration. Keep `dont-discover` as defense-in-depth, not as a trust decision.

### 3.7 T-07 - Opt-in Core module production inclusion

**VERIFIED dependency structure:**

- Root `composer.json` requires the metapackage, all 10 Core modules and the Runtime.
- The metapackage is lean: it requires only `example/laravel-master-core-foundation`.
- Internal edges:
  - Foundation -> required by Auth, Module Manager, Notifications, Roles/Permissions, Settings, System Health, User Management, metapackage.
  - Auth -> required by User Management.
  - User Management -> required by Roles/Permissions.
  - Roles/Permissions -> required by Notifications, System Health.
  - Audit Logs -> required by Runtime (source manifest).
  - Runtime -> root requirement.
  - CRUD Engine, Module Manager, Notifications, Settings, System Health -> no internal reverse dependency.

**PROPOSED classification:**

| Module | Internal dependents | Production status |
|---|---|---|
| Foundation | 8 packages | Mandatory when any dependent module is present |
| Auth | User Management | Mandatory if User Management is present |
| User Management | Roles/Permissions | Mandatory if Roles/Permissions is present |
| Roles/Permissions | Notifications, System Health | Mandatory if either is present |
| Audit Logs | Runtime | Mandatory with Runtime |
| Runtime | none | Mandatory for P-04 |
| CRUD Engine | none | Opt-in |
| Module Manager | none | Optional/root-profile |
| Notifications | none | Optional/root-profile |
| Settings | none | Optional/root-profile |
| System Health | none | Optional/root-profile |

**PROPOSED representation:**

- The signed classification artifact lists **exactly the installed provider-bearing packages** in the production release. It is regenerated per release.
- An approved but uninstalled package is **absent** from the artifact. Approval is a policy allowlist entry, not a permanent artifact entry.
- An installed package with providers that is not approved fails as `classification_missing_package`.
- An artifact entry that is not installed fails as `classification_stale`.
- Workspace/installed parity: compare each workspace `packages/core/*/composer.json` identity and version to the installed and locked identities. Reject drift.
- Lean production profiles are allowed because the metapackage only pulls Foundation. The root all-features development profile pulls all modules.

### 3.8 T-08 - Tinker production status

**VERIFIED:**

- `laravel/tinker` is a direct root `require`.
- No lock package requires it (no reverse dependency).
- No application or Core source references Tinker.
- OD-P04-BUILD-01 owner-approved retaining Tinker while it remains a root production requirement.
- Tinker declares `Laravel\Tinker\TinkerServiceProvider`.

**PROPOSED assessment:**

| Question | Answer |
|---|---|
| Does any production Core component require it? | No. |
| Is it only a development convenience? | Functionally yes; it is an interactive console. |
| Should the production build exclude it? | Optional. Excluding it requires a separate production manifest/lock and a graph rebuild. |
| Should classification remain conditional? | Yes. Keep it approved only while it is in the production package set. |

**Recommendation (PROPOSED):** keep the current approved classification conditional on production inclusion. If the owner later moves Tinker to `require-dev`, remove it from the artifact and rebuild the graph under separate authorization. Do not remove or modify the dependency in this task.

### 3.9 T-09 - Production manifest and lock binding

**VERIFIED current checks:**

- `validateProductionComposerGraph` reads `composer.json`, `composer.lock` and `installed.json` (lines 703-727).
- It compares lock and installed names, versions and types (lines 799-855).
- It allows development packages when `installed.dev === true` (`$allowDev`, lines 839-850).
- It does not compare `reference`/`dist` fields, root requirement closure, or source-to-lock `require` edges.
- OD-P04-BUILD-04 requires fail-closed closure and loader verification, but that is not implemented.
- The Runtime source manifest requires Audit Logs; the lock/installed Runtime metadata omit that edge.

**PROPOSED binding contract:**

The classification artifact schema version 1 carries:

```
{
  "schema_version": 1,
  "release_id": "<must equal manifest release_id>",
  "build_identity": "<must equal manifest build_identity>",
  "production_manifest_sha256": "<64 hex>",
  "production_lock_sha256": "<64 hex>",
  "installed_inventory_sha256": "<64 hex>",
  "packages": {
    "<exact vendor/name>": {
      "providers": ["<exact FQCN>"]
    }
  }
}
```

**PROPOSED validation:**

1. The artifact is in the signed inventory and its digest matches.
2. `release_id` and `build_identity` equal the verified manifest values.
3. The production manifest, production lock and installed inventory digests equal the verified files.
4. The production lock is the approved production lock, not the development lock.
5. `installed.dev === false` and no `packages-dev` package is present in a production release.
6. Lock and installed identities, versions, types and references match exactly.
7. The classification key set equals the installed provider-bearing set.
8. Provider sets match `extra.laravel.providers` exactly.
9. Root requirement closure and generated loader verification pass (OD-P04-BUILD-04).
10. Any mismatch fails closed.

**Current gaps that must close before production acceptance:**

- The verifier compares only name/version/type, not references or requirement edges.
- Development packages are currently allowed when `installed.dev` is true.
- The Runtime/Audit Logs edge discrepancy is unresolved.
- No separate production manifest/lock exists.

**Recommendation (PROPOSED):** bind the artifact to the exact production manifest, lock and installed inventory digests plus `release_id`/`build_identity`, and require `dev:false` in production. This is compatible with the future separate production manifest/lock required by OD-P04-BUILD-03.

---

## 4. Proposed Architecture

### 4.1 Components

| Component | Role |
|---|---|
| Production Composer manifest and lock | Exact production dependency policy and resolved graph. |
| `vendor/composer/installed.json` | Installed identity inventory. |
| `bootstrap/release-manifest.json` | Signed inventory, release identity and build identity. |
| External Trust Set | Authenticates the manifest signing key. |
| `bootstrap/release_integrity.php` | Verifies signature, Trust Set, inventory, digests, graph and classification. |
| `bootstrap/core-dependency-classification.json` | Exact package-to-provider allowlist for this release. |
| Entrypoint constants | Non-secret verified digests and release identity. |
| `PluginProviderMetadataGuard` | Enforces classification, excludes plugins, writes the filtered package manifest. |
| Canonical plugin identity predicate | One definition shared by the release gate and the guard. |

### 4.2 Design principles

- Exact names only; no wildcard trust.
- Fail closed on every missing, stale, duplicated or conflicting input.
- The guard never makes a trust decision from unverified metadata.
- Plugin execution remains disabled; no plugin provider auto-registration.
- No database table or migration.

---

## 5. Mermaid Data Flow

```mermaid
flowchart LR
    A[Composer production lock] --> B[Installed package inventory]
    B --> C[Signed release manifest]
    T[External Trust Set] --> D[Release Integrity Verification]
    C --> D
    D --> E[Authenticated classification evidence]
    E --> F[Provider Metadata Guard]
    F --> G[Bootstrap readiness decision]
    G --> H[Laravel provider registration]
    F --> I[Filtered packages.php]
    I --> H
    D -. failure .-> X[503 / exit 78]
    F -. failure .-> X
```

---

## 6. Bootstrap Sequence

### 6.1 Ordered sequence

1. `public/index.php` or `artisan` requires `bootstrap/release_integrity.php`.
2. `MasterCoreReleaseIntegrityVerifier::verify()` resolves the mode.
3. In `required` mode, it loads the external Trust Set from the pinned environment values.
4. It verifies the manifest signature, key status, validity window and release identity.
5. It verifies the complete inventory, artifact digests and required artifacts.
6. It validates the Composer graph and the classification artifact.
7. It returns `production_verified` with verified digests, or a failure.
8. On failure, the entrypoint returns HTTP `503` or exits `78` before Composer autoload.
9. On success, the entrypoint defines the verified constants.
10. Composer autoload is required.
11. `bootstrap/app.php` loads the canonical plugin predicate and calls the guard.
12. The guard compares file hashes to the verified constants and validates classification.
13. The guard excludes plugin packages and writes `bootstrap/cache/packages.php`.
14. Laravel registers the filtered providers.
15. No plugin code is loaded at any step.

### 6.2 Sequence diagram

```mermaid
sequenceDiagram
    participant EP as Entrypoint
    participant RV as Release Verifier
    participant TS as External Trust Set
    participant MF as Signed Manifest
    participant CL as Classification Artifact
    participant GD as Provider Guard
    participant LF as Laravel

    EP->>RV: verify(releaseRoot)
    RV->>TS: load pinned trust set
    RV->>MF: verify signature and identity
    RV->>CL: verify digest and classification
    alt failure
        RV-->>EP: failure
        EP-->>EP: 503 or exit 78
    else production verified
        RV-->>EP: status + verified digests
        EP->>EP: define verified constants
        EP->>GD: bootstrap app
        GD->>GD: compare digests and release identity
        GD->>GD: enforce classification and plugin exclusion
        GD-->>LF: filtered provider manifest
        LF->>LF: register approved providers
    end
```

---

## 7. Package Classification Rules

### 7.1 Canonical plugin predicate

```
isPlugin(name, type):
  if name == 'itassistance-bd/laravel-master-core-plugin-runtime':
      return false
  if type == 'master-core-plugin':
      return true
  if name matches ^[a-z0-9][a-z0-9._-]*/master-core-plugin-:
      return true
  return false
```

### 7.2 Classification decision flow

```mermaid
flowchart TD
    A[Installed package] --> B{Exact Core Runtime exception?}
    B -- yes --> C[Core Dependency path]
    B -- no --> D{Plugin predicate true?}
    D -- yes --> E[Reject from Host graph]
    D -- no --> F{Declares extra.laravel.providers?}
    F -- no --> G[No classification entry required]
    F -- yes --> H{Exact name in signed artifact?}
    H -- no --> I[Fail: classification_missing_package]
    H -- yes --> J{Provider set equals installed set?}
    J -- no --> K[Fail: classification_conflict]
    J -- yes --> L[Allow provider registration]
```

### 7.3 Validation order

1. Presence and digest.
2. Canonical JSON and duplicate keys.
3. Schema and exact identity.
4. Plugin predicate and exact Core exception.
5. Installed set equality.
6. Provider set equality.
7. Release identity and build identity.
8. Production scope (`dev:false`, no `packages-dev`).
9. Graph closure and loader verification.
10. Success returns verified bytes or digests.

---

## 8. Failure Matrix

| Condition | Detection point | Required result | Proposed code |
|---|---|---|---|
| Classification artifact missing | Inventory validation | Terminal failure | `inventory_incomplete` / `classification_missing` |
| Artifact malformed | Classification validator | Terminal failure | `classification_invalid` |
| Duplicate JSON key | Classification validator | Terminal failure | `classification_duplicate_key` |
| Duplicate package entry | Classification validator | Terminal failure | `classification_duplicate_package` |
| Provider set mismatch | Classification validator | Terminal failure | `classification_conflict` |
| Installed provider package unclassified | Classification validator | Terminal failure | `classification_missing_package` |
| Artifact entry not installed | Classification validator | Terminal failure | `classification_stale` |
| Plugin-shaped package in Host graph | Graph/classification validation | Terminal failure | `classification_plugin_forbidden` |
| Plugin package declares providers | Graph/classification validation | Terminal failure | `plugin_package_forbidden` |
| Artifact modified after signing | Inventory digest | Terminal failure | `artifact_digest_mismatch` |
| `installed.json` modified after verification | Guard digest compare | Terminal failure | `verified_metadata_mismatch` |
| Release identity mismatch | Verifier / guard | Terminal failure | `release_identity_mismatch` |
| Development package in production | Graph validation | Terminal failure | `development_package_in_production` |
| Lock/installed identity mismatch | Graph validation | Terminal failure | `composer_graph_invalid` |
| Requirement closure mismatch | Graph validation | Terminal failure | `composer_closure_invalid` |
| Invalid signature or Trust Set | Verifier | Terminal failure | existing signature/trust codes |
| Any production failure | Entrypoint | No fallback | HTTP `503` / exit `78` |

---

## 9. Existing Source Reuse Map

| Existing component | Location | Reuse / change |
|---|---|---|
| External Trust Set loading | `bootstrap/release_integrity.php` lines 127-175 | Reuse unchanged |
| Manifest signature and identity | lines 200-260 | Reuse unchanged |
| Inventory scan and digest | lines 268-330, 608 | Reuse; add artifact to `REQUIRED_ARTIFACTS` |
| Artifact type mapping | line 1369 | Reuse; `.json` is `metadata` |
| Path safety | lines 1295-1362 | Reuse; no new path handling |
| Composer graph validation | line 703 | Extend for classification and production scope |
| Composer security metadata | lines 996-1037 | Reuse |
| Plugin reference heuristic | lines 1125-1129 | Replace or supplement with canonical predicate |
| `isPluginPackage` | line 1151 | Consolidate into canonical predicate |
| Release result object | lines 8-15 | Extend with verified digests |
| Entrypoint constants | `public/index.php` 17-22; `artisan` 16-21 | Add verified digest constants |
| Guard invocation | `bootstrap/app.php` line 37 | Pass canonical predicate and require verified digests |
| Guard package validation | `PluginProviderMetadataGuard.php` 104-160 | Add classification gate and digest checks |
| Guard manifest build | lines 195-211 | Keep; only classified providers survive |
| Discovery plugin predicate | `IsolatedPluginPackageDiscovery.php` line 236 | Use canonical predicate |
| Laravel `dont-discover` | guard lines 163-211 | Keep as defense-in-depth |
| Execution boundary | `PluginRuntimeBootstrapResult.php` line 18 | Keep `executionEnabled = false` |

---

## 10. Security Analysis

| Threat | Impact | Mitigation |
|---|---|---|
| Artifact tampering after signing | Unauthorized provider registration | Inventory digest plus manifest signature; guard digest compare |
| TOCTOU on `installed.json` | Guard trusts changed metadata | Verified digest constant plus `hash_equals` |
| Replay of a production artifact in development | False trust in a dev tree | Development mode is non-trusting; separate signed release identities |
| Replay of a development artifact in production | Bypass classification | Production requires signature, Trust Set and production identity |
| Wildcard or prefix trust | Broad unauthorized trust | Exact-name schema; wildcard rejection |
| Plugin masquerade via name/type | Plugin provider registration | Canonical predicate; exact Core Runtime exception; reject at release time |
| Unclassified provider package | Hidden provider registration | Installed-set equality; fail closed |
| Stale classification entry | Trust for a removed package | Installed-set equality; `classification_stale` |
| Path traversal or symlink artifact | Read outside release | Existing resolver rejects `..`, absolute paths, symlinks and redirects |
| Predicate drift | One component admits a plugin | One canonical predicate; shared golden vectors |
| Environment spoofing | Skip production checks | Use authenticated verification status, not `APP_ENV` |
| Cache poisoning | Malicious `packages.php` | Guard rebuilds and verifies before write; release inventory covers the cache |
| Plugin code loading during verification | Execution before trust | Verification reads data only; no plugin autoload |
| Development dependency leakage | Unapproved code in production | `dev:false`, no `packages-dev`, production lock binding |
| Manifest/lock mismatch | Non-reproducible release | Digest and identity binding; fail closed |

---

## 11. Compatibility Risks

| Risk | Assessment | Mitigation |
|---|---|---|
| Adding artifact to `REQUIRED_ARTIFACTS` breaks old production releases | High if any exist; none currently | Rebuild and re-sign; development mode unaffected |
| Separate production manifest/lock not yet created | Blocks T-09 completion | Implement OD-P04-BUILD-03 before production acceptance |
| Verifier does not compare references or closure | Production graph could be incomplete | Implement OD-P04-BUILD-04 |
| Runtime/Audit Logs edge discrepancy | Graph inconsistency | Resolve in the production graph |
| Vendor/workspace guard divergence | Host may run different code | Sync and verify `IMPLEMENTATION_ID`; separate authorization |
| Guard signature change for predicate injection | Backward compatibility | Optional parameter with default; host always injects canonical predicate |
| `--no-dev` not actually executed | Classification scope unproven | Build and verify a production candidate |
| Passkeys deferred | Strict production check fails | Owner decision required |
| Tinker retained | Developer console in production | Owner risk acceptance; optional future dependency change |
| Laravel 12 `PackageManifest` API | Low risk | Public properties verified in locked framework 12.71.0 |

---

## 12. Implementation Roadmap

No phase is authorized by this report. Each requires separate authorization.

| Phase | Work | Depends on |
|---|---|---|
| 0 | Owner records remaining decisions in Section 13 | Owner |
| 1 | Canonical plugin predicate and golden-vector corpus | Phase 0 |
| 2 | Classification schema and dedicated validator | Phase 1 |
| 3 | Add artifact to `REQUIRED_ARTIFACTS`; verified digest result and constants | Phase 2 |
| 4 | Guard consumes verified digests and injected predicate | Phase 3 |
| 5 | Production manifest/lock, graph closure and loader verification | OD-P04-BUILD-03/04 authorization |
| 6 | Negative test suite T-01 to T-16 and regression tests | Phases 1-5 |
| 7 | Production build, signing and Trust Set operation | Separate protected authorization |

---

## 13. Remaining Owner Decisions

| # | Decision | Recommendation | Status |
|---|---|---|---|
| 1 | Passkeys resolution | Approve as transitive Core Dependency if Fortify stays; otherwise authorize a dependency change | **REQUIRED** |
| 2 | Artifact location | Approve `bootstrap/core-dependency-classification.json` | **REQUIRED** |
| 3 | Add artifact to `REQUIRED_ARTIFACTS` | Approve combined presence plus validator | **REQUIRED** |
| 4 | Environment handling | Approve derived-from-authenticated-metadata with separate release identities; no per-package field | **REQUIRED** |
| 5 | Verified-bytes channel | Approve result digests plus entrypoint constants | **REQUIRED** |
| 6 | Plugin-shaped package policy | Approve release-time rejection | **REQUIRED** |
| 7 | Opt-in module production profiles | Confirm installed-set-derived artifact and lean/full profiles | **REQUIRED** |
| 8 | Tinker long-term status | Keep conditional approval; future dependency change optional | **REQUIRED** |
| 9 | Production manifest/lock binding fields | Approve `release_id`, `build_identity`, manifest/lock/installed digests | **REQUIRED** |
| 10 | Production build execution and signing | Separate protected authorization | **NOT GRANTED** |

---

## 14. Operational Safety Confirmation

- No PHP source, Composer manifest, lock, Vendor file, `.env`, Trust Set, signing key, manifest, cache, release or Git state was modified.
- No classification artifact was created.
- No Composer, PHP, PHPUnit, Pest or PHP script was run.
- No database connection, SQL, migration, DDL or DML was performed.
- No plugin was installed, activated or executed.
- No plugin execution was enabled.
- No secrets were read or exposed. Only package names, types, provider class names, dependency edges, source code and documented decisions were read.
- P-04 remains **NO-GO**; Part 17.2 remains **PAUSED**; Part 17.3 remains **OPEN**; activation and execution remain **DISABLED**.

**Recommended next single task:** owner review and approval of the ten remaining decisions in Section 13. No implementation, test, build, signing or deployment may begin until those decisions are recorded and a separate implementation task is authorized.
