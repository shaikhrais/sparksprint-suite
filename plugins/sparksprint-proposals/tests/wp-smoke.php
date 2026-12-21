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
    $make_user = static function ($role="subscriber") use (&$users, $suffix, $assert) {
        $login = 'ss-' . $suffix . '-' . count($users);
        $id = wp_insert_user(['user_login'=>$login,'user_pass'=>wp_generate_password(),'user_email'=>$login.'@example.invalid','role'=>$role]);
        $assert(!is_wp_error($id) && $id, 'Create synthetic subscriber');
        $users[]=(int)$id;
        return (int)$id;
    };

    // Real WordPress nonce validation and admin_post callback. Intercept only terminal
    // redirect/die transport in this CLI process so assertions can inspect storage.
    $invoke = static function ($action, $fields, $valid_nonce=true,$nonce_action=null) {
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
        $_POST=wp_slash(array_merge($fields,['action'=>$action,'_wpnonce'=>$valid_nonce?wp_create_nonce($nonce_action??$action):'invalid-test-nonce']));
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

    \SparkSprint\Proposals\Plugin::register_type();
    $type=get_post_type_object('ss_quote_version');
    $assert($type && !$type->public && !$type->show_in_rest && $type->cap->edit_posts==='manage_options','Proposal records are private and administrator-only');
    $f=['ss_title'=>'Synthetic quotation '.$suffix,'ss_business'=>'Synthetic customer','ss_scope'=>'Draft test scope',
        'ss_subtotal'=>'100.00','ss_tax'=>'13.00','ss_status'=>'draft','ss_base'=>'0'];
    try {
        $subscriber=$make_user();wp_set_current_user($subscriber);
        $assert($invoke('ss_proposal_save',$f)[0]==='die','Subscriber denied by real proposal callback');
        wp_set_current_user($admin);
        $assert($invoke('ss_proposal_save',$f,false)[0]==='die','Invalid nonce denied');
        $root=$identifier($invoke('ss_proposal_save',$f),'base');$assert($root>0,'Create proposal through real save callback');$posts[]=$root;
        $data=get_post_meta($root,'_ss_proposal',true);
        $assert(get_post($root)->post_status==='private' && $data['total_cents']===11300 && $data['version']===1,'Private proposal amount and version persisted');
        $f['ss_base']=(string)$root;$f['ss_status']='review';$f['ss_subtotal']='200.00';
        $second=$identifier($invoke('ss_proposal_save',$f),'base');
        $assert($second>0 && $second!==$root,'Revise proposal through real save callback');$posts[]=$second;
        $data=get_post_meta($second,'_ss_proposal',true);
        $assert($data['version']===2 && $data['total_cents']===22600 && (int)get_post($second)->post_parent===$root,'Revision linked to original and persisted totals');
        $assert(get_post_meta($root,'_ss_proposal',true)['total_cents']===11300,'Original proposal unchanged');
        $assert($invoke('ss_proposal_save',$f)[0]==='die','Stale proposal version rejected');
        $f['ss_base']=(string)$second;$f['ss_items']="Discovery | 6000\nBuild | 17000";
        $f['ss_milestones']='Discovery then sign-off';$f['ss_ongoing']='Optional maintenance 500/month';$f['ss_assumptions']='Client provides approved copy';
        $third=$identifier($invoke('ss_proposal_save',$f),'base');$assert($third>0,'Itemized proposal revision saved');$posts[]=$third;
        $d=get_post_meta($third,'_ss_proposal',true);
        $assert($d['subtotal_cents']===2300000 && $d['total_cents']===2599000 && count($d['items'])===2,'Itemized fees override entered subtotal; recurring fees excluded');
        $assert($d['milestones']===$f['ss_milestones'] && $d['ongoing']===$f['ss_ongoing'] && $d['assumptions']===$f['ss_assumptions'],'Additional sections saved in exact revision');
        $f['ss_base']=(string)$third;$f['ss_items']='Invalid | -10';
        $assert($invoke('ss_proposal_save',$f)[0]==='die','Invalid itemized fee rejected');
        $f['ss_items']='Design | 100';$f['ss_status']='approved';
        $fourth=$identifier($invoke('ss_proposal_save',$f),'base');$assert($fourth>0,'Approved customer-safe version saved');$posts[]=$fourth;
        $customer=$make_user('sparksprint_customer');$other=$make_user('sparksprint_customer');
        $business=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Synthetic quote customer'],true);
        $assert(!is_wp_error($business)&&$business,'Synthetic business created');$posts[]=(int)$business;
        add_post_meta($business,SparkSprint_Customers::USER_META,(string)$customer,true);
        add_post_meta($business,SparkSprint_Customers::STATUS_META,'active',true);
        $share=['quote'=>(string)$fourth,'business'=>(string)$business,'days'=>'14','confirm'=>'1','operation'=>'share'];
        $assert($invoke('ss_quote_share',$share,true,'ss_quote_share_'.$fourth)[0]==='redirect','Admin explicitly shares current approved quote');
        $decision=['quote'=>(string)$fourth,'decision'=>'revision_requested','comment'=>'Please review scope','confirm'=>'1'];
        wp_set_current_user($other);
        $assert($invoke('ss_quote_decide',$decision,true,'ss_quote_decide_'.$fourth)[0]==='die','Unrelated customer cannot review quotation');
        wp_set_current_user($customer);
        ob_start();\SparkSprint\Proposals\CustomerReview::portal('customer');$html=ob_get_clean();
        $assert(strpos($html,'Synthetic quotation')!==false,'Mapped customer sees shared exact version');
        $assert($invoke('ss_quote_decide',$decision,true,'ss_quote_decide_'.$fourth)[0]==='redirect','Mapped customer submits non-binding revision request');
        $state=get_post_meta($fourth,\SparkSprint\Proposals\CustomerReview::KEY,true);
        $assert($state['decision']==='revision_requested'&&$state['decided_by']===$customer,'Exact review evidence persisted');
        $assert($invoke('ss_quote_decide',$decision,true,'ss_quote_decide_'.$fourth)[0]==='die','Duplicate review denied');
        wp_set_current_user($admin);
        $assert($invoke('ss_quote_share',['quote'=>(string)$fourth,'operation'=>'revoke'],true,'ss_quote_share_'.$fourth)[0]==='redirect','Administrator revokes exact visibility');
        wp_set_current_user($customer);ob_start();\SparkSprint\Proposals\CustomerReview::portal('customer');$html=ob_get_clean();
        $assert(strpos($html,'Synthetic quotation')===false,'Revoked proposal absent from customer view');
        wp_set_current_user($admin);
        \SparkSprint\Proposals\Tenders\TenderTracker::register_type();
        $type=get_post_type_object('ss_tender_record');
        $assert($type&&!$type->public&&!$type->show_in_rest&&$type->cap->edit_posts==='manage_options','Tender tracker private and admin only');
        $t=['ss_tender_title'=>'Fictional website tender','ss_tender_issuer'=>'Fictional issuer','ss_tender_source_url'=>'https://example.invalid/rfp','ss_tender_scope'=>'Synthetic scope','ss_tender_next_action'=>'Review details','ss_tender_budget_type'=>'unknown','ss_tender_decision'=>'review'];
        $tid=$identifier($invoke('ss_tender_save',$t),'edit');
        $assert($tid>0,'Create private tender through native callback');$posts[]=$tid;
        $td=get_post_meta($tid,'_ss_tender_private',true);
        $assert($td['published_max_cents']===null && $td['revision']===1,'Unknown budget stays unknown; version saved');



    } finally {
        wp_set_current_user($admin);
        foreach (array_reverse($posts) as $post) {wp_delete_post($post,true);}
        foreach ($users as $user) {wp_delete_user($user);}
    }
})();
