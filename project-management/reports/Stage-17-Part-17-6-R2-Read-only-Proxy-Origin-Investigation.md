# Part 17.6-R2 — Read-only Proxy Origin Investigation

**Date:** 2026-11-28  
**Verdict:** **PARTIAL — PROCESS-LEVEL PROXY VERIFIED; INJECTING COMPONENT UNKNOWN.**

## 1. Executive finding

The effective Composer proxy value `http://127.0.0.1:9` is directly present in the current process environment, in both upper- and lowercase proxy variables. The corresponding user and machine environment variables are absent. Composer's batch launcher inherits process environment and invokes `php`; the prior Composer output confirmed requests were attempted through `127.0.0.1:9`.

No proxy is configured in the inspected project Composer settings, user/global Composer configuration, Git configuration, Windows WinHTTP settings, Windows Internet Settings, PowerShell profiles, CMD AutoRun settings, project `.env` files, project scripts, or inspected VS Code settings. A local TCP listener on port 9 was not found. Cloudflare WARP and its service are running, but no evidence links them to the process proxy variable or port 9. The parent process/environment could not be identified in this inspection, so the component that introduced the process-scope value remains unknown.

**Recommended option: C — request more information about the process-level proxy origin.** Do not restore, disable, or bypass any network setting on this evidence.

## 2. Environment variables by scope

Values are redacted where not necessary. Proxy values include no embedded credentials. Process/user/machine scope was queried independently using the Windows environment APIs.

| Variable | Process scope | User scope | Machine scope | Difference / marker result |
|---|---|---|---|---|
| `HTTP_PROXY` | Set to `http://127.0.0.1:9` | Unset | Unset | Process differs; marker present |
| `HTTPS_PROXY` | Set to `http://127.0.0.1:9` | Unset | Unset | Process differs; marker present |
| `ALL_PROXY` | Set to `http://127.0.0.1:9` | Unset | Unset | Process differs; marker present |
| `NO_PROXY` | Set; value withheld | Unset | Unset | Process differs; marker absent |
| `http_proxy` | Set to `http://127.0.0.1:9` | Unset | Unset | Process differs; marker present |
| `https_proxy` | Set to `http://127.0.0.1:9` | Unset | Unset | Process differs; marker present |
| `all_proxy` | Set to `http://127.0.0.1:9` | Unset | Unset | Process differs; marker present |
| `no_proxy` | Set; value withheld | Unset | Unset | Process differs; marker absent |

The current process received the values, but this cannot establish whether the parent shell or a higher-level execution supervisor set them. Since user/machine scope, profiles, and AutoRun do not define them, inheritance from an outer process/tool environment is plausible but unverified. The parent process query failed with a Windows Management `ManagementException`; no parent identity or environment was obtained.

## 3. Composer configuration and effective source

| Source | Finding |
|---|---|
| Composer command resolution | `C:\ProgramData\ComposerSetup\bin\composer.bat` and `C:\ProgramData\ComposerSetup\bin\composer` |
| Batch launcher | Read-only inspection shows it invokes `php "%~dp0composer.phar" %*`; it inherits the caller's environment |
| `COMPOSER_HOME` | Process environment unset; default `%APPDATA%\Composer` applies |
| Default global `config.json` | `C:\Users\mhamu\AppData\Roaming\Composer\config.json` absent |
| Legacy user Composer `config.json` | `C:\Users\mhamu\.composer\config.json` absent |
| Global Composer proxy keys | None found in inspected configuration files |
| Project Composer proxy/cache keys | `http-proxy`, `https-proxy`, `cache-dir` not set in root `composer.json` |
| Composer cache environment | `COMPOSER_CACHE_DIR` unset; prior Composer attempt reported the default Packagist cache path unavailable or unwritable |
| Root repositories | 13 local path repositories using `symlink:false`; no explicit Packagist override |
| Packagist | Composer's default Packagist repository is not overridden in the root manifest |
| Effective proxy | Process environment is the only discovered configuration source; prior Composer output confirms it attempted Packagist through `127.0.0.1:9` |

No Composer command was run for this investigation. In particular, the optional `composer config --global --list --source` command was avoided to prevent any cache/config side effect.

## 4. Windows proxy configuration

| Windows setting | Read-only result |
|---|---|
| WinHTTP (`netsh winhttp show proxy`) | `Direct access (no proxy server)` |
| Current-user Internet Settings | `ProxyEnable=0`; no `ProxyServer`, `ProxyOverride`, or `AutoConfigURL` value |
| Machine Internet Settings | No proxy server, bypass, or PAC values present |
| Windows-level `127.0.0.1:9` | Not found |

Windows itself is not configured to route through `127.0.0.1:9` in these inspected settings.

## 5. Local listener and network-related processes

- `netstat -ano -p tcp` showed no local TCP listener on port 9. `Get-NetTCPConnection` likewise returned no listener (or was unavailable); the independent `netstat` result confirms no listening row.
- The accessible process list identified `Cloudflare WARP` (PID 4408, executable `C:\Program Files\Cloudflare\Cloudflare WARP\Cloudflare WARP.exe`) and `warp-svc` (PID 5252; executable path unavailable to this query).
- Windows service `CloudflareWARP` (`Cloudflare One Client`) is **Running**, start type **Automatic**. Its updater and JIT service were stopped.
- No process name matching the inspected local proxy/tunnel list was found other than Cloudflare WARP components. There is no evidence that WARP set `127.0.0.1:9` or listens on port 9; its presence alone does not establish that relationship.
- Detailed CIM process inventory was unavailable. No process was started/stopped and no network route was tested.

