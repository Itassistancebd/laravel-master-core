# Stage 17 — Implementation Batch 2C: Composer and Queue Security

**Date:** 2026-11-26  
**Repository:** Laravel Master Core  
**Branch / HEAD inspected:** `main` / `94f69b834885ad5d2bba2a85b1ca8cf5900372fa`  
**Verdict:** **BLOCKED — P-04 remains NO-GO**

## 1. Summary

The requested source and runtime trace confirms both critical blockers from Batch 2B. Composer executes files declared in a package's `autoload.files` while `vendor/autoload.php` is included, before Laravel's `bootstrap/app.php` can run `PluginProviderMetadataGuard`. Laravel 12.71.0's `CallQueuedHandler` uses unrestricted `unserialize()` on the serialized command before middleware and handler dispatch. A queue event or middleware check after this point cannot prevent deserialization hooks.

The main app resolves the guard from a generated vendor mirror whose bytes differ from the workspace package source. Existing guard tests load the workspace source directly, so they do not establish which implementation the production Composer autoloader uses.

No safe in-scope patch can close these boundaries while preserving ordinary Composer dependencies and Laravel queue behavior. The safe directions require an owner-approved dependency isolation/build boundary and a Core-owned queue payload/worker architecture (or a separately isolated process). The consolidated owner register does not authorize those broader runtime changes. Plugin execution remains disabled. This batch therefore stops before implementation and integration-test additions that would imply an accepted design.

## 2. Evidence inspected

- Batch 2, 2A, and 2B security reports and `docs/architecture/phase17-consolidated-owner-decision-register.md` were read.
- Composer: 2.10.3.
- Installed Laravel: 12.71.0.
- Installed Composer metadata currently has no `master-core-plugin` package. This is a snapshot, not an enforcement mechanism.
- Runtime queue configuration defaults to `database`; `sync`, `beanstalkd`, `sqs`, `redis`, `deferred`, `background`, and `failover` are also configured.
- Repository queue source contains no Core `ShouldQueue` jobs or plugin queue dispatcher. Laravel's generic worker remains available.

## 3. Composer execution order and exposure

The actual `vendor/composer/autoload_real.php` loads Composer's platform check and static autoload map, registers the PSR-4/classmap loader, then iterates every generated `autoload_files.php` entry and requires each file before returning the loader. `artisan` and `public/index.php` require `vendor/autoload.php` before requiring the Laravel app bootstrap. `bootstrap/app.php` invokes `PluginProviderMetadataGuard` only after `Application::configure(...)->create()`.

Consequences:

| Mechanism | Executes before Laravel guard? | Finding |
|---|---:|---|
| Composer `autoload.files` | Yes | Every generated entry is `require`d by `vendor/autoload.php`; a plugin package file could execute at this point if allowed into the Composer graph. |
| PSR-4 metadata | No, by itself | Registers namespace-to-path lookup. Package PHP executes only when a matching class is requested; a pre-bootstrap class request could trigger it. |
| Classmap metadata | No, by itself | Registers class-to-file lookup. File executes only when the mapped class is requested. |
| Composer installer plugins/scripts | Install/update time | `allow-plugins` and Composer scripts are a separate supply-chain/install execution surface, not Laravel request bootstrap. This root manifest allows two Composer plugins and has lifecycle scripts. |
| Laravel provider discovery | Later | Laravel reads package manifest/provider metadata after application bootstrap; the existing guard acts here, too late for Composer autoload files and earlier explicit autoload requests. |
| Application-controlled instantiation | Later / on demand | A resolved class can execute constructors or other behavior when Core code instantiates it; metadata filtering alone is not a universal execution interlock. |

Current generated `autoload_files.php` contains normal Core dependencies (for example Symfony polyfills and Laravel helpers); no plugin package is presently installed. Presence of current safe entries does not constrain a future Composer graph. Manually editing generated files would be overwritten by Composer and is not a maintainable control.

**Architecture assessment:** the host application's Composer graph must not include untrusted plugin packages. A separate plugin package store/catalog that is not part of host Composer autoload is the smallest viable direction for catalog-only packages. If future executable plugins are required, they need a separately reviewed, isolated execution process and protocol. A reviewed allowlist would also require immutable package/version/hash evidence and a trusted update process; a plain adjacent hash is not publisher authentication. No such accepted package trust/build process exists in the inspected owner decisions. Plugin packages must remain outside the executable dependency graph until this is decided and built.

## 4. Queue execution order and deserialization limit

In Laravel 12.71.0, the worker processes a queue job by raising its pre-job event and then calling `fire()`. The Laravel queue job handler decodes the JSON payload when read. For a queued command, `CallQueuedHandler::call()` calls `getCommand()` before `dispatchThroughMiddleware()`. `getCommand()` directly calls `unserialize($data['command'])` when the command begins with `O:`; encrypted payloads are decrypted and then unrestrictedly unserialized. `__unserialize`, `__wakeup`, autoloading, and nested object reconstruction can therefore happen before queue middleware or handler invocation. Laravel's `failed()` path also calls `getCommand()`.

