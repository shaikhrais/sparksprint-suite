# SparkSprint Reporting 0.3.1

Admin-only, independently activated WordPress module: **SS Reporting** → monthly data entry. Open a month, enter verified period totals and a source reference (no customer details), and save. Re-saving the selected month replaces only that month. Other months are retained in private non-autoloaded WordPress options, including the pre-upgrade latest snapshot. A month can be blank/unknown; an explicit zero remains zero.

- Month history is sorted newest first. Filter by inclusive start/end months and export filtered reports as a CSV. CSV contains month, source, UTC save time, all inputs, calculated lead-to-customer same-period ratio, retention, acquisition cost, and net cash contribution. Text cells are escaped against spreadsheet formulas.
- Private read-only module evidence: new CRM records and manually logged calls within the selected UTC month; current active customer profiles, scheduled consultations, active projects, completed tasks. Missing module/table is unavailable, not zero. These counts do not prove payment, completion of calls, or cohort conversion. They do not silently overwrite owner-entered snapshots.
- No external calls, automated transactions, GA4 imports, accounting reconciliation or customer access; report cash contribution is not accrual net profit. The current version stores one report per month, not revision-level history. Full source attribution, accounting integration and analytics connectors remain separate work.
- Report functions and save/export handlers require manage_options. Mutations and export are POST-only and nonce-protected. No public endpoint or REST exposure.

The disposable WordPress smoke fixture tests rendering, save/readback, month history, filter, CSV rows, calculated figures, invalid inputs/nonce, and permissions; it restores fixture options afterward. No live deployment is authorized by these tests.

## Private customer monthly service reports (v0.3.0)

The existing administrator-only agency KPI dashboard stays unchanged. A separate **SS Reporting → Customer reports** menu captures a single mapped customer's selected UTC month into a new immutable private draft, with report revision number and SHA-256. Capturing another revision never overwrites an already reviewed report. Open the exact HTML preview, review the evidence and limitations, then explicitly share that exact digest internally with the current assigned customer account. No mail, message, provider API or external publication occurs. Withdraw a shared version to revoke customer access while preserving its historical audit record. A changed or ambiguous account assignment fails closed; recapture for a newly assigned customer.

Sources are carefully scoped:

- **Content workflow:** current visible planned artwork records of selected customer and planned UTC month, current status breakdown, platform breakdown, stored manual publication reference presence and current internal schedule hold checks. Drafts/archives are excluded. Manually recorded published is a workflow status, not independent proof that an account posted.
- **Support:** exact customer/user-linked validated conversation ledgers opened in the UTC month, current closed/resolved statuses, actual recorded nonempty support-message first-response timestamps and median elapsed calendar hours for responded conversations only. This is not a business-hours/SLA/notification receipt. Legacy portal requests are counted separately via their exact owner/business metadata and have no inferred response timing. Message bodies and staff identities are not included.
- **Projects:** only explicitly customer-shared titles, status and administrator-entered progress from the current snapshot, not monthly totals or automatically derived completion. Never copy internal project notes or task data.
- **External performance:** reach, impressions, engagements, link clicks, leads, ad spend are unknown unless an administrator explicitly enters reviewed customer-specific month/source values. Manual values are labeled separately from measured local timestamps and are not provider-imported; blank remains unavailable, explicit zero remains zero. Optional customer-safe service note is labeled manual narrative.

