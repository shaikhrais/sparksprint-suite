# SparkSprint cookie standards audit — 52 checks
As of 2026-12-04 17:46 UTC. Production v0.1.6 installed; Cookie Policy published and linked; Google destination inspection pending. Partial/off results do not count as passes.

- PASS: 23
- PARTIAL: 24
- FAIL: 1
- NOT TESTED: 0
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
| C09 | PARTIAL | Candidate v0.1.5 isolated JS/PHP expiry rules pass; production synthetic-state browser check hit HTTP errors, not a consent failure. |
| C10 | PARTIAL | Candidate isolated JS/PHP wrong-policy checks pass; production independent browser response was unavailable. |
| C11 | PARTIAL | Candidate six malformed-state JS cases and PHP fixture pass; independent production browser response unavailable. |
| C12 | PARTIAL | Found unhandled throwing cookie getter/setter; v0.1.5 fixed, 3 synthetic storage failure cases pass; production v0.1.5 installed; broader live verification pending. |
| C13 | PARTIAL | Candidate verified JS GPC restored/new choices and server header in fixtures; supported live browser not tested. |
| C14 | PASS | Both devices host-only consent cookie, Secure, SameSite=Lax, Path=/, correct expiry. |
| C15 | PARTIAL | Candidate bounded locking/retention tests and disposable WordPress MariaDB runtime pass; production v0.1.5 installed; broader live verification pending. |
| C16 | PARTIAL | Candidate receipt schema/CSV fixture and actual synthetic WordPress CSV pass; production v0.1.5 installed; broader live verification pending. |
| C17 | PARTIAL | Candidate unauthorized subscriber/admin WordPress runtime summary and fixture CSV nonce/access checks pass; production v0.1.5 installed; broader live verification pending. |
| C18 | PARTIAL | Review found v0.1.6 fires receipt asynchronously after applying the choice; v0.1.7 candidate gates new optional grants on successful receipt, rejects on network/HTTP/application errors, applies withdrawal immediately, prevents stale responses overriding latest choices. Individual async fixture passes; CI and production verification pending. |
| C19 | PASS | One local banner in anonymous HTML and both device runs; no CookieYes template. |
| C20 | PARTIAL | v0.1.5 run9 fresh anonymous desktop/mobile audit route zero Google Analytics, Ads, Identity, Meta or Clarity traffic; wider route coverage remains. |
| C21 | PASS | Run 5 both devices fresh zero Google network. |
| C22 | PASS | Run 5 both devices reject zero Google network. |
| C23 | PASS | Run 7: both devices exactly one loader, one expected GA4 stream page_view with redacted URL. |
| C24 | PASS | Both devices marketing-only zero Google requests. |
| C25 | PASS | Run 6 accept all both devices one loader and one GA measurement; exact event ID broader G16 pending. |
| C26 | PASS | Run 6 both device withdrawals zero optional requests in observed transition and document; stored denial verified. |
| C27 | PASS | Run 7 both devices: _ga and _ga_1KPPN2LZ4Y removed on marketing-only and full withdrawal. |
| C28 | PARTIAL | Candidate synthetic withdrawal preserved WP/WooCommerce/form/unknown cookies. No live customer login/cart/form tests. |
| C29 | PASS | Known optional cookies absent before initial choice/reject both devices; full unknown-cookie inventory separate C42. |
| C30 | PASS | Run 7 verified two GA cookies host-only, Secure, SameSite=Lax, path /, expiry within consent. |
| C31 | FAIL | Run9 verified all four consent flags/order and ad signals denied, but statistics-only and accept-all emitted pagead2.googlesyndication.com/ccm/collect with an AW- Ads destination on both devices. This is an unexpected project destination, not proof of personalized tracking. Provider tag destinations require review. |
| C32 | PASS | Run 2 all 8 route-device single pageview measurements expected stream, query redaction and no referrer; provider receipt separate. |
| C33 | PARTIAL | Candidate explicit approved-route allowlist and PHP/browser private context fixtures pass; production v0.1.5 installed; broader live verification pending. |
| C34 | PASS | Wider run 2 one expected page_view on all 8 route/device pairs; desktop contact had a second loader request, tracked separately under tag ownership. |
| C35 | OFF | Meta inactive, zero observed traffic; actual consent gate not demonstrated. |
| C36 | OFF | Meta qualifying lead delivery not enabled. |
| C37 | OFF | Clarity inactive and zero traffic; active private route behavior not demonstrated. |
| C38 | OFF | GTM snippet absent; preview and consent initialization unverified. |
| C39 | PARTIAL | v0.1.5 Site Kit authentication restriction verified: zero Identity requests/cookies on tested audit route; other third-party resources and Ads destination require review. |
| C40 | PARTIAL | WP API source supports cooperating plugins; no runtime optional server cookie classification. |
| C41 | PASS | Static scanner 28/28 HTTP 200, source same-origin/public and bounded, no redirected external fetch. |
| C42 | PARTIAL | Owner-run dynamic inventory code deployed; fresh previous scan 5/5, consented 2/5 then HTTP429. Run9 verified detailed metadata in six states; wider inventory pending. |
| C43 | PASS | Static/browser inventory emits cookie names and scope attributes, not values; synthetic metadata test pass. |
| C44 | PARTIAL | Owner-approved Cookie Policy published and verified at https://sparksprint.ca/cookie-policy/; 10 inventory rows, retention and withdrawal disclosure. Conditional login/cart inventory remains; v0.1.6 direct policy link verified in production. |
| C45 | PASS | Candidate four layouts passed; signed-in production desktop confirmed identical accept/reject font, colors, borders, 44.8px target height and effectively equal widths (~293px). |
| C46 | PARTIAL | Candidate full keyboard traversal passed; production desktop reopen focuses Reject, Tab reaches Accept with solid visible focus; granular controls exposed. Full live traversal and assistive technology review pending. |
| C47 | PARTIAL | Candidate 320px, mobile and zoom synthetic fits; production desktop granular panel fits 1363×936 viewport without horizontal overflow. Signed-in Hostinger agent can obscure reopen until closed; anonymous mobile review pending. |
| C48 | PARTIAL | Candidate 4 layouts synthetic contrast, 200% text and reduced-motion checks passed; manual live verification pending. |
| C49 | PARTIAL | v0.1.5 initial HTML and both anonymous audits show one current banner, no Identity/native Google tag/CookieYes. Wider cache route checks remain. |
| C50 | PARTIAL | Backup confirmed and old CMP retained inactive; rollback drill and essential flows unverified. |
| C51 | PARTIAL | Candidate CI 312 standalone and WordPress smoke passed, v0.1.6 candidate CI 322 and accessibility run 3 passed; explicit repository-wide secret scan not performed. |
| C52 | PARTIAL | Separate network, cookie metadata, route, accessibility and disposable runtime reports; Google provider ingestion unverified. |

