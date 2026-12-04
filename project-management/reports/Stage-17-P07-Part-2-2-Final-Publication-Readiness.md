# P-07 Part 2.2: Final Publication Readiness Review

**Review date:** 2026-11-25
**Verdict:** **READY FOR OWNER APPROVAL — PUBLICATION**

## Git state

- Repository: `C:/newserver/xampp2/htdocs/Laravel Master Core`
- Branch: `main`
- HEAD: `78552521cf0d50b9190c419b099830ba0bd4d45c`
- Staged paths: none.
- Before this report was created, `git status --short --untracked-files=all` showed 77 tracked modifications and 194 untracked paths (271 entries total). The repository already contained extensive unrelated work; none was staged, changed, or included in the manifest below.
- The P-07 review paths changed relative to HEAD are the workflow, evidence-preparation document, `Identity.php`, `run.php`, and `self-test.php`; `build-php.sh` is untracked. `ProbeSuite.php` is tracked and unchanged. No P-07 file contains a mixed P-07/unrelated diff.

## Exact proposed publication manifest

| Path | Current state | Reason |
|---|---|---|
| `.github/workflows/p07-mysql-qualification.yml` | Modified | Defines the manual-only matrix, isolated MySQL service, exact PHP source-build invocation, runtime identity environment, and evidence upload. |
| `scripts/p07/build-php.sh` | Untracked | Builds each exact PHP target from its official SHA-256-verified source archive, checks PDO_MYSQL/mysqlnd and required modules, and adds the isolated binary to later GitHub Actions steps through `GITHUB_PATH`. |
| `scripts/p07/Identity.php` | Modified | Enforces runner/repository/workflow and database identity, exact account host, strict grants, diagnostics, and evidence allow-lists. |
| `scripts/p07/run.php` | Modified | Runs policy and database preflight before probes, blocks probes on preflight failure, and writes consistent sanitized JSON/Markdown evidence. |
| `scripts/p07/self-test.php` | Modified | Runs DB-free policy, grant, fixture, and report-sanitization regression checks. |
| `docs/reports/phase17-p07-ci-evidence-preparation.md` | Modified | Documents the current P-07 scope, build process, security boundaries, test count, and remaining unverified hosted evidence. |

`scripts/p07/ProbeSuite.php` is **already published and unchanged** at this HEAD, so it is not part of the proposed commit. It contains the eight engine probes consumed by the runner. The Part 1, Part 1.1, Part 2, Part 2.1, and this Part 2.2 management reports are review artifacts and are not required by the workflow; exclude them from the P-07 implementation commit.

### Excluded existing work

The manifest is an explicit six-path allowlist. All other status entries are excluded. This includes the existing changes under `bootstrap`, Composer/npm manifests and locks, `packages/core` (including Plugin Runtime and role migrations), `packages/tools`, `resources`, `scripts/run-playwright-e2e.mjs`, `scripts/publish-npm-batch.mjs`, `tests/browser`, `.impeccable`, fonts, and unrelated `docs/architecture`, `docs/audits`, `docs/design`, and `docs/reports` content. Existing `project-management/reports/Stage-17-P07-Part-1-1-Grant-Validation-Fix.md`, `Stage-17-P07-Part-1-Final-Technical-Review.md`, `Stage-17-P07-Part-2-Publication-Preparation.md`, and `Stage-17-P07-Part-2-1-Publication-Blocker-Resolution.md` are excluded as review records, not workflow inputs. No excluded path was staged or modified during this review.

The modified `composer.lock` is not required for this publication: both the current file and `HEAD:composer.lock` lock `laravel/framework` at `v12.71.0`. The P-07 runner reads this lock file as data and does not bootstrap Laravel or run Composer scripts. There is no P-07 dependency on application runtime, Plugin Runtime, migrations, Docker commands, or local database configuration.

## Part 2 blocker re-verification

1. **Casing fixture:** the actual grant fixtures are `p07_123456_2_p84`, `P07_123456_2_P84`, and `P07_123456_2_p84`. They are distinct and compared against canonical `p07_123456_2_p84`. A separate exact-map and distinct-count assertion fails if the mixed-case fixture duplicates uppercase.
2. **Test count:** the current suite has 70 checks. Historical reports retain their prior 41- and 48-check counts; the current evidence-preparation document reports 70 and identifies earlier counts as historical.
3. **Metadata disclosure:** JSON and Markdown use the same allow-listed sanitized payload. Raw repository/account/schema identities, hostnames, paths, credentials, DSNs, exception messages, and stack traces are omitted. Failure diagnostics retain only approved stable classifications and safe database codes. This was checked by DB-free sentinel-value serialization tests.
4. **Identity and account host:** the runner pins exact `https://github.com`, repository `Itassistancebd/laravel-master-core`, workflow `P-07 isolated MySQL evidence`, and MySQL account host `%`. The identity and grant self-tests cover wrong, deceptive, and whitespace-padded values.

## Combined implementation review

