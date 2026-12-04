# Part 17 — Parser Acquisition and Integrity Authorization Package

> **Superseded by Owner Decision Register Section 30 (`P04-HUMAN-REVIEW-REMOVAL-009`):** human independent review is removed project-wide; Claude AI-assisted security audit is the accepted review approach. Security testing and audit evidence remain mandatory. Historical reviewer language in this package is not a current blocker.

**Assessment date:** 2026-11-30  
**Disposition:** Documentation and read-only public-source planning only. OD-P04-VERIFIER-02 remains **DEFERRED**. `composer/semver` 3.6.0 is selected solely as the Review Candidate; it is not a verified or approved parser. No package bytes were acquired, installed, or executed.

## 1. Executive summary

This package describes the evidence and separate approvals required before acquiring, verifying, executing, or integrating `composer/semver` for the isolated dependency verifier. It distinguishes observed registry/repository metadata from authenticated release identity and byte-level proof.

Two versions were assessed: 3.5.2, the historical assessment candidate, and 3.6.0, the later official registry observation. By explicit owner decision dated 2026-11-30, 3.6.0 is now the sole **selected Review Candidate**; 3.5.2 is not selected. This selection does not make 3.6.0 the safest, most compatible, or approved parser. The official Composer repository lock exposes a source reference and GitHub zipball URL for 3.6.0, but its `shasum` is empty. No archive bytes, independently trusted digest, signed candidate tag, or source-to-archive correspondence has been established. No newer official stable candidate was evidenced in the official listing inspected; `dev-main` is not a stable release.

**Recommendation:** Keep OD-P04-VERIFIER-02 **DEFERRED** and treat 3.6.0 only as the selected Review Candidate. Do not approve parser use until exact immutable source/release identity, publisher evidence, archive bytes/digest, source correspondence, license/dependency review, supported-PHP assessment, and conformance requirements are resolved. The approval sheet separates seven operational/final approval stages; no package acquisition, execution, integration, or CI approval is implied.

## 2. Existing approvals and boundaries

- OD-P04-VERIFIER-01: OWNER APPROVED within the isolated-verifier architecture/trust-boundary scope; implementation is not implied.
- OD-P04-VERIFIER-02: **DEFERRED**; `composer/semver` 3.6.0 is the sole selected Review Candidate and remains NOT APPROVED.
- OD-P04-VERIFIER-03: OWNER APPROVED within the deterministic attestation design scope; signing/implementation is not implied.
- OD-P04-VERIFIER-04: **DEFERRED**; no CI, runner, signer, or trust anchor is selected.
- OD-P04-COMPOSER-01 remains **DENY ALL — NO EXCEPTIONS**. The verifier and its parser dependencies remain outside the production application artifact. No root/vendor script, plugin, or plugin-autoload exception is created.
- OD-P04-BUILD-01 through -06 remain approved within their recorded scopes. The approved R4 order is unchanged.
- P04-02C remains **NOT ACCEPTED**; P-04 remains **NO-GO**; P-06 remains pending; plugin activation and execution remain disabled.

An owner approval of an evidence-gathering stage does not authorize later parser execution, verifier integration, CI deployment, signing, Trust Set changes, Composer operations, or production use. Each requires its own decision below and the applicable operational authorization.

## 3. Candidate comparison and evidence matrix

Classification: **OBSERVED** means a public registry/repository page displayed the fact at inspection; **PARTIALLY VERIFIED** means some public metadata exists but a material identity/binding is missing; **UNVERIFIED/UNKNOWN** means no adequate evidence was established. Registry or repository metadata is not publisher authentication.

