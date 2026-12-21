# SparkSprint Meta Leads — staging candidate 0.1.1

Requires the existing SparkSprint Leads plugin. Disabled unless all six secret/config constants are set server-side (`SPARKSPRINT_META_APP_SECRET`, `VERIFY_TOKEN`, `PAGE_TOKEN`, `PAGE_ID`, `GRAPH_VERSION`, `FORM_IDS` with the same prefix). Never commit secret values or print them. Use an approved staging page and form; form must collect business name and valid email. No consent inferred. No outbound contact or advertising. Queue stores IDs only, and existing email duplicate/opt-out records are preserved. This is a first-party prototype, not a multi-client integration.

Meta verification, app role, Page subscription, permissions and form mapping remain pending. Configure the webhook for the Page `leadgen` field only after staging is protected and verified; callback is the actual WordPress REST URL for `/sparksprint-meta/v1/leads`. Meta expects a plain challenge response. Queue currently processes hourly; verify WP-Cron health and adjust approved cadence before launch. Missing business name/email and unmatched field mapping should be reviewed manually, not fabricated. Review retention for queue records, and add restricted admin queue visibility/retry and operational alerts before release.

Official docs: https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-leadgen/ and https://developers.facebook.com/docs/marketing-api/guides/lead-ads/retrieving/v2.8/.

Required acceptance: lint both plugin files in PHP 7.4/8.2, disposable WordPress activation, legitimate callback verification, signed synthetic lead delivery from Meta's testing tool, replay without duplicate, reject invalid signature and wrong Page/form, retry temporary Graph error, handle interrupted worker, preserve opt-out, report only sanitized status. Never test using real leads until approved.

The admin-only Tools → SparkSprint Meta Leads page summarizes queue counts and whether local configuration is present, without displaying credentials or contact information. Connection status remains unverified until a provider test lead succeeds.

Local evidence: PHP 8.4 syntax and ten isolated synthetic fixture checks passed; these fixtures mock WordPress and the queue and are not a WordPress runtime test.
