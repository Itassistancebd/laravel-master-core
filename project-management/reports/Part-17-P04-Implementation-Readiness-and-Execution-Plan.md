# P-04 Implementation Readiness and Execution Plan

**Date:** 2026-12-02  
**Scope:** Read-only source and decision assessment; this report is the sole workspace change.  
**Verdict:** **CONDITIONALLY READY — BLOCKERS REMAIN.** **Implementation is NOT AUTHORIZED by this task.** P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.

## 1. Executive summary and current status

**VERIFIED:** The signed-release verifier and pre-autoload entrypoints already exist, and the bootstrap provider guard already filters plugin-shaped packages. They do **not** implement the newly approved exact provider classification, signed artifact validation, or authenticated digest handoff. Current `composer.json` uses `dont-discover: []`; the guard retains ordinary providers without an approved classification. This is the implementation gap, not evidence that the approved architecture was executed. An actual production `--no-dev` candidate, signed classification and loader-set qualification do not exist in the inspected evidence.

**RECOMMENDATION:** Authorize a separate, bounded source-and-isolated-test implementation only after agreeing the exact artifact schema described below. Keep production build, signing and deployment separate. No approval recorded here is changed.

## 2. Authoritative owner baseline

**VERIFIED:** `docs/architecture/phase17-consolidated-owner-decision-register.md` §§24–25 controls. §25 approves T-01–T-09, superseding older OPEN/DEFER wording for their topics in §24 and the earlier decision-document revisions. `project-management/decisions/P04-Provider-Metadata-Policy.md` approves Option C, exact identity, fail-closed behavior and no automatic plugin registration. `P04-Trusted-Core-Dependency-Classification.md` records ten individual Core approvals, the exact-name `itassistance-bd/laravel-master-core-plugin-runtime` Core exception, approved third-party outcomes, conditional `laravel/passkeys`, opt-in CRUD and conditional Tinker. `P04-Release-Classification-Contract.md` §16 reflects T-01–T-09; its earlier §3 example includes a per-package `environment`, now superseded by §25.4. `project-management/reports/Part-17-P04-Technical-Architecture-Resolution.md` is a design basis, with its formerly proposed items now owner-approved in §25. `Part-17-P04-Owner-Decision-Package.md` and `Part-17-P04-Provider-Metadata-Source-Compatibility-Review.md` are historical context, not later approval. `Part-17-P04-Metadata-Only-Negative-Security-Audit.md` documents residual route/cache and test gaps, not P-04 acceptance.

**VERIFIED authorization boundary:** architecture and package classification decisions are approved; no source implementation, test execution, production build, signing, deployment or plugin activation is authorized by those approvals or this planning task.

## 3. Source inspection findings and release verifier architecture

**VERIFIED — entrypoints:** `public/index.php` and `artisan` call `MasterCoreReleaseIntegrityVerifier::verify()` before Composer autoload. On failure they return HTTP 503 or exit 78. They expose only verification status and verified release ID as constants. `bootstrap/app.php` creates Laravel, verifies the installed guard class path/implementation ID, then invokes `PluginProviderMetadataGuard::validateAndRefresh()` before returning the app. This is the existing pre-provider-registration integration point. Alternate direct `vendor/autoload.php` plus `bootstrap/app.php` invocation and other entrypoints still require explicit bypass testing; direct bootstrap has no release-result provenance argument today.

**VERIFIED — verifier:** `bootstrap/release_integrity.php` defines standalone `MasterCoreReleaseIntegrityVerifier` and `MasterCoreReleaseIntegrityResult`; the result currently has `status`, `code`, `releaseId` only. `verify()` checks process release identity and active pointer, external pinned Trust Set, canonical signed manifest and RSA signature, sorted inventory, file SHA-256/size, required/optional artifacts and Composer security metadata. `REQUIRED_ARTIFACTS` omits `bootstrap/core-dependency-classification.json`. `validateCompleteInventory()` enforces required presence; `validateProductionComposerGraph()` reads authenticated root manifest, lock and installed inventory, rejects duplicate JSON keys and disallowed plugin/script/autoload metadata, and compares installed names/versions/types against lock entries. `canonicalJson()` and `hasDuplicateJsonKeys()` are existing reusable functions. The current graph check allows `installed.dev === true` and includes `packages-dev` in that case; approved production `dev:false` and stricter reference/dependency closure rules need implementation. The verifier retains verified artifact hashes internally but discards them from its public result.

