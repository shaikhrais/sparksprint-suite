# Manual accessibility maintenance evidence
This private register is separate from technical website audits and does not scan websites, certify accessibility or claim WCAG/legal conformity. An administrator captures sampled pages/templates, browser/device/assistive technology context and nine explicit manual areas: keyboard, focus, contrast, alt, labels, headings, zoom/reflow, captions, screen reader. Pass/fail require a dated factual sample and internal evidence reference; fail also requires remediation. Not checked remains explicit rather than silently passing. The internal reference is a short textual label only, never fetched or uploaded.

Each capture is an immutable bounded revision linked to the exact assigned customer. Admin reviews exact digest and sets next review date (no statutory interval assumed); the latest shared revision is visible to its mapped customer, while draft and internal references remain private. Withdrawal removes visibility without fallback; changed ownership does not transfer old snapshots. A changed result/remediation requires a new reviewed revision. Review overdue is explicitly labeled. No external calls or automated changes.

- Admin: Tools → SS Accessibility Evidence (`tools.php?page=sparksprint-accessibility-evidence`).
- Customer shortcode: `[sparksprint_customer_accessibility_evidence]`; anchor `#ss-customer-accessibility-evidence`. Optional direct owner-scoped `SparkSprint_Accessibility_Evidence::customer_summary()`.
- Bootstrap `require_once __DIR__.'/includes/accessibility-evidence.php'; SparkSprint_Accessibility_Evidence::boot();`
- Disposable WP smoke include `tests/accessibility-evidence-runtime.php` (only synthetic local fixture).
