<?php
if (!defined('ABSPATH') || PHP_SAPI!=='cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI!==true || wp_get_environment_type()!=='local') throw new RuntimeException('Disposable local WordPress required.');
function ss_smoke_messaging_assert($condition,$label) { if(!$condition) throw new RuntimeException('FAIL: '.$label); echo "PASS: $label\n"; }
class SS_Messaging_Test_Redirect extends RuntimeException {}
class SS_Messaging_Test_Deny extends RuntimeException {}
function ss_smoke_messaging_action($action,$payload,$nonce_override=null) {
    $saved=array($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'] ?? 'GET');
    $_POST=wp_slash(array_merge($payload,array('_wpnonce'=>$nonce_override ?? wp_create_nonce('ss_msg_'.$action))));
    $_REQUEST=$_POST; $_SERVER['REQUEST_METHOD']='POST';
    $redirect=static function($location) { throw new SS_Messaging_Test_Redirect($location); };
    $die=static function() { return static function($message) { throw new SS_Messaging_Test_Deny(is_string($message)?$message:'Denied'); }; };
    add_filter('wp_redirect',$redirect,PHP_INT_MAX); add_filter('wp_die_handler',$die,PHP_INT_MAX);
    try {
        do_action('admin_post_ss_msg_'.$action); throw new RuntimeException('Missing redirect or rejection');
    } catch(SS_Messaging_Test_Redirect $e) {
        parse_str((string)parse_url($e->getMessage(),PHP_URL_QUERY),$query); return $query['result'] ?? 'redirect';
    } catch(SS_Messaging_Test_Deny $e) { return 'denied'; }
    finally {
        remove_filter('wp_redirect',$redirect,PHP_INT_MAX); remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        list($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'])=$saved;
    }
}
function ss_smoke_messaging_find($type,$key,$value) {
    return get_posts(array('post_type'=>$type,'post_status'=>'private','fields'=>'ids','numberposts'=>-1,'meta_key'=>$key,'meta_value'=>$value,'orderby'=>'ID','order'=>'DESC'));
}
SparkSprint_Messaging::register();
if (class_exists('SparkSprint_Notifications')) SparkSprint_Notifications::register();
$reference='smoke-'.wp_generate_uuid4();
$number='+12025550124'; // Fictional North American 555-0100–0199 range; never contacted.
$key=SparkSprint_Messaging::recipient_key($number);
$old_user=get_current_user_id(); $old_settings=get_option(SparkSprint_Messaging::SETTINGS,false);
$template_ids=array(); $notification_ids=array();
$subscriber=wp_insert_user(array('user_login'=>$reference,'user_email'=>$reference.'@example.test','user_pass'=>wp_generate_password(),'role'=>'subscriber'));
ss_smoke_messaging_assert(!is_wp_error($subscriber),'Synthetic Messaging subscriber');
require_once ABSPATH.'wp-admin/includes/user.php';
try {
    foreach(array(SparkSprint_Messaging::CONSENT,SparkSprint_Messaging::OPTOUT,SparkSprint_Messaging::TEMPLATE,SparkSprint_Messaging::QUEUE) as $type) {
        $obj=get_post_type_object($type);
        ss_smoke_messaging_assert($obj && !$obj->show_in_rest && !$obj->publicly_queryable,'Registered private '. $type);
    }
    $consent=array('reference'=>$reference,'number'=>$number,'channel'=>'sms','purpose'=>'service_response','date'=>gmdate('Y-m-d'),'evidence'=>'Synthetic express consent fixture','attest'=>'1');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('consent',array_merge($consent,array('attest'=>'')))==='invalid','Explicit consent attestation required');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('consent',$consent)==='saved','Store SMS consent evidence');
    ss_smoke_messaging_assert(SparkSprint_Messaging::consent_allows($key,'sms',$reference,'service_response'),'SMS consent persisted');
    ss_smoke_messaging_assert(!SparkSprint_Messaging::consent_allows($key,'whatsapp',$reference,'service_response'),'No cross-channel consent');
    ss_smoke_messaging_assert(!SparkSprint_Messaging::consent_allows($key,'sms',$reference,'marketing'),'Service consent does not grant marketing consent');
    $template=array('title'=>'Template '.$reference,'channel'=>'sms','purpose'=>'service_response','text'=>'Synthetic Agency, 1 Example St, info@example.test. Reply STOP to unsubscribe.','sender'=>'Synthetic Agency','address'=>'1 Example St','contact'=>'info@example.test','unsubscribe'=>'Reply STOP to unsubscribe.','sid'=>'');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('template',array_merge($template,array('text'=>'missing')))==='invalid','Missing identity rejected');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('template',$template)==='saved','Create template');
    $posts=get_posts(array('post_type'=>SparkSprint_Messaging::TEMPLATE,'post_status'=>'private','title'=>$template['title'],'numberposts'=>1,'fields'=>'ids'));
    $id=(int)($posts[0] ?? 0); $template_ids[]=$id;
    ss_smoke_messaging_assert($id>0 && get_post_meta($id,'_ssmsg_state',true)==='draft','Template draft persisted');
    $queue=array('reference'=>$reference,'number'=>$number,'template'=>(string)$id);
    ss_smoke_messaging_assert(ss_smoke_messaging_action('queue',$queue)==='invalid','Unapproved template cannot queue');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('template_review',array('record'=>(string)$id,'choice'=>'approve','attest'=>'1','evidence'=>'Synthetic template review'))==='saved','Local template approval');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('queue',$queue)==='saved','Queue one consented draft');
    $drafts=ss_smoke_messaging_find(SparkSprint_Messaging::QUEUE,'_ssmsg_reference',$reference);
    $draft=(int)($drafts[0] ?? 0);
    ss_smoke_messaging_assert($draft>0 && get_post_meta($draft,'_ssmsg_recipient',true)===$key && get_post_meta($draft,'_ssmsg_state',true)==='draft','Queue stores pseudonymous recipient and draft state');
    $review=array('record'=>(string)$draft,'number'=>$number,'confirm'=>'1');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('queue_approve',array_merge($review,array('number'=>'+12025550125')))==='blocked','Wrong target cannot be approved');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('queue_approve',$review)==='saved','Approve exact queued target');
    delete_option(SparkSprint_Messaging::SETTINGS);
    ss_smoke_messaging_assert(ss_smoke_messaging_action('dry_run',$review)==='not_ready','Incomplete provider readiness blocks simulation');
    $flags=array_fill_keys(array_keys(SparkSprint_Messaging::flags()),'1');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('settings',$flags)==='saved','Readiness checklist stored');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('dry_run',$review)==='dry_run_passed','Dry-run only result');
    ss_smoke_messaging_assert(get_post_meta($draft,'_ssmsg_state',true)==='dry_run_passed' && get_post_meta($draft,'_ssmsg_provider_sid',true)==='','No provider delivery ID stored');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('dry_run',$review)==='blocked','Dry-run replay rejected');
    $wa=array_merge($template,array('title'=>'WA '.$reference,'channel'=>'whatsapp','sid'=>'HX'.str_repeat('1',32)));
    ss_smoke_messaging_assert(ss_smoke_messaging_action('template',array_merge($wa,array('sid'=>'')))==='invalid','WhatsApp ContentSid required');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('template',$wa)==='saved','Fixed WhatsApp template created');
    $wa_posts=get_posts(array('post_type'=>SparkSprint_Messaging::TEMPLATE,'post_status'=>'private','title'=>$wa['title'],'numberposts'=>1,'fields'=>'ids'));
    $wa_id=(int)($wa_posts[0] ?? 0); $template_ids[]=$wa_id;
    ss_smoke_messaging_assert($wa_id>0,'WhatsApp template persisted');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('template_review',array('record'=>(string)$wa_id,'choice'=>'approve','attest'=>'1','evidence'=>'Synthetic approval evidence, not provider-verified'))==='saved','Local WhatsApp template attestation');
    $wa_queue=array('reference'=>$reference,'number'=>$number,'template'=>(string)$wa_id);
    ss_smoke_messaging_assert(ss_smoke_messaging_action('queue',$wa_queue)==='blocked','WhatsApp cannot borrow SMS consent');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('consent',array_merge($consent,array('channel'=>'whatsapp')))==='saved','Store WhatsApp-specific consent');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('queue',$wa_queue)==='saved','Queue WhatsApp fixed template');
    $wa_drafts=ss_smoke_messaging_find(SparkSprint_Messaging::QUEUE,'_ssmsg_reference',$reference);
    $wa_draft=(int)$wa_drafts[0];
    $wa_review=array('record'=>(string)$wa_draft,'number'=>$number,'confirm'=>'1');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('queue_approve',$wa_review)==='saved','Approve WhatsApp draft');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('template_review',array('record'=>(string)$wa_id,'choice'=>'revoke'))==='saved','Template revoked');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('dry_run',$wa_review)==='blocked','Revoked template blocks later dry-run');
    if(class_exists('SparkSprint_Notifications')) {
        $notice=wp_insert_post(array('post_type'=>SparkSprint_Notifications::SUPPRESS,'post_status'=>'private','post_title'=>'Synthetic suppression','meta_input'=>array('_ssn_reference'=>$reference,'_ssn_channel'=>'all')),true);
        ss_smoke_messaging_assert(!is_wp_error($notice) && $notice && SparkSprint_Messaging::blocked($key,'sms',$reference),'Optional Notifications suppression checked');
        $notification_ids[]=$notice;
        wp_delete_post($notice,true);
    }
    ss_smoke_messaging_assert(ss_smoke_messaging_action('optout',array('number'=>$number,'channel'=>'all'))==='suppressed','Record recipient-level opt-out');
    ss_smoke_messaging_assert(SparkSprint_Messaging::blocked($key,'whatsapp','another-business') && !SparkSprint_Messaging::consent_allows($key,'sms',$reference,'service_response'),'Opt-out persists across aliases and channels');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('consent',$consent)==='blocked','Existing opt-out cannot be overwritten');
    ss_smoke_messaging_assert(ss_smoke_messaging_action('optout',array('number'=>$number,'channel'=>'all'),'invalid')==='denied','Invalid nonce denied');
    wp_set_current_user($subscriber);
    ss_smoke_messaging_assert(ss_smoke_messaging_action('consent',$consent)==='denied' && SparkSprint_Messaging::queue_context($draft,$number)===null,'Subscriber cannot record or access queue');
} finally {
    wp_set_current_user($old_user);
    foreach(array(SparkSprint_Messaging::CONSENT,SparkSprint_Messaging::OPTOUT,SparkSprint_Messaging::QUEUE) as $type) foreach(ss_smoke_messaging_find($type,'_ssmsg_recipient',$key) as $pid) wp_delete_post($pid,true);
    foreach($template_ids as $id) if($id) wp_delete_post($id,true);
    foreach($notification_ids as $id) if($id && !is_wp_error($id)) wp_delete_post($id,true);
    if($old_settings===false) delete_option(SparkSprint_Messaging::SETTINGS); else update_option(SparkSprint_Messaging::SETTINGS,$old_settings,false);
    if(!is_wp_error($subscriber)) wp_delete_user($subscriber);
}
