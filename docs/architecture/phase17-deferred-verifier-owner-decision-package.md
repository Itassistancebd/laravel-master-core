# Part 17 — Deferred Verifier Owner Decision Package

**Project:** Laravel Master Core — Part 17 / P04-02C
**Assessment date:** 2026-11-30
**Disposition:** Documentation and evidence assessment only. OD-P04-VERIFIER-02 and OD-P04-VERIFIER-04 remain **DEFERRED**. This package does not select a parser, CI provider, runner, signer, trust anchor, or owner decision outcome.

## Executive decision summary

Two owner questions remain deferred:

1. **OD-P04-VERIFIER-02 — Parser pin, source integrity, and supply-chain evidence.** The previous assessment observed `composer/semver` 3.5.2 as a candidate, not an approved parser. A current Packagist page now lists 3.6.0. Neither listing, a displayed source reference, nor an advisory count establishes the exact release bytes, source-to-archive relationship, publisher identity, or compatibility for this verifier. No parser version should be approved until the immutable identity, provenance, digest, licensing, runtime dependencies, PHP compatibility, and conformance evidence are independently established.
2. **OD-P04-VERIFIER-04 — CI identity, attestation signer, and trust anchor.** Existing design direction requires logically separated responsibilities; actual provider, runner identity, workflow permissions, signer, credential custody, trust anchor, and hosted execution evidence remain absent. No CI deployment option is selected here.

**Recommendations:** Defer VERIFIER-02 until the evidence gate in §2 is complete; do not treat either 3.5.2 or 3.6.0 as approved. For VERIFIER-04, preserve the approved logical role separation but defer operational identity selection until provider/runner/signer evidence and authorization are available. The prior verifier decision package recommends separation and independently verifiable trust, but does not recommend a particular runner deployment model; this package does not fill that gap with an assumed provider choice.

## Current decision and project status

- OD-P04-VERIFIER-01: **OWNER APPROVED** — isolated verifier architecture and trust boundary, limited to its recorded design scope; implementation is not authorized.
- OD-P04-VERIFIER-03: **OWNER APPROVED** — versioned deterministic attestation design and complete binding, limited to its recorded design scope; implementation/signing is not authorized.
- OD-P04-VERIFIER-02: **DEFERRED** — no parser pin selected.
- OD-P04-VERIFIER-04: **DEFERRED** — no operational CI/signer/trust arrangement selected.
- OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS**. No exception is created for the verifier or any dependency. The verifier remains outside the production application artifact. Do not place `composer/semver` in that artifact or ignore its script metadata.
- OD-P04-BUILD-01 through OD-P04-BUILD-06 remain owner-approved within their recorded scopes. The approved R4 order is unchanged.
- P04-02C remains **NOT ACCEPTED**. P-04 remains **NO-GO**. P-06 acceptance is not established; plugin activation/execution remain disabled.

## 1. OD-P04-VERIFIER-02 — Parser pin, source integrity, and supply chain

### A. Candidate identity: observed versus verified

| Identity question | Current evidence | Classification |
|---|---|---|
| Previously observed candidate | The Composer Constraint Evaluator Assessment records `composer/semver` 3.5.2 as an observed assessment candidate. It is not approved. | Previously observed; not an approved parser |
| Current published-version listing | On this assessment date, Packagist displayed 3.6.0 as the current package version (published 2026-10-29). This is a time-bound registry listing and does not replace the prior 3.5.2 candidate review. | Available registry observation; not independently verified release evidence |
| Verified release/tag for 3.5.2 | No tag signature or immutable release identity was independently validated in this task. The existence of a Packagist version entry is not that validation. | Missing |
| Verified source commit for 3.5.2 | No immutable upstream commit was independently authenticated against a trusted publisher identity in this task. | Missing |
| Verified distribution archive | No official archive was obtained or inspected. No archive was downloaded. | Missing |
| Independently verified SHA-256 | No archive bytes were acquired and hashed; no digest is claimed. | Missing |
| Source-to-distribution relationship | No reproducible correspondence between release source and official archive was established. | Missing |
| Approved parser | Neither 3.5.2 nor 3.6.0 is approved for parser use. The owner selected 3.6.0 solely as Review Candidate. | No approved parser; decision remains DEFERRED |

