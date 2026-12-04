# P-07 Publication and Run #3 Execution

**Date:** 2026-11-25
**Final P-07 verdict:** **BLOCKED**

## Publication

- Branch: `main`
- Commit: `0b1e6f48194efc00238cf2fd573fd6e6382f8666`
- Message: `Add P-07 isolated PHP source-build qualification`
- Push: successful to `origin main`; verified `origin/main` and local `HEAD` both resolve to `0b1e6f48194efc00238cf2fd573fd6e6382f8666`.
- Exactly six paths were committed:

  1. `.github/workflows/p07-mysql-qualification.yml`
  2. `scripts/p07/build-php.sh`
  3. `scripts/p07/Identity.php`
  4. `scripts/p07/run.php`
  5. `scripts/p07/self-test.php`
  6. `docs/reports/phase17-p07-ci-evidence-preparation.md`

No other path was committed. After publication, the six paths are clean and the index is empty. Existing unrelated work remains in the working tree: 72 tracked modifications and 195 untracked paths after this report was added. Those paths were not staged, committed, or otherwise modified for publication.

## Run #3 dispatch

- Workflow: `.github/workflows/p07-mysql-qualification.yml`
- Event/ref: `workflow_dispatch` / `main`
- Dispatch API accepted one request with HTTP 204. Client-recorded dispatch time: `2026-11-24T22:09:39.6520153Z` (`2026-11-25 04:09:39.6520153 +06:00`, Dhaka).
- Run: [45498202274](https://github.com/Itassistancebd/laravel-master-core/actions/runs/45498202274)
- Commit SHA: `0b1e6f48194efc00238cf2fd573fd6e6382f8666`
- GitHub reports run creation at `2026-11-24T22:09:29Z`; this server timestamp is about ten seconds earlier than the client-recorded dispatch time.
- Completion: `completed`, conclusion `failure`. Exactly one accepted Run #3 dispatch was made; no retry or additional run was started.

## Matrix results

| Requested PHP | Actual PHP | Source hash / build | PDO_MYSQL and mysqlnd | MySQL preflight | Probes | Artifact upload |
|---|---|---|---|---|---|---|
| 8.3.37 | 8.3.37 — exact | Official source SHA-256 verification reported passed; configure, compile, and install passed | `pdo_mysql` present; mysqlnd enabled, `mysqlnd 8.3.37` | Blocked at `database_identity` / `grant_scope_invalid` | All eight `NOT RUN` | Success |
| 8.4.28 | 8.4.28 — exact | Official source SHA-256 verification reported passed; configure, compile, and install passed | `pdo_mysql` present; mysqlnd enabled, `mysqlnd 8.4.28` | Blocked at `database_identity` / `grant_scope_invalid` | All eight `NOT RUN` | Success |
| 8.5.12 | 8.5.12 — exact | Official source SHA-256 verification reported passed; configure, compile, and install passed | `pdo_mysql` present; mysqlnd enabled, `mysqlnd 8.5.12` | Blocked at `database_identity` / `grant_scope_invalid` | All eight `NOT RUN` | Success |

The PHP source hashes pinned by the build script are:

- 8.3.37: `cdd2ed867cb104ececff7c0292142c807c68a6b6da1b114ead4d586fba628a4f`
- 8.4.28: `deffc88c60fcfb99f683a9f6689e9c91cf41b7cba50bd5f01a232a98c27f2cd4`
- 8.5.12: `81a0f450349e84b08eb43faa85f8a4c835684f3cc1c50471775d1317a046c525`

The build logs reported SHA-256 verification success for each version, then passed configure, compile, and install. Logs showed the exact CLI patch version and `pdo_mysql`/mysqlnd. The expected digests are static workflow source values; logs report successful comparison rather than printing the computed digest.

## Artifacts and evidence

All three artifacts exist, are unexpired, and were downloaded and inspected as unchanged JSON and Markdown files in temporary directories outside the repository.

| PHP | Artifact name | Artifact ID | Evidence result |
|---|---|---:|---|
| 8.3.37 | `p07-evidence-php-8.3.37-45498202274-1` | `14971075126` | `BLOCKED`; `grant_scope_invalid` at `database_identity`; 70/70 policy checks pass; 8/8 probes `NOT RUN`. |
| 8.4.28 | `p07-evidence-php-8.4.28-45498202274-1` | `14970950814` | `BLOCKED`; `grant_scope_invalid` at `database_identity`; 70/70 policy checks pass; 8/8 probes `NOT RUN`. |
| 8.5.12 | `p07-evidence-php-8.5.12-45498202274-1` | `14969662672` | `BLOCKED`; `grant_scope_invalid` at `database_identity`; 70/70 policy checks pass; 8/8 probes `NOT RUN`. |

For every artifact, `overall_reason` is `Preflight failed; no database probes were run.` The report contains no database identity object, no `failure_summary`, and no probe or cleanup error classifications. The evidence reports and job logs show no cleanup failure; cleanup was not reached because the probes did not run.

## Failing gate and interpretation

The exact recorded diagnostic in all three JSON and Markdown reports is:

```text
code=grant_scope_invalid
gate=database_identity
class=preflight_gate_error
```

`Identity::inspect()` checks InnoDB availability, then `assertObservedIdentity()` validates PDO driver, server product/version, schema, internal port, and authenticated `user@%` identity before calling `assertSchemaScopedGrants()`. The recorded grant diagnostic therefore means those preceding checks were reached and passed, and the grant set was rejected. This is an inference from the committed execution order; the sanitized evidence does not serialize the observed identity row.

The artifacts intentionally omit raw `SHOW GRANTS` lines. Thus the exact grant row or clause that caused rejection is not known from Run #3. Current evidence cannot distinguish an unexpected privilege/account grant from an overly strict parser versus the actual MySQL 8.4.13 grant representation. All three PHP versions fail at the same gate, so the evidence points to a common database/grant policy interaction, not a PHP-specific build failure. No MySQL probe result exists.

The eight probe names in each artifact are:

1. `check_constraint_enforcement` — `NOT RUN`
2. `foreign_key_and_rollback` — `NOT RUN`
3. `collation_and_unique_identity` — `NOT RUN`
4. `datetime6_precision_and_timezone` — `NOT RUN`
5. `signed_bigint_boundaries` — `NOT RUN`
6. `row_lock_timeout_and_release` — `NOT RUN`
7. `transaction_snapshot_visibility` — `NOT RUN`
8. `optimistic_stale_write_conflict_and_atomic_rollback` — `NOT RUN`

## Remaining blocker and next action

P-07 qualification is **BLOCKED** by the schema grant validation failure common to all three jobs. The actual `SHOW GRANTS` rows were not included in the sanitized artifacts or logs, so no root cause beyond that gate is established. A follow-up should add a safe, non-secret grant-rejection classification that identifies the rejected grant form without serializing the raw grant text, then undergo owner review before any later workflow dispatch. No further dispatch was made in this task.

No production-support claim is made. The run did not qualify MySQL behavior because none of the eight probes ran. No local database or Docker command was used; the run used only the configured ephemeral GitHub Actions MySQL service. No application, Plugin Runtime, or migration path was executed.

## Verification and final state

- Commit and push verified; remote branch points to the commit above.
- All three jobs completed and failed at the same preflight gate; all three artifact uploads succeeded.
- All evidence JSON and Markdown reports were extracted and compared.
- No second workflow run was dispatched.
- The six approved publication paths are clean, no paths are staged, and unrelated worktree changes remain present and untouched.

**Final P-07 verdict: BLOCKED**
