# Part 17 — Isolated Dependency Verifier Owner Approval Sheet

**Project:** Laravel Master Core — Part 17 / P04-02C
**Date:** 2026-11-30
**Owner decisions recorded:** OD-P04-VERIFIER-01 and OD-P04-VERIFIER-03 are **OWNER APPROVED** within scope; OD-P04-VERIFIER-02 and OD-P04-VERIFIER-04 are **DEFERRED**. No additional conditions or notes were provided. See the authoritative [Owner Decision Register §18](phase17-consolidated-owner-decision-register.md#18-isolated-dependency-verifier-owner-decisions-recorded-2026-11-30).

## Purpose and evidence basis

This sheet presents OD-P04-VERIFIER-01 through OD-P04-VERIFIER-04 from the [Isolated Composer Dependency Verifier Owner Decision Package](phase17-isolated-dependency-verifier-owner-decision-package.md). Recommendations below are copied in substance from that package; no additional recommendation is inferred. Supporting evidence is linked to the [Composer Constraint Evaluator Assessment](phase17-composer-constraint-evaluator-assessment.md), [Production Build Profile](phase17-production-build-profile.md), [P04-02C implementation plan](phase17-p04-02c-gap-resolution-implementation-plan.md), [Phase 17 Security Execution Architecture](phase17-plugin-security-execution-architecture.md), [P-04 readiness report](phase17-p04-final-readiness-report.md), and [Owner Decision Register §18](phase17-consolidated-owner-decision-register.md).

**Preserved approval:** OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS** for production release artifacts. This sheet proposes no exception for the isolated verifier or any of its dependencies. No policy-governed artifact may ignore, remove, or except prohibited Composer metadata. OD-P04-BUILD-01 through OD-P04-BUILD-06 and the approved R4 sequence remain unchanged.

## OD-P04-VERIFIER-01 — Isolated verifier architecture and trust boundary

**Exact decision question**
Approve a separately governed verifier outside the production application artifact, running only reviewed verifier code and a pinned parser against an immutable candidate, without Composer CLI, application autoload, scripts, plugins, or arbitrary package-code execution?

**Verified existing evidence**

- The existing Runtime `VersionConstraint` is a limited subset parser, not a Composer-compatible evaluator. The lock contains caret, OR, wildcard, comparator, hyphen-range, and tilde forms. ([Assessment](phase17-composer-constraint-evaluator-assessment.md))
- No production manifest, lock, or candidate exists; installed metadata is `dev:true`. ([Build Profile](phase17-production-build-profile.md))
- The P04-02C plan requires graph closure against approved production inputs and preserves the deny-all policy. The security architecture keeps plugin activation/execution disabled and P-04 NO-GO. ([Plan](phase17-p04-02c-gap-resolution-implementation-plan.md), [Security Architecture](phase17-plugin-security-execution-architecture.md))

**Recommendation from the decision package**
Approve the described boundary, subject to an explicit verifier artifact/tool-environment policy and independent review.

**Technical explanation**
The parser can evaluate constraint syntax but cannot independently prove package selection, all transitive edges, platform compatibility, source-to-lock consistency, installed inventory parity, or generated-loader equivalence. The surrounding verifier must check those properties against one exact candidate. Isolation limits the verifier to reviewed tool code and declared inputs; it does not eliminate the risk of executing third-party parser code.

**Alternatives and trade-offs**

- Continue with no automated dependency-closure claim; this avoids new verifier trust but leaves the P04-02C gap open.
- Implement a complete first-party evaluator; avoids an external parser dependency but carries substantial compatibility and maintenance risk.
- Use an external service; reduces local operations but adds service, provenance, and opaque-result trust risks.

**Security and supply-chain risks**
Parser defects, compromised source, verifier escape, or overbroad CI access could produce false acceptance or expose build inputs. The verifier must not execute Composer CLI, the application's autoloader, Composer scripts/plugins, or discovered package code. Its tool artifact/environment must be explicitly governed; separation from the production application artifact is not a waiver from policy.

**Implementation consequences**
Requires a reviewed verifier design, constrained input/output boundary, explicit platform profile, complete graph evaluator around the parser, deterministic result contract, independent review, and focused conformance/security tests.

**Separate authorizations required**
Owner approval of architecture is not implementation authorization. Verifier source/test work, tool provisioning, CI workflow/permissions, candidate access, and any external service require separate authorization as applicable.

**Owner decision — OWNER APPROVED, 2026-11-30**

Approved scope: The separately governed verifier is outside the production application artifact and runs reviewed verifier code plus a pinned parser against immutable candidate inputs. It must not run Composer CLI, load application autoloaders, execute Composer scripts/plugins, or execute arbitrary discovered package code. Conditions inherent in approval: explicit verifier artifact/tool-environment policy, constrained input/output boundary, independent review, complete graph evaluation around Semver, and deterministic results.

Authorization limit: Architecture approval only; no source implementation, package provisioning/parser installation, CI changes, candidate access, or execution. No additional owner conditions or notes were provided.

## OD-P04-VERIFIER-02 — Exact parser pin, source integrity, and supply chain

**Exact decision question**
Which exact `composer/semver` release/commit and which provenance, digest, license, runtime-dependency, source-review, PHP-compatibility, and Composer-conformance evidence must be established before parser use?

**Verified existing evidence**

- `composer/semver` is not a direct root dependency and has no package entry in the current lock or parser source in Vendor. ([Assessment](phase17-composer-constraint-evaluator-assessment.md))
- The assessment observed upstream 3.5.2 as a candidate, not an approved pin. Its manifest declares PHP runtime compatibility and MIT license, and includes nonempty `test` and `phpstan` scripts. Exact release/source integrity remains unverified for this project.
- OD-P04-COMPOSER-01 prohibits prohibited Composer metadata in production artifacts without exception. ([Owner Decision Register §16](phase17-consolidated-owner-decision-register.md))

**Recommendation from the decision package**
Do not approve a version number alone. Evaluate an exact immutable release/commit and archive digest; 3.5.2 is only the candidate observed by the prior assessment, not a selected version. Reject if provenance, digest correspondence, license, runtime dependencies, or compatibility evidence cannot be independently verified.

**Technical explanation**
A version label does not prove that provisioned source bytes match reviewed upstream source. Approval requires immutable source identity, archive digest, licensing and runtime-dependency review, source review, PHP matrix compatibility, and constraint test vectors against the selected Composer compatibility target. The parser handles constraint operations; complete graph resolution remains verifier responsibility.

**Alternatives and trade-offs**

- Select another reviewed exact upstream pin; this still requires the same evidence.
- Use a first-party evaluator; this avoids the external parser package but increases implementation and long-term conformance burden.
- Do not adopt a parser; dependency closure remains blocked or must be established through another separately approved approach.

**Security and supply-chain risks**
Risks include compromised tags/archives, source-to-archive mismatch, unreviewed runtime dependencies, compatibility drift, and false confidence from unsupported syntax. The observed package declares scripts. No script metadata may be stripped, ignored, or excepted in a policy-governed artifact. The source package cannot simply be added to the production artifact under the existing deny-all policy.

**Implementation consequences**
Once an exact pin is approved, record source commit/tag, digest, provenance evidence, license, dependency inventory, compatibility target and test vectors. Provision only verified bytes into the isolated verifier environment; execute only the reviewed parser entry point.

**Separate authorizations required**
This documentation authorizes no download, package installation, Composer operation, Vendor change, parser execution, or artifact inclusion. Those operations require separate authorization. No production-artifact exception is requested.

**Owner decision — DEFERRED, 2026-11-30**

No exact parser version is approved; `composer/semver` 3.5.2 remains an assessment candidate only. Source commit, archive digest, provenance, licensing, runtime dependencies, PHP compatibility, and conformance evidence remain unresolved. No package download, installation, execution, or Vendor modification is authorized. No additional owner conditions or notes were provided.

## OD-P04-VERIFIER-03 — Attestation schema and input identity binding

**Exact decision question**
Approve a versioned deterministic attestation bound to the exact production candidate, inventory, manifest, lock, installation mode, Build Profile revision, source revision, platform profile, installed graph, generated loaders, verifier, and parser?

**Verified existing evidence**

- OD-P04-BUILD-04 already approves fail-closed dependency-closure and generated-loader verification against the same approved candidate graph and mode; OD-P04-BUILD-06 approves immutable profile/source identity binding. Those decisions do not establish implementation or candidate evidence. ([Owner Decision Register §17](phase17-consolidated-owner-decision-register.md))
- No production candidate or profile-bound graph exists. Current installed metadata is `dev:true`. ([Build Profile](phase17-production-build-profile.md))
- Runtime source requires Audit Logs `^0.1.0`, while lock and installed Runtime metadata omit the edge; root separately requires Audit Logs. ([Build Profile](phase17-production-build-profile.md), [P04-02C plan](phase17-p04-02c-gap-resolution-implementation-plan.md))

**Recommendation from the decision package**
Require complete cryptographic digest binding plus canonical serialization and per-edge results; reject missing, stale, ambiguous, or mismatched evidence.

**Technical explanation**
The attestation must identify the exact artifact inventory, production manifest and lock, installed inventory, approved installation mode, Build Profile and source revisions, platform facts, generated loader metadata, verifier/parser identities, and each requirement-edge result. Runtime-to-Audit-Logs must appear as a source/lock/installed mismatch even though Audit Logs is independently present as a root requirement. A signature authenticates the bound statement only relative to a trusted signer; it does not prove the verifier correct.

**Alternatives and trade-offs**

- Use a narrower report without per-edge details; it is weaker to audit and cannot independently support dependency-closure acceptance.
- Use no attestation; avoids schema/signature complexity but provides no reusable machine-verifiable closure evidence.

**Security and supply-chain risks**
Noncanonical serialization, omitted fields, stale profile data, or cross-candidate reuse could permit input substitution. Trusting a digest without verifying the underlying inputs or signature is insufficient.

**Implementation consequences**
Requires a versioned schema, canonical byte representation, deterministic ordering, stable error codes, per-edge result records, hash-binding rules, signature-verification behavior, test vectors, and an independent consumer that verifies every binding.

**Separate authorizations required**
Owner approval of schema direction does not authorize schema/verifier source changes, tests, signing, key/Trust Set changes, or production candidate creation. Each remains separately gated.

**Owner decision — OWNER APPROVED, 2026-11-30**

Approved scope: A versioned deterministic dependency-verification attestation with complete cryptographic digest binding, canonical serialization, and per-dependency-edge results. It binds production artifact identity/inventory; production manifest/lock; installation mode; Build Profile revision; source revision; platform profile; installed dependency graph; generated Composer loader metadata; verifier/parser identities; and per-edge results. It rejects missing, stale, ambiguous, or mismatched evidence and independently represents/detects the Runtime-to-Audit-Logs mismatch.

Authorization limit: Attestation design direction only; no implementation, signing, key creation, Trust Set modification, candidate creation, or deployment. A valid signature alone does not prove verifier correctness. No additional owner conditions or notes were provided.

## OD-P04-VERIFIER-04 — CI identity, signer responsibilities, and result trust

**Exact decision question**
Approve separate least-privilege CI runner, attestation signer, and independent verifier roles, including signer authorization/custody, trust anchor, rotation/revocation, and required CI provenance?

**Verified existing evidence**

- No signer identity, attestation trust anchor, hosted CI evidence, or profile-bound candidate attestation exists. ([P-04 Readiness Report](phase17-p04-final-readiness-report.md), [decision package](phase17-isolated-dependency-verifier-owner-decision-package.md))
- Existing owner-approved operator authority decisions distinguish signing, trust-anchor custody, and deployment/runtime roles; they do not establish actual production identities, credentials, or CI permissions. ([Security Architecture](phase17-plugin-security-execution-architecture.md))
- The production release signer and plugin activation/execution authority remain separate from dependency-verification evidence. ([Owner Decision Register](phase17-consolidated-owner-decision-register.md), [Security Architecture](phase17-plugin-security-execution-architecture.md))

**Recommendation from the decision package**
Keep attestation signing distinct from production release signing and require an independently governed trust anchor and verifiable runner identity. Do not accept unsigned or opaque service results.

**Technical explanation**
The runner should have short-lived, least-privilege access to immutable candidate inputs and should not control deployment, release pointers, production keys, or Trust Set. The signer should sign only validated successful results bound to the invocation and input digests. An independent verifier must validate the schema, signature, signer authorization, input identities, and trust anchor. The release signer remains a different authority.

**Alternatives and trade-offs**

- Independently review reproducible unsigned results; this reduces signer-custody requirements but weakens origin assurance.
- Use no trusted automated closure result; avoids CI/signer trust setup but leaves automated acceptance evidence unavailable.
- An external service may provide execution but adds service compromise, availability, provenance, signer custody, and reproducibility risks; opaque output is not acceptable evidence.

**Security and supply-chain risks**
CI compromise, signer misuse, stale/revoked credentials, trust-anchor substitution, and unauthorized workflow changes can invalidate results. A signature alone does not prove verifier correctness or process compliance.

**Implementation consequences**
Requires documented role separation, runner provenance, protected signing and verification identities, trust-anchor distribution, key lifecycle rules, audit records, workflow review, and actual hosted execution evidence.

**Separate authorizations required**
Credentials, secrets, repository settings/permissions, signing keys, Trust Set changes, CI configuration changes, and hosted execution each require separate authorization. None is granted by this sheet.

**Owner decision — DEFERRED, 2026-11-30**

No CI runner identity, attestation signer identity, trust anchor, or credential is approved. No hosted CI permission or workflow change is authorized. Separation among CI runner, attestation signer, independent verifier, and production release signer remains a design recommendation, not an approved operational identity configuration. No additional owner conditions or notes were provided.

## Unresolved evidence and project status

- No exact parser release, source commit, archive digest, provenance verification, or conformance run is selected or established.
- No production manifest/lock/install graph/candidate or Build Profile-bound dependency graph exists; installed metadata is `dev:true`.
- The Runtime-to-Audit-Logs requirement-edge mismatch remains unresolved.
- No verifier, attestation schema implementation, signer, trust anchor, or hosted CI result exists.
- The statuses above match Owner Decision Register §18: VERIFIER-01/03 approved within scope; VERIFIER-02/04 deferred. OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS**; OD-P04-BUILD-01 through OD-P04-BUILD-06 remain approved; R4 order remains unchanged.
- P04-02C remains **NOT ACCEPTED**. P-04 remains **NO-GO**. Plugin activation/execution remains disabled.

## Approval record

The Owner Decision Register records the explicit 2026-11-30 outcomes. Any future change must be recorded separately with scope and conditions. Approval of architecture or attestation design does not imply approval of parser source, schema implementation, CI changes, signer credentials, Composer operations, Vendor changes, candidate assembly, deployment, or release operations.

The [Deferred Verifier Owner Decision Package](phase17-deferred-verifier-owner-decision-package.md) provides the evidence assessment for the still-deferred parser pin and CI/signer trust decisions. It does not change their status.

