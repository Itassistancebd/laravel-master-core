# Phase 17 — Consolidated Architecture Specification

**Project:** Laravel Master Core
**Document status:** Proposed consolidated specification; not implementation authorization
**Decision authority:** `phase17-consolidated-owner-decision-register.md`
**Roadmap:** `phase17-consolidated-implementation-roadmap.md`
**Acceptance evidence:** `phase17-consolidated-acceptance-matrix.md`

**P04-01 decision update:** The Project Owner approved Option A — Metadata-only Plugin Architecture. Any proposal in this specification that allows third-party plugin PHP in the Host process or Host Composer autoload graph is superseded wherever it conflicts with that decision. This approval does not authorize implementation; P-04 remains NO-GO.

**Runtime DDL policy update — 2026-11-30:** The owner approved Runtime DDL schema-policy principles only. The exact schema, columns, constraints and engine-specific transaction model remain proposed for review in [phase17-runtime-ddl-contract-proposal.md](phase17-runtime-ddl-contract-proposal.md); no schema, migration, database access or implementation is authorized by the policy decision.

## 1. Purpose and boundary

This document consolidates the target architecture for a host-controlled Laravel plugin runtime. It distinguishes existing, verified package/bootstrap behavior from proposals, owner-approved policies, pending decisions, and untested claims. Nothing here authorizes production code, database schema, migrations, configuration, or deployment changes. The current P-04 readiness decision is **NO-GO** for production implementation until the blockers and approval gates in the companion documents are resolved.

The existing application and Core modules remain available independently of third-party plugins. Plugin discovery is metadata-only. A plugin is never activated merely because Composer installed it. Plugin providers must not enter Laravel's ordinary provider list.

## 2. Authority and decision status

Authority is ordered as follows:

1. `phase17-consolidated-owner-decision-register.md` is the current authoritative source for consolidated owner decision status.
2. `phase17-owner-approval-matrix.md` is preserved as the historical approval record and supporting provenance.
3. `phase17-consolidated-acceptance-matrix.md` records evidence and acceptance status; it does not independently grant owner approval.

Under the current decision register (including the later P04-01 owner decision):

- Approved: DA-01, DB-01, HS-01, DB-02, P-01, P-02, and P-03.
- Approved architecture: P04-01 Option A metadata-only plugin boundary. P-04 implementation and security acceptance remain blocked. P-05 and P-06 decisions are approved as recorded in their sections; runtime implementation/acceptance remains pending. P-07 acceptance remains limited to its recorded evidence.
- Schema, table definitions, implementation sequence, and test targets in this document are proposals unless explicitly identified as approved policy.

See [the decision register](phase17-consolidated-owner-decision-register.md) for complete wording and operational details that remain unresolved.

## 3. Existing verified foundation

The inspected Phase 16 proposal, Phase 17 lifecycle plan, Stage 17.0 contracts, Stage 17.1 package foundation, Stage 17.2 host integration, P-04 prototypes, and final readiness report establish the following:

1. Composer discovery selects installed packages whose type is exactly `master-core-plugin`; it validates package manifests as data and does not instantiate providers.
2. Manifest validation checks plugin/package/provider identity and excludes plugin Laravel auto-discovery metadata. Duplicate immutable plugin IDs are rejected by the registry.
3. Plugin descriptors default to inactive. Dependency resolution is deterministic and dependency-first.
4. The plugin provider contract has `register()` and `boot()` callbacks. The current context does not provide a production-safe route or contribution registrar.
5. Stage 17.2 is complete and remains unchanged: `PluginProviderMetadataGuard::validateAndRefresh(...)` runs in `bootstrap/app.php` after Application creation and protects Laravel's provider metadata. It does not read activation state or execute plugin callbacks.
6. Current runtime bindings do not implement activation persistence, a trusted activation snapshot repository, a production active-provider adapter, a production route guard, a lease/fencing implementation, or an artifact publication/readiness protocol.
7. P-04 prototype evidence is bounded. It includes fake activation adapters, selected real Laravel lifecycle/cache fixtures, and a SQLite snapshot harness. It does not establish a production security boundary, MySQL concurrency, real multi-node consistency, or production cache promotion.

The current final readiness report records a known untagged stale-route execution risk, arbitrary same-process PHP effects that cannot be rolled back, unverified MySQL/multi-node/cache-promotion behavior, and one root PHP Audit Logs regression failure (expected 14, got 15). The failure is a separate regression blocker and is not evidence of a Plugin Runtime defect.

