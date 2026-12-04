# P-04 Stage 7 — Registry Metadata Retrieval Authorization Proposal

**OWNER APPROVAL: PENDING**  
**Authorization ID:** `P04-STAGE7-REGISTRY-METADATA-RETRIEVAL-011`  
**Prepared:** 2026-12-02 (Asia/Dhaka)  
**Purpose:** Propose one bounded, read-only verification of the conditionally approved Docker Hub Official MySQL image. **This document grants no retrieval or execution authority.**

## 1. Existing decision and evidence boundary

Owner Decision Register §32 conditionally approves **Docker Hub Official `mysql:8.4.13` as source and tag only**. It requires exact digest, target-platform, publisher/source and available integrity evidence before qualification use; it does not authorize pulling, running or using the image. Register §31 approves D-06/D-07 roles without granting key or Trust Set operations. The current `.github/workflows/p07-mysql-qualification.yml` selects `ubuntu-24.04` and the unpinned `mysql:8.4.13` service. The [read-only registry investigation](Part-17-P04-Stage-7-MySQL-Registry-Digest-and-Integrity-Verification.md) verified the public Official Image listing and intended `linux/amd64` mapping, but no live manifest/index response or exact digest was obtained because the metadata endpoints were inaccessible. Index digest, child-manifest digest, signature, attestation and published SBOM remain **NOT VERIFIED**. Stage 7 execution remains **NOT AUTHORIZED**, and P-04 remains **NO-GO**.

## 2. Exact proposed scope

| Parameter | Proposed limit |
| --- | --- |
| Registry / repository | Docker Hub registry `registry-1.docker.io`, repository **`library/mysql`** only. `hub.docker.com` may be used solely for public Official Image/tag identity metadata. |
| Tag | **`8.4.13`** only; no `8.4`, `latest`, `8.4.13.1` or variant fallback. |
| Intended platform | **`linux/amd64`**, as mapped from the existing `ubuntu-24.04` workflow label. The actual future runner is not verified by this task. |
| Network | HTTPS **GET or HEAD only**, restricted to the documented Docker Hub Registry API metadata endpoints in §3. No POST, PUT, PATCH, DELETE, registry write or arbitrary URL from a response. Disable automatic redirects. An authentication challenge does not expand this host/method scope. |
| Local output | Append a dated, clearly delimited evidence section to the **existing** `project-management/reports/Part-17-P04-Stage-7-MySQL-Registry-Digest-and-Integrity-Verification.md`, preserving its previous findings. Record sanitized headers, retrieval times, exact URLs, digest calculations and evidence hashes there. No new evidence directory or overwrite of earlier report content. No image blobs/layers. |
| Completion boundary | One bounded investigation of this exact tag/platform, ending when the evidence report is written **or** the first material mismatch, inaccessible metadata, unexpected authentication requirement, proxy/transport failure or scope violation is recorded. No silent network workaround or alternate source. |

If the registry requires authentication, use only an **already existing, separately authorized read-only credential** for this exact repository, and only if its use and the exact authentication endpoint are within the owner's approved scope. Do not create, alter, discover or request a credential, request write capability, or authenticate to another registry. If safe read-only authentication cannot be established, **stop and report**. Never print or retain tokens, passwords, authorization headers or secrets in reports, logs, command history or committed files. This proposal itself authorizes no credential access.

## 3. Permitted read-only operations and expected endpoints

After explicit owner authorization, the investigator may:

1. Request the exact tag's manifest/index metadata with **GET** (or **HEAD** for headers) at `https://registry-1.docker.io/v2/library/mysql/manifests/8.4.13`. Use an `Accept` header for supported OCI image index / Docker manifest-list and image-manifest media types. Record URL, UTC request/response time, HTTP status, `Date`, `Content-Type`, `Docker-Content-Digest`, relevant caching headers and the **exact response bytes**. Disable automatic redirect following. If challenged for authentication, follow the credential stop rule in §2; do not follow the challenge's URL automatically. No layer endpoint is allowed.
2. If and only if the tag response is a multi-platform index, parse its platform descriptors and select the **single** `os=linux`, `architecture=amd64` entry. Record index media type, index digest, descriptor media type, descriptor digest, platform fields and any ambiguity. An absent or duplicate matching descriptor is a failure, not a choice to guess.
3. Fetch only the selected child manifest by its descriptor digest at `https://registry-1.docker.io/v2/library/mysql/manifests/sha256:<verified-amd64-manifest-digest>`. Record its media type, registry digest header, exact bytes and referenced **configuration digest as metadata**. **Do not fetch the configuration blob** or any image layer under this proposal.
4. Where technically possible, calculate SHA-256 locally over each **unmodified manifest response byte sequence** and compare with the registry-provided `Docker-Content-Digest` and, for the child, the index descriptor digest. Preserve raw-byte hashes, response content encoding and method. A registry field alone is **metadata observation**, not independent cryptographic verification. Re-read the exact tag's digest header once at completion to detect movement during the bounded session; stop on a changed binding.
5. Investigate read-only exact-digest integrity metadata via `GET/HEAD https://registry-1.docker.io/v2/library/mysql/referrers/sha256:<verified-index-or-subject-digest>` where supported, and public Docker Hub/Official Images documentation. If a referrer descriptor identifies a signature, provenance attestation or SBOM, record its artifact/subject digest, media type, claimed publisher and verification instructions. Read only bounded **manifest metadata**, if needed to identify the artifact. Do not fetch artifact blobs, image layers, private keys, trust anchors or unapproved external registries. A referrer API failure, empty response or unsupported registry API must be reported exactly; it does not prove that no other signature scheme exists.

