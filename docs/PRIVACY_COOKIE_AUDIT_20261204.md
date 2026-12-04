# SparkSprint cookie standards audit — 52 checks
As of 2026-12-04 16:40 UTC. Production consent manager v0.1.4 just installed; current statuses mostly based on measured v0.1.3 and source-level candidate tests. A partial or off result never counts as a pass.

- PASS: 20
- PARTIAL: 24
- FAIL: 0
- NOT TESTED: 4
- OFF: 4

| Check | Status | Evidence and limitation |
|---|---|---|
| C01 | PASS | Run 6 fresh both devices zero provider requests and recognized optional cookies. |
| C02 | PASS | Reject UI works, both device reject states zero optional tracked requests; flag metadata test running. |
| C03 | PASS | Mobile browser verifies all three choice flags; network accept-all works both devices. |
| C04 | PASS | Statistics-only choice persisted; both device one GA loader and one measurement; ads inactive. |
| C05 | PARTIAL | Marketing-only both device zero GA traffic; stored categories pending. |
| C06 | PASS | Dedicated desktop/mobile browser run verified preference-only flags. |
| C07 | PASS | Signed-in browser verified statistics choice after reload; anonymous repeat running. |
| C08 | PASS | Anonymous run 5 successfully reopened and changed preferences on both devices. |
| C09 | PARTIAL | Unit expiry passes; live isolated browser failed HTTP response prerequisite, so no consent result. |
| C10 | PARTIAL | Unit old-policy passes; isolated browser HTTP response prerequisite failed. |
| C11 | PARTIAL | Unit malformed-state cases pass; isolated browser HTTP response prerequisite failed. |
| C12 | PARTIAL | Synthetic storage failure defaults denied; actual blocked browser storage not verified. |
| C13 | PARTIAL | JS GPC test denies marketing, PHP does not independently process GPC on first document; live browser untested. |
| C14 | PASS | Both devices host-only consent cookie, Secure, SameSite=Lax, Path=/, correct expiry. |
| C15 | PARTIAL | Bounded retention source, 3 receipt records verified; no concurrency/quota fixture. |
| C16 | PARTIAL | Source and synthetic record fields minimize identity data; CSV output not verified. |
| C17 | PARTIAL | Manage-options and nonce checks source reviewed; role-boundary runtime test not performed. |
| C18 | PARTIAL | Record fetch only after valid saved choice; simulated receipt failure not yet tested. |
| C19 | PASS | One local banner in anonymous HTML and both device runs; no CookieYes template. |
| C20 | PARTIAL | One public audit route had no provider script; all optional embeds/all public routes not verified. |
| C21 | PASS | Run 5 both devices fresh zero Google network. |
| C22 | PASS | Run 5 both devices reject zero Google network. |
| C23 | PASS | Run 7: both devices exactly one loader, one expected GA4 stream page_view with redacted URL. |
| C24 | PASS | Both devices marketing-only zero Google requests. |
| C25 | PASS | Run 6 accept all both devices one loader and one GA measurement; exact event ID broader G16 pending. |
| C26 | PASS | Run 6 both device withdrawals zero optional requests in observed transition and document; stored denial verified. |
| C27 | PASS | Run 7 both devices: _ga and _ga_1KPPN2LZ4Y removed on marketing-only and full withdrawal. |
| C28 | NOT TESTED | No post-cutover synthetic login/cart/CF7 smoke test; do not use actual customer records. |
| C29 | PASS | Known optional cookies absent before initial choice/reject both devices; full unknown-cookie inventory separate C42. |
| C30 | PASS | Run 7 verified two GA cookies host-only, Secure, SameSite=Lax, path /, expiry within consent. |
| C31 | PARTIAL | Run 7 actual gtag queue four denied, stats-only grant, all ads denied, proper order; Tag Assistant pending. |
| C32 | PARTIAL | Run 7 expected stream/page_view and synthetic URL redaction verified; referrer/provider diagnostics pending. |
| C33 | PARTIAL | Private route denylist and logged-in/search guards in source; explicit public route coverage unknown. |
| C34 | NOT TESTED | No post-cutover 4-route pageview ownership run. |
| C35 | OFF | Meta inactive, zero observed traffic; actual consent gate not demonstrated. |
| C36 | OFF | Meta qualifying lead delivery not enabled. |
| C37 | OFF | Clarity inactive and zero traffic; active private route behavior not demonstrated. |
| C38 | OFF | GTM snippet absent; preview and consent initialization unverified. |
| C39 | NOT TESTED | No generic external embed gate; registry only. |
| C40 | PARTIAL | WP API source supports cooperating plugins; no runtime optional server cookie classification. |
| C41 | PASS | Static scanner 28/28 HTTP 200, source same-origin/public and bounded, no redirected external fetch. |
| C42 | PARTIAL | Browser metadata suite for specific route running, no general executed inventory across all routes. |
| C43 | PASS | Static scanner code and fixture show no cookie values or visitor identity; browser metadata suite emits names/attributes only. |
| C44 | NOT TESTED | Shortcode exists; published current Cookie Policy with reviewed inventory not verified. |
| C45 | PARTIAL | Both buttons visible on desktop/mobile; equal prominence visual review still pending. |
| C46 | PARTIAL | Native labels, focus indicators, aria-live source; keyboard traversal/obscured focus pending. |
| C47 | PARTIAL | Mobile bounding box fit passed; overlay/zoom/screenshot QA incomplete. |
| C48 | PARTIAL | Default palette and visible focus source; custom colour/zoom contrast not fully tested. |
| C49 | PARTIAL | Run 7 initial HTML no Google tags/hints or CookieYes, local v0.1.4; multi-route cache pending. |
| C50 | PARTIAL | Backup confirmed and old CMP retained inactive; rollback drill and essential flows unverified. |
| C51 | PARTIAL | CI 296 passed. No secrets seen in reviewed files; full explicit secret scan not demonstrated. |
| C52 | PARTIAL | Run 7 reported each state, actual cookie metadata, expected GA4 page_view and command order; provider ingestion pending. |

## Evidence
- [Network run 6](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47376980147): 12/12 across desktop/mobile. GA4 requests only after stats choice; withdrawal zero. Existing analytics cookies persist despite no network—separate defect.
- [Cookie standards expanded run](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47377172527): both browsers verified initial choice attributes and preference-only state. C27 confirmed failed. Isolated malformed cookie tests failed to obtain HTTP response success; do not misclassify as consent failures. Desktop test also timed out before final acceptance.
- v0.1.4 commit 55c012859ea7595eb615977bd6c8586d6b664c03; CI run 304 passed. Production HTTP 200, new asset, one banner, zero native Google DNS hints. Cookie lifecycle and command order retest pending.
- [Google compatibility matrix](GOOGLE_CONSENT_COMPATIBILITY.md)

- [Run 7 v0.1.4 final](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47378133330): both jobs success, 12/12 states, four consent fields/default-order and query redaction pass; selective removal and cookie scope/security/lifetime verified; no optional requests before choice or after withdrawal. This does not prove provider ingestion or full-site coverage.
