# Part 17 — P04-02C Step 3.1: Non-Executing Composer Loader Parser Design

**Status:** Design assessment only; no source implementation or test execution.  
**Assessment date:** 2026-11-30  
**Security status:** P04-02C NOT ACCEPTED; P-04 NO-GO; P-06 pending; plugin activation/execution disabled.

## 1. Objective and decision boundary

Specify a bounded, non-executing method for reading Composer-generated PHP loader metadata containing `$vendorDir`, `$baseDir`, `__DIR__`, and concatenated path strings. The parser must inspect bytes as data and must not interpret the file through PHP execution.

This design does not select the Composer dependency parser for Step 2, derive production expected maps, create a production candidate, implement code, or authorize tests. OD-P04-VERIFIER-02 remains DEFERRED. P04-02C's order remains Step 2 dependency closure before Step 3 loader verification.

## 2. Existing implementation and generated forms

### 2.1 Current token allowlist

`validStaticPhpArtifact()` in `bootstrap/release_integrity.php` calls `token_get_all($bytes, TOKEN_PARSE)` and rejects `ParseError`. For token arrays it accepts only:

- `T_OPEN_TAG`, whitespace, comments and doc comments;
- `T_RETURN`, `T_ARRAY`, `T_DOUBLE_ARROW`;
- quoted constant strings, integer/double numeric tokens, and `T_STRING` only when the text is `true`, `false`, or `null`.

For single-character tokens it accepts only `(`, `)`, `[`, `]`, `{`, `}`, `,`, and `;`. This admits a narrow return/array/literal shape. It rejects at least `T_VARIABLE` (`$vendorDir`/`$baseDir`), `T_DIR` (`__DIR__`), concatenation `.` and any unlisted token/operator. It does not bind a variable to a path or compare a parsed map semantically with Composer declarations.

The production graph check applies this check to selected generated map/cache files and also scans bytes for plugin references. The required loader files are inventory-bound; that is not equivalent to parsing their runtime semantics. Existing tests verify tampered digest rejection and selected plugin-reference rejection before loader execution, but do not prove complete semantic loader-map equality.

### 2.2 Observed generated forms (text-only)

The inspected checkout's generated files show different forms by file and section; no uniform structure is assumed:

```php
$vendorDir = dirname(__DIR__);
$baseDir = dirname($vendorDir);

return array(
    'Namespace\\' => array($vendorDir . '/package/src'),
);
```

Classmap entries also use `$baseDir . '/app/...'` and `$vendorDir . '/package/...'`. `autoload_files.php` uses string keys and `$vendorDir` concatenation. `autoload_static.php` uses `__DIR__ . '/..' . '/package/file.php'` and other relative segments. The source tree has root, Core test, Project Generator, and development package mappings. These are development metadata findings, not expected production values.

The files were inspected as text. No candidate loader, autoloader, PHP package, or application code was run.

## 3. Parsing approach comparison

| Approach | Security | Coverage and ambiguity | Complexity/maintenance | Disposition |
|---|---|---|---|---|
| **A. Strict PHP token-based static parser** | `token_get_all` tokenizes without executing the file. A fixed allowlist rejects most executable constructs. `TOKEN_PARSE` performs PHP syntax parsing but does not run the candidate file. | Current allowlist is too narrow for observed Composer expressions. Broadly permitting tokens would create ambiguous semantics; a token allowlist alone does not establish expression meaning, variable bindings, or path containment. | Low current complexity, but growing token exceptions can accidentally turn into a partial PHP interpreter. Composer-version changes require new vectors. | Keep as a defense layer, not the complete design. Do not simply add all tokens needed to make current files pass. |
| **B. Dedicated restricted grammar for a reviewed Composer output subset** | A small lexer/parser maps only enumerated syntax to inert values; it never evaluates PHP. Unknown tokens, expressions, keys, or structures reject. Resource and depth bounds are explicit. | Can cover exact supported Composer output forms while rejecting arbitrary PHP. Must be version/profile-specific; different files and Composer releases can emit different forms. Ambiguous or new output fails until reviewed. | Moderate initial work and ongoing conformance maintenance. Requires golden vectors from approved Composer versions and adversarial tests. | **Recommended design direction**, subject to Step 2 and separate implementation approval. A narrow exact grammar is safer than broad PHP interpretation. |
| **C. Independently maintained PHP AST parser library** | A parser library can build an AST without executing candidate code, if used through a non-executing API and isolated from Composer/application autoload. | Potentially broad PHP syntax coverage, but broad coverage is not permission to accept broad syntax. A policy visitor must still whitelist exact nodes and path expressions. | Adds another parser dependency, source-integrity, version, compatibility, and maintenance burden; AST behavior must be independently validated. | Not selected. It adds a new supply-chain decision and implementation complexity without removing the need for the restricted policy visitor. |

