# Part 17 / P-04 — Stage 7 Remaining Owner Decisions and Execution Authorization Readiness

**Current verdict:** **BLOCKED — STAGE 7 EXECUTION AND TECHNICAL EVIDENCE REMAIN PENDING**
**Date:** 2026-12-02
**Mode:** Documentation and read-only readiness assessment
**Stage 7 execution:** **NOT AUTHORIZED**
**P-04 acceptance:** **NO-GO**
**Plugin activation / execution:** **DISABLED**

**Status update:** D-06 and D-07 are **OWNER APPROVED** in the authoritative Owner Decision Register §31. MySQL image source is **OWNER APPROVED — CONDITIONAL** in §32. The configured runner's intended `linux/amd64` platform is verified from `ubuntu-24.04` and GitHub documentation; exact image digest, selected platform manifest and actual runner remain **PENDING**. Sections 1–4 and the blank proposal table in §7 below preserve earlier pre-approval review as historical context; their PENDING wording is superseded for these decisions. This update does not authorize image use, Stage 7 execution, CI changes, key or Trust Set operations, signing or deployment.

---

## 1. Inspection summary

The mandatory documents were inspected and current status verified before this report:

- `docs/architecture/phase17-consolidated-owner-decision-register.md` — Sections 24–29 and 30 were part of the original review; Section 31 was inspected for this status update.
- Section 29's original **PARTIALLY APPROVED** wording is historical: D-06 and D-07 are now **OWNER APPROVED** under §31; D-09 is **SUPERSEDED BY SECTION 30** and is not a current blocker.
- Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`) is **OWNER APPROVED — HUMAN INDEPENDENT REVIEW REMOVED**. Claude AI-assisted security review is mandatory; security testing, vulnerability assessment and audit evidence remain mandatory.
- The Stage 7 owner decision package, decision recording, final entry-gate assessment, remote-environment feasibility and human-review removal report were inspected. Supersession notes added in the previous task were confirmed present.
- Signing architecture: Register Section 15 (operator authority contract), `phase17-production-build-profile.md` §2F, and `bootstrap/release_integrity.php` (`resolveExternalFile`, `loadTrustSet`, `openssl_verify`, `createSignedManifest`, key status/validity/fingerprint checks).

The Owner Decision Register was **not modified** by this task. Proposed entries below are pending text only and must not be treated as approved.

## 2. D-06 and D-07 status — updated from Register §31

| Decision | Current status | Source |
|---|---|---|
| D-06 — Signing key custody | **OWNER APPROVED — Project Owner role** | Register §31.1 supersedes §29.6 pending status; actual storage/access arrangement still requires documentation and verification before signing. |
| D-07 — External pinned Trust Set | **OWNER APPROVED — Project Owner role** | Register §31.2 supersedes §29.7 pending status; no Trust Set creation or modification is authorized. |
| D-09 — Independent security reviewer | **SUPERSEDED BY SECTION 30** | Register §29.9 and §30; not a blocker. |

No signing key, Trust Set, credential, personal identity or key location was generated, accessed or invented in this update.

## 3. D-06 — Historical signing key custody proposal (superseded by §31.1)

**Decision ID:** `P04-STAGE7-D06`
**Decision title:** Signing key custodian and authorization
**Current status:** PENDING — custodian identity required.

**Owner responsibility:** The owner must name the release signer/custodian and approve the custody and access procedure. Custody responsibility includes approving who may hold and use the production signing key, which signing operations require approval, how private material is protected, how signing stays separate from ordinary development and runtime, and how compromise, rotation and revocation are handled.

**Recommended approach:**
- Require an owner-named release signer separate from runtime and the repository, consistent with Register §15 and build profile §2F.
- Keep private signing material outside the repository, runtime and candidate release.
- For Stage 7 qualification, use a disposable ephemeral qualification key under the named custodian's approved procedure; do not generate or use a production key until Stage 8 authorization.
- Expose only non-secret evidence: key ID, algorithm, fingerprint, signing command output and custody record.
- Apply Register §15 rotation rules: pretrusted new keys, bounded overlap, revocation and fail-closed rejection.

**Alternatives and risks:**
- Use a production key during Stage 7 — increases exposure and conflates qualification with release authorization; not recommended.
- Reuse Stage 6 fixture keys for final acceptance — unacceptable for production provenance.
- Proceed without a custodian — signing evidence has no authority; BLOCKED.

**Security implications:** Prevents runtime key exposure, unauthorized signing, provenance ambiguity and unreviewed rotation/revocation. A release signature grants no plugin activation or execution authority.

**Required evidence:** Owner custodian designation; separation statement (runtime/repository/candidate); key ID and fingerprint; signing command output; custody/access record; rotation, compromise and revocation procedure. No private key material may be included.

**Approval boundary:** This proposal does not authorize key generation, access, export, import, use or custody arrangement. It does not authorize Stage 7 execution.

**Proposed register entry (PENDING — do not record as approved):**
> P04-STAGE7-D06 — Signing key custody — **PENDING — CUSTODIAN IDENTITY REQUIRED**. Owner must name the release signer/custodian and approve custody, signing approvals, private-key protection, separation from development/runtime, and compromise/rotation/revocation handling. No key is generated or used by this decision. Stage 7 remains unauthorized until this decision and a separate execution authorization are recorded.

## 4. D-07 — Historical External Trust Set owner proposal (superseded by §31.2)

**Decision ID:** `P04-STAGE7-D07`
**Decision title:** External pinned Trust Set ownership and custody
**Current status:** PENDING — Trust Set owner required.

**Owner responsibility:** The owner must name the operator/custodian who owns the external Trust Set, authorize trust-anchor additions and removals, define review and recording of changes, and require integrity/version-history verification. Signing authority and Trust Set ownership must remain separate from each other and from runtime.

**Recommended approach:**
- Keep the Trust Set outside the release root and pinned by exact version and SHA-256, as enforced by `bootstrap/release_integrity.php`.
- Require schema-v1 canonical Trust Set with exact key fields: `algorithm`, `fingerprint_sha256`, `key_id`, `not_after`, `not_before`, `public_key_pem`, `status`, and `trust_set_version` (verifier lines 2180–2187).
- Runtime must obtain the Trust Set independently and reject manifest-selected paths.
- Stage 7 qualification may use a disposable qualification Trust Set under the owner-named operator's custody; production Trust Set creation is Stage 8.
- Changes must be reviewed, versioned and recorded; revoked keys and validity windows fail closed.

**Alternatives and risks:**
- Trust Set inside the release or selected by the manifest — prohibited by the verifier and Register §15.
- No named owner — trust-anchor changes have no authority; BLOCKED.
- Signer also owns the Trust Set — collapses separation of duties; not recommended.

**Security implications:** Protects trust-anchor integrity, prevents manifest-selected trust paths, supports rotation/revocation, and keeps signing authority separate from trust custody.

**Required evidence:** Owner designation of Trust Set owner/custodian; Trust Set version and SHA-256; key fingerprint/status/validity; external path containment check; verifier output; change history record. No private key or secret material.

**Approval boundary:** This proposal does not authorize Trust Set creation, modification, publication or replacement. It does not authorize Stage 7 execution.

**Proposed register entry (PENDING — do not record as approved):**
> P04-STAGE7-D07 — External pinned Trust Set — **PENDING — TRUST SET OWNER REQUIRED**. Owner must name the operator/custodian, approve trust-anchor addition/removal review and recording, require exact version and SHA-256 pinning, and preserve separation from signing authority and runtime. No Trust Set is created or modified by this decision. Stage 7 remains unauthorized until this decision and a separate execution authorization are recorded.

## 5. Stage 7 execution authorization package

### 5.1 Exact Stage 7 scope

Qualification of an isolated production-shaped candidate only: build a candidate from approved inputs, gather evidence, run negative and positive fail-closed checks, and retain sanitized evidence. No source, test, Composer, Vendor, CI, Trust Set, key, cache or release artifact modification. No deployment, plugin activation, plugin execution or final production release signing. Stage 8 remains separately gated.

### 5.2 Authorized PHP qualification matrix

- PHP **8.4.28** (initial target), **8.3.37** and **8.5.12** (remaining targets).
- Use `scripts/p07/build-php.sh` SHA-256-pinned source builds; verify exact runtime version and PDO_MYSQL.
- Stage 6 used PHP 8.4.27 and cannot support a matrix qualification claim.

### 5.3 Oracle MySQL remote disposable environment

- Oracle MySQL Community Server **8.4.13 LTS** in a temporary hosted runner service/container only.
- No local Oracle MySQL or other MySQL Server installation; XAMPP MariaDB 10.11.16 unchanged.
- MariaDB results must remain separately identified and never represent Oracle MySQL qualification.
- Repository-specific GitHub-hosted runner availability must be verified before execution.

### 5.4 MySQL image provenance

**Current status: OWNER APPROVED — CONDITIONAL; EXACT DIGEST AND ACTUAL-RUNNER EVIDENCE PENDING** (Owner Decision Register §32). The approved source/tag is Docker Hub Official MySQL `mysql:8.4.13`, as selected in `.github/workflows/p07-mysql-qualification.yml`. The [digest/platform/integrity verification report](Part-17-P04-Stage-7-MySQL-Image-Digest-Platform-and-Integrity-Verification.md) verifies that the configured `ubuntu-24.04` label maps to intended `linux/amd64` and that the published tag lists `amd64`; it does **not** verify a current immutable image digest, platform-specific manifest, actual runner, signature, attestation or published SBOM. Before qualification use, verify and record the exact immutable SHA-256 digest, selected manifest/platform, source/publisher identity and available integrity evidence; pin the digest and retain retrieval provenance. No image pull, run or use is authorized by source selection alone. The Oracle Container Registry alternative was not selected; its exact 8.4.13 tag remains unverified in the earlier assessment.

### 5.5 Composer production requirements

- Separate production manifest and matching lock profile in the isolated candidate only.
- `composer install --no-dev`, `dev:false`, zero `packages-dev` entries.
- Deny-all scripts/plugins policy; vendor-internal script declarations inspected and documented with no silent exception.
- Exact dependency identities, versions, references, closure and loader-set verification.

### 5.6 Signed release and classification evidence

- Canonical schema-v2 signed manifest with complete inventory and digest verification.
- `bootstrap/core-dependency-classification.json` inside signed inventory and `REQUIRED_ARTIFACTS`.
- Exact provider-bearing package set with exact Core Runtime exception, conditional Passkeys, CRUD opt-in and Tinker risk labels.
- Trust Set external and pinned; release provenance bound to source revision, build identity and digests.

### 5.7 Runtime evidence

HTTP `public/index.php` and CLI `artisan` must verify before autoload/bootstrap, hand authenticated evidence to the guard, fail closed on missing/forged/stale evidence, and register only approved providers before `registerConfiguredProviders()`. Direct bootstrap without evidence must fail closed. Vendor/workspace guard parity must remove the process-local autoload remap.

### 5.8 Stage 6 gaps

Preserve Stage 6 results. Document platform-specific symlink/junction/sharing skips, the Composer-install skip and two legacy bootstrap skips, warnings and deprecations. Resolve applicable gaps through approved isolated qualification checks. Do not weaken controls to eliminate warnings and do not claim skipped scenarios passed.

### 5.9 Reproducibility

Two independent clean builds from the same approved source revision and build profile; compare canonical inventory and artifact digests; document non-deterministic outputs; quarantine any unexplained difference.

### 5.10 Mandatory Claude AI-assisted security review

Use a separate Claude AI session from implementation; supply source, decisions and test evidence; request hostile analysis and bypass attempts across verifier authenticity, digest checks, Provider Guard, dependency graph, HTTP/CLI enforcement and release signing. Record findings with severity and affected components. Critical and high findings must be remediated or explicitly accepted by the owner before acceptance. Preserve the audit report. Do not describe AI review as human certification or a security guarantee.

### 5.11 Evidence retention and stop conditions

Retain commands, versions, logs, candidate bytes/digests, Trust Set metadata (no secrets), verification output, provider lists, negative results, reproducibility comparison and Claude AI audit report. Stop on unauthorized file/path access, production credential/DB/key use, plugin activation/loading, unexplained mismatch, or need for unapproved source/test changes. Quarantine failed candidates; never edit signed bytes in place or switch releases under Stage 7.

### 5.12 Status separation

| Status | Current value |
|---|---|
| 1. Decision approved | **D-06/D-07 APPROVED** in Register §31; D-09 superseded by §30. MySQL image source **OWNER APPROVED — CONDITIONAL** in §32; digest and platform verification pending. |
| 2. Environment ready | **NO** — intended `linux/amd64` platform is established from the workflow/runner documentation, but actual hosted-runner availability, immutable image and selected-platform digests, and exact-digest integrity evidence remain unverified. |
| 3. Execution authorized | **NO** — no separate Stage 7 execution authorization. |
| 4. Qualification completed | **NO** — no candidate, builds or evidence. |
| 5. P-04 accepted | **NO** — NO-GO. |

These statuses are not equivalent and must never be inferred from one another.

## 6. Remaining blockers

1. Approved Docker Hub `mysql:8.4.13` source still requires exact SHA-256 image-index and `linux/amd64` manifest verification, actual-runner/platform evidence, publisher/source and exact-digest integrity-evidence assessment, digest pinning and provenance recording before qualification use (Register §32). The intended runner-platform mapping is verified at documentation level only. A changed source, tag, digest or platform requires new owner approval.
2. Separate Stage 7 execution authorization and CI/workflow-change authorization, if required.
3. Verified GitHub-hosted runner availability for this repository.
4. Production candidate, manifest/lock, installed inventory and classification artifact evidence.
5. Two reproducible builds and digest comparison.
6. Claude AI-assisted audit execution and critical/high finding disposition.
7. Actual signing-key storage/access arrangements and compromise/revocation/rotation procedure before any separately authorized signing operation; Trust Set version/integrity/change controls before any separately authorized Trust Set operation.

D-09 is no longer a blocker.

## 7. Exact owner confirmations required

The owner must:

1. MySQL image **source/tag selection is complete** under Register §32; retain the separate digest, platform, publisher and integrity-evidence verification gates before use. A changed source, tag, digest or platform requires new owner approval.
2. Approve or reject a separate Stage 7 execution authorization with scope, commands, disposable directories, stop rules and retention.
3. Approve CI/workflow changes separately if a hosted runner job is used.
4. Retain separate Stage 8 production build/signing, deployment, plugin activation and plugin execution authorization boundaries.

**Historical owner approval worksheet (D-06/D-07 are now recorded in Register §31; blank cells below are not current status):**

| Item | Owner decision (APPROVE / REJECT) | Owner initials | Date |
|---|---|---|---|
| D-06 signing custody proposal | | | |
| D-07 Trust Set ownership proposal | | | |
| MySQL image provenance | | | |
| Stage 7 execution authorization | | | |
| CI/workflow change authorization | | | |

## 8. Files inspected and files changed

**Inspected:** the six mandatory documents; Register Sections 15, 24–30; `phase17-production-build-profile.md`; `bootstrap/release_integrity.php`; `scripts/p07/build-php.sh`; `.github/workflows/p07-mysql-qualification.yml`; Stage 1–6 implementation/test reports; Stage 7 readiness, blocker, decision, feasibility, entry-gate and human-review-removal reports.

**Changed:** only this report:

`project-management/reports/Part-17-P04-Stage-7-Remaining-Owner-Decisions-and-Execution-Authorization-Readiness.md`.

No Owner Decision Register change was made; proposed entries are included above as pending text only.

## 9. Safety verification

No Stage 7 qualification, PHP build, MySQL integration test, GitHub Actions dispatch, workflow edit, Composer operation, source/test/Vendor modification, key generation/access, Trust Set change, release build/signing, deployment or plugin activation/execution occurred. No database, credential, key or secret value was accessed. No destructive Git command was used; the 326-entry pre-task working tree was preserved.

## 10. Final readiness verdict

**BLOCKED — STAGE 7 EXECUTION AND TECHNICAL EVIDENCE REMAIN PENDING.**

D-06 and D-07 are **OWNER APPROVED** in Register §31. MySQL image source is **OWNER APPROVED — CONDITIONAL** in §32. The intended `ubuntu-24.04` → `linux/amd64` mapping is verified; exact image digest, platform manifest, actual runner and integrity evidence are **PENDING**. Separate Stage 7 execution/CI authorization is not recorded; technical evidence gaps remain as listed in Section 6. The environment is **NOT READY**; Stage 7 is **NOT AUTHORIZED**; P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.
