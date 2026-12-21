<?php
/** Included by Website Manager wp-smoke; inert standalone. */
if(!defined('ABSPATH'))return;
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true
    ||wp_get_environment_type()!=='local'||wp_parse_url(home_url('/'),PHP_URL_HOST)!=='localhost.invalid'||!current_user_can('manage_options'))
    throw new RuntimeException('Disposable WordPress required.');
(static function(){
    $c='SparkSprint_Hosting_Privacy_Evidence';$n=0;$check=static function($ok,$msg)use(&$n){if(!$ok)throw new RuntimeException('Hosting evidence: '.$msg);++$n;};
    $check(class_exists($c)&&shortcode_exists('sparksprint_customer_hosting_evidence'),'actual module and shortcode');
    $c::register();$type=get_post_type_object($c::TYPE);$check($type&&!$type->public&&!$type->show_in_rest&&!$type->show_ui,'private CPT only');
    $admin=(int)get_current_user_id();$users=array();$posts=array();
    $oldPost=$_POST;$oldRequest=$_REQUEST;$oldGet=$_GET;$oldMethod=$_SERVER['REQUEST_METHOD']??'GET';
    $redirect=static function($url,$status){throw new RuntimeException('SS_HOST_REDIRECT:'.$status.':'.$url);};
    $die=static function(){return static function($message){throw new RuntimeException('SS_HOST_DENIED:'.(is_string($message)?$message:'WP error'));};};
    add_filter('wp_redirect',$redirect,PHP_INT_MAX,2);add_filter('wp_die_handler',$die,PHP_INT_MAX);
    $invoke=static function($payload,$nonce=null)use($c){
        $_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash(array_merge(array('_wpnonce'=>$nonce??wp_create_nonce($c::ACTION)),$payload));$_REQUEST=$_POST;
        try{do_action('admin_post_'.$c::ACTION);}catch(RuntimeException $e){
            if(strpos($e->getMessage(),'SS_HOST_REDIRECT:')===0||strpos($e->getMessage(),'SS_HOST_DENIED:')===0)return $e->getMessage();
            throw $e;
        }
        throw new RuntimeException('Expected handler outcome.');
    };
    $saved=static function($s)use($check){$check(strpos($s,'SS_HOST_REDIRECT:303:')===0,'actual handler saves exact register');};
    $deny=static function($s)use($check){$check(strpos($s,'SS_HOST_DENIED:')===0,'invalid action denied');};
    $read=static function($id){clean_post_cache($id);return json_decode(get_post($id)->post_content,true);};
    $latest=static function($business)use($c){$p=get_posts(array('post_type'=>$c::TYPE,'post_status'=>'private','post_parent'=>$business,'numberposts'=>1,'orderby'=>'ID','order'=>'DESC'));return $p?(int)$p[0]->ID:0;};
    try{
        for($i=0;$i<3;$i++){
            $uid=wp_insert_user(array('user_login'=>'ss-host-evidence-'.wp_generate_password(12,false),'user_pass'=>wp_generate_password(),'role'=>'sparksprint_customer'));
            $check(!is_wp_error($uid)&&$uid>0,'synthetic customer');$users[]=(int)$uid;
        }
        $businesses=array();
        foreach(array(0,1) as $i){
            $p=wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Synthetic hosting customer '.$i,
                'meta_input'=>array(SparkSprint_Customers::USER_META=>(string)$users[$i],SparkSprint_Customers::STATUS_META=>'active')),true);
            $check(!is_wp_error($p)&&$p>0,'synthetic customer profile');$businesses[]=(int)$p;$posts[]=(int)$p;
        }
        $today=gmdate('Y-m-d');$yesterday=gmdate('Y-m-d',time()-DAY_IN_SECONDS);$due=gmdate('Y-m-d',time()+30*DAY_IN_SECONDS);
        $data=array(
            'provider'=>array('state'=>'evidenced','detail'=>'Synthetic hosting provider','reference'=>'Private source record 123','observed_on'=>$today),
            'region'=>array('state'=>'reported','detail'=>'Provider reported Canada region; no storage guarantee','observed_on'=>$today),
            'backup_last'=>array('state'=>'evidenced','detail'=>'Synthetic backup evidence','reference'=>'Private backup source','observed_on'=>$today,'event_on'=>$yesterday),
            'restore'=>array('state'=>'evidenced','detail'=>'Synthetic failed restore test','reference'=>'Private test record','observed_on'=>$today,'event_on'=>$yesterday,'outcome'=>'failed'),
            'retention'=>array('state'=>'concern','detail'=>'Retention policy not yet documented','observed_on'=>$today),
        );
        $capture=array('verb'=>'capture','business'=>(string)$businesses[0],'scope'=>'Fictional primary website','evidence'=>$data);
        $bad=$capture;$bad['evidence']['provider']['reference']='https://example.invalid/private';
        $deny($invoke($bad));$deny($invoke($capture,'invalid'));$saved($invoke($capture));
        $id=$latest($businesses[0]);$check($id>0,'first private draft');$posts[]=$id;
        $draft=$read($id);$check($draft['state']==='draft'&&$draft['payload']['revision']===1&&$draft['payload']['items']['restore']['outcome']==='failed','failed restore evidence preserved');
        wp_set_current_user($users[0]);$check($c::customer_summary()===null,'unreviewed draft not shared');$deny($invoke($capture));
        wp_set_current_user($admin);
        $share=array('verb'=>'share','id'=>(string)$id,'version'=>'1','digest'=>$draft['digest'],'confirm'=>'1','due_on'=>$due);
        $deny($invoke(array_merge($share,array('digest'=>str_repeat('a',64)))));$deny($invoke(array_merge($share,array('due_on'=>$yesterday))));
        $saved($invoke($share));
        $shared=$read($id);$check($shared['payload']===$draft['payload']&&$shared['state']==='shared'&&$shared['review']['due_on']===$due,'exact immutable payload reviewed with bounded due date');
        ob_start();$_GET=array('evidence_id'=>(string)$id);$c::screen();$admin_view=ob_get_clean();
        $check(strpos($admin_view,'Private source record 123')!==false&&strpos($admin_view,'Withdraw this register')!==false,'actual admin screen shows private source and review control');
        wp_set_current_user($users[0]);$summary=$c::customer_summary();$html=$c::customer_shortcode();
        $check($summary&&$summary['revision']===1&&!isset($summary['items']['provider']['reference'])&&strpos($html,'Private source record 123')===false,'customer-safe exact projection excludes internal reference');
        $check(strpos($html,'Recorded test failed')!==false&&strpos($html,'No live provider check, legal compliance certification')!==false,'customer sees factual failed restore and explicit limitation');
        wp_set_current_user($users[1]);$check($c::customer_summary()===null&&strpos($c::customer_shortcode(),'Synthetic hosting provider')===false,'different customer denied');
        wp_set_current_user(0);$check($c::customer_summary()===null&&$c::customer_shortcode()==='','guest denied');
        wp_set_current_user($admin);
        // Two additional drafts; neither changes current shared version until reviewed.
        $capture['evidence']['provider']['detail']='Synthetic revised hosting provider';
        $saved($invoke($capture));$second=$latest($businesses[0]);$posts[]=$second;$v2=$read($second);
        $saved($invoke($capture));$third=$latest($businesses[0]);$posts[]=$third;$v3=$read($third);
        $check($v2['payload']['revision']===2&&$v3['payload']['revision']===3&&$read($id)===$shared,'immutable revision sequence retains existing shared record');
        wp_set_current_user($users[0]);$check($c::customer_summary()['revision']===1,'new drafts do not replace current reviewed snapshot');
        wp_set_current_user($admin);
        $saved($invoke(array_merge($share,array('id'=>(string)$third,'digest'=>$v3['digest']))));
        $deny($invoke(array_merge($share,array('id'=>(string)$second,'digest'=>$v2['digest']))));
        wp_set_current_user($users[0]);$check($c::customer_summary()['revision']===3,'latest reviewed version supersedes older only after review');
        // Assignment change holds current register for both old and new users.
        wp_set_current_user($admin);update_post_meta($businesses[0],SparkSprint_Customers::USER_META,(string)$users[2]);
        wp_set_current_user($users[0]);$check($c::customer_summary()===null,'former account cannot read');
        wp_set_current_user($users[2]);$check($c::customer_summary()===null,'new owner cannot receive a previous owner snapshot by assignment alone');
        wp_set_current_user($admin);update_post_meta($businesses[0],SparkSprint_Customers::USER_META,(string)$users[0]);
        $saved($invoke(array('verb'=>'withdraw','id'=>(string)$third,'version'=>'2','digest'=>$v3['digest'],'confirm'=>'1')));
        wp_set_current_user($users[0]);$check($c::customer_summary()===null,'latest withdrawn register never falls back to older shared version');
    }finally{
        wp_set_current_user($admin);remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_POST=$oldPost;$_REQUEST=$oldRequest;$_GET=$oldGet;$_SERVER['REQUEST_METHOD']=$oldMethod;
        foreach(array_reverse($posts) as $p)if($p>0)wp_delete_post($p,true);
        if(!function_exists('wp_delete_user'))require_once ABSPATH.'wp-admin/includes/user.php';
        foreach($users as $u)wp_delete_user($u);
    }
    echo "Hosting evidence: $n WordPress runtime assertions passed.\n";
})();
