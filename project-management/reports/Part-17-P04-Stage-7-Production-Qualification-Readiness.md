# Part 17 / P-04 — Stage 7 Production Qualification Readiness

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** mandatory human independent review and external reviewer appointment are removed project-wide. Claude AI-assisted security audit with documented findings is the accepted review approach; security testing and audit evidence remain mandatory. Historical D-09 language in this report is not a current blocker.

**Task:** Read-only Stage 7 readiness assessment
**Date:** 2026-12-02
**Mode:** Read-only inspection and documentation only
**Implementation / test execution authorization:** NOT GRANTED
**Final verdict:** **PASS — STAGE 7 READINESS ASSESSMENT COMPLETE**
**P-04 acceptance:** **NO-GO**
**Plugin activation / execution:** **DISABLED**
**Stage 7 / Stage 8:** NOT AUTHORIZED, NOT STARTED

---

## 1. Current authorization status

Owner Decision Register Section 26 approves source Stages 0–5. Section 28 authorizes Stage 6 test implementation and execution under `P04-STAGE6-TEST-AUTHORIZATION-008`. The authorization package Stage 7 row states **NOT AUTHORIZED** and requires a separate candidate authority. Section 26 also records **Independent Security Review: REQUIRED — PENDING** and **Final P-04 Acceptance: NOT APPROVED — NO-GO**.

Stage 6 results report **PASS — STAGE 6 SECURITY AND INTEGRATION TESTS PASSED** with documented skips, warnings and deprecations. No production candidate, production signature, Trust Set operation or deployment exists.

## 2. What production qualification means under the approved architecture

Derived from the Stage 7 row of `Part-17-P04-Implementation-Authorization-Package.md` (line 52), Register Sections 25 and 26, and `phase17-production-build-profile.md` Sections 2A–2F:

Production qualification means **demonstrating, on a production-shaped isolated candidate, that the exact release bytes, production `--no-dev` dependency graph, generated loader set, classification artifact and signed manifest satisfy every approved fail-closed rule before any release is accepted**. It is evidence generation, not implementation, deployment or activation.

Stage 7 must produce and retain:

- an isolated candidate release root;
- production Composer manifest and matching lock;
- exact installed inventory with `dev:false` and no dev packages;
- exact signed inventory and manifest digests;
- classification artifact and provider-bearing inventory;
- dependency-graph and generated-loader evidence;
- HTTP and CLI entrypoint evidence;
- negative tamper, missing-provider, stale-identity and bypass evidence;
- complete candidate and verification evidence with no secret material.

Stage 7 does **not** authorize source edits, plugin activation, plugin execution, final release signing or deployment. Stage 8 remains a separate operator-controlled build/sign authorization.

## 3. Required production-like environment

| Requirement | Source |
|---|---|
| Isolated disposable candidate root; never edit or sign in place | Authorization package Stage 7 row; Section I rollback boundary |
| Production `--no-dev` installation mode; no dev packages in installed inventory | Register §17.2, §24 D; T-04/T-09 |
| Separate production Composer manifest and matching lock because the root manifest has scripts and enabled plugin grants | Register §17.3; production build profile §2C |
| External operator-controlled Trust Set outside the release, pinned by env digest/version | Register §25 T-01/T-03; register §15 operator authority; verifier `verify()` |
| Release signer separate from runtime; private keys outside repository and runtime | Production build profile §2F |
| Clean, reproducible build inputs recorded; two independent builds compared | Production build profile §2E |
| No XAMPP MariaDB as a production target; use the approved disposable Oracle MySQL target where DB evidence is required | Register §9.4 and OD-01; prior MySQL readiness preflight |
| PHP CLI/extensions and MySQL connectivity qualified on the exact approved matrix | Register §9.4, §10.1 |

The current local tree is a development snapshot: `installed.json` reports `dev:true`, contains 36 dev packages, and the generated autoload maps include test and Project Generator paths. It is not production evidence.

## 4. Exact PHP and database compatibility requirements

The owner-approved P-07 Run #5 matrix is the authority:

| Item | Approved value |
|---|---|
| Database | Oracle MySQL Community Server **8.4.13 LTS** |
| Framework | Laravel **12.x** |
| PHP | **8.3.37**, **8.4.28**, **8.5.12** |
| Driver | `PDO_MYSQL`, with actual driver/mysqlnd details captured by CI |
| Evidence status | 24/24 database probes passed; accepted for the exact matrix only |

Source: Register §9.4 (lines 123–126), §10.1 / OD-01 (line 170), and DB-01/P-07 rows.

