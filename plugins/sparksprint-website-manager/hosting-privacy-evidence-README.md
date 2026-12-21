# Private customer hosting and privacy evidence register

Open **Tools → SS Hosting Evidence** as an administrator. This independent module records a bounded manual evidence snapshot for one selected, exactly assigned customer business and service/website scope. It is designed to help organize tender questions and follow-ups, not issue legal, security, privacy, residency or recovery certification.

Each immutable version has ten explicit evidence items:

1. Hosting provider and service.
2. Provider-declared hosting/storage region and scope (not inferred from DNS/IP nor guaranteed data residency).
3. Backup schedule, scope and documented retention/destination type.
4. Actual last recorded backup evidence date, separate from evidence observation date.
5. Actual restore test date and recorded outcome (passed/failed/partial/not tested; no recovery assurance).
6. Data retention/deletion policy or documented gap.
7. Documented subprocessor/service roles, regions where known, and uncertainty.
8. Privacy/processing terms reviewed (factual evidence, not a legal compliance conclusion).
9. Documented access/security control evidence or gap, without credentials.
10. Documented export/deletion/offboarding process (not a claim that data deletion occurred).

For each item choose **Unknown / not recorded**, **Reported only**, **Evidence recorded; manual review only**, **Concern or evidence gap**, or **Not applicable; reason recorded**. Non-unknown entries require a customer-safe detail and actual past/current UTC observation date. Evidence-recorded entries require a short source reference; backup and restore events must not be later than their observation date. Missing evidence remains unknown. Restore test failures remain failures; marking the register reviewed never turns an evidence gap into a pass.

Internal references are short human-entered document/report labels only. Do not enter private URLs, storage paths, account IDs/passwords, tokens, keys, patient or personal data. No source document is uploaded, fetched, automatically verified or sent externally. The customer sees manually approved factual details, dates and state labels but not internal references.

Capture an immutable draft, then explicitly review the exact saved SHA-256 and choose the next review date (today through the next 365 days). This is an owner-defined follow-up window, not a regulatory requirement or guarantee that provider evidence remains current. Review and share that version internally to the current assigned customer account. Capture a new revision to change any value; older reviewed versions are preserved. New drafts do not replace current shared evidence until reviewed. The latest reviewed version supersedes older customer views. Withdrawing that version does not fall back to an older one. A changed customer assignment does not expose the previous owner's data to a new account; the agency must capture and review a new version.

Customer shortcode: `[sparksprint_customer_hosting_evidence]`, limited to the exact dedicated currently mapped customer account. The customer-safe projection displays the latest reviewed evidence and due date, with an explicit overdue label and no internal references. No aggregate compliance score, automatic reminders, provider connection, report send, upload or production action is performed. The private CPT has no public query, feed, REST, native editor or export. Administrator writes require POST nonce, exact digest/version, business-level write lock and readback verification. Host caching must respect the authenticated customer portal.

Verification: standalone date/evidence normalization fixtures, 50 source assertions, and a disposable WordPress runtime fixture that exercises actual capture/share, exact digest, owner isolation, customer-safe projection, revision supersession, changed assignment and latest-version withdrawal. Runtime verification is required before installation. No external provider call or production publication occurred.
