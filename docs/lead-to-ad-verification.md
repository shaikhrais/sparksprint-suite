# SparkSprint lead-to-ad verification
## Official references
- [Elementor form actions](https://developers.elementor.com/docs/form-actions/action-structure.html), [run](https://developers.elementor.com/docs/form-actions/action-run.html), [custom field values](https://elementor.com/help/custom-labels-values-in-select-radio-and-checkbox-form-fields/): configured action, validated record fields, explicit checkbox value.
- [WordPress safe redirect](https://developer.wordpress.org/reference/functions/wp_safe_redirect/), [no-cache headers](https://developer.wordpress.org/reference/functions/nocache_headers/), [Transients](https://developer.wordpress.org/apis/transients/): redirect safely with 303, no cache for receipt or nonce, transient may disappear early; fail closed and never infer success from a URL alone.
- [GA4 recommended events](https://developers.google.com/analytics/devguides/collection/ga4/reference/events): `generate_lead` with source; never invent monetary value or include PII.
- [Google Ads GA4 conversion import](https://support.google.com/google-ads/answer/2375435): link property, mark event as key event, import after observing a real test event. Import propagation may take up to 24 hours; do not interpret it as a delivery failure prematurely.
- [CRTC CASL FAQ](https://crtc.gc.ca/eng/com500/faq500.htm): record explicit consent, include sender identification and tested unsubscribe before any future marketing delivery.

## Release checkpoints
1. Exact package artifact and WordPress smoke/browser checks pass. Install only the approved modules.
2. Audit page draft post 704: verify mobile/desktop CTA and required business/email/website fields; avoid unintended cached nonces. Preserve public contact and popup.
3. Contact and popup: explicitly add CRM action with business name and unchecked reply-permission field; retain notification and submission collection.
4. Submit fictional owner-controlled QA enquiries. Check actual CRM row, consent, email receipt, existing record/suppression intact. Test duplicate and invalid submission.
5. Newsletter: separate initialized register, source, consent version/time and sticky withdrawal. Test opt-in, duplicate and suppression. Do not import unproven historical addresses; draft first issue only.
6. Audit conversion: require actual newly stored lead, validated one-use receipt, affirmative statistics consent. Test no consent, invalid receipt, reload and duplicate, and verify GA4 DebugView/Realtime. Never send personal information to GA4. Cache exclusion required. In Google Ads import verified GA4 key event; ensure QA traffic excluded from business reports.
7. Review actual Google Ads account and create paused draft; confirm whether CAD $10 is total or daily before activating. No spend until readiness and owner budget approval. Measure qualified lead and customer conversion rather than guaranteed results.
