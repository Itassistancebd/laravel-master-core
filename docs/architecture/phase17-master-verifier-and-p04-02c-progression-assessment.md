# Part 17 — Deferred Verifier Resolution and P04-02C Progression Assessment

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** human independent review is removed project-wide; Claude AI-assisted security audit is the accepted review approach. Security testing and audit evidence remain mandatory. Historical reviewer language in this assessment is not a current blocker.

**Assessment date:** 2026-11-30  
**Disposition:** Read-only source assessment and documentation. No parser, CI identity, signer, or trust anchor is selected. No implementation or production acceptance is authorized or claimed.

## 1. Executive summary

This assessment consolidates the deferred parser-integrity and CI/signer-trust questions with an independent review of the remaining P04-02C work. It distinguishes repository evidence, time-bound public-source observations, inference, and unknowns.

The production Composer policy remains **DENY ALL — NO EXCEPTIONS**, including root and vendored dependency manifests. OD-P04-VERIFIER-01 and -03 approve bounded design only; OD-P04-VERIFIER-02 and -04 remain **DEFERRED**. No verifier-specific Composer exception is permitted.

Read-only source inspection shows that the recursive artifact-wide Composer metadata scanner and its focused fixture tests are already present. Prior completion records report 74 tests / 988 assertions / 3 skips for that implementation. This assessment does not rerun them. Older implementation-plan and readiness passages still describe the scanner as absent or root-only; these passages are stale and are corrected by concise references below. The scanner's fixture evidence does not establish that a real production candidate can pass. Complete inventory still has a reported `inventory_policy_unavailable` blocker, and dependency closure, generated-loader verification, source allowlisting, provenance, and integrated candidate evidence remain incomplete.

No parser release currently has adequate source/archive integrity evidence for selection. The 3.5.2 historical candidate and 3.6.0 time-bound registry observation remain unapproved. No archive was downloaded, no package was installed, and no code was run. The CI workflow source is untracked in the current working tree, has push/PR path triggers only, and has no hosted result for this working-tree revision. CI identity, signer, trust anchor, workflow result authenticity, and production credentials remain unresolved.

The next bounded task recommended here is a **documentation-only generated Composer loader verification specification**. It can map required checks and known development leakage without executing autoloaders, changing generated files, or claiming graph closure. It does not reorder the approved P04-02C internal sequence and does not authorize implementation.

## 2. Method and evidence labels

Repository files were inspected read-only on 2026-11-30, including the owner register, deferred verifier package and evidence assessment, isolated verifier package and approval sheet, constraint evaluator assessment, P04-02C implementation plan, production build profile, security execution architecture, P-04 readiness report, progress/completion reports, workflow, verifier source, and focused verifier tests. The local workflow and source were inspected as text; no workflow was run and no production artifact was assembled.

Evidence labels used below:

- **VERIFIED (repository):** directly present in the inspected current working-tree source/document.
- **OBSERVED (external):** displayed by an official public source at the assessment date; it is time-bound and not independently authenticated release evidence.
- **PARTIALLY VERIFIED:** some direct evidence exists, but a material part of the claim is unproven.
- **UNVERIFIED / UNKNOWN:** evidence was not available or the required operation was not authorized.
- **INFERENCE:** a conclusion derived from evidence, explicitly distinguished from a direct observation.
- **NOT APPLICABLE:** outside the task's permitted operations.

## 3. Owner decisions and preserved gates

| Decision | Status | Scope preserved |
|---|---|---|
| OD-P04-VERIFIER-01 | OWNER APPROVED | Isolated verifier architecture and trust boundary, bounded to the registered design scope; no implementation permission is inferred. |
| OD-P04-VERIFIER-02 | DEFERRED | Exact parser pin, source integrity, supply-chain evidence, and compatibility/conformance. |
| OD-P04-VERIFIER-03 | OWNER APPROVED | Deterministic attestation schema and input binding, bounded to the registered design scope; no signing or implementation permission is inferred. |
| OD-P04-VERIFIER-04 | DEFERRED | CI identity, signer responsibilities, and result trust. No provider, runner, signer, credential, or trust anchor is selected. |
| OD-P04-COMPOSER-01 | OWNER APPROVED | **DENY ALL — NO EXCEPTIONS** for production artifacts: no Composer scripts, enabled plugins, or plugin-defined autoload execution/references; fail closed. No exemption for the isolated verifier or its dependencies in the production artifact. |
| OD-P04-BUILD-01 through -06 | OWNER APPROVED | Preserve their registered scopes. They do not by themselves authorize protected operations or establish a candidate. |

