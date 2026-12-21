# Manual social publishing readiness (internal preflight only)
Bootstrap after the existing Content Approval / Creative Handoff module:
```php
require_once __DIR__.'/manual-social-readiness.php';
SparkSprint_Manual_Social_Readiness::boot();
```

Content Approval → Manual publishing readiness. Enter an existing approved/scheduled Content Approval ID and future UTC time on its approved planned day. It reuses the exact selected source snapshot from Creative Handoff, including brand, customer decision, approved creative fingerprint, ordered asset identities and intended organic placement; additionally captures Content Approval record version and status. It never reads provider APIs or stores actual artwork bytes in the preflight.

Account evidence must come from `SparkSprint_Integrations::client_readiness(customer, exact provider, 'content')`. No agency/legacy fallback, unrelated business-manager or read-only scope, copied account label, or token/OAuth. It binds exact customer-owned account identity, evidence fingerprint and revision, verified owner and UTC review/expiry. Planned time must be future and inside the current evidence window (no later than both the UTC expiry date and 30 days from evidence review). If already internally scheduled, the exact same UTC minute, account, evidence check timestamp and creative fingerprint must match. An approved but unscheduled record remains unscheduled; this module records only a proposed review time. TikTok is currently blocked by the canonical account register because its Business Center permissions do not include exact content management. Do not infer publishing access from that role.

The administrator separately checks actual current platform instructions, exact files/format/crop/caption/disclosures, native organic account permission, and time/rights; enters three actual internal evidence references (no URL, credential or personal detail) and explicitly confirms each. The resulting immutable private preflight is unique for the exact source/account/time tuple. If anything changes (creative, owner, brand, content version/status, provider scope/evidence revision, planned time, expiry), reopening the record shows stale/historical; after the planned time it is historical. No approval or schedule mutation, upload, provider action, publish receipt, ads/spend or outreach. It is not a gate on the existing Content Approval scheduling handler; that existing workflow is independent and must be reviewed separately if root chooses to integrate canonical readiness into it. No customer UI exposure.

## Tests
- `python3 tests/manual-social-readiness-static.py` (source checks only).
- `php tests/manual-social-readiness-fixture.php` (pure calendar/evidence fixtures).
- `require __DIR__.'/manual-social-readiness-runtime.php';` in disposable Content WP smoke after customer, Content/Handoff and Integrations boot.
- Disposable runtime uses synthetic clients, fixture artwork and exact canonical evidence revisions, checks permission mismatch / wrong customer / expiry / stale revision / schedule match / invalid nonce / role denial / duplicate receipt, verifies original source unchanged and private type. No real sources or account data are seeded.
- Local CLI lacked PHP; runtime verification pending CI. Source checks passed locally.
