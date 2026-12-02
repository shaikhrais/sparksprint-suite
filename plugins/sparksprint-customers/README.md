# SparkSprint Customers 0.1.0

Private prototype: independent, minimal business profile and service-status view for a customer with an existing WordPress account. Not a public registration system, full CRM, payment platform, messaging service or storage for sensitive customer information.

## Staging setup

1. Copy the `sparksprint-customers/` directory into `wp-content/plugins/` (or upload a ZIP containing that directory). Activate **SparkSprint Customers**.
2. Create or confirm the customer's existing account using approved WordPress administration. Use the least-privileged appropriate role, typically Subscriber. This plugin creates no accounts and sends no messages.
3. Go to **Customer businesses → Add customer business**. Use the title as business name. Select service status (onboarding, active, paused or completed), optionally add a short business service label, and assign the exact existing WordPress user ID. Leave the ID blank to keep the profile unassigned. Verify the user's identity before assigning or reassigning.
4. Store the record as **Private** (recommended) or published. The record type is never publicly queryable independent of status. A draft, trash and a password-protected record are hidden even to its assigned account.
5. Create a page for the customer portal on the staging site, containing `[sparksprint_customer]`. The page may be linked from the existing customer login flow. The shortcode does not create a login or registration page; it uses the authenticated WordPress account.
6. **Mandatory privacy configuration:** exclude this portal page from every WordPress full-page cache, reverse proxy and CDN cache; make sure signed-in pages cannot be cached or served to another account. The plugin emits no-cache headers and the `DONOTCACHEPAGE` flag on logged-in front-end template responses. These are only signals to compatible caches, not a guarantee against an upstream cache serving a response before WordPress executes. Verify two separate accounts and logout through the actual production-like stack before publication.

## Data and access boundaries

- Separate non-public native post type `ss_customer_business`. No public single route, archive, search index or REST exposure. Administrator-only edit/publish access using `manage_options`.
- Fields: native title (business name), optional existing WordPress user ID, whitelisted service state, optional bounded plain-text service label. **Do not store personal contacts, payment details, credentials, clinical information or other sensitive data** in these fields. Multisite assignment requires membership on the current site.
- Save handler requires authorized user, native post capability and verified nonce. Inputs are validated before writing. Invalid changes preserve prior fields and generate a warning in native editor flow. The ordinary title save is separate from plugin-managed fields.
- A WordPress user ID can normally be assigned to only one record across statuses. Clear the earlier assignment before reassigning an account to a different business. Ambiguous or malformed duplicate assignments fail closed in the customer view. The duplicate check is application-level, not a database uniqueness constraint; reassignment and concurrent admin operations should be reviewed.
- The shortcode ignores passed attributes, query parameters and arbitrary record IDs. It resolves solely from the current signed-in account, queries the exact assignment, then rechecks post type, status, password state and unique owner metadata before exposing escaped business name, current service and status. No owner ID or other customer's record is displayed.
- Unassigned accounts only see an availability message; anonymous visitors see a sign-in reminder. Clearing or changing an assignment revokes access on the next uncached request.
- Data remains on deactivation/removal for recovery. Review orphaned user assignments after user deletion/import/restore, and review portal cache policy when switching themes or hosts.
- No checkout, external network requests, customer registration, notifications, public record endpoints or data sharing with other plugins.

## Tests

Run with PHP 7.4+ in a private development environment:
```sh
php -l sparksprint-customers.php
php -l tests/smoke.php
php tests/smoke.php
```

The smoke harness uses minimal synthetic WordPress stubs to exercise the actual functions. It is not a substitute for WordPress integration testing.

Before production use, verify synthetic staging records using two separate browser sessions and signed-out browsing: admin-only record writes, native capability and nonce checks, duplicate/nonexistent assignment rejection, requested attributes cannot override logged-in identity, draft visibility, profile/status updates, reassignment and cache isolation, deactivation without accidental data loss. Verify actual logged-in responses include private no-cache behavior and CDN does not return another user's content. Review cache settings and data retention. Test multisite only if the target environment uses it.

The current development environment has no PHP executable or WordPress runtime. Static source contract and lexer/bracket checks are the only verification claimed; PHP lint, synthetic runtime tests, actual activation, cache behavior, and WordPress end-to-end checks must still run.

## 0.1.1 - Customer workspace identity

The dedicated authenticated business workspace uses the SparkSprint Customer role created by the Portal plugin. Existing subscriber account mappings and the existing standalone profile shortcode behave as before; administrators should not change existing unrelated WordPress/WooCommerce roles without confirming the user's purpose. The new `SparkSprint_Customers::current_business_id()` helper resolves the same unique verified mapping as the profile and returns zero whenever the current identity has no valid visible business. It does not grant permissions or create users; integrations must apply their own role, capability, nonce, ownership and record checks.

The customer record editor explains the dedicated role. Onboarding uses the native WordPress administrator workflow: confirm an existing account or create a separate authorized individual customer account, add the private business record, set Onboarding, link ID, then verify using a distinct synthetic/customer session before assigning content. No invites or automatic notifications are added.

## 0.2.0 — Private customer brand preferences
The mapped dedicated SparkSprint Customer role saves its logo (private bounded PNG/JPEG/WebP only), three hex colors, font, tone, and creative preferences. The logo stores inline bytes in private business metadata, not in public WordPress Media. The owner is resolved only from the authenticated account and the form verifies a nonce. A save creates one immutable revision with timestamp and SHA-256 fingerprint; the previous revision and approval remain intact. The latest revision is **pending**, not approved. An authorized administrator opens Customer businesses → business → Review private brand preferences and approves that exact revision only after review. Editing preferences invalidates prior approval; never use this record as an authorization to publish.

