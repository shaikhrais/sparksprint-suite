# SparkSprint full plugin and role QA matrix

**Scope:** existing source and CI wiring, 2026-12-01 UTC. This is a coverage inventory, **not** a report that the current commit passed or went live. Re-run against the exact candidate SHA and record both job conclusions. Never record fictional clients, leads, orders, reports or test payments as actual business results.

## Release scope and evidence rules

- **35** packaged plugins, **35** entries in the disposable WordPress activation/smoke runner, **35** root `tests/wp-smoke.php` files. One custom theme is packaged separately. The standalone `sparksprint-clarity-consent` is the 36th source directory, not a release module; do not co-activate duplicate analytics/consent emitters.
- **WP** below means an available WordPress smoke test (real isolated WP storage/hooks, with differing depth), not a passed run. **B** means a specifically wired Playwright browser journey; **R** a real disposable recovery or WooCommerce test; **F** local pure/static fixtures. Opening a menu, a screenshot, a class check or a disabled/provider-readiness state is not a complete feature test.
- The installed Plugin Manager named staging catalogue is separately limited to 29 entries; the other six release modules are ERP Master, Contracts, Integrations, Role Dashboards, Visitors and Website Manager. They *are* in the 35-module release package and smoke runner; use the package manifest, not the Manager catalogue, as release-count authority.
- Exact per-module entry versions, all test filenames, CI references, exclusions and registry fingerprints are available without running a test: `python3 tools/qa-plugin-inventory.py --strict --json`. Plain output omits long path lists. Inventory consistency does not prove code behavior.
- Every row has `plugins/sparksprint-<module>/tests/wp-smoke.php`. Named extra tests are relative to that module's `tests/` unless beginning with `tools/`. Browser aliases below refer to exact runnable scripts in current `.github/workflows/ci.yml`.

## Candidate vs live installation readback (2026-12-01 12:05 UTC)

