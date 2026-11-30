# SparkSprint Subscriptions 0.1.0

Independent WordPress plugin for a private, manual recurring-service register. No WooCommerce or other SparkSprint module is required.

* Administrator-only create/edit/list records with immutable subscription/customer business reference.
* Store plan name, exact CAD price per cycle (monthly, quarterly or annual), manual review date and lifecycle status. Cancelled records are retained read-only. Drafts may be activated or cancelled; active subscriptions may be paused or cancelled; paused subscriptions may be resumed or cancelled.
* Unique database reference index, optimistic revision checks, creation/update actor and UTC timestamp, 30-row paginated date-ordered register.
* This **does not** calculate tax, create invoices, connect to payment providers, charge/refund, auto-renew, send reminders, or determine recognized revenue. The next review date is manually entered, not an executed renewal. No card/bank data should be entered.
* No public routes, shortcode, REST endpoint or scheduled job. Records are retained on deactivation/uninstall; delete via a separately authorized and backed-up administration procedure.

## Staging

Activate on an isolated WordPress site (WP 6.6+, PHP 7.4+). Select Subscriptions in admin. Create synthetic draft, activate, pause, resume and cancel; confirm duplicate references, invalid date/amount, invalid transition and stale revision are rejected; check read-only final state and next/previous page. Test as Subscriber (no menu; server rejects save), authenticated administrator without nonce (rejected), and logged-out visitor (no data). Verify SQL table creation and record readback, then run full backup/restore using synthetic data. For multisite, activate on individual sites only. Real recurring billing requires separately authorized gateway integration and security/privacy testing.

## Tests

`php tests/record-test.php` tests pure validation and state changes. `python3 tests/check.py` performs source structure checks only. A passing structural check does not establish PHP/runtime or WordPress integration validity.

## 0.2.0 — Customer service renewal review
Existing canonical subscription register stays authoritative; no duplicate post type or ledger table. Schema 2 adds three fields to the same row: business ID, original owner ID, and a bounded private append-only renewal review history. The schema upgrade is additive through WordPress dbDelta, checks the new fields and preserves prior reference/plan/price/date/status and revision. An existing schema-1 administrator session upgrades before using the new workflow; new installations use schema 2. Test staging and take an authorized backup before live upgrade.

An administrator opens an existing service, verifies the precise customer and explicitly binds that row to its unique current dedicated customer account. Free-text legacy customer references never auto-map. Binding is immutable; reassignment revokes access rather than transferring prior service correspondence. Legacy unbound rows remain administrator-only. A customer sees only their explicitly submitted, customer-safe service review snapshots.

1. Create a private next-service-period draft with explicit inclusive dates and customer-facing note. Review binds the canonical service plan, price, cycle, review date, service status, exact owner, period and fingerprint. No automatic dates are inferred.
2. Explicitly submit the current exact draft. It appears in the customer's private portal service review panel. The customer may record their wish to continue (explicit acknowledgement), request changes (feedback required), or prefer not to renew. None is a contract, payment or automatic service acceptance.
3. Administrator separately reviews the exact preference and records the next period or non-renewal with actual customer-safe evidence. A new draft can supersede a prior open review; changing canonical service terms holds prior approval, requires a new review, and never overwrites history. A later proposed period cannot overlap a previously recorded confirmed period.
4. The canonical service status, amount and review date stay under the existing manual register. Final renewal evidence never charges, cancels, schedules billing, changes dates/status or sends email/SMS. The register shows last reviewed status and proposed/recorded period; stale historical snapshots are labelled.

Each action uses native authenticated WordPress forms, nonce, exact customer/administrator role, current owner, canonical row revision and reviewed fingerprint. Optimistic concurrency on the same row rejects stale competing actions. Data remains bounded (48 review events with reserved decision space) and is not silently deleted. The portal response uses no-cache signals; staging/live CDN must also exclude logged-in customer pages. No public endpoints, files, external recipients or payment providers are involved.

Synthetic runtime tests exercise native admin-post handlers, schema reactivation with preserved legacy row, binding, private draft, exact customer review and stale service change, admin final review, later non-renewal, canonical no-payment/no-status changes and tenant reassignment. Source checks alone are not runtime certification.

## 0.2.1 — Assigned-account service renewal status

The read-only `Renewal::account_summary($business)` provides an exact current business/current dedicated customer/assigned manager projection. Administrator oversight remains available. All other roles, ambiguous mappings, former account managers and previous customer ownership are denied or excluded. The indexed query selects only matching business and owner, has a 100-row cap and rechecks authorization after reading. It returns canonical service status counts, current review-state counts for active/paused services, overdue review dates, reviews due today, and the earliest future review date using the WordPress site's local date. Draft/cancelled services do not contribute to the review-date queue. A changed canonical snapshot is labelled historical; invalid or incomplete evidence is partial, with no asserted next date. A valid empty portfolio returns zero; unavailable storage or denied access returns null. No plan, amount, payment data, customer identifiers, private notes or review documents are included.

An elapsed review date is **not** proof that a subscription or contract expired, a payment is due or a cancellation occurred. The existing manual renewal/customer preference workflow remains authoritative; no automatic communications, charges or service-state changes are performed. The existing Customers account card consumes only whitelisted count/date values. Tests cover overdue/today/future date partition, canonical state rather than historical snapshots, manager transfer and former customer-owner exclusion, denial of full renewal documents, and the compact status card.

WordPress references: [wpdb prepare](https://developer.wordpress.org/reference/classes/wpdb/prepare/), [wpdb get_results](https://developer.wordpress.org/reference/classes/wpdb/get_results/), and [current_time](https://developer.wordpress.org/reference/functions/current_time/).
