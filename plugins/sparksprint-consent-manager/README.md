# SparkSprint Consent Manager — local candidate 0.1.0

Independent self-hosted consent management candidate. No recurring consent provider, remote CMP assets, account registration or billing. Uses the official WP Consent API. Disabled by default; refuses enabling with recognized competing CMPs or absent API.

## Pages
- Dashboard: status, dependency and conflict checks.
- Banner and preferences: title, text, color, layout, duration, policy version.
- Consent categories: necessary, preferences, statistics, marketing.
- Services and tags: reviewed implementation requirements, not automatic detection.
- Cookie inventory: editable declaration fields; never enter values or personal information.
- Cookie declaration: public shortcode `[sscm_cookie_declaration]`.
- Consent records: local visitor receipt; central history and export pending.
- Verification and release: explicit QA checklist.

## Scope and safeguards
Fresh visitors default to opt-in; user choices are validated for expiry and policy version. WordPress server-side WP Consent API checks deny optional categories without a valid local receipt. Explicitly disable competing banner and optional tracking sources before enabling. This is not a universal script blocker; it does not automatically intercept every third-party loader and cannot certify consent compliance. Site Kit advanced mode may send denied-state requests; strict Basic Consent Mode requires separately verified tag gating per Google's documented integration. Do not enable Meta/Clarity until their routes and consent gates pass browser and provider tests.

No account signup, tracker initialization, external consent request, logging of visitor IP, or provider secret is included. Public UI uses first-party assets. Central consent history, automatic browser scanner, advanced script gating, region support, certification and complete feature parity remain pending. No automatic live deployment.

Official references: https://wordpress.org/plugins/wp-consent-api/ and https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic .

Tests: `node tests/consent.cjs`; PHP syntax and live WordPress browser QA must pass before activation.
