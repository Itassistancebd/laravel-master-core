# Stage 17 — Architecture Batch 2L: P-04 Critical Blocker Resolution and Loader Design

**Verdict: BLOCKED — P-04 remains NO-GO. Plugin execution remains disabled.** The first-release recommendation is implementable as a data-only catalog and inspection path, but the current checkout does not enforce the Composer pre-bootstrap trust boundary or provide a queue path that avoids object deserialization. The production publication/trust source and the P-04 artifact-pointer/loading contract also remain owner decisions. This report proposes those decisions; it does not approve them or authorize implementation.

## 1. Executive verdict

Current controls are meaningful but bounded: isolated package discovery validates data and produces inactive descriptors; the default publisher trust store is unavailable; route ownership denies plugin execution; and `bootstrap/app.php` disables cached routes. These controls do not govern PHP execution that Composer's autoloader can trigger before Laravel bootstrap, nor Laravel's standard queue command deserialization before middleware. The owner register keeps P-04 pending until the loader, stale-route rejection, publication/readiness protocol, and execution interlock are demonstrated.

**Recommended first release:** keep packages strictly data-only and outside the host Composer graph. Support validated catalog/inspection only. Do not execute plugin code or expose plugin routes, providers, callbacks, events, scheduler entries, or queue handlers. Do not publish/activate packages merely because they were uploaded, discovered, signed, or cataloged. Keep route-cache consumption disabled until an owner-approved fail-closed loading/pointer contract is implemented and tested.

## 2. Actual-source evidence

| Evidence | Source finding | Boundary consequence |
|---|---|---|
| Application entrypoints | `artisan:10` requires `vendor/autoload.php`; `public/index.php:14` does the same. Both reach `bootstrap/app.php` only afterward. | Laravel bootstrap checks cannot protect code executed during Composer autoload. |
| Composer generated loader | `vendor/composer/autoload_real.php:38-39` requires registered files from generated `autoload_files.php`. | A dependency's `autoload.files` code can run before the Provider Guard. |
| Provider guard | `bootstrap/app.php:23-37` resolves the expected installed guard, checks its implementation identity, and calls `validateAndRefresh`; line 38 binds `routes.cached` to false. | This is a Laravel provider-discovery control, not a Composer pre-bootstrap interlock. Preserve it as defense in depth. |
| Composer project state | Root `composer.json` contains scripts and an `allow-plugins` list (2K report identifies lines 192-240). Root installed graph inventory recorded in 2K found zero reserved plugin package names/types. | Inventory is evidence about this checkout only. It is not a gate against a future package entering the graph. Composer scripts/plugins restrictions do not suppress runtime `autoload.files` in the generated loader. |
| Plugin packages | `packages/core/plugin-runtime/PLUGIN_PACKAGES.md` defines packages as isolated data directories and prohibits adding them to host Composer/vendor/autoload. `PluginManifestValidator` rejects unsupported manifest metadata; discovery reads/validates package data. | Correct target model, but this does not independently enforce the host Composer build graph. |
| Publisher trust | `PluginRuntimeServiceProvider` binds `UnavailablePublisherTrustStore`; `PLUGIN_PACKAGES.md` documents that no publisher/key or trust writer is configured. | Signatures can be checked, but no production publisher is trusted. No package is publication- or activation-eligible on this evidence. |
| Route boundary | `PluginRouteOwnershipRegistry::isPluginExecutionEligible()` returns `false`; bootstrap sets `routes.cached=false`. | Plugin route execution stays disabled. WeakMap ownership evidence is process-local and cannot itself survive a compiled route cache. |
| Owner decision | `phase17-consolidated-owner-decision-register.md:33` marks P-04 pending for a feasible transactional artifact pointer/cache-loading boundary; lines 128-134 retain P-04 NO-GO and require loader, stale-route, publication/readiness, and execution-interlock evidence. | Architecture proposal does not satisfy the owner gate. |

### Composer lifecycle and trust boundary

The relevant order is: the entrypoint includes `vendor/autoload.php`; Composer registers PSR-4/classmap mappings and loads `autoload.files`; only then does Laravel include `bootstrap/app.php` and run the Provider Guard. Composer scripts and installer plugins are a separate install/build-time execution surface. `--no-scripts --no-plugins` can suppress those Composer install hooks, but it does not make the generated runtime autoloader inert. PSR-4/classmap entries are mappings rather than immediate execution by themselves, but a requested class can load mapped PHP before or after bootstrap. The host dependency graph and its provenance are therefore trusted code inputs.

