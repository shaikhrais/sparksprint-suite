<?php
// Run locally with PHP 8+. Minimal WP stubs validate pure transformations only.
define( 'ABSPATH', __DIR__ );
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function add_shortcode( ...$args ) {}
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function wp_html_excerpt( $value, $limit, $more ) { return substr( strip_tags( $value ), 0, $limit ); }
function wp_parse_url( $url ) { return parse_url( $url ); }
function esc_url_raw( $url, $schemes ) { return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : ''; }
require dirname( __DIR__ ) . '/sparksprint-seo.php';

function same( $expected, $actual, $label ) {
    if ( $expected !== $actual ) {
        throw new RuntimeException( $label . ': expected ' . var_export( $expected, true ) . ', found ' . var_export( $actual, true ) );
    }
    echo 'PASS: ' . $label . PHP_EOL;
}

same( 'https://example.org/service', SparkSprint_SEO::clean_url( 'https://example.org/service' ), 'absolute canonical' );
same( '', SparkSprint_SEO::clean_url( '/service' ), 'relative canonical rejected' );
same( '', SparkSprint_SEO::clean_url( 'https://example.org/service#details' ), 'fragment rejected' );
same( '', SparkSprint_SEO::clean_url( array( 'https://example.org' ) ), 'nonstring canonical rejected' );
same( '', SparkSprint_SEO::text_value( array( 'description' ) ), 'nonstring description ignored' );
same( 'Local agency', SparkSprint_SEO::text_value( '<strong>Local agency</strong>' ), 'description strips markup' );
same( array(), SparkSprint_SEO::local_business_schema( array( 'enabled' => 1, 'name' => 'Example' ) ), 'schema requires explicit confirmation' );
$schema = SparkSprint_SEO::local_business_schema( array( 'enabled' => 1, 'confirmed' => 1, 'name' => 'Example', 'locality' => 'Hamilton' ) );
same( false, isset( $schema['address'] ), 'incomplete address omitted' );
same( 'Example', $schema['name'], 'verified name retained' );
$schema = SparkSprint_SEO::local_business_schema( array( 'enabled' => 1, 'confirmed' => 1, 'name' => 'Example', 'street' => 'Public business address', 'locality' => 'Sample City', 'region' => 'Sample Region', 'postal' => 'TEST', 'country' => 'ca' ) );
same( 'CA', $schema['address']['addressCountry'], 'country uppercased' );

