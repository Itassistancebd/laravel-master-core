# Part 17 / P-04 — Stage 7 Owner Decision Package

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** D-09's human independent reviewer requirement is removed. Claude AI-assisted security audit is the accepted review approach; security testing and audit evidence remain mandatory. This document's D-09 proposal is historical and is not a current blocker.

**Source plan:** `project-management/reports/Part-17-P04-Stage-7-Blocker-Resolution-Plan.md`
**Reference assessment:** `project-management/reports/Part-17-P04-Stage-7-Production-Qualification-Readiness.md`
**Owner Decision Register:** `docs/architecture/phase17-consolidated-owner-decision-register.md`, Sections 24–28
**Date:** 2026-12-02
**Final verdict:** **PASS — STAGE 7 OWNER DECISION PACKAGE READY**
**Status:** All entries below are **PROPOSALS ONLY**. Nothing in this document is approved.
**Stage 7 authorization:** NOT GRANTED
**P-04 acceptance:** NO-GO
**Plugin activation / execution:** DISABLED

---

## 1. Purpose and authority

This package prepares the twelve owner decisions required before Stage 7 production qualification can begin. Each proposal maps to a blocker in the Stage 7 blocker plan and records the exact question, recommendation, alternatives, dependencies, evidence and authorization boundary.

The latest approved decisions remain Register Sections 24–28. This document does **not** amend the register and does not create an approved decision. Section 12 contains a proposed register section for owner review only.

## 2. Decision proposals

### D-01 — Initial PHP qualification version and remaining matrix

**Question:** Which approved PHP version from the P-07 matrix is used for the initial Stage 7 candidate, and how are the remaining versions scheduled?

**Recommendation:** Begin with **PHP 8.4.28**, the approved matrix version closest to the local PHP 8.4 line; qualify 8.3.37 and 8.5.12 afterwards in the same reproducible build process. Stage 6 ran on PHP 8.4.27, which is outside the approved matrix and cannot support a support claim.

**Reasoning:** Register §9.4/§10.1 approves only 8.3.37, 8.4.28 and 8.5.12 with Laravel 12.x. 8.4.28 is the nearest approved upgrade from the local 8.4 line and preserves the current dependency platform assumptions.

**Alternatives / risks:** Start with 8.3.37 or 8.5.12 (valid but less aligned with current local tooling); attempt qualification on 8.4.27 (unapproved and must be rejected). Risk: platform-check or extension differences may require a different starting version; any change requires an owner decision.

**Dependencies:** Stage 7 authority; disposable host with approved PHP; Composer version recorded.

**Evidence:** `php --version`, extension list, platform-check result, build logs, candidate verification output for each qualified version.

**Authorization boundary:** Approves version selection only. Does not install PHP, run builds or broaden the support matrix.

---

### D-02 — Disposable Oracle MySQL 8.4.13 LTS qualification environment

**Question:** Which disposable Oracle MySQL 8.4.13 LTS target and credential scope are approved for DB-dependent Stage 7 evidence?

**Recommendation:** Approve one isolated, disposable Oracle MySQL Community Server **8.4.13 LTS** target with a unique job schema and job-scoped credentials; capture PDO_MYSQL and mysqlnd details. No XAMPP MariaDB and no production database.

**Reasoning:** OD-01 and Register §9.4 accept evidence only for the exact 8.4.13 matrix. P-04's provider-guard path does not itself require a database, but Part 17 runtime qualification does.

**Alternatives / risks:** Use no DB target and limit Stage 7 to non-DB evidence (valid only if owner accepts reduced scope); use XAMPP MariaDB (prohibited). Risk: unsafe credential scope or residual data. Must be quarantined and destroyed after evidence capture.

**Dependencies:** D-01; Stage 7 authority; disposable host network policy.

**Evidence:** Version probe, connection identity preflight, probe results, sanitized logs without credentials.

**Authorization boundary:** Approves target category and credential scope only. No credentials, hostnames, endpoints or connection details are provided or approved here.