**VERIFIED — guard:** `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php::validateAndRefresh()` rereads `vendor/composer/installed.json` and root `composer.json` without checking verified hashes or release identity. It excludes packages matching its plugin predicate, retains ordinary Laravel provider metadata and atomically replaces `bootstrap/cache/packages.php` when needed. It checks cache target path safety. `composer.json` currently has `extra.laravel.dont-discover: []`; this is not an independent provider denial. A production classification check must happen before the guard writes `packages.php` and before Laravel registers package providers. `PluginRuntimeServiceProvider` is a later provider and cannot secure earlier discovery by itself.

**VERIFIED — duplicate predicates:** `bootstrap/release_integrity.php::isPluginPackage()`, `PluginProviderMetadataGuard::isPluginPackageCandidate()` and `IsolatedPluginPackageDiscovery::hostComposerVersions()` each encode a similar name/type rule. They are not literally one implementation. The verifier intentionally runs without autoload, so a shared runtime function is not automatically available; approved T-06 can be met by one normative predicate definition plus generated/equivalent copies pinned by golden-vector tests, or an independently reviewed dependency-free pre-autoload policy file if added to the signed inventory. That transport choice is an implementation detail; every copy must agree and preserve the exact-name Runtime exception.

## 4. Classification artifact design

**RECOMMENDATION subject to separate source authorization:** Use only `bootstrap/core-dependency-classification.json`, add it to `MasterCoreReleaseIntegrityVerifier::REQUIRED_ARTIFACTS`, and validate after signed manifest/inventory/Composer bytes have passed. Missing required artifact is `inventory_incomplete`; digest/signature failures retain existing release codes; semantic invalidity receives fixed `classification_*` codes. No fallback from failed classification to development or warning mode.

**Proposed schema v1 contract:** canonical UTF-8 JSON object with exact top-level keys `schema_version`, `release_id`, `build_identity`, `scope`, `composer_manifest_sha256`, `composer_lock_sha256`, `installed_inventory_sha256`, `packages`. `schema_version=1`, `scope="production"`; `packages` is an exact-name map whose values contain exact `version`, normalized source/dist `reference` according to the installed/lock record, and a sorted unique `providers` list of exact FQCNs. Where the approved package decision imposes a condition, use an explicitly validated classification code or condition identifier, not a wildcard or free-form grant. In particular, the Runtime package is an exact-name `core_dependency` exception, `laravel/passkeys` is accepted only with the Fortify transitive edge, CRUD Engine only when actually included under the opt-in profile, and Tinker only when included with its developer-console risk recorded in release review metadata. The exact field names and reference normalization must be frozen against real Composer metadata before coding; §25 approves required bindings, not this precise JSON shape. Do not add the superseded per-package `environment` field.

**Required validator behavior:** reject duplicate JSON keys before decode, noncanonical encoding, unknown fields, invalid lowercase Composer names, duplicate package/provider names, empty or malformed FQCNs, unsorted or repeated sets where canonical order is required, wildcard keys, plugin-shaped packages (except exact Runtime Core exception), and nonapproved classification values. The package map must be set-equal to the installed provider-bearing set; its provider lists must be set-equal to `extra.laravel.providers`. Verify package identity, version, reference and dependency closure against signed production manifest/lock/installed bytes. `dev:false` is mandatory and no `packages-dev` package may enter the installed production set. `APP_ENV` cannot confer trust. A file edit after signing fails SHA-256 validation before semantic parsing. The artifact is release inventory data, never a Trust Set or independent signing authority.

## 5. Canonical classification and verified evidence channel

