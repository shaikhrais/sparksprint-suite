<?php
// Isolated pure-function tests with small WP stubs; not a WP runtime test.
define( 'ABSPATH', __DIR__ );
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function add_shortcode( ...$args ) {}
function __( $value, $domain ) { return $value; }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( $value ) ); }
function wp_html_excerpt( $value, $length, $more ) { return substr( strip_tags( $value ), 0, $length ); }
function wp_slash( $value ) { return addslashes( $value ); }
function wp_unslash( $value ) { return stripslashes( $value ); }
function absint( $value ) { return abs( (int) $value ); }
function get_userdata( $id ) { return in_array( $id, array( 10, 20 ), true ) ? (object) array( 'ID' => $id ) : false; }
function user_can( $user, $cap ) { return 10 === $user->ID && 'edit_posts' === $cap; }
require dirname( __DIR__ ) . '/sparksprint-support.php';

function same( $expected, $actual, $label ) {
    if ( $expected !== $actual ) {
        throw new RuntimeException( $label . ': expected ' . var_export( $expected, true ) . '; got ' . var_export( $actual, true ) );
    }
    echo 'PASS: ' . $label . PHP_EOL;
}
same( 'Sample Company', SparkSprint_Support::clean_line( '<strong>Sample Company</strong>' ), 'text sanitized' );
same( '', SparkSprint_Support::clean_line( array( 'invalid' ) ), 'array ignored' );
same( "First line\nSecond line", SparkSprint_Support::clean_details( "First line\nSecond line" ), 'multiline details preserved' );
same( 5000, strlen( SparkSprint_Support::clean_details( str_repeat( 'a', 5010 ) ) ), 'detail length capped' );
same( 'normal', SparkSprint_Support::choice( 'invalid', SparkSprint_Support::severity_options(), 'normal' ), 'invalid severity defaults' );
same( 'resolved', SparkSprint_Support::choice( 'resolved', SparkSprint_Support::status_options(), 'new' ), 'valid status retained' );
same( 10, SparkSprint_Support::assignment( '10' ), 'staff assignment' );
same( 0, SparkSprint_Support::assignment( '20' ), 'nonstaff assignment rejected' );
same( 0, SparkSprint_Support::assignment( '999' ), 'missing user rejected' );
same( 0, SparkSprint_Support::assignment( array( '10' ) ), 'invalid assignment rejected' );
same( 'private', SparkSprint_Support::sanitize_ticket_post( array( 'post_type' => SparkSprint_Support::POST_TYPE, 'post_status' => 'publish', 'post_title' => '<b>Test</b>' ) )['post_status'], 'published ticket converted to private' );
same( 'draft', SparkSprint_Support::sanitize_ticket_post( array( 'post_type' => SparkSprint_Support::POST_TYPE, 'post_status' => 'draft', 'post_title' => 'Test' ) )['post_status'], 'draft preserved' );
same( 'manage_options', SparkSprint_Support::capabilities()['read_post'], 'read capability is administrator-only' );
