# Candidate inputs — BLOCKED
Production Build Profile §2 and Register §§16–17, 29 require an reviewed source allowlist and immutable revision, matching production manifest/lock, approved package distributions, canonical classification, exact tools and isolated output. Approve the enforcement path in the Composer decision paper first. Verify dev:false, exact closure and installed loader/inventory in the resulting artifact. Existing development tree is not candidate evidence.

## Current inputs and acquisition blockers

The existing Composer pair is for development and vendor/composer/installed.json reports dev:true. No separate production Composer pair was located by filename search. The root classification and release manifests are absent. Need a reviewed production package graph and separate matching manifest/lock; approved per-package distributions and immutable source/dist refs and hashes; approved application export allowlist and assembler; concrete source revision and toolchain; and authorization for the reviewed acquisition/enforcement method. Production-lock packages listed below need a compliant distribution, a reviewed replacement, or evidence that the approved graph legitimately excludes them. Dev-only packages must be absent from the production graph.

- dflydev/dot-access-data v3.0.3 (production lock)
- dragonmantank/cron-expression v3.6.1 (production lock)
- filp/whoops 2.19.3 (dev lock)
- fruitcake/php-cors v1.4.0 (production lock)
- laravel/fortify v1.42.0 (production lock)
- laravel/passkeys v0.2.1 (production lock)
- league/commonmark 2.10.7 (production lock)
- league/config v1.2.0 (production lock)
- league/flysystem 3.36.0 (production lock)
- league/mime-type-detection 1.17.0 (production lock)
- mockery/mockery 1.6.15 (dev lock)
- monolog/monolog 3.12.1 (production lock)
- nesbot/carbon 3.15.1 (production lock)
- nette/schema v1.4.0 (production lock)
- nette/utils v4.1.6 (production lock)
- nunomaduro/collision v8.9.6 (dev lock)
- nunomaduro/termwind v2.4.1 (production lock)
- paragonie/constant_time_encoding v3.1.4 (production lock)
- pragmarx/google2fa v9.1.0 (production lock)
- ramsey/collection 2.1.1 (production lock)
- ramsey/uuid 4.9.4 (production lock)
- staabm/side-effects-detector 1.0.5 (dev lock)
- web-auth/cose-lib 4.8.2 (production lock)
- webmozart/assert 2.5.0 (production lock)
