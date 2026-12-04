# Phase 16 - Plugin Architecture Audit and Proposal

**Status:** Architecture proposal only. Phase 16 implementation has not started.
**Repository baseline reviewed:** Laravel Master Core `v1.0.0`, commit `58b6f86c011bfa42c8632172c26ea2da32808ce9`.

This document records the current architecture, proposes a plugin boundary, and defines work for later phases. It does not add application code, packages, dependencies, migrations, permissions, or runtime behavior. The existing Core modules remain in place and retain their current behavior.

## 1. Executive proposal

Treat a **Core module** and an **extension plugin** as separate concepts. Core modules are the first-party Composer/npm packages already shipped and composed by Laravel Master Core. Plugins are separately installable Composer packages that opt into a documented extension API.

Plugin discovery must be based on Composer-installed packages and a validated, package-owned manifest. Discovery only establishes that a candidate is installed and describes its metadata; it must not execute the plugin provider. Installation, validation, activation, provider boot, and migration execution are distinct operations. A plugin provider may be registered only after compatibility, dependency, duplicate-identity, and activation checks have passed.

The Core's Module Manager must remain a read-only Core package inventory. It may later link to a separate plugin catalog, but it must not become an unrestricted scanner or remote package installer. Use Laravel's service container, service providers, routes, event dispatcher, localization, and existing permission/audit contracts as integration primitives, with a narrow plugin-specific contract layer in front of them.

## 2. Current architecture findings

### Reusable components

| Area | Current capability and evidence | Reuse boundary |
|---|---|---|
| Foundation | `FoundationServiceProvider` merges configuration, binds a health contract, registers Core routes and package migrations. It is intentionally database-independent. | Use Laravel service-provider conventions and Core API prefix/version configuration. Do not add plugin persistence to Foundation. |
| Module Manager | `CoreModuleRegistry` contains a code-owned list of ten Core modules. `ConfiguredModuleCatalog` validates descriptors, inspects Composer package presence and reports provider-loaded state. `ModuleDescriptor` validates keys and display metadata. | Reuse the immutable descriptor and allowlist approach. Do not treat this inventory as plugin discovery or lifecycle management. |
| Composer discovery | Each current backend Core package declares a Laravel provider under Composer `extra.laravel.providers`; root Composer runs `artisan package:discover` after autoload dumps. | Keep this for current Core packages. Third-party plugin providers must not also self-register through automatic Laravel discovery, or an inactive plugin would boot anyway. |
| Authentication and RBAC | Laravel Sanctum routes use `auth:sanctum` and Gate abilities. `PermissionRegistry` accepts code-defined Core abilities and configured extensions; database rows alone cannot create an executable ability. `PermissionCatalogManager` materializes a registered ability explicitly and does not grant it to roles. | Add plugin permissions only through a validated, namespaced contribution contract. Never infer authorization from navigation visibility or plugin activation. Never auto-materialize or grant plugin abilities. |
| Settings | Settings owns a package-scoped config, migration, routes, views, and provider. | Follow config and translation namespacing; plugin configuration must be host-overridable and validated. |
| Audit Logs | Audit Logs uses a closed event catalog, a versioned event envelope, explicit field allowlists, and transactional audit writes for covered operations. | Record plugin install/activation/deactivation/failure/update actions through an approved audit contract. Do not accept arbitrary plugin payloads into audit records. |
| Notifications | Notifications uses a closed event catalog and a versioned Roles & Permissions event. | Prefer explicit, versioned domain events over unrestricted string hooks or arbitrary notification text. |
| CRUD Engine | `CrudResourceRegistry` accepts only code-owned `CrudResource` implementations and rejects duplicate keys. | Reuse this fail-closed, typed-registration pattern for plugin-contributed capabilities. A plugin cannot supply a model or table name through request data. |
| System Health | `HealthCheckRegistry` accepts code-instantiated `HealthCheck` objects rather than request-selected classes. | Reuse the explicit contract/registry model for plugin diagnostics, with bounded execution and safe output. |
| Project Generator and distribution | The generator uses an explicit profile and local monorepo path/workspace manifests. The global installer downloads the canonical repository archive. | Future SDK/generator/distribution work belongs to Phases 18-19. The Phase 16 design does not change generation or install plugins over HTTP. |
| Admin UI and Dashboard | `resources/js/admin/routes.ts` explicitly composes Vue routes; `AdminShell.vue` contains a static navigation allowlist. `DashboardController` returns fixed, permission-gated fields and known health/module summaries. | Plugin UI needs build-time frontend composition and server-side permission checks. Do not load executable Vue components, labels, routes, or widget classes from database rows. |
| Tests | PHP package feature tests use PHPUnit/Laravel test conventions; frontend package/page tests use Vitest. Existing package tests assert authorization, no automatic permission materialization, explicit registries, and safe API response allowlists. | Add isolated plugin unit/feature and UI tests following these conventions. No plugin tests were run for this audit. |

