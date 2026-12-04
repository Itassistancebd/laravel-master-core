# Part 17.3 — trusted cache evidence and publication proposal

**Status:** architecture proposal only, 2026-12-02. Option A is **OWNER APPROVED as the preferred first-release design direction** on 2026-12-02; implementation is **not authorized**. P-04 remains NO-GO; plugin activation and execution remain disabled. This document does not advance Parts 17.4–17.5.

## 1. Current repository evidence

- `bootstrap/release_integrity.php` verifies a signed schema-v2 release inventory before Composer/Laravel. Its optional artifacts include the known Laravel cache files; unknown cache artifacts are rejected. `public/index.php` and `artisan` pass only a production-verified release ID into process constants. `EntrypointVerifiedApplicationReleaseProvider` exposes that ID or `null`.
- `RuntimeCacheEvidence` holds expected/observed release and generation, route/config digests, package manifest/content digests, a cache digest, readiness, Trust Set and inventory statuses. `RuntimeCacheConsistencyVerifier::assess()` compares these supplied fields and returns `Ready`, `Invalidate`, `Blocked`, or `Unavailable`. It does not fetch, attest, publish, load, or clear caches. Its digest is an unkeyed consistency checksum, not an authenticity proof.
- `PluginRuntimeServiceProvider` binds the verifier but no evidence provider. `MetadataOnlyPluginRuntimeBootstrap` checks Safe Mode, catalog, verified release, package integrity, activation snapshot and eligibility, then returns metadata only. `PluginRuntimeBootstrapResult::toSafeArray()` always says `cache_assessment=evidence_unavailable`, `cache_reason=cache_evidence_provider_unavailable`, `cache_ready=false`, `execution_enabled=false`.
- `RuntimeCacheConsistencyVerifierTest`, `MetadataOnlyPluginRuntimeBootstrapTest`, and `RuntimeStatusCommandTest` test the isolated verifier and current fail-closed status. No production cache evidence provider, immutable cache-set publisher or runtime publication verifier was found in current Runtime source.
- The consolidated roadmap's 17.3B/P04-04 requires an immutable route/config pair and fenced authoritative publication, with fresh-process and crash tests. The owner register's P-06 D1–D8 approves external Operator-controlled orchestration, single-node first-release readiness and fail-closed reconciliation as policy; exact mechanics and Runtime Acceptance remain open. The lifecycle plan explicitly says cache readiness stays false until an accepted provider and publication path exist.

## 2. Existing authority and boundaries

The release-integrity gate is the existing approved verifier of immutable release bytes and release identity. The production Trust Set and release-signing authority attest the release manifest; the Plugin Runtime publisher trust store is a separate, currently unavailable package-publisher mechanism and cannot attest cache publication. `VerifiedApplicationReleaseProvider` exposes only a release ID. Neither that ID nor a cache digest alone proves that a mutable publication pointer is authoritative, current, or complete.

The Operator-controlled deployment component may **generate** and **publish** a candidate cache set after release verification, within separately approved deployment controls. It must not grant itself Runtime trust by writing a `ready` field. A Core-owned runtime evidence provider should read independently verified release inventory, authoritative generation/publication state, and the actual selected cache bytes. Only a Core-owned verifier, using the approved release Trust Set and independently controlled publication authority, may attest those facts as trusted for the cache assessor. Bootstrap Readiness consumes the resulting assessment; it cannot infer trust from plugin metadata or set execution eligibility. Plugin execution remains a separate P-04 gate and is disabled throughout this proposal.

## 3. Alternatives

| Option | Components and trust assumption | Advantages | Limits and failures | Fit |
| --- | --- | --- | --- | --- |
| A. Release-contained immutable cache pair | Operator builds route/config caches before sealing the signed release inventory; existing release signer includes exact bytes or explicit absence. Runtime rechecks active release identity, signed inventory entries and actual bytes, then checks authoritative generation and package inventory. | Reuses the existing release verifier and Trust Set; no new signing authority. A complete signed release cannot silently acquire changed cache bytes. | Cache regeneration requires a new signed release; signed bytes do not establish a current generation or completed promotion. Requires an independently accepted generation source and active-release pointer semantics. | Preferred for first-release single-node scope, subject to owner approval and fresh-process proof. |
| B. Post-release separately attested cache set | Operator builds an immutable set after release sealing and publishes a fenced pointer plus a separately authenticated statement binding release, generation and digests. Runtime verifies the statement, pointer and bytes. | Allows cache build/promotion apart from release build. | Needs a new signing/key or equivalent independently authorized attestation system, rotation and recovery rules, plus atomic pointer and fencing proof. A plain checksum or writable DB row is insufficient. | More authority and operational complexity than current decisions approve; defer unless A is infeasible. |

**Approved direction:** Option A is owner-approved as the preferred first-release architecture direction: one immutable Route Cache/Config Cache pair whose bytes are intended for the signed release inventory, using the existing release-signing authority and Trust Set. Option B remains deferred. This is design-direction approval only: the release verifier currently authenticates the release and allowed cache files, but there is no accepted complete route/config publication protocol or independent current-generation check. If caches must be built after sealing, A cannot cover them; any alternative authority requires a separate owner decision.

## 4. Proposed evidence lifecycle and contracts

