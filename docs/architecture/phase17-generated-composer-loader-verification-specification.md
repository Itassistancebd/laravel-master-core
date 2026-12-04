# Part 17 — P04-02C Step 3: Generated Composer Loader Verification Specification

**Status:** Documentation specification only; implementation and Step 3 acceptance are not authorized or claimed.  
**Assessment date:** 2026-11-30  
**Project state:** P04-02C NOT ACCEPTED; P-04 NO-GO; P-06 pending; plugin activation and execution disabled.

## 1. Purpose and scope

Define how a future P04-02C verifier must establish that the generated Composer loader metadata in one exact production candidate is complete, canonical, consistent with the approved production dependency graph, and free of unapproved development/test paths. Inspection must treat files as inert bytes and metadata. It must never load an application autoloader, require a generated PHP file, execute package code, run Composer, or discover classes dynamically.

This document is subordinate to the canonical Part 17 security architecture, approved OD-P04-COMPOSER-01, approved OD-P04-BUILD-04, and the existing P04-02C internal step order. It defines requirements and tests; it does not select production package mappings, invent hashes, implement a parser, assemble a candidate, or advance Step 3 ahead of Step 2.

## 2. Existing evidence and current behavior

### 2.1 Verifier source

Read-only inspection of `bootstrap/release_integrity.php` found:

- `REQUIRED_ARTIFACTS` requires `vendor/composer/installed.json`, `autoload_real.php`, `autoload_static.php`, `ClassLoader.php`, `platform_check.php`, `autoload_classmap.php`, `autoload_files.php`, and `autoload_psr4.php`. `autoload_namespaces.php` and listed Laravel bootstrap caches are optional, but present files are included in the candidate inventory; the signed manifest contract records optional absences.
- `validateProductionComposerGraph()` reads required JSON metadata from candidate paths through the release file resolver and checks bytes against the inventory SHA-256. It recursively scans root and vendored Composer manifests and checks metadata forms and some plugin-reference patterns.
- It validates package lock/installed name, version, type and selected autoload metadata shape, and uses installed `dev` to select the locked package-name set. This is not dependency-constraint closure and does not validate all source/lock/install autoload equivalence.
- It applies `validStaticPhpArtifact()` and a plugin-reference scan to selected generated PHP artifacts: classmap, files, PSR-4, optional PSR-0 and Laravel bootstrap caches. The restricted token check is a syntax/token allowlist, not a semantic comparison of the generated maps to manifest-derived expected maps.
- The other required executable Composer loader files are inventory-bound, but this policy block does not parse them into semantic loader relationships. No generated loader file is required or executed by the verifier.
- Release path resolution rejects absolute/traversal/backslash forms, excluded paths, links/reparse redirection, unresolved/out-of-root paths, and inventory/hash inconsistencies. These are useful path and integrity controls; they do not prove the mapping's meaning.

The current source therefore provides inventory integrity and selected syntax/plugin-reference checks, not complete generated-loader verification. Existing tests include pre-autoload digest-tamper sentinel tests and generated-map plugin-reference rejection tests. The test fixture writes generated PHP as inert bytes; assertions verify rejection and that marker code did not run. They do not establish valid production Composer map equivalence.

### 2.2 Current development loader evidence

The production build profile records the current installed tree as `dev:true`. Text-only inspection of `vendor/composer/autoload_psr4.php`, `autoload_classmap.php`, `autoload_files.php`, `autoload_static.php`, and `installed.php` confirms development/test mappings and entries, including root `Tests\\`, Core package test namespaces/paths, Project Generator source and test paths, and development packages such as Mockery, Collision, PHPUnit, and PsySH. The profile records these observations and treats them as development-only evidence. This loader set is not a production baseline.

Generated files were inspected as text only. No Composer command, `include`, `require`, autoloader registration, or package-code execution occurred. No test was run for this specification.

### 2.3 Relevant test evidence

`tests/Unit/ReleaseIntegrityVerifierTest.php` contains cases for:

- Tampered generated loader bytes rejected before autoload, with a marker-file non-execution assertion.
- Tampered Laravel package/service manifests rejected before Laravel, with marker assertions.
- Plugin references in generated classmap and `autoload.files` metadata rejected before loader execution.
- Plugin reference checks against package Composer metadata.
- Required artifact omission and unexpected PHP/inventory paths.

