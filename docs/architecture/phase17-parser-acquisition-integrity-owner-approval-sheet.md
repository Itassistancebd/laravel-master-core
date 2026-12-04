# Part 17 — Parser Acquisition and Integrity Owner Approval Sheet

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** human independent review is removed project-wide; Claude AI-assisted security audit is the accepted review approach. Security testing and audit evidence remain mandatory. Historical reviewer language in this sheet is not a current blocker.

**Decision context:** OD-P04-VERIFIER-02 — DEFERRED.  
**Date prepared:** 2026-11-30  
**Purpose:** Separate owner approvals for evidence acquisition, execution and integration. Approval fields remain intentionally unchecked; the owner separately selected `composer/semver` 3.6.0 solely as a Review Candidate.

## Existing gates preserved

- OD-P04-VERIFIER-01 and -03 remain OWNER APPROVED within bounded design scopes.
- OD-P04-VERIFIER-02 remains **DEFERRED** until an exact parser and evidence basis are approved.
- OD-P04-VERIFIER-04 remains **DEFERRED**; no CI/signer/trust identity is selected.
- OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS**. The isolated verifier/parser receives no production artifact exception.
- P04-02C remains NOT ACCEPTED; P-04 NO-GO; P-06 pending; plugin activation/execution disabled; R4 order unchanged.

**Owner selection recorded — 2026-11-30:** “I select composer/semver 3.6.0 only as a Review Candidate.” It is the sole selected review candidate. `composer/semver` 3.5.2 is not selected. The overall OD-P04-VERIFIER-02 decision remains **DEFERRED**; 3.6.0 is not verified or approved for use. No package download or installation is authorized.

Candidate evidence currently shows 3.6.0 as the latest stable Packagist listing observed on 2026-11-30. Its official Composer lock record contains a GitHub zipball URL and source reference but an empty `shasum`; no archive bytes, publisher authentication, source-to-archive match, or conformance execution exists.

## A. Exact parser release selection

- **Purpose:** Select an immutable `composer/semver` release for the isolated verifier, if evidence qualifies.
- **Exact scope:** Version, full source commit, tag/release identity, signature/publisher identity, archive reference, PHP support target, and conditions. No floating `latest` or branch selection.
- **Evidence required:** Authenticated source/tag identity; candidate archive identity; license/dependency review; exact API and PHP assessment; source-to-archive evidence; conformance plan and supported Composer semantic target.
- **Risks:** Registry recency may be mistaken for safety; a signed tag may not authenticate archive bytes; newer semantics may differ from existing vectors.
- **Alternatives:** Preserve 3.6.0 as review candidate while deferring parser approval; reject it after review and separately assess another design; reconsider 3.5.2 only through a new explicit owner selection.
- **Recommendation:** The owner has selected 3.6.0 solely for review. Keep parser approval and overall OD-P04-VERIFIER-02 **DEFERRED** until evidence gates close.
- **Review-candidate selection status:** OWNER SELECTED — `composer/semver` 3.6.0 only; not parser approval.
- **Parser approval status:** ☐ APPROVE parser for use (requires final evidence and separate owner decision)  ☐ DEFER  ☐ REJECT
- **Owner authorization:** Owner name/signature: ____________________ Date: __________

## B. Controlled archive acquisition

- **Purpose:** Acquire the exact owner-selected archive for evidence review only.
- **Exact scope:** Download exact official URL into a disposable external evidence directory; no Composer install and no copy into project or Vendor.
- **Evidence required:** Approved candidate identity/URL; approved network/tool boundary; URL/redirect/response records; byte count, archive format, timestamp, tool identity; evidence directory isolation proof.
- **Risks:** Wrong archive, redirected source, path traversal during extraction, credential leakage, accidental project/Vendor writes.
- **Alternatives:** Defer acquisition; require an independently supplied archive plus provenance; use a source-only review if owner accepts the limitation.
- **Recommendation:** Approve only after A specifies an exact immutable candidate and destination/tool boundary.
- **Approval status:** ☐ APPROVE exact URL/destination/tool conditions: ____________________  ☐ DEFER  ☐ REJECT
- **Owner authorization:** Owner name/signature: ____________________ Date: __________

## C. Digest and source-integrity verification

- **Purpose:** Establish identity of acquired bytes and correspondence to authenticated source.
- **Exact scope:** Compute SHA-256; verify candidate source/tag/publisher evidence; compare archive tree with authenticated source; record differences and normalization.
- **Evidence required:** Acquired bytes, independently sourced publisher key identity, signature result, source commit/tree, archive digest, comparison method/tool and independent reviewer.
- **Risks:** Digest may be misrepresented as authenticity; empty registry shasum; archive generation may differ from source; compromised key or tool.
- **Alternatives:** Defer; reject candidate if provenance cannot be established; require publisher-supplied signed provenance and independently compare.
- **Recommendation:** Approve only after separate acquisition and key/source provenance are authorized; a local hash alone is insufficient.
- **Approval status:** ☐ APPROVE exact verification method/tool/reviewer: ____________________  ☐ DEFER  ☐ REJECT
- **Owner authorization:** Owner name/signature: ____________________ Date: __________

