# Part 17 — Composer Constraint Evaluator Technical Assessment

**Assessment date:** 2026-11-30

**Purpose:** Select a technically credible route for dependency-constraint evaluation in P04-02C Step 2.

**Disposition:** Discovery and documentation only. No evaluator was implemented or executed. Dependency closure is not established. P04-02C remains **NOT ACCEPTED** and P-04 remains **NO-GO**.

## Executive assessment

The existing `Plugin Runtime` `VersionConstraint` is explicitly a fail-closed subset parser, not a Composer-compatible evaluator. The lock contains constraint forms beyond that subset. A constraint parser alone also cannot establish dependency-graph closure: package selection, `provide`/`replace`, aliases, platform packages and versions, installed-package parity, and generated loader metadata must be verified against one exact candidate and approved production build profile.

**Recommendation:** Option C, an isolated, reproducible build-verification component, using an exact, reviewed `composer/semver` pin as its constraint parsing/evaluation engine (Option A inside Option C). Keep that component and its parser outside the production release artifact. Emit a canonical, signed attestation bound to the exact candidate, manifest, lock, installed inventory, build profile, source revision, platform facts, verifier identity, and parser identity. The component must fail closed on any unsupported, missing, ambiguous, or inconsistent input. This recommendation is not an owner approval or an authorization to build or execute the component.

The current upstream Semver package is a plausible evaluator library, but its Composer manifest declares `test` and `phpstan` scripts. Under the existing literal **DENY ALL — NO EXCEPTIONS** production policy, it must not be placed in the production artifact unless a future approved artifact can independently satisfy that policy without stripping or ignoring package metadata. No exception is recommended. Running a specifically reviewed parser library in an isolated verifier is execution of that reviewed code; it is distinct from invoking Composer CLI or executing arbitrary package scripts, plugins, application autoloaders, or package code. It still requires explicit supply-chain controls and owner authorization.

## Current project evidence

- `composer/semver` is not declared as a root direct dependency and has no package record in the current lock's `packages` or `packages-dev` arrays. No Semver parser source was found at `vendor/composer/semver/src/VersionParser.php`.
- The installed package metadata describes a development installation (`dev:true`); no production manifest, production lock, or production candidate exists.
- The lock uses caret, OR, wildcard, comparator, hyphen-range, and tilde constraint forms. The existing Runtime parser documents itself as a dependency-free subset and does not claim complete Composer compatibility.
- Runtime source requires Audit Logs at `^0.1.0`, but the historical lock and installed Runtime package metadata omit that edge; the root independently requires Audit Logs. This is an unresolved source-to-lock graph consistency issue, not proof of transitive closure.
- No production Build Profile identity is bound to a production candidate graph.
- OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS**. The six Production Build decisions OD-P04-BUILD-01 through OD-P04-BUILD-06 are owner-approved, but those approvals do not establish candidate graph closure or authorize the operations listed below.

Current package facts were assessed from the upstream `composer/semver` 3.5.2 manifest and package record visible on 2026-11-30. This is a discovery snapshot, not a recommendation to treat “latest” as a stable pin. Before adoption, the exact release/tag, source commit, archive digest, and license must be verified and recorded.

## Option A — Pinned Composer Semver library

### Capability and compatibility

`composer/semver` provides Composer-oriented version parsing/normalization and constraint matching/interval operations. Composer's documented constraint forms include comparison operators, conjunction and disjunction, wildcards, hyphen ranges, tilde and caret constraints, stability suffixes/flags, and branch versions. Composer also has alias behavior and platform package semantics. These rules are documented in [Composer version constraints](https://getcomposer.org/doc/articles/versions.md), [Composer aliases](https://getcomposer.org/doc/articles/aliases.md), [Composer schema](https://getcomposer.org/doc/04-schema.md), and [Composer platform dependencies](https://getcomposer.org/doc/articles/composer-platform-dependencies.md).

The library is materially more compatible than the Runtime subset parser, but it is not Composer's dependency solver and must not be represented as one. It does not, by itself, select a production package set, prove every `require` edge resolves through direct/transitive package identities and `provide`/`replace`, establish lock/install parity, determine the correct platform environment, or verify generated Composer loader maps. The verifier must explicitly implement and test these graph-level rules. Stability and prerelease interpretation must be verified against the exact pinned version and the project's approved root/profile policy; parsing a constraint is not equivalent to reproducing all Composer solver decisions.

