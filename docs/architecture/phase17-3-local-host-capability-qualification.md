# Part 17.3 — local host capability qualification

**Date/scope:** 2026-12-02, read-only Windows/XAMPP2 source and environment inspection. This is **local development evidence**, not publication acceptance, Oracle MySQL qualification, cPanel qualification or implementation authorization. P-04 remains NO-GO; plugin activation and execution remain disabled.

## Executive findings

The project is on local `C:` NTFS, and XAMPP2 supplies Apache 2.4.65, PHP CLI 8.4.27 and a MariaDB 10.11.16 server binary. The configured Apache PHP module file reports 8.4.27, but live web PHP was not queried. Existing source verifies a signed release and an external active pointer before HTTP/CLI autoload and provides a consistent Runtime database snapshot and lifecycle DB fencing. It does **not** publish a pointer, enforce a host-wide publisher lock at the filesystem effect, bind the pointer to generation, or revalidate long-lived worker state for an accepted plugin loader. No atomic replacement, crash durability or stale-publisher guarantee was tested. Therefore **no local publication protocol is qualified**.

## Exact environment facts and limits

| Item | Read-only evidence | Classification |
| --- | --- | --- |
| Windows | `[Environment]::OSVersion` reports NT 10.0.26200; registry `HKLM:\SOFTWARE\Microsoft\Windows NT\CurrentVersion` reports build 26200, display 25H2, UBR 9711 and a legacy `ProductName=Windows 10 Pro`. | **PARTIALLY VERIFIED:** build/version observed; registry product label conflicts with the task's Windows 11 label, so edition/marketing name is not asserted. CIM OS query was access denied. |
| Project volume | Workspace is `C:\newserver\xampp2\htdocs\Laravel Master Core`; `.NET DriveInfo('C').DriveFormat` returns `NTFS`. `Get-Volume` and `fsutil fsinfo volumeinfo C:` were access denied. | **VERIFIED** local path and reported filesystem type; actual production pointer target/filesystem not selected. |
| Same filesystem | A candidate under `C:` and a pointer under `C:` could be placed on this NTFS volume. Current pointer path comes from `MASTER_CORE_RELEASE_ACTIVE_POINTER_PATH`, not an inspected active target. | **PARTIALLY VERIFIED:** placement capability by volume, not actual source/destination or replacement semantics. |
| Apache/PHP | XAMPP2 `httpd.exe -v`: Apache 2.4.65 Win64. `apache/conf/httpd.conf` listens on 80 and includes `httpd-mpm.conf`/`httpd-xampp.conf`; the latter loads `php8apache2_4.dll`, whose file metadata says PHP 8.4.27. WinNT MPM configuration declares 150 threads and zero max connections per child. Apache processes were listed. | **PARTIALLY VERIFIED:** configured module/process presence; live web SAPI/version and effective MPM/runtime state were not queried. No service restart. |
| PHP CLI and extensions | Explicit `C:\newserver\xampp2\php\php.exe -v/-m/--ini` reports PHP 8.4.27 ZTS x64 and `C:\newserver\xampp2\php\php.ini`; modules include `openssl`, `mysqli`, `mysqlnd`, `PDO`, `pdo_mysql`, `pdo_sqlite`, `fileinfo`, `intl`, `mbstring`, `curl`. `flock()` exists; Zend OPcache is not loaded in this CLI. Bare `php` on PATH resolves to XAMPP1 PHP 8.3.35. | **VERIFIED** for those two CLI binaries; web extension and OPcache state remain unverified. Explicit XAMPP2 path is required for any later approved PHP check. |
| MariaDB | `C:\newserver\xampp2\mysql\bin\mysqld.exe --version` reports 10.11.16-MariaDB Win64; `mysqld` process is listed. `mysql/bin/my.ini` configures port 3306, InnoDB files, `innodb_flush_log_at_trx_commit=1`, and lock wait timeout 50. | **PARTIALLY VERIFIED:** binary/config/process only. No server query, live version/isolation/engine/commit proof or credential inspection. This is not Oracle MySQL evidence. |
| Runtime DB config | `config/database.php` defines explicit `plugin_runtime` MySQL connection using DB environment variables, strict mode and `utf8mb4`; no values or secrets were read. `DatabaseActivationSnapshotRepository::snapshot()` requests MySQL REPEATABLE READ and consistent transactional reads; `PersistentRuntimeLeaseManager` uses explicit `plugin_runtime` and server time. | **VERIFIED source contract**, **NOT VERIFIED** live connection, isolation, locks or transaction behavior. No SQL was run. |

