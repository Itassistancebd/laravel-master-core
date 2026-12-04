# Part 17 — Deferred Verifier Evidence Assessment

**Project:** Laravel Master Core — Part 17 / P04-02C
**Assessment date:** 2026-11-30
**Method:** Read-only repository inspection and public-source research. No package archive was downloaded; no Composer command, parser execution, test, implementation, CI change, or signing operation occurred.
**Decision status:** OD-P04-VERIFIER-02 and OD-P04-VERIFIER-04 remain **DEFERRED**.

## Executive summary

The project previously observed `composer/semver` 3.5.2 as an assessment candidate. It was never selected or approved. A current Packagist package page lists 3.6.0, reports zero advisories, and displays a source reference for that current version; the official Composer repository's current lock also records 3.6.0 and a source/dist reference. These are useful registry/repository observations, but neither establishes a verified release tag, publisher identity, official archive bytes, archive SHA-256, source-to-archive correspondence, or a conformance result for this project. GitHub's Semver releases page as rendered during this check showed release information through 3.5.0, not evidence verifying 3.5.2 or 3.6.0. Direct version-specific GitHub tag/blob pages could not be fetched by the available read-only research tool. Therefore no parser version qualifies for approval based on this assessment.

For CI and signer trust, repository evidence establishes the approved design principle of role-based authority with logically separate responsibilities and no named assignments. It does not choose a CI provider, workload identity, runner, signer, signer service, trust anchor, credential policy, or permission configuration. Existing project reports say the P04 workflow source exists but hosted Actions results are pending. There is no production candidate-bound verifier invocation or attestation evidence. No person/identity overlap is inferred from the general role-separation decision.

**Recommendations (not owner decisions):**

- Keep OD-P04-VERIFIER-02 **DEFERRED**. Do not approve 3.5.2 or automatically substitute the newer observed 3.6.0. Require an exact immutable release/source identity, archive and digest evidence, provenance, license/dependency review, supported-PHP validation, and version-specific Composer conformance evidence.
- Keep OD-P04-VERIFIER-04 **DEFERRED**. Preserve the role separation already approved, but do not select or trust a runner, CI provider, signer, or anchor until concrete identity, permission, custody, replay protection, and independent validation evidence is reviewed. The earlier decision package recommends role separation and independent trust but does not select a runner deployment option; this assessment does not fill that gap.

OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS**. No parser or verifier dependency may be exempted from the production application artifact policy. The verifier remains outside that artifact. OD-P04-BUILD-01 through OD-P04-BUILD-06 and approved R4 order are unchanged. P04-02C remains **NOT ACCEPTED**, P-04 remains **NO-GO**, and plugin activation/execution remains disabled.

## Scope and methodology

Inspected the current Owner Decision Register §18, the deferred and approved verifier decision packages, verifier approval sheet, Composer constraint assessment, P04-02C plan, Production Build Profile, security execution architecture, P-04 readiness report, and current progress/completion reports. Findings below classify what those documents directly state separately from public-source observations and technical inferences.

Public-source research was read-only and performed on 2026-11-30. Pages/APIs were viewed as text only; no source archive, package, or executable was downloaded. Failed or incomplete page retrieval is recorded rather than inferred through. Registry and hosting metadata are not treated as independent cryptographic verification.

### Classification key

- **VERIFIED:** Directly supported by inspected repository evidence or a directly observed official source for the narrow claim stated.
- **OBSERVED:** Reported by an authoritative project/source record, but not independently verified against underlying immutable bytes or a second trust path.
- **PARTIALLY VERIFIED:** Evidence supports part of a broader requirement only.
- **UNVERIFIED:** Evidence is insufficient to establish the claim.
- **UNKNOWN:** The information was not accessible or assessable in this review.
- **NOT APPLICABLE:** The requirement does not apply to the item under review.

## Sources and access record

### Repository sources