No approach should call `eval`, `include`, `require`, reflection, application autoloaders, or PHP execution on candidate files. PHP tokenization is not file execution, but the existing token API alone is not a semantic path evaluator.

## 4. Recommended architecture

Use a **dedicated restricted grammar** over bounded candidate-file bytes, with an explicit grammar version tied to the approved Composer generation profile. A tokenizer may use PHP lexical tokenization as a helper only if the parser consumes a fixed token language and never invokes the PHP interpreter on the file. A hand-written byte lexer is also viable; choose one during separately authorized implementation after conformance review.

The parser should have four stages:

1. **File/profile dispatch:** exact relative file path selects an allowed grammar profile (for example, PSR-4 map vs. classmap vs. static initializer). Unknown generated file or profile fails closed.
2. **Lexing and bounded parsing:** parse only the allowed preamble, `return` value, arrays, keys, values, approved symbols, and path-concatenation productions. No statement execution or arbitrary PHP AST evaluation.
3. **Symbolic path evaluation:** bind allowed symbols to fixed candidate-relative roots and concatenate literal path segments as strings. Do not call filesystem or PHP functions to interpret source expressions.
4. **Semantic validation:** normalize each resulting path; enforce candidate containment, ownership, inventory, graph and expected-map equality. Those expected maps depend on Step 2 and a production candidate.

### 4.1 `dirname(__DIR__)` preamble conflict

Observed Composer output declares `$vendorDir = dirname(__DIR__);` and `$baseDir = dirname($vendorDir);`. The task also requires rejecting function calls. These requirements must not be silently reconciled by allowing arbitrary calls.

Recommended bounded rule: general function-call expressions are forbidden. The parser may recognize a **single exact, version-reviewed preamble production** for the relevant generated file profile, with exact statement order and spelling, as a symbolic path binding:

- In `vendor/composer/*.php`, the exact approved `$vendorDir = dirname(__DIR__);` production binds `$vendorDir` to candidate-relative `vendor/`.
- The exact following `$baseDir = dirname($vendorDir);` production binds `$baseDir` to candidate root.
- These strings are never executed. No arguments, alternate callee, extra statement, reassignment, conditional, namespace resolution, or other call is accepted.

This is not general function-call support; it is a fixed grammar production whose meaning is specified directly by the verifier. If the owner/security policy interprets “reject function calls” literally with no such fixed production, then stock Composer files containing this preamble must be rejected and a different approved generated evidence format or build profile is required. Do not weaken the rule locally to obtain a passing result.

## 5. Supported grammar (proposed subset)

The grammar is profile-specific. The following is a design envelope, not yet an implementation acceptance list:

```text
file           := approved_open_tag comments? approved_preamble? return_stmt EOF
return_stmt    := "return" array_expr ";"
array_expr     := "array" "(" entries? ")" | "[" entries? "]"
entries        := entry ("," entry)* ","?
entry          := scalar_key "=>" value
value          := literal | approved_path_expr | array_expr
scalar_key     := quoted_string | approved_integer
literal        := quoted_string | approved_integer | true | false | null
path_expr      := path_atom ("." quoted_path_segment)+
path_atom      := approved_symbol | __DIR__
approved_symbol:= $vendorDir | $baseDir
```

Profile may allow direct literal strings for non-path map values only when that value category is explicitly documented. The `.` operator is allowed only between one approved path atom and one or more constant quoted path segments; no general arithmetic, interpolation, variable-to-variable concatenation except the exact preamble binding, ternary, coalescing, indexing, or operator chaining with other operators.

### 5.1 Literal and string rules

