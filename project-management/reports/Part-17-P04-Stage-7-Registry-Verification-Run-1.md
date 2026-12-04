# MySQL Registry Metadata Verification — Run #1

Evidence source: recovered job-log findings and earlier Step Summary supplied by the user. The original logs and raw manifest bytes were not retrieved during this documentation task.

- Repository: `Itassistancebd/laravel-master-core`
- [Run 47218499696, number 1](https://github.com/Itassistancebd/laravel-master-core/actions/runs/47218499696), [job 144654209037](https://github.com/Itassistancebd/laravel-master-core/actions/runs/47218499696/job/144654209037)
- Commit: `4fda17554359ce529e901fb1fb291c617f68f429`
- Result: success. Runner: `ubuntu-24.04.5`. Event: `workflow_dispatch`.

The supplied log findings confirm bearer-token retrieval, successful HEAD and GET for the exact MySQL 8.4.13 tag endpoint, exact-byte tag-index SHA-256 comparison against Docker-Content-Digest, selection of exactly one linux/amd64 descriptor, and successful HEAD and GET plus digest verification at the child-manifest endpoint. No layers or blobs were requested.

| Evidence | Result |
| --- | --- |
| Tag-index comparison | PASS per recovered job-log findings. The exact value was written to summary.md, which was not appended to GITHUB_STEP_SUMMARY. The recovered log does not expose the value. |
| linux/amd64 manifest comparison | PASS per supplied Step Summary. Reported digest and computed exact-byte SHA-256 both equal `sha256:8ab06871f85315a16804c7d32308089e969b40760267cac32ba7f7c5e62de090`. |
| Exact tag-index digest recovery | BLOCKED. No retained value is evidenced. The child digest cannot substitute for it. |
| Artifact recovery | BLOCKED. The run has zero retained artifacts. Raw manifest bytes were not recovered. |

## Register §32 acceptance

PENDING for the exact immutable image identity and platform. §32 conditionally approves source and tag only. Before use, record the authoritative index and selected-platform digests where applicable, target platform and descriptor match, repository/Official Image source and publisher, and the exact-digest signature, attestation and SBOM assessment with any limitations. Pin the immutable digest and retain retrieval date, method and sanitized metadata. §32.2 requires new owner approval if repository, tag, digest or platform changes and forbids qualification use with incomplete prerequisites. No explicit attributable acceptance of the exact digest and platform was found. The successful comparisons do not close the gate. P-04 remains NO-GO.

## P0 synchronization reconciliation — recovered run record (2026-12-05)

The fetched `origin/main` confirms run `47218499696`, job `144654209037`, commit `4fda17554359ce529e901fb1fb291c617f68f429`, successful result on `ubuntu-24.04.5` via `workflow_dispatch`. The job log confirms the exact-byte tag-index comparison passed, one `linux/amd64` descriptor was selected, and child-manifest verification passed; no layer/blob request occurred. The supplied Step Summary gives child digest and exact-byte SHA-256 `sha256:8ab06871f85315a16804c7d32308089e969b40760267cac32ba7f7c5e62de090`.

The tag-index digest value is not present in the recovered log or visible Summary; zero artifacts were retained and original manifest bytes were not recovered. Therefore exact index-digest recovery is BLOCKED, and no value is inferred. §32 exact digest/platform owner acceptance remains PENDING. P-04 remains NO-GO. These recovered records do not authorize a new registry request or qualification run.