### Gaps confirmed in source

1. There is no plugin manifest, plugin-specific Composer package convention, plugin discovery contract, or plugin registry.
2. There is no installed/valid/active/failed plugin state. The Module Manager reports package presence and provider state, but is intentionally read-only and lists only code-defined Core modules.
3. Current Composer package providers are auto-discovered. That is appropriate for the existing Core packages but cannot represent an inactive plugin.
4. There is no plugin dependency graph, plugin API compatibility gate, duplicate plugin ID detector, or plugin-specific failure boundary.
5. Permission extensions exist as host configuration, but there is no plugin-owned permission-contribution contract or plugin lifecycle audit action.
6. The SPA route and navigation composition is explicit and static; the Dashboard is a fixed response contract. There is no plugin UI or widget registry.
7. No Core-owned plugin hooks, lifecycle commands, activation persistence, plugin update service, SDK, marketplace, signature verification, or sandbox exists.

## 3. Terminology and package identity

- **Core module:** one of the first-party packages represented by `CoreModuleRegistry`, normally included in the Master Core product/profile. It remains managed by Composer and host deployment.
- **Plugin:** an optional extension package using the future Plugin API. It is separately identifiable and may be enabled or disabled by an explicit host operation.
- **Installed:** Composer has placed the package in the deployment's installed package set. This does not imply trusted, compatible, valid, active, or safe.
- **Discovered:** a candidate manifest was found through Composer's installed-package metadata. Discovery does not execute plugin code.
- **Validated:** its manifest, package identity, dependencies, and Core API compatibility passed structural checks. This is not a security certification.
- **Active:** the host has explicitly authorized loading this compatible plugin. Active still does not mean sandboxed or safe.

Recommended identifiers:

- Stable plugin ID: lowercase reverse-domain-style segments, e.g. `com.acme.crm`. Use only ASCII lower-case letters, digits, and dots; require at least two non-empty segments. IDs are immutable once published.
- Composer name: `<publisher>/master-core-plugin-<slug>`, e.g. `acme/master-core-plugin-crm`.
- PHP namespace: `<Publisher>\\MasterCore\\Plugins\\<PluginSlug>\\`, e.g. `Acme\\MasterCore\\Plugins\\Crm\\`.
- Runtime route names: `master-core.plugins.<plugin-id>.…` after converting the ID's dots to a safe separator; URL prefixes are separately normalized and collision-checked.
- Permission names: `<plugin-id>.<ability>`, e.g. `com.acme.crm.records.view`.

Composer vendor ownership and a syntactically valid ID do not prove publisher identity. A future distribution phase must define ownership and artifact verification. Do not use the current Core placeholder Composer vendor `example` as an assertion of a plugin publisher namespace.

## 4. Proposed package structure

