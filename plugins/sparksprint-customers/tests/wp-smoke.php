<?php
/** Integration smoke test: run only in the isolated SparkSprint CI WordPress. */
if (PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || !SPARKSPRINT_SYNTHETIC_CI ||
    !defined('ABSPATH') || wp_get_environment_type() !== 'local') {
    throw new RuntimeException('Refusing non-disposable WordPress execution.');
}
(function () {
    $assert = static function ($condition, $description) {
        if (!$condition) { throw new RuntimeException('FAIL: ' . $description); }
        echo "PASS: $description\n";
    };
    $admin = get_current_user_id();
    $assert(current_user_can('manage_options'), 'Synthetic administrator available');
    $suffix = substr(str_replace('-', '', wp_generate_uuid4()), 0, 12);
    $posts = [];
    $users = [];
    require_once ABSPATH . 'wp-admin/includes/user.php';
    $make_user = static function () use (&$users, $suffix, $assert) {
        $login = 'ss-' . $suffix . '-' . count($users);
        $id = wp_insert_user(['user_login'=>$login,'user_pass'=>wp_generate_password(),'user_email'=>$login.'@example.invalid','role'=>'subscriber']);
        $assert(!is_wp_error($id) && $id, 'Create synthetic subscriber');
        $users[]=(int)$id;
        return (int)$id;
    };


    SparkSprint_Customers::register_post_type();
    $type=get_post_type_object(SparkSprint_Customers::POST_TYPE);
    $assert($type && !$type->public && !$type->show_in_rest && $type->cap->edit_posts==='manage_options','Customer businesses have no public routes or non-admin edit capability');
    $original_post=$_POST;
    $titleA='Synthetic-Business-A-'.$suffix;$titleB='Synthetic-Business-B-'.$suffix;
    $create=static function($title)use(&$posts,$assert){
        $id=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>$title],true);
        $assert(!is_wp_error($id) && $id,'Create synthetic private business');
        $posts[]=(int)$id;return (int)$id;
    };
    $assign=static function($id,$owner,$status='active',$nonce=true) {
        $_POST=wp_slash(['ss_customer_nonce'=>$nonce?wp_create_nonce('ss_customer_save_'.$id):'invalid',
            'ss_customer_user_id'=>(string)$owner,'ss_customer_status'=>$status,'ss_customer_service'=>'Synthetic website support']);
        do_action('save_post_'.SparkSprint_Customers::POST_TYPE,$id,get_post($id));
    };
    try {
        $a=$make_user();$b=$make_user();
        $pa=$create($titleA);$pb=$create($titleB);
        $assign($pa,$a);$assign($pb,$b);
        $assert((int)get_post_meta($pa,SparkSprint_Customers::USER_META,true)===$a &&
            (int)get_post_meta($pb,SparkSprint_Customers::USER_META,true)===$b,'Admin save hooks persist business ownership');
        wp_set_current_user(0);
        $html=do_shortcode('[sparksprint_customer]');
        $assert(strpos($html,$titleA)===false && strpos($html,$titleB)===false,'Anonymous shortcode reveals no business');
        $assert(SparkSprint_Customers::current_business_id()===0,'Anonymous resolves no business ID');
        wp_set_current_user($a);
        $html=do_shortcode('[sparksprint_customer user_id="'.$b.'" id="'.$pb.'"]');
        $assert(strpos($html,$titleA)!==false && strpos($html,$titleB)===false,'Customer A sees own private business despite injected shortcode attributes');
        $assert(SparkSprint_Customers::current_business_id()===$pa,'Customer A resolves own canonical business ID');
        $assign($pa,$b);
        $assert((int)get_post_meta($pa,SparkSprint_Customers::USER_META,true)===$a,'Customer cannot reassign ownership through save hook');
        wp_set_current_user($b);
        $html=do_shortcode('[sparksprint_customer]');
        $assert(strpos($html,$titleB)!==false && strpos($html,$titleA)===false,'Customer B sees only own business');
        $assert(SparkSprint_Customers::current_business_id()===$pb,'Customer B resolves own canonical business ID');
        wp_set_current_user($admin);
        $assign($pa,$b,'active',false);
        $assert((int)get_post_meta($pa,SparkSprint_Customers::USER_META,true)===$a,'Invalid nonce preserves owner');
        $assign($pa,$b);
        remove_filter('redirect_post_location',['SparkSprint_Customers','invalid_redirect']);
        $assert((int)get_post_meta($pa,SparkSprint_Customers::USER_META,true)===$a,'Conflicting owner rejected');
        SparkSprint_Account_Management::install();
        $m1=$make_user();$m2=$make_user();
        (new WP_User($m1))->set_role(SparkSprint_Account_Management::ROLE);
        (new WP_User($m2))->set_role(SparkSprint_Account_Management::ROLE);
        $assert(SparkSprint_Account_Management::save_assignment($pa,$admin),'Owner can serve as first account manager');
        $assert(SparkSprint_Account_Management::save_assignment($pa,$m1) && SparkSprint_Account_Management::save_assignment($pb,$m2),'Assign existing customer businesses to two managers');
        $portfolio=SparkSprint_Account_Management::portfolio();
        $assert($portfolio['managers'][$m1]['count']===1 && $portfolio['managers'][$m2]['count']===1,'Owner sees independent portfolio workloads');
        $assignments=get_post_meta($pa,SparkSprint_Account_Management::ASSIGNMENT_HISTORY,false);
        $assert(count($assignments)===2 && $assignments[0]['to']===$admin && $assignments[1]['from']===$admin && $assignments[1]['to']===$m1,'Owner-first assignment and manager handoff are preserved');
        $assert(SparkSprint_Account_Management::save_assignment($pa,$m1) && count(get_post_meta($pa,SparkSprint_Account_Management::ASSIGNMENT_HISTORY,false))===2,'Repeated assignment does not duplicate history');
        $original_get=$_GET;
        $_GET=['ss_account_owner'=>(string)$m1,'ss_account_search'=>$suffix];
        ob_start();SparkSprint_Account_Management::render();$filtered_html=ob_get_clean();
        $assert(strpos($filtered_html,$titleA)!==false && strpos($filtered_html,$titleB)===false,'Owner filters accounts by assigned manager and business search');
        $_GET=['ss_account_owner'=>'invalid','ss_account_search'=>$suffix];
        ob_start();SparkSprint_Account_Management::render();$filtered_html=ob_get_clean();
        $assert(strpos($filtered_html,$titleA)===false && strpos($filtered_html,$titleB)===false,'Invalid owner filter fails closed');
        wp_set_current_user($m1);
        $_GET=['ss_account_owner'=>(string)$m2,'ss_account_search'=>$suffix];
        ob_start();SparkSprint_Account_Management::render();$manager_html=ob_get_clean();
        $assert(strpos($manager_html,$titleA)!==false && strpos($manager_html,$titleB)===false,'Manager filter cannot widen assigned customer scope');
        $_GET=$original_get;
        ob_start();SparkSprint_Account_Management::render();$manager_html=ob_get_clean();
        $assert(strpos($manager_html,$titleA)!==false,'Manager one workspace displays assigned business');
        $assert(SparkSprint_Account_Management::save_followup($pa,'2027-01-03','healthy','Synthetic weekly check-in'),'Manager records next contact and outcome');
        $mine=SparkSprint_Account_Management::portfolio();
        $assert($mine['totals']['count']===1 && array_keys($mine['managers'])===[$m1],'Account manager portfolio summary excludes other tenants');
        $assert(!SparkSprint_Account_Management::save_assignment($pb,$m1) && !SparkSprint_Account_Management::save_followup($pb,'2027-01-03','healthy','Unauthorized update'),'Manager cannot transfer or follow up unrelated businesses');
        $assert(!SparkSprint_Account_Management::save_followup($pa,'2027-02-30','healthy','Invalid date') && !SparkSprint_Account_Management::save_followup($pa,'2027-01-03','healthy',str_repeat('a',501)),'Invalid date and overlong follow-up notes refused');
        wp_set_current_user($m2);
        ob_start();SparkSprint_Account_Management::render();$manager_html=ob_get_clean();
        $assert(strpos($manager_html,$titleB)!==false,'Manager two workspace displays assigned business');
        wp_set_current_user($admin);
        $assert(SparkSprint_Account_Management::save_assignment($pa,$m2),'Owner can reassign customer to manager two');
        wp_set_current_user($m2);
        $assert(SparkSprint_Account_Management::owns($pa) && SparkSprint_Account_Management::owns($pb),'Manager two now owns both assigned customers');
        wp_set_current_user($admin);
        $relationship=get_post_meta($pa,SparkSprint_Account_Management::RELATION,true);
        $assert($relationship['next']==='2027-01-03' && count($relationship['history'])===1,'Follow-up history persists across handoff');
        wp_set_current_user($m1);
        $assert(!SparkSprint_Account_Management::owns($pa) && SparkSprint_Account_Management::portfolio()['totals']['count']===0,'Former manager loses record access and portfolio count immediately after handoff');
        wp_set_current_user($b);
        $assert(SparkSprint_Account_Management::portfolio()===null,'Customer cannot view internal account manager summary');
        wp_set_current_user($admin);
        // Simulate ten account managers using the same role, and a portfolio larger than one page.
        $managers=[$m1,$m2];
        for($i=0;$i<8;$i++) {
            $manager=$make_user();(new WP_User($manager))->set_role(SparkSprint_Account_Management::ROLE);
            $managers[]=$manager;
        }
        $portfolio_businesses=[];
        for($i=0;$i<26;$i++){
            $business=$create('Synthetic-Portfolio-'.$suffix.'-'.$i);
            $assert(SparkSprint_Account_Management::save_assignment($business,$managers[2]),'Assign synthetic portfolio customer');
            $portfolio_businesses[]=$business;
        }
        $assert(SparkSprint_Account_Management::save_followup($portfolio_businesses[25],'2099-01-01','at_risk','Synthetic escalation') &&
            SparkSprint_Account_Management::save_followup($portfolio_businesses[24],'2000-01-01','healthy','Synthetic overdue') &&
            SparkSprint_Account_Management::save_followup($portfolio_businesses[23],'2001-01-01','healthy','Synthetic overdue later'),'Seed priority queue records outside first created records');
        update_post_meta($portfolio_businesses[0],SparkSprint_Customers::STATUS_META,'onboarding');
        for($i=3;$i<10;$i++){
            $business=$create('Synthetic-Portfolio-'.$suffix.'-manager-'.$i);
            $assert(SparkSprint_Account_Management::save_assignment($business,$managers[$i]),'Assign synthetic customer to additional manager');
        }
        $portfolio=SparkSprint_Account_Management::portfolio();
        $assert($portfolio['managers'][$managers[2]]['count']===26 && !$portfolio['limited'],'Owner portfolio counts all 26 records across pagination');
        for($i=3;$i<10;$i++)$assert($portfolio['managers'][$managers[$i]]['count']===1,'Owner workload separately identifies additional manager');
        wp_set_current_user($managers[2]);
        $mine=SparkSprint_Account_Management::portfolio();
        $assert($mine['totals']['count']===26 && count($mine['managers'])===1,'Scaled assigned portfolio does not include other managers');
        $assert(SparkSprint_Account_Management::queue_ids('priority',$mine)===[$portfolio_businesses[25],$portfolio_businesses[24],$portfolio_businesses[23]],
            'Priority queue includes every assigned page, risk first then oldest due');
        $assert(SparkSprint_Account_Management::queue_ids('onboarding',$mine)===[$portfolio_businesses[0]],'Onboarding queue is derived from actual business status');
        $assert(count(SparkSprint_Account_Management::queue_ids('unscheduled',$mine))===23,'Unscheduled queue excludes recorded follow-up dates');
        $_GET=['ss_account_queue'=>'priority','ss_account_owner'=>(string)$m2,'ss_account_search'=>$suffix];
        ob_start();SparkSprint_Account_Management::render();$queue_html=ob_get_clean();
        $assert(strpos($queue_html,'Open priority customer queue')!==false && strpos($queue_html,'<h3>Synthetic-Portfolio-'.$suffix.'-25</h3>')!==false &&
            strpos($queue_html,'<h3>Synthetic-Portfolio-'.$suffix.'-0</h3>')===false && strpos($queue_html,$titleA)===false && strpos($queue_html,$titleB)===false,
            'Priority queue renders only scoped matching records despite foreign owner filter');
        $_GET=['ss_account_queue'=>'unknown'];
        ob_start();SparkSprint_Account_Management::render();$queue_html=ob_get_clean();
        $assert(strpos($queue_html,'Unknown work queue')!==false && strpos($queue_html,'<h3>Synthetic-Portfolio-'.$suffix.'-25</h3>')===false,'Invalid queue filter fails closed');
        $_GET=$original_get;
        wp_set_current_user($admin);
        $assert(SparkSprint_Account_Management::save_assignment($pa,0) && SparkSprint_Account_Management::save_assignment($pb,0),'Owner clears test assignments');
        // Dedicated brand editing is separate from ordinary subscriber profile access.
        if(!get_role('sparksprint_customer')) add_role('sparksprint_customer','SparkSprint Customer',array('read'=>true));
        (new WP_User($a))->set_role('sparksprint_customer');
        (new WP_User($b))->set_role('sparksprint_customer');
        // A count-only projection must not make native project/report content available to managers.
        $assert(SparkSprint_Account_Management::save_assignment($pa,$m1) && SparkSprint_Account_Management::save_assignment($pb,$m2),'Assign mapped dedicated customers for delivery status checks');
        $has_projects=is_callable(['SparkSprint_Project_Acceptance','account_summary']);
        $has_reports=is_callable(['SparkSprint_Customer_Monthly_Reports','account_summary']);
        $has_renewals=is_callable(['\\SparkSprint\\Subscriptions\\Renewal','account_summary']);
        if($has_projects){
            $project=wp_insert_post(['post_type'=>'ss_delivery_project','post_status'=>'private','post_title'=>'SyntheticPrivateProject-'.$suffix,
                'meta_input'=>['_ss_delivery_status'=>'active']],true);
            $assert(!is_wp_error($project)&&$project,'Create synthetic private project status source');$posts[]=(int)$project;
            $review=SparkSprint_Project_Acceptance::create((int)$project,$pa,'delivery',[
                'title'=>'SyntheticPrivateReview-'.$suffix,'summary'=>'Synthetic private review content','criteria'=>'Synthetic criteria','reference'=>'Synthetic evidence',
                'due'=>'','checklist'=>array_fill_keys(array_keys(SparkSprint_Project_Acceptance::checklist()),false)
            ]);
            $assert($review>0,'Bind private project review to exact customer');$posts[]=(int)$review;
        }
        if($has_reports){
            $payload=['business'=>$pa,'owner'=>$a,'customer'=>$titleA,'month'=>gmdate('Y-m'),'revision'=>1,
                'captured_utc'=>current_time('mysql',true),'rows'=>[['Section','Metric','SyntheticPrivateReport-'.$suffix,'unit','basis','scope','evidence']]];
            $r=['version'=>1,'state'=>'draft','payload'=>$payload,'digest'=>SparkSprint_Customer_Monthly_Reports::digest($payload),'review'=>null,'withdrawal'=>null];
            $report=wp_insert_post(wp_slash(['post_type'=>SparkSprint_Customer_Monthly_Reports::TYPE,'post_status'=>'private','post_parent'=>$pa,
                'post_title'=>'SyntheticPrivateReport-'.$suffix,'post_content'=>wp_json_encode($r),
                'meta_input'=>[SparkSprint_Customer_Monthly_Reports::OWNER=>(string)$a,SparkSprint_Customer_Monthly_Reports::MONTH=>$payload['month'],
                    SparkSprint_Customer_Monthly_Reports::STATE=>'draft']]),true);
            $assert(!is_wp_error($report)&&$report,'Create synthetic private report status source');$posts[]=(int)$report;
        }
        wp_set_current_user($m1);
        $delivery=SparkSprint_Account_Management::delivery_status($pa);
        $assert(is_array($delivery) && SparkSprint_Account_Management::delivery_status($pb)===null,'Manager delivery summaries scoped to exact assigned business');
        if($has_projects){
            $assert($delivery['projects']['projects']['active']===1 && $delivery['projects']['reviews']['draft']===1,'Manager receives project/review counts without private payload');
            $assert(SparkSprint_Project_Acceptance::read($review)===null,'Manager cannot read private review ledger');
        }else $assert($delivery['projects']===null,'Project module absence is unavailable, not zero');
        if($has_reports){
            $assert($delivery['reports']['versions']['draft']===1 && $delivery['reports']['latest']==='draft','Manager receives current report version status without private payload');
            $assert(SparkSprint_Customer_Monthly_Reports::read_report((int)$report)===null,'Manager cannot read private report document');
        }else $assert($delivery['reports']===null,'Report module absence is unavailable, not zero');
        if($has_renewals)$assert($delivery['renewals']!==null&&array_sum($delivery['renewals']['services'])===0,'Valid customer without subscriptions displays zero service records');
        else $assert($delivery['renewals']===null,'Subscriptions module absence is unavailable, not zero');
        ob_start();SparkSprint_Account_Management::render_delivery_status($pa);$delivery_html=ob_get_clean();
        $assert(strpos($delivery_html,'Delivery and approvals')!==false && strpos($delivery_html,'Monthly service report')!==false &&
            strpos($delivery_html,'SyntheticPrivateProject-')===false && strpos($delivery_html,'SyntheticPrivateReview-')===false &&
            strpos($delivery_html,'SyntheticPrivateReport-')===false && strpos($delivery_html,'Synthetic private review content')===false,
            'Account-manager status presentation never includes project/report titles or private content');
        wp_set_current_user($admin);
        $assert(SparkSprint_Account_Management::save_assignment($pa,$m2),'Transfer assigned business with delivery status to second manager');
        wp_set_current_user($m1);
        $assert(SparkSprint_Account_Management::delivery_status($pa)===null,'Former manager loses delivery status immediately');
        wp_set_current_user($m2);
        $assert(SparkSprint_Account_Management::delivery_status($pa)===$delivery,'Same status projection available to new manager after transfer');
        wp_set_current_user($a);
        $assert(SparkSprint_Account_Management::delivery_status($pa)===null,'Dedicated customer cannot access internal account-manager projection');
        wp_set_current_user($admin);
        $assert(SparkSprint_Account_Management::save_assignment($pa,0) && SparkSprint_Account_Management::save_assignment($pb,0),'Clear temporary delivery status assignments');
        $brand=array('primary'=>'#a12345','secondary'=>'#ffffff','accent'=>'#112233','font'=>'Fictional sans','tone'=>'Fictional friendly','creative'=>'Fictional customer creative direction','logo'=>null);
        wp_set_current_user($a);
        $assert(SparkSprint_Customers::brand_state($pa)==='missing','Mapped customer sees missing brand state');
        $assert(SparkSprint_Customers::brand_state($pb)==='unavailable','Mapped customer cannot read other brand state');
        $assert(SparkSprint_Customer_Brand::save_revision($pa,0,$brand),'Save own private exact brand revision');
        $assert(SparkSprint_Customers::brand_state($pa)==='pending' && SparkSprint_Customers::approved_brand_fingerprint($pa)==='','Customer save never authorizes publication');
        $assert(!SparkSprint_Customer_Brand::save_revision($pa,0,$brand),'Stale preference save refused');
        $assert(!SparkSprint_Customer_Brand::approve_revision($pa,1,str_repeat('a',64)),'Customer cannot approve brand revision as administrator');
        wp_set_current_user($admin);
        $ledger=get_post_meta($pa,SparkSprint_Customer_Brand::META,true);$fp=$ledger[0]['fingerprint'];
        $assert(SparkSprint_Customer_Brand::approve_revision($pa,1,$fp),'Admin approves exact latest brand revision');
        $assert(SparkSprint_Customers::approved_brand_fingerprint($pa)===$fp,'Approved brand fingerprint available to authorized integration');
        wp_set_current_user($a);
        $brand['tone']='New fictional tone';
        $assert(SparkSprint_Customer_Brand::save_revision($pa,1,$brand),'Updated brand creates new immutable revision');
        $assert(SparkSprint_Customers::brand_state($pa)==='pending' && SparkSprint_Customers::approved_brand_fingerprint($pa)==='','New brand invalidates previous approval');
        wp_set_current_user($b);
        $assert(SparkSprint_Customers::approved_brand_fingerprint($pa)==='' && strpos(do_shortcode('[sparksprint_customer_brand]'),'New fictional tone')===false,'Second customer cannot read brand fingerprint or private preferences');
        wp_set_current_user($admin);
        $ledger2=get_post_meta($pa,SparkSprint_Customer_Brand::META,true);
        $assert($ledger2[0]['fingerprint']===$fp && $ledger2[0]['approval']['fingerprint']===$fp && count($ledger2)===2,'Prior brand revision and approval are preserved');
        $assert(!SparkSprint_Customer_Brand::approve_revision($pa,1,$fp),'Stale administrator approval refused');
        $brief=['goals'=>'Fictional increase inquiry quality','audience'=>'Ontario small businesses','services'=>'Fictional site design','content'=>'No unverified claims','accessibility'=>'Keyboard and contrast testing','dependencies'=>'Approved copy'];
        wp_set_current_user($a);
        $assert(SparkSprint_Customer_Onboarding::save_revision($pa,0,$brief),'Mapped own onboarding submission persisted');
        $assert(!SparkSprint_Customer_Onboarding::save_revision($pa,0,$brief),'Stale onboarding submission rejected');
        $assert(!SparkSprint_Customer_Onboarding::save_revision($pb,0,$brief),'Unrelated business onboarding submission rejected');
        $ob=SparkSprint_Customer_Onboarding::ledger($pa);$ofp=$ob[0]['fingerprint'];
        $assert(!SparkSprint_Customer_Onboarding::review($pa,1,$ofp,'approved',''),'Customer cannot approve onboarding');
        wp_set_current_user($b);
        $assert(SparkSprint_Customer_Onboarding::ledger($pa)===false,'Second customer cannot read prior onboarding submission');
        wp_set_current_user($admin);
        $assert(!SparkSprint_Customer_Onboarding::review($pa,1,str_repeat('b',64),'approved',''),'Wrong fingerprint rejected');
        $assert(SparkSprint_Customer_Onboarding::review($pa,1,$ofp,'revision_requested','Clarify deliverables'),'Administrator requests revision on exact submitted brief');
        wp_set_current_user($a);$brief['services']='Fictional website and accessibility review';
        $assert(SparkSprint_Customer_Onboarding::save_revision($pa,1,$brief),'Customer submits new immutable revision');
        $ob=SparkSprint_Customer_Onboarding::ledger($pa);
        $assert($ob[0]['review']['decision']==='revision_requested'&&$ob[1]['review']===null,'Prior decision and new pending revision are distinct');
        wp_set_current_user($admin);
        $assert(!SparkSprint_Customer_Onboarding::review($pa,1,$ofp,'approved',''),'Stale administrator approval unavailable');
        $assert(SparkSprint_Customer_Onboarding::review($pa,2,$ob[1]['fingerprint'],'approved','Reviewed scope'),'Administrator approves exact latest revision');
        $assert(SparkSprint_Customer_Onboarding::ledger($pa)[1]['review']['decision']==='approved','Private review evidence persisted');
        // Handover inventory is separately created and shared, never a transfer or backup.
        $items=[];foreach(SparkSprint_Customer_Handover::sections() as $key=>$label)$items[$key]=['state'=>'pending','note'=>'=Synthetic open action'];
        $assert(SparkSprint_Customer_Handover::save($pa,0,$items,false),'Admin saves private handover draft');
        wp_set_current_user($a);
        $assert(SparkSprint_Customer_Handover::current($pa)===null,'Owner cannot see private draft');
        wp_set_current_user($admin);
        $assert(SparkSprint_Customer_Handover::save($pa,1,$items,true),'Admin records exact shared handover');
        $assert(!SparkSprint_Customer_Handover::save($pa,1,$items,true),'Stale revision refused');
        wp_set_current_user($a);
        $handover=SparkSprint_Customer_Handover::current($pa);
        $assert($handover&&$handover['version']===2&&$handover['items']===$items,'Owner sees current exact shared inventory');
        $stream=fopen('php://temp','w+');SparkSprint_Customer_Handover::csv($stream,$handover);rewind($stream);$csv=stream_get_contents($stream);fclose($stream);
        $assert(strpos($csv,$handover['fingerprint'])!==false&&strpos($csv,"'=Synthetic open action")!==false,'Export same inventory digest, formula text escaped');
        wp_set_current_user($b);
        $assert(SparkSprint_Customer_Handover::current($pa)===null,'Other customer cannot read shared inventory');
        wp_set_current_user($admin);
        $assert(SparkSprint_Customer_Handover::save($pa,2,$items,false),'New private revision holds previous export');
        wp_set_current_user($a);
        $assert(SparkSprint_Customer_Handover::current($pa)===null,'Prior share no longer available');
        wp_set_current_user($admin);
        $assign($pa,'');
        wp_set_current_user($a);
        $assert(strpos(do_shortcode('[sparksprint_customer]'),$titleA)===false,'Clearing owner revokes access');
        $assert(SparkSprint_Customers::current_business_id()===0,'Clearing owner revokes canonical business ID');

    } finally {
        $_POST=$original_post;
        wp_set_current_user($admin);
        foreach(array_reverse($posts) as $post) {wp_delete_post($post,true);}
        foreach($users as $user) {wp_delete_user($user);}
    }
})();