These are useful fail-before-execution controls. They do not cover complete mapping derivation/equality, stale-but-internally-signed loader maps, or a coherent production loader. Prior reported test results are not repeated or extended by this documentation task.

## 3. Threat model

The candidate may contain attacker-controlled, stale, malformed, or merely development-mode metadata. Risks include:

1. A validly signed inventory binds files that do not correspond to the approved dependency graph.
2. PSR-4/PSR-0 maps point outside the candidate, into tests/dev tools, to a different package, or to a redirected path.
3. Classmap entries name missing, unexpected, duplicated, case-colliding, or out-of-scope classes/files.
4. `autoload.files` schedules unapproved eager PHP inclusion.
5. `autoload_static.php`, `autoload_real.php`, loader maps and package metadata disagree or are stale relative to the lock/install graph.
6. Development namespaces, test fixtures, Project Generator code, or dev package paths leak into production.
7. A crafted PHP loader executes during verification, or a path is redirected through symlink/junction/reparse behavior.
8. Ambiguous syntax, duplicate entries, unsupported metadata, read errors, or incomplete inputs are interpreted permissively.

The verifier is a data validator at a trust boundary. Artifact signature and digest checks establish byte identity relative to the supplied trusted manifest; they do not independently establish that a signed loader map is semantically safe. The verifier must not treat a valid signature as a substitute for graph-to-loader consistency.

## 4. Verification architecture

### 4.1 Inputs and stages

For one canonical candidate root, the future implementation must obtain and validate, in this order:

1. **Candidate identity and complete inventory:** trusted expected release identity, canonical signed inventory, every required file and declared optional absence, digest/size/type, and containment checks. Stop on `inventory_policy_unavailable` or any inventory ambiguity.
2. **Build identity:** production Build Profile identity/revision, source revision, production installation mode, platform facts, manifest and lock digests. All must match the expected candidate identity, not caller-supplied unrelated values.
3. **Dependency graph:** Step 2's approved closure result and exact root/package metadata; installed package set and `dev` value must agree with the selected production mode. Step 3 must consume this established graph, not independently guess package membership.
4. **Declared autoload model:** parse inert root production `autoload` and each installed package manifest's supported autoload fields; exclude `autoload-dev` from production expectations and reject disallowed or unsupported constructs under the approved policy.
5. **Generated metadata:** parse supported Composer-generated files using a deliberately constrained non-executing parser or a separately approved canonical evidence representation. Compare semantic maps and loader relationships with model from stages 2–4.
6. **Path and inventory resolution:** resolve every declared and generated target to canonical candidate-relative paths and prove each is a regular inventoried artifact owned by the expected root/package. Reject redirected paths, path traversal, case ambiguity, duplicate keys, and excluded/dev/test targets.
7. **Deterministic result:** emit bounded failure codes without absolute path disclosure. Any unsupported syntax, missing evidence, mismatch, read failure, stale identity, or ambiguous interpretation fails closed.

The implementation must enforce existing bootstrap ordering: verification occurs before application Composer autoload, Laravel bootstrap, maintenance PHP, package discovery, or plugin metadata consumers that might execute code. This task does not alter entrypoints.

### 4.2 Non-execution rules

- Do not `include`, `require`, `eval`, register, instantiate, or invoke anything in `vendor/autoload.php`, `vendor/composer/*.php`, package PHP, Laravel cache PHP, or candidate application code.
- Do not run Composer CLI, scripts, plugins, or package-defined commands.
- Do not use class reflection, `class_exists`, autoloader callbacks, package bootstraps, or dynamic class discovery to validate maps.
- Read candidate files as bounded bytes. JSON metadata may be decoded with duplicate-key detection. Generated PHP must be processed only by a static, constrained parser whose accepted grammar is explicit and tested; it must never be passed to PHP's execution engine.
- Reject any PHP construct outside the exact approved generated-file grammar, including dynamic expressions, function calls, variable-dependent values, includes, conditionals, assignments with effects, or unknown code. If Composer versions emit syntax outside this grammar, evidence and parser support must be reviewed before acceptance; do not relax to execution.
- Apply byte-size, nesting, entry-count, string-length, and time/resource bounds; oversized or adversarial data fails closed.

