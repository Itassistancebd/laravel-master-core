# Core Regression Report

**Status:** VERIFIED for the listed isolated automated suites; this is not a claim that every possible workflow or production environment was tested.

## Automated results

| Check | Result |
|---|---|
| Root PHPUnit (`php artisan test --no-coverage`) | 209 passed; 1,101 assertions. |
| Plugin Runtime PHPUnit (`packages/core/plugin-runtime/phpunit.xml`) | 28 passed; 86 assertions; 2 skipped. Skipped tests remain unverified. |
| UI/Vitest | 117 passed across 24 files. Vue warnings about unresolved `RouterLink` and test-router locations were emitted; they did not fail tests. |
| Vue TypeScript | `npm.cmd run typecheck` passed. |
| Production frontend build | `npm.cmd run build -- --emptyOutDir false` passed. Existing output was archived before build. |
| Browser E2E | `npm.cmd run test:e2e`: 45/45 passed with isolated SQLite. Evidence: `artifacts/browser-qa/2026-11-23T235114081Z-7e85ee/`, including its Playwright report. |
| Composer validation | Root plus 13 package manifests passed. No Composer install/update/remove was run. |
| Whitespace / PHP syntax | `git diff --check` and targeted Plugin Runtime provider `php -l` checks passed. |

## Known correction during verification

`packages/core/audit-logs/tests/Feature/AuditLogsTest.php` previously expected 14 results for a date-only request with a default rolling 90-day range. The frozen fixture includes one event on November 21 and 14 on November 22; the documented query correctly includes 15. The test expectation was corrected to 15 and the focused test passed (1 test, 20 assertions). No production query logic was changed for this correction.

## Browser evidence highlights

The E2E suite passed its implemented workflows for users, roles/permissions, settings, notifications, audit logs, module manager, system health, accessibility, and responsive layouts. Live E2E mutations were run only with the disposable SQLite database created by the runner. This run preceded the final package-source-only change disabling proposed migration auto-discovery; PHP suites were rerun afterward, but the browser suite was not. The browser suite does not establish MySQL 8+ behavior, production deployment safety, or genuine multi-node consistency.

The E2E runner in `scripts/run-playwright-e2e.mjs` was corrected to preserve the canonical package-manifest cache required by Stage 17.2 while isolating other cache files and the database. The browser suite passed after this runner correction.

## Limitations

- Two Plugin Runtime tests are skipped.
- Browser tests exercise the existing defined scenarios only.
- Local XAMPP MariaDB connection is now verified; production MySQL 8+ and concurrency acceptance remain unverified. See [database report](database-compatibility-report.md).
- P-04 plugin execution remains NO-GO; see [security report](security-acceptance-report.md).

