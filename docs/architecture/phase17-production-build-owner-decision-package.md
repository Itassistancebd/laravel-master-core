# Part 17 Production Build Profile â€” Owner Decision Package

**Prepared:** 2026-11-30  
**Purpose:** Present unresolved production build decisions for owner review.  
**Status:** Proposal package only. Nothing in this document is an approved decision or authorization to execute a build.

## Decision authority and evidence baseline

Primary evidence is the [Production Build Profile](phase17-production-build-profile.md), checked against the current Owner Decision Register, canonical security execution architecture, P-04 readiness report, consolidated roadmap, Part 17 progress register, and completion report.

Pending register entries are OD-P04-BUILD-01 (package selection), OD-P04-BUILD-02 (installation mode), OD-P04-BUILD-03 (production manifest/lock), OD-P04-BUILD-04 (dependency closure and generated loaders), OD-P04-BUILD-05 (application source allowlist/assembler), and OD-P04-BUILD-06 (profile revision/source-revision binding). All remain PENDING OWNER DECISION. OD-P04-COMPOSER-01 remains approved and unchanged. The script-policy clarification is in Owner Decision Register Section 16.1 with no exception. Production signer/Trust Set operations remain governed by prior approved boundaries and separate operational authorization.

Verified current checkout facts in that profile: `composer.lock` has 111 `packages` and 36 `packages-dev` entries; all 147 installed package names and versions match those lock entries; `vendor/composer/installed.json` reports `dev:true`. The root manifest directly requires the Core/Runtime packages, `laravel/framework`, and `laravel/tinker`; it also has eight nonempty Composer script-event sections and two enabled `allow-plugins` entries. Twenty-four installed vendor package manifests contain `scripts` (20 from the lock `packages` partition and 4 from `packages-dev`). No installed package has a Composer-plugin type/class or detected plugin-autoload marker. The generated autoload map includes root/Core test namespaces and Project Generator paths.

The workspace Plugin Runtime manifest requires Audit Logs, but the locked and installed Runtime metadata omit that edge. Audit Logs is separately required by the root. The current verifier compares locked/installed package identity, version, and type sets but does not evaluate dependency constraint closure or source-to-lock `require` edge equality. It does not establish semantic correspondence between generated autoload maps and an approved production graph. No application-level release assembler or full source allowlist was found; the preparation helper copies supported files outside explicit exclusions and does not apply nested package `.gitattributes`.

These are local repository facts, not production candidate, deployment, or host evidence. The current root `composer.json` and `composer.lock` already have working-tree modifications; neither is changed by this package.

## Approved decisions that remain unchanged

### OD-P04-COMPOSER-01

The Owner Decision Register Â§16 approves **DENY ALL â€” NO EXCEPTIONS** for production Composer scripts, enabled Composer plugins, and plugin-defined autoload execution; violations fail closed before application autoload. Development Composer workflows remain unchanged. That decision does not authorize root Composer edits, Composer execution, package installation, Vendor synchronization, production signing/Trust Set changes, deployment, or release switching. This package does not narrow, broaden, or create an exception to that policy.

### P04-02B-R4 authority decisions

The approved role-based authority model, operator-controlled Trust Set outside the release, signer/runtime separation, operator-controlled key rotation and revocation, deployment/runtime separation, and deferred hosting qualification remain unchanged. These decisions establish policy boundaries only; they do not name operators, create keys, provision Trust Set data, establish host identities/permissions, or authorize production operations.

## Owner decisions requested

Each item below is **PROPOSED / NOT APPROVED**. The owner should record any approved answer in the existing Owner Decision Register. Silence or review of this document is not approval.

### 1. OD-P04-BUILD-01 - Production package selection, including laravel/tinker

**Verified facts and evidence**

- The root `require` contains the Master Core metapackage, ten Core libraries, Plugin Runtime, `laravel/framework ^12.0`, and `laravel/tinker ^2.10.1`.
- Root `require-dev` contains Faker, Pail, Pint, Sail, Mockery, Collision, PHPUnit, and the Project Generator.
- The lock partitions 111 packages and 36 development packages; current installed metadata includes both partitions and reports `dev:true`.
- Package identities, versions, direct/transitive Core consumers, and per-package script/plugin/autoload indicators are listed in the Production Build Profile appendix.

**Existing approvals to preserve:** OD-P04-COMPOSER-01; unchanged development Composer workflow; no silent dependency removal.

**Proposed decision:** Approve an explicit package-set manifest listing every direct production requirement and the full transitive locked closure. Resolve `laravel/tinker` explicitly. The conservative proposal is to keep it in the candidate set while it remains in root `require`; moving or excluding it requires explicit approval and a matching manifest/lock change.

