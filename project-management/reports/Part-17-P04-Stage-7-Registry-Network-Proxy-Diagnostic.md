# P-04 Stage 7 — Read-Only Registry Network Proxy Diagnostic

**Date:** 2026-12-02 (Asia/Dhaka)  
**Verdict:** **CONFIRMED LOCAL PROXY-ENDPOINT FAILURE; ORIGIN OF SETTING UNVERIFIED.** This was local configuration inspection only. No external network request was made.

## 1. Scope and prior failure

The preceding authorized Docker Hub metadata GET stopped before an HTTP response. Its recorded `curl` error was failure to connect to a proxy at `127.0.0.1`; the registry index and `linux/amd64` manifest digests remain **NOT VERIFIED**. This task examined only local configuration and listener state. It did not retry that GET.

## 2. Redacted configuration inventory

| Source | Observed state | Credential exposure / limit |
| --- | --- | --- |
| Process environment `HTTP_PROXY`, `HTTPS_PROXY`, `ALL_PROXY` and lowercase equivalents | All six resolve to **scheme `http`, host `127.0.0.1`, port `9`**. Each is a syntactically valid absolute URI. | No URI user-info/authentication component observed. Values were parsed and only scheme/host/port/auth-presence emitted. |
| Process `GIT_HTTP_PROXY`, `GIT_HTTPS_PROXY` | Both resolve to the **same `http://127.0.0.1:9`** endpoint. | No URI user-info/authentication component observed. |
| Process `NO_PROXY` and lowercase equivalent | Present, three entries; **neither** `registry-1.docker.io` nor `hub.docker.com` is exempt under the inspected exact/domain/wildcard patterns. | Bypass-list values were not printed. |
| User/Machine proxy environment variables | No values found for the inspected HTTP/HTTPS/ALL/NO_PROXY names or Git-specific proxy names. | Absence is limited to these names and scopes. |
| Windows user Internet Settings (`HKCU`) | `ProxyEnable=0`, no `ProxyServer` endpoint or PAC URL observed. | No credential values read or printed. |
| Windows machine Internet Settings (`HKLM`) | No effective endpoint or PAC URL observed in the inspected properties. | Property availability is not proof of all machine policy states. |
| WinHTTP (`netsh winhttp show proxy`) | **Direct access**. | Read-only local command; no request sent. |
| Git configuration | No proxy key found across readable system/global/local scopes via `git config --list --show-origin --show-scope` filtered in memory before display. | Raw config values were not printed. Git process environment still supplies the endpoint above. |
| Composer configuration | Project `composer.json` has no proxy config key; inspected user-global Composer config files were absent. No Composer command was run. | Composer auth file contents were not inspected; no credential displayed. Composer may still inherit process environment when executed. |
| Local TCP listener | `Get-NetTCPConnection` found **zero** listeners on local port `9` (including `127.0.0.1:9`) at inspection time. | This is a local socket-table observation, not a network connection attempt. |

**Inspected endpoint:** `http://127.0.0.1:9` is syntactically valid (`http` scheme, loopback IPv4 host, numeric port within the valid range). It is **not currently backed by a local TCP listener**. Port 9's purpose or the setting's origin cannot be established from this evidence; it may be an intentionally nonfunctional proxy or an obsolete/incomplete setup. No proxy username/password was detected in the inspected process URI values, but the absence of URI user-info does not rule out other authentication mechanisms in unrelated configuration.

## 3. Conflicts and causal finding

The uppercase/lowercase HTTP proxy variables and Git-specific process variables **agree** on the same endpoint; there is no conflicting endpoint among them. Windows Internet Settings and WinHTTP show direct/no proxy, but those are **different configuration channels** from the environment used by `curl`, so this difference is not itself proof of a configuration error. The `NO_PROXY` list does not exempt the Docker Hub hosts, so the earlier `curl` request would follow the configured proxy path.

**Confirmed immediate cause:** The process attempted to use `127.0.0.1:9`, and the prior `curl` error says it could not connect to that proxy. The current local socket table shows no port-9 listener. These observations consistently explain why no registry HTTP response arrived. **Suspected upstream cause:** the process proxy variables point to an unavailable or intentionally disabled endpoint. The component or policy that injected those variables is **NOT VERIFIED**; no assertion is made about why it was configured or whether direct network access would work.

## 4. Safe remediation options — separate Owner approval required

1. Have the responsible environment/network owner identify the **intended, permitted** proxy endpoint and whether it should be running. In a separately authorized task, correct the relevant process-level configuration or restore the approved local proxy, then repeat the exact bounded registry metadata GET. Do not expose or embed credentials in evidence.
2. If the current endpoint is intentionally a network-denial control, request an explicit owner-approved **alternative network path or controlled environment** for the same registry, repository, tag, platform and GET/HEAD-only metadata scope. Do not bypass the control in this task.
3. If a proxy requires authentication, obtain separate authorization for safe read-only credential handling under the existing registry proposal's stop rules. No credential discovery, creation or submission is authorized here.

No option was executed. The original registry retrieval authorization does not itself approve proxy changes, direct-access bypass, another host or CI execution.

## 5. Methods, files and safety

Local read-only commands inspected selected environment variables by scope, Windows Internet Settings registry properties, `netsh winhttp show proxy`, Git config filtered for proxy keys, existence/parsed proxy keys in project and user Composer config files, `NO_PROXY` host-exemption predicates, and the local TCP listener table. Output was reduced to scheme, host, port, source and authentication-presence or aggregate flags before recording. No secrets, raw authorization headers or complete bypass-list values were copied.

**Created:** only `project-management/reports/Part-17-P04-Stage-7-Registry-Network-Proxy-Diagnostic.md`. **Unchanged:** Owner Decision Register, existing authorization/evidence reports, source, Composer files, CI workflow, environment variables, proxy settings and Git state. No external network request, registry retry, image/layer pull, container, CI execution, database operation, key/Trust Set operation, signing, deployment or plugin activation/execution occurred.

**Status:** Image digest/integrity evidence **NOT VERIFIED**; Stage 7 **NOT AUTHORIZED**; P-04 **NO-GO**; plugin activation and execution **DISABLED**.
