# Private editorial planning
Include after the existing Content plugin bootstrap:
```php
require_once __DIR__.'/editorial-planning.php';
SparkSprint_Editorial_Planning::boot();
```
Content Approval → Editorial Planning (site administrators only). Uses private customer-parented CPT versions, reuses existing customer profile and optional existing Content Approval ID/version; no images or approved content bytes are copied. The source is a manually entered reference, not fetched or independently verified by the module. No customer portal output, public REST/export, source scraping, automatic publication, approval mutation, messages or external service calls.

Create a topic/objective/format draft, then add audience, copy, CTA, source and claim evidence, accessibility review and rights evidence. Each source row is a public HTTP(S) URL | actual review date | claim/evidence note. No credentials or signed URLs. A claim-free rationale is acceptable for editorial copy, not a blanket policy exemption. Visual rights may be no visual, own, licensed or permission, with rationale/evidence. Review is recorded against exact saved revision after a separate confirmation, creates immutable new readiness revision, and records reviewer/time/note. Editing creates new draft, invalidates current readiness; linked Content Approval changes block new readiness until draft refreshed. Historical readiness is not current customer approval, artwork approval, a compliant final creative, or publishing authorization. Admin must still follow existing content approval workflow. First 200 customers, recent 100 versions and up to 100 historical revisions are visible; no automatic pruning. A duplicate creation form or stale revision is rejected. All entries remain private and do not contain patient records, assets or credentials.

## Tests
- `python3 tests/editorial-planning-static.py` source checks.
- `php tests/editorial-planning-fixture.php` pure synthetic validation fixture (PHP 7.4+).
- Include `require __DIR__.'/editorial-planning-runtime.php';` from the existing disposable WordPress Content smoke function/file after dependencies bootstrap. Runtime fixture requires isolated localhost.invalid, network blocked, CLI administrator and explicit CI flag, creates and removes synthetic customers/content/briefs. Tests scope mismatch, customer denial, nonce, duplicate form, stale revisions, exact review, edit invalidation, linked version change and private type.
- Local environment had no PHP CLI; source checks only locally, runtime pending CI. No actual source content or customer records seeded.