1. **Generation:** the Operator deployment tool creates a complete route/config pair from the intended release and generation in an isolated candidate. Plugin-controlled PHP, callbacks and classes are excluded under P04-01. Exact cache paths, format, path safety and loader behavior need P-04 approval.
2. **Attestation:** for A, the existing release-signing authority seals the candidate pair's exact bytes in the signed release inventory, including absent-artifact declarations where applicable. Record release ID, signed manifest digest/identity, generation, route/config digests, package manifest/content digest map, artifact-set identity, build identity, and verification time. The signed release inventory is authoritative for bytes; generation and publication authority require independent verification.
3. **Publication:** external Operator-controlled orchestration verifies the candidate before changing an authoritative active pointer. Publication evidence must record candidate/previous set IDs, release ID, expected generation, signed-manifest identity, pair digests, fencing/operation identity, preparation and commit outcome, and reconciliation result. Publish a whole immutable set via one fenced selection; never replace live files sequentially. An interrupted or ambiguous switch leaves the new set unready until authoritative state is reconciled. Exact storage, pointer, transaction, lease, and retention mechanics need design and approval.
4. **Runtime verification:** a proposed Core-owned `TrustedRuntimeCacheEvidenceProvider` would take the entrypoint-verified release ID and read only the accepted authoritative generation/selection source, signed release inventory, and selected artifact bytes. It would return a verified `RuntimeCacheEvidence` plus provenance/freshness result, or a typed unavailable/blocked result. It must compare the active release pointer, signed-manifest identity, generation, complete pair and package inventory before supplying `trustSetStatus=trusted`, `inventoryStatus=complete`, or `readinessStatus=ready`. The existing verifier then performs its consistency assessment. Its `digest()` remains a checksum and must not be the trust anchor.
5. **Bootstrap:** only a verified provider result may reach the existing assessor. Readiness reports separate provider/provenance and cache-consistency outcomes. Safe Mode takes precedence and remains metadata-only. `cache_ready` may reflect a successful assessment only after all source checks pass; `execution_enabled` remains false. A future execution adapter requires independent P-04, P-05/P-06 and installed-runtime acceptance and is outside this proposal.

Conceptual contracts, without source changes:

| Contract | Inputs | Output and binding | Failure result / trust assumption |
| --- | --- | --- | --- |
| Deployment cache-set publisher | Verified candidate release, expected generation, complete pair and Operator fence | Immutable set and committed selection evidence bound to release, generation, manifest and pair digests | No ready claim on partial, lost fence or ambiguous commit; external Operator authority, not runtime authority |
| Core cache evidence provider | Entry-point verified release ID, authoritative selected set/generation, signed inventory, observed bytes | Verified facts suitable for `RuntimeCacheEvidence`, plus provenance and freshness | Missing/malformed/inconsistent/unreadable source returns unavailable or blocked; no plugin-controlled input is trusted |
| Bootstrap cache assessor | Only provider-verified evidence | Existing `RuntimeCacheAssessment` and separate readiness diagnostics | Any provider or verifier failure keeps cache unready and execution disabled |

The existing `RuntimeCacheEvidence` lacks publication identity, manifest identity, provenance/freshness and an independent authority result. These may require a wrapper or narrowly revised contract; their exact fields, validation order and status mapping require owner review. A caller-provided `trusted` string is never sufficient proof.

## 5. Failure behavior

| Condition | Proposed readiness behavior |
| --- | --- |
| Evidence absent or provider unavailable | `Unavailable`; cache unready; no execution |
| Malformed evidence, invalid Trust Set/signature or digest mismatch | `Blocked` or `Unavailable` according to proven cause; cache unready; no execution |
| Release/pointer identity mismatch | Reject selected set; cache unready; no execution |
| Generation mismatch, stale evidence, changed active release or selected bytes | Invalidate assessment, re-read authoritative state before any new readiness claim; no automatic publication or execution |
| Publication incomplete, interrupted or ambiguous | No `ready` assertion; reconcile authoritative selection under Operator control; no guessed success or automatic activation |

The current verifier's `Invalidate` plan is advisory (`routes`, `config`); it does not authorize deleting or rebuilding cache files. All mandatory P-06 readiness checks remain separate. A cache pass alone cannot make the node READY.

## 6. Owner decisions still required

1. **Resolved 2026-12-02:** Option A's release-contained immutable Route Cache/Config Cache pair is approved as the preferred first-release design direction; existing release signing and Trust Set are preferred. Option B is deferred. This does not approve exact implementation or attest post-signing bytes.
2. Approve the exact authoritative generation source, immutable set/pointer and fencing protocol, freshness rule, signed-manifest identity binding, and crash/reconciliation behavior. P-06 D1–D8 policy is already approved; this is implementation detail, not a request to repeat those decisions.
3. Approve P-04 loader/route provenance and pre-execution boundary, including how Core remains available with a failed plugin cache. P-04 remains NO-GO until negative installed-runtime evidence is accepted.
4. Separately authorize source/tests, any schema or environment work, and eventual deployment/Runtime Acceptance. No Trust Set, signing-key, database, migration or release change is approved by this proposal.

## 7. Smallest Part 17.3 implementation sequence and acceptance

After those decisions and separate source authorization: specify exact cache-set and provenance schemas; implement isolated generation and signed-inventory inclusion; implement fenced whole-set publication and reconciliation; implement independent Core runtime verification/provider; wire only verified facts to the existing cache assessor and Bootstrap Readiness; keep execution disabled. Do not add an active-provider adapter in this sequence.

Focused acceptance must cover valid trusted evidence; missing, malformed and invalid evidence; bad signature or digest; stale evidence; release/pointer and generation mismatch; pair/inventory mismatch; interrupted and ambiguous publication; provider exception/unavailability; Safe Mode precedence; fresh-process cache loading and stale/untagged route denial; Core availability; and `execution_enabled=false` on every failed case. Fixture tests alone cannot close P-04 or P-06 Runtime Acceptance: installed-runtime and named-host evidence remain separate gates. Tests must explicitly describe the provider as proposed until implementation exists.

**Implementation is not authorized by this document or the 2026-12-02 design-direction decision.** No cache was generated or published, no plugin was activated or executed, and no P-04 acceptance or GO status changed.