**Alternatives:** (a) Keep Tinker as a direct production requirement; (b) reclassify it into an approved development-only production profile; (c) remove it from the production package set. Options (b) and (c) must not be implemented by deleting a package from a copied manifest or by leaving the lock/installed graph inconsistent.

**Risks:** Keeping Tinker may include a developer console in production. Excluding it without proving the resulting root and transitive graph may remove a required package or invalidate lock consistency. The existing root manifest is not production compliant under OD-P04-COMPOSER-01.

**Owner authorization requested:** Select the production package set and explicitly decide Tinker. Authorize any dependency reclassification only as a coherent production manifest/lock change; root development files remain unchanged unless separately authorized.

**Dependencies and consequences:** This decision is prerequisite to the build mode, production manifest/lock, Vendor graph, and generated autoload map. The Runtime-to-Audit Logs source/lock edge mismatch must be resolved through the authorized graph process before the selected graph can be accepted.

### 2. OD-P04-BUILD-02 - Production Composer installation mode

**Verified facts and evidence:** The current install is `dev:true` and contains all 36 `packages-dev` entries. Current generated PSR-4 metadata includes root/Core test namespaces and Project Generator mappings; `autoload_files.php` includes development-package files, including Mockery, Collision, PHPUnit, and PsySH. No non-dev installation was produced or tested.

**Existing approvals to preserve:** The development Composer workflow is unchanged. OD-P04-COMPOSER-01 still denies production scripts/plugins and does not itself approve `dev:false` or `--no-dev`.

**Proposed decision:** Evaluate `--no-dev` as the production mode after the owner approves item 1. Require the resulting installed package set and generated loaders to match the approved manifest/lock profile. This is a proposal, not command authorization.

**Alternatives:** (a) `--no-dev`; (b) another explicit package-selection mode with a separately approved graph. Retaining the current `dev:true` graph is not production evidence.

**Risks:** A no-dev selection can omit a package later required at runtime if the dependency declarations are wrong. Build flags `--no-scripts` and `--no-plugins` only suppress execution; they do not remove forbidden metadata from the resulting artifact. The current Runtime edge mismatch and verifier graph-validation gap prevent relying on package counts alone.

**Owner authorization requested:** Approve the exact mode and package set together. Separately authorize any Composer build; this decision package does not authorize it.

**Dependencies and consequences:** Requires item 1, coherent production Composer inputs, graph enforcement, and a production loader check. No production `dev` value is asserted until actual candidate evidence exists.

### 3. OD-P04-BUILD-03 - Production composer.json and composer.lock strategy

**Verified facts and evidence:** The root development manifest has scripts and two enabled plugin grants. OD-P04-COMPOSER-01 requires a separately prepared production manifest while preserving the development workflow. The current lock has a `content-hash` for the current root manifest; its compatibility with a future production manifest has not been established. The workspace Runtime manifest and lock differ on the Audit Logs requirement edge.

**Existing approvals to preserve:** No root `composer.json`/`composer.lock` edits, Composer execution, package installation, or Vendor sync is authorized by OD-P04-COMPOSER-01 or this package.

**Proposed decision:** Use a separate, version-controlled production manifest and matching lock, with the production package set/mode, deny-all Composer policy, and no silent dependency changes. Approve canonical filenames and their source-maintenance/review process before creation. Revalidate lock coherence and the exact installed graph using an authorized controlled build.

**Alternatives:** (a) Separate production manifest/lock pair while leaving development files unchanged; (b) use a generated temporary manifest/lock in a controlled build directory, with an owner-approved reproducible source and persistence/review process; (c) modify root Composer files. Alternative (c) conflicts with preservation of the development workflow and requires separate authorization; copying the root manifest and deleting fields is not a valid graph proof.

**Risks:** An unmatched manifest/lock makes resolution non-reproducible or stale. A copied-and-sanitized manifest can hide dropped requirements without a matching resolved graph. A temporary-only manifest may be difficult to audit unless its source and digest are retained.

**Owner authorization requested:** Choose the strategy, canonical names/location, review/maintenance authority, and authorize the narrowly scoped manifest/lock preparation plus Composer build as separate operations.

**Dependencies and consequences:** Requires decisions 1 and 2, the Runtime source/lock edge resolution, the verifier improvements identified in the Production Build Profile, and a build environment/version record. It does not authorize changing current root Composer files or Vendor.

### 4. OD-P04-COMPOSER-01 enforcement-evidence clarification - pending, no exception

**Verified facts and evidence:** OD-P04-COMPOSER-01 says production release artifacts contain no Composer scripts. The root manifest contains eight nonempty script event sections. Twenty-four installed vendor dependency manifests contain nonempty `scripts` sections (20 in the lock `packages`, 4 in `packages-dev`). Composer did not execute these dependency package scripts in this assessment. The existing verifier rejects nonempty root production scripts but does not inspect every vendored package `composer.json` for script declarations. The current root allowlist has two enabled plugin grants, both targets absent from the current lock and installed set. The installed set has no Composer-plugin type/class markers.