Packagist currently lists 3.6.0 (published 2026-10-29) and reports zero package advisories; the [GitHub repository advisory page](https://github.com/composer/semver/security/advisories) displayed no published advisories at inspection time. These are time-bound public database observations, not an independent audit, a version-specific signed statement, or evidence that no undisclosed vulnerability exists. No local Composer audit was run. The [Packagist package record](https://packagist.org/packages/composer/semver) also documents the library's general API/normalization purpose and MIT license; this page is registry metadata, not proof of release provenance or archive integrity.

### B. Evidence required before parser approval

| Required evidence | Status | Evidence and remaining gap |
|---|---|---|
| Immutable source commit or release identity | **Missing** | Candidate 3.5.2 is recorded historically; its immutable identity/signature was not independently verified here. Current 3.6.0 listing does not select a new candidate. |
| Official distribution archive identity | **Missing** | No archive downloaded or inspected; no exact URL/filename/size captured. |
| SHA-256 digest | **Missing** | No archive bytes hashed and no digest supplied by an independently trusted channel. |
| Source-to-distribution relationship | **Missing** | No reproducible archive build, signed source tag, or provenance chain verified. |
| Release provenance and publisher identity | **Previously observed, not independently verified** | Packagist associates the package with the Composer Semver repository and lists maintainers. Registry metadata does not independently authenticate publisher identity or the release process. |
| License/redistribution | **Previously observed, not independently verified** | The prior assessment observed MIT licensing in the upstream manifest/package record. Exact candidate archive license text and redistribution obligations still require review. |
| Runtime dependencies | **Previously observed, not independently verified** | Prior assessment recorded PHP as the declared runtime requirement for 3.5.2. Exact selected release metadata and any bundled/runtime dependencies must be rechecked against verified bytes. |
| PHP compatibility | **Previously observed, not tested** | Declared PHP compatibility was observed, but no isolated verifier supported-PHP matrix test was run. Declared compatibility does not prove runtime behavior. |
| Parser API and grammar compatibility | **Previously observed, not tested** | Public package documentation describes version normalization, constraint parsing/satisfaction, and interval operations. No candidate code was inspected or tested here, and this API alone does not prove graph closure. |
| Composer grammar/conformance vectors | **Missing** | No tests against an explicitly approved Composer compatibility target have been run. |
| Security advisories/known vulnerabilities | **Available public observations; incomplete** | Packagist reported zero advisories and GitHub showed no published repository advisories at inspection. No independent advisory database review, code audit, or vulnerability assessment was performed. |
| Reproducibility/source integrity | **Missing** | No reproducible source/archive build, clean-room comparison, signed provenance, or independent digest verification exists. |

The exact candidate review must establish package identity, parse API, license and dependencies from the verified bytes, not from a mutable registry summary alone. The earlier warning against automatic version drift remains historical context: the owner has now explicitly selected 3.6.0 solely as the Review Candidate. This selection does not establish parser approval or evidence sufficiency.

### C. Parser evaluation and conformance criteria

For whichever exact version is later proposed, controlled conformance evidence must cover:

- Caret and tilde constraints, including partial versions and boundary behavior.
- Wildcard and partial-version constraints.
- Comparison operators, combined comparator ranges, and comparison boundaries.
- AND/OR precedence and multiple OR alternatives.
- Hyphen ranges, including partial endpoints.
- Stability suffixes/flags, prerelease ordering, and minimum-stability interactions where applicable.
- Branch aliases and normalized branch versions where the production graph uses them.
- Multiple combined constraints and interval intersection/subset behavior.
- Invalid, malformed, unsupported, ambiguous, and extreme/boundary version inputs, all failing closed.
- PHP platform constraints against an explicit, approved platform version; required extensions and other virtual platform packages need graph-level validation against recorded platform facts.
- Differential vectors against the approved Composer version/semantics. The parser does not invoke the solver and must not be claimed to reproduce all solver behavior.

A Semver parser can parse/compare versions and evaluate supported constraints; it does not select a package graph, prove root/transitive closure, resolve every `provide`/`replace`/alias/conflict relationship, establish lock/installed parity, validate source-to-lock edges, or prove generated loader equivalence. These remain verifier responsibilities under approved OD-P04-BUILD-04.

### D. Parser alternatives and recommendation

| Option | Security and supply-chain | Compatibility and maintenance | Cost and disposition |
|---|---|---|---|
| Select a verified pinned `composer/semver` release for the isolated verifier | Third-party parser code executes; mitigations require reviewed immutable source, independently verified archive digest/provenance, restricted isolated execution, no Composer CLI/scripts/plugins/autoload, and no arbitrary package code. Does not enter production artifact under DENY ALL. | Best prospect for Composer-oriented syntax compatibility, but still requires version-specific conformance vectors and graph logic outside the library. Upgrades must repeat evidence. | Moderate evidence/review cost and lower grammar-maintenance cost. **Recommended only after all evidence gates pass; no current version qualifies.** |
| Develop and maintain a first-party complete Composer-compatible evaluator | Avoids adopting this parser package, but custom parser defects could produce false acceptance; internal source review and strict testing required. | Full grammar, normalization, stability, alias, platform and interval behavior must track the approved Composer compatibility target indefinitely. | Highest initial and continuing cost. Existing Runtime subset is not sufficient and must not be relabeled complete. |
| Continue deferring parser selection | No new parser supply-chain code enters the verifier; the production policy remains unaffected. | No parser compatibility claim can be made; closure implementation remains blocked or must await another approved method. | Lowest immediate risk/cost, but delays P04-02C graph evidence. Appropriate current disposition until evidence is complete. |

**Assessment recommendation:** Keep OD-P04-VERIFIER-02 **DEFERRED**. Do not approve 3.5.2 or substitute 3.6.0 based on registry recency. Reconsider an exact pin only after independent source/archive/provenance/digest evidence, licensing/dependency review, supported-PHP compatibility, and conformance vectors are complete. This recommendation is not an owner decision.

### E. Owner decision record — remain deferred

The owner decision remains **DEFERRED**. The future decision options are:

- ☐ **APPROVE** an exact parser version only after every evidence gate is supplied and reviewed. Version, immutable commit, archive digest and conditions must be written into the register.
- ☐ **DEFER** parser selection pending the evidence in §1.B and conformance evidence in §1.C. This remains the current register disposition, recorded 2026-11-30.
- ☐ **REJECT** the proposed `composer/semver` candidate and require another option.

No outcome is selected for the owner by this package. All choices are intentionally unchecked; the current register disposition remains DEFERRED until a new explicit owner response.

## 2. OD-P04-VERIFIER-04 — CI identity, attestation signer, and trust anchor

### A. Separate responsibilities and trust boundaries

| Role | Permitted responsibility | Must not be inferred or granted |
|---|---|---|
| Candidate-input owner/build process | Supplies immutable candidate, inventory, profile/source identity, manifest, lock, installed graph, loader metadata, and platform facts. Actual production input custodian is not established. | No authority to make a candidate pass by changing verifier results or attestation trust. |
| CI runner | Executes the approved isolated verifier on declared immutable inputs and captures invocation/environment identity. | No production signing key, Trust Set write access, release-pointer authority, deployment privilege, or arbitrary package execution. |
| Isolated dependency verifier | Checks exact candidate graph, constraints, platform facts, source/lock consistency, and loader equivalence; emits deterministic result. | No Composer CLI, production application autoload, package scripts/plugins, or arbitrary discovered package code. |
| Attestation signer | Signs only a validated successful verifier invocation and exact input/result digests after checking authorization and runner identity. | Must not sign caller-supplied/unbound results, unrelated candidates, failures, or stale runs. Private keys must not be in repository or production runtime. |
| Independent attestation verifier/reviewer | Validates schema, signature, signer authorization, input digests, candidate/profile/source/mode binding, and trust-anchor identity; reviews verifier correctness/evidence. | Must not assume signature validity proves verifier correctness or accept opaque provider output. |
| Production release signer | Performs separately authorized release signing under existing operator policy. | Must not be collapsed into attestation signing for convenience; a dependency attestation is not a release signature. |
| Production runtime | Verifies release/inventory according to its approved trust inputs. | Must not modify Trust Set, signer credentials, immutable release artifacts, or gain CI/signing/deployment authority. |

Existing OD-P04-02B-R4 owner authority approval specifies role-based authority, logically separate responsibilities, and no named assignments; it separately locates the operator-controlled Trust Set outside the release and makes runtime access read-only, and separates release signing from runtime. It does **not** specify whether one person may hold multiple roles. This package does not infer that overlap is allowed: people/identities must remain logically permission-separated, and any human role overlap needs explicit owner clarification before assignment. Actual identities and host permissions remain unverified.

Trust flow remains a proposal, not an assignment: the authorized build process supplies a candidate; an approved runner executes the verifier; a separate validation path checks the result; an authorized attestation signer signs the exact result; an independent consumer verifies the signature against an independently provisioned trust anchor. The production release signer and production runtime remain outside the verifier's signer trust chain except for consuming separately authorized evidence.

### B. Attestation signer requirements

The signer should be separate from the CI runner unless a future owner decision explicitly approves an alternative that preserves logical and technical separation. Signing authorization must be established by protected workload identity or a separately controlled policy; caller-supplied identity text is insufficient. Before signing, the signer must validate a cryptographically bound verifier invocation, immutable input digests, successful complete graph result, approved profile/source/mode, verifier/parser identity, and freshness/replay token. The attestation must be rejected if candidate, manifest, lock, inventory, installed graph, loader, profile, source revision, platform facts, or tool identity differs.

Key custody must be outside the repository and production runtime, least-privilege, auditable, and governed by owner-approved rotation, revocation, and compromise response. Revocation must invalidate later verification of affected signatures according to policy; stale and replayed results must fail. Independent verification must validate the canonical schema, signature, signer authorization and all bound digests using a trust anchor sourced independently from the candidate. A valid signature authenticates the statement to the extent the signer and trust anchor are sound; it does not prove that the verifier or its code is correct.

None of these signer requirements is implemented or authorized by this assessment. No keys, credentials, Trust Set entries or signer configuration are created or changed.

### C. CI identity and signer deployment options

| Option | Least privilege/isolation | Identity and supply-chain assumptions | Reproducibility and burden | Assessment |
|---|---|---|---|---|
| Self-hosted controlled runner | Can use a controlled, disposable image and tightly scoped input access; needs hardened host, isolation, patching and clean job teardown. | Trust shifts to host administrators, runner registration, image provenance and local credential handling. No such runner identity or host evidence is recorded. | Potentially reproducible with pinned images/toolchain; substantial operation and independent host evidence. | Not selected; evaluate only with runner/host identity and isolation evidence. |
| Hosted CI runner with verifiable workload identity | Ephemeral hosted workers may reduce persistent host state; exact permissions, job isolation and identity token scope must be verified. | Trust depends on provider, workflow source/permissions, runner image, identity issuer and credential exchange. No provider identity or hosted result is established here. | Reproducibility requires pinned toolchain/image and logged environment; provider updates and workflow governance remain operational dependencies. | Not selected; do not assume provider identity is trustworthy without evidence. |
| Separately operated signer service | Keeps private signing material outside ordinary runner processes and can enforce invocation/input policy. | Adds service operator, API, identity exchange, availability, signer policy and audit-log trust; service must refuse unbound/caller-supplied results. | Requires service operation, protected credentials, independent verification, key lifecycle and recovery processes. | A possible signer boundary, not approved or configured. |
| Defer signer deployment pending evidence | Avoids introducing an unqualified signing identity or trust anchor; unsigned fixture results cannot be accepted as trusted production evidence. | No new signer/CI trust assumption. Existing hosted workflow remains source-only evidence. | Lowest immediate operational burden but leaves attestation authenticity and P04-02C acceptance blocked. | **Recommended current status:** maintain DEFERRED until concrete provider, runner, signer, trust-anchor and permission evidence is presented. This is not approval of an eventual provider. |

The prior decision package recommends separate least-privilege runner, signer and independent verifier roles; distinct attestation and production-release signing; a verifiable runner identity; an independently governed trust anchor; and rejection of unsigned or opaque results. It does not select one of the runner deployment options above. That provider/runner selection remains an explicit evidence gap.

### D. Evidence matrix for CI and signer decision

| Evidence item | Status | Existing evidence and gap |
|---|---|---|
| Logical role separation | **Available as approved design** | Existing operator authority approval calls for role-based authority and logically separate responsibilities, with no named assignments. It does not define human role overlap. |
| Candidate-input custodian | **Missing** | No actual production candidate or approved production build custody identity. |
| CI provider | **Missing** | No provider selected/qualified for this verifier. |
| Runner identity and workload identity | **Missing** | No runner identity, issuer, subject/claim mapping, job identity evidence or identity-verification process. |
| Workflow definition | **Available as source evidence only** | P04-02E workflow is documented/implemented in the project, but hosted GitHub Actions results remain pending. This does not prove this verifier workflow's identity trust. |
| Workflow permissions/secrets | **Missing** | No verifier-specific permissions, secrets, environments or protected settings are approved; no settings were inspected or changed in this documentation task. |
| Attestation signer | **Missing** | No signer identity, signing mechanism, invocation policy or private-key custody evidence. |
| Trust anchor | **Missing** | No verifier-attestation trust anchor or independent distribution/rotation/revocation evidence. Existing release Trust Set policy does not automatically approve an attestation trust anchor. |
| Replay/staleness and candidate binding | **Approved design requirement; implementation missing** | OD-P04-VERIFIER-03 approves complete digest binding and rejection of missing/stale/ambiguous/mismatched evidence; no schema or runtime verifier exists. |
| Production release-signer separation | **Available as approved policy direction** | Existing operator authority policy separates release signing from runtime; verifier attestation signer role and credentials are not established. |
| Independent verification | **Approved design direction; evidence missing** | VERIFIER-01/03 require reviewable deterministic result and bound attestation; no independent verifier implementation or review has occurred. |
| Hosted workflow execution result | **Missing** | Readiness and completion reports state hosted P04-02E evidence is pending. No hosted result is claimed for this task. |

### E. Separate owner authorization still required

Before operational deployment, obtain explicit authorization for the CI provider and runner identity; workflow source and permissions; workload identity and credential exchange; secrets and secret handling; attestation signer identity and responsibilities; signing mechanism and custody; attestation trust anchor and its independent distribution; rotation, revocation and compromise response; hosted workflow changes/results; and any Trust Set changes. Also resolve whether any human may hold multiple named roles while preserving the approved logical separation. No such authorization is present here.

### F. Owner decision record — remain deferred

The owner decision remains **DEFERRED**. Future decision options are:

- ☐ **APPROVE** a defined CI/signer trust architecture only after the provider, runner identity, permissions, signer policy, trust anchor, role separation, custody, and evidence are concrete and reviewed.
- ☐ **DEFER** pending that evidence and separate authorization. This remains the current register disposition, recorded 2026-11-30.
- ☐ **REJECT** the proposed CI/signer architecture.

The package recommendation supports logical role separation and independently verifiable trust, but not a specific CI provider/runner selection. All choices are intentionally unchecked; the current register disposition remains DEFERRED until a new explicit owner response.

## Cross-decision consistency and authorization boundary

- OD-P04-VERIFIER-01 and OD-P04-VERIFIER-03 remain owner-approved design scopes; neither authorizes implementation.
- OD-P04-VERIFIER-02 and OD-P04-VERIFIER-04 remain **DEFERRED**. The deferred decisions are not recast as rejected or approved.
- OD-P04-COMPOSER-01 remains literal **DENY ALL — NO EXCEPTIONS**. The verifier and its dependencies receive no production artifact exception. Composer scripts, plugins, and plugin autoload remain prohibited.
- The verifier remains outside the production application artifact. Its execution boundary does not permit package metadata to be sanitized, ignored, or executed.
- Attestation binding and per-edge results remain separate from dependency-closure implementation and generated-loader verification. A valid signature does not prove verifier correctness.
- The Runtime-to-Audit-Logs `^0.1.0` mismatch remains unresolved; future authorized verifier evidence must detect it, and any correction requires its own authorization.
- No Composer commands, downloads, package installation, parser/verifier execution, code changes, Vendor edits, CI/key/Trust Set changes, database/migration operations, candidate assembly/signing, deployment, release switching, or plugin activation/execution occurred.

P04-02C remains **NOT ACCEPTED**. P-04 remains **NO-GO**. P-06 acceptance is not established.

## Owner decision choices

### OD-P04-VERIFIER-02

- ☐ APPROVE an exact verified parser and record immutable identity plus all required evidence.
- ☐ DEFER pending complete independent integrity, licensing, compatibility and conformance evidence. **Current owner decision.**
- ☐ REJECT the proposed candidate.

### OD-P04-VERIFIER-04

- ☐ APPROVE a defined, evidenced CI/signer/trust architecture and separately authorize its concrete operational changes.
- ☐ DEFER pending provider, runner, signer, trust-anchor, permission and custody evidence. **Current owner decision.**
- ☐ REJECT the proposed architecture.

No decision is marked approved by these checkboxes. Any change requires a new explicit owner response and register update.

## References

- [Owner Decision Register §18](phase17-consolidated-owner-decision-register.md#18-isolated-dependency-verifier-owner-decisions-recorded-2026-11-30)
- [Isolated Dependency Verifier Owner Decision Package](phase17-isolated-dependency-verifier-owner-decision-package.md)
- [Isolated Dependency Verifier Owner Approval Sheet](phase17-isolated-dependency-verifier-owner-approval-sheet.md)
- [Composer Constraint Evaluator Assessment](phase17-composer-constraint-evaluator-assessment.md)
- [P04-02C Gap Resolution Implementation Plan](phase17-p04-02c-gap-resolution-implementation-plan.md)
- [Production Build Profile](phase17-production-build-profile.md)
- [Phase 17 Security Execution Architecture](phase17-plugin-security-execution-architecture.md)
- [P-04 Final Readiness Report](phase17-p04-final-readiness-report.md)
- [composer/semver package record on Packagist](https://packagist.org/packages/composer/semver)
- [composer/semver repository security advisories](https://github.com/composer/semver/security/advisories)

## Follow-up evidence assessment

The read-only [Deferred Verifier Evidence Assessment](phase17-deferred-verifier-evidence-assessment.md) records current project and official-source evidence, limitations, and remaining parser/CI trust gaps. It preserves OD-P04-VERIFIER-02 and OD-P04-VERIFIER-04 as DEFERRED and authorizes no implementation.

The consolidated [Master Verifier and P04-02C Progression Assessment](phase17-master-verifier-and-p04-02c-progression-assessment.md) adds the source-integrity evidence matrix, CI/signer role analysis, and an ordered P04-02C dependency map. It does not change either deferred decision or authorize implementation.

Owner decision update — 2026-11-30: the owner selected `composer/semver` 3.6.0 solely as the OD-P04-VERIFIER-02 Review Candidate; 3.5.2 is not selected. The overall decision remains DEFERRED and the parser is not approved. The authoritative register §18.2 and [acquisition authorization package](phase17-parser-acquisition-integrity-authorization-package.md) record that download, installation, execution, Vendor modification and integration remain unauthorized.

The [Parser Acquisition and Integrity Authorization Package](phase17-parser-acquisition-integrity-authorization-package.md) and its [Owner Approval Sheet](phase17-parser-acquisition-integrity-owner-approval-sheet.md) separate candidate selection, acquisition, integrity review, execution, integration, and CI approvals. 3.6.0 is selected solely as the Review Candidate and remains unapproved for parser use; 3.5.2 is not selected; OD-P04-VERIFIER-02 remains DEFERRED.

