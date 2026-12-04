# Phase 17 â€” Consolidated Implementation Roadmap

**Project:** Laravel Master Core
**Status:** Consolidated dependency-aware plan; no new implementation or operational authorization
**Completed baseline:** Stage 17.2 host provider-metadata guard; preserve exactly.
**Current local-development prioritization (2026-12-02):** See the [Part 17 development roadmap dashboard](phase17-development-roadmap-dashboard.md). Its original six stages remain in order; production host/publication work is tracked separately as **DEFERRED — DEPLOYMENT**, without changing acceptance gates or the historical detailed plan below.

**Current gate snapshot:** P-04 **NO-GO**; P-05 D1-D5 **owner-approved policy, implementation pending**; P-06 D1-D8 **owner-approved policy, Runtime Acceptance pending/blocked**; P-07 **accepted only for exact GitHub Actions Run #5 matrix**. Plugin activation and execution remain disabled. Part 17 remains open.

## 1. Operating rules

- Follow [the owner decision register](phase17-consolidated-owner-decision-register.md); do not infer approvals from prototypes.
- Preserve the Stage 17.2 `bootstrap/app.php` metadata-guard integration. Do not relabel it or silently redefine its scope.
- All schemas and artifacts below are proposals; owner review and explicit implementation authorization are prerequisites.
- Keep Composer discovery metadata-only and provider-free.
- Newly discovered plugins remain inactive. Unknown/unavailable/untrusted state fails closed for plugins, while Core remains available.
- Use isolated SQLite for local tests and isolated MySQL 8+ for authoritative engine/concurrency tests only after a separately approved test plan. Never mutate configured application databases.
- Separate code, schema, runtime, and deployment acceptance. A passing unit test is not production or multi-node evidence.

## 2. Stage sequence

| Proposed stage | Objective and scope | Dependencies / approval gates | Acceptance and rollback boundary |
|---|---|---|---|
| **17.2 â€” Host provider-metadata guard (complete; historical scope unchanged)** | The completed Stage 17.2 integration is exactly `PluginProviderMetadataGuard::validateAndRefresh($app->make(PackageManifest::class))` in `bootstrap/app.php`, after the Laravel Application instance is created and before it is returned. It validates/refreshes Laravel provider metadata and prevents plugin providers from entering Laravel auto-discovery. It does not read activation state or execute plugin providers. | Already approved and integrated. Preserve the call, lifecycle point, routing, middleware, exception setup and existing provider registration. Any change requires separate defect evidence and approval. | Retained Stage 17.2 integration and host smoke evidence remain the baseline. Do not relabel 17.2A/B work as part of completed Stage 17.2. Rollback only by separately approved change, never incidentally. |
| **17.2A â€” Activation persistence and consistent snapshot** | After schema approval, implement host-owned identity/state records, singleton global generation and a snapshot repository. Empty/missing/unavailable means all plugins inactive. | Approve exact schema, migration, engine/version scope, collation/check rules, snapshot strategy and backup/deployment plan. P-07 evidence required. | Fresh/upgrade/rollback/missing-table tests; generation/rows coherent under concurrent commits; MySQL 8+ isolated integration. Rollback keeps data and returns runtime to provider-free behavior. |
| **17.2B â€” Lease and audited lifecycle mutation** | Implement Central MySQL row lease per P-02/P-03; explicit authorized CLI/control operation to activate/deactivate; atomic state+generation and reviewed audit contract. No auto activation. | 17.2A; P-05 audit catalog/CLI actor; lease/recovery runbook, owner/op/fence schema and side-effect boundaries approved. | Concurrent acquire/renew/recover, monotonic fence, stale-owner rejection, failed/ambiguous commit reconciliation, dependency/identity validation. No state change without transaction. Back out code with plugins disabled; no automatic table drops. |
| **17.3A â€” Declarative contribution contract and Core-owned registration boundary** | Define bounded declarative route/config/event/schedule contributions and trusted Core-owned registration/dispatch path. Reject untagged, forged, duplicate or unsupported contributions. Treat arbitrary PHP callbacks as trusted, not sandboxed. | 17.2A/B contracts; P-04 investigation and separate owner approval of selected production boundary. | Direct Route facade/router/cache bypass tests, forged identity, stale route, provider exception, HTTP/Console, healthy-plugin isolation, Core availability. If any bypass remains, NO-GO and plugin routes remain disabled. |
| **17.3B - Safe mode, route guards and artifact build/publication** | Build immutable route/config artifacts for one release/generation; verify pair and publish through a fenced authoritative pointer; enforce current activation before dispatch. | P-04 cache-loading boundary approval; 17.3A; P-06 identity/readiness contract for the approved first-release profile; verified filesystem/loader behavior. | Cache on/off, stale pointer/route, generation drift, pair mismatch, race with lease recovery, crash before/after commit; plugin routes unavailable on ambiguity, Core routes available. No sequential live-file replacement. |
| **17.3C â€” Active-provider runtime adapter** | Add normal HTTP and Console adapter selecting only explicitly active, compatible, dependency-ready plugins from one consistent snapshot and ready artifact set. Deterministic order; per-plugin error containment. | 17.2A/B and 17.3A/B; no pending blocker; explicit separate implementation authorization. | Safe-mode precedence, no inactive/invalid callback, once-only execution, failure isolation, generation change before callback stops remaining plugin work; no arbitrary side-effect rollback claim. |
| **17.4 - First-release single-node deployment readiness and recovery** | Implement P-06 D1-D8 for the cPanel-compatible Single-node Production Profile: static Operator registration, external orchestration, worker lifecycle, readiness barrier, and fail-closed recovery. | P-06 policy approved; P-04 must reach GO before any plugin activation/execution; P-05 implementation must be accepted for lifecycle actions; exact P-07 support boundary; separate source/environment authorizations. | Named actual cPanel-compatible single-node environment passes readiness, worker, failure, recovery and audit evidence. Multi-node production support is explicitly excluded and requires separate future acceptance. |
| **17.5 - Integrated release qualification and support decision** | Consolidate security, regression, package parity, database, deployment, and operational evidence for the exact first-release profile. | P-04 accepted; P-05 implementation verified; P-06 single-node Runtime Acceptance passed; installed package parity established; current regressions cleared; separately authorized production qualification. | Signed-off acceptance matrix for only the named profile and exact P-07 matrix; no implicit multi-node, broader database, PHP, or hosting claims. |

These stage labels are a proposed reconciliation. They do not retroactively alter the approved historical Stage 17.2 or authorize any next stage. P-05 and P-06 policy decisions have since been approved; their implementation and acceptance remain separate. First-release deployment scope is single-node under P-06 D1/D8. Older all-required-node/multi-node planning language does not expand the approved first-release scope.

## 3. Cross-stage engineering workstreams

### 3.1 Persistence and state

Schema proposal is in [the architecture specification](phase17-consolidated-architecture-specification.md). Review exact table and migration details before implementation. Activation state and global generation commit atomically. Audit success must share the same connection/transaction if the approved audit contract requires atomicity. No request-time auto-migration, discovery-time write, seed activation, or inference from package presence.

### 3.2 Concurrency, lock and fencing

Implement the approved 120-second lease/30-second renewal policy using Central MySQL server time and owner+operation+fence checks. Stale lease recovery requires explicit operator verification; expired lease alone cannot be automatically taken over. A stale owner cannot renew, release another operation's lease, mutate lifecycle state, or publish an artifact. Revalidate the fence at each side effect and serialize pointer commit with acquisition/recovery.

### 3.3 Cache and route security

Treat Laravel loader feasibility as a gate, not an assumption. Stage artifacts immutably; publish a single validated pointer/manifest to a complete route/config pair. Re-read and verify generation, release, owner and fence at the final commit point. Runtime route guard rejects cache records without trusted identity and matching activation; old cached routes cannot bypass current authority. If this cannot be demonstrated, do not execute plugin callbacks or expose plugin routes.

### 3.4 Error containment and safe mode

Safe mode takes precedence over activation and cached artifacts. On plugin failure, contain later callbacks for that plugin and preserve Core/healthy plugin operation only where generation/cache integrity remains verified. A PHP exception does not undo global state, listeners, container bindings, scheduled tasks, queues, filesystem writes or external side effects. Recovery uses safe mode and worker/cache rebuild; do not describe this as a sandbox.

### 3.5 Audit and operator controls

P-05 must resolve event catalog and CLI actor attribution. Bound audit metadata to approved identifiers and reason codes; never expose raw exception traces/secrets. Separate control-plane authorization from discovery and runtime. Recovery commands must be explicit, audited where contract permits, fenced, and safe if invoked twice or after ambiguous commit.

## 4. Current regression blocker

The final P-04 readiness report records one root PHP test failure in Audit Logs: `AuditLogsTest.php:331` expected 14 records but received 15. This is a **separate current regression blocker**, not a Phase 17 feature and not evidence for changing Audit Logs behavior in this roadmap. Before release qualification, determine whether the test fixture/assertion or application behavior is responsible, correct only under separate authorization, and rerun the suite. Do not hide, waive, or count this failure as a plugin acceptance pass.