Each plugin is a normal Composer package, independently installable by deployment tooling. During first-party monorepo development it may live under `packages/plugins/<publisher>/<slug>/`; this is a source-layout convention, not a runtime trust boundary.

```text
packages/plugins/acme/crm/
|-- composer.json
|-- master-core-plugin.json
|-- README.md
|-- config/crm.php
|-- database/migrations/              # explicit deployment migrations; never auto-run
|-- lang/en/messages.php
|-- resources/js/                      # optional source, included by a reviewed host build
|-- resources/views/                   # optional namespaced views
|-- routes/api.php                     # optional; registered only while active
|-- src/
|   |-- Providers/CrmServiceProvider.php
|   |-- Contracts/
|   |-- Events/
|   `-- ...
`-- tests/
```

Do not put credentials, private keys, mutable activation state, or trusted publisher claims in the package manifest. Plugin metadata is package-owned and immutable for a package version. Host activation state is separate and host-owned.

## 5. Manifest format

Use a versioned JSON file named `master-core-plugin.json` at the Composer package root. JSON is data only: no PHP manifest, `require`, `eval`, callback expression, arbitrary class factory, or executable configuration. The initial schema should reject malformed values, duplicate contribution names, unknown security-sensitive fields, invalid relative paths, and unsupported schema versions.

Example proposal (illustrative, not an implemented schema):

```json
{
  "schema_version": 1,
  "id": "com.acme.crm",
  "name": "CRM",
  "description": "Customer relationship tools.",
  "version": "1.2.0",
  "core_api": "^1.0",
  "provider": "Acme\\MasterCore\\Plugins\\Crm\\Providers\\CrmServiceProvider",
  "dependencies": {
    "composer": {
      "acme/crm-domain": "^3.0"
    },
    "plugins": {
      "com.acme.contacts": "^1.0"
    }
  },
  "permissions": {
    "com.acme.crm.records.view": {
      "group": "CRM",
      "description": "View CRM records."
    },
    "com.acme.crm.records.manage": {
      "group": "CRM",
      "description": "Create and update CRM records."
    }
  },
  "resources": {
    "api_routes": "routes/api.php",
    "views_namespace": "com-acme-crm",
    "translations_namespace": "com-acme-crm",
    "migrations": ["database/migrations"]
  },
  "frontend": {
    "entrypoint": null,
    "navigation": []
  }
}
```

Required metadata: schema version, stable ID, display name, version, Core Plugin API constraint, and provider class. Description and optional resources may be required according to JSON Schema decisions. Validate SemVer and Composer constraints with established libraries already present where possible; Phase 16 adds no dependency. Validate provider namespace against the package's Composer PSR-4 mapping and package root; this checks consistency, not safety. Resource paths must be relative, canonicalized, contained under the installed package root, and rejected if they traverse outside it or use unapproved symlinks.

The package's `composer.json` should declare a `type` such as `master-core-plugin` and the Plugin API package dependency. It must not list the plugin provider under `extra.laravel.providers`; doing so would auto-boot it outside activation checks. Discovery should only consider Composer-installed packages with the exact declared plugin type and a convention-compliant package name, then read their package-owned manifest via Composer's installed package path. Do not scan arbitrary application directories or return raw Composer metadata to an API.

## 6. Discovery, registry, and dependency resolution

Proposed boundaries:

1. **Installed package source:** Composer's installed package set is the candidate inventory. Resolve each candidate's install path through Composer metadata; verify the canonical path remains inside the resolved package root before opening the manifest.
2. **Manifest reader/validator:** parse a bounded-size JSON document; validate schema version, ID/package-name relationship, SemVer, namespaced permission keys, provider class shape, declared resources, and canonical relative paths. No provider code executes here.
3. **In-memory plugin catalog:** store validated immutable descriptors and statuses: `installed`, `invalid_manifest`, `duplicate_id`, `dependency_missing`, `dependency_incompatible`, `core_incompatible`, `dependency_cycle`, `inactive`, `active`, or `boot_failed`. Do not expose provider paths, stack traces, environment values, or arbitrary package metadata to users.
4. **Graph validator:** resolve plugin-ID and Composer constraints before activation. Reject cycles and duplicate IDs/package names. Produce a deterministic topological order. An active plugin must have its required plugin dependencies installed, compatible, and active; otherwise it remains blocked.
5. **Activation source:** activation is a separate host decision. Recommended future persistence is a small `master_core_plugins` table keyed by immutable plugin ID, holding state, version/reference observed, timestamps, and actor/audit correlation. Its exact schema and recovery behavior are Phase 17 decisions; the manifest remains the metadata source of truth.
6. **Runtime registry:** expose only typed, validated descriptors and explicitly registered contributions through Core contracts. Never let HTTP input or database rows name a provider class, filesystem path, route file, model, or arbitrary service binding.

The existing `CoreModuleRegistry` is an allowlist for known Core packages, not a runtime plugin catalog. Keep its current guarantees. The future plugin catalog should be separate and should never promote any installed Composer package to a plugin solely because it has a name or provider.

## 7. Core compatibility and plugin dependencies

The root application's `VERSION` is `1.0.0`, while current Core Composer package identities remain at `0.1.0`. A plugin's compatibility contract should therefore target a separately declared **Plugin API version**, not assume that the root application version and every Composer package version are identical.

Proposed rule:

- The host exposes a stable `plugin_api_version` (initially `1.0`) through a Core-owned contract.
- A plugin declares a Composer-style constraint on that API version. Compare using SemVer rules before activation.
- Composer dependencies remain Composer constraints in `composer.json` and are resolved by Composer. Plugin-ID dependencies in the plugin manifest describe required activation ordering and compatibility; validate both sources for contradictions.
- Unknown major API versions, invalid constraints, missing dependencies, conflicts, or dependency cycles block activation. Do not silently broaden constraints or rewrite plugin metadata.
- The source of the host's Plugin API version and the relationship to Core package releases must be settled before Phase 17 freezes the public contract.

## 8. Service provider integration and lifecycle

Proposed lifecycle states are separate: `not_installed -> installed -> validated -> inactive -> active`; terminal/diagnostic outcomes include `invalid`, `blocked`, and `boot_failed`. Uninstalling is a Composer/deployment action, not an HTTP operation. Deactivation is not uninstallation and must not delete plugin data.

The Core Plugin Runtime provider is the only auto-discovered provider for this capability. It should validate metadata and activation/dependency state before asking Laravel to register a plugin provider. Plugin providers may bind only documented services and register only declared, namespaced routes, resources, and event listeners. Exact Laravel bootstrap integration must be prototyped and tested in Phase 17 before stabilizing the provider API; registration must happen during application bootstrap, never in a request handler or after route caching.

Provider `register` and `boot` methods execute arbitrary PHP in the host process. A manifest validator cannot make that code safe. Invalid metadata and incompatible dependencies can be rejected before execution; a runtime exception can be detected and reported, but Laravel's shared container, routes, listeners, static state, and filesystem side effects cannot generally be rolled back. Therefore the design must not promise perfect per-plugin crash isolation. Phase 17 should add a safe-mode path that can skip third-party plugin providers and define deployment rollback/worker restart behavior. If strict isolation is required, plugins must run out of process behind a narrow authenticated protocol.

Installation should use reviewed Composer/deployment workflows. Activation/deactivation should require an explicit CLI or authenticated administrative operation with a dedicated server-side permission, CSRF protection for web operations, confirmation, and audit logging. Do not expose Composer commands, file writes, arbitrary provider loading, or migrations through a general-purpose API.

## 9. Configuration, routes, migrations, assets, and translations

