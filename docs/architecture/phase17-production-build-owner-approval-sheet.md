# Part 17 Production Build Owner Approval Sheet

**Project:** Laravel Master Core — Secure Plugin System  
**Prepared:** 2026-11-30  
**Purpose:** Record the six Production Build decisions explicitly approved by the project owner on 2026-11-30. Approval is limited to the exact decisions and boundaries stated below.

## Decision status summary

| ID | Decision | Owner approval status |
|---|---|---|
| OD-P04-BUILD-01 | Production package selection, including Laravel Tinker | **OWNER APPROVED — 2026-11-30** |
| OD-P04-BUILD-02 | Production Composer installation mode | **OWNER APPROVED — 2026-11-30** |
| OD-P04-BUILD-03 | Separate production manifest and lock strategy | **OWNER APPROVED — 2026-11-30** |
| OD-P04-BUILD-04 | Dependency closure and generated Composer loader verification | **OWNER APPROVED — 2026-11-30** |
| OD-P04-BUILD-05 | Application source allowlist and artifact assembler | **OWNER APPROVED — 2026-11-30** |
| OD-P04-BUILD-06 | Build-profile revision and source-revision binding | **OWNER APPROVED — 2026-11-30** |

## OD-P04-BUILD-01 — Production package selection

**Question presented for owner decision:** Approve the complete direct production package set and its transitive closure; specifically, should `laravel/tinker` remain a production dependency? The approved outcome is recorded below.