## 5. Rollback and recovery principles

- Code rollback restores provider-free behavior; activation data is retained.
- No automatic `down()` may drop populated plugin activation history.
- If state schema is missing, invalid, or unreachable, Core runs without third-party providers/routes.
- Failed/partial migrations are inspected and repaired forward under an approved plan; never broad-clean schema/data.
- Failed artifact build leaves prior verified pointer intact or plugin routes unavailable. A mixed/partial pair is never eligible.
- Operator recovery requires safe mode, process/deployment verification, current generation check, and per-node artifact verification.
- Preserve logs, reports, fixture DBs and QA artifacts.

## 6. Required decisions before implementation

1. Resolve P-04 with an approved feasible execution/loading boundary, route/cache provenance, pre-execution enforcement, and negative security evidence.
2. Implement P-05 D1-D5 within approved policy; specify exact field types, numeric bounds, maximum lengths, and other implementation details without changing event or actor policy.
3. Implement P-06 D1-D8 for the first-release single-node profile; policy is approved, while implementation design, authorization, and Runtime Acceptance remain open.
4. Preserve P-07 at the accepted Run #5 matrix. Do not broaden database/version/framework/PHP support; future expansion requires a separately approved qualification scope.
5. Resolve P-01 backup schedule/retention/RPO/RTO/restore-drill and operational failover details before release operations.
6. Review and approve exact schema and supplemental stage sequence.
7. Provide explicit implementation authorization for a bounded stage.

## 7. Companion documents

- [Architecture specification](phase17-consolidated-architecture-specification.md)
- [Owner decision register](phase17-consolidated-owner-decision-register.md)
- [Acceptance matrix](phase17-consolidated-acceptance-matrix.md)
- [Current P-04 readiness report](phase17-p04-final-readiness-report.md)

## 8. Consolidated remaining implementation and acceptance plan

**Planning date:** 2026-11-28. This section consolidates current canonical decisions and supersedes earlier roadmap wording that treated P-05/P-06 owner decisions as pending or implied a multi-node first release. It is planning only; no implementation, test, database, Composer, Vendor, activation, deployment, or Git-history authorization is granted.

### 8.1 Current state and fixed boundaries

| Area | Confirmed state | Planning consequence |
|---|---|---|
| P-04 | **NO-GO** | No third-party provider, route, command, queue handler, or other plugin execution is admitted. Laravel middleware cannot protect Composer pre-bootstrap execution or queue deserialization that occurs before middleware. |
| P-05 | **D1-D5 policy approved; implementation pending** | Implement the exact nine event IDs, approved metadata allowlist, three actor types, atomicity/failure rules, and access/immutability/retention policy. Do not invent metadata bounds or change the catalog. |
| P-06 | **D1-D8 policy approved; Runtime Acceptance pending/blocked** | First release is one registered node on a cPanel-compatible Single-node Production Profile. External Operator-controlled orchestration; no Core deployment coordinator. Multi-node is out of scope and requires separate future acceptance. |
| P-07 | **Accepted only for exact Run #5** | Oracle MySQL Community Server 8.4.13, Laravel 12.x, PHP 8.3.37/8.4.28/8.5.12, and recorded 24/24 probes. No wider database, PHP, Laravel, topology, or hosting claim follows. |
| Runtime package parity | **Not established**: 109 workspace files / 76 installed files. | Do not infer Vendor contains workspace changes. Lock refresh and Vendor synchronization are separate checkpoints and authorizations. |
| Audit Logs package parity | **Not established**: 34 workspace files / 33 installed files. | Apply the same source-versus-installed verification boundary. |
| Recovery backup | **130/130 verified** in latest recorded evidence. | Preserve unchanged; do not overwrite or use it for an unapproved operation. |
| Database/migration | Ten Runtime table responsibilities and two Publication tables are the approved architecture; execution remains separately unauthorized. | Keep the ten existing Runtime tables and the Publication submissions/decisions tables in scope. No migration, schema change, database proof, or write is part of this plan. |

The ten Runtime table responsibilities recorded in the owner register are: master_core_plugins, master_core_plugin_runtime, master_core_plugin_activations, master_core_plugin_operations, master_core_plugin_deployment_lease, master_core_plugin_releases, master_core_plugin_artifact_sets, master_core_plugin_node_caches, master_core_plugin_contributions, and master_core_plugin_handlers. The two Publication tables are master_core_plugin_publication_submissions and master_core_plugin_publication_decisions. Preserve these conceptual responsibilities and existing data. This does not approve exact Runtime DDL or authorize migration execution.

The package inventory above is the latest recorded read-only comparison; it was not rerun for this plan. The previously authorized targeted Composer lock refresh is blocked until an approved Codex package-registry network mode is available and its preflight passes. It must not be retried automatically. Vendor synchronization remains a separately authorized operation and requires its own exact manifest, recovery preflight, permitted-path list, and post-operation parity review.

### 8.2 Dependency graph

