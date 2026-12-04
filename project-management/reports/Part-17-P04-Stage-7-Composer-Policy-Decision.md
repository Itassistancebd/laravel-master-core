# Production Composer enforcement decision — 2026-12-04

Register §16 and §16.1 establish artifact-wide DENY ALL, including declarations in vendor. The earlier Gate Completion report treated the policy boundary as unresolved. The open decision is the compliant distribution and verification method.

| Surface | Required enforcement |
| --- | --- |
| Root scripts | Separate production manifest with no nonempty script declarations. Preserve development manifest. |
| Vendored declarations | Inspect every shipped package manifest and reject nonempty scripts, including declarations Composer would not normally execute. |
| Plugins | No enabled Composer plugins, no plugin-defined autoload execution. Inspect locked and installed package identity/types and generated loader files. Reject unapproved plugin packages or loader entries. |
| Install/update hooks | Run any later approved isolated install with --no-dev --no-scripts --no-plugins. These flags suppress execution but cannot remove forbidden declarations. Use a matching reviewed lock and reject unexpected graph changes. |

Recommended decision: approve a reviewed compliant dependency set and authoritative distributions whose package manifests already satisfy the rule, then require whole-artifact checks before application autoload. If current dependencies cannot comply, obtain a separate decision on reviewed compliant distributions or dependency changes. Do not silently strip scripts, edit Vendor, or treat build flags as artifact compliance. Retain per-manifest and loader checks, exact lock/inventory agreement and negative fixture evidence. Production profile previously recorded 24 offending dependency manifests, 20 in the non-dev lock partition. Candidate-specific scan remains required. No Composer changes made.

## Implementation plan for review

1. Review the package-by-package inventory in Candidate Inputs Readiness. Select authoritative script-free distributions or approved replacements. Record provenance, immutable refs and checksums. Reject unresolved packages and retain original vendor files intact.
2. Review a separate production manifest, matching lock and export allowlist before creating or editing either Composer file. Use an isolated root and pinned tools. Install with --no-dev --no-scripts --no-plugins only after approval. Do not update during the installation step.
3. Before application autoload, inspect the root and every shipped package manifest and the locked/installed graph and generated loader. Fail closed on missing/unreadable or inconsistent metadata, nonempty script declarations, enabled plugins, or plugin-defined autoload. Bind assessment to the exact artifact inventory.
4. Require isolated regression evidence for root scripts, vendor declarations, event hooks, plugin enablement and loader tampering, plus a compliant positive fixture. Retain package-level findings and digest-bound checks. No changes to Composer files until plan and acquisition method are reviewed.
