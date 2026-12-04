# P-04 Stage 1 — Classification Artifact and Validator Implementation

**Date:** 2026-12-02  
**Verdict:** **PARTIAL PASS** — the schema/policy validator source is present; no PHP lint, test or runtime validation was authorized, and no production artifact was created.  
**Boundary:** Stage 1 only. Stages 2–5 were not started; Stages 6–8 remain separately gated. P-04 remains NO-GO and plugin activation/execution remain DISABLED.

## 1. Executive summary and authorization

**VERIFIED:** Owner Decision Register `docs/architecture/phase17-consolidated-owner-decision-register.md` §26 approves the P-04 source scope and Stages 0–5; the current task authorizes Stage 1 alone. Stage 0 PASS and its source/Git baseline are in `project-management/reports/Part-17-P04-Stage-0-Baseline-and-Preconditions.md`. Also read the current authorization package, readiness plan, technical resolution and three P-04 decision documents before editing. §25 supersedes the older per-package `environment` proposal and Passkeys DEFER entry.

**PARTIALLY VERIFIED outcome:** A dedicated standalone validator now defines a closed, deterministic classification document and exact approved provider policy. Static source inspection supports its fail-closed branches. It is not wired to the Release Integrity Verifier, carries no authenticated result and was not executed. The production classification artifact was deliberately not created because this workspace has `vendor/composer/installed.json` with `dev:true` and no verified production manifest/lock/reference set; copying current values would falsely imply qualified release metadata.

## 2. Source files changed

| Path | Change |
| --- | --- |
| `bootstrap/core_dependency_classification_validator.php` | **Created:** pure Stage 1 schema and policy validator with typed result and fixed error codes. It is not loaded by any entrypoint. |
| `project-management/reports/Part-17-P04-Stage-1-Classification-Artifact-and-Validator-Implementation.md` | **Created:** this report. |

No pre-existing source, test, decision, Composer, Vendor, cache or configuration file was modified. `bootstrap/core-dependency-classification.json` remains absent. Its approved path is a schema target, not an artifact generated from the unqualified local installation.

## 3. Artifact schema design

**RECOMMENDATION implemented as Stage 1 source contract, not authenticated evidence:** canonical UTF-8 JSON, schema version 1, exact top-level fields `build_identity`, `composer_lock_sha256`, `composer_manifest_sha256`, `installed_inventory_sha256`, `packages`, `release_id`, `schema_version`, `scope`. `scope` must be `production`; release/build identities are bounded identifiers; digests are lowercase 64-hex. No per-package `environment` field is accepted. `packages` is a map keyed by exact lowercase Composer package name. Each entry has exactly `classification`, `policy`, `providers`, `reference`, `version`. The package/provider set is determined by the actual provider-bearing installed inventory passed to the validator; the validator itself does **not** authenticate that input.

The two classifications are `core_dependency` and `third_party_dependency`. The policy field is pinned by exact package identity: `standard`, `runtime_exact_exception`, `crud_opt_in`, `fortify_required_transitive`, or `developer_console_risk`. Versions and source/dist references must be nonempty bounded tokens and equal the supplied inventory; their values are not invented or embedded in source. Stage 5 still must define authenticated source/dist reference normalization and dependency closure against the production lock. Provider FQCNs are exactly the individually approved FQCNs in register §§24.3, 24.5 and §25.5. Canonical encoding sorts object keys and preserves array order; duplicate JSON keys are rejected before decode. Unknown fields, noncanonical bytes and wildcard names fail.

## 4. Validator architecture and package policy

**VERIFIED source:** `MasterCoreDependencyClassificationValidator::validateFile()` returns `classification_missing` for absent artifact and `classification_invalid` for unsafe link, unreadable, empty or oversized file. `validate()` bounds bytes/decode depth, scans duplicate keys, enforces closed top-level and package-entry shapes, canonical JSON, exact approved-name policy, exact approved provider list, matching supplied version/reference/provider facts, and exact provider-bearing set coverage. It returns `MasterCoreDependencyClassificationResult` with `valid=false` and a fixed code on failure. On success the code is deliberately `classification_schema_valid_unverified`; this is not a signature, release verification, provider permission or execution authorization.

**VERIFIED owner policy encoded:** ten individually approved `example/laravel-master-core-*` packages; exact `itassistance-bd/laravel-master-core-plugin-runtime` Core exception; Fortify, conditionally approved Passkeys, Sanctum, Tinker, Carbon and Termwind. No prefix grants. CRUD must carry `crud_opt_in`; Tinker must carry `developer_console_risk`; Passkeys must carry `fortify_required_transitive` and cannot appear without Fortify in the same artifact. The exact Fortify→Passkeys dependency edge remains a Stage 5 authenticated graph check. An installed provider-bearing unlisted package fails `classification_missing_package`; a listed uninstalled package fails `classification_stale`; a wrong provider/version/reference/policy fails `classification_conflict`. A plugin-prefixed package name outside the exact Runtime exception fails `classification_plugin_forbidden`; all other unknown names fail `classification_unauthorized_package`. Malformed/duplicate/ambiguous content fails closed.

