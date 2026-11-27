<?php
// Run on CLI only: php tests/pure-smoke.php. No WordPress or network needed.
if ( 'cli' !== PHP_SAPI ) { exit; }
define( 'ABSPATH', __DIR__ );
function add_action( ...$args ) {}
function register_activation_hook( ...$args ) {}
function __( $value, $domain = '' ) { return $value; }
require dirname( __DIR__ ) . '/sparksprint-team.php';

function expect( $predicate, $message ) {
    if ( ! $predicate ) { fwrite( STDERR, "FAIL: $message\n" ); exit( 1 ); }
    echo "PASS: $message\n";
}
foreach ( array( '0.01' => 1, '10.10' => 1010, '10.1' => 1010, '700' => 70000, '1000000.00' => 100000000 ) as $input => $expected ) {
    expect( $expected === SparkSprint_Team::amount_cents( (string) $input ), 'exact cents: ' . $input );
}
foreach ( array( '', '0', '-1.00', '1.234', '1000000.01', '1e4', '1,000', '$100', array(), '2.', '.5' ) as $input ) {
    expect( null === SparkSprint_Team::amount_cents( $input ), 'invalid amount rejected' );
}
expect( 'DEAL-1' === SparkSprint_Team::reference( 'deal-1' ), 'normalize reference' );
foreach ( array( 'customer@example.com', '<script>', 'a b', '', str_repeat( 'a', 65 ) ) as $input ) {
    expect( null === SparkSprint_Team::reference( $input ), 'invalid reference rejected' );
}
expect( 'approved' === SparkSprint_Team::next_state( 'earned' ), 'earned → approved' );
expect( 'paid' === SparkSprint_Team::next_state( 'approved' ), 'approved → paid' );
expect( null === SparkSprint_Team::next_state( 'paid' ), 'paid → terminal' );
expect( null === SparkSprint_Team::next_state( 'invalid' ), 'invalid state rejected' );
expect( array( 'active', 'inactive' ) === SparkSprint_Team::staff_states(), 'staff status allowlist' );
expect( isset( SparkSprint_Team::roles()['telecaller'] ), 'telecaller roster label' );
echo "Pure helper checks complete; actual WordPress integration not tested.\n";
