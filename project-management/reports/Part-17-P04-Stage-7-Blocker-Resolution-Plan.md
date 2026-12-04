# Part 17 / P-04 — Stage 7 Production Qualification Blocker Resolution Plan

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** mandatory human independent security review and external reviewer appointment are removed project-wide. Claude AI-assisted security audit is the accepted review approach; security testing, vulnerability assessment and audit evidence remain mandatory. References in this document to a human independent reviewer are historical and are not current blockers.

**Task:** Read-only remediation and execution planning
**Source report:** `project-management/reports/Part-17-P04-Stage-7-Production-Qualification-Readiness.md`
**Owner Decision Register:** Sections 24–28
**Date:** 2026-12-02
**Final verdict:** **PASS — STAGE 7 BLOCKER PLAN READY**
**Stage 7 execution:** NOT AUTHORIZED
**P-04 acceptance:** NO-GO
**Plugin activation / execution:** DISABLED

---

## 1. Blocker inventory

Each blocker is derived from the Stage 7 readiness report (§13, §16) and the approval records. No new requirement is invented.

| ID | Exact blocker | Source | Technical action | Environment / tools | Evidence to close | Dependencies / sequence | Owner approval | Safe acceptance criterion |
|---|---|---|---|---|---|---|---|---|
| B-01 | Stage 6 executed on PHP 8.4.27, outside the approved P-07 matrix (8.3.37 / 8.4.28 / 8.5.12) | Readiness §4, §13.7; Register §9.4, §10.1 | Use only an approved PHP version for candidate build and verification; if local tooling remains 8.4.27, qualify in an approved disposable host | Disposable host with one approved PHP version plus PHP CLI/extensions and Composer | `php --version`, extension list, platform-check result, build log, candidate verification output | First: select PHP version before any build | **Required** to choose target and authorize host | Build and verification run on an owner-approved PHP version from the exact matrix; no support claim outside it |
| B-02 | No disposable Oracle MySQL 8.4.13 LTS target for DB-dependent qualification | Readiness §4, §13.8; Register §9.4, §10.1, §17.2A | Name an isolated disposable MySQL 8.4.13 target with job-scoped credentials; never use XAMPP MariaDB | Disposable Oracle MySQL 8.4.13 LTS host, PDO_MYSQL, driver/mysqlnd details captured | Connection identity preflight, version probe, 24/24 probe evidence equivalent, sanitized logs | After B-01, before DB-dependent runtime acceptance | **Required** for target and credentials | Exact 8.4.13 target verified with job-scoped credentials; no production/real DB accessed |
| B-03 | No production `--no-dev` installation or production-shaped installed inventory | Readiness §5, §13.1; Register §17.2; Authorization package blocker row | Build an isolated production candidate using approved manifest/lock with `--no-dev`; retain installed inventory and command output | Approved PHP, Composer, isolated candidate root, no network unless explicitly approved | `composer install --no-dev` output, `installed.json`, `dev:false`, no `packages-dev` packages | After B-01; requires production manifest/lock (B-04) | **Required** for command and target | `dev:false`, zero dev packages, graph check passes, no dependency edits in project tree |
| B-04 | No separate production Composer manifest and matching lock | Readiness §5, §13.3; Register §17.3; Build profile §2C | Prepare candidate-specific manifest and lock in the disposable tree; preserve deny-all scripts/plugins policy | Isolated candidate root; no edits to project `composer.json`/`composer.lock` | Manifest/lock bytes, content-hash coherence, exact identity/version/reference, empty scripts and allow-plugins | Before B-03 | **Required** | Coherent manifest/lock pair passes Stage 5 graph checks without source changes |
| B-05 | Vendor-internal `scripts` policy interpretation unresolved (24 vendored manifests with scripts) | Readiness §5, §13.4; Build profile §2B; OD-P04-COMPOSER-01 | Owner clarifies whether deny-all covers inert vendor-internal script declarations or only root executable scripts; no vendor editing | Documentation review only | Written owner decision and resulting artifact policy check | Before candidate acceptance | **Required** - policy decision | Interpretation recorded; candidate policy check matches it without changing vendor bytes |
| B-06 | No signed canonical v2 release manifest for a production candidate | Readiness §6, §13.2; Build profile §2D; verifier `verify()` | Generate canonical schema-v2 manifest bound to candidate inventory, release/build identity, source revision and digests | Approved signer process outside runtime; ephemeral qualification key only until production signer authorized | Manifest bytes, signature verification output, inventory equality, active pointer | After B-03/B-04 and B-09 | **Required** for any signing operation | Verifier returns `production_verified` with complete inventory and no mismatch |
| B-07 | External pinned Trust Set and production signer/Trust Set custody not established | Readiness §3, §6, §13.2; Register §15; Build profile §2F | Define operator-controlled Trust Set outside release, pinned by version and SHA-256; bind approved signer key identity | Protected Trust Set directory outside release; no private key in repo/runtime | Trust Set version/digest, key fingerprint/status/validity, verification output, custody record | Before B-06 | **Required** | Manifest signature verified only through pinned Trust Set; no manifest-selected trust path |
| B-08 | Complete release inventory and digest verification not yet demonstrated on a candidate | Readiness §6; verifier `validateCompleteInventory()` | Inventory candidate root, verify every required artifact path/type/size/SHA-256 and absence rules | Isolated candidate root, verifier | Full artifact list, absent artifacts, digest verification result, negative tamper result | After B-03, with B-06 | Included in Stage 7 authorization | Inventory equality with no unexpected supported file, link, traversal or unapproved cache |
| B-09 | Exact provider-bearing inventory and 17-package classification not demonstrated on candidate | Readiness §7, §8; Register §24–25; Stage 1/2 reports | Generate candidate classification artifact in `bootstrap/core-dependency-classification.json`; verify exact installed provider-bearing set | Isolated candidate root, Stage 1 validator, verifier | Classification bytes/digest, exact package/provider table, Runtime exact exception, Passkeys condition, CRUD opt-in, Tinker risk | After B-03/B-04 | Included in Stage 7 authorization | Validator succeeds; no unclassified, plugin-shaped or stale provider-bearing package |
| B-10 | Dependency graph and conditional edges not demonstrated on the production candidate | Readiness §9, §13.5; Stage 5 report; OD-P04-BUILD-04 | Run Stage 5 graph checks on candidate lock/installed: names, versions, types, references, closure, `dev:false`, Runtime→Audit Logs and Fortify→Passkeys | Candidate root, verifier | Graph comparison output, fixed codes, reference equality, closure proof | After B-03, B-04, B-09 | Included in Stage 7 authorization | All Stage 5 checks pass on candidate; no dev package leakage |
| B-11 | Workspace/lock/Vendor installed parity and generated Composer loader set unverified | Readiness §11/§13.6; OD-P04-BUILD-04; Build profile §2E | Compare workspace source to installed packages and verify generated loader maps against the same approved graph and mode | Candidate root, production installed tree, loader artifacts | Parity table, loader comparison, provider list from candidate boot | After B-03/B-10 | Included in Stage 7 authorization | Exact identity/version/reference parity and loader-set equality; no test/Project Generator mappings |
| B-12 | Vendor/workspace guard divergence and process-local autoload remap used in Stage 6 | Readiness §12, §13.6; Stage 6 results §2 | Build candidate with synchronized verified vendor source; no process-local remap for candidate qualification | Candidate composer install from approved source, not host remap | Hash of installed guard vs authoritative source; candidate boot without `PLUGIN_RUNTIME_TEST_AUTOLOAD` | After B-03/B-11 | Included in Stage 7 authorization | Candidate guard loads from verified installed vendor and hash matches authoritative source |
| B-13 | HTTP and CLI entrypoint enforcement not demonstrated on signed candidate | Readiness §10; Register §25 T-03/T-06; Stage 4 report | Boot candidate via `public/index.php` and `artisan` with genuine evidence; run negative missing/forged evidence cases | Candidate root, isolated HTTP/CLI runner, no real deployment | HTTP status output, CLI exit output, order trace, no-provider-instantiation result | After B-06/B-08/B-09 | Included in Stage 7 authorization | Both paths verify before autoload/bootstrap, fail closed on bad evidence, allow only approved providers |
| B-14 | Provider registration ordering evidence incomplete (positive ordering fixture skipped in Stage 6) | Readiness §11, §12; Stage 6 results | Capture provider list and order on candidate boot; prove guard completes before `registerConfiguredProviders()` | Candidate root, boot with genuine evidence | Provider list, order trace, `execution_enabled=false`, sentinel absent | After B-13 | Included in Stage 7 authorization | Only approved provider-bearing packages register; no plugin provider instantiated; execution disabled |
| B-15 | Stage 6 platform-specific skips (symlink/junction/sharing) leave path protections unproven on this host | Readiness §12; Stage 6 results §13 | Repeat relevant negative path fixtures on qualified production-like platform, or record an accepted platform limitation with owner approval | Production-like OS meeting candidate profile; disposable fixture | Fixture output, skips converted to passes or owner-accepted limitation | After B-01, before final acceptance | **Required** if platform limitation is to be accepted | Path traversal/symlink protections executed successfully or explicitly accepted by owner with residual risk recorded |
| B-16 | Stage 6 PHPUnit deprecations (104/17/1), 3 guard warnings, and non-failing issues not dispositioned | Stage 6 results §13 | Review and retain warnings/deprecations; fix only under separate source/test authorization if security-relevant | Review environment, logs | Disposition note per warning/deprecation class; retained logs | Parallel with B-15 | Only if source/test changes are needed | No unresolved security-relevant warning; all other issues documented as non-blocking |
| B-17 | Two reproducible clean builds not demonstrated | Readiness §15; Build profile §2E | Build the same immutable inputs twice in two clean isolated environments; compare canonical inventory and artifact bytes/digests | Two isolated build hosts with same approved PHP/Composer/toolchain | Build profiles, two manifest/inventory digests, comparison report, mismatch log | After all candidate checks B-03–B-14 | Included in Stage 7 authorization | Byte/digest equality; any unexplained difference quarantines candidate |
| B-18 | Independent security review pending | Readiness §14; Register §26; Authorization package blocker row | Engage a reviewer independent of implementation to review T-01–T-16, entrypoints, route/cache and fail-closed evidence | Reviewer access to sanitized evidence package only | Written review scope, reviewer identity/differentiation, findings, disposition and stop authority | Before final P-04 acceptance; can start after Stage 6 evidence | **Required** | Independent review completed with all material findings resolved or owner-accepted |
| B-19 | No production candidate authority; Stage 7 and Stage 8 explicitly unauthorized | Readiness §1, §16; Register §26; Authorization package Stage 7/8 rows | Obtain a separate owner authorization naming candidate target, commands, evidence boundary, reviewer and stop rules | Documentation/owner decision | Signed or documented owner decision with exact scope | Before any Stage 7 action | **Required** | Owner approval recorded before execution; no action taken without it |

