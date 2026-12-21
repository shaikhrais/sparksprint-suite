<?php
/** Disposable WordPress integration checks; include from this module's wp-smoke.php. */
if(!defined('SPARKSPRINT_SYNTHETIC_CI')||!SPARKSPRINT_SYNTHETIC_CI){
    if(PHP_SAPI==='cli'&&!defined('ABSPATH')){echo "Operations WP integration: runs inside disposable WordPress smoke.\n";return;}
    throw new RuntimeException('Disposable CI only');
}
(static function(){
    $admin=get_current_user_id();$old_post=$_POST;$old_get=$_GET;$old_request=$_REQUEST;$old_method=$_SERVER['REQUEST_METHOD']??'GET';
    $users=[];$posts=[];$rate=0;
    $assert=static function($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";};
    $insert=static function($p)use(&$posts,$assert){$id=wp_insert_post($p,true);$assert(!is_wp_error($id)&&$id>0,'Operations fixture persisted');$posts[]=$id;return $id;};
    $redirect=static function($handler){
        $location='';$filter=static function($v)use(&$location){$location=$v;throw new RuntimeException('operations-redirect');};
        add_filter('wp_redirect',$filter);
        try{$handler();}catch(RuntimeException $e){if($e->getMessage()!=='operations-redirect')throw $e;}finally{remove_filter('wp_redirect',$filter);}
        return $location;
    };
    try{
        foreach(['staff'=>'sparksprint_delivery_staff','customer'=>'sparksprint_customer','other'=>'sparksprint_customer'] as $label=>$role){
            $id=wp_insert_user(['user_login'=>'ssrd-ops-'.wp_generate_uuid4(),'user_pass'=>wp_generate_password(24),'role'=>$role]);$assert(!is_wp_error($id),'Operations user '.$label);$users[$label]=(int)$id;
        }
        $_GET=['ss_portal'=>'1'];$_SERVER['REQUEST_METHOD']='POST';
        $task=$insert(['post_type'=>'ss_delivery_task','post_status'=>'private','post_title'=>'Work log practice','meta_input'=>['_ss_delivery_assignee'=>(string)$users['staff'],'_ss_delivery_status'=>'in_progress']]);
        wp_set_current_user($users['staff']);
        $_POST=['task_id'=>(string)$task,'minutes'=>'40','notes'=>'Completed homepage copy','submission'=>wp_generate_uuid4(),'_wpnonce'=>wp_create_nonce('ssrd_delivery_log_'.$task)];$_REQUEST=$_POST;
        $assert(strpos($redirect('ssrd_delivery_log_submit'),'ssrd_delivery_result=saved')!==false,'Actual delivery work-log POST persisted');
        $logs=ssrd_delivery_log_records($task,$users['staff']);
        $assert(count($logs)===1&&$logs[0]['minutes']===40&&$logs[0]['notes']==='Completed homepage copy','Attributed log and duration persisted in WordPress');
        $assert(strpos($redirect('ssrd_delivery_log_submit'),'ssrd_delivery_result=duplicate')!==false&&count(ssrd_delivery_log_records($task))===1,'Repeat work log does not duplicate');
        $output=sparksprint_dashboard_delivery();
        $assert(strpos($output,'My recorded time: 40 min')!==false&&strpos($output,'Completed homepage copy')!==false,'Real assigned staff dashboard reflects saved time');
        wp_set_current_user($admin);
        $today=current_time('Y-m-d');$past=current_datetime()->modify('-2 days')->format('Y-m-d');
        $future=current_datetime()->modify('+2 days')->format('Y-m-d');
        foreach([
            ['Old task due',$past,'todo',$users['staff']],
            ['Task due today',$today,'in_progress',$users['staff']],
            ['Blocked task future',$future,'blocked',$users['staff']],
            ['Review task future',$future,'review',$users['staff']],
            ['Completed yesterday',$past,'completed',$users['staff']],
            ['Foreign overdue task',$past,'todo',$users['other']]
        ] as $row)$insert(['post_type'=>'ss_delivery_task','post_status'=>'private','post_title'=>$row[0],
            'meta_input'=>['_ss_delivery_assignee'=>(string)$row[3],'_ss_delivery_status'=>$row[2],'_ss_delivery_due'=>$row[1]]]);
        wp_set_current_user($users['staff']);
        $output=sparksprint_dashboard_delivery();
        $assert(strpos($output,'id="ssrd-delivery-today"')!==false&&strpos($output,'href="#ssrd-delivery-queue"')!==false,'Daily delivery focus links the actual task queue');
        $assert(strpos($output,'<strong>1</strong><span>Overdue</span>')!==false&&strpos($output,'<strong>1</strong><span>Due today</span>')!==false&&
            strpos($output,'<strong>1</strong><span>Blocked</span>')!==false&&strpos($output,'<strong>1</strong><span>Awaiting review</span>')!==false,
            'Actual daily counters exclude closed and unrelated tasks');
        $assert(strpos($output,'Foreign overdue task')===false&&strpos($output,'Old task due')<strpos($output,'Task due today')&&
            strpos($output,'Task due today')<strpos($output,'Blocked task future')&&strpos($output,'Blocked task future')<strpos($output,'Review task future')&&
            strpos($output,'Review task future')<strpos($output,'Completed yesterday'),'Scoped priority order renders before archived work');
        wp_set_current_user($admin);
        $profile=$insert(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Operations customer','meta_input'=>[SparkSprint_Customers::USER_META=>$users['customer'],SparkSprint_Customers::STATUS_META=>'active',SparkSprint_Customers::SERVICE_META=>'Website']]);
        $project=$insert(['post_type'=>'ss_delivery_project','post_status'=>'private','post_title'=>'Internal project not shared']);
        $_POST=['ssrd_project_nonce'=>wp_create_nonce('ssrd_project_share_'.$project),'ssrd_business'=>(string)$profile,'ssrd_title'=>'Website project','ssrd_summary'=>'First review','ssrd_project_status'=>'review','ssrd_project_progress'=>'60'];$_REQUEST=$_POST;
        SparkSprint_Customer_Projects::save($project,get_post($project));
        wp_set_current_user($users['customer']);$rate=$users['customer'];
        $c=SparkSprint_Dashboard_Requests::context();$assert($c&&$c['business_id']===$profile,'Operations customer account resolves');
        $_POST=['ssrd_subject'=>'Change homepage title','ssrd_details'=>'Please update title','ssrd_category'=>'revision','ssrd_submission'=>wp_generate_uuid4(),'ssrd_nonce'=>wp_create_nonce('ssrd_submit_request')];$_REQUEST=$_POST;
        $assert(strpos($redirect([SparkSprint_Dashboard_Requests::class,'submit']),'ssrd_request=saved')!==false,'Actual classified customer request persisted');
        $requests=SparkSprint_Dashboard_Requests::records($c);
        foreach($requests as $r)$posts[]=$r->ID;
        $assert(count($requests)===1&&SparkSprint_Dashboard_Requests::category($requests[0]->ID)==='Revision request','Category persisted on owner-bound support record');
        $_POST=['ssrd_request_status'=>'new','ssrd_request_search'=>'revision','ssrd_filter_nonce'=>wp_create_nonce('ssrd_filter_requests')];$_REQUEST=$_POST;
        ob_start();try{SparkSprint_Dashboard_Requests::render();$output=ob_get_contents();}finally{ob_end_clean();}
        $assert(strpos($output,'Change homepage title')!==false&&strpos($output,'Revision request')!==false,'Customer filters render actual classified request');
        ob_start();try{SparkSprint_Customer_Projects::render();$output=ob_get_contents();}finally{ob_end_clean();}
        $assert(strpos($output,'60%')!==false&&strpos($output,'Awaiting review')!==false&&strpos($output,'Internal project not shared')===false,'Customer-approved status and progress only');
        wp_set_current_user($users['other']);
        $assert(SparkSprint_Dashboard_Requests::context()===null,'No request entry for unmapped account');
        ob_start();try{SparkSprint_Customer_Projects::render();$output=ob_get_contents();}finally{ob_end_clean();}
        $assert($output==='','Customer project progress cannot leak to unmapped account');
    }finally{
        wp_set_current_user($admin);
        foreach(array_reverse(array_unique($posts)) as $id)wp_delete_post($id,true);
        if($rate)delete_transient('ssrd_customer_rate_'.$rate);
        require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $id)wp_delete_user($id);
        $_POST=$old_post;$_GET=$old_get;$_REQUEST=$old_request;$_SERVER['REQUEST_METHOD']=$old_method;
    }
})();
