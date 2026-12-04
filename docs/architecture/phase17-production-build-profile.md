# Part 17 Production Build Profile — Read-Only Assessment

**Assessment date:** 2026-11-30  

**Decision boundary:** Read-only inspection; no build or protected operation authorized.  

**Disposition:** Proposed profile only. No production candidate exists; P04-02C is **NOT ACCEPTED**, P-04 is **NO-GO**.

## Evidence labels

- **VERIFIED FACT** means directly read from the current repository, lock, installed metadata, package manifests, or verifier.

- **PROPOSED DESIGN** is a profile for owner review; it is not authorization to execute.

- **UNKNOWN / OWNER DECISION REQUIRED** identifies information the current evidence cannot establish.

- The root `composer.json` and `composer.lock` have pre-existing working-tree modifications. This assessment read their current contents without editing them. The versions and counts below describe that current checkout only.

## 1. Dependency sources and current graph

**VERIFIED FACT:** The root project manifest is the direct dependency policy source. `composer.lock` fixes resolved identities and versions in separate `packages` and `packages-dev` arrays. The installed snapshot is `vendor/composer/installed.json`; generated autoload evidence is in `vendor/composer/autoload_{classmap,files,namespaces,psr4}.php`, `autoload_real.php`, `autoload_static.php`, `ClassLoader.php`, `platform_check.php`, and Composer's installed metadata. This review read those files and manifests; it did not invoke Composer.

Current snapshot: **111** lock `packages` entries + **36** `packages-dev` entries = **147**; **147** installed entries; **0** missing or version-mismatched installed/locked identities; `installed.json` reports `dev: true`. `packages` is the current lock's non-dev partition and is a candidate input only, not owner approval of a production selection or proof that the current Vendor tree is a production install. The complete per-package snapshot is in the appendix below.

Core package requirement comparison found one substantive source-to-lock discrepancy: the workspace Runtime manifest requires `example/laravel-master-core-audit-logs:^0.1.0`, while both its lock entry and installed package metadata omit that edge. Audit Logs is separately a root requirement, so it is present in this checkout; that does not make the Runtime package metadata coherent. The other 11 Core package `require` sets match their lock records after order-independent comparison. Ten installed Core library manifests are byte-identical to their workspace manifests; the main metapackage has no installed `composer.json`, and Runtime's installed manifest also omits the source edge. This is a verified graph-consistency gap, not evidence of why it arose. Do not build from this snapshot or repair it without the controlled Composer/Vendor authorization.

Generated autoload metadata was inspected as text, not executed. The current `autoload_psr4.php` includes root `Tests\\`, test namespace mappings for all 10 Core libraries, and Project Generator source/test mappings. `autoload_files.php` includes dev packages such as Mockery, Collision, PHPUnit, and PsySH as well as framework/runtime functions. This is consistent with the recorded `dev:true` installed tree and is not production loader evidence. The production loader set must be generated from the approved manifest/mode and semantically checked against that exact graph; no such set exists.

Root direct `require` is: PHP `^8.2`; the Master Core metapackage and 10 Core libraries plus the Runtime package (all `^0.1.0`); `laravel/framework ^12.0`; and `laravel/tinker ^2.10.1`. Root `require-dev` contains Faker, Pail, Pint, Sail, Mockery, Collision, PHPUnit and the Project Generator, with constraints as currently recorded in root `composer.json`. The Composer lock records the exact observed package versions in the appendix; no version is proposed beyond those observed identities.

The 12 Core package manifests were inspected. They declare PHP/framework requirements and internal edges: Auth requires Foundation, Fortify, Sanctum; User Management requires Foundation and Auth; Roles Permissions requires Foundation and User Management; Notifications requires Foundation and Roles Permissions; System Health requires Foundation and Roles Permissions; Settings, Module Manager, Audit Logs, CRUD Engine, Foundation and the Core metapackage have the requirements shown in their checked-in package manifests; Runtime requires Audit Logs. These package manifests provide direct edges, while the appendix's consumer column represents the transitive closure over the current lock requirements. A package's appearance in this graph does not establish it is approved for the eventual production artifact.

