# Part 17 / P-04 — Stage 7 Owner Decision Recording

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** D-09 (named independent security reviewer) is superseded. Mandatory human independent review and reviewer identity are removed project-wide; Claude AI-assisted security audit with documented findings replaces this requirement. Security testing and audit evidence remain mandatory.

**Decision IDs:** P04-STAGE7-D01 through P04-STAGE7-D12
**Register:** `docs/architecture/phase17-consolidated-owner-decision-register.md`, Section 29
**Reference:** `project-management/reports/Part-17-P04-Stage-7-Owner-Decision-Package.md`
**Date:** 2026-12-02
**Final verdict:** **PASS — STAGE 7 OWNER DECISIONS RECORDED**
**Stage 7 execution:** NOT AUTHORIZED
**P-04 acceptance:** NO-GO
**Plugin activation / execution:** DISABLED

---

## 1. Decision ID

The owner decisions are recorded as `P04-STAGE7-D01` through `P04-STAGE7-D12` in Owner Decision Register Section 29. No approval date, signature, custodian identity, reviewer identity, credential or host endpoint was invented.

## 2. Approved and pending decisions

### Approved

| ID | Decision | Status |
|---|---|---|
| D-01 | PHP qualification matrix | **OWNER APPROVED** |
| D-02 | Oracle MySQL qualification environment | **OWNER APPROVED — REMOTE DISPOSABLE ENVIRONMENT ONLY** |
| D-03 | Composer scripts and plugins policy | **OWNER APPROVED** |
| D-04 | Production manifest and lock profile | **OWNER APPROVED** |
| D-05 | Production dependency installation | **OWNER APPROVED** |
| D-08 | Candidate and evidence directory | **OWNER APPROVED** |
| D-10 | Stage 6 skips and warnings | **OWNER APPROVED** |
| D-11 | Vendor/workspace guard divergence | **OWNER APPROVED** |
| D-12 | Reproducible builds | **OWNER APPROVED** |

### Pending — not approved

| ID | Decision | Status |
|---|---|---|
| D-06 | Signing key custody | **PENDING — CUSTODIAN IDENTITY REQUIRED** |
| D-07 | External pinned Trust Set | **PENDING — TRUST SET OWNER REQUIRED** |
| D-09 | Independent security reviewer | **PENDING — REVIEWER IDENTITY REQUIRED** |

D-06, D-07 and D-09 are not approved. No custodian, Trust Set owner or reviewer is named.

## 3. Local MySQL installation restriction

Explicitly recorded in Section 29.13: the owner cannot install Oracle MySQL or a separate MySQL Server locally. No local installation is requested, approved or performed. The existing XAMPP MariaDB 10.11.16 environment remains unchanged. No local MySQL installation is a prerequisite for unrelated Laravel Master Core work.

## 4. Remote disposable MySQL qualification approach

D-02 approves investigation of a temporary hosted runner with a disposable Oracle MySQL 8.4.13 LTS service or container, preferably an ephemeral GitHub-hosted environment if isolation and evidence requirements are met. No CI workflow is created or modified without separate authorization. No permanent VPS, cloud server or managed database is provisioned. No production database or credential is used.

If no approved temporary Oracle MySQL environment can be obtained, Oracle MySQL qualification remains **BLOCKED**. MariaDB 10.11.16 results remain separately identified and are never presented as Oracle MySQL 8.4.13 qualification. The qualification requirement is not weakened.

## 5. PHP matrix decisions

Initial qualification target: **PHP 8.4.28**. Remaining targets: **PHP 8.3.37** and **PHP 8.5.12**. The full matrix is not claimed qualified until each version has evidence. The owner's existing PHP installation does not need to be replaced for this decision.

## 6. Composer policy

Strict deny-all policy for Composer scripts and plugins. No unapproved plugin or script execution. Vendor-internal script requirements are inspected and documented. No silent exception; any required exception needs a separate documented owner decision. The development manifest and lock are not modified as a workaround.

## 7. Signing and Trust Set custody status

Controlled signing-key custody is required, but no production signing key is generated and no custodian identity is invented (D-06 PENDING). An external pinned Trust Set separate from the candidate is required, but no production Trust Set is created, signed or published and no owner or custody arrangement is invented (D-07 PENDING).

## 8. Independent reviewer status

Independent security review remains mandatory. No reviewer identity is assumed or invented, and review is not claimed complete (D-09 PENDING). The reviewer is recorded only after explicit owner identification and approval.

## 9. Stage 6 remediation decisions

Stage 6 results are preserved. All platform-specific skips, Composer-install skip, bootstrap skips, warnings and deprecations are documented. Applicable gaps are resolved through approved isolated qualification checks. Security controls are not modified merely to eliminate warnings, and unexecuted scenarios are not claimed as passed.

## 10. Stage 7 and Stage 8 authorization boundaries

Stage 7 execution is **not** authorized by this recording; a separate execution authorization is required. Stage 8 production build and signing remain separately unauthorized. Deployment remains unauthorized. No package approval policy is broadened. No Stage 3 canonical classification or Stage 4/5 security contract is weakened. No production credentials, keys or databases are used for disposable qualification. P-04 acceptance remains **NO-GO**; plugin activation and execution remain **DISABLED**.

## 11. Exact files changed

1. `docs/architecture/phase17-consolidated-owner-decision-register.md` — appended Section 29 with D-01 through D-12 statuses and boundaries.
2. `project-management/reports/Part-17-P04-Stage-7-Owner-Decision-Recording.md` — created this report.

Sections 1–28 and all historical decisions were preserved. No earlier decision was rewritten or removed. The owner decision package report was not altered.

## 12. Confirmation of no technical execution

No database or MySQL server was installed. No Composer or PHPUnit command was run. No PHP application code was executed. No source or test file, Composer manifest, lockfile, Vendor directory, CI workflow, production artifact, signing key, Trust Set, cache, environment file or deployment target was modified. No plugin was activated or executed. No destructive Git command was used; all existing tracked and untracked changes were preserved.

## 13. Final verdict

**PASS — STAGE 7 OWNER DECISIONS RECORDED.**

Nine decisions are approved and three remain pending as required. Stage 7 qualification has not started; separate authorization is still required. P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.