## 5. Metadata inventory and semantic checks

| Source/artifact | Required examination | Expected comparison |
|---|---|---|
| Production root `composer.json` | Inert JSON; `autoload` fields and production policy; root `autoload-dev` must not contribute production mappings. | Root maps normalized into canonical namespace/class/file records. Root path targets must remain in explicitly approved application source paths. |
| Every installed package `composer.json` | Recursive canonical root/vendor manifest enumeration; package identity must match graph owner; validate `autoload` and reject unexpected/unsupported fields. | Each package's production `autoload` contributes only to its package-owned paths; package `autoload-dev` never contributes. |
| `composer.lock` and approved Step 2 graph | Exact package identities, versions, references, dependency closure and selected mode. | Determines allowed installed packages and source manifests; no package membership may be inferred from a loader file alone. |
| `vendor/composer/installed.json` | Inert JSON, complete package set, `dev` flag, versions/types and metadata required by the graph policy. | Exact match to approved lock subset and installation mode, plus Step 2 closure. |
| `autoload_psr4.php` | Parse prefix-to-path arrays as data; validate prefix grammar, stable normalized keys and path arrays. | Exact canonical map equality with merged root/package production `autoload.psr-4`; not merely subset inclusion. |
| `autoload_namespaces.php` | If present, parse PSR-0 map; otherwise record and validate declared absence. | Exact equality with merged supported production PSR-0 declarations. Unexpected file presence or absence declaration mismatch fails. |
| `autoload_classmap.php` | Parse class-to-file mapping; validate class identifiers, canonical paths, ownership, uniqueness, file existence and inventory membership. | Exact equality with approved classmap expectations. Any optimized map must be consistent with source declarations and approved generation profile. |
| `autoload_files.php` | Parse ordered identifier-to-file list, preserving Composer's required ordering/identity semantics. | Exact equality with allowed production `autoload.files` from the dependency graph. Plugin-defined files and unapproved paths are forbidden under OD-P04-COMPOSER-01. |
| `autoload_static.php` | Statically parse generated prefix/classmap/files structures and base directory relationships. | Semantically agree with standalone maps and exact graph; reject drift between generated representations. |
| `autoload_real.php` | Never execute. Validate only an explicitly reviewed canonical loader template or approved identity/digest and static structural properties. | Class loader and map file references must be canonical and limited to the expected Composer output. Unsupported code is not accepted by digest alone unless the signing/build policy explicitly establishes that exact source and verifier rule. |
| `ClassLoader.php` | Never execute. Bind bytes to inventory; validate approved tool/generator identity and reviewed template/digest evidence if semantic behavior is in scope. | It must not be treated as ordinary map data. Exact implementation trust and Composer version are explicit evidence inputs. |
| `platform_check.php` | Never execute. Statically inspect or bind to reviewed template; ensure declared platform checks match approved platform facts and generated dependency graph. | No fabricated platform facts or unsupported checks. Platform truth requires separately recorded build environment evidence. |
| Laravel bootstrap caches (`packages.php`, `services.php`, config/events/routes) | Optional but inventoried/signed when present and absent-declared otherwise. Never execute while verifying. | Validate against an approved cache-generation policy and exact app/package identity; reject stale, undeclared, unapproved or mismatched caches. This is distinct from Composer map validation. |

### 5.1 PSR-4 and PSR-0

Normalize each namespace prefix according to the approved Composer compatibility target, preserving case where semantically required and rejecting duplicate/case-ambiguous keys. Each value must be a nonempty path list with deterministic ordering rules matching the selected Composer generation behavior. Resolve each directory under the candidate root; it must exist, be a directory, belong to the root or package that declared it, be inventoried through its files, and be allowed by the production source/package profile. Reject paths into `/tests`, test fixtures, dev tooling, Project Generator unless explicitly approved for production, excluded roots, sibling packages outside the candidate, absolute paths, traversal, symlinks, junctions, reparse points, and case collisions.

