# Part 17 / P-04 — Stage 6 Owner Authorization

**Decision ID:** P04-STAGE6-TEST-AUTHORIZATION-008
**Register entry:** `docs/architecture/phase17-consolidated-owner-decision-register.md`, Section 28
**Reference assessment:** `project-management/reports/Part-17-P04-Stage-6-Test-Authorization-and-Coverage-Assessment.md`
**Decision status:** **OWNER APPROVED — STAGE 6 SECURITY AND INTEGRATION TEST EXECUTION**
**Mode:** Documentation-only recording
**Implementation / test execution:** NOT PERFORMED BY THIS TASK
**P-04 acceptance:** NO-GO
**Plugin activation / execution:** DISABLED
**Final verdict:** **PASS — STAGE 6 OWNER AUTHORIZATION RECORDED**

---

## 1. Owner decision summary

The owner approved Stage 6 Security and Integration Test implementation and execution, bounded to the 24 test scenarios documented in the Stage 6 coverage assessment and to the restrictions recorded in Register Section 28.

This is a documentation-only recording task. It does not implement a test, run a test, execute PHP, run Composer, sign, deploy or alter any production resource.

## 2. Authorization identifier

- **Decision ID:** `P04-STAGE6-TEST-AUTHORIZATION-008`
- **Register section:** 28
- **Status:** OWNER APPROVED — STAGE 6 SECURITY AND INTEGRATION TEST EXECUTION
- **Provenance:** owner authorization supplied in the task requesting this recording. No approval date, signature or owner identity beyond that provenance was invented.

## 3. Approved test scope

1. Implement and execute the 24 test scenarios documented in the Stage 6 assessment report.
2. Update only the explicitly authorized test files listed in Section 4.
3. Repair stale test fixtures affected by Stages 1–5.
4. Test forged, constructed, cloned and serialized verifier evidence.
5. Test authenticated evidence and digest verification.
6. Test HTTP and CLI entrypoint enforcement.
7. Test provider registration ordering.
8. Test production dependency graph closure and reference consistency.
9. Test all documented package classification conditions.
10. Test fail-closed behavior for missing, malformed or inconsistent evidence.

## 4. Authorized test-file list

Only these existing test files are authorized for modification:

| # | Exact file |
|---|---|
| 1 | `tests/Unit/ReleaseIntegrityVerifierTest.php` |
| 2 | `packages/core/plugin-runtime/tests/Unit/Bootstrap/PluginProviderMetadataGuardTest.php` |
| 3 | `packages/core/plugin-runtime/tests/Feature/IsolatedPluginPackageBootstrapTest.php` |
| 4 | `packages/core/plugin-runtime/tests/Feature/ProviderGuardComposerInstallationTest.php` |
| 5 | `packages/core/plugin-runtime/tests/Feature/PluginRuntimeProviderBootstrapTest.php` |

No production source file is authorized for modification by this decision. Any additional test file or source change requires a separate owner decision.

## 5. Approved execution restrictions

- Disposable temporary fixtures only.
- Temporary directories and ephemeral signing keys only.
- No production credentials, keys, databases or release artifacts.
- No modification of real user project data.
- Only the filtered PHPUnit commands documented in Register Section 28.5 may be run.
- Preserve test evidence and execution logs.
- Stop immediately if a test touches an unauthorized path or production resource.
- Do not execute plugin activation or plugin functionality.
- Do not deploy or sign a production release.

Permitted commands:

| Purpose | Command |
|---|---|
| Verifier / graph tests | `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration phpunit.xml --do-not-cache-result --filter ReleaseIntegrityVerifierTest` |
| Provider Guard tests | `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration packages\core\plugin-runtime\phpunit.xml --do-not-cache-result --filter PluginProviderMetadataGuardTest` |
| Isolated bootstrap / feature fixtures | `C:\newserver\xampp2\php\php.exe vendor\bin\phpunit --configuration packages\core\plugin-runtime\phpunit.xml --do-not-cache-result --filter 'ProviderGuardComposerInstallationTest|IsolatedPluginPackageBootstrapTest|PluginRuntimeProviderBootstrapTest'` |

`PLUGIN_RUNTIME_TEST_SOURCE=workspace` may be set for the process only. No Composer command, full unfiltered suite run or additional target is authorized.

## 6. Explicit exclusions

The following remain unauthorized:

- CI workflow changes;
- production qualification;
- production release build;
- production signing;
- deployment;
- plugin activation;
- plugin execution;
- changes to package approval policy;
- changes to the canonical classification API;
- changes to the authenticated Stage 4 trust contract;
- changes to the Stage 5 dependency verification policy;
- Stage 7 production candidate qualification;
- Stage 8 production build and signing.

## 7. Required stop conditions

Execution must stop immediately if:

- a test writes outside its disposable fixture directory;
- a production database, credential, key, Trust Set, release artifact or host `.env` is accessed;
- plugin activation, plugin loading or plugin execution occurs;
- an unauthorized file is modified;
- an unexplained side effect or target mismatch appears.

## 8. Historical decisions preserved

Sections 1–27 of the Owner Decision Register were preserved. Section 26's historical "Stage 6 — Security Regression Tests: NOT AUTHORIZED" entry remains intact; Section 28 is a later, narrower authorization that supersedes it only for the explicitly approved Stage 6 test scope. Package decisions, architecture T-01–T-09, Stage 3 scope, Stage 3 canonical API, Stage 4 evidence contract and Stage 5 dependency policy are unchanged.

## 9. Exact files changed

1. `docs/architecture/phase17-consolidated-owner-decision-register.md` — appended Section 28.
2. `project-management/reports/Part-17-P04-Stage-6-Owner-Authorization.md` — created this report.

No other file was created, modified, deleted, moved or renamed by this task. Existing tracked and untracked working-tree changes were preserved. A read-only Git baseline was recorded outside the project; no destructive Git command was used.

## 10. Confirmation of no execution

No PHPUnit or Pest test was run. No PHP script or PHP application code was executed. No Composer command, migration, database operation, build, signing, deployment or plugin operation was performed. No source or test file was modified.

## 11. Status boundary

- P-04 final acceptance remains **NO-GO** until all required implementation, test, production, security-review and owner-acceptance gates pass.
- Plugin activation and execution remain **DISABLED**.
- Authorization is not evidence that Stage 6 tests have passed.

## 12. Final verdict

**PASS — STAGE 6 OWNER AUTHORIZATION RECORDED.**

Stage 6 implementation and test execution are authorized only under the boundaries in Register Section 28. This task stops after recording the decision.