Every adapter is explicitly bounded (up to 100 records; project adapter's overall shared-record scan is site-wide then exact ownership-filtered). Partial observations are labeled, absent adapters yield unavailable rather than a fictitious zero. Reporting snapshots reflect source state as captured, not automatic retrospective period totals, live dashboards or guaranteed completeness.

The customer portal shortcode `[sparksprint_customer_monthly_reports]` lists only the currently assigned customer's reviewed shared versions. Each exact report has a self-contained HTML5 view with summary cards, evidence tables, printable A4 styling, **Print / Save as PDF** (browser-generated), downloadable static HTML and CSV from the same immutable payload. The downloaded HTML contains no live authorization nonce or server links. CSV text cells are neutralized for spreadsheet formulas. Print and export never fetch external assets. Customer PDF conversion occurs using their browser print functionality, not a hidden server PDF engine.

The report is private; do not place its contents or downloads into public folders or share client materials without permission. Host caching must exclude authenticated portal/report URLs and respect private/no-store headers. The private CPT has no public query, REST route, native editing or export, and share/export enforce role, exact identity, digest and POST nonce/version as appropriate.

Verification: `tests/customer-monthly-report-static.py` source checks, `tests/customer-monthly-report-fixture.php` pure assertions, `tests/customer-monthly-report-runtime.php` included in existing disposable WordPress smoke, and `tools/customer-monthly-report-browser.cjs` actual administrator capture/exact sharing, customer/other-customer/guest isolation, CSV and HTML downloads, browser print-to-PDF and withdrawal. The latter produces synthetic desktop/mobile screenshots and an actual synthetic PDF in the CI screenshot folder. No production deployment is implied by local source checks.

## Six-month founder tracker (v0.3.1)

**SS Reporting → Six-month founder tracker** on the existing agency KPI screen is visible to WordPress administrators with `manage_options`. It defaults to the first full UTC reporting month on or after today (for example, December 2026 if opened November 30, 2026). The owner can edit and save the first reporting month; the six month-end goals are 2, 4, 6, 8, 10 and 12 active clients, and CAD $1,000, $2,500, $4,500, $6,500, $8,500 and $10,000 MRR respectively. These are internal planning targets, not forecasts or verified results.

Each month links to its existing private KPI record. Actual MRR is the already recorded integer-cent value. Actual clients are explicitly a derived proxy, retained opening customers + new paying customers, only when both counts are known; it assumes the new customers remain active at month end. Blank or absent values are Unknown, and recorded zero remains zero. Current, future or before-close records are not presented as final month-end results. No automatic customer count, external billing API or synthetic transaction is used.

The separate 26-week owner checklist links to the existing service, lead, sales, customer, delivery, reporting and team workspaces when installed. Completion is a manual checkbox-equivalent action with an independently saved UTC timestamp. Reopening is explicit. Changing the first month selects its own checklist, preserving prior completion records and all KPI snapshots. Plan and week mutations use private non-autoloaded options, administrator POST/capability/nonce checks and stale-plan rejection; no customer, staff or public route is added. Nothing sends, publishes or initiates payment.

The standalone fixture checks targets, exact cents, year/month boundaries, unknown vs zero, derived client counts, preliminary status and weekly validation. The disposable WordPress runtime fixture exercises the real Reporting screen, admin POST handlers, database saves, plan switching, restoration, stale requests, guest/nonce/GET denial and unchanged KPI records. No external provider or production deployment is involved.

## Native owner workspace (v0.3.2)

The Portal can render the existing six-month tracker and monthly actual entry at `?ss_portal=admin&ss_workspace=founder`. The authenticated administrator capability and actual admin view are rechecked, including rejection of staff/customer preview. Forms use the existing admin-post actions, nonce, validation and private KPI snapshots. Fixed same-origin portal redirects preserve the selected month; the WordPress Reporting page remains available. Target plans and actual records are never duplicated. The runtime fixture checks the actual front-end form, route and preview isolation. No production deployment or external provider action is implied.

Version 0.3.3: native founder presentation removes repeated headings, shows a compact monthly-entry action, collapses detailed calculation help and the weekly checklist on portal entry. All actual-value source rules, definitions, permissions and persisted data are unchanged.

Monthly history and founder progress tables opt into shared loaded-row filter and sort; saved values, targets and date-range/CSV behavior remain unchanged.

## 0.3.5 — Monthly project approval evidence

The existing monthly report captures four event counts for the selected UTC month: submitted project-review revisions, accepted onboarding milestones, accepted delivery milestones, and change requests. These are actual private acceptance-ledger events, not inferred progress or contract signatures. Only the exact current dedicated customer mapping is considered, and unsubmitted drafts and other customer records do not contribute. The report marks source unavailable or partial where appropriate and copies none of the private review body, evidence or feedback. Captured drafts still require an administrator's explicit exact-version share confirmation.

## 0.3.6 — Assigned account manager report status

`SparkSprint_Customer_Monthly_Reports::account_summary($business, $month)` returns only current mapped report version counts (draft/shared/withdrawn) and latest version state for the selected UTC month (defaults to current UTC month). The exact assigned dedicated manager and administrator can use this summary, but it grants no report access, no payload, IDs, metrics or export rights. Null means unavailable or denied, valid zero counts mean no matching report versions, and partial evidence sets latest state to unknown rather than guessing. Assignment transfer or ambiguity fails closed.
