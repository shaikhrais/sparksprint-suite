<?php
/** Included by Content wp-smoke on isolated WordPress. Direct standalone invocation is inert. */
if(!defined('ABSPATH'))return;
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true
    ||wp_get_environment_type()!=='local'||wp_parse_url(home_url('/'),PHP_URL_HOST)!=='localhost.invalid'
    ||!defined('WP_HTTP_BLOCK_EXTERNAL')||WP_HTTP_BLOCK_EXTERNAL!==true||!current_user_can('manage_options'))
    throw new RuntimeException('Disposable local WordPress required.');
(static function(){
    $c='SparkSprint_Creative_Delivery';$n=0;$check=static function($ok,$msg)use(&$n){if(!$ok)throw new RuntimeException('Creative delivery: '.$msg);++$n;};
    $check(class_exists($c)&&$c::decoder_available(),'delivery module and actual full PHP GD decoder available');
    $check(has_action('admin_post_'.$c::ACTION)&&has_action('admin_post_'.$c::DOWNLOAD)&&shortcode_exists('sparksprint_customer_asset_delivery'),'real authorized route and shortcode registered');
    $admin=(int)get_current_user_id();$users=array();$posts=array();$oldPost=$_POST;$oldRequest=$_REQUEST;$oldMethod=$_SERVER['REQUEST_METHOD']??'GET';
    $redirect=static function($url,$status){throw new RuntimeException('SS_DELIVERY_REDIRECT:'.$status.':'.$url);};
    $die=static function(){return static function($message){throw new RuntimeException('SS_DELIVERY_DENIED:'.(is_string($message)?$message:'WP error'));};};
    add_filter('wp_redirect',$redirect,PHP_INT_MAX,2);add_filter('wp_die_handler',$die,PHP_INT_MAX);
    $invoke=static function($payload,$nonce=null)use($c){
        $_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash(array_merge(array('_wpnonce'=>$nonce??wp_create_nonce($c::ACTION.'_'.$payload['handoff_id'])),$payload));$_REQUEST=$_POST;
        try{do_action('admin_post_'.$c::ACTION);}catch(RuntimeException $e){
            if(strpos($e->getMessage(),'SS_DELIVERY_REDIRECT:')===0||strpos($e->getMessage(),'SS_DELIVERY_DENIED:')===0)return $e->getMessage();
            throw $e;
        }
        throw new RuntimeException('Expected delivery handler outcome.');
    };
    $ok=static function($s)use($check){$check(strpos($s,'SS_DELIVERY_REDIRECT:303:')===0,'actual delivery action saved');};
    $deny=static function($s)use($check){$check(strpos($s,'SS_DELIVERY_DENIED:')===0,'invalid delivery action denied');};
    $save=static function($post)use(&$posts,$check){$id=wp_insert_post(wp_slash($post),true);$check(!is_wp_error($id)&&$id>0,'synthetic private record saved');$posts[]=(int)$id;return (int)$id;};
    try{
        foreach(array('sparksprint_customer','sparksprint_customer','sparksprint_delivery_staff','sparksprint_delivery_staff') as $role){
            $u=wp_insert_user(array('user_login'=>'ss-raster-delivery-'.wp_generate_password(12,false),'user_pass'=>wp_generate_password(),'role'=>$role));
            $check(!is_wp_error($u)&&$u>0,'synthetic role account');$users[]=(int)$u;
        }
        $businesses=array();
        foreach(array(0,1) as $i)$businesses[]=$save(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Synthetic raster delivery '.$i,
            'meta_input'=>array(SparkSprint_Customers::USER_META=>(string)$users[$i],SparkSprint_Customers::STATUS_META=>'active')));
        $red=base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAKElEQVR4nO3NMQEAAAjDMMC/ZzDBvlRA01vZJvwHAAAAAAAAAAAAbx2jxAE/i2AjOgAAAABJRU5ErkJggg==',true);
        $blue=base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAKUlEQVR4nO3NMQEAAAjDsIF/z2ACvlRAU8nks369AwAAAAAAAAAAgMMWocYBP7wfsd0AAAAASUVORK5CYII=',true);
        $a=SparkSprint_Content::artwork_from_bytes($red);$b=SparkSprint_Content::artwork_from_bytes($blue);
        $base=array('production_sha256'=>'','production_notes'=>'','duration_seconds'=>0,'width'=>0,'height'=>0);
        $variants=array(1=>array('format'=>'image','title'=>'Synthetic red','caption'=>'Caption one','previews'=>array(1=>$a))+$base,
            2=>array('format'=>'carousel','title'=>'Synthetic ordered slides','caption'=>'Caption two','previews'=>array(1=>$a,2=>$b))+$base,
            3=>array('format'=>'image','title'=>'Synthetic blue','caption'=>'Caption three','previews'=>array(1=>$b))+$base);
        $source=array('customer_id'=>$businesses[0],'status'=>'approved','version'=>4,'creative_revision'=>1,'platform'=>'facebook',
            'planned_date'=>gmdate('Y-m-d',time()+3*DAY_IN_SECONDS),'sector'=>'general','channel'=>'social','variants'=>$variants,
            'brand_context'=>array('state'=>'missing','fingerprint'=>''));
        $fp=SparkSprint_Content::variant_fingerprint($source,2);
        $source['customer_decision']=array('decision'=>'customer_approved','actor'=>$users[0],'variant'=>2,'creative_revision'=>1,'fingerprint'=>$fp);
        $source['approval']=array('fingerprint'=>$fp,'format_review'=>true);
        $content=$save(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','post_parent'=>$businesses[0],'post_title'=>'Synthetic accepted carousel',
            'post_content'=>wp_json_encode($source),'meta_input'=>array(SparkSprint_Content::STATE_META=>'approved')));
        $stamp=SparkSprint_Creative_Handoff::approved_source($content);
        $check($stamp&&count($stamp['assets'])===2,'current exact approved ordered source');
        $entries=array();
        foreach($stamp['assets'] as $i=>$v)$entries[$i]=array('format'=>$v['format'],'sha256'=>$v['sha256'],'width'=>$v['width'],'height'=>$v['height'],'bytes'=>$v['bytes'],'duration_ms'=>0);
        $reported=SparkSprint_Creative_Handoff::normalize_submission($stamp,$entries,'Synthetic local evidence','Synthetic media inspector');
        $h=array('version'=>3,'status'=>'accepted','source'=>$stamp,'assignee'=>$users[2],'note'=>'Synthetic handoff',
            'submission'=>array('actor'=>$users[2],'at_utc'=>current_time('mysql',true),'reported'=>$reported),
            'acceptance'=>array('actor'=>$admin,'at_utc'=>current_time('mysql',true),'reference'=>'Synthetic manually reviewed evidence',
                'fingerprint'=>$fp,'review_mode'=>'separate_reviewer','submission_sha256'=>hash('sha256',wp_json_encode($reported))),'history'=>array());
        $job=$save(array('post_type'=>SparkSprint_Creative_Handoff::TYPE,'post_status'=>'private','post_parent'=>$businesses[0],
            'post_title'=>'Synthetic accepted handoff','post_content'=>wp_json_encode($h),'meta_input'=>array(
                SparkSprint_Creative_Handoff::ASSIGNEE_META=>(string)$users[2],SparkSprint_Creative_Handoff::KEY_META=>SparkSprint_Creative_Handoff::source_key($stamp))));
        $source_stamp=$c::source_stamp($job,$h);
        $payload=array('handoff_id'=>(string)$job,'verb'=>'request','version'=>'0','source_stamp'=>hash('sha256',wp_json_encode($source_stamp)),
            'confirm'=>'1','note'=>'Synthetic release request');
        $review=$c::delivery_blob($job,1);$check($review&&$review['bytes']===$red&&$review['mime']==='image/png','admin reviews actual exact private original bytes');
        wp_set_current_user($users[0]);$check($c::delivery_blob($job,1)===null,'customer cannot download before explicit release');$deny($invoke($payload));
        wp_set_current_user($users[3]);$deny($invoke($payload));$check($c::delivery_blob($job,1)===null,'other delivery staff cannot request/download');
        wp_set_current_user($users[2]);$check($c::delivery_blob($job,1)===null&&strpos($c::staff_link(),'ss_creative_delivery=1')!==false,'assigned staff may request but not access raw source');
        $deny($invoke($payload,'invalid'));$ok($invoke($payload));$deny($invoke($payload));
        $r=get_post_meta($job,$c::META,true);
        $check($r['state']==='requested'&&$r['request']['actor']===$users[2]&&$r['release']===null,'private release request stored, not approved');
        $release=array_merge($payload,array('verb'=>'release','version'=>'1','request_digest'=>$r['request_digest'],'note'=>'Synthetic exact release confirmation'));
        $deny($invoke($release));
        wp_set_current_user($admin);
        $deny($invoke(array_merge($release,array('source_stamp'=>str_repeat('a',64)))));
        $deny($invoke(array_merge($release,array('confirm'=>'0'))));
        // An out-of-date source cannot be released even with correct old evidence.
        $draft=$source;$draft['status']='draft';$draft['version']++;
        wp_update_post(wp_slash(array('ID'=>$content,'post_content'=>wp_json_encode($draft))));
        $deny($invoke($release));
        // Restore fixture state only; a real revision would require new approval and handoff.
        wp_update_post(wp_slash(array('ID'=>$content,'post_content'=>wp_json_encode($source))));
        $ok($invoke($release));$r=get_post_meta($job,$c::META,true);
        $check($r['state']==='released'&&$r['release']['owner']===$users[0]&&count($r['release']['verified_assets'])===2,'admin full raster decode and exact customer release');
        $check(strpos(wp_json_encode($r),base64_encode($red))===false,'release ledger stores metadata, not duplicate binary artwork');
        wp_set_current_user($users[0]);$one=$c::delivery_blob($job,1);$two=$c::delivery_blob($job,2);
        $check($one&&$two&&$one['bytes']===$red&&$two['bytes']===$blue&&$one['sha256']===hash('sha256',$red),'authorized customer receives original ordered slide bytes, exact SHA');
        $check($c::delivery_blob($job,3)===null,'unselected slide unavailable');
        $html=$c::customer_shortcode();
        $check(strpos($html,'Download asset 1')!==false&&strpos($html,'Download asset 2')!==false&&strpos($html,'data:image')===false&&strpos($html,$c::DOWNLOAD)!==false,'actual customer view uses authenticated download POST, not public/base64 source');
        wp_set_current_user($users[1]);$check($c::delivery_blob($job,1)===null&&strpos($c::customer_shortcode(),'Download asset 1')===false,'other customer denied exact bytes and list');
        wp_set_current_user(0);$check($c::delivery_blob($job,1)===null&&$c::customer_shortcode()==='','guest denied');
        wp_set_current_user($admin);
        wp_update_post(wp_slash(array('ID'=>$content,'post_content'=>wp_json_encode($draft))));
        wp_set_current_user($users[0]);$check($c::delivery_blob($job,1)===null,'changed source holds already released customer access');
        wp_set_current_user($admin);
        wp_update_post(wp_slash(array('ID'=>$content,'post_content'=>wp_json_encode($source))));
        $ok($invoke(array_merge($release,array('verb'=>'withdraw','version'=>'2','note'=>'Synthetic withdrawal'))));
        wp_set_current_user($users[0]);$check($c::delivery_blob($job,1)===null,'withdrawal denies download even if source current');
    }finally{
        wp_set_current_user($admin);remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_POST=$oldPost;$_REQUEST=$oldRequest;$_SERVER['REQUEST_METHOD']=$oldMethod;
        foreach(array_reverse($posts) as $p)wp_delete_post($p,true);
        if(!function_exists('wp_delete_user'))require_once ABSPATH.'wp-admin/includes/user.php';
        foreach($users as $u)wp_delete_user($u);
    }
    echo "Creative delivery: $n WordPress runtime assertions passed.\n";
})();
