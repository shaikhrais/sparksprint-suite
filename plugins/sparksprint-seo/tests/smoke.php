<?php
// Run locally with PHP 8+. Minimal WP stubs validate pure transformations only.
define( 'ABSPATH', __DIR__ );
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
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
