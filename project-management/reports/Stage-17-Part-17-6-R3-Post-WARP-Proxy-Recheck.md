# Part 17.6-R3 — Post-WARP Proxy Recheck

**Date:** 2026-11-28  
**Verdict:** **BLOCKED — THE LOOPBACK PROXY VALUE PERSISTS IN BOTH CURRENT AND FRESH PROCESS ENVIRONMENTS.**

## 1. Summary

After the owner reported turning Cloudflare WARP off, a new read-only inspection found that the current PowerShell execution process and a newly launched `-NoProfile` PowerShell child both still receive `HTTP_PROXY`, `HTTPS_PROXY`, and `ALL_PROXY` (upper- and lowercase) as `http://127.0.0.1:9`. User and machine environment scopes remain unset. The process environment therefore did not change to reflect the owner's WARP UI action, and a fresh child inherits the same values.

The Cloudflare WARP GUI process is no longer listed, but `warp-svc` and the `CloudflareWARP` Windows service remain running. Thus the GUI may be closed/disconnected, but the background WARP service is not stopped and the complete WARP state cannot be called OFF from these observations. There is no evidence that WARP set the proxy environment value.

Windows proxy settings remain direct/no-proxy, and no TCP listener is present on local port 9. Composer's launcher inherits the process environment, so Composer would still receive the old proxy endpoint. This phase did not test Packagist or any network route; Composer usability remains unverified, with the local proxy listener absent.

## 2. Current process, fresh child, and persistent scopes

Values below redact `NO_PROXY` contents and credentials. No credentials were embedded in the inspected HTTP/HTTPS/ALL proxy values.

| Variable | Current PowerShell process | Fresh PowerShell child | User scope | Machine scope | `127.0.0.1:9` |
|---|---|---|---|---|---|
| `HTTP_PROXY` | `http://127.0.0.1:9` | `http://127.0.0.1:9` | Unset | Unset | Present in both processes |
| `HTTPS_PROXY` | `http://127.0.0.1:9` | `http://127.0.0.1:9` | Unset | Unset | Present in both processes |
| `ALL_PROXY` | `http://127.0.0.1:9` | `http://127.0.0.1:9` | Unset | Unset | Present in both processes |
| `NO_PROXY` | Set; value redacted | Set; value redacted | Unset | Unset | Absent in both processes |
| `http_proxy` | `http://127.0.0.1:9` | `http://127.0.0.1:9` | Unset | Unset | Present in both processes |
| `https_proxy` | `http://127.0.0.1:9` | `http://127.0.0.1:9` | Unset | Unset | Present in both processes |
| `all_proxy` | `http://127.0.0.1:9` | `http://127.0.0.1:9` | Unset | Unset | Present in both processes |
| `no_proxy` | Set; value redacted | Set; value redacted | Unset | Unset | Absent in both processes |

The fresh child was launched with Windows PowerShell `-NoProfile -NonInteractive` and inherited the current process environment. It exited 0 and reported all eight variables. This verifies the value is not limited to one already-running PowerShell instance. It does not identify the parent component that supplied the inherited values.

## 3. WARP status and comparison with R2

| Check | R2 finding | R3 finding |
|---|---|---|
| `Cloudflare WARP.exe` GUI process | Running | Not found in accessible process list |
| `warp-svc` process | Running | Still running (PID 5252; executable path unavailable) |
| `CloudflareWARP` service | Running, Automatic | Still Running, Automatic |
| Other WARP services | Updater and JIT stopped | Updater and JIT remain stopped |
| Process proxy variables | `127.0.0.1:9` present | Same values persist in current and fresh child processes |
| User/machine proxy variables | Unset | Remain unset |
| Port 9 listener | None found | None found |

The owner's action removed the GUI process from the current process list but did not remove or change the environment proxy values. As the WARP service remains running, this inspection cannot establish that WARP was fully shut down. No evidence connects the remaining `warp-svc` process to the proxy environment values.

## 4. Composer and Windows proxy settings

- Composer executable remains `C:\ProgramData\ComposerSetup\bin\composer.bat`; its launcher invokes PATH `php` and inherits the calling process environment.
- `COMPOSER_HOME` and `COMPOSER_CACHE_DIR` remain unset. The default `%APPDATA%\Composer\config.json` is absent. Root `composer.json` contains no `http-proxy`, `https-proxy`, or `cache-dir` override.
- Root Composer config has 13 local path repositories (`symlink:false`) and no explicit Packagist override. The default Packagist repository remains configured by Composer behavior.
- Composer therefore still receives the process-level `127.0.0.1:9` proxy environment. No Composer command or request was made in R3.
- `netsh winhttp show proxy` continues to report `Direct access (no proxy server)`.
- Current-user Internet Settings continue to show `ProxyEnable=0` with no proxy server, bypass list, or PAC URL. No machine Internet Settings proxy values were found.
- `netstat -ano -p tcp` found no local TCP listener on port 9. No alternate network route was tested.

Because the process still directs Composer to an endpoint with no local TCP listener, no evidence establishes a usable Composer route. Packagist connectivity remains unverified and was intentionally not tested.

## 5. Project and recovery integrity

The existing Part 17.6 pre-execution baseline was rechecked: **11,192 rows, 0 changed, 0 missing**, including the complete 11,044-file Vendor tree. The existing recovery backup was rechecked: **130/130** files matched both originals and recorded sizes/SHA-256 hashes.

| Item | Result |
|---|---|
| Root `composer.json` SHA-256 | `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB` |
| Root `composer.lock` SHA-256 | `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD` |
| Provider Guard source / installed | Equal at `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982` |
| Runtime route source / installed | `931A324F1B240A5B89A2F110D02C64F70EF9605BEC61567A2A05AE7019EAA17F` / `950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039`; pre-existing difference, each unchanged from baseline |
| Git status before report creation | 726 entries in `--ignored=traditional` mode; 0 staged paths |

No source, Composer, Vendor, cache, environment, registry, Windows proxy, service, or route configuration was changed. This report is the only project file created for R3. The authoritative progress register was not modified, as requested.

## 6. Assessment and next action

The R3 findings correspond to cases **B** and **C**: the old proxy remains in the current execution process and is inherited by a fresh PowerShell child. User and machine scopes do not contain it. No other inspected source explains the process values, so case **D**'s origin remains unknown. The WARP GUI is absent but its service remains running; therefore the owner turning off the UI did not clear the process proxy and does not prove the background WARP service is stopped.

Recommended next step: ask the owner or execution-environment administrator to identify and correct the process-level environment injection and confirm the intended proxy endpoint. Do not alter variables, stop services, or bypass the proxy. A later Composer lock refresh still requires explicit authorization and a verified route; this phase did not grant that authorization.

**No proxy setting was changed. No network route was tested. No Composer command was executed. No Vendor file was synchronized. No autoloader was regenerated. No database was accessed.**
