# P04-02C Gap Resolution Implementation Plan

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** human independent review is removed project-wide; Claude AI-assisted security audit is the accepted review approach. Security testing and audit evidence remain mandatory. Historical reviewer language in this plan is not a current blocker.

**Project:** Laravel Master Core — Part 17 Secure Plugin System  
**Prepared:** 2026-11-30  
**Status:** Planning only. No source, Composer, Vendor, artifact, signature, or runtime operation was performed.  
**Acceptance status:** P04-02C remains **NOT ACCEPTED**; P-04 remains **NO-GO**.

**Runtime DDL decision update (2026-11-30):** Runtime DDL schema-policy principles are owner-approved, but exact DDL remains proposed and is not P04-02C acceptance evidence. See [Runtime DDL Contract Proposal](phase17-runtime-ddl-contract-proposal.md) and Owner Decision Register §19. This policy approval authorizes no database, migration, Composer/Vendor, or Runtime implementation operation; the approved R4 sequence and P04-02C implementation order are unchanged.

## 1. Authority and boundaries

This plan applies the owner-approved decisions in [Owner Decision Register §§16–17](phase17-consolidated-owner-decision-register.md), including OD-P04-BUILD-01 through OD-P04-BUILD-06 and OD-P04-COMPOSER-01. The approved R4 order remains unchanged: R1-03, R1-05, R1-04, P04-02C, R1-02, R1-06/R1-07, P04-02D/E, independent P-04 review, then P-06 Runtime Acceptance. This plan sequences work inside P04-02C; it does not move another R4 workstream.

The production decisions approve design/policy direction. They do not authorize Composer commands, creation or modification of production manifests/locks, Vendor generation, artifact assembly/signing, Trust Set changes, deployment, or release-pointer operations. Source and test implementation also requires explicit implementation authorization. All fixture tests described below are future work and were not run for this planning task.

**OD-P04-COMPOSER-01 remains literal DENY ALL — NO EXCEPTIONS:** no root script, vendored dependency script, Composer plugin, or plugin-autoload exception. Section 16.1's separate enforcement-evidence clarification remains open. The plan does not solve it by redefining “script,” ignoring a dependency, stripping metadata, or treating an untested build flag as compliance. A candidate containing a prohibited declaration must fail closed.

## 2. Verified starting state and blockers

Read-only inspection covered `bootstrap/release_integrity.php`, `tests/Unit/ReleaseIntegrityVerifierTest.php`, the Production Build Profile, the approval sheet, the owner register, the P-04 readiness report, and the canonical security architecture.

- `MasterCoreReleaseIntegrityVerifier::validateProductionComposerGraph()` is in `bootstrap/release_integrity.php`. It validates root manifest metadata, selected package metadata shapes, lock/installed name-version-type parity, reserved plugin package identities, and some generated PHP metadata before application autoload.
- The verifier does not recursively inspect every `composer.json` in the artifact. Current evidence records 24 installed dependency manifests with nonempty `scripts` sections (20 in lock `packages`, 4 in `packages-dev`). The production selection is not installed or verified, so the production subset is not yet known.
- Root script policy and enabled plugin grants are tested, as are selected plugin references in autoload data. Whole-artifact/nested-package script absence and complete loader-to-graph equivalence are not established.
- The verifier compares package identity/version/type sets, but does not prove direct/transitive constraint closure or source-to-lock `require` edge equality. The workspace Runtime manifest requires Audit Logs; lock and installed Runtime metadata omit that edge. Audit Logs being a root requirement does not resolve the metadata mismatch.
- Current installed metadata is `dev:true`; it includes development packages and generated test/Project Generator loader mappings. It is not evidence for the approved `--no-dev` production mode.
- `prepareProductionArtifact()` in `bootstrap/release_integrity.php` copies an already assembled tree using fixed exclusions, then checks inventory and Composer policy. It is not an application source allowlist or production graph builder, and does not apply nested package `.gitattributes` rules.
- Current required artifact paths are defined by `REQUIRED_ARTIFACTS` in `bootstrap/release_integrity.php`: `artisan`, `bootstrap/app.php`, `bootstrap/release_integrity.php`, root `composer.json` and `composer.lock`, `public/index.php`, `vendor/autoload.php`, and the listed `vendor/composer` installed/loader files. Optional namespace loader and named bootstrap caches must be signed when present and explicitly declared absent when missing. The canonical contract rejects unsupported paths/types, `.env*`, links/reparse points, and unapproved caches.
- The release manifest helper uses schema v2 and accepts `source_revision: null`. No production profile revision, production manifest/lock, candidate artifact, production signature, or reproducibility result exists.

