<?php
// Disposable WordPress only; no live mail or calling.
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local') throw new RuntimeException('Disposable local WordPress required.');
function ss_smoke_mail_assert($condition,$label) { if (!$condition) throw new RuntimeException('FAIL: '.$label); echo 'PASS: '.$label."\n"; }
function ss_smoke_mail_action($action,$payload,$nonce_action=null,$nonce_override=null) {
    $saved=array($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'] ?? 'GET');
    $nonce=$nonce_override ?? wp_create_nonce($nonce_action ?? $action);
    $_POST=wp_slash(array_merge($payload,array('_wpnonce'=>$nonce)));
    $_REQUEST=$_POST;
    $_SERVER['REQUEST_METHOD']='POST';
    $redirect=static function($location) { throw new ss_smoke_mail_Redirect($location); };
    $die=static function() { return static function($message) { throw new ss_smoke_mail_Denied(is_string($message)?$message:'Denied'); }; };
    add_filter('wp_redirect',$redirect,PHP_INT_MAX);
    add_filter('wp_die_handler',$die,PHP_INT_MAX);
    try {
        do_action('admin_post_'.$action);
        throw new RuntimeException('No redirect or rejection from '.$action);
    } catch(ss_smoke_mail_Redirect $e) {
        parse_str((string)parse_url($e->getMessage(),PHP_URL_QUERY),$query);
        return $query['result'] ?? 'redirect';
    } catch(ss_smoke_mail_Denied $e) { return 'denied'; }
    finally {
        remove_filter('wp_redirect',$redirect,PHP_INT_MAX);
        remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        list($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'])=$saved;
    }
}
class ss_smoke_mail_Redirect extends RuntimeException {}
class ss_smoke_mail_Denied extends RuntimeException {}

// Never enable any transport in this test, even when a caller misconfigures the environment.
if (defined('SPARKSPRINT_MAIL_ENABLE_SEND') || defined('SPARKSPRINT_MAIL_ENABLE_INBOX') || defined('SPARKSPRINT_MAIL_PASSWORD') || defined('SPARKSPRINT_MAIL_USER')) throw new RuntimeException('No mail configuration allowed in smoke test.');
$ref='smoke-'.wp_generate_uuid4();
$original_user=get_current_user_id();
$key='ss_mail_pending_'.$original_user;
if (get_option($key,false)!==false) throw new RuntimeException('Unexpected existing draft.');
$subscriber=wp_insert_user(array('user_login'=>$ref,'user_pass'=>wp_generate_password(),'user_email'=>$ref.'@example.test','role'=>'subscriber'));
ss_smoke_mail_assert(!is_wp_error($subscriber),'Synthetic mail subscriber');
require_once ABSPATH.'wp-admin/includes/user.php';
try {
    $payload=array('reference'=>$ref,'to'=>'recipient@example.test','subject'=>'Smoke subject','body'=>'Plain <img> text');
    // CI activates plugins after initial WordPress init. Register the dependency
    // just as its init hook does on the next real request, before composing.
    if (class_exists('SparkSprint_Notifications')) {
        if (!post_type_exists(SparkSprint_Notifications::SUPPRESS)) {
            ss_smoke_mail_assert(ss_smoke_mail_action('ss_mail_preview',$payload)==='blocked','Unregistered suppression storage fails closed');
            SparkSprint_Notifications::register();
        }
        ss_smoke_mail_assert(post_type_exists(SparkSprint_Notifications::SUPPRESS), 'Cross-module suppression store ready before compose');
    }
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mail_preview',$payload)==='preview','Compose preview admin action');
    $draft=get_option($key);
    ss_smoke_mail_assert($draft['to']===$payload['to'] && $draft['body']===$payload['body'],'Exact preview stored');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mail_send',array('token'=>$draft['token'],'permission'=>'1','confirm'=>'1'),'ss_mail_send_'.$draft['token'])==='not_configured','Unconfigured send fails closed');
    ss_smoke_mail_assert(get_option($key)===$draft,'Disabled send does not consume draft');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mail_send',array('token'=>$draft['token'],'permission'=>'1'),'ss_mail_send_'.$draft['token'])==='invalid','Explicit confirmation required');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mail_preview',array_merge($payload,array('body'=>'New synthetic draft')))==='preview','Replace pending draft');
    $replacement=get_option($key);
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mail_discard',array('token'=>$draft['token']))==='discarded','Stale discard returns safely');
    ss_smoke_mail_assert(get_option($key)===$replacement,'Stale discard cannot delete replacement');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mail_discard',array('token'=>$replacement['token']))==='discarded','Exact draft discarded');
    ss_smoke_mail_assert(get_option($key,false)===false,'Atomic delete removed draft');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mail_preview',$payload,null,'invalid')==='denied','Invalid nonce rejected');
    wp_set_current_user($subscriber);
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mail_preview',$payload)==='denied','Subscriber cannot compose');
    wp_set_current_user($original_user);
    if (class_exists('SparkSprint_Notifications')) {
        ss_smoke_mail_assert(post_type_exists(SparkSprint_Notifications::SUPPRESS), 'Cross-module suppression post type registered');
        $suppression=wp_insert_post(array('post_type'=>SparkSprint_Notifications::SUPPRESS,'post_status'=>'private','post_title'=>'Synthetic suppression','meta_input'=>array('_ssn_reference'=>$ref,'_ssn_channel'=>'all')),true);
        ss_smoke_mail_assert(!is_wp_error($suppression) && $suppression,'Synthetic cross-module opt-out');
        ss_smoke_mail_assert(ss_smoke_mail_action('ss_mail_preview',$payload)==='blocked','Existing opt-out blocks mail preview');
        wp_delete_post($suppression,true);
    }
} finally {
    wp_set_current_user($original_user);
    delete_option($key);
    if (!is_wp_error($subscriber)) wp_delete_user($subscriber);
}