## Filesystem publication capability

NTFS and the Win64 runtime provide a plausible local target for a same-volume pointer switch, but neither `bootstrap/release_integrity.php` nor another inspected source implements pointer replacement. `validateActiveReleasePointer()` only reads canonical `release_id`, `release_root`, `schema_version` and compares the selected root/ID to the process. An existing destination can behave differently from a new destination under rename APIs and open-handle share modes. Windows antivirus, Apache and other processes may hold handles or deny replacement; no handle/AV test or ACL audit was performed. No application pointer was touched.

**NOT VERIFIED:** atomic replacement of an existing pointer; atomicity across different volumes; file data flush, containing-directory durability or power-loss outcome; rename/replacement behavior with open readers/writers; ACL and reparse protections; whether the eventual pointer and candidate roots share a filesystem. A successful future rename would prove only that invocation's result, not crash durability or stale-writer exclusion. Target-host API, filesystem and permissions evidence is mandatory.

## Publisher serialization and fencing

Windows named mutexes are a possible host serialization primitive, but no publisher uses one, no actual name/ACL/namespace/abandoned-owner policy exists, and no mutex was created. PHP CLI has `flock()` available, but availability does not prove lock scope across every publisher, crash handling, lock-file custody or that the pointer write occurs while an authoritative lock is held. A DB transaction could serialize DB selection rows, but cannot itself fence a later filesystem write.

`PersistentRuntimeLeaseManager::acquire()/renew()/assertHeldOn()` uses a monotonic token and locked Runtime rows for operation-bound lifecycle writes. `DatabaseRuntimeLifecycleWriter::execute()` rechecks it in its transaction. Neither method writes the external pointer. A publisher can pass a DB check, pause, lose ownership, then resume and replace a writable pointer. An actual pointer-write-boundary compare-and-swap under host-enforced serialization (or another independently proven effect fence) is still required. The pointer's current schema has no predecessor/fence/operation identity. No concurrent publication or lock experiment was run.

## Generation and process consistency

`DatabaseRuntimeLifecycleWriter::execute()` accepts Activate/Deactivate and increments the Runtime singleton generation once only when `from !== to`; a no-op retains it. `DatabaseActivationSnapshotRepository` reads the singleton, release row and activations in one explicit `plugin_runtime` transaction, requesting MySQL REPEATABLE READ. The signed release/pointer check is a separate filesystem observation. **There is no atomic relationship between a DB commit and pointer replacement.** A changed generation makes the prior exact-generation signed Cache Pair stale under Owner Register §21.2 and `RuntimeCacheConsistencyVerifier`; the existing verifier does not generate or publish a new release.

Apache is configured for WinNT threaded MPM and PHP Apache module; CLI starts a separate process for each invocation. A running Apache request, queue worker, scheduler or CLI command may retain an already booted release/cache view. `config/queue.php` defaults to the database queue, while P-06 policy requires worker drain/restart/health where used. Historical lifecycle documentation describes Laravel `queue:restart`, but no accepted Part 17.3 process freshness barrier or supervisor proof exists. XAMPP2 CLI OPcache is not loaded; web OPcache was not observed. `public/index.php` and `artisan` verify at new entrypoints, while metadata bootstrap remains read-only and `PluginRuntimeBootstrapResult` always reports `cache_ready=false` and `execution_enabled=false`. Revalidation immediately before protected plugin effects has not been accepted.

