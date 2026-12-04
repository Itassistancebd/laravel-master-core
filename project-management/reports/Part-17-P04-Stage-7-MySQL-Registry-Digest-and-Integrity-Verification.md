# P-04 Stage 7 — MySQL 8.4.13 Read-Only Registry Digest and Integrity Verification

**Investigation date:** 2026-12-02 (Asia/Dhaka)  
**Final verdict:** **PARTIALLY VERIFIED**. The approved Docker Official Image repository/tag and documented intended platform are established. A live registry manifest response, current digests and exact-digest integrity evidence could not be obtained. **Qualification use remains blocked.**

## 1. Decision and exact repository/tag identity

Owner Decision Register §32 conditionally selects Docker Hub Official MySQL `mysql:8.4.13` (fully qualified `docker.io/library/mysql:8.4.13`), with digest, platform and integrity evidence required before use. Register §31 records D-06 and D-07 as owner approved. Neither decision authorizes Stage 7 execution. The local `.github/workflows/p07-mysql-qualification.yml` has `runs-on: ubuntu-24.04` at line 16 and service `image: mysql:8.4.13` at line 30, without digest or explicit platform pin.

The [Docker Hub Official MySQL page](https://hub.docker.com/_/mysql) and [official-images `library/mysql` metadata](https://github.com/docker-library/official-images/blob/master/library/mysql) list `8.4.13`, `amd64` and `arm64v8`. The latter points to `docker-library/mysql`, an 8.4 Dockerfile and source commit. [Docker's Official Images documentation](https://docs.docker.com/docker-hub/repos/manage/trusted-content/official-images/) identifies Docker's review/publication role. This establishes the Docker Official Image listing and source path, **not** direct Oracle publication or a cryptographic publisher signature. [Oracle's MySQL team](https://blogs.oracle.com/mysql/where-to-find-official-mysql-container-images) expressly distinguishes the two sources.

## 2. Registry metadata retrieval and exact digests

| Required item | Status | Evidence and limitation |
| --- | --- | --- |
| Current `library/mysql:8.4.13` registry resolution | **NOT VERIFIED through live manifest API** | Official public catalog lists the tag; no raw registry response was retrieved. |
| Image-index / manifest-list digest | **NOT VERIFIED** | No complete current manifest body or `Docker-Content-Digest` response. No digest is adopted. |
| Index media type | **NOT VERIFIED** | Public catalog describes a multi-platform image; raw `Content-Type` and manifest media type were unavailable. |
| `linux/amd64` child-manifest digest and descriptor link | **NOT VERIFIED** | Official metadata lists `amd64`, but no verified index descriptor or child manifest was obtained. |
| Image-configuration digest | **NOT VERIFIED** | Platform manifest JSON was unavailable. |
| Registry response timestamp | **NOT AVAILABLE** | No successful live registry response; investigation date above is not a registry response date. |
| SHA-256 recomputation from exact response bytes | **NOT VERIFIED / NOT PERFORMED** | No response bytes to hash or compare against a registry-provided digest. |

Read-only attempts on 2026-12-02: opening `https://registry-1.docker.io/v2/library/mysql/manifests/8.4.13` and `https://hub.docker.com/v2/repositories/library/mysql/tags/8.4.13` through the public research interface returned *URL not accessible*. A local `curl.exe -L --silent --show-error --max-time 15 'https://hub.docker.com/v2/repositories/library/mysql/tags/8.4.13'` failed with exit 7 because it could not connect through configured proxy `127.0.0.1`. The browser access host was unavailable. No credentials, registry authentication, image layers or container operations were used. These access failures do not prove the tag or any integrity object is absent.

Search-indexed Docker Hub image-detail pages contain **time-separated and differing** full digest observations for the same tag; [one example](https://hub.docker.com/layers/library/mysql/8.4.13/images/sha256-5cf1e1293ea42e077e6a22114e6773b9aae3bb8f9933a2acd5a9721518ff8f5b) is an old crawl. A search snippet or historic tag page cannot establish the **current** tag-to-index binding. No such digest was copied into this report, §32, the workflow or any qualification evidence.

## 3. Platform and manifest relationship

The workflow label `ubuntu-24.04` maps to **Linux x64** under [GitHub's current hosted-runner documentation](https://docs.github.com/en/actions/reference/runners/github-hosted-runners); the separate Arm runner label is `ubuntu-24.04-arm`. Thus its **intended** OCI platform is `linux/amd64`. Official-image metadata lists `amd64` for the exact tag. **Documentation-level compatibility: PARTIALLY VERIFIED.** No actual runner was started, and no current index descriptor was inspected to prove that a particular `linux/amd64` child belongs to a verified index digest. A multi-platform tag can select different bytes on another architecture. Index digest, child-manifest digest and configuration digest are distinct and must not be substituted for each other.

## 4. Signature, attestation, SBOM and publisher integrity

| Item for the exact selected digest | Status | What was actually established |
| --- | --- | --- |
| Publisher cryptographic signature | **NOT VERIFIED** | No exact digest, signature object, signer, trust root or verification result. Docker Official Image status is a publication designation. [Docker says Content Trust for Official Images is being retired](https://docs.docker.com/docker-hub/repos/manage/trusted-content/official-images/). |
| Build/SLSA provenance or OCI referrer | **NOT VERIFIED** | No exact-digest referrer/attestation response or signature verification. Source repository and commit metadata are not an attestation bound to image bytes. [Docker build-attestation model](https://docs.docker.com/build/metadata/attestations/). |
| Publisher-published SBOM | **NOT VERIFIED** | No subject digest, format, publisher, document or verification result. [Docker Scout can generate an SBOM itself](https://docs.docker.com/scout/how-tos/view-create-sboms/); that would not prove a publisher-published SBOM. |
| Publisher/source identity | **PARTIALLY VERIFIED** | Docker Official Image listing, source repository and review/publication process are public. Cryptographic publisher identity of the selected bytes remains unverified. |

The public pages inspected did not display these exact-digest objects, but without a verified digest and referrer/signature query their **availability is unknown**, not established as absent. [Docker's trusted-content documentation](https://docs.docker.com/docker-hub/image-library/trusted-content/) describes signed attestations for a distinct Docker Hardened Images class; it does not establish them for `library/mysql:8.4.13`.

## 5. Security and evidence quality

[Docker documents that tags can move and digest references pin bytes](https://docs.docker.com/compose/trust-model/). The current workflow's tag-only reference can therefore change the qualification image without a workflow edit. Digest pinning would fix byte selection once verified, but does not alone prove that Docker or Oracle signed the bytes. Registry availability and actual GitHub-hosted-runner behavior were not exercised.

| Finding | Source type / exact subject | Method and date | Confidence / limit |
| --- | --- | --- | --- |
| Tag, architectures, source path | [Official-images library/mysql](https://github.com/docker-library/official-images/blob/master/library/mysql), primary source metadata for `8.4.13` | Public page opened 2026-12-02 | **High** for listed source metadata; no registry digest. |
| Docker Official Image status | [Docker Hub MySQL](https://hub.docker.com/_/mysql), primary publisher catalog | Public page inspected 2026-12-02 | **High** for listing; no cryptographic image proof. |
| Runner label x64 mapping | [GitHub hosted-runner reference](https://docs.github.com/en/actions/reference/runners/github-hosted-runners), primary documentation | Public page inspected 2026-12-02 | **High** for intended label; actual run unverified. |
| Current raw manifest/index | [Docker Registry endpoint](https://registry-1.docker.io/v2/library/mysql/manifests/8.4.13), intended primary live metadata | Read-only open attempt 2026-12-02; inaccessible | **None** for digest/media type. |
| Docker Hub tag API | [Docker Hub API endpoint](https://hub.docker.com/v2/repositories/library/mysql/tags/8.4.13), intended primary metadata | Read-only open and `curl.exe` attempts 2026-12-02; inaccessible | **None** for current digest. |

## 6. Required next action and authorization boundary

**A separate, narrow authorization proposal is required if registry access or a controlled retrieval is needed to finish this gate.** Its scope should identify an allowed network path and exact read-only endpoints; obtain the current tag manifest bytes and registry digest header, recompute SHA-256 over the exact bytes, inspect and hash the linked `linux/amd64` child manifest and configuration descriptor, and query exact-digest referrers/signature/SBOM metadata with documented verification roots. Record HTTP date, media types, registry hostname, repository, approved tag, index and child digests, platform, source commit, request/response evidence, hashes and limitations. No layer download is needed for manifest-level evidence. If a pull or image execution becomes necessary, obtain a **separate explicit authorization**; this task authorizes neither. A new digest/platform or source/tag change requires owner review under §32. After the digest gate, CI/workflow modification and Stage 7 execution still require their own authorizations.

## 7. Files and safety confirmation

**Inspected, unchanged:** `docs/architecture/phase17-consolidated-owner-decision-register.md` §§31–32; `project-management/reports/Part-17-P04-Stage-7-MySQL-Image-Provenance-Assessment.md`; `project-management/reports/Part-17-P04-Stage-7-MySQL-Image-Provenance-Owner-Approval-Recording.md`; `project-management/reports/Part-17-P04-Stage-7-MySQL-Image-Digest-Platform-and-Integrity-Verification.md`; `project-management/reports/Part-17-P04-Stage-7-Remaining-Owner-Decisions-and-Execution-Authorization-Readiness.md`; `.github/workflows/p07-mysql-qualification.yml`. **Created:** this report. **Updated:** only the MySQL provenance evidence paragraph in `project-management/reports/Part-17-P04-Stage-7-Production-Qualification-Readiness.md`. No owner decision was changed.

No Docker pull/run/create/build/Compose, container, layer download, registry login/credential use, CI workflow modification/dispatch, Stage 7 execution, PHP/MySQL qualification, MySQL/MariaDB installation or change, source/Composer/Vendor change, key/Trust Set access or change, production build/signing, deployment, plugin activation/execution, destructive filesystem action or Git mutation occurred. Existing work was preserved.

**Final statuses:** D-06 **OWNER APPROVED**; D-07 **OWNER APPROVED**; MySQL source/tag **OWNER APPROVED — CONDITIONAL**; index and `linux/amd64` digests **NOT VERIFIED**; signature, attestation and SBOM **NOT VERIFIED**; actual runner **NOT VERIFIED**; Stage 7 **NOT AUTHORIZED**; P-04 **NO-GO**; plugin activation/execution **DISABLED**.

---

## Authorized read-only retrieval follow-up — 2026-12-02

**Authorization:** The Project Owner explicitly authorized the bounded GET/HEAD-only investigation defined in `Part-17-P04-Stage-7-Registry-Metadata-Retrieval-Authorization-Proposal.md` in the subsequent task instruction. That authorization permits metadata retrieval only; it does not alter Owner Decision Register §32 or authorize image use or Stage 7 execution. The proposal's original **PENDING** text is historical; this section records the new task-specific authorization and its observed result.

**Target:** `registry-1.docker.io`, repository `library/mysql`, tag `8.4.13`, intended platform `linux/amd64`. **Attempt time:** 2026-12-02 07:01 UTC (Asia/Dhaka 13:01). One GET was attempted at `https://registry-1.docker.io/v2/library/mysql/manifests/8.4.13`, with `Accept` limited to OCI image index/image manifest and Docker manifest list/image manifest media types. `curl.exe` used `--max-redirs 0` (automatic redirects disabled), `--max-time 15`, `--dump-header -`, `--output NUL`, and reported only HTTP status/content type/remote IP fields. No authorization header, token or credential was supplied; no response body was saved.

**Observed result:** `curl` exit code **7**: `Failed to connect to registry-1.docker.io:443 over proxy 127.0.0.1 after 2027 ms: Could not connect to server`. Reported `HTTP_STATUS=000`, empty content type and empty remote IP. **No HTTP response, response headers, `Date`, registry digest or manifest bytes were received.** The time above is the local observation time, **not** a registry response timestamp. No redirect or authentication challenge was observed, because transport failed before an HTTP exchange. The configured proxy was not changed or bypassed. Under the approved stop condition, no child-manifest, referrer, alternative host, tag, registry or credential request was attempted.

| Required result | Follow-up classification | Evidence limit |
| --- | --- | --- |
| Current tag/index digest | **NOT VERIFIED** | No HTTP/manifest response. No digest is recorded or inferred from earlier indexed pages. |
| `linux/amd64` child-manifest digest and index linkage | **NOT VERIFIED** | No index descriptor; child endpoint was not requested. |
| Index/child media types and configuration digest | **NOT VERIFIED** | No response or manifest JSON. |
| Independent SHA-256 calculation | **NOT POSSIBLE** | No exact response bytes or registry-provided digest to compare. Algorithm would be SHA-256 over unmodified manifest bytes. |
| Signature | **NOT VERIFIED** | No exact digest or signature metadata; availability is unknown. |
| Publisher identity | **PARTIALLY VERIFIED** from prior public Docker Official Image listing/source metadata only; cryptographic binding **NOT VERIFIED** | The transport failure adds no publisher proof. |
| Attestation/provenance | **NOT VERIFIED** | No exact-digest referrer/attestation metadata; availability is unknown. |
| Publisher-published SBOM | **NOT VERIFIED** | No exact-digest SBOM metadata; availability is unknown. |
| Intended runner compatibility | **PARTIALLY VERIFIED** at configuration/documentation level from earlier evidence | No GitHub runner or image platform manifest was observed in this task. |

**Retrieval verdict: BLOCKED by the local network/proxy transport before registry metadata could be obtained.** The image remains unusable for qualification. A future narrow investigation needs an **approved working network path** to the same exact read-only registry endpoint, or a separately approved controlled environment/retrieval method, while preserving the existing host, method, credential, no-layer and no-execution limits. This task does not authorize changing proxy/security settings, using another host or trying CI. The Production Qualification Readiness report remains accurate and was **not changed** because no new digest or integrity evidence was obtained.

**Files changed in this follow-up:** only this existing evidence report, by appending this dated section. No new report, Owner Decision Register, proposal, source, workflow or readiness-file change. **Safety:** one GET attempt failed before an HTTP response. No image, configuration blob or layer was downloaded; no container or CI workflow was executed. No credentials, keys, Trust Set, database, build, signing, deployment, plugin activation or plugin execution were used. Stage 7 remains **NOT AUTHORIZED**; P-04 remains **NO-GO**; plugin activation and execution remain **DISABLED**.

## Direct registry retrieval authorization follow-up — 2026-12-04

**Authorization:** One-time direct/no-proxy HTTPS metadata retrieval authorized by the Project Owner for `registry-1.docker.io`, `library/mysql:8.4.13`, platform `linux/amd64`. No Stage 7 execution, image use, or proxy/network changes were authorized.

**Pre-request endpoint plan:** The first request, only after successful DNS, would have been `GET https://registry-1.docker.io/v2/library/mysql/manifests/8.4.13` with OCI/Docker manifest `Accept` media types and redirects disabled. The child-manifest GET would be issued only if the index was received and linked a `linux/amd64` descriptor. No request was issued because the mandatory DNS gate failed.

**Direct DNS result:** `[System.Net.Dns]::GetHostAddresses('registry-1.docker.io')` failed with `No such host is known`. No HTTPS request, authentication challenge, redirect, or TCP connectivity test occurred. Per authorization, processing stopped at DNS failure; no alternate resolver, route, proxy, registry, or retrieval tool was tried.

| Evidence item | Result |
| --- | --- |
| DNS for `registry-1.docker.io` | **FAILED** in this execution context (`No such host is known`) |
| HTTP method/endpoint used | **None** |
| HTTP status / response headers | **Not available; no request sent** |
| Image index digest | **NOT VERIFIED** |
| `linux/amd64` child digest/linkage | **NOT VERIFIED** |
| SHA-256 comparison | **NOT POSSIBLE**; no manifest bytes |
| Evidence destination | This existing Stage 7 registry evidence report; appended without replacing prior content |

**Verdict: BLOCKED.** The image identity is not ready for owner review. A further attempt requires new owner authorization for an available DNS/network retrieval path or a controlled retrieval environment. No project source, workflow, Composer state, database, proxy, DNS, firewall, adapter, Docker image, or container was changed or accessed.

## Controlled retrieval authorization — environment preflight blocked (2026-12-04)

**Authorization:** One-time metadata-only retrieval for Docker Hub Official `docker.io/library/mysql:8.4.13`, `linux/amd64`. Environment qualification required before network access.

**Environment assessment:** The available local PowerShell execution environment can preserve raw response bytes and construct a no-proxy HTTPS request with redirects disabled, but its latest DNS resolution for `registry-1.docker.io` failed (`No such host is known`; see the preceding direct-retrieval follow-up). The available web/browser retrieval tool does not expose a guarantee that redirects are disabled or that exact response bytes are preserved and hashed. No other already-configured qualifying environment is available in this session.

**Stop condition:** No suitable approved retrieval environment. Per authorization, stopped before any HTTP request. No authentication, redirect, index, child-manifest or digest request was made. No alternate resolver, route, proxy, machine or registry was tried.

**Verdict: BLOCKED — NO APPROVED RETRIEVAL ENVIRONMENT.** Index digest, `linux/amd64` child digest/linkage and SHA-256 checks remain **NOT VERIFIED**. No further owner authorization would make a technically noncompliant tool suitable; a qualifying already-configured environment with working DNS/HTTPS, redirect control and exact-byte preservation must be made available, or a new owner-approved retrieval method/environment must be specified.

No HTTP/TCP connection, image/blob retrieval, Docker, CI, Composer, database, source, workflow, proxy/DNS/network configuration, signing, Trust Set, publication, installation, activation or execution operation occurred. This section was appended to the existing designated report; prior evidence was preserved.

## Dedicated workflow execution authorization — blocked at preflight (2026-12-04)

**Owner authorization:** Approved one dedicated metadata-only GitHub Actions workflow, single-file commit/push, and one dispatch, subject to the stated runner, time, billing, and network restrictions. This authorization did not waive pre-execution checks.

**Local preflight:** Repository remote is `https://github.com/Itassistancebd/laravel-master-core.git`; current branch is `main`. No local `refs/remotes/origin/HEAD` identifies the remote default branch. `.github/workflows/p04-mysql-registry-metadata.yml` does not exist. Existing worktree has 344 status entries (86 tracked modifications and 258 untracked items); none were staged or changed by this attempt.

**GitHub access:** `gh` CLI unavailable; `GITHUB_TOKEN` and `GH_TOKEN` absent; GitHub connector is available but not installed; the only connected GitHub check tool is read-only PR diagnostics and cannot inspect runner/billing status or dispatch workflows. The existing Windows browser could not be accessed because browser URL policy enforcement is unavailable. A read-only `git ls-remote --symref origin HEAD` attempt failed before repository metadata was returned: `fatal: unable to access 'https://github.com/Itassistancebd/laravel-master-core.git/': getaddrinfo() thread failed to start`.

**Result:** Remote default branch, Actions eligibility, hosted-runner availability, billing eligibility and included-usage status could not be verified. No workflow was created, staged, committed, pushed, or dispatched. This is a preflight access blocker; GitHub did not return a billing refusal, so no billing conclusion is claimed. Registry retrieval and all prohibited operations remain unperformed.

**Verdict: BLOCKED — GitHub account/repository preflight unavailable.** Required next input is a connected, authorized GitHub account/tool or a working approved GitHub access environment, followed by confirmation of Actions/billing eligibility. No alternative runner or paid execution path is authorized.

## Recovered Run #1 evidence reconciliation

The user-supplied recovered job-log findings supersede the earlier preflight-only status. [Run #1 evidence](Part-17-P04-Stage-7-Registry-Verification-Run-1.md) records successful job 144654209037, exact-byte tag-index comparison PASS, and one linux/amd64 descriptor. The supplied Step Summary records child comparison PASS with digest and computed hash `sha256:8ab06871f85315a16804c7d32308089e969b40760267cac32ba7f7c5e62de090`. Exact index digest recovery is BLOCKED: summary.md was not appended to GITHUB_STEP_SUMMARY, the log omits the value, and artifact recovery is BLOCKED with zero retained artifacts. No original manifest bytes were recovered. §32 exact-identity owner acceptance is PENDING. P-04 remains NO-GO.

## P0 synchronization reconciliation — Run #1 evidence source and limits (2026-12-05)

Fetched `origin/main` includes the workflow evidence for run `47218499696` / job `144654209037`, commit `4fda17554359ce529e901fb1fb291c617f68f429` (success; `ubuntu-24.04.5`; `workflow_dispatch`). The recovered job log reports successful exact-byte tag-index SHA-256 comparison against `Docker-Content-Digest`, selection of exactly one `linux/amd64` descriptor, and successful child-manifest digest verification. The supplied Step Summary reports the child digest and computed exact-byte hash both as `sha256:8ab06871f85315a16804c7d32308089e969b40760267cac32ba7f7c5e62de090`.

Evidence distinctions: tag-index comparison PASS, but its exact digest value is unavailable; child platform digest/byte-hash comparison PASS per supplied Step Summary; exact tag-index digest recovery BLOCKED; artifact/raw-manifest recovery BLOCKED (zero retained artifacts; original bytes not recovered). No index digest is reconstructed or substituted. §32 owner acceptance of exact immutable image identity and platform remains PENDING; P-04 remains NO-GO. This record does not authorize another registry request, workflow run, image use, or qualification.