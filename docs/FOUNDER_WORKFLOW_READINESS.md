# Founder workflow readiness — Spark Sprint Media Inc.

**Scope:** existing SparkSprint WordPress agency system, 2026-11-30 UTC. Ray starts as founder/administrator and first account manager; future delegation remains inside existing customer records and role-based portal. This document is a source-based operating/release checklist, not a new platform proposal, provider connection, production test, or authorization to spend, post, message or dial.

## 1. Decision summary

The business can start with the **manual, permission-scoped operating path** once production sign-in and business ownership checks are confirmed. Four external-provider paths remain distinct release gates. Do not conflate dashboard links, active plugins, payment capability, active provider accounts, or internal readiness records with a verified provider transaction.

| Workflow | Existing manual route | Production proof still needed |
|---|---|---|
| Website inquiry / referral / Meta lead | Lead management → CRM Kanban → Sales assignments → review permission → follow-up | Verified website-form receipt; separate Meta test lead enters CRM exactly once, with consent and opt-out preserved |
| Calling | Sales assignment, permission review, calling preparation, manual call/activity log | Verified SparkSprint-owned Twilio number/account, approved routing and two-sided test call; genuine provider-level call status |
| Social creative and publication | Campaign planning, client brand & artwork approval, admin review, internal slot, manual publication evidence | Exact client-owned profile and scope; authorized native publication and provider receipt; automatic posting not implemented |
| Order, invoice, payment and renewal | Private versioned order/invoice ledger, recorded payment evidence, manual subscriptions and customer renewal review | Separately verify WooCommerce/Stripe or approved gateway checkout, reconciliation, webhook and renewal behavior; no charge is executed by suite ledger |
| Delivery and reporting | Mapped customer business, one assigned account manager, assigned staff tasks, customer exact reviews, monthly report | Real role/tenant boundary and data quality after go-live; external performance only from verified evidence |

Ray may manually manage this lifecycle without waiting for every automation. A customer receives one verified mapped business/account relationship and one accountable manager. When adding staff, assign the existing scoped roles; don't use shared admin login or add a duplicate CRM. An account manager does not inherit all sales, finance, delivery, content or publishing permissions.

**Existing user entry:** Administrator: `https://sparksprint.ca/?ss_portal=admin`; staff/customer: `https://sparksprint.ca/?ss_portal=1`. Actual module availability depends on installed version and capability. The parent verification confirmed the production role list and module links, not signed-in actions by each dedicated role or any provider transaction.

## 2. Evidence labels