| Evidence | `composer/semver` 3.5.2 | `composer/semver` 3.6.0 |
|---|---|---|
| Candidate status | Historical project assessment candidate; not selected. | Owner-selected Review Candidate dated 2026-11-30; latest stable Packagist listing observed that date; not verified or approved for parser use. |
| Immutable source commit | **UNKNOWN / UNVERIFIED.** No commit was independently authenticated against a trusted publisher identity in the project evidence. | Packagist and the official Composer repository lock display `d92543b7ede9c4ec6b59853cefb061e39866d2cf`. **OBSERVED** source reference, not authenticated release/tag identity. |
| Tag/release identity | **UNKNOWN.** Exact tag object and signature were not verified. | Source link uses tag name `3.6.0`; exact tag object/signature and relation to the observed commit remain **UNVERIFIED**. |
| Distribution URL | **UNKNOWN.** No exact official archive URL was verified. | Official Composer `composer.lock` displays `https://api.github.com/repos/composer/semver/zipball/d92543b7ede9c4ec6b59853cefb061e39866d2cf`. **OBSERVED** lock metadata only. |
| Archive format / bytes | ZIP is plausible from repository convention, but exact 3.5.2 archive identity/format/bytes are **UNKNOWN**. No download. | Lock metadata says `type: zip`; archive not acquired or inspected. |
| Official digest | **UNKNOWN.** No archive bytes or trusted digest. | Lock `dist.shasum` is empty. No SHA-256 is available from the inspected lock; no local digest exists. |
| Source/archive correspondence | **UNVERIFIED.** | **UNVERIFIED.** A URL/ref match is not byte comparison or reproducible source correspondence. |
| Publisher/release identity | Packagist associates package with Composer Semver maintainers; candidate signature not verified. | Packagist lists maintainers; GitHub release page did not establish 3.6.0 signer identity in this assessment. Publisher authentication **UNVERIFIED**. |
| License | MIT shown by package-level historical/public metadata; exact 3.5.2 archive license file **UNVERIFIED**. | MIT shown on Packagist and official Composer lock metadata; exact archive license bytes and redistribution notices **UNVERIFIED**. |
| Runtime dependencies | Public package metadata has historically shown PHP `^5.3.2 || ^7.0 || ^8.0`; exact candidate bytes/manifests **UNVERIFIED**. | Packagist and Composer lock show runtime `php: ^5.3.2 || ^7.0 || ^8.0`; exact archive manifest **UNVERIFIED**. |
| Development dependencies | Exact candidate metadata not independently verified. | Observed in Composer lock: `phpstan/phpstan ^1.11`, `symfony/phpunit-bridge ^3 || ^7`; dev dependencies are not runtime dependencies but exact archive metadata remains unverified. |
| PHP compatibility | Declaration only; no supported verifier PHP matrix or runtime evidence. | Declaration includes PHP 8; no version-specific supported-matrix execution. Declaration is not runtime proof. |
| Public API | Project README describes parser/normalization/satisfaction/interval APIs; exact 3.5.2 code/API not inspected. | Current public README describes `VersionParser`, `Semver`, `Comparator`, `Intervals`; exact 3.6.0 bytes/API not inspected or executed. |
| Constraint grammar/semantics | No exact-version conformance evidence. | Public description says Composer-oriented normalization/constraint behavior, constrained by PHP `version_compare` and backwards compatibility; no exact-version conformance vectors. |
| Advisory observation | No exact candidate audit; registry/repository observations are time-bound. | Packagist displayed zero package advisories and GitHub displayed no published advisories at inspection. Neither proves safety or absence of undisclosed issues. |
| Maintenance/release status | Older than 3.6.0 in the listing; maintenance status and support commitment not independently established. | Listed as latest stable on Packagist 2026-11-30; registry showed an update on 2026-11-03. This does not establish a support policy or future maintenance. |
| Selection | **NOT SELECTED** | **NOT SELECTED** |

No newer stable official version appeared in the Packagist version list inspected on 2026-11-30; `dev-main / 3.x-dev` was listed separately and is not a stable release candidate. This is a time-bound observation, not a claim about future releases.

### Evidence-category distinction

- **Registry metadata:** Packagist version, declared fields, maintainers and advisory count. Useful for discovery; not immutable source or publisher proof.
- **Repository metadata:** source URL, commit reference, tree/tag names, lock records. These identify references shown by the repository; they do not authenticate a tag unless signature and key identity are independently checked.
- **Release metadata:** immutable release/tag and signed publisher identity, if available. Candidate-specific evidence is currently missing.
- **Cryptographic digest:** SHA-256 computed over exact acquired bytes or supplied by an independently trusted channel. A digest binds bytes only relative to that value; it does not authenticate the publisher.
- **Publisher authentication:** signature/provenance validated to a key/identity independently approved by the owner. Not established for either candidate.
- **Independent source verification:** compare exact archive contents with authenticated immutable source and reproduce/verify the archive process. Not performed.
- **Zero advisories:** a time-bound database observation, not software-safety evidence.

## 4. Recommended future acquisition sequence

This is a proposed process only. Each numbered stage must be separately authorized before it occurs.

