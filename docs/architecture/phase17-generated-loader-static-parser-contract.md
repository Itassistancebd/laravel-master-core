# Part 17 — P04-02C Step 3.2: Final Non-Executing Composer Loader Parser Contract

**Status:** Documentation contract proposal; implementation and tests are not authorized or claimed.  
**Assessment date:** 2026-11-30  
**Project gates:** P04-02C NOT ACCEPTED; P-04 NO-GO; P-06 pending; plugin activation/execution disabled.

## 1. Decision: exact `dirname()` forms

Accept the following two exact Composer preamble expressions as **symbolic grammar operations**, not PHP calls:

```php
$vendorDir = dirname(__DIR__);
$baseDir = dirname($vendorDir);
```

The parser recognizes their token structure and derives their values from the known candidate-relative location of the file. It never calls PHP's `dirname()` and never evaluates an expression. This bounded allowance is justified by the exact generated preamble observed in the inspected Composer map files and gives those generated path expressions a deterministic interpretation. It is not general function-call support.

The only accepted token sequences, ignoring whitespace and comments between tokens, are:

```text
T_VARIABLE("$vendorDir")  CHAR("=")  T_STRING("dirname")  CHAR("(")  T_DIR("__DIR__")  CHAR(")")  CHAR(";")
T_VARIABLE("$baseDir")    CHAR("=")  T_STRING("dirname")  CHAR("(")  T_VARIABLE("$vendorDir")  CHAR(")")  CHAR(";")
```

They must appear in this order, once each, at the start of a file profile that declares the preamble. No extra argument, nested call, alternate callee, namespace-qualified name, reassignment, alternate variable, parenthesized alteration, or intervening statement is accepted. A file profile may declare that the preamble is absent; a partial preamble is invalid. The parser treats the recognized token production as an intrinsic rule and does not dispatch to a PHP function.

## 2. Symbolic path model

For a candidate root `R` and a loader file physically located at `R/vendor/composer/<name>.php`, bind symbols as canonical relative paths:

| Symbol | Candidate-bound value | Derivation |
|---|---|---|
| `__DIR__` | `vendor/composer` | Fixed from the canonical relative path of the parsed file. |
| `$vendorDir` | `vendor` | Symbolic `dirname(__DIR__)`: remove one path component from `vendor/composer`. |
| `$baseDir` | candidate root `.` | Symbolic `dirname($vendorDir)`: remove one path component from `vendor`. |

These are path tuples, not host absolute paths. `R` is established independently by the release verifier. The candidate bytes cannot redefine `R`, use current working directory, environment variables, or an absolute machine path. A generated map in another location must have its own reviewed profile and binding; it cannot inherit these symbols by filename resemblance.

Path expressions are constructed by concatenating an approved symbol or `__DIR__` with constant quoted path segments. Normalize separators and `.`/`..` lexically. Reject any path that escapes `R`, any absolute/drive/UNC/URI/stream path, backslash or alternate-separator ambiguity, NUL, empty ambiguous segment, encoded traversal, or platform-specific alternate stream. Absolute paths fail even if they point inside the current machine's candidate because they are nonportable and unauthenticated by the grammar.

After lexical normalization, resolve each component beneath the canonical candidate root without following redirection. Reject symlinks, Windows junctions/reparse points, mount redirection where detectable, case-fold collisions, Unicode normalization collisions, missing/unreadable targets, special files, unlisted files, and package-ownership mismatch. A string-prefix test alone is not containment evidence. File targets must be regular inventoried artifacts with matching digests; directory targets must be approved owned directories whose covered files are inventoried.

Evaluation output is a deterministic data structure: grammar/profile ID, source artifact path and digest, sorted canonical map keys where key order is semantically irrelevant, preserved value-list order where Composer semantics require it, normalized candidate-relative paths, ownership and inventory references, and a result code. Duplicate or ambiguous data never uses last-write-wins behavior.

## 3. Complete accepted grammar

This is a restricted grammar for a reviewed Composer output profile, not a PHP grammar. Token names below are conceptual lexical classes; a future lexer must normalize PHP-version-specific token IDs and verify their exact source text. EOF is mandatory. No `?>`, inline HTML, or bytes after the parsed structure are accepted except explicitly allowed whitespace/comments.

### 3.1 File envelope and preamble

```text
file          := OPEN_TAG trivia* preamble? trivia* return_map EOF
preamble      := vendor_binding trivia* base_binding
vendor_binding:= VARIABLE("$vendorDir") "=" DIRNAME "(" DIR_MAGIC ")" ";"
base_binding  := VARIABLE("$baseDir") "=" DIRNAME "(" VARIABLE("$vendorDir") ")" ";"
return_map    := "return" trivia* array_expr ";"
```

