# P-07 Part 1: Final Technical Review

**Review date:** 2026-11-25
**Repository:** `C:\newserver\xampp2\htdocs\Laravel Master Core`
**Branch / HEAD:** `main` / `78552521cf0d50b9190c419b099830ba0bd4d45c`
**Overall verdict:** **BLOCKED**
**Recommendation:** `NOT READY â€” FIX REQUIRED BEFORE PART 2`

## Review scope

This was a read-only review of the current P-07 implementation. The only file created for this task is this report. Existing source changes and unrelated tracked and untracked work were preserved. No files were staged or committed. No database or Docker was accessed; no GitHub Actions workflow was dispatched or run.

The worktree already contained extensive unrelated changes. At review start, Git reported 76 tracked modifications, 64 untracked entries, and no staged files. The P-07 source-build and diagnostic changes were already present locally. Pre-existing uncommitted P-07 paths were `.github/workflows/p07-mysql-qualification.yml`, `docs/reports/phase17-p07-ci-evidence-preparation.md`, `scripts/p07/Identity.php`, `scripts/p07/run.php`, and the untracked `scripts/p07/build-php.sh`; this review did not alter them.

## Summary

The exact PHP source archives and configured hashes match. The workflow is manual-dispatch only and retains the approved PHP matrix, MySQL 8.4.13 service, per-job schema and credentials, identity checks, and evidence upload. PHP syntax, Bash syntax, YAML parsing, and the DB-free policy tests pass.

Publication is blocked by a grant-policy bypass: the grant checker accepts a global `USAGE` grant before examining `GRANT OPTION`. MySQL explicitly documents `GRANT USAGE ON *.* ... WITH GRANT OPTION` as a valid way to grant that privilege. The mixed-case grant self-test also repeats the uppercase fixture, so its claimed coverage is not independent. The actual PHP builds and MySQL probes remain unverified until a later authorized CI run.

## Findings

### BLOCKER â€” Global `USAGE` with `GRANT OPTION` is accepted