## Ten-scenario failure and recovery matrix

“Verified” below means the narrow local fact stated, not a publication guarantee. All unverified cache states remain NOT_READY with execution disabled.

| # | Scenario | Status | Available evidence and missing host-level proof |
| --- | --- | --- | --- |
| 1 | Two publishers compete for one predecessor | **NOT VERIFIED** | No publisher, shared lock or pointer CAS. Need two-process same-predecessor race proving one winner and no later overwrite. |
| 2 | Stale publisher resumes after newer success | **NOT VERIFIED** | Runtime lease does not guard pointer write. Need pause/resume after lost fence proving rejection at actual write boundary. |
| 3 | Crash before pointer replacement | **NOT VERIFIED** | Reader can check selected pointer, but no publisher. Need interrupted preparation and authoritative pointer/operation reconciliation. |
| 4 | Crash during pointer replacement | **NOT VERIFIED** | NTFS type known; replacement/flush behavior untested. Need process and power-failure-aware target-filesystem evidence, rejecting torn/ambiguous pointer. |
| 5 | Crash after replacement before acknowledgement | **NOT VERIFIED** | No acknowledgement/operation record. Need durable pointer, DB generation, signed pair and operation/fence reconciliation; timeout is not success. |
| 6 | DB generation changes during publication | **PARTIALLY VERIFIED** | Source increments on changed Activate/Deactivate and cache verifier rejects generation mismatch. Need concurrent publication/lifecycle test and effect-boundary recheck. |
| 7 | Pointer and DB generation disagree | **PARTIALLY VERIFIED** | Separate pointer and consistent DB readers exist; no combined trusted provider. Need both mismatch orders and fail-closed fresh-process proof. |
| 8 | Cache Pair incomplete or invalid | **PARTIALLY VERIFIED** | Signed inventory hashes listed files and rejects unsupported artifacts, but config/route cache may be absent independently; cache verifier evaluates supplied digests. Need all-or-nothing rule and actual-byte negative tests. |
| 9 | Stale HTTP process | **NOT VERIFIED** | Apache module/process configuration observed; no accepted in-flight/OPcache interlock. Need request/process identity and old/new release tests under actual Apache. |
| 10 | Stale CLI or queue worker | **PARTIALLY VERIFIED** | Fresh CLI entrypoint invokes release verifier; long-running worker restart/revalidation unproven. Need worker drain/restart/scheduler and retained-state tests. |

## Next decision and separate cPanel qualification

**Recommended next technical decision:** keep publication protocol selection **OPEN**. For the local feasibility path, specify a candidate single-Operator, same-volume, effect-boundary pointer CAS/serialization protocol and a separate authoritative release/generation reconciliation contract, then seek approval for isolated non-live fixtures and named-host tests. Do not approve A1 from filesystem type, `flock()` availability or existing DB lease alone. Option B remains deferred; no new generation mechanism is proposed.

The cPanel-compatible first-release profile needs its **own** evidence: actual filesystem and rename/durability semantics; deploy/runtime identities and protected pointer/Trust Set permissions; available locking/CAS APIs; supported PHP CLI/web and required extensions; actual supported MySQL connectivity/isolation; worker/Cron/Scheduler supervision; OPcache and process freshness; and crash/recovery tests. Windows/XAMPP2/MariaDB results cannot establish cPanel or Oracle MySQL qualification. P-06 Runtime Acceptance and P-04 security acceptance remain separate and pending.

## Authorization boundary

This report uses binary/version, configuration, process and source reads only. OS CIM/volume APIs denied access; no server, database or HTTP query was used. No application source/test/Composer/Vendor/configuration, XAMPP or Windows setting, migration/schema/data, Trust Set/key, release/cache/pointer, service/process, plugin state or Git history was modified. No locks, concurrent publication experiments, service restarts, signing, cache generation, deployment, activation or plugin execution occurred. **No publication protocol is qualified; P-04 remains NO-GO and plugin execution remains disabled.**
