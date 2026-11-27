# Staging acceptance checklist
Version 0.1.0 is a code milestone, not a production release. All modules have minimal scope; advanced customer onboarding, live payment subscriptions, reporting history/automations, call integrations, staff role lifecycle and backups remain pending. Source code includes tests. Installable ZIPs deliberately exclude test scripts and developer-only files.
1. Establish the Hostinger staging copy and confirm tested restore, PHP version, WP version, site URL, SMTP disabled, no production payment credentials, private/blocked indexing. Use synthetic records only.
2. Install each plugin separately on clean test WordPress. Run PHP syntax on all files, PHP smoke scripts and WP tests (see each README), then repeat all with current live plugin set in staging.
3. Analytics: confirm no tag before opt-in, no duplicate tags, opt-out works, no personal/contact values in events, correct GA4 property and realtime only after consent, no tag on portal/admin/checkout.
4. Lead/booking: validate submissions and admin capabilities; duplicates and opt-out; never send live emails/calls. Confirm booking correlation back to canonical lead before using both in production.
5. Sales: independent activation, manager assignments, agent access restricted, opt-out blocks, manual log no live calls.
6. Services/proposals/commerce: valid package amounts, published-only catalogue, draft sample creation, quote math, status and invoice transitions, no live charging. Preserve existing WooCommerce checkout.
7. Customers: two synthetic accounts with separate business records, login required, no cross-account access, no cache leakage. Portal excluded from page/CDN cache.
8. SEO: validate title/canonical/meta and native sitemap; no duplicate output with other SEO tools; schema based on verified business details.
9. Projects/support/team/reporting/audit: admin permissions, assignments not authorization, validation, totals and source references, no public exposure, retention/restore verification.
10. Theme: test preview on desktop/tablet/mobile, keyboard and contrast, menus, existing Elementor content compatibility, logged-in/checkout pages, no stale links. Do not replace existing live theme until owner verifies preview.
11. Record each test result and exact ZIP SHA-256; failed checks block production. Review releases separately with Ray.

## Expanded release gates (24 plugin target)
- Portal: native WordPress authentication, password recovery and logout; separate manager/agent/customer synthetic accounts, admin recovery; verify portal page cache bypass and form handlers. Keep wp-admin restrictions disabled until all assigned role workspaces are proven.
- Backup: verify the host full backup first; test encrypted ZIP, password-required extraction, database restoration in a disposable database, row counts and asset hashes. Never store or transfer production database archives in public directories or shared development workspaces.
- Subscriptions: test billing schedule and lifecycle in non-production; no charges until provider sandbox, webhook authentication, reconciliation and explicit approval.
- Content: verify separately scoped customer approvals, revision requests and safe publication gates. Healthcare clients need profession-specific approval under regulatory standards; no patient information.
- Campaigns: verify draft budget and internal performance data; no campaign launch, outbound email or expenditure without approval.
- Notifications and VoIP: test simulated data only, consent/opt-out and permissions; no live calls, SMS, email or automated recordings.
- Partner/referrals: verify deduplication, attribution and commissions, no outreach or actual payouts.
- Workflows: test internal task triggers, completion and idempotence; no automatic external actions.
- Plugin Manager: verify inventory/dependency readiness and status against actual installed modules; no automatic updates, deletion or activation.