The approved R4 sequence remains unchanged. The relevant P04-02C internal steps remain ordered: (1) artifact-wide Composer policy, (2) dependency constraint closure, (3) generated Composer loader verification, (4) application source allowlist/assembler, (5) provenance/reproducibility, (6) integrated candidate verification, and (7) independent P-04 review readiness assessment. Each implementation step remains subject to its recorded prerequisites and separate authorization. No item is skipped or renumbered here.

## 4. Parser integrity and compatibility (OD-P04-VERIFIER-02)

### 4.1 Source-integrity evidence matrix

| Evidence item | Finding | Status and limit |
|---|---|---|
| Historical candidate | The existing evaluator assessment recorded `composer/semver` 3.5.2 as a candidate. | **VERIFIED (repository)** as a historical record only; not approved. |
| Later registry listing | Packagist displayed 3.6.0, published 2026-10-29, and displayed source reference `d92543b7ede9c4ec6b59853cefb061e39866d2cf`. | **OBSERVED (external)** on 2026-11-30. Registry metadata and a displayed commit do not authenticate the publisher or release bytes. |
| Declared PHP range and license | The Packagist page displayed PHP `^5.3.2 || ^7.0 || ^8.0` and MIT. | **OBSERVED (external)**; exact release archive manifest/license and actual runtime compatibility remain unverified. |
| Advisory listings | Packagist displayed zero package advisories; the GitHub advisory page displayed no published repository advisories at inspection. | **OBSERVED (external)** and time-bound. This is not a safety finding, code audit, or evidence against undisclosed vulnerabilities. |
| Release/tag identity and publisher authentication | No independently authenticated signed tag/release identity or publisher chain was established for either candidate. | **UNVERIFIED.** A GitHub tag or Packagist entry alone is insufficient. |
| Distribution archive | No archive URL/bytes were downloaded or inspected in this task. | **UNVERIFIED.** Archive identity, size, digest, and contents are unknown. |
| SHA-256 | No digest was calculated from approved archive bytes or independently matched to a trusted channel. | **UNKNOWN.** No digest is claimed. |
| Source-to-archive relationship | No reproducible build or byte-level comparison tied the source commit to a distribution archive. | **UNVERIFIED.** |
| Dependencies and exact license text | No candidate archive was inspected. | **UNVERIFIED** for the exact candidate bytes. |
| API/grammar behavior | Public project documentation describes version normalization, constraint parsing/satisfaction, and interval-related APIs. No candidate code was run or tested. | **PARTIALLY VERIFIED** as a documented capability; version-specific conformance is untested. |
| Composer repository lock metadata | Official Composer repository metadata was consulted as a source reference; an empty `shasum` is not an archive digest. | **OBSERVED / incomplete.** It cannot establish archive integrity. |
| Isolated execution | Approved design places the parser in a separate verifier, outside the production application artifact. | **OWNER APPROVED design only.** No implementation, sandbox, or isolation result exists. |