1. **Select exact version and immutable identity.** Owner records exact version, commit, tag/release identity, and acceptance conditions. No floating branch or “latest” selector.
2. **Select official sources.** Use the canonical `github.com/composer/semver` repository/release and the official Packagist record only for cross-reference. Record exact URLs, redirects, timestamps, TLS/network provenance, and source-selection rationale.
3. **Acquire archive into disposable external evidence directory.** Download only the exact approved URL into a uniquely identified temporary directory outside this Laravel project and outside every Vendor tree. Do not use Composer. Do not change global Composer configuration. Record original/final URL, response headers, byte count, archive format and acquisition tool identity. Do not retain secrets/tokens in logs.
4. **Preserve source evidence separately.** Obtain the exact source commit/tag evidence through the separately approved read-only method; do not install or execute it. Verify tag signature against a publisher key fingerprint obtained independently from an owner-approved channel.
5. **Calculate archive SHA-256.** Hash the exact archive bytes locally using a recorded tool/version. Compare with a digest from an independently trusted source if one exists. If no external digest exists, record only the locally calculated digest as an identifier—not as authenticity proof.
6. **Inspect archive safely.** List entries and extract only into a new disposable evidence directory with path traversal, symlink, special-file, duplicate/case-collision and size limits. Do not extract over repository/Vendor/global Composer directories. Inspect as data; do not run scripts or package code.
7. **Verify source-to-archive correspondence.** Compare normalized archive file paths/bytes against the authenticated exact source tree at the selected commit. Document normalization of the archive root directory and generated metadata; any unexplained difference fails the candidate. If reproducible archive generation is claimed, independently reproduce it from authenticated source and compare bytes or a fully specified normalized tree digest.
8. **Review license and dependency metadata.** Inspect exact archive `LICENSE`, `composer.json`, source file list and declared runtime/dev dependencies. Record redistribution obligations and prove the isolated verifier can avoid unapproved dependency code. No installation or autoload generation.
9. **Assess PHP/API compatibility.** Static review of exact bytes and declared PHP requirement; then, only under separate approval, execute focused compatibility/conformance checks in the isolated harness. Do not infer support from declaration alone.
10. **Review advisories and maintenance.** Capture dated Packagist/GitHub/other approved advisory sources and release history. Record limits; zero results are not a safety determination.
11. **Create evidence record.** Bind version, commit, tag/signature, archive URL/format/size/hash, source correspondence result, license/dependencies, PHP/API review, acquisition timestamp/tool, source provenance, reviewer identities, and all exceptions (expected none). Sign only if a separately approved evidence signer and trust policy exist.
12. **Independent review.** A reviewer not responsible for acquisition verifies identities, digest calculation, source/archive comparison, license/dependency review and conformance plan before any parser execution or integration approval.

The evidence directory is disposable and external to the project. Do not copy the parser into production Vendor or the production application artifact. The isolated verifier remains a separate tool boundary.

## 5. Integrity verification contract

Evidence record must include:

| Field | Requirement |
|---|---|
| Package/version | Exact `composer/semver` version; immutable selection, no moving branch. |
| Source | Canonical repository URL; full commit; tag object and tag name; signature result; independently sourced publisher key identity/fingerprint. |
| Archive | Official URL, format, byte length, acquisition time, redirect/final URL and tool identity. |
| Digest | Locally computed SHA-256 of acquired bytes; separately record external digest and source if available. Never conflate the two. |
| Correspondence | Method and result comparing exact authenticated source tree to archive contents; explain normalization; unexplained differences fail. |
| License | Exact archive license file digest/text and redistribution/notice assessment. |
| Dependencies | Exact runtime/dev dependency declarations and evidence they are not silently pulled into the production artifact. |
| API/PHP | Exact source API reviewed; declared PHP compatibility plus independently executed compatibility evidence if separately approved. |
| Advisory/release | Dated source URLs, query date, result and limits; release/maintenance observations. |
| Acquisition | Disposable directory identifier (not a sensitive path), network source, tool/version, archive hash command/tool, and any errors. |
| Review | Acquirer and independent reviewer identities, dates, findings, decision, and signed record only under separately approved signer policy. |

Publisher trust and byte integrity are distinct. SHA-256 proves only that a byte sequence matches the recorded digest. A signed tag authenticates only under the approved key identity and signature policy. Neither alone proves archive/source equivalence or code safety.

## 6. Parser conformance plan

No parser code was executed. The following vectors must be prepared as input/expected-result pairs and compared against the exact candidate API and an explicitly pinned authoritative Composer semantics oracle. Expected intervals below are conceptual checks; exact normalized result representation must be captured from the approved oracle before the candidate is run.

