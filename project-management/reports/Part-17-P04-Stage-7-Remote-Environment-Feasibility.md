# Part 17 / P-04 — Stage 7 Remote Qualification Environment Feasibility

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** D-09's human independent reviewer requirement is removed. Claude AI-assisted security audit is the accepted review approach; security testing and audit evidence remain mandatory. D-09 is not a current Stage 7 blocker.

**Task:** Read-only feasibility assessment
**Date:** 2026-12-02
**Final recommendation:** **CONDITIONAL GO**
**Stage 7 execution:** NOT AUTHORIZED
**P-04 acceptance:** NO-GO
**Plugin activation / execution:** DISABLED

---

## 1. Current authorization status

Owner Decision Register Section 29 records D-01 and D-02 as approved: initial PHP 8.4.28, remaining 8.3.37 and 8.5.12, and a **remote disposable environment only** for Oracle MySQL qualification. The owner explicitly cannot install Oracle MySQL or another MySQL Server locally, and XAMPP MariaDB 10.11.16 must remain unchanged. Section 29 also states that CI workflow changes require separate authorization and that Stage 7 execution is not authorized by that section.

D-06 signing custodian, D-07 Trust Set owner and D-09 independent reviewer remain **PENDING**. No identity, credential, key or Trust Set is invented in this report.

## 2. Verified capabilities and source evidence

### VERIFIED — GitHub-hosted runner and service containers

Official GitHub documentation confirms:

- service containers are supported per job and destroyed when the job completes;
- service containers require a Linux runner; GitHub-hosted runners must use Ubuntu;
- a job running directly on the runner reaches a service through mapped ports, and service containers are connected over a Docker bridge network;
- standard GitHub-hosted Ubuntu runners are fresh VMs; `ubuntu-24.04` / `ubuntu-latest` provide 4 CPU, 16 GB RAM and 14 GB SSD for public repositories (2 CPU / 8 GB for private repositories).

Sources: `https://docs.github.com/en/actions/tutorials/use-containerized-services/use-docker-service-containers`, `https://docs.github.com/en/actions/reference/runners/github-hosted-runners`, `https://docs.github.com/en/actions/concepts/runners/github-hosted-runners`.

### VERIFIED — MySQL 8.4.13 container image

Docker Hub's official `mysql` image lists supported tags `8.4.13`, `8.4`, and `8.4.13.1`, with `linux/amd64` and `linux/arm64v8` builds. The image is maintained by the Docker Community and the MySQL Team.

Source: `https://hub.docker.com/_/mysql/`.

**Important distinction:** Oracle's documentation states that the Docker Hub official image is not the Oracle-supported MySQL image; Oracle supports images in the Oracle Container Registry (`container-registry.oracle.com/mysql/community-server:<tag>`). The exact OCR tag for 8.4.13 was not verified here. Source: `https://blogs.oracle.com/mysql/where-to-find-official-mysql-container-images` and `https://dev.mysql.com/doc/refman/8.4/en/docker-mysql-getting-started.html`.

### VERIFIED — exact PHP patch build pattern exists locally

The repository already contains `.github/workflows/p07-mysql-qualification.yml`, which:

- runs on `ubuntu-24.04`;
- uses a `mysql:8.4.13` service container with run-scoped database/user/password values and health checks;
- builds exact PHP versions 8.3.37, 8.4.28 and 8.5.12 from source via `scripts/p07/build-php.sh`;
- verifies each source tarball SHA-256 before building;
- configures `--with-pdo-mysql=mysqlnd` and verifies required extensions plus `PDO::getAvailableDrivers()`;
- uploads sanitized evidence artifacts with 90-day retention.

Sources: `.github/workflows/p07-mysql-qualification.yml` lines 13–96 and `scripts/p07/build-php.sh` lines 4–132. This is **source-verified local capability**, not proof that a run currently succeeds or that runner availability has been verified for this repository.

### VERIFIED — setup-php minor-line support

`shivammathur/setup-php` documents GitHub-hosted support for PHP 8.3, 8.4 and 8.5 and supports extensions such as `pdo_mysql`. However, its `php-version` input accepts major/minor versions, and the documented behaviour is to install the latest patch for a minor input. Issue #704 ("PHP patch version ignored") confirms exact patch pinning is not supported and is labelled `enhancement` / `needs-funding`.

Source: `https://github.com/shivammathur/setup-php` and `https://github.com/shivammathur/setup-php/issues/704`.

**Conclusion:** exact 8.3.37 / 8.4.28 / 8.5.12 qualification requires the existing source-build pattern or another verified exact-version mechanism, not simple setup-php patch pinning.

### UNVERIFIED — availability for this repository

No GitHub API query, workflow dispatch or run was performed. Availability of hosted runner minutes, workflow dispatch permission, runner images at execution time, network access to `php.net`/Docker Hub and artifact retention for this repository is **UNVERIFIED**. No remote environment is claimed to be currently available.

## 3. Investigation findings

