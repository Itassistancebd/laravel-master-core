# P-04 Stage 7 — MySQL Image Provenance Owner Approval Recording

**Date:** 2026-12-02 (Asia/Dhaka)  
**Verdict:** **SOURCE SELECTION RECORDED — CONDITIONAL; STAGE 7 NOT AUTHORIZED**

## 1. Owner approval basis

The Project Owner explicitly approved **“Docker Hub Official MySQL image: `mysql:8.4.13`”**, conditional on exact immutable SHA-256 digest verification, target platform verification and recording, image source/publisher verification, available integrity-evidence verification, and recording all provenance evidence before any qualification use. The Project Owner explicitly stated: **“Stage 7 execution is NOT authorized.”** This is an approval of image **source and tag only**, not an approval of a digest, platform or qualification run.

## 2. Approved source and tag

Docker Hub Official MySQL Image, repository/tag `mysql:8.4.13` (`docker.io/library/mysql:8.4.13`). The prior [technical assessment](Part-17-P04-Stage-7-MySQL-Image-Provenance-Assessment.md) documents the source comparison and exact-tag listing. Its historical **PENDING OWNER APPROVAL** proposal is now superseded by the owner's present decision; its unverified technical evidence remains unverified.

## 3. Authoritative register reference

Before editing, the final register section was **§31**, and no existing image-source approval was found. The decision was appended as **§32, `P04-MYSQL-IMAGE-PROVENANCE-APPROVAL-010`**, titled **“Docker Hub Official MySQL 8.4.13 Image Source Selection”**, with status **OWNER APPROVED — CONDITIONAL**. Register §31 continues to govern D-06 and D-07 without duplication.

## 4. Conditions before image use

Verify the exact SHA-256 image digest from authoritative read-only registry metadata or a separately authorized controlled retrieval; verify and record image-index and target-platform manifest digests where applicable; verify the platform, Docker Hub source and publisher identity; assess available signatures, attestations, SBOM and other integrity evidence for that exact digest without presuming their presence. Pin the verified digest and retain retrieval date, source, repository, tag, digest, platform, verification method and sanitized supporting evidence. A change to repository, tag, digest or platform requires **new owner approval**. Missing or inconsistent evidence prevents qualification use.

## 5. Current verification status

| Item | Status |
| --- | --- |
| Image source/tag | **OWNER APPROVED — CONDITIONAL** |
| Exact SHA-256 digest | **PENDING VERIFICATION**; no digest copied or approved |
| Target platform | **PENDING VERIFICATION** |
| Source/publisher and image integrity evidence for selected digest | **REQUIRED BEFORE USE**; signature/attestation/SBOM availability not established |
| Image retrieval/use | **NOT AUTHORIZED** by this decision |

## 6. Remaining technical blockers

Digest/platform/source/integrity verification and retained provenance; repository-specific hosted-runner availability; separate CI/workflow-change authorization if required; separate Stage 7 execution authorization; production candidate, installed inventory, signed classification/release evidence, reproducibility and mandatory security-review evidence. Signing-key custody operations and External Trust Set operations retain their separate verification and authorization gates. The environment is **NOT READY**.

## 7. Files changed

- `docs/architecture/phase17-consolidated-owner-decision-register.md` — appended §32 only.
- `project-management/reports/Part-17-P04-Stage-7-Remaining-Owner-Decisions-and-Execution-Authorization-Readiness.md` — updated active image-source status and dependent readiness/blocker text; earlier proposals remain historical.
- `project-management/reports/Part-17-P04-Stage-7-MySQL-Image-Provenance-Owner-Approval-Recording.md` — created this record.

The prior provenance assessment was inspected and **not modified**.

## 8. Safety verification

Documentation changes only. No Docker image pull/run, container operation, registry-credential access, GitHub Actions trigger, CI workflow change, Stage 7 qualification, PHP/MySQL test, MySQL/MariaDB installation or change, source/test/Composer/Vendor change, signing-key or Trust Set operation, release artifact, signing, deployment, plugin activation or plugin execution occurred. No Git mutation, deletion or cleanup occurred. Existing tracked and untracked work was preserved.

## 9. Final verdict and separate statuses

**SOURCE SELECTION RECORDED — CONDITIONAL; STAGE 7 NOT AUTHORIZED.**

| Item | Status |
| --- | --- |
| D-06 | **OWNER APPROVED** (§31.1) |
| D-07 | **OWNER APPROVED** (§31.2) |
| MySQL image source | **OWNER APPROVED — CONDITIONAL** (§32) |
| Digest verification | **PENDING** |
| Platform verification | **PENDING** |
| Stage 7 execution | **NOT AUTHORIZED** |
| P-04 | **NO-GO** |
| Plugin activation | **DISABLED** |
| Plugin execution | **DISABLED** |