The authorized integration contract is `SparkSprint_Customers::brand_state(int $business_id)` (missing, pending, approved, invalid, unavailable) and `approved_brand_fingerprint(int $business_id)` (empty unless exact current approved). Reassigned businesses fail closed, requiring admin review before restoration. Up to 20 revisions are retained without automatic deletion; further changes require explicit maintenance/retention review. Global site/theme branding is not affected. No external communication, provider or sharing URLs. Do not include customer credentials, personal or sensitive information in creative notes.

Native customer workspace: `[sparksprint_customer_brand]`; integrated into Portal 0.3.6 for dedicated mapped customers. Admin preview and guest cannot view the actual customer form. WordPress runtime smoke and the isolated browser fixture cover approval lifecycle and private logo upload; production cache and data retention still require review.

## 0.3.0 private onboarding briefs
Mapped dedicated customers submit goals, audience, selected services, content constraints, accessibility needs and dependencies. Each edit appends a private bounded immutable revision; staff can request changes or record non-binding approval for the exact current fingerprint. Guest, subscriber, unrelated customer and stale revisions are rejected. No authorization for payment, outbound communication, publishing or contract execution.

### Handover inventory (0.4.0)
Private, versioned customer-safe checklist of website/domain, hosting/backup ownership, creative files, accounts, service documentation and open dependencies. The administrator records/shares an exact revision, with current mapped customer-only access and CSV export. A new private draft holds the old share; ownership, backups and external transfers are not performed by saving a status.

### Account relationship oversight (0.4.2)
The existing owner workspace supports customer-name search and a manager-specific (or unassigned) filter, preserving filters across 25-record pages. The result total refers to the filtered query; due, unscheduled and at-risk counts explicitly cover only the displayed page. Account managers can search only their own assigned business records; a supplied manager filter cannot expand access. Assignment and follow-up remain native permission- and nonce-protected actions. No external communication or data migration is added.

### Scalable account portfolio oversight

The existing Account Management workspace now reports totals across the whole authorized portfolio, not only the displayed page. The owner can compare workloads, active services, follow-ups due, unscheduled contacts and at-risk relationships for existing managers, including managers with zero customers. The overview is read-only and measured against the site's configured date; it neither counts leads as paying clients nor estimates revenue. Summaries are capped at 5,000 records and explicitly labelled if incomplete. An account manager's own portfolio remains scoped to the current assignment. Owner-only assignment history records who transferred a customer and when; previous relationship notes remain on the business after reassignment. No account is created, automatically assigned, messaged or granted new permissions. To scale from the founder, create the existing Account Manager role accounts with authorized WordPress administration, assign each business and review the workload table. No new role or plugin is needed.

Official WordPress references: [Roles and Capabilities](https://developer.wordpress.org/plugins/users/roles-and-capabilities/), [WP_Query](https://developer.wordpress.org/reference/classes/wp_query/), [add_post_meta](https://developer.wordpress.org/reference/functions/add_post_meta/), [update_post_meta](https://developer.wordpress.org/reference/functions/update_post_meta/). The existing disposable WordPress integration test now covers ten managers, pagination-independent totals, duplicate-free assignment history, relationship persistence, isolation after reassignment, denial of customer access, and invalid follow-up input.

### Assigned customer work queues

The owner and account manager can open the priority queue directly from portfolio totals. Filters include priority (due or at risk), follow-ups due, at risk, needs attention, contact not scheduled and onboarding; priority records sort by risk, then overdue date. The queue spans every authorized result page within the existing 5,000-record bounded summary. Business-name search and, for the owner only, account-manager filters remain effective. No-match and invalid queue parameters return no business records rather than widening access. The existing follow-up action remains the only action to record contact outcomes and schedule next contacts; nothing is sent automatically.

Project acceptance and monthly-report document APIs continue to enforce administrator or exact mapped customer identity. Account managers are neither of those identities. The existing workspace now calls the separate, status-only account summary contracts in Projects and Reporting. They compute counts for the currently assigned business and current exact customer mapping; the Customers workspace rechecks assignment before displaying them and accepts only numeric counts, fixed status labels and partial flags. No project/report titles, text, files, IDs or download links are displayed. Existing follow-up actions are unchanged. If a module is inactive, its API missing, its mapping ambiguous, or its output invalid, the corresponding status is explicitly unavailable, not zero. If a module reports incomplete evidence, the card marks it partial. Reports cover the current UTC month, not the business-wide reporting dashboard. The additional disposable WordPress tests verify actual mapped fixtures, counts, no document access, transfer revocation, unavailable module behavior and no private content in HTML.

WordPress references: [Roles and capabilities](https://developer.wordpress.org/plugins/users/roles-and-capabilities/), [WP_Query ordering and post inclusion](https://developer.wordpress.org/reference/classes/wp_query/).

### Assigned-account renewal follow-up (0.4.6)

Customer cards also use the existing Subscriptions status-only account projection. It shows active/paused service counts, overdue reviews, due-today reviews, next upcoming date, and review response counts. Historical snapshots and partial evidence are explicit; an unavailable module is not displayed as zero. The card never displays amounts, plans, subscription IDs or notes, and never treats an elapsed review date as contract expiry or payment due. No communication, charge or service-state update is triggered.

0.4.7: Account portfolio metrics use semantic grouped description list cards. Existing filtered links, owner/assigned customer boundaries and all record queries are unchanged.
