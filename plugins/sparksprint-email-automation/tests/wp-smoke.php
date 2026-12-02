<?php
// Disposable WordPress only. No external messages, real enrollment or scheduling.
if (!defined('ABSPATH') || PHP_SAPI!=='cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI!==true || wp_get_environment_type()!=='local') throw new RuntimeException('Disposable local WordPress required.');
if (!class_exists('SparkSprint_Email_Automation') || !class_exists('SparkSprint_Leads')) throw new RuntimeException('Activate Email Automation and Leads in local CI.');
require_once ABSPATH.'wp-admin/includes/admin.php';
global $wpdb;
$assert=static function($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label."\n";};
$admin=get_current_user_id();$old_post=$_POST;$old_req=$_REQUEST;$old_method=$_SERVER['REQUEST_METHOD']??null;
$old_get=$_GET;
$go=static function($location){throw new LogicException('SS_EA_REDIRECT:'.$location);};
$die=static function(){return static function(){throw new RuntimeException('SS_EA_DENIED');};};
$action=static function($name,$payload,$nonce_action=null,$nonce_override=null)use($go,$die){
    $_POST=wp_slash(array_merge($payload,array('_wpnonce'=>$nonce_override??wp_create_nonce($nonce_action??$name))));
    $_REQUEST=$_POST;$_SERVER['REQUEST_METHOD']='POST';
    add_filter('wp_redirect',$go,PHP_INT_MAX);add_filter('wp_die_handler',$die,PHP_INT_MAX);
    try {
        do_action('admin_post_'.$name);
        throw new RuntimeException('No redirect/rejection for '.$name);
    }catch(LogicException $e){
        if(strpos($e->getMessage(),'SS_EA_REDIRECT:')!==0)throw $e;
        parse_str((string)parse_url(substr($e->getMessage(),15),PHP_URL_QUERY),$query);
        return $query['result']??'redirect';
    }catch(RuntimeException $e){
        if($e->getMessage()!=='SS_EA_DENIED')throw $e;
        return 'denied';
    }finally{
        remove_filter('wp_redirect',$go,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);
    }
};
$token=wp_generate_uuid4();$title='Synthetic flow '.$token;
$flow_ids=array();$run_ids=array();$crm_ids=array();$asset_ids=array();
$draft=array('type'=>'draft_email','subject'=>'Synthetic draft','body'=>'Synthetic body','sender'=>'Example Sender','contact'=>'Example contact details','unsubscribe'=>'Example opt-out instruction');
$steps=array(array('type'=>'condition','stage'=>'New'),array('type'=>'wait','hours'=>'48'),$draft,array('type'=>'internal_task','task'=>'Review draft'));
$latest_run=static function($flow)use($wpdb,&$run_ids){
    $id=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE flow_id=%d ORDER BY id DESC LIMIT 1',SparkSprint_Email_Automation::runs(),$flow));
    if($id)$run_ids[]=$id;return SparkSprint_Email_Automation::run($id);
};
$create_lead=static function($suffix)use($token,&$crm_ids,$wpdb,$assert){
    $mail='synthetic-ea-'.$token.'-'.$suffix.'@example.test';
    $result=SparkSprint_Leads::create(array('business'=>'Synthetic automation fixture','email'=>$mail,'service'=>'Website audit','reply_consent'=>'1','marketing_consent'=>'1'),true);
    $assert($result==='created','Synthetic consented CRM fixture created');
    $id=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE email_key=%s',SparkSprint_Leads::table(),hash('sha256',$mail)));
    if($id)$crm_ids[]=$id;
    $assert($id>0,'Synthetic CRM internal ID available');
    $proof=SparkSprint_Email_Preferences_Store::verified_crm_evidence($id,'marketing',SparkSprint_Leads::CONSENT_VERSION,time());
    $assert(!is_wp_error($proof),'Synthetic CRM marketing evidence verified');
    $grant=SparkSprint_Email_Preferences_Store::append_verified_crm_grant($id,'marketing',SparkSprint_Leads::CONSENT_VERSION,$proof['evidence_digest']);
    $assert(!is_wp_error($grant),'Synthetic preference ledger grant recorded');return $id;
};
try {
    $assert(current_user_can('manage_options') && get_option(SparkSprint_Email_Automation::SCHEMA)===SparkSprint_Email_Automation::SCHEMA_VERSION,'Actual administrator and automation schema');
    if(class_exists('SparkSprint_Notifications') && !post_type_exists(SparkSprint_Notifications::SUPPRESS)) SparkSprint_Notifications::register();
    $payload=array('title'=>$title,'trigger'=>'manual','parent'=>'0','steps'=>$steps);
    $assert($action('ss_ea_save',$payload)==='saved','Actual flow draft admin POST saved');
    $flow=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE title=%s ORDER BY id DESC LIMIT 1',SparkSprint_Email_Automation::flows(),$title));
    $flow_ids[]=$flow;$record=SparkSprint_Email_Automation::flow($flow);
    $assert($record && count($record['steps'])===4 && $record['steps'][1]['hours']===48,'Canonical workflow persisted and digest verifies');
    if(!post_type_exists(SparkSprint_Email_Marketing_Workspace::POST_TYPE))SparkSprint_Email_Marketing_Workspace::register();
    $save_asset=static function($kind,$title,$spec,$extra=array())use($action,$assert,&$asset_ids){
        $payload=array_merge(array('kind'=>$kind,'title'=>$title,'parent'=>'0','spec'=>wp_json_encode($spec)), $extra);
        $assert($action('ss_ea_asset_save',$payload)==='saved','Immutable '.$kind.' draft saved through admin handler');
        $items=SparkSprint_Email_Marketing_Workspace::list_assets($kind);
        foreach($items as $item){if($item['title']===$title){$asset_ids[]=$item['id'];return $item;}}
        throw new RuntimeException('Saved asset missing');
    };
    $template=$save_asset('template',$title.' content',SparkSprint_Email_Marketing_Workspace::example_template());
    $segment=$save_asset('segment',$title.' segment',array('purpose'=>'marketing','rules'=>array('op'=>'all','rules'=>array(array('field'=>'stage','operator'=>'is','value'=>'New')))));
    $campaign=$save_asset('campaign',$title.' campaign',array(),array('template'=>(string)$template['id'],'segment'=>(string)$segment['id'],'flow'=>(string)$flow));
    $assert($campaign['data']['state']==='draft_only'&&$campaign['data']['template_digest']===$template['digest']&&$campaign['data']['segment_digest']===$segment['digest']&&$campaign['data']['flow_digest']===$record['digest'],'Campaign locks exact linked revisions, no transport');
    $render=SparkSprint_Email_Template_Renderer::render($template['data'],array(),true);
    $assert(strpos($render['html'],'Your website audit')!==false&&strpos($render['text'],'Your website audit')!==false,'Safe responsive HTML and plaintext render from stored template');
    $assert(count(SparkSprint_Email_Campaign_Catalog::all())>=18,'Campaign blueprint library available in actual activated module');
    $old_workspace=$_GET;$_GET=array('workspace'=>'marketing');
    ob_start();try{SparkSprint_Email_Automation::screen();$marketing=ob_get_contents();}finally{ob_end_clean();$_GET=$old_workspace;}
    $assert(strpos($marketing,'Marketing workspace')!==false&&strpos($marketing,'Responsive template designer')!==false&&strpos($marketing,'Campaign blueprint library')!==false,'Actual administrator marketing workspace renders');

    $branch_payload=array('title'=>$title.' branch','trigger'=>'manual','parent'=>'0','steps'=>array(
        array('type'=>'branch','branch_stage'=>'New','yes'=>2,'no'=>4),$draft,array('type'=>'jump','target'=>5),array('type'=>'internal_task','task'=>'Review alternate path'),array('type'=>'end')));
    $assert($action('ss_ea_save',$branch_payload)==='saved','Branching workflow persisted through admin POST');
    $branch_id=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE title=%s ORDER BY id DESC LIMIT 1',SparkSprint_Email_Automation::flows(),$branch_payload['title']));
    $flow_ids[]=$branch_id;
    $branch_preview=array('flow'=>(string)$branch_id,'event'=>'manual','lead'=>'0','sample_stage'=>'New');
    $assert($action('ss_ea_rehearse',$branch_preview)==='rehearsed','Yes path rehearsed');
    $branch_run=$latest_run($branch_id);$plan=json_decode($branch_run['plan_json'],true);
    $assert(array_column($plan,'step')===array(1,2,3,5),'Yes branch skips alternate path and reaches end');
    $branch_preview['sample_stage']='Won';
    $assert($action('ss_ea_rehearse',$branch_preview)==='rehearsed','No path rehearsed');
    $branch_run=$latest_run($branch_id);$plan=json_decode($branch_run['plan_json'],true);
    $assert(array_column($plan,'step')===array(1,4,5),'No branch reaches only alternate action and end');
    $branch_payload['steps'][0]['yes']=1;
    $assert($action('ss_ea_save',$branch_payload)==='invalid','Backward branch rejected by server');
    $assert($action('ss_ea_save',$payload,null,'invalid')==='denied','Invalid flow nonce denied');
    $preview=array('flow'=>(string)$flow,'event'=>'manual','lead'=>'0','sample_stage'=>'New');
    $assert($action('ss_ea_rehearse',$preview)==='rehearsed','Actual synthetic sample rehearsal recorded');
    $sample=$latest_run($flow);
    $assert($sample['status']==='sample_only' && strpos($sample['plan_json'],'draft_only')!==false,'Sample produces draft timeline, not queued delivery');
    $confirm=array('run'=>(string)$sample['id'],'confirm'=>'1','permission_review'=>'1');
    $assert($action('ss_ea_approve',$confirm,'ss_ea_approve_'.$sample['id'])==='expired','Sample cannot be approved');
    $preview['sample_stage']='Won';$assert($action('ss_ea_rehearse',$preview)==='rehearsed','False-condition rehearsal recorded');
    $blocked=$latest_run($flow);
    $assert($blocked['status']==='blocked','Condition not met blocks downstream draft path');
    $first=$create_lead('a');$preview['lead']=(string)$first;$preview['sample_stage']='New';
    $assert($action('ss_ea_rehearse',$preview)==='rehearsed','Actual CRM opt-in lead rehearsal recorded');
    $pending=$latest_run($flow);$assert($pending['status']==='review_pending','Explicit marketing consent allows only pending review');
    $wpdb->update(SparkSprint_Leads::table(),array('opted_out'=>1),array('id'=>$first));
    $confirm['run']=(string)$pending['id'];
    $assert($action('ss_ea_approve',$confirm,'ss_ea_approve_'.$pending['id'])==='changed','Withdrawn consent invalidates existing review');
    $assert(SparkSprint_Email_Automation::run((int)$pending['id'])['status']==='review_pending','Rejected review never records approved state');
    $second=$create_lead('b');$preview['lead']=(string)$second;
    $assert($action('ss_ea_rehearse',$preview)==='rehearsed','Second synthetic opted-in rehearsal created');
    $pending=$latest_run($flow);$confirm['run']=(string)$pending['id'];
    $assert($action('ss_ea_approve',$confirm,'ss_ea_approve_'.$pending['id'],'invalid')==='denied','Invalid approval nonce denied');
    $assert($action('ss_ea_approve',$confirm,'ss_ea_approve_'.$pending['id'])==='approved','Exact one-run confirmation records reviewed rehearsal only');
    $assert(SparkSprint_Email_Automation::run((int)$pending['id'])['status']==='approved_rehearsal','Approval state persisted without delivery');
    $assert($action('ss_ea_approve',$confirm,'ss_ea_approve_'.$pending['id'])==='expired','Review approval cannot replay');
    $_GET=array();
    ob_start();try{SparkSprint_Email_Automation::screen();$screen=ob_get_contents();}finally{ob_end_clean();}
    $assert(strpos($screen,'Email Automation Builder')!==false && strpos($screen,'Synthetic draft')!==false && strpos($screen,'Rehearsal audit history')!==false,'Actual admin builder and dry-run draft history render');
    $assert(strpos($screen,'synthetic-ea-'.$token)===false,'Admin automation workspace does not render CRM recipient address');
    wp_set_current_user(0);
    $assert($action('ss_ea_save',$payload)==='denied','Unauthenticated caller cannot create workflow');
}finally{
    wp_set_current_user($admin);$_POST=$old_post;$_REQUEST=$old_req;$_GET=$old_get;
    if($old_method===null)unset($_SERVER['REQUEST_METHOD']);else $_SERVER['REQUEST_METHOD']=$old_method;
    foreach(array_unique($flow_ids) as $id)if($id){$wpdb->delete(SparkSprint_Email_Automation::runs(),array('flow_id'=>$id));$wpdb->delete(SparkSprint_Email_Automation::flows(),array('id'=>$id));}
    foreach($crm_ids as $id){$wpdb->delete(SparkSprint_Email_Preferences_Store::table(),array('lead_id'=>$id));$wpdb->delete(SparkSprint_Leads::table(),array('id'=>$id));}
    foreach(array_unique($asset_ids) as $id)if($id)wp_delete_post($id,true);
}

require __DIR__.'/preferences-store-wp-smoke.php';
require __DIR__.'/rehearsal-queue-store-wp-smoke.php';

$assert(SparkSprint_Newsletter::install(),'Newsletter private table created');
$nmail='newsletter-'.wp_generate_uuid4().'@example.test';
$nk=hash('sha256',$nmail);
$nfields=['email'=>['type'=>'email','value'=>$nmail],'ss_newsletter_consent'=>['type'=>'checkbox','value'=>'1']];
try{
    $assert(SparkSprint_Newsletter::email(['email'=>$nfields['email']])===''&&SparkSprint_Newsletter::email($nfields)===$nmail,'Explicit newsletter opt-in required');
    $assert(SparkSprint_Newsletter::record('footer',$nfields),'Newsletter consent saved');
    $nt=SparkSprint_Newsletter::table();
    $n=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE email_key=%s',$nt,$nk),ARRAY_A);
    $assert($n&&$n['source']==='footer'&&$n['consent_version']===SparkSprint_Newsletter::VERSION,'Exact source and version retained');
    $token=SparkSprint_Newsletter::unsubscribe_token($n['id'],$n['email_key']);
    $assert(SparkSprint_Newsletter::unsubscribe_row($token)!==null,'Private unsubscribe link resolves its own subscriber');
    $assert(empty($wpdb->get_var($wpdb->prepare('SELECT withdrawn_at FROM %i WHERE id=%d',$nt,$n['id']))),'Link lookup does not withdraw consent');
    $assert(SparkSprint_Newsletter::unsubscribe_record($token),'Explicit unsubscribe recorded');
    $first=$wpdb->get_var($wpdb->prepare('SELECT withdrawn_at FROM %i WHERE id=%d',$nt,$n['id']));
    $assert(!empty($first)&&SparkSprint_Newsletter::unsubscribe_record($token),'Repeat withdrawal is idempotent');
    $assert($first===$wpdb->get_var($wpdb->prepare('SELECT withdrawn_at FROM %i WHERE id=%d',$nt,$n['id'])),'Original withdrawal timestamp preserved');
    $assert(SparkSprint_Newsletter::record('article',$nfields),'Duplicate newsletter signup safely handled');
    $n=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE email_key=%s',$nt,$nk),ARRAY_A);
    $assert($n['source']==='footer'&&!empty($n['withdrawn_at']),'Duplicate cannot overwrite consent or undo withdrawal');
}finally{$wpdb->delete(SparkSprint_Newsletter::table(),['email_key'=>$nk]);}