## 2. Remediation sequence

1. **Gate 0 - authority** (B-19): owner records Stage 7 scope. Nothing executes before this.
2. **Gate 1 - environment** (B-01, B-02): approve PHP version and disposable MySQL target.
3. **Gate 2 - policy** (B-05): owner resolves vendor-scripts interpretation.
4. **Gate 3 - production graph** (B-04, B-03, B-10): create candidate manifest/lock, install `--no-dev`, run Stage 5 checks.
5. **Gate 4 - classification** (B-09): generate and validate classification artifact.
6. **Gate 5 - signing and trust** (B-07, B-06, B-08): Trust Set, signature, inventory verification.
7. **Gate 6 - runtime evidence** (B-11, B-12, B-13, B-14): parity, loader set, HTTP/CLI, provider ordering.
8. **Gate 7 - platform and diagnostics** (B-15, B-16): path fixtures on qualified platform and warning disposition.
9. **Gate 8 - reproducibility** (B-17): two clean builds and byte comparison.
10. **Gate 9 - independent review** (B-18): independent review of complete evidence package.
11. **Stage 8** remains separately gated; no build/signing/publication of a production release under Stage 7.

## 3. Environment requirements

- Disposable candidate root and sanitized artifact directory, both outside the tracked project tree.
- Owner-approved PHP version from P-07 matrix; PHP CLI with required extensions.
- Composer version recorded but not installed by this plan.
- Approved production manifest/lock profile; no edits to project Composer files.
- External operator-controlled Trust Set and signer identity outside runtime.
- Optional disposable Oracle MySQL 8.4.13 LTS target with job-scoped credentials for DB-dependent evidence.
- Production-like OS/platform that can exercise path/symlink protections.
- No XAMPP MariaDB, real production keys, real Trust Set, real DB or deployment target.

