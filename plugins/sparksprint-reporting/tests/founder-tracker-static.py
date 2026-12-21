"""Source-level guard rails; actual PHP and WordPress fixtures are separate CI checks."""
from pathlib import Path

root = Path(__file__).resolve().parent.parent
src = (root / "founder-tracker.php").read_text()
main = (root / "sparksprint-reporting.php").read_text()
tests = (root / "tests/wp-smoke.php").read_text()
checks = {
    "loaded in existing Reporting": "require_once __DIR__.'/founder-tracker.php'" in main and "SparkSprint_Founder_Tracker::render();" in main,
    "stable founder anchor": "const ANCHOR='ss-founder-tracker'" in src,
    "monthly entry anchor": 'id="ss-monthly-kpi-entry"' in main,
    "separate plan option": "const PLAN_OPTION='ss_reporting_founder_plan_v1'" in src,
    "separate week options": "self::WEEK_PREFIX.$start.'_'.(int)$week" in src,
    "explicit existing KPI actuals": "SparkSprint_Reporting::month_record($month)" in src,
    "no artificial actuals": "self::known_count($retained)&&self::known_count($wins)" in src,
    "exact target client counts": "array(2,4,6,8,10,12)" in src,
    "exact target CAD cents": "array(100000,250000,450000,650000,850000,1000000)" in src,
    "unknown is explicit": "$value===null?'Unknown'" in src,
    "preliminary states": "Current month; preliminary" in src and "Snapshot not confirmed after month close" in src,
    "owner capability": "current_user_can(SparkSprint_Reporting::CAP)" in src,
    "both POST restricted": src.count("REQUEST_METHOD']??'')!=='POST'") == 2,
    "both nonce protected": src.count("check_admin_referer(") == 2,
    "no guest action registered": "admin_post_nopriv" not in src,
    "no external service calls": all(token not in src for token in ["wp_remote_", "wp_safe_remote_", "wp_mail(", "curl_", "wp_insert_post(", "wp_delete_post("]),
    "stale plan rejected": "Active plan changed; reload" in src,
    "no monthly KPI option writes": "SparkSprint_Reporting::OPTION" not in src and "SparkSprint_Reporting::MONTH_PREFIX" not in src,
    "independent checklist changes": "delete_option($key)" in src and "update_option($key,gmdate('c'),false)" in src,
    "existing runtime smoke included": "require __DIR__.'/founder-tracker-runtime.php';" in tests,
}
failed = [name for name, passed in checks.items() if not passed]
assert not failed, failed
print(f"Founder tracker: {len(checks)} source assertions passed.")