## 3. Mandatory implementation sequence

Each step gates the next. The sequence below is the P04-02C technical plan, not a change to the approved R4 roadmap. A failed gate remains blocked; later steps must not be used to bypass it.

### Step 1 — Artifact-wide Composer policy enforcement evidence

**Current verified state:** Root Composer script/plugin policy checks exist in `validateProductionComposerGraph()`. Existing tests in `tests/Unit/ReleaseIntegrityVerifierTest.php` cover a nonempty root `scripts` block, an enabled plugin grant, reserved plugin package rejection, and selected plugin autoload references. The installed vendor snapshot contains 24 script-bearing dependency manifests; no production candidate exists.

**Exact gap:** The verifier does not enumerate and validate every root, vendor, or nested Composer manifest in the exact candidate. It cannot currently establish that the complete artifact has no Composer scripts, enabled plugins, plugin package declarations, plugin-defined autoload execution, or forbidden production-loader references.

**Proposed implementation:** Extend the candidate validator to enumerate every file whose basename is `composer.json` under the candidate root, including nested vendor package metadata. Resolve each path beneath the canonical candidate root without following links; reject case collisions, path redirection, unreadable/ambiguous files, duplicate JSON keys, invalid JSON, and unsupported package records. Require root scripts absent or empty; reject any nonempty scripts event in any discovered manifest. Reject enabled `allow-plugins` grants and plugin package/type/class declarations. Inspect root, lock, installed records, all nested package manifests, and generated loader metadata for plugin-defined execution references. Treat all existing/unknown manifest locations as in scope; no allowlist may hide a manifest. Preserve development behavior by applying these checks only in required production verification, not local authorized development mode.

The code must not strip or rewrite manifests. If the selected production package set contains a vendor manifest with a prohibited script declaration, the candidate fails. The build is blocked until an owner-authorized, policy-compliant distribution input can satisfy the literal rule; do not infer that removing manifests or altering packages is permitted.

**Likely existing files:** `bootstrap/release_integrity.php`; `tests/Unit/ReleaseIntegrityVerifierTest.php`.

**Positive fixtures:** Root production manifest with no scripts, vendor tree with multiple ordinary package manifests and no script declarations, `allow-plugins` absent/false-only, no plugin packages/classes, ordinary non-plugin autoload mappings, loader files that reference only approved package paths.

**Negative fixtures:** Root script event; script event in first-level and nested vendor manifests; malformed/duplicate-key/unreadable manifest; enabled plugin grant; composer-plugin type or plugin class metadata; plugin package in lock or installed set; plugin references in `autoload.files`, PSR-4, classmap, generated loader, or nested metadata; links/reparse points and ambiguous casing; stale or unexpected loader file. Assert generic failure before Composer/application autoload and no fixture marker execution.

**Acceptance criteria:** The same exact artifact scan covers every manifest and generated loader; every policy violation or scan uncertainty fails closed before application autoload; no compliant path mutates dependency metadata; development Composer workflows remain unchanged; test evidence includes positive and negative cases at root and nested vendor depth.

**Security risk/fail-closed rule:** A root-only scan creates a vendor bypass. Missing/unreadable/ambiguous manifests cannot be treated as clean. Do not execute a manifest or loader to inspect it. Current 24-manifest finding makes candidate viability unknown and is an explicit gate.

**Dependencies/authorization:** Requires an implementation authorization for verifier/tests. Any production manifest/lock creation, Composer command, package install, Vendor generation, package metadata transformation, or candidate build needs separate explicit authorization. The policy clarification is not satisfied merely by adding a scanner; direct artifact evidence is still required.

### Step 2 — Dependency constraint closure

**Current verified state:** Lock and installed identities/versions/types are compared. Root and package requirements are structurally checked, but constraints and `require` edge closure are not evaluated. Runtime-to-Audit-Logs source/lock mismatch is confirmed. Owner approved keeping Tinker while it remains a root production requirement and `--no-dev` subject to graph and loader verification.

