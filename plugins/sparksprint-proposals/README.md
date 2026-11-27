# SparkSprint Proposals 0.1.0 (private MVP)

Independently installable WordPress plugin for a private admin proposal/quotation workflow. Requires WordPress 6.5+ and PHP 8.0+. No other SparkSprint plugin, custom theme, network service or payment provider is required.

## Workflow
1. On an isolated WordPress staging instance, install and activate the plugin.
2. Sign in as an administrator and open **Proposals** in the sidebar.
3. Enter title, business name, plain-text scope/deliverables, subtotal (CAD), manually determined tax rate and internal status. Do not enter clinical/personal information in the scope.
4. Save a private version. The list now includes the stored total and reference. Open the latest version and edit it to create the next immutable version; historical versions can be viewed but not edited through this workflow.
5. Use **Printable view** and the browser Print command to print or save a PDF. This is an internal copy; never distribute it without a separate review and authorization.

Example: CAD 299.00, 13% rate, CAD 38.87 in tax, CAD 337.87 total. This demonstrates arithmetic and does not establish the correct legal tax treatment. Rates are editable; default is 0%. Currency is calculated server-side as integer cents with half-up tax rounding. Each quote is capped at CAD 1,000,000 subtotal and 100% tax rate. Scope is a single validated block rather than editable line items. Statuses are Draft, In review, Internally approved, Closed, Archived. They do not indicate external acceptance.

## Data and safety
Private non-queryable WordPress custom post records; REST, public search, export, archive and native UI disabled. Only the manage_options capability can access the admin screen, submit a version or print it. Each action requires its nonce. Server-side sanitization/validation and context-specific escaping. Printable view sends no-cache/no-index headers and makes no network calls. Revision writes reject a stale base and use a per-root lock to serialize updates; a fatal error could leave an orphaned lock, which an administrator must inspect and resolve only after confirming no writer remains. Deactivation does not delete records. Retention/export/erasure procedures, granular sales permissions, client portal, real line items, expiration dates, approval evidence and hardened concurrency/backup recovery are later work. No external communications, payments, publication or automatic client acceptance.

## Verification
Run:
- python3 tests/static_check.py
- php -l sparksprint-proposals.php
- php -l includes/class-quote.php
- php tests/quote-test.php

PHP and WP CLI were unavailable in the build workspace. The Python checks are structural only; PHP lint and executable arithmetic tests remain pending. Before deployment, test standalone activation, new quote and revision, stale-version rejection, failed input and nonce checks, non-admin access, public route/REST/search/feed exclusion, private print cache headers, responsive print, and deactivation/reactivation with synthetic data. Verify staging backup and retention before live use. No live installation or site changes were performed.