## 4. Target lifecycle and trust boundaries

```mermaid
flowchart LR
  C[Composer installed packages] --> D[Metadata-only discovery]
  D --> V[Manifest and compatibility validation]
  V --> R[Core-owned registry and dependency resolution]
  R --> S[Consistent Central MySQL activation snapshot]
  S --> G[Safe mode, identity, generation, dependency and cache gates]
  G --> B[Controlled contributions / active provider adapter]
  B --> A[Published per-node route/config artifact pointer]
  A --> H[HTTP and Console dispatch guards]
  G -->|unknown, unavailable, stale, invalid| F[Fail closed for third-party plugins]
  F --> K[Core routes and Core providers remain available]
```

This is a target, not a claim that the runtime currently implements the flow. Discovery must remain separate from execution. Only explicit host-owned activation may select a validated plugin. Every executable plugin contribution must be attributable to immutable plugin identity and an accepted generation. Untagged or unverifiable plugin routes must not be callable, including routes from stale cache artifacts.

### 4.1 Activation authority

**Approved policy:** the database is the authoritative desired activation-state source; state is `active` or `inactive`, keyed by immutable plugin ID and bound to the expected Composer package identity. Newly discovered plugins default inactive. A global monotonically increasing generation identifies activation changes. Missing/unavailable state means all third-party plugins remain inactive. `MASTER_CORE_PLUGIN_SAFE_MODE=1` suppresses third-party provider execution.

**Proposed realization:** the shared Central MySQL database stores activation rows and one global generation. All application nodes use that authority. A request/bootstrap reads one transactionally consistent generation-plus-rows snapshot, validates every row against the current discovered manifest/package identity, then uses only that snapshot. If a generation change is observed before callbacks or dispatch, the runtime aborts further plugin callbacks and fails closed for plugin routes. Exact schema and snapshot isolation strategy remain proposed and require acceptance on supported engines.

### 4.2 Proposed persistence schema — not approved DDL

The following is a concrete logical schema proposal to make review actionable. **Every table, column, type, key, index, constraint and migration remains PROPOSED and requires explicit approval.** Type notation targets MySQL 8+ and must be mapped/verified per test engine. Use InnoDB, UTC `DATETIME(6)`, `BIGINT UNSIGNED` for monotonic counters, bounded ASCII identifiers with byte-exact/case-sensitive comparison, and application validation in addition to constraints. Do not create these tables in this task.

#### Relationship to the earlier three-table proposal

The [activation-state decision record](phase17-activation-state-decision-record.md) proposed three tables: `master_core_plugins`, `master_core_plugin_runtime`, and `master_core_plugin_node_caches`. This consolidated schema **extends and refines** that proposal; it does not silently supersede it or make a schema decision. It preserves those three conceptual responsibilities while normalizing them: the earlier `master_core_plugins` row combined identity and desired state, whereas this proposal assigns identity/manifest binding to `master_core_plugins` and moves desired state to a proposed `master_core_plugin_activations` table. The earlier runtime singleton combined generation and lease fields; this proposal separates the same responsibilities into `master_core_plugin_runtime` (generation) and `master_core_plugin_deployment_lease` (coordination). The earlier node cache ledger remains `master_core_plugin_node_caches` with added proposed release/artifact references. The operations, releases and artifact-set tables are additional proposals; contributions and handlers are conditional proposals.

Until a separately approved schema decision is recorded, the earlier three-table proposal remains a valid historical alternative and neither shape is implementation-authoritative. The proposed normalized mapping is presented for owner review only.

