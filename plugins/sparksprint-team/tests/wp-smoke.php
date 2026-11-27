<?php
// Disposable WordPress only; no live mail or calling.
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local') throw new RuntimeException('Disposable local WordPress required.');
function ss_smoke_team_assert($condition,$label) { if (!$condition) throw new RuntimeException('FAIL: '.$label); echo 'PASS: '.$label."\n"; }
function ss_smoke_team_action($action,$payload,$nonce_action=null,$nonce_override=null) {
    $saved=array($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'] ?? 'GET');
    $nonce=$nonce_override ?? wp_create_nonce($nonce_action ?? $action);
    $_POST=wp_slash(array_merge($payload,array('_wpnonce'=>$nonce)));
    $_REQUEST=$_POST;
    $_SERVER['REQUEST_METHOD']='POST';
    $redirect=static function($location) { throw new ss_smoke_team_Redirect($location); };
    $die=static function() { return static function($message) { throw new ss_smoke_team_Denied(is_string($message)?$message:'Denied'); }; };
    add_filter('wp_redirect',$redirect,PHP_INT_MAX);
    add_filter('wp_die_handler',$die,PHP_INT_MAX);
    try {
        do_action('admin_post_'.$action);
        throw new RuntimeException('No redirect or rejection from '.$action);
    } catch(ss_smoke_team_Redirect $e) {
        parse_str((string)parse_url($e->getMessage(),PHP_URL_QUERY),$query);
        return $query['result'] ?? 'redirect';
    } catch(ss_smoke_team_Denied $e) { return 'denied'; }
    finally {
        remove_filter('wp_redirect',$redirect,PHP_INT_MAX);
        remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        list($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'])=$saved;
    }
}
class ss_smoke_team_Redirect extends RuntimeException {}
class ss_smoke_team_Denied extends RuntimeException {}

global $wpdb;
$ref='smoke-'.wp_generate_uuid4();
$original_user=get_current_user_id();
$subscriber=wp_insert_user(array('user_login'=>$ref,'user_pass'=>wp_generate_password(),'user_email'=>$ref.'@example.test','role'=>'subscriber'));
ss_smoke_team_assert(!is_wp_error($subscriber),'Synthetic staff subscriber');
require_once ABSPATH.'wp-admin/includes/user.php';
$staff_id=0;
try {
    ss_smoke_team_assert((string)get_option('sparksprint_team_schema')===SparkSprint_Team::SCHEMA_VERSION,'Team schema installed');
    $payload=array('user_id'=>(string)$subscriber,'role_label'=>'sales_rep','status'=>'active');
    ss_smoke_team_assert(ss_smoke_team_action('sparksprint_team_save_staff',$payload)==='staff_saved','Staff roster admin action');
    $staff_id=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.SparkSprint_Team::staff_table().' WHERE user_id=%d',$subscriber));
    ss_smoke_team_assert($staff_id>0,'Roster record persisted');
    ss_smoke_team_assert(!user_can($subscriber,'manage_options'),'Roster does not elevate WordPress role');
    $commission=array('staff_id'=>(string)$staff_id,'reference'=>'SMOKE-'.substr($ref,0,30),'amount'=>'12.34','notes'=>'Synthetic bookkeeping');
    ss_smoke_team_assert(ss_smoke_team_action('sparksprint_team_create_commission',$commission)==='commission_saved','Commission created');
    ss_smoke_team_assert(ss_smoke_team_action('sparksprint_team_create_commission',$commission)==='duplicate_reference','Duplicate rejected');
    $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.SparkSprint_Team::commission_table().' WHERE staff_id=%d',$staff_id));
    ss_smoke_team_assert((int)$row->amount_cents===1234 && $row->status==='earned','Exact CAD cents and state persisted');
    $args=array('commission_id'=>(string)$row->id,'current_status'=>'earned');
    $nonce='sparksprint_team_advance_commission_'.$row->id;
    ss_smoke_team_assert(ss_smoke_team_action('sparksprint_team_advance_commission',$args,$nonce)==='commission_updated','Approve commission');
    ss_smoke_team_assert(ss_smoke_team_action('sparksprint_team_advance_commission',$args,$nonce)==='stale_transition','Stale approval rejected');
    $args['current_status']='approved';
    ss_smoke_team_assert(ss_smoke_team_action('sparksprint_team_advance_commission',$args,$nonce)==='invalid_transition','Paid requires confirmation');
    $args['confirmed_paid']='1';
    ss_smoke_team_assert(ss_smoke_team_action('sparksprint_team_advance_commission',$args,$nonce)==='commission_updated','Record bookkeeping paid');
    ss_smoke_team_assert($wpdb->get_var($wpdb->prepare('SELECT status FROM '.SparkSprint_Team::commission_table().' WHERE id=%d',$row->id))==='paid','Paid label persisted');
    ss_smoke_team_assert(ss_smoke_team_action('sparksprint_team_save_staff',$payload,null,'invalid')==='denied','Invalid nonce rejected');
    wp_set_current_user($subscriber);
    ss_smoke_team_assert(ss_smoke_team_action('sparksprint_team_save_staff',$payload)==='denied','Subscriber cannot edit roster');
} finally {
    wp_set_current_user($original_user);
    if ($staff_id) { $wpdb->delete(SparkSprint_Team::commission_table(),array('staff_id'=>$staff_id)); $wpdb->delete(SparkSprint_Team::staff_table(),array('id'=>$staff_id)); }
    if (!is_wp_error($subscriber)) wp_delete_user($subscriber);
}