### Production dependency inventory

For each installed package, the table records observed installed and locked version, lock partition, direct and transitive Core package consumers from current `require` edges, whether its installed package `composer.json` has non-empty `scripts`, Composer/plugin autoload markers, and `autoload.files` presence. `Yes` in `autoload.files` describes ordinary package autoload metadata, not a finding that the package is a Composer plugin. `Unknown` means package metadata was unavailable for direct inspection. “Candidate non-dev” and “dev-only candidate” are labels from the current lock partition, not approved removal/addition decisions. The final production inclusion status remains **UNAPPROVED** for every row until an explicit production profile and build inputs are approved.

Consumer abbreviations: `mc` Core metapackage; `audit` Audit Logs; `auth` Auth; `crud` CRUD Engine; `foundation` Foundation; `health` System Health; `modules` Module Manager; `notify` Notifications; `roles` Roles Permissions; `runtime` Plugin Runtime; `settings` Settings; `users` User Management. “None identified” means no transitive path from the inspected Core package manifests was found; the root development tool may still be directly required in `require-dev`.

| Package | Installed = locked version | Lock partition | Direct Core consumers | Transitive Core consumers | Package scripts | Plugin/autoload marker | `autoload.files` | Production artifact status |
|---|---|---|---|---|---|---|---|---|
| bacon/bacon-qr-code | v3.1.1 = v3.1.1 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| brick/math | 0.14.8 = 0.14.8 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| carbonphp/carbon-doctrine-types | 3.2.1 = 3.2.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| dasprid/enum | 1.0.7 = 1.0.7 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| dflydev/dot-access-data | v3.0.3 = v3.0.3 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| doctrine/deprecations | 1.2.0 = 1.2.0 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| doctrine/inflector | 2.1.1 = 2.1.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| doctrine/lexer | 3.0.3 = 3.0.3 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| dragonmantank/cron-expression | v3.6.1 = v3.6.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| egulias/email-validator | 4.0.4 = 4.0.4 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| example/laravel-master-core | 0.1.0 = 0.1.0 | packages | none | none | Unknown | Unknown | Unknown | non-dev candidate; unapproved |
| example/laravel-master-core-audit-logs | 0.1.0 = 0.1.0 | packages | runtime | none | No | No | No | non-dev candidate; unapproved |
| example/laravel-master-core-auth | 0.1.0 = 0.1.0 | packages | users | health, notify, roles | No | No | No | non-dev candidate; unapproved |
| example/laravel-master-core-crud-engine | 0.1.0 = 0.1.0 | packages | none | none | No | No | No | non-dev candidate; unapproved |
| example/laravel-master-core-foundation | 0.1.0 = 0.1.0 | packages | auth, health, mc, modules, notify, roles, settings, users | none | No | No | No | non-dev candidate; unapproved |
| example/laravel-master-core-module-manager | 0.1.0 = 0.1.0 | packages | none | none | No | No | No | non-dev candidate; unapproved |
| example/laravel-master-core-notifications | 0.1.0 = 0.1.0 | packages | none | none | No | No | No | non-dev candidate; unapproved |
| example/laravel-master-core-project-generator | 0.1.0 = 0.1.0 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| example/laravel-master-core-roles-permissions | 0.1.0 = 0.1.0 | packages | health, notify | none | No | No | No | non-dev candidate; unapproved |
| example/laravel-master-core-settings | 0.1.0 = 0.1.0 | packages | none | none | No | No | No | non-dev candidate; unapproved |
| example/laravel-master-core-system-health | 0.1.0 = 0.1.0 | packages | none | none | No | No | No | non-dev candidate; unapproved |
| example/laravel-master-core-user-management | 0.1.0 = 0.1.0 | packages | roles | health, notify | No | No | No | non-dev candidate; unapproved |
| fakerphp/faker | v1.24.1 = v1.24.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| filp/whoops | 2.19.3 = 2.19.3 | packages-dev | none | none | Yes | No | No | dev-only candidate; unapproved |
| fruitcake/php-cors | v1.4.0 = v1.4.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| graham-campbell/result-type | v1.2.0 = v1.2.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| guzzlehttp/guzzle | 7.16.1 = 7.16.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| guzzlehttp/promises | 2.6.0 = 2.6.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| guzzlehttp/psr7 | 2.13.2 = 2.13.2 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| guzzlehttp/uri-template | v1.0.11 = v1.0.11 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| hamcrest/hamcrest-php | v3.0.0 = v3.0.0 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| itassistance-bd/laravel-master-core-plugin-runtime | 0.1.0 = 0.1.0 | packages | none | none | No | No | No | non-dev candidate; unapproved |
| laravel/fortify | v1.42.0 = v1.42.0 | packages | auth | health, notify, roles, users | Yes | No | No | non-dev candidate; unapproved |
| laravel/framework | v12.71.0 = v12.71.0 | packages | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | none | No | No | Yes | non-dev candidate; unapproved |
| laravel/pail | v1.3.0 = v1.3.0 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| laravel/passkeys | v0.2.1 = v0.2.1 | packages | none | auth, health, notify, roles, users | Yes | No | No | non-dev candidate; unapproved |
| laravel/pint | v1.32.3 = v1.32.3 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| laravel/prompts | v0.3.27 = v0.3.27 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| laravel/sail | v1.69.0 = v1.69.0 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| laravel/sanctum | v4.4.0 = v4.4.0 | packages | auth | health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| laravel/serializable-closure | v2.2.0 = v2.2.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| laravel/tinker | v2.11.1 = v2.11.1 | packages | none | none | No | No | No | non-dev candidate; unapproved |
| league/commonmark | 2.10.7 = 2.10.7 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| league/config | v1.2.0 = v1.2.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| league/flysystem | 3.36.0 = 3.36.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| league/flysystem-local | 3.35.3 = 3.35.3 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| league/mime-type-detection | 1.17.0 = 1.17.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| league/uri | 7.10.0 = 7.10.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| league/uri-interfaces | 7.10.0 = 7.10.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| mockery/mockery | 1.6.15 = 1.6.15 | packages-dev | none | none | Yes | No | Yes | dev-only candidate; unapproved |
| monolog/monolog | 3.12.1 = 3.12.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| myclabs/deep-copy | 1.14.0 = 1.14.0 | packages-dev | none | none | No | No | Yes | dev-only candidate; unapproved |
| nesbot/carbon | 3.15.1 = 3.15.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| nette/schema | v1.4.0 = v1.4.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| nette/utils | v4.1.6 = v4.1.6 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| nikic/php-parser | v5.9.0 = v5.9.0 | packages | none | none | No | No | No | non-dev candidate; unapproved |
| nunomaduro/collision | v8.9.6 = v8.9.6 | packages-dev | none | none | Yes | No | Yes | dev-only candidate; unapproved |
| nunomaduro/termwind | v2.4.1 = v2.4.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | Yes | non-dev candidate; unapproved |
| paragonie/constant_time_encoding | v3.1.4 = v3.1.4 | packages | none | auth, health, notify, roles, users | Yes | No | No | non-dev candidate; unapproved |
| phar-io/manifest | 2.0.4 = 2.0.4 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| phar-io/version | 3.2.1 = 3.2.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| phpdocumentor/reflection-common | 2.2.1 = 2.2.1 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| phpdocumentor/reflection-docblock | 6.0.3 = 6.0.3 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| phpdocumentor/type-resolver | 2.1.0 = 2.1.0 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| phpoption/phpoption | 1.10.0 = 1.10.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| phpstan/phpdoc-parser | 2.4.1 = 2.4.1 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| phpunit/php-code-coverage | 11.0.12 = 11.0.12 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| phpunit/php-file-iterator | 5.1.1 = 5.1.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| phpunit/php-invoker | 5.0.1 = 5.0.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| phpunit/php-text-template | 4.0.1 = 4.0.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| phpunit/php-timer | 7.0.1 = 7.0.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| phpunit/phpunit | 11.5.57 = 11.5.57 | packages-dev | none | none | No | No | Yes | dev-only candidate; unapproved |
| pragmarx/google2fa | v9.1.0 = v9.1.0 | packages | none | auth, health, notify, roles, users | Yes | No | No | non-dev candidate; unapproved |
| psr/clock | 1.0.0 = 1.0.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| psr/container | 2.0.2 = 2.0.2 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| psr/event-dispatcher | 1.0.0 = 1.0.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| psr/http-client | 1.0.3 = 1.0.3 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| psr/http-factory | 1.1.0 = 1.1.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| psr/http-message | 2.0 = 2.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| psr/log | 3.0.2 = 3.0.2 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| psr/simple-cache | 3.0.0 = 3.0.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| psy/psysh | v0.12.24 = v0.12.24 | packages | none | none | No | No | Yes | non-dev candidate; unapproved |
| ralouphie/getallheaders | 3.0.3 = 3.0.3 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| ramsey/collection | 2.1.1 = 2.1.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | No | non-dev candidate; unapproved |
| ramsey/uuid | 4.9.4 = 4.9.4 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | Yes | No | Yes | non-dev candidate; unapproved |
| sebastian/cli-parser | 3.0.2 = 3.0.2 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/code-unit | 3.0.3 = 3.0.3 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/code-unit-reverse-lookup | 4.0.1 = 4.0.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/comparator | 6.3.3 = 6.3.3 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/complexity | 4.0.1 = 4.0.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/diff | 6.0.2 = 6.0.2 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/environment | 7.2.1 = 7.2.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/exporter | 6.3.2 = 6.3.2 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/global-state | 7.0.2 = 7.0.2 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/lines-of-code | 3.0.1 = 3.0.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/object-enumerator | 6.0.1 = 6.0.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/object-reflector | 4.0.1 = 4.0.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/recursion-context | 6.0.3 = 6.0.3 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/type | 5.1.3 = 5.1.3 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| sebastian/version | 5.0.2 = 5.0.2 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| spomky-labs/cbor-php | 3.4.2 = 3.4.2 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| spomky-labs/pki-framework | 1.6.3 = 1.6.3 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| staabm/side-effects-detector | 1.0.5 = 1.0.5 | packages-dev | none | none | Yes | No | No | dev-only candidate; unapproved |
| symfony/clock | v8.1.9 = v8.1.9 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/console | v7.4.23 = v7.4.23 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/css-selector | v8.1.10 = v8.1.10 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/deprecation-contracts | v3.8.1 = v3.8.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/error-handler | v7.4.22 = v7.4.22 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/event-dispatcher | v8.1.5 = v8.1.5 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/event-dispatcher-contracts | v3.8.1 = v3.8.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/finder | v7.4.23 = v7.4.23 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/http-foundation | v7.4.23 = v7.4.23 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/http-kernel | v7.4.23 = v7.4.23 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/mailer | v7.4.22 = v7.4.22 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/mime | v7.4.22 = v7.4.22 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/polyfill-ctype | v1.37.0 = v1.37.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/polyfill-intl-grapheme | v1.43.3 = v1.43.3 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/polyfill-intl-idn | v1.43.0 = v1.43.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/polyfill-intl-normalizer | v1.43.0 = v1.43.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/polyfill-mbstring | v1.43.3 = v1.43.3 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/polyfill-php80 | v1.43.0 = v1.43.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/polyfill-php81 | v1.38.1 = v1.38.1 | packages | none | auth, health, notify, roles, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/polyfill-php83 | v1.43.0 = v1.43.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/polyfill-php84 | v1.43.0 = v1.43.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/polyfill-php85 | v1.43.0 = v1.43.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/polyfill-time | v1.42.0 = v1.42.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/polyfill-uuid | v1.43.0 = v1.43.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/process | v7.4.22 = v7.4.22 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/property-access | v8.1.11 = v8.1.11 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| symfony/property-info | v8.1.11 = v8.1.11 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| symfony/routing | v7.4.23 = v7.4.23 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/serializer | v8.1.11 = v8.1.11 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| symfony/service-contracts | v3.8.1 = v3.8.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/string | v8.1.10 = v8.1.10 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/translation | v8.1.11 = v8.1.11 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/translation-contracts | v3.8.1 = v3.8.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/type-info | v8.1.11 = v8.1.11 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| symfony/uid | v7.4.21 = v7.4.21 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| symfony/var-dumper | v7.4.22 = v7.4.22 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | Yes | non-dev candidate; unapproved |
| symfony/yaml | v8.1.11 = v8.1.11 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| theseer/tokenizer | 1.3.1 = 1.3.1 | packages-dev | none | none | No | No | No | dev-only candidate; unapproved |
| tijsverkoyen/css-to-inline-styles | v2.4.0 = v2.4.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| vlucas/phpdotenv | v5.8.0 = v5.8.0 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| voku/portable-ascii | 2.1.1 = 2.1.1 | packages | none | audit, auth, crud, foundation, health, mc, modules, notify, roles, runtime, settings, users | No | No | No | non-dev candidate; unapproved |
| web-auth/cose-lib | 4.8.2 = 4.8.2 | packages | none | auth, health, notify, roles, users | Yes | No | No | non-dev candidate; unapproved |
| web-auth/webauthn-lib | 5.3.12 = 5.3.12 | packages | none | auth, health, notify, roles, users | No | No | No | non-dev candidate; unapproved |
| webmozart/assert | 2.5.0 = 2.5.0 | packages | none | auth, health, notify, roles, users | Yes | No | No | non-dev candidate; unapproved |

