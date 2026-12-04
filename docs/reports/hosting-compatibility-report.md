# Hosting Compatibility Report

**Status:** NOT TESTED for supported-hosting claims.

## Approved targets

`docs/architecture/phase17-consolidated-owner-decision-register.md` records cPanel/shared hosting and VPS/dedicated hosting as target environments. A target decision does not certify compatibility.

## Evidence available

- PHP syntax and application PHPUnit passed under XAMPP2 PHP 8.4.27.
- XAMPP2 MariaDB 10.11.16 at `127.0.0.1:3306` was authenticated and Laravel `db:show` connected using the verified local root authentication configuration. This verifies local development connectivity only; no hosting-target claim follows from it.
- Root PHP tests after `.env` update: 209 passed / 1,101 assertions; Plugin Runtime suite: 28 passed / 86 assertions / 2 skipped. Those suites used SQLite. A later migration acceptance applied nine approved Core migrations to the two XAMPP2 MariaDB schemas; see [database compatibility report](database-compatibility-report.md). This does not qualify shared hosting or production MySQL.
- Composer root and 13 package manifests validated.
- TypeScript and production Vite build passed.
- Generator unit tests passed as part of root PHPUnit; the generator was not run against the existing project directory. Its tests use temporary test targets.
- Browser E2E passed locally using isolated SQLite.

## Not tested

- cPanel account restrictions, shared-host process limits, cron behavior, deployment permissions, and cache publication.
- VPS/dedicated deployment or operational rollback.
- Production MySQL 8+ installation.
- Worker/queue lifecycle in either hosting target.
- Multi-node deployment or readiness orchestration.
- Backup/restore drills, HA, replication, or failover.

Do not claim cPanel, VPS, production database, multi-node, HA, or failover support based on the local checks above.

