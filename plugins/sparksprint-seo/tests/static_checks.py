"""Static source checks. This does not parse PHP or run WordPress."""
from pathlib import Path

root = Path(__file__).resolve().parents[1]
code = (root / "sparksprint-seo.php").read_text()
checks = {
    "Plugin header": all(x in code for x in ("Plugin Name: SparkSprint SEO", "Version: 0.3.1", "Requires PHP: 8.0")),
    "WordPress entry guard": "defined( 'ABSPATH' ) || exit;" in code,
    "Native canonical filter": "add_filter( 'get_canonical_url'" in code and code.count("rel=\"canonical\"") == 1 and "self::archive_canonical( $post_id )" in code and "self::eligible_singular() || is_paged() || ! empty( $_GET )" in code,
    "Authorization and nonce": all(x in code for x in ("current_user_can( 'edit_post', $post_id )", "wp_verify_nonce(", "current_user_can( 'manage_options' )", "settings_fields( 'sparkseo_settings' )")),
    "URL sanitization": all(x in code for x in ("wp_parse_url(", "esc_url_raw(", "array( 'http', 'https' )")),
    "Output escaping": all(x in code for x in ("esc_attr( $description )", "esc_attr( $value )", "esc_textarea(", "JSON_HEX_TAG")),
    "Consent and data gates": all(x in code for x in ("empty( $options['confirmed'] )", "empty( $options['name'] )", "is_front_page()", "self::eligible_singular()")),
    "No network requests or rewrite rules": all(x not in code for x in ("wp_remote_get(", "wp_remote_post(", "add_rewrite_rule(", "flush_rewrite_rules(")),
    "Safe bulk edit": all(x in code for x in ("check_admin_referer( 'sparkseo_bulk_save'", "hash_equals( self::metadata_hash", "self::bulk_eligible_page( get_post( $id ) )", "'1' !== ( $row['apply'] ?? null )", "array_slice( $rows, 0, self::BULK_PAGE_SIZE, true )")),
    "Single document title and social image": all(x in code for x in ("add_filter( 'document_title_parts'", "self::SOCIAL_IMAGE", "self::render_og( 'og:image'")) and "<title>" not in code,
    "Image review guards": all(x in code for x in ("check_admin_referer( 'sparkseo_alt_save'", "self::alt_review_eligible( get_post( $id ) )", "hash_equals( self::alt_review_hash", "wp_attachment_is_image", "hash( 'sha256', $alt )", "'decorative' === $review && '' !== $alt")),
    "Named archive coverage": all(x in code for x in ("archive_metadata_id()", "wc_get_page_id( 'shop' )", "get_option( 'page_for_posts'", "'page' === $page->post_type")),
    "Social card output": all(x in code for x in ("twitter:card", "twitter:image:alt", "og:image:alt", "self::competing_social()")),
    "Responsive admin stylesheet scoped to plugin": (root / "assets" / "admin.css").exists() and all(x in code for x in ("admin_enqueue_scripts", "settings_page_sparksprint-seo-images", "<article class=", "<nav class=")),
    "Conflict gating": all(x in code for x in ("self::competing_seo()", "'seo-by-rank-math'", "'wordpress-seo'", "self::competing_social()")),
}
for label, ok in checks.items():
    print(("PASS" if ok else "FAIL") + ": " + label)
assert all(checks.values())

# Draft recommendations remain data-only; no plugin installation hook consumes them.
import csv
with (root / "tests" / "draft-page-metadata.csv").open() as f:
    rows = list(csv.DictReader(f))
assert len(rows) == len({row["path"] for row in rows}) == 18
assert all(row["social_image_url"] == "" for row in rows)
assert all(row["status"] in ("hold", "draft") for row in rows)
assert all(50 <= len(row["search_description"]) <= 160 and 10 <= len(row["search_title"]) <= 120 for row in rows if row["status"] == "draft")
assert all(not row["search_title"] and not row["search_description"] for row in rows if row["status"] == "hold")
assert "draft-page-metadata.csv" not in code
print("PASS: Reviewed draft data is unique, bounded and never applied automatically")