**Recommended boundary:** plugin packages remain data in a separate store and can never be host Composer dependencies. Before invoking Composer in a controlled build, a small standalone preflight (no Composer autoload) parses the root manifest and lock data and rejects reserved plugin package names/types in root requirements, development requirements, and resolved package records. Run the controlled install with scripts/plugins disabled; invoke only explicitly reviewed build steps. After install, independently inspect installed package records and generated autoload metadata and fail the build if any plugin package identity/type or plugin-owned autoload path is present. At application startup retain the existing Provider Guard, and verify deployed artifacts against the approved build inventory before serving requests.

**Failure behavior:** any parse error, unknown schema, graph mismatch, unexpected package/autoload entry, or verification outage fails the build/release closed before deployment. Never continue with a partially accepted graph. A sentinel `autoload.files` fixture must prove rejection happens before the sentinel executes; additional fixtures cover plugin PSR-4/classmap paths, scripts, and installer plugin metadata. Test ordinary Core autoload still works.

**Limitations:** this is a trusted-build and supply-chain boundary, not a PHP sandbox. A compromised Composer binary, build host, approved host dependency, or deployment artifact can still execute host code. The owner must approve the exact reserved identities, enforcement owner/location, artifact attestation, and deployment verification before implementation.

### Queue lifecycle and deserialization boundary

Laravel's `vendor/laravel/framework/src/Illuminate/Queue/Jobs/Job.php` decodes the raw JSON payload in `payload()` (lines 284-287). `fire()` parses the payload's `job` class/method, resolves the class, and calls the handler (lines 96-103). `Worker::process()` raises the before-job event and then invokes `$job->fire()` (lines 499-520). For Laravel `CallQueuedHandler`, `call()` obtains the command via `getCommand()` before calling `dispatchThroughMiddleware()` (lines 60-70); `getCommand()` calls PHP `unserialize()` directly or after decryption (lines 94-102). Object construction and possible autoload/wakeup therefore precede job middleware. Queue events and worker-level checks are not a substitute for validating before deserialization.

**First-release policy:** no plugin-defined Laravel jobs, handlers, queue dispatch, or serialized plugin-origin command payloads. Plugin packages remain declarative data. Any synchronous Core operation must take a validated scalar/data transfer object through a closed Core-owned API after authorization and current identity/generation checks; it must not accept a class name or arbitrary object graph from plugin data.

If later asynchronous plugin-related work is approved, use a dedicated Core-owned worker/queue envelope with strict JSON parsing, bounded scalar fields, a closed operation identifier enum, and explicit plugin identity plus catalog/generation binding. Validate authentication, authorization, schema, operation, identity, generation, and current eligibility before constructing any operation object. Do not route this envelope through Laravel `CallQueuedHandler`'s PHP-serialized command path. A Core-owned Laravel job class alone is insufficient protection against an untrusted serialized queue payload, because Laravel still unserializes the command before middleware. Tests must include malformed/nested object payloads and a sentinel `__wakeup` that is never invoked, plus a valid Core operation continuity case.

## 3. Recommended loader and publication model

### First-release states

Keep each state distinct and monotonic only where an explicit owner-controlled transition exists:

1. **Uploaded/staged** — bytes landed in a quarantine/staging area; this is not discovery or approval.
2. **Discovered** — isolated data store scan found the package; still untrusted and inactive.
3. **Manifest-valid** — strict schema, identity, version, path, file-type, size, and resource checks passed.
4. **Signature state** — absent, malformed/invalid, cryptographically valid, or unverifiable. A valid signature proves only the bytes/identity binding under that key.
5. **Publisher state** — unknown/unavailable, trusted, revoked, or compromised, as supplied by a separately governed trust source. Current default is unavailable.
6. **Publication decision** — explicit owner approval of this immutable artifact digest and release record, with actor/reason/time recorded. Upload, discovery, signature validity, and trust do not imply approval.
7. **Catalog availability** — an approved immutable release is visible in the catalog. Catalog visibility alone is not activation.
8. **Activation eligibility** — a separate host-owned desired-state decision after all P-04/P-05/P-06/P-07 and operational gates. No writer is implemented or authorized here.
9. **Runtime eligibility** — a further execution interlock; remains false in this first release.

