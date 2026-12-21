# SparkSprint Partners 0.2.0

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

## Version 0.2.0 readiness lifecycle
The additive schema 2 migration runs on administrator initialization for schema 1 or on normal activation. It verifies new columns before updating the version; it preserves existing record IDs and business reference uniqueness. Old records remain stored; owner is unassigned and evidence blank until reviewed. Existing active partners retain status but must be reviewed as onboarding-ready before adding NEW referrals. Final converted/closed referrals remain immutable; no inferred conversion or payment.

- Partner onboarding: not started, in review, ready, blocked. Ready/active requires service and capacity scope, terms/agreement review, and privacy/lead-sharing review evidence. These notes are assertions by the reviewing administrator, not automatic verification or permission to send anything.
- Manual referral source evidence required at creation and qualification; existing pair and reference uniqueness retained (distinct partner/lead pairs remain separate; verify business reference identity before entering).
- Responsible site administrator, optional follow-up date in site-local calendar, next manual action. Dates require an action and valid calendar date; list filter shows due/overdue nonterminal records. No automatic reminders or outreach.
- Legacy final referrals display recorded evidence read-only; no changes to financial, payment or external integration scope.
- Extended disposable WordPress fixture checks schema version, additive migration trigger with existing data, owner authorization, onboarding/source gates, due/action consistency and stored values; pure tests cover leap dates and evidence gates. Test fixture uses synthetic business data only. Verify actual schema-1 migration on a disposable prior-version backup before production release.
