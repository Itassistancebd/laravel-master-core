# Part 17 / P-04 — MySQL Registry Digest and Integrity Verification

**Evidence status:** Registry metadata checks PASS for Run #1; immutable identity acceptance remains PENDING  
**Overall P-04 status:** **NO-GO**  
**Last reconciled:** 2026-12-04

## 1. Approved registry source and tag

The existing owner approval covers:

- Registry: Docker Hub Official
- Repository: `docker.io/library/mysql`
- Tag: `8.4.13`
- Target platform: `linux/amd64`

Approval of the source and tag must not be interpreted as acceptance of the exact immutable index digest or its child-platform digest.

## 2. Run #1 identity and execution

- Repository: `Itassistancebd/laravel-master-core`
- Workflow: MySQL Registry Metadata Verification
- Run ID: `47218499696`
- Job ID: `144654209037`
- Workflow commit: `4fda17554359ce529e901fb1fb291c617f68f429`
- Event: `workflow_dispatch`
- Runner: `ubuntu-24.04.5`
- Result: `success`
- Job log: [GitHub Actions Run #1, Job 144654209037](https://github.com/Itassistancebd/laravel-master-core/actions/runs/47218499696/job/144654209037)

A later read-only retrieval of the original job log confirms the workflow:
1. Retrieved a Docker Hub bearer token.
2. Sent HEAD and GET to the exact tag manifest endpoint.
3. Calculated SHA-256 over the exact tag response bytes and compared it with the response `Docker-Content-Digest`.
4. Selected exactly one `linux/amd64` descriptor from the tag index.
5. Sent HEAD and GET to the exact child-manifest digest endpoint.
6. Calculated SHA-256 over the exact child-manifest response bytes and compared it with the descriptor digest.
7. Completed successfully and reported that no image layers or blobs were requested.

Redirect following was disabled using `--max-redirs 0`. No Docker pull, image layer/blob request, container, database, Composer, or plugin operation was performed.

## 3. Evidence results

| Evidence item | Result | Details |
|---|---|---|
| Tag-index exact-byte SHA-256 comparison | **PASS** | Recovered job log confirms the digest comparison passed and execution continued; exact digest and computed hash are not printed in the retained log |
| `linux/amd64` descriptor selection | **PASS** | Workflow required exactly one matching platform descriptor |
| Child manifest exact-byte SHA-256 comparison | **PASS — supplied Summary** | Supplied Step Summary reports matching registry digest and computed SHA-256 |
| Platform digest value | **Recorded from supplied Summary** | `sha256:8ab06871f85315a16804c7d32308089e969b40760267cac32ba7f7c5e62de090` |
| Exact tag-index digest value | **UNAVAILABLE** | The workflow wrote it to a temporary `summary.md` but did not append that file to `GITHUB_STEP_SUMMARY`; the recovered job log does not print the value |
| Original tag-index and child-manifest bytes | **NOT RECOVERED** | No original response bytes were retained as run artifacts |
| GitHub Actions artifacts | **ZERO** | Run artifact listing returned `total_count: 0` |

### Important evidence distinction

The tag-index comparison is recorded as PASS because the recovered job log shows the verification code executed without mismatch and the job proceeded to child-manifest verification and successful completion. This does not recover the missing tag-index digest value.

The platform digest and matching computed hash are recorded from the Step Summary supplied for this run. The original job log retrieval confirms the platform verification code and successful completion, but does not itself print the digest value.

Do not fabricate, infer, or reconstruct the missing tag-index digest. Do not claim the original manifest bytes were recovered.

## 4. Register §32 owner acceptance

**Status: PENDING.**

The existing approval covers the Docker Hub source and tag. The reviewed records contain no explicit owner acceptance of:
- the exact immutable tag-index digest; and
- the exact `linux/amd64` child-platform digest/linkage.

The platform digest recorded from the supplied Step Summary is:

`sha256:8ab06871f85315a16804c7d32308089e969b40760267cac32ba7f7c5e62de090`

This value is evidence from Run #1, not a substitute for explicit §32 owner acceptance. The exact tag-index digest remains unavailable.

## 5. Next required actions

1. Obtain explicit owner acceptance under Register §32 for the immutable image identity and platform linkage.
2. Resolve the missing tag-index digest through a separately approved evidence-recovery procedure. No further registry request or workflow run is authorized by this report.
3. Review the MySQL qualification proposal and approve the exact disposable target and execution boundaries before qualification.
4. Keep P-04 NO-GO until all remaining production and final acceptance gates pass.

## 6. Scope and safety

This report records existing evidence only. It does not authorize:
- new registry requests or workflow runs;
- workflow changes, dispatch, reruns, or retries;
- Docker pull, image layers/blobs, or containers;
- database/migration changes;
- Composer changes or dependency installation;
- production builds, signing/trust changes, publication, deployment;
- plugin installation, activation, or execution.

**Conclusion: Registry metadata checks passed within Run #1's bounded scope. Exact tag-index digest retention and §32 owner acceptance remain outstanding. P-04 remains NO-GO.**

See also: [Registry Verification Run #1 report](./Part-17-P04-Stage-7-Registry-Verification-Run-1.md) and [Stage 7 Gate Completion](./Part-17-P04-Stage-7-Gate-Completion.md).