## 2. Production Build Profile proposal

### A. Artifact structure

**PROPOSED DESIGN:** Produce one complete Laravel application release root. It includes the application entrypoints and source/configuration required by the canonical architecture (`artisan`, `app/`, `bootstrap/`, `config/`, `public/index.php`, `resources/`, `routes/`, and other approved application files), the approved Core and Runtime packages under `vendor/`, coherent production Composer manifest and lock, the complete `vendor/` tree, generated Composer loader metadata, required bootstrap files, and the canonical signed release manifest at `bootstrap/release-manifest.json`.

The application release must not be treated as a raw copy of this monorepo. Core/Runtime implementation is expected through the verified installed package set under `vendor/`; exact application-owned source paths and any package source exports must be enumerated in an approved application release profile. The current root `.gitattributes` has only three application-root export-ignore entries. The Runtime `.gitattributes` defines a package-local distribution filter, but `prepareProductionArtifact()` performs a filesystem copy and does not apply nested package `.gitattributes` filters. It excludes only its explicit roots/files and copies other supported regular files. A raw repository-root preparation would therefore retain nested package test/source trees and other supported development files; no application-wide source allowlist/build assembler currently proves their exclusion.

The existing verifier contract requires `artisan`, `bootstrap/app.php`, `bootstrap/release_integrity.php`, `composer.json`, `composer.lock`, `public/index.php`, `vendor/autoload.php`, `vendor/composer/installed.json`, `autoload_real.php`, `autoload_static.php`, `ClassLoader.php`, `platform_check.php`, `autoload_classmap.php`, `autoload_files.php`, and `autoload_psr4.php`. `autoload_namespaces.php` and the listed bootstrap caches are optional but must be signed if present and declared absent if missing. Supported regular files are inventoried. `.env*`, links/reparse points, unsupported paths/types, unapproved bootstrap caches, and excluded roots/files fail closed. Exact exclusions are defined in the canonical architecture and `prepareProductionArtifact()` contract; Runtime package `.gitattributes` applies only to the Runtime package export, not the whole Laravel application.

