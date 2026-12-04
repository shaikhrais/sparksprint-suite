# Official documentation-first setup
Verify the installed version and current docs before changes.

## Forms and spam
- [Contact Form 7 setup and docs](https://contactform7.com/docs/): configure required fields and valid Mail settings. [Flamingo storage](https://contactform7.com/save-submitted-messages-with-flamingo/): use Flamingo for stored submissions; verify owner-confirmed email separately.
- [CF7 spam filtering](https://contactform7.com/faq/i-get-spam-messages-through-my-contact-forms-how-can-i-stop-them/) and [Zero Spam WordPress directory](https://wordpress.org/plugins/zero-spam/): if using Zero Spam, confirm the CF7 integration is enabled after adding CF7, and use local checks before optional external services.
- [CF7 repeat submission advice](https://contactform7.com/2019/11/26/preventing-multiple-submissions/): do not block legitimate customers merely because their email was used previously. If the user selects exact short-window duplicate suppression, keep distinct enquiries accepted. Avoid collecting duplicate raw form fields or using a fake success status that triggers new conversion events.
- [CF7 DOM events](https://contactform7.com/dom-events/): successful mail submission is distinct from validation, spam, and failure. Use documented native integrations first.

## Google
- [Site Kit code placement](https://sitekit.withgoogle.com/documentation/advanced/manage-site-kit-placed-code/): select one owner for the tag; confirm exact property, stream, snippet setting, logged-in-user exclusion, conversion tracking settings.
- [GA4 DebugView](https://support.google.com/analytics/answer/7201382) and [troubleshooting](https://developers.google.com/analytics/devguides/collection/ga4/troubleshoot): separate DebugView UI access from actual measurement delivery. Use official Realtime/Data API readback where authorized, not a recreated property.
- [GA4 privacy controls](https://support.google.com/analytics/answer/9019185) and [data redaction](https://support.google.com/analytics/answer/13544947): verify stream email and relevant query-parameter redaction, preserve intended attribution parameters, and don't deliberately send personal data as a test. Official Admin API supports [readback](https://developers.google.com/analytics/devguides/config/admin/v1/rest/v1alpha/properties.dataStreams/getDataRedactionSettings) and [update](https://developers.google.com/analytics/devguides/config/admin/v1/rest/v1alpha/properties.dataStreams/updateDataRedactionSettings). Request only necessary authorized scopes; use exact property and stream.

## Consent
- [Complianz developer integration guide](https://complianz.io/help/wordpress/configuration/developers-guide-for-third-party-integrations/) documents the category consent API and hooks. Consent signals and strict absence of optional network traffic are distinct checks. Test initial page state and withdrawal; do not count a removed script as proof that no request occurred.
- Google native consent mode may transmit denied-consent signals; if the explicit criterion is zero optional network traffic, verify that requirement independently and do not weaken it to get a pass. Native plugin setup is preferred over custom code.

- [Official Site Kit consent setup](https://sitekit.withgoogle.com/documentation/features/consent-mode/): Site Kit requires WP Consent API plus a compatible banner. If Site Kit owns Google consent mode, disable the banner provider's redundant Google consent-mode integration to avoid conflicting signals. Do not assume this is strict script blocking.
- [Google Basic versus Advanced consent mode](https://developers.google.com/tag-platform/security/concepts/consent-mode): strict zero-request acceptance requires Basic mode; loading a Google tag with denied storage is Advanced behavior and is not a strict pass. Verify native script blocking before choice, rejection, withdrawal, and consented delivery on staging; no production switch without successful QA.

## Meta and Clarity
- [Meta Pixel documentation](https://developers.facebook.com/docs/meta-pixel/) and [official WordPress plugin source](https://github.com/facebookincubator/Facebook-Pixel-for-Wordpress): verify the actual installed version, data sharing/matching, one QA destination, and consent before events. A manual test event proves transport only; actual successful CF7 Lead and provider receipt are required separately.
- [Clarity FAQ](https://learn.microsoft.com/en-us/clarity/faq): exclude tracking from private/admin/customer routes at collection; dashboard filters after recording do not prevent capture. Keep Clarity disconnected if public-only recording is not verifiable.
