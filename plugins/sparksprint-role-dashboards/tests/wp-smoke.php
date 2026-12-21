<?php
if (!defined('SPARKSPRINT_SYNTHETIC_CI') || !SPARKSPRINT_SYNTHETIC_CI) throw new RuntimeException('Disposable CI only');
function ssrd_wp_assert($ok,$label) {if (!$ok) throw new RuntimeException($label);echo "PASS: $label\n";}
function ssrd_capture($role) {ob_start(); try {SparkSprint_Role_Dashboards::render($role);return ob_get_contents();} finally {ob_end_clean();}}
$admin=get_current_user_id();$old_get=$_GET;$old_post=$_POST;$old_request=$_REQUEST;$old_method=$_SERVER['REQUEST_METHOD']??'GET';$users=[];$profiles=[];$tickets=[];$delivery_tasks=[];$shared_projects=[];$created_account=0;$billing_posts=[];$billing_keys=[];
try {
    $_GET=['ss_portal'=>'1'];
    ssrd_wp_assert(strpos(ssrd_capture('administrator'),'id="ssrd-overview"')!==false,'Actual admin dashboard rendered');
    ssrd_wp_assert(strpos(ssrd_capture('administrator'),'Create user account')!==false,'HTML5 administrator account creation visible');
    $journey_html=ssrd_capture('administrator');
    ssrd_wp_assert(strpos($journey_html,'Customer journey')!==false,'Owner has compact lead-to-delivery journey');
    ssrd_wp_assert(strpos($journey_html,'id="ssrd-owner-today"')!==false,'Owner sees a source-grounded daily exception summary');
    foreach(ssrd_owner_journey_routes() as [$label,$module,$route]){ssrd_wp_assert(class_exists($module) && strpos($journey_html,esc_url(admin_url($route)))!==false,'Owner journey link: '.$label);}
    ssrd_wp_assert(!class_exists('SparkSprint_Founder_Tracker') || (strpos(ssrd_capture('administrator'),'#ss-founder-tracker')!==false || strpos(ssrd_capture('administrator'),'ss_workspace=founder')!==false),'Owner dashboard links to existing Reporting founder plan');
    $_SERVER['REQUEST_METHOD']='POST';$login='ssrd-create-'.wp_generate_uuid4();
    $_POST=['account_login'=>$login,'account_email'=>$login.'@example.invalid','account_role'=>'sparksprint_customer','account_password'=>wp_generate_password(24),'_wpnonce'=>wp_create_nonce('ssrd_create_user')];$_REQUEST=$_POST;
    $create_redirect=static function($location){if(strpos($location,'ssrd_user_result=created')===false)throw new RuntimeException('Account creation failed');throw new RuntimeException('ssrd-account-created');};
    add_filter('wp_redirect',$create_redirect);
    try {SparkSprint_Dashboard_Users::submit();}catch(RuntimeException $e){if($e->getMessage()!=='ssrd-account-created')throw $e;}finally{remove_filter('wp_redirect',$create_redirect);}
    $created_account=(int)username_exists($login);
    ssrd_wp_assert($created_account && in_array('sparksprint_customer',get_user_by('id',$created_account)->roles,true),'Native account created with selected role');
    $_SERVER['REQUEST_METHOD']='GET';$_POST=[];$_REQUEST=[];
    $_GET['ss_view']='customer';ssrd_wp_assert(ssrd_capture('administrator')==='','Admin customer preview never invokes actual role dashboard');unset($_GET['ss_view']);
    ssrd_wp_assert(ssrd_capture('customer')==='','Cannot request another role');
    foreach (['sparksprint_sales_agent'=>'sales_agent','sparksprint_sales_manager'=>'sales_manager','sparksprint_customer'=>'customer','sparksprint_delivery_staff'=>'delivery_staff','subscriber'=>'other'] as $wp_role=>$role) {
        $id=wp_insert_user(['user_login'=>'ssrd-'.wp_generate_uuid4(),'user_pass'=>wp_generate_password(24),'role'=>$wp_role]);ssrd_wp_assert(!is_wp_error($id),'Created synthetic '.$role);$users[$role]=$id;
        wp_set_current_user($id);ssrd_wp_assert(SparkSprint_Portal::role(wp_get_current_user())===$role,'Actual role '.$role);
        $render=ssrd_capture($role);ssrd_wp_assert(($role==='other'?$render==='':strpos($render,'id="ssrd-overview"')!==false),'Correct dashboard '.$role);
        ssrd_wp_assert(ssrd_capture('administrator')==='','Non-admin cannot request admin dashboard');
        ssrd_wp_assert(!SparkSprint_Dashboard_Users::allowed() && SparkSprint_Dashboard_Users::roles()===[],'Non-admin cannot create user accounts');
    }
    wp_set_current_user($admin);
    SparkSprint_Delivery_Projects::register_types();
    foreach (['delivery_staff','other'] as $role) {
        $task=wp_insert_post(['post_type'=>'ss_delivery_task','post_status'=>'private','post_title'=>'Delivery fixture '.$role,'meta_input'=>['_ss_delivery_assignee'=>(string)$users[$role],'_ss_delivery_status'=>'todo','_ss_delivery_scope'=>'Synthetic task']],true);
        ssrd_wp_assert(!is_wp_error($task),'Synthetic delivery task created');$delivery_tasks[$role]=$task;
    }
    wp_set_current_user($users['delivery_staff']);
    $delivery=ssrd_capture('delivery_staff');
    ssrd_wp_assert(strpos($delivery,'Delivery fixture delivery_staff')!==false && strpos($delivery,'Delivery fixture other')===false,'Delivery scope restricted to assigned work');
    ssrd_wp_assert(!ssrd_delivery_owned($delivery_tasks['other'],$users['delivery_staff']),'Other assignment denied');
    $_SERVER['REQUEST_METHOD']='POST';$_POST=['task_id'=>(string)$delivery_tasks['delivery_staff'],'task_status'=>'in_progress','_wpnonce'=>wp_create_nonce('ssrd_delivery_'.$delivery_tasks['delivery_staff'])];$_REQUEST=$_POST;
    $delivery_redirect=static function($location){ssrd_wp_assert(strpos($location,'ssrd_delivery_result=status-saved')!==false,'Verified status change returns explicit success feedback');throw new RuntimeException('ssrd-delivery-redirect');};add_filter('wp_redirect',$delivery_redirect);
    try {ssrd_delivery_update();} catch(RuntimeException $e){if($e->getMessage()!=='ssrd-delivery-redirect')throw $e;} finally {remove_filter('wp_redirect',$delivery_redirect);}
    ssrd_wp_assert(get_post_meta($delivery_tasks['delivery_staff'],'_ss_delivery_status',true)==='in_progress','Assigned staff task transition persisted');
    ssrd_wp_assert(get_post_meta($delivery_tasks['other'],'_ss_delivery_status',true)==='todo','Other task unchanged');

    wp_set_current_user($admin);
    foreach (['customer','other'] as $role) {
        $p=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Synthetic '.$role,'meta_input'=>[SparkSprint_Customers::USER_META=>$users[$role],SparkSprint_Customers::STATUS_META=>'active',SparkSprint_Customers::SERVICE_META=>'Synthetic service']],true);ssrd_wp_assert(!is_wp_error($p),'Created profile '.$role);$profiles[$role]=$p;
    }
    foreach (['customer','other'] as $role) {
        $project=wp_insert_post(['post_type'=>'ss_delivery_project','post_status'=>'private','post_title'=>'Internal confidential '.$role,'meta_input'=>[SparkSprint_Customer_Projects::KEY=>['user'=>$users[$role],'business'=>$profiles[$role],'title'=>'Shared project '.$role,'summary'=>'Customer safe update']]],true);
        ssrd_wp_assert(!is_wp_error($project),'Shared project fixture');$shared_projects[]=$project;
    }
    \SparkSprint\Commerce\Plugin::register_type();
    foreach (['customer','other'] as $role) {
        $ref='SYNTHETIC-INVOICE-'.strtoupper($role);
        $invoice=wp_insert_post(['post_type'=>'ss_ledger_version','post_status'=>'private','post_title'=>'Restricted invoice','meta_input'=>['_ss_ledger_data'=>['kind'=>'invoice','reference'=>$ref,'customer_ref'=>'SYNTHETIC','status'=>'open','total_cents'=>10000,'paid_cents'=>2000,'balance_cents'=>8000,'version'=>1]]],true);
        ssrd_wp_assert(!is_wp_error($invoice),'Synthetic invoice fixture');$billing_posts[]=$invoice;
        $key=SparkSprint_Customer_Billing::key('invoice',$invoice);$billing_keys[]=$key;
        update_option($key,['kind'=>'invoice','id'=>$invoice,'user'=>$users[$role],'business'=>$profiles[$role],'reference'=>$ref,'customer_ref'=>'SYNTHETIC'],false);
        add_post_meta($profiles['customer'],SparkSprint_Customer_Billing::INDEX,$key); // Deliberately mismatched index: grant still governs scope.
    }
    wp_set_current_user($users['customer']);
    $billing=ssrd_capture('customer');
    ssrd_wp_assert(strpos($billing,'SYNTHETIC-INVOICE-CUSTOMER')!==false && strpos($billing,'SYNTHETIC-INVOICE-OTHER')===false && strpos($billing,'CAD 80.00')!==false,'Customer only sees explicitly granted billing and actual ledger balance');
    wp_set_current_user($users['customer']);
    $shared=ssrd_capture('customer');
    ssrd_wp_assert(strpos($shared,'Shared project customer')!==false && strpos($shared,'Shared project other')===false && strpos($shared,'Internal confidential')===false,'Only explicitly shared customer-safe project visible');
    wp_set_current_user($users['customer']);$c=SparkSprint_Dashboard_Requests::context();ssrd_wp_assert($c && $c['business_id']===$profiles['customer'],'Explicit customer business scope');
    $html=ssrd_capture('customer');ssrd_wp_assert(strpos($html,'Synthetic customer')!==false && strpos($html,'Submit internal request')!==false && strpos($html,'Synthetic other')===false,'Scoped profile and customer form');
    $_SERVER['REQUEST_METHOD']='POST';$_POST=['ssrd_subject'=>'Synthetic request','ssrd_details'=>'Synthetic detail','ssrd_submission'=>wp_generate_uuid4(),'ssrd_nonce'=>wp_create_nonce('ssrd_submit_request')];$_REQUEST=$_POST;
    $redirect='';$redirect_filter=static function($location)use(&$redirect){$redirect=$location;throw new RuntimeException('ssrd-test-redirect');};add_filter('wp_redirect',$redirect_filter);
    try { SparkSprint_Dashboard_Requests::submit(); } catch(RuntimeException $e){if($e->getMessage()!=='ssrd-test-redirect')throw $e;} finally {remove_filter('wp_redirect',$redirect_filter);}
    ssrd_wp_assert(strpos($redirect,'ssrd_request=saved')!==false,'Real customer request persisted');
    $records=SparkSprint_Dashboard_Requests::records($c);foreach($records as $row)$tickets[]=$row->ID;
    ssrd_wp_assert(count($records)===1 && $records[0]->post_title==='Synthetic request','Private owner-bound support record');
    $redirect='';add_filter('wp_redirect',$redirect_filter);try {SparkSprint_Dashboard_Requests::submit();}catch(RuntimeException $e){if($e->getMessage()!=='ssrd-test-redirect')throw $e;}finally{remove_filter('wp_redirect',$redirect_filter);}
    ssrd_wp_assert(strpos($redirect,'ssrd_request=duplicate')!==false && count(SparkSprint_Dashboard_Requests::records($c))===1,'Repeat submission does not duplicate');
    wp_set_current_user($users['other']);ssrd_wp_assert(SparkSprint_Dashboard_Requests::context()===null,'Other role cannot access customer request store');
    wp_set_current_user($users['customer']);delete_post_meta($profiles['customer'],SparkSprint_Customers::USER_META);ssrd_wp_assert(SparkSprint_Dashboard_Requests::context()===null,'Revoked ownership blocks request history');
} finally {
    wp_set_current_user($admin);foreach($billing_keys as $key)delete_option($key);foreach($billing_posts as $id)wp_delete_post($id,true);foreach($shared_projects as $id)wp_delete_post($id,true);foreach($delivery_tasks as $id)wp_delete_post($id,true);foreach($tickets as $id)wp_delete_post($id,true);foreach($profiles as $id)wp_delete_post($id,true);require_once ABSPATH.'wp-admin/includes/user.php';if($created_account)wp_delete_user($created_account);foreach($users as $id)wp_delete_user($id);$_GET=$old_get;$_POST=$old_post;$_REQUEST=$old_request;$_SERVER['REQUEST_METHOD']=$old_method;
}

require __DIR__.'/operations-wp.php';