In `scripts/p07/Identity.php:285-286`, a grant line matching `GRANT USAGE ON *.* TO ` is accepted immediately with `continue`. The `GRANT OPTION` rejection is checked only for the schema-scoped `ALL PRIVILEGES` line. MySQL 8.4 documents the exact `USAGE ON *.* ... WITH GRANT OPTION` form as valid. [MySQL 8.4 GRANT statement](https://dev.mysql.com/doc/refman/8.4/en/grant.html)

This violates the stated rule that no grant may include `GRANT OPTION`; the preflight can accept a grant set the policy intends to reject. The existing `grant option rejected` self-test covers the schema grant, not `USAGE` with `GRANT OPTION`.

### HIGH â€” Mixed-case grant fixture duplicates the uppercase fixture

In `scripts/p07/Identity.php:359-360`, both the uppercase and mixed-case test grants use `P07_123456_2_P84`. The three tests therefore do not exercise three distinct casing forms, despite all 41 current self-tests passing. The mixed-case fixture should be distinct from the uppercase value and from the canonical lowercase schema; the matcher implementation itself uses `strcasecmp`.

### MEDIUM â€” Collation observations are not all asserted

In `scripts/p07/ProbeSuite.php:202-233`, the probe records case and trailing-space observations for three collations, but its assertions at lines 220-221 check only case behavior for `_as_cs` and `_as_ci`. It does not fail if `_bin` case behavior or any recorded trailing-space/PAD observation differs from expectation. The unique-index checks cover `_as_cs` and `_as_ci`, not `_bin`. As written, some collation mismatches can still produce `PASS`.

### MEDIUM â€” Evidence includes selected raw runner metadata

`run.php:145-152` copies `GITHUB_WORKFLOW`, `RUNNER_NAME`, `RUNNER_ENVIRONMENT`, `ImageOS`, and `ImageVersion` directly into JSON evidence; `php_uname()` is also recorded at line 158. No password, DSN, DB connection string, exception message, or stack trace is included in these fields. Separately, `database_identity` records the schema and authenticated username, so a literal rule against including any credential identifier would also be unmet. However, this does not satisfy a literal requirement that reports contain no raw environment values. Clarify whether this allowlisted, non-credential runner identity metadata is permitted or remove it before claiming full compliance.

### LOW â€” Workflow dependencies use moving tags

The workflow references `actions/checkout@v4`, `actions/upload-artifact@v4`, and `mysql:8.4.13` by tags rather than immutable commit/image digests. Runtime identity checks reject the wrong MySQL version, but the references are not immutable inputs for full supply-chain reproducibility.

### UNVERIFIED â€” Actual Linux builds and database qualification

No GitHub-hosted runner build was performed. The exact PHP binaries produced by this configure/make process, successful extension loading on Ubuntu 24.04, job duration, and use of the isolated PHP executable by a later step are not confirmed by a real runner. No MySQL preflight or probe was run. Run #2â€™s old generic evidence does not identify the PHP 8.3 or PHP 8.4 failure gate; the current diagnostics can report it only in a subsequent authorized run that reaches `scripts/p07/run.php`.

## File-by-file review

### `.github/workflows/p07-mysql-qualification.yml`

- Parsed successfully. The only trigger is `workflow_dispatch`.
- Matrix is exactly PHP 8.3.37, 8.4.28, and 8.5.12; runner is `ubuntu-24.04`.
- MySQL service is `mysql:8.4.13`, job-scoped, and has a health check.
- Schema, username, application password, and root password vary by run ID, attempt, and matrix suffix (`p83`, `p84`, `p85`). The application password is passed only to the probe step and is not echoed by workflow commands. JSON/Markdown evidence does include the job schema and authenticated database username, but not the password or connection string.
- PDO uses the dynamically mapped host port; expected MySQL internal port remains 3306 and is checked separately.
- The upload step uses `if: always()` and uploads the JSON/Markdown evidence created by the runner, including after preflight or probe failure. A source-build failure occurs before evidence generation, so that case can have no report to upload.
- No automatic push, deployment, commit, or external dispatch is configured. No Docker PHP runtime or setup-php dependency is present.

### `scripts/p07/build-php.sh`

- Each version is allowlisted before it is interpolated into the official `https://www.php.net/distributions/php-${version}.tar.gz` URL and per-runner paths.
- SHA-256 verification occurs before archive extraction. The extraction directory and PHP installation prefix are under `RUNNER_TEMP`; the prefix is unique to version/run/attempt and must not already exist. The system PHP is not overwritten.
- Configure flags request CLI, PDO with PDO_MYSQL/mysqlnd, OpenSSL, cURL, zlib, libxml/XML/DOM, mbstring, fileinfo, tokenizer, session, ctype, and filter. The required extensions are checked after installation; `PDO::getAvailableDrivers()` must include `mysql`; `php -i` must show mysqlnd; and exact `PHP_VERSION` is checked before appending the prefix to `GITHUB_PATH`.
- The shell script uses `set -Eeuo pipefail`; its invocation is a required workflow step with no `continue-on-error`, so build failures stop later qualification steps.
- The archive `mktemp` template has a suffix after its Xs. This is valid for GNU `mktemp`, which infers a suffix from the final X run when `--suffix` is omitted. [GNU Coreutils `mktemp`](https://www.gnu.org/software/coreutils/manual/coreutils.html#mktemp-invocation)
- The source archive hash checks passed locally, and Bash syntax passed. The actual source compilation is UNVERIFIED. The Ubuntu package versions and compiler/toolchain are installed from current apt repositories rather than pinned, so the build process is source/version pinned but not bit-for-bit reproducible.

### `scripts/p07/Identity.php`

- Stable preflight codes exist for runner, PHP, Laravel lock, PDO availability, database connection/identity, grants, InnoDB, artifact output, and unexpected errors.
- Exact PHP comparison and Laravel lock validation occur before PDO connection; PDO absence is classified as `pdo_mysql_unavailable` under the database-connection gate.
- Product/version, schema, internal port, authenticated user, schema grant, and InnoDB checks are enforced.
- Error serialization uses an allowlist of codes/gates/classes and validated PDO SQLSTATE/numeric driver code; exception messages and traces are omitted.
- The two findings above concern the USAGE grant option and duplicate mixed-case fixture. No source changes were made during this review.

### `scripts/p07/run.php`

- Preflight order is harness policy checks, runner/config identity, exact PHP runtime, Laravel lock, PDO connection, then observed database identity/grants/InnoDB; probes begin only after all pass.
- On preflight failure, probes are marked `NOT RUN` and the result is `BLOCKED`. On probe failure, `ProbeSuite` supplies per-probe failures and the result becomes `FAIL`. Reports are written after the result decision. JSON and Markdown include the same sanitized preflight fields.
- The report contains selected non-secret runner environment values as noted above; no DB password, DSN, exception message, or stack trace is serialized.

### `scripts/p07/ProbeSuite.php`

| Probe | Review result |
|---|---|
| Constraints | Inserts a valid value and requires the invalid CHECK value to fail with driver code 3819. |
| Foreign keys and rollback | Exercises invalid references, update/delete RESTRICT, and verifies rollback removes a parent row inserted before a failed statement. |
| Collation and unique identity | Uses explicit MySQL 8.4 collations and unique indexes; assertion coverage is incomplete as described above. |
| Datetime precision and timezone | Checks exact DATETIME(6) values/order and UTC session time; session changes are isolated to the probe connection. |
| Signed BIGINT boundaries | Stores and reads minimum/maximum as strings, enables strict mode, and expects overflow rejection. |
| Row-lock contention | Expects bounded error 1205, rolls back the waiting transaction, releases the first lock, then checks progress. |
| Transaction snapshot visibility | Orders two independent connections under REPEATABLE READ and checks old-snapshot versus new-transaction reads. |
| Optimistic stale-write and rollback | Requires the stale conditional update to affect zero rows and verifies rollback preserves the committed value and removes the uncommitted row; it explicitly is sequential, not simultaneous-worker concurrency. |

Tables and constraints are internally generated from a hash of the validated unique schema plus fixed probe suffixes. Cleanup drops only registered table names in that schema. Cleanup errors mark the probe failed. Probe connections are separate, so session SQL mode, timezone, and lock timeout do not carry into later probes. No database was accessed to validate engine behavior.

### `scripts/p07/self-test.php`

The file was syntax-checked and executed. It reports **41 database-free policy checks, 0 failed**, and states no database connection was attempted. The count is accurate, but the duplicate casing fixture means the mixed-case coverage claim is not.

### `docs/reports/phase17-p07-ci-evidence-preparation.md`

The document correctly records P-07 as pending, Run #2 as blocked, and source compilation/remote database behavior as unverified. Its statement that exception reports omit raw environment values should be narrowed because selected runner metadata is serialized by `run.php`.

### `composer.lock`

The worktree copy is modified, but both the current worktree and `HEAD` report `laravel/framework` `v12.71.0`. Its framework platform requirements include PHP `^8.2`, `ext-ctype`, `ext-filter`, `ext-hash`, `ext-mbstring`, `ext-openssl`, `ext-session`, and `ext-tokenizer`; the source build enables/checks these. The lock file was read only and not changed during this review.

## Reproducibility and validation

### Verified locally

- Official source archive SHA-256 values matched the configured values:
  - PHP 8.3.37: `cdd2ed867cb104ececff7c0292142c807c68a6b6da1b114ead4d586fba628a4f`
  - PHP 8.4.28: `deffc88c60fcfb99f683a9f6689e9c91cf41b7cba50bd5f01a232a98c27f2cd4`
  - PHP 8.5.12: `81a0f450349e84b08eb43faa85f8a4c835684f3cc1c50471775d1317a046c525`
- PHP syntax: `Identity.php`, `run.php`, `ProbeSuite.php`, and `self-test.php` all pass.
- Bash syntax: `build-php.sh` passes `bash -n`.
- YAML: PyYAML `BaseLoader` parsing and structural checks pass for manual-only trigger, matrix, MySQL image, and runner.
- P-07 DB-free self-test: 41 checks, 0 failures.
- `git diff --check`: exit code 0. Git emitted CRLF normalization warnings for existing modified files, but no whitespace errors.
- Git staged file list: empty.

### Exact commands executed (key checks)

```powershell
git rev-parse --show-toplevel; git branch --show-current; git rev-parse HEAD; git diff --cached --name-only; git status --short
$php='C:\newserver\xampp2\php\php.exe'
& $php -l scripts/p07/Identity.php
& $php -l scripts/p07/run.php
& $php -l scripts/p07/ProbeSuite.php
& $php -l scripts/p07/self-test.php
& $php scripts/p07/self-test.php
& 'C:\Program Files\Git\bin\bash.exe' -n scripts/p07/build-php.sh
python -c "import yaml; d=yaml.load(open('.github/workflows/p07-mysql-qualification.yml',encoding='utf-8'),Loader=yaml.BaseLoader); assert d['on']=={'workflow_dispatch':''}; assert [x['php'] for x in d['jobs']['qualify']['strategy']['matrix']['include']]==['8.3.37','8.4.28','8.5.12']; assert d['jobs']['qualify']['services']['mysql']['image']=='mysql:8.4.13'; print('PyYAML BaseLoader parse and workflow structure PASS')"
Get-FileHash -Algorithm SHA256 -LiteralPath 'C:\Users\mhamu\AppData\Local\Temp\p07-php-source-6262a2242caa48f09bd89ce55e0b4452\php-8.3.37.tar.gz'
Get-FileHash -Algorithm SHA256 -LiteralPath 'C:\Users\mhamu\AppData\Local\Temp\p07-php-source-6262a2242caa48f09bd89ce55e0b4452\php-8.4.28.tar.gz'
Get-FileHash -Algorithm SHA256 -LiteralPath 'C:\Users\mhamu\AppData\Local\Temp\p07-php-source-6262a2242caa48f09bd89ce55e0b4452\php-8.5.12.tar.gz'
git diff --check
```

The report does not claim a source compilation, GitHub-hosted runner execution, MySQL identity check, or successful database probe.

## Security and scope

No local XAMPP MariaDB, standalone MySQL, production database, or Docker was accessed; no GitHub Actions workflow was dispatched or run. No application runtime, migration, plugin activation, provider, or deployment code was changed. The only intended file creation during this task is this report. All previously existing uncommitted and untracked work remains unstaged and untouched.

## Files changed during this task

- `project-management/reports/Stage-17-P07-Part-1-Final-Technical-Review.md` â€” created as the requested review report.

No other file was changed by this review.

## Final decision

**BLOCKED.** Correct the USAGE `GRANT OPTION` acceptance and the duplicate mixed-case fixture before publication. Clarify the report metadata policy and complete the actual GitHub-hosted source-build and MySQL qualification run under separate owner authorization.

`NOT READY â€” FIX REQUIRED BEFORE PART 2`