The queue payload identifies an application job in the serialized command, rather than providing a Core-authenticated, non-executable identity envelope that can authorize the class before reconstruction. Calling `unserialize()` with unrestricted classes to inspect the class would already trigger the unsafe behavior. The current payload format and generic Laravel worker therefore do not provide the required pre-deserialization Core ownership gate. A `JobProcessing` event is also not a sufficient security boundary: it is a generic hook and is not the authorization gate immediately controlling later object reconstruction.

**Architecture assessment:** plugin-controlled jobs remain disabled. A safe future design needs a Core-owned payload format with a strict, authenticated/authorized scalar envelope validated before payload reconstruction, plus a worker path that guarantees the gate runs before any untrusted class autoload or object hook. Existing Core Laravel serialized jobs need a compatibility and transition plan. An isolated process may be required if executable plugin jobs are ever approved. No queue payload compatibility change or custom worker was implemented in this batch.

## 5. Provider guard source-of-truth finding

The workspace package source is `packages/core/plugin-runtime/src/Bootstrap/PluginProviderMetadataGuard.php`. The application Composer PSR-4 map resolves `MasterCore\\PluginRuntime\\` to `vendor/itassistance-bd/laravel-master-core-plugin-runtime/src`. SHA-256 values observed during inspection:

- Workspace package source: `E244FA872F7EE0B67D6F6C5AFC53AF9401D072ADFBCC1427B95B7EB7BEE0BA8F`
- Generated vendor mirror: `77A73EB3AF8F97DB995EB47FA7CE2376B24229BA4E7DB66C78C0896BABBE244E`

The files differ. The repo root uses a path repository with `symlink: false`, so Composer copies package files into vendor. A controlled Composer install/update can replace that mirror from the workspace package. The current provider tests explicitly add the workspace source to the autoloader; they do not execute the production vendor-mapped guard. No main-app integration test currently proves the authoritative implementation is loaded by the actual bootstrap. The package workspace should be treated as maintained source and vendor as generated output, but that is not enough to claim the deployed app currently uses the same bytes.

Resolving this safely requires a controlled dependency refresh and a test that starts the main app through its real `vendor/autoload.php` mapping and observes the guard implementation. That refresh would mutate the pre-existing vendor installation and lock/install state, so it was not performed within this blocked batch. No generated vendor PHP was hand-patched.

## 6. Tests and results

No new tests were added and no tests were run in this batch. The requested Composer matrix (normal Core autoload, autoload files, PSR-4/classmap fixtures, forbidden provider metadata, stale manifests, regeneration/install behavior, and production bootstrap source) and queue matrix (Core, unknown/plugin jobs, malformed/nested/hook payloads, authorization failures, Runtime DB failure, and unrelated job continuity) remain unverified. These need an approved architecture and isolated fixtures before they can be integration tests of the selected production boundary.

Existing tests described in Batch 2B are prior evidence only. They do not cover Composer pre-Laravel file execution or the actual production autoloaded guard, nor do they exercise queue deserialization ordering. No P-04 route, Plugin Runtime, Audit Logs, Settings, queue, or bootstrap regression suites were rerun here. No passing result is claimed for this batch.

## 7. Untested scenarios and limitations

- Composer-generated behavior on a clean install or regeneration containing plugin package metadata.
- Any Composer plugin installer/script from an untrusted source.
- Runtime provider guard behavior after synchronizing the current generated vendor mirror.
- Runtime effect of PSR-4/classmap entries on pre-bootstrap class requests.
- Queue execution against each configured driver, including malformed, encrypted, nested-object, and hook-bearing payloads.
- Compatibility strategy for existing Core serialized queue messages.
- Behavior on Linux and production hosts.

## 8. Exact files changed

Created only:

- `project-management/reports/Stage-17-Implementation-Batch-2C-Composer-and-Queue-Security.md` — this evidence report.

No source, test, Composer, lock, vendor, Runtime table, or migration file was changed by this batch. At task start the worktree had 152 status entries (tracked modifications and untracked files) and was on `main`; these were pre-existing and preserved. No files were staged or committed. No XAMPP MariaDB, standalone MySQL, workflow, deployment, or network service was accessed.

## 9. Plugin execution and remaining blockers

Plugin execution remains disabled. No plugin autoload path was tested by executing plugin code, and no plugin provider, class, queue handler, callback, route, or lifecycle operation was enabled.

P-04 remains **NO-GO**. The existing route-cache bypass does not close Composer pre-bootstrap execution or Laravel queue deserialization. The provider guard/vendor drift is unresolved. No production readiness or complete queue security claim is made.

## 10. Owner decision required and recommended next batch

Before implementation, the owner must decide and authorize:

1. Whether plugin packages must be kept wholly outside the host Composer dependency/autoload graph, and what catalog-only package installation and upgrade process is allowed.
2. Whether future executable plugins require a separate process boundary and what trust, package provenance, and protocol rules govern it.
3. Whether Core queue messages may transition from Laravel serialized commands to a Core-controlled scalar envelope and worker gate, with an explicit compatibility/drain plan for existing messages.
4. The permitted Composer synchronization/install procedure for the main app and the testable rule for workspace package source versus generated vendor copies.

After those decisions, implement only the approved boundary, first add isolated execution-order integration fixtures, then run the specified P-04 and Core regression suites with temporary PHPUnit/cache paths. Keep plugin execution disabled until those results and owner acceptance close P-04. P-05 and P-06 remain pending; this batch does not alter them.