| Table | Proposed columns and types | Keys, constraints and indexes |
|---|---|---|
| `master_core_plugins` | `plugin_id VARCHAR(128) NOT NULL`; `composer_package VARCHAR(191) NOT NULL`; `package_version VARCHAR(100) NULL`; `manifest_sha256 CHAR(64) NULL`; `compatibility_status VARCHAR(24) NOT NULL`; `validation_code VARCHAR(64) NULL`; `created_at DATETIME(6) NOT NULL`; `updated_at DATETIME(6) NOT NULL`. | PK (`plugin_id`); UNIQUE (`composer_package`); CHECK compatibility status from a closed allowlist (proposed `compatible`, `incompatible`, `invalid`, `missing`); indexes on status and package version only if query plans require them. Plugin IDs/package names are canonical lowercase ASCII and compared byte-exactly. |
| `master_core_plugin_runtime` | `singleton_id TINYINT UNSIGNED NOT NULL`; `generation BIGINT UNSIGNED NOT NULL`; `schema_version SMALLINT UNSIGNED NOT NULL`; `updated_at DATETIME(6) NOT NULL`. | PK (`singleton_id`); CHECK singleton_id=1; CHECK generation >= 0. Exactly one row initialized to generation 0 by an explicitly run approved migration. |
| `master_core_plugin_activations` | `plugin_id VARCHAR(128) NOT NULL`; `composer_package VARCHAR(191) NOT NULL`; `state VARCHAR(8) NOT NULL`; `generation BIGINT UNSIGNED NOT NULL`; `operation_id CHAR(36) NOT NULL`; `changed_by_id BIGINT UNSIGNED NULL`; `created_at DATETIME(6) NOT NULL`; `updated_at DATETIME(6) NOT NULL`. | PK (`plugin_id`); FK (`plugin_id`) → registry; FK (`operation_id`) → lifecycle operation only if the optional operation table is approved; CHECK state in (`active`,`inactive`); index (`state`,`generation`); index (`composer_package`). Store expected package identity alongside the state so a renamed/rebound package cannot inherit activation. No FK to users is proposed unless the host's user-key contract is verified. |
| `master_core_plugin_operations` | `operation_id CHAR(36) NOT NULL`; `operation_type VARCHAR(16) NOT NULL`; `plugin_id VARCHAR(128) NOT NULL`; `composer_package VARCHAR(191) NOT NULL`; `from_state VARCHAR(8) NULL`; `to_state VARCHAR(8) NOT NULL`; `generation BIGINT UNSIGNED NOT NULL`; `fencing_token BIGINT UNSIGNED NOT NULL`; `actor_type VARCHAR(16) NOT NULL`; `actor_id VARCHAR(191) NULL`; `result VARCHAR(16) NOT NULL`; `reason_code VARCHAR(64) NULL`; `created_at DATETIME(6) NOT NULL`. | PK (`operation_id`); indexes (`plugin_id`,`created_at`), (`generation`), and (`result`,`created_at`); closed CHECK values. Candidate audit/reconciliation data; exact actor/audit semantics remain pending P-05. Do not store exception text or credentials. |
| `master_core_plugin_deployment_lease` | `lease_id TINYINT UNSIGNED NOT NULL`; `owner_id VARCHAR(191) NULL`; `operation_id CHAR(36) NULL`; `expires_at DATETIME(6) NULL`; `fencing_token BIGINT UNSIGNED NOT NULL`; `updated_at DATETIME(6) NOT NULL`. | PK (`lease_id`); CHECK lease_id=1; UNIQUE (`operation_id`) if non-null semantics are verified; index (`expires_at`). Lease transitions lock the singleton row and use Central MySQL server time. Acquisition/recovery, not expiry alone, increments fence. |
| `master_core_plugin_releases` | `release_id VARCHAR(191) NOT NULL`; `generation BIGINT UNSIGNED NOT NULL`; `operation_id CHAR(36) NOT NULL`; `fencing_token BIGINT UNSIGNED NOT NULL`; `manifest_set_sha256 CHAR(64) NOT NULL`; `state VARCHAR(16) NOT NULL`; `created_at DATETIME(6) NOT NULL`; `verified_at DATETIME(6) NULL`. | PK (`release_id`); index (`generation`,`state`); unique (`operation_id`,`fencing_token`) subject to exact release semantics. Immutable after verification; state values closed and validated. |
| `master_core_plugin_artifact_sets` | `artifact_set_id CHAR(36) NOT NULL`; `release_id VARCHAR(191) NOT NULL`; `generation BIGINT UNSIGNED NOT NULL`; `operation_id CHAR(36) NOT NULL`; `fencing_token BIGINT UNSIGNED NOT NULL`; `route_artifact_ref VARCHAR(512) NOT NULL`; `route_sha256 CHAR(64) NOT NULL`; `config_artifact_ref VARCHAR(512) NOT NULL`; `config_sha256 CHAR(64) NOT NULL`; `set_sha256 CHAR(64) NOT NULL`; `state VARCHAR(16) NOT NULL`; `created_at DATETIME(6) NOT NULL`; `verified_at DATETIME(6) NULL`. | PK (`artifact_set_id`); FK (`release_id`) → releases; unique (`operation_id`,`fencing_token`,`generation`); indexes (`generation`,`state`) and (`release_id`). Artifacts immutable; references point to local immutable files, never arbitrary paths from plugin input. |
| `master_core_plugin_node_caches` | `node_id VARCHAR(191) NOT NULL`; `release_id VARCHAR(191) NULL`; `generation BIGINT UNSIGNED NOT NULL`; `artifact_set_id CHAR(36) NULL`; `readiness_status VARCHAR(16) NOT NULL`; `observed_fencing_token BIGINT UNSIGNED NULL`; `cache_digest CHAR(64) NULL`; `last_error_code VARCHAR(64) NULL`; `verified_at DATETIME(6) NULL`; `updated_at DATETIME(6) NOT NULL`. | PK (`node_id`); FK (`release_id`) → releases and FK (`artifact_set_id`) → artifact sets where supported; index (`readiness_status`,`generation`), (`release_id`,`generation`). Node identity is an operator/orchestrator contract and remains subject to P-06. |
| `master_core_plugin_contributions` (conditional) | `plugin_id VARCHAR(128) NOT NULL`; `contribution_id VARCHAR(191) NOT NULL`; `kind VARCHAR(24) NOT NULL`; `schema_version SMALLINT UNSIGNED NOT NULL`; `canonical_payload JSON NOT NULL`; `payload_sha256 CHAR(64) NOT NULL`; `generation BIGINT UNSIGNED NOT NULL`; `validation_status VARCHAR(16) NOT NULL`; `created_at DATETIME(6) NOT NULL`. | PK (`plugin_id`,`contribution_id`); FK (`plugin_id`) → registry; indexes (`kind`,`generation`), (`validation_status`,`generation`); payload schema is closed and versioned. Include only if approved P-04 design needs persistence; payload never contains executable PHP/class authority. |
| `master_core_plugin_handlers` (conditional) | Core-owned handler catalog only: `handler_id VARCHAR(128) NOT NULL`; `kind VARCHAR(24) NOT NULL`; `contract_version SMALLINT UNSIGNED NOT NULL`; `enabled TINYINT(1) NOT NULL`; `created_at DATETIME(6) NOT NULL`; `updated_at DATETIME(6) NOT NULL`. | PK (`handler_id`); unique (`kind`,`handler_id`,`contract_version`); closed catalog managed by Core code, not plugin-controlled DB rows. Include only if the approved declarative design requires it. |