**Exact gap:** The verifier cannot prove that every direct and transitive requirement resolves to the exact locked/installed package version under the approved production mode, that platform requirements hold, or that source package requirements match lock and installed metadata.

**Proposed implementation:** Define one canonical graph model from the approved production manifest, matching lock, installed metadata, source package manifests, and platform facts. Validate package names case-insensitively with collision rejection; direct root requirements; each locked package's `require` edges; version constraints; `provide`/`replace` resolution; PHP and extension platform constraints; exact package identity/version/type; and source/lock/installed edge equality. Production set must include Tinker while it remains root-required. With `--no-dev`, require `installed.json.dev === false`, ensure installed packages exactly correspond to the lock's production `packages` closure, and reject dev-only packages or loader entries unless they independently belong to production closure. Do not silently drop `require-dev`, package references, or lock entries to make checks pass.

Resolve the Runtime/Audit-Logs mismatch before accepting any graph: either the source, lock, and installed records must become identical through a separately authorized coherent production graph process, or verification rejects. Root-level Audit Logs presence cannot mask the missing Runtime edge. Do not hand-edit root/package manifests or locks under this plan.

Use a well-defined Composer-compatible constraint evaluator, not an ad hoc partial semver parser. The implementation design must identify a pinned, reviewable parser usable without invoking Composer or application autoload. If it cannot evaluate a construct, it fails closed and reports a bounded code. Its use must not trigger scripts, plugins, network, or dependency resolution.

**Likely existing files:** `bootstrap/release_integrity.php`; `tests/Unit/ReleaseIntegrityVerifierTest.php`.

**Positive fixtures:** Small fully closed graph; transitive graph with a valid version range; valid PHP/platform extension requirements; Tinker retained as a root requirement; installed set matching lock `packages` with `dev:false`; dev-only lock packages absent from installed production set.

**Negative fixtures:** Missing root direct package; missing transitive package; incompatible version; source/lock/installed requirement-edge mismatch; extra or duplicate package; wrong package type; unresolved `provide`/`replace`; missing PHP/extension platform requirement; `dev:true` or installed dev package under approved `--no-dev`; Tinker missing; Runtime requires Audit Logs while locked/installed edge is absent; malformed or unsupported constraint.

**Acceptance criteria:** All requirement edges and constraints resolve against one graph; source/lock/installed records agree; exact production package selection and mode are proved; platform requirement state is explicit; Runtime/Audit Logs mismatch is rejected until repaired through an authorized graph process; uncertainty is a failure.

**Security risk/fail-closed rule:** Name/version parity alone can hide broken edges, unapproved substitutes, or platform-incompatible releases. Do not create an incomplete custom solver or infer package approval from current lock partition.

**Dependencies/authorization:** Runs only after Step 1. Requires verifier/test authorization. Production dependency selection is approved, but making the separate production manifest/lock and running Composer remain separately authorized. Vendor generation remains separately authorized.

### Step 3 — Generated Composer loader verification

**Current verified state:** Generated loader files are inventoried/signed and structurally scanned for selected plugin references. Current `dev:true` loader contains root/Core test mappings and Project Generator paths. Semantic equality between loader data and the approved production graph is not verified.

**Exact gap:** A signed but stale or inconsistent classmap, PSR-4/PSR-0 map, namespace map, or files list can be bound as bytes without proving it represents the selected installed package graph.

**Proposed implementation:** Parse generated loader files using a non-executing, narrowly defined parser or a build-time canonical loader evidence format; never `include`/`require` a generated loader before the security gate. Recompute expected PSR-4/PSR-0, classmap, and `autoload.files` maps from the exact verified root/package metadata and installed set. Compare canonical path/name maps and stable ordering, resolve each target under its owning package/root, and reject missing, extra, duplicate, stale, out-of-tree, case-colliding, test/dev, or plugin paths. Validate `autoload_static.php`, `autoload_real.php`, `installed.php`/`installed.json`, class loader and platform check relationships against the same graph; no stale generated file may be accepted merely because it is signed.

**Likely existing files:** `bootstrap/release_integrity.php`; `tests/Unit/ReleaseIntegrityVerifierTest.php`.