No production publisher or trust source is selected. With the present unavailable trust store and no production key, no package can pass the publisher-trusted state. Even after trust exists, publication approval remains a separate owner decision.

### Capabilities and prohibitions

The first release may scan isolated package data, validate manifests and bounded resources, verify signatures when a trust record is available, expose safe metadata/status for Core-owned catalog/inspection screens, and let explicitly implemented Core code consume validated declarative data through typed contracts. Until a publication policy is approved, treat discovery as inspection only; do not represent discovered packages as approved/published.

Prohibited: `require`/`include`, PHP/class loading from package paths, Composer installation, providers, plugin routes, callbacks, event listeners, scheduler callbacks, migrations, frontend entrypoints, plugin-defined queue handlers, activation writers, and arbitrary execution. Existing route cache remains disabled. Fail closed on invalid or stale state; preserve Core availability where the current control permits it without converting an unavailable catalog into a trusted empty catalog.

### Publication and pointer boundary

Publication should bind an immutable artifact digest, validated manifest, valid signature, trusted publisher, explicit owner approval, and durable audit record. A transactional catalog/pointer update must expose either the previous complete approved artifact set or the new complete approved set, never a mixed/partially written set. Readers reject stale generation, digest mismatch, unknown identity, unsupported schema, corruption, or incomplete publication. The existing owner register requires a feasible cache-loading boundary and stale-route rejection proof before P-04 can be reconsidered. No pointer schema, database writes, route loader, or transaction model is approved by this report.

## 4. Decision matrix

| Blocker | Existing behavior / failure mode | Options | Recommendation and required changes/tests | Operational impact / residual risk | Owner approval |
|---|---|---|---|---|---|
| Composer execution | Composer autoload precedes Laravel guard; `autoload.files` executes then; graph inventory is only observational. | Rely on bootstrap guard; isolate plugin data only; or enforce preflight + post-install graph/autoload verification in trusted build. | Choose data-only isolation plus preflight and post-install verification. Add adversarial sentinel-file, PSR-4/classmap, scripts/plugin metadata fixtures and normal Core autoload checks. Fail build before deployment on any discrepancy. | Adds deterministic build gates and artifact inventory. Does not sandbox compromised build tooling or approved host dependencies. | Yes: reserved identities, build enforcement location, attestation, rollout. |
| Queue deserialization | Laravel JSON payload then handler resolution; standard `CallQueuedHandler` unserializes before middleware. | Middleware check; Core Laravel job classes only; prohibit plugin queue; dedicated JSON worker. | First release prohibits plugin-origin queue and plugin jobs. If async later, dedicated strict JSON worker with closed operation IDs and identity/generation validation before object construction. Prove `__wakeup` never runs. | No asynchronous plugin work in first release; a later dedicated worker adds operations and monitoring. Core queue remains a trusted boundary. | Yes for any queue support/worker. |
| Plugin loader | Data-only discovery/validation; descriptors inactive; no execution eligibility. | Executable in-process loader; out-of-process sandbox; data-only catalog. | Keep data-only catalog/inspection; typed Core consumers only after separately approved publication policy. Test no package PHP load, no provider/route/queue registration, invalid data fail-closed. | Plugin functionality limited to declarative content. Host still trusts Core's own consumers. | Yes for any capability expansion. |
| Publication approval | No publication writer or approved publication process demonstrated; upload/discovery is not publication. | Auto-publish on upload/signature; owner approval; multi-party approval. | Require explicit approval bound to immutable digest, with durable actor/reason/time audit, separate from publisher trust and activation. Test each transition and replay/stale digest rejection. | Requires release review and audit operations; does not itself make a package executable. | Yes: approver authority, quorum, audit retention and revocation behavior. |
| Publisher trust dependency | `UnavailablePublisherTrustStore` default; no production identity/key/source. | Select a central DB, signed offline registry, external service, or leave unavailable. | Leave unavailable until owner selects governance/source. Define authenticated administration, key rotation, revocation, recovery, integrity and outage behavior; no inferred trust. | Packages remain unverifiable/ineligible until provisioned. Any chosen source adds operational dependency. | Yes: source, publisher identities, key governance, availability. |
| Route-cache policy | Bootstrap binds `routes.cached=false`; in-memory route ownership proof does not survive compiled cache; owner P-04 pointer contract pending. | Enable ordinary cache; keep disabled; later transactional artifact pointer. | Keep disabled. If later chosen, specify atomic publication/readiness and fail-closed stale/malformed cache rejection, then test old/new generation and rollback behavior. | Route-cache performance optimization unavailable for plugin routes; Core routes continue through current bootstrap policy. Residual cache-loader behavior must be proven before reconsidering. | Yes: P-04 contract and stale-route acceptance. |
| Windows/Linux symlink verification | Windows skips symlink tests when unavailable. Batch 2J workflow is scoped and installs without scripts/plugins, but has not run; it covers package resource and Provider Guard cache-target links, not path traversal or store-root symlink. | Accept Windows-only evidence; rely on workflow definition; obtain normal Linux CI evidence and add missing cases. | Keep Windows skips visible; add path traversal and package-store-root symlink coverage; obtain results from normal PR/push CI. Do not dispatch workflows. | Linux evidence remains outstanding until CI runs; filesystem semantics differ by platform. | No policy change for tests; owner acceptance of residual platform matrix remains required. |