The existing closed audit catalog remains the audit persistence mechanism; proposed lifecycle events would use its existing audit table only after P-05 approval. The operation table above is optional reconciliation metadata, not a substitute for audit history. Avoid foreign keys to app users until actual user key type and deletion semantics are verified. Indexes are candidates, not a performance claim; confirm with query plans on isolated target engines.

Fresh installation creates only the singleton runtime row at generation 0 and no activation rows; it does not activate discovered packages. Missing table, missing singleton, invalid constraint/value, package mismatch, removed package, or DB outage yields no active third-party plugins. Activation writes a state row only through the approved transactional lifecycle path. FKs, JSON behavior, CHECK enforcement, collations, `DATETIME(6)`, lock semantics, and DDL rollback differ by engine and must be verified before declaring support. Production target is MySQL 8+; SQLite is an isolated test engine, and MariaDB support must not be claimed without explicit P-07 evidence.

### 4.3 Generation and snapshot proposal

Use one **global** monotonically increasing generation because activation/deactivation and dependency eligibility are system-wide revisions and a node cache must identify one coherent set of plugin decisions. A successful state-changing operation updates its activation row(s), operation/audit record where approved, and generation in one transaction. No-op changes do not increment. Concurrent operations serialize against the singleton runtime row and receive strictly increasing values. Overflow, malformed or negative generation fails closed; never wrap or silently cast.

The runtime must read the generation and all activation records from one consistent database snapshot. A default transaction is insufficient without engine-specific verification. The implementation proposal is: verify supported isolation/locking semantics for MySQL 8+ and SQLite test harnesses, use an explicit read transaction/snapshot strategy, and reject a snapshot if validation or pre-execution generation recheck detects revision drift. MariaDB is not an approved production target; any use must be explicitly included in P-07 evidence. No database support claim is made by this specification.

## 5. Lifecycle mutation, lease and failure policy

Activation/deactivation is a host-authorized control-plane operation. It validates discovered immutable identity, package binding, compatibility, dependency closure and contribution contract before changing desired state. It does not install Composer packages or run migrations. State change and global generation commit atomically; audit success atomicity depends on the existing audit logger using the same connection and remains subject to P-05 contract approval.

