# SparkSprint cookie standards audit — 52 checks
As of 2026-12-04 16:33 UTC. Production consent manager 0.1.3. These are engineering evidence classifications, not a certification. PASS applies only to the stated observation; a partial result does not count as a pass.

- PARTIAL: 29
- PASS: 10
- NOT TESTED: 6
- FAIL: 3
- OFF: 4

| Check | Status | Evidence and limitation |
|---|---|---|
| C01 | PARTIAL | Fresh anonymous desktop/mobile zero Google/Meta/Clarity; optional cookie metadata test running. |
| C02 | PASS | Reject UI works, both device reject states zero optional tracked requests; flag metadata test running. |
| C03 | PARTIAL | Local synthetic accept works; exact cookie flags/measurement timing not fully verified. |
| C04 | PASS | Statistics-only choice persisted; both device one GA loader and one measurement; ads inactive. |
| C05 | PARTIAL | Marketing-only both device zero GA traffic; stored categories pending. |
| C06 | NOT TESTED | Preference-only dedicated browser check running. |
| C07 | PASS | Signed-in browser verified statistics choice after reload; anonymous repeat running. |
| C08 | PASS | Anonymous run 5 successfully reopened and changed preferences on both devices. |
| C09 | PARTIAL | Expiration validated in JS and PHP; isolated browser case running. |
| C10 | PARTIAL | Policy version checked in JS/PHP; isolated browser case running. |
| C11 | PARTIAL | Invalid JSON, type, time, policy and age rejected in unit tests; browser running. |
| C12 | PARTIAL | Synthetic storage failure defaults denied; actual blocked browser storage not verified. |
| C13 | PARTIAL | JS GPC test denies marketing, PHP does not independently process GPC on first document; live browser untested. |
| C14 | PARTIAL | Source cookie host-only, Secure on HTTPS, Lax, Path=/; real metadata pending. |
| C15 | PARTIAL | Bounded retention source, 3 receipt records verified; no concurrency/quota fixture. |
| C16 | PARTIAL | Source and synthetic record fields minimize identity data; CSV output not verified. |
| C17 | PARTIAL | Manage-options and nonce checks source reviewed; role-boundary runtime test not performed. |
| C18 | PARTIAL | Record fetch only after valid saved choice; simulated receipt failure not yet tested. |
| C19 | PASS | One local banner in anonymous HTML and both device runs; no CookieYes template. |
| C20 | PARTIAL | One public audit route had no provider script; all optional embeds/all public routes not verified. |
| C21 | PASS | Run 5 both devices fresh zero Google network. |
| C22 | PASS | Run 5 both devices reject zero Google network. |
| C23 | PARTIAL | Both devices statistics-only one loader + one measurement; exact stream/event not captured in this run. |
| C24 | PASS | Both devices marketing-only zero Google requests. |
| C25 | FAIL | Both devices accept-all one loader but no measurement within original observation; improved timing retest underway. |
| C26 | FAIL | Both devices withdrawal transition contained measurement; zero new loaders; request origin timing unresolved. |
| C27 | FAIL | Source only disables GA; no selected optional cookie expiry implemented. Real cookie metadata test running. |
| C28 | NOT TESTED | No post-cutover synthetic login/cart/CF7 smoke test; do not use actual customer records. |
| C29 | PARTIAL | No pre-choice/reject tracker requests; cookie absence check running. |
| C30 | NOT TESTED | GA cookie metadata and documented configuration not verified yet. |
| C31 | PARTIAL | Code queues ad_storage/ad_user_data/ad_personalization denied and no Google signals; Tag Assistant unverified. |
| C32 | PARTIAL | Source passes origin/path and empty referrer; expected stream and network redaction after cutover unverified. |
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
| C45 | PARTIAL | Same accept/reject source styling; visibility check running; prominence visual review pending. |
| C46 | PARTIAL | Native labels, focus indicators, aria-live source; keyboard traversal/obscured focus pending. |
| C47 | PARTIAL | Responsive CSS source; width check running, screenshots/interactions not verified. |
| C48 | PARTIAL | Default palette and visible focus source; custom colour/zoom contrast not fully tested. |
| C49 | PARTIAL | Cold anonymous audit page had one correct banner and absent native tag; multiple public routes/cache not tested. |
| C50 | PARTIAL | Backup confirmed and old CMP retained inactive; rollback drill and essential flows unverified. |
| C51 | PARTIAL | CI 296 passed. No secrets seen in reviewed files; full explicit secret scan not demonstrated. |
| C52 | PARTIAL | Run 5 covered states and differentiated loader/measurement; newer phase/metadata suite running; ingestion unverified. |

## Runs
- [Local network baseline](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47376541607) — 8/12 states passed; four observations unresolved (accept-all and withdrawal on both devices).
- [Improved timing / metadata network run](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47376980147) — running.
- [Dedicated cookie attributes/browser standards run](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47377054043) — running.
- Expanded malformed/expiry test commit: e1347dbfcbcfdf4dbbc8346abbc13f8bab0856ea.

## Next corrective order
1. Finish all active runs and distinguish prior-page event from withdrawal-page network.
2. Implement selective first-party GA cookie expiry (no essential-cookie deletion), narrowly configured Google cookie scope/lifetime, and review GPC handling.
3. Validate public route allowlist, essential workflow smoke tests, and published policy.
4. Accessibility and provider diagnostics, then enable only proven integrations.
