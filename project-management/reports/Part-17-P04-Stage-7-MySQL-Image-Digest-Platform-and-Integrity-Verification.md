# P-04 Stage 7 — MySQL 8.4.13 Image Digest, Platform and Integrity Verification

**Date:** 2026-12-02 (Asia/Dhaka)  
**Executive verdict:** **CONDITIONALLY VERIFIED — ADDITIONAL EVIDENCE REQUIRED**. Source/tag and intended runner platform are established. The current immutable image digest and exact-digest integrity metadata are not verified; the image cannot be used for qualification.

## 1. Existing owner decisions

The authoritative Owner Decision Register §31.1–31.2 records D-06 and D-07 as **OWNER APPROVED**. Section 32 (`P04-MYSQL-IMAGE-PROVENANCE-APPROVAL-010`) conditionally approves Docker Hub Official MySQL `mysql:8.4.13` **source and tag only**; its digest and target-platform evidence were pending, and it explicitly does not authorize pulling, running or using the image. Stage 7 execution remains **NOT AUTHORIZED**. The earlier provenance assessment and approval-recording report were inspected as historical technical and decision evidence, not as proof of a current digest.

## 2. Existing workflow and intended runner platform

`.github/workflows/p07-mysql-qualification.yml` line 16 has `runs-on: ubuntu-24.04`; lines 28–30 declare service image `mysql:8.4.13`. There is no explicit service `platform` or digest pin. [GitHub's hosted-runner reference](https://docs.github.com/en/actions/reference/runners/github-hosted-runners) maps **`ubuntu-24.04` to Linux x64**, and distinguishes its Arm64 label `ubuntu-24.04-arm`. The [runner-images inventory](https://github.com/actions/runner-images) agrees. Thus the **configured/intended** runner is Linux x64, OCI **`linux/amd64` — VERIFIED as a configuration mapping**. An actual runner's OS/architecture, service resolution and repository-specific runner availability are **PENDING** because no workflow was run. No owner architecture choice is needed merely to interpret this existing label.

## 3. Docker Hub repository, tag and source identity

The [Docker Hub MySQL page](https://hub.docker.com/_/mysql) labels `mysql` a **Docker Official Image** and lists `8.4.13`; the [tag listing](https://hub.docker.com/_/mysql/tags?name=8.4) also shows it, with `linux/amd64` and `linux/arm64/v8` entries and a relative last-pushed time. Exact repository identity is **`docker.io/library/mysql`**, with `mysql:8.4.13` as the workflow shorthand. The [official-images library metadata](https://github.com/docker-library/official-images/blob/master/library/mysql) lists tag `8.4.13`, architectures `amd64, arm64v8`, Dockerfile directory `8.4` and source repository `docker-library/mysql` with a source commit. [Docker's Official Images policy](https://docs.docker.com/docker-hub/repos/manage/trusted-content/official-images/) says Docker's sponsored team reviews and publishes these images. The [image page](https://hub.docker.com/_/mysql) credits the Docker Community and MySQL Team as maintainers. This proves the **Docker Official Image publication path**, not direct Oracle publication or an Oracle cryptographic signature. [Oracle's MySQL team](https://blogs.oracle.com/mysql/where-to-find-official-mysql-container-images) distinguishes its Oracle Container Registry image from Docker Hub's Official Image.

## 4. Digest findings and OCI manifest analysis

| Digest type | Role | Current result |
| --- | --- | --- |
| Image index / manifest-list digest | Identifies the multi-platform selection object; appropriate primary `docker.io/library/mysql@sha256:<index>` pin when accompanied by explicit `linux/amd64` verification. | **PENDING**. No complete current registry manifest response was retrieved and cross-checked. |
| `linux/amd64` image-manifest digest | Identifies the selected runnable platform manifest; must be recorded and checked against the index's descriptor. | **PENDING**. Hub tag listings expose only abbreviated platform digest text; search-indexed layer pages expose different historical full digests. |
| Image-configuration digest | Identifies the config JSON referenced by the platform manifest; it is neither the index digest nor the manifest digest. | **PENDING**. No manifest/config JSON was retrieved. |
| Manifest media types | Distinguish OCI index/manifest from Docker manifest list/image manifest. | **PENDING**. The accessible tag pages describe a multi-platform image but did not yield a complete authoritative `Content-Type` plus raw manifest body. |

The [Docker Hub tag page](https://hub.docker.com/_/mysql/tags?name=8.4) displays `8.4.13` with both supported platforms but truncates digest values. Search-indexed [Hub image-detail snapshots](https://hub.docker.com/layers/library/mysql/8.4.13/images/sha256-5cf1e1293ea42e077e6a22114e6773b9aae3bb8f9933a2acd5a9721518ff8f5b) display full index and platform-manifest values from earlier crawls; another [indexed snapshot](https://hub.docker.com/layers/library/mysql/8.4.13/images/sha256-72c368d898861f3b3a07af0e6d690400f44f048799ed46822783d9224cc2c86d) differs. These are **time-separated observations**, not an authoritative current tag-to-index binding. None is adopted as a verified digest or copied into a qualification pin.

The public Docker Hub API request `GET https://hub.docker.com/v2/repositories/library/mysql/tags/8.4.13` was attempted through the research browser but inaccessible there. A local **read-only HTTP GET** to that URL failed with a connection-closed error; `curl.exe` reported that the configured proxy at `127.0.0.1` could not be reached. Neither attempt downloaded an image layer or authenticated. A Docker Registry manifest request, digest header comparison, child-descriptor verification and config-digest inspection therefore remain **unperformed**.

## 5. Platform compatibility

The existing workflow's `ubuntu-24.04` maps to x64/`linux/amd64` in GitHub's current documentation. Docker Hub's tag listing and official-images source metadata list an `amd64` image for `8.4.13`. **Intended platform compatibility: VERIFIED at documentation/configuration level.** The exact `linux/amd64` manifest digest and actual runner/service-platform evidence are **PENDING**. Because the image is multi-platform, a tag-only reference does not prove which manifest a future runner selected.

## 6. Signature, attestation and SBOM status

| Evidence item for the exact selected digest | Classification | Basis / limit |
| --- | --- | --- |
| Cryptographic publisher signature | **NOT FOUND** in inspected public tag/source pages; **NOT VERIFIED** | No exact-digest signature object, trusted signer identity, signature bytes or verification result was obtained. Docker says [Docker Content Trust for Official Images is being retired](https://docs.docker.com/docker-hub/repos/manage/trusted-content/official-images/); generic DCT support cannot prove this tag is signed. |
| SLSA/build-provenance attestation | **NOT FOUND** in inspected pages; **NOT VERIFIED** | A Dockerfile and Git commit in official-images metadata are source references, not a verified attestation bound to the image digest. No exact-digest attestation/referrer response was obtained. [Docker attestation model](https://docs.docker.com/build/metadata/attestations/). |
| OCI referrers / publisher-identity attestation | **INACCESSIBLE / NOT VERIFIED** | No authoritative referrers response for a confirmed digest could be queried; digest is pending. Absence cannot be inferred. |
| Publisher-published SBOM | **NOT FOUND** in inspected pages; **NOT VERIFIED** | No format, subject digest, publisher or signature could be established. [Docker Scout may generate an SBOM when no attached SBOM exists](https://docs.docker.com/scout/how-tos/view-create-sboms/); a generated analysis is not a publisher-attested SBOM. |
| Docker Official Image listing and source metadata | **VERIFIED** as publication metadata | Curated publication status and source pointers are not cryptographic signature/attestation/SBOM verification. [Docker Hub](https://hub.docker.com/_/mysql), [official-images metadata](https://github.com/docker-library/official-images/blob/master/library/mysql). |

**NOT FOUND** means no item was identified in the inspected accessible sources; it does **not** establish definitive nonexistence in the registry. The [Docker trusted-content documentation](https://docs.docker.com/docker-hub/image-library/trusted-content/) expressly describes signed SBOM/provenance for **Docker Hardened Images** as a separate product class; that statement must not be projected onto this ordinary Docker Official Image.

## 7. Security and reproducibility assessment

Docker [documents that tags are mutable and digest pins prevent silent tag movement](https://docs.docker.com/compose/trust-model/). The workflow currently uses only a tag, so later publication can change tested bytes without a workflow diff. Pinning a verified index digest, explicitly checking `linux/amd64` and retaining its child-manifest digest would fix byte selection for a later separately approved run; it would **not** prove the publisher's cryptographic identity without verifiable signature/attestation evidence. Docker Official Image curation and source metadata reduce identity ambiguity but do not close a supply-chain compromise scenario. Registry availability, tag retention and exact-digest retrieval on the eventual runner are untested. A fresh image digest, source, tag or platform requires new owner approval under Register §32. Evidence retention must preserve immutable references and sanitized source responses rather than a screenshot or floating tag alone.

## 8. Exact pinning and evidence record required before use

After a separately authorized controlled metadata/retrieval task, verify the registry's complete current tag manifest response and `Docker-Content-Digest` (or equivalent authoritative digest), hash/cross-check the returned bytes when available, follow the `linux/amd64` descriptor to its child manifest, verify its digest and media type, and record the referenced configuration digest. Re-query to detect a tag movement during verification. Record `docker.io`, `library/mysql`, approved tag `8.4.13`, retrieval UTC timestamp, index digest and media type, `linux/amd64` descriptor/manifest digest and media type, config digest, runner label/OS/architecture, exact retrieval endpoint/method and sanitized response hashes, source metadata commit, signature/attestation/SBOM search and verification outcomes. Later use must be `docker.io/library/mysql@sha256:<verified-index-digest>` with platform check; the exact reference is intentionally **not filled in** here. Any new digest is a new owner decision under §32.

## 9. Verified facts versus assumptions

**Verified:** Register §§31–32 decision status; workflow `ubuntu-24.04` and tag-only `mysql:8.4.13`; GitHub documentation's x64 mapping for that runner label; Docker Hub's Official Image and exact tag listing; official-images source metadata for `8.4.13` and `amd64`; documentation-level platform match.

**Unverified / do not infer:** current tag-to-index digest; raw manifest media type and bytes; exact `linux/amd64` manifest and config digests; actual runner instance and image resolution; signature, SLSA provenance, OCI referrers, publisher-attested SBOM, cryptographic publisher proof; whether Docker Hub API is reachable from the project's eventual runner; any image pull, server version or MySQL qualification outcome.

## 10. Evidence sources and access date

Public primary sources accessed **2026-12-02 (Asia/Dhaka)**: [Docker Hub Official MySQL](https://hub.docker.com/_/mysql); [Docker Hub tag listing](https://hub.docker.com/_/mysql/tags?name=8.4); [official-images library/mysql metadata](https://github.com/docker-library/official-images/blob/master/library/mysql); [Docker Official Images policy](https://docs.docker.com/docker-hub/repos/manage/trusted-content/official-images/); [Docker trusted-content classes](https://docs.docker.com/docker-hub/image-library/trusted-content/); [Docker tag/digest trust model](https://docs.docker.com/compose/trust-model/); [Docker attestation model](https://docs.docker.com/build/metadata/attestations/); [Docker Scout SBOM behavior](https://docs.docker.com/scout/how-tos/view-create-sboms/); [GitHub hosted runners](https://docs.github.com/en/actions/reference/runners/github-hosted-runners); [GitHub runner-images](https://github.com/actions/runner-images); [Oracle MySQL team publisher distinction](https://blogs.oracle.com/mysql/where-to-find-official-mysql-container-images). Search-indexed Docker Hub image-detail pages noted in §4 were used **only** to demonstrate why an old full digest cannot be treated as current binding. No third-party digest was adopted.

## 11. Remaining blockers and next separately authorized actions

1. **Controlled registry-metadata verification**: authorize a narrow, read-only retrieval of the current manifest/index and platform child, and signature/referrer/SBOM metadata for the approved tag, with no image-layer download or container execution. If that cannot establish the required digest/evidence, propose a separately authorized controlled retrieval; do not silently broaden this task.
2. Record an owner-approved exact digest and platform **after** verification, as required by Register §32. No duplicate source/tag approval is needed. A changed repository, tag, digest or platform needs a distinct owner decision.
3. Separately authorize any CI/workflow change to pin the digest, and Stage 7 execution. Verify actual hosted-runner availability and image resolution then. Preserve all other production candidate, reproducibility, security-review, signing/Trust Set and release gates. The environment is **NOT READY**.

## 12. Files inspected and changed

**Inspected, unchanged:** `docs/architecture/phase17-consolidated-owner-decision-register.md` §§31–32; `project-management/reports/Part-17-P04-Stage-7-MySQL-Image-Provenance-Assessment.md`; `project-management/reports/Part-17-P04-Stage-7-MySQL-Image-Provenance-Owner-Approval-Recording.md`; `project-management/reports/Part-17-P04-Stage-7-Remaining-Owner-Decisions-and-Execution-Authorization-Readiness.md`; `project-management/reports/Part-17-P04-Stage-7-Remote-Environment-Feasibility.md`; `.github/workflows/p07-mysql-qualification.yml`.  
**Created:** only this report. **Updated:** active Stage 7 readiness report, solely to distinguish the now-verified intended runner platform from still-pending actual runner and image digest evidence. Historical reports and Register §32 were preserved.

## 13. Safety verification and final project status

Only local read-only inspection, public documentation/metadata research and the stated documentation changes occurred. No Docker pull/run/build/create, image layer download, container startup, registry login/credential use, CI trigger/workflow edit, PHP/MySQL test, MySQL/MariaDB installation/change, source/test/Composer/Vendor change, signing-key or Trust Set operation, release artifact, signing, deployment, plugin activation/execution, Git mutation, deletion or cleanup occurred. Existing work was preserved.

| Item | Status |
| --- | --- |
| D-06 | **OWNER APPROVED** |
| D-07 | **OWNER APPROVED** |
| MySQL image source/tag | **OWNER APPROVED — CONDITIONAL** |
| Exact immutable digest | **PENDING** |
| Runner platform | **VERIFIED for intended `ubuntu-24.04` → Linux x64 / `linux/amd64`; actual runner PENDING** |
| Image platform compatibility | **VERIFIED at published-metadata level; exact manifest/actual run PENDING** |
| Signature | **NOT FOUND in accessible evidence; NOT VERIFIED** |
| Attestation / provenance | **NOT FOUND or INACCESSIBLE for exact digest; NOT VERIFIED** |
| Published SBOM | **NOT FOUND in accessible evidence; NOT VERIFIED** |
| Stage 7 execution | **NOT AUTHORIZED** |
| P-04 | **NO-GO** |
| Plugin activation | **DISABLED** |
| Plugin execution | **DISABLED** |

**Final verdict: CONDITIONALLY VERIFIED — ADDITIONAL EVIDENCE REQUIRED.**
