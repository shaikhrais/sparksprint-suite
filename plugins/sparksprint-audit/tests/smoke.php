<?php
// Pure-function smoke tests with WordPress hooks stubbed; not production integration tests.
define( 'ABSPATH', __DIR__ );
function add_action( ...$args ) {}
function register_activation_hook( ...$args ) {}
function register_deactivation_hook( ...$args ) {}
require dirname( __DIR__ ) . '/sparksprint-audit.php';
function same( $expected, $actual, $label ) {
    if ( $expected !== $actual ) {
        throw new RuntimeException( $label . ': expected ' . var_export( $expected, true ) . '; got ' . var_export( $actual, true ) );
    }
    echo 'PASS: ' . $label . PHP_EOL;
}
same( 'example-plugin/example.php', SparkSprint_Audit::clean_target( 'example-plugin/example.php' ), 'component identifier accepted' );
same( 'example-theme', SparkSprint_Audit::clean_target( 'example-theme' ), 'theme slug accepted' );
same( '', SparkSprint_Audit::clean_target( '/absolute/path' ), 'absolute path ignored' );
same( '', SparkSprint_Audit::clean_target( 'plugin/../test.php' ), 'parent segment ignored' );
same( '', SparkSprint_Audit::clean_target( array( 'example' ) ), 'array ignored' );
same( '', SparkSprint_Audit::clean_target( str_repeat( 'a', 161 ) ), 'length capped' );
same( 'passed', SparkSprint_Audit::normalize_result( 'passed' ), 'valid manual result' );
same( '', SparkSprint_Audit::normalize_result( 'unknown' ), 'unknown result rejected' );
same( '', SparkSprint_Audit::normalize_result( array( 'failed' ) ), 'invalid result type rejected' );
same( 90, SparkSprint_Audit::RETENTION_DAYS, 'age retention configured' );
same( 2000, SparkSprint_Audit::MAX_RECORDS, 'maximum rows configured' );