**Unresolved:** Stage 6 executed with PHP **8.4.27** and PHPUnit 11.5.57. That PHP version is **not** in the approved P-07 matrix. Stage 7 must use an approved PHP version or obtain a separate owner decision before claiming qualification. The root Composer constraint is PHP `^8.2` and the installed platform check requires a higher minimum, but the owner-approved qualification matrix is narrower and controls support claims.

Database evidence is outside P-04's provider-guard core path but is relevant to Part 17 runtime qualification. No MySQL connection was made during this assessment.

### MySQL image provenance evidence update — 2026-12-02

Owner Decision Register §32 conditionally approves Docker Hub Official `mysql:8.4.13` as the **source/tag only**. The [read-only registry verification report](Part-17-P04-Stage-7-MySQL-Registry-Digest-and-Integrity-Verification.md) confirms its Official Image listing and the workflow's intended `ubuntu-24.04` → `linux/amd64` mapping. Direct registry manifest metadata was inaccessible during the investigation: the **current index digest, `linux/amd64` child-manifest digest, signature, attestation and publisher-published SBOM are NOT VERIFIED**. Actual runner execution is also unverified. The image cannot be used for qualification until those conditions are resolved and separate Stage 7 execution authorization is granted. This evidence update does not change the historical readiness-assessment verdict above or claim that the current environment is ready.

## 5. Required Composer production installation evidence

| Evidence | Requirement | Source |
|---|---|---|
| Installation mode | `composer install --no-dev` against approved manifest/lock | Register §17.2 |
| Manifest content | Deny-all scripts and no enabled plugin grants; separate production manifest | OD-P04-COMPOSER-01; register §17.3; build profile §2B |
| Lock content | Matching lock with exact identities, versions, references and `packages`/`packages-dev` partition | Register §17.3/§17.4; T-09 |
| Installed inventory | `dev:false`, exact production set, no dev package leakage | Stage 5 graph checks; T-09 |
| Closure | Root and transitive `require` edges resolve; source/lock/installed edges agree | OD-P04-BUILD-04; Stage 5 implementation |
| Loader metadata | Generated Composer loader set verified against same approved graph and mode | OD-P04-BUILD-04; build profile §2E |
| Tinker | Remains only if included in approved production set; developer-console risk retained | Register §24/§27; T-08 |

**Unresolved:** the production manifest/lock pair does not exist. Twenty-four vendored dependency manifests contain inert `scripts` sections; OD-P04-COMPOSER-01's literal deny-all rule needs owner clarification on whether it covers vendor-internal script declarations. This is a documented production-artifact policy blocker, not something to resolve by editing vendor files.

## 6. Required signed release inventory

From the verifier contract and build profile:

- canonical schema-version 2 manifest at `bootstrap/release-manifest.json`;
- `rsa-3072-sha256` signature over canonical payload;
- exact manifest fields, release ID, release version, build identity, `created_at`, key ID, source revision, artifact list and absent artifacts;
- every required artifact present with exact path, type, byte size and SHA-256;
- complete inventory equality: no unexpected supported file, no unapproved cache artifact, no link or traversal;
- active release pointer matching release ID and executing release root;
- external Trust Set pinned by version and SHA-256, with key status and validity window verified.

No production manifest exists. Test keys used in Stage 6 are ephemeral fixture-only and cannot establish production signing, provenance or Trust Set custody.

## 7. Required classification artifact

The artifact must be `bootstrap/core-dependency-classification.json` (Register §25 T-01) and must:

- be inside the signed inventory and `REQUIRED_ARTIFACTS` (T-02);
- be canonical JSON v1 with exact top-level fields, release/build identity and three digests;
- list exactly the installed provider-bearing packages with exact providers;
- preserve the exact Core Runtime exception `itassistance-bd/laravel-master-core-plugin-runtime`;
- include conditional Passkeys only with the Fortify edge;
- retain CRUD opt-in and Tinker risk policy labels;
- fail closed on missing, malformed, duplicate, stale, plugin-shaped or unauthorized entries.

No production classification artifact exists. Stage 6 used disposable fixtures with ephemeral keys.

## 8. Required provider-bearing package inventory

The candidate must establish:

- exact installed packages that declare `extra.laravel.providers`;
- exact provider class sets matching the signed classification artifact;
- no unclassified provider-bearing package;
- no plugin-shaped provider-bearing package in the Host graph;
- exactly the 17 approved packages where installed, with individual conditions intact;
- no provider registration before Stage 4 evidence enforcement.