Routes verified in this checkout are `routes/web.php` and `routes/console.php`; route inclusion is by the complete approved application tree, not a guessed file allowlist. No plugin activation/execution is permitted by this packaging profile.

### B. Dependency policy

**VERIFIED FACT:** The current root manifest has eight non-empty script event sections and two `allow-plugins` grants (`pestphp/pest-plugin` and `php-http/discovery`, both true). Those two grant targets are not present in current installed metadata or lock. Current installed metadata contains zero packages whose installed package manifest type is `composer-plugin`; this does not cure the root allowlist violation.

**VERIFIED FACT / BLOCKER:** Twenty-four installed vendor package manifests contain non-empty `scripts` sections (20 are in lock `packages`; 4 are in `packages-dev`). These are dependency package manifest entries, not root script events. Composer normally executes scripts from the root package, and these vendor entries were not invoked. However OD-P04-COMPOSER-01 literally says production release artifacts contain no Composer scripts. The current verifier validates the root production manifest and graph but does not establish that all vendored package `composer.json` files are free of script definitions. Until the Owner confirms whether the deny-all artifact rule covers only the root manifest's executable scripts or also inert script declarations embedded in vendor package manifests, production artifact policy compliance is **FAIL / BLOCKED**. No vendor manifest may be edited or stripped in this assessment.

