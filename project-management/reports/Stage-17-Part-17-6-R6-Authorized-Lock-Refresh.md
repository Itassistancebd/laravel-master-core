# Part 17.6-R6 — Authorized Composer Lock Refresh

**Date:** 2026-11-28  
**Verdict:** **BLOCKED — preflight failed; Composer update was not run.**  
**Vendor synchronization:** Separately unauthorized and not performed.

## Scope and decision

The owner-authorized targeted lock refresh remains in scope. This run tested the environment of the actual PowerShell process that would have invoked Composer (PID 23640, `powershell.exe`, repository root). Because the preflight did not pass, execution stopped before the one-time update command. No retry was made.

## Preflight results from the Composer execution process

| Check | Result | Evidence |
|---|---|---|
| Proxy environment | **FAIL** | `HTTP_PROXY`, `HTTPS_PROXY`, `ALL_PROXY`, `GIT_HTTP_PROXY`, and `GIT_HTTPS_PROXY` all equal `http://127.0.0.1:9` in process PID 23640. No values were changed. |
| Packagist HTTPS | **FAIL** | `Invoke-WebRequest https://repo.packagist.org/packages.json` in the same process failed with “The underlying connection was closed: An unexpected error occurred on a receive.” No HTTP 200 was received. No alternate route was tested. |
| PHP requirement | **FAIL** | `Get-Command php` resolves `C:\newserver\xampp1\php\php.exe`; it reports PHP 8.3.35, below the required 8.4.1. |
| Composer availability | **PASS, runtime unsuitable** | `C:\ProgramData\ComposerSetup\bin\composer.bat` resolves and reports Composer 2.10.3, but that invocation reports PHP 8.3.35. The previously verified PHP 8.4.27 binary was not substituted because preflight failed and no alternate Composer context was attempted. |
| Existing recovery backup | **PASS** | Existing manifest has 130 entries; all 130/130 originals and backup copies match the recorded sizes and SHA-256. 0 discrepancies. Manifest SHA-256: `EBF70F503FC9FC5146A482432D90A82C284A9C82F43F219FC66D75A5573F7451`. The backup and manifest were not modified. |

All required gates must pass; the proxy, connectivity, and PHP gates failed. The exact authorized update command was therefore **not invoked**.

## Git and Composer baseline

Captured before any Composer update:

- Full `git status --short --untracked-files=all`: **438 entries**, 0 staged paths. Snapshot: [R6 pre-execution Git status](Stage-17-Part-17-6-R6-Pre-Execution-Git-Status.txt), SHA-256 `7AB27FBA73AF86D8898AE6FC773F221AF28B305B03C30E50C09BA2634E1091EF`.
- `composer.json` SHA-256: `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB`.
- `composer.lock` SHA-256: `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD`.
- The existing Git diff already contains inherited changes to both Composer files, including the Runtime root path requirement/repository and Runtime lock entry. This is the pre-execution diff; it is not attributed to R6. No R6 lock diff exists because the update was not run.

Because the update was not run, this run made no `composer.json` or `composer.lock` change, no Vendor change, and no generated autoloader change. No install, general update, reinstall, database access, migration, proxy modification, stage, commit, push, cleanup, deletion, or deployment occurred. Workspace changes were preserved.

## Result and next step

**BLOCKED.** No Composer update failure is claimed; Composer's update command was never run. A future attempt can use the existing authorization only after the actual Composer execution process has an approved proxy-free/working HTTPS route and invokes PHP >= 8.4.1. Any Composer update failure must not be retried automatically. Vendor synchronization remains separately unauthorized.

## R6 rerun addendum — 2026-11-28

The owner reported that a separate VS Code Integrated PowerShell session had no HTTP/HTTPS proxy variables and received HTTP 200 from Packagist. This rerun independently inspected the PowerShell execution context available here; no proxy setting was changed.

| Check | Result | Evidence |
|---|---|---|
| Actual execution-context proxy environment | **FAIL** | In the PowerShell process prepared for the Composer checks (PID 7276), `HTTP_PROXY`, `HTTPS_PROXY`, `ALL_PROXY`, `GIT_HTTP_PROXY`, and `GIT_HTTPS_PROXY` were all `http://127.0.0.1:9`. |
| Packagist HTTPS | **FAIL** | A request from this same managed PowerShell execution context (PID 9028) to `https://repo.packagist.org/packages.json` failed: “The underlying connection was closed: An unexpected error occurred on a receive.” No HTTP status was received. |
| PHP requirement | **PASS** | Explicit `C:\newserver\xampp2\php\php.exe` reported PHP **8.4.27**. |
| Composer availability | **PASS** | `C:\ProgramData\ComposerSetup\bin\composer.phar --version`, invoked by that PHP binary, reported Composer **2.10.3** and exit code 0. |
| Existing recovery backup | **PASS** | Existing manifest still has **130** entries; all **130/130** backup copies and all 130 originals match recorded sizes and SHA-256 (**0 discrepancies**). Manifest SHA-256 remains `EBF70F503FC9FC5146A482432D90A82C284A9C82F43F219FC66D75A5573F7451`. No backup or manifest was changed. |
| Git and Composer baseline | **CAPTURED** | Before this addendum, Git status contained **440 entries**, with **0 staged paths**; snapshot SHA-256 `039B70A4ABF99B2635B7342DA6E543A56CABA6CFEDDE6224BC435305D494FA50` in [rerun preflight status](Stage-17-Part-17-6-R6-Rerun-Preflight-Git-Status.txt). Current `composer.json` SHA-256 is `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB`; `composer.lock` SHA-256 is `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD`. These equal the pre-existing verified recovery baseline. |

The required proxy and Packagist gates failed. Therefore the one-time authorized update was **not invoked** and was not retried. No Composer lock diff was created or reviewed because no update ran. `composer.json` and `composer.lock` remain at the hashes above; no Vendor synchronization or autoloader generation occurred. The preflight checks made no Vendor or autoloader writes. Vendor synchronization remains separately unauthorized.