**RECOMMENDATION:** Keep policy enforcement in the pre-autoload verifier and pre-registration guard, with a single documented predicate and shared fixture vectors across verifier, guard and isolated discovery. Do not place the only policy check in a Laravel service provider. `MasterCoreReleaseIntegrityResult` should expose a non-secret, immutable evidence object only for `production_verified`: release ID, build identity, verified classification/manifest/lock/installed SHA-256 digests and status. `public/index.php` and `artisan` should transmit it through a controlled bootstrap handoff; `bootstrap/app.php` must require authenticated evidence in production and the guard must compare its actual read bytes with those digests using constant-time equality before manifest refresh. A direct-bootstrap path with absent evidence fails before any provider metadata write. Development's `non_production_unverified` state preserves plugin exclusion but must never be treated as production classification approval. Stale identity, missing fields, changed bytes or inaccessible evidence fail closed with fixed codes, no secrets or raw metadata in output.

**VERIFIED limit:** The current result and entrypoints do not carry these digests. The guard reread is currently unauthenticated. The proposed channel must prevent a caller from manufacturing a `PRODUCTION_VERIFIED` status constant without a matching verifier result; exact transport and process-lifetime/TOCTOU handling require implementation review and negative tests.

## 6. Laravel enforcement and dependency evidence

**RECOMMENDATION order:** release verifier authenticates pointer, Trust Set, manifest and all required files; validates production Composer graph and classification; entrypoint transmits bound evidence; Composer autoload loads only signed graph; `bootstrap/app.php` validates installed guard identity and evidence; guard checks bytes and classification before `PackageManifest` refresh; only then may Laravel package providers register. Preserve `dont-discover` as defense in depth, without treating it as the primary guard. Audit every HTTP/CLI/worker/direct-bootstrap entrypoint and cached package manifest path. A failed guard must not leave a newly written provider manifest or continue provider registration.

**VERIFIED workspace/dependency snapshot (not production parity):** `composer.json` root `require` includes ten `example/laravel-master-core-*` packages, Runtime, Tinker and framework; CRUD Engine is currently present despite being opt-in. `packages/core/plugin-runtime/composer.json` requires Audit Logs `^0.1.0`; `composer.lock` also records that Runtime→Audit Logs edge, while the owner register §25.10 still lists edge reconciliation as unresolved, so neither this read-only snapshot nor an older report establishes qualified installed parity. `composer.lock` has 111 `packages` and 36 `packages-dev`; local `vendor/composer/installed.json` has 147 packages and `dev:true`. These are distinct workspace, lock and local installed views, not a `--no-dev` candidate. The inspected installed inventory declares providers for the ten Core packages, Runtime, Fortify, Passkeys, Sanctum, Tinker, Carbon and Termwind. `composer.lock` records Fortify→Passkeys `^0.2.0`; conditional approval is in owner register §25.5. Root `require-dev` includes Faker, Pail, Pint, Sail, Mockery, Collision, PHPUnit and Project Generator. No production install, signed release or production loader set was observed.

## 7. Ordered implementation roadmap (proposal only)

Each stage requires separate implementation authorization. Source paths are expected scope, not an instruction to edit now. Positive/negative tests below are proposed, not passed.

