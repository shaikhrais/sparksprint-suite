<?php
// Run in disposable WordPress via WP-CLI only; not production.
if (!defined('ABSPATH') || !class_exists('SparkSprint_Sales')) {
    throw new RuntimeException('Activate SparkSprint Sales in disposable WordPress first.');
}
require_once ABSPATH . 'wp-admin/includes/user.php';

function ss_sales_assert($condition, $description) {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $description);
    }
    echo "PASS: $description\n";
}

global $wpdb;
$table = SparkSprint_Sales::table();
$logs = SparkSprint_Sales::logs();
$old_user = get_current_user_id();
$uuid = wp_generate_uuid4();
$reference = 'synthetic-' . $uuid;
$users = array();
$old_get = $_GET;

try {
    foreach (array('sparksprint_sales_manager', 'sparksprint_sales_agent', 'subscriber') as $index => $role) {
        $username = 'ss-' . $index . '-' . substr($uuid, 0, 8);
        $id = wp_insert_user(array('user_login' => $username, 'user_pass' => wp_generate_password(), 'user_email' => $username . '@example.test', 'role' => $role));
        ss_sales_assert(!is_wp_error($id) && $id, 'Create synthetic ' . $role);
        $users[] = (int) $id;
    }
    list($manager, $agent, $subscriber) = $users;
    ss_sales_assert(SparkSprint_Sales::user_can_handle($manager), 'Manager is eligible');
    ss_sales_assert(SparkSprint_Sales::user_can_handle($agent), 'Agent is eligible');
    ss_sales_assert(!SparkSprint_Sales::user_can_handle($subscriber), 'Subscriber is ineligible');
    ss_sales_assert(SparkSprint_Sales::create_assignment('manual', $reference, $subscriber, $manager) === 'invalid', 'Reject ineligible assignee');
    ss_sales_assert(SparkSprint_Sales::create_assignment('manual', $reference, $agent, $manager) === 'created', 'Create manual assignment');
    ss_sales_assert(SparkSprint_Sales::create_assignment('manual', $reference, $agent, $manager) === 'duplicate', 'Reject duplicate reference');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE source = 'manual' AND lead_reference = %s", $reference));
    ss_sales_assert($row && $row->permission_state === 'blocked', 'Default permission blocked');
    ss_sales_assert(!SparkSprint_Sales::call_permission($row), 'Cannot accept outbound activity without permission');
    ss_sales_assert(SparkSprint_Sales::can_view($row, $agent, false), 'Assigned agent can see assignment');
    ss_sales_assert(!SparkSprint_Sales::can_view($row, $subscriber, false), 'Unassigned user cannot see assignment');
    ss_sales_assert(SparkSprint_Sales::can_view($row, $manager, true), 'Manager can see assignment under management scope');
    wp_set_current_user($agent);
    ss_sales_assert(current_user_can(SparkSprint_Sales::WORK_CAP) && !current_user_can(SparkSprint_Sales::MANAGE_CAP), 'Agent has scoped role');
    wp_set_current_user($manager);
    ss_sales_assert(current_user_can(SparkSprint_Sales::MANAGE_CAP), 'Manager has assignment-management capability');
    $row->permission_state = 'approved';
    $row->permission_evidence = 'Disposable synthetic review';
    $row->permission_reviewed_at = current_time('mysql', true);
    ss_sales_assert(SparkSprint_Sales::call_permission($row), 'Reviewed manual assignment passes internal gate');
    $row->permission_state = 'opted_out';
    ss_sales_assert(!SparkSprint_Sales::call_permission($row), 'Opt-out blocks');
    $row->permission_state = 'approved';
    $row->source = 'leads';
    $row->lead_reference = '999999999999999999';
    ss_sales_assert(!SparkSprint_Sales::call_permission($row), 'Unavailable linked lead blocks');
    ss_sales_assert(SparkSprint_Sales::valid_date('2026-02-30') === false, 'Impossible follow-up date rejected');
    ss_sales_assert(SparkSprint_Sales::valid_date('2026-12-01') === '2026-12-01', 'Valid date accepted');
    // Exercise actual role-scoped update service and rendered workspace, not just validators.
    $reference_two = $reference . '-manager';
    ss_sales_assert(SparkSprint_Sales::schema_ready(), 'Reporting and work entry schema ready');
    ss_sales_assert(SparkSprint_Sales::create_assignment('manual', $reference_two, $manager, $manager) === 'created', 'Create additional manager-only assignment');
    $other = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE source = 'manual' AND lead_reference = %s", $reference_two));
    ss_sales_assert($other && (int)$other->assigned_user === $manager, 'Separate assignment belongs to manager');
    $next = wp_date('Y-m-d');
    $appointment = wp_date('Y-m-d\TH:i', time() + 86400);
    $input = array('assignment_id'=>(string)$row->id, 'status'=>'Follow-up','next_followup'=>$next,
        'qualification'=>'Qualified','requirements'=>'Synthetic SEO work','appointment_status'=>'Scheduled','appointment_at'=>$appointment,
        'assigned_user'=>(string)$manager,'permission_state'=>'approved','permission_evidence'=>'Agent cannot approve');
    wp_set_current_user($agent);
    ss_sales_assert(SparkSprint_Sales::save_work(array_merge($input,array('appointment_at'=>'2026-02-30T12:00'))) === 'invalid', 'Impossible appointment rejected server-side');
    ss_sales_assert(SparkSprint_Sales::save_work(array_merge($input,array('appointment_at'=>''))) === 'invalid', 'Scheduled appointment requires a time');
    ss_sales_assert(SparkSprint_Sales::save_work(array_merge($input,array('assignment_id'=>(string)$other->id))) === 'forbidden', 'Agent cannot modify another assignment');
    ss_sales_assert(SparkSprint_Sales::save_work($input) === 'saved', 'Agent records qualification, requirements, follow-up and manual appointment');
    $fresh = SparkSprint_Sales::get_assignment($row->id);
    ss_sales_assert($fresh->qualification==='Qualified' && $fresh->requirements==='Synthetic SEO work' && $fresh->next_followup===$next, 'Qualification and follow-up persist');
    ss_sales_assert($fresh->appointment_status==='Scheduled' && $fresh->appointment_at===SparkSprint_Sales::appointment_utc($appointment), 'Appointment persisted in UTC');
    ss_sales_assert($fresh->permission_state==='blocked' && (int)$fresh->assigned_user===$agent, 'Agent cannot elevate permission or reassign');
    ss_sales_assert(1===SparkSprint_Sales::summary()['qualified'] && 1===SparkSprint_Sales::summary()['appointments'], 'Agent sees own actual qualified and scheduled counts');
    $_GET = array('ss_sales_qualification'=>'Qualified','ss_sales_assignee'=>(string)$manager);
    ob_start();
    SparkSprint_Sales::screen();
    $html = ob_get_clean();
    ss_sales_assert(strpos($html,$reference)!==false && strpos($html,$reference_two)===false, 'Agent frontend form contains own reference only');
    ss_sales_assert(strpos($html,'name="appointment_at"')!==false && strpos($html,'name="requirements"')!==false && strpos($html,'name="permission_state"')===false, 'Agent frontend provides working fields but not permission controls');
    wp_set_current_user($manager);
    ss_sales_assert(SparkSprint_Sales::summary()['total']>=2, 'Manager summary includes all assignment records');
    ss_sales_assert(SparkSprint_Sales::save_work(array_merge($input,array('optout'=>'1'))) === 'saved', 'Manager records opt-out');
    ss_sales_assert(SparkSprint_Sales::save_work($input) === 'saved' && SparkSprint_Sales::get_assignment($row->id)->permission_state==='opted_out', 'Later manager save cannot reopen opt-out');
    $_GET = array('ss_sales_reference'=>$reference_two);
    ob_start();
    SparkSprint_Sales::screen();
    $html=ob_get_clean();
    ss_sales_assert(strpos($html,$reference_two)!==false && strpos($html,'name="permission_state"')!==false && strpos($html,'Create blocked assignment')!==false, 'Manager frontend has scoped filter, reassignment and permission controls');
    wp_set_current_user($subscriber);
    ss_sales_assert(SparkSprint_Sales::summary()===null && SparkSprint_Sales::save_work($input)==='forbidden', 'Subscriber cannot read summary or update work');

} finally {
    $_GET = $old_get;
    wp_set_current_user($old_user);
    foreach (array($reference,$reference.'-manager') as $ref) {
        $id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE source = 'manual' AND lead_reference = %s", $ref));
        if ($id) {
            $wpdb->delete($logs, array('assignment_id' => $id));
            $wpdb->delete($table, array('id' => $id));
        }
    }
    foreach ($users as $id) {
        wp_delete_user($id);
    }
}

