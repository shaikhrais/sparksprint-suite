"""Source checks only; no PHP lint or runtime coverage."""
from pathlib import Path
root = Path(__file__).resolve().parents[1]
code = (root / "sparksprint-audit.php").read_text()
uninstall = (root / "uninstall.php").read_text()
checks = {
    "Independent header and guards": all(x in code for x in ("Plugin Name: SparkSprint Audit", "Version: 0.1.0", "defined( 'ABSPATH' ) || exit;")) and "defined( 'WP_UNINSTALL_PLUGIN' ) || exit;" in uninstall,
    "Expected lifecycle hooks": all(x in code for x in ("'wp_login'", "'activated_plugin'", "'deactivated_plugin'", "'switch_theme'")),
    "Manual record only": all(x in code for x in ("'backup_verified'", "'restore_verified'", "'not_tested'", "check_admin_referer(")) and all(x not in code for x in ("file_put_contents(", "copy(", "exec(", "zip_open(")),
    "No credential/request log fields": all(x not in code for x in ("$_SERVER", "$_COOKIE", "user_login", "user_pass", "HTTP_USER_AGENT", "REMOTE_ADDR")),
    "Bounded retention": all(x in code for x in ("RETENTION_DAYS = 90", "MAX_RECORDS = 2000", "DELETE FROM %i WHERE occurred_utc < %s", "DELETE FROM %i WHERE id <= %d", "wp_schedule_event(", "wp_clear_scheduled_hook(")),
    "Admin capability and nonce": all(x in code for x in ("current_user_can( 'manage_options' )", "wp_nonce_field(", "check_admin_referer(")),
    "Safe database operations": all(x in code for x in ("$wpdb->insert(", "$wpdb->prepare(", "%i", "dbDelta(")),
    "Basic output escaping and validation": all(x in code for x in ("esc_html(", "esc_url(", "clean_target(", "normalize_result(", "in_array( $event, self::EVENTS, true )")),
    "Explicit uninstall and separate storage": "DROP TABLE IF EXISTS %i" in uninstall and "spark_audit_events" in uninstall and "delete_option( 'spark_audit_schema_version' )" in uninstall,
    "No outbound or public routes": all(x not in code for x in ("wp_remote_get(", "wp_remote_post(", "wp_mail(", "curl_exec(", "register_rest_route(", "admin_post_nopriv_")),
}
for label, ok in checks.items():
    print(("PASS" if ok else "FAIL") + ": " + label)
assert all(checks.values())
