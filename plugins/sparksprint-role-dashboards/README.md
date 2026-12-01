# SparkSprint Role Dashboards v0.2.7

Optional companion to Portal v0.1.5. Native responsive HTML5, scoped CSS, local SVG illustrations, semantic tables and charts, KPI/status widgets. No external network calls or tracking. Portal still provides its own login, header/footer, sidebar and existing native workflows; this module adds a role-based overview via a fixed hook. Administrator previews remain demonstrative only and never impersonate staff or customers.

- Admin: actual CRM funnel, follow-ups, operations, booked consultation, project, subscription, support, finance snapshot widgets, real authorized administration destinations.
- Sales manager: actual Sales-owned totals, due work and bounded assignment tables, charts; existing manager entry forms remain in Sales.
- Caller: own assigned leads and own recorded call history for those assignments, permission indicators read from VoIP and CRM, links to actual scoped work forms. No automatic calls/messages.
- Customer: explicitly linked business profile and service status; submit a private internal service/support request linked to the exact current profile and account, list only new owner-linked records. Existing records lacking explicit ownership (projects, invoices, subscriptions, content approvals, older support tickets) do not appear. Never infer ownership from company names or free-text references. No file uploads, automatic message or billing actions.

Installation into disposable isolated staging only until WordPress runtime checks and role/screen acceptance pass. No production change without approval. `tests/*-logic.php` are isolated synthetic fixtures; `tests/wp-smoke.php` runs only in the suite's disposable CI. No secret values or real customer information required.

## 0.1.1
Service delivery staff: assigned private delivery tasks, progress, and status submissions for administrator review. No access to other staff or customers.

## 0.1.2
Administrator-approved project summaries linked to both customer user and business. Internal project details remain private.

## 0.1.3
HTML5 administrator user directory and role-based account creation via native WordPress authentication; no default credentials or automatic invitations.

## 0.1.4
Explicit administrator billing grants tied to the existing invoice and subscription references, user and business. Read-only, no automatic payment or tax calculations.

## 0.2.0
Homepage gradient, three KPI columns on desktop, two on tablets and one on narrow phones.

## 0.2.1
Compact KPI grids retain three columns on mobile as requested. Data forms and tables use their own responsive layouts.

## 0.2.7 — concise role presentation

The existing role-authorized views retain their exact data queries and forms. Owner KPI cards show actual values with compact contextual links; unknown values remain distinct from zero, and subscription/revenue evidence caveats remain visible. The CRM pipeline and financial summary use quieter parallel surfaces, with the existing founder-reporting link. Sales manager/caller views remove redundant introductory cards while retaining call-permission checks, current assignment scope and manual activity labels. Customer summary cards remove duplicated profile details while preserving a collapsed explicit unshared-record disclosure; delivery cards and existing progress/log forms preserve assigned-only scope and approval/privacy warnings. Shared SparkSprint UI tokens and original soft card styling apply consistently.

### 0.2.8 — owner analytics widgets
Original Fuse-inspired column chart, lead outcome donut, workflow status meters and team card. Uses existing monthly reporting records, CRM stages, workflow task records and active staff register; missing records are not fabricated. No external analytics or provider requests.

Customer project and manager assigned-work tables opt into shared loaded-row filter and sort; existing record scopes and authorization remain unchanged.

### Daily delivery focus (0.2.12)

The existing delivery dashboard projects the same authorized task list into a current site-date work queue. Actual open overdue, due-today, blocked, awaiting-review, unscheduled and invalid/unknown records are counted. Overdue and today records come first, then blocked/review and other active tasks; completed or cancelled tasks remain visible last. The view clearly labels the latest-100 source limit, uses exact unique assignment and date/status metadata, and never counts closed work as late or claims an unobserved portfolio total. Staff retain the existing authorized status transitions and work log forms; completion still requires administrator approval. No new table, permissions, automation or external communications are introduced.

The disposable WordPress fixture validates real counts, priority order, scope and existing work-log behavior. Standalone logic fixtures validate malformed due dates, closed-task exclusions, foreign actor denial and reassignment revocation.

The owner sees only positive due CRM follow-up, blocked workflow task and unresolved support exceptions from the existing KPI sources, with missing sources explicitly identified. Sales manager first-action advice and bounded latest-20 permission-review/opt-out counters use existing query results; caller advice uses its existing assigned due/open counts. No extra DB queries or outbound actions are introduced. Customer review guidance remains in the existing Portal guide rather than adding an unverified aggregate of unshared records.

0.2.13: Shared HTML5 metric icons, accessible measured-share progress, multi-color KPI and daily focus cards, owner journey timeline, and styled account portfolio metrics. No fabricated data, new provider requests or authorization changes. Missing ratios remain absent when no denominator is available.
