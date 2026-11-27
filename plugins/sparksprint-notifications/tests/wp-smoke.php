<?php
// Disposable WordPress only; no live mail or calling.
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local') throw new RuntimeException('Disposable local WordPress required.');
function ss_smoke_notifications_assert($condition,$label) { if (!$condition) throw new RuntimeException('FAIL: '.$label); echo 'PASS: '.$label."\n"; }
function ss_smoke_notifications_action($action,$payload,$nonce_action=null,$nonce_override=null) {
    $saved=array($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'] ?? 'GET');
    $nonce=$nonce_override ?? wp_create_nonce($nonce_action ?? $action);
    $_POST=wp_slash(array_merge($payload,array('_wpnonce'=>$nonce)));
    $_REQUEST=$_POST;
    $_SERVER['REQUEST_METHOD']='POST';
    $redirect=static function($location) { throw new ss_smoke_notifications_Redirect($location); };
    $die=static function() { return static function($message) { throw new ss_smoke_notifications_Denied(is_string($message)?$message:'Denied'); }; };
    add_filter('wp_redirect',$redirect,PHP_INT_MAX);
    add_filter('wp_die_handler',$die,PHP_INT_MAX);
    try {
        do_action('admin_post_'.$action);
        throw new RuntimeException('No redirect or rejection from '.$action);
    } catch(ss_smoke_notifications_Redirect $e) {
        parse_str((string)parse_url($e->getMessage(),PHP_URL_QUERY),$query);
        return $query['result'] ?? 'redirect';
    } catch(ss_smoke_notifications_Denied $e) { return 'denied'; }
    finally {
        remove_filter('wp_redirect',$redirect,PHP_INT_MAX);
        remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        list($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'])=$saved;
    }
}
class ss_smoke_notifications_Redirect extends RuntimeException {}
class ss_smoke_notifications_Denied extends RuntimeException {}

SparkSprint_Notifications::register();
ss_smoke_notifications_assert(post_type_exists(SparkSprint_Notifications::TYPE) && post_type_exists(SparkSprint_Notifications::SUPPRESS), 'Both private post types registered');
unregister_post_type(SparkSprint_Notifications::SUPPRESS);
ss_smoke_notifications_assert(SparkSprint_Notifications::blocked('synthetic-reference','email'), 'Unavailable suppression store fails closed');
SparkSprint_Notifications::register();
$ref='smoke-'.wp_generate_uuid4();
$original_user=get_current_user_id();
$subscriber=wp_insert_user(array('user_login'=>$ref,'user_pass'=>wp_generate_password(),'user_email'=>$ref.'@example.test','role'=>'subscriber'));
ss_smoke_notifications_assert(!is_wp_error($subscriber),'Synthetic notification subscriber');
require_once ABSPATH.'wp-admin/includes/user.php';
try {
    $payload=array('reference'=>$ref,'channel'=>'email','subject'=>'Smoke draft','body'=>'Synthetic draft');
    ss_smoke_notifications_assert(ss_smoke_notifications_action('ss_notification_create',$payload)==='saved','Create notification through authenticated admin action');
    $ids=get_posts(array('post_type'=>SparkSprint_Notifications::TYPE,'post_status'=>'private','fields'=>'ids','numberposts'=>-1,'meta_key'=>'_ssn_reference','meta_value'=>$ref));
    ss_smoke_notifications_assert(count($ids)===1,'Draft persisted privately');
    $id=$ids[0];
    ss_smoke_notifications_assert(get_post_meta($id,'_ssn_body',true)==='Synthetic draft','Draft text stored');
    ss_smoke_notifications_assert(ss_smoke_notifications_action('ss_notification_review',array('record'=>(string)$id,'review'=>'reviewed','evidence'=>''))==='blocked','Review requires evidence');
    ss_smoke_notifications_assert(ss_smoke_notifications_action('ss_notification_review',array('record'=>(string)$id,'review'=>'reviewed','evidence'=>'Synthetic review'))==='saved','Review saved');
    ss_smoke_notifications_assert(get_post_meta($id,'_ssn_review',true)==='reviewed','Review persisted');
    ss_smoke_notifications_assert(ss_smoke_notifications_action('ss_notification_suppress',array('reference'=>$ref,'channel'=>'all'))==='suppressed','Opt-out persisted');
    ss_smoke_notifications_assert(SparkSprint_Notifications::blocked($ref,'email') && SparkSprint_Notifications::blocked($ref,'sms'),'All external channels blocked');
    ss_smoke_notifications_assert(ss_smoke_notifications_action('ss_notification_review',array('record'=>(string)$id,'review'=>'reviewed','evidence'=>'Synthetic review'))==='blocked','Opt-out blocks review');
    ss_smoke_notifications_assert(!get_post_type_object(SparkSprint_Notifications::TYPE)->show_in_rest,'No REST exposure');
    ss_smoke_notifications_assert(ss_smoke_notifications_action('ss_notification_create',$payload,null,'invalid')==='denied','Invalid nonce rejected');
    wp_set_current_user($subscriber);
    ss_smoke_notifications_assert(ss_smoke_notifications_action('ss_notification_create',$payload)==='denied','Subscriber cannot create');
} finally {
    wp_set_current_user($original_user);
    foreach(array(SparkSprint_Notifications::TYPE,SparkSprint_Notifications::SUPPRESS) as $type) foreach(get_posts(array('post_type'=>$type,'post_status'=>'private','fields'=>'ids','numberposts'=>-1,'meta_key'=>'_ssn_reference','meta_value'=>$ref)) as $id) wp_delete_post($id,true);
    if (!is_wp_error($subscriber)) wp_delete_user($subscriber);
}