**Approved lease policy:** Central MySQL row-based lease architecture; 120-second duration; renewal every 30 seconds; Central MySQL server time; renewals verify owner and fencing token; expired owners cannot renew; a new owner gets a strictly higher fencing token; bounded exponential backoff with jitter; loss of ownership means the operation stops acting as owner. P-02/P-03 do not authorize schema, code, deployment or production changes.

Lease expiry only makes a lease eligible for transactional acquisition; it does not authorize blind takeover. The reviewed activation decision record requires explicit operator verification before recovering an expired-but-still-owned lease: confirm the previous process is stopped and no deployment/cache build/promotion remains in flight. Recovery increments the fence. Every acquire, renew, release and recovery validates owner, operation ID and token. A fencing token must be revalidated at every side-effect boundary, especially artifact pointer commit.

If Central MySQL is missing/unavailable, activation state cannot be read, an identity mismatches, a dependency is invalid, safe mode is enabled, generation is stale, a provider fails, or the artifact set is incomplete, third-party provider execution and routes remain unavailable. Core providers, Core routes and normal application availability continue where possible. Never infer active state from package presence. Error responses/logs must not expose credentials, secrets, raw environment values, arbitrary exception traces, or sensitive settings.

Provider exceptions can be isolated per plugin, but arbitrary PHP side effects cannot be rolled back or sandboxed. Production architecture must therefore prefer declarative, Core-owned contributions and controlled handlers. Any remaining provider callbacks are trusted in-process code and require explicit P-04 approval, guarded execution and operational recovery; no arbitrary rollback guarantee is made.

## 6. Route, cache and artifact publication proposal

Every plugin route must be tied to trusted plugin identity and generation through a Core-owned mechanism, and dispatch must validate that identity against the current trusted activation decision. Existing prototypes demonstrated bypasses through untagged/stale routes; the production boundary is **not proven**. Core routes stay separate and available.

Proposed publication uses immutable route/config artifacts associated with one release, generation, operation ID, fencing token and digest. Build/verify both artifacts before visibility. Do not sequentially replace live route and config cache files. A short transaction validates the current lease owner, operation ID, fencing token, generation and artifact digests, then commits one authoritative artifact-set pointer/readiness tuple. Runtime only accepts a complete pair matching that pointer and verifies both files before plugin routes become available. If Laravel cache loading cannot safely resolve that pointer before either artifact is consumed, keep plugin routes disabled. P-04 explicitly remains pending, and this proposal does not assert atomicity or filesystem guarantees.

### 6.1 P-04 production blockers retained

The current readiness decision remains **NO-GO**. Specifically, the evidence records an untagged stale route bypass; there is no production activation repository, production route guard, production active-provider adapter, or production artifact publication/readiness protocol. MySQL concurrency and genuine multi-node behavior have not been verified. Arbitrary in-process PHP execution has no sandbox or rollback guarantee. Queue contributions remain unsupported and must not be treated as part of a supported plugin contract. No route or provider execution is authorized by this document.

Crash before pointer commit leaves the prior committed set or plugin routes unavailable. Crash after commit requires re-reading the committed tuple and validating both immutable artifacts. Missing, mixed, partial or hash-mismatched pairs are not ready. Fencing must serialize pointer promotion against lease recovery/new owners; a stale process must not promote after losing ownership. Multi-node publication additionally requires each node to independently report readiness for the same release and generation. Required-node inventory/orchestration remains pending P-06.

## 7. Hosting and deployment profiles

Both shared hosting/cPanel and VPS/dedicated server are targets under HS-01; supporting both is an objective, not a tested claim.

| Concern | Shared hosting/cPanel profile | VPS/dedicated profile |
|---|---|---|
| Topology | Usually constrained by provider process, filesystem, scheduler, and worker controls; support only when host capabilities satisfy the required single-node protocol. Do not imply multi-node orchestration is available. | Can host single or multiple nodes, but orchestration, shared Central MySQL access, worker drain/restart and all-node readiness still need explicit operations and tests. |
| Cache | Local cache/release identity still required. Verify supported cache loading and safe atomic pointer visibility on actual host filesystem. | Per-node local immutable release/cache; publication must be fenced and independently verified on every node. |
| Recovery | Operator procedures must fit available cPanel access; if safe-mode/cache recovery cannot be guaranteed, leave plugins disabled. | Controlled CLI/service and deployment barrier can be designed, but not yet implemented or tested. |
| Guarantees | No claim of arbitrary PHP sandboxing, reliable long-running workers, or multi-node coordination without evidence from the specific provider. | No claim of HA, failover, replication, distributed cache consistency, or all-node readiness without acceptance evidence. |

