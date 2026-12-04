# Stage 01 — inventory and tag ownership
Executed 2026-12-04 18:01 UTC. Follows [locked implementation sequence](CONSENT_IMPLEMENTATION_SEQUENCE.md). Read-only checks; no production setting or plugin changes.

## Production observations
- WordPress dashboard: local consent manager enabled, WP Consent API detected, 10 declared cookies, recognized competing CMP not detected.
- Installed Plugins: local Consent Manager v0.1.6 active; WP Consent API 2.1.0 active; Cookiebot 4.8.2 and CookieYes 3.5.10 installed but inactive. Keep rollback archives; permanent removal is not required.
- SparkSprint Analytics v0.2.9 active as a plugin, but its transport settings show an empty measurement ID, privacy review and Enable analytics unchecked and competition guard reporting Site Kit. Do not confuse the plugin's active installation with tag delivery.
- Site Kit by Google 1.193.0 active; admin displays reauthentication notice. Prior recorded settings disabled native Analytics placement, conversion tracking and GTM snippet; those historical settings are not new verification.
- Meta for WooCommerce 3.7.9, Meta pixel for WordPress 5.2.2, Facebook Chat 2.5, Microsoft Clarity 0.10.40, Pixel Manager, Metricool, Nextend Social Login, miniOrange Social Login and SparkSprint Meta Leads inactive in current plugin list. This supersedes prior records that Meta for WooCommerce was active. It does not prove all scripts or provider receipts are absent.
- WPCode Lite 2.4.3 active; earlier documented snippets 742/744 need read-only content/status reconciliation before owner guarantee. AccessiYes active; classify its actual storage/requests, not its brand name.
- Essential operational plugins: Contact Form 7, Flamingo, WooCommerce, Stripe Gateway, Customer Email Verification and UpdraftPlus active. No changes made.
- Existing public cookie declaration available; prior backup 2026-12-04 10:38 (site time) includes files/database. Rollback drill, actual conditional login/cart/form storage, and per-route cache/unknown resource inventory remain incomplete.
- Prior evidence of unexpected Google Ads AW- destination with statistics consent remains unresolved. Google Analytics Admin returned internal error under verified Spark Sprint business account; no further retries or alternative account guesses. Do not change Google destinations without confirmed property and authorized scope.

## Stage gate
| Check | Current interpretation |
|---|---|
| C19 | Historical PASS; current admin reconfirms recognized inactive competing CMPs. |
| C20 | PARTIAL: fresh audit route evidence; full route coverage still missing. |
| C39 | PARTIAL: inactive providers confirmed, WPCode/embeds/conditional authentication remain. |
| C40 | PARTIAL: cooperating WordPress API exists; real server cookie classification pending. |
| C41 | Historical PASS: bounded owned public routes. |
| C42 | PARTIAL: previous inventory interrupted by HTTP429; do not retry rapidly. |
| C43 | Historical PASS: metadata only. |
| C49 | PARTIAL: cold multi-route cache coverage pending. |
| C50 | PARTIAL: backup exists; essential flows and rollback drill pending. |

Stage 01 exit gate NOT PASSED. No production release, ads, publishing, or provider configuration changes. Work on isolated candidate fixtures and documentation may continue without claiming the production gate passed; do not skip stage 01. [Strict 52-check gate](../plugins/sparksprint-consent-manager/tests/release-gate.cjs) was strengthened and verified by CI 329; candidate and production evidence remain distinct.

## 18:06 UTC follow-up
- WPCode global header only contains two domain ownership verification meta elements (Facebook and Pinterest); body/footer empty. No tag script in these settings. Exactly two active snippets: 603 legacy strategy URL redirect, 547 login logo. Tracking snippets 742, 744 and 746 are inactive. No edits made.
- Owner-triggered refreshed static inventory: first 10/29 routes returned HTTP 200, no response cookie names; homepage, privacy policy, About, Services, Clients, Contact, Content Marketing show only gmpg.org. Three blog posts show news.google.com. This supersedes the old scan for these routes only; static hints are not dynamic network evidence.
- Actual public DOM confirms gmpg.org/xfn/11 is a profile metadata link, not a tracking script. Blog example /case-study-how-to-improve-your-seo-scores/ has news.google.com Reader Revenue Manager DNS/prefetch hints, stylesheets, swg-basic.js and service iframe. Site Kit confirms Reader Revenue Manager connected, publication open access, automatic CTA placement on Posts, and missing account permissions. [Official configuration](https://sitekit.withgoogle.com/documentation/supported-services/reader-revenue-manager/) supports selecting only specified pages without disconnecting the publication. Await owner decision before changing automatic blog CTAs; no provider or production settings changed.

- Owner approved disabling automatic placement while retaining publication. Official Site Kit Edit UI confirms current WP account lacks publication access, module configured by WordPress user admin; Display CTAs control is disabled. Canceled without changing or disconnecting module. No forced API/DB change and no account guessing. Need publication owner authorization and access for provider setting.
- Candidate inventory correction c9961188281c1106086d37598c984c1c360e010c distinguishes metadata links from resource relations per [HTML Standard](https://html.spec.whatwg.org/multipage/links.html), retains and recognizes Reader Revenue Manager resources; stops scan on HTTP429. PHP qualification via CI pending; do not deploy until locked release sequence completed.

## 18:11 UTC scan completion
All 29/29 discovered published public routes returned HTTP 200. No response cookie names were observed. Nine posts show Reader Revenue Manager resources; remaining routes did not show those hints. This is a static server-side scan, not evidence of browser or provider delivery. The candidate scanner CI 332 [passed](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47394460235). Stage 01 still blocked by Reader Revenue Manager publication access, GA4 destination settings and conditional browser/essential-flow verification.

Isolated Stage 02 candidate work (no production advancement): tests reproduced C11 acceptance of unknown/invalid receipt fields and C12 falsely reporting success when storage retained an older consent with same booleans. Candidate commit b0aaafbefb5a546833951c74234f18a6b6222763 enforces bounded exact schema in PHP and JavaScript and compares complete stored choice. All 27 direct synthetic assertions pass after correction. PHP and full CI pending; no production deployment.

- Candidate b0aaafbefb5a546833951c74234f18a6b6222763: [safe integration CI 334](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47395113078) and [accessibility CI 5](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47395113222) both completed successfully. C11/C12 candidate qualification verified; production not changed and Stage 01 gate remains blocked.
