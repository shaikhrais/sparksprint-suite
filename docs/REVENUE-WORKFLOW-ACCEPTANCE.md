# Revenue workflow acceptance

The existing ERP is the only application. This is the release checklist for the owner-first agency, not a new plugin or a claim of production readiness. All fixtures are fictional and external communication/payment is disabled during CI.

| Step | Accountable role | Existing module | Required evidence before release |
|---|---|---|---|
| Lead intake | Owner / caller | Leads, Sales | Website enquiry and manual referral retain source and permission; duplicate lead handling; staff see assigned leads only |
| Audit and consultation | Owner / account manager | Website Manager, Audit, Booking | Exact source records link to customer, review findings, consultation result; no fabricated metrics |
| Offer | Owner / sales manager | Proposals, Contracts | Exact scope/pricing/expiry; reviewed private draft, issue to verified mapped customer only |
| Contract | Customer, owner | Contracts, Mail | Exact document hash, explicit consent/authority, independent signatures, audit evidence, retained copy; mail preview only in CI |
| Payment | Owner / customer | Commerce | Invoice reconciles to confirmed evidence; no work inferred from pending/unpaid/canceled order; no real charge in CI |
| Delivery | Owner / assigned delivery staff | Projects, Workflows | One paid-order handoff, private project, assigned work, approvals, immutable acceptance evidence, no duplicate project on retry |
| Monthly review | Account manager, customer | Reporting, Customers | Client-specific outputs, reviewed reporting and acceptance, no cross-tenant access |
| Renewal | Owner / account manager | Subscriptions, Commerce | Renewal review and agreed invoice, no automatic payment without separately approved provider |

## Verification layers
1. Independent syntax, unit and fixtures; exact source versions recorded.
2. Fresh disposable WordPress activates all 35 modules and runs every runtime smoke suite.
3. Signed-in browser journeys for owner, sales manager, account manager, caller, creative/delivery staff and customer. Desktop/mobile, 68 ERP destinations, controls, direct links, role scope, and isolation.
4. Backup/restore into separate disposable database, verify restored records and package integrity.
5. Review exact package before production installation. Verify signed-in business path and provider status separately. A passing disposable build does not prove production behavior.

## Explicit provider gates
Twilio approved account/number routing, Meta CRM receipt, LinkedIn approved posting scope, actual mail delivery, and payment-provider reconciliation are independent gates. A configured screen or an active account does not prove execution. Live customer messages, publication, calls, payments and signatures require the appropriate user/business authorization. PDF signer production additionally requires validated PDF parsing, safe field output, retention and legal review; the text contract and local PDF designer are distinct features.

## Baseline
Build 143 (`ba891236383860ec85ca0b79a7982d8bd34e35df`) passed disposable WordPress and standalone tests. It includes an actual local PDF designer and fictional text-contract two-party signature browser workflow. It does not establish the remaining integrated revenue workflow, server-side PDF signing, or production deployment. Subsequent changes must be tested against their own exact commit.