Generated maps must equal the merged expected production map, not merely contain allowed prefixes. Duplicate prefixes may not be silently merged if ownership/order is ambiguous. No expected map values are supplied by this specification.

### 5.2 Classmap

Each classmap key must be a valid unique class/interface/trait/enum identifier according to the approved parser rules; each value must resolve to exactly one inventoried regular PHP source file under its owning package or approved application source. Reject missing targets, duplicate class declarations/mappings, ambiguous casing, external paths, test/dev fixtures, stale entries, and extra entries. If optimized classmap output includes discoveries not directly derivable from declared classmap paths, the approved Composer generation identity and deterministic derivation rules must explain them; no runtime class scanning is allowed.

### 5.3 `autoload.files`

The effective ordered list is executable behavior after application autoload; verification must inspect it as data and never include targets. Every entry must be explicitly attributable to an allowed production root/package manifest and exact installed graph. Under OD-P04-COMPOSER-01, plugin-defined autoload references are forbidden; any otherwise permitted production file entry must still be explicitly approved by the policy/profile and path containment checks. Reject duplicate identifiers, missing/out-of-inventory files, test/dev files, unapproved bootstrap code, unknown owners, and generated list mismatch.

### 5.4 Generated relationships and development leakage

Cross-check standalone maps against `autoload_static.php`, `autoload_real.php` references, class loader files, `installed.php`/`installed.json` where supported, the lock graph and production manifest. A correct file digest proves only that bytes match the signed inventory; stale but signed maps must fail the semantic identity check.

Reject test paths and namespaces (root `Tests\\`, Core `...\\Tests\\`, fixtures), dev-only packages, Project Generator source/tests unless an explicitly approved production package decision makes a particular artifact required, local paths, workspace package source paths, and references absent from the production source/package allowlist. Do not infer allowance solely from a path appearing in Vendor or from a lock `packages` partition.

## 6. Evidence-binding contract

Loader verification result must bind, at minimum:

| Identity input | Binding rule |
|---|---|
| Candidate/release identity | Exact immutable release/candidate ID expected by the caller's trusted context; no inferred current pointer and no mutable alias alone. |
| Complete inventory | Canonical inventory digest plus each required loader artifact's path, type, byte size and SHA-256; all targets must be inventory members. |
| Production manifest | Exact candidate-relative `composer.json` digest and canonical identity; no copied/sanitized dev manifest accepted as production evidence. |
| Lock and graph | Exact lock digest and Step 2 complete-closure result identity/digest, including package names, versions, references, constraints, edges and selected package subset. |
| Installation mode | Explicit approved profile mode, matching `installed.json` `dev` value and selected lock subset; no assumption that `dev:false` is implied by a flag. |
| Build Profile | Approved profile ID, immutable revision and policy digest (OD-P04-BUILD-06 binding). |
| Source revision | Immutable source commit/tree identity for the exact candidate build; a branch name or user-supplied string is insufficient. |
| Platform facts | Exact PHP version, OS/architecture and required extensions/platform packages as measured by the authorized build environment; record source and method. |
| Installed dependency graph | Canonical graph result tied to the same manifest/lock/profile/mode/candidate. |
| Loader metadata | Per-file digests plus canonical semantic-map digest and parser/tool identity; include optional file presence/absence. |
| Verifier identity | Exact verifier source/build identity and policy version; parser identity only after OD-P04-VERIFIER-02 resolution. |
| Result/freshness | Deterministic success/failure, schema version, invocation identity, creation time, unique replay control and signer identity if/when attestation is authorized. |

Every digest and identity must derive from the candidate or independently trusted context, not from mutable candidate self-claims alone. Any missing, stale, mismatched, duplicate, unsupported or ambiguous field fails closed. Do not invent digest values, expected namespaces, package set, platform values, release ID, or production mapping in this specification.

## 7. Canonical path and filesystem rules

