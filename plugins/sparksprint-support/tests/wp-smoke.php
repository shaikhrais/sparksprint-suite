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
$id=0;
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
} finally {
    wp_set_current_user($original_user);
    $_POST=$saved_post;
    if ($id && !is_wp_error($id)) wp_delete_post($id,true);
    if (!is_wp_error($subscriber)) wp_delete_user($subscriber);
}