- **Source implemented:** handler and UI are present in inspected source.
- **Synthetic candidate verification:** isolated WordPress builds exercised fictional workflow and access checks. Historical Build 103 run: [GitHub Actions 46323631447](https://github.com/shaikhrais/sparksprint-suite/actions/runs/46323631447), tested checkout `e34a49aefa34060c11dcf7c4dfeabe67994ec764`, capture artifact 15334583299. It does not establish production activation or a real external transaction. Recheck exact current release SHA and each provider-specific test before making claims.
- **Production dashboard visible:** actual role names and module links observed by root. Does not validate a transition or account.
- **Live provider unverified:** no authorized current provider receipt/transaction evidence in this review. Unknown is not failed or zero.

Source inspection was local and read-only except creating this document. No providers were contacted; no credentials were retrieved, copied or logged, and no production records or settings changed.

## 3. Meta (Facebook/Instagram lead ads) → CRM

**Current source:** `plugins/sparksprint-meta-leads/sparksprint-meta-leads.php` (v0.1.1) and README; `sparksprint-leads`; `sparksprint-sales`. The admin-only **Tools → SparkSprint Meta Leads** screen displays sanitized queue totals, configuration presence and CRM class availability. A green/manual connection or Meta Pixel does not verify a lead-ad webhook or CRM import.

### Existing route

1. For website/contact/referral inquiries already authorized, use Lead management and record true source/consent and follow-up. Create Sales assignment by known numeric lead ID or opaque internal reference.
2. Only manager-reviewed evidence can clear outbound-work permission. The Sales module cannot override a CRM opt-out, and Meta form receipt does not imply marketing or telephone consent.
3. The Meta connector receives a Page `leadgen` notification (not an outbound ad or message), accepts a configured Page/form allowlist and a verified request, queues IDs only, then retrieves limited approved business lead fields. It deduplicates by lead ID at queue level and by email key at CRM level; existing opt-outs/preferences are never overwritten. Duplicate import should not be mistaken for a missing person or new revenue.

### Outstanding owner/provider steps (not performed here)

- Confirm the SparkSprint-owned Meta Business, exact Page, approved app and form. Review Meta lead access/permissions (including approved lead retrieval scope), app status/review and Page subscription with the owner. Test-mode access is not production approval.
- Review the real form fields, business name and valid email mapping. Do not assume custom disclosure answers represent CRM reply, marketing or telephone consent; configure a reviewed process for actual permission evidence.
- Configure the six existing server-only constants through the authorized hosting administrator and an approved secrets process: `SPARKSPRINT_META_APP_SECRET`, `SPARKSPRINT_META_VERIFY_TOKEN`, `SPARKSPRINT_META_PAGE_TOKEN`, `SPARKSPRINT_META_PAGE_ID`, `SPARKSPRINT_META_GRAPH_VERSION`, `SPARKSPRINT_META_FORM_IDS`. The first three are sensitive; never disclose values in a screenshot, chat, code repository or form. Review current provider-supported Graph version and Page/form scope.
- Verify the actual WordPress REST callback path `/wp-json/sparksprint-meta/v1/leads` for the approved staging site and subscribe only to the Page leadgen field. Confirm exact challenge response and webhook authorization via provider tooling. The connector's configured flag is not a live provider check.
- Confirm queue processing and alerting. Source uses hourly WP-Cron, ten records per pass, retry/backoff with maximum six attempts, and a 15-minute interrupted-worker lease. Low traffic can delay WordPress cron; verify authorized scheduler, recovery and visibility before promising real-time CRM arrival. Review retention for pending/review/failed IDs and bounded operational alerts.
- Only after explicit approval, use Meta's real testing tool with a fictional test lead on an approved staging Page/form (not an actual prospective customer's record). Confirm sanitized queue state and CRM entry once. No ad spend, real outreach or contact during this gate.

### Safe mock acceptance before any provider test

Use the existing pure fixture and disposable WordPress environment with external HTTP disabled or a test transport. Test valid synthetic callback/queue, replay deduplication, invalid signature rejected; wrong Page/form ignored without enqueueing, missing/unmapped fields sent for review, temporary Graph transport/error retry, interrupted-worker recovery, CRM select/insert failure, and existing opt-out preservation. Check non-admin denial of queue view; never print tokens, real lead data or provider response body. No submission to a real Meta service. Mock success proves local logic only.

**Go/no-go:** provider-approved exact Page/app/form + successful single synthetic lead + timely queue processing + explicit consent review procedure. Until then use the existing manual CRM intake path.

## 4. Twilio / business calling

**Current source:** `plugins/sparksprint-voip/sparksprint-voip.php`, `class-call-provider.php`, `twilio-readiness.php`, README and `docs/TWILIO-AI-CALLING.md`. Administrator → Calling setup / manual logs; Sales caller → Calling preparation and assigned work. Existing source does not contain a functioning browser softphone or inbound extension routing.

### Three distinct readiness levels

