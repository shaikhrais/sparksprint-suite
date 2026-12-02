# SparkSprint tracking audit and staging acceptance
Date: 2026-12-02. Initial inspection was read-only. Later owner-approved changes are recorded below; no GTM publishing or ad launch/spend. All baseline observations below are historical, not current acceptance results.

## Observed baseline
- GTM-P8FGFV2B: authenticated Spark Sprint account, account 6209493087, container 173244104. Published version 1 Empty Container (2023-12-15); default workspace zero changes. Tag Assistant connected to /free-website-seo-audit/ and reported GTM-P8FGFV2B not found.
- On-page Google tag GT-WV3CJ3R (Site Kit), destinations G-1KPPN2LZ4Y and AW-11434532273. Tag Assistant recorded Google Ads Page View and Remarketing hits; signed-in context only. Script defaults for analytics_storage, ad_storage, ad_user_data and ad_personalization denied; Tag Assistant page-level update/current state granted. Anonymous accept/reject/withdrawal remains NOT RUN.
- Meta Pixel 288910914152185 under Spark Sprint Media ad account 201534403022408, business 2256123337917244. WooCommerce partner browser and server PageView entries with matching event IDs, deduplicated in Events Manager. Active warning requires domain confirmation for sparksprint.ca. No Lead test verified. DOM contains a noscript image request target facebook.com/tr with same pixel ID, PageView and noscript=1. It is outside ordinary JS flow; presence alone does not prove request transmission.
- WordPress SparkSprint Analytics independent loader blocked by active Site Kit. Consent bridge enabled and explicitly not a universal blocker. Contact/audit GA4 and Meta audit conversion switches disabled; GA4 target configured, Meta audit target blank. MS Clarity standalone plugin inactive, no Clarity detected in sampled signed-in DOM; project ID and whole-site runtime unverified.
- Google Analytics Admin account 295593525/property 418893022 showed internal error on retry. DebugView and stream settings BLOCKED. Raw browser HAR unavailable; Tag Assistant Hits Sent, Events Manager, and DOM evidence are not a full network capture.
- Source audit found prior generic Elementor success could count duplicate inquiries; audit receipt was in query string and could be observed by earlier loaders. Public registration is an onboarding enquiry, not actual self-service registration. Don't infer account creation.
- Older main 97a0253 audit predates development branch. Latest code alone does not prove actual delivery.

## Staged implementation and GTM mapping
Main merge d97bc3e632dc64874b1827fe0f911fdc231adb39 from scoped PR #18; exact main CI 46910149115 passed both standalone and disposable WordPress jobs. Development staging candidate 1e5ee644eecc81e831d6d137f2a1e7db47db5ba0 replaced the obsolete receipt-token static assertion. Analytics 0.2.5, Leads 0.1.7, Booking 0.1.2. No production deployment.
- New created-only server receipt and allowed origin/path checks; ignore duplicate, rejected and honeypot flows. Receipt in short-lived HttpOnly cookie, no URL token. Disabled/direct/GTM transport with no live provider IDs by default. Dedicated event paths `ss_lead_analytics` and `ss_lead_marketing` use separately granted consent, fixed source, random event_id, canonical page_location and blank page_referrer.
- Configure in a **separate staging-only GTM container, GA4 stream and Meta dataset**; don't publish live container. Custom event trigger ss_lead_analytics -> GA4 generate_lead, require analytics storage/permission again at tag. ss_lead_marketing -> Meta Lead, require marketing permission and use same event_id if browser/server duplicate. No arbitrary form text, email, telephone, contact name, CRM IDs, receipt tokens or full URL query strings. Registration separate sign_up / CompleteRegistration only after verified new eligible account creation; registration is blocked pending real flow.
- Centralize optional tracking in one reviewed owner: stage Site Kit tag-output disable and WooCommerce tracking/automatic matching/CAPI disable without disabling commerce/catalog functionality; remove ungated noscript tracking from staged source. Do not disable CRM, payment/checkout or chat. No production settings changes. Default deny before any optional scripts; independently grant analytics and marketing. On withdrawal stop dispatch, revoke provider consent, clear relevant supported first-party tracking data, reload no optional tags. No retroactive conversions. Verify each provider actual browser requests.
- Hostinger confirms an existing separately managed staging host ssstage.sparksprint.ca, created November 27, 2026. Both direct WP admin and official Hostinger Staging Admin Panel redirect were blocked by HTTP authentication in the browser. Test-only provider destinations are not verified. Do not copy production credentials/data into staging. Existing WordPress synthetic workflow is not provider delivery proof.