**PROPOSED DESIGN, approval required:** Preserve every approved direct and transitive requirement and exact lock identity. Select the production package set from an explicitly approved manifest/lock profile and verify the full transitive closure against installed metadata and generated loaders. Do not discard a package merely because it appears in `require-dev`; determine final membership only through the approved build profile. The current `packages` partition (111) and `packages-dev` partition (36) are evidence of the present lock layout, not sufficient authorization by themselves. The production policy must have empty/no `scripts`, no enabled `allow-plugins`, no Composer plugin package/type, and no plugin-defined autoload execution. Build-time `--no-scripts` / `--no-plugins` suppress execution only; they do not remove forbidden metadata from the resulting artifact and do not prove compliance.

### C. Build mode

**Current evidence:** `vendor/composer/installed.json` reports `dev: true`, and the installed set includes all 36 entries in the lock's `packages-dev` partition. This current graph does not demonstrate a production install. The lock's 111/36 split is consistent with evaluating a non-dev installation, but no such graph was built or verified.

**Proposed profile for owner decision:** Evaluate `--no-dev` as the candidate mode because root `require-dev` and lock `packages-dev` explicitly separate development/test tooling from `require`/`packages`. It is not approved here and must not be executed until the owner approves the exact production dependency selection and mode. Root `laravel/tinker` is currently in `require`, not `require-dev`; it must not be silently excluded. No dependency may be moved or dropped without explicit approval and a coherent lock graph.

