# P-04 Stage 7 — Codex Launcher Proxy Injection Source Investigation

**Investigation date:** 2026-12-02 (Asia/Dhaka)  
**Verdict:** **INJECTION BOUNDARY IDENTIFIED; EXACT FUNCTION/BRANCH UNKNOWN.** The strongest evidence attributes the child environment override to the Codex extension execution-launch boundary. Available evidence does not establish the exact code path or policy condition.

## 1. Existing evidence reviewed

Reviewed:

- `project-management/reports/Stage-17-Part-17-6-R8-Final-Proxy-Investigation.md` (primary prior evidence).
- `project-management/reports/Stage-17-Part-17-6-R7-Codex-Proxy-Provenance.md` and R5 proxy source investigation (earlier provenance and configuration inspection).
- `project-management/reports/Laravel-Master-Core-Plugin-System-Implementation-Progress.md` (project progress history referencing R8).
- `project-management/reports/Part-17-P04-Stage-7-Registry-Network-Proxy-Diagnostic.md` (local endpoint/listener diagnostic).

R8 explicitly says the injection boundary is identified at the Codex execution-launch layer, but the exact internal function/branch is not identified and process-creation tracing was unavailable. It labels itself the final proxy investigation and says no additional investigation phase is proposed. I retain that boundary and limitation; this report does not claim a source-level branch has been proven.

## 2. Launcher identity and version

R8 identifies the direct parent executable at the time of its observation as:

`C:\Users\mhamu\.vscode\extensions\openai.chatgpt-26.1120.50957-win32-x64\bin\windows-x86_64\codex.exe`

That is the installed OpenAI VS Code extension's Codex executable, not a project-owned executable. R8 recorded SHA-256 `3B0B6D91B32A43B6E708A200445A7DFF190B0116009CA29C3BCA3623A1BBB69E`. The extension directory name records `26.1120.50957`; no distinct binary product/file version was recorded. On this investigation the historical path is no longer present, so its current file version/hash cannot be revalidated. No replacement executable was searched for or downloaded.

## 3. Source and build evidence availability

The reviewed R8/R7 reports contain no source repository revision, symbols, PDB/debug metadata, build manifest, or source-to-binary mapping for the installed `codex.exe`. They record only that binary's path, hash and static string scan. No launcher source or authenticated vendor build artifacts were present in the inspected evidence. Thus the binary is attributable as an installed extension component, but its relevant source implementation and function names are **UNAVAILABLE** in this workspace evidence.

## 4. Evidence-backed control-flow trace

| Step | Finding | Classification | Basis and limitation |
| --- | --- | --- | --- |
| Launcher entry / identity | Extension-installed `codex.exe` was the direct parent of an observed PowerShell execution child. | **CONFIRMED for the historical observed process chain** | R8 read-only process snapshot; process IDs are historical and not reused as current facts. |
| Environment at launcher parent | The inspected `codex.exe` and both inspected `Code.exe` ancestors did not contain the five proxy variables. | **CONFIRMED for those historical process snapshots** | R8 x64 PEB/environment inspection. Does not prove every ancestor or every launch. |
| Environment at execution child | The PowerShell child contained `HTTP_PROXY`, `HTTPS_PROXY`, `ALL_PROXY`, `GIT_HTTP_PROXY`, and `GIT_HTTPS_PROXY` set to `http://127.0.0.1:9`; it also had `CODEX_SANDBOX_NETWORK_DISABLED=1`. | **CONFIRMED for the historical observed child** | R8 PEB/environment inspection; not a current process capture. |
| Override logic in launcher | The binary contained `127.0.0.1:9` once and printable proxy-variable strings. The endpoint occurrence was adjacent to `localhost,127.0.0.1,::1`. | **PARTIALLY CONFIRMED** | R8 read-only literal scan and recorded SHA-256. Static strings do not show whether, when, or how code writes the environment. |
| Exact function/branch or policy key | No function, method, branch condition, configuration key, source revision or call-site was identified. | **UNKNOWN** | No source, symbols, build mapping or process-creation caller trace was available. |
| Child-process environment construction / spawn call | A child existed with changed environment values relative to the inspected direct parent. The responsible environment-block construction and spawn API call were not traced. | **INFERRED at launcher boundary; exact code path UNKNOWN** | Parent/child difference plus embedded sentinel is strong attribution to launch boundary, but does not prove the concrete code path. |
| Later external mutation | R8 notes it as theoretically possible but found no supporting evidence. | **UNKNOWN, unsupported hypothesis** | No evidence identifies a post-launch mutator. |