The two `DIRNAME` productions above are the only call-shaped syntax in the accepted grammar and are handled symbolically as specified in §1. If either assignment exists, both must exist in exact order. A recognized map profile must explicitly state whether its generated preamble is expected. No arbitrary code may precede or follow the return map.

### 3.2 Expressions, literals, and arrays

```text
array_expr    := "array" "(" entries? ")" | "[" entries? "]"
entries       := entry ("," entry)* ","?
entry         := scalar_key "=>" value | value
value         := scalar | path_expr | array_expr
scalar_key    := quoted_string | bounded_integer
scalar        := quoted_string | bounded_integer | true | false | null
path_expr     := path_atom ("." quoted_path_segment)+
path_atom     := SYMBOL_VENDOR | SYMBOL_BASE | DIR_MAGIC
```

- Strings are constant single- or double-quoted literals decoded by a bounded escape decoder. No interpolation, heredoc/nowdoc, binary prefix, NUL, control characters, invalid escape, or over-limit string is accepted.
- Integer values are allowed only in explicitly defined positions such as generated prefix lengths. Decimal digits only; no sign, exponent, float, overflow, or alternate numeric base.
- Booleans/null are accepted only in a profile field that defines them; they cannot be path values.
- Arrays may use the exact `array(...)` or `[...]` forms. References, unpacking, computed keys, mixed shapes not declared by the profile, and duplicate keys reject.
- Concatenation is only `path_atom . quoted_path_segment` repeated up to the configured fragment limit. There is no variable-to-variable concatenation except the exact preamble grammar, and no other operator.

### 3.3 Metadata profiles

Each generated file has a separate profile; no shared assumption that files have identical structure:

| Profile | Accepted structures | Semantic use |
|---|---|---|
| `autoload_psr4.php` | Returned map: namespace string key to one path expression or ordered list of path expressions. | Exact equality to canonical PSR-4 model derived from root/package production `autoload` after Step 2. |
| `autoload_namespaces.php` | If present, returned PSR-0 map with the same bounded key/path-list shapes. | Exact equality to canonical PSR-0 model; presence/absence must match inventory declaration. |
| `autoload_classmap.php` | Returned map: valid class identifier or profile-approved sentinel key to one path expression. | Exact equality to the approved classmap model; target ownership, uniqueness, type and inventory membership checked. No unknown sentinel is accepted. |
| `autoload_files.php` | Returned map: exact generated identifier string key to path expression, preserving order. | Exact equality to the approved effective `autoload.files` list from the exact installed graph. Files remain data during verification. |
| `autoload_static.php` | Recognized Composer class envelope and only the named static array-property initializers for files, prefix lengths, PSR-4 directories, namespaces and classmap, each using the corresponding restricted value grammar. | Compare each static representation to standalone maps and Step 2 graph. Unknown property, method body, statement, or class code fails this metadata profile. |

The parser does **not** execute or broadly parse behavior-bearing files such as `autoload_real.php`, `ClassLoader.php`, `platform_check.php`, `vendor/autoload.php`, or Laravel bootstrap caches. Those must be handled by a separately approved exact generated-template/source identity policy, inventory binding, and static review; merely signing their bytes does not establish their semantic safety. If such a policy is absent, the candidate cannot pass the complete generated-loader gate. This contract does not invent template hashes.

### 3.4 `autoload_static.php` envelope

The supported static profile permits only the exact reviewed namespace/class declaration envelope and public static property declarations for the named map arrays. Initializers are `array_expr` values under §3.2. Class name and property names are profile-checked. No method, function, property access, call, control flow, assignment effect, inheritance, trait, attribute, import, or arbitrary class member is accepted by this metadata parser. Since actual Composer output may include initializer methods in addition to arrays, a version/profile whose file does so is unsupported unless a separate exact template identity rule is approved; do not expand this grammar automatically.

## 4. Explicitly rejected syntax

Reject arbitrary function calls; any `dirname` form beyond the two exact productions; dynamic variables; arbitrary or namespaced constants; object creation; method/property/static access; include/require/eval/exit; closure/arrow function; arbitrary assignment; conditional/loop/exception/declaration; unknown PHP tags or inline HTML; interpolation/heredoc; unknown operators; variable or computed array keys; references/unpacking; unknown map fields; syntax not assigned to a file profile; missing symbol binding; absolute/out-of-root paths; path escape; redirection; duplicate/case/Unicode ambiguity; missing/unexpected target; unreadable bytes; and resource limit exhaustion.

Unsupported Composer versions or output forms fail closed. The parser does not skip unknown statements, strip code, sanitize files, or accept an artifact because its enclosing signature verifies.

