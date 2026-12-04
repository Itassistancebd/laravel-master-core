# Part 17 — Full Consolidated Audit, Gap Resolution & Completion Master Plan

**Assessment date:** 2026-11-30  
**Assessment type:** Read-only repository audit and planning  
**Overall status:** **PARTIAL / BLOCKED / OPEN**  
**P-04:** **NO-GO** · **P-05:** D1–D5 policy approved; implementation/acceptance pending · **P-06:** D1–D8 policy approved; Runtime Acceptance pending · **P-07:** accepted only for exact GitHub Actions Run #5 matrix · **Plugin activation/execution:** disabled

## 1. Executive summary

Part 17 has substantial metadata-only discovery, package-management, publication-governance source, release-integrity, and local fixture evidence. It is not complete. Full Plugin Management acceptance remains partial; publication workflow is not integrated with API/UI or installation eligibility; the approved publication migration has not been executed; workspace/installed package parity is not established for the current workspace; P04-02C has no complete production candidate and dependency closure remains unavailable; P04-02D/E has no hosted workflow result and N18 recovery evidence is blocked; independent P-04 review is not ready; and P-06 Runtime Acceptance has not occurred.

The authoritative historical implementation plan defines six lifecycle stages, **17.0 through 17.5**. The repository later added numbered supplements (17.1A/B, 17.3A–E, 17.5/17.6 package operations, and the approved R4 R1/P04 workstreams). These supplements are not a single replacement list of “original Sub-Parts.” The report therefore gives the original six-stage count and separately inventories supplemental work. The proposed cross-stage roadmap labels itself a reconciliation and does not retroactively rename the original lifecycle plan.

The earlier lifecycle proposal allowed trusted PHP plugin providers and callbacks. That executable scope is superseded where it conflicts with owner-approved P04-01 Option A: first release is metadata-only; no third-party plugin PHP, providers, callbacks, handlers, or plugin-defined jobs execute in-process. Historical requirements unaffected by this choice remain relevant. The existing Stage 17.2 host provider-metadata guard is a completed, narrow Laravel auto-discovery control and is not lifecycle activation or execution.

This audit did not run tests, Composer, migrations, database access, CI, build/sign/deploy operations, or plugin activation. Historical test figures below are reported evidence from existing project records, not rerun results.

## 2. Authority, scope, and evidence method

Primary sources inspected:

- `docs/architecture/phase17-plugin-lifecycle-implementation-plan.md` — historical 17.0–17.5 lifecycle stage names and acceptance criteria.
- `docs/architecture/phase17-plugin-security-execution-architecture.md` — current metadata-only security architecture and R1-03/R1-05/R1-04 evidence.
- `docs/architecture/phase17-consolidated-implementation-roadmap.md` — dependency-aware supplemental roadmap; explicitly described as a proposed reconciliation.
- `docs/architecture/phase17-consolidated-owner-decision-register.md` — current decision authority, including P04-01, Part 17-A, P-05/P-06/P-07, OD-P04-COMPOSER-01, BUILD-01..06, and VERIFIER-01..04.
- `docs/architecture/phase17-runtime-ddl-contract-proposal.md` — source-backed Runtime DDL policy/proposal reconciliation; exact DDL remains unaccepted.
- `docs/architecture/phase17-p04-final-readiness-report.md` — current R4, P04-02C/D/E, N01–N18 and independent review evidence.
- `docs/architecture/phase17-consolidated-acceptance-matrix.md`, `phase17-production-build-profile.md`, `phase17-p04-02c-gap-resolution-implementation-plan.md`, generated-loader specifications, and verifier decision packages.
- `project-management/reports/Laravel-Master-Core-Plugin-System-Implementation-Progress.md` and `project-management/reports/Stage-17-Master-Completion-and-Acceptance-Report.md`, plus dated Part 17 workstream reports cited below.
- Relevant Runtime source/tests, `bootstrap/release_integrity.php`, HTTP/CLI entrypoints, package `.gitattributes`, existing workflows, and selected migration/source files by read-only inspection.

Evidence labels used here: **Source** means inspected current code/configuration; **Historical test** means a result recorded in an existing report but not rerun in this audit; **Documentation** means the assertion is in a current project record but has no independent implementation/test proof; **Unknown** means the workspace has no direct evidence. A historical pass is not an acceptance decision.

## 3. Authoritative Part 17 inventory

### 3.1 Original lifecycle-plan stages (six)

These exact names and stage gates are from `phase17-plugin-lifecycle-implementation-plan.md`, “Staged implementation plan” and “Acceptance criteria.” P04-01 later narrows/supersedes the executable-provider aspects as noted in the status column.