**Evidence classification:** Launcher executable identity is confirmed by R8 for that historic run. Launcher boundary attribution is strongly supported but is not proof of a particular Rust/C/C++ function or policy branch. No actual caller control flow has been shown.

## 5. Security intent assessment

R8 observed `CODEX_SANDBOX_NETWORK_DISABLED=1`, a `127.0.0.1:9` loopback proxy sentinel, and `NO_PROXY` loopback entries. Together these are **consistent with an intentional network-isolation or network-blocking execution mode**. The sentinel also has no listener, making outbound use fail before an HTTP exchange. However, neither source policy nor product documentation establishing intent was available. Therefore its classification as a deliberate security/privacy control is **SUSPECTED, NOT CONFIRMED**; stale configuration is also not established. R8 found no evidence implicating Cloudflare WARP.

Removing or bypassing the sentinel could allow child-process network traffic that the current execution mode appears to prevent. It could weaken sandbox network isolation. No bypass or setting change is proposed here.

## 6. Confirmed facts and remaining hypotheses

**Confirmed from prior evidence:** R8's process snapshots showed the proxy first appearing in the observed PowerShell child; it was absent in the direct `codex.exe` parent and inspected VS Code ancestors. R8 found the literal endpoint in the parent executable. R7 found no matching setting in the inspected Codex/VS Code documented configuration files. Current environment and endpoint diagnostics in the P-04 proxy report likewise found process-level `127.0.0.1:9`, no user/system value and no local port-9 listener.

**Not confirmed:** the source code path; whether the value is assigned, merged, or injected by a wrapper around child creation; a runtime policy flag or configuration key; the exact security rationale; whether it applies to all tool children or only sandboxed ones; whether another process can mutate the environment; or whether a supported network-enabled execution mode exists for this task.

## 7. Remediation assessment

No safe source-level remediation can be proposed from current evidence because the launcher is externally managed, its historical binary is no longer at the recorded path, and no source/build mapping or branch has been established. Patching or replacing the executable would be unsupported and would risk bypassing an intended sandbox boundary.

The evidence-supported next path is to ask the Codex extension/runtime owner to identify the purpose of the sentinel and provide a documented, supported mode for an explicitly authorized read-only registry-metadata task. Any mode must preserve the approved host, method, repository, tag and no-layer/no-execution restrictions. This requires separate approval before changing or selecting execution configuration; this task grants no such authority. If a host-side implementation trace is proposed, it should be narrowly scoped and authorized separately, since R8 expressly states its investigation is final absent owner-side implementation or process-creation trace evidence.

## 8. Files inspected and changed

**Inspected, unchanged:** R8, R7 and R5 proxy investigation reports; `Laravel-Master-Core-Plugin-System-Implementation-Progress.md`; `Part-17-P04-Stage-7-Registry-Network-Proxy-Diagnostic.md`; historical R8 launcher path check. The recorded historical executable path currently does not exist, so no current binary metadata was available.

**Created:** only this requested report. No proxy setting, environment variable, launcher source/binary, project source, workflow or Owner Decision Register was modified. No executable was installed or replaced. No external network request, registry request, image/layer retrieval, container, CI, Composer, signing, key/Trust Set, database, deployment or plugin activation/execution operation occurred.

## 9. Project status

- Registry retrieval: **BLOCKED** (proxy transport failure remains; no registry response).
- Stage 7: **NOT AUTHORIZED**.
- P-04: **NO-GO**.
- Plugin activation: **DISABLED**.
- Plugin execution: **DISABLED**.