## 6. Shell, Git, project, and development-tool configuration

| Source inspected | Result |
|---|---|
| Four standard PowerShell profile paths | All absent |
| HKCU/HKLM CMD AutoRun | No AutoRun value setting a proxy; HKCU key absent, HKLM value absent |
| Effective Git `http.proxy` settings | None found with `git config --show-origin --get-regexp` |
| Project `.env` | Present; no proxy variable names found |
| Project `.env.example` | Present; no proxy variable names found |
| Project `.env.testing` | Absent |
| Project `.vscode` settings/tasks/launch files | Absent |
| User VS Code `settings.json` | Present; no targeted proxy or terminal proxy setting found |
| Project `scripts/` | No file matching the targeted proxy variable names or `127.0.0.1:9` |

Only the targeted file locations and proxy-related variable names were inspected. Secret values, proxy credentials, `NO_PROXY` contents, PAC URLs, and unrelated application settings were not exposed.

## 7. Evidence-based source map

| Source | Scope | Value found | Evidence | Confidence |
|---|---|---|---|---|
| Process environment | Current process | Upper/lower HTTP, HTTPS, ALL proxy variables point to `127.0.0.1:9`; NO_PROXY variants set but redacted | Environment API; previous Composer error shows requests routed through loopback proxy | **High** that process environment is effective; origin component unknown |
| User environment | User | No matching variables | Environment API | **High** |
| Machine environment | Machine | No matching variables | Environment API | **High** |
| Composer global config | User Composer home | No config file at default or legacy path; no proxy key found | Read-only file checks; no `COMPOSER_HOME` override | **High** for inspected locations |
| Project Composer config | Project | No proxy/cache override; local path repos; implicit default Packagist | Read root `composer.json` | **High** |
| Windows WinHTTP | System | Direct/no proxy | `netsh winhttp show proxy` | **High** |
| Windows Internet Settings | User/system registry | User proxy disabled; no server/PAC; no machine value | Read-only registry queries | **High** for inspected keys |
| PowerShell/CMD startup | User/machine shell setup | Profiles absent; no proxy AutoRun | Profile file checks and registry reads | **High** for inspected locations |
| Git config | Effective Git config | No HTTP proxy value | Read-only Git config query | **High** |
| VS Code/project config | Project/user settings | No proxy setting in inspected files | Targeted JSON and `.env` inspection | **High** for inspected files |
| Local proxy process | Local host | No listener on TCP 9; WARP is running, but no proven relation | `netstat`, `Get-Process`, `Get-Service` | **High** for no port-9 listener; **low/unknown** for origin |
| Parent execution environment | Parent process | Not identified | CIM parent query failed | **Unknown** |

The best-supported conclusion is that `127.0.0.1:9` enters through the current process environment, probably inherited from an outer shell or tool execution environment. That attribution is **inference**, not a proven root cause. Cloudflare WARP is a possible network-context factor but is not established as the proxy-value source.

## 8. Project integrity verification

The existing Part 17.6 baseline was rechecked: **11,192 rows, 0 changed, 0 missing**, including all **11,044 Vendor files**. Existing recovery backup was rechecked: **130/130** entries match original sizes and hashes.

| Item | Verified value |
|---|---|
| Root `composer.json` | `127278C594F4405A5A0C2380184B83FD350D451C0E886C53B076444823B452EB` |
| Root `composer.lock` | `0630D1460F6DAC213EADEE4C4DE7DAC456B82D4C9039F8F7D766DEC4C26037DD` |
| Provider Guard source / installed | Both `240930B6DDA1C31E1EE9A8855F78903778EE908A088E9363B2309D07D927B982` |
| Runtime routes source / installed | `931A324F1B240A5B89A2F110D02C64F70EF9605BEC61567A2A05AE7019EAA17F` / `950806AF79F1F6E53A0DA7A5E429A3D0163177CF697AE1582DF31DA677A21039` (pre-existing difference; both unchanged from baseline) |
| Git status before this report | 725 entries in `--ignored=traditional` mode; 0 staged paths |

No project configuration, source, Vendor file, Composer cache, or Windows setting was changed by this inspection. This report is the only file created for R2. The authoritative progress register was not modified, as directed.

## 9. Recommended next action

Choose **C — request more information because the proxy origin is unknown**. Ask the owner or execution-environment administrator to identify why the current process receives `HTTP_PROXY`, `HTTPS_PROXY`, and `ALL_PROXY` set to `http://127.0.0.1:9`, and to provide the intended approved proxy route. Do not restore or bypass a proxy based only on the running WARP service. If a direct route is desired, obtain explicit owner approval before testing or using it.

This investigation does not authorize proxy restoration/removal, direct networking, Composer execution, lock refresh, Vendor synchronization, or autoloader generation.

**No proxy configuration was changed. No direct network test was performed. No Composer command was executed. No Vendor file was synchronized. No autoloader was regenerated. No database was accessed.**