## 5. Resource and determinism limits

Initial hard limits for the proposed profile are:

- Maximum input file size: **8 MiB**.
- Maximum lexer tokens: **1,000,000** per file.
- Maximum nested array depth: **32**.
- Maximum total array entries: **250,000** per file.
- Maximum decoded string length: **4,096 bytes**.
- Maximum path concatenation fragments: **64** per expression.
- Maximum total evaluated paths: **250,000** per file.
- Parser must be linear in token count except bounded path normalization; no recursion beyond the array-depth cap.

Exceeding any limit returns a deterministic resource-limit failure. These are proposed hard profile limits, not measured guarantees for every Composer release. A supported candidate that exceeds them is rejected until evidence and a separately reviewed contract revision justify different bounds. Wall-clock watchdogs may protect the process but are not used as a nondeterministic acceptance rule.

## 6. Exact symbolic results and path behavior

| Expression | Accepted? | Symbolic result for map under `R/vendor/composer/` |
|---|---|---|
| `dirname(__DIR__)` in exact `$vendorDir` binding | Yes, structural intrinsic only | `R/vendor` |
| `dirname($vendorDir)` in exact `$baseDir` binding after vendor binding | Yes, structural intrinsic only | `R` |
| `$vendorDir . '/acme/lib/src'` | Yes | `R/vendor/acme/lib/src` |
| `$baseDir . '/app/Models'` | Yes | `R/app/Models` |
| `__DIR__ . '/..' . '/acme/lib/file.php'` | Yes | `R/vendor/acme/lib/file.php` |
| `dirname(__DIR__, 2)`, `other(__DIR__)`, nested/alternate calls | No | None; fail closed |
| `'/absolute/path'`, `C:\\path`, `\\\\server\\share` | No | None; fail closed |

Windows processing must use canonical candidate-relative `/` paths internally. Drive letters, UNC roots, backslashes, alternate data streams and device paths are rejected in metadata. Filesystem case-insensitivity/case collisions and reparse points must be checked using Windows-native semantics; junctions are treated as redirection and rejected. Linux symlink and mount behavior needs its own platform evidence. No platform behavior is inferred from another OS.

## 7. Acceptance matrix (16 Step 3.1 cases plus both `dirname()` cases)

Every future test uses inert disposable bytes, asserts the expected internal result, and verifies a side-effect marker was not created and bootstrap/autoload was not reached. None executes candidate PHP. Positive map tests cannot claim production acceptance without Step 2 graph and candidate evidence.

| # | Case | Accepted syntax / fixture | Expected result | Security rationale |
|---:|---|---|---|---|
| 1 | Valid `$vendorDir` expression | Exact preamble; `$vendorDir . '/pkg/src'` | Symbolically `R/vendor/pkg/src`; then validate owner/inventory | Binds only a fixed candidate-relative symbol. |
| 2 | Valid `$baseDir` expression | Exact two-binding preamble; `$baseDir . '/app/Models'` | Symbolically `R/app/Models` | Base is derived from candidate root, not process CWD. |
| 3 | Valid `__DIR__` expression | `__DIR__ . '/..' . '/pkg/file.php'` in approved file profile | Normalized candidate-relative file path | Literal segments only; escape check follows normalization. |
| 4 | Valid concatenation | One approved atom plus constant quoted segments | Deterministic normalized path | No arbitrary operator or expression execution. |
| 5 | Nested approved arrays | Bounded PSR-4 prefix/list arrays | Parsed profile data, ordering preserved | Structural depth and type constraints prevent ambiguity. |
| 6 | Invalid function call | `system(...)`, arbitrary `dirname(...)`, method call | Reject `loader_expression_forbidden` | No function dispatch, even when source appears harmless. |
| 7 | Dynamic variable | `$$name`, variable interpolation | Reject syntax | Candidate cannot choose a symbol binding dynamically. |
| 8 | Unsupported constant | `ROOT_DIR` or namespaced constant as base | Reject unapproved constant | No candidate-defined/environment-dependent values. |
| 9 | Arbitrary PHP expression | Ternary, assignment, include, side-effect call | Reject; marker absent | No PHP evaluation or control flow. |
| 10 | Path traversal | Concatenation normalizes above `R` | Reject `loader_path_unsafe`; outside target not read | Root containment is mandatory after normalization. |
| 11 | Symlink redirection | Path component is symlink to outside fixture | Reject `loader_path_redirected` | Do not follow external redirection. |
| 12 | Windows junction redirection | Path component is junction/reparse point | Reject `loader_path_redirected`; incapable runner records skip and needs capable-runner evidence | Reparse paths cannot redirect metadata inspection. |
| 13 | Malformed syntax | Truncated string/array or invalid token sequence | Reject `loader_metadata_invalid` | No recovery parsing. |
| 14 | Duplicate mapping | Duplicate key/prefix/class or case-fold collision | Reject `loader_mapping_ambiguous` | No last-write-wins semantics. |
| 15 | Oversized metadata | File/token/depth/entry/string/path cap exceeded | Reject `loader_resource_limit` | Bounds memory and parser work deterministically. |
| 16 | Unsupported Composer syntax | New generated statement or token outside profile | Reject `loader_syntax_unsupported` | Requires explicit profile and vector review. |
| 17 | Exact `dirname(__DIR__)` | Exact `$vendorDir` binding token sequence only | Symbolic `R/vendor`; prove no function execution | Recognize one deterministic structural operation. |
| 18 | Exact `dirname($vendorDir)` | Exact `$baseDir` binding after exact vendor binding | Symbolic `R`; prove no function execution | Input symbol is explicitly bound and root-bounded. |

