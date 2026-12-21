"""Source-level checks only: not PHP syntax/runtime tests."""
from pathlib import Path

root = Path(__file__).resolve().parents[1]
code = (root / "sparksprint-support.php").read_text()
thread = (root / "conversations.php").read_text()
sla=(root / "sla.php").read_text()
kb=(root / "knowledge.php").read_text()
checks = {
    "Independent plugin header and guard": all(x in code for x in ("Plugin Name: SparkSprint Support", "Version: 0.4.0", "defined( 'ABSPATH' ) || exit;")),
    "CPT is not publicly exposed": all(x in code for x in ("'public' => false", "'publicly_queryable' => false", "'show_in_rest' => false", "'exclude_from_search' => true", "'rewrite' => false", "'query_var' => false", "'can_export' => false", "'has_archive' => false")),
    "Published tickets remain private": "array( 'publish', 'future' )" in code and "$data['post_status'] = 'private';" in code,
    "Admin-only permissions": all(x in code for x in ("'map_meta_cap' => false", "array_fill_keys(", "'manage_options'", "current_user_can( 'edit_post', $post_id )", "current_user_can( 'read_post', $post_id )")),
    "Field save authorization and nonce": all(x in code for x in ("wp_verify_nonce(", "wp_nonce_field(", "wp_is_post_autosave(", "wp_is_post_revision(")),
    "Field validation": all(x in code for x in ("sanitize_text_field(", "sanitize_textarea_field(", "self::choice(", "user_can( $user, 'edit_posts' )")),
    "Output escaping": all(x in code for x in ("esc_attr(", "esc_html(", "esc_textarea(")),
    "Status and severity queue filtering": all(x in code for x in ("restrict_manage_posts", "pre_get_posts", "'spark_status_filter'", "'spark_severity_filter'", "meta_query")),
    "Mapped dedicated customer and exact ownership": all(x in thread for x in ("sparksprint_customer", "current_business_id", "exact_assigned_user", "can_customer", "post_parent")),
    "Customer and admin native nonce handlers": all(x in thread for x in ("admin_post_", "wp_verify_nonce", "wp_nonce_field", "REQUEST_METHOD", "create_action", "reply_action", "admin_action")),
    "Private immutable thread ledger and CAS": all(x in thread for x in ("count($rows)!==1", "MAX_EVENTS", "update_post_meta($id,self::META,wp_slash($next),$old)", "post_status!=='private'")),
    "Existing portal hook and legacy separation": all(x in thread for x in ("sparksprint_portal_dashboard", "sparksprint_customer_support")) and "SparkSprint_Support_Conversations::has_ledger" in code,
    "Actual support response timing": all(x in thread for x in ("response_evidence", "first_response", "elapsed_seconds", "support_replies")),
    "Future-ticket business schedule and explicit target only": all(x in sla for x in ("enabled'=>false", "elapsed_business_seconds", "DateTimeZone", "snapshot", "No business-hour response target", "not contractual", "wp_verify_nonce")) and "'sla'=>SparkSprint_Support_SLA::snapshot" in thread,
    "Internal knowledge article private and review-gated": all(x in kb for x in ("'public'=>false", "'show_in_rest'=>false", "'can_export'=>false", "manage_options", "wp_verify_nonce", "fingerprint", "'private'")),
    "No external request or messages": all(x not in code+thread+sla+kb for x in ("wp_remote_get(", "wp_remote_post(", "wp_mail(", "curl_exec(", "register_rest_route(")),
}
for label, ok in checks.items():
    print(("PASS" if ok else "FAIL") + ": " + label)
assert all(checks.values())