- **Configuration:** merge defaults under `master-core.plugins.<safe-plugin-slug>` or a documented plugin namespace. Host configuration may override documented values; validate types and bounds. Never place secrets in manifests, module inventory responses, or frontend build output.
- **Routes:** use declared route files with a reserved prefix and route-name prefix. Private routes default to authentication and require a plugin-owned ability or explicit host policy. Route registration is active-plugin-only. Reject duplicate route names/prefixes at validation or boot.
- **Migrations:** a plugin may declare package-owned migrations, but discovery/installation/activation must never run them automatically. Migration execution is a separate explicit deployment action, reviewed against a verified database target and backup. Deactivation does not roll back or delete schema/data. Phase 16 creates no migration.
- **Assets:** only local package assets included in the host's reviewed build/deployment are supported. Do not load remote scripts or styles. Use explicit Vite/build-time discovery; runtime database metadata must not become a JavaScript import path.
- **Views and translations:** use stable plugin-specific Laravel namespaces. Validate the manifest namespace against the plugin ID and prevent collisions. Escape all plugin display content as ordinary untrusted text.
- **Frontend routes/navigation:** route components must be statically present in a reviewed build manifest. Navigation metadata can provide label, route key, icon key from a closed icon catalog, and required ability. The server remains authoritative. No route component or icon class is selected from request/database content.

## 10. RBAC, navigation, Dashboard, events, and hooks

### Permissions

Plugin abilities must use the plugin ID prefix and be validated against the current Core permission-key grammar. A typed plugin contribution is added to the code-owned permission registry only for a validated, active plugin. Duplicate names, another plugin's namespace, a Core ability collision, or an unregistered ability fail closed. Registration is not permission materialization or a role grant. Existing role grants remain host-controlled and are never modified during discovery or activation. Every plugin route and sensitive operation enforces Gate/Policy checks server-side.

### Navigation and Dashboard

Navigation is a presentation hint only. Filter it by a currently resolved ability, but still enforce authorization in the endpoint. The initial plugin API should not permit arbitrary Dashboard HTML, PHP callbacks, or unbounded widgets. A future widget contribution must use a typed, read-only data contract, permission gate, bounded query/runtime budget, and host opt-in. Existing Dashboard response fields and UI remain unchanged unless an independently approved integration changes them.

### Events and hooks

Use Laravel's event dispatcher behind named, versioned Core events with documented payload schemas and stability guarantees. A plugin may subscribe only through provider code after activation; event payloads must exclude secrets and arbitrary request/model serialization. Core publishes explicit extension points; there is no generic `do anything` hook, runtime code evaluation, or priority-based mutation of security-critical flows. Event listeners that mutate data need documented transaction and failure semantics.

## 11. Plugin isolation and security model

### Controls the application can implement

- Reject invalid or oversized manifests, unsafe paths, duplicate identities, incompatible versions, dependency cycles, unapproved contribution keys, and out-of-namespace permissions before provider execution.
- Default every newly discovered plugin to inactive. Require explicit activation and log install/activation/deactivation/update/failure attempts with actor, plugin ID/version, outcome, and correlation ID, omitting secrets and raw stack traces from user-facing output.
- Require least-privilege permissions, namespaced config/routes/views/translations, input validation, CSRF/auth controls, secure defaults, and server-side authorization.
- Treat plugin frontend bundles, Composer packages, migration files, and provider code as executable supply-chain artifacts. Pin/review versions in deployment and build reproducibly where feasible.
- Keep plugin lifecycle operations out of public APIs. Use explicit CLI/deployment operations and maintain an operator recovery/safe-mode path.
- Limit resource hooks and outputs; do not reveal provider paths, environment secrets, exception messages, internal package inventory, or arbitrary metadata in public responses.

### Guarantees the Laravel process cannot provide

A plugin provider is PHP code running with the application's process identity. It can call the container, database, filesystem, network, framework internals, and other installed packages. A valid manifest, Composer constraint, namespace, signature, permission entry, or `try/catch` does not sandbox it. PHP-level permission checks cannot reliably prevent a malicious provider from bypassing the plugin API or reading data available to the host process. A compromised plugin can also execute during application bootstrap once activated.