- Workflow trigger is only `workflow_dispatch`; runner is `ubuntu-24.04`; PHP matrix is exactly 8.3.37, 8.4.28, and 8.5.12; ephemeral GitHub Actions MySQL service image is `mysql:8.4.13`.
- `build-php.sh` accepts only those three versions, verifies the pinned official PHP source SHA-256 before extraction, builds into a run-specific isolated prefix, validates exact `PHP_VERSION`, required modules, the `mysql` PDO driver, and mysqlnd, and writes the prefix to `GITHUB_PATH`. The runner step therefore resolves the built PHP binary from the updated PATH. No source compilation was performed locally or on a hosted runner in this review.
- Each matrix suffix is distinct. The service and probe step use matching per-job user/password templates, and the root credential is separately scoped. The PHP build does not print credential values.
- Preflight checks runner, repository/workflow, PHP, Laravel lock, PDO_MYSQL, connection identity, host and internal ports, MySQL product/version, InnoDB, and exact grants before `ProbeSuite` is called. A preflight exception leaves all eight probes `NOT RUN` and the overall result `BLOCKED`.
- The grant grammar allows the global `USAGE` baseline and the exact job-schema grant only; it rejects grant delegation, global privileges, other schemas, wrong grantees/hosts, duplicates, and malformed or unexpected grant forms.
- Evidence generation sanitizes once for both formats, uses constrained artifact names and fixed `artifacts/p07/*` upload path, and the workflow uploads with `if: always()`.
- `ProbeSuite.php` retains all eight existing probes. It creates only its internally named temporary test tables in the validated disposable schema and performs scoped cleanup. It does not create Plugin Runtime tables or execute migrations.
- No local XAMPP/standalone database, production database, Docker command, Laravel application boot, migration, Plugin Runtime code path, staging, or publication action was used in this review. The workflow's MySQL service remains an ephemeral GitHub Actions service.

## DB-free validation

- P-07 self-test: **70 checks, 70 PASS, 0 FAIL**; output confirmed no database connection was attempted.
- PHP syntax: all four P-07 PHP files (`Identity.php`, `run.php`, `ProbeSuite.php`, `self-test.php`) passed `php -l`.
- Bash syntax: `build-php.sh` passed `bash -n` using the installed Git Bash executable.
- YAML parse and structure assertions passed using Symfony YAML: manual-only trigger, Ubuntu runner, exact PHP matrix, MySQL service version, unique job suffixes, matching user/password mapping, and probe runner step.
- `git diff --check` passed. Git emitted CRLF normalization warnings for existing working-tree files; there were no whitespace errors.

## Remaining hosted-run limitations

No hosted source compilation, actual runner PATH transition, service startup, MySQL identity/grant preflight, artifact upload, or database probe was performed. P-07 remains **PENDING**; no MySQL qualification or production support is claimed. A later separately authorized workflow run is still required to produce hosted evidence.

## Commands and checks executed

```text
git rev-parse --show-toplevel
git branch --show-current
git rev-parse HEAD
git status --short --untracked-files=all
git diff --cached --name-only
git diff --name-only
git diff -- .github/workflows/p07-mysql-qualification.yml scripts/p07/Identity.php scripts/p07/run.php scripts/p07/self-test.php docs/reports/phase17-p07-ci-evidence-preparation.md
git diff --stat -- .github/workflows/p07-mysql-qualification.yml docs/reports/phase17-p07-ci-evidence-preparation.md scripts/p07/Identity.php scripts/p07/run.php scripts/p07/self-test.php
git ls-files --stage -- .github/workflows/p07-mysql-qualification.yml scripts/p07/Identity.php scripts/p07/run.php scripts/p07/ProbeSuite.php scripts/p07/self-test.php docs/reports/phase17-p07-ci-evidence-preparation.md
git show HEAD:composer.lock | Select-String -Pattern '"name": "laravel/framework"' -Context 0,5
php -l scripts/p07/Identity.php
php -l scripts/p07/run.php
php -l scripts/p07/ProbeSuite.php
php -l scripts/p07/self-test.php
php scripts/p07/self-test.php
& 'C:\Program Files\Git\bin\bash.exe' -n scripts/p07/build-php.sh
& 'C:\newserver\xampp2\php\php.exe' -r "require 'vendor/autoload.php'; `$y = call_user_func('Symfony\Component\Yaml\Yaml::parseFile', '.github/workflows/p07-mysql-qualification.yml'); `$job = `$y['jobs']['qualify']; `$matrix = `$job['strategy']['matrix']['include']; `$suffixes = array_column(`$matrix, 'job_suffix'); `$service = `$job['services']['mysql']; `$probe = `$job['steps'][3]; `$serviceEnv = `$service['env']; `$stepEnv = `$probe['env']; `$ok = array_keys(`$y['on']) === ['workflow_dispatch'] && `$job['runs-on'] === 'ubuntu-24.04' && array_column(`$matrix, 'php') === ['8.3.37','8.4.28','8.5.12'] && `$service['image'] === 'mysql:8.4.13' && `$suffixes === ['p83','p84','p85'] && `$serviceEnv['MYSQL_PASSWORD'] === `$stepEnv['P07_DB_PASSWORD'] && `$serviceEnv['MYSQL_USER'] === `$stepEnv['P07_DB_USER'] && `$serviceEnv['MYSQL_ROOT_PASSWORD'] !== `$serviceEnv['MYSQL_PASSWORD'] && strpos(`$serviceEnv['MYSQL_PASSWORD'], 'matrix.job_suffix') !== false && strpos(`$serviceEnv['MYSQL_ROOT_PASSWORD'], 'matrix.job_suffix') !== false && `$probe['run'] === 'php scripts/p07/run.php'; if (!`$ok) { fwrite(STDERR, 'Workflow structural assertion failed'); exit(1); } echo 'Workflow YAML and structure PASS';"
git diff --check
```

The P-07 source inspection used `rg -n` against `scripts/p07/Identity.php`, `run.php`, `ProbeSuite.php`, `self-test.php`, `build-php.sh`, the workflow, and the evidence-preparation document for identity, grant, build, preflight, probe, artifact, migration, and dependency references. The full worktree inventory was inspected with `git status --short --untracked-files=all`; staged paths were checked with `git diff --cached --name-only`.

No files were staged, committed, pushed, or dispatched. The exact six-path list above is proposed for owner approval; no publication step is required before that approval.

**READY FOR OWNER APPROVAL — PUBLICATION**
