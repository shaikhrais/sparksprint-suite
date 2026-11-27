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
