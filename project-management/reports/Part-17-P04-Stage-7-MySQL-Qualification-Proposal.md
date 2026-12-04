# MySQL qualification workflow proposal — 2026-12-04

Status: BLOCKED pending evidence and review. Register §32 conditionally selects Docker Hub Official `docker.io/library/mysql:8.4.13`. Accepted P-07 Run #5 (Register §10.1) covers 24/24 probes for Oracle MySQL 8.4.13, Laravel 12.x and the exact three PHP versions. It does not identify digest-pinned bytes for a new P-04 run.

| Run #1 evidence field | Result |
| --- | --- |
| Tag index digest verification | Unverified from accessible evidence. The local registry report records blocked retrieval and no completed workflow. Run #1 logs were unavailable. |
| Exact tag index digest value retained | No value located in accessible records. Retention on GitHub is unknown. |
| linux/amd64 platform digest | No verified value located. |
| Platform manifest exact-byte SHA-256 | Unverified. No manifest bytes or authoritative Run #1 comparison available locally. |

Obtain the Run #1 URL and logs. Require the exact tag index digest, registry header and byte-hash agreement, unique linux/amd64 descriptor, child digest/header/byte-hash agreement, and §32 owner acceptance. If the index value was omitted from logs, record that separately even if a run reported a matching check. Recover it from retained authoritative evidence or seek a new bounded metadata run. No floating tag fallback.

Proposed dedicated workflow: manual dispatch only, standard hosted Ubuntu 24.04 x64, three jobs for PHP 8.3.37, 8.4.28 and 8.5.12. Verify source archive hashes if exact PHP requires compiling, then check PHP_VERSION and PDO_MYSQL/mysqlnd. Pin Docker Hub to the owner-accepted linux/amd64 child digest with separately retained index linkage. Check service image identity, runner architecture, server product/version, endpoint, database, account and grants before any write. One ephemeral service per job, with unique schema/user per run, attempt and matrix entry, schema-only grants and no production credentials. Never point at an external database or expose its port beyond the job.

Reuse accepted P-07 results. New scope: only P-04-relevant migration/schema acceptance, restrictive constraints, fresh connection persistence, transaction rollback, and independent processes contending over lease/fencing and audit state where required. Verify intended tests exist and select them explicitly before dispatch. Publish sanitized toolchain/identity, test, concurrency and duration evidence. Fail if a required probe is skipped or cannot prove its result.

Use contents: read and no other token permissions. Pin any required actions to reviewed commits. Limit egress to GitHub for approved checkout/evidence, Docker Hub registry/auth and delivery for the pinned image, and explicitly approved PHP/dependency sources. Runner service startup downloads image layers, unlike metadata verification. Review supply-chain and credential risks, prohibit secrets in logs, bound job duration and allow one reviewed dispatch. Three jobs consume included minutes if metered. Confirm quota and stop if it would require paid usage. Use runner teardown for the service and job-owned state. No DROP, TRUNCATE, reset or cleanup against persistent resources. Existing P-07 workflow remains untouched.

## Supplied Run #1 Step Summary reconciliation — 2026-12-04

This entry supersedes the earlier unavailable platform evidence. Platform digest AVAILABLE FROM SUPPLIED SUMMARY: sha256:8ab06871f85315a16804c7d32308089e969b40760267cac32ba7f7c5e62de090. The supplied Summary reports the computed exact-byte SHA-256 as the same value, so the platform comparison is PASS according to that Summary. The earlier workflow result reports tag-index comparison PASS, but the exact index digest was not retained in the visible Summary. Original workflow logs and raw bytes were not re-retrieved. Do not substitute the child digest for the index digest. Recover the verified index value and index-to-child evidence, or obtain fresh bounded metadata evidence if necessary, and record §32 owner acceptance before qualification.