| Source | Access date | Direct evidence used |
|---|---|---|
| [Owner Decision Register](phase17-consolidated-owner-decision-register.md), §§15–18 | 2026-11-30 | VERIFIER-01/-03 approved within design scope; VERIFIER-02/-04 deferred; OD-P04-COMPOSER-01 deny-all; six Build decisions approved; operator authority policy says role-based authority, logically separate responsibilities, no named assignments; protected Trust Set outside release and runtime read-only; release signing separate from runtime. |
| [Deferred Verifier Owner Decision Package](phase17-deferred-verifier-owner-decision-package.md) | 2026-11-30 | Prior 3.5.2 candidate observation; prior evidence gaps; role/alternative assessment; no pin/provider selection. |
| [Isolated Verifier Owner Decision Package](phase17-isolated-dependency-verifier-owner-decision-package.md) and [Approval Sheet](phase17-isolated-dependency-verifier-owner-approval-sheet.md) | 2026-11-30 | Boundaries and approved/deferred scopes; parser is not a graph solver; attestation design binding; no implementation authorization. |
| [Composer Constraint Evaluator Assessment](phase17-composer-constraint-evaluator-assessment.md) | 2026-11-30 | Historical 3.5.2 assessment candidate, observed manifest facts, no approved parser, no package record in project lock, no installed parser source. |
| [P04-02C plan](phase17-p04-02c-gap-resolution-implementation-plan.md) and [Production Build Profile](phase17-production-build-profile.md) | 2026-11-30 | Current graph evidence: 147 installed entries, `dev:true`; Runtime source requires Audit Logs `^0.1.0`, but lock/installed Runtime metadata omit edge; no production candidate/profile-bound graph. |
| [Security Execution Architecture](phase17-plugin-security-execution-architecture.md), [P-04 readiness report](phase17-p04-final-readiness-report.md), and Part 17 progress/completion reports | 2026-11-30 | Activation/execution disabled; workflow source evidence but hosted CI pending; no actual production runner/signer/anchor evidence; P04-02C NOT ACCEPTED and P-04 NO-GO. |

### Official public sources

