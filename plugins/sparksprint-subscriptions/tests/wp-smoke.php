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

    // Real WordPress nonce validation and admin_post callback. Intercept only terminal
    // redirect/die transport in this CLI process so assertions can inspect storage.
    $invoke = static function ($action, $fields, $valid_nonce=true,$nonce_action=null,$nonce_field='_wpnonce') {
        $previous = [$_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ?? 'GET'];
        $terminal = null;
        $redirect = static function ($location) use (&$terminal) {
            $terminal=['redirect',$location];
            throw new UnexpectedValueException('ss-test-terminal');
        };
        $die_handler = static function () use (&$terminal) {
            return static function ($message, $title='', $args=[]) use (&$terminal) {
                $terminal=['die',is_array($args)?($args['response']??0):$args];
                throw new UnexpectedValueException('ss-test-terminal');
            };
        };
        add_filter('wp_redirect',$redirect,PHP_INT_MAX);
        add_filter('wp_die_handler',$die_handler,PHP_INT_MAX);
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=wp_slash(array_merge($fields,['action'=>$action,$nonce_field=>$valid_nonce?wp_create_nonce($nonce_action??$action):'invalid-test-nonce']));
        $_REQUEST=$_POST;
        try {
            do_action('admin_post_'.$action);
        } catch (UnexpectedValueException $e) {
            if ($e->getMessage()!=='ss-test-terminal' || $terminal===null) {throw $e;}
        } finally {
            remove_filter('wp_redirect',$redirect,PHP_INT_MAX);
            remove_filter('wp_die_handler',$die_handler,PHP_INT_MAX);
            [$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']]=$previous;
        }
        if ($terminal===null) {throw new RuntimeException('Handler did not reach terminal response.');}
        return $terminal;
    };
    $identifier = static function ($terminal,$key) {
        if ($terminal[0]!=='redirect') {return 0;}
        parse_str((string)parse_url($terminal[1],PHP_URL_QUERY),$query);
        return (int)($query[$key]??0);
    };

    global $wpdb;
    $table=$wpdb->prefix.'sparksprint_subscriptions';
    $assert((string)get_option('ss_subscriptions_schema')==='2','Subscription schema 2 activated');
    $ref='CI-'.strtoupper($suffix);$renewal_ref=$ref.'-RENEWAL';$summary_refs=[];
    $f=['id'=>'','revision'=>'','reference'=>$ref,'customer_ref'=>'TEST-CUSTOMER',
        'plan'=>'Synthetic monthly plan','amount'=>'299.95','cycle'=>'monthly','review_date'=>'2028-02-29','status'=>'draft'];
    $lookup=static function() use($wpdb,$table,$ref){return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE reference=%s",$ref));};
    try {
        $subscriber=$make_user();
        wp_set_current_user($subscriber);
        $assert($invoke('ss_subscription_save',$f)[0]==='die','Subscriber denied by real subscription callback');
        wp_set_current_user($admin);
        $assert($invoke('ss_subscription_save',$f,false)[0]==='die','Invalid nonce denied');
        $invalid=$f; $invalid['review_date']='2027-02-29';
        $assert($invoke('ss_subscription_save',$invalid)[0]==='die','Impossible date rejected');
        $assert(!$lookup(),'Rejected requests write no subscription');
        $id=$identifier($invoke('ss_subscription_save',$f),'edit'); $row=$lookup();
        $assert($id>0 && $row && (int)$row->id===$id && (int)$row->amount_cents===29995 && $row->status==='draft','Save callback writes exact initial recurring record');
        $f['id']=(string)$id; $f['revision']='1';$f['status']='active';
        $assert($identifier($invoke('ss_subscription_save',$f),'edit')===$id && $lookup()->status==='active','Activate persisted subscription');
        $assert($invoke('ss_subscription_save',$f)[0]==='die' && (int)$lookup()->revision===2,'Stale revision rejected');
        $f['revision']='2';$f['status']='paused';
        $assert($identifier($invoke('ss_subscription_save',$f),'edit')===$id && $lookup()->status==='paused','Pause persisted subscription');
        $f['revision']='3';$f['status']='cancelled';
        $assert($identifier($invoke('ss_subscription_save',$f),'edit')===$id && $lookup()->status==='cancelled','Cancel persisted subscription');
        $f['revision']='4';$f['status']='active';
        $assert($invoke('ss_subscription_save',$f)[0]==='die' && $lookup()->status==='cancelled','Cancelled terminal state stays intact');
        $assert((int)$lookup()->business_id===0&&(int)$lookup()->owner_id===0&&$lookup()->renewal_data===null,'Legacy record remains unbound');
        // Additive schema activation leaves canonical rows and status intact.
        update_option('ss_subscriptions_schema','1',false);
        \SparkSprint\Subscriptions\Plugin::upgrade();
        $assert((string)get_option('ss_subscriptions_schema')==='2'&&$lookup()->status==='cancelled'&&(int)$lookup()->revision===4,'Version-2 upgrade preserves existing register row');
        $other=$make_user();
        if(!get_role('sparksprint_customer'))add_role('sparksprint_customer','SparkSprint Customer',['read'=>true]);
        (new WP_User($subscriber))->set_role('sparksprint_customer');(new WP_User($other))->set_role('sparksprint_customer');
        SparkSprint_Customers::register_post_type();
        $business=[];
        foreach([$subscriber,$other] as $uid) {
            $bid=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Fictional recurring service business'],true);
            $assert(!is_wp_error($bid)&&$bid,'Synthetic customer business');
            $posts[]=(int)$bid;$business[]=(int)$bid;
            add_post_meta($bid,SparkSprint_Customers::USER_META,(string)$uid,true);
            add_post_meta($bid,SparkSprint_Customers::STATUS_META,'active',true);
        }
        $new=$f;$new['id']='';$new['revision']='';$new['reference']=$renewal_ref;$new['status']='active';
        $rid=$identifier($invoke('ss_subscription_save',$new),'edit');
        $assert($rid>0,'Existing canonical register creates second synthetic service');
        $read=static function()use($rid){return \SparkSprint\Subscriptions\Plugin::find($rid);};
        $A=\SparkSprint\Subscriptions\Renewal::ADMIN;$C=\SparkSprint\Subscriptions\Renewal::CUSTOMER;
        $admin_call=static function($fields,$valid=true)use($invoke,$A,$rid){return $invoke($A,array_merge(['id'=>(string)$rid],$fields),$valid,$A,'renewal_nonce');};
        $customer_call=static function($fields,$valid=true)use($invoke,$C,$rid){return $invoke($C,array_merge(['id'=>(string)$rid],$fields),$valid,$C.'_'.$rid.'_'.$fields['version'],'renewal_nonce');};
        $admin_view=static function()use($rid){return \SparkSprint\Subscriptions\Renewal::read($rid);};
        $binding=['version'=>'1','verb'=>'bind','business'=>(string)$business[0],'confirm'=>'1'];
        $assert($admin_call($binding,false)[0]==='die','Native bind nonce required');
        $assert($admin_call(array_merge($binding,['confirm'=>'']))[0]==='die','Explicit exact-service mapping confirmation required');
        $assert($admin_call($binding)[0]==='redirect'&&(int)$read()->business_id===$business[0]&&(int)$read()->owner_id===$subscriber,'Admin explicitly binds exact service row to owner');
        $assert($admin_call(array_merge($binding,['version'=>'2','business'=>(string)$business[1]]))[0]==='die','Cannot remap existing canonical subscription');
        $draft=['version'=>'2','verb'=>'draft','period_start'=>'2028-03-01','period_end'=>'2028-03-31','note'=>'Fictional monthly service review'];
        $assert($admin_call($draft)[0]==='redirect','Private service renewal draft recorded');
        $v=$admin_view();$fp=$v['events'][0]['fingerprint'];
        wp_set_current_user($subscriber);$assert($admin_view()===null,'Mapped customer cannot see internal renewal draft');
        wp_set_current_user($admin);
        $assert($admin_call(['version'=>'3','verb'=>'submit','fingerprint'=>str_repeat('0',64)])[0]==='die','Stale renewal fingerprint refused');
        $assert($admin_call(['version'=>'3','verb'=>'submit','fingerprint'=>$fp])[0]==='redirect','Administrator submits exact period and service');
        wp_set_current_user($other);
        $wish=['version'=>'4','verb'=>'continue','fingerprint'=>$fp,'confirm'=>'1','feedback'=>''];
        $assert($admin_view()===null&&$customer_call($wish)[0]==='die','Second customer cannot read or decide');
        wp_set_current_user($subscriber);
        $v=$admin_view();$assert($v['review_open']&&count($v['events'])===1&&$v['events'][0]['period']['start']==='2028-03-01','Customer sees exact submitted period only');
        $_GET['ss_service_review']=(string)$rid;ob_start();\SparkSprint\Subscriptions\Renewal::portal('customer');$html=ob_get_clean();
        $assert(strpos($html,'Fictional monthly service review')!==false&&strpos($html,'Wish to continue')!==false,'Actual mapped portal renders exact preference form');
        $assert($customer_call(array_merge($wish,['confirm'=>'']))[0]==='die','Continue requires explicit acknowledgement');
        $assert($customer_call(array_merge($wish,['verb'=>'changes','feedback'=>'']))[0]==='die','Changes require customer feedback');
        $assert($customer_call(array_merge($wish,['verb'=>'changes','feedback'=>'Adjust service scope']))[0]==='redirect','Mapped customer change request recorded');
        $assert($customer_call($wish)[0]==='die','Original submitted revision cannot be replayed after customer response');
        wp_set_current_user($admin);
        $draft['version']='5';$draft['note']='Fictional revised service scope';
        $assert($admin_call($draft)[0]==='redirect','Administrator creates separate revised draft');
        wp_set_current_user($subscriber);$v=$admin_view();
        $assert(!$v['review_open']&&strpos(wp_json_encode($v),'Fictional revised service scope')===false,'New internal draft stays hidden');
        wp_set_current_user($admin);$v=$admin_view();$fp2=end($v['events'])['fingerprint'];
        $assert($admin_call(['version'=>'6','verb'=>'submit','fingerprint'=>$fp2])[0]==='redirect','New exact service review submitted');
        wp_set_current_user($subscriber);
        $assert($customer_call(array_merge($wish,['version'=>'7','fingerprint'=>$fp2]))[0]==='redirect','Explicit wish to continue recorded');
        $assert($read()->status==='active'&&$read()->review_date==='2028-02-29'&&(int)$read()->amount_cents===29995,'Customer preference never changes service status, date or charge');
        wp_set_current_user($admin);
        $final=['version'=>'8','verb'=>'confirmed','fingerprint'=>$fp2,'confirm'=>'1','feedback'=>'Fictional manual service review evidence'];
        $assert($admin_call(array_merge($final,['confirm'=>'']))[0]==='die','Administrative final decision requires separate confirmation');
        $edit=$new;$edit['id']=(string)$rid;$edit['revision']='8';$edit['plan']='Synthetic updated service plan';
        $assert($identifier($invoke('ss_subscription_save',$edit),'edit')===$rid,'Canonical plan can be updated separately');
        $assert($admin_call(array_merge($final,['version'=>'9']))[0]==='die','Changed canonical plan invalidates earlier preference');
        $historical=\SparkSprint\Subscriptions\Renewal::account_summary($business[0]);
        $assert($historical!==null&&$historical['reviews']['historical']===1,'Changed canonical plan is labelled historical instead of current renewal preference');
        $draft['version']='9';$draft['note']='Fictional updated exact service scope';
        $assert($admin_call($draft)[0]==='redirect','New review draft binds updated canonical plan');
        $v=$admin_view();$fp3=end($v['events'])['fingerprint'];
        $assert($admin_call(['version'=>'10','verb'=>'submit','fingerprint'=>$fp3])[0]==='redirect','Submit changed canonical plan review');
        wp_set_current_user($subscriber);
        $assert($customer_call(array_merge($wish,['version'=>'11','fingerprint'=>$fp3]))[0]==='redirect','Customer explicitly reviews updated service');
        wp_set_current_user($admin);
        $assert($admin_call(array_merge($final,['version'=>'12','fingerprint'=>$fp3]))[0]==='redirect','Separate administrator records next service period');
        $v=$admin_view();$last=end($v['events']);
        $assert($last['state']==='confirmed'&&$last['period']['end']==='2028-03-31'&&$read()->status==='active'&&(int)$read()->amount_cents===29995&&$read()->review_date==='2028-02-29','Confirmed future period remains manual record only; no canonical payment or date change');
        $assert($admin_call(array_merge($draft,['version'=>'13']))[0]==='die','New service review cannot overlap previously recorded confirmed period');
        $next=array_merge($draft,['version'=>'13','period_start'=>'2028-04-01','period_end'=>'2028-04-30']);
        $assert($admin_call($next)[0]==='redirect','Next non-overlapping service period can be proposed');
        $v=$admin_view();$fp4=end($v['events'])['fingerprint'];
        $assert($admin_call(['version'=>'14','verb'=>'submit','fingerprint'=>$fp4])[0]==='redirect','Separate future period submitted');
        wp_set_current_user($subscriber);
        $assert($customer_call(array_merge($wish,['version'=>'15','fingerprint'=>$fp4,'verb'=>'decline','confirm'=>'']))[0]==='redirect','Customer records non-renewal preference');
        wp_set_current_user($admin);
        $assert($admin_call(array_merge($final,['version'=>'16','fingerprint'=>$fp4,'verb'=>'not_renewing']))[0]==='redirect','Administrator records non-renewal separately');
        $v=$admin_view();$assert(end($v['events'])['state']==='not_renewing'&&$read()->status==='active','Non-renewal evidence does not automatically cancel existing service');

        $assert((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE reference=%s",$renewal_ref))===1,'Renewal history stays on one canonical service register row');
        // Account managers see only status and dates, never ledger contents, plan or amounts.
        SparkSprint_Account_Management::install();
        $m1=$make_user();$m2=$make_user();
        (new WP_User($m1))->set_role(SparkSprint_Account_Management::ROLE);
        (new WP_User($m2))->set_role(SparkSprint_Account_Management::ROLE);
        $assert(SparkSprint_Account_Management::save_assignment($business[0],$m1) &&
            SparkSprint_Account_Management::save_assignment($business[1],$m2),'Assign two exact customer portfolios');
        $today=current_time('Y-m-d');$past=current_datetime()->modify('-2 days')->format('Y-m-d');$future=current_datetime()->modify('+2 days')->format('Y-m-d');
        foreach(['PAST'=>$past,'TODAY'=>$today,'FUTURE'=>$future] as $tag=>$date){
            $fixture_ref=$ref.'-SUMMARY-'.$tag;$summary_refs[]=$fixture_ref;
            $fixture=$new;$fixture['reference']=$fixture_ref;$fixture['review_date']=$date;
            $fixture['plan']='Synthetic private plan '.$tag;
            $fixture_id=$identifier($invoke('ss_subscription_save',$fixture),'edit');
            $assert($fixture_id>0 && \SparkSprint\Subscriptions\Renewal::bind($fixture_id,1,$business[0],true),'Create mapped canonical date fixture');
        }
        wp_set_current_user($m1);
        $summary=\SparkSprint\Subscriptions\Renewal::account_summary($business[0]);
        $expected_next='2028-02-29'>$today?min($future,'2028-02-29'):$future;
        $assert(is_array($summary)&&$summary['services']['active']===4&&
            $summary['overdue']===1+(int)('2028-02-29'<$today)&&$summary['due_today']===1+(int)('2028-02-29'===$today)&&
            $summary['next_review']===$expected_next&&!$summary['partial'],'Renewal date summary distinguishes overdue, due today and next upcoming review');
        $assert($summary['reviews']['not_renewing']===1&&$summary['reviews']['none']===3,'Latest review statuses reflect current canonical service');
        $encoded=wp_json_encode($summary);
        foreach(['amount_cents','Synthetic private plan','29995','Fictional updated exact service scope',$renewal_ref,'customer_ref','renewal_data'] as $private)
            $assert(strpos($encoded,$private)===false,'Assigned summary excludes private service payload');
        $assert(\SparkSprint\Subscriptions\Renewal::account_summary($business[1])===null && $admin_view()===null,
            'Manager cannot read a different business summary or full renewal history');
        ob_start();SparkSprint_Account_Management::render_delivery_status($business[0]);$html=ob_get_clean();
        $assert(strpos($html,'Service renewal follow-up')!==false&&strpos($html,'overdue')!==false&&strpos($html,'due today')!==false&&
            strpos($html,$expected_next)!==false&&strpos($html,'Synthetic private plan')===false&&strpos($html,'299.95')===false,'Account card shows only renewal review statuses and dates');
        wp_set_current_user($m2);
        $assert(\SparkSprint\Subscriptions\Renewal::account_summary($business[0])===null &&
            \SparkSprint\Subscriptions\Renewal::account_summary($business[1])['services']['active']===0,'Other manager sees no foreign counts; valid empty portfolio has zero');
        wp_set_current_user($subscriber);
        $assert(\SparkSprint\Subscriptions\Renewal::account_summary($business[0])===null,'Customer has no access to internal manager status projection');
        wp_set_current_user($admin);
        $assert(SparkSprint_Account_Management::save_assignment($business[0],$m2),'Transfer account to second manager');
        wp_set_current_user($m1);
        $assert(\SparkSprint\Subscriptions\Renewal::account_summary($business[0])===null,'Former manager loses renewal status after transfer');
        wp_set_current_user($m2);
        $assert(\SparkSprint\Subscriptions\Renewal::account_summary($business[0])===$summary,'New manager sees the same status-only projection');
        wp_set_current_user($admin);
        ob_start();\SparkSprint\Subscriptions\Renewal::portal('customer');$preview=ob_get_clean();$assert($preview==='','Admin customer preview does not impersonate customer');
        delete_post_meta($business[1],SparkSprint_Customers::USER_META);update_post_meta($business[0],SparkSprint_Customers::USER_META,(string)$other);
        wp_set_current_user($other);$assert($admin_view()===null,'New owner cannot inherit previous service review');
        wp_set_current_user($subscriber);$assert($admin_view()===null,'Old owner loses service review access after reassignment');
        wp_set_current_user($m2);
        $new_owner_status=\SparkSprint\Subscriptions\Renewal::account_summary($business[0]);
        $assert($new_owner_status!==null&&array_sum($new_owner_status['services'])===0&&$new_owner_status['next_review']===null,'Customer ownership transfer excludes old owner subscription records even for assigned manager');
        wp_set_current_user(0);$assert($admin_view()===null,'Guest cannot view renewal history');
        unset($_GET['ss_service_review']);

    } finally {
        $wpdb->delete($table,['reference'=>$ref],['%s']);
        $wpdb->delete($table,['reference'=>$renewal_ref],['%s']);
        foreach($summary_refs as $fixture_ref)$wpdb->delete($table,['reference'=>$fixture_ref],['%s']);
        wp_set_current_user($admin);
        unset($_GET['ss_service_review']);
        foreach($posts as $post) wp_delete_post($post,true);
        foreach ($users as $user) {wp_delete_user($user);}
    }
})();
