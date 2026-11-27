"""Static source checks. This does not parse PHP or run WordPress."""
from pathlib import Path

root = Path(__file__).resolve().parents[1]
code = (root / "sparksprint-seo.php").read_text()
checks = {
    "Plugin header": all(x in code for x in ("Plugin Name: SparkSprint SEO", "Version: 0.1.0", "Requires PHP: 8.0")),
    "WordPress entry guard": "defined( 'ABSPATH' ) || exit;" in code,
    "Native canonical filter": "add_filter( 'get_canonical_url'" in code and "rel=\"canonical\"" not in code,
    "Authorization and nonce": all(x in code for x in ("current_user_can( 'edit_post', $post_id )", "wp_verify_nonce(", "current_user_can( 'manage_options' )", "settings_fields( 'sparkseo_settings' )")),
    "URL sanitization": all(x in code for x in ("wp_parse_url(", "esc_url_raw(", "array( 'http', 'https' )")),
    "Output escaping": all(x in code for x in ("esc_attr( $description )", "esc_attr( $value )", "esc_textarea(", "JSON_HEX_TAG")),
    "Consent and data gates": all(x in code for x in ("empty( $options['confirmed'] )", "empty( $options['name'] )", "is_front_page()", "self::eligible_singular()")),
    "No network requests or rewrite rules": all(x not in code for x in ("wp_remote_get(", "wp_remote_post(", "add_rewrite_rule(", "flush_rewrite_rules(")),
    "Conflict gating": all(x in code for x in ("self::competing_seo()", "'seo-by-rank-math'", "'wordpress-seo'", "self::competing_social()")),
}
for label, ok in checks.items():
    print(("PASS" if ok else "FAIL") + ": " + label)
assert all(checks.values())