| Source URL | Access date | Exact observation | Classification and limitation |
|---|---|---|---|
| [Packagist composer/semver package page](https://packagist.org/packages/composer/semver) | 2026-11-30 | Page listed 3.6.0 with published date 2026-10-29, PHP requirement `^5.3.2 || ^7.0 || ^8.0`, MIT, maintainer names, and “Advisories: 0”; README describes version/constraint parsing and normalization. | **OBSERVED** registry metadata. It is not independent release provenance, an authenticated publisher statement, proof of exact archive bytes, or a security audit. The currently listed version is not approved. |
| [Official composer/semver GitHub repository](https://github.com/composer/semver) | 2026-11-30 | Repository description and README describe version comparison, parsing/validation, normalization and constraint interval APIs; README says behavior is constrained by PHP `version_compare` and backwards compatibility rather than strict SemVer. | **OBSERVED** public repository documentation, not conformance evidence for the exact candidate or full Composer solver equivalence. |
| [Official composer/semver GitHub releases page](https://github.com/composer/semver/releases) | 2026-11-30 | Rendered release content showed 3.5.0, its short commit `f7a296f`, and GitHub's “verified” release-commit signature indication; release notes mention constraint/RC fixes. The rendered page did not establish 3.5.2 or 3.6.0 release signatures. | **PARTIALLY VERIFIED** only for the page's 3.5.0 display. It does not authenticate either proposed candidate. |
| [Official composer/semver GitHub advisory page](https://github.com/composer/semver/security/advisories) | 2026-11-30 | Page displayed “There aren't any published security advisories.” | **OBSERVED**, time-bound public repository record only. It does not prove absence of undisclosed issues, advisories in other databases, or safety of a particular archive. |
| [Official Composer repository `composer.lock`](https://github.com/composer/composer/blob/main/composer.lock) | 2026-11-30 | Current main lock text includes `composer/semver` 3.6.0, source reference `d92543b7ede9c4ec6b59853cefb061e39866d2cf`, GitHub zipball URL using that ref, and empty `shasum`. | **OBSERVED** an upstream consumer's lock metadata. This is not a signed Semver release attestation, archive digest, or verification of tag/source relationship. |
| Version-specific GitHub tag/blob pages for `3.5.2` and `3.6.0`; GitHub API tag-ref endpoints | 2026-11-30 | Direct page/API retrieval through the available research tool returned cache/access errors. | **UNKNOWN** for exact tag object, tag signature, commit relationship, candidate `composer.json`, and `LICENSE` bytes. No attempt was made to download content through another path. |

## 1. OD-P04-VERIFIER-02 — Parser evidence matrix

| Evidence | Required assessment | Finding | Classification |
|---|---|---|---|
| Exact version | Selected immutable version | Historical project assessment observed 3.5.2; current Packagist lists 3.6.0. Owner subsequently selected 3.6.0 solely as the Review Candidate; no parser version is approved. | **OBSERVED** registry candidates plus owner candidate selection; approved parser **UNKNOWN** |
| Source commit | Immutable commit tied to selected version | Official Composer main lock displays a 40-character ref for 3.6.0. It is not independently authenticated as the selected release/tag. No verified 3.5.2 commit was established. | **OBSERVED** for 3.6.0 consumer lock only; candidate tie **UNVERIFIED** |
| Release tag | Tag identity and relationship to source | Releases page rendered a verified signature for 3.5.0, not the proposed versions. Specific 3.5.2/3.6.0 tag identity/signature was not retrieved. | **UNKNOWN** |
| Distribution archive | Official archive identity | A current Composer lock contains a GitHub zipball URL for 3.6.0; archive not acquired or inspected. No official 3.5.2 archive identity verified. | **OBSERVED** URL metadata only; bytes **UNKNOWN** |
| SHA-256 | Independent digest of exact archive | The 3.6.0 consumer lock's `shasum` field is empty. No archive bytes were downloaded or hashed. No SHA-256 is asserted. | **UNKNOWN** |
| Source-to-archive relationship | Same reviewed source and official archive | No archive/source reproducibility comparison, signed provenance, or authenticated digest chain. | **UNVERIFIED** |
| Publisher identity | Identify/authenticate publisher | Packagist lists maintainer names; GitHub releases page showed a verified signer for 3.5.0 only. No selected 3.5.2/3.6.0 signer identity was validated. | **PARTIALLY VERIFIED** as registry attribution; candidate publisher identity **UNVERIFIED** |
| Provenance | Build/release provenance | No provenance attestation for either candidate was inspected or verified. | **UNKNOWN** |
| License | Exact license and redistribution | MIT is shown on Packagist and documented in the prior assessment, but exact selected archive's license file was not retrieved. Redistribution obligations still require exact license review and applicable notices. | **OBSERVED**, candidate bytes **UNVERIFIED** |
| Runtime dependencies | Full runtime dependency declaration | Packagist/current Composer lock lists PHP as runtime requirement; 3.6.0 `composer.lock` also shows two development requirements (`phpstan/phpstan`, `symfony/phpunit-bridge`). This is metadata observation, not exact candidate archive validation. | **OBSERVED**, selected bytes **UNVERIFIED** |
| PHP compatibility | Intended isolated verifier PHP matrix | Declared PHP expression includes PHP 8, but no supported verifier PHP matrix was finalized or executed. A declared range is not runtime-test evidence. | **PARTIALLY VERIFIED** declaration only |
| Parser API | Constraint evaluation API | Official README describes `VersionParser::parseConstraints`, normalization/stability methods, `Semver::satisfies`, and interval operations. Exact candidate code/API has not been retrieved or executed. | **OBSERVED** documentation; version-specific API **UNVERIFIED** |
| Composer grammar | Required syntax and exact semantics | Docs/source observations indicate constraint parsing and intervals, but no version-specific test vectors/differential conformance were run. `composer/semver` states it follows SemVer where possible and retains Composer/PHP `version_compare` compatibility behavior. | **PARTIALLY VERIFIED** capability description only |
| Advisories | Time-bound known vulnerability records | Packagist showed zero package advisories; GitHub repo page showed no published advisories on 2026-11-30. No independent audit, other database review, or archive-specific scan. | **OBSERVED**, incomplete |
| Reproducibility | Rebuild/compare exact archive | No reproducible source checkout/archive build, digest comparison, or clean-room output comparison. | **UNKNOWN** |

### Parser conformance scope

If a parser candidate later qualifies for controlled testing, vectors must cover:

- Caret, tilde, partial-version, wildcard, comparison and combined comparator ranges.
- AND/OR combinations and precedence; Composer's documented legacy forms where present in approved inputs.
- Hyphen ranges, including partial endpoints.
- Stability suffixes and flags, prerelease ordering, branches, branch aliases, and normalization where used by the approved graph.
- Compound constraints and interval intersection/subset behavior.
- Invalid, malformed, ambiguous, unsupported, and boundary version inputs; all unsupported/ambiguous cases fail closed.
- PHP platform constraints and explicit platform facts; extension/system/Composer virtual packages require graph-level logic beyond generic version parsing.
- Differential compatibility vectors against the exact approved Composer compatibility target.

No conformance test was run here. The parser is not a dependency solver. Complete closure still requires verification of every root/transitive edge, selected package identities, aliases, `provide`/`replace`, conflicts, platform facts, lock/install parity, source-to-lock consistency, generated loaders, and exact Build Profile/candidate binding. Specifically, the Runtime source `require` on Audit Logs `^0.1.0` absent from locked/installed Runtime metadata must be detected directly; root-level presence of Audit Logs does not erase the edge mismatch.

### Parser alternatives and recommendation

| Option | Security/supply-chain | Compatibility/maintenance | Reproducibility/cost |
|---|---|---|---|
| A. Pin a verified `composer/semver` release | Executes reviewed third-party PHP in isolated verifier. Requires authenticated source, exact archive digest, source relationship, license/dependency review, no Composer CLI or package scripts/plugins/autoload, and no inclusion in production artifact. | Most direct Composer-oriented parser candidate; still not a full graph solver and needs exact-version conformance tests and controlled upgrades. | Moderate review/provisioning cost; lower parser maintenance. No version currently satisfies evidence gates. |
| B. First-party complete evaluator | Avoids this external parser package but introduces custom parser false-acceptance risk. | Highest compatibility and maintenance burden: grammar, normalization, stability, aliases, platforms, intervals, and differential test maintenance across target Composer versions. | High initial and recurring cost; no implementation authorized. |
| C. Continue deferring | No parser code/supply-chain dependency added; no production exception. | No closure claim or parser-backed implementation until evidence or an alternative is approved. | Lowest present operational risk; delays acceptance. |

**Recommendation:** Keep the current **DEFERRED** disposition. If a candidate is reconsidered, evaluate exact immutable provenance and bytes first, then API/PHP/conformance evidence; do not jump from the prior 3.5.2 observation to 3.6.0 based on registry recency. This recommendation is technical advice, not an owner decision.

**Owner options (all intentionally unchecked):** ☐ APPROVE an exact, evidence-qualified parser; ☐ DEFER (current register status); ☐ REJECT the proposed candidate. No outcome is selected here.

## 2. OD-P04-VERIFIER-04 — CI identity, signer, and trust-anchor evidence

### Role and trust-boundary matrix

| Role | Inputs / outputs | Required permissions | Trust assumptions | Prohibited permissions | Compromise impact |
|---|---|---|---|---|---|
| CI runner | Receives immutable candidate and declared profile/tool inputs; outputs invocation identity, logs, and verifier result. | Read exact candidate; execute isolated verifier; write bounded disposable results. | Provider/host identity, image, workflow, isolation, and job identity are genuine. | No signer private key by default; no Trust Set write, deployment, active pointer, production runtime, or unrelated repo secrets. | Can falsify execution/output, expose inputs, or attempt escape; separate signer validation must reject unbound data. |
| Isolated dependency verifier | Reads candidate manifests, lock, installed inventory, loaders and platform facts; emits deterministic per-edge result. | Read-only candidate access; bounded output. | Verifier and pinned parser source/build are reviewed and unmodified. | No Composer CLI, app autoload, scripts, plugins, arbitrary package code, network, or candidate mutation. | Defect/compromise may produce false graph result; independent source review and reproducibility remain necessary. |
| Attestation signer | Receives runner identity, verifier invocation, exact input digests and successful result; emits signed bound attestation. | Sign only an authorized successful invocation under policy. | Signer policy, key custody, runner identity and input validation are protected. | No arbitrary JSON signing, no failed/stale/unbound candidate signing, no release-pointer/deploy/Trust Set mutation. | Can forge trusted results if policy/key compromised; revoke and audit according to approved response. |
| Independent attestation verifier | Receives attestation, candidate digests, policy and trust anchor; emits accept/reject with reason. | Read trust anchor and inputs; verify signature/schema/binding. | Anchor distribution and verifier implementation are independently trustworthy. | No signing, candidate changes, or authority to convert missing evidence to pass. | May accept forged/substituted evidence or reject valid evidence; independent review and tests required. |
| Production release signer | Receives release package and release authorization; outputs release signature/provenance. | Production release-signing authority only under existing operator policy. | Separate custody, authorization and audited process. | Not combined implicitly with dependency-attestation signing or runtime authority. | Could produce unauthorized release signature; release acceptance remains its own gate. |
| Production runtime | Reads signed release and protected trust material to verify release/inventory before application autoload. | Read-only access to approved external Trust Set and immutable release files as designed. | Host permissions, runtime identity and verification inputs are correct. | Must not modify Trust Set, signer credentials, immutable release artifacts, CI identity or signing state. | If runtime can write trust/artifacts, release verification can be defeated; actual host proof remains missing. |

The approved operator contract in Owner Decision Register §15 establishes role-based authority with logically separate responsibilities and no named assignments. It separately establishes an operator-controlled Trust Set outside the release, runtime read-only access, release signing separate from runtime, and separate deployment/runtime identities. It does not state that a person may hold multiple roles. That is **UNKNOWN / unresolved**; do not assign role overlap unless a future explicit owner decision permits it while preserving logical and permission separation.

### CI identity evidence matrix

| Evidence item | Finding | Classification |
|---|---|---|
| Hosted CI workload identity/provider | No provider or issuer/subject mapping is approved or evidenced for this verifier. | **UNKNOWN** |
| Self-hosted runner identity | No runner, host identity, registration, admin boundary, or image identity evidence. | **UNKNOWN** |
| Workflow permissions | Read-only source inspection of `.github/workflows/phase17-p04-security.yml`: push/PR path filters, job permission `contents: read`, Ubuntu 24.04 and Windows 2022 matrix, PHP 8.4.27/PHPUnit 11.5.57; no `id-token: write` or secret reference in this file. It is a P04 test fixture workflow, not a dependency-attestation workflow. The workflow file is untracked in this worktree; project reports state it is absent from current GitHub branch and hosted results are pending. | **PARTIALLY VERIFIED** workflow source only; hosted execution pending |
| Runner isolation | No actual runner configuration, ephemeral-job proof, process/network isolation, or teardown evidence. | **UNKNOWN** |
| Short-lived credentials | No workload-token scope, TTL, audience, exchange, or secret handling is approved/evidenced. | **UNKNOWN** |
| Secret exposure | No secrets or repository settings were inspected/changed in this task; no verifier credential inventory exists. | **UNKNOWN** |
| Build input binding | VERIFIER-03 design requires complete digest binding, but no invocation/result implementation exists. | **PARTIALLY VERIFIED** as approved design; no runtime evidence |
| Execution traceability | No hosted verifier run ID, runner provenance, immutable workflow digest, or input/output trace exists. | **UNKNOWN** |
| Reproducibility | No same-input clean runner rerun or canonical result comparison. | **UNKNOWN** |
| Independent result validation | Approved design direction calls for independent validation; no verifier consumer or test evidence exists. | **PARTIALLY VERIFIED** design only |
| Hosted CI result | Existing readiness/completion reports say hosted P04-02E evidence is pending. | **VERIFIED** repository-recorded gap; no result claimed |

The inspected workflow references `actions/checkout@v4`, `shivammathur/setup-php@v2`, and `actions/upload-artifact@v4` by major-version tags rather than immutable action commit digests. This is source-level evidence only and does not prove what code a hosted runner executed. A future trust design should decide whether and how third-party workflow actions are pinned and verified. No workflow change is authorized here.

### Attestation signer and trust-anchor evidence

| Requirement | Finding | Classification |
|---|---|---|
| Signer identity | No attestation signer identity or authorization mapping selected. | **UNKNOWN** |
| Separate signer from runner | Recommended in prior decision package; not operationally approved or configured under VERIFIER-04. | **OBSERVED** recommendation only |
| Invocation authorization | No verified signer policy binding an approved verifier invocation to signer action. | **UNKNOWN** |
| Exact input digest binding | Approved in VERIFIER-03 design, but no schema/runtime validation exists. | **PARTIALLY VERIFIED** design only |
| Replay/stale-result prevention | Required by design package; no nonce/freshness/consumed-run state or verifier implementation. | **UNVERIFIED** |
| Cross-candidate substitution rejection | Design requires candidate/profile/input binding; no independent implementation evidence. | **PARTIALLY VERIFIED** design only |
| Key custody/rotation/revocation | Operator contract gives general custody/rotation direction for Trust Set/release trust; no attestation signer identity/key lifecycle is approved. | **PARTIALLY VERIFIED** general policy; attestation-specific evidence absent |
| Audit trail | No signer audit records or hosted invocation evidence. | **UNKNOWN** |
| Independent signature verification | Design requires an independent verifier/trust anchor; none is selected, provisioned, or tested. | **PARTIALLY VERIFIED** design only |
| Attestation trust anchor | No anchor identity, custody, distribution, update, revocation, or runtime availability is established. Existing production Trust Set approval does not automatically define an attestation anchor. | **UNKNOWN** |
| Production boundary | Approved design keeps runtime from modifying Trust Set/credentials and separates release signing from runtime; actual host permissions remain unverified. | **PARTIALLY VERIFIED** policy only |

A valid signature proves only that the signed bytes validate under a key accepted by the chosen trust process. It does not prove that the verifier implementation is correct, that the runner executed it, that inputs were immutable, or that the signer authorization was appropriate unless the full identity and process bindings are independently verified.

### CI and signer alternatives

| Option | Benefits | Risks / evidence needed | Current disposition |
|---|---|---|---|
| A. Controlled self-hosted runner | Operator can pin image/toolchain, network policy, and job lifecycle; can support reproducible execution. | Host administrators, runner registration, image integrity, isolation, credential handling, patching and clean teardown become trusted. None is evidenced. | Not selected; requires owner/provider/host evidence and separate authorization. |
| B. Hosted CI with independently verifiable workload identity | Ephemeral hosted capacity; workload identity may avoid long-lived runner secrets. | Provider, token issuer/claims, job permissions, runner image, workflow protection, secret exchange, retention, and provider attestation must be verified. None is approved for this verifier. | Not selected; no trust assumption about a provider is made. |
| C. Separate attestation signer service | Keeps signing key outside runner and can enforce invocation/input policy. | Adds service operator/API, identity exchange, availability, policy correctness, key custody, audit, and independent trust risks. No service or credentials exist. | Not selected; requires separate owner authorization and evidence. |
| D. Continue deferring operational identity selection | Avoids introducing unsupported CI/signer/anchor assumptions and unauthorized credentials. | No trusted automated attestation can be accepted; P04-02C evidence remains incomplete. | **Recommended current disposition:** continue DEFERRED until options have concrete evidence and authorization. |

The prior decision package recommends logical runner/signer/verifier separation, attestation signing distinct from release signing, a verifiable runner identity, an independently governed trust anchor, and rejection of unsigned/opaque results. It does not recommend A, B, or C as a provider topology. **No provider, runner, signer, or anchor is selected here.**

## Risk register

| Risk | Evidence/status | Consequence | Required treatment |
|---|---|---|---|
| Wrong or substituted parser bytes | Source/tag/archive/digest chain missing. | Parser behavior may differ from reviewed candidate. | Verify immutable provenance and independently hash exact archive before use. |
| Candidate version drift | 3.5.2 historical candidate; Packagist now lists 3.6.0. | Unreviewed update may change parser semantics. | Require an explicit version-specific decision and repeat evidence on upgrades. |
| Incomplete grammar compatibility | No version-specific conformance run. | False constraint acceptance/rejection and wrong graph conclusion. | Differential vectors against explicit Composer target; unsupported inputs fail closed. |
| Parser mistaken for solver | Parser API only; graph logic absent. | Incomplete dependency edges may be accepted. | Keep closure, platform, aliases/providers, lock parity and loader checks separate. |
| Stale or substituted attestation | No signer/schema implementation. | A result for another candidate or old graph could be reused. | Bind all digests/profile/mode/source/tool identities; implement freshness/replay rejection and independent verification. |
| CI or signer compromise | No identities or permission evidence. | Attacker may forge or suppress trusted result. | Least privilege, role separation, protected custody, audit and revocation response. |
| Trust anchor substitution | No anchor governance/distribution. | Attacker-controlled key may appear trusted. | Independently govern and deliver anchor; verify changes/revocations outside candidate control. |
| Production boundary erosion | Deny-all policy is literal; Semver manifest has scripts per prior assessment. | Prohibited metadata could be admitted through a verifier exception. | Keep verifier outside production artifact; no script/plugin/autoload exception or metadata sanitization. |
| Host/runtime mutation | Actual host permissions/immutability not demonstrated. | Runtime could alter trust material or release data. | Preserve P-06/host acceptance gate; no local evidence substitutes for it. |

## Unresolved owner questions and recommendations

### OD-P04-VERIFIER-02 — exact parser decision

The owner must choose **APPROVE**, **DEFER**, or **REJECT** only after reviewing a specific version and evidence. Current owner disposition remains **DEFERRED**. The assessment recommends keeping it deferred until all §1.B evidence is complete. If 3.5.2 is abandoned in favor of 3.6.0 or another release, treat that as a new candidate, not an automatic upgrade. The owner may require exact source/tag signing, archive digest, publisher authentication, license/dependency review, target PHP tests, and Composer differential vectors before approving.

### OD-P04-VERIFIER-04 — CI/signer trust decision

The owner must choose **APPROVE** a concrete, evidenced architecture, **DEFER**, or **REJECT**. Current owner disposition remains **DEFERRED**. The assessment recommends continued deferral of operational identity selection because no provider/runner/signer/anchor evidence exists. Resolve whether human role overlap is permissible; the existing approved contract mandates logical separation but does not answer that question. Authorize any CI settings, secrets, credentials, key custody, Trust Set, or hosted operation separately.

## Authorization boundaries

This assessment authorizes only read-only repository/public-source inspection and documentation. It does not authorize Composer, downloads, package installation, parser/verifier execution or implementation, Vendor or root Composer changes, CI workflow/permissions/secrets, credentials or signing keys, Trust Set or trust-anchor changes, database/migrations, candidate assembly, signing, deployment, pointer/recovery operations, plugin activation/execution, or Git staging/history changes.

## References

- [Owner Decision Register](phase17-consolidated-owner-decision-register.md)
- [Deferred Verifier Owner Decision Package](phase17-deferred-verifier-owner-decision-package.md)
- [Isolated Verifier Owner Decision Package](phase17-isolated-dependency-verifier-owner-decision-package.md)
- [Isolated Verifier Owner Approval Sheet](phase17-isolated-dependency-verifier-owner-approval-sheet.md)
- [Composer Constraint Evaluator Assessment](phase17-composer-constraint-evaluator-assessment.md)
- [P04-02C Gap Resolution Implementation Plan](phase17-p04-02c-gap-resolution-implementation-plan.md)
- [Production Build Profile](phase17-production-build-profile.md)
- [Phase 17 Security Execution Architecture](phase17-plugin-security-execution-architecture.md)
- [P-04 Final Readiness Report](phase17-p04-final-readiness-report.md)
- [Packagist composer/semver package page](https://packagist.org/packages/composer/semver)
- [Official composer/semver repository](https://github.com/composer/semver)
- [Official composer/semver releases and tags](https://github.com/composer/semver/releases)
- [Official composer/semver security advisories](https://github.com/composer/semver/security/advisories)
- [Official Composer repository lock metadata](https://github.com/composer/composer/blob/main/composer.lock)

The [Master Verifier and P04-02C Progression Assessment](phase17-master-verifier-and-p04-02c-progression-assessment.md) consolidates these time-bound observations with the current verifier source/test evidence and remaining P04-02C blockers. Neither deferred decision changed.

Owner decision update — 2026-11-30: `composer/semver` 3.6.0 is the owner's sole selected Review Candidate for OD-P04-VERIFIER-02. It is not verified or approved for use; OD-P04-VERIFIER-02 remains DEFERRED. Source/tag authentication, archive bytes/digest, source-to-archive correspondence, license/dependency review, PHP/API compatibility, and conformance remain open. No download or installation is authorized.

The [Parser Acquisition and Integrity Authorization Package](phase17-parser-acquisition-integrity-authorization-package.md) and [Owner Approval Sheet](phase17-parser-acquisition-integrity-owner-approval-sheet.md) provide a staged evidence-acquisition plan and separate unchecked approval gates. Candidate source/archive identity and publisher evidence remain unresolved; no package was acquired.

