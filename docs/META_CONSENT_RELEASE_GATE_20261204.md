# Meta-first integration release gate — 2026-12-04

## Verified live baseline
- Existing production data source Spark Sprint Media – Meta Pixel ID 288910914152185 in business portfolio 2256123337917244. Existing staging dataset is separate; do not create or reuse another pixel.
- Events Manager Diagnostics displayed no active errors. Historical PageView and Contact appear; no fresh PageView or qualifying Lead was established during today's official website Test Events session.
- Meta for WooCommerce, Meta pixel for WordPress, Pixel Manager, Facebook Chat and SparkSprint Meta Leads are inactive. WPCode snippets 742, 744 and 746 are currently unchecked. Signed-in homepage DOM showed zero Meta loader and pixel-image elements. This is not anonymous network proof or a positive delivery test.
- Consent Manager 0.1.9 manages marketing consent, but its provider loader only implements GA4. Existing Analytics lead emitter requires a legacy localStorage or GTM consent key and pre-existing `fbq`; it does not initialize the Pixel. Do not enable old emitter alone or cause duplicate tracking.

## Sequence
1. Use a single direct Meta Pixel adapter, following the [official manual installation and validation guidance](https://eventsmanager.facebook.com/business/tools/meta-pixel), [developer documentation](https://developers.facebook.com/docs/meta-pixel/) and existing WordPress Consent API. Do not publish GTM or activate competing partner integration, CAPI, automatic advanced matching, automatic events, or advertising campaigns. Leave Google settings alone.
2. Add a separately configurable, disabled-by-default adapter for explicitly approved anonymous public URLs. Validate current marketing choice, policy version, expiry, GPC and WP Consent API before any optional request. Use a new policy version and updated truthful cookie declaration before enabling new processing. Exclude staff, authenticated, login, cart, checkout, private pages and sensitive URL parameters. Explicitly review vendor automatic event settings before a positive test.
3. Use official Pixel consent revoke on withdrawal; prevent subsequent dispatch and clean only observed first-party Meta tracking cookies. Do not delete essential or account state. Validate actual vendor behavior before deploying a positive path.
4. Controlled browser/WordPress tests: fresh, reject, statistics-only, marketing-only, accept, withdrawal, expiry, GPC, duplicate prevention, storage failure, old policy, approved and excluded route. No real lead or personal values; fail closed. Keep prior verified plugin ZIP available.
5. Positive live validation only after disclosure and review: Meta Test Events for PageView on an eligible route, consent before load, no SDK/network/cookie before consent, one target source, actual event receipt, withdrawal and subsequent reload. Track Lead only on a qualifying confirmed success, using the existing randomized receipt mechanism adapted to the current CMP; never send a false conversion, form values, names, email, phone, CRM IDs or raw query strings. Test Lead separately with an approved test flow.

No live configuration change has been made; this is a new provider release gate, independent of the 34 core cookie checks.

## 22:42 UTC production baseline
[Run 47440332750](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47440332750) on anonymous homepage 0.1.9 HTTP200: Meta scripts/images and _fbp/_fbc names absent fresh, after marketing-only, and after withdrawal; no external hosts observed. This establishes an OFF baseline, not a working positive transport. Owner approved proceeding with Meta integration at 22:40 UTC; no advertising spend or competing integrations approved.