| Original stage | Exact original name | Current status | Evidence and remaining acceptance |
|---|---|---|---|
| 17.0 | Contract freeze | **PARTIAL** | Historical contract and package/manifest foundations exist. P04-01 later approved metadata-only contributions, so old executable-provider assumptions are superseded. Final API/schema/error compatibility and updated acceptance evidence remain incomplete. |
| 17.1 | Runtime contracts and manifest validator | **PARTIAL** | Runtime discovery, strict manifest validation, package identity, path checks, dependency ordering, catalog and package-store UI/API exist. Part 17.1/1A workspace tests are documented; 17.1B synchronized installed package was 76 files at that historical checkpoint. Later workspace changes mean current parity is not established. Full invalid-package/browser acceptance remains incomplete. |
| 17.2 | Persistence and audit transaction | **BLOCKED** | Original plan requires persisted inactive-by-default state, generation locking and atomic audit. Owner approvals define conceptual schema and publication schema/policy, but exact Runtime DDL remains pending; lifecycle writer is not authorized; publication migration source exists but was not executed. P-05 policy approval does not establish implementation or DB evidence. |
| 17.3 | Bootstrap adapter and safe mode | **PARTIAL** | Stage 17.2 host `PluginProviderMetadataGuard` exists and protects Laravel provider metadata. It does not read activation state or invoke plugin code. P04-01 prohibits the old third-party provider/callback execution model; the remaining approved metadata-only registration, route/cache and pre-execution enforcement requirements are not accepted, and P-04 remains NO-GO. |
| 17.4 | CLI lifecycle and deployment cache command | **BLOCKED** | No accepted complete lifecycle/deployment toolchain. Activation commands, cache publication, lifecycle audit, worker coordination and production recovery depend on P-04/P-05/P-06, exact schemas, implementation authorization, and host evidence. No activation or deployment operation is authorized here. |
| 17.5 | Regression and release readiness | **PARTIAL** | Many historical focused PHP/UI/browser results exist. Current end-to-end acceptance, installed-package parity, current regressions, full security matrix/hosted CI, production build/provenance, migration and runtime evidence remain open. No production release acceptance. |

**Numbering reconciliation:** The six stages above are the original staged plan, not a claim that only six later workstreams exist. Supplemental work below retains its existing identifiers. The later consolidated roadmap’s 17.2A/B, 17.3A/B/C, 17.4 and 17.5 labels are explicitly a proposed reconciliation, not a change to historical numbering. The progress report also uses 17.1A/B and 17.3A–E; these remain supplemental workstream IDs, not additional original stages.

### 3.2 Supplemental lifecycle and package workstreams

| Supplemental item | Current status | Evidence / gap |
|---|---|---|
| 17.1A invalid package classification/discovery | **PARTIAL** | Workspace implementation and historical focused tests are recorded (143 tests/999 assertions, 4 Windows symlink skips; Vue 22; typecheck/build/lint recorded). Installed package was not synchronized to these later changes; full browser acceptance was not established. |
| 17.1B targeted Runtime sync/browser slice | **COMPLETE** for its exact historical package sync and browser slice; broader Part 17 acceptance remains open | Exact owner-authorized Runtime reinstall and recorded installed parity/browser evidence are historical and bounded to that source revision. Not evidence of current full workspace parity. |
| 17.3A publication governance architecture/decisions | **COMPLETE** as approved policy/design only | OD-05..OD-09 recorded. Design approval is not source, schema, migration or DB acceptance. OD-06 remains conditional on physical same-schema/same-PDO proof. |
| 17.3B publication governance source | **PARTIAL** | Workflow/hash/binding/repository/audit contracts and focused isolated tests exist. API/UI/RBAC and installation eligibility integration are absent; installed package parity and deployment-level OD-06 proof are absent. |
| 17.3C publication migration source | **IMPLEMENTED**, static review only | One additive migration source for the two OD-05 tables; source hash and lint reported historically. It was not loaded or executed; exact target/DB evidence is absent. |
| 17.3D migration execution readiness/recovery plan | **BLOCKED** | No named target, production P-07 evidence, target backup/restore rehearsal, grants, quiescence, operator/window or forward recovery evidence. Migration execution remains separately unauthorized. |
| 17.3E migration execution / publication integration onward | **NOT STARTED / BLOCKED** | No execution; exact one-time environment authorization and prerequisites remain. No API/UI or durable publication integration. |
| 17.5 package sync authorization preflight | **PARTIAL** | Prior manifest/parity preflight reports are historical. A fresh package operation is not authorized by this audit. |
| 17.6 lock refresh / recovery preparation and R1/R4/R8 continuations | **BLOCKED** | Existing lock-refresh authorization was recorded as blocked at Composer-network preflight. Root Composer files are modified inherited content; no Composer command run in this audit. Vendor sync remains separate and unauthorized. These are package-operation IDs, not original lifecycle stages. |

## 4. Current implementation and evidence inventory

### 4.1 Core lifecycle and publication

| Area | Existing source/evidence | Status and acceptance gap |
|---|---|---|
| Package identity, catalog, manifest and dependency validation | `packages/core/plugin-runtime/src` and tests; Part 17.1/1A reports | **PARTIAL** — metadata-only design is implemented in workspace, but current installed-package parity and complete browser acceptance are unverified. Invalid candidate reporting is bounded; catalog-level global failures remain fail-closed. |
| Plugin installation | Runtime installer and Plugin Management API/UI | **PARTIAL / BLOCKED** — successful installation/eligibility path is blocked by `publication_not_approved`; no approved publication state integration. No activation/execution. |
| Publication approval and publisher trust | Publication contracts/services and OD-05..OD-09; trust store remains unavailable by default | **PARTIAL** — source logic and fixtures exist; no durable API/UI integration, schema execution, production publisher key/trust, or deployment-level audit atomicity. Signature validity, publisher trust and publication approval remain distinct. |
| Persistence/activation state | Existing Runtime source/migration history and owner decisions | **BLOCKED** — exact full DDL and snapshot decisions/evidence incomplete; no lifecycle writer/activation records accepted. All plugins remain inactive. |
| Bootstrap integration | `bootstrap/app.php`, `PluginProviderMetadataGuard` | **IMPLEMENTED** only for Laravel provider-metadata validation/refresh at the existing lifecycle point. Does not guard arbitrary Composer pre-bootstrap autoload code, nor implement activation/dispatch. Preserve exact Stage 17.2 scope. |
| Runtime execution boundary | P04-01 and security architecture | **BLOCKED / prohibited for third-party PHP** — approved first-release model is metadata-only; plugin PHP/providers/callbacks are not allowed to execute. P-04 security boundary still needs complete evidence and independent acceptance before any approved Core-handled plugin contributions are enabled. |