**Positive fixtures:** Matching generated maps for the approved fixture graph; valid multiple PSR-4 roots; valid classmap and `autoload.files` entries inside approved package roots; correctly absent optional namespace map.

**Negative fixtures:** Missing/extra mapping; wrong namespace target; classmap path into tests or Project Generator; `autoload.files` target missing or outside package; stale loader from an earlier graph; mismatch among static/real/PSR-4/classmap/files maps; altered signed bytes; plugin execution reference; loader PHP containing a side-effect marker. Assert no loader code executes.

**Acceptance criteria:** Every generated map is derived from and compared with the exact graph/mode from Step 2; all targets resolve within allowed roots; test/dev mappings are absent unless explicitly part of approved production source; stale or unparseable metadata fails before autoload.

**Security risk/fail-closed rule:** Executing PHP loader files to inspect their arrays would cross the pre-autoload boundary. Static parsing must reject unknown PHP syntax rather than evaluate it.

**Dependencies/authorization:** Runs only after Steps 1–2. Requires verifier/test implementation authorization. Production loader generation requires a separately authorized Composer build; none is authorized by this plan.

The documentation-only [Step 3.1 Static Parser Design](phase17-generated-loader-static-parser-design.md) assesses the current token allowlist and proposes a bounded grammar without executing PHP. It identifies the exact generated preamble policy point and leaves Step 3 implementation gated on Step 2 and separate authorization.

The [Step 3.2 Final Static Parser Contract](phase17-generated-loader-static-parser-contract.md) resolves the preamble to two exact symbolic-only `dirname` productions; no PHP call is invoked and all other calls reject. Its grammar and resource limits are design-level, not implementation. Step 3 remains gated by Step 2, candidate inputs, and separate implementation authorization.

The documentation-only [Generated Composer Loader Verification Specification](phase17-generated-composer-loader-verification-specification.md) now details metadata coverage, identity binding, fail-closed behavior, and fixture design. It confirms current source does not compare generated maps semantically with Step 2's graph and identifies that actual generated maps use `$vendorDir`, `$baseDir`, `__DIR__`, and concatenation constructs outside the current token allowlist. No implementation or Step 3 acceptance is claimed; Step 2, a candidate, and separate implementation authorization remain prerequisites.

### Step 4 — Application source allowlist and artifact assembler

**Current verified state:** `prepareProductionArtifact()` copies supported files except fixed exclusions and then checks inventory and Composer policy. Root `.gitattributes` has limited export-ignore entries; Runtime/package `.gitattributes` rules are package-local. No application-level source allowlist/assembler exists. The verifier's required and optional runtime artifact paths are listed in `REQUIRED_ARTIFACTS` and `OPTIONAL_ARTIFACTS` in `bootstrap/release_integrity.php`.

**Exact gap:** A raw monorepo copy can include unapproved package tests/development/docs or omit needed Laravel runtime files. Package-local export rules do not define application artifact membership. Copying is not currently driven by a reviewed allowlist.

**Proposed implementation:** Create a versioned, reviewable source allowlist for application-owned paths and production package sources, then a dedicated assembler that copies only listed files/trees into a new external disposable candidate root. Include the existing required Laravel/runtime paths and exact production `vendor` graph/loader output. Define forbidden roots (including tests, E2E, development tooling, docs/reports, local env/secrets, backups, VCS/CI, node_modules, storage, cache except named approved caches) and reject unknown/unsupported files instead of broad-copying. Explicitly enumerate required app/bootstrap/routes/config/resources/public and package source inputs based on actual application dependencies; do not invent a minimal file list without runtime dependency evidence.

Nested `.gitattributes` is not an implicit application allowlist and does not override the reviewed path map. The assembler must not assume GitHub/root export-ignore applies recursively. Either explicitly include a nested path in the approved map or exclude it; record any package distribution source input and its digest. Symlinks, junctions/reparse points, device/FIFO/socket entries, path traversal, case collisions, and links escaping the source root fail closed. Do not follow them.

Generate a deterministic sorted inventory with path/type/size/SHA-256 after assembly. Candidate staging is limited to a disposable local/CI output directory outside the repository; the existing verified candidate preparation boundary is not release promotion. Publication to a live release, active pointer switching, recovery, deployment, permission changes, or host write is out of scope.