Additional boundary tests required before implementation acceptance: missing/reordered/duplicate preamble; extra/alternate/nested arguments; reassignment; wrong loader location/profile; unbound variables; invalid escape; Unicode/case collision; unreadable input; missing/unexpected target; stale candidate digest; static map disagreement; and actual generated-output vectors for each explicitly supported Composer profile. All remain unrun.

## 8. Composer version compatibility

This is a grammar design for the **observed family of generated map forms** in the inspected local Composer-generated files: `autoload_psr4.php`, `autoload_namespaces.php`, `autoload_classmap.php`, `autoload_files.php`, and selected inert static map properties in `autoload_static.php`. It is not evidence of complete compatibility with a named Composer version, every Composer release, every optimization mode, or every generated file template.

No production Composer generation version/profile has been approved or exercised for this contract. No Composer command was run. `autoload_real.php`, `ClassLoader.php`, `platform_check.php`, executable `vendor/autoload.php`, and Laravel cache code require a distinct exact-template/source-identity policy; the map grammar does not accept their general PHP behavior. Any unknown format, method/member shape, token, optimizer output, or version difference fails closed and requires explicit grammar review, approved vectors, and separately authorized implementation/testing. Do not claim universal compatibility.

## 9. Fail-closed behavior

Unsupported token/expression/function, malformed syntax, missing binding, invalid path, candidate escape, symlink/junction/reparse, duplicate/collision, missing/unexpected target, unreadable data, stale or mismatched identity, unsupported version profile, and resource exhaustion all produce deterministic internal rejection. Do not skip fields, substitute empty maps, canonicalize ambiguous input, continue to application bootstrap, or expose absolute paths in external errors. Exact error codes proposed here are design labels and must be mapped through the existing generic failure interface at implementation time.

## 10. Dependencies and authorization

- This grammar/path design can be documented without selecting the Step 2 Composer semver parser, but its eventual parser implementation and conformance evidence require separate authorization.
- Deriving expected production maps requires Step 2 dependency closure, the exact approved manifest/lock/mode, installed set, and real candidate. Do not implement closure or invent expected maps here.
- Production loader generation and Composer-version compatibility require separately authorized Composer/build operations; none occurred.
- CI/Linux/Windows host evidence and attestation trust depend on separate CI/signer authorization; OD-P04-VERIFIER-04 remains deferred.
- Candidate assembly, signing/Trust Set, deployment, permissions, DB/migration, activation/execution, and Git operations remain unauthorized.

R4/internal order remains Step 2 dependency closure → Step 3 generated loader verification → Step 4 source allowlist/assembler → Step 5 provenance/reproducibility → Step 6 integrated candidate → Step 7 P-04 review readiness; P-06 remains at its later approved position. `inventory_policy_unavailable` must not be bypassed.

## 11. References inspected

Read-only inspection date: 2026-11-30.

- `docs/architecture/phase17-generated-composer-loader-verification-specification.md`
- `docs/architecture/phase17-generated-loader-static-parser-design.md`
- `bootstrap/release_integrity.php` (`validStaticPhpArtifact()`, map checks and candidate-root resolution)
- `tests/Unit/ReleaseIntegrityVerifierTest.php` (loader tamper/plugin-reference and non-execution assertions)
- Text-only files: `vendor/composer/autoload_psr4.php`, `autoload_namespaces.php`, `autoload_classmap.php`, `autoload_files.php`, `autoload_static.php`, and `autoload_real.php`.

No Owner Decision Register entry, source/test, Composer/Vendor file, generated artifact, CI, key, Trust Set, database, host, or Git history changed.