**Existing approvals to preserve:** DENY ALL â€” NO EXCEPTIONS remains controlling. No dependency script is silently exempted, removed, or rewritten by this proposal.

**Pending clarification:** OD-P04-COMPOSER-01 remains literal DENY ALL — NO EXCEPTIONS for root and vendored dependency scripts, enabled plugins, and plugin-defined autoload metadata. The current verifier does not establish that vendored package manifests contain no scripts; 24 current installed package manifests have nonempty `scripts`. The owner must authorize a compliant evidence and package-source path that meets the unchanged rule. No root-only interpretation or vendored-script exemption is proposed.

**Alternatives:** (a) Keep candidate production verification blocked until an approved dependency/distribution source meets the literal artifact-wide rule; (b) approve a compliant upstream/package-source selection and verification method that produces an artifact meeting that same rule without silently mutating dependencies or Vendor. No option exempts scripts, plugins, or plugin autoload metadata.

**Risks:** Under (a), the current dependency set may not be usable without a compliant package source/distribution decision. Under (b), an imprecise implementation could let scripts execute from the root or hide noncompliant metadata. Either ambiguity blocks production policy acceptance until resolved.

**Owner authorization requested:** Record the compliant path and acceptance evidence for the unchanged literal rule, and separately authorize any verifier/package-source work. Do not authorize direct edits to Vendor as a shortcut.

**Dependencies and consequences:** This decision blocks P04-02C acceptance and candidate production verification. The selected policy must be reflected in tests that inspect the actual artifact, not only its root manifest.

### OD-P04-BUILD-04 — Dependency closure and generated Composer loader verification

**Status:** **PENDING OWNER DECISION**. Current verifier evidence covers installed/locked package identity, version, and type sets, but does not establish root requirement closure, package constraint satisfaction, source-to-lock `require` equality, or semantic correspondence of generated loader maps to the approved graph. The Runtime/Audit Logs edge is a concrete mismatch; current generated maps include development test and Project Generator paths.

**Exact decision requested:** Approve acceptance evidence requiring complete fail-closed dependency-edge/constraint closure and generated loader equivalence against the selected manifest, lock, installed package set, and build mode. **Recommended option:** Require focused missing/extra/mismatched/altered edge and loader tests tied to exact candidate identity. Relying on signed loader hashes alone does not prove semantic graph consistency. This depends on OD-P04-BUILD-01 through -03. Verifier/test implementation requires separate implementation authorization; none is granted here.

### 5. OD-P04-BUILD-05 - Production source allowlist and application artifact assembler

**Verified facts and evidence:** No application-level release assembler/full source allowlist was found. `prepareProductionArtifact()` copies supported files outside its explicit exclusions; it does not apply nested package `.gitattributes`. Root export-ignore rules do not define a complete application release. A raw monorepo copy can therefore retain nested Core test/development files. The existing `build-composer-distributions.mjs` creates package snapshots and is not an application release assembler.

**Existing approvals to preserve:** R1-04 acceptance is package-local Runtime export evidence only. It does not establish application artifact acceptance. Preserve the complete-inventory/fail-closed contract and the rule that development/test artifacts, local environment files, backups, and unapproved files are excluded.

**Proposed decision:** Approve an explicit application-level source allowlist and a corresponding assembler contract. Define required app entrypoints, source/config/routes, Core/Runtime package placement, generated Composer/Laravel files, forbidden paths, and how every retained/omitted path is verified against the actual artifact. Do not treat the current helper's broad supported-file copy as that allowlist.

**Alternatives:** (a) Assemble from an approved clean application source/export tree with already resolved vendor packages; (b) add a dedicated application release assembler that constructs a curated root from reviewed source roots and the verified dependency set. Package-local `.gitattributes` can remain for package exports, but cannot substitute for either application-level option.

**Risks:** An allowlist that is too broad leaks tests/dev tooling/secrets; one too narrow omits required runtime files. An assembler that copies files without exact artifact inspection cannot evidence R1-04/P04-02C inclusion/exclusion criteria.

**Owner authorization requested:** Approve the source roots/path policy and retained-file requirements. Separately authorize implementation of the assembler and disposable artifact tests. This decision package does not authorize implementation or artifact creation.

**Dependencies and consequences:** Requires decisions 1â€“4, canonical artifact structure, and complete verifier behavior. It must be tested on disposable artifacts before any real candidate preparation.

### 6. Existing approved signer/Trust Set boundaries; operational authorization pending

