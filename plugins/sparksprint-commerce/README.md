# SparkSprint Commerce 0.2.0 (private ledger)

Standalone WordPress admin order/invoice ledger. Requires WordPress 6.5+ and PHP 8.0+. No dependency on other SparkSprint modules. This does not create customer checkout, collect payments, send invoices, or process refunds. The optional limited reconciliation import below reads existing local WooCommerce records.

## Workflow
1. Install only in an isolated WordPress staging instance; activate.
2. As administrator, open **Order / Invoice Ledger**.
3. Enter a unique document reference (e.g. INV-1001), document kind, business customer identifier (e.g. CUSTOMER-001), description, CAD subtotal and the manually determined tax rate. Do not use names, emails, sensitive information, payment credentials or bank/card details as identifiers or in descriptions.
4. Save a private record. Open the latest record to create an immutable subsequent version. Document reference, type, and customer reference remain fixed; drafts can be reviewed before use. Statuses: Draft, Open, Closed, Void. Draft/void cannot hold positive recorded payments; closed must have its full amount recorded or no amount due.
5. Only after confirming a payment or correction with the accounting record, enter the confirmed cumulative amount, tick the confirmation checkbox and choose a reconciliation reason. This stores the confirmation timestamp and administrator ID, not bank details, card information, or any payment provider credentials. A refund reason records an external confirmation; the plugin itself cannot refund. Historical versions preserve prior states.

Example: CAD 599.00 subtotal at 13% = CAD 77.87 tax and CAD 676.87 total; a CAD 200.00 confirmed payment leaves CAD 476.87 recorded balance. This is a math example only, not a statement that a given tax rate is legally applicable. Default rate is 0%; input is editable. Integer-cent half-up arithmetic, max CAD 1,000,000 subtotal, max 100% tax, payment cannot exceed total. Void records have no recorded balance; draft amounts are not due invoices. Payment states are derived from recorded amounts, not verified bank/provider status.

WooCommerce is optional. Version 0.2.0 includes the explicitly owner-reviewed local order import described below; no subscriptions, customer contact details, gateway secrets or external provider transactions are retrieved. Do not sum orders and their corresponding invoices or historical versions as separate revenue. No revenue aggregation is provided.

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

## 0.2.0: Optional WooCommerce local order reconciliation

When WooCommerce is installed, the private ledger screen can preview one native order supplied by numeric ID using the WooCommerce CRUD read API (compatible with HPOS; no direct native order table or metadata access). The owner explicitly supplies the exact mapped SparkSprint business ID. Guest orders, other customer accounts, missing actual stored paid dates, unsupported gateways, statuses outside processing/completed, non-CAD currency, zero or partially refunded amounts, child/refund objects, invalid Stripe references, and amounts outside the existing exact cent/tax arithmetic are excluded. Only the standard Stripe payment method ID `stripe` and charge/payment-intent identifiers `ch_…`/`pi_…` are supported. Other methods require separate design/verification. A paid WooCommerce status alone is not independent evidence of a successful or live Stripe payment: staff can change native statuses, and WooCommerce could be disconnected or stale.

The owner must independently check the matching successful **live, non-test** Stripe transaction (reference, exact CAD amount, customer/order scope and no reversal/duplicate accounting) in the existing Stripe dashboard, then explicitly confirm and re-enter the transaction reference. Submission re-reads the local order and exact digest before adding a single private immutable `WC-ORDER-<id>` ledger root, including reconciliation actor/time and source evidence. The native order and transaction cannot be imported again. Existing manual ledger orders/invoices are unchanged; reserved WC order references cannot be created by the manual form. No native order is created, updated, refunded, paid or marked complete; no Stripe API, payment gateway, webhook, secret, checkout, or external request is made by the bridge. This is owner reconciliation evidence, not payment-provider verification.

Delivery checks re-read the local native record and its mapped customer, amount, payment reference and refund state. A normal processing→completed transition retains the exact payment digest; a refund, changed amount, invalid state, lost source/plugin, or remapped customer blocks delivery handoff. Imported ledger records retain the original historical attestation and cannot be manually revised into unrelated paid records. Corrections/refunds are managed in the original accounting system; reconciliation of changed native records or independent provider settlement monitoring is future work. Do not count Woo orders and ledger copies twice in financial reports; no new revenue is asserted.

Official references reviewed:
- WooCommerce high-performance order storage CRUD: https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/
- Order getter contract, including real stored paid date: https://woocommerce.github.io/code-reference/classes/WC-Order.html
- Stripe transaction identifiers and order evidence: https://woocommerce.com/document/stripe/admin-experience/order-information/
- Stripe order statuses may change manually: https://woocommerce.com/document/stripe/admin-experience/order-statuses/

Tests: `php tests/woo-reconciliation-test.php` (pure synthetic evidence and arithmetic); normal standalone WP smoke includes absent-Woo fail-closed behavior; optional genuine WordPress/WooCommerce runtime fixture `tools/woo-runtime.php` (execute with GITHUB_ACTIONS=true and SS_CI_WP_ROOT pointing to previously created disposable sparksprint_ci WordPress, after installing and activating WooCommerce only; no Stripe/live gateway). It uses a real Woo local order with explicitly fictional transaction identifier, checks pending rejection, customer mapping, authorized owner import, deduplication and source state change, then cleans up. It does not simulate or prove Stripe settlement. 