1. Accept only normalized relative paths using the verifier's canonical separator and no empty, `.` or `..` segments, NUL, drive, UNC, absolute, stream, or alternate-separator forms.
2. Resolve each component beneath the already established candidate root; compare canonical final path and expected root using platform-aware rules. Do not trust a string prefix as containment proof.
3. Reject symlinks, Windows junctions/reparse points, mount redirection where detectable, and any final target outside the root. Do not follow a redirect to inspect its destination.
4. Reject case-fold collisions and Unicode-normalization ambiguity under the target filesystem's semantics.
5. Require regular inventoried files for file maps and inventoried directories/owned subtree for directory maps. Reject device/special files and unreadable metadata.
6. Bound recursion and reject cycles. Do not traverse outside the explicitly supplied candidate root or search global Vendor/workspace trees for a “matching” target.
7. Recheck file identity/digest around reads to detect replacement races as far as the approved platform APIs allow; residual TOCTOU guarantees require host/platform evidence, not a local claim.

Windows symlink and junction behavior and Linux filesystem behavior require real platform-specific fixture evidence. Existing Windows fixture skips do not prove either platform behavior; hosted Linux evidence is not present.

## 8. Fail-closed result taxonomy (proposed)

The implementation must use the existing generic external error boundary and stable internal categories. Suggested categories for acceptance planning (final names belong to implementation review):

- `loader_inventory_incomplete`: required artifact absent, missing signed entry, or optional presence/absence conflict.
- `loader_identity_mismatch`: candidate, manifest, lock, profile, source, mode, platform, graph, or verifier binding differs.
- `loader_metadata_invalid`: malformed, duplicate-key, unsupported or unreadable source/generated metadata.
- `loader_map_inconsistent`: derived declarations and generated maps differ, including stale or altered maps.
- `loader_path_unsafe`: traversal, absolute/out-of-root target, symlink/junction/reparse, collision, excluded/dev/test path, or unowned package target.
- `loader_policy_violation`: forbidden plugin, eager file, test/dev namespace, unapproved package/source, or otherwise prohibited mapping.
- `loader_verification_unavailable`: required trusted Step 2 graph, parser identity, platform fact, or canonical evidence is absent.

These are design categories, not current verifier result codes. Public HTTP/CLI errors remain generic and disclose no absolute path, secret, or sensitive manifest detail. No fallback to “accept because signed,” no best-effort parsing, and no warning-only result is allowed.

## 9. Expected test matrix

All cases below are **specifications only**. Use disposable candidate fixtures and synthetic keys only if a separately authorized implementation task later allows tests. Parse loader files as bytes; prove package code and loaders were not executed using marker files or process instrumentation. Every case can be designed without running package code; none requires `include`/`require`. Filesystem redirection cases may be skipped only with a precise platform-capability reason and must be covered on a capable runner before platform acceptance.

| Case | Fixture input | Expected result / failure class | No package PHP execution required? |
|---|---|---|---|
| Valid PSR-4 mapping | One declared prefix, owned candidate directory, exact generated map and inventoried files | Accept mapping only when equal to derived graph; otherwise `loader_map_inconsistent` | Yes |
| Invalid PSR-4 mapping | Malformed prefix/value type or invalid path list | `loader_metadata_invalid` | Yes |
| Missing classmap target | Declared/generated class points to absent path | `loader_path_unsafe` or incomplete mapping failure | Yes |
| Unexpected classmap entry | Generated map includes undeclared class/file | `loader_map_inconsistent` | Yes |
| Forbidden `autoload.files` | Unapproved/plugin-defined/test file target | `loader_policy_violation` | Yes |
| Development-only namespace leakage | Add dev namespace/package mapping absent from production graph | `loader_policy_violation` | Yes |
| Test directory leakage | Map to root/Core `tests` or fixture tree | `loader_policy_violation` | Yes |
| Project Generator leakage | Add Project Generator source/test path without approved production membership | `loader_policy_violation` | Yes |
| Candidate inventory mismatch | Map target exists but is absent from signed inventory, or inventory hash differs | `loader_inventory_incomplete` / `loader_identity_mismatch` | Yes |
| Stale loader metadata | Correctly shaped/signed maps tied to prior manifest/lock/profile/candidate identity | `loader_identity_mismatch` | Yes |
| Altered loader metadata | Change map bytes without matching identity/digest | `loader_identity_mismatch` / inventory failure | Yes |
| Symlink redirection | Candidate mapping traverses symlink to outside root | `loader_path_unsafe`; verify outside target was not read | Yes |
| Windows junction redirection | Directory map traverses junction/reparse point | `loader_path_unsafe`; verify outside target was not read | Yes; requires capable Windows fixture host |
| Path traversal | `../`, absolute, drive, UNC, backslash or encoded ambiguous path | `loader_path_unsafe` | Yes |
| Duplicate/ambiguous mappings | Duplicate prefix/class, case collision, duplicate JSON key, order ambiguity | `loader_metadata_invalid` / `loader_map_inconsistent` | Yes |
| Malformed metadata | Invalid JSON or generated PHP outside approved static grammar | `loader_metadata_invalid` | Yes |
| Unreadable loader metadata | Controlled filesystem abstraction returns read failure | `loader_verification_unavailable`; generic outward error; no later bootstrap | Yes |
| Missing required generated files | Omit required map/loader file or claim wrong optional absence | `loader_inventory_incomplete` | Yes |
| Unexpected generated files | Add unlisted/unsupported generated map or unapproved extra loader | `loader_inventory_incomplete` / policy failure | Yes |
| Standalone/static map mismatch | `autoload_psr4.php` differs from static initializer map | `loader_map_inconsistent` | Yes |
| `autoload_real.php` unexpected code | Insert include/call/assignment/dynamic construct not in reviewed template | `loader_metadata_invalid` / policy failure | Yes |
| Marker non-execution | Give map/loader bytes executable side-effect payload | Reject as invalid and assert marker absent | Yes |

