# SparkSprint Consultation Requests

Version 0.1.0. Independent WordPress plugin; requires WordPress 6.5+ / PHP 8.0+. No other plugin or paid service required.

## Install in staging only

Zip the `sparksprint-booking` directory, install it using Plugins → Add New → Upload, and activate. Add `[sparksprint_consultation]` to the intended consultation page and set a complete WordPress privacy policy. Confirm the site time zone is appropriate.

A visitor submits a business name/email, optional phone/date and preferred time, with a separate affirmative request-response permission. The private consultation queue is available only to administrators in **Consultations**. The administrator can record a mutually agreed appointment and status manually. No automatic email, phone call, third-party calendar operation, marketing subscription, payment, or confirmed appointment occurs. Record consent withdrawal and cease contact; if deletion is appropriate, use the WP privacy tools or delete the record. Avoid storing any sensitive information in titles or contact fields.

The form uses nonce, hidden honeypot, email/IP digest-based transient throttling (no raw IP stored), input validation, local redirect and field escaping. Public endpoint protection is best-effort; cached pages may contain expired nonces, proxy deployments can share an IP limit, and transients are not atomic under concurrency. Test behind the actual cache/proxy and add compatible edge rate limits if necessary. It is not intended for high-volume booking or patient intake.

## Privacy and data lifecycle

The plugin stores contact details, preference, consent record/version/time and scheduling status in privately scoped WordPress records. It implements WordPress Personal Data Exporter and Eraser integration. Data is retained on deactivation/uninstall, so administrators can intentionally decide disposition; configure a retention policy and review records/backups. No custom automatic cleanup or consent revocation workflow is included. Do not enable live until owner reviews the privacy notice, retention period, access controls and the context of local requirements.

## Staging acceptance

Create a page; submit synthetic data via a logged-out browser; verify a single private request, a generic confirmation message, and no outbound message. Test missing nonce, invalid fields/date, missing consent, honeypot, repeated submission, logged-in visitor, cached page, non-admin direct post edit/list access, REST visibility and public search. As administrator update status and appointment; verify invalid dates or scheduling without time leave previous data unchanged. Test personal data export/erase with synthetic record, then confirm page works with a separate theme and no other SparkSprint plugin. Check mobile and keyboard access.

Development environment has no PHP or WordPress runtime. Static structure tests and standalone PHP date-validation test are included; WordPress execution and browser end-to-end tests are pending. This package is not production-ready until those pass.