**Likely existing files:** `bootstrap/release_integrity.php` (reuse verifier/inventory contracts; only modify if an authorized bounded extension is necessary); `tests/Unit/ReleaseIntegrityVerifierTest.php`.

**Proposed new files (names/locations require implementation-plan sign-off before creation):** `build/production/source-allowlist.json`; `build/production/build-profile.json`; `scripts/production/assemble-artifact.php`; `tests/Unit/ProductionArtifactAssemblerTest.php`. Proposed separate production Composer inputs are `build/production/composer.json` and `build/production/composer.lock`; their creation and Composer resolution require distinct explicit authorization. The exact production source membership and file paths must be approved as data in the allowlist before assembly.

**Positive fixtures:** Minimal fixture app with required paths, explicitly allowlisted application/package source, generated metadata, and expected inventory; nested package export rules that do not silently add files; external output root and deterministic ordering.

**Negative fixtures:** `.env`/secret, tests/E2E/dev script/docs/backups, unknown file, missing required path, unsupported file type, symlink/junction/reparse point, traversal, case-collision path, nested unlisted package path, unexpected cache, destination within repo/source, changed source between scan and copy. Assert candidate not published and source fixture is unchanged.

**Acceptance criteria:** Output contains every approved required path and no forbidden/unlisted path; only supported regular files; inventory digests match bytes; source changes are not masked; candidate resides in isolated disposable output; no pointer or host operation occurs.

**Security risk/fail-closed rule:** Allowlist drift risks secret/test leakage or incomplete runtime. Unknown content is rejected, not copied. `.gitattributes` alone is not evidence; inspect the exact assembled fixture artifact.

**Dependencies/authorization:** Runs only after Steps 1–3 and approved graph inputs. OD-P04-BUILD-05 approves design direction, not unrestricted implementation. Source/assembler implementation and candidate construction require separate authorization. Separate production manifest/lock creation, Composer, Vendor generation, signing, and deployment remain separately protected.

### Step 5 — Build provenance and reproducibility

**Current verified state:** Release manifest schema v2 has a nullable `source_revision` and binds sorted inventory path/type/size/digests under its signature. No immutable profile revision, production manifest/lock digest record, build-environment identity, production candidate, or repeat-build evidence exists.

**Exact gap:** Current signed payload does not establish a concrete immutable source revision/profile revision or explicitly record the production manifest, lock, environment, installed graph, loader and aggregate artifact identities as one build provenance record. No repeat-build comparison exists.

**Proposed implementation:** Define an immutable build profile revision and canonical build-input record. Require a concrete immutable source revision. Bind production manifest and lock SHA-256, normalized build environment identity (PHP, Composer, OS/platform, toolchain/configuration), verified installed package inventory digest, generated-loader-set digest, and final artifact inventory digest. The release manifest already inventories composer files and generated files; explicitly bind their digests/identities in the provenance schema as well. Avoid circular digests by defining the artifact digest over a canonical sorted inventory excluding the release-manifest file itself; the signed manifest then signs the inventory and provenance fields. Record the exact digest algorithm and normalization/canonical JSON rules.

The implementation design must choose a compatible signed representation (versioned manifest schema extension or detached provenance attestation) and test old-schema compatibility before coding. Proposed minimum path if the schema is extended: `bootstrap/release_integrity.php` schema/validation; `tests/Unit/ReleaseIntegrityVerifierTest.php`; `build/production/build-profile.json`; and a new `tests/Unit/ProductionBuildProvenanceTest.php`. A detached attestation would require a new format, verifier, and authorization; it is not silently assumed.

Rebuild the same approved source, manifest, lock, profile and normalized environment in two isolated clean fixtures/environments after separately authorized build setup. Compare canonical inventories and file bytes/digests, installed package list, loader evidence and provenance identities. Environment or toolchain differences must be recorded and either normalized under the approved profile or cause a reproducibility mismatch. Test keys are ephemeral fixture-only; they cannot prove production signer custody or provenance.

**Positive fixtures:** Non-null immutable source/profile identities, matching manifest/lock/environment/installed/loader/artifact digests, two identical fixture build outputs.

**Negative fixtures:** Null/mutable source revision, changed manifest/lock/environment/package/loader/artifact digest, changed profile revision, nondeterministic file ordering/timestamps, repeat-build file difference, missing provenance field, malformed canonical encoding, wrong inventory digest. Assert signature/integrity verification fails closed before autoload.

