# Stage 17 P-07 Part 3.2 — Diagnostic Publication and Run #4

## Publication

- Branch: `main`
- Published commit: `a7e6b489a841792394e4b838b715a11a464a1470`
- Commit: `Add safe P-07 grant failure diagnostics`
- `origin/main` was verified to point to the same commit.
- Exactly these three approved files were committed: `scripts/p07/Identity.php`, `scripts/p07/run.php`, and `docs/reports/phase17-p07-ci-evidence-preparation.md`.
- The Part 3.1 investigation report and all unrelated worktree changes were excluded and left untouched.

The evidence-preparation document was included because its previous description omitted the new grant classification fields and still recorded the old 70-check count. It now documents the four allow-listed fields and the current 72-check suite.

Pre-publication checks passed: 72/72 DB-free checks, syntax checks for all four P-07 PHP files, and `git diff --check`. The diagnostic serializer accepts only fixed values for `statement_category`, `scope_category`, `account_host_category`, and `rejection_reason`. It emits no grant text, account/schema identifiers, credentials, DSNs, raw environment values, exception messages, or stack traces. Grant acceptance conditions were preserved.

## Run #4

- Workflow: `P-07 isolated MySQL evidence`
- Run ID: `45503483249`
- URL: https://github.com/Itassistancebd/laravel-master-core/actions/runs/45503483249
- Event/ref: one `workflow_dispatch` on `main`
- Dispatch time: `2026-11-24T22:42:51Z` (2026-11-25 04:42:51 Asia/Dhaka)
- Tested commit: `a7e6b489a841792394e4b838b715a11a464a1470`
- Workflow conclusion: `failure`
- All three evidence artifacts uploaded. No further run was dispatched.

## Matrix results

| PHP target | Runtime / source-build step | Overall / preflight | Diagnostic code | Statement category | Scope category | Account-host category | Rejection reason | Probes | Artifact |
|---|---|---|---|---|---|---|---|---|---|
| 8.3.37 | 8.3.37 / PASS | BLOCKED / FAIL | `grant_scope_invalid` | `schema_all_privileges` | `other_schema` | `wildcard` | `wrong_schema` | 8 NOT RUN | `p07-evidence-php-8.3.37-45503483249-1` (14973346625) |
| 8.4.28 | 8.4.28 / PASS | BLOCKED / FAIL | `grant_scope_invalid` | `schema_all_privileges` | `other_schema` | `wildcard` | `wrong_schema` | 8 NOT RUN | `p07-evidence-php-8.4.28-45503483249-1` (14973471419) |
| 8.5.12 | 8.5.12 / PASS | BLOCKED / FAIL | `grant_scope_invalid` | `schema_all_privileges` | `other_schema` | `wildcard` | `wrong_schema` | 8 NOT RUN | `p07-evidence-php-8.5.12-45503483249-1` (14972442030) |

The three jobs therefore fail at the same first grant-validation branch. The exact condition is that the observed schema-scoped `ALL PRIVILEGES` grant does not match the canonical job schema under the validator’s case-insensitive comparison. This is a scope mismatch, not a grant-format parsing failure. The host classification is wildcard. The grant account name is intentionally not reported.

GitHub reports the `Build and verify exact PHP matrix runtime` step successful in all three jobs, each report records the exact requested runtime, and all three evidence upload steps succeeded. The standalone runner reached database preflight; its failure prevented probe execution.

In source order, the validator checks the schema before checking the grant’s grantee and host. Therefore `wrong_schema` is the established first rejection; the classification does not establish whether a later grantee check would also have rejected that same grant. Separately, the authenticated `CURRENT_USER()` check occurs before grant validation and did not raise the Run #4 diagnostic.

## Root-cause assessment and next action

The rejection is justified by the approved least-privilege policy: the required schema grant must target the job’s unique schema. The diagnostic does not support weakening that policy or accepting an additional schema. The artifacts establish that the grant scope presented to the validator differs from the expected job schema in all three jobs.

The checked-in workflow uses the same run ID, attempt, and matrix suffix expression for the service’s `MYSQL_DATABASE` and the runner’s `P07_DB_SCHEMA`/`P07_EXPECTED_SCHEMA`. Thus the source definitions appear aligned, while the effective grant observed in CI did not. The exact reason for this effective mismatch remains unknown because safe diagnostics intentionally omit literal schema identifiers and raw grant output.

**Next evidence-based action:** investigate the MySQL service initialization and effective grant-to-schema binding for the failed job without expanding the grant policy. If another run is considered, first add a non-secret consistency diagnostic that distinguishes the service initialization schema from the runner’s expected schema, or otherwise correct the confirmed service-to-runner binding defect. This task authorized exactly one run; do not dispatch another run as part of this report.

## Boundaries and qualification status

- No database, Docker, local MySQL, or standalone MySQL was accessed.
- No Laravel application code, Plugin Runtime, or migrations were changed.
- Only the one authorized workflow run was dispatched.
- P-07 is **not qualified**: all jobs were blocked before probes, and none of the eight database probes ran.
- No production support claim is made.