External references consulted (accessed 2026-11-30): [Packagist composer/semver](https://packagist.org/packages/composer/semver), [official composer/semver repository](https://github.com/composer/semver), [official release page](https://github.com/composer/semver/releases), [GitHub security advisories](https://github.com/composer/semver/security/advisories), and [Composer's repository lock metadata](https://github.com/composer/composer/blob/main/composer.lock). They are pointers to the observed public material, not attestations or independently verified source provenance.

The task did not authorize downloads. Establishing archive-byte integrity would require a separately authorized, isolated evidence-collection action: identify the exact candidate and official archive; obtain bytes without installing or executing them; verify signed tag/release and publisher identity against an independently controlled key; compute a digest locally; compare it to an independently trusted digest/provenance statement; and establish source-to-archive correspondence. Until then, release integrity is not proven.

### 4.2 Parser capability versus closure

The approved verifier may use a reviewed parser library as code inside an isolated verifier; that is distinct from invoking Composer CLI or executing arbitrary package code. If later authorized, parser loading must be explicit and isolated: no Composer CLI, scripts, plugins, production application autoloader, package autoload files, or discovered package code. The parser's own bytes and dependencies would still require the deferred integrity decision and isolation evidence.

The parser can at most normalize versions and evaluate the constraints it supports. It does not itself prove that every root and transitive `require` edge is present, choose a complete graph, resolve all `provide`/`replace`/alias/conflict semantics, match lock and installed metadata, verify platform facts, or prove generated loader consistency. Those are separate verifier functions.

Required conformance vectors for an exact approved pin include caret, tilde, wildcards, partial versions, comparators, comparator conjunctions, OR precedence, hyphen ranges, boundary versions, prereleases/stability flags, aliases where present, malformed/unsupported syntax, PHP and extension platform constraints, and interval intersection/subset behavior. Expected results must be compared to an explicitly approved Composer semantics/version baseline. Invalid, ambiguous, unsupported, or resource-abusive inputs must fail closed. No parser was run and no test vectors were executed here.

### 4.3 Alternatives and recommendation

| Option | Benefits | Risks/costs | Assessment |
|---|---|---|---|
| A. Pin a source-integrity-verified `composer/semver` in the isolated verifier | Likely best compatibility path for Composer-oriented syntax; reduces custom grammar burden. | Third-party parser supply chain; release bytes, provenance, license, dependencies, PHP matrix, isolation, and conformance still require proof. It cannot prove graph closure alone. | Preferred candidate only after every integrity and conformance gate; no version currently qualifies. |
| B. Implement a complete first-party evaluator | No third-party parser package in that component. | Large compatibility surface (normalization, stability, aliases, platforms, comparisons, intersections); custom false-acceptance risk and ongoing Composer semantic maintenance. | Higher technical and maintenance risk; no implementation authorized. |
| C. Continue deferring selection | Avoids adding unverified parser code and preserves fail-closed behavior. | Blocks dependable dependency-constraint closure and integrated candidate acceptance. | **Recommendation now:** keep OD-P04-VERIFIER-02 DEFERRED until exact bytes/provenance and conformance evidence exist. |

This is an assessment recommendation, not an owner decision. Do not promote 3.5.2 or 3.6.0 automatically.

## 5. CI, signer, and trust architecture (OD-P04-VERIFIER-04)

### 5.1 Role and trust-boundary matrix

| Role | Inputs and outputs | Allowed responsibility | Prohibited authority / required control | Compromise impact and audit evidence |
|---|---|---|---|---|
| CI runner | Immutable job inputs; emits invocation/environment identity and raw verifier result. | Run only the authorized isolated verifier and capture declared environment facts. | No production key/Trust Set write, release pointer, deployment privilege, Composer CLI, package code, or mutable candidate input. Ephemeral least-privilege identity required. | Could falsify execution or expose inputs; retain workflow/revision, runner identity, logs, tool digests, and job result. |
| Isolated dependency verifier | Candidate manifest, lock, inventory, installed graph, loaders, profile/source/platform identity; emits deterministic structured result. | Parse inert inputs and prove defined policy/closure properties. | No arbitrary package execution, Composer scripts/plugins, production app autoload, signing or candidate mutation. Pin and record verifier/parser identity. | Defect could accept an invalid graph; independent code review, vectors, reproducible tool identity, and deterministic fixtures required. |
| Attestation signer | Authenticated invocation plus exact candidate/input/result digests; emits signed attestation. | Sign only an authorized, successful, fresh invocation after validating binding and policy. | Separate authority; no caller-supplied unbound result, stale/replayed run, candidate substitution, or runtime-resident key. | Could authenticate false evidence; protected identity, policy, custody, audit, rotation/revocation, and compromise response required. |
| Independent attestation verifier | Attestation, trust-anchor material, expected candidate identity; emits accept/reject and audit record. | Validate canonical schema, signature, signer authorization, freshness, all bound digests, and expected identity. | Must not trust opaque CI output or treat valid signature as proof of verifier correctness. | Could accept forged/mismatched evidence; independently provisioned anchor and negative vectors required. |
| Production release signer | Approved release candidate and release-signing authorization; emits production release signature. | Separately sign release under existing operator authority. | Must remain distinct from attestation signer and CI runner; no inferred key use here. | Compromise permits artifact trust impact; custody, authorization, rotation/revocation, and audit are separate P-04 evidence. |
| Production runtime | Signed release and operator-controlled Trust Set; emits verification/operation result. | Read trust inputs and enforce release/inventory policy. | No key custody, Trust Set mutation, CI/signer authority, plugin activation/execution, or write to immutable release. | Compromise may undermine runtime enforcement; host, worker, filesystem, and OPcache evidence belongs to later host/P-06 acceptance. |

The roles are logically separate per existing approved authority design. No individual assignments or role overlap are established. Do not assume one identity may hold multiple roles. Production release signing is not attestation signing. A test-key signature, valid signature, or CI status badge alone is not proof that the verifier is correct.

### 5.2 Workflow evidence and options

The inspected `.github/workflows/phase17-p04-security.yml` is source evidence only. It has `push` and `pull_request` path filters, no `workflow_dispatch`, `contents: read`, Ubuntu 24.04 and Windows 2022 jobs, PHP 8.4.27 / PHPUnit 11.5.57, and action references by major tags (`checkout@v4`, `setup-php@v2`, `upload-artifact@v4`). It uploads a JUnit artifact for 30 days. It declares no `id-token: write` and no attestation-signer integration. The file is untracked in the inspected working tree; no hosted result exists for this revision. No workflow was run. Action tags are mutable references, so source-level reproducibility is not established.

| CI option | Trust/operations | Current assessment |
|---|---|---|
| A. Controlled self-hosted runner | Requires host/administrator trust, hardened disposable image, registration identity, job isolation/teardown, patching, credential controls, and independent host evidence. | No runner or host evidence; not selected. |
| B. Hosted CI with independently verifiable workload identity | Requires verified issuer/provider claims, workflow provenance, immutable workflow revision, minimum permissions, ephemeral isolation, short-lived credential exchange, and externally verifiable results. | No provider, identity, hosted run, or signer trust is established; not selected. |
| C. Separately operated verification environment | Can separate verification operations from general CI; introduces operator, API, identity, reproducibility, audit, and availability trust. | No such environment or operator evidence; not selected. |
| D. Continue deferring | Avoids an unqualified operational trust relationship. Local fixtures remain non-production evidence. | **Recommendation:** preserve OD-P04-VERIFIER-04 as DEFERRED until concrete identity, isolation, signer, and result-validation evidence is available. |

### 5.3 Attestation and trust-anchor requirements

Any eventual attestation must use the approved deterministic schema and bind at least: immutable candidate identity; canonical manifest, lock, inventory, installed graph, loader metadata, and artifact digests; Build Profile identity/revision; source revision; production installation mode and platform facts; verifier and parser exact identities; invocation/workflow revision and runner identity; policy version; result; freshness/replay control; signer identity and authorization. Canonical serialization, duplicate/unknown-field behavior, digest algorithms, schema versioning, and error semantics must be explicit.

Signer acceptance must reject a failed, incomplete, stale, replayed, ambiguous, or mismatched invocation. It must independently validate the result's input bindings rather than sign caller-supplied claims. Key custody must be outside the repository and production runtime, least-privilege and auditable, with owner-approved issuance, rotation, revocation, and compromise response. Independent verification must obtain the trust anchor outside the candidate and validate signer authorization and every bound digest. None of these controls is implemented or tested by this assessment.

The attestation trust anchor and production release Trust Set are distinct trust domains unless an explicit owner decision says otherwise. The runtime may read operator-controlled trust inputs only; it must not write Trust Set contents or access signing credentials. Release signer authorization remains separately governed. Who approves the attestation signer, controls its trust anchor, and validates identity must be assigned by an explicit decision; no person/provider is selected here.

## 6. P04-02C implementation/source assessment

### 6.1 Step 1: artifact-wide Composer policy

**VERIFIED (source):** `bootstrap/release_integrity.php` contains `validateProductionComposerGraph()` and recursive `discoverComposerManifests()` logic. It discovers candidate `composer.json` files recursively, permits only root or `vendor/**/composer.json` canonical locations, checks inventory membership, sorts manifest paths, rejects links/reparse points/out-of-root and ambiguous/case-colliding paths, reads manifests as inert JSON, and rejects malformed/duplicate-key/unsupported or prohibited Composer metadata. It does not execute package code. Development-mode verification exits before production-only policy enforcement.

**VERIFIED (tests/source):** `tests/Unit/ReleaseIntegrityVerifierTest.php` includes fixture cases for clean root and nested manifests; root/nested scripts; plugin grants and plugin packages; PSR-4, classmap, `autoload.files` and unsupported autoload metadata; malformed/duplicate-key manifests; directory/canonical-path placement; unexpected nested location; and unreadable nested manifest. Prior completion evidence records 74 tests / 988 assertions / 3 skips and PHP lint pass on Windows 10.0.26200, PHP 8.4.27, PHPUnit 11.5.57; 3 symlink fixture skips were due to local Windows symlink limitations, while the junction fixture passed. These are prior reported results, not rerun here.

**Gap:** fixture pass is not real production candidate acceptance. The readiness report continues to record `inventory_policy_unavailable` when complete inventory policy/evidence is unavailable. No candidate exists proving that actual production manifests, lock, installed packages, and generated metadata comply with DENY ALL. The scanner's presence and test result do not resolve dependency closure or generated-loader parity.

### 6.2 Step-by-step independent progress

| P04-02C step | What is established / safe work | Blocker and status |
|---|---|---|
| 1. Artifact-wide Composer policy | Recursive verifier and focused disposable-fixture coverage are present; documented above. | Implementation evidence exists; integrated candidate evidence remains missing. Do not repeat tests without a gap/regression. |
| 2. Dependency constraint closure | Can specify graph schema, exact source inputs, expected edges, platform facts, malformed-input behavior, and conformance vectors without executing a parser. | **BLOCKED BY PARSER DECISION** (-02), no approved production manifest/lock/installed graph, and source/lock mismatch: Runtime requires Audit Logs `^0.1.0` while historical lock/installed Runtime metadata omit that edge; root's separate Audit Logs requirement does not repair the Runtime edge. Parser/graph implementation requires separate authorization. |
| 3. Generated Composer loader verification | Can prepare a non-executing specification and negative fixture design for PSR-4, classmap, `autoload.files`, root/package maps, development leakage, consistency, identity binding, and fail-closed conditions. | Exact expected production maps depend on Step 2's approved graph and a coherent generated production loader set. Current development metadata reports `dev:true` and includes test/Core and Project Generator paths. **Specification is safe; implementation and candidate evidence are blocked** by ordered dependency and separate implementation authorization. |
| 4. Source allowlist and artifact assembler | Can document path inventory/evidence requirements and assess existing helper semantics. | Current `prepareProductionArtifact()` is an exclusion-based recursive copy, not an application source allowlist; excludes `.git`, `.github`, `node_modules`, `storage`, `tests`, `.env*`, and selected root files, but does not apply nested `.gitattributes`. It copies supported files broadly. Exact allowlist membership depends on selected packages/graph and runtime paths. No assembler change/build authorized. |
| 5. Provenance/reproducibility | Can specify identity/digest relationships based on approved BUILD-06 and attestation design. | Actual provenance requires immutable source/Profile identity, finalized inputs, candidate digests, deterministic build evidence, verifier/parser identity, and deferred signer/CI trust (-04); no production signing authorized. |
| 6. Integrated P04-02C candidate verification | No real candidate is evidenced. Existing synthetic disposable fixtures are local test evidence only. | **BLOCKED** by coherent approved manifest/lock/installed graph, Steps 2–5, `inventory_policy_unavailable`, separately authorized Composer/Vendor preparation, and signer/CI evidence where required. No candidate may be assembled here. |
| 7. P-04 independent review readiness | A gap map can be maintained; this assessment updates evidence distinctions only. | Requires complete P04-02C evidence, hosted CI and independent review, production artifact/signing/Trust Set, platform and host evidence. Not ready; P-04 remains NO-GO. |

### 6.3 Artifact preparation helper and path risks

**VERIFIED (source):** `prepareProductionArtifact(sourceRoot, destinationRoot)` requires a new destination outside the repository/source, creates a staging directory, copies supported regular files, excludes the fixed root/path list described above, rejects `.env*`, links/reparse points and unsupported objects, excludes the root release manifest, and rejects unapproved bootstrap caches. It then scans inventory and validates the production graph before publishing the destination. Its error path removes only its own temporary staging directory; this helper was not invoked.

The helper is an exclusion-based copier, not an explicit source allowlist. It does not consume nested package `.gitattributes`. Copy enumeration uses filesystem order; inventory output is sorted later. **Inference/risk:** because copy precedes the final inventory scan, a case-insensitive destination collision could be obscured or fail during copy before canonical collision evidence is produced. This requires a safe preflight design/test; it is not claimed as an observed exploit. Candidate isolation and destination checks are source-level only; no build was executed. File integrity is intended to be covered by inventory hashes and signed manifest, but no production signature/provenance exists.

## 7. Dependency and blocker map

```text
Step 1 recursive policy scanner [implemented; fixture evidence recorded]
                 |
                 v
Step 2 graph closure [parser decision -02 + coherent graph inputs + separate implementation authorization]
                 |
                 v
Step 3 generated loader verification [Step 2 output + production loader; implementation authorization]
                 |
                 v
Step 4 source allowlist/assembler [approved package/graph/runtime path set + implementation authorization]
                 |
                 v
Step 5 provenance/reproducibility [candidate identity + deterministic build + signer/CI decision -04]
                 |
                 v
Step 6 integrated candidate [complete inventory + manifest/lock/vendor/loaders + authorized preparation/signing]
                 |
                 v
Step 7 independent P-04 review [hosted CI + production/host/platform evidence + independent reviewer]
                 |
                 v
P-06 runtime acceptance [later R4 position; host/runtime/worker/OPcache evidence]
```

This diagram describes dependencies, not a change to R4. Recovery evidence under R1-05/N18 cannot be inferred from an unchanged pointer; it depends on a previously fully verified candidate and its own direct recovery evidence.

## 8. Safe progress, approvals, and risks

### Safe to specify/document

- Parser source-integrity evidence checklist and conformance vectors; no candidate selection or parser execution.
- Dependency graph input/output model and the Runtime-to-Audit-Logs mismatch; no closure claim.
- Generated loader verification specification using inert metadata; no autoloader execution or generated-file edits.
- Source-path allowlist questions and existing copier gap analysis; no candidate assembly.
- BUILD-06 identity/digest/provenance binding requirements; no signing.
- CI role and evidence requirements; no workflow or identity changes.

### Requires an owner decision or separate authorization

- Parser pin and source integrity: OD-P04-VERIFIER-02 remains deferred.
- CI/runner/signer/trust arrangement: OD-P04-VERIFIER-04 remains deferred.
- Any parser/verifier/assembler implementation: separate implementation authorization, even where design decisions already have bounded approval.
- Composer execution, package download/installation, root manifest/lock changes, Vendor generation, production artifact assembly, production signing, Trust Set changes, hosted workflow initiation/settings/secrets, deployment/release switching, or host permission changes: separate authorization as applicable; prohibited by this assessment.
- Exact production source allowlist membership: requires approved production package/graph and verified runtime path evidence; BUILD-05 approval alone does not establish these facts.

### Principal unresolved risks

1. Parser archive/source identity and compatibility are unverified.
2. No coherent production graph exists; Runtime-to-Audit-Logs edge mismatch is unresolved.
3. `inventory_policy_unavailable` prevents complete inventory acceptance.
4. Existing development loader contains development/test paths and cannot stand in for a production loader.
5. Exclusion-based copier and absent application allowlist leave source selection incomplete.
6. No reproducible production candidate, provenance attestation, authorized signer, or independently provisioned attestation trust anchor exists.
7. Workflow source is untracked and has no hosted result; mutable action tags and no signer identity evidence limit reproducibility/trust.
8. Linux and production-host filesystem behavior are not established by Windows fixture evidence.
9. P-04 host/runtime write controls, worker/OPcache lifecycle and P-06 evidence remain external to local fixtures.

## 9. Recommended next sequence

1. **Next bounded task (recommendation):** prepare a documentation-only, non-executing generated Composer loader verification specification, listing required inputs, canonical path/map rules, development leakage cases, identity binding, and fail-closed outcomes. Use current source/fixture evidence as references; do not finalize production expected maps before Step 2 and do not edit implementation. This advances only specification work and does not alter the approved sequence.
2. Obtain explicit owner resolution/evidence for OD-P04-VERIFIER-02 and OD-P04-VERIFIER-04 through the established decision process; this assessment does not edit the register or change their status.
3. Request distinct implementation/operational authorizations for any parser/verifier changes, package acquisition, Composer/Vendor production build, CI identity/signing, candidate assembly, and production evidence.
4. Execute the P04-02C internal steps in their existing order only after prerequisites; collect independent evidence before acceptance review.

## 10. Explicit security gates and authorization boundary

- Production Composer policy: **DENY ALL — NO EXCEPTIONS**. No scripts, plugins, plugin autoload execution, verifier dependency exemption, or metadata sanitization.
- No Composer CLI, package code, plugin code, autoloader, or application code was executed by this assessment.
- No plugin installation, activation, execution, or automatic migration is enabled or authorized.
- No unsigned/untrusted attestation, untrusted publisher, stale result, or mismatched candidate may be accepted.
- No production runtime signing credential access or Trust Set write is permitted by this assessment; runtime remains a reader of operator-controlled trust input.
- No host-process PHP sandbox claim is made.
- No production readiness or acceptance claim is made.
- No tests, Composer commands, downloads, implementation, CI changes/runs, keys, Trust Set, database/migrations, artifact assembly/signing, deployment, release switch, Git staging/commit/push/reset/clean/stash, or history changes were performed.

## 11. References inspected

Repository references, read-only inspection date 2026-11-30:

1. `docs/architecture/phase17-consolidated-owner-decision-register.md` (including §§16–18).
2. `docs/architecture/phase17-deferred-verifier-owner-decision-package.md`.
3. `docs/architecture/phase17-deferred-verifier-evidence-assessment.md`.
4. `docs/architecture/phase17-isolated-dependency-verifier-owner-decision-package.md`.
5. `docs/architecture/phase17-isolated-dependency-verifier-owner-approval-sheet.md`.
6. `docs/architecture/phase17-composer-constraint-evaluator-assessment.md`.
7. `docs/architecture/phase17-p04-02c-gap-resolution-implementation-plan.md`.
8. `docs/architecture/phase17-production-build-profile.md`.
9. `docs/architecture/phase17-p04-final-readiness-report.md`.
10. `docs/architecture/phase17-plugin-security-execution-architecture.md`.
11. `bootstrap/release_integrity.php`; `tests/Unit/ReleaseIntegrityVerifierTest.php`.
12. `.github/workflows/phase17-p04-security.yml`; `.gitattributes`; `packages/core/plugin-runtime/.gitattributes`.
13. `project-management/reports/Laravel-Master-Core-Plugin-System-Implementation-Progress.md`.
14. `project-management/reports/Stage-17-Master-Completion-and-Acceptance-Report.md`.

No Owner Decision Register entry, decision status, approved R4 order, implementation code, configuration, or protected project state was changed.

The follow-on [P04-02C Step 3 Generated Composer Loader Verification Specification](phase17-generated-composer-loader-verification-specification.md) refines non-executing map-verification requirements and the test matrix. It does not establish production maps or Step 3 acceptance; Step 2 and candidate prerequisites remain in force.

The [Step 3.1 Static Parser Design](phase17-generated-loader-static-parser-design.md) specifies candidate approaches, restricted syntax, symbolic path resolution, rejection behavior, and 16 fixture cases. It is documentation only; OD-P04-VERIFIER-02 and Step 2 remain unresolved.

The [Step 3.2 Final Static Parser Contract](phase17-generated-loader-static-parser-contract.md) accepts only exact symbolic `dirname(__DIR__)` and `dirname($vendorDir)` preamble forms without invoking PHP; arbitrary calls remain rejected. It defines version-scoped grammar and 18 fixture cases. No universal Composer compatibility or implementation acceptance is claimed.

The [Parser Acquisition and Integrity Authorization Package](phase17-parser-acquisition-integrity-authorization-package.md) and [Owner Approval Sheet](phase17-parser-acquisition-integrity-owner-approval-sheet.md) record 3.5.2/3.6.0 evidence and seven separate owner gates. Neither version is approved for parser use; 3.6.0 is selected solely as Review Candidate and OD-P04-VERIFIER-02 remains DEFERRED.

Owner decision update — 2026-11-30: the owner selected `composer/semver` 3.6.0 solely as the Review Candidate; 3.5.2 is not selected. This does not verify or approve the parser, and OD-P04-VERIFIER-02 remains DEFERRED. The source/archive evidence gaps and all acquisition/execution limits remain; see the [authorization package](phase17-parser-acquisition-integrity-authorization-package.md) and updated [approval sheet](phase17-parser-acquisition-integrity-owner-approval-sheet.md).
