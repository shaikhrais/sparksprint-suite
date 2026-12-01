# SparkSprint Leads 0.1.0

Standalone, private prototype. WordPress 6.4+, PHP 7.4+, single-site activation. No dependency on other SparkSprint plugins, Elementor, WooCommerce, or remote SaaS.

## Private staging setup

1. Back up the site. Install the `sparksprint-leads` folder in an isolated staging WordPress and activate **SparkSprint Leads**.
2. Verify the admin menu appears only to trusted `manage_options` users. Keep that permission limited.
3. Create an unpublished/staging consultation page containing shortcode `[sparksprint_lead_form]`. On cached sites exclude that page from full-page caching, otherwise WordPress nonces can expire in cached markup.
4. Set the site's real privacy policy, review consent copy and publish only after owner approval. No emails, texts, dialling, analytics, external integrations, or other outbound communication are performed by this plugin.
5. Use the private admin menu to create or update business leads, stage, notes, follow-up date and sticky do-not-contact request. A manually researched lead defaults to unknown permission. Public submission records explicit inquiry-reply permission and optional marketing consent with UTC timestamp and wording version; these fields are evidence for human review, not automated sending authority.

Exact normalized email is a unique index, including a concurrent insert safeguard. Duplicate submissions never overwrite existing permission or opt-out. Same exact website/phone are review signals (not merges). The public form avoids confirmation of whether a particular address is on file. Honeypot and a short-lived, salted per-address coarse throttle are supplemental measures, not a production-grade abuse defence; raw address is not deliberately stored by the plugin.

Business contact information only: do not store medical information, patient data, financial credentials or other sensitive information. Data remains private in a WordPress database table with admin-only access and no REST exposure. Disabling/uninstalling preserves records. Back up and define retention, access requests, opt-out/suppression and protected erasure processes before production. The prototype does not include automated erasure/export, granular sales-team roles, immutable contact history, automated marketing, booking, quotas, or file uploads. Admin notes are editable; no audit log yet. Phone/website duplicate review uses exact stored values; canonicalization across URLs/phone variants is future work. This is a single-site pilot, not an approved multi-tenant CRM.

## Tests

- `php -l sparksprint-leads.php`
- `php -l tests/wp-smoke.php`
- In a disposable local/staging WordPress, activate the plugin and run `wp eval-file wp-content/plugins/sparksprint-leads/tests/wp-smoke.php`. It creates synthetic addresses in the reserved .test namespace, tests validation, dedupe and consent, and cleans up.
- Manually test the rendered shortcode, missing/expired nonce rejection, field-validation errors, duplicate response, opt-out, and admin list/update as administrator vs ordinary subscriber. Test desktop and mobile. Ensure staging has mail/external services disabled; plugin itself never sends.

No claim of deployment or runtime verification is made until these tests pass in an actual staging WordPress.

Current local check: `python tests/static_check.py` passed five source-level assertions (entry points, authorization order, consent validation, duplicate/opt-out guards and no outbound communication). Basic delimiter check passed. PHP CLI and WP-CLI are not installed in the available executor, so PHP lint and WordPress integration smoke tests remain pending. These source checks do not establish runtime correctness.

The private lead register displays the stable numeric Lead ID beside each business. An optional sales plugin can reference this ID without copying contact information.

## Version 0.1.1
Optional social-plan shortcode mode accepts only whitelisted content counts, platforms and add-ons, recording a quote-only summary in the existing notes column for new social-media leads. Deduplication and consent protections unchanged. No new table or messaging.

Lead table opts into the shared loaded-row filter and sort when Portal is active; existing pagination, permission messages and update forms are unchanged.

## 0.1.4
The owner can correct the stored website URL on the existing private lead update form for lead-specific manual audit reporting. URL validation is reused from lead capture; old forms without the field preserve the existing value. This does not alter reply/marketing consent or remove an opt-out, merge records, access the site, check reachability, or communicate externally. The Sales report builder applies its narrower clean public URL syntax rules.

### 0.1.6
Explicit Elementor CRM Inquiry action and simplified audit shortcode `[sparksprint_lead_form audit="1"]`; new records trigger fixed owner notice and one-time audit receipt only on the exact audit path. No marketing consent is inferred.
