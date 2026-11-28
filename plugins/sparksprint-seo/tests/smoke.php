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
function get_option( $name, $default = false ) { return $name === 'active_plugins' ? ($GLOBALS['sparkseo_fixture_plugins'] ?? array()) : $default; }
function is_multisite() { return false; }
function is_singular( $type = '' ) { return $type !== 'post'; }
function is_admin() { return false; }
function is_preview() { return false; }
function is_feed() { return false; }
function is_404() { return false; }
function is_search() { return false; }
function is_paged() { return false; }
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