- Accept only single- or double-quoted constant strings with a bounded, explicit escape decoder. Reject interpolation, heredoc/nowdoc, binary/unicode prefixes unless a reviewed profile requires them, invalid escapes, NUL, control characters, and overlong values.
- Numeric keys are accepted only in profiles and positions matching the reviewed generated output. Reject floats, exponents, signs, overflow and numeric ambiguity unless exact Composer vectors demonstrate and authorize them.
- Booleans/null are allowed only in documented value positions; they cannot substitute for paths.
- Comments and whitespace may vary only where the lexer allows them; comments cannot hide statements or change token boundaries.

### 5.2 Arrays and map types

- Support nested arrays with fixed maximum depth, entries, and total decoded bytes. Reject references (`&`), unpacking (`...`), keyed duplicates, duplicate canonicalized mappings, mixed unexpected key/value forms, and unsupported trailing syntax.
- PSR-4 map: string namespace prefix keys; each value is one path string or a numerically indexed ordered list of path expressions.
- PSR-0 map: same bounded structure with separately validated prefix semantics.
- Classmap: class-name string keys to one path expression, plus only explicitly reviewed Composer sentinel keys such as `*` if present in the selected profile. Unknown sentinel conventions reject.
- `autoload.files`: generated identifier keys to path expressions; preserve order and exact keys. Do not derive a key or file list by loading the generated PHP.
- Static loader profile: recognize only exact named fields/array shapes needed to compare PSR-4 prefixes, classmap entries, and eager files with standalone map files. Reject executable methods/statements or unrelated class declarations unless a separate reviewed template identity rule covers them.

### 5.3 Path expression forms

Candidate forms for a reviewed generated profile:

- `$vendorDir . '/vendor-relative/path.php'`
- `$baseDir . '/application-relative/path.php'`
- `__DIR__ . '/../..' . '/vendor/package/path.php'` for `vendor/composer` generated output, with normalization bounded to candidate root.
- A reviewed path atom followed only by constant quoted path segments.

Absolute literal paths, stream wrappers, UNC/drive paths, URI schemes, environment variables, dynamic values, and path expressions containing encoded separators or NUL are forbidden. Whether a path is a file or directory is determined by the metadata category and filesystem checks, not by executing generated code.

## 6. Rejected syntax

Reject without fallback or partial interpretation:

- Any general function/method/static call, including `call_user_func`, `dirname` outside the one exact preamble production, or unknown intrinsic.
- Dynamic variables (`$$name`), variable variables, reassignment, references, globals, superglobals, or unbound variables.
- Constants other than the exact `__DIR__` path atom and grammar literals (`true`, `false`, `null`) in permitted contexts.
- `new`, closures, arrow functions, object/static access, property access, casts, include/require, eval, exit/die, `yield`, `global`, namespace/use declarations, declarations, control flow, assignments/effects outside exact preamble, or PHP tags/content outside the profile.
- Operators other than approved array delimiters/separators and the constrained path concatenation dot.
- String interpolation, heredoc/nowdoc, variable expansion, arbitrary escapes, arithmetic, boolean expressions, ternary, array unpacking, key computation, or nested expressions not listed above.
- Unknown token, Composer output syntax, version profile, generated file, or structure. A new Composer release must not silently expand supported grammar.
- Excessive nesting, bytes, entries, string size, parse time, or recursion.

## 7. Path resolution contract

### 7.1 Symbol binding

Bind symbols based on the fixed candidate-relative location of the generated file, not its contents:

- `__DIR__` for `vendor/composer/<file>` is the lexical candidate-relative directory `vendor/composer`.
- `$vendorDir` is the lexical candidate-relative directory `vendor`.
- `$baseDir` is the candidate root.

Any symbol used without the exact approved binding for that file profile fails `loader_variable_unbound`. Never use host process CWD, repository path, `getcwd()`, environment variables, or a candidate-supplied root to bind it.

### 7.2 Normalization and containment