Accordingly, plugins are trusted code. Only install and activate reviewed artifacts from approved publishers. Untrusted code requires OS/container/process isolation and a narrow remote API, not an in-process plugin interface. Signatures and provenance can improve supply-chain verification but do not establish that code is benign.

## 12. Failure handling and backward compatibility

- Structural/compatibility errors fail the individual plugin closed before provider code is run. Record a stable error code and a redacted operator diagnostic.
- A dependency failure blocks its dependents but should not prevent unrelated compatible plugins from being considered.
- Provider runtime errors are recorded as `boot_failed`; the host must avoid displaying exception details and should offer a documented safe-mode/rollback route. Because provider side effects cannot be undone reliably, the design cannot guarantee that a boot exception leaves a running process pristine.
- Never silently activate a replacement package when a plugin ID is duplicated or changes Composer identity. Require an explicit resolution action.
- Manifest schema versions are explicit. Support a deprecation window only for fields with deterministic migration rules; unsupported major schemas fail closed. Plugin API breaking changes require a new API major and a documented migration window.
- Database activation state must not override manifest identity, permissions, provider, dependencies, or resources. On package removal/version change, reconcile state conservatively and require operator attention rather than auto-installing or auto-enabling code.

## 13. Database and audit requirements

Phase 16 requires **no database changes**. Manifests and discovered descriptors are read from Composer-installed package files and held in memory/cache. Do not store duplicate editable manifest JSON in the database.

Recommended Phase 17 persistence, pending schema review: a small activation-state table keyed by plugin ID, containing an explicit state, observed package version/reference, activation/deactivation timestamps, actor IDs as opaque references, and a safe last-error code. It must not store a provider class, path, executable manifest, secret, or raw exception. Activation state has no automatic grants. Migration and backfill require a separate approved Phase 17 deployment plan.

Audit through the existing Audit Logs contract when installed, with a no-op/explicit unavailable behavior when it is not. Cover install/activation/deactivation/update/compatibility rejection/boot failure and privileged plugin configuration changes. Sensitive failure details go only to protected operational logs. Define whether activation fails if the audit write fails before implementing the lifecycle; preserve the existing audit package's documented event and transaction semantics.

## 14. Proposed file structure for the future Core plugin runtime

This is a target shape, not a Phase 16 implementation commitment. Names may change after Phase 17 bootstrap prototyping.

```text
packages/core/plugin-runtime/
|-- composer.json
|-- README.md
|-- config/plugin-runtime.php
|-- src/
|   |-- Contracts/PluginCatalog.php
|   |-- Contracts/PluginDescriptor.php
|   |-- Contracts/PluginPermissionContributor.php
|   |-- Data/PluginManifest.php
|   |-- Discovery/ComposerPluginDiscovery.php
|   |-- Manifest/PluginManifestValidator.php
|   |-- Registry/PluginRegistry.php
|   |-- Dependencies/PluginDependencyResolver.php
|   |-- Providers/PluginRuntimeServiceProvider.php
|   `-- Exceptions/PluginValidationException.php
|-- database/migrations/                  # only in a later approved lifecycle phase
|-- routes/                                # only protected lifecycle/catalog API if approved
`-- tests/Unit/ and tests/Feature/
```

Avoid a single unrestricted `PluginManager` that installs packages, mutates roles, runs migrations, loads arbitrary code, and exposes APIs. Keep discovery, manifest validation, dependency resolution, activation state, provider integration, and UI/API presentation behind focused contracts.

## 15. API and UI considerations

If a catalog UI is approved later, expose a safe allowlist response: stable ID, name, description, package version, compatibility result, dependency statuses, and lifecycle state. Omit provider classes, install paths, raw manifest text, internal package metadata, absolute paths, exception traces, environment values, and secrets. Catalog reads require authentication and a dedicated view ability. Lifecycle mutations require a distinct manage ability and audit path.