## 4. Evidence requirements

Retain, without secret material:

- exact commands, versions, exit codes and logs;
- candidate manifest, lock, installed inventory, classification artifact and loader bytes/digests;
- signed manifest, Trust Set version/digest/fingerprint and verifier output;
- full inventory and absent-artifact records;
- Stage 5 graph comparison and fixed failure codes;
- HTTP/CLI boot outputs, provider lists and negative-evidence outputs;
- reproducibility comparison of two clean builds;
- Stage 6 logs with skips, warnings and deprecations;
- independent review report and dispositions.

## 5. Owner approval dependencies

Required before execution or acceptance:

- Stage 7 authorization (B-19) with exact target, commands and stop rules;
- PHP version / disposable MySQL target (B-01, B-02);
- production manifest and lock profile (B-04);
- vendor-scripts policy interpretation (B-05);
- signer and Trust Set custody (B-07);
- platform-limitation acceptance if path fixtures cannot run (B-15);
- independent reviewer authority (B-18);
- Stage 8 authorization separately for production build/signing.

## 6. Independent review requirements

The reviewer must be independent of Stage 1–6 implementation. Scope: T-01–T-16 coverage, Stage 4 evidence handoff, Stage 5 graph checks, entrypoint ordering, route/cache protection, fail-closed codes, reproducibility evidence and retention hygiene. The review must have authority to stop acceptance and must record findings/dispositions. No reviewer identity or date is asserted here.