| Stage | Objective and expected files | Reuse / security invariant | Acceptance, failure and rollback |
| --- | --- | --- | --- |
| 0 — Baseline | Pin reviewed revisions of `bootstrap/release_integrity.php`, `public/index.php`, `artisan`, `bootstrap/app.php`, guard, discovery, root/package Composer manifests and relevant tests; document exact installed graph. | Read-only current result, graph and guard. No workspace overwrite. | Evidence snapshot and drift check. Any mismatch stops. Rollback: no changes. |
| 1 — Schema and validator | Add a bounded classification validator in `bootstrap/release_integrity.php` or a signed, dependency-free bootstrap file; propose schema fixture files under `tests/Unit/`. | Reuse canonical JSON, duplicate-key and path checks. Exact names and closed fields. | Positive exact set; negative missing/unknown/duplicate/wildcard/plugin-shaped/provider mismatch. Fixed codes. Revert only newly authorized source in a controlled future task. |
| 2 — Verifier evidence | Extend `MasterCoreReleaseIntegrityResult`, `REQUIRED_ARTIFACTS`, `verify()`, and `tests/Unit/ReleaseIntegrityVerifierTest.php`. | Signed inventory, digest/signature and external Trust Set unchanged. | Positive bound digests/identity; negative missing artifact, tamper, stale IDs and graph mismatch. No verified result on failure. |
| 3 — Canonical classification | Update verifier predicate, `PluginProviderMetadataGuard.php`, `IsolatedPluginPackageDiscovery.php`; add shared golden vectors and guard unit tests. | One normative predicate; exact Runtime exception; no wildcard. | Positive approved providers; negative unclassified/plugin-shaped/identity drift. Stop before cache write on failure. |
| 4 — Bootstrap enforcement | Update `public/index.php`, `artisan`, `bootstrap/app.php`, guard and focused bootstrap tests. | Pre-autoload verification; no plugin PHP. | Positive verified handoff; negative direct-bootstrap, missing/stale/tampered evidence. HTTP 503/CLI 78 or fixed boot failure; no provider registration. |
| 5 — Graph consistency | Tighten `validateProductionComposerGraph()` and classification comparison; inspect rather than mutate `composer.json`, lock and installed inventory in this stage. | Signed bytes, `dev:false`, no packages-dev, exact version/reference and closure. | Positive isolated production-shaped fixture; negative mismatch, Passkeys condition, CRUD opt-in and Tinker inclusion. No trust from local `dev:true`. |
| 6 — Security regression | Extend `tests/Unit/ReleaseIntegrityVerifierTest.php`, guard tests, isolated-discovery tests and safe feature tests after separate test authorization. | Existing release, route/cache and metadata-only boundaries. | T-01–T-16 plus entrypoint/cached-manifest cases pass with exact failure codes. Stop on unsafe fixture/bootstrap side effect. |
| 7 — Production candidate qualification | Separate authorized build/release evidence task; actual target manifest, lock, installed set and loader-set checks. | Approved `--no-dev`, exact release identity. | Blocked pending build authorization. Failures quarantine candidate; never patch signed bytes in place. |
| 8 — Build and signing | Separate production build, artifact signing, independent review and release-switch approval. | Existing signer and Trust Set only. | Blocked pending explicit build/signing/deployment authorizations. Any failed signature/verification stops publication; retain prior known-good release. |

## 8. T-01–T-16 security test mapping

**RECOMMENDATION:** Extend `tests/Unit/ReleaseIntegrityVerifierTest.php` (R), the existing `PluginProviderMetadataGuardTest.php` (G), `IsolatedPluginPackageDiscovery` tests (D), and a focused bootstrap entrypoint fixture (B) only under later test authorization. Historical source review (`Part-17-P04-Provider-Metadata-Source-Compatibility-Review.md` §10) supplies scenario names, not passing classification evidence. Each row requires an actual passing assertion of the stated fixed failure or accepted provider set.

| Case | Threat / expected result | Stage / test location and evidence |
| --- | --- | --- |
| T-01 | Approved Core exact provider set retained | 1,3,6 / R+G: signed fixture and exact cached set |
| T-02 | Unclassified provider package rejected | 1,3,6 / R+G: `classification_missing_package`, no cache write |
| T-03 | Unclassified package without providers allowed | 1,6 / R+G: absent entry, no provider admitted |
| T-04 | Duplicate package key/name or provider rejected | 1,6 / R: duplicate-key/package/provider fixed code |
| T-05 | Listed/installed provider conflict rejected | 1,5,6 / R+G: set mismatch, no write |
| T-06 | Missing artifact rejected | 2,6 / R: `inventory_incomplete` |
| T-07 | Artifact tamper rejected before parsing | 2,6 / R: `artifact_digest_mismatch` |
| T-08 | Plugin package with provider cannot enter Core set | 3,6 / R+G+D: rejection and no instantiation |
| T-09 | Predicate drift across three sites rejected | 3,6 / R+G+D: common golden-vector corpus agrees |
| T-10 | Wildcard or vendor-wide classification rejected | 1,6 / R: invalid classification code |
| T-11 | Uppercase/path/non-exact identity rejected | 1,6 / R: invalid identity code |
| T-12 | Plugin-named Core listing rejected; Runtime exact exception preserved | 3,6 / R+G: both sides asserted |
| T-13 | Provider FQCN heuristic cannot bypass unclassified denial | 3,6 / R+G: arbitrary package rejected |
| T-14 | Unexpected dev package in production rejected | 5,6 / R: `dev:true`/packages-dev negative |
| T-15 | Passing classification never enables plugin execution | 4,6 / G+B: no plugin provider instantiated, `executionEnabled=false` |
| T-16 | Changed installed bytes after verification rejected | 2,4,6 / R+G+B: digest mismatch before cache write |

