# SparkSprint Sales 0.1.0

Private, independently activatable prototype for WordPress 6.4+ / PHP 7.4+, individual sites only. No other plugin required. No outbound dialing, messaging, automatic campaigns, call recording or delivery integrations.

## Staging installation and roles

1. Take a backup and use a disposable or staging WordPress; activate the plugin.
2. **SparkSprint Sales Manager** can create/update/reassign sales assignments and review permission evidence. Administrators also receive these capabilities at activation. **SparkSprint Sales Agent** can see and edit only their own assigned references and log manual activity. Existing roles other than administrator are not automatically upgraded. Assign the scoped roles to trusted users in WordPress Users.
3. Create an assignment manually using an opaque internal reference (e.g. `SS-0001`, never a personal email, phone number, or sensitive information). If SparkSprint Leads is already active, select its source and enter a known numeric Leads record ID. No automatic import, copying of contact data, or write to the Leads table occurs. Reassign via existing record rather than creating a duplicate.
4. Every new assignment is **blocked** for outbound activity. The manager may record separately verified permission evidence, with source/date/scope, before marking it approved. This is an internal human-reviewed status only, not legal advice or permission to automatically contact anyone. Unknown, opt-out, closed, missing evidence, and unavailable linked records block outbound logging. Optional Leads integration also checks current inquiry/marketing permission and opt-out; those flags are necessary but insufficient for approval. For an opaque external reference the manager must independently verify and maintain permission evidence. Consent and channel-specific legal obligations remain a human responsibility.
5. Agents can update their work status/follow-up dates and record completed call outcomes, duration and notes. Record an opt-out from an inbound interaction or mark the opt-out checkbox; it remains sticky in Sales. Sales cannot remove an opt-out. For linked records also record the request using SparkSprint Leads directly; this read-only adapter deliberately does not modify the CRM. No calls are initiated even when the status is approved.
6. Logs show latest 10 per assignment. Store only business context, no patient, healthcare, financial credential or other sensitive details. Keep client contact data in the original CRM. WordPress roles, data retention, privacy requests, auditing and backup/restore must be reviewed before production.

## Data ownership and limits

Assignment records store a source and unique reference, assigned WordPress user, managing user, operational sales work status, next follow-up date and reviewed permission evidence. Status is internal to sales assignment work, not a duplicate of the Leads lifecycle. Call logs store actor ID, direction, duration in seconds, outcome, notes and UTC recorded time; no phone numbers, audio or contact copies. Existing assignments and logs remain if disabled/uninstalled. No public form, AJAX, REST route, or public view. Managers are allowed to manage all assignments; agents' queries and mutations are scoped to current assignee. Manager reviews are not an immutable audit trail; evidence is editable until an opt-out. Full role review, privacy/retention tools, reporting, CRM opt-out propagation, immutable audit events and complete history navigation are future work before production.

## Test gates

- `php -l sparksprint-sales.php` and `php -l tests/wp-smoke.php`.
- `python tests/static_check.py` runs source-level checks locally (not runtime execution).
- In a disposable WordPress with all external integrations disabled, activate this plugin and run `wp eval-file wp-content/plugins/sparksprint-sales/tests/wp-smoke.php`. Test creates uniquely identified synthetic users/assignments and cleans up them and their logs.
- Manual staging tests: administrator and manager can assign; agent A cannot see or mutate agent B's records (including direct forged ID submissions); subscriber cannot see or save; invalid/missing nonce rejected; missing/stale permission blocks outbound log; approve with evidence, log; record opt-out and attempt to reopen; deactivate Leads to verify linked entries stay blocked; confirm no emails or calls. Record desktop/mobile screenshots and actual runtime results before deployment approval.

Current local verification: all five source-level guard assertions and basic PHP delimiter checks pass. PHP CLI/WP-CLI are absent, so actual syntax lint, staging runtime and HTTP authorization tests remain pending.