1. **Manual non-dialer path (implemented):** record assignment, reviewed telephone permission, contact outcome, duration, opt-out and follow-up; dashboard does not place calls.
2. **Read-only Twilio number check (implemented):** admin can request `Check Twilio number (read-only)`. Requires secure `SS_TWILIO_ACCOUNT_SID`, `SS_TWILIO_API_KEY`, `SS_TWILIO_API_SECRET`, `SS_TWILIO_PHONE_NUMBER` (server environment or constants). It checks an exact Account SID / owned E.164 number match and reported Voice/SMS/MMS capabilities using Twilio's account API. It never calls/sends or updates the provider. Only sanitized state and checked UTC persist. A verified-number result is not a call, forwarding, extension, billing, caller-ID or current traffic confirmation.
3. **Provider execution (not implemented):** browser voice adapter is a fail-closed skeleton. No Twilio SDK, user token endpoint, live voice webhook, Twilio API dial endpoint, inbound forwarding, multi-user ring/extension routing, or recording/AI receptionist is established. Do not present a provider console being active as these capabilities.

Optional external-device handoff is separately disabled by default. It needs owner/provider approval, a suitable user device/softphone, complete admin checklist and authorized server switch `SPARKSPRINT_VOIP_ENABLE_NATIVE_HANDOFF=true`. Current scoped assignment, CRM consent, do-not-call and notifications suppression, current permission review and valid number are rechecked; a two-minute signed preview is followed by separate confirmation and a user click. Even then the link does not initiate a server-side call or prove external completion. Manual assignments not linked to a CRM record cannot dial through this path.

### Outstanding owner/provider steps

- Verify SparkSprint's actual Twilio account, billing status, registered business number/caller ID and allowed traffic scope. An account reactivated after a balance issue does not evidence connection to the SparkSprint plugin. Avoid mixing PrimeCare's repository credentials with SparkSprint; use a dedicated authorized secret scope and do not reuse or export credentials without independent approval.
- If the owner wants only call forwarding without a native app, decide the verified business number and authorized recipient(s), extensions/ring behavior, unanswered/after-hours handling, privacy, business caller ID and charges. This is a provider routing requirement, not available in current SparkSprint source. Do not change provider configuration as a side effect of readiness checking.
- If browser calling is required, implement and separately approve the missing short-lived user-scoped access token, authenticated voice webhook, versioned call/routing configuration, verified sender identity, least-privileged server credential, status receipts, transfer/ringing and fail-closed behavior. A microphone or recording is not required for this document; recording should stay off absent explicit approved obligations.
- Run the existing read-only number check only with owner approval and secure direct config. A real inbound/outbound/forwarded test call, test recipient and charge exposure must be explicitly approved by the owner, then verified with authorized Twilio status/receipt. No customer contact from testing.

### Safe mock acceptance

Existing `tests/call-pure.php`, `tests/wp-smoke.php`, JS syntax and synthetic policy model cover core local controls. Exercise a fake account/number response over mock WordPress transport, non-admin denial, absent config, unauthorized/failed response, exact matching Voice capability, wrong number/account, and no secret output. Test assigned user A cannot access B, absent/revoked/changed permission blocked, invalid/stale preview rejected, consent checked twice, opt-out sticky, no dial when feature flag false. If routing is later built, first simulate route selection, unavailable agent/no answer, after-hours and duplicate callback events in an isolated mock; do not call or message any real number.

**Go/no-go:** verified owned number and current billing + actual authorized routing/receipt if using real provider calls; otherwise use manual calls/logs only when individually authorized.

## 5. Social publishing, creative handoff and reporting

**Source:** `plugins/sparksprint-integrations` (0.2.0), `plugins/sparksprint-campaigns` (0.2.1), `plugins/sparksprint-content` and manual publishing readiness documentation.

### Existing manual flow

1. Admin → Social integrations: explicit client-owned business/account mapping, provider-appropriate verified content scope, exact account identifier, owner attestation, evidence reference, UTC verification time and expiry (maximum 30 days). Never store API keys, OAuth codes, passwords or private URLs.
2. Campaign planning records intended audience/channel, goals and proposed budget; admin evidence for campaign approval is not an ad launch, platform permission, or artwork approval.
3. Editorial planning / Creative Studio → Content approval: current approved brand, three options, caption/format, exact customer selection and separate admin factual/rights/format review. Motion storyboard is not final-media approval.
4. Internal queue: active customer and exact current approval, account evidence fingerprint/revision and approved future UTC slot. Changed brand/file/owner/account, revoked or expired permission and withdrawal keep work held. Manual readiness is a private preflight and **does not execute or automatically schedule through the provider**.
5. Authorized human uses the exact customer-owned social account outside the queue. Only after real publication at/by the approved slot, administrator records actual external evidence and marks manually published. Unknown provider reach stays unknown in reports.
6. Customer monthly report: distinguish local planned, approved, internally scheduled and actually recorded manually published content. Verified external engagement metrics require source evidence.

