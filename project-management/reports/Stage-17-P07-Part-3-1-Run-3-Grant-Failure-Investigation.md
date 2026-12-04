# Stage 17 P-07 Part 3.1 — Run #3 Grant Failure Investigation

**Run:** `45498202274`
**Published commit:** `0b1e6f48194efc00238cf2fd573fd6e6382f8666`
**Verdict:** **INSUFFICIENT EVIDENCE — ADD SAFE DIAGNOSTICS**

## Finding

The evidence identifies the failing validator as `Identity::assertSchemaScopedGrants()` but does not identify which grant row or account attribute it rejected. The Run #3 JSON reports contain `grant_scope_invalid` at the `database_identity` gate, no `database_identity` record, and all eight probes marked `NOT RUN`. The three job logs contain no `SHOW GRANTS` rows, `CURRENT_USER()` value, or grant-specific detail. Therefore, the exact rejected grant/account-host value cannot be recovered from Run #3.

The source establishes that this diagnostic is thrown only inside `assertSchemaScopedGrants()`. Before that call, `inspect()` has obtained the identity row and `SHOW GRANTS` result, and `assertObservedIdentity()` has checked the PDO driver, MySQL product/version, schema, internal server port, and authenticated account identity. Thus those preceding checks did not trigger the reported failure. The report does **not** prove which grant-list branch failed.

## Expected policy and observable evidence

The validator allows at most one global `USAGE` grant for the expected account at host `%`, and requires one `ALL PRIVILEGES` grant scoped to the expected job schema for that same account and host. It rejects grant delegation, other/global privileges, another schema, an unexpected grantee or host, duplicate recognized grants, malformed/unexpected forms, and a missing required schema grant. Global `USAGE` is permitted but not required.

This policy remains appropriate for the stated job-scoped account boundary. MySQL’s 8.4 documentation shows the global `USAGE` and schema-scoped grant forms, and documents changes to how global `ALL PRIVILEGES` can appear in `SHOW GRANTS`. The policy intentionally rejects global privileges. Those documented formats do not establish what the Run #3 server returned. [MySQL 8.4 `SHOW GRANTS` documentation](https://dev.mysql.com/doc/refman/8.4/en/show-grants.html), [MySQL 8.4 role grant examples](https://dev.mysql.com/doc/refman/8.4/en/roles.html).

**Conclusion:** available evidence does not show that the validator is too strict or that the MySQL account identity was unexpected. Either remains possible only at an unobserved grant-validation branch. No policy change is justified by the available evidence.

## Safe diagnostic gap and local correction

Previously, every grant rejection threw the same `grant_scope_invalid` code. The evidence serializer omitted grant details, correctly avoiding disclosure but leaving no branch-level reason. I made a local diagnostic-only change to:

- `scripts/p07/Identity.php`
- `scripts/p07/run.php`

Grant failures now carry fixed allow-listed fields: `statement_category`, `scope_category`, `account_host_category`, and `rejection_reason`. Values are constrained to enumerated categories; grant text, user/schema identifiers, credentials, environment values, exception messages, and stack traces are not included. The existing accepted grant policy and identity assertions are unchanged. JSON sanitization retains only these safe categories, and Markdown includes the same nested classification.

Two DB-free checks exercise wrong-schema and grant-option diagnostics and assert that test identifiers do not appear in the serialized classification. All existing grant rejection checks remain in the suite.

## Run #3 expected versus observed classification

| Item | Expected policy | Run #3 evidence |
|---|---|---|
| Global baseline | Optional global `USAGE`, expected account, host `%`, no grant option | No grant rows or classification recorded |
| Schema grant | Required `ALL PRIVILEGES` on the unique job schema, expected account, host `%`, no grant option | No grant rows or classification recorded |
| Other/global privileges | Reject | Cannot determine whether present |
| Grant option | Reject | Cannot determine whether present |
| Account host/grantee in grants | Exact expected account and `%` | Not recorded |
| Authenticated account (`CURRENT_USER()`) | Must match expected identity | Not recorded in report/log; source check precedes grant validation and did not raise the reported code |

## Validation performed locally

- P-07 DB-free self-test: **72 checks, 0 failures**.
- PHP syntax checks: `Identity.php`, `run.php`, `ProbeSuite.php`, and `self-test.php` all pass.
- `git diff --check`: passes. Git emitted line-ending conversion warnings for existing working-tree files; no whitespace error was reported.
- No database connection or command was used. No Docker or GitHub Actions workflow was accessed or dispatched. Nothing was staged, committed, or pushed.

The diagnostic code changes and this report are local and unpublished. No new Run #3 or subsequent workflow run was dispatched.

## Exact next corrective action

After owner review and authorization, publish the diagnostic-only P-07 changes and run one explicitly authorized qualification workflow. Inspect each matrix artifact’s safe `grant_diagnostic` fields. Use the recorded `statement_category`, `scope_category`, `account_host_category`, and `rejection_reason` to decide whether the observed output is an allowed-format compatibility issue or a genuinely unexpected identity/grant. Change grant acceptance only if the captured safe classification and independently reviewed source-format evidence establish a specific required correction.

## Remaining unknowns

- Actual `SHOW GRANTS` statements and their order for each matrix job.
- Which row, if any, contained `WITH GRANT OPTION`.
- The grant’s actual scope, grantee, and host category.
- Whether all jobs failed on the same grant branch or merely shared the same aggregate error code.
- Whether Run #3’s authenticated account identity matched the intended account, beyond the fact that the preceding source identity checks did not raise the reported diagnostic.

## Files inspected

- `.github/workflows/p07-mysql-qualification.yml`
- `scripts/p07/Identity.php`
- `scripts/p07/run.php`
- `scripts/p07/ProbeSuite.php`
- Run #3’s three JSON/Markdown artifacts and three job logs, extracted in temporary directories outside the repository.
