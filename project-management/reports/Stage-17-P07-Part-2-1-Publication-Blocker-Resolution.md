# P-07 Part 2.1: Publication Blocker Resolution

**Date:** 2026-11-25  
**Verdict:** **PASS — all four Part 2 blockers are resolved; DB-free regression checks pass.**

## 1. Blockers and root causes

### Mixed-case fixture coverage

The Part 2 review recorded a duplicated uppercase/mixed-case fixture. At the start of this correction, the current source already contained the distinct mixed-case literal, but no assertion checked the three fixtures as a set. The self-test could therefore pass after a future accidental duplicate. The fixtures are now extracted from the actual grant-test strings and compared against the exact expected map; the matcher tests each against one canonical expected schema.

- Lowercase: `p07_123456_2_p84`
- Uppercase: `P07_123456_2_P84`
- Mixed-case: `P07_123456_2_p84`
- Canonical expected schema for all three: `p07_123456_2_p84`

All three are distinct. The uppercase and mixed-case acceptance assertions fail if matching becomes case-sensitive. The additional exact fixture-map assertion fails if the mixed-case fixture is changed to the uppercase fixture.

### Self-test count and current documentation

The evidence-preparation document still reported the pre-correction 41-check total. Historical reports record 41 checks for Part 1 and 48 for the Part 1.1/Part 2 baseline. The current suite now executes **70 checks, 70 PASS, 0 FAIL**. The current evidence-preparation document distinguishes those historical counts from the present count. Historical review reports remain unchanged.

### Metadata disclosure

The prior report path copied runner name, workflow/environment fields, image metadata, `php_uname()`, server hostname, schema, authenticated account, and connection status into evidence. JSON and Markdown now share a sanitized report object built from explicit allow-lists. Runner/image names, repository/account/schema identifiers, hostnames, connection status, DSNs, credentials, raw exception messages, stack traces, and internal paths are omitted. Version and qualification evidence remains: PHP and Laravel versions, MySQL version/port, PDO driver/client/server versions, selected engine settings, verified job-schema scope, per-probe observations, and sanitized diagnostics.

Source-build success logs now show stage status without compiler/configure output or temporary paths. On a build-stage failure, the final diagnostic lines are retained after runner/workspace paths and password/token/secret/DSN assignments are redacted. The source archive digest result reports only the PHP version and hashes, not the temporary archive path.

### Account and host validation

The earlier implementation accepted any `CURRENT_USER()` value beginning with the expected username and ignored the parsed account host in grant lines. The approved identity is now explicit:

- GitHub server URL: exact `https://github.com`.
- GitHub repository: exact `Itassistancebd/laravel-master-core` (case-insensitive repository spelling; no whitespace or extra path segments).
- Workflow identity: exact `P-07 isolated MySQL evidence`.
- MySQL account host: exact `%` for both `CURRENT_USER()` and every accepted `SHOW GRANTS` account.