| Category | Example vectors | Required expected behavior |
|---|---|---|
| Caret | `^1.2.3`, `^0.2.3`, `^0.0.3` | Correct inclusive lower bound and Composer-specific upper boundary (including special 0.x rules). |
| Tilde | `~1.2.3`, `~1.2` | Correct upper bound by specified precision. |
| Wildcards/partials | `1.*`, `1.2.*`, `1.2` | Correct normalized interval and precision semantics. |
| Comparators | `>=1.2.0 <2.0.0`, `!=1.5.*` | Correct conjunction/exclusion and inclusive/exclusive edges. |
| OR | `^1.2 || ^2.0` | Correct disjunction; both branches and gap behavior verified. |
| Hyphen | `1.0 - 2.0`, `1.2.3 - 2.3.4` | Partial endpoints expand per Composer semantics; test values immediately below/at/above boundaries. |
| Stability | `^2.0@beta`, `dev-main`, `1.0.0-RC1` | Parser classification/normalization follows Composer behavior; minimum-stability and prefer-stable policy are graph/root-policy concerns and must not be conflated with constraint parsing. |
| Compound | `>=1.0 <2.0 || ^3.1`, comparator conjunctions | Correct precedence, grouping, intersections and interval representation. |
| Invalid syntax | Empty, `^`, `>=`, unmatched/extra operators, malformed OR, unsupported token | Deterministic parse rejection; no permissive fallback. |
| Boundary versions | `0.0.0`, `0.0.1`, large major, patch overflow, leading `v`, four-part normalized versions | Normalization and comparison match the pinned Composer target; malformed/overflow values reject. |
| Prerelease boundaries | `1.0.0-alpha`, `1.0.0-RC1`, stable `1.0.0` | Ordering and constraints around prerelease/stable boundaries match target semantics. |
| Platform PHP | `php >=8.4 <8.5` against explicit 8.4.x/8.5.0 facts | Constraint parser evaluates version condition; graph verifier separately binds actual PHP platform facts. |
| Platform extension | `ext-intl *`, extension version bounds | Parser handles the constraint; graph policy separately verifies extension presence/version from recorded environment. |
| Alias/branch | Branch alias and dev branch forms used by approved graph | Verify normalization and alias treatment; alias graph semantics remain graph-verifier responsibility. |
| Resource/adversarial | Very long, deeply compounded, repeated OR/comparator inputs | Enforce bounded input/time/memory policy and deterministic failure. |

Each accepted test asserts parse result/normalization, satisfaction for boundary versions, rejection of invalid input, and parity with the authoritative oracle. The oracle must be tied to an exact Composer compatibility release and its own integrity evidence; do not compare to an unpinned current CLI.

These tests require later explicit authorization to execute the parser candidate and the oracle code in an isolated disposable verifier harness. Such execution is third-party code execution even if no Composer CLI, package scripts, plugins, or package autoload run. Use no network, production credentials, project autoload, global Composer config, or write access to the Laravel project/Vendor. Running the parser does not establish complete dependency closure: the verifier must still check all direct/transitive edges, package identities and constraints, aliases/provide/replace/conflicts, platform facts, source-lock-installed parity, Runtime-to-Audit-Logs edge consistency, generated loaders, and candidate/Build Profile binding.

## 7. Isolation and execution policy

Future isolated verifier must:

- Live outside the production application artifact; parser is not copied into production Vendor.
- Use only an approved immutable parser identity and exact source bytes.
- Accept a bounded, schema-validated input set and produce deterministic, versioned output bound to exact inputs.
- Never load application autoloaders or discovered package autoload data.
- Never run Composer CLI, scripts, plugins, or dependency resolution.
- Never execute arbitrary package code. The only executed third-party code during a separately approved conformance test is the reviewed parser and pinned oracle, in a disposable isolated test harness.
- Have no production Vendor write access, production keys, Trust Set, deployment or release-pointer permissions.
- Avoid network access during parser evaluation; any test/build input is pre-provisioned and identity-checked.
- Fail closed on unsupported constraints, ambiguous graph evidence, parser errors, platform uncertainty, stale inputs, or resource limits.
- Record parser/verifier identities and deterministic result digests for later independently authorized attestation.

This is process isolation policy, not a host-process PHP sandbox claim. A successful parse or signature does not prove parser correctness.

## 8. Authorization matrix

