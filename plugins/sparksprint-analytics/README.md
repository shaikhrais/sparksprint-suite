# SparkSprint Analytics v0.1.0 (private prototype)

Independent WordPress plugin, no required third-party WordPress plugins, offering a basic-mode, opt-in Google Analytics 4 integration. Uses Google-hosted GA4 only after the visitor affirmatively consents. It is not a replacement for a complete consent management platform or Google Analytics itself.

## Features

- Default off, administrator-only Settings → SparkSprint Analytics. WordPress Settings API uses the regular capability and nonce checks. Rejects invalid measurement ID and paths; consent/privacy review is required before enabling.
- Explicit reviewed public URL allowlist, HTTPS only. No tracking on logged-in, password-protected, search, error, checkout, account and other ineligible pages. Query strings and hash fragments cause tracking to be skipped completely rather than risk sending personal information embedded in URLs. Static allowlist is an additional gate, not proof a page is safe: review every route.
- No Google script is emitted server-side or requested by this plugin until a saved affirmative choice. Decline and allow buttons have equal prominence; a persistent Analytics preferences button reopens the choice. Invalid, missing or expired preference fails closed. Choice is stored locally for up to 180 days; no consent identifier or third-party consent logging.
- Google Consent Mode basic pattern; advertising storage, advertising user data and personalization denied; Google Signals and ad personalization flags disabled. Explicit page view only; no form data, CRM data, user ID, full referrer or query content intentionally sent. Page title is generic and approved path is used. Browser/device data and the GA4 processing inherent to visitor measurement remain possible; never describe this as anonymous or claim zero personal information.
- Uses reserved first-party cookie prefix `ssga`; withdrawal disables the current stream, attempts to erase its own visible analytics cookies, then reloads with denial. Cross-tab changes are observed. Withdrawal cannot undo data already sent, and cookie deletion and storage persistence depend on browser capabilities. If preference cannot be persisted, the visitor sees a warning; the current tab stops and avoids reloading into old consent.
- Conservative duplicate guard: known installed/active tag integrations (including network-active Site Kit) block the plugin. Browser checks for existing Google globals or a known Google script before inserting the tag. This is defense-in-depth, **not** proof every possible late-loading, proxied or custom code injection is detected. Existing tags remain unaffected until their owner has deliberately migrated them.

## Staging setup

1. Back up and create a staging copy. Upload the independent plugin folder/ZIP and activate **on staging**, where no live GA stream is connected. Site Kit and other existing tag sources must not be auto-disabled or quietly overridden.
2. Inspect all existing tag sources, including WordPress plugin inventory, WPCode Header & Footer, other snippets, theme, Elementor Custom Code, WooCommerce integrations and any CDN/host-side tag injection. Make a reversible migration plan and review with the owner. On SparkSprint the previously installed Site Kit was activated; its existing connection is expired. Leave it untouched until the owner approves replacement and verifies configuration with the actual Google account.
3. In GA4, select/create the intended staging property and web stream. Verify its hostname; copy only the nonsecret G- measurement ID. Disable Enhanced Measurement, Google Signals, ads personalization, cross-domain measurement and linked advertising features for this minimal integration; check data retention, URL redaction, access, privacy disclosures and applicable rules. This plugin cannot retrieve or verify Google property-side settings.
4. Add exact public paths (e.g. `/`, `/services/`, `/contact/`) one per line. Exclude checkout, account, authentication, staff, preview, private, medical/patient and other sensitive content. The plugin defaults to the homepage only. Confirm privacy review, then enable.
5. Check a public HTTPS staging page with a clean browser. Confirm banner and preferences are reachable with keyboard; compare allow/decline options; verify text and privacy policy link. Only proceed with production activation after review of staged evidence, backup/rollback and approval.

## Verification before production

Synthetic tests do not make network calls; actual Google collection still requires authorized Google property setup and a staging test.