A separate production manifest is required by the existing architecture because the root development manifest contains scripts and enabled plugin grants, while OD-P04-COMPOSER-01 requires deny-all production metadata and the development workflow must remain unchanged. A matching production lock is also required unless a controlled Composer compatibility check establishes that the current lock is coherent with the approved production manifest. The present lock's `content-hash` is tied to the current root manifest; no evidence establishes compatibility with a future separate manifest. Creating/updating either production manifest or lock requires explicit authorization. The existing `prepareProductionArtifact()` only copies and checks an already assembled tree; it cannot construct or resolve this graph.

**UNKNOWN:** The exact build command/version/profile input, production-specific manifest/lock, root version constraints after approval, and any conflicts under the selected package set have not been established. No Composer version is asserted because no Composer command was run.

### D. Artifact integrity


The inspected helper emits canonical schema-version 2 JSON and signs it using **rsa-3072-sha256** (OpenSSL SHA-256); sorted inventory entries bind path, type, byte size and SHA-256. The `source_revision` field is present in the payload but the current helper accepts `null`; a production profile must require a concrete revision to support provenance/reproducibility. No production manifest was generated.

### E. Reproducibility

For each authorized build, record source revision, production manifest digest, lock digest/content identity, selected build-profile version, PHP version, Composer version, OS/platform, build toolchain/configuration, and resulting candidate plus manifest digests. Build the same immutable inputs independently in two clean isolated environments and compare canonical inventory and artifact bytes/digests. Any unexplained package/version, generated loader, file set, size or hash difference invalidates reproducibility. Current evidence has no production build, second build, production profile version, or Composer version; reproducibility is **UNKNOWN / NOT ESTABLISHED**.