1. Concatenate only approved literal segments, then normalize `/` and `.`/`..` segments in a purely lexical candidate-relative path model.
2. Reject a path as soon as normalization would move above candidate root. Reject absolute/drive/UNC/URI paths, backslash forms, NUL, alternate streams, empty ambiguous segments, encoded traversal, and unsupported separator conventions.
3. Convert the normalized result to canonical candidate-relative form. Case and Unicode-normalization collision checks use the target platform profile; collisions fail closed.
4. Resolve each path component with no-follow semantics where available. Reject symlinks, Windows junctions/reparse points, and any redirect before reading the target. Final canonical path must remain within the candidate root; string-prefix checks alone are insufficient.
5. Require the expected target type (regular file or directory), expected package/root ownership, inventory membership for files and covered contents, and exact digest binding. Missing, unreadable, unsupported, or unlisted targets fail.
6. Do not inspect paths outside the supplied candidate root to find a replacement target. Recheck identity/digest around reads to the extent supported; residual race guarantees require platform/host evidence.

Absolute paths in generated output are not accepted even if they happen to point inside the local candidate: they are machine-specific and not reproducible evidence.

## 8. Fail-closed contract

| Condition | Required internal disposition |
|---|---|
| Unsupported token, unknown syntax/profile or general call | `loader_syntax_unsupported` |
| Malformed file/grammar or incomplete expression | `loader_metadata_invalid` |
| Unexpected expression or forbidden operator | `loader_expression_forbidden` |
| Missing/ambiguous variable binding | `loader_variable_unbound` |
| Invalid, absolute, traversal or out-of-root path | `loader_path_unsafe` |
| Symlink, junction or reparse redirection | `loader_path_redirected` |
| Duplicate key/prefix/class or case collision | `loader_mapping_ambiguous` |
| Missing target or target absent from inventory | `loader_target_missing` |
| Unexpected target or target owner not in approved graph/profile | `loader_target_unexpected` |
| Read failure/unreadable bytes | `loader_metadata_unavailable` |
| Depth, bytes, entry, string or time bound exceeded | `loader_resource_limit` |

These names are design labels, not existing return codes. Final implementation should map failures to the established generic external error path, without absolute path disclosure. No unknown expression may be skipped, normalized permissively, or accepted because the enclosing artifact is signed. No loader/application bootstrap proceeds after failure.

## 9. Test specifications

No tests were run. Each future test uses a disposable fixture and inert byte files. Include a side-effect marker payload in rejected PHP bytes and assert the marker does not exist, the result is the expected failure class, and Composer/Laravel/bootstrap was not reached. No test needs to execute package PHP.

| Test case | Fixture | Expected outcome |
|---|---|---|
| Valid `$vendorDir` expression | Exact approved preamble and `$vendorDir . '/pkg/src'` | Parse to `vendor/pkg/src`; semantic acceptance still requires Step 2 graph/ownership. |
| Valid `$baseDir` expression | Approved binding and `$baseDir . '/app/Models'` | Parse to candidate-relative `app/Models`; apply approved root path policy. |
| Valid `__DIR__` expression | For map in `vendor/composer`, `__DIR__ . '/..' . '/pkg/file.php'` | Normalize to candidate-relative target beneath root. |
| Valid string concatenation | Approved atom plus multiple constant strings | Deterministic normalized path; no arbitrary expression. |
| Nested approved arrays | Bounded arrays of mapping keys and path lists | Parse exact map shape; preserve list ordering; no duplicate keys. |
| Invalid function call | `system(...)`, arbitrary `dirname(...)`, or method call in map | Reject unsupported/forbidden syntax; side-effect marker absent. |
| Dynamic variable | `$$name` or interpolated variable | Reject; no symbol resolution. |
| Unsupported constant | Candidate-defined or unapproved constant as path base | Reject unapproved constant. |
| Arbitrary PHP expression | Assignment/call/ternary/include in data file | Reject before bootstrap; marker absent. |
| Path traversal | Approved atom concatenated with enough `../` segments to escape root | Reject path escape; outside path not read. |
| Symlink redirection | Mapped component is symlink to outside fixture | Reject redirect without following it. |
| Windows junction redirection | Mapped component is a junction/reparse point to outside fixture | Reject; if runner cannot create it, record skip reason and require capable Windows evidence. |
| Malformed syntax | Truncated array/string, invalid delimiter or token sequence | Deterministic metadata-invalid result. |
| Duplicate mapping | Duplicate namespace/class/key or case-fold collision | Reject ambiguity; no last-write-wins behavior. |
| Oversized metadata | Bytes/entries/depth/string exceed configured bound | Reject resource exhaustion deterministically within bounded resources. |
| Unsupported Composer-generated syntax | New token/form outside profile | Reject until profile and vectors are explicitly reviewed. |

