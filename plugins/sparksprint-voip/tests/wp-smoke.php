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
    // Synthetic read-only provider response; no actual provider communication.
    $fixture_account='AC'.str_repeat('a',32);$fixture_key='SK'.str_repeat('b',32);
    $fixture_number='+15005550006';
    $vars=['SS_TWILIO_ACCOUNT_SID'=>$fixture_account,'SS_TWILIO_API_KEY'=>$fixture_key,'SS_TWILIO_API_SECRET'=>str_repeat('c',32),'SS_TWILIO_PHONE_NUMBER'=>$fixture_number];
    foreach($vars as $name=>$value)putenv($name.'='.$value);
    $mock=static function($pre,$args,$url)use($fixture_account,$fixture_number){
        if(strpos($url,'https://api.twilio.com/2010-04-01/Accounts/'.$fixture_account.'/IncomingPhoneNumbers.json?')!==0)return new WP_Error('synthetic_only','No outbound request');
        return ['response'=>['code'=>200],'body'=>wp_json_encode(['incoming_phone_numbers'=>[['account_sid'=>$fixture_account,'phone_number'=>$fixture_number,'capabilities'=>['voice'=>true,'sms'=>true,'mms'=>false]]]])];
    };
    add_filter('pre_http_request',$mock,10,3);
    try {
        $check=SparkSprint_Twilio_Readiness::check();
        ss_smoke_voip_assert($check===['state'=>'verified_number','voice'=>true,'sms'=>true,'mms'=>false],'Read-only number readiness with synthetic provider receipt');
        ss_smoke_voip_assert(!SparkSprint_VoIP::provider_adapter()->status()['ready'],'Readiness does not enable calling');
        $previous_designated=get_option(SparkSprint_Twilio_Readiness::DESIGNATED,false);
        try {
            ss_smoke_voip_assert(ss_smoke_voip_action('ss_twilio_designate',['number'=>$fixture_number,'confirm'=>'1'])==='redirect','Owner may designate existing number');
            ss_smoke_voip_assert(SparkSprint_Twilio_Readiness::designated()===$fixture_number,'Designated number saved');
            ss_smoke_voip_assert(ss_smoke_voip_action('ss_twilio_designate',['number'=>'+15005550009','confirm'=>'1'])==='redirect','Change protected designation');
            ss_smoke_voip_assert(SparkSprint_Twilio_Readiness::check()===['state'=>'designated_mismatch'],'Different configured number fails closed');
            wp_set_current_user($subscriber);
            ss_smoke_voip_assert(ss_smoke_voip_action('ss_twilio_designate',['number'=>$fixture_number,'confirm'=>'1'])==='denied','Subscriber cannot designate number');
            ss_smoke_voip_assert(SparkSprint_VoIP_Extensions::own_extension()==='','Subscriber has no extension');
            wp_set_current_user($original_user);
        } finally {
            wp_set_current_user($original_user);
            if($previous_designated===false)delete_option(SparkSprint_Twilio_Readiness::DESIGNATED);
            else update_option(SparkSprint_Twilio_Readiness::DESIGNATED,$previous_designated,false);
        }

    } finally {
        remove_filter('pre_http_request',$mock,10);foreach($vars as $name=>$value)putenv($name);
    }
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

