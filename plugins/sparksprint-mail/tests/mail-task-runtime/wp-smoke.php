<?php
// Included by Mail's disposable runtime smoke, after plugin activation.
if (!defined('ABSPATH') || PHP_SAPI!=='cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI!==true || wp_get_environment_type()!=='local') throw new RuntimeException('Disposable local WordPress required.');
function ss_mail_task_runtime_assert($condition,$label) {if(!$condition)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label."\n";}
$actor=get_current_user_id();$fixture='mail-task-'.wp_generate_password(16,false,false);$staff=0;$other=0;$customer=0;$task=0;
try {
    if (!post_type_exists(SparkSprint_Workflows::TYPE)) SparkSprint_Workflows::register_type();
    // Use the exact business staff capability to ensure Portal class maps fixtures to internal roles.
    if (!get_role('sparksprint_delivery_staff')) add_role('sparksprint_delivery_staff','Synthetic delivery staff',array('read'=>true,'sparksprint_delivery_work'=>true));
    $staff=wp_insert_user(array('user_login'=>$fixture.'-staff','user_pass'=>wp_generate_password(),'role'=>'sparksprint_delivery_staff'));
    $other=wp_insert_user(array('user_login'=>$fixture.'-other','user_pass'=>wp_generate_password(),'role'=>'sparksprint_delivery_staff'));
    if (!get_role('sparksprint_customer')) add_role('sparksprint_customer','Synthetic customer',array('read'=>true));
    $customer=wp_insert_user(array('user_login'=>$fixture.'-customer','user_pass'=>wp_generate_password(),'role'=>'sparksprint_customer'));
    ss_mail_task_runtime_assert(!is_wp_error($staff)&&!is_wp_error($other)&&!is_wp_error($customer),'Synthetic staff and customer users');
    update_user_meta($staff,'mail_task_fixture','1');
    $source=SparkSprint_Mail_Tasks::source('inbox',423,17000001,hash('sha256',$fixture.'@example.test'));
    $task=wp_insert_post(array('post_type'=>SparkSprint_Workflows::TYPE,'post_status'=>'private','post_title'=>'Email follow-up','meta_input'=>array(
        SparkSprint_Mail_Tasks::SOURCE=>$source,SparkSprint_Mail_Tasks::DIGEST=>SparkSprint_Mail_Tasks::fingerprint($source),
        SparkSprint_Workflows::PREFIX.'assignee'=>$staff,SparkSprint_Workflows::PREFIX.'due'=>'2026-12-01',SparkSprint_Workflows::PREFIX.'status'=>'open',
        SparkSprint_Workflows::PREFIX.'kind'=>'internal',SparkSprint_Workflows::PREFIX.'notes'=>'',SparkSprint_Workflows::PREFIX.'reference'=>'mail-fixture')));
    ss_mail_task_runtime_assert($task>0 && SparkSprint_Mail_Tasks::record($task,$actor)['source']['uid']==='423','Administrator sees source metadata');
    ss_mail_task_runtime_assert(SparkSprint_Mail_Tasks::record($task,$staff)['source']===null && SparkSprint_Mail_Tasks::record($task,$other)===null && SparkSprint_Mail_Tasks::record($task,$customer)===null,'Task assignment and source access scopes');
    wp_set_current_user($staff);
    ob_start();SparkSprint_Mail_Tasks::portal('delivery_staff');$html=ob_get_clean();
    ss_mail_task_runtime_assert(strpos($html,'Email follow-up #'.$task)!==false && strpos($html,'UID 423')===false,'Assigned task appears in actual portal without source');
    // Reuse fixture action harness defined by the parent wp-smoke.php. The helper extracts result, so adapt for mail-task-result.
    $saved=array($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']??'GET');
    $run=static function($status,$nonce=null) use ($task) {
        $_POST=wp_slash(array('task'=>(string)$task,'status'=>$status,'_wpnonce'=>$nonce??wp_create_nonce('ss_mail_task_status_'.$task)));
        $_REQUEST=$_POST;$_SERVER['REQUEST_METHOD']='POST';
        $redirect=static function($location){throw new ss_smoke_mail_Redirect($location);};
        $die=static function(){return static function($message){throw new ss_smoke_mail_Denied(is_string($message)?$message:'Denied');};};
        add_filter('wp_redirect',$redirect,PHP_INT_MAX);add_filter('wp_die_handler',$die,PHP_INT_MAX);
        try{do_action('admin_post_ss_mail_task_status');throw new RuntimeException('No status redirect');}
        catch(ss_smoke_mail_Redirect $e){parse_str((string)parse_url($e->getMessage(),PHP_URL_QUERY),$args);return $args['ss_mail_task_result']??'unexpected';}
        catch(ss_smoke_mail_Denied $e){return 'denied';}
        finally{remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);}
    };
    try {
        ss_mail_task_runtime_assert($run('in_progress','bad')==='denied','Invalid nonce on status mutation');
        ss_mail_task_runtime_assert($run('in_progress')==='updated'&&get_post_meta($task,SparkSprint_Workflows::PREFIX.'status',true)==='in_progress','Actual MySQL CAS updates assigned task status');
        wp_set_current_user($other);ss_mail_task_runtime_assert($run('done')==='denied','Other staff cannot change task status');
        wp_set_current_user($staff);ss_mail_task_runtime_assert($run('done')==='updated'&&$run('open')==='denied','Staff completes but cannot reopen task');
        wp_set_current_user($actor);ss_mail_task_runtime_assert($run('open')==='updated','Admin can reopen task');
        update_post_meta($task,SparkSprint_Workflows::PREFIX.'assignee',$other);
        wp_set_current_user($staff);ss_mail_task_runtime_assert($run('done')==='denied','Previous assignee cannot update reassigned task');
    } finally {list($_POST,$_REQUEST,$_SERVER['REQUEST_METHOD'])=$saved;}
} finally {
    wp_set_current_user($actor);
    if (is_int($task)&&$task) wp_delete_post($task,true);
    require_once ABSPATH.'wp-admin/includes/user.php';
    foreach (array($staff,$other,$customer) as $uid) if(is_int($uid)&&$uid) wp_delete_user($uid);
}
