# Isolated data-only plugin packages

Plugin packages are data directories. They are never Composer packages and must never be copied into the host application's `vendor/` tree or added to its `composer.json`, lock file, or autoload metadata.

## Canonical package layout

The default read-only discovery root is `storage/app/master-core-plugin-packages/`:

```text
storage/app/master-core-plugin-packages/
└── com.acme/
    └── master-core-plugin-crm/
        └── 1.2.0/
            ├── plugin.json
            ├── resources/       # optional JSON, Markdown, text, or raster image data
            └── config/          # optional schema-versioned JSON configuration data
```

The directory identity is `com.acme/master-core-plugin-crm`; its final segment and version directory must match `plugin.json` identity and version. Version directories are immutable inputs to discovery. This batch adds no package install, upgrade, removal, or catalog writer.

## Manifest shape

`plugin.json` is UTF-8 JSON, at most 64 KiB, schema version 1. Its supported fields are `schema_version`, `id`, `name`, optional `description`, `version`, `core_api`, optional `dependencies`, `permissions`, `resources`, optional schema-versioned `configuration`, and optional bounded `contributions` list. Every JSON file under `config/` must have `{ "schema_version": 1, "data": { ... } }` shape.

Example:

```json
{
  "schema_version": 1,
  "id": "com.acme.crm",
  "name": "CRM data package",
  "version": "1.2.0",
  "core_api": "^1.0",
  "dependencies": {"composer": {}, "plugins": {}},
  "permissions": {},
  "resources": {"files": ["resources/catalog.json"]},
  "configuration_schema": {
    "endpoint": {"type": "string", "default": "https://service.example", "max_length": 256},
    "access_token": {"type": "string", "sensitive": true, "required": true}
  },
  "configuration": {"schema_version": 1, "data": {"endpoint": "https://service.example"}},
  "contributions": [{"type":"navigation","id":"com.acme.crm.home","label":"CRM","route":"core.dashboard"}]
}
```

`configuration_schema` accepts only bounded primitive fields, typed defaults, required/sensitive metadata, and string length limits. Sensitive fields cannot have package defaults or embedded package values. The signed package may carry non-sensitive initial values under versioned `configuration.data`; operator-supplied secrets must use a separate secure configuration writer, which is not yet implemented. `provider`, callbacks, class names, Composer/autoload metadata, scripts, standalone route declarations, migrations, queue handlers, scheduler entries, and frontend entrypoints are not accepted. The `route` value is allowed only inside a validated navigation/admin-menu contribution and is a bounded Core route name, never a URL or callback. Contribution kinds and fields are closed and ownership-scoped. Resource files are data only and must use an allowed extension. Runtime does not render, include, autoload, or execute resource content.

## Discovery and trust

Core scans only the isolated store, checks path/version/manifest binding, rejects links and unexpected or executable files, applies file/count/size limits, validates JSON and duplicate keys, and builds inactive descriptors. Composer metadata is read only for ordinary host package versions used to check declared dependencies; plugin discovery does not enumerate Composer-installed plugins. Invalid discovery makes the catalog unavailable and plugins remain ineligible; it is not represented as a trusted empty catalog.

Package versions may carry a data-only `signature.json` sidecar. The v1 envelope uses `rsa-sha256-v1`, an explicit publisher ID, key ID, and base64 RSA/SHA-256 signature. Its signed bytes are the UTF-8 domain separator `MASTER-CORE-PLUGIN-SIGNATURE-V1\n` followed by compact JSON with fields in this order: algorithm, publisher ID, key ID, canonical package identity, canonical version, and a path-sorted file list. Paths use `/`; each file entry contains its SHA-256 digest. `signature.json` is excluded from the file list to avoid self-reference. `plugin.json` and all data files are covered. The signature binds package identity, version, publisher, key ID, and package bytes; it is not a trust decision.

The trust boundary is the read-only `PublisherTrustStore` contract. Core currently binds `UnavailablePublisherTrustStore`: it creates no trusted identity, rejects no package discovery globally, and reports signed packages as unverifiable/unavailable. Unknown keys are unverifiable; malformed or unsupported envelopes and bad signatures are invalid; revoked or compromised registered keys/publishers can be cryptographically valid but remain untrusted. Records must match the envelope and contain an RSA public key of at least 2048 bits. No trust-store writer, publisher identity, or production key is configured. This leaves every package ineligible. A future trust source must define authenticated administration, audit history, key rotation overlap, revocation/compromise response, backup/recovery, record integrity, and fail-closed availability before being approved.

Descriptors separately expose discovery, manifest validity, signature presence and cryptographic result, publisher identity, publisher trust, future eligibility, and dependency status. Dependency assessment is read-only: each descriptor reports `satisfied` or `blocked`, with bounded machine-readable issue codes such as `dependency_missing`, `dependency_incompatible`, `dependency_cycle`, or `dependency_not_eligible`. Missing dependencies do not hide otherwise valid package metadata or turn the entire catalog into an unavailable catalog. Duplicate identities, malformed installed-package metadata, and invalid package contents remain catalog-level failures. Dependency ordering is deterministic and dependency-first; it is not an installation or activation order command.

A trusted signature only records `trust_verified_pending_other_gates`; it never activates a package. The descriptor remains `inactive`, and plugin execution remains disabled.

## Read-only management API

`GET /api/v1/plugins` (using the configured Core API prefix/version) exposes the validated catalog through the Core-owned API. It requires Sanctum authentication, the `view-plugin-management` Core ability, and request throttling. The response contains validated manifest metadata, dependency and authenticity states, an explicit not-approved publication state, and inactive runtime status. It omits package filesystem paths and configuration values. An unavailable catalog returns a generic `503 plugin_catalog_unavailable` response with private, no-store caching. This endpoint is read-only; there are no upload, publish, install, activation, or lifecycle actions.