The upstream 3.5.2 manifest declares PHP `^5.3.2 || ^7.0 || ^8.0` and MIT licensing, with no runtime package dependency declared there. Its `autoload` maps `Composer\\Semver\\` to `src/`. Its Composer manifest also declares nonempty `test` and `phpstan` scripts. These facts are supported by the [upstream 3.5.2 manifest](https://github.com/composer/semver/blob/3.5.2/composer.json) and [Packagist package record](https://packagist.org/packages/composer/semver). The declared PHP range is compatible on its face with the project's PHP 8.x line, but the actual supported PHP matrix still requires direct compatibility testing before adoption.

### Security, integrity, and isolation

- Pin an exact release and source commit; verify the tag/commit provenance, archive SHA-256, license, and source correspondence from authoritative upstream records. Record those values in verifier identity evidence. A version string alone is not integrity evidence.
- Do not add the package to the production dependency graph as a way to obtain the parser. Its declared scripts conflict with the approved production deny-all rule. Do not sanitize its manifest, suppress the script finding, or create an exception.
- If adopted, run only the explicitly reviewed parser source within a restricted verifier process: no Composer CLI, network, application autoload, production Vendor autoload, plugin loading, package scripts, or arbitrary package discovery/execution. Load the pinned parser through a narrowly scoped, reviewed entry point. Bound filesystem reads to declared candidate inputs and make outputs deterministic.
- This still executes third-party PHP code. The security claim is limited to reviewed, pinned parser code in an isolated process, not “no third-party code execution.” Review the exact source and transitive runtime requirements and keep the verifier environment separately controlled.

### Cost and limitation

Small dependency footprint and lower grammar-maintenance burden than a first-party implementation. The library version must be pinned and tested against an approved Composer compatibility matrix. Graph closure, platform modeling, aliases and policy binding remain first-party verifier responsibilities. The package must remain outside the production artifact under the current policy.

## Option B — Complete first-party Composer-compatible evaluator

A first-party implementation would avoid a runtime dependency on an external parser, but “complete” requires matching a broad and evolving Composer language and its edge behavior. Scope includes tokenization and precedence for AND/OR (including legacy forms), exact and comparator ranges, partial versions, wildcard, hyphen ranges, caret and tilde, `!=`, stability suffixes and flags, prerelease ordering, branch/dev versions, aliases and inline aliases, normalization, and invalid/ambiguous input rejection. Graph evaluation also needs explicit handling for platform packages and environment overrides, `provide`, `replace`, intersections/conflicts, and how aliases map to the selected locked package.

This is a substantial implementation and long-term compatibility burden. Each supported Composer version needs authoritative test vectors and differential compatibility testing against that Composer release in a controlled test harness; unsupported syntax must fail closed. Reproducing solver semantics beyond constraint matching would grow the scope further and creates a high risk of subtle false acceptance. The existing limited Runtime parser must not be expanded opportunistically and presented as complete. No parser is implemented as part of this assessment.

## Option C — Trusted external build-verification component

An isolated build verifier can use a pinned Semver library without making it part of the production artifact and can own the graph-level checks that a parser does not provide. It must not be a black-box source of truth: its identity, input binding, output schema, execution environment, and signer trust must all be independently verifiable.

### Required contract for a future authorized component

**Inputs and identity:** exact candidate root and canonical artifact inventory; production `composer.json`, matching `composer.lock`, `vendor/composer/installed.json`, generated loader metadata and package manifests; approved package-selection/mode/build-profile identity and revision; source revision; supported platform facts and overrides; verifier source/build digest; pinned Semver version, source commit and digest. Hash each input and bind the identities to one candidate. Do not accept the current `dev:true` installed graph as production evidence.

**Graph result:** a versioned schema with deterministic ordering for root requirements, every transitive package requirement, selected package identity/version, constraint, resolution target, alias/provide/replace reasoning, platform package resolution, lock/install parity, and generated loader mapping checks. Include explicit status for each edge and a final complete/failed state. Missing or unsupported graph semantics must produce failure, never a warning or “best effort.”

**Integrity and signature:** canonicalize and hash the exact input set and result; bind the attestation to candidate/release identity, approved profile/source revision, verifier and parser identities, and platform facts. Sign with an owner-approved CI/build-attestation identity and verify against a separately governed trust anchor. No signing key or Trust Set is created, changed, or assumed by this assessment. A signature proves origin/integrity only to the extent that signer custody, authorization, and execution process are trusted; it does not itself prove the verifier is correct.

**Reproducibility:** run the same pinned verifier against the same immutable input digests in clean isolated environments; compare canonical result bytes/digests. Keep nondeterministic run metadata outside the canonical hash. Record actual environment and toolchain identities. A claimed reproducible result must have rerun evidence, not merely a deterministic-format specification.

**Trust boundaries and failure:** verifier reads only the candidate root and declared inputs; it does not run Composer, package scripts, plugins, autoloaders, or arbitrary package code. It executes only its reviewed verifier and parser code. Reject signature mismatch, identity mismatch, missing inputs, ambiguity, unsupported syntax, uninspectable manifests, graph inconsistencies, output schema mismatch, nondeterminism, or unavailable trust evidence. Never allow a report from another candidate/profile/source revision to satisfy this candidate's gate.

**External-result risk:** accepting an unsigned, stale, weakly bound, or opaque external result could attest a different lock or artifact. A remote service introduces service compromise, signer custody, availability, provenance, and reproducibility risks. Therefore the component must be independently reviewable and reproducible; external execution alone is not evidence.

## Comparison

| Dimension | A — Pinned Semver library | B — First-party complete evaluator | C — Isolated verifier (recommended; A as engine) |
|---|---|---|---|
| Composer compatibility | High for constraint syntax when pinned and tested; not a complete solver | Potentially high only after extensive conformance work; easy to miss edge semantics | High if it combines tested parser with explicit graph rules and compatibility vectors |
| Security | Small reviewed code surface, but third-party PHP executes; production inclusion conflicts with current deny-all manifest policy | No external parser dependency, but custom parser defects can cause false acceptance | Strong separation from release runtime; verifier/parser code still needs review and isolation |
| Determinism | Deterministic operations are feasible; pin version and inputs | Feasible, but normalization and edge semantics must be specified | Canonical inputs/output and reproducible reruns can make the whole result auditable |
| Maintainability | Lower parser burden; upstream changes require controlled upgrades | Highest ongoing maintenance and compatibility burden | Moderate-to-high: maintains verifier contract, toolchain pin and attestation workflow |
| Dependency footprint | Small; upstream manifest declares PHP as runtime requirement | No parser package dependency | Build/CI-only footprint; keep outside production artifact |
| Supply-chain risk | Upstream source, release and archive integrity must be verified | Internal code ownership, review and regression risk | Adds verifier provenance and signer trust risks; mitigated by reproducibility and independent review |
| Testability | Strong parser vectors; graph tests remain necessary | Full grammar and semantics matrix required | End-to-end fixture, signature, identity, tamper, reproducibility and failure tests |
| Operational complexity | Low-to-moderate if standalone; cannot simply ship it under current deny-all policy | High implementation and long-term compatibility cost | Highest setup: isolated environment, pinned inputs/tool, attestation identity and trust review |
| Authorization | Owner approval for verifier use, pin/provenance policy and controlled execution | Owner approval for scope/maintenance and compatibility target | Owner approval for component contract, CI/service location, signer/trust, and any external execution or credentials |

## Recommendation and required decisions

Select **Option C with a pinned `composer/semver` engine**, subject to the following explicit owner approvals before implementation:

1. Approve the isolated build-verifier architecture and define its allowed execution environment, source ownership, supported Composer compatibility target, and failure contract.
2. Approve the exact Semver release/source pin and integrity evidence process. The observed 3.5.2 release is a candidate for evaluation only, not pre-approved.
3. Approve the attestation schema and binding fields: candidate inventory, production manifest/lock/installed graph, approved profile and source revision, platform facts, verifier/parser identities, and result digest.
4. Separately authorize the attestation signing identity, custody, verification trust anchor, and any CI/repository setting or secret required. No production key or Trust Set operation is authorized here.
5. Confirm that the verifier component remains outside the production release artifact and that OD-P04-COMPOSER-01 remains literal **DENY ALL — NO EXCEPTIONS**. This assessment requests no exception for the Semver package's scripts or any other Composer metadata.
6. Authorize future controlled fixture and compatibility testing. Composer CLI, dependency installation, Vendor generation/synchronization, production artifact assembly, signing, deployment, and release operations each remain outside this task and require their own existing or separate authorization.

### Unresolved blockers

- No coherent production manifest, lock, installed graph, or production candidate exists; the current installed graph is marked `dev:true`.
- The Runtime-to-Audit-Logs source/lock/installed metadata edge mismatch remains unresolved.
- No production profile identity is bound to a candidate graph.
- No selected Semver pin has been provenance/digest verified or compatibility tested in this task.
- No verifier implementation, canonical attestation schema, signer identity, or trust anchor has been approved or built.
- The current DENY ALL rule prevents treating a vendored Semver package with nonempty scripts as an ordinary production artifact dependency. No exception is proposed.
- Platform behavior and generated loader equivalence have no production-candidate evidence.

Accordingly, this assessment does **not** establish dependency closure, begin P04-02C Step 2 implementation, begin Step 3, or change the approved sequence. P04-02C remains **NOT ACCEPTED**; P-04 remains **NO-GO**.

## Sources

- [Composer version constraints](https://getcomposer.org/doc/articles/versions.md)
- [Composer schema](https://getcomposer.org/doc/04-schema.md)
- [Composer aliases](https://getcomposer.org/doc/articles/aliases.md)
- [Composer platform dependencies](https://getcomposer.org/doc/articles/composer-platform-dependencies.md)
- [composer/semver 3.5.2 upstream manifest](https://github.com/composer/semver/blob/3.5.2/composer.json)
- [composer/semver package record](https://packagist.org/packages/composer/semver)
- [composer/semver releases](https://github.com/composer/semver/releases)

The follow-on [Parser Acquisition and Integrity Authorization Package](phase17-parser-acquisition-integrity-authorization-package.md) compares 3.5.2 and 3.6.0 using dated registry/repository observations, defines a separately authorized byte-integrity workflow, and preserves parser selection as DEFERRED. The [Owner Approval Sheet](phase17-parser-acquisition-integrity-owner-approval-sheet.md) leaves all execution and integration approvals unchecked.

Owner decision update — 2026-11-30: `composer/semver` 3.6.0 is selected only as the OD-P04-VERIFIER-02 Review Candidate; 3.5.2 is not selected. Parser approval and the overall decision remain DEFERRED pending source-integrity and conformance evidence. No download, installation, or execution is authorized.