| Operation | Current authorization | Separate future approval/evidence |
|---|---|---|
| Read-only official-source research | Allowed | Record official URL/date and evidence class. |
| Candidate comparison | Allowed | No selection implied. |
| Acquisition procedure documentation | Allowed | This package only. |
| Exact release selection | Not approved; OD-P04-VERIFIER-02 remains DEFERRED | Explicit owner decision with immutable version/source identity and conditions. |
| Actual package download | Not authorized | Separate owner authorization for exact URL, isolated destination, network/tool boundary and retention. |
| Archive digest on acquired bytes | Not authorized | Separate authorization tied to approved candidate and safe disposable evidence environment. |
| Source/archive integrity comparison | Not authorized | Separate authorization for authenticated source evidence and exact archive comparison/reproducibility. |
| License/dependency inspection of acquired bytes | Not authorized in this turn | Separate approval for acquisition/evidence handling; independent review. |
| Parser installation | Not authorized | Avoid Composer installation; any provisioning method requires explicit owner approval and integrity checks. |
| Parser execution/conformance | Not authorized | Separate owner approval for third-party code execution, isolated harness, exact oracle, constraints and evidence output. |
| Verifier integration implementation | Not authorized | Separate implementation authorization after parser and graph policy approval; no root Composer/Vendor changes implied. |
| CI modification/execution | Not authorized | Separate workflow/repository permission and identity/signer approval; hosted results required. |
| Signing / Trust Set modification | Not authorized | Separate production authority, key custody and Trust Set authorization. |
| Production artifact / deployment | Not authorized | Separate candidate/build, signing, host and deployment approvals. |

## 9. Owner approval requirements

The companion [Parser Acquisition and Integrity Owner Approval Sheet](phase17-parser-acquisition-integrity-owner-approval-sheet.md) separates seven independent decisions: exact release selection, controlled acquisition, digest/source verification, license/dependency inspection, isolated execution, verifier integration, and CI integration. All approval fields are unchecked. No owner choice is made by this package.

## 10. Risks and unresolved questions

1. Neither candidate has an authenticated tag/release and publisher chain established here.
2. No archive bytes, local SHA-256, source comparison, or reproducible build evidence exists.
3. The 3.6.0 consumer lock's `shasum` is empty; the displayed zipball URL is not a digest.
4. Exact archive license/dependency/API bytes and candidate PHP behavior are unverified.
5. The README describes APIs but does not prove conformance to the full Composer solver or the project graph policy.
6. Packagist/GitHub zero-advisory observations are dated and incomplete.
7. Executing a parser is still third-party code execution and requires explicit isolated-execution approval; no host sandbox is claimed.
8. OD-P04-VERIFIER-04 remains deferred, so hosted CI identity, signer and result trust remain unresolved.
9. Step 2 dependency closure and the Runtime-to-Audit-Logs source/lock mismatch remain open; a parser alone cannot resolve them.
10. P04-02C candidate/inventory and production evidence remain absent; `inventory_policy_unavailable` must not be bypassed.

## 11. References and inspected evidence

Repository documents inspected read-only on 2026-11-30: Owner Decision Register; deferred verifier owner package/evidence assessment; master progression assessment; composer constraint evaluator assessment; isolated verifier owner package/approval sheet; P04-02C implementation plan; production build profile; generated loader verification specification; generated loader static parser contract; P-04 readiness report; relevant release verifier source/tests; progress and completion reports.

Official public sources inspected read-only on 2026-11-30:

- [Packagist composer/semver](https://packagist.org/packages/composer/semver) — displayed version list, requirements, MIT, maintainers, API overview and advisory count.
- [Official composer/semver repository](https://github.com/composer/semver) and [release page](https://github.com/composer/semver/releases) — repository/docs and rendered release information; candidate signatures were not established.
- [Official Composer repository lock](https://github.com/composer/composer/blob/main/composer.lock) — 3.6.0 source reference, zipball URL, PHP requirement, MIT, and empty `shasum`.
- [GitHub composer/semver advisories](https://github.com/composer/semver/security/advisories) — no published repository advisories displayed at inspection; time-bound only.
- [Composer version constraints documentation](https://getcomposer.org/doc/articles/versions.md) — reference semantics for future compatibility vectors, not proof of candidate behavior.

No Owner Decision Register entry or project source/test/configuration was changed. No package was downloaded/installed/executed; no Composer, Vendor, CI, credential, signing, Trust Set, database, artifact, deployment, or Git operation occurred.