### F. Production signing

Use an owner-approved release signer separate from runtime, with private signing material outside repository and runtime. The production public key/identifier must already be in the operator-controlled protected Trust Set through a separately approved custody process. Bind the signed manifest to the exact candidate identity, inventory, dependency graph, source revision and build metadata. Runtime must obtain the Trust Set independently, reject manifest-selected trust paths, and verify active release identity/pointer integrity. Test keys are ephemeral fixture-only and cannot establish production signing, provenance, Trust Set custody, or release authorization. No production key generation/use or Trust Set change is authorized here.

## 3. Risk and evidence matrix

| Finding | Status | Evidence / consequence |
|---|---|---|
| Installed identity parity against current lock | PASS (snapshot only) | 147/147 installed identities and versions match lock; does not prove a production install. |
| Production graph completeness | UNKNOWN | Current metadata is `dev:true`; no candidate graph from an approved production profile. |
| Verifier checks of dependency edges | FAIL / IMPLEMENTATION GAP | `validateProductionComposerGraph()` compares package names, versions, and types for installed/locked sets and validates metadata shapes, but does not evaluate root requirement closure/constraints or compare package `require` edges between source, lock and installed records. |
| Generated autoload graph corresponds to approved production mode | UNKNOWN | Current loader includes root/Core test mappings and Project Generator; the verifier hashes and scans generated artifacts but does not establish semantic regeneration/equivalence against an approved production graph. |
| Root Composer scripts | FAIL | Eight root script event sections violate production deny-all. |
| Root enabled plugin grants | FAIL | Two `allow-plugins:true` entries violate deny-all even though those packages are not installed/locked. |
| Installed Composer plugin packages | PASS (snapshot only) | No installed package manifest has type `composer-plugin`; root grants remain a violation. |
| Vendor package script declarations | FAIL / OWNER CLARIFICATION | 24 installed dependency manifests contain scripts; current verifier does not inspect this whole-artifact condition. Do not strip or reinterpret without owner decision. |
| Plugin-defined autoload execution | UNKNOWN for production candidate | No Composer plugin type/class found in current installed set; production manifest/loader binding and whole artifact not verified. Ordinary `autoload.files` exists in 27 package manifests and is not by itself evidence of a Composer plugin. |
| Development dependencies entering production | FAIL for current tree; UNKNOWN for candidate | All 36 `packages-dev` entries are present; no production install evidence. |
| Required packages accidentally excluded | UNKNOWN | Final selected set and production manifest not approved; root `laravel/tinker` remains in `require`. |
| Root vs package distribution scope | PASS (scope understood) | Runtime package export rules do not assemble or define the application release. |
| Application source/export allowlist | UNKNOWN / BLOCKED | No app-release assembler or application-wide allowlist found; raw monorepo preparation retains supported paths outside explicit exclusions, including nested Core package development/test trees. |
| Core source-to-lock dependency edge parity | FAIL | Runtime workspace manifest requires Audit Logs; the locked and installed Runtime metadata omit that edge. |
| Artifact inventory, identity, signature | PASS for disposable fixtures only | Existing focused fixture verifies synthetic graph and test signature; no real production candidate or provenance. |
| Non-null source revision in signed manifest | UNKNOWN / PROFILE GAP | Current helper accepts null `source_revision`; production candidate provenance requires an explicit non-null source revision. |
| Reproducibility and platform | UNKNOWN | No two production builds; no Linux/hosted/production evidence. |

## 4. Owner decisions required

1. Approve the exact production direct dependency selection, including whether `laravel/tinker` remains because it is currently in root `require`; approve any future reclassification only as a separate root manifest/lock change.