## Evidence
- [Network run 6](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47376980147): 12/12 across desktop/mobile. GA4 requests only after stats choice; withdrawal zero. Existing analytics cookies persist despite no network—separate defect.
- [Cookie standards expanded run](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47377172527): both browsers verified initial choice attributes and preference-only state. C27 confirmed failed. Isolated malformed cookie tests failed to obtain HTTP response success; do not misclassify as consent failures. Desktop test also timed out before final acceptance.
- v0.1.4 commit 55c012859ea7595eb615977bd6c8586d6b664c03; CI run 304 passed. Production HTTP 200, new asset, one banner, zero native Google DNS hints. Cookie lifecycle and command order retest pending.
- [Google compatibility matrix](GOOGLE_CONSENT_COMPATIBILITY.md)

- [Run 7 v0.1.4 final](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47378133330): both jobs success, 12/12 states, four consent fields/default-order and query redaction pass; selective removal and cookie scope/security/lifetime verified; no optional requests before choice or after withdrawal. This does not prove provider ingestion or full-site coverage.

- [Multi-route GA QA](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47378717131): 8/8 expected pageview/referrer/URL; desktop Contact Us duplicate loader request, 7/8 strict route-device cases. Final-route withdrawal zero cookies and requests both devices.
- [Browser inventory](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47379532820): fresh 5/5, consented 2/5 then HTTP429. Pipeline was incorrectly green due shell tee lacking pipefail; fixed for future manual runs. Fresh Google Identity auth cookie metadata and script/stylesheet; consented Google syndication/Google endpoint host observed, exact purpose unresolved. Do not retry rapidly or bypass site limits.
- [Candidate accessibility](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47379532753): all 4 synthetic layouts passed. [Candidate integration CI 312](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47379918363) both jobs passed after fresh WP bootstrap with official API, MariaDB/synthetic fixtures. Candidate latest commit 73279af6aa7d3668dbbe3ad2823c7f337f737a8b adds documented Site Kit module tag blocking on non-login pages; CI pending.

- v0.1.5 production update succeeded after [CI 313](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47380375264) and [accessibility run 2](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47380375255). Public audit-route HTML HTTP200 showed 0.1.5 asset, one local banner and zero Google Identity/Google tag hints/CookieYes. Ten reviewed cookie entries saved. Cookie Policy was drafted; later approved, published and verified at the live URL. [Sequential production retest](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47381006157) underway; existing fail rows are not closed until runtime evidence.

- [Sequential v0.1.5 run 9](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47381006157): eight of twelve strict state/device cases pass; analytics-only and accept-all in both browsers fail solely on an unexpected AW- Ads destination. GA4 page_view, redaction, consent ordering, cookie security/expiry/cleanup and zero Google Identity on the audit page all verified. Google Analytics business account sign-in verified; Admin currently returns internal error. Do not rewrite CMP to mask provider destinations or enable ads; confirm linked tag destinations first.

- 17:27 UTC: [Cookie Policy](https://sparksprint.ca/cookie-policy/) published with owner approval and verified live, including rendered declaration of ten cookies. 17:30 UTC signed-in live desktop consent banner: equal decision styling, visible keyboard focus, accessible named granular checkboxes, and no panel overflow. The admin-only Hostinger Agent was closed before testing. These findings do not establish anonymous mobile accessibility or complete conditional cookie inventory.

- 17:42 UTC: v0.1.6 [CI 322](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47387903704) and [accessibility run 3](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47387903915) passed, normal WordPress plugin replacement succeeded; signed-in production page displayed direct Cookie Policy and declaration link and exactly one local consent.js version 0.1.6.
- 17:44 UTC: [52 independent acceptance contracts](https://github.com/shaikhrais/sparksprint-suite/tree/main/plugins/sparksprint-consent-manager/tests/requirements) and shared orchestrator committed to main. 26 direct synthetic assertions passed locally; remaining contracts require environment-specific evidence, not fabricated passes. Existing production count remains unchanged.

- 17:45 UTC: scheduled Google Analytics Admin retry still shows Internal error under verified business login; no linked destination settings accessible. No provider configuration modified.
- 17:46 UTC: v0.1.7 candidate `7f3186e82356870b2815756a57bb5262fac86f2f` implements the C18 correction and asynchronous fixture in its individual requirement file; 27 direct synthetic checks pass. Do not count as production pass until verified. CI pending.
