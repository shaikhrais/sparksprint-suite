# SparkSprint Consent Manager — local candidate 0.1.5

Independent self-hosted consent management candidate. No recurring consent provider, remote CMP assets, account registration or billing. Uses the official WP Consent API. Disabled by default; refuses enabling with recognized competing CMPs or absent API.

## Pages
- Dashboard: status, dependency and conflict checks.
- Banner and preferences: title, text, color, layout, duration, policy version.
- Consent categories: necessary, preferences, statistics, marketing.
- Services and tags: reviewed implementation requirements, not automatic detection.
- Cookie inventory: editable declaration fields and a preview of locally registered WP Consent API cookies; never enter values or personal information.
- Public inventory scan: bounded owner-triggered first-party HTML and response-cookie inventory, no third-party subresource fetches.
- Cookie declaration: public shortcode `[sscm_cookie_declaration]`.
- Consent records: optional local database history, aggregate category counts, retention pruning and admin-only CSV export.
- Verification and release: explicit QA checklist.

## Scope and safeguards
Fresh visitors default to opt-in; user choices are validated for expiry and policy version. WordPress server-side WP Consent API checks deny optional categories without a valid local receipt. Explicitly disable competing banner and optional tracking sources before enabling. This is not a universal script blocker; it does not automatically intercept every third-party loader and cannot certify consent compliance. Site Kit advanced mode may send denied-state requests; strict Basic Consent Mode requires separately verified tag gating per Google's documented integration. Do not enable Meta/Clarity until their routes and consent gates pass browser and provider tests.

No account signup, third-party consent request, logging of visitor IP, or provider secret is included. Public UI uses first-party assets. Local records are optional and bounded to 10,000 total and 1,000 daily, with automatic retention pruning. Records contain a one-time hashed receipt, server timestamp, policy and categories; they are browser-submitted declarations, not identity proof. No IP, user agent, URL, email or customer ID is stored by the plugin. A cached expired guest nonce or capacity limit can prevent a receipt record without invalidating the local consent choice. Full browser-execution scanner, advanced script gating, region support, certification and complete feature parity remain pending. No automatic live deployment.

Official references: https://wordpress.org/plugins/wp-consent-api/ and https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic .

Tests: `node tests/consent.cjs`; PHP syntax and live WordPress browser QA must pass before activation.

Use the public scan only on this owned WordPress site. It is based on WordPress safe HTTP API and does not send auth or visitor cookies, follow redirects or request any discovered resources. Private/password-protected/WooCommerce account/cart/checkout pages are excluded; the scan is limited to 200 routes in batches of five. A static inventory cannot detect or verify JavaScript-set cookies.

## Optional GA4 Basic Consent Mode
Disabled by default. In Site Kit settings keep the Analytics connection for reporting but disable native code placement and native Consent Mode; also disable native GTM placement and remove other Google tag owners. Configure only the reviewed GA4 measurement ID in Banner and preferences. The local banner inserts the Google Analytics tag after valid explicit statistics consent on a public anonymous page; advertising remains denied. It sends only an origin/path page location and an empty referrer override, and refuses initialization if an existing Google tag or data layer is detected. Disable enhanced measurement features that can capture unreviewed data, and verify the property data redaction settings. Meta and Clarity are not initialized. Re-run network QA before ads. References: https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic and https://sitekit.withgoogle.com/documentation/advanced/manage-site-kit-placed-code/.

GA cookie configuration: host-only, Path=/, Secure and SameSite=Lax; expiry does not exceed the remaining consent period, no sliding renewal. On deny/withdrawal only the reviewed GA names _ga and _ga_<measurement suffix> are expired with exact / path, using host-only and previously observed same-host domain scope. Current and subsequent provider initialization remains blocked. No broad site-storage deletion and no essential cookie deletion. The Google Analytics opt-out flag is set on each denied page. See https://developers.google.com/analytics/devguides/collection/ga4/reference/config and https://developers.google.com/tag-platform/security/guides/privacy.

Approval scope: GA4 runs only on reviewed anonymous public routes listed in Banner and preferences. Route names not listed are denied, as are all existing WordPress privacy contexts. Default reviewed paths are home, audit, contact, consultation and service enquiry. Extend the list only after reviewing each page. Owner-run browser inventory: from the plugin directory install Playwright separately, then run `node tools/browser-inventory.cjs fresh` or one documented choice. It observes five fixed public routes and returns names, attributes and external host categories, never values. It is not a remote consent service or an automated universal blocker.

Authentication: Site Kit sign-in module tag is suppressed on ordinary marketing pages using its own module-tag block filter, while native login, WooCommerce account, admin/profile, and explicit login/register routes remain available. Does not disconnect Google sign-in or delete authentication cookies. Source: Site Kit 1.193.0 module tag implementation.