First release uses one authoritative Primary MySQL with backup capability. Replica provisioning, replication operation and automatic failover are not authorized for first release. Backup cadence, retention, RPO/RTO, restore drills, and failover procedures remain unresolved under P-01.

## 8. Security, permissions and audit

- Existing authorization remains server-enforced. UI visibility is not authorization.
- Only a separately authorized lifecycle control path may mutate plugin desired state. Anonymous and unauthorized actors are denied; no permission grant is implied by this document.
- Discovery is allowlisted by Composer package type and validated identity. Arbitrary Composer packages are not plugins.
- Plugin packages stay out of Laravel's normal provider list (Stage 17.2 remains intact).
- Inactive, invalid, incompatible, missing, identity-mismatched, dependency-blocked, stale-generation or untrusted plugins do not execute.
- Safe mode disables third-party execution without disabling Core.
- Audit must use a closed event catalog and allowlisted metadata. P-05 must resolve event names and CLI actor attribution before mutation tooling. Never record secrets, raw payloads, arbitrary manifest data or exception traces.
- This is not an OS/process sandbox. Trusted PHP can perform external or process-wide side effects.

## 9. Explicit non-goals and claims not established

This specification does not implement or authorize plugin install/uninstall, enable/disable API/UI, migrations, provider execution, route registration, cache generation, cache publication, deployment automation, DB failover, replication, queue integration, arbitrary plugin sandboxing, or host configuration changes. It does not establish multi-node, MySQL concurrency, filesystem atomicity, cPanel, VPS, or production support. Such claims require approved contracts and passing evidence listed in the acceptance matrix.

## 10. Sources and companion documents

- [Phase 16 architecture proposal](phase16-plugin-architecture-proposal.md)
- [Phase 17 lifecycle implementation plan](phase17-plugin-lifecycle-implementation-plan.md)
- [Activation-state decision record](phase17-activation-state-decision-record.md)
- [Owner approval matrix](phase17-owner-approval-matrix.md)
- [P-04 final readiness report](phase17-p04-final-readiness-report.md)
- [Consolidated owner decision register](phase17-consolidated-owner-decision-register.md)
- [Consolidated implementation roadmap](phase17-consolidated-implementation-roadmap.md)
- [Consolidated acceptance matrix](phase17-consolidated-acceptance-matrix.md)

## 11. Part 17.0 contract freeze — 2026-12-02

