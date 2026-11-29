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

$cfg=SparkSprint_Support_SLA::defaults();
same(false,$cfg['enabled'],'Response targets disabled until administrator enables');
same($cfg,SparkSprint_Support_SLA::normalize($cfg),'Business-hours config valid');
$invalid=$cfg;$invalid['close']='08:00';same(null,SparkSprint_Support_SLA::normalize($invalid),'Overnight schedule refused');
$invalid=$cfg;$invalid['days']=array(1,1);same(null,SparkSprint_Support_SLA::normalize($invalid),'Duplicate working days refused');
$invalid=$cfg;$invalid['minutes']['urgent']=0;same(null,SparkSprint_Support_SLA::normalize($invalid),'Invalid target refused');
// Fri Nov 27 2026 16:00 Toronto to Mon Nov 30 10:00 Toronto = 2 working hours.
same(7200,SparkSprint_Support_SLA::elapsed_business_seconds('2026-11-27 21:00:00','2026-11-30 15:00:00',$cfg),'Weekend excluded from actual business response time');
// Fri before DST transition to Monday after; local open/close remain wall-clock 09:00–17:00.
same(7200,SparkSprint_Support_SLA::elapsed_business_seconds('2026-03-06 21:00:00','2026-03-09 14:00:00',$cfg),'DST offset respected across working shifts');
same(0,SparkSprint_Support_SLA::elapsed_business_seconds('2026-11-28 12:00:00','2026-11-28 18:00:00',$cfg),'Closed weekday contributes no business time');
same(null,SparkSprint_Support_SLA::elapsed_business_seconds('2026-11-30 15:00:00','2026-11-27 21:00:00',$cfg),'Reversed timestamps unavailable');
$cfg['enabled']=true;$snapshot=array('schedule'=>$cfg,'opening_priority'=>'high','target_minutes'=>120);
same(true,SparkSprint_Support_SLA::valid_snapshot($snapshot),'Exact opening target snapshot');
$evidence=array('created'=>'2026-11-27 21:00:00','first_response'=>'2026-11-30 15:00:00');
same('within',SparkSprint_Support_SLA::indicator(array('sla'=>$snapshot),$evidence)['state'],'Arrival at exact internal target is within');
$evidence['first_response']='2026-11-30 15:01:00';
same('exceeded',SparkSprint_Support_SLA::indicator(array('sla'=>$snapshot),$evidence)['state'],'Actual response after target flagged');
$evidence['first_response']=null;
same(false,SparkSprint_Support_SLA::indicator(array('sla'=>$snapshot),$evidence,'2026-11-30 15:01:00')['received'],'Awaiting reply remains distinct from observed outcome');
same(null,SparkSprint_Support_SLA::indicator(array(),$evidence),'No retroactive target for legacy ticket');
