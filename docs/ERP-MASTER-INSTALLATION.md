# SparkSprint ERP installation and hierarchy

## First installation
1. Back up the website and database. Use a test environment first.
2. Upload and activate the independent ERP Master ZIP in WordPress Plugins.
3. Open **ERP**. The seven category pages and module tree are visible before functional plugins are installed. Unavailable entries open a blank informational page and do not simulate functions.
4. Install Portal and the existing functional plugin packages. Activate and configure dependencies as documented in their respective READMEs.
5. Reopen ERP. Available native module destinations replace placeholders automatically. Authentication, capability checks, existing data and original plugin callbacks remain unchanged.
6. Check a representative owner, staff and customer journey, then verify each provider separately before real sending, billing or publishing.

## Navigation
- Growth & sales: lead management, Kanban, sales, consultations, proposals (contracts, reviews, showroom, tenders), partners, Meta leads.
- Clients & delivery: customer businesses (handover, brand, onboarding), services (settings, interest), projects (tasks, acceptance), workflow tasks and support.
- Finance & team: order/invoice ledger, subscriptions, team and commissions.
- Marketing & creative: campaigns, content approvals (editorial, studio, handoffs, delivery, publishing readiness), integrations.
- Communications: calling, mail (mailboxes, follow-up tasks), messages, notifications and automation.
- Website, SEO & analytics: website manager, performance, screenshot PDF, visitors, accessibility and hosting evidence, SEO metadata, image review, analytics, consent.
- Reports & system: reporting, monthly reports, audit, backup and plugin manager.

Only the ERP tree is consolidated. WordPress administration/recovery paths are retained. If a module adds an unknown submenu, its legacy entry remains visible until the explicit tree is updated, avoiding lost functionality. No mailbox creation or provider configuration is performed by installing ERP Master. Remove the Master plugin to revert to the Portal's original directory without removing functional module data.

## Verification
Local packaging validates the archive structure; actual WordPress activation, browser tests and role checks must pass on the exact candidate before production publication.