## 5. Implementation batches after owner approval

These are proposals only and require separate authorization before any code/configuration changes:

1. **Owner decisions:** approve data-only first-release scope, Composer graph enforcement/attestation boundary, queue prohibition and future async contract, publication transition/approver, publisher trust source or continued unavailable state, and route-cache policy.
2. **Composer build boundary:** implement standalone manifest/lock preflight and post-install installed/autoload inventory verification; add isolated adversarial fixtures including a non-executed autoload sentinel. Preserve root lock unless a separately approved dependency change is required.
3. **Queue boundary:** encode the no-plugin-job rule in architecture/tests. If async is approved, design and implement the dedicated JSON-only worker and reject Laravel serialized command objects before any PHP unserialize path can see them.
4. **Catalog/publication:** add explicit staged/validated/trusted/approved/catalog states and immutable digest/audit transitions only after the approver and trust governance are decided. Do not add activation writers in this batch.
5. **P-04 loading contract:** decide whether cache remains disabled or an artifact pointer is required; if pointer, implement atomic publication/readiness and stale-generation rejection only after approval. Maintain execution disabled.
6. **Integrated security acceptance:** run focused adversarial tests and normal Linux symlink CI; verify generated artifacts and deployed graph. Collect P-04 evidence for owner review; do not automatically change P-04 status.

## 6. Unresolved assumptions and owner decisions

- Which package names/types are reserved and how aliases or package replacements are handled by the Composer preflight.
- Which trusted build system owns preflight, install flags, generated autoload inventory, artifact signing/attestation, and deployment verification.
- Whether the supported queue policy is permanent prohibition or a later dedicated JSON worker; queue backend authenticity and replay semantics are not decided here.
- Who can approve publication, whether multiple approvals are needed, how approval is revoked, and what audit retention applies.
- Which publisher trust source, publisher identities, key lifecycle, and recovery model are approved. None is selected in this report.
- Whether the first-release catalog exposes only inspection metadata or may feed specific Core-owned declarative consumers.
- Whether route caching stays disabled or a transactional pointer is required, including transaction/isolation, atomic filesystem/database visibility, stale state, rollback, and deployment readiness behavior.
- Required supported Windows/Linux filesystems and CI evidence matrix. The Linux workflow has not been executed in this investigation.

## 7. Verification, preservation, and status

- Investigation was read-only; no tests, Composer commands, workflows, database connections, migrations, or plugin execution were run in this batch.
- No application source, tests, Composer files, vendor files, or workflows were changed. The only intended workspace addition is this report.
- Git status was inspected before the report was written. The checkout already contained extensive modified tracked files and untracked work, including the prior Batch 2 reports, plugin-runtime package, architecture documents, and workflows. That work was left untouched; nothing was staged or cleaned. The report is a new untracked file and is not included in the pre-existing baseline.
- The temporary Composer test consumer was not accessed or removed.
- Plugin execution remains disabled; no provider, route, callback, lifecycle writer, or queue handler was enabled.
- P-04 remains NO-GO. No production readiness or P-04 closure is claimed.

**Recommended next batch:** owner decision record for the six architecture choices in Section 6, followed by a separately authorized Composer preflight prototype and adversarial test design. Keep plugin execution disabled throughout.
