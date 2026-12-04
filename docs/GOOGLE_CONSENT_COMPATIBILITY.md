# Google consent compatibility — SparkSprint local CMP
Revision 2026-12-04. Google Basic Consent Mode for the existing GA4 web stream only. This is an engineering compatibility assessment, not Google CMP certification, Google Ads approval or legal certification.

| ID | Official requirement / project privacy release gate | How to test | Status for v0.1.4 |
|---|---|---|---|
| G01 | Single tag ownership, no automatic competing Site Kit code | Site Kit connected Analytics summary + anonymous HTML | PARTIAL: one expected page_view each route/device; desktop Contact Us second loader request needs attribution |
| G02 | Set all four Google consent types explicitly | Inspect actual gtag command queue and Tag Assistant Consent panel | PASS automated actual gtag queue; manual Tag Assistant pending |
| G03 | Default deny before Google config | Inspect sequence; no provider request before choice | PASS all four defaults denied, then stats grant before config; no network before choice |
| G04 | Basic Consent Mode: no tag or measurement before explicit stats choice | Anonymous fresh desktop/mobile network | PASS both |
| G05 | Reject: zero provider network | Anonymous desktop/mobile | PASS both |
| G06 | Analytics-only: one loader and actual measurement | Anonymous network, GA stream and event | PASS both devices, exact expected stream and one redacted page_view |
| G07 | Marketing-only: no GA4 | Anonymous desktop/mobile | PASS both |
| G08 | Accept: GA4 consented measurement | Anonymous desktop/mobile | PASS both |
| G09 | Withdrawal: ga-disable and zero new requests after action | Browser before/after navigation, network | PASS both devices zero requests and analytics cookies removed |
| G10 | Retain choice across page loads | Browser cookie plus reload | PASS |
| G11 | No ad personalization, Google signals, ad storage/user data when adapter is GA4 only | Actual gtag config + Tag Assistant | FAIL project GA4-only gate: denied ads signals but unexpected AW- endpoint confirmed; provider tag destinations awaiting inspection. |
| G12 | Configure cookie_domain, cookie_path and flags intentionally | Real first-party browser cookie metadata | PASS both devices host-only, /, Secure, SameSite=Lax |
| G13 | Configure cookie lifetime and renewal | Browser expiry compared with consent expiry, repeat visit | PASS both devices analytics expiry no later than consent; cookie_update=false verified |
| G14 | Remove opted-out local analytics cookies when consent withdrawn (project requirement) | Exact known names/domain/path disappear; preserve essentials | PASS both devices exact two GA cookies removed after denial and withdrawal |
| G15 | No preconnect, prefetch or preload of optional provider on generic cached HTML | Raw HTML + resource hint filters | PASS audit route raw HTML no optional Google resource references |
| G16 | No duplicate GA4 page_view, correct stream and no sensitive page URL parameters | Live browser network and expected stream | PARTIAL: all 8 route/device pageviews expected stream, URL and referrer redaction; 7/8 exact-one-loader, duplicate desktop Contact Us loader under investigation |
| G17 | Verify in Tag Assistant using Google's consent debug workflow | Official diagnostic consent defaults/updates and tag state | pending manual official Tag Assistant diagnostic |
| G18 | Verify actual provider receipt in GA4 Realtime/DebugView using legitimate test event | Provider UI | pending GA4 ingestion; network request observed only |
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

## v0.1.4 production evidence
[Run 7](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47378133330), mobile and desktop jobs success. Every one of the six states in each browser passed strict network, cookie metadata and command queue checks. Analytics-only and accept-all each produced one expected, redacted page_view; fresh, reject, marketing-only and withdrawal produced zero Google/Meta/Clarity requests. Known GA cookies were Secure, host-only, Lax and capped to consent; both removed on denial. Tag Assistant manual/vendor-side receipt and other site routes remain unverified. Not a certified CMP.

## Multi-route and dynamic inventory follow-up
[Multi-route test](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47378717131) measured all 8 expected pageviews, correct stream, redacted URL and omitted referrer. Contact Us desktop saw 2 loader requests but only one pageview. Both desktop/mobile withdrawal on final route left no GA cookies or request. [Inventory](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47379532820) found Google Identity cookies/scripts on public pages; Site Kit One Tap was already off. The official Site Kit 1.193.0 source exposes `googlesitekit_sign-in-with-google_tag_blocked`; candidate v0.1.5 uses that filter to preserve actual login contexts while suppressing ordinary marketing pages. Statistics-mode inventory also observed Google syndication endpoint; exact purpose not confirmed. HTTP429 stopped the scan; wait rather than retry. No Ads or GTM activation.

## v0.1.5 follow-up
[Run 9](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47381006157): zero Google Identity on the marketing audit route and all GA4 lifecycle checks succeeded. Both browsers emitted `pagead2.googlesyndication.com/ccm/collect` with an AW- destination on analytics-only and accept-all. This is an unexpected Google Ads destination in the GA4-only implementation, **not proof of personalized advertising or ads running**. [Google's documented destination management](https://support.google.com/tagmanager/answer/12131703) explains one Google tag can feed linked destinations. Inspect authenticated GA4 Admin > Data streams > Google tag > Admin > Manage Google tag > Destinations, and separate or remove only the unintended Ads destination if authorized. Do not delete the Analytics property or change campaigns. Provider inspection blocked by Google sign-in verification.
