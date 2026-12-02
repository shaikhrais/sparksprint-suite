"""Source-level contract checks; not a substitute for disposable WP runtime."""
from pathlib import Path
p = (Path(__file__).parent.parent / 'includes/accessibility-evidence.php').read_text()
checks = [
    "'ss_a11y_evidence'" in p,
    all("'"+key+"'=>array(" in p for key in ("keyboard", "focus", "contrast", "alt", "labels", "headings", "reflow", "captions", "screen_reader")),
    "'not_checked'=>'Not checked'" in p,
    "'pass'=>'Sample passed'" in p,
    "'fail'=>'Sample failed'" in p,
    "'fail'&&trim($remediation)===''" in p,
    "trim($reference)===''" in p,
    "unset($v['reference'])" in p,
    "'show_in_rest'=>false" in p,
    "'public'=>false" in p,
    "No legal WCAG conformity claim" in p,
    "wp_remote_" not in p,
    "current_business_id()" in p,
    "exact_assigned_user" in p,
    "check_admin_referer(self::ACTION)" in p,
    "hash_equals" in p,
    "Review overdue" in p,
    "state']!=='shared'" in p,
    "state']='withdrawn'" in p,
    "[remediation]" in p,
]
assert all(checks)
print(f"Accessibility evidence: {len(checks)} source contract checks passed.")