### 4.2 Approved R4 sequence and security workstreams

The owner-approved R4 sequence recorded in the readiness/progress records is preserved exactly:

| R4 position | Workstream | Status | Evidence / required gate |
|---:|---|---|---|
| 1 | Part 17-A operator/hosting evidence and approved authority contract | **PARTIAL** | Six policy decisions are owner-approved, but actual operator identities, protected Trust Set placement/integrity channel, signer/runtime separation, permissions and host evidence are not established. cPanel is deferred to Hosting phase. |
| 2 | R1-03 Trust Anchor Independence | **IMPLEMENTED / NOT ACCEPTED** | Historical focused run: 45 tests, 515 assertions, 2 symlink-fixture skips; PHP syntax checks passed. Production Trust Set custody, protected config-channel integrity, permissions, TOCTOU, immutable release and PHP-FPM/worker/OPcache evidence remain. Required mode still hits `inventory_policy_unavailable`. |
| 3 | R1-05 immutable release / TOCTOU | **IN PROGRESS / NOT ACCEPTED** | Active release ID/pointer identity enforcement is implemented. Historical focused run: 50 tests, 564 assertions, 3 symlink-fixture skips; lint reported passed. No complete candidate to verify, pointer publisher/switch/recovery or direct recovery evidence; no production immutability/host proof. N18 remains blocked. |
| 4 | R1-04 production packaging enforcement | **LOCAL ARTIFACT ACCEPTANCE PASSED; production unestablished** | Disposable package artifact: 75 files; required includes/exclusions and hashes checked, 25/25 local checks. Does not prove complete application artifact, production signature/provenance, or deployed artifact. |
| 5 | P04-02C complete inventory and Composer graph enforcement | **NOT ACCEPTED / BLOCKED** | Artifact-wide Composer deny-all verifier and disposable candidate-preparation fixture evidence exist. Latest recorded focused result after production-artifact preparation: 76 tests, 1,025 assertions, 3 skips; PHP 8.4.27 lint passed (existing completion report). No production candidate; complete canonical inventory, dependency constraint closure, source/lock/installed edge consistency, generated loader equivalence and production graph are not established. `inventory_policy_unavailable` remains a deliberate fail-closed result. |
| 6 | R1-02 unreadable-file and entrypoint evidence | **FOCUSED CRITERIA EVIDENCED** | Historical final combined run: 61 tests, 807 assertions, 3 Windows symlink-fixture skips; PHP lint passed. Deterministic unreadable fixture, generic HTTP/CLI failures, and pre-maintenance/autoload rejection are recorded. This status is not P-04 acceptance. |
| 7 | R1-06 canonicalization/signature vectors and R1-07 filesystem junction evidence | **BOUNDED LOCAL EVIDENCE; platform gaps remain** | Included in the same 61/807/3 historical run: independent fixed canonical JSON vectors and PHP/OpenSSL CLI interoperability; Windows NTFS junction detection pass. Linux filesystem evidence absent; no broader host/filesystem claims. |
| 8 | P04-02D/E security matrix and CI evidence | **NOT ACCEPTED** | N01–N17 local evidence; N18 **BLOCKED** because a previously fully verified recovery candidate and recovery implementation/evidence are absent. Workflow source exists for Ubuntu 24.04/Windows 2022, PHP 8.4.27; hosted GitHub Actions result is pending. Historical local matrix result: 70 tests, 934 assertions, 3 skips; YAML parsed locally only. |
| 9 | Independent P-04 review | **NOT READY** | Requires preceding full candidate/inventory/graph/loader/signature evidence, installed parity, actual production artifact and Trust Set custody, N18 direct recovery evidence, hosted CI results, platform and host evidence, and independent review. P-04 remains NO-GO. |
| 10 | P-06 Runtime Acceptance | **PENDING / BLOCKED** | Policy D1–D8 is approved for first-release single-node cPanel-compatible profile; actual host/operator/worker/readiness/recovery/OPcache and runtime acceptance evidence is absent. Multi-node is not included. |

The order above is not changed by this report. Later position 9/10 work cannot be used to bypass incomplete earlier gates.

## 5. Security, package, and operational evidence map