~~~mermaid
flowchart TD
    BASE[PL-00 Read-only baseline and scope] --> P041[P04-01 Owner-approved metadata-only boundary]
    P041 --> P041A[P04-01A Design pre-bootstrap enforcement]
    P041A --> P042[P04-02 Composer and pre-bootstrap enforcement]
    P041A --> P043[P04-03 Provider and class-loading boundary]
    P042 --> P044[P04-04 Route/cache provenance and dispatch guards]
    P043 --> P044
    P044 --> P045[P04-05 Negative security acceptance; P04 GO review]
    BASE --> P051[P05-01 Freeze implementation-level validation rules]
    P051 --> P052[P05-02 Events, metadata, authenticated actors]
    P052 --> P053[P05-03 Same-connection transactions and failure outcomes]
    P052 --> P054[P05-04 Access, immutable records, export and retention]
    P045 --> P053
    BASE --> P061[P06-01 Static registration and external orchestration]
    P061 --> P062[P06-02 Worker admission, drain and restart]
    P062 --> P063[P06-03 Readiness barrier and recovery]
    P045 --> P063
    P053 --> P063
    P07[Preserve exact P-07 Run #5 boundary] --> P063
    P063 --> P064[P06-04 Named cPanel single-node acceptance]
    LOCK[PKG-01 Separately authorized lock refresh] --> VENDOR[PKG-02 Separately authorized Vendor sync]
    VENDOR --> PARITY[Installed package parity and installed-runtime checks]
    P045 --> PARITY
    P054 --> PARITY
    P064 --> PARITY
    OD06[DB-01 Separately authorized OD-06 proof and migration checkpoint] --> FINAL[ACC-01 Final acceptance review]
    PARITY --> FINAL
    P045 --> FINAL
    P054 --> FINAL
    P064 --> FINAL
    P07 --> FINAL
~~~

The graph separates code/unit evidence from installed package parity, runtime/deployment evidence, and production acceptance. OD-06/database proof is a separately authorized branch; no database operation is implied. P-04 GO is a hard dependency before plugin activation or execution.

### 8.3 Ordered work breakdown

Each work item requires the listed bounded authorization before source changes, external operations, or target-environment testing. Planned paths identify likely review scope; they are not permission to edit them.

#### PL-00 â€” Preserve baseline and establish exact work scope

- **Gate/objective/dependencies:** Cross-gate prerequisite. Record current tracked/untracked/ignored/staged/unstaged state, package hashes, Composer metadata, installed package inventory, and recovery-manifest status before later authorized work.
- **Files/packages:** Root package manifests and lock; packages/core/plugin-runtime; packages/core/audit-logs; corresponding Vendor package directories; existing recovery manifest and progress evidence.
- **Expected change/security:** No product change. Produce a read-only path-scoped baseline; preserve unrelated changes and the 130-file backup.
- **Tests/evidence:** Hash/path inventory and before/after snapshots for later operations; no test execution here.
- **Authorization/blockers:** Read-only inspection only; separate authorization for any mutation. Existing package mismatch and broad workspace changes require careful scoping.
- **Completion:** Reviewable baseline exists; no unrelated path is overwritten, staged, reset, or cleaned.

#### P04-01 â€” Owner-approved metadata-only execution and loading boundary

- **Gate/objective/dependencies:** P-04. Owner-approved decision P04-01 selects Option A, metadata-only plugin architecture. This decision task is complete; it precedes technical design and implementation.
- **Files/packages:** Canonical owner decision register Section 14; this roadmap; acceptance matrix; P-04 readiness and consolidated completion records.
- **Expected change/security:** Third-party plugins stay outside the Host Composer dependency/autoload graph and provide metadata/data only. No plugin PHP executes in the Host; capabilities map to fixed Core-owned handlers. Existing conflicting in-process PHP proposal is superseded.
- **Tests/evidence:** Owner decision recorded. This is policy evidence only and is not implementation or security acceptance.
- **Authorization/blockers:** Owner decision approved. Source, Composer, Vendor, activation, execution, and deployment actions remain separately unauthorized. P-04 remains NO-GO.
- **Completion:** **OWNER DECISION RECORDED; IMPLEMENTATION NOT AUTHORIZED OR COMPLETE.**

#### P04-01A â€” Design pre-bootstrap enforcement for the metadata-only boundary

- **Gate/objective/dependencies:** P-04; depends on approved P04-01 Option A. Specify how the Host dependency/autoload graph excludes plugin packages before PHP startup, and how metadata/data assets are inventoried, validated, stored, and consumed without executable plugin contributions.
- **Files/packages:** Root Composer boundary (design only); Runtime package manifest/discovery/validation/installer; `bootstrap/app.php`; `PluginProviderMetadataGuard`; Composer and Laravel entrypoint integration points; route/cache/queue policies.
- **Expected change/security:** Produce an enforcement design covering Composer `autoload.files`, PSR-4/classmap, scripts/plugins, Laravel provider discovery, route/config cache, Console, scheduler, queue deserialization, and recovery. No bootstrap or middleware claim may protect code already loaded by Composer. Define fail-closed behavior and Core availability.
- **Tests/evidence:** Design-level threat model, entrypoint/control matrix, permitted package/data format contract, generated-autoload integrity evidence plan, and negative-test plan proving forbidden plugin code cannot enter or execute in the Host.
- **Authorization/blockers:** Read-only design only. Any source, root Composer, Vendor, test execution, package synchronization, or deployment change requires separate explicit authorization. The Host Composer exclusion mechanism and package storage boundary must be technically specified before P04-02.
- **Completion:** Owner-reviewable design satisfies all ten P04-01 invariants, documents compatibility and recovery, names required implementation files and tests, and makes no sandbox or acceptance claim.

#### P04-02A â€” Design release integrity and trust-anchor boundary

- **Gate/objective/dependencies:** P-04; depends on owner-approved P04-01 Option A and P04-01A. Define how a uniquely identified Host release, Composer graph, generated loader/cache artifacts, and both application entrypoints are verified before PHP can execute maintenance, Composer, or Laravel code.
- **Files/packages:** Canonical design in `phase17-plugin-security-execution-architecture.md`, Section 12; this roadmap; P-04 readiness report and Part 17 progress/completion records.
- **Expected change/security:** Specify signed release inventory, independently protected trust anchor, Composer semantic checks, HTTP/CLI ordering, fail-closed response, recovery, local/CI fixtures, host-only controls, threat model, and negative matrix. RSA-3072/SHA-256 is a recommendation only, not owner approval. No verifier/source/test implementation.
- **Tests/evidence:** Cross-document consistency and bounded task definitions only; no tests run or claimed.
- **Authorization/blockers:** Documentation/design scope. Production key custody, active-release authority, immutable release controls, and host capabilities remain unverified and deferred to hosting qualification. Implementation requires separate authorization.
- **Completion:** **DESIGN COMPLETE â€” READY FOR IMPLEMENTATION AUTHORIZATION, WITH BLOCKED HOST DEPENDENCIES.** P04-02B onward remain NOT STARTED / AWAITING SEPARATE IMPLEMENTATION AUTHORIZATION. P04-01B remains DEFERRED â€” UNTIL HOSTING QUALIFICATION.

#### P04-02 â€” Enforce the Composer and pre-bootstrap boundary

- **Gate/objective/dependencies:** P-04, after P04-01A/P04-02A design and separate implementation authorization. Prevent plugin code from entering Composer autoload or executing during application startup.
- **Files/packages:** Root composer.json autoload section; Runtime package composer.json; bootstrap/app.php; generated metadata only if separately authorized; ProviderGuardComposerInstallationTest and isolated bootstrap fixtures.
- **Expected change/security:** P04-02B implements the standalone verifier and pre-bootstrap HTTP/CLI calls; P04-02C enforces Composer graph and generated artifacts; P04-02D adds negative tests; P04-02E integrates CI and evidence. Root Composer or generated autoload changes need their own explicit authorization. Govern autoload.files, Composer scripts/plugins, and other pre-guard paths. Do not claim Provider Guard protects code that ran earlier.
- **Tests/evidence:** Clean-process bootstrap fixtures with execution markers proving denied plugin files/providers are never evaluated before the gate; Core bootstrap remains available and secrets are not exposed.
- **Authorization/blockers:** Separate bounded source/test/CI and, where applicable, Composer authorization. The targeted lock refresh is blocked on approved Codex registry network mode; package parity remains unestablished. Production trust-anchor and hosting controls remain unverified.
- **Completion:** Pre-bootstrap negative tests pass for denied, missing, malformed, or unavailable states, while permitted Core behavior remains available.

#### P04-03 â€” Enforce provider and class-loading restrictions

- **Gate/objective/dependencies:** P-04, after P04-01A and coordinated with P04-02. Keep discovery metadata-only; block provider/class loading before eligibility and provenance checks.
- **Files/packages:** Runtime src/Bootstrap/PluginProviderMetadataGuard.php; src/Discovery/IsolatedPluginPackageDiscovery.php; src/Providers/PluginRuntimeServiceProvider.php; manifest/catalog validation; bootstrap/provider tests.
- **Expected change/security:** Keep ordinary Laravel provider discovery filtered. Reject direct provider registration, arbitrary class autoload, forged identity, invalid trust/signature, inactive/incompatible manifests, and request-triggered late registration. Package presence/class existence is not activation.
- **Tests/evidence:** Negative Composer discovery, direct class reference/autoload side-effect, duplicate/forged provider metadata, invalid identity, and denied-state callback tests.
- **Authorization/blockers:** Separate Runtime source/test authorization after P04-01A/P04-02. Current guard covers only its documented metadata point; installed parity is absent.
- **Completion:** Every path to provider/class execution is gated before code evaluation, with Core behavior preserved and workspace plus installed-code tests passing.

#### P04-04 â€” Establish trusted route/config artifacts and dispatch guards

- **Gate/objective/dependencies:** P-04, after P04-02/P04-03. Establish cache provenance and a fail-closed loader/dispatch contract.
- **Files/packages:** Runtime src/Routing/PluginRouteOwnershipRegistry.php; declarative contribution validator/catalog; root bootstrap and route registration; artifact builder/loader to be designed; PluginRouteSecurityBoundaryTest and fresh-process fixtures.
- **Expected change/security:** Build and verify an immutable complete route/config pair tied to plugin identity, release, generation, and digests. Reject mixed, stale, untagged, forged, unknown, or partial artifacts before controller/provider/handler invocation. Keep Core routes available. Middleware alone is insufficient.
- **Tests/evidence:** Fresh-process cache consumption; stale/untagged routes; mismatched pair/digest/release/generation; path/symlink/provenance attacks; publication crash/concurrent writers; prove denied side effects never occur.
- **Authorization/blockers:** Separate P-04 implementation authorization; filesystem/loader changes need path-specific approval. Prior prototype executed an untagged stale route; production pointer/promotion/no-fallback behavior is unproven.
- **Completion:** No stale, untagged, mismatched, or unverifiable plugin artifact reaches execution in a production-equivalent fresh process; Core availability is demonstrated.

#### P04-05 â€” Prove pre-execution enforcement and review the P-04 gate

- **Gate/objective/dependencies:** P-04. Integrate P04-02 through P04-04 and close every execution entrypoint before activation.
- **Files/packages:** Runtime and Audit Logs package suites; root bootstrap; HTTP/Console adapters; queue/scheduler policy surfaces; route/cache/security fixtures.
- **Expected change/security:** Implement only approved enforcement. Unsupported contributions remain denied. No plugin activation/execution for these tests.
- **Tests/evidence:** Negative matrix for auth denial, safe mode, missing/unavailable state, invalid/inactive plugin, stale/future generation, dependency/trust/digest mismatch, forged ownership, stale/untagged route, mixed caches, direct router/facade bypass, pre-middleware queue deserialization, Composer autoload.files marker, stale fence/concurrency, DB outage, crash before/after commit, and Core route survival. Exercise actual Laravel/Composer paths and installed package, not fakes alone.
- **Authorization/blockers:** Focused test-environment authorization and independent owner/security review to change P-04 from NO-GO. Existing stale-route failure, absent production adapters, untested MySQL/filesystem recovery, package parity, and the recorded root AuditLogsTest regression (expected 14, got 15) remain blockers.
- **Completion:** Required negative cases pass on accepted runtime and installed code; the separate regression is resolved under its own authorization; evidence is accepted and P-04 explicitly changes from NO-GO. Until then plugins stay disabled.

#### P05-01 â€” Freeze implementation-level validation rules without changing policy

- **Gate/objective/dependencies:** P-05. Translate approved D1-D5 into a versioned implementation contract before coding.
- **Files/packages:** Owner register Section 12; AuditEventCatalog; AuditLogger/ConnectionAwareAuditLogger; Runtime lifecycle operation proposal.
- **Expected change/security:** Specify per-field types, numeric limits, string/serialized-size bounds, event-specific field subsets, identifier normalization, and reason-code enumeration as implementation details. Retain exactly nine approved event IDs and three actor types; add no events or metadata fields.
- **Tests/evidence:** Contract review with malformed types, boundary/over-limit values, unknown fields, forbidden secrets/traces, and invalid reason codes.
- **Authorization/blockers:** Bounded technical design/source authorization; owner reapproval only if policy changes. Exact types, bounds, maximum lengths, and reason-code values are unspecified.
- **Completion:** Reviewable constraints exist and are clearly labeled implementation design; no owner choice is inferred.

#### P05-02 â€” Implement the closed event catalog, metadata validator, and actor resolution

- **Gate/objective/dependencies:** P-05, after P05-01. Implement the approved audit contract without enabling lifecycle execution.
- **Files/packages:** packages/core/audit-logs/src/Support/AuditEventCatalog.php; src/Services/DatabaseAuditLogger.php; Runtime lifecycle service/provider; Audit Logs feature tests.
- **Expected change/security:** Support exactly plugin.install, plugin.activation, plugin.deactivation, plugin.upgrade, plugin.rollback, plugin.uninstall, plugin.recovery.requested, plugin.recovery.completed, and plugin.recovery.failed. Validate the approved fields and web_user, cli_operator, system identities. CLI Operator identity must be independently authenticated/authorized; missing identity fails closed; never silently attribute CLI to system.
- **Tests/evidence:** Test each approved event; reject unknown events/fields and spoofed/missing CLI actors; prove token/body/manifest/stack data is not recorded.
- **Authorization/blockers:** Separate Audit Logs and Runtime implementation authorization; no lifecycle operation execution. P05-01 bounds, package parity, and P-04 remain blockers.
- **Completion:** Exact catalog/actor contract is implemented and tested without enabling lifecycle mutation.

#### P05-03 â€” Prove same-connection atomicity, rollback audit, and ambiguity handling

- **Gate/objective/dependencies:** P-05, after P05-02 and approved lifecycle transaction design. State/audit transaction semantics must be proven.
- **Files/packages:** Runtime activation/lifecycle repository and operation service to be approved; Audit Logs DatabaseAuditLogger::recordOn; ConnectionBoundPublicationAuditRecorder as a connection-aware pattern only, not lifecycle proof.
- **Expected change/security:** State change and success audit use the same physical database/schema and PDO transaction, with no default-connection fallback. After rollback, attempt one sanitized failure event in a separate bounded transaction; surface failure; reconcile ambiguous commit from authoritative state. Preserve operation IDs/fences. Define replay/deduplication semantics without assuming them.
- **Tests/evidence:** Same PDO identity; commit and rollback of state plus audit; connection mismatch; rollback/failure-audit errors; ambiguous-commit reconciliation; retry/replay; concurrent stale-owner/fence rejection.
- **Authorization/blockers:** Separate source/test authorization; separate named disposable DB authorization for real DB proof. P-04, exact schema, P-07 scope, and DB proof authorization remain gates.
- **Completion:** Transaction/failure tests pass and any required engine proof is accepted under its own authorization; SQLite alone is not production evidence.

#### P05-04 â€” Enforce audit immutability, access, export, and retention

- **Gate/objective/dependencies:** P-05, after P05-02 and applicable schema/access review.
- **Files/packages:** Audit Logs model/controller/request/resource/routes/policies/permissions/purge command/config; Runtime audit views.
- **Expected change/security:** Restrict reads to authorized Core Super Admin or dedicated audit permission; deny plugin/ordinary-admin writes; make lifecycle records immutable; preserve history through uninstall; separately authorize and audit every export. Do not add export IDs to the closed lifecycle catalog. No automatic deletion until retention duration/policy is explicit.
- **Tests/evidence:** Permission-denial matrix; update/delete/tamper denial; uninstall history preservation; export authorization/audit evidence; purge/retention boundaries; secret redaction.
- **Authorization/blockers:** Separate source/schema authorization; DB-backed tests need disposable DB authorization. Retention interval/mechanics and installed Audit Logs parity remain open.
- **Completion:** Authorization, immutability, export, and retention properties pass against workspace and installed package; no unapproved purge occurs.

#### P06-01 â€” Implement static node registration and external orchestration contract

- **Gate/objective/dependencies:** P-06 D1-D3. Turn approved static identity/external orchestration policy into an operational contract; P-04 design and applicable schema approval precede integration.
- **Files/packages:** Runtime activation snapshot and proposed node-readiness interfaces; operator-owned deployment scripts/configuration/runbook (repository location chosen only under authorization); node-cache/readiness records only after schema approval.
- **Expected change/security:** Stable unique operator-provisioned identity; unknown/duplicate identity is NOT_READY; replacement follows authorized procedure. CI/CD or authorized CLI owns sequencing; Laravel Core is not coordinator. Lease/fencing follows P-02/P-03; timeout/failure never activates plugins.
- **Tests/evidence:** Registration authorization, duplicate/unknown/replacement denial, wrong node/release report rejection, coordinator timeout/failure, stale-fence rejection.
- **Authorization/blockers:** Separate source/deployment-tooling authorization and separate schema authorization for registry/readiness persistence. Credentials/rotation and registry schema remain design details; target host is unqualified.
- **Completion:** One static node can be enrolled/authenticated and the external orchestrator's permitted transitions are reviewable and fail closed.

#### P06-02 â€” Implement worker admission, drain, restart, and health verification

- **Gate/objective/dependencies:** P-06 D4-D5, after P06-01. Coordinate with P-04 so workers cannot execute plugin work while gates are closed.
- **Files/packages:** Operator deployment CLI/runbook; Laravel queue worker and scheduler lifecycle integration; Runtime health/readiness checks. Do not add unsupported queue contributions.
- **Expected change/security:** First-release process population includes the Laravel Web Application, Database Queue Workers when used, Laravel Scheduler when required for Core tasks, and the Operator-controlled deployment CLI. Stop new background work, allow bounded in-flight completion, fail closed on drain failure, restart and verify required queue workers and applicable Scheduler. External/ephemeral workers remain unsupported. Define delayed/retry job semantics during implementation design.
- **Tests/evidence:** Worker process identity/release; drain success/timeout/stuck job; restart and supervisor failure; scheduler health; prove no plugin execution during protected interval.
- **Authorization/blockers:** Separate implementation and named-host test/deployment authorization. Drain bound and delayed/retry behavior are unspecified; no cPanel worker capability evidence exists.
- **Completion:** Required processes stop admitting work, drain within the approved bound, restart on expected release, and fail readiness when unhealthy.

#### P06-03 â€” Implement readiness payload, strict single-node barrier, and recovery

- **Gate/objective/dependencies:** P-06 D5-D7, after P06-01/P06-02; P-04 GO for plugin runtime checks; P-05 accepted for lifecycle/recovery records; exact P-07 connection scope.
- **Files/packages:** Runtime activation snapshot/release and artifact verification; approved readiness contract/repository; Core health endpoints; operator recovery/runbook. No unapproved schema.
- **Expected change/security:** Mandatory checks: registered/authenticated node; expected release/generation; artifact digests; config schema/digest; Central MySQL; route artifact; local cache; required workers; applicable scheduler; Core health. Evidence identifies node/release/generation/time/per-check results. Missing, stale, failed, partial, or ambiguous state is NOT_READY. Preserve Core where safe; plugin routes/execution fail closed when consistency cannot be proven. No new activation/execution during deployment. Previous release can serve plugins only while its artifacts/config/generation remain authoritative.
- **Tests/evidence:** Each pass/fail check; freshness boundary; DB outage; invalid artifacts/config; worker failure; crash before/after commit; authoritative reconciliation; repeated operation; rollback only to verified prior release; Core health retention.
- **Authorization/blockers:** Separate source/test authorization and named environment/DB authorization for live proof. Runtime implementation is absent; freshness, digest format and timeout details remain design decisions; P-04/P-05 gates remain.
- **Completion:** A single registered node reaches READY only after all mandatory checks; all failures close safely; abort/recovery/rollback pass without automatic activation/execution.

#### P06-04 â€” Qualify the cPanel-compatible single-node profile

- **Gate/objective/dependencies:** P-06 D8 Runtime Acceptance, after P06-01 through P06-03; P-04 GO; P-05 implementation accepted; package parity established; exact P-07 boundary applied.
- **Files/packages:** Named actual cPanel-compatible environment; PHP CLI/extensions; database connection; operator deployment access; Cron/Scheduler and queue process controls; release/config/cache artifacts.
- **Expected change/security:** No product code change is implied. Verify that the selected host meets static registration, deployment, worker, health, integrity, and recovery requirements.
- **Tests/evidence:** Actual PHP CLI/extensions and supported database compatibility; authenticated static registration; Operator deployment/recovery access; Cron/Scheduler and queue/process lifecycle; release/config/cache integrity; DB connectivity/failure; readiness/barrier; drain/restart/health; abort/recovery/rollback; P-05 audit; P-04 evidence. Fixtures alone are insufficient.
- **Authorization/blockers:** Explicit named-host test/deployment authorization; DB operations separately authorized. No cPanel qualification exists. If host DB/runtime is outside exact P-07 scope, do not broaden support; obtain separate owner qualification first.
- **Completion:** Owner accepts evidence for the named single-node profile and explicitly records P-06 Runtime Acceptance passed. This does not qualify multi-node.

#### P07-01 â€” Preserve the accepted database qualification boundary

- **Gate/objective/dependencies:** P-07. Keep exact Run #5 matrix in all implementation and release records.
- **Files/packages:** Owner register Section 10.1; acceptance matrix; retained CI run record.
- **Expected change/security:** No new support versions/topologies. Claims must match Oracle MySQL Community Server 8.4.13, Laravel 12.x, PHP 8.3.37/8.4.28/8.5.12, and 24/24 probes. cPanel/VPS and MariaDB are not qualified by that result.
- **Tests/evidence:** Preserve Run #5 provenance; ensure subsequent claims state exact scope. This plan requires no rerun.
- **Authorization/blockers:** None to preserve accepted status; separate owner approval for any future matrix expansion. Broader production/topology evidence remains absent.
- **Completion:** Records make only the accepted exact-scope claim and label other environments unqualified.

#### PKG-01 â€” Complete the separately authorized targeted lock refresh

- **Gate/objective/dependencies:** Installed package parity prerequisite. Use the prior bounded targeted refresh only when approved Codex package-registry networking is available and every preflight passes.
- **Files/packages:** Root composer.json and composer.lock; the two authorized package constraints; no Vendor paths.
- **Expected change/security:** Only the exact targeted update, with no install/autoload/scripts/plugins, once when unblocked. Review the complete lock diff; composer.json must remain unchanged. Stop on any failure; do not retry. This plan does not execute it.
- **Tests/evidence:** Proxy and registry checks inside the actual Composer process; PHP/Composer versions; 130/130 backup verification; Git snapshot and manifest hashes; complete lock diff.
- **Authorization/blockers:** Existing bounded lock-refresh authorization is separate from Vendor sync; approved network mode and passing preflight are prerequisites. Current R6 preflight is blocked.
- **Completion:** One successful authorized update has an allowed reviewed diff and no install, Vendor write, script/plugin execution, or autoloader regeneration.

#### PKG-02 â€” Synchronize Vendor and establish installed package parity

- **Gate/objective/dependencies:** Installed runtime parity, after PKG-01 diff acceptance and exact recovery/path manifest preparation.
- **Files/packages:** Runtime workspace package to its exact Vendor destination; Audit Logs workspace package to its exact Vendor destination; only specifically permitted Composer metadata paths.
- **Expected change/security:** No unrelated Vendor changes; preserve Provider Guard and Publication Migration distribution boundaries. No autoloader regeneration unless separately listed and authorized.
- **Tests/evidence:** Complete file/path/hash parity and package identity; full before/after Vendor manifest; targeted regressions against installed code; root bootstrap and route/provider discovery; recovery copy validation.
- **Authorization/blockers:** Separate explicit Vendor synchronization authorization specifying paths, generated metadata, commands, recovery, tests, and stop conditions. Installed mismatch is verified; sync authorization is absent.
- **Completion:** Exact packages and permitted metadata match reviewed workspace source; unrelated Vendor hashes/protected paths are unchanged; installed tests pass. This alone is not browser or production acceptance.

#### DB-01 â€” Prepare OD-06 proof and Publication migration checkpoint

- **Gate/objective/dependencies:** Database/deployment evidence related to P-05/P-06 but separately authorized. Preserve ten Runtime table responsibilities and two Publication tables; define proof requirements before requesting DB access.
- **Files/packages:** Runtime ten-table migration; Publication two-table migration; DatabasePublicationRepository; ConnectionBoundPublicationAuditRecorder; Audit Logs DatabaseAuditLogger::recordOn; OD-06 report and 17.3D recovery plan.
- **Expected change/security:** No database/schema/source change in this plan. OD-06 requires a named disposable target, same physical schema, same PDO, commit atomicity, rollback, and audit-failure evidence. Migration execution is a separate one-time action requiring verified backup/restore, target identity, schema baseline, grants, quiescence, operator, and recovery plan.
- **Tests/evidence:** Only after separate named-target authorization: read-only identity/schema inspection and bounded transaction proof. Migration only after 17.3D prerequisites and separate explicit execution authorization.
- **Authorization/blockers:** Separate authorization for DB inspection/proof; another one-time authorization for migration; separate authorization for DB writes and backup/restore. OD-06 remains fixture-only; no same-schema/same-PDO proof exists; migration execution is unauthorized.
- **Completion:** OD-06 evidence is accepted and, only if separately authorized, the exact Publication migration is applied/verified without altering the ten Runtime tables. No migration is part of this plan.

#### ACC-01 â€” Integrated final acceptance and release decision

- **Gate/objective/dependencies:** Part 17 acceptance. Requires P04-05; P05-02 to P05-04; P06-04; P07-01; PKG-02; applicable database proof/migration decisions; regression clearance; named production qualification.
- **Files/packages:** Consolidated acceptance matrix and gate reports; exact installed packages; named cPanel environment; deployment/recovery evidence.
- **Expected change/security:** Acceptance records only. Plugin activation/execution stays disabled until applicable gates are independently satisfied and separately authorized. Do not close Part 17 with mandatory criteria open.
- **Tests/evidence:** Matrix separates source implementation, package parity, tests, Runtime Acceptance, deployment verification, security acceptance, and production acceptance. Include authenticated browser acceptance for eligible non-execution management flows, negative security and recovery proof, no critical regression, exact P-07 claim, and owner sign-off; do not activate plugins as a shortcut to UI acceptance.
- **Authorization/blockers:** Explicit release/production authorization after review; separate activation/deployment authorization. Current blockers: P-04 NO-GO; P-05/P-06 implementation and acceptance; package mismatch; OD-06/migration proof; actual cPanel profile not qualified.
- **Completion:** Every mandatory criterion has current evidence and owner acceptance, all protected-operation permissions are separately recorded, exclusions are explicit, and the final report authorizes no unapproved activity. Part 17 stays open until this is met.

### 8.4 Per-gate close criteria

| Gate | Close only when |
|---|---|
| P-04 | Approved execution/loading boundary is implemented; Composer/pre-bootstrap execution is blocked or governed by the accepted trust boundary; provider/class loading is gated; stale/untagged routes and cache artifacts fail before side effects; required negative tests pass on fresh-process and installed-runtime paths; no critical regression remains; security owner accepts evidence. Until then P-04 stays **NO-GO** and plugins stay disabled. |
| P-05 implementation | Nine exact events and three actor types are enforced; allowlist/redaction passes; CLI actor is independently authenticated; state plus success audit uses the same physical DB/schema/PDO transaction; failure audit after rollback and ambiguity reconciliation are proven; records are immutable and access/export/retention enforced. Exact implementation bounds are documented, not guessed. |
| P-06 Runtime Acceptance | D1-D8 implemented for one static node; external orchestration coordinates; workers drain/restart and are verified; all mandatory readiness checks are reported; strict barrier and fail-closed abort/recovery pass on the named actual cPanel-compatible single-node host; P-05 audit and relevant P-04 evidence pass; owner accepts. No multi-node claim. |
| P-07 | Keep exact Run #5 only: MySQL Community 8.4.13, Laravel 12.x, PHP 8.3.37/8.4.28/8.5.12, 24/24 probes. Other claims are excluded absent separately approved evidence. |
| Installed parity | Authorized lock refresh succeeds once and diff is reviewed; separately authorized Vendor sync matches every permitted path/hash; installed Runtime/Audit Logs tests and host wiring pass. Workspace-only evidence is insufficient. |
| Deployment verification | Named cPanel-compatible single-node target passes deployment, worker, readiness, outage, abort, recovery, rollback, audit, and integrity evidence with safe Core availability. Deployment authorization is separate. |
| Security acceptance | P-04 is no longer NO-GO based on accepted evidence; P-05 implementation and P-06 single-node Runtime Acceptance pass. Unit tests alone are insufficient. |
| Production acceptance / Part 17 closure | Applicable gates and OD-06/migration prerequisites have owner-accepted evidence, regressions are clear, claims are exact, and separate operational authorization is recorded. Otherwise Part 17 stays open. |

### 8.5 Database and migration guardrails

- Preserve the ten approved Runtime table responsibilities and two Publication tables. No destructive rebuild, broad schema reset, table rename, or implicit schema expansion.
- Exact Runtime DDL and any schema change require separate review/authorization. Publication migration source review is not permission to run it.
- No database connection, read, write, migration, backup/restore, schema change, or OD-06 proof occurs under this plan.
- Future OD-06 proof must name the non-production target and operator; verify exact engine/version/schema/connection; keep credentials out of reports; bound transactions and fixtures; stop on identity mismatch or conflicting objects.
- Publication migration execution requires its own one-time authorization after 17.3D prerequisites, exact target baseline, verified backup/restore rehearsal, grants, writer quiescence, and forward-recovery plan. No automatic retry or cleanup after ambiguous DDL outcomes.

### 8.6 Acceptance state vocabulary

- **Documentation complete:** roadmap and decision text are current. This does not mean source implementation exists.
- **Implementation complete:** authorized code/config is present in workspace. This does not establish Vendor parity.
- **Test evidence complete:** approved tests pass in their stated environment. Fixtures do not prove actual hosting or production behavior.
- **Installed package parity complete:** permitted workspace and Vendor files/hashes match after separately authorized synchronization.
- **Runtime Acceptance complete:** named single-node runtime passes P-04/P-05/P-06 checks on installed packages.
- **Deployment verification complete:** actual named cPanel-compatible environment passes rollout, worker, readiness, failure, and recovery checks.
- **Security acceptance complete:** owner/security review accepts P-04 negative evidence and P-05/P-06 implementation boundaries; activation/execution remains separately disabled until authorized.
- **Production acceptance complete:** separately authorized production qualification and sign-off for only the tested host and P-07 matrix. This roadmap records no such acceptance today.

### 8.7 Source and decision records used

Documents consulted for this plan: docs/architecture/phase17-consolidated-owner-decision-register.md Sections 2, 3, 10.1, 10.2, 12, and 13; docs/architecture/phase17-consolidated-acceptance-matrix.md; docs/architecture/phase17-consolidated-architecture-specification.md; docs/architecture/phase17-p04-final-readiness-report.md; docs/architecture/phase17-plugin-lifecycle-implementation-plan.md; docs/architecture/phase17-consolidated-implementation-roadmap.md; docs/reports/remaining-owner-decisions.md; project-management/reports/Laravel-Master-Core-Plugin-System-Implementation-Progress.md; project-management/reports/Stage-17-Master-Completion-and-Acceptance-Report.md; project-management/reports/Stage-17-Remaining-Owner-Decisions-and-Implementation-Plan.md.

Supporting implementation paths referenced for future work (path inventories/documentary reports only; no source or test file was opened or executed in this planning update): packages/core/plugin-runtime/tests/Feature/PluginRouteSecurityBoundaryTest.php; packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php; packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php; packages/core/audit-logs/tests/Feature/AuditLogsTest.php; packages/core/plugin-runtime/database/migrations/2026_11_23_000000_create_master_core_plugin_runtime_tables.php; project-management/reports/Stage-17-Part-17-3C-Publication-Governance-Migration-Source-Review.md; project-management/reports/Stage-17-Part-17-3D-Migration-Execution-Readiness-and-Recovery-Plan.md; project-management/reports/Stage-17-Part-17-6-R6-Authorized-Lock-Refresh.md; project-management/reports/Stage-17-Part-17-6-R8-Final-Proxy-Investigation.md. Package inventories and test results are existing recorded evidence, not freshly rerun.

### 8.8 Planning execution record

This update changed only this canonical Markdown roadmap. No source code, tests, configuration, Composer files, Vendor files, database, migration, deployment, activation, or execution was changed or run. No Git staging, commit, push, merge, reset, clean, or history operation occurred. Part 17 remains open; this plan does not claim implementation, Runtime Acceptance, deployment verification, security acceptance, or production acceptance.

### 8.9 P04-02B implementation update â€” 2026-11-29

The owner authorized bounded P04-02B implementation. The standalone verifier is `bootstrap/release_integrity.php`; direct calls are now in `public/index.php` before maintenance/autoload and in `artisan` before autoload. Focused tests in `tests/Unit/ReleaseIntegrityVerifierTest.php` passed under PHP 8.4.27: **20 tests, 162 assertions, 1 platform-permission skip**. Syntax checks passed for all four changed PHP files. Exact manifest and canonicalization contract, behavior, tests, and limitations are recorded in Section 12.11 of the canonical security architecture.

**P04-02B: IMPLEMENTATION COMPLETE WITH BLOCKED DEPENDENCIES.** This is verifier-foundation and entrypoint-order evidence only. No production manifest/trust anchor exists; current local mode is explicitly unverified. Required mode rejects with `inventory_policy_unavailable` because completeness is not established. Complete Composer graph/generated-artifact inventory enforcement, complete P04-02D negative matrix and P04-02E CI integration remain outstanding. P04-02C remains NOT STARTED / AWAITING SEPARATE AUTHORIZATION. Production trust custody, release immutability, active-release authority, and hosting controls remain unqualified; P04-01B remains deferred until hosting qualification. P-04 remains **NO-GO** and activation/execution remain disabled.

### 8.10 P04-02B-R2 security hardening â€” 2026-11-29

Bounded R2 implementation remediates R1-01/R1-02: APP_ENV alone cannot downgrade verification; process-level development authorization is explicit and constrained to local or isolated testing; production and required mode cannot use it. Filesystem warnings are handled per operation by a temporary E_WARNING handler restored in `finally`, with bounded failures and generic entrypoint output. PHP 8.4.27 focused result: 33 tests, 267 assertions, one Windows symlink fixture skipped; PHP syntax checks passed on the verifier, `public/index.php`, `artisan`, and the focused test. No permission/ACL-based unreadable-file fixture was attempted. R1-03 through R1-07 remain unresolved and outside R2. Complete artifact/Composer policy remains deferred to P04-02C; hosting qualification remains deferred to P04-01B. Required mode continues to fail with `inventory_policy_unavailable`; P-04 stays **NO-GO**, activation/execution remain disabled.

### Part 17-A Operator Authority Contract — 2026-11-29

The owner approved six authority decisions. The canonical security architecture’s dated owner authority addendum is the detail record; the consolidated owner decision register records the status and scope. These decisions satisfy only the policy-decision portion of R1-03 prerequisite step 1. They do not establish host identities, permissions, production Trust Set data, or hosting capabilities and do not implement/accept R1-03. Preserve sequence: operator/hosting design evidence; R1-03; R1-05; R1-04; P04-02C; R1-02 focused tests; R1-06/R1-07; P04-02D/E; independent P-04 review; P-06 Runtime Acceptance. P-04 remains NO-GO; plugin activation/execution remain disabled; cPanel qualification remains deferred.
### 8.11 R1-04 Production Packaging Enforcement — 2026-11-29

R1-04 local production-package rules and candidate artifact verification are complete against the approved Part 17.4D boundary. The package-local `.gitattributes` excludes tests/fixtures, development scripts/content, local environment files, backups/temp/editor files, PHPUnit state, package docs, and the Publication Migration; it retains the production manifest, routes, all 71 Runtime source files, `.gitattributes`, and the existing Runtime schema migration as required by the later owner decision. A complete disposable package copy was filtered with Composer `ArchivableFilesFinder`: 75 included files, 25/25 assertions passed, no unexpected/missing files, and all included hashes matched source. The exact output is `%TEMP%/LMC-R1-04-verified-05647820d8c341a996c328c6e10c92a2/candidate-artifact`; its `result.json` SHA-256 is `E110457545010EF1F34D670B6146A73379D946D35FA936CC715630AF9D14CA81`.

This is local export-filter evidence only. No Composer install/update/reinstall, real package synchronization, Vendor operation, production signing/deployment, database/migration action, or host operation occurred. Preserve R4 order exactly: operator/hosting evidence; R1-03; R1-05; R1-04; P04-02C; R1-02; R1-06/R1-07; P04-02D/E; independent P-04 review; P-06 Runtime Acceptance. R1-05 remains **IN PROGRESS**; P04-02C has not been advanced. P-04 remains **NO-GO**; activation/execution remain disabled.

## P04-02C — Complete Inventory and Composer Graph Enforcement — 2026-11-30

**R4 position 5 — implementation and fixture evidence added; not accepted for production.** The standalone release verifier now enforces a signed schema-v2 complete inventory, explicit optional-cache absence declarations, unsupported-file rejection, unexpected-PHP and case-collision detection, required artifact presence, and Composer lock/installed graph and metadata-only plugin policy checks before autoload. Focused PHP 8.4.27 evidence: 54 tests / 674 assertions / 3 Windows symlink-fixture skips; verifier and focused test lint passed.

Read-only current-repository inspection found 8 root Composer scripts and two enabled `allow-plugins` entries, with no approved allowlist recorded. The verifier therefore rejects this graph under the fail-closed policy. Root Composer files and Vendor remain unchanged. No Composer operation, database/migration operation, deployment/hosting/key/Trust Set/permission operation, release switch, plugin activation, or plugin execution occurred. No production release/signature or CI signing integration was authorized or supplied; P-04 remains NO-GO, R1-05 remains IN PROGRESS, and R4 order is unchanged. P04-02D/E, R1-02, R1-06/R1-07, independent review and P-06 remain later work.

### R1-02 Focused Test Completion — 2026-11-30

**Disposition: approved non-ACL test coverage completed; full R1-02 acceptance remains BLOCKED on unreadable-file evidence.** R1-02 is R4 position 6, after P04-02C. Its scoped cases are: missing and unreadable file behavior; HTTP and CLI warning disclosure; maintenance-path handling; generic external failure output; filesystem warning-handler restoration; and deterministic warning injection. No production code redesign was needed; the existing R2 verifier behavior was reused.

The current focused PHP 8.4.27 suite passed **56 tests / 711 assertions / 3 skipped**. Evidence includes missing manifest/trust/artifact cases, isolated HTTP and CLI failures before maintenance/autoload, generic external messages with no path disclosure for a missing active-pointer path, direct deterministic `E_WARNING` injection, and restoration of the prior error handler. PHP lint passed for `bootstrap/release_integrity.php`, `public/index.php`, `artisan`, and the focused test. The 3 skipped tests are symlink fixtures unavailable under this Windows environment's permissions.

Unreadable-file behavior has no direct file-read denial fixture. Creating a Windows ACL/security-setting denial is expressly outside this work authorization. Missing-file failures and deterministic native warning handling are covered, but they do not prove unreadable-file behavior. Do not mark R1-02 accepted or advance the sequence on this evidence alone. No ACL, OS permission, key, Trust Set, Composer, Vendor, database, migration, hosting, deployment, or release operation was performed. P-04 remains **NO-GO**; plugin activation/execution remain disabled.

### R1-02 Closure Evidence and R1-06/R1-07 Execution — 2026-11-30

**R1-02 focused test criteria: PASS.** A disposable Windows sharing-violation fixture holds the external Trust Set file open with .NET `FileShare.None`; no ACL or permission is changed. The verifier’s actual Trust Set read fails closed as `trust_set_unavailable`. The same locked fixture is exercised through HTTP and CLI: HTTP returns only `Service Unavailable`, CLI returns only `Application release verification failed.`, and maintenance/autoload marker files remain absent. This supplies direct unreadable-file evidence rather than inferring it from a missing-file test. Existing tests cover missing files, maintenance ordering, generic failure output, warning-handler restoration, and deterministic native warning injection.

**R1-06 bounded work:** The existing custom canonical JSON profile is now formalized without adopting RFC 8785. It recursively sorts object keys using PHP string ordering; preserves array order and Unicode code points without normalization; emits UTF-8 with unescaped slash and Unicode; accepts PHP integers in the supported integer range; and rejects floats, resources, invalid UTF-8, and out-of-range JSON integers that decode as floats. Independent fixed expected-byte tests cover nested key order, array order, Unicode, and integer bounds. A disposable RSA fixture verified both directions between PHP OpenSSL and the independent OpenSSL CLI: PHP signature checked by CLI and CLI signature checked by PHP.

**R1-07 bounded work:** A disposable NTFS junction test compares native `is_link()` with `realpath()` resolution and confirms the Trust Set junction path is rejected as `trust_set_unavailable`. On this PHP 8.4.27 Windows host, `is_link()` did not recognize the junction while `realpath()` resolved its target. The standalone verifier now compares each resolved path component with its resolved parent plus the requested child name; redirected components fail closed. The test and fixtures operate only under the isolated temporary directory. No Linux result is claimed.

**Evidence:** Full focused PHP 8.4.27 suite: **61 tests / 806 assertions / 3 skipped**; skips are pre-existing symlink fixtures that this Windows environment does not permit. The junction fixture passed. PHP lint passed for verifier, HTTP entrypoint, CLI entrypoint, and focused test. `git diff --check` reported only line-ending warnings in unrelated pre-existing files; no whitespace errors were reported for this work.

These results close the bounded R1-02 test gap and complete the specified R1-06 vector/interoperability and R1-07 Windows junction checks. They do not accept R1-03, R1-04 production packaging, R1-05, P04-02C production controls, or P-04. Preserve statuses: R1-03 implemented/not accepted; R1-04 local artifact acceptance passed/production not established; R1-05 IN PROGRESS/not accepted; P04-02C bounded implementation and fixture tests passed/production blocked; P-04 NO-GO; plugin activation/execution disabled. R4 order remains unchanged; P04-02D/E security matrix and CI evidence is the next listed position, subject to its prerequisites and separate approved scope.

**Dependency disposition for the approved R1-06/R1-07 scope:** R1-02's focused-test prerequisite now has direct unreadable-file and entrypoint evidence. R1-03's verifier code is reused, but remains implemented/not accepted; no production Trust Set evidence is inferred. R1-04's local package artifact acceptance is reused, with production acceptance still unestablished. R1-05 remains in progress/not accepted; the junction result is a narrow Windows path-check test, not release immutability or promotion acceptance. P04-02C's verifier implementation is the object of the canonicalization and path fixtures; its production graph/signing/host blockers remain. The R1-06/R1-07 results are bounded local/CI test evidence only and do not qualify any upstream production gate.

Final rerun after adding the explicit Windows `is_link()` versus `realpath()` assertion: **61 tests / 807 assertions / 3 skips**, with no PHPUnit warnings. The skips remain the three disposable symlink fixtures unavailable under this Windows environment. Verifier, `public/index.php`, `artisan`, and the focused test all pass PHP lint. The R1-02 unreadable-file evidence, R1-06 vectors/interoperability, and R1-07 junction guard are included in this result.

### P04-02D/E Security Matrix and CI Evidence — 2026-11-30

**Scope and dependencies:** P04-02D implements the canonical N01–N18 disposable HTTP/CLI negative-test matrix and records rejection points/absence of execution. It depends on P04-02B/C. P04-02E integrates test-only signing and a fixture workflow; it depends on B–D and must not use production keys or secrets. The exact architecture excludes production-host claims. Local P04 security verification has used PHP 8.4.27. No P04-specific multi-version support matrix is approved in these records. The owner-approved PHP 8.3.37/8.4.28/8.5.12 values belong to the separate P-07 MySQL qualification and are not extended here. The new CI fixture workflow uses PHP 8.4.27 on Ubuntu 24.04 and Windows 2022 as test environments only, not as a supported-runtime declaration.

| ID | Threat / failure | Enforcement and expected failure | Existing/local test evidence | CI and status |
|---|---|---|---|---|
| N01 | Missing release manifest | Pre-bootstrap rejection; no maintenance/autoload | `test_missing_manifest_is_rejected_in_required_mode`, HTTP and CLI entrypoint tests | Included in workflow; hosted run pending — TESTED LOCALLY |
| N02 | Invalid signature | Signature validation rejects before artifacts load | `test_invalid_signature_is_rejected` | Included; hosted run pending — TESTED LOCALLY |
| N03 | Modified signed artifact | Digest mismatch before autoload | `test_tampered_protected_file_is_rejected` | Included; hosted run pending — TESTED LOCALLY |
| N04 | Existing required PHP omitted from inventory | Complete-inventory rejection | `test_manifest_omitting_an_existing_required_php_artifact_fails_inventory` | Included; hosted run pending — TESTED LOCALLY |
| N05 | New/unlisted executable PHP | Unexpected executable rejection | `test_unlisted_php_artifact_is_rejected_as_unexpected_executable` | Included; hosted run pending — TESTED LOCALLY |
| N06 | Reserved plugin package in Composer graph | Package identity/type policy rejection | `test_signed_reserved_plugin_package_is_rejected_from_composer_graph` | Included; hosted run pending — TESTED LOCALLY |
| N07 | Plugin PSR-4 mapping | Autoload policy rejection | `test_signed_plugin_psr4_mapping_is_rejected_from_composer_graph` | Included; hosted run pending — TESTED LOCALLY |
| N08 | Plugin classmap entry | Generated-map policy rejection; marker must remain absent | `test_signed_plugin_classmap_entry_is_rejected_before_loader_execution` | Included; hosted run pending — TESTED LOCALLY |
| N09 | Plugin eager `autoload.files` entry | Generated-map policy rejection before require; marker absent | `test_signed_plugin_eager_autoload_file_is_rejected_before_require` | Included; hosted run pending — TESTED LOCALLY |
| N10 | Composer loader tampering | Signed digest mismatch before Composer | `test_tampered_composer_loader_is_rejected_before_autoload`; loader marker absent | Included; hosted run pending — TESTED LOCALLY |
| N11 | Laravel provider/package manifest tampering | Signed digest mismatch before Laravel | `test_tampered_laravel_provider_manifest_is_rejected_before_laravel`; marker absent | Included; hosted run pending — TESTED LOCALLY |
| N12 | Bootstrap config cache tampering | Signed digest mismatch before cache consumption | `test_tampered_bootstrap_config_cache_is_rejected_before_cache_consumption`; marker absent | Included; hosted run pending — TESTED LOCALLY |
| N13 | Maintenance executes before verification | HTTP verifier precedes maintenance include | `test_http_entrypoint_checks_before_maintenance_and_autoload_in_isolated_fixture` | Included; hosted run pending — TESTED LOCALLY |
| N14 | HTTP entrypoint bypass | Generic unavailable response before application includes | HTTP invalid-release and warning-disclosure subprocess tests | Included; hosted run pending — TESTED LOCALLY |
| N15 | Artisan entrypoint bypass | Nonzero generic CLI failure before Composer | Artisan subprocess and warning-disclosure tests | Included; hosted run pending — TESTED LOCALLY |
| N16 | Unknown/revoked key or Trust Set tampering | Trust Set/key/fingerprint policy fails closed | Unknown, revoked, fingerprint mismatch, digest/version and key-rotation tests | Included; hosted run pending — TESTED LOCALLY |
| N17 | Stale active release identity | External identity mismatch rejects release | `test_manifest_release_identity_mismatch_is_rejected` and active-pointer identity tests | Included; hosted run pending — TESTED LOCALLY |
| N18 | Recovery selects an unverified prior release | Recovery must reverify candidate and leave pointer unchanged | `test_failed_verification_does_not_change_active_pointer` proves verifier failure does not mutate the pointer only | **BLOCKED:** no recovery implementation exists in this approved scope; R1-05 remains in progress and recovery/P-06 work is not authorized here. No recovery acceptance claimed. |

Cross-cutting local coverage also includes fixed canonical JSON vectors and PHP/OpenSSL CLI signature interoperability (R1-06), Windows NTFS junction/path-component behavior (R1-07), unreadable Trust Set behavior via a disposable exclusive-sharing fixture (R1-02), generic errors, test-only ephemeral keys, metadata-only plugin restrictions, and no activation/execution. No production key, CI secret, database, Composer command, or Vendor operation is used by the matrix.

**P04-02E workflow:** `.github/workflows/phase17-p04-security.yml` runs the focused test file on `ubuntu-24.04` and `windows-2022`, PHP 8.4.27, with test-only PHPUnit 11.5.57, read-only repository permission, and sanitized JUnit artifacts. It does not invoke Composer or require repository secrets. The YAML parsed locally. The workflow has not run on GitHub Actions; hosted CI results are therefore **PENDING**, not PASS. Local equivalent run: Windows 10.0.26200, PHP 8.4.27, PHPUnit 11.5.57; **68 tests, 904 assertions, 3 skipped**, no PHPUnit warnings. Skips are the three symlink fixtures unavailable under local Windows permissions; the separate NTFS junction fixture passed. PHP lint passed for verifier, both entrypoints and the focused test.

**Independent P-04 review prerequisites remain open:** reviewer must assess source and full negative tests, installed-package parity, actual production package artifact exclusions, production Trust Set/signing custody and active identity authority, release immutability and recovery, executed CI evidence on the approved environments, and production-host qualification. Current evidence is source/local fixture plus an unexecuted CI workflow only. R1-03 remains implemented/not accepted; R1-04 local artifact acceptance passed/production unestablished; R1-05 in progress/not accepted; P04-02C bounded implementation/tests passed/production blocked; R1-02 focused test criteria evidenced; R1-06 bounded local pass; R1-07 Windows junction pass/Linux absent. P-04 remains **NO-GO** and plugin activation/execution remain disabled.

**Current P04-02D/E status (supersedes earlier dated planning text):** P04-02D is **PARTIAL**: N01–N17 have focused local fixture coverage; N18 recovery evidence is blocked because no recovery implementation is present in scope and R1-05/P-06 boundaries prohibit adding it early. P04-02E workflow definition is **IMPLEMENTED, hosted CI evidence PENDING**; no workflow result is claimed. P04-02D/E are not accepted. The next R4 position is independent P-04 review, but it is not ready while N18, hosted CI, and the preceding production/host evidence remain open.

### P04-02C root Composer policy investigation — 2026-11-30

Read-only inspection found eight nonempty root Composer script events, including setup/key/migration commands, test/config clearing, package discovery, vendor publishing, and dev server/worker startup. The manifest enables `pestphp/pest-plugin` and `php-http/discovery`; neither name is in the current 147-package lock/installed graph, and no locked package is typed `composer-plugin` or uses a reserved plugin identity. Current plugin grants remain unapproved execution policy. Script/plugin policy sections are unchanged from `HEAD`; existing root composer.json/lock worktree modifications were not changed.

The verifier checks complete inventory before Composer graph policy. `inventory_policy_unavailable` is an inventory fallback; the root graph separately fails as `composer_script_policy_unavailable` for nonempty scripts, and would fail as `composer_plugin_policy_violation` for enabled grants after the script issue is addressed. No signed production artifact was available to reproduce the earlier inventory code. Required owner decision: keep the production scripts/plugins allowlist empty and define how a reviewed production manifest removes scripts and disables plugins, or propose exact narrowly scoped build exceptions. Any exception must specify package, event/command, inputs, effects, environment, and execution controls; verifier exceptions require separate code review/authorization. No policy was inferred.

Independent test coverage added for enabled Composer plugin grants: **1 test / 18 assertions**, PHP 8.4.27; test-file lint passed. No full suite rerun. Root policy remains unresolved; P04-02C is not accepted; N18 remains blocked until complete verification can validate a prior candidate. R4 order unchanged.

### OD-P04-COMPOSER-01 — Production deny-all implementation — 2026-11-30

The approved owner decision is recorded in the Owner Decision Register §16: production release artifacts have no Composer scripts, no enabled Composer plugins, and no plugin-defined autoload execution; all violations fail closed before application autoload; development Composer workflows remain unchanged; no exceptions. The production verifier and release-manifest builder enforce the deny-all graph policy. The validator is explicitly named `validateProductionComposerGraph()`; local development verification exits before the production policy. No root Composer files, Vendor, or development workflow was altered. Production artifact preparation must provide a separate compliant manifest.

Focused tests now cover valid production deny-all metadata, scripts, enabled plugin grants, PSR-4/classmap/`autoload.files` plugin references, and unchanged local development-mode handling. The exact focused suite result is recorded in the current completion entry. The fixture pass does not prove a complete real release candidate; P04-02C remains **NOT ACCEPTED**, and R1-05/N18 remain blocked pending complete verification and direct recovery evidence. R4 order is unchanged.

Final P04-02D local rerun after adding both Laravel `services.php` and route-cache tampering cases: **70 tests / 934 assertions / 3 skips**, no PHPUnit warnings; PHP lint passed for verifier, HTTP/CLI entrypoints, and test file. N11 now covers both `packages.php` and `services.php`; N12 covers config and route cache artifacts. The CI workflow remains unexecuted on hosted runners, so P04-02E evidence is still pending.

### P04-02C production artifact preparation follow-up — 2026-11-30

The production artifact is a complete assembled release root, separate from the package-local Runtime export boundary. Required entrypoints, Composer files and generated loader outputs, optional signed caches, supported artifact types and exclusions are in the canonical architecture contract. Inventory includes supported regular files except `.git`, `.github`, `node_modules`, `storage`, and `tests`, plus root export-ignore files `CHANGELOG.md` and `.styleci.yml`; `.env*`, links/reparse points, unsupported files, and unknown bootstrap caches fail closed. The production graph derives from the exact artifact `composer.json`, lock, and `vendor/composer/installed.json`; installed identities must match the exact locked package subset chosen by an explicitly approved build profile and its `dev` mode. No dependencies or package references may be silently removed, and this decision does not mandate `dev:false`.

Production Composer metadata preserves approved dependency identities while containing no scripts, enabled plugins, or plugin-defined autoload references. Development workflows remain unchanged. Existing `createSignedManifest()` binds canonical schema-v2 artifact hashes, optional absence declarations, release/build identity, source revision, timestamp, and key ID using caller-supplied signing material. Test keys are disposable fixtures only; production provenance and independent reproducibility remain unproven.

Inventory generation and verification now share the forbidden-root list, correcting the `tests/` mismatch. The disposable candidate test signs/verifies a fixture containing a test-tree sentinel. No actual release candidate was assembled because current installed metadata is development-mode; a coherent candidate requires separate authorization for a controlled Composer build with explicit package selection and `dev` mode. P04-02C remains **NOT ACCEPTED**; R1-05/N18 remain in progress/blocked; R4 order is unchanged.

`prepareProductionArtifact()` now copies an already assembled source tree to a new external path, preserving all included file bytes and never transforming the Composer graph or running Composer. It excludes exact root `.gitattributes` paths and forbidden roots, rejects unsafe/unsupported/unknown-cache files, then requires complete inventory and deny-all Composer graph validation before publishing the candidate. Verification rejects excluded paths if they remain in the candidate. The fixture proves signing/identity/inventory verification and fail-closed rejection/cleanup for development Composer scripts. Final focused evidence: **76 tests / 1,025 assertions / 3 skips**, with PHP lint passed. This does not create an actual production dependency graph, provenance or independently reproducible build. The actual production candidate remains blocked on separately authorized Composer execution with explicit package selection/`dev` mode and protected signing/Trust Set/host evidence; no `--no-dev` choice is inferred. P04-02C remains **NOT ACCEPTED**.

## 2026-12-02 — Part 17.0 sign-off and downstream boundary

The final source contract trace in project-management/reports/Part-17-0-Provider-Consumer-Contract-Signoff.md closes Part 17.0 as **PASS for bounded contract freeze and architecture finalization**. The recorded stateful-session C4 test passed seven approved protected HTTP cases (1 test, 208 assertions); CSRF rejection was not verified by PHPUnit. This changes no R4/P-04 sequence or implementation authorization. Part 17.2 remains PAUSED with physical database acceptance open; Part 17.3 trusted cache evidence, pair publication and fencing remain open; P-04 remains NO-GO and activation/execution disabled.