**Acceptance criteria:** One immutable profile/source identity binds the exact production inputs and output; repeat builds from identical declared inputs compare equal or produce an explicit, explained, approved deterministic distinction; provenance validates against signed inventory; no production key or Trust Set claim is inferred from test fixtures.

**Security risk/fail-closed rule:** Nullable/mutable identities or an underspecified environment fingerprint weaken provenance. Signing one artifact does not make it reproducible. Schema changes must reject unsupported/malformed versions.

**Dependencies/authorization:** Runs only after Steps 1–4. OD-P04-BUILD-06 approves the binding direction, not source/schema changes, production build, or signing. Schema/verifier implementation, actual controlled build, production key use, and Trust Set operations need separate authorization.

### Step 6 — Integrated P04-02C candidate verification

**Current verified state:** Existing local fixture tests establish selected verifier behavior, but required mode still returns `inventory_policy_unavailable` without complete policy evidence. No real production manifest/lock, installed production graph, allowlisted candidate, or signed production artifact exists.

**Exact gap:** There is no complete candidate on which policy, graph, loader, allowlist, inventory, identity, and provenance gates all pass together.

**Proposed implementation:** After Steps 1–5 pass independently, prepare a disposable complete candidate using only separately authorized production manifest/lock and build inputs. Run the same complete verifier on exact candidate bytes before signing and again after signing with fixture keys for local evidence. Verify signature and inventory against exact candidate identity; show `inventory_policy_unavailable` is eliminated by explicit verified evidence, not bypassed. Record included/excluded paths, all manifest scan results, graph closure, loader equivalence, environment, provenance digests, failure cases, and platform.

**Likely existing files:** `bootstrap/release_integrity.php`; `tests/Unit/ReleaseIntegrityVerifierTest.php`; new assembler/provenance tests from Steps 4–5; `docs/architecture/phase17-p04-final-readiness-report.md` and project progress records for evidence updates.

**Acceptance criteria:** Exact disposable candidate passes all required policy/inventory/graph/loader/provenance checks; negative candidate variants fail closed; repeat fixture build is reproducible under declared inputs; no plugins execute. Local fixture pass remains local evidence only and does not equal production acceptance.

**Risk/fail-closed rule:** Do not suppress a failed sub-verifier, weaken required mode, or treat pointer unchanged on failure as success. Any earlier gate failure blocks integration acceptance.

**Dependencies/authorization:** Strictly depends on Steps 1–5. Actual Composer build/install, Vendor generation, candidate construction, signing, Trust Set use, and host checks require separate approvals. P04-02C is not accepted by plan approval or unit fixtures alone.

### Step 7 — Independent P-04 review readiness assessment

**Current verified state:** P-04 remains NO-GO. P04-02D/E acceptance, hosted CI evidence, production Trust Set/signer custody, immutable host release controls, Linux/host/runtime/worker/OPcache results, and independent review remain open.

**Exact gap:** No complete evidence packet exists for an independent reviewer to determine P-04 acceptance.

**Proposed implementation:** After candidate verification, assemble an indexed evidence packet with source revision/profile, requirements-to-controls matrix, candidate digests, test logs and environment, hosted CI results, policy/graph/loader reports, artifact path listing, signing/provenance custody evidence, platform results, and known limitations. Record which evidence is local fixture, hosted CI, production host, and independent reviewer. The readiness assessment itself reports gaps and does not approve P-04. Schedule independent review only at the R4 position following accepted P04-02D/E; do not skip or renumber R4.

**Likely files:** `docs/architecture/phase17-p04-final-readiness-report.md`, existing Part 17 progress/completion reports, and existing P04-02D/E security matrix/evidence records. Create no duplicate acceptance report unless the authoritative record directs one.

**Positive evidence:** Independent reproducibility of the evidence index/digests, all required reports present, explicit environment and reviewer provenance.

**Negative/gap cases:** Missing hosted run, absent Linux/production-host result, missing trust custody, failed matrix row, mismatch among artifact/profile/manifest digests. Each stays OPEN/BLOCKED, not PASS.

**Acceptance criteria:** Independent reviewer receives complete, traceable evidence and records a separate disposition at its approved R4 position. This step is readiness assessment only; no P-04 acceptance claim before review.