if(defined('SPARKSPRINT_SYNTHETIC_CI')&&SPARKSPRINT_SYNTHETIC_CI) {
/** Full linked private revenue journey, fictional CI records only. */
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||!SPARKSPRINT_SYNTHETIC_CI||wp_get_environment_type()!=='local')
    throw new RuntimeException('Disposable CI only.');
(function(){
    $assert=static function($pass,$label){if(!$pass)throw new RuntimeException('FAIL: '.$label);echo "PASS: $label\n";};
    $admin=get_current_user_id();
    $assert(current_user_can('manage_options'),'Pipeline owner available');
    global $wpdb;
    $posts=[];$audit_posts=[];$users=[];$lead=0;$assignment=0;
    $suffix=substr(str_replace('-','',wp_generate_uuid4()),0,12);
    $email='pipeline-'.$suffix.'@example.invalid';
    $invoke=static function($action,array $fields,$nonce=null){
        $prior=[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']??'GET'];$result=null;
        $redirect=static function($location)use(&$result){$result=['redirect',$location];throw new UnexpectedValueException('pipeline-terminal');};
        $die=static function()use(&$result){return static function()use(&$result){$result=['die',''];throw new UnexpectedValueException('pipeline-terminal');};};
        add_filter('wp_redirect',$redirect,PHP_INT_MAX);add_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash($fields+['_wpnonce'=>wp_create_nonce($nonce??$action)]);$_REQUEST=$_POST;
        try{do_action('admin_post_'.$action);}catch(UnexpectedValueException $e){if($e->getMessage()!=='pipeline-terminal')throw $e;}
        finally{remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']]=$prior;}
        return $result;
    };
    $returned=static function($result,$key){
        if(($result[0]??null)!=='redirect')return null;
        parse_str((string)parse_url($result[1],PHP_URL_QUERY),$q);return $q[$key]??null;
    };
    SparkSprint_Customers::register_post_type();
    SparkSprint_Sales_Audit_Report::register_type();
    \SparkSprint\Proposals\Plugin::register_type();
    \SparkSprint\Contracts\Plugin::register();
    \SparkSprint\Commerce\Plugin::register_type();
    try{
        $assert(SparkSprint_Leads::create(['business'=>'Fictional pipeline customer','email'=>$email,'website'=>'https://example.com/','service'=>'Website audit','reply_consent'=>'1'],true)==='created','Free audit inquiry saved in existing Leads module');
        $lead=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.SparkSprint_Leads::table().' WHERE email_key = %s',hash('sha256',$email)));
        $assert($lead>0&&SparkSprint_Sales::create_assignment('leads',(string)$lead,$admin,$admin)==='created','Private lead assigned in Sales');
        $assignment=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM ".SparkSprint_Sales::table()." WHERE source = 'leads' AND lead_reference = %s",(string)$lead));
        $p=SparkSprint_Sales_Lifecycle::progress($assignment);
        $assert($p&&$p['lead']&&$p['audit_requested']&&!$p['ready']&&!$p['payment_recorded'],'An inquiry is not a completed audit or payment');
        $assert(SparkSprint_Sales::save_work(['assignment_id'=>(string)$assignment,'status'=>'In progress','next_followup'=>'','qualification'=>'Qualified',
            'requirements'=>'Fictional website project','appointment_status'=>'Completed','appointment_at'=>wp_date('Y-m-d\\TH:i',time()-86400),
            'assigned_user'=>(string)$admin,'permission_state'=>'blocked','permission_evidence'=>''])==='saved','Manual completed consultation recorded');
        $fixture=['assignment_id'=>(string)$assignment,'revision'=>'0','audit_reference'=>'SYNTHETIC-AUDIT','confirm_audit'=>'1'];
        $assert($returned($invoke('ss_sales_lifecycle',$fixture),'ss_sales_result')==='pipeline_saved','Owner saves completed audit evidence via real controller');
        $p=SparkSprint_Sales_Lifecycle::progress($assignment);
        $assert($p['audit_complete']&&$p['consultation_complete']&&!$p['ready'],'Consultation/audit evidence present, sales not yet ready');
        $type=get_post_type_object(SparkSprint_Sales_Audit_Report::TYPE);
        $assert($type&&!$type->public&&!$type->show_in_rest&&$type->cap->read_post==='manage_options','Lead audit report post type is private and owner-only');
        $assert(SparkSprint_Sales_Audit_Report::website('https://example.com/')&&!SparkSprint_Sales_Audit_Report::website('https://example.com/?private=placeholder'),'Clean lead website syntax accepted without network; query-bearing URL excluded');
        $assert(!SparkSprint_Sales_Audit_Report::website('http://localhost/')&&!SparkSprint_Sales_Audit_Report::website('http://127.0.0.1/'),'Local website references excluded from report');
        ob_start();SparkSprint_Sales_Audit_Report::render(SparkSprint_Sales::get_assignment($assignment));$audit_form=ob_get_clean();
        $assert(strpos($audit_form,'Manual observation status')!==false&&preg_match('/name="source_digest" value="([a-f0-9]{64})"/',$audit_form,$matches),'Actual owner report form binds displayed lead and website source');
        $audit_input=['assignment_id'=>(string)$assignment,'source_digest'=>$matches[1],'confirm_observations'=>'1'];
        $get_latest_audit=static function()use($assignment){
            $ids=get_posts(['post_type'=>SparkSprint_Sales_Audit_Report::TYPE,'post_status'=>'private','numberposts'=>1,'fields'=>'ids',
                'orderby'=>'ID','order'=>'DESC','meta_key'=>SparkSprint_Sales_Audit_Report::ASSIGNMENT_META,'meta_value'=>(string)$assignment]);
            return (int)($ids[0]??0);
        };
        $audit_nonce='ss_sales_audit_save_'.$assignment;
        $assert($returned($invoke('ss_sales_audit_save',$audit_input,$audit_nonce),'ss_sales_result')==='audit_saved','Actual controller stores partial manual report');
        $partial=$get_latest_audit();$audit_posts[]=$partial;
        $partial_html=SparkSprint_Sales_Audit_Report::html($partial,$assignment);
        $assert($partial>0&&is_string($partial_html)&&strpos($partial_html,'Not measured')!==false&&strpos($partial_html,'Partial observations')!==false,'Printable partial report explicitly marks unknown metrics and findings');
        $assert(!SparkSprint_Sales_Audit_Report::eligible($partial,$assignment),'Partial report cannot qualify as completed audit evidence');
        $bind=['assignment_id'=>(string)$assignment,'report_id'=>(string)$partial,'revision'=>'1','confirm_bind'=>'1'];
        $assert($returned($invoke('ss_sales_audit_bind',$bind,'ss_sales_audit_bind_'.$assignment.'_'.$partial),'ss_sales_result')==='invalid','Owner cannot bind incomplete report as completed milestone');
        foreach(SparkSprint_Sales_Audit_Report::sections() as $key=>$label){
            $audit_input[$key.'_state']=$key==='seo'?'observed_issue':'observed_ok';
            $audit_input[$key.'_notes']='Fictional manually entered spot-check observation for '.$label.'. No actual website tested.';
        }
        $audit_input['lcp_ms']='2400';
        $assert(SparkSprint_Sales_Audit_Report::observation_data(array_replace($audit_input,['lcp_ms'=>'0']))===null,'Invalid supplied speed metric rejected without fabricating a measurement');
        $assert($returned($invoke('ss_sales_audit_save',$audit_input,$audit_nonce),'ss_sales_result')==='audit_saved','Actual owner controller stores complete manual report');
        $report=$get_latest_audit();$audit_posts[]=$report;
        $document=SparkSprint_Sales_Audit_Report::record($report,$assignment)['document'];
        $assert($report!==$partial&&$document['lead_id']===$lead&&$document['website']==='https://example.com/'&&$document['lcp_ms']===2400&&$document['ttfb_ms']===null&&$document['recorded_by']===$admin,'Exact lead, website, actual UTC owner evidence and supplied vs absent metrics retained');
        $html=SparkSprint_Sales_Audit_Report::html($report,$assignment);
        $assert(strpos($html,'<!doctype html>')!==false&&strpos($html,'2400 ms')!==false&&strpos($html,'Not measured')!==false&&strpos($html,'No actual website tested')!==false,'HTML5 report retains exact fictional notes and measurement, no invented score');
        $bind['report_id']=(string)$report;
        $assert($returned($invoke('ss_sales_audit_bind',$bind,'ss_sales_audit_bind_'.$assignment.'_'.$report),'ss_sales_result')==='audit_bound','Owner explicitly binds complete source report to lifecycle');
        $p=SparkSprint_Sales_Lifecycle::progress($assignment);
        $assert($p['audit_complete']&&$p['links']['audit_report']===$report,'Lifecycle uses linked private audit report instead of manual reference');
        $lead_edit=['lead_id'=>(string)$lead,'status'=>'Qualified','followup'=>'','notes'=>'Fictional correction','website'=>'https://example.org/'];
        $assert($returned($invoke('sparksprint_lead_update',$lead_edit,'sparksprint_lead_update'),'ss_result')==='saved','Owner website correction uses actual Leads controller');
        $assert(!SparkSprint_Sales_Audit_Report::eligible($report,$assignment)&&!SparkSprint_Sales_Lifecycle::progress($assignment)['audit_complete'],'Ordinary lead website update makes historical report ineligible');
        $lead_edit['website']='https://example.com/';
        $assert($returned($invoke('sparksprint_lead_update',$lead_edit,'sparksprint_lead_update'),'ss_result')==='saved','Owner restores exact lead-source website');
        $fresh_lead=SparkSprint_Sales::linked_lead('leads',(string)$lead);
        $assert((int)$fresh_lead->reply_consent===1&&(int)$fresh_lead->marketing_consent===0&&(int)$fresh_lead->opted_out===0,'Website correction leaves consent evidence unchanged');
        $assert(SparkSprint_Sales_Lifecycle::progress($assignment)['audit_complete'],'Original exact lead-source evidence remains valid');
        $fixture['audit_reference']=SparkSprint_Sales_Audit_Report::PREFIX.$report;
        $fixture['revision']='2';
        // Create and map fictional customers. No real email or external notifications.
        foreach([0,1] as $n){
            $uid=wp_insert_user(['user_login'=>'pipeline-'.$suffix.'-'.$n,'user_pass'=>wp_generate_password(),
                'user_email'=>$n===0?$email:'other-'.$email,'role'=>'sparksprint_customer']);
            $assert(!is_wp_error($uid)&&$uid,'Create mapped fictional customer');$users[]=(int)$uid;
            $pid=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Fictional business '.$n],true);
            $assert(!is_wp_error($pid)&&$pid,'Create private customer business');$posts[]=(int)$pid;
            add_post_meta($pid,SparkSprint_Customers::USER_META,(string)$uid,true);
            add_post_meta($pid,SparkSprint_Customers::STATUS_META,'active',true);
        }
        [$business,$other]=$posts;
        // Use real quotation save and explicit portal sharing/review.
        $quote=(int)$returned($invoke('ss_proposal_save',['ss_title'=>'Fictional website '.$suffix,'ss_business'=>'Fictional customer','ss_scope'=>'Synthetic website scope',
            'ss_subtotal'=>'100.00','ss_tax'=>'13.00','ss_status'=>'approved','ss_base'=>'0']),'base');
        $assert($quote>0,'Actual approved CAD 113.00 proposal created');$posts[]=$quote;
        $assert($invoke('ss_quote_share',['quote'=>(string)$quote,'business'=>(string)$business,'days'=>'14','confirm'=>'1','operation'=>'share'],'ss_quote_share_'.$quote)[0]==='redirect','Owner shares approved proposal version');
        wp_set_current_user($users[0]);
        $assert($invoke('ss_quote_decide',['quote'=>(string)$quote,'decision'=>'reviewed','comment'=>'Fictional nonbinding review','confirm'=>'1'],'ss_quote_decide_'.$quote)[0]==='redirect','Customer records non-binding proposal review');
        wp_set_current_user($admin);
        $assert(\SparkSprint\Proposals\CustomerReview::sales_review($quote,$business)['state']==='reviewed','Owner reads exact review milestone');
        // Actual private agreement and two separate signing actions, synthetic text only.
        $title='Fictional pipeline agreement '.$suffix;
        $assert($invoke('ss_contract_action',['operation'=>'create','contract'=>'0','business'=>(string)$business,
            'template'=>'website-agreement','title'=>$title,'body'=>'Fictional example website scope for CAD 113.00 total. No real obligation.'],'ss_contract_0')[0]==='redirect','Actual private text agreement drafted');
        $ids=get_posts(['post_type'=>'ss_contract_record','post_status'=>'private','numberposts'=>1,'fields'=>'ids','orderby'=>'ID','order'=>'DESC']);
        $contract=(int)($ids[0]??0);$assert($contract>0,'Agreement persisted');$posts[]=$contract;
        $r=get_post_meta($contract,'_ss_contract_record',true);$assert($r['document']['title']===$title,'Exact synthetic agreement selected');
        $f=['contract'=>(string)$contract,'digest'=>$r['digest']];
        $nonce='ss_contract_'.$contract;
        $assert($invoke('ss_contract_action',$f+['operation'=>'issue','days'=>'14','confirm'=>'1'],$nonce)[0]==='redirect','Exact agreement issued to mapped customer');
        wp_set_current_user($users[0]);
        $sign=['name'=>'Fictional Customer','confirm'=>'1','authority'=>'1','econsent'=>'1'];
        $assert($invoke('ss_contract_action',$f+$sign+['operation'=>'sign'],$nonce)[0]==='redirect','Fictional mapped client signs own agreement');
        wp_set_current_user($admin);
        $sign['name']='Fictional Owner';
        $assert($invoke('ss_contract_action',$f+$sign+['operation'=>'counter'],$nonce)[0]==='redirect','Fictional owner separately countersigns');
        $assert(\SparkSprint\Contracts\Plugin::sales_agreement($contract,$business)['state']==='executed','Exact dual-signed milestone');
        // Actual Commerce ledger reconciliation (no payment network).
        $ledger=['ss_reference'=>'PIPELINE-'.$suffix,'ss_kind'=>'order','ss_customer_ref'=>'CUSTOMER-'.$business,
            'ss_description'=>'Fictional exact website order','ss_subtotal'=>'100.00','ss_tax'=>'13.00','ss_paid'=>'0.00',
            'ss_status'=>'open','ss_base'=>'0'];
        $order=(int)$returned($invoke('ss_ledger_save',$ledger),'base');$assert($order>0,'Actual open order ledger record');$posts[]=$order;
        $assert(\SparkSprint\Commerce\Plugin::delivery_order($order)===null,'Unpaid order cannot be handed off');
        $ledger['ss_paid']='113.00';$ledger['ss_status']='closed';$ledger['ss_base']=(string)$order;
        $ledger['ss_confirm_payment']='1';$ledger['ss_confirmation_reason']='reconciled';
        $latest=(int)$returned($invoke('ss_ledger_save',$ledger),'base');$assert($latest>0,'Synthetic confirmed ledger payment creates new version');$posts[]=$latest;
        $payment=\SparkSprint\Commerce\Plugin::delivery_order($order);
        $assert($payment&&$payment['version_id']===$latest&&$payment['business_id']===$business&&$payment['paid_cents']===11300,'Owner authoritative latest reconciled order read');
        $assert(\SparkSprint\Commerce\Plugin::delivery_order($latest)===null,'Version ID is not an order root');
        $fixture+=['business'=>(string)$business,'proposal'=>(string)$quote,'contract'=>(string)$contract,'order'=>(string)$order,
            'confirm_business'=>'1','confirm_order_terms'=>'1'];
        $fixture['revision']='2';
        $assert($returned($invoke('ss_sales_lifecycle',$fixture),'ss_sales_result')==='pipeline_saved','Owner links all exact evidence through existing Sales controller');
        $p=SparkSprint_Sales_Lifecycle::progress($assignment);
        $assert($p['ready']&&$p['payment_recorded']&&$p['payment_cents']===11300,'All six lifecycle milestones and exact paid scope ready for delivery review');
        ob_start();SparkSprint_Sales::screen();$html=ob_get_clean();
        $assert(strpos($html,'All recorded milestones ready')!==false&&strpos($html,'Review delivery handoff')!==false,'Owner Sales page displays completion and delivery bridge');
        // Continue the exact same sales record into the Projects and Customers modules.
        SparkSprint_Delivery_Projects::register_types();
        $preview=SparkSprint_Project_Order_Handoff::preview($order);
        $assert($preview&&$preview['source']['business']===$business&&$preview['source']['version']===$latest,'Same reconciled sales order appears in delivery preview');
        $handoff=SparkSprint_Project_Order_Handoff::create($order,$latest,$preview['source']['fingerprint'],$admin,true);
        $assert($handoff&&!$handoff['replay'],'Exact paid order creates one project and owner starter task');
        $posts[]=$handoff['project'];$posts[]=$handoff['task'];
        $assert((int)get_post_meta($handoff['task'],'_ss_delivery_project',true)===$handoff['project']&&(int)get_post_meta($handoff['task'],'_ss_delivery_assignee',true)===$admin,'Initial task links to exact project and founder');
        $repeat=SparkSprint_Project_Order_Handoff::create($order,$latest,$preview['source']['fingerprint'],$admin,true);
        $assert($repeat&&$repeat['replay']&&$repeat['project']===$handoff['project']&&$repeat['task']===$handoff['task'],'Replaying same order does not duplicate delivery work');
        $assert(SparkSprint_Account_Management::save_assignment($business,$admin),'Founder owns the same customer relationship');
        $assert((int)get_post_meta($business,SparkSprint_Account_Management::OWNER,true)===$admin,'Exact customer assigned to founder account manager');
        // An ordinary subsequent reconciled revision requires owner re-review, not a silently stale handoff.
        $ledger['ss_base']=(string)$latest;
        $ledger['ss_paid']='0.00';$ledger['ss_status']='void';$ledger['ss_confirmation_reason']='refund';
        $void=(int)$returned($invoke('ss_ledger_save',$ledger),'base');$assert($void>0,'Synthetic void/correction version saved');$posts[]=$void;
        $assert(!SparkSprint_Sales_Lifecycle::progress($assignment)['ready']&&\SparkSprint\Commerce\Plugin::delivery_order($order)===null,'Current ledger void removes paid readiness');
        wp_set_current_user($users[0]);
        $assert(SparkSprint_Sales_Lifecycle::progress($assignment)===null&&\SparkSprint\Commerce\Plugin::delivery_order($order)===null,'Customer has no owner sales/ledger access');
        $assert(SparkSprint_Sales_Audit_Report::html($report,$assignment)===null&&SparkSprint_Sales_Audit_Report::record($report,$assignment)===null,'Customer cannot read the owner-only report');
    } finally {
        wp_set_current_user($admin);
        foreach(array_reverse($posts) as $id)wp_delete_post($id,true);
        foreach($audit_posts as $id)if($id)wp_delete_post($id,true);
        foreach($users as $uid)wp_delete_user($uid);
        if($assignment){$wpdb->delete(SparkSprint_Sales::logs(),['assignment_id'=>$assignment]);$wpdb->delete(SparkSprint_Sales::table(),['id'=>$assignment]);}
        if($lead)$wpdb->delete(SparkSprint_Leads::table(),['id'=>$lead]);
    }
})();
}