This section records the owner-approved C1–C4 contract closure. It freezes documentation-level policy and the current source contract; it does not claim downstream database, release, cache-publication, hosting or P-04 acceptance. The authoritative approval record is [Owner Decision Register §23](phase17-consolidated-owner-decision-register.md#23-part-170-contract-freeze-decisions), and the current evidence and limitations are in the [Part 17.0 final acceptance report](../reports/phase17-0-contract-freeze-final-acceptance-report.md).

### 11.1 Support matrix (declared compatibility versus qualification)

| Dimension | Declared requirement / observed value | Qualification evidence | Claim boundary |
|---|---|---|---|
| Package PHP requirement | Root, Plugin Runtime and Roles & Permissions Composer metadata declare PHP `^8.2`. | P-07 Run #5 records PHP 8.3.37, 8.4.28 and 8.5.12 with Oracle MySQL Community Server 8.4.13 and Laravel 12.x; 24/24 probes passed. | This is the accepted P-07 matrix only; not every PHP patch, Core feature or hosting profile. |
| Package Laravel requirement | Root, Plugin Runtime and Roles & Permissions metadata declare `laravel/framework` `^12.0`. | P-07 evidence is limited to its recorded Laravel 12.x matrix. Local focused tests were run on PHP 8.4.27 / Laravel Framework 12.71.0. | Composer compatibility and local focused tests do not qualify all Laravel 12.x versions. Laravel 13 is unverified and unsupported by the declared constraint. |
| Local CLI | XAMPP2 PHP 8.4.27; retained project report records Laravel Framework 12.71.0. | Focused, database-free test selections only. | Local bounded evidence; no general runtime or production support claim. |
| CI workflow declarations | P-04 security workflow specifies PHP 8.4.27 on Ubuntu/Windows; MySQL integration workflow specifies PHP 8.4 and MySQL 8.4.13; P-07 workflow declares its exact matrix. | Workflow files describe jobs, not by themselves successful workflow runs. | Do not count a workflow declaration as a passed qualification result. P-07 Run #5 is the accepted evidence source. |
| Database and host | Production target policy is Oracle MySQL 8+; local MariaDB is not interchangeable. | Exact accepted engine evidence is Oracle MySQL Community Server 8.4.13 in P-07 Run #5. | Other engine versions, MariaDB, cPanel/VPS, OPcache, workers and deployment topologies are unverified unless separately qualified. |

No Composer constraint or lockfile was changed for this support matrix. `composer.lock` records Laravel Framework `v12.71.0`; this is a locked project value, not an independent support declaration.

### 11.2 Compatibility axes

Runtime API version `1.0.0` is the plugin compatibility axis. Manifest `schema_version` is independently fixed at integer `1`. Required manifest `core_api` is parsed by `VersionConstraint` and tested against `PluginApiVersion::VERSION`; malformed constraints fail validation and valid constraints that do not match are incompatible. PHP and Laravel remain package/runtime requirements, not manifest gates. Product `MASTER_CORE_VERSION` is not used as a plugin minimum/maximum compatibility gate. Unknown or unsupported API constraints cannot make a package eligible.

### 11.3 Exact bounded version grammar

The current parser is dependency-free and is not full Composer semantics.

- Version values use canonical `MAJOR.MINOR.PATCH` with no leading zero in a numeric core component except `0`; optional SemVer prerelease identifiers and build identifiers are accepted by the source grammar. Numeric prerelease identifiers follow SemVer's no-leading-zero rule. Build identifiers do not affect precedence.
- A constraint is trimmed, must be non-empty and at most 128 bytes, and consists of one or more `||` branches. Within a branch, terms are conjunctive and may be separated by commas (optional surrounding whitespace) or whitespace. Empty branches, leading/trailing/repeated comma terms and malformed terms are rejected.
- Supported term operators are `=`, `>`, `>=`, `<`, `<=`, `^`, and `~`. An omitted operator means equality. Operators must be adjacent to their version term; `!=`, hyphen ranges, parentheses, aliases and arbitrary Composer syntax are unsupported.
- Numeric partial terms (`1`, `1.2`) are zero-padded and compared as exact `1.0.0` and `1.2.0`. Terminal wildcard terms `*`, `x`, `X` are supported alone or after numeric prefixes (`1.*`, `1.x`, `1.2.X`); non-terminal/repeated wildcards are rejected. Prefix wildcards mean the inclusive lower bound and exclusive next-prefix upper bound. A bare wildcard is implemented as `>=0.0.0`.
- `^` uses an inclusive lower bound and the next compatible upper bound: next major for major > 0, next minor for `0.minor` where minor > 0, otherwise next patch. `~` uses an inclusive lower bound and an exclusive upper bound based on supplied precision: one/two numeric components advance the major; three components advance the minor.
- Relational comparators are inclusive/exclusive exactly as spelled. Comma/space conjunction combines them; `||` is disjunction. Prerelease candidates are ordered directly by SemVer comparator without Composer's stability/prerelease selection rules. Build metadata is ignored for precedence and exact comparison.
- Invalid candidate versions, empty/malformed ranges and unsupported operators/syntax return no match; no fallback interpretation is attempted.

These semantics are frozen by OD-P17-0-CONSTRAINT-01. Any new syntax or Composer stability semantics require a separate decision.

### 11.4 API, validation and error policy

API path version `v1`, manifest schema `1` and Runtime API `1.0.0` are separate. Success projections remain endpoint-specific. Stable Plugin Runtime API error identifiers currently defined in source include `plugin_query_invalid`, `plugin_catalog_unavailable`, `plugin_installation_inventory_unavailable`, `plugin_not_found`, `plugin_configuration_unavailable`, `plugin_configuration_request_invalid`, `plugin_configuration_invalid`, `plugin_configuration_audit_unavailable`, `plugin_install_request_invalid`, `plugin_version_not_found`, `plugin_audit_unavailable`, `plugin_installation_blocked`, `plugin_installation_unavailable`, `plugin_installation_recovery_required`, `plugin_installation_trust_pending`, `plugin_installation_validation_failed`, `plugin_installation_failed`, `plugin_publication_not_found`, `plugin_publication_package_unavailable`, `plugin_publication_conflict`, `plugin_publication_unavailable`, `plugin_audit_timeline_unavailable`, and `runtime_audit_unavailable`. Manifest/package validation reason identifiers are the closed source catalog returned by `ManifestErrorCode::all()`: `manifest_json_invalid`, `manifest_missing`, `manifest_too_large`, `manifest_schema_unsupported`, `manifest_unknown_field`, `manifest_field_invalid`, `plugin_id_invalid`, `package_type_invalid`, `package_name_invalid`, `package_identity_mismatch`, `provider_invalid`, `provider_autodiscovery_forbidden`, `version_invalid`, `constraint_invalid`, `api_incompatible`, `permission_invalid`, `permission_namespace_mismatch`, `dependency_invalid`, `dependency_missing`, `dependency_incompatible`, `resource_path_invalid`, `resource_path_missing`, `package_metadata_invalid`, `package_path_invalid`, `package_executable_metadata_forbidden`, `package_content_limit_exceeded`, `json_duplicate_key`, `configuration_invalid`, `duplicate_plugin_id`, `duplicate_composer_package`, `dependency_cycle`, `dependency_not_eligible`, and `contribution_invalid`.

Runtime Audit query errors and publication request validation use Laravel's standard JSON validation response (`422`, `message` and `errors`), including the generic `request` error for unsupported keys. Framework authentication/authorization failures remain framework responses (`401`/`403`); no custom error code or global envelope is claimed for them. Not-found and conflict responses retain their endpoint-specific status and identifiers.

Security-sensitive request boundaries reject unknown fields: catalog filters allow only `search`, `status`, `page`, `per_page`; publication-list filters allow only `status`, `plugin_id`, `page`, `per_page`; Runtime Audit and Plugin Audit Timeline filters allow only `from`, `to`, `event_name`, `outcome`, `per_page`, `page`; installation allows only `version`; configuration update allows only top-level `data` and its schema-validated nested keys; publication submission/transition requests allow only the endpoint's documented fields. Path-only GETs accept no query filters. Unknown key names/values are not reflected into the custom public error body. Strict manifest and configuration schemas reject undeclared keys.

Public error codes are stable identifiers for their current versioned endpoints; implementation exceptions, SQL details, credentials, stack traces and filesystem paths remain internal. Runtime Audit API projection excludes raw metadata and actor identity as required by OD-P17-2-RUNTIME-AUDIT-READ-01. Publication review projections expose the bounded submitter/decision actor references currently defined by that separate publication API; no register decision prohibiting those fields was found. No raw package files or full request payloads are returned. Future breaking response changes require an explicit versioned contract; deprecation must be explicit, documented and version-aware. No unified response envelope or unversioned response change is authorized.

### 11.5 Downstream dependency boundary

Part 17.2 remains separately responsible for physical Runtime DDL, same-schema/exact-PDO atomicity, generated uniqueness, concurrency/fencing, recovery and migration acceptance. Part 17.3 remains separately responsible for the trusted cache evidence provider, Bootstrap Readiness integration, immutable cache-pair publication and its Safe Mode tests. These are architectural dependencies, not Part 17.0 execution requirements. The current bootstrap still lacks a trusted cache evidence provider and remains fail-closed with `cache_ready=false` and `execution_enabled=false`. Part 17.2 remains paused; neither downstream stage was implemented or accepted here.

### 11.6 Final Part 17.0 source contract sign-off — 2026-12-02

The source matrix in `project-management/reports/Part-17-0-Provider-Consumer-Contract-Signoff.md` traces the current 17.0–17.5 producer and consumer interfaces. No implemented Part 17.0 source contract mismatch was found. The seven approved C4 stateful-session HTTP cases passed in the recorded isolated run (1 test, 208 assertions); PHPUnit did not verify CSRF rejection. **Part 17.0 PASS is bounded to contract freeze and architecture finalization.** The Part 17.2 physical database and Part 17.3 trusted cache/publication gates remain separate, Part 17.2 remains paused, P-04 remains NO-GO, and plugin execution remains disabled.

The earlier source inventory in §3 describes its original review point. Current source additionally contains the Runtime lifecycle writer, lease/snapshot repositories and dedicated Runtime Audit migration/read path. Their presence does not establish applied DDL or physical same-PDO, fencing and recovery acceptance. The production active-provider adapter and trusted cache publication remain unwired.