**Risk/fail-closed rule:** Local tests, owner policy approvals, and passing YAML/static checks cannot substitute for hosted, production, or independent evidence.

**Dependencies/authorization:** Requires integrated P04-02C evidence plus accepted P04-02D/E at their existing R4 positions and separately authorized production/host evidence. It cannot be used to move independent review earlier.

## 4. File change map

| Area | Existing files likely to change | Proposed new files | Boundary |
|---|---|---|---|
| Policy, graph, loader verifier | `bootstrap/release_integrity.php`; `tests/Unit/ReleaseIntegrityVerifierTest.php` | None required for verifier logic | Source/test implementation needs separate authorization. |
| Production inputs/profile | None currently approved for creation | `build/production/composer.json`; `build/production/composer.lock`; `build/production/build-profile.json` | Proposed paths only; exact location/maintenance process needs sign-off. Creating files/Composer resolution require separate authorization. |
| Application assembly | Reuse verifier contract in `bootstrap/release_integrity.php` | `build/production/source-allowlist.json`; `scripts/production/assemble-artifact.php`; `tests/Unit/ProductionArtifactAssemblerTest.php` | Design approved; implementation and candidate construction require separate authorization. |
| Provenance | `bootstrap/release_integrity.php`; `tests/Unit/ReleaseIntegrityVerifierTest.php` | `tests/Unit/ProductionBuildProvenanceTest.php` (if separate test file is preferred) | Schema and test implementation need separate authorization; schema version compatibility review required. |
| Evidence updates | `docs/architecture/phase17-p04-final-readiness-report.md`; `project-management/reports/Laravel-Master-Core-Plugin-System-Implementation-Progress.md`; `project-management/reports/Stage-17-Master-Completion-and-Acceptance-Report.md` | None | Documentation may report evidence only after the corresponding checks run. |

The proposed names under `build/production/` and `scripts/production/` are planning placeholders, not previously existing paths or owner-approved canonical locations. Confirm names, exact allowlist content, profile revisioning, and build-input maintenance before creating them. Root `composer.json`/`composer.lock` remain untouched; the separate production files are themselves not yet authorized for creation by this planning task.

## 5. Cross-workstream acceptance and evidence rules

1. The exact same candidate identity must be used for manifest scan, graph closure, loader equivalence, inventory, provenance, signature, and final verification.
2. Every content discrepancy, unknown path, unsupported metadata construct, unresolved constraint, missing/unreadable manifest, loader mismatch, or provenance gap fails closed.
3. Tests use disposable fixtures under an isolated temporary root, ephemeral keys only, and no activation/execution. Assert no source mutation, no marker execution, no persistent staging after failure, and generic external failure behavior where applicable.
4. Run only focused PHPUnit tests and PHP lint/static checks after source implementation is authorized. Record PHP version, OS, exact test command, test/assertion counts, skips/reasons, lint targets, and any platform limitations. Do not claim Linux or hosted CI results unless actually run there.
5. Composer operations, production file creation, Vendor generation, candidate assembly, signing, Trust Set changes, deployment, pointer switching, permissions, database/migrations, and plugin activation/execution are separate protected operations. This plan authorizes none of them.
6. Preserve existing R1-03 limitations, R1-05 IN PROGRESS, R1-04 local-only artifact evidence, P04-02D/E hosted CI status, N18, and all prior R4 ordering. Do not claim P04-02C acceptance or P-04 closure from this plan.

## 6. Required authorization checkpoints

Before implementation, obtain or confirm explicit authorization for:

1. Source and focused test changes to `bootstrap/release_integrity.php` and the verifier tests.
2. Canonical names/location and maintenance process for separate production Composer files and structured build profile/source allowlist.
3. Creating/updating those files and executing Composer to produce the approved graph (separate authorization for Composer and any Vendor generation).
4. Application assembler implementation and disposable candidate construction.
5. Manifest schema/provenance changes and any use of production signing keys or Trust Set.
6. Any hosted CI setting/secret/permission change, deployment, host permission, release-pointer, recovery, or production operation.

The approved OD-P04-COMPOSER-01 literal rule is not open for exception. If direct evidence shows the authorized production package set cannot satisfy it, stop at the failing gate and request an owner-approved compliant distribution path; do not reinterpret the policy or alter dependency packages.

