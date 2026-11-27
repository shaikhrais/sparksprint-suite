<?php
// Disposable WordPress only; no live mail or calling.
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local') throw new RuntimeException('Disposable local WordPress required.');
function ss_smoke_voip_assert($condition,$label) { if (!$condition) throw new RuntimeException('FAIL: '.$label); echo 'PASS: '.$label."\n"; }
function ss_smoke_voip_action($action,$payload,$nonce_action=null,$nonce_override=null) {
    $saved=array($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'] ?? 'GET');
    $nonce=$nonce_override ?? wp_create_nonce($nonce_action ?? $action);
    $_POST=wp_slash(array_merge($payload,array('_wpnonce'=>$nonce)));
    $_REQUEST=$_POST;
    $_SERVER['REQUEST_METHOD']='POST';
    $redirect=static function($location) { throw new ss_smoke_voip_Redirect($location); };
    $die=static function() { return static function($message) { throw new ss_smoke_voip_Denied(is_string($message)?$message:'Denied'); }; };
    add_filter('wp_redirect',$redirect,PHP_INT_MAX);
    add_filter('wp_die_handler',$die,PHP_INT_MAX);
    try {
        do_action('admin_post_'.$action);
        throw new RuntimeException('No redirect or rejection from '.$action);
    } catch(ss_smoke_voip_Redirect $e) {
        parse_str((string)parse_url($e->getMessage(),PHP_URL_QUERY),$query);
        return $query['result'] ?? 'redirect';
    } catch(ss_smoke_voip_Denied $e) { return 'denied'; }
    finally {
        remove_filter('wp_redirect',$redirect,PHP_INT_MAX);
        remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        list($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'])=$saved;
    }
}
class ss_smoke_voip_Redirect extends RuntimeException {}
class ss_smoke_voip_Denied extends RuntimeException {}

SparkSprint_VoIP::register();
$ref='smoke-'.wp_generate_uuid4();
$original_user=get_current_user_id();
$original_settings=get_option(SparkSprint_VoIP::OPTION,false);
$subscriber=wp_insert_user(array('user_login'=>$ref,'user_pass'=>wp_generate_password(),'user_email'=>$ref.'@example.test','role'=>'subscriber'));
ss_smoke_voip_assert(!is_wp_error($subscriber),'Synthetic VoIP subscriber');
require_once ABSPATH.'wp-admin/includes/user.php';
try {
    $payload=array('reference'=>$ref,'direction'=>'outbound','outcome'=>'answered','duration'=>'30','evidence'=>'','notes'=>'Synthetic historical record');
    ss_smoke_voip_assert(ss_smoke_voip_action('ss_voip_log',$payload)==='saved','Manual call log action');
    $ids=get_posts(array('post_type'=>SparkSprint_VoIP::TYPE,'post_status'=>'private','fields'=>'ids','numberposts'=>-1,'meta_key'=>'_ssv_reference','meta_value'=>$ref));
    ss_smoke_voip_assert(count($ids)===1 && get_post_meta($ids[0],'_ssv_permission',true)==='unverified','Missing evidence flagged in storage');
    ss_smoke_voip_assert(ss_smoke_voip_action('ss_voip_log',array_merge($payload,array('outcome'=>'opt_out')))==='saved','Opt-out outcome stored');
    ss_smoke_voip_assert(SparkSprint_VoIP::blocked($ref),'Do-not-call persisted');
    ss_smoke_voip_assert(ss_smoke_voip_action('ss_voip_log',$payload)==='saved','Historical record after suppression retained');
    $ids=get_posts(array('post_type'=>SparkSprint_VoIP::TYPE,'post_status'=>'private','fields'=>'ids','numberposts'=>-1,'meta_key'=>'_ssv_reference','meta_value'=>$ref,'orderby'=>'ID','order'=>'DESC'));
    ss_smoke_voip_assert(get_post_meta($ids[0],'_ssv_permission',true)==='blocked','Suppressed historical outbound flagged blocked');
    ss_smoke_voip_assert(ss_smoke_voip_action('ss_voip_log',array_merge($payload,array('duration'=>'99999')))==='invalid','Invalid duration rejected');
    ss_smoke_voip_assert(ss_smoke_voip_action('ss_voip_settings',array('provider'=>'twilio','account'=>'1'))==='settings','Provider readiness action');
    ss_smoke_voip_assert(ss_smoke_voip_action('ss_voip_settings',array('provider'=>'twilio','account'=>'1'))==='settings','Same provider attestations saved');
    ss_smoke_voip_assert(get_option(SparkSprint_VoIP::OPTION)['flags']['account']===true,'Readiness flag persisted');
    ss_smoke_voip_assert(ss_smoke_voip_action('ss_voip_settings',array('provider'=>'other','account'=>'1'))==='settings','Provider changed');
    ss_smoke_voip_assert(get_option(SparkSprint_VoIP::OPTION)['flags']['account']===false,'Provider change resets checklist');
    ss_smoke_voip_assert(!get_post_type_object(SparkSprint_VoIP::TYPE)->show_in_rest,'No REST exposure');
    ss_smoke_voip_assert(ss_smoke_voip_action('ss_voip_log',$payload,null,'invalid')==='denied','Invalid nonce rejected');
    wp_set_current_user($subscriber);
    ss_smoke_voip_assert(ss_smoke_voip_action('ss_voip_log',$payload)==='denied','Subscriber cannot log');
} finally {
    wp_set_current_user($original_user);
    foreach(array(SparkSprint_VoIP::TYPE,SparkSprint_VoIP::SUPPRESS) as $type) foreach(get_posts(array('post_type'=>$type,'post_status'=>'private','fields'=>'ids','numberposts'=>-1,'meta_key'=>'_ssv_reference','meta_value'=>$ref)) as $id) wp_delete_post($id,true);
    if ($original_settings===false) delete_option(SparkSprint_VoIP::OPTION); else update_option(SparkSprint_VoIP::OPTION,$original_settings,false);
    if (!is_wp_error($subscriber)) wp_delete_user($subscriber);
}