Only GET/HEAD read-only metadata requests to the **exact approved Docker Hub Registry API host and paths** are proposed. Do not automatically follow any redirect, including to a different path on the same host: inspect its `Location`, validate the destination against this exact allowlist and stop on an unexpected destination. No POST/PUT/PATCH/DELETE request is permitted. No request may submit a write-capable token, private material or project data. If verification needs an unapproved authentication endpoint, blob, software installation, image pull or container execution, **stop** and describe a separate authorization request.

## 4. Required evidence and acceptance criteria

The future report must state each result separately, with **VERIFIED**, **NOT VERIFIED** or a precise failure classification and supporting evidence:

| Evidence | Required result or explicit limitation |
| --- | --- |
| Tag resolution | Exact `registry-1.docker.io/library/mysql:8.4.13`, response status/date, source URL, request method and response headers. |
| Image-index digest | Full SHA-256 value, digest type and index/manifest-list media type, tied to the exact tag response. If the response is a single manifest, describe that fact instead of inventing an index. |
| `linux/amd64` child digest | Full SHA-256 descriptor value and media type, with exact descriptor linkage to the verified index and matching platform fields. |
| Independent integrity check | SHA-256 calculated from the exact index and child response bytes, expected registry/descriptor digests, match/mismatch and byte-handling limits. If raw bytes cannot be preserved, mark **NOT VERIFIED**. |
| Configuration digest | Record only if exposed in the child manifest; distinguish it from the index and child-manifest digests. |
| Signature | Presence/absence *within inspected scheme*, subject digest, publisher/trust root and actual cryptographic verification status. No signature claim from the Official Image label. |
| Attestation/provenance | Exact-digest subject, format, artifact source, publisher and verification status; unavailable/unsupported searches remain **NOT VERIFIED**. |
| SBOM | Exact subject, format, publisher, source URL and verification status. A scanner-generated SBOM is not a publisher-published SBOM. |
| Retained provenance | UTC retrieval times, endpoints, methods, sanitized headers/raw metadata evidence hashes, repository/tag, intended platform, source metadata reference and limitations. No token or credential values. |

The digest comparison checks byte integrity against what the registry served; it does **not**, by itself, authenticate the publisher. Qualification use remains blocked if the exact current digest, selected platform link or required integrity assessment is missing or inconsistent. The report may identify a genuine lack of signature/attestation/SBOM evidence, but must not convert an inaccessible endpoint into a claim that an artifact does not exist.

## 5. Failure and scope controls

- **Disable automatic redirect following.** Validate each next URL's scheme, host, repository, tag/digest path and method before requesting it. Stop and report on any redirect outside the exact approved Docker Hub Registry API endpoint; never silently follow a redirect to another host, registry, repository, tag or image. Do not request arbitrary URLs from response metadata.
- Stop and report if authentication cannot be satisfied under the existing-authorized-read-only-credential rule, the registry exposes a different repository/tag, platform descriptors are ambiguous, the tag binding changes during verification, or a digest mismatch is unexplained. Do not disable TLS checks, change proxy/security settings or follow an unapproved mirror.
- If the registry is unavailable or an authentication challenge cannot be satisfied within this exact approved scope, record status, error, time and endpoint; leave all affected evidence **NOT VERIFIED**. Do not use a search result's historic digest as a substitute.
- Do not automatically retry with another tag, repository, registry, image variant, platform, hosted runner or image source. A source, tag, digest or platform change is subject to Register §32's new owner-approval condition.
- Preserve existing workspace files. If the proposed evidence path exists at execution time, stop and select a new unique path within the approved reports area only after recording it; never overwrite a prior report.

## 6. Explicit prohibitions