The owner-requested live **read-only** WordPress inventory and Build 192 candidate verification establish different scopes. Live has **33 SparkSprint plugins installed, 32 active**, with Meta Leads inactive. ERP Master and Contracts are absent. [Build 192](https://github.com/shaikhrais/sparksprint-suite/actions/runs/46580812015), exact candidate `f0f198c1dada8b846e253181aaa5e652df89bec7`, passed both standalone and WordPress synthetic jobs. Disposable evidence reports **35/35 plugin runtime smoke suites**, 68 canonical ERP destination links opened, and an isolated restore with 35 active plugins and five shortcodes. These are results for Build 192, not a newer source snapshot or live provider proof.

| Module | Installed live version | Build 192 candidate |
|---|---:|---:|
| ERP Master | absent | included |
| Contracts | absent | included |
| Commerce | 0.1.0 | 0.2.0 |
| Customers | 0.4.1 | 0.4.6 |
| Leads | 0.1.3 | 0.1.4 |
| Portal | 0.8.11 | 0.8.15 |
| Projects | 0.2.0 | 0.2.2 |
| Proposals | 0.3.2 | 0.3.3 |
| Reporting | 0.3.4 | 0.3.6 |
| Sales | 0.2.0 | 0.3.1 |
| Subscriptions | 0.2.0 | 0.2.1 |
| VoIP | 0.1.4 | 0.1.6 |
| Role Dashboards | 0.2.10 | 0.2.11 |
| Mail | 0.2.1 | 0.2.1 |
| Email Automation | 0.2.5 | 0.2.5 |

The inventory script reports **current local source** versions (e.g. Portal 0.8.16 and Email Automation 0.2.6 at the time this matrix was drafted). Do not transfer the older Build 192 results to such later changes. Before authorizing staged publication, compare a new exact successful build manifest against actual live readback. Meta Leads deliberate inactive/unconfigured state remains a separate provider gate.

## Module matrix

| # / Plugin | Accountable person / operating flow | Existing functional test evidence (source) | What still needs explicit verification |
|---|---|---|---|
| 1 ERP Master | Owner; single ERP hierarchy, Tabler sidebar, recovery | WP activation/startup; F `master-tree-fixture.php`; B Backend directory, groups, responsive shell and actual registered destination checks | Menu presence does not prove every form/action; confirm rollback and third-party coexistence on production-like staging. |
| 2 Analytics | Owner; visitor consent, GA4/Clarity/Meta decisions | WP private config, competing Site Kit guard, anonymous vs signed-in page eligibility; F `consent.test.cjs`, `sitekit-consent.cjs`, `elementor-leads.cjs` | Actual browser network requests before/after consent/withdrawal and provider-side conversion receipts, with third-party site tags aligned. |
| 3 Audit | Owner; lifecycle and verification history | WP real DB event persistence, actor/component validation, admin review nonce; F `smoke.php` | Dedicated browser write/read and live retention/review; recorded activity is not an independent provider test. |
| 4 Backup | Owner; protect/recover business system | WP eight UI/hook/unconfigured transport checks; F `restore_preflight_test.php`, `transfer_fixture.php`; R separate DB archive/restore/boot via backup recovery scripts | Current host's real backup/restore and optional Drive transfer/retention require independently authorized test; synthetic restore must not be mistaken for production recovery. |
| 5 Booking | Visitor → owner; consultation request | WP consent, honeypot, rate limit, conversion, private record, privacy export/erase; F date validation; B Public funnel sends request and verifies pending record | No confirmed appointment/availability calendar or outbound confirmations from request alone. |
| 6 Campaigns | Owner; plan client campaign, budget, approval | WP native admin save, private integer cents, approval/result evidence, exact customer scope; F static | Dedicated admin browser lifecycle, actual provider/ad execution and receipt not covered. |
| 7 Commerce | Owner/customer; quote/order/payment reconciliation | WP private immutable order/invoice versions, mandatory manual reconciliation, stale/duplicate denial; F `ledger-test.php`, `woo-reconciliation-test.php`; R native WooCommerce CRUD `woo-runtime.php` | No live Stripe charge/refund/settlement proven; exact test-mode checkout, provider payout/tax reconciliation and customer payment experience separate. |
| 8 Content | Owner, service-delivery/creative staff, customer; monthly design/approval/handoff | WP private variants, brand revisions, customer decision, scheduling hold, exact provider-account evidence, withdrawal; F creative/editorial/manual readiness fixtures; B Artwork, Creative delivery, Studio | Native external publication, motion/final file review, customer-specific media rights and actual posted-account receipt distinct. |
| 9 Customers | Owner, account manager, customer; mapping, onboarding, handover, follow-up | WP exact customer access, duplicate/reassignment denial, account-manager transfers and scaled queue/portfolio, onboarding/handover; B Roles, Onboarding, Handover | Real onboarding readiness; current assignments, changed owner/multi-manager history; verify on staged migrated records without using actual customer data in CI. |
| 10 Integrations | Owner; map each customer to exact social account and permission | WP exact client provider evidence, expiry/revocation/owner-change, customer-safe scoped readiness; B Artwork uses readiness gate | Native credential setup and each approved profile's permission/API receipt are not demonstrated by manual verification. |
| 11 Leads | Visitor, owner; enquiry → authoritative CRM | WP consent, duplicate/opt-out sticky, privacy, actual persisted records and conversion signal; B Public funnel persists lead and updates status/notes after reload | Live campaign source, contact permission, receiving actual website email/provider lead separately; no fabricated lead volume. |
| 12 Mail | Owner, assigned staff; draft/review, mailbox, task | WP private compose preview, stale draft, suppression, scoped mailbox; F `synthetic.php`/mailboxes; WP Hostinger API and mail task runtime includes; B Contract mail **preview only** | Actual authorized inbox/send receipt, SPF/DKIM/DMARC and mailbox provisioning with Hostinger; staff mailbox and task browser round-trip not dedicated. |
| 13 Manager | Owner; staging plugin inventory/install readiness | WP catalog/dependency/compatibility classification; F `local-logic.php`, `bundle_check.py` | Named 29-module catalogue vs 35 packaged; staging install/rollback flow and exact all-module registry need explicit review. Active ≠ tested. |
| 14 Notifications | Owner; channel-specific draft and review | WP private draft, permission initialization/suppression and non-admin denial; F static | Dedicated browser draft lifecycle; no actual notification dispatch established. |
| 15 Partners | Owner; referral pipeline, ownership | WP native partner/referral creation/update, active owner/onboarding requirement, duplicate and conversion guards; F `record-test.php` | Browser handoff to real lead and final referral/commission evidence; no real referral payout. |
| 16 Portal | All six roles; login, workspace, protected navigation | WP role routes, admin preview and recovery, private pages; F design, feedback, menu and partial-navigation; B Roles, Backend, Partial, Feedback | Real password reset/account/session/cache settings and third-party theme coexistence; do not infer all form actions from route openings. |
| 17 Projects | Owner, assigned delivery staff, customer, account manager; paid order → project/task → acceptance | WP exact order revision/idempotent assignment, customer review revisions/replay, isolation, manager transfer/count-only summaries; B Project acceptance, Roles | Production order reconciliation and role assignment only after approved real order; actual delivery milestone content/evidence must be human reviewed. |
| 18 Proposals | Owner, customer; itemized quote/tender and review | WP native immutable quote/version/totals, exact shared customer review and revocation; F `quote-test.php`, `customer-review-static.py`, `tender-data.php` | Dedicated browser quote issuance/review/revision round-trip; contractual signature belongs separately to Contracts. |
| 19 Reporting | Owner, account manager, customer; monthly/founder KPI and exact shared report | WP cent/ratio calculations, history/CSV, owner-scoped report capture, acceptance evidence counts, manager summary; F customer/monthly and founder fixture/runtime; B Monthly report, Project acceptance, Roles | Real external provider metrics and actual payment evidence; no estimated numbers treated as results. |
| 20 Sales | Owner, sales manager, caller; assigned lead → audit/consultation evidence → proposal/contract/order | WP assignment scope, opt-out/permission, UTC follow-up, audit records and linked pipeline evidence; B Roles writes manager assignment and caller updates/manual log | Full pipeline across one real customer should be separately staged; no live outbound dial or provider conversion proved. |
| 21 SEO | Owner/site editor; metadata, native sitemap and AI-search visibility | WP canonical/bulk/sidebar edits, invalid write denial, native sitemap exclusion, benchmark evidence; F `indexing-evidence.php`, `benchmarks-fixture.php` | Dedicated browser editorial/public indexability after migration and verified Search Console/IndexNow results separately; confirmed receipt is not indexing. |
| 22 Services | Owner, visitor/customer; package catalogue and exact offer request | WP exact CAD package price, native service request snapshot, stale/duplicate and tenant guards; F `service-requests-static.py` | Dedicated service-request browser workflow and owner conversion to signed quote; no separate checkout presumed. |
| 23 Subscriptions | Owner, customer, account manager; recurring-service review/preferences | WP exact version/date/owner, non-overlap, preferences and reviewed future periods, manager-scoped due status; F `record-test.php` | Dedicated renewal browser round-trip; no automated recurring charge/cancel or provider-side subscription proof. |
| 24 Support | Owner, mapped customer; request/thread/actual staff reply | WP private tickets, scoped conversations, SLA opening/reply evidence, change isolation and knowledge review; inbox receipt runtime; B Conversations, Feedback | Actual external email reply/send/receipt and staff support delegation are separate, not assumed by internal reply. |
| 25 Team | Owner; roster and manual commission bookkeeping | WP native roster write, non-elevation, exact cents, confirmation and stale review denial; F `pure-smoke.php`, `static.test.cjs` | Dedicated browser onboarding/commission review and payroll verification; no payouts or automatic worker identity. |
| 26 Visitors | Owner; tag inventory and aggregate daily snapshot | WP date/ID/value validation, null vs zero aggregate, dashboard render; F performed in same smoke | Native save/readback browser and actual GA4 property/metric verification, no invented visitor counts. |
| 27 VoIP | Owner, sales caller; extension, permission-gated call preparation | WP extension/assignment/CRM permission, opt-out and fail-closed unavailable provider; F `call-pure.php`, `extensions-pure.php`, `ai_policy_simulation.py` | Actual approved Twilio account and exact number, inbound/outbound/transfer receipt, billing and AI routing. Existing native handoff is not proof of a dial. |
| 28 Website Manager | Owner; public audit, performance, evidence, screenshot/PDF | WP safe public URL exclusions, SEO/performance aggregates, audit-fix guard, report snapshots and privacy/accessibility/screenshot runtime; B Performance, Screenshots | Live rendering/cache/HTTP metrics, real page-provider datasets, external search or Lighthouse evidence beyond local mocked transport. |
| 29 Workflows | Owner; internal task and deadline reminder | WP class/date/reminder state logic; F `static_check.py` | Dedicated runtime record create/update/reload/assigned role checks and browser task completion; no scheduled external action. |
| 30 Kanban | Owner; drag/status authoritative CRM board | WP live synthetic Leads-table status update, permission-denied board/demo, demo doesn't write; F `demo.test.cjs`, `synthetic.php` | Dedicated native drag/drop persisted reload and keyboard interaction; no second CRM or contact permission change. |
| 31 Email Automation | Owner; consent-aware branching, templates and campaign planning | WP draft/rehearsal/branch, approval no send, preference/queue runtime; F planner/template/audience/timeline/campaign logic; B Roles executes visual builder, reorders, saves, rehearses and previews selected design | Real sending/timer/external enrollment deliberately not proven; campaign delivery, actual engagement/provider events need separately approved setup. |
| 32 Messaging | Owner; channel-specific consent, SMS/WhatsApp preparation | WP explicit consent, queue/review/dry-run, provider readiness, template scope/revocation and opt-out; F `pure.php` | Actual approved transport, sender/template and test receipt are separate; no messages sent in CI. |
| 33 Meta Leads | Owner; lawful native lead-form intake | WP activation, queue, route and unconfigured 503; F `synthetic.php` callback/queue logic | The WP smoke tests fail-closed, not approved Graph connection; exact Page/form test lead persisted once, source evidence and opt-out required. |
| 34 Role Dashboards | Owner, sales manager, account manager, caller, delivery, customer | WP actual role rendering, account create, delivery task ownership, customer requests; F role/operations fixtures; B Roles six independent identities desktop/mobile and action persistence | No separate creative, finance or support login role unless explicitly implemented; production matrix/account verification remains separate. |
| 35 Contracts | Owner and mapped customer; offer/issue/typed agreement and designer | WP private text/PDF drafts, mapped signer, exact digest, encrypted storage, immutable revision/evidence, owner countersign; F PDF, field/value, lifecycle/seed tests; B Contracts, Full/Simple application, Training registration, canonical PDF verification scripts | Fictional PDF/text execution proves candidate behavior only. Actual contract signing needs human intent, exact legal review and authorized production release; PDF accessibility/print fidelity and retention checks remain release gates. |

## Browser script key

- Roles: `tools/dashboard-screenshots.cjs` (six normal logins at 1440×1000 and 390×844, actual persisted form actions, role navigation).
- Backend: `plugins/sparksprint-portal/tests/backend-menu-browser.cjs`; Partial: `plugins/sparksprint-portal/tests/partial-nav-browser.cjs`, `plugins/sparksprint-portal/tests/admin-partial-nav-browser.cjs`.
- Public funnel: `tools/public-funnel-browser.cjs`; Feedback: `tools/portal-feedback-browser.cjs`.
- Onboarding: `tools/customer-onboarding-browser.cjs`; Handover: `tools/customer-handover-browser.cjs`; Conversations: `tools/customer-conversations-browser.cjs`.
- Artwork: `tools/monthly-artwork-browser.cjs`; Creative delivery: `tools/creative-delivery-browser.cjs`; Studio: `tools/creative-studio-browser.cjs`.
- Project acceptance: `tools/project-acceptance-browser.cjs`; Monthly report: `tools/customer-monthly-report-browser.cjs`.
- Contracts: `tools/contract-workflow-browser.cjs`; Full application: `tools/contract-application-browser.cjs`; Simple application: `tools/contract-simple-application-browser.cjs`; Training registration: `tools/contract-training-registration-browser.cjs`; independent output verification via `tools/contract-canonical-verify.py` and corresponding application/training verify scripts.
- Performance: `tools/website-performance-browser.cjs`; Screenshots: `plugins/sparksprint-website-manager/tests/screenshot-browser.cjs`.
- Recovery (R): `tools/backup-recovery-fixture.php`, `tools/backup-recovery-restore.php`, `tools/backup-recovery-boot.php`; WooCommerce (R): `plugins/sparksprint-commerce/tools/woo-bootstrap.php` and `woo-runtime.php`.

## Role journey acceptance (internal fictional records only)

| Role | Existing journey | Acceptance and denied scope |
|---|---|---|
| Public visitor (not a staff role) | Free audit lead and consultation; service catalogue | Explicit reply consent, independent marketing opt-in, duplicate/throttle; no private dashboard, no booking confirmation until staff reviews. |
| Owner / administrator | All ERP groups, user create, CRM, offer/contract proof, ledger/reconciliation, assignment, approvals, reporting, renewals, inventory/backup | Exact native admin controls and persisted readback; recover native WordPress; all external send/publish/charge independently authorized. |
| Sales manager | Create and allocate blocked lead assignment, permission review | Scoped management; caller cannot grant own permission or reassign. No auto calling. |
| Account manager | Own portfolio, due/overdue follow-up, project/review/report counts and renewal status | Exact current assignment only, transfer revokes old access; no unrelated client, full billing/contract/report payload or credentials. |
| Caller / sales staff | Assigned lead status, qualification, appointment request/update, manual activity | Other manager/agent's record denied; outbound activity gated, opt-out sticky. |
| Service delivery staff / creative | Assigned task and work log; creative studio/handoff and approved asset delivery | No other staff member's assignment, no customer credentials/payment/signature authority or unapproved social publication. Separate specialist role is not active. |
| Customer | Exact mapped project review, contract, shared report, approved assets, support | Own submitted version only; exact review/consent, immutable evidence, duplicate denial, distinct second-customer and guest denial, old mapping revoked. |

## One-hour test order and reporting

1. **0–10 min:** freeze candidate SHA, run source inventory, inspect standalone syntax/fixture job; confirm package/activation list count. Fix a current failing candidate only in a new reviewed commit.
2. **10–25 min:** disposable WordPress job: activate the complete 35-module install and independently report each root smoke pass/fail. Record current PHP/WP version, not just expected version. No live data.
3. **25–45 min:** actual Playwright role tests and linked journeys; if time allows, use targeted tests for uncovered admin actions above. Capture screenshots as visual evidence but require exact action assertions/readback for functional pass. Separate role navigation from action proof.
4. **45–55 min:** require actual isolated backup restore/boot and WooCommerce test, then exact tested package manifest. If CI takes longer than this indicative window, do not claim it passed because the deadline elapsed.
5. **55–60 min:** record candidate SHA, run link, exact job result, module smoke coverage, role-browser coverage, provider/production gates and next blocker. A failed or skipped step holds the corresponding release. Use production-like staging only with authorized access, preserving prior live plugin versions.

A successful synthetic run establishes candidate functionality for tested assertions only. It does not certify 100% functional completeness, every button, real provider traffic or live production.
