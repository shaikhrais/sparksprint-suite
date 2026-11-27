# SparkSprint Team v0.1.0 (private prototype)

Standalone WordPress module for administrator-managed staff roster and manual CAD commission bookkeeping. No dependency on another SparkSprint or third-party plugin. Does not contact anyone, create users, assign WordPress roles, calculate taxes, or initiate payments.

## Implemented workflows

1. An administrator opens **SparkSprint Team** in the WordPress dashboard. All page and mutation handlers independently require `manage_options`; writes use POST and checked WordPress nonces. No public shortcode, REST endpoint, unauthenticated handler or staff/customer access.
2. Add or update a roster record by existing site user's numeric ID. The selected role is an operational label only (administrator, sales manager, telecaller, sales rep, service delivery, contractor, or other). Staff can be active or inactive. No account or capability changes occur; the database enforces one roster record per user. An inactive roster entry is not a disabled WordPress login.
3. Enter an earned commission manually against an active roster record. Positive CAD amount is stored as integer cents (range $0.01 to $1,000,000.00); no floating-point input parsing, signs, comma-separated numbers or scientific notation. Enter a unique, non-personal internal commission reference (for example, DEAL-123-202611) per staff record. Existing user and active roster membership are validated. The database uniqueness check prevents duplicate/replayed records.
4. Record approval and then, **only after actual external payment**, mark the record paid. The server requires status progression earned → approved → paid and checks paid confirmation independently of the browser. A stale form cannot advance from the wrong state because the expected status must match in the same database update. No money moves, and no payroll/transfer code exists. Paid records are terminal; correction/reversal, export and detailed accounting reconciliation are deferred.
5. See last 200 roster and ledger records and cumulative totals across the ledger by current status. The private tables retain creation/status dates and identifiers of the administrator who performed each step. These are mutable operational records with status history, not a tamper-proof audit system. Totals are not payroll, income declarations, tax statements or proof of actual payment.

## Installation / verification

**Do not publish directly to the live site.** Stage and back up the website first; WordPress 6.6+ and PHP 7.4+ are the declared target. Use a test account and synthetic data only.

- Install and activate the plugin per site. Activation creates two site-prefixed tables with `dbDelta`, checks their existence and records a schema version. A network-wide activation is deliberately declined. This prototype targets a single site or individually activated multisite sites; test each site independently.
- Confirm database schema, primary/unique keys, tables' ownership, and role-gated access. Log in as a non-admin and confirm no admin menu/page or POST actions are available; no privilege escalation is part of the feature.
- Create an existing synthetic WordPress staff user via WordPress's ordinary user workflow; add to the roster and change its label/status. Confirm role/capability unchanged and one unique record. Inactive or missing users cannot receive new commission entries. Historical ledger remains attached to the record.
- Create a $25.50 commission and verify 2,550 cents; duplicate reference must not create another row. Invalid amount or missing nonce must be rejected.
- Approve once; stale duplicate must not change the state. A missing paid confirmation must be rejected. Confirm paid only using synthetic evidence; ensure amounts/totals stay consistent and no payment or communication is sent.
- Confirm notes are escaped, unauthorized requests fail, invalid settings do not persist, and database read errors are visible instead of implying zero balance.
- Compare current-state totals manually against the synthetic records. Lists are bounded to 200 recent records; staff beyond the visible 200 roster records are not selectable for commission creation in this MVP. Pagination, immutable audit events, role-specific access, correction workflow and financial integration are future work.

## Tests

```sh
node --test tests/static.test.cjs
php -l sparksprint-team.php
php -l tests/pure-smoke.php
php tests/pure-smoke.php
```

6/6 Node static source-contract tests passed locally. PHP and WordPress are not installed in this development environment, so PHP lint, pure-helper test execution, database installation and actual WordPress request/runtime verification remain pending. Static tests do not establish that a live WordPress installation is secure.

## Privacy and rollback

Staff identifiers and commissions are business-private. Do not store customer or medical information, tax identifiers, bank data, contract attachments or payment details in this MVP. Restrict WordPress administrator access, protect backups, set retention policies with an appropriate privacy/employment advisor and handle corrections through an approved accounting workflow. Administrator-entered amounts/statuses alone do not establish pay obligations or paid funds.

Deactivate on staging if any verification fails. Deactivation and deletion intentionally do not destroy records; secure deletion/export requires separate explicit approval and backup handling. No external dependencies, credentials or services are bundled.
