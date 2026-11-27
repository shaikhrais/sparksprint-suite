# SparkSprint Partners 0.1.0

Independent WordPress plugin for a private partner business directory and manually managed referral pipeline. Does not require other SparkSprint modules.

* Create and update partner business references, names, statuses (prospective/active/inactive), and non-sensitive notes.
* Record referrals by unique referral reference, active partner directory ID and lead business reference. Reference, partner and lead cannot be changed after creation; duplicate partner/lead pairs are rejected at database level.
* Referrals begin as received, can become qualified, then converted; received/qualified entries can also be closed. Final converted/closed entries are retained read-only.
* 30-row pagination, optimistic revision checks, creation/update actor and UTC timestamp. Inactive partners remain associated with historic referrals.
* No public referral links or tracking, lead sharing, emails, outreach, payouts, incentives, payment processing, or cross-module CRM synchronization. Business references are manual; no ownership or conversion/payment assertion is independently verified. Do not store patient information or personal contact details.

## Staging

Activate on isolated WordPress (WP 6.6+, PHP 7.4+). In Partners / Referrals create synthetic prospective and active partners. Open referral pipeline and create a referral with active partner ID, advance through qualified/converted and verify final read-only behavior. Confirm duplicate references/pairs, inactive/missing partner, stale revisions and illegal transitions are rejected; verify pagination. Confirm Subscriber, logged-out visitor and administrator without nonce cannot mutate records. Verify database isolation in multisite; activate only on individual sites. Data remains on deactivation/uninstall, to preserve business records.

## Tests

`php tests/record-test.php` tests pure reference and referral-stage validation. `python3 tests/check.py` performs source checks only. Neither substitutes for full WordPress staging/authorization tests.