Stage 6 proved these properties in isolated fixtures, not on a production candidate.

## 9. Required dependency graph evidence

Stage 5 checks must be demonstrated on the candidate:

- exact lock/installed names, versions, types and source/dist references;
- `dev:false` and no `packages-dev` packages;
- root and transitive closure through production packages, `provide` and `replace`;
- Runtime→Audit Logs and Fortify→Passkeys conditional edges in both lock and installed metadata;
- exact require-edge equality between lock and installed records;
- manifest, lock, installed inventory and classification digest agreement.

The current lock/installed snapshot is a dev graph. The earlier Runtime→Audit Logs discrepancy is not present in the current working-tree lock/installed metadata, but the authoritative production candidate must still be verified independently.

## 10. HTTP and CLI entrypoint qualification requirements

- HTTP `public/index.php` and CLI `artisan` must verify the release before maintenance PHP, Composer autoload and Laravel bootstrap, returning `503` / exit `78` on failure.
- Both must hand the actual verifier-issued result to the guard through the process-local channel.
- Missing, forged, cloned, serialized or stale evidence must fail closed before `packages.php` publication.
- Direct bootstrap without evidence must fail closed.
- Core routes must remain available; plugin routes and execution stay disabled.

Stage 6 exercised isolated HTTP/CLI ordering fixtures and guard fail-closed negatives, but real candidate HTTP/CLI boot with a signed release was not performed.

## 11. Provider registration ordering evidence

Stage 7 must retain evidence that:

1. verification and evidence checks occur before Composer autoload and Laravel bootstrap;
2. the guard writes the filtered package manifest before `registerConfiguredProviders()`;
3. no sentinel or unclassified provider is instantiated;
4. the production provider list contains only approved Core/third-party providers;
5. execution enabled is `false` and cache readiness remains fail-closed.

Stage 6's sentinel test proved the negative property (no provider instantiated when evidence is absent). The legacy positive ordering fixture was skipped because it cannot supply Stage 4 evidence, so candidate ordering evidence is still required.

## 12. Stage 6 skipped-test implications

| Area | Stage 6 status | Stage 7 implication |
|---|---|---|
| Windows symlink/junction/sharing fixtures (4 verifier + 1 guard) | Skipped as platform-specific | Qualify path-traversal/symlink rejection on the production platform; do not treat Windows skips as acceptance |
| Composer install feature test | Skipped; Composer execution not authorized | Stage 7/8 must perform the authorized real `--no-dev` install and retain output |
| Two legacy application-bootstrap tests | Skipped; no Stage 4 evidence in fixture | Candidate HTTP/CLI boot must supply genuine evidence and prove ordering |
| PHPUnit deprecations (104 + 17 + 1) | Non-failing | Review before qualification; not security acceptance |
| 3 guard warnings | Non-failing | Review and retain; do not suppress |
| Process-local autoload remap for plugin-runtime tests | Required because vendor guard diverges from workspace | Production candidate must use synchronized, verified vendor source; vendor parity is a Stage 7 blocker |

## 13. Unresolved risks and limitations

1. No production `--no-dev` candidate or production manifest/lock exists.
2. No production signing key, Trust Set operation or signed release manifest exists.
3. Production dependency selection, exact commands, Composer version and build profile version remain undefined.
4. Vendor-internal `scripts` policy interpretation is unresolved.
5. Runtime/Audit Logs edge parity must be proven on the candidate, not inferred from current dev metadata.
6. Workspace/lock/Vendor parity and generated loader verification remain unproven.
7. Stage 6 used PHP 8.4.27, outside the approved PHP matrix.
8. No disposable Oracle MySQL 8.4.13 target has been named for DB-dependent qualification.
9. Independent security review is required and pending.
10. Stage 2's same-process Reflection limitation remains documented; the issuer registry is not a sandbox against hostile trusted PHP.

## 14. Independent review requirements

Register §26 requires an independent security review before final P-04 acceptance. The authorization package blocker row requires review of T-01–T-16, entrypoints, route/cache and fail-closed evidence. Stage 6 produced positive/negative evidence but was performed by the implementation agent; it does not satisfy independence. Stage 7 authorization must name a separate reviewer, scope, evidence package and stop authority. No reviewer identity or approval date is invented here.

## 15. Required evidence retention and reproducibility

Per production build profile §2E and the authorization package Stage 7 row, retain:

- candidate manifest, lock, installed inventory and classification artifact bytes/digests;
- source revision, build-profile version, PHP/Composer versions, OS/platform and toolchain;
- signed manifest, Trust Set fingerprint/version/digest and verification output;
- full inventory and loader-set comparison;
- HTTP/CLI logs, provider lists and failure outputs;
- all negative tamper/bypass results and fixed error codes;
- test command output, JUnit/sanitized logs, fixture provenance, skips and warnings;
- two independent clean builds with canonical inventory and artifact byte/digest comparison.

Evidence must not contain secret values, private keys, credentials or raw `.env` data. Any unexplained difference invalidates reproducibility and quarantines the candidate.

## 16. Exact proposed owner authorization

A separate Stage 7 task must explicitly authorize:

1. an isolated production candidate build under `--no-dev` using an approved production manifest/lock profile;
2. creation of candidate-specific classification artifact and signed inventory inputs, without modifying project source or approved policy;
3. an approved PHP version from the exact P-07 matrix and, where DB evidence is needed, a disposable Oracle MySQL 8.4.13 target with job-scoped credentials;
4. HTTP and CLI candidate boot, provider-ordering and no-execution evidence;
5. negative qualification fixtures for tamper, stale identity, missing provider, dev leakage and direct-bootstrap bypass;
6. reproducibility with two independent clean builds;
7. retention of all specified evidence in a sanitized artifact location;
8. independent security review scope and reviewer authority;
9. explicit stop/quarantine rules;
10. continuation to Stage 8 only after separate authorization.

The owner must also resolve the vendored-scripts policy question and name the production signer/Trust Set custody process. This assessment does not grant any of these.

## 17. Files inspected

- `docs/architecture/phase17-consolidated-owner-decision-register.md` (Sections 9.4, 10.1, 15, 17, 24–28)
- `project-management/decisions/P04-Provider-Metadata-Policy.md`
- `project-management/decisions/P04-Trusted-Core-Dependency-Classification.md`
- `project-management/decisions/P04-Release-Classification-Contract.md`
- `project-management/reports/Part-17-P04-Stage-1-Classification-Artifact-and-Validator-Implementation.md`
- `project-management/reports/Part-17-P04-Stage-1-Closure-Review.md`
- `project-management/reports/Part-17-P04-Stage-2-Trust-Boundary-Remediation.md`
- `project-management/reports/Part-17-P04-Stage-2-Final-Closure-Review.md`
- `project-management/reports/Part-17-P04-Stage-3-Canonical-Package-Classification-Implementation.md`
- `project-management/reports/Part-17-P04-Stage-3-Scope-Resolution-and-Stage-4-Handoff.md`
- `project-management/reports/Part-17-P04-Stage-4-Authenticated-Evidence-Handoff.md`
- `project-management/reports/Part-17-P04-Stage-5-Dependency-Graph-Verification.md`
- `project-management/reports/Part-17-P04-Stage-6-Test-Authorization-and-Coverage-Assessment.md`
- `project-management/reports/Part-17-P04-Stage-6-Owner-Authorization.md`
- `project-management/reports/Part-17-P04-Stage-6-Security-and-Integration-Test-Results.md`
- `project-management/reports/Part-17-P04-Technical-Architecture-Resolution.md`
- `project-management/reports/Part-17-P04-Implementation-Authorization-Package.md`
- `docs/architecture/phase17-production-build-profile.md`
- `docs/architecture/phase17-production-build-owner-approval-sheet.md`
- `docs/architecture/phase17-production-build-owner-decision-package.md`
- `docs/architecture/phase17-3-local-host-capability-qualification.md`
- `bootstrap/release_integrity.php`
- `bootstrap/core_dependency_classification_validator.php`
- `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`
- `packages/core/plugin-runtime/src/Discovery/IsolatedPluginPackageDiscovery.php`
- `public/index.php`, `artisan`, `bootstrap/app.php`

## 18. Confirmation of no execution or modification

No PHP source, test file, Composer manifest, lockfile, Vendor file, Trust Set, signing key, cache, release artifact, CI workflow or database was modified. No Composer command, test, PHP application execution, build, signing, deployment, migration or plugin activation occurred. No secret value was read or reported.

This report was the only file created. No destructive Git command was used; the 320-entry pre-assessment working tree was preserved.

## 19. Final verdict

**PASS — STAGE 7 READINESS ASSESSMENT COMPLETE.**

The qualification requirements are clear from the approved owner decisions and implementation records, and the unresolved items are identified above. Stage 7 execution remains **NOT AUTHORIZED** until the owner grants the separate authorization in Section 16 and resolves the outstanding blockers. P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.
