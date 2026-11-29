# Private Tender Readiness module
Bootstrap from the parent proposals plugin once:
```php
require_once __DIR__ . '/tenders/class-tender-tracker.php';
\SparkSprint\Proposals\Tenders\TenderTracker::boot();
```
Use Proposals → Tender Readiness (administrator manage_options). New records are private custom posts with generic titles, non-public, not REST searchable/exportable; data is private post metadata. There is no public endpoint, automatic fetch, bid submission, account registration, messaging, proposal creation or paid activation. Optional proposal reference is plain manual internal text, not a relationship.

Each record stores official source URL, issuer, solicitation ID, latest source review date, scope, source-local deadline + selected zone + derived UTC (unknown may be blank), CAD published budget kind/value and evidence distinct from estimate, qualifications, references, manual decision/rationale, next action and revision. A manual go only means internal preparation, not verified eligibility or a bid. It requires a recorded deadline, reviewed-source date and readiness notes, and cannot be saved after the deadline. Users must manually recheck amendments, official instructions, required references, insurance, qualifications, language, supplier registration, actual delivery method and closing time. Ambiguous DST minutes are rejected; use confirmed UTC. A displayed past deadline does not imply tender status on source. Latest 100 records are visible; no automatic monitoring/notifications. The internal archive state preserves the record.

## Official sourcing guidance (not seeded opportunities)
- CanadaBuys: https://canadabuys.canada.ca/en/getting-started/preparing-sell-government/how-bid-tender-opportunities — individual notices identify how to deliver a bid and specify documents, due time and evaluation; read the actual solicitation and amendments.
- Ontario: https://www.ontario.ca/page/doing-business-government-ontario — official open competitive opportunities are listed through Ontario Tenders Portal.
- Ontario Broader Public Sector Procurement Directive: https://www.ontario.ca/files/2024-02/tbs-bps-procurement-directive-en-2024-02-08.pdf — closing details should be clear in the procurement documents.
These are procedural references only. No live opportunity data or guessed budgets were inserted. Synthetic fixture uses example.com and fictional issuer.

## QA and limitations
Run `php tenders/test-tender-data.php` and `php -l tenders/class-tender-data.php`, `php -l tenders/class-tender-tracker.php` with PHP 8+ on 64-bit environment. Local environment did not provide PHP; source checks only locally. WP integration should verify admin save/reload and edit, stale revision rejection, subscriber/anonymous denial, CPT absence from REST/search/export, unknown and known dates, and budget distinction.

## Additional readiness fields
Record the buyer's questions deadline and timezone separately from bid closing (if documented); validation rejects ambiguous DST and a questions deadline after closing. Record addenda IDs, dates and evidence, insurance requirements and evidence/gaps, and bid access fee status with evidence; unknown/free leave amount blank, paid requires positive CAD amount. Access fee is not the published budget or the estimated proposal amount, and there is no payment action. Record official submission channel and instructions, never credentials. The internal Go gate now also requires these readiness notes, known fee status, and documented channel; qualified notes do not prove eligibility or authorize submission. Existing records keep their prior metadata; when edited, save fills the new fields, and prior Go records must meet the new gate to be saved as Go again.