| Control | Existing evidence | Current gap / fail behavior |
|---|---|---|
| Metadata-only plugin boundary | P04-01 approved; Runtime manifest validation/discovery is data-oriented; plugin PHP prohibited | **Source/design exists; integrated independent P-04 acceptance absent.** Keep activation and execution disabled. |
| Release signature, Trust Set and active identity | `bootstrap/release_integrity.php`, HTTP/CLI early calls, focused R1-03/R1-05 fixtures | Local checks only. Protected Trust Set/key custody, config-channel integrity, runtime read-only permissions, host identities, TOCTOU/race and worker lifecycle unknown. Fail closed for invalid evidence. |
| Complete artifact inventory | Release-integrity verifier and P04-02C policy | Not complete: current required verification may return `inventory_policy_unavailable`; no complete production candidate. No inventory acceptance. |
| Composer policy and graph | OD-P04-COMPOSER-01 literal DENY ALL/no exceptions; recursive policy enforcement source/tests | Policy implementation does not prove production dependency graph. Runtime source `require` for Audit Logs is missing in historical Runtime lock/installed metadata; root separately requiring it does not close the Runtime package edge. Runtime parser is incomplete; composer/semver 3.6.0 is only a review candidate under deferred VERIFIER-02 and was not acquired/executed. |
| Generated Composer loader | Specification, static parser design and contract documents | Documentation only; no implementation, test, or production expected map. Existing development loader maps contain dev/test paths and are not bound to a production graph. |
| Production Build Profile / artifact assembly | Profile and owner-approved BUILD-01..06 decisions | No production manifest/lock, allowlisted application assembler, immutable source/profile binding, signed candidate, reproducibility proof, or actual artifact. Approved policy decisions do not authorize protected build/credential operations. |
| R1-04 package export | Actual disposable package artifact and 25/25 local checks | Local Runtime package scope only; not application-level package parity or production release artifact evidence. |
| Filesystem and platform | Windows local symlink skips and NTFS junction test | Linux absent; junction test does not establish host reparse-point/race safety; no production immutability or atomic pointer-switch evidence. |
| CI | `.github/workflows/phase17-p04-security.yml` source and local YAML parse | No hosted workflow run. No repository setting, secret, permission or push change authorized/performed. |
| Host, PHP-FPM, queue, workers, scheduler, OPcache | P-06 policy and architecture | No named production host or runtime evidence. cPanel remains deferred; no hosting/deployment action performed. |
| Auditability | P-05 D1–D5 approved; publication fixtures report same-PDO behavior | P-05 implementation design and acceptance remain pending; publication same physical schema/PDO transaction proof absent. Do not infer atomic DB behavior from fixture alone. |
| Migration readiness | OD-03 and OD-09 migration policy; 17.3C source review; 17.3D plan | Exact named DB target, P-07 deployment evidence, approved DDL readiness, backup+restore rehearsal, grants, quiescence/window/operator, forward recovery and separate execution authorization absent. No DB was accessed for this audit. |
| Recovery / N18 | Existing pointer verification failure non-mutation test | Not recovery evidence. No previously fully verified candidate can be selected while inventory/graph verifier is incomplete; direct recovery remains blocked and must fail closed. |

## 6. Consolidated blocker register

| ID | Affected scope | Severity / status | Root cause and evidence | Recommended resolution, dependencies and acceptance evidence | Authorization disposition |
|---|---|---|---|---|---|
| F17-01 | 17.1/1A/B, R4 package parity, P04-02C | **HIGH / BLOCKED** | Current workspace has changed since historical Runtime synchronization; previous report gives differing source/installed counts. Current parity not re-measured for this audit. | After exact package identity and source revision are baselined, obtain separate targeted Vendor synchronization authorization; verify complete path/hash parity and installed bootstrap against the reviewed artifact. | No Composer/Vendor op here; requires separate exact package authorization. |
| F17-02 | 17.2, 17.3A–E, P-05, migrations | **CRITICAL / BLOCKED** | Lifecycle/publishing persistence and API/UI integration lack accepted executed schema; Runtime DDL policy is now approved, but exact DDL proposal remains unaccepted; publication migration not executed; OD-06 deployment same-PDO proof absent. | Review/accept exact DDL proposal against source and engine evidence; complete 17.3D target/backup/restore/grant/quiescence/recovery evidence, then separately authorize one exact migration. Integrate submission/decision and eligibility flows with same-PDO audit; prove rollback/retention/idempotency and isolated MySQL behavior. | Migration, DB access/change and rollout are separate authorizations; not authorized. |
| F17-03 | 17.3/17.4, P04-01, R4 review | **CRITICAL / NO-GO** | Prior callback/provider model conflicts with approved metadata-only P04-01; remaining Core-owned contribution/route/cache enforcement is not independently accepted. | Keep plugin PHP excluded. Complete current P04-02C/D/E, negative pre-bootstrap and route/cache tests, independent review, then require separate activation authorization after P-04 GO. | Design approval does not authorize implementation or execution. |
| F17-04 | R1-03/05, P04-02C, P04-02D N18 | **CRITICAL / BLOCKED** | `inventory_policy_unavailable` prevents proving a complete previous release; active-pointer check is identity enforcement, not publication/recovery. No direct recovery evidence. | Complete candidate-bound inventory/graph/loader verification first; then implement/test only approved R1-05 recovery in its permitted position; reject ambiguous/unverified prior releases and demonstrate successful recovery using disposable verified release fixtures, preserving identity/pointer integrity. Host switching remains later P-06 evidence. | No pointer switch/deployment/permission operation authorized. |
| F17-05 | P04-02C, Build decisions, dependency verifier | **CRITICAL / NOT ACCEPTED** | No production candidate/manifest-lock graph. Runtime-to-Audit-Logs source/lock mismatch; historical installed graph dev:true; constraint evaluator absent; parser 3.6.0 only review candidate. | In approved order: finalize deferred VERIFIER-02 source/conformance decision and VERIFIER-04 trust decision; separately authorize parser acquisition only after integrity review; create approved production inputs/build tooling; establish closure, platform requirements, installed graph and generated-loader binding; verify one exact candidate fail-closed. | Composer, package acquisition, root manifest/lock, Vendor, signing/Trust Set are separate authorization boundaries. |
| F17-06 | P04-02C, Production Build | **HIGH / NOT ACCEPTED** | No production application source allowlist/assembler, profile/source revision binding, real signed artifact, reproducibility/provenance evidence. BUILD-01..06 are approved decisions only. | Implement the approved separate production manifest+lock, reviewed application allowlist/assembler, immutable profile/source identity and deterministic provenance; produce local candidate only under separate authorization, then real production signer/custody evidence under separate key authority. | No build/sign/deploy operation authorized by audit task. |
| F17-07 | P04-02D/E, independent P-04 review | **HIGH / BLOCKED** | Workflow has no hosted result; N18 blocked; preceding production evidence missing. | After earlier R4 gates, run authorized workflow on exact defined matrix, preserve workflow-run evidence and independent review artifact. | No push/settings/secrets/permissions change authorized; current hosted run cannot be claimed. |
| F17-08 | R1-07, P04, P-06 | **HIGH / UNKNOWN** | Local Windows evidence only; Linux, production filesystem, PHP-FPM, worker, OPcache, immutable-release permissions and atomicity not evidenced. | Collect authorized Linux fixture/CI and named host runtime evidence; test symlink/junction, race, worker/queue/scheduler/readiness, opcache invalidation, and failure-recovery semantics against exact release profile. | CI/host/permissions/deployment evidence requires scoped authorization. |
| F17-09 | 17.3B, P-05, publication | **HIGH / PARTIAL** | Workspace code and isolated evidence exist, but APIs/UI/RBAC/installation eligibility and deployed same-PDO/audit proof are absent. | Complete source integration only after schema/package prerequisites and explicit authorization; prove all OD-05..09 transitions, self-approval denial, reasons, retention, idempotency, revocation gate and same-PDO rollback. | Approved policy is not source-change authorization; DB/migration separate. |
| F17-10 | 17.5 and global acceptance | **HIGH / PARTIAL** | Audit Logs historical count regression and broader regression/browser acceptance need current evidence; existing progress records cite root test mismatch from earlier state. | Reconcile current regression status using authorized isolated suites, no waivers; final full regression matrix after source parity and all feature gates. | This audit did not run tests. |
| F17-11 | P-06 / 17.4 / final acceptance | **CRITICAL / BLOCKED** | No actual single-node cPanel-compatible host qualification, operator/worker/readiness/recovery evidence; P-06 policy alone insufficient. | After P-04 GO and P-05 acceptance, implement P-06 within exact approved single-node profile; name target and separately authorize safe preflight/runtime verification; capture worker, readiness, recovery and audit evidence. | No host/deployment/runtime operation authorized. |
| F17-12 | 17.2/17.3/17.4 | **HIGH / DOCUMENTATION CONFLICT** | Historical plan's executable provider/callback design conflicts with owner-approved P04-01. Multiple supplemental roadmaps use overlapping 17.2A/B and 17.3A/B/C labels; newer one calls its mapping proposed. | Treat historical numbers as retained history; follow current owner register/P04-01 and approved R4 for security work. Update future documents only when authorized; never infer execution permission from old plan. | No owner reapproval needed for existing explicit P04-01; changes to approved boundaries require new decision. |