**Verified facts and evidence:** Existing owner approval requires role-based signing authority separate from runtime; protected operator-controlled Trust Set outside the release; runtime read-only access; independent integrity verification; no manifest-selected trust path; operator-controlled rotation/revocation; separate deployment/runtime identities. The helper uses canonical schema-v2 inventory and RSA-3072/SHA-256, with caller-supplied signing material. `source_revision` is nullable in the helper. No production key, Trust Set, candidate signature, or host evidence is established.

**Existing approvals to preserve:** Do not name or infer individual custodians; keep signing private keys outside repository/runtime; never treat a valid release signature as plugin activation/execution authority. The existing role, custody, rotation, and environment-separation policies are not reopened.

**Proposed decision:** Retain the approved role model and require, before production signing, a separate environment-specific authorization package naming accountable operators through the approved governance process, approved key ID/public-key fingerprint, protected Trust Set version/digest delivery channel, release identity authority, and proof of runtime/deployment identities and permissions. Require a concrete source revision in production provenance despite the helper's current nullable field.

**Alternatives:** Continue to defer production signing and keep P-04 NO-GO; or authorize a bounded production signer/Trust Set provisioning and verification exercise after candidate and host prerequisites pass. Test keys remain fixture-only under either option.

**Risks:** Signing before independent graph/inventory verification binds an untrusted or incomplete artifact. A Trust Set selected from inside the release defeats independent trust. Missing host identity/permission evidence can invalidate the assumed separation. A null source revision weakens provenance and reproducibility evidence.

**Owner authorization requested:** Confirm the production operational authorization/evidence package and authorize key creation/use, Trust Set provisioning, active identity/pointer verification, and host validation only as distinct gated operations. No such operation is authorized by this decision package.

**Dependencies and consequences:** Requires an approved profile, coherent verified candidate, complete inventory/graph checks, independent signer/trust custody, and required host/P-06 evidence. It does not authorize signing, Trust Set changes, deployment, release switching, or recovery.

Build-profile revision and mandatory source-revision binding are separately tracked as **OD-P04-BUILD-06**, PENDING OWNER DECISION. The approved signer/Trust Set role boundaries remain unchanged; no production signing operation is authorized.

## Decision status summary

| Topic | Status after this package |
|---|---|
| OD-P04-COMPOSER-01 deny-all policy | **APPROVED; unchanged** |
| Six P04-02B-R4 authority boundaries | **APPROVED; unchanged** |
| Production package set / Tinker | **AWAITING OWNER DECISION** |
| Production Composer mode / `--no-dev` | **AWAITING OWNER DECISION** |
| Production manifest/lock strategy | **AWAITING OWNER DECISION AND SEPARATE IMPLEMENTATION AUTHORIZATION** |
| No-scripts scope for vendored manifests | **AWAITING OWNER CLARIFICATION; FAIL CLOSED** |
| Application source allowlist/assembler | **AWAITING OWNER DECISION AND SEPARATE IMPLEMENTATION AUTHORIZATION** |
| Production signer/Trust Set operations | **POLICY APPROVED; OPERATIONAL AUTHORIZATION/EVIDENCE PENDING** |
| Dependency closure and generated loader verification | **OD-P04-BUILD-04 — PENDING OWNER DECISION** |
| Profile revision and source-revision binding | **OD-P04-BUILD-06 — PENDING OWNER DECISION** |

No owner decision is recorded or implied by this package. Once the Owner records OD-P04-BUILD-01 through -06 and any enforcement clarification under OD-P04-COMPOSER-01 §16.1, proceed only with the approved bounded P04-02C work. Preserve the R4 sequence.

## Status and safeguards

R1-03 remains implemented/not accepted; R1-04 local artifact acceptance passed, production acceptance unestablished; R1-05 remains IN PROGRESS/not accepted; P04-02C remains NOT ACCEPTED; P04-02D/E remain NOT ACCEPTED with hosted CI pending; N18 remains BLOCKED; P-04 remains NO-GO; plugin activation/execution remain disabled. This package does not claim production build readiness or P-04 acceptance.

No Composer, Vendor, database/migration, signing, Trust Set, deployment, permission, or Git-history operation is authorized or performed by this document.

### Owner decision update — 2026-11-30

The owner approved OD-P04-BUILD-01 through OD-P04-BUILD-06 as recorded in [Owner Decision Register §17](phase17-consolidated-owner-decision-register.md#17-production-build-decisions--owner-approved-2026-11-30) and summarized in the [Owner Approval Sheet](phase17-production-build-owner-approval-sheet.md). This supersedes the package's prior pending status for those six decisions only. The OD-P04-COMPOSER-01 enforcement-evidence clarification remains pending; its literal DENY ALL — NO EXCEPTIONS policy is unchanged. The approvals do not authorize Composer, manifest/lock changes, Vendor work, candidate assembly/signing, or deployment.