## Historical acceptance matrix (superseded where indicated below)
| Case | Baseline or stage |
| --- | --- |
| Account/container and Meta PageView ownership | PASS (observed narrowly) |
| Live GTM inserted and nonempty | FAIL |
| Conversion switches/live successful Leads | FAIL (switches off, no qualified events demonstrated) |
| Meta domain confirmation | FAIL, active diagnostic |
| Facebook noscript consent isolation | FAIL evidence gate, bypass request not proven |
| GA4 DebugView | BLOCKED |
| Every route, duplicate source and Clarity ID | PARTIAL |
| Source fixed success-only behavior / fixture tests | PASS for local Node fixtures and exact main CI (standalone, PHP and disposable WordPress) |
| Anonymous desktop/mobile pre-consent, reject, accept, withdraw | NOT RUN |
| Staging contact/audit/consultation/service CRM + actual provider delivery | NOT RUN |
| Failed/honeypot/repeated submission and reload, raw HAR PII review | fixture coverage only; provider/browser NOT RUN |
| Customer registration | BLOCKED (no verified public self-service path) |
| Advertising readiness | NO-GO |

## Verified follow-up and remaining readiness gates (2026-12-02, 16:17 UTC)
- Owner-approved Meta domain allowlist saved as sparksprint.ca and subdomains; readback confirmed. Diagnostic clearance and staging exclusion not proven.
- Owner-approved WordPress WPCode PHP snippet 742 active. Source and fixture committed in 5dcecaa74c61e24d4d6cd3c72961c87badeaa3db; signed-in homepage and audit page both showed zero matching Meta noscript/img elements after reload. This is DOM evidence only, not anonymous network or consent proof. Rollback: deactivate snippet 742.
- GTM unpublished workspace contains the analytics and marketing custom event triggers and paused GA4 event/base tags. No published changes. Live GTM insertion remains unverified/failed at last Tag Assistant check. Do not duplicate Site Kit or WooCommerce.
- CI checkout runtime updated to actions/checkout@v6.0.3 on main commit 00fc17eb9d1edc40913202c346785d20da2c847f. Build 235 run 46921889039 attempt 2: standalone job 143612440187 and wordpress-synthetic job 143612440479 both passed, 28/28 WordPress smoke checks, no failed steps or checkout Node 20 warnings. CI is not proof of live analytics delivery.
- Live conversion switches remain disabled deliberately; actual GA4 DebugView, staging access, anonymous consent, registration and provider delivery remain unverified. No advertising spend is authorized or recommended until these gates pass.
- Updated 25-case matrix: PASS (narrow evidence) #1 inventory, #2 GTM ownership, #4 Google destinations, #8 Meta PageView, #9 saved allowlist, #10 signed-in noscript removal, #13 consent bridge, #15 main merge, #16 JS fixtures, #17 CI. FAIL #3 live GTM, #14 live conversion switches, #25 advertising readiness. BLOCKED/NOT RUN #5 DebugView, #18 staging access, #19 anonymous consent, #20 qualifying CRM flow, #21 registration, #24 provider conversion. PARTIAL #6 consent defaults, #7 network evidence, #11 Clarity, #12 duplicate sources, #22 failure/dedup, #23 PII.
- Do not report a failed readiness gate as a failed GitHub Actions test. The previously delivered PDF predates the latest CI rerun; these facts supersede the historical matrix for #9 and #10.

## Deployment and rollback plan
1. Exact main CI passed; verify staging artifact hashes before installation. Validate actual isolated hosting copy and test-only providers, consent and successful CRM capture with synthetic records, desktop/mobile and screenshot/HAR evidence; test duplicate and rejected flows. Check no provider payload contains personal/receipt/transaction data. Never rely on email receipt alone.
2. Record production plugin versions and backup with tested restore. Export provider config and GTM prior live version separately.
3. Obtain explicit owner approval to deploy reviewed plugin packages and publish GTM. Coordinate provider source de-duplication with approved GTM version. Verify read-only live behavior first.
4. If errors, leakage, duplicate events, or broken CRM flow, disable measurement, restore prior archives/settings and GTM version, verify lead form functionality. No advertising spend until readiness checks pass.