## 7. Safe execution plan

- Execute only inside disposable roots with containment checks before cleanup.
- Never edit signed bytes in place; quarantine a failed candidate.
- Do not switch a prior release or modify Trust Sets.
- Stop immediately on unauthorized path access, real credentials/DB/key use, plugin activation, unexplained mismatch, or source/test change requirement.
- Do not use process-local autoload remaps for candidate qualification; require verified installed vendor parity.
- Do not treat Stage 6 fixture results as production evidence.

## 8. Explicit Stage 7 entry criteria

Stage 7 may begin only when all of the following are true:

1. Owner Stage 7 authorization is recorded.
2. Approved PHP version and optional disposable MySQL target are named.
3. Vendor-scripts policy interpretation is recorded.
4. Production manifest/lock profile is approved.
5. Signer and Trust Set custody are approved.
6. Independent reviewer is named.
7. Candidate target and sanitized evidence directory are isolated and verified.
8. All prerequisites for Stage 5 checks are present.

## 9. Remaining Stage 8 restrictions

Stage 8 production build and signing remain **NOT AUTHORIZED**. No production `--no-dev` build for publication, production key generation/use, Trust Set modification, release packaging, deployment, plugin activation or plugin execution is permitted by this plan. P-04 final acceptance remains **NO-GO** until Stage 7 evidence, independent review and owner acceptance are complete.

## 10. Confirmation

No Composer command, test, PHP application execution, build, signing, deployment, migration, plugin activation or database operation was performed. No source, test, Vendor, CI, Composer, Trust Set, key, cache or release file was modified. This report was the only file created; the 321-entry pre-plan Git working tree was preserved. No destructive Git command was used and no secret value was read or reported.

## 11. Final verdict

**PASS — STAGE 7 BLOCKER PLAN READY.**

All blockers from the Stage 7 readiness report are mapped to technical actions, environment needs, evidence, sequencing, owner dependencies and safe acceptance criteria. Stage 7 execution remains unauthorized pending the owner decision in Section 5 and the entry criteria in Section 8.