---

### D-03 — Composer scripts and plugins deny-all interpretation

**Question:** Does OD-P04-COMPOSER-01's deny-all rule apply to inert `scripts` declarations inside vendored dependency manifests, or only to the production root manifest and executable plugin metadata?

**Recommendation:** Interpret the rule as applying to **root manifest executable scripts, enabled plugin grants, Composer plugin package types and plugin-defined autoload execution**; inert `scripts` keys inside vendor package manifests are not executed by Composer from the root. Require the candidate to prove no root scripts, no enabled `allow-plugins`, no Composer plugin package and no plugin autoload execution. Record vendor-internal declarations in evidence.

**Reasoning:** Build profile §2B reports 24 vendored manifests with `scripts` keys; editing or stripping vendor metadata is outside Stage 7 scope. Composer normally executes only root scripts. The literal policy text is ambiguous, so owner clarification is required.

**Alternatives / risks:** Literal artifact-wide ban including vendor-internal declarations would require a separately authorized vendor transformation and likely a rebuilt graph. Risk: choosing the narrow interpretation could be challenged as weakening an approved security rule; the owner must explicitly accept it.

**Dependencies:** Owner decision before candidate acceptance. No source or vendor edit under this package.

**Evidence:** Root manifest policy check, vendored script-declaration inventory, plugin/autoload check, owner decision text.

**Authorization boundary:** Policy interpretation only. Does not modify vendor, Composer files or the verifier.

---

### D-04 — Production manifest and lock profile

**Question:** Which exact production Composer manifest and matching lock are authorized for the candidate?

**Recommendation:** Approve a candidate-specific manifest/lock pair in the isolated tree derived from the current `require` set, with deny-all scripts/plugins metadata, preserving all approved packages including Tinker and the Runtime→Audit Logs and Fortify→Passkeys edges; no dependency removals or additions.

**Reasoning:** Register §17.3 requires separate production files; the development root has scripts and enabled plugin grants. Build profile §2C states no production pair exists and the current lock content-hash is tied to the development manifest.

**Alternatives / risks:** Reuse the development lock without coherence proof (not acceptable); move Tinker to `require-dev` (requires a separate dependency-change decision). Risk: an incoherent pair invalidates Stage 5 closure.

**Dependencies:** D-03 policy; Stage 7 authority; no edits to project Composer files.

**Evidence:** Candidate manifest/lock bytes, content-hash coherence, exact identities/versions/references, Stage 5 graph result.

**Authorization boundary:** Approves creating candidate-only files inside the disposable tree. Does not authorize editing project manifest/lock or installing dependencies.

---

### D-05 — Production dependency installation evidence

**Question:** Which `composer install --no-dev` evidence and scope are required to accept the production dependency graph?

**Recommendation:** Require an isolated `--no-dev` install from the approved pair, with `installed.dev === false`, zero `packages-dev` entries, exact lock/installed identity/version/type/reference equality, closure, and no loader mappings for tests or Project Generator.

**Reasoning:** Register §17.2 and T-09; current local `installed.json` is `dev:true` with 36 dev packages and test mappings.

**Alternatives / risks:** Continue with dev-shaped inventory (not production evidence). Risk: dev code leakage or false provider classification.

**Dependencies:** D-01, D-04; Stage 7 authority.

**Evidence:** Command, Composer version, output, installed inventory, parity table, loader comparison, Stage 5 result.

**Authorization boundary:** Approves evidence requirements only. Composer execution requires the Stage 7 execution authorization.

---

### D-06 — Signing key custody and authorization

**Question:** Who is authorized to hold and use the candidate signing key, and under what custody boundary?

**Recommendation:** Require an owner-named release signer separate from runtime, with private material outside the repository and runtime; Stage 7 qualification may use a disposable ephemeral qualification key until the production signer is named. No key is created or identified in this package.

**Reasoning:** Build profile §2F and register §15 require runtime/signing separation. Stage 6 test keys are fixture-only and cannot establish production provenance.

