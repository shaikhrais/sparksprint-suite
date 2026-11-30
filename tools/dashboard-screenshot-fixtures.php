<?php
// Screenshot-only synthetic user and dataset. Refuse every non-disposable context.
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||getenv('SS_SCREENSHOT_CONTEXT')!=='disposable')exit(2);
$root=realpath((string)getenv('SS_CI_WP_ROOT'));
if(!$root||$root!==realpath(__DIR__)||!file_exists($root.'/wp-config.php'))exit(3);
$_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require $root.'/wp-load.php';
if(wp_get_environment_type()!=='local'||DB_NAME!=='sparksprint_ci'||WP_HOME!=='http://127.0.0.1:8088')exit(4);
$pass=(string)getenv('SS_SCREENSHOT_PASSWORD');
if(strlen($pass)<20)exit(5);
add_filter('pre_wp_mail',static function(){return true;});
$users=array();
foreach(array('administrator'=>'administrator','manager'=>'sparksprint_sales_manager','account-manager'=>'sparksprint_account_manager','caller'=>'sparksprint_sales_agent','delivery'=>'sparksprint_delivery_staff','customer'=>'sparksprint_customer') as $key=>$role){
 $id=wp_insert_user(array('user_login'=>'ss-demo-'.$key,'user_pass'=>$pass,'user_email'=>'ss-demo-'.$key.'@example.invalid','role'=>$role,'display_name'=>'Demo '.ucfirst($key)));
 if(is_wp_error($id))throw new RuntimeException('Synthetic user creation failed: '.$key);
 $users[$key]=(int)$id;
}
wp_set_current_user($users['administrator']);
update_option('blogname','SparkSprint Demo');
$customer=wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'DEMO – Cedar Studio','meta_input'=>array(SparkSprint_Customers::USER_META=>$users['customer'],SparkSprint_Customers::STATUS_META=>'active',SparkSprint_Customers::SERVICE_META=>'Social Media – demo')));
if(!$customer||is_wp_error($customer))throw new RuntimeException('Customer fixture');
// Each account manager sees only their assigned tenant, never the other private record.
update_post_meta($customer,SparkSprint_Account_Management::OWNER,$users['account-manager']);
$other_customer=wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private',
 'post_title'=>'DEMO – Other tenant hidden','meta_input'=>array(SparkSprint_Account_Management::OWNER=>$users['administrator'],SparkSprint_Customers::STATUS_META=>'active')));
if(!$other_customer||is_wp_error($other_customer))throw new RuntimeException('Isolated account manager fixture');

foreach(array('Draft social posts'=>'todo','Prepare graphics for review'=>'in_progress','Review homepage content'=>'blocked') as $label=>$state){
 $task=wp_insert_post(array('post_type'=>'ss_delivery_task','post_status'=>'private','post_title'=>'DEMO – '.$label,'meta_input'=>array('_ss_delivery_assignee'=>(string)$users['delivery'],'_ss_delivery_status'=>$state,'_ss_delivery_scope'=>'Fictional example for staff training','_ss_delivery_due'=>gmdate('Y-m-d',time()+86400))));
 if(!$task||is_wp_error($task))throw new RuntimeException('Delivery fixture');
}
global $wpdb;
foreach(array('DEMO-LEAD-CLINIC','DEMO-LEAD-RETAIL','DEMO-LEAD-TRADES') as $index=>$ref){
 $insert=$wpdb->insert(SparkSprint_Sales::table(),array('source'=>'manual','lead_reference'=>$ref,'assigned_user'=>$users['caller'],'manager_user'=>$users['manager'],'status'=>'Assigned','permission_state'=>'blocked','qualification'=>'Unreviewed','requirements'=>'Fictional inquiry for training only','next_followup'=>gmdate('Y-m-d',time()+86400*($index+1)),'created_at'=>current_time('mysql',true),'updated_at'=>current_time('mysql',true)));
 if($insert===false)throw new RuntimeException('Sales fixture');
}
echo "Created private synthetic screenshot records, not live customer data.\n";
