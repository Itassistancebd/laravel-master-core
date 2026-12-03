# Part 17 / P-04 — Stage 7 Registry Verification Evidence

**Status:** Registry metadata verification PASS (Run #1)  
**Repository:** `Itassistancebd/laravel-master-core`  
**Branch:** `main`  
**Workflow commit:** `4fda17554359ce529e901fb1fb291c617f68f429`  
**Workflow run:** [47218499696](https://github.com/Itassistancebd/laravel-master-core/actions/runs/47218499696)  
**Job ID:** `144654209037`  
**Runner:** GitHub-hosted `ubuntu-24.04` (Ubuntu 24.04.5 LTS)  
**Duration:** 10 seconds  
**Trigger:** `workflow_dispatch`

## Scope actually executed

The run requested Docker Hub Official metadata for `docker.io/library/mysql:8.4.13` and the `linux/amd64` platform manifest only.

- Bearer-token request: HTTPS GET.
- Tag endpoint: HEAD and GET.
- Platform digest endpoint: HEAD and GET.
- Redirect following disabled with `--max-redirs 0`.
- No Docker image pull, layer/blob request, container, database, Composer, CI qualification, plugin installation, activation, or execution.
- Workflow token permissions shown in job log: Contents read, Metadata read.

## Verified result

**PASS.** The job completed successfully. The workflow checked the tag response's `Docker-Content-Digest` against SHA-256 of the exact tag response bytes, identified exactly one `linux/amd64` descriptor, then fetched the platform manifest by its digest and checked its exact response bytes against that digest.

The platform digest shown in the GitHub Step Summary is:

```text
sha256:8ab06871f85315a16804c7d32308089e969b40760267cac32ba7f7c5e62de090
```

The platform manifest's registry `Docker-Content-Digest` and computed SHA-256 are identical.

## Evidence limitation

The Step Summary contains the platform digest and its matching computed SHA-256, and states that both tag-index and platform-manifest checks passed. However, the workflow did not append its generated `summary.md` (which contained the tag-index digest) to `GITHUB_STEP_SUMMARY`. The job log also does not print the tag-index digest value. Therefore:

- Tag-index digest comparison: PASS, value not retained in visible run evidence.
- `linux/amd64` platform digest: retained and verified as above.
- No retry was performed because the authorized retrieval was bounded to one run.

Do not infer or fabricate the missing tag-index digest. A future run or workflow change to publish both values requires separate authorization because the one-run retrieval authorization has been consumed.

## Stage 7 gate status

This registry result closes only the Docker Hub metadata access and platform-manifest integrity evidence item. It does not qualify MySQL integration, production packaging, PHP version support, reproducible builds, or final security acceptance.

| Gate | Current status | Remaining evidence/action |
|---|---|---|
| Registry metadata access | PASS | Run #1 completed |
| `linux/amd64` manifest digest | PASS | Digest and byte hash match |
| Tag index digest value retained | PARTIAL | Value absent from visible evidence; do not rerun without authorization |
| Oracle MySQL 8.4.13 qualification | NOT QUALIFIED | Requires a separately authorized disposable target / CI qualification |
| PHP matrix (8.3.37, 8.4.28, 8.5.12) | NOT QUALIFIED | Exact-version CI evidence required |
| Production `--no-dev` candidate | NOT READY | Reviewed production manifest/lock, dependency classification, source revision and production boot evidence required |
| Reproducible builds | NOT DONE | Two independent builds and matching comparison evidence required |
| Production HTTP/CLI boot | NOT DONE | Must run against reviewed production candidate without test autoload remapping |
| Claude AI-assisted security audit | NOT DONE | Authorized audit and retained report required |
| Final owner acceptance | PENDING | Only after all required gates pass |

## Governance and safety

P-04 remains **NO-GO**. This workflow run does not authorize or perform Stage 7 execution, production build, CI/workflow modification beyond the dedicated metadata workflow already approved, signing/Trust Set changes, deployment, publication approval, plugin installation, activation, or execution. Those remain separately controlled gates under the project approval record.

No local database, project source, Composer dependencies, plugin state, or application runtime was changed by this registry metadata run.

## Reconciliation — recovered workflow log review

A later read-only review retrieved the original workflow job log for Run #1 / Job `144654209037` through the GitHub connector.

The recovered log independently confirms that:
- The tag manifest GET completed.
- The workflow computed SHA-256 over the exact bytes saved as `index.json`.
- The computed tag-index hash was compared with the `Docker-Content-Digest` response header, and execution proceeded past the comparison.
- Exactly one `linux/amd64` descriptor was selected from the tag index.
- The child manifest was fetched by its digest and its exact-byte SHA-256 comparison succeeded.
- The job ended successfully and explicitly reported that no image layers or blobs were requested.

The recovered log does **not** print the tag-index digest or computed tag-index hash. The GitHub Actions run reports zero retained artifacts. Therefore the missing tag-index value remains unavailable, and the original index/child manifest response bytes were not recovered as retained artifacts.

The platform digest remains the value supplied from the run's Step Summary:
`sha256:8ab06871f85315a16804c7d32308089e969b40760267cac32ba7f7c5e62de090`.

### §32 owner acceptance

The existing approval covers the Docker Hub source and tag. No explicit owner acceptance of the exact immutable tag-index digest and its `linux/amd64` child-platform linkage was found in the inspected project records.

**§32 owner acceptance: PENDING.** Do not treat source/tag approval as immutable digest/platform acceptance. P-04 remains **NO-GO**.

No new registry request, workflow run, workflow edit, Docker operation, database operation, Composer change, or source change was performed during this reconciliation.