**Alternatives / risks:** Reuse ephemeral fixture keys for final acceptance (not acceptable); allow runtime access to private keys (prohibited). Risk: custody gap invalidates signature evidence.

**Dependencies:** D-07; owner must name signer and custody process.

**Evidence:** Signer identity/differentiation, key ID and fingerprint only (never private material), signing command output, custody record.

**Authorization boundary:** No key generation, use or custody arrangement is approved here.

---

### D-07 — External pinned Trust Set ownership and custody

**Question:** Who owns the external Trust Set, and what version/digest pinning and custody rules apply to the candidate?

**Recommendation:** Require an operator-controlled Trust Set outside the release root, pinned by exact version and SHA-256, containing the approved production signer key with status and validity window; runtime rejects manifest-selected trust paths.

**Reasoning:** Register §15, T-01/T-03, verifier `resolveExternalFile()` and Trust Set validation. Stage 7 must prove external custody, not merely a fixture file.

**Alternatives / risks:** Trust Set inside release or selected by manifest (prohibited). Risk: custody ambiguity or stale key acceptance.

**Dependencies:** D-06; owner-named operator/custodian.

**Evidence:** Trust Set version, digest, key fingerprint/status/validity, external path containment check, verifier output.

**Authorization boundary:** No Trust Set creation or modification is approved here.

---

### D-08 — Isolated candidate and evidence directory

**Question:** Which isolated, disposable directory structure is approved for the candidate and retained evidence?

**Recommendation:** Approve one disposable candidate root and one sanitized evidence directory outside the tracked project tree, with containment preflight and cleanup limited to those directories; no in-place signing, no edits to tracked or untracked project work.

**Reasoning:** Authorization package Stage 7 row and Section I; Stage 6 used temp directories successfully.

**Alternatives / risks:** Building in the project tree risks overwriting user work (prohibited). Risk: inadequate containment could touch real files; stop rules must apply.

**Dependencies:** Stage 7 authority; D-04/D-05.

**Evidence:** Directory paths, containment assertions, pre/post status, hashes, sanitized logs.

**Authorization boundary:** Approves disposable paths only; no production path or deployment target.

---

### D-09 — Named independent security reviewer

**Question:** Who is the independent reviewer for Stage 7 evidence, and what is the review scope and stop authority?

**Recommendation:** Owner must name a reviewer independent of Stages 1–6 implementation. Scope: T-01–T-16, Stage 4 evidence handoff, Stage 5 graph checks, HTTP/CLI ordering, route/cache protection, fail-closed codes, reproducibility and evidence hygiene. Reviewer may stop acceptance.

**Reasoning:** Register §26 marks independent security review REQUIRED/PENDING; authorization package blocker row requires it before final P-04.

**Alternatives / risks:** Using the implementation agent as reviewer is not independent. Risk: unreviewed residual defects.

**Dependencies:** Stage 6 evidence package; Stage 7 evidence, but review planning may start earlier.

**Evidence:** Reviewer designation, scope, report, findings and dispositions.

**Authorization boundary:** No identity is proposed or invented; owner supplies it.

---

### D-10 — Stage 6 skipped-test and warning remediation strategy

**Question:** How are Stage 6 platform skips, warnings and deprecations dispositioned before Stage 7 acceptance?

**Recommendation:** Convert path/symlink/junction/sharing coverage by executing those fixtures on the qualified production-like platform; retain all warnings and deprecations with a written disposition. Require explicit owner acceptance for any residual platform limitation; do not suppress warnings.

**Reasoning:** Stage 6 skipped 4 verifier + 1 guard platform fixtures, 1 Composer test and 2 legacy bootstrap tests; deprecations were 104/17/1 and 3 guard warnings. They are not security passes.

**Alternatives / risks:** Accept skips as-is (only with explicit owner risk acceptance). Risk: unexercised traversal protections on the target platform.

**Dependencies:** D-01, D-08; qualified OS.

