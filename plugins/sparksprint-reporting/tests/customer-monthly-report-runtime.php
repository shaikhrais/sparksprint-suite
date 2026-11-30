<?php
/** Included by Reporting wp-smoke; inert standalone. */
if(!defined('ABSPATH'))return;
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true||wp_get_environment_type()!=='local'
    ||wp_parse_url(home_url('/'),PHP_URL_HOST)!=='localhost.invalid'||!current_user_can('manage_options'))throw new RuntimeException('Disposable local WordPress required.');
(static function(){
    $n=0;$check=static function($ok,$msg)use(&$n){if(!$ok)throw new RuntimeException('Customer report: '.$msg);++$n;};
    // The disposable runner activates plugins after init; register the support dependency before capturing its real records.
    SparkSprint_Support::register_tickets();
    $c='SparkSprint_Customer_Monthly_Reports';$c::register();$type=get_post_type_object($c::TYPE);
    $check($type&&!$type->public&&!$type->show_in_rest&&!$type->show_ui&&shortcode_exists('sparksprint_customer_monthly_reports'),'private CPT and native shortcode');
    $admin=(int)get_current_user_id();$users=array();$businesses=array();$posts=array();
    $oldPost=$_POST;$oldRequest=$_REQUEST;$oldGet=$_GET;$oldMethod=$_SERVER['REQUEST_METHOD']??'GET';
    $redirect=static function($url,$status){throw new RuntimeException('SS_CR_REDIRECT:'.$status.':'.$url);};
    $die=static function(){return static function($message){throw new RuntimeException('SS_CR_DENIED:'.(is_string($message)?$message:'WP error'));};};
    add_filter('wp_redirect',$redirect,PHP_INT_MAX,2);add_filter('wp_die_handler',$die,PHP_INT_MAX);
    $invoke=static function($payload)use($c){
        $_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash(array_merge(array('_wpnonce'=>wp_create_nonce($c::ACTION)),$payload));$_REQUEST=$_POST;
        try{do_action('admin_post_'.$c::ACTION);}catch(RuntimeException $e){
            if(strpos($e->getMessage(),'SS_CR_REDIRECT:')===0||strpos($e->getMessage(),'SS_CR_DENIED:')===0)return $e->getMessage();
            throw $e;
        }
        throw new RuntimeException('Expected report handler outcome.');
    };
    $ok=static function($result)use($check){$check(strpos($result,'SS_CR_REDIRECT:303:')===0,'actual report form saved');};
    $deny=static function($result)use($check){$check(strpos($result,'SS_CR_DENIED:')===0,'invalid action refused');};
    $save=static function($p)use(&$posts,$check){$id=wp_insert_post(wp_slash($p),true);$check(!is_wp_error($id)&&$id>0,'synthetic record saved');$posts[]=(int)$id;return (int)$id;};
    try{
        foreach(array('ALPHA','BETA') as $label){
            $u=wp_insert_user(array('user_login'=>'ss-cr-'.wp_generate_password(12,false),'user_pass'=>wp_generate_password(),'role'=>'sparksprint_customer'));
            $check(!is_wp_error($u)&&$u>0,'synthetic mapped customer account');$users[]=(int)$u;
            $b=$save(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Synthetic report '.$label,
                'meta_input'=>array(SparkSprint_Customers::USER_META=>(string)$u,SparkSprint_Customers::STATUS_META=>'active')));
            $businesses[]=$b;
        }
        $month=gmdate('Y-m');$date=$month.'-15';
        foreach(array(array(0,'review'),array(0,'published'),array(0,'draft'),array(1,'published')) as $i=>$item){
            list($who,$state)=$item;$business=$businesses[$who];
            $d=array('version'=>1,'status'=>$state,'customer_id'=>$business,'planned_date'=>$date,'platform'=>'facebook','body'=>'Synthetic private internal caption '.$i);
            if($state==='published')$d['publication']=array('reference'=>'Synthetic manual evidence reference');
            $save(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','post_parent'=>$business,'post_title'=>'Synthetic content '.$i,
                'post_content'=>wp_json_encode($d),'meta_input'=>array(SparkSprint_Content::MONTH_META=>$month,SparkSprint_Content::DATE_META=>$date,SparkSprint_Content::STATE_META=>$state)));
        }
        foreach($businesses as $i=>$business){
            $pid=$save(array('post_type'=>'ss_delivery_project','post_status'=>'private','post_title'=>'Private internal project '.$i,
                'meta_input'=>array(SparkSprint_Customer_Projects::KEY=>array('user'=>$users[$i],'business'=>$business,
                    'title'=>$i===0?'Own shared project':'Other private project','summary'=>'Never copied internal note','status'=>'active','progress'=>35))));
            // One actually accepted delivery review per business plus one unsubmitted draft.
            $reviewPayload=['title'=>'Fictional private delivery review '.$i,'summary'=>'Synthetic customer-safe delivered scope',
                'criteria'=>'Review exact fictional delivered scope','reference'=>'Synthetic evidence reference','due'=>'',
                'checklist'=>['brief'=>false,'brand'=>false,'access'=>false,'delivery'=>false]];
            $review=SparkSprint_Project_Acceptance::create($pid,$business,'delivery',$reviewPayload);
            $draftReview=SparkSprint_Project_Acceptance::create($pid,$business,'delivery',$reviewPayload);
            $check($review>0&&$draftReview>0,'Synthetic delivery and draft review created');$posts[]=$review;$posts[]=$draftReview;
            $event=SparkSprint_Project_Acceptance::read($review)['events'][0];
            $check(SparkSprint_Project_Acceptance::submit($review,1,$event['fingerprint']),'Actual exact review submitted');
            wp_set_current_user($users[$i]);
            $check(SparkSprint_Project_Acceptance::decide($review,2,$event['fingerprint'],'accepted',true,''),'Actual customer acceptance recorded');
            $tid=SparkSprint_Support_Conversations::create('Synthetic report support '.$i,'Private support message not included in report','normal');
            $check($tid>0,'actual owner-linked support conversation created');$posts[]=$tid;
            wp_set_current_user($admin);
            if($i===0)$check(SparkSprint_Support_Conversations::support_reply($tid,1,'Synthetic support reply not shown in report','resolved','normal'),'actual recorded support response');
        }
        $payload=array('verb'=>'capture','business'=>(string)$businesses[0],'month'=>$month,
            'external'=>array('reach'=>'0','impressions'=>'17'),'source'=>'Synthetic provider evidence reference','external_confirm'=>'1','note'=>'=Synthetic customer note');
        $deny($invoke(array_merge($payload,array('external_confirm'=>'0'))));
        $ok($invoke($payload));
        $reports=get_posts(array('post_type'=>$c::TYPE,'post_status'=>'private','post_parent'=>$businesses[0],'numberposts'=>4));
        $check(count($reports)===1,'one immutable report created');$rid=(int)$reports[0]->ID;$posts[]=$rid;
        $draft=$c::read_report($rid);$check($draft&&$draft['state']==='draft'&&$draft['payload']['revision']===1,'unshared exact report snapshot');
        $rows=array();foreach($draft['payload']['rows'] as $row)$rows[$row[1]]=$row;
        $check($rows['Observed planned artwork records'][2]==='2'&&$rows['Manually recorded published'][2]==='1','own visible content records only; draft and other customer excluded');
        $check($rows['Observed shared project summaries'][2]==='1'&&$rows['Own shared project'][2]==='35'&&!isset($rows['Other private project']),'only explicitly shared own project data');
        $check($rows['Project review revisions submitted'][2]==='1'&&$rows['Delivery milestones accepted'][2]==='1'
            &&$rows['Onboarding milestones accepted'][2]==='0'&&$rows['Project review change requests'][2]==='0',
            'Own exact monthly approval events only; other customer and unsent draft excluded');
        $check(strpos(wp_json_encode($draft),'Fictional private delivery review')===false,'Monthly approval rows expose no review texts or titles');
        $check($rows['Observed conversation requests opened'][2]==='1'&&$rows['Observed conversations with a recorded support reply'][2]==='1'
            &&$rows['Median first recorded response (responded subset)'][2]!=='Not available','owner-linked support and measured timestamp evidence');
        $check($rows['Reach'][2]==='0'&&$rows['Engagements'][2]==='Not available'&&$rows['Reach'][4]==='Administrator-entered source evidence','manual actual zero and unavailable external distinct');
        $encoded=wp_json_encode($draft);
        $check(strpos($encoded,'Private support message')===false&&strpos($encoded,'Private internal project')===false&&strpos($encoded,'Synthetic private internal caption')===false,'private source body/caption/project scope never included');
        wp_set_current_user($users[0]);$check($c::read_report($rid)===null&&strpos($c::customer_shortcode(),'version 1')===false,'owner cannot read unshared draft');
        $deny($invoke(array('verb'=>'share','id'=>(string)$rid,'version'=>'1','digest'=>$draft['digest'],'confirm'=>'1')));
        wp_set_current_user($admin);
        $share=array('verb'=>'share','id'=>(string)$rid,'version'=>'1','digest'=>$draft['digest'],'confirm'=>'1');
        $deny($invoke(array_merge($share,array('digest'=>str_repeat('a',64)))));
        $deny($invoke(array_merge($share,array('confirm'=>'0'))));
        $ok($invoke($share));
        $shared=$c::read_report($rid);
        $check($shared['state']==='shared'&&$shared['payload']===$draft['payload']&&$shared['digest']===$draft['digest'],'confirmed exact immutable payload shared');
        wp_set_current_user($users[0]);
        $check($c::read_report($rid)===$shared&&strpos($c::customer_shortcode(),'version 1')!==false,'mapped customer can list/read exact reviewed version');
        $stream=fopen('php://temp','w+');$check($c::write_csv($stream,$shared),'actual CSV stream');rewind($stream);$csv=stream_get_contents($stream);fclose($stream);
        $check(strpos($csv,$shared['digest'])!==false&&strpos($csv,"'=Synthetic customer note")!==false,'CSV same digest and literal formula-shaped note');
        ob_start();$c::render_document($shared,$rid,true);$html=ob_get_clean();
        $check(strpos($html,$shared['digest'])!==false&&strpos($html,'Print / Save as PDF')!==false&&strpos($html,'@media print')!==false,'actual print-friendly HTML report');
        wp_set_current_user($users[1]);$check($c::read_report($rid)===null&&strpos($c::customer_shortcode(),'version 1')===false,'other customer denied');
        wp_set_current_user(0);$check($c::read_report($rid)===null&&$c::customer_shortcode()==='','guest denied');
        wp_set_current_user($admin);
        $ok($invoke($payload));$reports=get_posts(array('post_type'=>$c::TYPE,'post_status'=>'private','post_parent'=>$businesses[0],'numberposts'=>4));
        $ids=array_map(static function($p){return (int)$p->ID;},$reports);$other=array_values(array_diff($ids,array($rid)));$second=$other[0]??0;$posts[]=$second;
        $check($second>0&&$c::read_report($second)['payload']['revision']===2&&$c::read_report($rid)===$shared,'new capture creates revision without altering prior shared report');
        SparkSprint_Account_Management::install();
        $managers=[];
        foreach([1,2] as $n) {
            $login='ss-report-manager-'.wp_generate_uuid4();
            $uid=wp_insert_user(['user_login'=>$login,'user_pass'=>wp_generate_password(),'role'=>SparkSprint_Account_Management::ROLE]);
            $check(!is_wp_error($uid)&&$uid>0,'synthetic dedicated account manager');$managers[]=(int)$uid;$users[]=(int)$uid;
        }
        $check(SparkSprint_Account_Management::save_assignment($businesses[0],$managers[0])&&
            SparkSprint_Account_Management::save_assignment($businesses[1],$managers[1]),'separate assigned portfolios');
        $empty=['month'=>$month,'versions'=>['draft'=>0,'shared'=>0,'withdrawn'=>0],'latest'=>'none','partial'=>false];
        $expected=$empty;$expected['versions']['draft']=1;$expected['versions']['shared']=1;$expected['latest']='draft';
        $check($c::account_summary($businesses[0],$month)===$expected,'administrative status-only report versions and latest state');
        wp_set_current_user($managers[0]);
        $check($c::account_summary($businesses[0],$month)===$expected&&$c::account_summary($businesses[1],$month)===null&&$c::read_report($rid)===null,
            'manager sees only own fixed status counts and cannot read report payload');
        wp_set_current_user($managers[1]);
        $check($c::account_summary($businesses[1],$month)===$empty&&$c::account_summary($businesses[0],$month)===null,
            'second manager sees own zero counts not other portfolio');
        wp_set_current_user($admin);
        $check(SparkSprint_Account_Management::save_assignment($businesses[0],$managers[1]),'transfer account manager assignment');
        wp_set_current_user($managers[0]);$check($c::account_summary($businesses[0],$month)===null,'former manager loses report status access');
        wp_set_current_user($managers[1]);$check($c::account_summary($businesses[0],$month)===$expected&&$c::read_report($rid)===null,'new manager sees status but not report content');
        wp_set_current_user($admin);add_post_meta($businesses[0],SparkSprint_Account_Management::OWNER,(string)$managers[0]);
        wp_set_current_user($managers[1]);$check($c::account_summary($businesses[0],$month)===null,'ambiguous manager metadata denied');
        wp_set_current_user($admin);delete_post_meta($businesses[0],SparkSprint_Account_Management::OWNER,(string)$managers[0]);
        add_post_meta($businesses[0],SparkSprint_Customers::USER_META,(string)$users[0]);
        wp_set_current_user($managers[1]);$check($c::account_summary($businesses[0],$month)===null,'ambiguous customer-owner mapping denied');
        wp_set_current_user($admin);delete_post_meta($businesses[0],SparkSprint_Customers::USER_META);
        add_post_meta($businesses[0],SparkSprint_Customers::USER_META,(string)$users[0],true);
        wp_set_current_user($users[0]);$check($c::account_summary($businesses[0],$month)===null,'customer cannot access manager-only status surface');
        wp_set_current_user($admin);
        $ok($invoke(array('verb'=>'withdraw','id'=>(string)$rid,'version'=>'2','digest'=>$shared['digest'],'confirm'=>'1')));
        wp_set_current_user($managers[1]);$expected['versions']['shared']=0;$expected['versions']['withdrawn']=1;
        $check($c::account_summary($businesses[0],$month)===$expected,'withdrawal is reflected as status-only without report contents');
        wp_set_current_user($users[0]);$check($c::read_report($rid)===null,'withdrawal immediately denies customer');
    }finally{
        wp_set_current_user($admin);remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_POST=$oldPost;$_REQUEST=$oldRequest;$_GET=$oldGet;$_SERVER['REQUEST_METHOD']=$oldMethod;
        foreach(array_reverse($posts) as $p)if($p>0)wp_delete_post($p,true);
        if(!function_exists('wp_delete_user'))require_once ABSPATH.'wp-admin/includes/user.php';
        foreach($users as $u)wp_delete_user($u);
    }
    echo "Customer monthly report: $n WordPress runtime assertions passed.\n";
})();