// No external phone service is enabled in this disposable runtime.
if (defined('SPARKSPRINT_VOIP_ENABLE_NATIVE_HANDOFF')) throw new RuntimeException('Do not authorize phone handoff during automated tests.');
global $wpdb;
$old_user=get_current_user_id();
$old_settings=get_option(SparkSprint_VoIP::OPTION,false);
$lead_id=0; $assignment_id=0; $agent_ids=array();
$lead_table=SparkSprint_Leads::table();
$sales_table=SparkSprint_Sales::table();
$test_email='voip-smoke-'.wp_generate_uuid4().'@example.test';
$lead_key=hash('sha256',$test_email);
try {
    SparkSprint_Notifications::register();
    foreach (array('first','other') as $label) {
        $username='voip-'.$label.'-'.wp_generate_uuid4();
        $user=wp_insert_user(array('user_login'=>$username,'user_email'=>$username.'@example.test','user_pass'=>wp_generate_password(),'role'=>'sparksprint_sales_agent'));
        ss_smoke_voip_assert(!is_wp_error($user) && $user, 'Synthetic scoped sales agent created');
        $agent_ids[]=(int)$user;
    }
    ss_smoke_voip_assert(SparkSprint_Leads::create(array('business'=>'VoIP synthetic business','email'=>$test_email,'service'=>'Website audit','reply_consent'=>'1','phone'=>'+1 (202) 555-0123'),true)==='created','Synthetic linked lead');
    $lead_id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$lead_table} WHERE email_key=%s",$lead_key));
    $lead_ref=(string)$lead_id;
    ss_smoke_voip_assert(SparkSprint_Sales::create_assignment('leads',$lead_ref,$agent_ids[0],$old_user)==='created','CRM assignment created');
    $assignment_id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$sales_table} WHERE source='leads' AND lead_reference=%s",$lead_ref));
    ss_smoke_voip_assert($assignment_id>0 && SparkSprint_VoIP::call_context($assignment_id)===null,'Unreviewed phone permission blocked');
    $review_at=current_time('mysql',true);
    $wpdb->update($sales_table,array('permission_state'=>'approved','permission_evidence'=>'Synthetic telephone review','permission_reviewed_at'=>$review_at),array('id'=>$assignment_id));
    $context=SparkSprint_VoIP::call_context($assignment_id);
    ss_smoke_voip_assert(is_array($context) && $context['number']==='+12025550123','Reviewed CRM number resolved from stored assignment only');
    wp_set_current_user($agent_ids[0]);
    ss_smoke_voip_assert(SparkSprint_VoIP::call_context($assignment_id)!==null,'Assigned sales agent can review');
    ob_start(); SparkSprint_VoIP::render_call_preparation(); $html=ob_get_clean();
    ss_smoke_voip_assert(strpos($html,'<dialog')!==false && strpos($html,'aria-labelledby')!==false && strpos($html,'+12025550123')===false,'Popup rendered without exposing number before confirmation');
    wp_set_current_user($agent_ids[1]);
    ss_smoke_voip_assert(SparkSprint_VoIP::call_context($assignment_id)===null,'Other sales agent is denied');
    wp_set_current_user($old_user);
    $wpdb->update($lead_table,array('updated_at'=>'2099-01-01 00:00:00'),array('id'=>$lead_id));
    ss_smoke_voip_assert(SparkSprint_VoIP::call_context($assignment_id)===null,'CRM edit after review blocks calling');
    $wpdb->update($lead_table,array('updated_at'=>$review_at,'opted_out'=>1),array('id'=>$lead_id));
    ss_smoke_voip_assert(SparkSprint_VoIP::call_context($assignment_id)===null,'CRM opt-out blocks');
    $wpdb->update($lead_table,array('opted_out'=>0),array('id'=>$lead_id));
    $wpdb->update($sales_table,array('permission_state'=>'opted_out'),array('id'=>$assignment_id));
    ss_smoke_voip_assert(SparkSprint_VoIP::call_context($assignment_id)===null,'Sales opt-out blocks');
    $wpdb->update($sales_table,array('permission_state'=>'approved'),array('id'=>$assignment_id));
    // Direct synthetic fixture to test local DNC storage's effect, no contact.
    $suppression=wp_insert_post(array('post_type'=>SparkSprint_VoIP::SUPPRESS,'post_status'=>'private','post_title'=>'Synthetic DNC','meta_input'=>array('_ssv_reference'=>$lead_ref)),true);
    ss_smoke_voip_assert(!is_wp_error($suppression) && $suppression && SparkSprint_VoIP::call_context($assignment_id)===null,'Local do-not-call suppression blocks');
    wp_delete_post($suppression,true);
    $notify=wp_insert_post(array('post_type'=>SparkSprint_Notifications::SUPPRESS,'post_status'=>'private','post_title'=>'Synthetic external DNC','meta_input'=>array('_ssn_reference'=>$lead_ref,'_ssn_channel'=>'all')),true);
    ss_smoke_voip_assert(!is_wp_error($notify) && $notify && SparkSprint_VoIP::call_context($assignment_id)===null,'Shared general external opt-out blocks');
    wp_delete_post($notify,true);
    $flags=array_fill_keys(array('account','number','policy','consent_process','test_plan'),true);
    update_option(SparkSprint_VoIP::OPTION,array('provider'=>'native','flags'=>$flags),false);
    ss_smoke_voip_assert(SparkSprint_VoIP::provider_adapter()->status()['ready']===false,'Explicit server authorization required despite completed checklist');
    $adapter=new SparkSprint_Native_Call_Provider(true);
    ss_smoke_voip_assert($adapter->handoff('+12025550123')==='tel:+12025550123' && $adapter->handoff('invalid')==='', 'Pure native adapter returns only valid manual URI, no actual call');
    update_option(SparkSprint_VoIP::OPTION,array('provider'=>'twilio','flags'=>$flags),false);
    ss_smoke_voip_assert(SparkSprint_VoIP::provider_adapter()->status()['ready']===false && SparkSprint_VoIP::provider_adapter()->handoff('+12025550123')==='', 'Twilio connection remains unavailable');
} finally {
    wp_set_current_user($old_user);
    if ($assignment_id) $wpdb->delete($sales_table,array('id'=>$assignment_id));
    if ($lead_id) {
        foreach(array(SparkSprint_VoIP::SUPPRESS=>'_ssv_reference',SparkSprint_Notifications::SUPPRESS=>'_ssn_reference') as $type=>$key) {
            foreach(get_posts(array('post_type'=>$type,'post_status'=>'private','fields'=>'ids','numberposts'=>-1,'meta_key'=>$key,'meta_value'=>(string)$lead_id)) as $id) wp_delete_post($id,true);
        }
        $wpdb->delete($lead_table,array('id'=>$lead_id));
    }
    foreach($agent_ids as $id) wp_delete_user($id);
    if ($old_settings===false) delete_option(SparkSprint_VoIP::OPTION); else update_option(SparkSprint_VoIP::OPTION,$old_settings,false);
}
