<?php
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local') throw new RuntimeException('Disposable local WordPress required.');
function ss_smoke_support_assert($condition,$label) { if (!$condition) throw new RuntimeException('FAIL: '.$label); echo 'PASS: '.$label."\n"; }
SparkSprint_Support::register_tickets();
require_once ABSPATH.'wp-admin/includes/user.php';
$ref='smoke-'.wp_generate_uuid4();
$original_user=get_current_user_id();
$saved_post=$_POST;
$subscriber=wp_insert_user(array('user_login'=>$ref,'user_pass'=>wp_generate_password(),'user_email'=>$ref.'@example.test','role'=>'subscriber'));
ss_smoke_support_assert(!is_wp_error($subscriber),'Synthetic support subscriber');
$id=0;$thread=0;$businesses=array();$other=0;
try {
    $_POST=array();
    $id=wp_insert_post(array('post_type'=>SparkSprint_Support::POST_TYPE,'post_status'=>'publish','post_title'=>'Synthetic support ticket'),true);
    ss_smoke_support_assert(!is_wp_error($id) && $id && get_post_status($id)==='private','Native post save forced private');
    $fields=array('business'=>'Synthetic business','reference'=>$ref,'details'=>'Synthetic details','severity'=>'high','status'=>'open','assignee'=>(string)$original_user);
    $_POST=wp_slash(array(SparkSprint_Support::NONCE_FIELD=>wp_create_nonce('spark_support_save_'.$id),'spark_support'=>$fields));
    // Invoke the actual registered save hook.
    wp_update_post(array('ID'=>$id,'post_title'=>'Synthetic support ticket updated'));
    ss_smoke_support_assert(get_post_meta($id,SparkSprint_Support::FIELDS['status'],true)==='open','Support fields saved by native hook');
    ss_smoke_support_assert(get_post_meta($id,SparkSprint_Support::FIELDS['details'],true)==='Synthetic details','Ticket data persisted');
    $_POST=wp_slash(array(SparkSprint_Support::NONCE_FIELD=>'invalid','spark_support'=>array_merge($fields,array('status'=>'closed'))));
    SparkSprint_Support::save_ticket_fields($id,get_post($id));
    ss_smoke_support_assert(get_post_meta($id,SparkSprint_Support::FIELDS['status'],true)==='open','Invalid nonce cannot modify ticket');
    $type=get_post_type_object(SparkSprint_Support::POST_TYPE);
    ss_smoke_support_assert(!$type->publicly_queryable && !$type->show_in_rest,'Ticket excluded from public direct query and REST');
    wp_set_current_user($subscriber);
    $_POST=wp_slash(array(SparkSprint_Support::NONCE_FIELD=>wp_create_nonce('spark_support_save_'.$id),'spark_support'=>array_merge($fields,array('status'=>'closed'))));
    ss_smoke_support_assert(!current_user_can('edit_post',$id) && !current_user_can('read_post',$id),'Subscriber cannot read or edit ticket');
    SparkSprint_Support::save_ticket_fields($id,get_post($id));
    ss_smoke_support_assert(get_post_meta($id,SparkSprint_Support::FIELDS['status'],true)==='open','Subscriber cannot modify ticket fields');
    ss_smoke_support_assert(SparkSprint_Support_Conversations::create('Unmapped request','No access','normal')===0,'Unmapped subscriber cannot create private shared ticket');
    wp_set_current_user($original_user);
    if(!class_exists('SparkSprint_Customers')) throw new RuntimeException('Customer module must be active for mapped conversation smoke');
    SparkSprint_Customers::register_post_type();
    if(!get_role('sparksprint_customer')) add_role('sparksprint_customer','SparkSprint Customer',array('read'=>true));
    (new WP_User($subscriber))->set_role('sparksprint_customer');
    $other=wp_insert_user(array('user_login'=>$ref.'-b','user_pass'=>wp_generate_password(),'user_email'=>$ref.'-b@example.test','role'=>'sparksprint_customer'));
    ss_smoke_support_assert(!is_wp_error($other),'Second synthetic mapped customer');
    foreach(array($subscriber,$other) as $uid) {
        $bid=wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Fictional support business '.$uid),true);
        ss_smoke_support_assert(!is_wp_error($bid)&&$bid,'Synthetic business record');
        add_post_meta($bid,SparkSprint_Customers::USER_META,(string)$uid,true);
        add_post_meta($bid,SparkSprint_Customers::STATUS_META,'active',true);
        $businesses[]=(int)$bid;
    }
    wp_set_current_user($subscriber);$_POST=array();
    $thread=SparkSprint_Support_Conversations::create('Fictional private support subject','Initial fictional customer message','high');
    ss_smoke_support_assert($thread>0&&get_post_status($thread)==='private','New native customer request creates private ticket');
    $r=SparkSprint_Support_Conversations::read($thread);
    ss_smoke_support_assert($r&&$r['business']===$businesses[0]&&$r['status']==='new'&&$r['severity']==='high','Ticket exact owner mapping and priority');
    ss_smoke_support_assert(SparkSprint_Support_Conversations::read($id)===null,'Legacy internal ticket never exposed as conversation');
    $_GET['ss_support_ticket']=(string)$thread;
    $html=do_shortcode('[sparksprint_customer_support]');
    ss_smoke_support_assert(strpos($html,'Initial fictional customer message')!==false&&strpos($html,'Add private reply')!==false,'Real mapped shortcode renders own history and reply');
    ss_smoke_support_assert(!SparkSprint_Support_Conversations::support_reply($thread,1,'Wrong actor','open','normal'),'Customer cannot record support role');
    ss_smoke_support_assert(!SparkSprint_Support_Conversations::reply($thread,99,'Stale customer update'),'Stale customer version rejected');
    wp_set_current_user($other);
    ss_smoke_support_assert(SparkSprint_Support_Conversations::read($thread)===null&&!SparkSprint_Support_Conversations::reply($thread,1,'Other customer reply'),'Second customer cannot read or reply to first ticket');
    ss_smoke_support_assert(strpos(do_shortcode('[sparksprint_customer_support]'),'Fictional private support subject')===false,'Requested other ticket discloses no content');
    wp_set_current_user($original_user);
    ss_smoke_support_assert(SparkSprint_Support_Conversations::support_reply($thread,1,'','waiting','high'),'Administrator records status only');
    $r=SparkSprint_Support_Conversations::read($thread);
    $e=SparkSprint_Support_Conversations::response_evidence($r);
    ss_smoke_support_assert($e['first_response']===null&&$e['support_replies']===0,'Status-only update is not a first response');
    ss_smoke_support_assert(!SparkSprint_Support_Conversations::support_reply($thread,1,'Stale support response','open','normal'),'Stale staff version rejected');
    ss_smoke_support_assert(SparkSprint_Support_Conversations::support_reply($thread,2,'Fictional actual support response','waiting','normal'),'Administrator records actual support response');
    $r=SparkSprint_Support_Conversations::read($thread);$e=SparkSprint_Support_Conversations::response_evidence($r);
    ss_smoke_support_assert($e['first_response']!==null&&$e['elapsed_seconds']>=0&&$e['support_replies']===1,'First reply evidence is recorded from actual response timestamp');
    wp_set_current_user($subscriber);
    ss_smoke_support_assert(SparkSprint_Support_Conversations::reply($thread,3,'Fictional follow up'),'Mapped customer can respond to waiting ticket');
    $r=SparkSprint_Support_Conversations::read($thread);
    ss_smoke_support_assert($r['status']==='open'&&count($r['events'])===4&&$r['events'][0]['message']==='Initial fictional customer message','Customer response opens waiting ticket and preserves history');
    wp_set_current_user($original_user);
    ss_smoke_support_assert(SparkSprint_Support_Conversations::support_reply($thread,4,'Fictional closure','closed','normal'),'Admin closes ticket with actual recorded message');
    wp_set_current_user($subscriber);
    ss_smoke_support_assert(!SparkSprint_Support_Conversations::reply($thread,5,'Reply after closure'),'Closed thread cannot accept customer replies');
    wp_set_current_user($original_user);
    $_POST=wp_slash(array(SparkSprint_Support::NONCE_FIELD=>wp_create_nonce('spark_support_save_'.$thread),'spark_support'=>$fields));
    wp_update_post(array('ID'=>$thread,'post_title'=>'Internal admin label'));
    $r=SparkSprint_Support_Conversations::read($thread);
    ss_smoke_support_assert($r['version']===5&&$r['status']==='closed'&&$r['subject']==='Fictional private support subject','Legacy native editor cannot overwrite conversation ledger');
    ob_start();SparkSprint_Support_Conversations::portal('customer');$preview=ob_get_clean();
    ss_smoke_support_assert($preview==='','Administrator customer preview does not impersonate mapped account');
    // Reassignment invalidates old owner and never transfers messages to the new account.
    delete_post_meta($businesses[1],SparkSprint_Customers::USER_META);
    update_post_meta($businesses[0],SparkSprint_Customers::USER_META,(string)$other);
    wp_set_current_user($other);
    ss_smoke_support_assert(SparkSprint_Support_Conversations::read($thread)===null,'Newly assigned owner cannot inherit historical private correspondence');
    wp_set_current_user($subscriber);
    ss_smoke_support_assert(SparkSprint_Support_Conversations::read($thread)===null,'Original owner loses access when mapping changes');
    wp_set_current_user(0);
    ss_smoke_support_assert(SparkSprint_Support_Conversations::read($thread)===null&&do_shortcode('[sparksprint_customer_support]')==='','Guest has no conversation access');
    unset($_GET['ss_support_ticket']);

} finally {
    wp_set_current_user($original_user);
    $_POST=$saved_post;
    if ($thread && !is_wp_error($thread)) wp_delete_post($thread,true);
    foreach($businesses as $bid) wp_delete_post($bid,true);
    if($other&&!is_wp_error($other)) wp_delete_user($other);
    if ($id && !is_wp_error($id)) wp_delete_post($id,true);
    if (!is_wp_error($subscriber)) wp_delete_user($subscriber);
}