## 7. Owner-decision reconciliation and consolidated decision package

### 7.1 Decisions already approved — preserved, not re-asked

- **P04-01:** Owner-approved Option A metadata-only plugin architecture. No third-party plugin PHP execution, provider/callback execution, or plugin-defined executable classes. P-04 remains NO-GO until evidence/acceptance.
- **Part 17-A:** Six operator-authority policy approvals are recorded in the canonical security architecture and register §15. They do not establish actual identities, key material, Trust Set placement/permissions or hosting evidence.
- **OD-P04-COMPOSER-01:** **DENY ALL — NO EXCEPTIONS.** No root/vendor scripts, enabled Composer plugins or prohibited plugin-defined autoload metadata may be excepted in a production artifact. Dev workflows remain distinct. This approval does not approve Composer execution or change root Composer files.
- **OD-P04-BUILD-01..06:** Approved production package selection, installation mode, separate production manifest/lock, dependency+loader verification, source allowlist/assembler, and profile/source revision binding. These approve design/policy only; no protected build operation is authorized.
- **OD-P04-VERIFIER-01 and -03:** Approved isolated-verifier trust-boundary and deterministic attestation design only; implementation/provisioning/signing not authorized.
- **OD-P04-VERIFIER-02:** **DEFERRED**; `composer/semver` 3.6.0 is a Review Candidate only, not approved/acquired/executed.
- **OD-P04-VERIFIER-04:** **DEFERRED**; no CI runner, signer, Trust Anchor, credential or hosted permission identity approved.
- **Runtime DDL — APPROVE_POLICY (2026-11-30):** schema principles approved only. Exact DDL remains a proposal pending review/acceptance; database access, migration work and Runtime implementation are not authorized.
- **P-05 D1–D5:** Owner-approved policy, implementation and acceptance pending. **P-06 D1–D8:** owner-approved single-node first-release policy, Runtime Acceptance pending. **P-07:** exact Run #5 evidence only; no broader production/runtime matrix claim.
- **OD-05..OD-09:** Publication architecture and workflow policies approved within the exact register language; OD-06 is conditional on deployment-level same-schema/same-PDO proof; no schema execution or source integration authorization.

### 7.2 Decisions genuinely still required

Only decisions not already explicit or technically determinable are listed. These do not reopen existing approvals.

