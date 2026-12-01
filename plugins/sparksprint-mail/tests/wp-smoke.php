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
        return $query['result'] ?? $query['ss_api_result'] ?? 'redirect';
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

// Assigned mailbox registry: real WP options and role checks, never provider transport.
if (defined('SPARKSPRINT_MAIL_ENABLE_ASSIGNED_INBOX') || defined('SPARKSPRINT_MAIL_ASSIGNED_PASSWORDS')) throw new RuntimeException('No assigned mail configuration allowed in smoke test.');
if (get_option(SparkSprint_Mailboxes::OPTION,false)!==false) throw new RuntimeException('Expected fresh synthetic mailbox registry.');
SparkSprint_Role_Dashboards::install();
$mailbox_fixture_prefix='fixture.'.str_replace('-','',wp_generate_uuid4());
$mailbox_user_a=wp_insert_user(array('user_login'=>$mailbox_fixture_prefix.'.a','user_pass'=>wp_generate_password(),'user_email'=>$mailbox_fixture_prefix.'.a@example.test','role'=>'sparksprint_delivery_staff'));
$mailbox_user_b=wp_insert_user(array('user_login'=>$mailbox_fixture_prefix.'.b','user_pass'=>wp_generate_password(),'user_email'=>$mailbox_fixture_prefix.'.b@example.test','role'=>'sparksprint_delivery_staff'));
$mailbox_a=$mailbox_fixture_prefix.'.a@sparksprint.ca';
$mailbox_b=$mailbox_fixture_prefix.'.b@sparksprint.ca';
try {
    ss_smoke_mail_assert(!is_wp_error($mailbox_user_a)&&!is_wp_error($mailbox_user_b),'Two synthetic site-member staff mail accounts');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mailbox_admin',array('operation'=>'request','address'=>$mailbox_a,'staff_uid'=>(string)$mailbox_user_a))==='saved','Owner records mailbox request via POST');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mailbox_admin',array('operation'=>'assign','address'=>$mailbox_a,'staff_uid'=>(string)$mailbox_user_a))==='failed','Cannot assign before provider confirmation');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mailbox_admin',array('operation'=>'confirm','address'=>$mailbox_a,'confirmed'=>'1'))==='saved','Owner records manual provider confirmation');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mailbox_admin',array('operation'=>'assign','address'=>$mailbox_a,'staff_uid'=>(string)$mailbox_user_a),'ss_mailbox_admin','invalid')==='denied','Invalid registry nonce denied');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mailbox_admin',array('operation'=>'assign','address'=>$mailbox_a,'staff_uid'=>(string)$mailbox_user_a))==='saved','Actual WP atomic registry assignment');
    ss_smoke_mail_assert(SparkSprint_Mailboxes::request_mailbox($mailbox_b,$mailbox_user_b,$original_user,time()) && SparkSprint_Mailboxes::transition($mailbox_b,'confirm',0,$original_user,time(),true) && SparkSprint_Mailboxes::transition($mailbox_b,'assign',$mailbox_user_b,$original_user,time(),false),'Confirm and assign second synthetic mailbox');
    wp_set_current_user($mailbox_user_a);
    ob_start(); SparkSprint_Mailboxes::portal('delivery_staff'); $mailbox_html=ob_get_clean();
    ss_smoke_mail_assert(strpos($mailbox_html,$mailbox_a)!==false && strpos($mailbox_html,$mailbox_b)===false,'Staff portal only displays own mailbox');
    ss_smoke_mail_assert(SparkSprint_Mail::assigned_read($mailbox_a,'inbox')===false && SparkSprint_Mail::assigned_read($mailbox_b,'inbox')===false,'Disabled connection and cross-mailbox access denied');
    ss_smoke_mail_assert(ss_smoke_mail_action('ss_mailbox_admin',array('operation'=>'assign','address'=>$mailbox_b,'staff_uid'=>(string)$mailbox_user_a),'ss_mailbox_admin')==='denied','Staff cannot invoke owner registry handler');
    wp_set_current_user($original_user);
    ss_smoke_mail_assert(SparkSprint_Mailboxes::transition($mailbox_a,'revoke',0,$original_user,time(),false) && !SparkSprint_Mailboxes::can_access_address($mailbox_user_a,$mailbox_a),'Revocation closes assigned mailbox access');
} finally {
    wp_set_current_user($original_user);
    delete_option(SparkSprint_Mailboxes::OPTION);
    if (!is_wp_error($mailbox_user_a)) wp_delete_user($mailbox_user_a);
    if (!is_wp_error($mailbox_user_b)) wp_delete_user($mailbox_user_b);
}
require __DIR__ . '/mail-task-runtime/wp-smoke.php';

require __DIR__ . '/hostinger-api-wp-smoke.php';
