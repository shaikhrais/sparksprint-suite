<?php
/** Real WordPress smoke; synthetic data only on isolated local CI. */
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local' ||
    wp_parse_url(home_url('/'), PHP_URL_HOST) !== 'localhost.invalid' ||
    !defined('WP_HTTP_BLOCK_EXTERNAL') || WP_HTTP_BLOCK_EXTERNAL !== true || !current_user_can('manage_options')) {
    throw new RuntimeException('Run only on isolated local WordPress synthetic CI.');
}
(static function () {
    $assertions=0;
    $check=static function($ok,$message) use (&$assertions) {
        if (!$ok) throw new RuntimeException('FAIL: '.$message);
        ++$assertions;
    };

    SparkSprint_Delivery_Projects::register_types();
    $project_type=get_post_type_object('ss_delivery_project');
    $task_type=get_post_type_object('ss_delivery_task');
    $check($project_type && !$project_type->public && !$project_type->show_in_rest && $task_type && !$task_type->public && !$task_type->show_in_rest,'private project and task types');
    $old_post=$_POST;
    $ids=array();$users=array();$admin=(int)get_current_user_id();
    require_once ABSPATH.'wp-admin/includes/user.php';
    try {
        $_POST=array();
        $project=wp_insert_post(array('post_type'=>'ss_delivery_project','post_title'=>'Synthetic project','post_status'=>'publish'),true);
        $check(!is_wp_error($project) && $project,'create project'); $ids[]=$project;
        $check(get_post_status($project)==='private','project write forced private');
        $_POST=wp_slash(array('ss_delivery_nonce'=>wp_create_nonce('ss_delivery_update_'.$project),'ss_delivery_status'=>'active','ss_delivery_assignee'=>(string)get_current_user_id(),'ss_delivery_due'=>'2027-01-01','ss_delivery_scope'=>'Synthetic delivery'));
        SparkSprint_Delivery_Projects::save($project,get_post($project));
        $check(get_post_meta($project,'_ss_delivery_status',true)==='active' && get_post_meta($project,'_ss_delivery_scope',true)==='Synthetic delivery','project metadata saved');
        $_POST=array();
        $task=wp_insert_post(array('post_type'=>'ss_delivery_task','post_title'=>'Synthetic task','post_status'=>'publish'),true);
        $check(!is_wp_error($task) && $task,'create task'); $ids[]=$task;
        $check(get_post_status($task)==='private','task write forced private');
        $_POST=wp_slash(array('ss_delivery_nonce'=>wp_create_nonce('ss_delivery_update_'.$task),'ss_delivery_status'=>'in_progress','ss_delivery_assignee'=>(string)get_current_user_id(),'ss_delivery_due'=>'2027-01-02','ss_delivery_scope'=>'Synthetic delivery task','ss_delivery_project'=>(string)$project));
        SparkSprint_Delivery_Projects::save($task,get_post($task));
        $check((int)get_post_meta($task,'_ss_delivery_project',true)===$project && get_post_meta($task,'_ss_delivery_status',true)==='in_progress','task linked and assigned');
        $_POST['ss_delivery_project']=(string)$task;
        $_POST['ss_delivery_status']='completed';
        SparkSprint_Delivery_Projects::save($task,get_post($task));
        $check((int)get_post_meta($task,'_ss_delivery_project',true)===$project && get_post_meta($task,'_ss_delivery_status',true)==='in_progress','invalid parent leaves existing assignment unchanged');
        $_POST=array();
        SparkSprint_Project_Acceptance::register();
        SparkSprint_Customers::register_post_type();
        if(!get_role('sparksprint_customer')) add_role('sparksprint_customer','SparkSprint Customer',array('read'=>true));
        $businesses=array();
        for($i=0;$i<2;$i++) {
            $login='ss-project-'.wp_generate_uuid4();
            $uid=wp_insert_user(array('user_login'=>$login,'user_email'=>$login.'@example.invalid','user_pass'=>wp_generate_password(),'role'=>'sparksprint_customer'));
            $check(!is_wp_error($uid)&&$uid,'Create dedicated synthetic customer');$users[]=(int)$uid;
            $bid=wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Fictional project customer '.$i),true);
            $check(!is_wp_error($bid)&&$bid,'Create customer business');$ids[]=(int)$bid;$businesses[]=(int)$bid;
            add_post_meta($bid,SparkSprint_Customers::USER_META,(string)$uid,true);
            add_post_meta($bid,SparkSprint_Customers::STATUS_META,'active',true);
        }
        // Start delivery only from the exact current reconciled canonical order.
        add_role('sparksprint_delivery_staff','Service Delivery Staff',['read'=>true,'sparksprint_delivery_work'=>true]);
        $login='ss-delivery-'.wp_generate_uuid4();
        $delivery_uid=wp_insert_user(['user_login'=>$login,'user_email'=>$login.'@example.invalid','user_pass'=>wp_generate_password(),'role'=>'sparksprint_delivery_staff']);
        $check(!is_wp_error($delivery_uid)&&$delivery_uid,'Create dedicated synthetic delivery staff');$users[]=(int)$delivery_uid;
        $reference='CI-DELIVERY-'.strtoupper(substr(str_replace('-','',wp_generate_uuid4()),0,12));
        $order_data=array_merge(['reference'=>$reference,'kind'=>'order','customer_ref'=>'CUSTOMER-'.$businesses[0],
            'description'=>'Fictional reviewed website scope','status'=>'closed','tax_bps'=>0,'confirmed_at_gmt'=>gmdate('Y-m-d H:i:s'),
            'confirmed_by'=>$admin,'confirmation_reason'=>'reconciled','version'=>1,'saved_by'=>$admin,'saved_at_gmt'=>gmdate('Y-m-d H:i:s')],
            \SparkSprint\Commerce\Ledger::totals(20000,0,20000,'closed'));
        $order=(int)wp_insert_post(wp_slash(['post_type'=>'ss_ledger_version','post_status'=>'private','post_title'=>$reference,
            'meta_input'=>['_ss_ledger_data'=>$order_data,'_ss_ledger_reference'=>$reference]]));
        $check($order>0,'Synthetic confirmed canonical order fixture');$ids[]=$order;
        $bridge='SparkSprint_Project_Order_Handoff';$preview=$bridge::preview($order);
        $check($preview&&$preview['source']['business']===$businesses[0]&&$preview['source']['owner']===$users[0]&&$preview['source']['version']===$order,
            'Verified exact canonical paid order and mapped customer');
        $finger=$preview['source']['fingerprint'];
        $check($bridge::create($order,$order,$finger,(int)$delivery_uid,false)===null,'Explicit internal assignment authorization required');
        $check($bridge::create($order,$order,str_repeat('0',64),(int)$delivery_uid,true)===null,'Stale or mismatched order digest denied');
        $check($bridge::create($order,$order,$finger,$users[1],true)===null,'Customer not eligible as staff assignee');
        wp_set_current_user($users[1]);
        $check($bridge::preview($order)===null&&$bridge::create($order,$order,$finger,(int)$delivery_uid,true)===null,'Other customer cannot create or preview delivery assignment');
        wp_set_current_user($admin);
        $handoff=$bridge::create($order,$order,$finger,(int)$delivery_uid,true);
        $check($handoff&&!$handoff['replay'],'Owner creates one source-linked project and staff task');
        $ids[]=$handoff['project'];$ids[]=$handoff['task'];
        $check(get_post_meta($handoff['project'],SparkSprint_Project_Acceptance::MAP,false)===[['business'=>$businesses[0],'owner'=>$users[0]]]
            &&get_post_meta($handoff['task'],'_ss_delivery_project',false)===[(string)$handoff['project']]
            &&get_post_meta($handoff['task'],'_ss_delivery_assignee',false)===[(string)$delivery_uid]
            &&get_post_meta($handoff['task'],'_ss_delivery_status',false)===['todo'],'Project ownership and starter task assignment persisted');
        $check(strpos((string)get_post_meta($handoff['task'],'_ss_delivery_scope',true),'Fictional reviewed website scope')===false,'Private order scope not copied into staff task');
        $again=$bridge::create($order,$order,$finger,(int)$delivery_uid,true);
        $check($again&&$again['replay']&&$again['project']===$handoff['project']&&$again['task']===$handoff['task'],'Repeated authorized request does not duplicate project or task');
        $new_data=array_merge($order_data,['status'=>'open','version'=>2],\SparkSprint\Commerce\Ledger::totals(20000,0,0,'open'));
        $changed=(int)wp_insert_post(wp_slash(['post_type'=>'ss_ledger_version','post_status'=>'private','post_parent'=>$order,'post_title'=>$reference,
            'meta_input'=>['_ss_ledger_data'=>$new_data,'_ss_ledger_reference'=>$reference]]));
        $check($changed>0,'Synthetic later ledger correction');$ids[]=$changed;
        $check($bridge::preview($order)===null&&$bridge::create($order,$order,$finger,(int)$delivery_uid,true)===null,'Later ledger revision invalidates old handoff preview, does not reassign or duplicate work');
        $check(!get_post_type_object(SparkSprint_Project_Acceptance::TYPE)->publicly_queryable&&!get_post_type_object(SparkSprint_Project_Acceptance::TYPE)->show_in_rest,'Private client review record no public or REST path');
        $payload=array('title'=>'Fictional onboarding brief','summary'=>'Customer-safe service scope','criteria'=>'Verify initial design and delivery checklist',
            'reference'=>'Fictional evidence reference','due'=>'2027-01-31','checklist'=>array('brief'=>true,'brand'=>true,'access'=>false,'delivery'=>true));
        $onboard=SparkSprint_Project_Acceptance::create((int)$project,$businesses[0],'onboarding',$payload);
        $check($onboard>0&&get_post_status($onboard)==='private','Administrator creates customer-safe draft');$ids[]=$onboard;
        $check(SparkSprint_Project_Acceptance::create((int)$project,$businesses[1],'delivery',$payload)===0,'Project cannot be bound to another customer');
        $r=SparkSprint_Project_Acceptance::read($onboard);$first=$r['events'][0];
        $check(!SparkSprint_Project_Acceptance::submit($onboard,1,$first['fingerprint']),'Incomplete onboarding checklist cannot be submitted');
        wp_set_current_user($users[0]);
        $check(SparkSprint_Project_Acceptance::read($onboard)===null,'Internal draft invisible to mapped customer');
        wp_set_current_user($admin);
        $payload['checklist']['access']=true;
        $check(SparkSprint_Project_Acceptance::revise($onboard,1,$payload),'Administrator records complete onboarding draft revision');
        $r=SparkSprint_Project_Acceptance::read($onboard);$draft=$r['events'][1];
        $check($draft['revision']===2&&$draft['fingerprint']!==$first['fingerprint'],'Revision changes exact fingerprint');
        $check(!SparkSprint_Project_Acceptance::submit($onboard,2,$first['fingerprint']),'Stale fingerprint cannot be submitted');
        $check(SparkSprint_Project_Acceptance::submit($onboard,2,$draft['fingerprint']),'Submit exact completed onboarding brief');
        wp_set_current_user($users[1]);
        $check(SparkSprint_Project_Acceptance::read($onboard)===null&&!SparkSprint_Project_Acceptance::decide($onboard,3,$draft['fingerprint'],'accepted',true,''),'Second customer cannot read or accept onboarding');
        wp_set_current_user($users[0]);
        $r=SparkSprint_Project_Acceptance::read($onboard);
        $check($r&&$r['review_open']&&count($r['events'])===1&&$r['events'][0]['fingerprint']===$draft['fingerprint'],'Mapped customer sees only submitted revision');
        $_GET['ss_project_review']=(string)$onboard;ob_start();SparkSprint_Project_Acceptance::portal('customer');$html=ob_get_clean();
        $check(strpos($html,'Fictional onboarding brief')!==false&&strpos($html,'Accept exact revision')!==false&&strpos($html,'Synthetic delivery task')===false,'Actual customer portal renders safe review, not internal project tasks');
        $check(!SparkSprint_Project_Acceptance::decide($onboard,3,$draft['fingerprint'],'accepted',false,''),'Acceptance requires explicit acknowledgement');
        $check(!SparkSprint_Project_Acceptance::decide($onboard,3,$first['fingerprint'],'accepted',true,''),'Stale exact fingerprint rejected');
        $check(!SparkSprint_Project_Acceptance::decide($onboard,3,$draft['fingerprint'],'changes',false,''),'Change request requires feedback');
        $check(SparkSprint_Project_Acceptance::decide($onboard,3,$draft['fingerprint'],'changes',false,'Please clarify target date'),'Mapped customer records changes with feedback');
        wp_set_current_user($admin);
        $payload['summary']='Fictional revised customer scope draft';
        $check(SparkSprint_Project_Acceptance::revise($onboard,4,$payload),'Agency records revised onboarding draft');
        wp_set_current_user($users[0]);
        $r=SparkSprint_Project_Acceptance::read($onboard);
        $check(!$r['review_open']&&count($r['events'])===2&&strpos(wp_json_encode($r),'Fictional revised customer scope draft')===false,'Revised internal draft stays hidden, no review action');
        wp_set_current_user($admin);
        $r=SparkSprint_Project_Acceptance::read($onboard);$new=$r['events'][4];
        $check(SparkSprint_Project_Acceptance::submit($onboard,5,$new['fingerprint']),'Agency submits new exact revision');
        wp_set_current_user($users[0]);
        $check(!SparkSprint_Project_Acceptance::decide($onboard,3,$draft['fingerprint'],'accepted',true,''),'Old version cannot accept new review');
        $check(SparkSprint_Project_Acceptance::decide($onboard,6,$new['fingerprint'],'accepted',true,''),'Mapped customer accepts exact new onboarding revision');
        $r=SparkSprint_Project_Acceptance::read($onboard);
        $check(!$r['review_open']&&end($r['events'])['state']==='accepted','Acceptance becomes final with no repeat action');
        wp_set_current_user($admin);
        $r=SparkSprint_Project_Acceptance::read($onboard);
        $check(count($r['events'])===7&&$r['events'][3]['feedback']==='Please clarify target date'&&!SparkSprint_Project_Acceptance::revise($onboard,7,$payload),'History preserved, accepted revision cannot be rewritten');
        $payload['title']='Fictional actual delivery milestone';
        $delivery=SparkSprint_Project_Acceptance::create((int)$project,$businesses[0],'delivery',$payload);
        $check($delivery>0,'Separate delivery milestone can be documented');$ids[]=$delivery;
        $r=SparkSprint_Project_Acceptance::read($delivery);
        $check(SparkSprint_Project_Acceptance::submit($delivery,1,$r['events'][0]['fingerprint']),'Delivery milestone has separate review without onboarding checklist claims');
        $summary=SparkSprint_Project_Acceptance::monthly_summary($businesses[0],$users[0],gmdate('Y-m'));
        $check($summary===['submitted'=>3,'onboarding_accepted'=>1,'delivery_accepted'=>0,'changes'=>1,'partial'=>false],
            'Monthly approval summary aggregates only actual exact revision events (three submissions, one accepted, one change request)');
        $check(SparkSprint_Project_Acceptance::monthly_summary($businesses[1],$users[1],gmdate('Y-m'))===
            ['submitted'=>0,'onboarding_accepted'=>0,'delivery_accepted'=>0,'changes'=>0,'partial'=>false],
            'Other customer summary does not count first customer events');
        // Status-only oversight must follow the current dedicated account manager, not customer or previous manager identity.
        SparkSprint_Account_Management::install();
        $managers=[];
        foreach([1,2] as $n) {
            $login='ss-project-manager-'.wp_generate_uuid4();
            $uid=wp_insert_user(['user_login'=>$login,'user_email'=>$login.'@example.invalid','user_pass'=>wp_generate_password(),
                'role'=>SparkSprint_Account_Management::ROLE]);
            $check(!is_wp_error($uid)&&$uid,'Create dedicated synthetic account manager');
            $managers[]=(int)$uid;$users[]=(int)$uid;
        }
        $check(SparkSprint_Account_Management::save_assignment($businesses[0],$managers[0])&&
            SparkSprint_Account_Management::save_assignment($businesses[1],$managers[1]),'Assign two different customer portfolios');
        $empty=['projects'=>array_fill_keys(['planned','active','on_hold','completed','cancelled','unknown'],0),
            'reviews'=>array_fill_keys(['draft','review','accepted','changes'],0),'partial'=>false];
        $expected=$empty;$expected['projects']['planned']=1;$expected['projects']['active']=1;
        $expected['reviews']['review']=1;$expected['reviews']['accepted']=1;
        $check(SparkSprint_Project_Acceptance::account_summary($businesses[0])===$expected,'Administrator verified project status count, no IDs or payload');
        wp_set_current_user($managers[0]);
        $check(SparkSprint_Project_Acceptance::account_summary($businesses[0])===$expected&&
            SparkSprint_Project_Acceptance::account_summary($businesses[1])===null&&SparkSprint_Project_Acceptance::read($onboard)===null,
            'First manager sees only assigned status counts, no exact review payload or other business');
        wp_set_current_user($managers[1]);
        $check(SparkSprint_Project_Acceptance::account_summary($businesses[0])===null&&
            SparkSprint_Project_Acceptance::account_summary($businesses[1])===$empty,'Second manager sees own empty valid counts, not first portfolio');
        wp_set_current_user($admin);
        $check(SparkSprint_Account_Management::save_assignment($businesses[0],$managers[1]),'Transfer first customer to second manager');
        wp_set_current_user($managers[0]);
        $check(SparkSprint_Project_Acceptance::account_summary($businesses[0])===null,'Former manager loses status overview immediately');
        wp_set_current_user($managers[1]);
        $check(SparkSprint_Project_Acceptance::account_summary($businesses[0])===$expected&&SparkSprint_Project_Acceptance::read($onboard)===null,
            'New manager receives the same scoped counts without private payload');
        $current=get_user_by('id',$managers[1]);$current->add_role('subscriber');
        wp_set_current_user(0);wp_set_current_user($managers[1]);
        $check(SparkSprint_Project_Acceptance::account_summary($businesses[0])===null,'Mixed role cannot obtain a dedicated manager summary');
        $current->remove_role('subscriber');wp_set_current_user(0);wp_set_current_user($managers[1]);
        wp_set_current_user($admin);add_post_meta($businesses[0],SparkSprint_Account_Management::OWNER,(string)$managers[0]);
        wp_set_current_user($managers[1]);
        $check(SparkSprint_Project_Acceptance::account_summary($businesses[0])===null,'Ambiguous manager assignment denies status summary');
        wp_set_current_user($admin);delete_post_meta($businesses[0],SparkSprint_Account_Management::OWNER,(string)$managers[0]);
        wp_set_current_user($users[0]);
        $check(SparkSprint_Project_Acceptance::account_summary($businesses[0])===null,'Customer role cannot call manager-only summary');
        wp_set_current_user($admin);
        ob_start();SparkSprint_Project_Acceptance::portal('customer');$preview=ob_get_clean();$check($preview==='','Admin customer preview cannot impersonate a client');
        // The new customer may be mapped to the business but may not inherit any historic review.
        unset($_GET['ss_project_review']);
        delete_post_meta($businesses[1],SparkSprint_Customers::USER_META);
        update_post_meta($businesses[0],SparkSprint_Customers::USER_META,(string)$users[1]);
        wp_set_current_user($users[1]);$check(SparkSprint_Project_Acceptance::read($onboard)===null,'Newly assigned owner cannot inherit previous acceptance');
        wp_set_current_user($users[0]);$check(SparkSprint_Project_Acceptance::read($onboard)===null,'Old owner loses access on reassignment');
        wp_set_current_user($managers[1]);
        $check(SparkSprint_Project_Acceptance::account_summary($businesses[0])===$empty,
            'Current manager cannot receive status from historical project mapping after customer-owner reassignment');
        wp_set_current_user(0);$check(SparkSprint_Project_Acceptance::read($delivery)===null,'Guest cannot view any client review');

    } finally {
        wp_set_current_user($admin);
        $_POST=$old_post;
        unset($_GET['ss_project_review']);
        foreach (array_reverse($ids) as $id) wp_delete_post($id,true);
        foreach($users as $uid) wp_delete_user($uid);
    }
    echo "projects: ".$assertions." WordPress assertions passed.\n";
})();