Do not add plugin API/UI or alter the current `/app/modules`, Dashboard, navigation, Auth, or User Management behavior in Phase 16. No API route should run Composer, load a provider, touch the filesystem, migrate a database, or modify a role grant.

## 16. Test strategy for implementation phases

Use deterministic fixture packages in temporary directories and isolated in-memory database tests where persistence is introduced. Do not connect tests to the development/live database, and do not run migrations or seeders in this proposal phase.

### Manifest and discovery tests

- Valid schema and required metadata; optional field defaults; SemVer and constraint parsing.
- Missing, malformed, oversized, unsupported-schema, unknown-sensitive-key, invalid-encoding, and unsafe-path manifests.
- Composer candidate enumeration excludes ordinary libraries and Core modules; a manifest cannot escape the resolved package root.
- Package name/ID/namespace mismatch, duplicate plugin IDs, duplicate Composer names, duplicate permission keys, and Core namespace collisions.
- Manifest parsing does not instantiate or autoload provider classes.

### Registry and dependency tests

- Immutable descriptor creation, status transitions, duplicate prevention, deterministic ordering, dependency missing/incompatible, plugin cycles, optional versus required dependency semantics, and dependent blocking.
- Core Plugin API compatible/incompatible constraints, unsupported major versions, and current application/package version distinction.
- Composer dependencies and manifest dependencies cannot contradict or bypass Composer resolution.

### Lifecycle/provider tests

- Installed plugins default inactive; invalid/incompatible plugins never register a provider.
- Only explicitly active, validated plugins register providers; Composer Laravel auto-discovery is forbidden for plugin providers.
- Registration order is deterministic; required dependencies load first; duplicate boot/listener registration is prevented.
- Provider registration and boot failures produce redacted diagnostics and do not make unrelated plugin decisions ambiguous. Test the real Laravel bootstrap hook in an isolated process.
- Safe mode skips third-party plugin providers; restart/rollback guidance is exercised.
- Installation, activation, deactivation, migration execution, and uninstallation are distinct; no migration runs during discovery/activation.

### Permissions, API, audit, UI, and regressions

- Namespaced permission validation; plugin cannot register another plugin's/Core ability; unknown DB rows cannot create Gates; no auto-materialization or grants; endpoints enforce policy.
- Catalog resource response allowlists fields and never leaks paths, provider classes, raw manifest, secrets, or traces; unauthorized requests return 401/403.
- Activation and failure actions generate safe audit events once; audit unavailable behavior matches the approved policy.
- Navigation labels/icons/routes are allowlisted, component imports are static/build-time, no UI item grants backend access, no untrusted HTML rendering.
- Existing Core Module Manager list/readiness/no-DB behavior, Foundation, Auth, RBAC, Settings, User Management, Audit Logs, Notifications, CRUD Engine, Dashboard, project generation, package discovery, and frontend workspaces remain regression-tested.
- Run package PHP tests, full PHP tests, frontend/Vitest tests, TypeScript check, production build, and Composer validation/discovery. Separate browser, isolated MySQL, deployment, and supply-chain checks from unit-test claims.

## 17. Phase boundary and implementation breakdown