| Decision ID / area | Exact owner question and recommendation | Alternatives / risks / dependencies | What approval would and would not authorize |
|---|---|---|---|
| **OD-P04-VERIFIER-02 final disposition** | After source provenance, licensing, API/PHP compatibility and Composer conformance evidence for the 3.6.0 Review Candidate is gathered under a separately authorized acquisition/review process, approve that exact parser pin or reject/defer it? Recommendation: defer final parser approval until immutable source/digest, license and conformance evidence are independently reviewed. | Alternative: select another parser or no automated closure claim. Risk of approving an incompatible or unauthentic parser. Depends on separately authorized acquisition and isolated review; current decision remains DEFERRED. | Would approve only a reviewed parser identity for verifier use. Does not authorize Composer CLI, package install, Vendor, production artifact exception, CI credentials, signing or deployment. |
| **OD-P04-VERIFIER-04 final disposition** | Which actual least-privilege CI execution identity, attestation signer role, independent verifier, trust anchor/custody, rotation and hosted provenance evidence are approved? Recommendation: maintain separation of runner, signer, independent verifier and production release signer, with independent trust-anchor validation. | Alternative: manual review of unsigned deterministic evidence or defer trusted attestation. Risk: CI compromise, signer misuse, result substitution. Requires hosted CI/security operations evidence. | Would define identity/trust policy only; no secrets, repository permissions, keys, Trust Set changes or external service use without separate explicit operational authorization. |
| **Exact Runtime DDL proposal review (not a new policy decision)** | Runtime DDL policy is approved. Review/accept or return the source-backed exact proposal in `phase17-runtime-ddl-contract-proposal.md` before persistence implementation. | Keep all plugins inactive if unresolved. Risk of identity/release rebinding, inconsistent snapshots, unsupported constraints or unsafe migration. P-07 exact matrix and isolated engine evidence remain dependencies. | Contract acceptance does not authorize migration source/execution, database access or deployment; implementation requires separate scope authorization. |
| **OD-06 evidence exception** | No new decision requested: prove same physical schema and exact PDO transaction as already required, otherwise stop. | Outbox/default-connection fallback is expressly not approved. | This is an evidence gate, not an owner preference question. |

Other items are not owner decisions: the Runtime→Audit Logs missing dependency edge is a source/lock fact to resolve in the approved production graph; Linux/hosted CI evidence is an external execution requirement; implementation and environment operations require separate scope-specific authorizations. Do not repeatedly ask the owner to decide technical facts obtainable through inspection.

## 8. Recommended technical solutions

1. **Keep the installed application metadata-only.** Retain Stage 17.2 provider metadata guard; ensure no plugin PHP, provider, callback, class name, Composer autoload entry or serialized plugin job reaches application execution paths. Test actual bootstrap boundaries and fail before any protected operation.
2. **Resolve package identity/parity under an exact manifest.** First record current source and installed tree inventories read-only. Then request separate, package-specific synchronization authority only if still needed; compare additions, changes, removals, Composer-generated maps and hashes. Never hand-copy Vendor files.
3. **Close P04-02C in order.** Resolve parser integrity/approval and verifier trust policy; create approved production inputs without modifying development Composer flow; evaluate all root/transitive package requirements and platform constraints; verify source→lock→installed graph consistency; statically verify generated loader metadata against the exact candidate; assemble the complete allowlisted application artifact; bind canonical inventory, Build Profile/source revision and signatures; produce direct valid/invalid fixture evidence; then verify one authorized candidate. Unknown or inconsistent evidence remains fail-closed.
4. **Only after P04-02C, complete R1-05 recovery.** A prior release is eligible only when the complete verifier passes for the exact candidate and identity. Recovery tests must select a known verified fixture, reject invalid/ambiguous candidates, prove successful restoration and preserve pointer identity/integrity. Pointer unchanged after failure is not recovery proof. Actual switching remains a protected host operation.
5. **Finish P04-02D/E and review.** Run the existing workflow in its defined matrix through authorized CI mechanisms; retain actual run URLs/log/artifacts. Independently review N01–N18 and candidate, signer, Trust Set, Linux/Windows and host evidence. Do not accept from local YAML parsing or local Windows tests.
6. **Complete publication and lifecycle persistence only after prerequisites.** Resolve exact DDL and OD-06 same-PDO deployment proof; satisfy 17.3D backup/restore, target, grants, quiescence/operator/recovery controls; separately authorize the exact additive migration. Then complete publication API/UI/RBAC/eligibility integration and verify approved state transitions/audit semantics.
7. **P-05/P-06 and final qualification.** Implement approved P-05 event/actor/atomicity policy with exact bounds designed from source contracts; then P-06 only after P-04 GO and P-05 acceptance, for the approved single-node profile. Capture host, worker, scheduler, readiness, OPcache, recovery and audit evidence. Preserve P-07’s exact Run #5 limits.

## 9. Dependency graph and execution sequence

```mermaid
flowchart TD
  A[Preserve baseline and resolve current identities] --> B[R4 1: operator/hosting evidence]
  B --> C[R4 2: R1-03 accepted evidence]
  C --> D[R4 3: R1-05 immutable release and recovery prerequisite]
  D --> E[R4 4: R1-04 local package artifact]
  E --> F[R4 5: P04-02C complete inventory, graph, loader, candidate]
  F --> G[R4 6: R1-02 focused failure evidence]
  G --> H[R4 7: R1-06/R1-07 platform evidence]
  H --> I[R4 8: P04-02D/E hosted matrix and N18 recovery]
  I --> J[R4 9: independent P-04 review]
  J --> K[R4 10: P-06 single-node Runtime Acceptance]
  F --> L[17.3D exact DB readiness and separately authorized migration]
  L --> M[17.3E publication API/UI/eligibility integration]
  M --> N[P-05 implementation acceptance]
  N --> K
  K --> O[17.5 integrated release qualification / Part 17 final review]
```

