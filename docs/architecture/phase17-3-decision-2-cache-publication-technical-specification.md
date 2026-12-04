# Part 17.3 — Decision 2 cache publication technical specification

**Status:** technical specification for Owner Decision 2, 2026-12-02. Owner Register §21.2 approves the **signed pair per state-changing generation design direction only**. Publication, fencing and recovery mechanics remain **OPEN / NOT APPROVED**. No implementation or operational authorization follows from this specification.

## 1. Evidence and scope

**Approved direction:** Owner Decision Register §21.1 approves Option A as the preferred first-release design: one immutable Route Cache/Config Cache pair, with both exact byte sequences intended for the existing signed release inventory. The existing release signer and Trust Set are preferred; separately attested post-release caches remain deferred. This approval does not accept a publication mechanism or change P-04 NO-GO.

**Approved generation principle (§21.2):** Each state-changing Activate or Deactivate advances canonical plugin-state generation exactly once; a no-op does not. Every resulting generation requires a newly signed release with a new indivisible Route Cache/Config Cache pair before Plugin Runtime can become ready again. A pair is valid only for its exact verified Release ID and generation; missing half-pair or identity/generation mismatch fails closed. The previous pair cannot be reused for a newer generation. This is design direction, not an implemented lifecycle admission or publication barrier.

**Existing implementation:** `bootstrap/release_integrity.php` independently checks an operator-controlled active-release pointer, canonical signed schema-v2 manifest, Trust Set, complete artifact inventory, and actual artifact hashes before autoload. Known optional cache paths include `bootstrap/cache/config.php` and `bootstrap/cache/routes-v7.php`, but the current manifest can declare each absent independently; it does **not** enforce a complete pair, generation or publication fence. The pointer currently binds only `release_id`, `release_root`, and `schema_version`. `public/index.php` and `artisan` expose a verified release ID to `EntrypointVerifiedApplicationReleaseProvider` only on production verification.

`master_core_plugin_runtime` singleton generation is read by `DatabaseActivationSnapshotRepository` through the explicit `plugin_runtime` connection and checked with `CanonicalGeneration`. Current `PersistentRuntimeLeaseManager` uses the Runtime singleton, deployment lease, operation and fencing token for lifecycle writes. It is not a cache publisher; its operation-bound lease cannot be assumed to authorize deployment publication. The DDL proposal describes release, artifact-set and node-cache records, but exact DDL/semantics and MySQL qualification are not accepted. `RuntimeCacheEvidence`/`RuntimeCacheConsistencyVerifier` assess supplied fields and an unkeyed consistency digest; they establish no provenance. Provider wiring has no trusted cache evidence source. `PluginRuntimeBootstrapResult` still reports unavailable cache evidence and always disables cache readiness and execution. The [Part 17.3 proposal](phase17-3-trusted-cache-evidence-publication-proposal.md) records these boundaries.

**Policy:** Owner Register §13 P-06 D1–D8 approves single-node, external Operator orchestration, mandatory readiness checks, strict barrier and fail-closed reconciliation. §20 approves lifecycle lock ordering/fencing, not an external cache publication transaction. P04-04 in the consolidated roadmap calls for a whole immutable route/config pair and pre-execution guard; those are proposed and unaccepted.

## 2. Authoritative generation and release binding — proposed

Use the canonical nonnegative generation in the authoritative Central MySQL `master_core_plugin_runtime` singleton as the source of truth for plugin-state generation, read in a consistent view through explicit `plugin_runtime`. A candidate pair's generation is a **claim** until an independently verified publication record binds it to the entrypoint-verified release ID, signed-manifest identity, pair ID and authoritative generation. The signed release inventory authenticates bytes and release identity; it does not by itself prove that a generation is current. A stale or unavailable singleton, release association, or consistent read makes the pair unready.

The exact release-to-generation association, whether a release/artifact-set row or another approved record, remains Decision 2 design detail and exact DDL review. The current `master_core_plugin_releases` and `master_core_plugin_artifact_sets` proposal is not implementation proof. A generation increment during or after verification invalidates the result until a fresh complete verification. A point-in-time check cannot alone authorize later plugin callbacks.

Under approved §21.2, a state-changing lifecycle operation leaves the prior pair stale. Plugin Runtime cannot regain readiness until a **newly signed release and its matching new pair** have been independently verified and published for the resulting generation. No-op operations do not require a new generation's pair on this ground. Current source does not enforce this barrier or generate the next pair; activation and execution remain disabled.

## 3. Pair identity and immutable artifact requirements — proposed