### Remaining provider dependencies

- For each client/channel (Meta Facebook/Instagram, LinkedIn, TikTok, Pinterest, YouTube, X, Threads) confirm exact native owned profile/page, appropriate current posting scope and identity, platform-specific format and rights. Never use an agency-level generic account or stale manual label as the client's permission.
- TikTok Business Center access is not the public TikTok organic profile or content permission; current canonical evidence can block scheduling if proper scope is unavailable. Likewise a social profile account existing does not prove publishing or ads permissions.
- Owner separately reviews whether to use native manual publication or an approved existing scheduler/provider (not a duplicate agency platform). The current plugin has no OAuth/API publisher, automated token store, upload transport, provider scheduler/webhook or automatic evidence sync. Automated posting would require a specific approved adapter and live receipt verification; no future automation is implied by present modules.
- A first authorized publication or provider test should use exactly approved fictional or agency-owned content, only the reviewed account and slot/permissions, no ad spend, and independent external receipt reconciliation. Never publish a client's draft on the basis of this document.

### Safe mock acceptance

Run existing synthetic `Content Approval`, `manual-social-readiness`, `Creative Handoff`, `Integration client evidence` and monthly report tests without network. Two fake customers, one permitted provider account each; verify cross-tenant denial, missing/expired/changed scope holds, stale brand or file revision forces new approval, exact choice and final-motion evidence required, UTC slot valid, withdrawal revokes readiness, and manual publication requires actual attestation/evidence. Assert attempted fake scheduled item does not turn into published and no real provider transport or ad spend occurred. Report unknown metrics differently from zero.

**Go/no-go:** use existing manual flow only when exact authorized account and human verified publication evidence exist. The internal queue is ready for planning; it is not an automatic posting service.

## 6. Commerce, payments and recurring services

**Source:** `plugins/sparksprint-commerce`, `plugins/sparksprint-subscriptions`, `plugins/sparksprint-proposals`, `plugins/sparksprint-services`; module links visible on production admin dashboard are not provider transaction proof.

### Current manual route

- Proposal: immutable reviewed version, explicit exact customer review; review is non-binding and not authority to charge or publish. Separately confirm actual contract/scope and applicable tax with the appropriate owner/advisor.
- Order / invoice ledger: private unique reference, correct mapped business, documented scope, reviewed total/tax, draft/open/closed/void and version history. Administrator records cumulative payment/correction only after verifying actual accounting or provider receipt; no card/bank data goes into records. Historical versions, related order and invoice must not be double-counted as revenues.
- Subscription register: private recurring plan/price/cycle, actual status, manual review date; explicitly bind unique customer account/business. Customer renewal preference (continue/change/not renew) and admin reviewed next-period evidence do not activate, bill, cancel, refund or alter terms automatically.
- Existing WooCommerce class detection is a **read-only existence indicator**. The suite ledger does not import WooCommerce orders, hook checkout, collect payments, reconcile gateway automatically, send invoices, or trigger renewal. Service catalog/interest form is not a checkout.
- Report only actual independently reconciled money, including refund/chargeback/correction when confirmed; order state, MRR-equivalent, revenue billed, collected and bank balance are separate.

### Outstanding user/provider actions