## D. License and dependency inspection

- **Purpose:** Determine exact redistribution obligations, runtime dependencies, dev dependencies and parser footprint from verified bytes.
- **Exact scope:** Read archive LICENSE and `composer.json` as data; compare with registry metadata; no package install or autoload generation.
- **Evidence required:** Integrity-qualified archive, exact file digests, license/notice review, runtime/dev dependency list, independent reviewer findings.
- **Risks:** Registry fields may not match bytes; omitted notices or transitive dependencies; accidental Composer execution.
- **Alternatives:** Defer; reject candidate; require a legal/supply-chain reviewer before any execution.
- **Recommendation:** Perform only after C establishes the archive identity; never infer exact license from the package page alone.
- **Approval status:** ☐ APPROVE static inspection of verified archive: ____________________  ☐ DEFER  ☐ REJECT
- **Owner authorization:** Owner name/signature: ____________________ Date: __________

## E. Isolated parser execution for conformance testing

- **Purpose:** Execute the approved third-party parser only to produce constraint conformance evidence.
- **Exact scope:** Disposable isolated harness, exact verified bytes, pinned PHP and Composer semantics oracle, prewritten vectors, no network or project/vendor access, deterministic input/output capture.
- **Evidence required:** A–D complete; exact parser and oracle identities; execution isolation design; resource limits; vectors, expected results, logs and independent review.
- **Risks:** This is third-party code execution; parser defects, harness escape, dependency/autoload execution, non-reproducible oracle, hidden environment access.
- **Alternatives:** Continue deferral; use a separately authorized static source review only (not conformance evidence); consider another approach through owner decision.
- **Recommendation:** Do not authorize until integrity evidence and a concrete isolated harness are reviewable. No host-process PHP sandbox claim.
- **Approval status:** ☐ APPROVE exact harness/PHP/oracle/network/resource scope: ____________________  ☐ DEFER  ☐ REJECT
- **Owner authorization:** Owner name/signature: ____________________ Date: __________

## F. Verifier integration implementation

- **Purpose:** Integrate an approved parser into the isolated dependency verifier.
- **Exact scope:** Separate verifier implementation; input/output schema; graph closure; deterministic failures; no Laravel app autoload, Composer CLI, scripts, plugins, arbitrary package code, production artifact or Vendor changes.
- **Evidence required:** A–E outcomes; approved architecture; implementation plan/diff; threat review; tests; exact dependency and license evidence; separate authorization for every repository path and operation.
- **Risks:** Parser mistaken for solver; production dependency exception; false acceptance of incomplete graph; accidental autoload/execution.
- **Alternatives:** Keep deferred; implement a separately owner-approved first-party design; reject parser integration.
- **Recommendation:** Not ready for authorization until parser and graph requirements are evidence-qualified. Do not place parser in production artifact.
- **Approval status:** ☐ APPROVE bounded files/scope/criteria: ____________________  ☐ DEFER  ☐ REJECT
- **Owner authorization:** Owner name/signature: ____________________ Date: __________

## G. CI integration

- **Purpose:** Run the isolated verifier with an auditable identity and trusted result path.
- **Exact scope:** Workflow, runner, permissions, credential exchange, evidence retention and signer/result verification must be enumerated. No production secrets or repository setting changes are implied by parser approval.
- **Evidence required:** OD-P04-VERIFIER-04 resolution; provider/runner identity; workflow immutability; least privilege; isolation; no secret exposure; signer/trust architecture; hosted results and independent verification.
- **Risks:** Untrusted runner/workflow, mutable actions, credential theft, unbound attestations, stale or replayed results.
- **Alternatives:** Keep local fixture-only evidence; use separately operated verifier; defer CI integration.
- **Recommendation:** Keep deferred until CI/signer trust is separately resolved and actual hosted evidence can be authorized.
- **Approval status:** ☐ APPROVE exact workflow/provider/permissions/identity: ____________________  ☐ DEFER  ☐ REJECT
- **Owner authorization:** Owner name/signature: ____________________ Date: __________

## Approval sequencing note

These are independent approval gates, not blanket authorization. Approval of A does not approve B–G. Approval to inspect archive bytes does not authorize executing them. Approval to execute a parser does not authorize verifier integration, Composer operations, Vendor changes, CI, signing, Trust Set, production builds, or deployment. Owner decisions must be entered through the existing register process; this sheet does not change that register.