Tests must additionally cover the exact preamble production, wrong order, reassignment, duplicate assignment, wrong file path/profile, unbound `$vendorDir`/`$baseDir`, and string-escape boundary cases. The `dirname(__DIR__)` preamble itself is never executed; a direct grammar test proves symbolic binding only.

## 10. Dependencies and work that can proceed

| Work | Dependency status |
|---|---|
| Compare parser approaches, define bounded grammar, paths, errors, and tests | Independent of selecting the Step 2 semver parser; documented here. |
| Derive exact map expected from root/package declarations | Depends on Step 2 complete dependency closure and approved production manifest/lock/mode. Do not do now. |
| Validate generated maps against installed package graph | Depends on Step 2 graph identity plus production candidate and installed set. |
| Implement tokenizer/grammar and focused tests | Requires separate implementation authorization; test execution separately prohibited here. |
| Verify actual supported Composer output versions | Requires an explicitly approved Composer generation profile and candidate/test fixtures; no Composer run authorized. |
| Establish cross-platform symlink/junction behavior | Requires safe supported-platform fixture runs and likely hosted CI evidence; no CI action authorized. |
| Bind result to signer/attestation | Design can be specified, but trusted hosted result and signer acceptance depend on deferred OD-P04-VERIFIER-04 and separate authorization. |
| Production artifact, signing, host/runtime behavior | Separate protected operations and later evidence; no authorization here. |

The task can progress at design level without parser selection, Step 2 closure, candidate creation, or CI/signer approval. Step 3 cannot be implemented or accepted on that basis. The approved order remains Step 2 → Step 3 → Step 4 source allowlist/assembler → Step 5 provenance → Step 6 integrated candidate → Step 7 P-04 review readiness; P-06 remains at its later R4 position.

## 11. Recommendation and open decisions

Recommend Approach B: a file-profile-specific restricted grammar and symbolic evaluator, with a strict parser version/profile, fixed candidate-root symbol bindings, explicit resource bounds, no general PHP calls, and semantic map comparison only after Step 2.

The exact `dirname(__DIR__)`/`dirname($vendorDir)` generated preamble is a policy point requiring explicit confirmation in implementation review: either accept only those exact non-executed productions as symbolic bindings or reject stock Composer output and require a different approved evidence format. No arbitrary function calls are permitted either way. Do not silently broaden the token allowlist.

Remaining blockers: OD-P04-VERIFIER-02 parser source-integrity decision; Step 2 dependency closure and Runtime-to-Audit-Logs edge mismatch; `inventory_policy_unavailable`; coherent production manifest/lock/installed set and loader; source allowlist/assembler; separate implementation authorization; hosted CI/signer trust and production/host evidence. P04-02C remains NOT ACCEPTED, P-04 NO-GO, P-06 pending.

## 12. References inspected

Read-only inspection date: 2026-11-30.

- `docs/architecture/phase17-generated-composer-loader-verification-specification.md`
- `bootstrap/release_integrity.php` (`validStaticPhpArtifact()`, required/optional artifact lists, production graph checks, path resolver)
- `tests/Unit/ReleaseIntegrityVerifierTest.php` (tampered loader and plugin-reference cases)
- Text-only generated files: `vendor/composer/autoload_psr4.php`, `autoload_namespaces.php`, `autoload_classmap.php`, `autoload_files.php`, `autoload_static.php`, and `installed.php`

No Owner Decision Register, source, test, Composer/Vendor file, CI configuration, candidate, signing material, Trust Set, database, host, or Git history was modified.

### Step 3.2 final contract

The [Final Non-Executing Composer Loader Parser Contract](phase17-generated-loader-static-parser-contract.md) resolves the exact preamble boundary: only the structurally exact `dirname(__DIR__)` and following `dirname($vendorDir)` forms are accepted as symbolic operations; PHP's function is never invoked. Arbitrary calls remain rejected. The contract supersedes the earlier open question about whether to accept these two forms and defines grammar/profile/resource limits and the acceptance matrix. It remains documentation only.