This proposal excludes **HTTP POST/PUT/PATCH/DELETE or registry writes; `docker pull`, `docker run`, `docker create`, Docker build/Compose, container startup or image execution, image-layer/configuration-blob download, creation/modification of credentials or write-capable registry access, CI workflow dispatch or execution, workflow modification, Stage 7 qualification, PHP/MySQL integration tests, production builds, signing, signing-key generation/access/storage, External Trust Set creation/modification, local Oracle MySQL installation, XAMPP MariaDB changes, application source/test/dependency/Composer/Vendor changes, release artifact creation, deployment, plugin activation and plugin execution**. It also excludes Git staging/commits/resets/restores/cleanup and deletion of existing work.

## 7. Exact owner authorization text — **PENDING**

> **Authorization ID `P04-STAGE7-REGISTRY-METADATA-RETRIEVAL-011` — PENDING PROJECT OWNER APPROVAL.** I authorize one bounded, read-only **GET/HEAD-only** Docker Hub Registry API metadata investigation of `registry-1.docker.io/library/mysql:8.4.13` and its `linux/amd64` child manifest, limited to the exact endpoints and controls in this proposal. Automatic redirects are disabled; any unexpected destination stops the work. Only an already existing, separately authorized read-only credential may be used if authentication is required; if that cannot be established safely, stop. The investigator may append sanitized manifest bytes, headers (never authorization headers), SHA-256 calculations and exact-digest signature/attestation/SBOM **metadata** to the existing `project-management/reports/Part-17-P04-Stage-7-MySQL-Registry-Digest-and-Integrity-Verification.md`, preserving its prior evidence. This authorization expires when the bounded verification section is completed or a stop condition occurs. It does not authorize POST/PUT/PATCH/DELETE, registry writes, image/configuration/layer retrieval, image pull or execution, containers, CI/workflow changes or execution, Stage 7 qualification, signing, Trust Set/key operations, local database changes or production release operations. Missing evidence remains NOT VERIFIED. Any different repository, tag, digest or platform requires separate owner review under Register §32.

**Approval status:** **PENDING**. No signature, approval date or owner assent is recorded or inferred by this proposal.

### Conditional approval checklist — all conditions required

- [ ] Authorize **GET and HEAD only** to the exact documented Docker Hub Registry API metadata endpoints for `library/mysql:8.4.13` and its selected `linux/amd64` manifest; prohibit POST, PUT, PATCH, DELETE and every write.
- [ ] Require a fixed host/path/method allowlist, **automatic redirects disabled**, destination validation before each next request, and an immediate stop on any unexpected redirect or arbitrary metadata URL.
- [ ] Allow only index, selected child-manifest, response-header and exact-digest signature/attestation/SBOM **metadata**; prohibit all image layers, blob/configuration downloads, filesystem or executable content.
- [ ] Prohibit Docker pull/run/create/Compose, containers, image execution, CI dispatch or edits, production builds and Stage 7 qualification.
- [ ] Permit authentication only with an **existing separately authorized read-only credential**, if safely available; prohibit credential creation/change, write scopes, alternate-registry login and disclosure of tokens/passwords/authorization headers. Stop otherwise.
- [ ] Require separate index, `linux/amd64` manifest and configuration-digest *metadata* labels; media types, registry digest fields, exact-byte SHA-256 calculations, match results, HTTP status, response date and sanitized evidence URLs/headers.
- [ ] Classify signature, publisher identity, build attestation and publisher-published SBOM independently as **VERIFIED**, **PARTIALLY VERIFIED**, **NOT VERIFIED**, **NOT AVAILABLE** or **NOT APPLICABLE**, with exact-digest proof and limitations.
- [ ] Append resulting evidence to the **existing** `project-management/reports/Part-17-P04-Stage-7-MySQL-Registry-Digest-and-Integrity-Verification.md` without overwriting prior findings or recording credentials/secrets.
- [ ] End authority when the bounded report section is complete or the first stop condition occurs; no alternate source/tag/platform or fallback. Preserve §32 and all separate Stage 7 gates.

## 8. Files and current status

**Inspected, unchanged:** `docs/architecture/phase17-consolidated-owner-decision-register.md` §§31–32; `project-management/reports/Part-17-P04-Stage-7-MySQL-Registry-Digest-and-Integrity-Verification.md` and the preceding image-provenance reports; `.github/workflows/p07-mysql-qualification.yml`. **Modified:** only this existing proposal. No duplicate proposal or evidence report was created.

No registry request or image retrieval was performed for this revision. No image, layer or container was downloaded or executed; no CI workflow, database, key, Trust Set, signing, release or plugin operation occurred. No source, workflow, Owner Decision Register or existing evidence report was modified; no Git mutation or cleanup was performed. **OWNER APPROVAL: PENDING. Stage 7 remains NOT AUTHORIZED; P-04 remains NO-GO; plugin activation and execution remain DISABLED.**
