# SparkSprint Reporting 0.2.0

Admin-only, independently activated WordPress module: **SS Reporting** → monthly data entry. Open a month, enter verified period totals and a source reference (no customer details), and save. Re-saving the selected month replaces only that month. Other months are retained in private non-autoloaded WordPress options, including the pre-upgrade latest snapshot. A month can be blank/unknown; an explicit zero remains zero.

- Month history is sorted newest first. Filter by inclusive start/end months and export filtered reports as a CSV. CSV contains month, source, UTC save time, all inputs, calculated lead-to-customer same-period ratio, retention, acquisition cost, and net cash contribution. Text cells are escaped against spreadsheet formulas.
- Private read-only module evidence: new CRM records and manually logged calls within the selected UTC month; current active customer profiles, scheduled consultations, active projects, completed tasks. Missing module/table is unavailable, not zero. These counts do not prove payment, completion of calls, or cohort conversion. They do not silently overwrite owner-entered snapshots.
- No external calls, automated transactions, GA4 imports, accounting reconciliation or customer access; report cash contribution is not accrual net profit. The current version stores one report per month, not revision-level history. Full source attribution, accounting integration and analytics connectors remain separate work.
- Report functions and save/export handlers require manage_options. Mutations and export are POST-only and nonce-protected. No public endpoint or REST exposure.

The disposable WordPress smoke fixture tests rendering, save/readback, month history, filter, CSV rows, calculated figures, invalid inputs/nonce, and permissions; it restores fixture options afterward. No live deployment is authorized by these tests.