Each future test must state fixture identity and exact assertions. Positive tests must prove complete map equality and all target ownership/inventory checks, not merely a generic successful verifier result. Negative tests must prove deterministic internal failure class, generic public response, and bootstrap/autoload not reached.

## 10. Step 2 dependencies and authorization boundaries

| Work | Independent of parser selection? | Current status / boundary |
|---|---|---|
| Requirements, test matrix, threat model and evidence schema in this document | Yes | Completed as documentation. |
| Inspect current generated files as inert text and record dev leakage | Yes | Evidence recorded; no production expectation inferred. |
| Derive authoritative expected namespace/class/file maps | No | Depends on Step 2 closed graph, approved production manifest/mode, and actual candidate. |
| Compare `require` closure and validate package constraint satisfaction | No | Step 2, OD-P04-VERIFIER-02 parser decision, exact graph inputs, separate implementation approval. |
| Implement bounded loader parser and semantic comparison | Parser identity may be needed for shared evidence format | Separate implementation authorization; no code change authorized here. |
| Generate production Composer loader files | No | Requires separately authorized controlled Composer/build operation and coherent manifest/lock; prohibited in this task. |
| Candidate identity/signature binding | Design can be specified | Candidate and signing/attestation operations are separately protected; OD-P04-VERIFIER-04 remains deferred for CI/signer trust. |
| Windows/Linux filesystem acceptance | Test design can be specified | Requires capable local/hosted CI execution; no CI change or run authorized here. |
| Production host/runtime lifecycle | No | External host/P-06 evidence at its approved R4 position; not part of local Step 3 specification. |

### Dependency order preserved

```text
Step 1 artifact-wide Composer policy (implemented; fixture evidence recorded)
  -> Step 2 dependency constraint closure (parser/integrity decision + graph inputs)
  -> Step 3 generated loader verification (this specification; implementation/evidence pending)
  -> Step 4 approved application source allowlist and assembler
  -> Step 5 provenance and reproducibility
  -> Step 6 integrated production candidate verification
  -> Step 7 independent P-04 review readiness
  -> P-06 host/runtime acceptance at the later approved R4 position
```

This does not change the R4 order or permit Step 3 implementation before its Step 2 prerequisites.

## 11. Step 3 acceptance criteria

Step 3 must not be accepted until all criteria have direct evidence:

1. The complete production candidate and its identity/inventory are available and pass the canonical verifier; `inventory_policy_unavailable` is resolved through approved work, not bypassed.
2. Step 2 establishes exact dependency closure and an approved graph bound to manifest, lock, mode, Build Profile, source revision and platform facts.
3. Every required and optional generated Composer loader artifact is handled with explicit presence/absence rules and digest binding.
4. Inert production root/package autoload declarations are transformed into a deterministic canonical expected model; `autoload-dev` cannot enter that model.
5. PSR-4, PSR-0, classmap, `autoload.files`, static maps and generated loader relationships are semantically checked against that model and exact package ownership.
6. Development/test/Core fixture/Project Generator leakage and unexpected paths fail closed; every target is inventory-bound and contained under canonical candidate root.
7. No autoloader, generated PHP, application code, package PHP, scripts or plugins execute during verification; direct tests prove this.
8. Malformed, unreadable, missing, stale, altered, ambiguous, unsupported, redirected, unlisted and policy-violating inputs fail deterministically with generic external error behavior.
9. Focused fixture tests, PHP syntax/static checks, supported Windows and Linux filesystem evidence, and actual hosted workflow results are available where required; skips are reported and cannot be treated as PASS.
10. Independent review confirms evidence, while P04-02C/P-04/P-06 statuses remain distinct until their own full acceptance gates pass.

No criterion is met by this specification alone. No expected hash or production mapping is invented here.

## 12. Remaining risks and separate authorization

- Step 2 remains blocked by deferred parser identity/integrity and absent coherent production dependency inputs, including the Runtime-to-Audit-Logs source/lock mismatch.
- The reported `inventory_policy_unavailable` result still blocks complete candidate verification.
- Current development loader metadata leaks test namespaces, Project Generator paths, and dev-package `autoload.files`; no production loader exists.
- The current verifier's selected generated PHP check is syntactic/token-based and plugin-reference-oriented, not semantic graph/map equality.
- **Compatibility risk identified from source inspection:** the current generated map files contain Composer-generated `$vendorDir`, `$baseDir`, `__DIR__`, and path concatenation expressions. The current restricted token allowlist does not accept several such constructs. This means the current check may reject legitimate Composer-generated output; it must not be weakened by executing PHP. A separately authorized static grammar/template approach and Composer-version conformance evidence are needed.
- Production source allowlist and assembler remain later in the ordered P04-02C plan; a correct loader cannot justify shipping unapproved source paths.
- Signer, attestation trust, hosted CI, production Trust Set, Linux filesystem, immutable release, host permissions, workers/OPcache and P-06 evidence remain open.

This task authorizes documentation only. Any code/test implementation, Composer/build operation, package/Vendor change, CI configuration or run, signing/Trust Set action, database/migration, artifact assembly, deployment, permission change, activation/execution, or Git history/state operation requires separate applicable authorization and is not performed here.

## 13. References inspected

Repository inspection date: 2026-11-30.

- `docs/architecture/phase17-master-verifier-and-p04-02c-progression-assessment.md`
- `docs/architecture/phase17-p04-02c-gap-resolution-implementation-plan.md`
- `docs/architecture/phase17-production-build-profile.md`
- `docs/architecture/phase17-p04-final-readiness-report.md`
- `docs/architecture/phase17-plugin-security-execution-architecture.md`
- `bootstrap/release_integrity.php`
- `tests/Unit/ReleaseIntegrityVerifierTest.php`
- Text-only generated metadata: `vendor/composer/autoload_psr4.php`, `autoload_namespaces.php`, `autoload_classmap.php`, `autoload_files.php`, `autoload_real.php`, `autoload_static.php`, `ClassLoader.php`, `platform_check.php`, `installed.json`, `installed.php`.

No Owner Decision Register entry, R4 sequence, source, test, Composer/Vendor file, generated artifact, CI configuration, key, Trust Set, database, host, or Git history was changed.

The follow-on [Step 3.1 Static Parser Design](phase17-generated-loader-static-parser-design.md) compares parsing approaches and defines a restricted grammar, symbolic path bindings, and fail-closed behavior. It remains design only and does not resolve the Step 2 or implementation gates.

The [Step 3.2 Final Static Parser Contract](phase17-generated-loader-static-parser-contract.md) resolves the exact Composer preamble: `dirname(__DIR__)` and `dirname($vendorDir)` are accepted only as exact structural symbolic operations, never executed; arbitrary calls remain forbidden. Its per-file grammar profiles, hard input limits, symbolic path rules, and 18-case matrix refine this specification without changing Step 2 dependencies.
