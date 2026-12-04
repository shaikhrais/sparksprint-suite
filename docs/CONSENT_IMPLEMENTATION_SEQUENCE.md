# SparkSprint consent implementation sequence — locked
Revision 1.0 • 2026-12-04 • Scope: sparksprint.ca • Owner: Spark Sprint Media Inc.
This is the project runbook, not a claim of provider certification or legal compliance. Proceed in the numbered order; stop at a failed or unavailable gate. Do not change the order to make a test pass. Record any necessary exception with its technical rationale, official source and review before changing production. Free, self-hosted, main branch only. Ads remain paused.

## A. Required preconditions (project sequence)
| Stage | Inputs and actions | Acceptance IDs | Exit gate |
|---|---|---|---|
| 01 Inventory and ownership | Record site version, backup, tag owners, current Google tag/stream and linked destinations, existing plugins and all optional vs necessary services. Verify cache and existing login/cart/forms baseline. | C19 C20 C39 C40 C41 C42 C43 C49 C50 | One banner/owner; classify every observed service; no unreviewed tags; safe rollback ready. |
| 02 Consent data model | Use WordPress Consent API opt-in semantics; define necessary, preferences, statistics, marketing; valid version, origin, expiry and scope. Reconcile storage/server settings; unknown/missing/invalid choices deny. | C01 C07 C09 C10 C11 C12 C13 C14 | State validator and browser storage tests pass. Essential consent remains independent. |
| 03 Banner and choices | Accessible, equal accept/reject, granular selection, permanent reopen. Publish factual declaration, link it, verify UI and keyboard/mobile/zoom/contrast. | C02 C03 C04 C05 C06 C08 C44 C45 C46 C47 C48 | All interaction, browser layout and declaration checks pass. |
| 04 Local receipts | If logging enabled, confirm successful recording before granting a new optional permission. Denial never depends on logging. Validate idempotency, retention, capacity, role separation and minimized CSV. | C15 C16 C17 C18 | Actual WordPress integration and failure/race fixtures pass; protect essential flows. |
| 05 Google Basic Consent Mode | Follow official five steps below without reordering. Use one gtag.js owner; deny advertising separately from analytics unless explicitly reviewed. Gate by public route, valid statistics choice and service consent. | C21 C22 C23 C24 C25 C30 C31 C32 C33 C34 | No Google requests before consent, correct flags, one GA4 event, correct stream, no unexpected linked destination. |
| 06 Withdrawal | Apply deny without waiting on logging; update relevant provider state; stop future tracking; remove only verified optional local cookies by name/scope; preserve authentication/cart/form functionality. | C26 C27 C28 C29 | Both current and fresh document tested, actual cookie metadata verified; already completed requests cannot be reversed. |
| 07 Optional providers | Separate provider-specific gates for Meta, Clarity and GTM. Use their official guides, never enable ads or publish tags without appropriate authorization. OFF is not PASS. | C35 C36 C37 C38 | Each provider's independent test and provider receipt succeeds before enabling. If not authorized or accessible, stop at that provider, no disguised pass. |
| 08 Release and evidence | Test each C01–C52 contract; run full CI and independent browser/Tag Assistant; run one release gate; deploy verified package using WP plugin replacement only after required prerequisites. | C51 C52 | Exact version/hash, results and sources recorded; no failures, no partial safety-critical gates, no claims of 52/52 until verified. |

All 52 IDs have one primary stage above. Retest earlier stages after a code change; stage 08 does not substitute synthetic evidence for production evidence. Staging permitted when accessible, otherwise controlled production verification and rollback. Code organization: one shared engine plus distinct provider/inventory/receipts modules, individual acceptance files C01–C52 and orchestrator.

## B. Google Basic Consent Mode — preserve official gtag.js order
Source: [Google Consent Mode setup: Basic / gtag.js](https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic) (official guide, checked 2026-12-04). The five actions below are paraphrased in the same order, with SparkSprint-specific gates marked separately.

1. Create the local dataLayer and gtag command queue in the document head; queue the four default denied states, then the initialization and configuration commands. Do not fetch the external tag yet.
2. Implement identifiable banner controls and save actions using the site's consent storage.
3. Render the independently hosted consent banner.
4. Queue updated consent according to the actual choice. Valid stored decisions are restored; invalid/missing states remain denied.
5. Only when the requisite permission is granted, fetch the Google tag library.

SparkSprint policy: advertising fields remain denied even when statistics is accepted; the code must not activate an extra Ads destination. The external library is withheld on private or unapproved routes. Do not create two owners or remove an unrelated dataLayer. Google's example queues default, js and config before banner interaction; our historical implementation queues defaults and configuration inside loadGa4 after choice and puts update before config. Although tests showed no pre-consent network, this is a **documented sequence divergence**, not proof that the guide was followed exactly. Correct the architecture in a candidate, verify against official Tag Assistant, and do not simply rewrite the test order to accommodate existing code. Do not load the tag earlier for the sake of debugging.

## C. Google verification — preserve official Tag Assistant order
Source: [Troubleshoot consent mode with Tag Assistant](https://developers.google.com/tag-platform/security/guides/consent-debugging).
1. Start Tag Assistant session.
2. Enter the approved public site URL.
3. Grant permission through the banner in an isolated test session (never enable campaigns).
4. Inspect earliest consent event and all four default fields.
5. Inspect latest consent event and all four updated fields.
6. Also independently check actual network requests, specific destination/stream, cookie metadata and absence of duplicate measurements, and repeat reject/withdrawal states. These are additional project release checks, not substitutions for Google's checks.

## D. Standards and authoritative documentation
- WordPress [Consent API](https://wordpress.org/plugins/wp-consent-api/) — opt-in requires explicit allowed choice; service-level consent available; not a universal blocker.
- WordPress [privacy handbook](https://developer.wordpress.org/plugins/privacy/) — minimize and retain data only as needed.
- [IETF RFC 6265](https://datatracker.ietf.org/doc/html/rfc6265) — HTTP cookie state and scope.
- [Google cookie options](https://developers.google.com/tag-platform/security/guides/customize-cookies) and [privacy controls](https://developers.google.com/tag-platform/security/guides/privacy).
- [Google Tag Manager consent template APIs](https://developers.google.com/tag-platform/tag-manager/templates/consent-apis) — separate implementation if GTM is used.
- [WCAG 2.2](https://www.w3.org/TR/WCAG22/) — accessibility criteria.
- [Office of the Privacy Commissioner of Canada: meaningful consent](https://www.priv.gc.ca/en/privacy-topics/privacy-for-businesses/appropriate-handling-of-personal-information/collecting-personal-information-and-consent/consent/gl_omc_201805/).
- Additional provider guides are linked from individual requirements; confirm current official documentation before the corresponding stage.

## E. Current gate record
Live v0.1.6; 23 PASS, 24 PARTIAL, one FAIL, four OFF on the last independent audit. Candidate v0.1.7 receipt correction passed CI 326 and accessibility CI 4, but **hold production deployment** until this locked sequence is applied to the implementation and required stage prerequisites are documented. The Google Ads destination cannot be inspected because Google Analytics Admin repeatedly returns an internal error under the verified business account. Do not work around the provider or change unrelated account settings. Continue earlier independent local implementation and qualification steps; no ads. Record current evidence per check in PRIVACY_COOKIE_AUDIT_20261204.md.