- Decide which existing approved merchant/gateway is authoritative (e.g. WooCommerce with its existing Stripe integration), not a second billing system. Verify business ownership, live/test environment, product/service mapping, actual plan and tax settings, currency, payout and refund policies, account status and applicable permissions. Do not inspect, copy or request gateway secrets in chat.
- Confirm intended automated checkout vs manual invoicing and whether recurring billing is desired. Existing suite subscription review does not execute gateway renewals. Any synchronization would require reviewed idempotent mapping to one exact ledger/business, gateway-signed event verification and local accounting reconciliation; not source-implemented.
- Use the existing approved test-mode gateway (never live-card details) and fictional product/customer only after owner permission, verifying the actual checkout flow, success/failure/cancel/refund/duplicate receipt, webhook delivery and authoritative payment record. Confirm a test payment cannot mark actual live revenue or launch a subscription.
- No live purchase/charge/refund, payment method entry, provider billing change or payment credential handling by this review. Merchant/payment action requires its own scope and owner approval.

### Safe mock acceptance

Run existing quote/ledger/subscription pure fixtures and disposable WordPress smoke with fictional IDs/amounts. Test integer-cent/tax arithmetic using mock chosen tax, invalid and duplicate reference, stale revision rejection, page access restrictions, partial/confirmed payment state, duplicate order+invoice exclusion, explicit customer binding, change/continue/nonrenew review history and cancellation without provider call. If integrating checkout later, simulate signed test-event receipt, duplicate delivery, failure/retry, chargeback/refund correction and mismatched customer safely in local fixtures; don't treat fake success as merchant proof.

**Go/no-go:** manual ledger after reviewed actual receipts; live automated payment only after authorized provider test and explicit reconciliation mapping.

## 7. Founder execution sequence (no new systems)

1. **Pin live versions and ownership.** Check activated plugins, module links, backup/recovery and exact current GitHub verification. No deployment or upgrade from this document.
2. **Run a fictional internal walkthrough** with two separate customer records, Ray as first manager, then a second scoped manager, caller, creative/delivery user and customer. Create no actual accounts or records in production for this test. Verify access and no data leaks.
3. **Receive first real inbound business inquiry** in the existing CRM only after website form/configuration verified. Use reviewed consent and owner-approved action; no external communication is authorized by this document.
4. **Proceed with proposals, onboarding, private order ledger, tasks, monthly approval and evidence-based reporting.** Use actual authorized manual operations rather than waiting for a full API automation suite.
5. **Unblock providers independently:** Meta lead test, Twilio number/routing verification, per-client social profile/permission + first actual publication evidence, merchant test-mode checkout/reconciliation. Each requires the specific approvals described above, no bundled live changes.
6. **Scale to ten managers with the same ownership and follow-up controls.** Ray remains administrator/reassignment approver. A new manager account and explicit customer assignments—not a new app. Verify each manager sees only assigned customers; monitor due follow-ups and escalation, rebalance based on actual workload and quality.

## 8. Source and proof references

- `plugins/sparksprint-portal/sparksprint-portal.php`: portal entry URL, role branches and links.
- `plugins/sparksprint-customers/account-management.php`: assigned manager role, admin assignment, scoped follow-up, relationship health/next contact and history.
- `plugins/sparksprint-meta-leads/README.md` and `sparksprint-meta-leads.php`: callback/configuration, queue and provider-test acceptance.
- `plugins/sparksprint-sales/README.md`: manual assignment status and telephone permission/opt-out controls.
- `plugins/sparksprint-voip/README.md`, `twilio-readiness.php`, `class-call-provider.php`: manual device and read-only probe vs unimplemented browser voice.
- `plugins/sparksprint-integrations/README.md`, `plugins/sparksprint-campaigns/README.md`, `plugins/sparksprint-content/README.md`, `manual-social-readiness-README.md`: exact ownership, media review, queue and manual provider evidence.
- `plugins/sparksprint-commerce/README.md`, `plugins/sparksprint-subscriptions/README.md`, `plugins/sparksprint-proposals/README.md`: internal ledger, exact customer review and payment boundaries.
- Build 103 synthetic evidence as above. Current production provider receipts must be independently verified. No provider requests were made to produce this document.