## 7. Next bounded implementation task

After the source/test implementation authorization and canonical production-input path are recorded, begin **Step 1 only**: add recursive artifact-wide Composer metadata inspection and disposable positive/negative fixtures to `bootstrap/release_integrity.php` and `tests/Unit/ReleaseIntegrityVerifierTest.php`. Do not begin dependency closure until the whole-artifact deny-all check has direct fixture evidence and the selected candidate inputs can satisfy it. Do not create production manifest/lock files, run Composer, generate Vendor, or prepare/sign a production artifact as part of that bounded first implementation step.

## 8. Current disposition

This document is an implementation plan, not execution evidence. It changes no code, Composer file, Vendor content, database, key, Trust Set, permission, hosting, deployment, or Git state. P04-02C remains **NOT ACCEPTED** until a complete exact candidate passes and the evidence is independently reviewed. P-04 remains **NO-GO**; plugin activation and execution remain disabled; approved R4 order remains unchanged.

### Constraint evaluator assessment — 2026-11-30

The discovery-only comparison is recorded in [Composer Constraint Evaluator Technical Assessment](phase17-composer-constraint-evaluator-assessment.md). It recommends evaluating an isolated, reproducible verifier using an exact reviewed `composer/semver` pin as its parser engine; this is a recommendation, not authorization or implementation. The library must remain outside the production artifact under OD-P04-COMPOSER-01, which remains **DENY ALL — NO EXCEPTIONS**. No evaluator was implemented or run, no Composer/package/Vendor operation occurred, and dependency closure is not established. Step 2 implementation and Step 3 remain unstarted; P04-02C remains **NOT ACCEPTED** and P-04 remains **NO-GO**.

### Isolated verifier owner decisions — 2026-11-30

The owner approved OD-P04-VERIFIER-01 (isolated architecture/trust boundary) and OD-P04-VERIFIER-03 (attestation design) within their recorded scopes, and deferred OD-P04-VERIFIER-02 (exact parser pin/source integrity) and OD-P04-VERIFIER-04 (CI identity/signer/result trust); see Owner Decision Register §18 and the [approval sheet](phase17-isolated-dependency-verifier-owner-approval-sheet.md). These are bounded design decisions only: no verifier, attestation, package provisioning, CI change, signing, or candidate operation is authorized. No verifier was implemented or run. OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS** with no verifier-dependency exemption; the R4 sequence is unchanged. P04-02C remains **NOT ACCEPTED** and P-04 remains **NO-GO**.

The [Deferred Verifier Owner Decision Package](phase17-deferred-verifier-owner-decision-package.md) records the evidence gaps for VERIFIER-02 and VERIFIER-04. Both remain DEFERRED; no parser or operational trust architecture is selected, and no implementation authorization is implied.

The read-only [evidence assessment](phase17-deferred-verifier-evidence-assessment.md) classifies the current parser provenance and CI/signer evidence. It establishes no candidate, dependency closure, hosted CI result, or implementation authority; the two decisions remain DEFERRED.

The [Master Verifier and P04-02C Progression Assessment](phase17-master-verifier-and-p04-02c-progression-assessment.md) records that recursive artifact-wide Composer policy enforcement and focused fixture coverage are already present in source, correcting older pre-implementation descriptions in this plan. This does not establish integrated P04-02C acceptance: `inventory_policy_unavailable`, graph closure, generated-loader verification, source allowlisting, provenance, and candidate evidence remain open. The existing internal step order is unchanged.

Parser selection/acquisition evidence and separate authorization stages are documented in the [Parser Acquisition and Integrity Authorization Package](phase17-parser-acquisition-integrity-authorization-package.md) and [Owner Approval Sheet](phase17-parser-acquisition-integrity-owner-approval-sheet.md). OD-P04-VERIFIER-02 remains DEFERRED; no download, parser execution, integration, or CI permission is implied.

Owner decision update — 2026-11-30: `composer/semver` 3.6.0 is the sole selected Review Candidate for OD-P04-VERIFIER-02; it is not a verified or approved parser. The overall status remains DEFERRED. Package acquisition, execution, Vendor changes, and integration remain unauthorized; Step 2 implementation remains gated by the required evidence and separate authorizations.