These values come from the repository remote and workflow definition. The MySQL 8.4 official image entrypoint creates `MYSQL_USER` as `user@'%'` and grants the configured database scope; see the [official MySQL 8.4 image entrypoint](https://github.com/docker-library/mysql/blob/master/8.4/docker-entrypoint.sh). GitHub server matching is exact; it does not accept a host merely because it contains `github.com`.

Positive and negative DB-free tests cover the approved identity, repository casing, missing values, unexpected/deceptive server hosts, HTTP and whitespace variants, wrong/suffixed repositories, workflow mismatch, expected `user@%`, username case variation, wrong/deceptive account hosts, and whitespace-padded account identity. Grant tests reject unexpected account hosts as well as existing unexpected scopes and delegation.

## 2. Exact files changed

- `scripts/p07/Identity.php` — explicit GitHub origin/repository/workflow validation; exact MySQL account-host validation; fixture-distinctness assertion; safe evidence allow-lists; report serialization, blocked-report, and output-policy self-checks.
- `scripts/p07/self-test.php` — loads report helpers in library-only mode so report checks run without invoking the database runner.
- `scripts/p07/run.php` — sanitizes the shared report object before JSON/Markdown output; records only fixed/allow-listed CI identity; protects the report library from starting the database runner when included by self-tests; reports artifact-write failures with the existing safe diagnostic.
- `scripts/p07/build-php.sh` — hides success build logs and temporary paths; sanitizes useful stage diagnostics on failure; reports archive checksum results without printing temporary paths.
- `docs/reports/phase17-p07-ci-evidence-preparation.md` — correct current metadata description, account-host policy, and current test count while preserving historical count context.
- `project-management/reports/Stage-17-P07-Part-2-1-Publication-Blocker-Resolution.md` — this resolution report.

The GitHub Actions workflow, `ProbeSuite.php`, Laravel application code, migrations, and unrelated worktree files were not changed for this correction. No workflow change was needed: GitHub provides `GITHUB_SERVER_URL`, `GITHUB_REPOSITORY`, and `GITHUB_WORKFLOW` to the job, and the identity checker now pins their expected values.

## 3. Metadata disclosure review

| Channel | Current emitted fields | Removed or protected data |
|---|---|---|
| Workflow/build logs | PHP version/module/mysqlnd checks; stage labels; sanitized final build diagnostics on failure | Build success compiler/configure output and temp paths are suppressed; failure log roots and credential-like assignments are redacted. No PHP runner code prints DB credentials. |
| JSON and Markdown artifacts | Numeric run/attempt IDs, static GitHub host/workflow/runner class, PHP/Laravel versions, selected MySQL identity/version data, probe results and safe diagnostics | No repository/account/user/schema names, runner name/image build ID, server hostname, connection status, path, password, DSN, raw environment value, exception message, or stack trace. |
| Error diagnostics | Stable code, gate, class, and where applicable SQLSTATE/numeric driver code | No raw exception or database driver message, credentials, DSN, or stack trace. |
| Artifact names | PHP matrix version, numeric run ID, numeric attempt | No account identifier, schema name, password, or internal filesystem path. |
| Artifact upload path | Fixed workflow path `artifacts/p07/*` | No resolved runner filesystem path is included in evidence. |

The service credentials remain per-run/per-matrix disposable values in the workflow and are not copied into the generated report. Since workflow dispatch was prohibited, actual hosted-runner service startup/action logs were not observed in this task.

## 4. Report generation and preflight behavior

`writeReports()` serializes one sanitized report object into JSON and Markdown. DB-free checks verify a successful `PASS` pair and a failed-preflight `BLOCKED` pair remain consistent, that all eight probes remain `NOT RUN` after preflight failure, and that private marker values do not appear in either format. A rejected report destination returns `artifact_output_invalid` without writing a file. The runtime flow still constructs the eight `NOT RUN` entries first and calls `ProbeSuite` only after all policy, runner, PHP, Laravel, connection, and database-identity preflight gates pass.

The actual successful filesystem write path and hosted artifact upload were not executed; serializer behavior and the rejected output-policy path were exercised without creating evidence files or accessing a database.

## 5. Regression validation

- P-07 self-test: **70 checks, 70 PASS, 0 FAIL**. Output confirms no database connection was attempted.
- PHP syntax: `Identity.php`, `run.php`, `ProbeSuite.php`, and `self-test.php` — PASS.
- Bash syntax: `bash -n scripts/p07/build-php.sh` — PASS.
- Workflow YAML: parsed with Symfony YAML; manual-only trigger, Ubuntu 24.04, PHP matrix 8.3.37/8.4.28/8.5.12, MySQL 8.4.13, and service/runner password mapping — PASS.
- `git diff --check` — PASS; existing CRLF normalization warnings were emitted, with no whitespace errors.
- Grant delegation rejection and unexpected grant rejection — covered and PASS.
- Three exact casing fixtures and pairwise distinctness — PASS.
- Sanitized success/failure report serialization and safe report-output failure classification — PASS.
- Git staged paths — none.

## 6. Historical counts and remaining evidence

The Part 1 report's 41 checks and the Part 1.1/Part 2 reports' 48 checks are preserved as historical results. The current evidence-preparation document reports the new 70-check suite. Those earlier reports were not rewritten.

No PHP source compilation or MySQL acceptance probe was run. Actual GitHub-hosted build output, service identity, artifact upload, and MySQL engine behavior remain unverified until a separately authorized workflow run. The current correction does not claim P-07 qualification or production support.

No database, Docker, or GitHub Actions workflow was accessed or dispatched. Nothing was staged, committed, or pushed. Unrelated tracked and untracked work was preserved.

**PASS — every Part 2 blocker is resolved and all required DB-free regression checks pass.**
