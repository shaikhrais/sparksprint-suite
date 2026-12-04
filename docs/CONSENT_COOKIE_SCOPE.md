# Cookie manager scope and provider compatibility
Owner clarification 2026-12-04 18:19 UTC: focus on the cookies themselves; leave Google account settings alone. This supplements the locked implementation sequence. It does not change provider steps or alter any check outcomes.

## Workstreams (all original C01–C52 retained)
- **Core cookie manager and site cookie hygiene, 34 checks:** C01–C19, C28–C29, C40–C52. Scope: state, cookies, privacy controls, records, scanner, declaration, accessibility, rollback and evidence. C29/C40/C49 remain site-wide cookie hygiene, so actual external cookie behavior must be evidenced, not assumed.
- **Provider integration, 18 checks:** C20–C27, C30–C39. Scope: tag ownership, network behavior, GA4, Ads signals, Meta, Clarity and GTM. These are separately reported, not folded into cookie manager implementation.

Last recorded historical audit:
| Workstream | Total | PASS | PARTIAL | FAIL | OFF |
|---|---:|---:|---:|---:|---:|
| Core cookie manager and site cookie hygiene | 34 | 13 | 21 | 0 | 0 |
| Provider integrations | 18 | 10 | 3 | 1 | 4 |
| Overall original checklist | 52 | 23 | 24 | 1 | 4 |

## Execution policy
Complete core candidate implementation and qualification independently; do not wait for read access to Google Analytics or Publisher Center to write or test our own code. Continue core acceptance with disposable WordPress, browser and approved live checks; do not mark an unverified site-wide cookie guarantee PASS.
Keep the original Google Basic Consent Mode sequence, provider tests, and strict all-52 gate intact. No provider changes, account access escalation, campaign activation or paid CMP. Provider account permission issues are not evidence of cookie manager code bugs, and a successful core test does not prove third-party compliance.
Current v0.1.6 is production. Candidate v0.1.7+ corrections remain separate until qualified; compare exactly against the deployed artifacts. The objective is to finish the core work with evidence, then report provider compatibility and outstanding provider limitations separately. No provider setting is changed merely to improve the audit count.

## Candidate qualification 2026-12-04 18:26 UTC
Candidate 3f640016792e3cbd2a8e4754b0285089333a3b9a, integration [CI 339](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47397096880) and [browser/accessibility CI 7](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47397097458) both succeeded. Verified stdout from Chromium lists 14/14 PASS (C01–C11, C14, C18, C28) in an isolated real browser with actual cookie storage, no external provider network calls. Accessibility C45–C48 passed four layouts. Disposable WordPress verified receipt lifecycle/roles/CSV, policy link, C40 real WP Consent API and C50 rollback context/configuration. C19 duplicate-banner correction is included in the successful standalone suite. Historical production counts stay 13/34 core; candidate checks are not production acceptance. Per owner instruction, defer all 18 provider checks until 34 core acceptance concludes.
