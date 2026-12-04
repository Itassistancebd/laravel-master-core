# Part 17 — Isolated Composer Dependency Verifier Owner Decision Package

**Date:** 2026-11-30

**Owner decision status (2026-11-30):** OD-P04-VERIFIER-01 and OD-P04-VERIFIER-03 are **OWNER APPROVED** within their recorded design scopes; OD-P04-VERIFIER-02 and OD-P04-VERIFIER-04 are **DEFERRED**. This package remains the technical proposal and evidence basis; see the [Owner Decision Register §18](phase17-consolidated-owner-decision-register.md#18-isolated-dependency-verifier-owner-decisions-recorded-2026-11-30) for authoritative outcomes.

**Purpose:** Request owner direction for the Option C architecture assessed in [Composer Constraint Evaluator Technical Assessment](phase17-composer-constraint-evaluator-assessment.md).

## Executive summary

The proposed approach is a separately governed, isolated build-verification component. It would use a pinned and reviewed `composer/semver` parser to evaluate version constraints and would independently verify graph closure, platform requirements, package identity, source/lock consistency, and generated Composer loader metadata for one exact production candidate. It would produce a deterministic attestation bound to the exact inputs and candidate identity. The verifier is not part of the Laravel production application artifact and would not use Composer CLI, load the application's Composer autoloader, run package scripts/plugins, or execute discovered package code.

This is a proposal for owner decision, not an approved implementation. No parser or verifier was implemented or run. No package pin has been selected or integrity-verified. No attestation schema, signer, CI identity, or verification trust anchor has been approved or established.

**Existing policy preserved:** `OD-P04-COMPOSER-01 — DENY ALL, NO EXCEPTIONS` remains unchanged for production release artifacts. The verifier boundary creates no exemption for the verifier's own dependencies. Any artifact subject to the policy must meet it in full; no scripts, enabled plugins, plugin-defined autoload, or other forbidden Composer metadata may be ignored, removed, or excepted. The verifier distribution and execution environment require explicit governance and must not be mislabeled as a production application artifact to evade the policy.

## Existing evidence and limits

- The existing Runtime `VersionConstraint` is a limited subset parser and does not claim Composer compatibility.
- The current lock contains caret, OR, wildcard, comparison, hyphen-range, and tilde forms. No production manifest, lock, or candidate exists, and current installed package metadata is `dev:true`.
- `composer/semver` is absent from the current lock package records and installed parser source. The prior assessment observed upstream version 3.5.2 and found its package manifest has `test` and `phpstan` scripts. That observed version is a candidate for evaluation only, not an approved pin.
- A constraint parser evaluates constraint syntax and satisfaction; it does not choose a production package set or prove the entire dependency graph is closed.
- Runtime source requires Audit Logs at `^0.1.0`, while the historical lock and installed Runtime metadata omit that edge. The root separately requires Audit Logs. A verifier must detect the mismatch directly rather than treating package presence as proof that the Runtime edge is satisfied.
- No production Build Profile identity is bound to an exact candidate graph. The existing six owner-approved Production Build decisions do not provide that candidate evidence or authorize the verifier operations described here.

## Proposed technical contract

### What the Semver parser proves

For the exact reviewed version, the parser may provide Composer-oriented version normalization, constraint parsing, matching, and interval operations. It can support constraint checks only for the syntax and semantics demonstrated by compatibility vectors for the selected release. Its behavior must be verified for prereleases, stability flags, aliases and branch versions before those features are relied upon.

It does **not** by itself:

- Solve Composer package selection or establish that every root and transitive requirement resolves to an approved package.
- Prove `provide`/`replace`, conflict, alias target, or virtual-package graph semantics are correctly closed.
- Establish that locked package metadata matches source package manifests or the installed package set.
- Determine which PHP, extension, system-library, Composer API, or other platform versions apply to the target runtime.
- Validate the generated Composer loader maps or prove that loader paths correspond to the accepted production graph.
- Authenticate the source archive, verifier build, CI execution, candidate artifact, or attestation signer.

The verifier must implement these graph and provenance checks around the parser and must reject any unsupported or ambiguous semantics.

### Complete dependency graph closure

The future verifier must receive one exact candidate and validate, as a single identity-bound input set:

1. Approved production manifest and matching lock, including the owner-approved package selection and installation mode.
2. Every selected locked package and the installed inventory, including normalized name/version/type/reference identity; missing, additional, duplicate, or inconsistent entries fail.
3. Root and transitive `require` constraints against selected packages or approved virtual/platform providers; evaluate `provide`, `replace`, aliases, conflicts, and intersections according to the selected compatibility target.
4. Platform requirements against an explicit, approved production platform profile: PHP version, required extensions, libraries, Composer API/runtime/plugin API where relevant, and any platform overrides. Record observed and configured values; unknown or implicit platform facts fail closed.
5. Source-to-lock consistency for package manifests and requirement edges. In particular, compare Runtime source `require` metadata with the Runtime lock and installed metadata. The Audit Logs `^0.1.0` edge mismatch must be emitted as a deterministic graph inconsistency even if Audit Logs is present through root `require`.
6. Generated Composer loader metadata against the same selected graph and source allowlist. Root/package namespaces, classmaps, files, and paths must correspond to approved production sources; development/test mappings or unexplained loader entries fail.
7. Exact binding to Production Build Profile revision, source revision, candidate artifact inventory, manifest/lock digests, installed metadata digest, and verifier/parser identities.

An installed package's presence is not a substitute for a satisfiable requirement edge. A successful parser result for individual constraints is not, by itself, closure evidence.

### Isolation and execution boundary

Proposed verifier execution occurs in a disposable, controlled CI/build environment with read-only access to the declared candidate inputs and a bounded output location. It runs only the reviewed verifier and the exact pinned parser entry point. It must not invoke Composer CLI; resolve or install packages; use production Vendor autoload; load the application; execute Composer scripts; enable Composer plugins; load package autoloaders; or execute package-provided PHP. No network access is needed during verification; dependencies and tool inputs must be provisioned and integrity-checked before the isolated run.

Executing `composer/semver` is still execution of third-party PHP code. The security claim is that only the specifically reviewed, pinned parser is executed within a narrow verifier boundary, not that the process executes no third-party code. The component must not evaluate package metadata as instructions. Symlink/reparse traversal, candidate-root escape, unbounded filesystem reads, and absolute-path leakage into public errors are prohibited.

The verifier is separate from the production application artifact. This separation does not weaken OD-P04-COMPOSER-01 and does not exempt any dependency from that policy when an artifact is subject to it. The observed Semver manifest contains nonempty scripts; therefore it cannot be silently sanitized or admitted into a policy-governed artifact. The owner must approve how the parser source is provisioned to the isolated tool, and the tool's own artifact/environment policy must be explicit. If that cannot be reconciled with the deny-all rule without an exception, the verifier must not be packaged in that artifact.

### Parser integrity and reproducibility

Before a parser pin is approved, record and independently verify:

- Exact version, upstream repository, immutable source commit/tag, and provenance evidence.
- Archive/source digest and correspondence between the reviewed source and the provisioned bytes.
- License and runtime dependency inventory; no unreviewed transitive runtime dependency is permitted.
- Relevant source review, supported PHP compatibility, and compatibility vectors against the approved Composer target.
- A deterministic verifier build recipe and verifier source/build digest.

Reproducibility evidence must rerun the pinned verifier against identical input digests in clean isolated environments and compare canonical output. Toolchain and platform identity must be recorded. Timestamps and run-specific diagnostics must not affect the canonical attestation digest. A reproducibility claim requires executed repeat evidence; a deterministic schema alone is insufficient.

### Attestation schema and binding

Proposed versioned attestation fields include:

- Schema identifier/version and result status.
- Candidate/release identity and canonical artifact inventory digest.
- Production Build Profile identifier/revision and source revision.
- Exact production manifest and lock digests; installation mode and selected package policy.
- Installed package inventory and generated-loader metadata digests.
- Explicit platform profile plus observed/configured platform facts.
- Per-requirement edge results: source package, constraint, normalized selected target, alias/provider/replacement reasoning, and pass/fail/error code.
- Verifier source/build identity; parser exact version, source commit, and digest.
- Canonical result digest and reproducibility run identities.
- Attestation signer identity, signature algorithm/key identifier, and signature over the canonical input/result binding.

Canonical serialization and ordering must be specified, including duplicate handling and encoding. The attestation must fail verification if any bound input changes or belongs to a different candidate, profile, source revision, installation mode, verifier, parser, or platform profile. The signature authenticates the attestation only relative to a separately governed trust anchor; it does not prove the verifier's correctness or that the signer followed the process.

### CI identity, signer roles, and trust

Proposed roles are separated:

- **Build/verification runner:** short-lived, least-privilege identity that reads the immutable candidate and emits results; it cannot alter production keys, Trust Set, release pointers, or deployment state.
- **Attestation signer:** authorized identity that signs only a successful, validated result bound to the runner invocation and exact input digests. The signer must not sign arbitrary caller-provided JSON.
- **Attestation verifier/reviewer:** independent consumer that validates schema, signature, signer authorization, input digests, profile/source binding, and required pass records against an independently provisioned trust anchor.
- **Release signer:** remains a distinct production release authority. Dependency-verification attestation does not sign or authorize a release and does not authorize plugin activation or execution.

Trust requires independently reviewable CI workflow identity, protected signer custody, auditable authorization, key rotation/revocation policy, and a verification trust anchor whose integrity does not depend on the candidate. No CI permissions, secrets, key custody, Trust Set, or signer configuration exists or is changed by this package. Repository settings or protected credentials require separate authorization and are out of scope.

### Deterministic fail-closed result

The verifier must produce a stable machine-readable result and non-success exit status on any missing, malformed, unreadable, duplicate, ambiguous, unsupported, altered, unexpected, or inconsistent input; unresolved requirement/platform edge; source/lock mismatch; loader mismatch; identity mismatch; integrity failure; signature/trust failure; schema error; or nondeterministic output. A failed run must not emit a success attestation. Public diagnostics use stable error codes and generic external messages, without leaking absolute paths or secrets. No warning, skip, partial graph, or package-presence shortcut can be interpreted as success.

## Owner decision outcomes recorded

The owner outcomes for all four questions are recorded in [Owner Decision Register §18](phase17-consolidated-owner-decision-register.md#18-isolated-dependency-verifier-owner-decisions-recorded-2026-11-30). Approvals are limited to the exact recorded design scopes. They do not authorize Composer execution, package downloads, Vendor changes, tests, signing, CI/repository settings, database work, deployment, release switching, or verifier implementation unless separately authorized.

### OD-P04-VERIFIER-01 — Isolated architecture and trust boundary

**Owner status:** OWNER APPROVED — 2026-11-30; architecture scope only. No implementation or protected operation is authorized. See Register §18 for exact approved scope and limits.

**Question:** Approve a separately governed, non-production-artifact verifier that runs only reviewed verifier code and a pinned parser against an immutable candidate, with no Composer CLI, application autoload, scripts, plugins, or arbitrary package execution?

- **Recommendation:** Approve the described boundary, subject to an explicit verifier artifact/tool-environment policy and independent review.
- **Alternatives:** Continue with no automated closure claim; implement a full first-party evaluator; or retain an external service. A black-box external result increases provenance and trust risk.
- **Risks/dependencies:** The parser is executable third-party PHP; isolation reduces exposure but cannot remove parser defects. Requires reviewed source, controlled provisioning, platform profile, and separately authorized implementation/testing.
- **Owner approval status:** OWNER APPROVED within the scope recorded in Register §18.

### OD-P04-VERIFIER-02 — Parser version, source integrity, and supply chain

**Owner status:** DEFERRED — 2026-11-30. No parser release/commit or integrity requirements are approved. See Register §18.

**Question:** Select an exact `composer/semver` release/commit and approve the source provenance, digest, licensing, runtime dependency, source-review, PHP compatibility, and Composer conformance evidence required before use?

- **Recommendation:** Do not approve a version number alone. Evaluate an exact immutable release/commit and archive digest; 3.5.2 is only the candidate observed by the prior assessment, not a selected version. Reject if provenance, digest correspondence, license, runtime dependencies, or compatibility evidence cannot be independently verified.
- **Alternatives:** Another pinned upstream version, a complete first-party evaluator, or no parser adoption. Each needs a documented compatibility and maintenance case.
- **Risks/dependencies:** Upstream tag/archive compromise, source mismatch, undisclosed behavior, compatibility drift. The observed package manifest declares scripts; no metadata may be stripped or ignored and no policy exemption is requested.
- **Owner approval status:** DEFERRED; exact pin and supply-chain requirements remain unresolved.

### OD-P04-VERIFIER-03 — Attestation schema and identity binding

**Owner status:** OWNER APPROVED — 2026-11-30; attestation design scope only. No implementation or signing is authorized. See Register §18 for exact approved fields and limits.

**Question:** Approve the versioned deterministic attestation fields and the requirement that success bind the exact production candidate, inventory, manifest, lock, installation mode, Build Profile revision, source revision, platform profile, installed graph, generated loaders, verifier, and parser?

- **Recommendation:** Require complete cryptographic digest binding plus canonical serialization and per-edge results; reject missing, stale, ambiguous, or mismatched evidence.
- **Alternatives:** A narrower report without per-edge data or no attestation. Both provide weaker auditability and must not be used as dependency-closure acceptance evidence.
- **Risks/dependencies:** Canonicalization or omitted-field defects can permit substitution; schema implementation, test vectors, independent verifier, and exact candidate are prerequisites.
- **Owner approval status:** OWNER APPROVED within the scope recorded in Register §18.

### OD-P04-VERIFIER-04 — CI identity, signer responsibilities, and result trust

**Owner status:** DEFERRED — 2026-11-30. No operational identities, trust anchor, credentials, or CI permissions are approved. See Register §18.

**Question:** Approve separated least-privilege verification-runner, attestation-signer, and independent-verifier roles, including the required trust anchor, signer authorization, custody, rotation/revocation, and CI provenance evidence?

- **Recommendation:** Keep attestation signing distinct from production release signing; require an independently governed trust anchor and verifiable runner identity. Do not accept unsigned or opaque service results.
- **Alternatives:** Independent manual review of reproducible unsigned results (weaker origin assurance) or no trusted automated closure result.
- **Risks/dependencies:** CI compromise, signer misuse, stale/revoked keys, trust-anchor substitution, and external-service failure. Actual credentials, secrets, repository settings, keys, Trust Set, and permissions each require separate authorization and are not approved here.
- **Owner approval status:** DEFERRED; operational identity and result-trust arrangements remain unresolved.

## Preserved approvals, blockers, and disposition

- OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS**. No verifier-dependency exception or production policy weakening is requested.
- OD-P04-BUILD-01 through OD-P04-BUILD-06 remain owner-approved within their recorded scope. This package neither revises nor expands them.
- The approved R4 order is unchanged. This package does not begin Step 2 implementation or Step 3.
- Runtime-to-Audit-Logs `^0.1.0` source/lock/installed edge mismatch remains unresolved and must be detected by any future authorized verifier.
- No production manifest/lock/candidate, approved parser pin, verified source digest, verifier implementation, attestation, signer, trust anchor, or hosted CI evidence exists from this task.
- P04-02C remains **NOT ACCEPTED**. P-04 remains **NO-GO**. Plugin activation and execution remain disabled.

## References

- [Composer Constraint Evaluator Technical Assessment](phase17-composer-constraint-evaluator-assessment.md)
- [P04-02C Gap Resolution Implementation Plan](phase17-p04-02c-gap-resolution-implementation-plan.md)
- [Consolidated Owner Decision Register](phase17-consolidated-owner-decision-register.md)
- [P-04 Final Readiness Report](phase17-p04-final-readiness-report.md)

## Owner decision outcome reference

On 2026-11-30 the owner approved OD-P04-VERIFIER-01 (isolated architecture and trust boundary) and OD-P04-VERIFIER-03 (attestation design) within the scopes recorded in Register §18. The owner deferred OD-P04-VERIFIER-02 (exact parser pin/source integrity) and OD-P04-VERIFIER-04 (CI identity/signer/result trust). No additional conditions or notes were provided. These outcomes do not authorize implementation or protected operations.

The evidence-based follow-up for the two deferred decisions is in [Deferred Verifier Owner Decision Package](phase17-deferred-verifier-owner-decision-package.md). It preserves both deferred statuses and adds no parser, CI, signer, or trust-anchor selection.

