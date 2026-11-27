# SparkSprint WordPress suite — independent modules

Decision: own the code for reusable product modules, rather than requiring a collection of free third-party plugins. WordPress itself remains the host platform; Google, payment processors, lawful calling providers and email transport are external integrations, not code to recreate. Do not remove or replace live dependencies until equivalent features pass a staging test. No production publishing without Ray's approval.

## Release groups

| Module | Purpose | First release scope | Remaining |
|---|---|---|---|
| sparksprint-agency | Reusable block theme | native layout, global design tokens, responsive navigation, page and content templates | site design migration and responsive runtime QA |
| sparksprint-analytics | Consent & GA4 | consent-first site tag configuration, basic analytics | connect correct property, verify realtime and conversions |
| sparksprint-leads | CRM | lead registration, duplicate checks, consent evidence, admin pipeline | assignments, events and staff dashboard |
| sparksprint-services | Service catalogue | admin packages and shortcode | ordering via commerce adapter |
| sparksprint-seo | SEO/local SEO | meta and organization profile, native sitemap | Search Console, redirects, reporting |
| sparksprint-booking | Consultation | manual appointment requests and statuses | availability calendar and confirmations |
| sparksprint-proposals | Quotes | private quote builder | controlled delivery, proposal signature |
| sparksprint-sales | Telecaller | assigned lead view, manual notes, permission gates | calling provider adapter |
| sparksprint-customers | Portal | customer-scoped accounts, profile and dashboard | onboarding and billing |
| sparksprint-commerce | Orders | orders, subscription and invoices via verified WooCommerce/payment adapter | recurring payment sandbox |
| sparksprint-projects | Projects | tasks and scoped customer asset workflow | approval and revisions |
| sparksprint-reporting | Reports | funnel, MRR, CAC and expense summaries | analytics integration |
| sparksprint-team | Staff | role-scoped permissions, training, commissions | hiring and payroll reconciliation |
| sparksprint-support | Support | tickets and internal queue | approved customer notifications |
| sparksprint-audit | Audit | activity records and backup policy | verified backup restore |

Each plugin: uniquely prefixed functions, independent activation, versioned migration, permissions and nonce validation, no secret storage in public settings or logs, no external messages on install, explicit uninstall policy preserving records, docs, test fixture, install ZIP. Integration via documented hooks/APIs and optional adapters; no forced parent plugin or theme. If a module uses another module, detect it and expose only the optional integration. Avoid duplicate lead records: leads plugin is the authoritative record; optional booking and sales adapter contribute to it, not separate CRM.

## Development gates
1. Build each module locally and statically inspect. PHP/WordPress runtime not present on this computer; never claim runtime tests passed until actual staging verifies.
2. Review WordPress admin inventory and backup with Hostinger. Existing live site has Elementor/Pro, WooCommerce, Stripe, Meta, WPCode, Hostinger; Site Kit just activated, existing connection expired. 21 installed, 10 active after activation. Do not bulk-update, delete or disable plugins.
3. Upload candidate ZIPs to a staging WordPress, activate individually on clean installation, run functional synthetic tests. Confirm installation and functionality against existing PHP and WP version, permission boundaries, public/front-end, mobile and database upgrades.
4. Integrate and stage theme separately. Confirm current content, forms, navigation, customer checkout and redirects survive. Restore staging backup and test rollback.
5. Publish only with explicit approval and verified release evidence. Track exact versions, test pass/fail and production status separately.
6. Sales and audit offers progress in parallel. No automated outreach, spending, live calls or external messages without approval.

## Approval currently needed
Which Google Analytics property account owns SparkSprint: the designated Google account or the designated Google account? Existing Site Kit token expired. With own analytics plugin direction, choose one tag route; do not enable two competing tag emitters. Property setup, consent UI, opt-in/opt-out and real-time verification required before saying visitor tracking works.

## Expanded suite (25 standalone plugins + theme)
- Portal: native login, role-based sales/customer route and opt-in wp-admin restrictions; administrator recovery retained.
- Backup: encrypted bounded database and wp-content export; full host backup and restore still required.
- Subscriptions: manual subscription lifecycle and renewal records, not automatic payment.
- Partners: private partner directory and referral lifecycle, no actual referral payouts.
- Content: draft/revision/approval record, regulated healthcare approval gate, no publication.
- Campaigns: planned budget, internal approval and measured results entry, no ad launch.
- Notifications: private draft/review and channel permission records, no actual sending.
- VoIP: provider readiness, manual call records and opt-outs, no actual calls.
- Workflows: assigned internal tasks and dashboard due-date reminders, no scheduled external actions.
- Manager: read-only module inventory and compatibility/dependency indicators, not runtime verification.

Current target is 25 separate plugins plus the theme. Code package is a staging prototype, not a production release. For live operations the remaining work includes actual role-scoped customer/delivery screens, provider sandbox integration, subscriptions/payments, notification transport, calling, customer-facing content approvals, workflow automation, staging and production acceptance.

### SparkSprint Mail (25th module)
Independent administrator-only Hostinger mailbox integration for manual inbox reading and single-message sending. No automatic outbound campaigns or provider credentials in source; configure mailbox-specific authorization separately and verify receiving/sending in an isolated test account before production use.