Additional required cases from approved T-05/T-09: Passkeys absent despite Fortify edge, Passkeys present without conditional exact classification, version/reference mismatch, production manifest or lock digest mismatch, dependency closure failure, release/build identity mismatch, direct-bootstrap bypass and forged evidence. Their failing and passing results must be recorded separately from historical test names. No test ran in this assessment.

## 9. Remaining blockers and evidence owners

| Blocker | Current evidence / unknown | Resolver and gate |
| --- | --- | --- |
| Production `--no-dev` build | Local installed inventory is `dev:true`; no production build seen | Separate build authority; blocks qualification |
| Candidate manifest/lock | Workspace root/lock only; production pair not generated | Build owner; blocks qualification |
| Signature verification | Verifier code exists, no signed production candidate evidenced | Release/signing authority; blocks final P-04 |
| Runtime→Audit edge | Workspace and lock show edge; owner register still calls reconciliation open; production installed graph not qualified | Dependency/release reviewer; blocks candidate qualification |
| Workspace/lock/Vendor parity | Local 147 installed equals 111+36 by count only; exact content/reference parity not established | Source/build reviewer; blocks qualification |
| Actual Laravel loader set | Guard source seen, no production boot/loader observation | Authorized candidate test; blocks final P-04 |
| Release/build identity binding | Current result lacks build ID/digest channel | Source implementation and test; blocks implementation acceptance |
| Independent security review | Negative audit identifies route/cache and provider classification gaps | Security reviewer plus independent P-04 matrix; blocks final P-04 |

**PARTIALLY VERIFIED:** The present code paths are feasible extension points. **UNVERIFIED:** exact production package graph, no-dev behavior, signed bytes and provider loader order in a candidate. The missing implementation is not itself a new owner architecture contradiction; §25 expressly requires this future work.

## 10. Rollback, failure and authorization

**RECOMMENDATION:** All production verification failures terminate before Laravel provider registration, with fixed codes and no fallback to unverified metadata. Build candidate changes stay isolated until independent verification. A failed candidate is withheld; previous known-good release remains selected. Rollback of an already signed release requires a separately authorized release-pointer operation, never file editing within a signed release. Do not use `APP_ENV`, cache age or lease expiry as proof of trust. Keep package and route caches non-executable for plugins throughout.

| Activity | Current status |
| --- | --- |
| Architecture T-01–T-09 | OWNER APPROVED — design only |
| Package classifications | FORMALLY RECORDED, with stated conditions |
| Read-only implementation planning and this single report | AUTHORIZED |
| Source implementation | NOT AUTHORIZED |
| Automated test execution | NOT AUTHORIZED |
| Production dependency build | NOT AUTHORIZED |
| Production manifest/lock generation | NOT AUTHORIZED |
| Signing or Trust Set change | NOT AUTHORIZED |
| Deployment/release publication | NOT AUTHORIZED |
| Plugin activation and execution | DISABLED |
| P-04 final approval | NO-GO |

## 11. Implementation readiness verdict and next owner decision

**CONDITIONALLY READY — BLOCKERS REMAIN.** The approved direction maps to concrete verifier, entrypoint, guard and test locations, but the exact schema/reference normalization, evidence transport and safe test scope must be made reviewable in a separately authorized implementation task. Stages 7–8 and final P-04 acceptance require independent production, signature, loader-set and security evidence. **Implementation is NOT AUTHORIZED by this task.** The next owner decision is a narrow authorization for stages 0–6 source changes and isolated tests, using the approved §25 contract and an exact file/test scope; it must explicitly exclude production build, signing, deployment, activation and execution.

## 12. Operational safety declaration

Only read-only file/configuration/dependency inspection and read-only Git-state inspection preceded creation of this report. No PHP script, application bootstrap, test, Composer command, database query, source/lock/Vendor change, cache publication, production build, release creation, signing, Trust Set change, deployment, plugin installation, activation or execution occurred. Existing workspace changes were preserved. This report is the only file created or modified in this task.