- Browser private session, devtools Network: no requests to Google Analytics or Tag Manager before choice; no tags on decline and after navigation/reload.
- Allow consent on an eligible path: exactly one Google tag load; use Google's Tag Assistant and GA4 Realtime/DebugView to confirm one page view, correct stream, advertising consent denied and sanitized page URL. Reject when another tag provider is active; verify *all* website tags independently.
- Reopen preferences and decline. Check subsequent navigation/reload, a second tab, and blocked/expired storage; verify no new measurements and clearing of this plugin's own prefixed cookies. Prior measurements cannot be recalled.
- Verify query/hash URLs, wrong paths, logged-in pages, checkout/account, search, preview, protected pages, error responses, mobile layout, caching and accessibility. A missing WordPress footer hook or JavaScript blocker safely prevents the plugin from measuring.
- Check admin: a non-admin cannot access/save configuration; a missing/invalid Settings API nonce is rejected; IDs beginning AW-, GTM- and UA- do not enable tracking; any active recognized Google integration blocks. Check per-site settings on multisite.
- No promise to track all visitors: analytics blockers, browser settings, declined consent, restricted paths and intentionally disabled query URL tracking reduce coverage. Campaign attribution, conversion events and a full CMP for other tracking sources are outside v0.1.0; add only after privacy review and purpose-appropriate consent.

## Tests

`node --check assets/consent.js`

`node --test tests/consent.test.cjs` (10 synthetic tests passed during development)

When PHP is available:

```sh
php -l sparksprint-analytics.php
php -l uninstall.php
php -l tests/settings-smoke.php
php tests/settings-smoke.php
```

PHP executable and an actual WordPress runtime were unavailable in the development environment. PHP lint, PHP smoke tests and the staging WordPress/GA4/browser proof are **pending**, not completed. JavaScript tests use synthetic DOM/storage/network stubs; they do not verify Google or a live browser.

Official references: [WordPress Settings API](https://developer.wordpress.org/plugins/settings/settings-api/), [Google basic consent mode](https://developers.google.com/tag-platform/security/concepts/consent-mode), [Google consent setup](https://developers.google.com/tag-platform/security/guides/consent), [GA4 configuration fields](https://developers.google.com/analytics/devguides/collection/ga4/reference/config).

## Rollback

Disable the plugin settings, purge staging/page caches, verify the Google tag is gone and review remaining site's analytics integrations. Don't delete unrelated analytics cookies/settings. Deactivation alone cannot remove cookies already stored in visitors' browsers, affect their preferences, or erase data already sent to the provider. Uninstall removes only this plugin's options for the current site; multisite removal is explicitly per-site.

## Site Kit consent bridge (0.2.0)

Separate, disabled-by-default configuration in **Settings → SparkSprint Consent Preferences**. When Site Kit owns the Google tag and WP Consent API is active, the bridge supplies an opt-in consent type and a single consent choice interface. It does not load a second tracker. The two equally available buttons Accept and Decline grant or deny optional analytics and marketing together; existing granular choices are respected until the visitor changes them. Declining leaves functional website features available. No timer or automatic consent. Reopen preferences to withdraw. The bridge is not a universal third-party script blocker: verify the actual Site Kit, WooCommerce, Meta and Clarity integrations independently before claiming site-wide enforcement. An enabled banner is not evidence of privacy compliance.

Follow [Google Site Kit consent mode documentation](https://sitekit.withgoogle.com/documentation/features/consent-mode/) and the [WordPress Consent API](https://wordpress.org/plugins/wp-consent-api/). Staging test: no opt-in by default; Accept grants analytics and marketing; Decline denies both; reload and reopen preferences; preserve earlier granular choices; verify real tag behavior in a fresh anonymous browser. Do not enable any independent Google tag while Site Kit owns the existing tag. Do not create or send any lead event until the exact contact form and successful submission event are verified, and no PII is passed.

## Contact conversion candidate (0.2.1)

**Settings → SparkSprint Contact Conversion** configures a reviewed Elementor contact widget ID, exact public page path and existing GA4 Measurement ID. Disabled by default and requires the consent bridge. It uses the site's existing Google tag and listens only to Elementor's successful form event following a submit on the exact unique widget. It never reads form values and sends only the fixed event name, fixed lead source and sanitized page path. Newsletter forms, other widgets, failed submissions, duplicate success callbacks, non-consenting users and authenticated sessions are excluded by the candidate logic.

The integration must be verified against the actual Elementor Pro runtime on a disposable/staging contact form before live activation. Synthetic JavaScript tests are not evidence of live Google delivery. Do not use raw click, generic form_submit, or thank-you page visit as a lead. Do not submit a live contact form without authorization to send a marked test inquiry. The user must approve any staged-to-production activation and the live privacy/consent test. Official reference: [Elementor form widget](https://elementor.com/help/form-widget/), [Google recommended events](https://developers.google.com/analytics/devguides/collection/ga4/reference/events).

### 0.2.3
Optional audit conversion tracks only a newly saved audit record, a server-issued short-lived consumed receipt and affirmative statistics consent. Disabled until reviewed. Exclude the route from full-page caching.