Pair identity is a canonical digest over a versioned, domain-separated record containing `release_id`, signed-manifest digest/identity, canonical generation, exact Route Cache and Config Cache path, size and SHA-256, and the required package manifest/content digest map. The digest is an identifier and consistency check, **not** a signature. The signed inventory must list both cache artifacts as present with their exact hashes and sizes; one present and one absent is invalid for a plugin-ready pair. The pair belongs inside one immutable release root. No later mutation of either file is allowed; a changed cache requires a newly signed release under Option A. Cache paths must be constrained by the existing release verifier's path and unsupported-artifact policy. Exact canonical format, route/cache loader semantics and package inventory source require approval before implementation.

The current verifier accepts optional cache absence, so Core-only boot may still use its existing behavior; that state cannot count as a plugin-ready pair. `RuntimeCacheConsistencyVerifier::digest()` currently covers release, generation, route/config hashes and package map, but not signed-manifest or publication identity. A proposed Core provider must independently establish those missing facts before producing evidence for that verifier.

## 4. Publication mechanism comparison

| Mechanism | Atomicity and fencing | Crash recovery / fresh-process behavior | Storage and compatibility | Security limit |
| --- | --- | --- | --- | --- |
| **A1: whole-release pointer promotion** | Prepare a fully signed immutable release, then atomically replace the existing operator-controlled active-release pointer to select the whole root. A separate approved Operator publication fence and compare-before-swap must prevent a stale writer from replacing a newer selection. | A fresh process uses the entrypoint's existing pointer and release verification. A crash before swap leaves old selection; after swap but before acknowledgement requires re-read and reconciliation. | Reuses current pointer shape and verifier. Requires protected external pointer storage, platform-specific atomic replace/durability proof and an authoritative generation/commit record. | Filesystem rename alone is not a distributed fence and is not atomic with a database commit. Current pointer omits generation/fence; current verifier does not verify a cache pair. |
| **A2: authoritative database selection of a signed release/pair** | Short fenced transaction updates one selected release/pair row after immutable candidate verification, using singleton/lease/operation checks in approved order. | A fresh process must resolve selected state before cache load and still verify signed bytes. Ambiguous transaction commit requires authoritative row/operation reconciliation. | Fits conceptual Runtime release/artifact tables and central generation, but needs exact accepted DDL, read-before-load design, database availability and pre-autoload integration. | Current entrypoint relies on an external pointer; adding DB selection before autoload changes a security boundary. DB state cannot replace signed byte verification. |

**Conditional recommendation:** A1 minimizes changes to the current pre-autoload verifier and selects a complete immutable release, so it is the preferred mechanism to investigate for the approved single-node profile. It is **not accepted as safe yet**: prove same-filesystem atomic replacement and durability on the target host, independently fenced compare-and-swap, generation binding, and no mixed process/cache state. If these cannot be demonstrated, present A2 or a revised mechanism for separate owner review. Never treat a filesystem rename and database update as one atomic commit without an accepted reconciliation protocol.

## 5. Proposed publication and fencing protocol

1. **Prepare:** external Operator orchestration obtains a separately approved deployment publication authority/fence. Build a candidate release root and complete cache pair without changing active selection. Sign its inventory using the existing approved signer and verify it with the same production gate. Record immutable candidate ID, release ID, manifest digest, generation, pair digest, operation ID, fence and previous selection.
2. **Verify:** independently read current Central generation and expected publication state. Verify both cache hashes/sizes, signed inventory, package digest map, exact release root/path safety and loadability before promotion. No plugin code is executed as a proof step. Preserve Core service when candidate fails.
3. **Commit:** revalidate owner, operation, monotonic fence, expected previous selection and generation immediately at the publication boundary. Promote one whole-release selection using the approved atomic mechanism. A stale owner must fail even if its local files remain writable. The current Runtime lease implementation does not yet protect the filesystem effect; a deployment-specific interlock or accepted extension is required. Avoid holding a DB transaction over filesystem/network work.
4. **Post-commit:** re-read the authoritative selection and generation, verify the selected release and exact cache bytes in a fresh process, then record outcome and verification time. Acknowledgement occurs only after this proof. Publication evidence must identify previous/candidate/selected IDs, release/manifest/pair/generation, owner/operation/fence, preparation result, commit observation and reconciliation result. A local log line or timeout is not commit proof.

If using A1, the external pointer's existing release ID/root must be independently compared with the verified candidate and the authoritative generation association. Any extra pointer fields require separately approved contract changes. If using A2, the entrypoint and fresh-process loader must be redesigned and accepted before it can select caches.

## 6. Crash, stale owner and ambiguous outcomes