### Ordered sequence from current documented state

1. Preserve inherited Git/worktree content; establish a fresh read-only baseline immediately before any future authorized operation. In parallel, review the exact Runtime DDL contract proposal without treating it as an R4 position or authorization. Do not use this audit as authorization to mutate.
2. Continue approved **R4 position 1** operator/hosting evidence only within the recorded Part 17-A policy; obtain actual host identities, Trust Set custody and permissions evidence through authorized operator channels.
3. Finish **R1-03 acceptance evidence**; do not mark accepted from local tests alone.
4. Finish **R1-05** only after complete inventory verification exists; direct recovery tests follow complete-candidate verification. Do not promote/switch actual releases early.
5. Preserve **R1-04 local artifact acceptance**. Re-run only on a demonstrated regression/gap; production artifact evidence remains distinct.
6. Complete **P04-02C** using approved BUILD/COMPOSER decisions, resolved verifier decisions and authorized artifact inputs. No bypass of `inventory_policy_unavailable`.
7. Preserve the focused **R1-02** result; add work only for an identified regression.
8. Complete **R1-06/R1-07** bounded checks, then obtain missing Linux evidence in the approved CI/host channel without widening P-07.
9. Execute **P04-02D/E** workflow on hosted CI with actual evidence; implement/test R1-05 recovery if its complete-verifier prerequisite now holds; otherwise document blocker. Do not change CI settings or credentials without their own authorization.
10. Conduct **independent P-04 review** only when all preceding candidate, N01–N18, platform, hosted CI, production Trust Set and host evidence is available. P-04 GO requires explicit acceptance; then and only then may later activation authority be considered separately.
11. In parallel only where dependencies permit, complete 17.3D read-only migration readiness and resolve exact DDL/OD-06 deployment proof. Migration execution and publication integration remain sequential behind readiness, one-time authorization and verified outcomes.
12. Implement approved P-05 policy after exact design bounds and authorization; then P-06 first-release single-node implementation/runtime qualification after P-04/P-05 gates.
13. Complete integrated 17.5 regression, package parity, schema, security, deployment and operations matrix for the exact approved profile; independent owner acceptance closes Part 17 only when every mandatory gate is evidenced.

Parallelizable without weakening gates: exact Runtime DDL proposal review; documentation reconciliation; read-only package identity/evidence inventory; static source review; evidence preparation for deferred VERIFIER-02/04; Linux/CI test design. These do not move an R4 position. Actual candidate generation, database proof/migration, hosted CI changes, production key use, release switching and runtime qualification are sequential/protected.

## 10. Final acceptance matrix

| Acceptance area | Required evidence / method | Pass criteria and failure behavior | Dependencies | Activation/execution |
|---|---|---|---|---|
| Original stages 17.0–17.5 | Stage-specific source trace, updated contract, tests/review from exact source revision | Every applicable requirement in original plan reconciled with P04-01; superseded executable plugin scope excluded; failed criterion blocks close | Current canonical architecture and owner register | Disabled until all gates/authorization |
| 17.1 catalog/package/discovery | Unit/API/UI/browser tests and current installed parity | Valid metadata classified; malformed/duplicate/unavailable fail closed; Core remains available; exact source/installed identity matches | Package baseline, P-04 boundary | No plugin execution |
| Publication governance (17.3A–E) | Approved schema, same-PDO deployment proof, migration audit, API/UI/RBAC/workflow tests | Exact OD-05..09 transitions, append-only decisions, self-approval denied, reasons/idempotency/retention/revocation; audit/state atomic | Exact DDL, 17.3D, backup+restore, grants, P-05 | No activation until P-04/P-05/P-06 |
| P-04 pre-bootstrap/security | Independent source review, HTTP/CLI/pre-autoload negative tests, actual candidate, N01–N18 | Any missing/ambiguous/untrusted identity, signature, artifact, graph, loader, route/cache or recovery evidence fails closed; Core behavior remains safe | R4 1–8, candidate, hosted CI, host | Disabled until explicit GO and separate authority |
| Trust Set/signing/release identity | Protected custody/identity evidence, signature vectors, rotation/revocation, runtime read-only proof, TOCTOU tests | Exact trusted key and release identity bind full candidate; no manifest-selected key path; invalid identity fails before autoload | Part 17-A evidence, R1-03/05, P-06 host | No execution authority conveyed by signature |
| Production build/package/R1-04 | Actual complete package/application artifact inspection and hashes; allowlist/diff; provenance | Required paths present, forbidden/dev/secrets absent, deterministic expected structure; any unexpected file fails | BUILD-01..06, R1-04, approved production graph | No deployment implied |
| P04-02C dependency closure | Independent parser/verifier conformance, manifest/lock/installed graph, platform constraints, per-edge attestation | Complete canonical graph; all constraints/platform requirements satisfied; Runtime→Audit Logs edge present and verified; unknown syntax fails closed | VERIFIER-02/04, production manifest/lock, candidate | No plugin code execution |
| Generated loader | Non-executing static parser tests and exact candidate equivalence | Only contracted syntax accepted; maps equal approved graph/allowlist; no development/test path; unsupported output fails closed | Step 2 graph, approved parser contract, candidate | Never execute candidate loader to inspect it |
| Provenance/reproducibility | Build Profile + source revision + manifest/lock/install mode/platform/artifact digests and independently verified attestation | Every identity binds same immutable candidate; replay/substitution/mismatch rejected; test-key evidence labeled fixture only | BUILD-06, verifier trust decision, signer approval | Production signing separate |
| R1-05 immutability/recovery | Disposable fully verified release fixtures, fail/success recovery, exact pointer/identity and host filesystem evidence | Recover only to a fully verified unambiguous prior release; invalid target rejected; direct successful recovery evidence; pointer integrity maintained | P04-02C complete; R4 position 3; P-06 for host switch | No live switch without separate authorization |
| R1-02/R1-06/R1-07 | Focused test/lint, canonical vectors, independent signature interoperability, Windows and Linux filesystem evidence | All failure modes deterministic/generic; no maintenance/autoload reached; platform claims limited to actual runs | Relevant verifier and CI matrix | No execution |
| P04-02D/E hosted CI | Actual GitHub Actions run on approved workflow matrix; logs/JUnit/artifact hashes | Required jobs pass; skips explicit and acceptable; failures block; local YAML parse is not hosted evidence | Workflow commit/revision must already be available through approved process; CI trust decision | No secrets/settings change without authority |
| P-05 audit/lifecycle | Approved event/actor contract, source/tests, transaction/failure integration and access/retention review | Exact catalog/metadata/actor and atomicity rules; failure blocks state mutation; no secret/raw trace disclosure | P-05 D1–D5, schema and P-04 | No lifecycle write before gate |
| Migration readiness | Exact DDL/target/schema/grants, verified backup and restore rehearsal, quiescence/operator/window/recovery, P-07 exact target | All preflight identities and recovery evidence pass; ambiguous/partial DDL stops and repairs forward under explicit plan | 17.3D; OD-06/09; separate one-time authorization | Migration is not plugin activation |
| P-06 runtime/host | Named approved single-node profile; host, PHP-FPM, worker/queue/scheduler, readiness, OPcache, recovery and audit evidence | All node/process readiness and recovery barriers pass; ambiguity fails closed; no multi-node claim | P-04 GO, P-05 accepted, P-07 exact boundary | Separate activation and deployment authorization required |
| P-07 | Preserve exact Run #5 workflow/probe report | Oracle MySQL Community Server 8.4.13; Laravel 12.x; PHP 8.3.37/8.4.28/8.5.12; 24/24 only; no extrapolation | Existing accepted run identity | No broader support implied |
| Final Part 17 / integrated 17.5 | Independent matrix review, all source/test/CI/host/DB/package evidence, exact profile and owner signoff | No mandatory BLOCKED, DEFERRED, failed, missing or unverified criterion; all claims scoped; explicit final acceptance | All applicable prior rows | Remain disabled unless a later explicit authorization changes state |

