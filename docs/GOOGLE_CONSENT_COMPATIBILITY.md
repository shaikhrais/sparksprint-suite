# Google consent compatibility — SparkSprint local CMP
Revision 2026-12-04. Google Basic Consent Mode for the existing GA4 web stream only. This is an engineering compatibility assessment, not Google CMP certification, Google Ads approval or legal certification.

| ID | Official requirement / project privacy release gate | How to test | Status for v0.1.3 |
|---|---|---|---|
| G01 | Single tag ownership, no automatic competing Site Kit code | Site Kit connected Analytics summary + anonymous HTML | PASS on audit route; wide audit pending |
| G02 | Set all four Google consent types explicitly | Inspect actual gtag command queue and Tag Assistant Consent panel | source PASS; live Tag Assistant pending |
| G03 | Default deny before Google config | Inspect sequence; no provider request before choice | PASS network, command inspection pending |
| G04 | Basic Consent Mode: no tag or measurement before explicit stats choice | Anonymous fresh desktop/mobile network | PASS both |
| G05 | Reject: zero provider network | Anonymous desktop/mobile | PASS both |
| G06 | Analytics-only: one loader and actual measurement | Anonymous network, GA stream and event | loader + measurement PASS both; stream/event pending |
| G07 | Marketing-only: no GA4 | Anonymous desktop/mobile | PASS both |
| G08 | Accept: GA4 consented measurement | Anonymous desktop/mobile | PASS both |
| G09 | Withdrawal: ga-disable and zero new requests after action | Browser before/after navigation, network | PASS both observed route after longer window |
| G10 | Retain choice across page loads | Browser cookie plus reload | PASS |
| G11 | No ad personalization, Google signals, ad storage/user data when adapter is GA4 only | Actual gtag config + Tag Assistant | source PASS; live diagnostic pending |
| G12 | Configure cookie_domain, cookie_path and flags intentionally | Real first-party browser cookie metadata | FAIL against project secure/host-only standard; v0.1.4 candidate addresses |
| G13 | Configure cookie lifetime and renewal | Browser expiry compared with consent expiry, repeat visit | FAIL against project 180d consent scope; v0.1.4 candidate addresses |
| G14 | Remove opted-out local analytics cookies when consent withdrawn (project requirement) | Exact known names/domain/path disappear; preserve essentials | FAIL; v0.1.4 candidate cleanup |
| G15 | No preconnect, prefetch or preload of optional provider on generic cached HTML | Raw HTML + resource hint filters | FAIL Google DNS-prefetch; v0.1.4 candidate addresses |
| G16 | No duplicate GA4 page_view, correct stream and no sensitive page URL parameters | Live browser network and expected stream | pending after cutover |
| G17 | Verify in Tag Assistant using Google's consent debug workflow | Official diagnostic consent defaults/updates and tag state | pending |
| G18 | Verify actual provider receipt in GA4 Realtime/DebugView using legitimate test event | Provider UI | pending |
| G19 | GTM container consent templates / triggering | Owner-approved GTM configuration and preview | OFF; no GTM tag owner |
| G20 | Google Ads/remarketing marketing consent controls | Separate Google Ads settings and tag validation | OFF; no ad campaigns |

The candidate source explicitly uses Google documented commands and configuration fields. Tests distinguish network requests, stored cookies and provider ingestion; a pass in one does not imply another.
Sources:
- https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic
- https://developers.google.com/tag-platform/security/guides/consent-debugging
- https://developers.google.com/tag-platform/security/guides/privacy
- https://developers.google.com/tag-platform/security/guides/customize-cookies
- https://developers.google.com/analytics/devguides/collection/ga4/reference/config
- https://developers.google.com/tag-platform/security/concepts/cmp
- https://sitekit.withgoogle.com/documentation/advanced/manage-site-kit-placed-code/
- https://developer.wordpress.org/reference/hooks/wp_resource_hints/
Evidence: [live network run 6, 12/12](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47376980147), [browser cookie standards run 1](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47377054043), candidate v0.1.4 commit 55c012859ea7595eb615977bd6c8586d6b664c03.