| # | Topic | Finding |
|---|---|---|
| 1 | GitHub-hosted runner availability | Capability verified generally by official docs; repository-specific availability UNVERIFIED. Use `ubuntu-24.04`; avoid `ubuntu-slim` because service containers/Docker-in-Docker are unsupported in unprivileged single-CPU containers. |
| 2 | Temporary Oracle MySQL 8.4.13 service/container | Feasible: official image tag exists and existing workflow already declares it. OCR image is the Oracle-supported source; exact OCR tag not verified. Image provenance needs owner decision. |
| 3 | PHP 8.4.28 / 8.3.37 / 8.5.12 runtime | Exact versions are externally real and locally pinned by SHA-256 in `scripts/p07/build-php.sh`; source-build pattern is verified in repo. setup-php cannot pin those patches. |
| 4 | PDO_MYSQL compatibility | Verified in build script: `--with-pdo-mysql=mysqlnd`, extension checks and `PDO::getAvailableDrivers()` assertion. Service container exposes MySQL over mapped port. |
| 5 | Isolated candidate and evidence storage | Proposed: use runner workspace plus `$RUNNER_TEMP`-derived candidate/evidence directories; upload sanitized artifacts. Must avoid tracked project tree and destructive cleanup. |
| 6 | Temporary signing and verification test | **BLOCKED pending D-06/D-07.** No production key, Trust Set owner or custodian is named. Ephemeral qualification signing was used in Stage 6 fixtures but cannot represent production custody. |
| 7 | Network and service isolation | Service containers use Docker bridge networking; runner-machine jobs require explicit port mapping. Existing workflow uses run-scoped schema/user/password and random host port. No production DB or credential. |
| 8 | Evidence retention and reproducibility | Existing workflow uploads artifacts with 90-day retention. Two independent builds are not currently implemented; Stage 7 must add them under separate authorization. |
| 9 | Resource and execution requirements | Hosted Ubuntu runner 4 CPU/16 GB/14 GB (public) or 2 CPU/8 GB (private); PHP source builds plus DB probes. Existing P-07 job timeout is 45 minutes. Three PHP targets and two reproducible builds could require six jobs. |
| 10 | Workflow changes / owner authorization | Required. No CI workflow may be created or modified without separate owner authorization. Stage 7 execution authorization and D-06/D-07/D-09 resolutions are also required. |

## 4. Proposed remote qualification architecture

**PROPOSED, NOT AUTHORIZED:**

1. Use an ephemeral GitHub-hosted `ubuntu-24.04` runner with `workflow_dispatch`.
2. Attach a disposable `mysql:8.4.13` (or verified OCR 8.4.13-equivalent) service container with run-scoped schema/user/password and a random host port.
3. Build each approved PHP patch from the existing SHA-256-pinned source script; verify exact version and PDO_MYSQL.
4. Build the production-shaped `--no-dev` candidate in an isolated directory; retain manifest/lock/installed/classification bytes and digests.
5. Run Stage 5 graph checks, HTTP/CLI entrypoint checks and provider-ordering checks against the candidate.
6. Upload sanitized evidence artifacts only; no private key, credential or `.env` value.
7. Repeat in a second clean runner for reproducibility and compare canonical digests.
8. Quarantine failed candidates; never switch a release.

## 5. Gaps that prevent an unconditional GO

1. No verified GitHub run or workflow dispatch for this repository.
2. No CI workflow change authorization.
3. No Stage 7 execution authorization.
4. D-06 signing custodian, D-07 Trust Set owner and D-09 independent reviewer are pending.
5. Docker Hub vs Oracle Container Registry image provenance is unresolved.
6. Exact OCR 8.4.13 image tag is not verified.
7. Two reproducible builds are not implemented.
8. Temporary signing/Trust Set arrangements cannot be finalized pending custody decisions.

## 6. Required owner decisions before execution

- Authorize Stage 7 execution on a temporary hosted runner.
- Authorize the exact workflow change or a separate temporary execution mechanism.
- Select image provenance: existing `mysql:8.4.13` Docker Official Image or a verified OCR equivalent.
- Name the signing custodian (D-06), Trust Set owner (D-07) and independent reviewer (D-09).
- Confirm artifact retention period and sanitized evidence boundary.
- Confirm that no permanent cloud infrastructure is provisioned.

## 7. Safe execution constraints

- Do not install Oracle MySQL or another MySQL Server locally.
- Do not modify XAMPP MariaDB 10.11.16.
- Do not use production credentials, databases, keys or Trust Sets.
- Do not modify source, tests, Composer files, Vendor or CI workflows without explicit authorization.
- Stop if the runner cannot provide exact PHP versions, MySQL 8.4.13, PDO_MYSQL or isolated evidence storage.
- Do not sign, deploy or activate plugins.

## 8. Files inspected

- `docs/architecture/phase17-consolidated-owner-decision-register.md`, Sections 9.4, 10.1, 15, 24–29
- `project-management/reports/Part-17-P04-Stage-7-Production-Qualification-Readiness.md`
- `project-management/reports/Part-17-P04-Stage-7-Blocker-Resolution-Plan.md`
- `project-management/reports/Part-17-P04-Stage-7-Owner-Decision-Package.md`
- `project-management/reports/Part-17-P04-Stage-7-Owner-Decision-Recording.md`
- `.github/workflows/p07-mysql-qualification.yml`
- `.github/workflows/plugin-runtime-mysql-integration.yml`
- `scripts/p07/build-php.sh`
- Official GitHub Actions service-container and runner documentation (web)
- Docker Hub `mysql` official image documentation (web)
- Oracle MySQL container image documentation (web)
- `shivammathur/setup-php` documentation and issue #704 (web)

## 9. Confirmation of no execution or modification

No MySQL or PHP installation was performed. No Composer, PHPUnit, PHP application, workflow, build, signing, deployment or database operation was run. No source, test, Composer, Vendor, CI, Trust Set, key, cache or release file was modified. This report was the only file created; the 324-entry pre-assessment working tree was preserved. No destructive Git command was used and no secret value was read or reported.

## 10. Final recommendation

**CONDITIONAL GO.**

A remote hosted-runner approach is technically feasible and strongly supported by existing repository patterns and verified external capabilities. It is not currently executable because repository-specific runner availability is unverified, Stage 7 execution and workflow changes are not authorized, three owner decisions remain pending, and image provenance/reproducibility details require approval. No remote environment is claimed to be available.

Stage 7 remains **NOT AUTHORIZED**. P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.