// Simulated public page context for output semantics (not WordPress runtime).
$GLOBALS['sparkseo_fixture_meta'] = array(
    SparkSprint_SEO::TITLE => 'Synthetic page & more',
    SparkSprint_SEO::DESCRIPTION => 'Verified synthetic description',
    SparkSprint_SEO::SOCIAL_IMAGE => 'https://example.org/preview.png',
);
function get_option( $name, $default = false ) { return $name === 'active_plugins' ? ($GLOBALS['sparkseo_fixture_plugins'] ?? array()) : ( $name === 'page_for_posts' ? ( $GLOBALS['sparkseo_fixture_blog'] ?? 0 ) : $default ); }
function is_multisite() { return false; }
function is_singular( $type = '' ) { return empty( $GLOBALS['sparkseo_fixture_archive'] ) && $type !== 'post'; }
function is_home() { return !empty( $GLOBALS['sparkseo_fixture_blog'] ); }
function is_shop() { return !empty( $GLOBALS['sparkseo_fixture_shop'] ); }
function wc_get_page_id( $name ) { return $name === 'shop' ? ( $GLOBALS['sparkseo_fixture_shop'] ?? 0 ) : 0; }
function get_post( $id ) { return (object) array( 'ID' => $id, 'post_type' => 'page', 'post_status' => $GLOBALS['sparkseo_fixture_archive_status'] ?? 'publish', 'post_password' => '', 'post_name' => 'synthetic-archive' ); }
function get_permalink( $id ) { return 'https://example.org/archive'; }
function is_admin() { return false; }
function is_preview() { return false; }
function is_feed() { return false; }
function is_404() { return false; }
function is_search() { return false; }
function is_paged() { return !empty( $GLOBALS['sparkseo_fixture_paged'] ); }
function is_front_page() { return false; }
function get_query_var( $key, $default ) { return $default; }
function post_password_required() { return false; }
function get_post_status( $id ) { return 'publish'; }
function get_queried_object_id() { return 42; }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['sparkseo_fixture_meta'][$key] ?? ''; }
function get_post_field( $key, $id ) { return 'Fallback excerpt'; }
function get_bloginfo( $key ) { return 'Synthetic Site'; }
function wp_get_canonical_url( $id ) { return 'https://example.org/page'; }
function get_the_post_thumbnail_url( $id, $size ) { return 'https://example.org/featured.png'; }
function wp_get_document_title() { return 'Original title'; }
function wp_specialchars_decode( $s, $flags ) { return html_entity_decode( $s, $flags ); }
function esc_attr( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
same( array( 'title' => 'Synthetic page & more' ), SparkSprint_SEO::document_title_parts( array( 'title' => 'Original title', 'site' => 'Synthetic Site' ) ), 'independent title parts; WP handles escaping' );
ob_start();
SparkSprint_SEO::render_metadata();
$output = ob_get_clean();
same( 1, substr_count( $output, 'name="description"' ), 'single description' );
same( 1, substr_count( $output, 'name="twitter:card"' ), 'single X/Twitter card' );
same( 1, substr_count( $output, 'property="og:title"' ), 'single Open Graph title' );
same( 1, substr_count( $output, 'property="og:image"' ), 'single Open Graph image' );
same( true, strpos( $output, 'Synthetic page &amp; more' ) !== false && strpos( $output, 'https://example.org/preview.png' ) !== false, 'escaped title and explicit social image' );
$GLOBALS['sparkseo_fixture_meta'][SparkSprint_SEO::SOCIAL_IMAGE] = '';
ob_start();
SparkSprint_SEO::render_metadata();
$output = ob_get_clean();
same( true, strpos( $output, 'https://example.org/featured.png' ) !== false, 'fallback featured image' );
$GLOBALS['sparkseo_fixture_plugins'] = array('wordpress-seo/wp-seo.php');
same( array( 'title' => 'Original title' ), SparkSprint_SEO::document_title_parts( array( 'title' => 'Original title' ) ), 'competing SEO keeps original title' );
ob_start();
SparkSprint_SEO::render_metadata();
same( '', ob_get_clean(), 'competing SEO suppresses public metadata' );
$GLOBALS['sparkseo_fixture_plugins'] = array('jetpack/jetpack.php');
ob_start();
SparkSprint_SEO::render_metadata();
$output = ob_get_clean();
same( 0, substr_count( $output, 'property="og:' ), 'competing social suppresses Open Graph only' );
same( 1, substr_count( $output, 'name="description"' ), 'description remains with social-only provider' );

same( 0, substr_count( $output, 'name="twitter:' ), 'competing social suppresses X/Twitter cards too' );
$GLOBALS['sparkseo_fixture_plugins'] = array();
$GLOBALS['sparkseo_fixture_archive'] = true;
$GLOBALS['sparkseo_fixture_shop'] = 42;
same( 42, SparkSprint_SEO::archive_metadata_id(), 'WooCommerce Shop metadata source' );
same('https://example.org/archive',SparkSprint_SEO::archive_canonical(42),'base shop canonical');
$_GET['filter_color']='blue'; same('',SparkSprint_SEO::archive_canonical(42),'filtered archive unchanged'); unset($_GET['filter_color']);
ob_start(); SparkSprint_SEO::render_metadata(); $output=ob_get_clean();
same( true, strpos($output, 'property="og:url" content="https://example.org/archive"')!==false, 'shop archive URL in social output' );
same( array( 'title' => 'Synthetic page & more' ), SparkSprint_SEO::document_title_parts( array( 'title' => 'Original title' ) ), 'named archive title override' );
$GLOBALS['sparkseo_fixture_paged'] = true;
same( 0, SparkSprint_SEO::archive_metadata_id(), 'paginated archives left to WordPress' );
ob_start(); SparkSprint_SEO::render_metadata(); same('',ob_get_clean(),'paginated archives do not repeat metadata');
$GLOBALS['sparkseo_fixture_paged'] = false;
$GLOBALS['sparkseo_fixture_shop'] = 0;
$GLOBALS['sparkseo_fixture_blog'] = 42;
same( 42, SparkSprint_SEO::archive_metadata_id(), 'static blog archive metadata source' );
$GLOBALS['sparkseo_fixture_archive_status'] = 'draft';
same( 0, SparkSprint_SEO::archive_metadata_id(), 'unpublished archive source rejected' );
$GLOBALS['sparkseo_fixture_archive_status'] = 'publish';
$GLOBALS['sparkseo_fixture_blog'] = 0;
same( 0, SparkSprint_SEO::archive_metadata_id(), 'unmapped archives left to WordPress' );

$service = '<h1 class="elementor-heading-title elementor-size-small">🚀 Supercharge Your Brand with Our Social Media Services! 🌐✨</h1>';
same('<h4 class="elementor-heading-title elementor-size-small">🚀 Supercharge Your Brand with Our Social Media Services! 🌐✨</h4>', SparkSprint_SEO::normalize_service_heading($service), 'reviewed small service heading only');
same('<h1 class="elementor-heading-title elementor-size-default">Main heading</h1>', SparkSprint_SEO::normalize_service_heading('<h1 class="elementor-heading-title elementor-size-default">Main heading</h1>'), 'main heading stays H1');
same('<h1 class="elementor-heading-title elementor-size-small">Unreviewed heading</h1>', SparkSprint_SEO::normalize_service_heading('<h1 class="elementor-heading-title elementor-size-small">Unreviewed heading</h1>'), 'unreviewed heading unchanged');