- **Verified evidence:** The root `require` contains the Core/Runtime packages, Laravel Framework, and `laravel/tinker ^2.10.1`. The lock records 111 `packages` and 36 `packages-dev`; the observed installed identities and versions match all 147 locked identities. The installed tree reports `dev:true`, so this is not evidence of a production package set. The Runtime source manifest requires Audit Logs, while the inspected lock and installed Runtime metadata omit that edge.
- **Owner-approved decision:** Retain Tinker in the production package set while it remains a root production requirement. Any later change requires explicit owner approval and verification of the resulting production dependency graph.
- **Rationale:** This avoids silently dropping a declared runtime dependency and keeps the approved package set traceable to its source metadata.
- **Alternatives:** Keep Tinker; explicitly move it to development-only; or exclude it from a separate production graph after proving no production path requires it.
- **Risks:** Keeping it may ship developer-console functionality. Reclassification/exclusion without a rebuilt, verified graph may break runtime behavior or leave stale lock/loader data.
- **Expected implementation impact:** Determines direct package selection, transitive closure, installed Vendor set, and generated loader contents; the Runtime/Audit Logs edge discrepancy must be resolved in the approved graph.
- **Separate authorization:** Composer execution, root Composer edits, production manifest/lock creation, and Vendor generation remain separately authorized operations.
- **Owner approval:** **OWNER APPROVED — 2026-11-30.** Any later package-set change requires explicit approval and verified graph evidence. See [register §17.1](phase17-consolidated-owner-decision-register.md#171-od-p04-build-01--production-package-selection).

## OD-P04-BUILD-02 — Production Composer installation mode

**Question presented for owner decision:** Approve `--no-dev` or specify another exact production dependency-selection mode, in conjunction with OD-P04-BUILD-01. The approved outcome is recorded below.

- **Verified evidence:** Installed metadata currently says `dev:true` and includes all 36 `packages-dev` entries. Generated loader metadata includes root/Core test namespaces and Project Generator paths. No production install result or production loader set exists.
- **Owner-approved decision:** Adopt `--no-dev` as the proposed production installation mode, subject to verification of the approved package selection, installed package set, dependency graph, and generated Composer loader metadata. This does not authorize running Composer.
- **Rationale:** The existing manifest/lock distinguishes `require-dev` and `packages-dev` from production `require` and `packages`, while current development output demonstrably includes development mappings.
- **Alternatives:** Another owner-defined, explicit package selection mode; retaining development mode is not production evidence. `--no-scripts` or `--no-plugins` alone does not remove or prove absence of forbidden manifest metadata.
- **Risks:** The wrong mode can omit needed runtime packages or expose development-only code. Flags that suppress execution do not establish policy-compliant artifact contents.
- **Expected implementation impact:** Changes selected packages, installed tree, and generated autoload metadata; requires mode-specific inventory and graph evidence.
- **Separate authorization:** Composer build/install and Vendor generation require separate authorization.
- **Owner approval:** **OWNER APPROVED — 2026-11-30.** Composer execution and Vendor generation remain separately authorized. See [register §17.2](phase17-consolidated-owner-decision-register.md#172-od-p04-build-02--production-composer-installation-mode).

## OD-P04-BUILD-03 — Separate production manifest and lock

**Question presented for owner decision:** Approve whether production uses a separate `composer.json` and matching `composer.lock`; if so, specify canonical names/location and their maintenance and review process. The approved outcome is recorded below.

- **Verified evidence:** The root development manifest contains eight script-event sections and two enabled `allow-plugins` entries. Its lock reflects that root manifest. The approved production policy requires deny-all Composer metadata while development workflows remain unchanged. No separate production manifest/lock has been verified. Runtime source and lock metadata have the Audit Logs edge discrepancy described above.
- **Owner-approved decision:** Use separate production Composer manifest and matching lock files to preserve the existing development workflow and maintain a coherent production dependency graph.
- **Rationale:** Separate files allow production metadata to meet its approved policy without changing the development Composer workflow, while a matching lock provides a reviewable resolved graph.
- **Alternatives:** A generated temporary manifest/lock may be considered only with retained, reviewable source and digest evidence. Editing root files risks development workflow changes and is outside this approval sheet.
- **Risks:** An unmatched or stale lock is non-reproducible; ad hoc manifest filtering can silently change package requirements or graph edges.
- **Expected implementation impact:** Defines production manifest/lock location, review lifecycle, and inputs to inventory, graph, and loader verification.
- **Separate authorization:** Creating/updating Composer files and running Composer to resolve or install the graph require separate authorization.
- **Owner approval:** **OWNER APPROVED — 2026-11-30.** File creation/modification and Composer resolution remain separately authorized. See [register §17.3](phase17-consolidated-owner-decision-register.md#173-od-p04-build-03--production-manifest-and-lock-strategy).

## OD-P04-BUILD-04 — Dependency closure and generated loader verification

**Question presented for owner decision:** Approve the P04-02C evidence required to establish complete dependency closure and verify generated Composer loader metadata against the same approved production graph and mode. The approved outcome is recorded below.

- **Verified evidence:** The verifier compares locked and installed names, versions, and types, but does not establish root requirement closure, package constraint satisfaction, or equality of source/lock/installed `require` edges. Runtime/Audit Logs is a concrete edge mismatch. Current generated loaders include test and Project Generator paths; verification does not establish semantic equivalence of loader maps to the approved graph.
- **Owner-approved decision:** Require fail-closed dependency constraint closure verification and generated Composer loader verification against the same approved production candidate graph and installation mode. Any mismatch or unverifiable condition blocks candidate acceptance.
- **Rationale:** Identity/version matching and signed loader hashes alone cannot show that dependency edges are complete or that loaders correspond to the approved graph.
- **Alternatives:** Weaker identity-only evidence; this would leave the documented closure and loader-correctness gap and must not be described as complete graph verification.
- **Risks:** Incomplete checks can accept missing runtime dependencies or unexpected autoload code; incorrect strictness can reject valid Composer-generated metadata and needs fixture-backed specification.
- **Expected implementation impact:** Extends P04-02C verifier acceptance evidence and binds it to the exact candidate inventory, package selection, manifest/lock, and mode.
- **Separate authorization:** Verifier/source changes and focused tests require separate implementation authorization; this documentation request does not grant it.
- **Owner approval:** **OWNER APPROVED — 2026-11-30.** Implementation and tests require separate authorization. See [register §17.4](phase17-consolidated-owner-decision-register.md#174-od-p04-build-04--dependency-closure-and-generated-loader-verification).

## OD-P04-BUILD-05 — Application source allowlist and artifact assembler

**Question presented for owner decision:** Approve the application-owned source roots and path-level include/exclude policy, required Laravel/bootstrap/route files, Core/Runtime placement, and the production artifact assembler approach. The approved outcome is recorded below.

- **Verified evidence:** No application-level release assembler or complete source allowlist was found. `prepareProductionArtifact()` copies supported files outside fixed exclusions and does not apply nested package `.gitattributes`; a raw monorepo copy may retain nested Core tests/development files. Existing package distribution produces package snapshots, not a complete application release.
- **Owner-approved decision:** Use a reviewed application source allowlist and a dedicated production application artifact assembler. Verify required and forbidden paths in the assembled candidate. This approves the documented design direction, not unrestricted implementation or deployment.
- **Rationale:** Package-local export rules do not establish application-level inclusion/exclusion. Direct artifact inspection provides evidence against both leakage and accidental omission.
- **Alternatives:** Use a clean, owner-approved source/export tree or a dedicated application assembler. Broad recursive copying risks leaks; an overly narrow allowlist risks omitting runtime files.
- **Risks:** Incorrect inclusion can ship secrets, tests, or development scripts; incorrect exclusion can make the application incomplete or nonfunctional.
- **Expected implementation impact:** Defines source roots, path rules, assembly inputs/output, and artifact-level acceptance checks. No production candidate is established by this decision alone.
- **Separate authorization:** Assembler/source-rule implementation and candidate construction require separate authorization.
- **Owner approval:** **OWNER APPROVED — 2026-11-30.** Implementation and candidate construction require separate authorization. See [register §17.5](phase17-consolidated-owner-decision-register.md#175-od-p04-build-05--application-source-allowlist-and-artifact-assembler).

## OD-P04-BUILD-06 — Build-profile revision and source-revision binding

**Question presented for owner decision:** Approve an immutable build-profile revision/identity scheme and specify whether each production manifest/build record must bind a concrete source revision, profile revision, manifest/lock identities, build environment, and artifact/manifest digests. The approved outcome is recorded below.

- **Verified evidence:** The schema-v2 manifest contains `source_revision`, but the helper accepts `null`. No production profile revision, candidate manifest, production signature, or reproducibility result exists. The existing helper signs canonical inventory and release/build identity using caller-supplied RSA-3072/SHA-256 key material; that is not evidence of production signing or custody.
- **Owner-approved decision:** Use immutable build-profile and source-revision identities. Record and bind the applicable manifest, lock, environment, and artifact digests as production provenance evidence.
- **Rationale:** Immutable inputs and digests support traceability and reproducibility; they complement, but do not replace, inventory and graph verification.
- **Alternatives:** Mutable branch/tag references or nullable source revisions; these weaken provenance and reproducibility. Any schema extension needs compatibility review.
- **Risks:** Mutable identity can make a build unreproducible; an unreviewed schema change can break verifier compatibility. Test keys cannot establish production signer trust or custody.
- **Expected implementation impact:** Defines profile versioning and source/build identity fields, then may require controlled schema/verifier and build-record changes.
- **Separate authorization:** Schema/verifier implementation, production build, production signing-key use, and Trust Set operations require separate authorization.
- **Owner approval:** **OWNER APPROVED — 2026-11-30.** Schema/verifier changes, production build, production signing-key use, and Trust Set operations remain separately authorized. See [register §17.6](phase17-consolidated-owner-decision-register.md#176-od-p04-build-06--build-profile-revision-and-source-revision-binding).

## Existing approval kept separate

`OD-P04-COMPOSER-01 — DENY ALL, NO EXCEPTIONS` remains approved and unchanged. No exception is proposed or recorded for root scripts, vendored dependency scripts, Composer plugins, or plugin autoload metadata. Its separate enforcement-evidence clarification remains pending; it is not one of the six decisions above. Until a compliant enforcement path and direct artifact evidence exist, fail closed under the literal approved policy.

## Current evidence limits and status

The available evidence is local inspection of the current development manifest, lock, installed metadata, verifier, and helper. It does not establish a production package set, production install, complete production graph, production artifact, production signature/provenance, or reproducible build. No production candidate was built or signed for this sheet. R1-03 remains implemented/not accepted; R1-04 local artifact acceptance passed but production acceptance is unestablished; R1-05 remains in progress/not accepted; P04-02C and P04-02D/E remain not accepted; N18 remains blocked; P-04 remains NO-GO; P-06 acceptance is not established; plugin activation/execution remains disabled.

**Review outcome:** All six decisions are **OWNER APPROVED** and recorded in [Owner Decision Register §17](phase17-consolidated-owner-decision-register.md#17-production-build-decisions--owner-approved-2026-11-30). These approvals authorize policy/design direction only within the stated bounds; they do not authorize implementation or protected operations unless expressly listed.

**Source records:** [Owner Decision Register](phase17-consolidated-owner-decision-register.md), [Production Build Profile](phase17-production-build-profile.md), [Production Build Profile Owner Decision Package](phase17-production-build-owner-decision-package.md), [Phase 17 Security Execution Architecture](phase17-plugin-security-execution-architecture.md), and [P-04 Final Readiness Report](phase17-p04-final-readiness-report.md).