## 11. Current decisions, questions, and authorization boundaries

### Questions to resolve together

1. Final OD-P04-VERIFIER-02 parser disposition after immutable source/provenance/license/conformance review of the 3.6.0 Review Candidate.
2. Final OD-P04-VERIFIER-04 CI runner/attestation signer/independent verifier identity, trust anchor, custody, hosted provenance and rotation policy.
3. No new Runtime DDL policy decision is outstanding. Review/accept the exact DDL proposal and establish engine-specific evidence before persistence implementation. P-05/P-06 D1–D8 are already approved and are not reopened.

No decision is requested on known source facts. External host, Linux, actual CI run, backup/restore, same-schema/PDO, production signer/Trust Set, and DB/migration evidence must be produced by authorized technical channels; an owner “approval” cannot substitute for these proofs.

### Protected boundaries

No Composer execution/acquisition, Vendor synchronization, root Composer changes, database/migration operation, production artifact/signature, Trust Set/key/permission change, hosting/deployment/release switch/recovery, CI permission/secret change, Git staging/history operation, or plugin activation/execution is authorized by this audit. Existing worktree changes are inherited user content and must not be normalized or cleaned. Each protected operation requires the specific existing or future authorization, exact scope, preflight, evidence and stop conditions described in the authoritative records.

## 12. Git state and validation record

Read-only Git inspection captured branch `main` tracking `origin/main`; porcelain status: **466 total entries: 0 staged, 82 tracked unstaged, 384 untracked**. Individual ignored files returned by `git ls-files --others --ignored --exclude-standard`: **32,267** (ignored inventory, not included in porcelain total). The short status was inspected and contains broad inherited changes across application/packages/configuration plus many untracked Part 17 docs, package source, workflows and fixtures. No attempt was made to attribute or normalize those changes. This agrees with the baseline recorded before this audit.

No tests, lint, builds, Composer commands, CI workflows, DB/migration commands, package acquisition/synchronization, production signing, deployment, or plugin execution were run. Documentation checks are limited to source cross-reference and Git status inspection. After writing, Git status is to be recaptured and compared; only the three requested documentation paths may differ due to this task.

## 13. Completion decision

**Part 17 is not complete and must remain open.** The critical blockers are complete production candidate/inventory/Composer closure and loader proof; direct R1-05 recovery evidence; hosted CI and N18; independent P-04 review; publication database readiness/integration; P-05 implementation acceptance; P-06 host Runtime Acceptance; current package parity and regression evidence; and final integrated review. P-04 remains **NO-GO**, P-05/P-06 remain unaccepted despite approved policy, P-07 is bounded to Run #5, and plugin activation/execution remain disabled.

The next action is to continue from the existing approved R4 position and evidence map, not restart the audit: resolve OD-P04-VERIFIER-02/04 only through their authorized evidence/decision process; then complete P04-02C production candidate verification without bypassing the fail-closed inventory result. Preserve all sequence gates and require separate authorizations before protected operations.