2. Approve build mode (`--no-dev` or another explicit mode) and exact package selection. OD-P04-COMPOSER-01 does not itself approve `dev:false`.

3. Approve whether production uses a separate named manifest/lock pair and the authorized controlled method to create and maintain them without changing the development workflow.

4. Clarify the literal no-scripts rule's artifact boundary: current dependency manifests inside `vendor/` contain 24 non-empty `scripts` sections. Confirm whether OD-P04-COMPOSER-01 means no executable root scripts (with inert dependency declarations permitted) or literally no script declarations anywhere in the artifact. This is a policy interpretation request, not an exception request; until resolved, fail closed. If literal, owner must approve a compliant distribution mechanism that does not silently mutate packages or Vendor.

5. Approve production signer role/custody and Trust Set provisioning through the existing operator-control process; no key material is included in this profile.

6. Approve the production profile identifier/revision and the application source/export allowlist. The current package-local Runtime export rules do not define this application-level selection.

## 5. Future-operation authorization checklist

| Operation | Separate authorization required | Current status |
|---|---|---|
| Production dependency selection and build-profile approval | Yes | Pending owner decisions above. |
| `--no-dev` or alternative mode | Yes | Not approved; not run. |
| Production manifest and matching lock creation/update | Yes | Not present; not performed. |
| Controlled Composer install/build | Yes | Not authorized; no Composer command run. |
| Vendor creation/synchronization | Yes | Not authorized; current Vendor unchanged. |
| Candidate assembly via preparation tooling | Yes, after coherent approved source graph exists | Not run in this assessment; helper only handles preassembled trees. |
| Test-key fixture signing | Existing focused test authorization only | Historical disposable fixtures only; no production claim. |
| Production signing and Trust Set integration | Yes | Not performed. |
| Candidate verification using protected active identity/Trust Set/pointer | Yes | Not performed against production. |
| Release promotion/switch/recovery | Yes; later approved sequence and P-06 gates also apply | Not performed. |
| Independent reproducibility build | Yes | Not performed. |

## 6. Scope, limitations and status

This was read-only source/metadata analysis plus documentation preparation. No Composer command, Vendor write, database/migration, production signing, Trust Set, environment, deployment, permission, release-pointer, or Git-history operation was performed. No production manifest/signature was generated. No plugin activation or execution was enabled.

Preserved statuses: R1-03 implemented/not accepted; R1-04 local artifact acceptance passed, production acceptance unestablished; R1-05 IN PROGRESS/not accepted; P04-02C NOT ACCEPTED; P04-02D/E NOT ACCEPTED with hosted CI pending; N18 BLOCKED; P-04 NO-GO; plugin activation/execution DISABLED. Approved R4 order unchanged. This assessment does not accept P04-02C or close P-04.


Owner decision tracking: OD-P04-BUILD-01 (package selection), OD-P04-BUILD-02 (Composer mode), OD-P04-BUILD-03 (production manifest/lock), OD-P04-BUILD-04 (dependency closure and generated loader verification), OD-P04-BUILD-05 (source allowlist/assembler), and OD-P04-BUILD-06 (profile revision/source-revision binding) are all PENDING OWNER DECISION. These entries do not alter OD-P04-COMPOSER-01 or authorize a build.

### Owner decision update — 2026-11-30

The owner approved OD-P04-BUILD-01 through OD-P04-BUILD-06. Their approved outcomes and bounds are recorded in [Owner Decision Register §17](phase17-consolidated-owner-decision-register.md#17-production-build-decisions--owner-approved-2026-11-30) and the [Owner Approval Sheet](phase17-production-build-owner-approval-sheet.md); this update supersedes the preceding pending-status note. OD-P04-COMPOSER-01 remains approved, literal DENY ALL — NO EXCEPTIONS; its enforcement-evidence clarification remains pending. Production graph, candidate, signature, and reproducibility evidence gaps remain; these approvals do not establish Production Build readiness or P04-02C acceptance.
