# SparkSprint Support 0.1.0

Independent administrator-only internal ticket queue for WordPress 6.5+ and PHP 8.0+. No other SparkSprint module or theme required. Prototype for staging; no online customer-facing form, no notifications, no email, no integrations.

## Usage

1. Install the folder in a disposable staging instance under `wp-content/plugins`, then activate SparkSprint Support.
2. An administrator with `manage_options` opens **Support Tickets > Add New**. Enter a title (ticket subject), customer business, optional internal reference, plain-text details, severity, status, and staff assignment. Save the ticket. The standard WordPress Publish action stores the record as private. Drafts remain drafts.
3. Use the ticket list's status or severity dropdowns and native subject search to triage work. Open a ticket to read or change details. The default status is New and severity Normal.
4. Assign an existing WordPress staff user with edit-post permission, or leave unassigned. Assignment does not grant the staff member access. Only administrators with `manage_options` can view and edit support tickets. A staff member account without that capability cannot read a ticket solely because it is assigned to them.

## Privacy and limits

Non-public custom post type: REST, archive, rewrite, query variable, public navigation, search and standard WordPress export are disabled. Saved published tickets are converted to the native private status as an additional safeguard. Access also uses WordPress's capability checks, nonce validation for custom fields, allowlisted status/severity, plain text, and escaping. Details are not printed in the list. The module performs no outbound communication and requests no external network access.

Keep secrets, payment cards, patient information, and unnecessary personal information out of tickets. WordPress database administrators and backups can still access stored data; use a private production configuration, monitor third-party integrations, and establish retention/deletion policy before using real customer data. Deactivation retains existing records; no automatic erasure. This module is a private support queue, not a customer portal or a staff permission system.

## Verification

PHP CLI and WordPress are unavailable locally. Static checks and a pure-function PHP smoke test are included; no PHP lint or runtime verification has passed yet.

- Run `python tests/static_checks.py` from plugin root.
- With PHP installed, run `php -l sparksprint-support.php` and `php tests/smoke.php`.
- On staging activate only this plugin, add a synthetic ticket as administrator, verify fields and private status, edit/save and filter by status and severity, test corrupted fields and rejected nonce, verify an unassigned staff account cannot view/administer private tickets, test no public page/REST response/search output or sitemap entry, confirm no outbound email, and deactivate/reactivate for data persistence. Do not use real customer data or publish without owner approval.

## 0.2.0 — Mapped customer conversations

Existing admin-only tickets and their legacy filters remain private and are **never** converted into shared customer conversations by free-text business name. New conversations originate only from the signed-in dedicated SparkSprint Customer account and exact unique mapped business. The portal hook shows the workspace only to an actual mapped customer; it is also available as `[sparksprint_customer_support]` for a properly secured signed-in page. No new accounts or messages are sent externally.

- Native customer form: subject, low/normal/high/urgent priority, bounded plain-text message; private ticket status starts New.
- Administrator: Support Tickets → Customer conversations. Review the actual customer thread and record a response, status, or priority. The old native editor links to the separate conversation and cannot overwrite its ledger. Native legacy-ticket filters remain separate.
- Customer can reply to a new/open/waiting/resolved ticket; replying to waiting/resolved reopens it. Closed tickets require a new thread.
- Exact actor, chronological UTC timestamps, version number, status, priority and immutable append-only conversation history are recorded. Stale saves are refused using the previous complete metadata value. No raw credentials, patient information or payment details should be entered.
- Response evidence records time to first **actual nonempty support reply**, first reply timestamp and count. Status-only changes are not counted. This is an internal evidence measurement, not a promised SLA or external delivery receipt.
- Each ticket retains up to 80 events; no silent deletion or automatic truncation. The current ticket and paginated archive are accessible only to the mapped original owner or administrator; reassignment revokes access without transferring previous messages. No public attachments, REST, email, SMS or provider integrations.
- Before live use, verify the actual production cache/CDN excludes all customer workspace pages and signed-in responses. Existing native role restrictions and data-retention procedures still apply.

The synthetic WordPress smoke tests exercise the real customer creation, response, status/priority, timestamp evidence, version gating, old ticket separation, portal/shortcode, reassignment and guest isolation paths. Source-level checks are not PHP runtime verification.


## 0.3.0 — Business-hour targets and internal knowledge base
**Support Tickets → Response targets** configures internal response planning: enabled/disabled, a timezone, working weekdays, one same-day opening/closing window, and low/normal/high/urgent minutes. The default is disabled. New customer tickets capture the exact enabled schedule and target at opening. Existing conversations without a snapshot never receive a retroactive promise, and later priority/schedule changes do not rewrite captured targets.

The conversation displays measured elapsed open-shift time until the first actual support message, or until now while awaiting a reply. Status-only updates do not count. Local wall-clock shifts respect timezone offsets; closed weekdays are excluded, but holidays are not assumed, and very long/uncomputable historic intervals show unavailable. "Within target" or "Target exceeded" is an internal indicator, not an SLA guarantee, delivery receipt or outreach promise.

**Support Tickets → Internal knowledge base** is a private administrative reference workflow. Draft a troubleshooting article with issue/symptoms, steps, limits/escalation and actual review evidence. Explicitly check the review box and save as Private to approve the exact current title and content fingerprint. Unreviewed/changed articles remain draft or review-needed; title edits invalidate approval, and version/nonce checks protect instruction fields. The support conversation queue displays up to five recent reviewed references to help authorized administrators write their own response; no automatic customer reply or reuse. There is no public, customer, REST, export, external email or SMS path. Staff access remains administrator-only, consistent with existing support permissions; a future delegated staff role requires separate authorization.

Synthetic PHP tests now cover business-time calculations across weekends and daylight saving, exact threshold, unopened target, pending vs actual response and invalid schedules. Disposable WordPress smoke adds immutable per-ticket target snapshot and private article draft/review/invalidated-title/nonce/customer-denial checks. Local source checks are not full WordPress runtime verification.
