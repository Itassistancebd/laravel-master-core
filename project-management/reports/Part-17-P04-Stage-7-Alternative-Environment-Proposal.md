# P-04 Stage 7 — Alternative Registry Retrieval Environment Proposal

**Status:** **PART C PARTIAL — NO SUITABLE ALTERNATIVE ENVIRONMENT ESTABLISHED**  
**Prepared:** 2026-12-02 (Asia/Dhaka)  
**Purpose:** Assess a controlled alternative for the already source/tag-approved, metadata-only Docker Hub investigation. This is a proposal only; it authorizes no environment use or network request.

## 1. Existing authorization and boundary

Owner Decision Register §32 conditionally approves Docker Hub Official `library/mysql:8.4.13` as source/tag only. The separate Registry Metadata Retrieval Authorization Proposal and later owner authorization permit bounded GET/HEAD metadata inspection for that exact repository/tag and `linux/amd64` platform, with redirects disabled and no layer/blob/image download. They do **not** approve a different execution environment. Stage 7 remains **NOT AUTHORIZED** and P-04 **NO-GO**.

The prior exact-host GET failed before an HTTP response because the Codex execution child used `http://127.0.0.1:9` and the proxy could not be reached. The read-only proxy diagnostic found no local listener. R8 attributes the value to the Codex execution-launch boundary, but does not establish its exact implementation or security purpose. The launcher investigation is closed as **SOURCE-LEVEL REMEDIATION NOT CURRENTLY POSSIBLE — SECURITY BOUNDARY PRESERVED**. This proposal does not alter or bypass that boundary.

## 2. Part C completion assessment

**Classification: PARTIAL.** The existing [Remote Environment Feasibility report](Part-17-P04-Stage-7-Remote-Environment-Feasibility.md) assesses GitHub-hosted Ubuntu runners as generally capable of running service containers and separately records a possible Stage 7 qualification design. It also states repository-specific runner availability, network access and permission are unverified; CI/workflow changes and Stage 7 execution need separate authorization. It is not a narrowly scoped registry-metadata alternative-environment proposal. The existing registry retrieval proposal defines request limits but uses the current local execution context and is not an alternative environment.

No existing qualifying alternative proposal was found in the reports or decision register. The prior reports establish only candidate feasibility at a general level, not a verified/available environment with a safe credential, endpoint allowlist, redirect control and evidence custody for this metadata-only task.

## 3. Candidate assessment

| Candidate | Existing evidence | Control / isolation / network | Credentials / endpoint enforcement / audit | Cost / limitations | Result |
| --- | --- | --- | --- | --- | --- |
| Current Codex execution child | Proxy diagnostics and R8 report identify the inherited `127.0.0.1:9` sentinel; no port-9 listener. | Network path unavailable through its configured proxy. Security purpose of the sentinel is not fully verified; bypass is prohibited. | Existing GET authorization includes strict target/method/redirect constraints, but no usable path is available. | No new cost; cannot retrieve metadata under current conditions. | **NOT SUITABLE NOW.** |
| GitHub-hosted runner / existing qualification workflow | Remote feasibility report documents general GitHub service-container capability and an existing `ubuntu-24.04` workflow. | GitHub-hosted job would be a separate provider-controlled ephemeral environment. No repository-specific run, available runner entitlement, network route, egress controls or proxy behavior has been verified. The existing workflow is intended for qualification and invokes tests/services; it is not an approved metadata-only harness. | No evidence of a pre-existing read-only registry credential or a GET/HEAD-only, no-redirect metadata harness. Existing workflow does not establish those controls. Artifact retention is described for qualification output, not approved for this narrower evidence package. | Possible hosted-runner usage charges/quota depend on repository/account plan and are unverified. Using it would require workflow or separate harness authorization and review. | **CANDIDATE ONLY; NOT ESTABLISHED SAFE/AVAILABLE.** |
| Other remote controlled environment | No named provider, account, host owner, service boundary, network route, credential custody, logging or evidence-retention contract was found in inspected project evidence. | Unknown. | Unknown. | Unknown, including cost and termination/recovery. | **NO VERIFIED CANDIDATE.** |

No evidence supports using an alternate VPN, proxy, tunnel, personal host, arbitrary online HTTP client, or unreviewed third-party service. Those are not proposed as viable choices.

## 4. Required controls for any future candidate

Before a candidate environment can be approved for one metadata-only retrieval, its owner must provide evidence for each item:

1. **Identity and ownership:** named provider/service and account or resource boundary, responsible owner/operator, region/tenant where applicable, and a clear statement that the task's operator controls only the temporary job/session.
2. **Isolation:** ephemeral execution context; no production data, production credentials, persistent databases, broad cloud permissions, Docker daemon/image execution or unrelated job secrets. Explain what persists after the session and how it is terminated.
3. **Network path:** documented HTTPS access to Docker Hub Registry API only. Egress controls or an independently reviewable request mechanism must constrain DNS/host and destination; no local Codex proxy bypass is involved.
4. **Authentication:** anonymous access preferred if sufficient. Otherwise identify an already authorized read-only credential, its owner, narrow scope, secret-injection mechanism and expiration. Never expose it to logs or the report. If a safe credential is not available, stop.
5. **HTTP enforcement:** allow only GET/HEAD; no POST/PUT/PATCH/DELETE. Allowlist exact Docker Hub Registry API methods and paths for `library/mysql`, tag `8.4.13`, its digest-addressed `linux/amd64` manifest and exact-digest metadata queries. No arbitrary URLs sourced from responses.
6. **Redirect control:** client configured not to follow redirects automatically; inspect `Location` without exposing credentials, validate scheme/host/path/method before any subsequent request, and stop on any unapproved destination.
7. **No content retrieval:** deny image layers, all blobs and config blobs, archives, filesystem contents, Docker pull/run/create/build/Compose, and containers. Manifest and bounded integrity-metadata responses only.
8. **Evidence and audit:** retain exact response bytes needed for SHA-256 recalculation, sanitized status/headers/media types, UTC retrieval times, endpoint, digest relationships and tooling/version. Keep tokens and authorization headers out of shell history, logs, artifacts and reports. Retain evidence only in the approved project report location; define expiration for temporary copies.
9. **Cost and terms:** establish expected runner/service cost, usage/quota, provider terms and billing owner before use. Unknown cost means owner decision remains pending.
10. **Stop/termination:** stop on a redirect, endpoint mismatch, credential challenge outside scope, unavailable network, unexpected payload or digest mismatch. End the job/session after evidence capture; document cleanup without deleting existing project work.

The eventual request target remains precisely:

- `registry-1.docker.io/v2/library/mysql/manifests/8.4.13`
- the single `linux/amd64` child manifest selected from that returned index, by its descriptor digest
- only the exact-digest registry metadata endpoint(s) explicitly covered by the metadata authorization and the approved environment request controls

Any authentication/token service endpoint must be enumerated and authorized before use; no automatic challenge following. No host, repository, tag, platform, digest source or registry fallback is allowed.

## 5. Proposed option and current recommendation

**No environment is presently recommended for immediate use.** GitHub-hosted `ubuntu-24.04` is the only candidate supported by existing project feasibility evidence, but the evidence does not establish availability, network behavior, credential safety, GET/HEAD-only enforcement, redirect handling, retention or cost for this exact metadata task. It can be considered for a future owner decision only after the controls in §4 are evidenced and the exact job is shown to be metadata-only. Do not reuse or dispatch the existing qualification workflow for this proposal.

The other possible path is an owner-identified controlled environment whose owner can document those controls. No such environment is currently identified. Do not use an unverified remote shell or service based on convenience.

## 6. Separate owner decisions required

Before any external request from an alternative environment, the Project Owner must separately approve a concrete environment-specific authorization that records:

- provider/resource identity and owner;
- exact execution mechanism and whether any workflow/harness file may be created or changed;
- network egress and proxy path;
- credentials (prefer anonymous; otherwise pre-existing read-only credential scope and handling);
- exact GET/HEAD host, paths, repository/tag/platform and redirect behavior;
- no blobs/layers, containers, CI qualification or Stage 7 execution;
- evidence retention location, cost/usage limit, termination and stop rules.

This authorization is separate from Register §32 source/tag approval and the existing local-context metadata-retrieval authorization. It must not authorize Stage 7 qualification by implication. If the approval requires a new workflow/harness, that file change needs explicit scope. Image pull, container execution, CI qualification and Stage 7 remain unapproved regardless.

## 7. Current blockers and next action

**Part C result:** **PARTIAL — no suitable alternative environment established.** The environment proposal is complete as an assessment and decision package, but no concrete candidate has enough supporting evidence to pass its safety criteria.

Next, the Project Owner may either designate a specific controlled environment and authorize the bounded environment-preflight work, or defer retrieval until a supported Codex execution mode is documented by its runtime owner. No registry request should be made until that environment and method are expressly approved. If no verifiable environment is designated, registry digest/integrity verification remains **BLOCKED / NOT VERIFIED**.

## 8. Evidence references and safety

Reviewed, unchanged: `docs/architecture/phase17-consolidated-owner-decision-register.md` §§29–32; `Part-17-P04-Stage-7-Blocker-Resolution-Plan.md`; `Part-17-P04-Stage-7-Remote-Environment-Feasibility.md`; `Part-17-P04-Stage-7-Registry-Metadata-Retrieval-Authorization-Proposal.md`; `Part-17-P04-Stage-7-MySQL-Registry-Digest-and-Integrity-Verification.md`; `Part-17-P04-Stage-7-Registry-Network-Proxy-Diagnostic.md`; `Part-17-P04-Stage-7-Codex-Launcher-Proxy-Injection-Source-Investigation.md`; `Part-17-P04-Stage-7-Final-Entry-Gate-Assessment.md`.

Created only this canonical Part C proposal. No external network request, registry request, CI execution, environment use, proxy/launcher setting change, Docker operation, image/layer/blob retrieval, source or workflow modification, database operation, signing/key/Trust Set operation, deployment or plugin activation/execution occurred. The Owner Decision Register was not modified.

**Status:** Stage 7 **NOT AUTHORIZED**; P-04 **NO-GO**; plugin activation and execution **DISABLED**.
