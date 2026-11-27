"""Source-level checks only: not PHP syntax/runtime tests."""
from pathlib import Path

root = Path(__file__).resolve().parents[1]
code = (root / "sparksprint-support.php").read_text()
checks = {
    "Independent plugin header and guard": all(x in code for x in ("Plugin Name: SparkSprint Support", "Version: 0.1.0", "defined( 'ABSPATH' ) || exit;")),
    "CPT is not publicly exposed": all(x in code for x in ("'public' => false", "'publicly_queryable' => false", "'show_in_rest' => false", "'exclude_from_search' => true", "'rewrite' => false", "'query_var' => false", "'can_export' => false", "'has_archive' => false")),
    "Published tickets remain private": "array( 'publish', 'future' )" in code and "$data['post_status'] = 'private';" in code,
    "Admin-only permissions": all(x in code for x in ("'map_meta_cap' => false", "array_fill_keys(", "'manage_options'", "current_user_can( 'edit_post', $post_id )", "current_user_can( 'read_post', $post_id )")),
    "Field save authorization and nonce": all(x in code for x in ("wp_verify_nonce(", "wp_nonce_field(", "wp_is_post_autosave(", "wp_is_post_revision(")),
    "Field validation": all(x in code for x in ("sanitize_text_field(", "sanitize_textarea_field(", "self::choice(", "user_can( $user, 'edit_posts' )")),
    "Output escaping": all(x in code for x in ("esc_attr(", "esc_html(", "esc_textarea(")),
    "Status and severity queue filtering": all(x in code for x in ("restrict_manage_posts", "pre_get_posts", "'spark_status_filter'", "'spark_severity_filter'", "meta_query")),
    "No external request or messages": all(x not in code for x in ("wp_remote_get(", "wp_remote_post(", "wp_mail(", "curl_exec(", "register_rest_route(")),
}
for label, ok in checks.items():
    print(("PASS" if ok else "FAIL") + ": " + label)
assert all(checks.values())
