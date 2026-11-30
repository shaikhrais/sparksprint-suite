# SparkSprint Commerce 0.1.0 (private MVP)

Standalone WordPress admin order/invoice ledger. Requires WordPress 6.5+ and PHP 8.0+. No dependency on other SparkSprint modules. This does not create customer checkout, collect payments, send invoices, process refunds, or import orders.

## Workflow
1. Install only in an isolated WordPress staging instance; activate.
2. As administrator, open **Order / Invoice Ledger**.
3. Enter a unique document reference (e.g. INV-1001), document kind, business customer identifier (e.g. CUSTOMER-001), description, CAD subtotal and the manually determined tax rate. Do not use names, emails, sensitive information, payment credentials or bank/card details as identifiers or in descriptions.
4. Save a private record. Open the latest record to create an immutable subsequent version. Document reference, type, and customer reference remain fixed; drafts can be reviewed before use. Statuses: Draft, Open, Closed, Void. Draft/void cannot hold positive recorded payments; closed must have its full amount recorded or no amount due.
5. Only after confirming a payment or correction with the accounting record, enter the confirmed cumulative amount, tick the confirmation checkbox and choose a reconciliation reason. This stores the confirmation timestamp and administrator ID, not bank details, card information, or any payment provider credentials. A refund reason records an external confirmation; the plugin itself cannot refund. Historical versions preserve prior states.

Example: CAD 599.00 subtotal at 13% = CAD 77.87 tax and CAD 676.87 total; a CAD 200.00 confirmed payment leaves CAD 476.87 recorded balance. This is a math example only, not a statement that a given tax rate is legally applicable. Default rate is 0%; input is editable. Integer-cent half-up arithmetic, max CAD 1,000,000 subtotal, max 100% tax, payment cannot exceed total. Void records have no recorded balance; draft amounts are not due invoices. Payment states are derived from recorded amounts, not verified bank/provider status.

WooCommerce detection is a read-only class existence indicator. No WooCommerce orders, subscriptions, customer data, or secrets are queried or imported. Do not sum orders and their corresponding invoices or historical versions as separate revenue. No revenue aggregation is provided.

## Private data and safety
Non-queryable private custom post type, public search, REST, export and admin native UI disabled; explicit administrator-only capability on the dedicated screen and POST action; nonce, validation and escaping. Unique references are normalized; a per-reference lock serializes writers and stale version submissions are rejected. A fatal error could leave a lock which must be investigated by an administrator before removal. No automatic cleanup or deletion on deactivate. Do not use with actual financial/customer records until WordPress approval/read/write/access testing, replay/duplicate tests, retention/erasure policy and backup/restore are verified. No legal invoice field compliance, discounts, line items, recurring billing, real payment reconciliation, external integrations or refund processing in this MVP.

## Verification
- python3 tests/static_check.py
- php -l sparksprint-commerce.php
- php -l includes/class-ledger.php
- php tests/ledger-test.php

PHP and WordPress CLI are unavailable in the build workspace; Python checks are source-structure checks only. PHP lint and arithmetic/invariant tests are prepared but not executed. Before live use, verify activation, save and update, duplicate references including concurrent writes, stale rejection, forbidden statuses, payment confirmation and corrections, authorization, nonce and injection tests, private public/REST/search/feed exclusion, and deactivation/reactivation using synthetic data. No deployment performed.

## 0.1.1: Read-only delivery handoff

For a mapped customer business, a new order may use the immutable canonical customer reference CUSTOMER-<positive business ID>. The owner-only delivery_order(root) API checks exact customer mapping, current private ledger version, actual root, order kind, positive fully recorded payment, reconciliation evidence, and recomputed totals; historical IDs, invoices, partial/open/void orders and unknown/reassigned business mappings cannot qualify. The UI displays the root ID and links eligible orders to the existing project delivery handoff for a separate owner review. No payment gateway, checkout, invoicing, charge, refund or external verification is added. Actual provider reconciliation, if desired, must be separately implemented and authorized. The canonical API is an application read boundary, not proof of real external settlement.
