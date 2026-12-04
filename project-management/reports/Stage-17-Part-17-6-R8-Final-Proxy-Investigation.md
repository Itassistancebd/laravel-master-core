# Part 17.6-R8 — Final Proxy Injection Investigation

**Date:** 2026-11-28  
**Verdict:** **IDENTIFIED AT THE CODEX EXECUTION LAUNCH BOUNDARY** — the child PowerShell environment gets the proxy values after the Codex launcher process environment. The exact internal function or policy branch is not identified.

## Scope

Reviewed the R5, R6, and R7 evidence and performed a bounded, read-only check of the live process chain and environment blocks. No Composer command ran; Packagist was not contacted. No environment, WARP, registry, VS Code, Codex, extension, or project configuration was changed. Only selected proxy and Codex/VS Code marker variables were emitted; unrelated environment contents and authentication values were not reported.

## Verified findings

### Process chain and environment

For the observed execution child, a read-only Windows process snapshot showed:

```text
powershell.exe (PID 23752)
  └─ codex.exe (PID 18788)
       └─ Code.exe (PID 9032)
            └─ Code.exe (PID 3560; VSCODE_PID)
```

Windows `OpenProcess` with `PROCESS_QUERY_INFORMATION | PROCESS_VM_READ` succeeded for the Codex and VS Code processes. A read-only `NtQueryInformationProcess` plus `ReadProcessMemory` inspection of their x64 process environment blocks found:

- PowerShell child: `HTTP_PROXY`, `HTTPS_PROXY`, `ALL_PROXY`, `GIT_HTTP_PROXY`, and `GIT_HTTPS_PROXY` each equal `http://127.0.0.1:9`.
- Direct `codex.exe` parent: none of those five variables present.
- Both `Code.exe` ancestors: none of those five variables present.
- The PowerShell child also has `CODEX_SANDBOX_NETWORK_DISABLED=1`.

The process memory check was read-only and did not write to the target processes. It used the x64 PEB and process-parameters environment pointer layout; that layout is an implementation detail and may vary across Windows versions. The inspected processes were 64-bit and the result was consistent with the child’s directly observed environment.

### Installed Codex launcher binary

The direct parent executable is the installed OpenAI VS Code extension binary:

`C:\Users\mhamu\.vscode\extensions\openai.chatgpt-26.1120.50957-win32-x64\bin\windows-x86_64\codex.exe`

Its SHA-256 at inspection was `3B0B6D91B32A43B6E708A200445A7DFF190B0116009CA29C3BCA3623A1BBB69E`. A read-only literal scan found the exact `127.0.0.1:9` string once, along with strings for `HTTP_PROXY`, `HTTPS_PROXY`, `ALL_PROXY`, and `GIT_HTTP_PROXY`. The one endpoint occurrence is adjacent in the binary’s printable data to `localhost,127.0.0.1,::1`, consistent with a proxy/loopback environment template. `GIT_HTTPS_PROXY` was not found as a literal in the binary scan.

### Earlier evidence retained

- R5–R7 documented that user and machine proxy environment scopes were unset and the inspected Codex/VS Code settings locations had no matching proxy assignment.
- The owner verified that VS Code Integrated PowerShell has no HTTP/HTTPS proxy variables and reaches Packagist with HTTP 200.
- Earlier R6 Codex-context Packagist requests failed. No connectivity request was made in R8.
- Cloudflare WARP’s service parentage and the absence of a port 9 listener do not establish a causal connection to these variables.

## Attribution

**Verified:** the proxy variables first appear in the PowerShell execution child among the inspected process chain. They are absent from the direct `codex.exe` process environment and its inspected VS Code ancestors. The exact loopback proxy sentinel is embedded in the direct parent executable.

**Conclusion:** the injection source is identified at the **Codex extension execution-launch boundary**. The evidence strongly supports that the Codex execution launcher supplies an environment override when creating the tool child, rather than the values being inherited from VS Code or Windows User/Machine environment settings.

**Remaining implementation-level uncertainty:** the static string scan does not prove which function or policy branch writes the environment block. No process-creation trace was available to capture the exact `CreateProcess` environment block or caller stack. An external process-memory modification after launch is theoretically possible but has no supporting evidence here. No evidence implicates Cloudflare WARP.

## One recommended resolution path

Send this report and the launcher SHA-256 to the OpenAI Codex extension/runtime owner. Ask them to confirm the `127.0.0.1:9` child-environment policy and provide a documented, supported execution mode/build for approved package-registry work that does not inject the unusable sentinel. Validate any supplied path by checking the environment of the actual spawned child and its Packagist response; do not alter proxy variables locally as a workaround.

## Stop condition and restrictions

R8 identifies the source layer sufficiently to stop this investigation. The exact internal launcher branch requires owner-side implementation or process-creation trace evidence that is not available here. No additional investigation phase is proposed. No settings, environment, service, registry, extension, or project file was modified; no Composer or Packagist operation occurred.