| Event | Required response |
| --- | --- |
| Crash before selection change | Candidate remains unselected; verify current selection and generation before retry; no ready claim for candidate. |
| Crash during selection change | Treat outcome as unknown; inspect authoritative pointer/selection and persisted operation/fence evidence; reject partial/malformed selection. Do not retry blindly. |
| Crash after selection but before acknowledgement | Re-read selection, generation, signed manifest and actual pair; acknowledge only if all agree. Otherwise fail closed and require Operator reconciliation. |
| Lease lost or stale fence | Stop before any side effect; prevent stale overwrite via an independently enforced compare-and-swap/fence. Lease expiry alone neither proves failure nor success. |
| Pointer inconsistent, missing or mismatched artifact | New pair NOT_READY; no fallback to unverified bytes. Core may remain available where safe; plugin paths remain blocked. |

Rollback is a new, fenced publication of a **verified** prior release whose generation and cache pair remain authoritative; it is not an implicit fallback. If the selected outcome cannot be established, keep readiness closed and request Operator-authorized reconciliation under P-06 D7.

## 7. Core runtime verification and Bootstrap Readiness

A future Core-owned provider must use the entrypoint-verified release ID, not a plugin-supplied string. It must independently check signed manifest/Trust Set status, active release-root/pair identity, authoritative generation and committed publication evidence, then hash the actual Route and Config Cache bytes from the selected immutable root. It must verify pair completeness, manifest/pair/package digests, path safety, freshness and consistency of a second authoritative selection/generation observation around the read. A changed state triggers fail-closed retry/reassessment, never a stale `Ready`. Exact freshness window and race/loader interlock need approval.

Only verified provenance facts may populate `RuntimeCacheEvidence`; a caller's `trusted`, `complete` or `ready` strings are not evidence. The existing `RuntimeCacheConsistencyVerifier` then checks consistency, while Bootstrap Readiness reports provenance and cache assessment separately. Full P-06 node readiness also requires identity, DB, workers/scheduler and Core health. Cache readiness alone cannot enable plugin execution. `execution_enabled` remains **false** in every current and proposed unverified condition; an active-provider adapter is outside this specification.

## 8. Acceptance tests to require, not yet run

- Complete signed pair with authoritative release/generation and fresh-process verification; both exact bytes load only through the accepted guard.
- State-changing Activate/Deactivate advances generation exactly once; no-op does not. The old signed pair is rejected at the new generation, and readiness returns only after a newly signed release with a new matching pair is verified and published.
- One missing, modified, swapped, symlinked or path-escaped artifact; missing half-pair; manifest/pair/package digest mismatch.
- Entry-point release, pointer, manifest or publication release ID mismatch; generation change before/during/after verification.
- Stale/lost fencing token and concurrent publishers, including old writer attempting to overwrite a newer selection; prove the loser cannot publish.
- Crash before, during and after selection; interrupted publication; ambiguous commit and idempotent authoritative reconciliation; no timeout-based success.
- Fresh-process HTTP and CLI cache-on/cache-off tests, stale/untagged route denial before side effects, and Core availability when cache verification fails.
- Evidence provider missing/malformed/unavailable/throwing, stale evidence, Safe Mode precedence, cache unready and `execution_enabled=false` for all failures.

These are required future tests, **not passed results**. Fixture tests do not establish actual-host atomicity/durability, installed-runtime P-04 acceptance or P-06 Runtime Acceptance.

## 9. Unresolved Decision 2 items and prerequisites

**Resolved design principle:** §21.2 requires a newly signed release and new exact-generation indivisible pair after every state-changing Activate/Deactivate; no-op leaves generation unchanged. Option B remains deferred.

**OPEN / NOT APPROVED:** the exact authoritative release/database-generation association; A1 whole-release pointer promotion versus another selection mechanism; host-enforced pointer CAS/fencing and stale-publisher exclusion at the write; publication operation identity and ambiguous-outcome evidence; crash recovery before/during/after selection; filesystem atomic replacement/durability; HTTP, CLI, worker and OPcache freshness; safe Core-only behavior during blocked plugin cache readiness; canonical pair/manifest identity format; and all-or-nothing cache inventory enforcement. Each needs contract review, failure/race tests, fresh-process and installed-runtime checks, and applicable target-host proof. A database transaction and filesystem pointer replacement must never be claimed atomic together. Any changed pointer, evidence or DB contract needs separate explicit source/schema authorization and review.

Before implementation: retain approved Option A and §21.2 direction and Option B deferral; resolve the open technical decisions; complete P-04 loader/route boundary design; settle exact contract and, if needed, DDL acceptance; obtain scoped source/test and later host/DB permissions; prove installed-runtime and named-host behavior; obtain independent P-04 and P-06 acceptance. P-04 remains **NO-GO**, and plugin activation/execution remain disabled. **This document records only the approved design direction and does not authorize implementation or protected operations.**