**Evidence:** Executed fixture results or owner-accepted limitation, retained logs, disposition table.

**Authorization boundary:** No source or test modification is authorized by this proposal.

---

### D-11 — Vendor/workspace guard divergence and autoload remap resolution

**Question:** How must Stage 7 eliminate the Stage 6 process-local autoload remap and prove installed vendor parity?

**Recommendation:** Build the candidate with synchronized installed vendor source so the installed guard hash equals the authoritative workspace source; boot HTTP/CLI without `PLUGIN_RUNTIME_TEST_AUTOLOAD` or any process-local remap.

**Reasoning:** Stage 6 used a temp autoload remap because Stage 3/4 changed workspace guard only. Vendor edits are outside Stage 6/7 scope, so synchronization must occur through the authorized candidate build.

**Alternatives / risks:** Continue using remaps in qualification (not acceptable as production evidence). Risk: candidate boots stale guard with different security behavior.

**Dependencies:** D-04/D-05; candidate build authority.

**Evidence:** Installed guard hash vs authoritative source, boot output with no remap env, verifier result, provider list.

**Authorization boundary:** No project Vendor modification is approved here.

---

### D-12 — Reproducible build requirements

**Question:** What reproducibility evidence is required before a candidate can be accepted?

**Recommendation:** Require two independent clean builds from the same immutable inputs (source revision, build-profile version, PHP/Composer versions, OS/toolchain), with canonical inventory and artifact byte/digest equality; any unexplained difference quarantines the candidate.

**Reasoning:** Build profile §2E and authorization package Stage 7 row require reproducibility; no second build exists.

**Alternatives / risks:** Single-build acceptance (not acceptable). Risk: hidden drift or non-reproducible loader output.

**Dependencies:** D-01, D-04, D-05, D-08; two isolated build hosts.

**Evidence:** Two build records, manifest/inventory digests, comparison report, provenance metadata.

**Authorization boundary:** Approves evidence requirements only; no build execution authorized here.

---

## 3. Proposed register section (not approved)

The following section is prepared for owner review and **must not** be treated as an approved register entry:

```text
## 29. P-04 Stage 7 production qualification decisions (PROPOSED - NOT APPROVED)

Decision IDs: P04-STAGE7-D01 through P04-STAGE7-D12
Status: PROPOSED - PENDING OWNER APPROVAL
Reference: project-management/reports/Part-17-P04-Stage-7-Owner-Decision-Package.md

The twelve Stage 7 qualification decisions D-01 through D-12 are pending owner
selection. No production qualification, build, signing, Trust Set operation,
deployment, plugin activation or plugin execution is authorized by this draft.
P-04 remains NO-GO until all acceptance gates and independent review are complete.
```

## 4. Evidence required for owner decisions

- Exact owner selections for D-01 through D-12.
- Stage 7 execution authorization with named candidate/evidence directories, approved commands and stop rules.
- Signer, Trust Set custodian and independent reviewer designations supplied by the owner.
- No secrets, credentials, private keys or host endpoints in the decision record.

## 5. Authorization boundary

This package is documentation only. It does not approve PHP/MySQL installation, Composer execution, production builds, manifest/lock creation, key generation, Trust Set creation, signing, deployment, CI changes, plugin activation or plugin execution. It does not modify the Owner Decision Register.

## 6. Confirmation

No Composer, PHPUnit, PHP application, build, signing, deployment, database or plugin operation was performed. No source, test, Vendor, CI, Composer, Trust Set, key, cache or release file was modified. This report was the only file created; the 322-entry pre-package Git working tree was preserved. No destructive Git command was used and no secret value was read or reported.

## 7. Final verdict

**PASS — STAGE 7 OWNER DECISION PACKAGE READY.**

All twelve required decisions are prepared with exact questions, recommendations, alternatives, dependencies, evidence and boundaries. Stage 7 remains unauthorized until the owner records the selections and a separate execution authorization. P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.