| Phase | Scope | Explicit exclusions from this proposal |
|---|---|---|
| **16 - Architecture** | Audit current code, document terminology, contracts, manifest, trust model, lifecycle boundaries, testing and unresolved decisions. This document completes the Phase 16 planning deliverable. | No source/package/dependency/database/permission/UI changes. |
| **17 - Plugin Lifecycle** | After explicit approval: implement package discovery, manifest validation, registry, compatibility/dependency checks, install-vs-activation state, provider bootstrap, safe-mode/recovery, explicit lifecycle CLI/API policy, permission boundary, audit events, and focused tests. | No SDK, generator, online updater, package download endpoint, or marketplace. |
| **18 - Plugin SDK and Generator** | Authoring skeleton, manifest/schema tooling, local development fixtures, validation commands, and generator integration after API contracts stabilize. | No marketplace or untrusted in-process execution. |
| **19 - Updates, Security, Distribution** | Reviewed artifact provenance/signature policy, release compatibility, update workflow, rollback, vulnerability response, and distribution channels. | No automatic unreviewed updates or claim of sandboxing. |
| **20 - Marketplace and Advanced Features** | Optional discovery/presentation, publisher workflows, ratings/entitlements or advanced extension points only after separate threat/privacy/business review. | No automatic trust based on a listing, score, signature, or purchase. |

## 18. Risks and unresolved decisions

1. **Trust model:** which publishers and package sources may be installed, how review/ownership is proven, and whether signatures/provenance are required must be decided before Phase 17. None of these controls make plugin PHP harmless.
2. **Core API version source:** root product `VERSION` is `1.0.0`, while current internal Composer packages remain `0.1.0`. Decide how `plugin_api_version` is released and supported independently.
3. **Laravel bootstrap hook:** prototype provider registration timing against route/config/package caches, Octane, queues, and long-running workers before exposing a stable public API.
4. **Activation state storage:** confirm database table versus deployment config, multi-node cache consistency, transaction/audit failure semantics, and recovery behavior.
5. **Disable semantics:** determine whether deactivation takes effect on next process restart, how caches/workers are rebuilt, and how dependents are handled.
6. **Plugin migrations:** define review, dry-run, backup verification, versioned migration ownership, rollback limits, and data retention before any lifecycle command exists.
7. **Frontend contract:** choose the build-time Vite integration and avoid runtime arbitrary imports; decide whether the initial Plugin API supports backend-only plugins.
8. **Permission ownership:** define revocation/migration behavior for existing role grants when a plugin is disabled, upgraded, or removed. Never silently transfer grants.
9. **Failure containment:** a provider can partially mutate shared Laravel state before throwing. Decide the safe-mode and deployment rollback operator experience; do not promise in-process rollback.
10. **Phase 16 numbering:** prior repository phases include repeated Phase 9/10 labels for historical package work. Phase 16 is a new roadmap phase and should retain its explicit name to avoid renumbering historic records.

## 19. Acceptance criteria for this proposal

- Current modules and packages are distinguished from future plugin packages based on source evidence.
- Plugin identity, package layout, manifest, discovery, registry, compatibility, dependencies, provider lifecycle, permissions, routes/assets, UI, events, failures, audit, database, and tests are specified.
- Install, validate, activate, provider boot, migrate, deactivate, update, and uninstall are not conflated.
- A valid manifest is explicitly not represented as proof of safety; the shared-process trust limitation and out-of-process option are stated.
- Plugin permissions are namespaced, server-enforced, code-registered, non-auto-granted, and lifecycle operations are auditable.
- Phases 17-20 have clear future responsibilities without being implemented here.
- Existing Core modules, Dashboard, User Management, public package versions, database data, release tag, and Git history are unchanged.

## 20. Audit actions and status

Read-only source and documentation inspection was performed for Foundation; Module Manager; Auth; Roles & Permissions; Settings; User Management; Audit Logs; Notifications; CRUD Engine; System Health; Project Generator; package/provider metadata; Composer's package setup; Admin routes/navigation; Dashboard; existing Phase 8 module-manager documentation; and PHP/Vitest test conventions.

No tests, migrations, seeders, Composer/npm commands, package changes, or database operations were run for this proposal. This proposal is the only intended repository change. The pre-existing local `package.json` change and untracked `scripts/publish-npm-batch.mjs` were present before this task and must remain untouched.

**Phase 16 status:** proposal prepared; owner review/approval is required before implementation. Phases 17-20 have not started.
