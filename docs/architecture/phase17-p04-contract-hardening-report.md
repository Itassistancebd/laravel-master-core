# Phase 17 P-04 — Contract Hardening & Conformance Feasibility Report

**Status:** Isolated feasibility prototype completed  
**Production decision:** NO-GO; P-04 remains PENDING  
**Scope:** New prototype files and this report only

## Executive result

The strict declarative-contribution contract passed 32 bounded conformance checks (32 PASS, 0 FAIL). The prototype demonstrates deterministic validation and publication behavior in an in-process harness, plus selected integration behavior on the installed Laravel 12 runtime. It does not demonstrate database-backed activation, MySQL concurrency, multi-node consistency, or production cache integrity. Passing these checks is evidence for further isolated investigation only; it does not authorize production implementation or establish production safety.

## Contract and schema validation

The prototype accepts only schema version `1`. It rejects missing, older, future, and non-integer schema versions; no implicit migration or compatibility conversion is attempted. Documents must be UTF-8 JSON objects, non-empty, at most 65,536 bytes, and within the JSON decoder's configured nesting depth. Top-level, contribution, ownership, and per-contribution configuration objects require exact field sets; unknown and missing fields reject.

Supported data-only contribution kinds are HTTP route, console command, event listener, and scheduled task. Each kind has a strict configuration shape and bounded identifier/value formats. Nulls, empty required strings/lists, wrong types, malformed JSON, scalar top-level values, unexpected nested objects, and executable-looking payloads are rejected. Duplicate contribution identifiers reject the entire owning plugin, so no partial declaration from that plugin enters the candidate manifest.

Plugin identity is supplied by a trusted fixture identity object outside the JSON document. The document's plugin ID and Composer package, and each contribution's ownership fields and activation generation, must exactly match that trusted identity and current snapshot. Forged or mismatched ownership is rejected. Inactive and package-mismatched plugins are omitted. A malformed plugin is quarantined as a unit while a healthy peer may remain eligible. Duplicate immutable plugin identities abort the complete candidate generation.

## Handler catalog and conflicts

Declarations reference Core-owned handler IDs; they do not carry callbacks or executable code. A referenced handler must exist and its catalog type/version must match the contribution. Dispatch rechecks that the handler still exists with the same type/version, and rejects removed, changed, or substituted handlers. This makes the Core handler catalog part of the compiled manifest's compatibility boundary.

The prototype rejects duplicate route names and duplicate route method/path definitions, command signatures, event/listener pairs, and scheduled-task identities. A cross-plugin semantic conflict rejects the complete candidate generation. The previously published complete manifest remains selected; partial replacement is not published.

## Canonical manifest and compatibility behavior

Canonicalization recursively sorts JSON object keys and associative object-like maps by string key while preserving list order. Plugins are sorted by immutable plugin ID. Contributions are sorted by `type|id`; their source declaration/discovery order therefore does not affect the compiled manifest. The normalized manifest contains the schema version, activation generation, plugin identities, contribution data, and handler versions. It excludes timestamps, random values, filesystem paths, and environment values.

Canonical UTF-8 JSON is encoded with unescaped slashes and Unicode, preserved zero fractions, and exception-on-error behavior. SHA-256 is calculated over the exact canonical JSON bytes. The handler catalog has a separate canonical fingerprint. Publication verifies candidate generation, catalog fingerprint, and manifest digest before a single in-process reference swap. Injected build or pre-swap failures retain the previous publication. A generation or handler catalog change observed during build rejects the candidate.

Only schema v1 is supported by this prototype. Older and newer versions fail closed. A future schema revision requires an explicitly designed versioned parser/normalizer and compatibility decision; no migration path is claimed here.

## Failure isolation and publication boundary

Validation failure for one plugin quarantines that plugin as a unit. Duplicate plugin identity, cross-plugin conflicts, activation-generation drift, catalog drift, manifest construction failure, or final publication failure aborts the candidate generation. The prototype's publication is a single in-process reference assignment; this does not prove atomic filesystem, database, or distributed publication.

Dispatch checks safe mode, activation state, package identity, generation, and current handler type/version before invoking the registered Core adapter. These checks are fixture-level policy simulations and do not establish an authoritative database snapshot or production route guard.

## Test results

Executed with `C:\newserver\xampp2\php\php.exe` (PHP 8.4.27):

- PHP syntax check for `conformance.php`: passed.
- Contract checks: **32 PASS, 0 FAIL, 0 test-check LIMITATION**.
- Deterministic permutation check: 64 seeded permutations produced one canonical byte representation and digest. This is a bounded deterministic check, not exhaustive property-based proof.
- Actual Laravel 12 HTTP/Console/route-cache integration check: passed. The prototype generated an isolated route-cache fixture, loaded it in a fresh Laravel application, and observed the guarded stale plugin route return 404 while the Core route returned 200.
- Actual Laravel event dispatcher/scheduler adapter check: passed for listener dispatch and schedule registration. The scheduled callback was not time-executed.
- `git diff --check`: no whitespace errors were reported. Git emitted line-ending normalization warnings for pre-existing modified files; those files were not changed by this task.

## Evidence boundaries and remaining limitations

The following seven areas remain unverified:

1. Database-backed authoritative activation state.
2. MySQL transaction and concurrency behavior.
3. Multi-node snapshot and publication consistency.
4. Production route/config cache integrity and atomicity.
5. Full scheduled callback execution under the real scheduler lifecycle.
6. Deployment lease, recovery, and stale-owner fencing behavior.
7. Exhaustive/property-based proof beyond the bounded fixtures.

The Laravel integration used the installed framework and isolated generated fixtures, but activation was supplied by fake in-process snapshots. It did not connect to MySQL or prove that arbitrary PHP side effects can be rolled back. Core routes are outside the prototype registry and remained available in the exercised fixture.

## Recommendation

**GO** to a separately scoped isolated investigation of database-backed snapshot consistency and cache-publication boundaries, using disposable databases and explicit concurrency/crash tests. **NO-GO** for production implementation, migration, lifecycle persistence, or a claim of production or multi-node readiness. P-04 remains PENDING until the owner reviews the evidence and approves the next stage.

## Files created for this task

- `docs/architecture/prototypes/phase17-p04-contract-hardening/conformance.php` — isolated conformance harness and Laravel integration fixture runner.
- `docs/architecture/prototypes/phase17-p04-contract-hardening/fixture-*` — generated, uniquely named isolated Laravel fixture/cache artifacts created by prototype runs; retained as QA evidence.
- `docs/architecture/phase17-p04-contract-hardening-report.md` — this report.

No production application source, bootstrap integration, Composer/vendor files, database, user/role/permission data, settings, audit history, or prior prototype files were modified. Existing unrelated staged, modified, and untracked worktree content was preserved.
