# Role dashboard and data-entry acceptance matrix

Baseline: Nov 28, 2026. Each item requires persisted records, role authorization, validation, empty/error states, keyboard/mobile accessibility and a signed-in end-to-end test. No mock counters or outbound traffic by default. Preserve original public theme.

| Role | Menu | Data entry/actions | Reports | Acceptance |
|---|---|---|---|---|
| Admin | Dashboard | None; actual module aggregates | leads, calls, customers, delivery, subscription, invoice and financial status | Verify totals against source, no invented values |
| Admin | Leads / Kanban | company, contact, phone, email, site, source, consent, follow-up, stage, value | stage count and conversions | unique lead, stage history, suppression |
| Admin | Sales assignments | lead, agent, target, next action | due and overdue, activity by agent | managers only; isolated assignments |
| Admin | Consultations | lead, date/time, staff, outcome | appointment counts | no automatic invitation |
| Admin | Proposals | scoped line items, CAD, tax, status | pipeline and value | accurate totals and immutable issued revisions |
| Admin | Partners | business, referral source and status | referral conversion | no unsolicited contact |
| Admin | Customers | business profile, linked WP account, package and status | customer count | exact owner mapping |
| Admin | Services | package, monthly price, scope and cost | margin | manual catalogue only |
| Admin | Projects / tasks | client, assignee, scope, deadline, status | overdue and work hours | private assignment and explicit approvals |
| Admin | Support | request, priority, assigned staff, resolution | open and resolved | only share authorized data |
| Admin | Team / users | employee, role, commission record | productivity and earned/paid commission | no privilege expansion |
| Admin | Commerce / subscriptions | invoice, due, payment status, renewal | AR, MRR, revenue | ledger entries are not payment transactions |
| Admin | Content/campaigns | asset, revision, budget, channel, approval | actual reach, spend, leads | drafts; explicit publishing/spend approval |
| Admin | Email, messaging and VoIP | provider setup, templates, permission and delivery state | delivery/call outcomes | no external send without authorization |
| Admin | Meta leads and integrations | verified provider configuration | verified import and duplicates | real provider test pending |
| Admin | Website SEO and visitors | page title/description/social metadata, audit | measured page checks and timing | no tracking without consent |
| Admin | Reporting | monthly numeric snapshots, filters and export | monthly MRR, CAC, expenses, profit | distinguish entered snapshots from live source totals |
| Admin | System | backup, recovery, settings, audit | backup and health evidence | restore staging only until approved |
| Manager | Lead queue, assignment, follow-up | assignee, qualification, notes, next action, appointments | actual scoped sales metrics | no unrelated customer details |
| Caller | My assignments, calling preparation | outcome, duration, interest, requirements, follow-up | my sales activity | opt-outs and manual calls; no unapproved outbound |
| Staff | My delivery tasks | status, notes, work minutes | task counts and time | only assigned tasks |
| Staff | Content, assets, support | file, revision, hours, approval | task progress | dedicated entry screens and private file ACL still required |
| Customer | My business and service | profile details and service requests | service status | own mapped account only |
| Customer | Projects, requests, invoice and subscription | requirements, revision and support requests; published project updates; read-only billing | own project and billing summaries | no access to internal notes or other customers |
| Customer | Orders/checkout, asset uploads, approvals, marketing | packages, assets, approved revisions | own reports | payment and private-file integration still require separate verification |

## Release rules

- Native workspace overview and role pages do not substitute for data-entry handlers. Existing admin management links open existing WordPress module pages, not independent custom dashboards.
- A visible sidebar link is not evidence of working functionality. Test each entry through the browser and verify persistent data, then verify unauthorized access is rejected.
- External connectivity, delivery, paid campaigns, recurring charges, actual browser/production checks and customer onboarding remain separate.
- Report tests and actual production installed versions separately; preserve rollback/recovery access.

## SEO baseline

Raw evidence: live-seo-baseline-2026-11-28.json. 21/21 sitemap page requests HTTP 200; 18 did not include noindex. Eight checklist fields across those 18: title 18, description 0, canonical 17, viewport 18, Open Graph title 17, OG description 0, OG image 0, one H1 6. Total 76/144 (52.8%). This is an internal checklist, not Lighthouse or a ranking score. Blank alt attributes may be intentional. Median time-to-first-byte 2.91s and HTML request 3.40s over 21 URLs; not full browser page loading. Prioritize truthful metadata, sample page, duplicate Strategy URLs and human review of placeholders, headings and image alternatives. No indexing or live Google Analytics/Clarity delivery confirmation from this audit.

## Follow-up acceptance: functional pages and feedback
- Require browser evidence on a clean, isolated WordPress installation, not just screenshots: navigate role menus, submit real authorized internal forms, verify persisted data after reload, and exercise native and server validation. Use fictional data only, with every external network request blocked.
- The public funnel browser check visits the actual inquiry and booking shortcodes, submits consent-aware synthetic data, confirms the CRM record and a saved status/notes update, and checks the pending consultation record.
- User-facing feedback must come from a verified server result. A loading animation is not an acceptance signal. No fake counters, invented activity, false success notifications, or decorative movement that blocks interactions; respect reduced-motion preferences.
- Content-only pages are informational, not placeholders when they have real approved copy, links and calls to action. Live self-registration, checkout/recurring charges, fully native admin management, external provider connection, and live reporting remain separate acceptance items. Do not claim these are functional from shortcode or route checks.
