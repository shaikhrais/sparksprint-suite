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
