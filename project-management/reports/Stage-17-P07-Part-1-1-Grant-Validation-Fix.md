# P-07 Part 1.1: Grant Validation Fix

**Date:** 2026-11-25
**Verdict:** **PASS ? both identified defects fixed; all DB-free checks pass**

## Root causes

1. The previous grant checker accepted the global `GRANT USAGE ON *.*` line and continued immediately. That bypassed the later `GRANT OPTION` rejection, so `USAGE ... WITH GRANT OPTION` could pass.
2. The mixed-case self-test used the same `P07_123456_2_P84` schema fixture as the uppercase case. Its label therefore claimed coverage the fixture did not provide.

## Implementation changes

In `scripts/p07/Identity.php`, the grant validator now normalizes whitespace and accepts only complete, anchored forms for the expected account: one optional global `USAGE` grant without delegation and one required `ALL PRIVILEGES` grant scoped to the expected schema. Schema and user identifiers are compared case-insensitively. Any extra, duplicate, malformed, unexpected-scope, unexpected-privilege, wrong-user, or suffixed grant form is rejected with the existing `grant_scope_invalid` diagnostic. Because matching must consume the entire normalized line, `WITH GRANT OPTION` is rejected for both global `USAGE` and schema-scoped privileges. Diagnostic codes and sanitized reporting were not changed.

The casing fixtures now use distinct values against canonical expected schema `p07_123456_2_p84`:

- Lowercase: `p07_123456_2_p84`
- Uppercase: `P07_123456_2_P84`
- Mixed-case: `P07_123456_2_p84`

## Grant policy before and after

| Case | Previous behavior | Current behavior |
|---|---|---|
| Global `USAGE` without grant option | Accepted | Accepted as the expected no-privilege baseline |
| Global `USAGE` with grant option | Could be accepted by the early `USAGE` branch | Rejected |
| Exact job-schema `ALL PRIVILEGES` | Accepted | Accepted |
| Schema grant with grant option | Rejected by the old schema check | Rejected |
| Global privilege, another schema, malformed or unexpected grants | Not uniformly constrained by a complete accepted-form grammar | Rejected unless the line matches an explicitly allowed complete form |

MySQL 8.4 documents `SHOW GRANTS` output using backtick-quoted account and schema identifiers, including the global `USAGE` line. The matcher follows that output form. See [MySQL 8.4 `SHOW GRANTS`](https://dev.mysql.com/doc/refman/8.4/en/show-grants.html).

## Grant test results

The DB-free self-test has separate assertions for:

- Lowercase job-schema grant ? PASS
- Uppercase job-schema grant ? PASS
- Mixed-case job-schema grant ? PASS
- Whitespace-normalized schema grant ? PASS
- Global `USAGE` without grant option ? PASS
- Global `USAGE` with grant option rejected ? PASS
- Schema-scoped grant with grant option rejected ? PASS
- Global privilege grant rejected ? PASS
- Different schema rejected ? PASS
- Missing schema grant rejected ? PASS
- Malformed unquoted schema grant rejected ? PASS
- Unexpected privilege form rejected ? PASS
- Wrong grantee rejected ? PASS
- Duplicate global `USAGE` grant rejected ? PASS

**Total P-07 DB-free checks: 48; passed: 48; failed: 0.** The runner explicitly reported that no database connection was attempted.

## Validation

- PHP syntax: `Identity.php`, `run.php`, `ProbeSuite.php`, and `self-test.php` ? PASS.
- P-07 DB-free self-test ? **48 passed, 0 failed**.
- `git diff --check` ? PASS (Git emitted existing CRLF normalization warnings; no whitespace errors).
- Workflow YAML and Bash checks were not applicable; neither file was changed.

## Files changed for this task

- `scripts/p07/Identity.php` ? strict grant validation and grant-policy/casing self-tests.
- `project-management/reports/Stage-17-P07-Part-1-1-Grant-Validation-Fix.md` ? this report.

`Identity.php` already contained uncommitted P-07 diagnostic work before this task. The existing unrelated worktree changes were preserved. No other file was intentionally changed for this task.

## Boundaries and remaining limitations

No database, Docker, or GitHub Actions were accessed or run. Nothing was staged, committed, or pushed. This validates the grant policy against DB-free fixtures only; the actual MySQL 8.4.13 `SHOW GRANTS` integration and P-07 qualification still require a later separately authorized CI run. No Part 2 work was started.