**PARTIALLY VERIFIED limitation:** the validator's inventory argument can be forged by any caller at this stage. Stage 2 must supply it only from verified release evidence, and Stage 4 must prevent unauthenticated consumers from treating a success result as trust. The Stage 1 result intentionally says `unverified` even when schema-valid.

## 5. Fail-closed and security invariant review

| Invariant | Stage 1 static assessment |
| --- | --- |
| No wildcard/prefix trust | **VERIFIED source:** exact policy map and name regex; no wildcard entry accepted. |
| Runtime exception exact-name only | **VERIFIED source:** only the one literal Runtime package receives `runtime_exact_exception`. |
| Duplicate/unknown/ambiguous input rejected | **PARTIALLY VERIFIED:** scanner and closed-key/canonical checks are present; no executed tests. |
| Conditional Passkeys/CRUD/Tinker metadata | **VERIFIED source:** fixed per-name policy values; graph/profile semantics remain Stage 5. |
| Every provider-bearing package classified | **PARTIALLY VERIFIED:** set comparison is implemented against supplied inventory, which is not authenticated yet. |
| No implicit execution permission | **VERIFIED source:** validator has no activation/execution operation and result code explicitly says unverified. |
| Signed release authenticity | **UNVERIFIED:** Stage 2 integration absent by design. |

The validator includes no Composer, Laravel, Vendor or database dependency. It has no `require`/`include`, no cache write and no entrypoint binding. It cannot itself assert P-04 readiness.

## 6. Static verification, tests and exclusions

**VERIFIED static inspection:** checked the new file's declared classes/methods, exact policy entries, schema fields, error-return paths, absence of verifier/entrypoint/guard modifications, and absence of the production artifact. Read-only `git status` showed only the new validator and this report as task-created paths, alongside existing work. The Stage 0 branch/commit/status counts are historical and were not assumed to remain current.

**UNVERIFIED execution:** No PHP lint, PHPUnit/Pest test, application bootstrap or Composer command was run; Stage 6 test execution is not authorized. Consequently parser behavior, UTF-8/canonical edge cases, scanner depth, Windows file semantics and exact error-code assertions remain untested. Proposed later tests: `tests/Unit/ReleaseIntegrityVerifierTest.php` for signed integration in Stage 2/6 and a new focused validator test under `tests/Unit/` for valid schema, missing file, duplicate keys/packages/providers, wildcard/unknown packages, plugin identity, malformed data, Passkeys condition, stale/incomplete inventory and unverified success code. Their creation/execution requires the later authorized test scope.

**Out of scope and not performed:** no `REQUIRED_ARTIFACTS` edit; no verifier integration, authenticated digest channel, HTTP/CLI/bootstrap/guard/discovery change, production artifact, lock/manifest generation, test run, production build, signing, Trust Set modification, deployment, database operation or plugin operation. Stages 2–5 were not started.

## 7. Remaining limitations and Stage 2 entry preconditions

**BLOCKED for full Stage 1 acceptance:** no authorized execution proof, no qualified production values for a concrete artifact, and no authenticated installed inventory. The schema source is reviewable but must not be promoted as trusted release evidence. `validateFile()` currently distinguishes missing from invalid; Stage 2 must map the approved missing-artifact release failure to `inventory_incomplete` after adding the path to `REQUIRED_ARTIFACTS`. Stage 2 must authenticate artifact bytes and Composer metadata before passing them to the validator, bind `release_id`/`build_identity` and digests to the signed manifest, and expose only verified evidence. Stage 5 must enforce reference normalization, Fortify→Passkeys dependency closure, `dev:false`, no packages-dev and profile-specific provider-set equality. An independent review should check this standalone parser before any production candidate is qualified.

**Stage 2 entry:** review the exact schema and validator source against owner register §25; confirm no file outside Stage 1 changed; define verifier integration point after signed inventory and Composer-byte verification; decide the required artifact and validator-source inventory treatment; design fixed failure mapping and a transport that cannot present `classification_schema_valid_unverified` as `production_verified`. Stage 2 needs a separate task instruction; this report does not start it.

## 8. Final verdict

**PARTIAL PASS.** The dedicated Stage 1 validator and policy schema are implemented in source, with no current trust or execution effect. Static review alone cannot substantiate a full PASS, and no production artifact can be populated from the unqualified local `dev:true` graph. Existing work was preserved. P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.
