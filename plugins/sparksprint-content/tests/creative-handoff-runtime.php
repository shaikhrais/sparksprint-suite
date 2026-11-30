<?php
/** Included by Content wp-smoke on isolated WordPress. Direct standalone invocation is intentionally inert. */
if(!defined('ABSPATH')) return;
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true
    ||wp_get_environment_type()!=='local'||wp_parse_url(home_url('/'),PHP_URL_HOST)!=='localhost.invalid'
    ||!defined('WP_HTTP_BLOCK_EXTERNAL')||WP_HTTP_BLOCK_EXTERNAL!==true||!current_user_can('manage_options'))
    throw new RuntimeException('Disposable synthetic WordPress only.');
(static function(){
    $count=0;$check=static function($ok,$msg)use(&$count){if(!$ok)throw new RuntimeException('Handoff: '.$msg);++$count;};
    $check(class_exists('SparkSprint_Creative_Handoff'),'module bootstrapped');
    SparkSprint_Creative_Handoff::register();$type=get_post_type_object(SparkSprint_Creative_Handoff::TYPE);
    $check($type&&!$type->public&&!$type->show_in_rest&&!$type->show_ui,'private CPT');
    $check(has_action('admin_post_'.SparkSprint_Creative_Handoff::ADMIN_ACTION)&&has_action('admin_post_'.SparkSprint_Creative_Handoff::SUBMIT_ACTION),'real WP post handlers');
    $oldPost=$_POST;$oldRequest=$_REQUEST;$oldGet=$_GET;$oldMethod=$_SERVER['REQUEST_METHOD']??'GET';
    $admin=(int)get_current_user_id();$users=array();$posts=array();
    $redirect=static function($url,$status){throw new RuntimeException('SS_HANDOFF_REDIRECT:'.$status.':'.$url);};
    $die=static function(){return static function($message,$title='',$args=array()){throw new RuntimeException('SS_HANDOFF_DIE:'.(is_string($message)?$message:'WP error'));};};
    add_filter('wp_redirect',$redirect,PHP_INT_MAX,2);add_filter('wp_die_handler',$die,PHP_INT_MAX);
    $invoke=static function($action,$payload){
        $_SERVER['REQUEST_METHOD']='POST';
        $nonce=$action===SparkSprint_Creative_Handoff::SUBMIT_ACTION?$action.'_'.$payload['id']:$action;
        $_POST=wp_slash(array_merge(array('_wpnonce'=>wp_create_nonce($nonce)),$payload));$_REQUEST=$_POST;
        try{do_action('admin_post_'.$action);}catch(RuntimeException $e){
            if(strpos($e->getMessage(),'SS_HANDOFF_REDIRECT:')===0||strpos($e->getMessage(),'SS_HANDOFF_DIE:')===0)return $e->getMessage();
            throw $e;
        }
        throw new RuntimeException('Expected handler outcome');
    };
    $ok=static function($s)use($check){$check(strpos($s,'SS_HANDOFF_REDIRECT:303:')===0,'successful handler redirect');};
    $fail=static function($s)use($check){$check(strpos($s,'SS_HANDOFF_DIE:')===0,'invalid handler rejected');};
    $record=static function($id){clean_post_cache($id);return json_decode(get_post($id)->post_content,true);};
    try{
        foreach(array('sparksprint_customer','sparksprint_delivery_staff','sparksprint_delivery_staff') as $role){
            $u=wp_insert_user(array('user_login'=>'ss-handoff-'.wp_generate_password(12,false),'user_pass'=>wp_generate_password(),'role'=>$role));
            $check(!is_wp_error($u)&&$u>0,'synthetic role created');$users[]=(int)$u;
        }
        $customer=wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Synthetic handoff customer',
            'meta_input'=>array(SparkSprint_Customers::USER_META=>(string)$users[0],SparkSprint_Customers::STATUS_META=>'active')),true);
        $check(!is_wp_error($customer)&&$customer>0,'synthetic private customer');$customer=(int)$customer;$posts[]=$customer;
        $image=SparkSprint_Content::artwork_from_bytes(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jB7sAAAAASUVORK5CYII=',true));
        $variant=array('format'=>'image','title'=>'Synthetic A','caption'=>'Synthetic caption A','previews'=>array(1=>$image),
            'production_sha256'=>'','production_notes'=>'','duration_seconds'=>0,'width'=>0,'height'=>0);
        $variants=array(1=>$variant,2=>array_merge($variant,array('title'=>'Synthetic B','caption'=>'Synthetic caption B')),3=>array_merge($variant,array('title'=>'Synthetic C','caption'=>'Synthetic caption C')));
        $source=array('customer_id'=>$customer,'status'=>'approved','version'=>4,'creative_revision'=>1,'platform'=>'facebook',
            'planned_date'=>gmdate('Y-m-d',time()+3*DAY_IN_SECONDS),'sector'=>'general','channel'=>'social','variants'=>$variants,
            'brand_context'=>array('state'=>'missing','fingerprint'=>''));
        $bind=static function($s)use($users){
            $fp=SparkSprint_Content::variant_fingerprint($s,1);
            $s['customer_decision']=array('decision'=>'customer_approved','actor'=>$users[0],'variant'=>1,'creative_revision'=>$s['creative_revision'],'fingerprint'=>$fp);
            $s['approval']=array('fingerprint'=>$fp,'format_review'=>true);
            return $s;
        };
        $source=$bind($source);
        $content=wp_insert_post(wp_slash(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','post_title'=>'Synthetic approved source',
            'post_parent'=>$customer,'post_content'=>wp_json_encode($source),'meta_input'=>array(SparkSprint_Content::STATE_META=>'approved'))),true);
        $check(!is_wp_error($content)&&$content>0,'synthetic approved source');$content=(int)$content;$posts[]=$content;
        $snapshot=SparkSprint_Creative_Handoff::approved_source($content);
        $check($snapshot&&$snapshot['customer_id']===$customer&&$snapshot['creative_revision']===1,'exact approved source resolved');
        $admin_action=SparkSprint_Creative_Handoff::ADMIN_ACTION;$submit_action=SparkSprint_Creative_Handoff::SUBMIT_ACTION;
        $create=array('verb'=>'create','content_id'=>(string)$content,'assignee'=>(string)$users[1],'source_fingerprint'=>$snapshot['fingerprint'],'confirm'=>'1','note'=>'Synthetic local delivery');
        $fail($invoke($admin_action,array_merge($create,array('source_fingerprint'=>str_repeat('f',64)))));
        $ok($invoke($admin_action,$create));
        $jobs=get_posts(array('post_type'=>SparkSprint_Creative_Handoff::TYPE,'post_status'=>'private','post_parent'=>$customer,'numberposts'=>5));
        $check(count($jobs)===1,'one private handoff created');$id=(int)$jobs[0]->ID;$posts[]=$id;
        $check($record($id)['source']===$snapshot && $record($id)['assignee']===$users[1],'exact source and staff assignment persisted');
        $fail($invoke($admin_action,$create)); // No duplicate source fingerprint job.
        ob_start();$_GET=array('handoff_id'=>(string)$id);SparkSprint_Creative_Handoff::screen();$html=ob_get_clean();
        $check(strpos($html,'Handoff #'.$id)!==false&&strpos($html,$image['sha256'])!==false&&strpos($html,$image['data'])===false,'admin actual view displays metadata but never raster bytes');
        $a=$snapshot['assets'][1];
        $submit=array('id'=>(string)$id,'version'=>'1','confirm'=>'1','asset_1_format'=>$a['format'],'asset_1_sha256'=>$a['sha256'],
            'asset_1_width'=>(string)$a['width'],'asset_1_height'=>(string)$a['height'],'asset_1_bytes'=>(string)$a['bytes'],'asset_1_duration_ms'=>'0',
            'tool'=>'Synthetic media inspector','evidence'=>'Synthetic exact file report');
        wp_set_current_user($users[2]);
        $check(SparkSprint_Creative_Handoff::dedicated_staff()&&SparkSprint_Creative_Handoff::approved_source($content)===null,'staff not given broad customer source read');
        $fail($invoke($submit_action,$submit));
        wp_set_current_user($users[0]);$fail($invoke($submit_action,$submit));
        wp_set_current_user($users[1]);
        $check(strpos(SparkSprint_Creative_Handoff::staff_link(),'ss_creative_handoff=1')!==false,'real staff link');
        $fail($invoke($submit_action,array_merge($submit,array('asset_1_sha256'=>str_repeat('0',64)))));
        $ok($invoke($submit_action,$submit));
        $check($record($id)['status']==='submitted'&&$record($id)['submission']['actor']===$users[1]&&$record($id)['acceptance']===null,'matching staff evidence not automatically accepted');
        $fail($invoke($submit_action,$submit));
        $fail($invoke($admin_action,array('verb'=>'accept','id'=>(string)$id,'version'=>'2','confirm'=>'1','note'=>'Synthetic unauthorized review')));
        wp_set_current_user($admin);
        $fail($invoke($admin_action,array('verb'=>'accept','id'=>(string)$id,'version'=>'2','note'=>'Synthetic review lacks confirmation')));
        $ok($invoke($admin_action,array('verb'=>'accept','id'=>(string)$id,'version'=>'2','confirm'=>'1','note'=>'Synthetic separate review evidence')));
        $history=$record($id);
        $check($history['status']==='accepted'&&$history['acceptance']['actor']===$admin&&$history['acceptance']['review_mode']==='separate_reviewer','manual acceptance records separate reviewer');
        // New revision is a distinct exact job; old acceptance remains historical.
        $source['creative_revision']=2;$source['version']=5;$source=$bind($source);
        wp_update_post(wp_slash(array('ID'=>$content,'post_content'=>wp_json_encode($source))));
        $check(!SparkSprint_Creative_Handoff::source_current($snapshot)&&$record($id)===$history,'new creative revision holds old source without erasing historical acceptance');
        $new=SparkSprint_Creative_Handoff::approved_source($content);
        $check($new!==$snapshot&&$new['creative_revision']===2,'new exact revision source');
        $ok($invoke($admin_action,array_merge($create,array('source_fingerprint'=>$new['fingerprint']))));
        $jobs=get_posts(array('post_type'=>SparkSprint_Creative_Handoff::TYPE,'post_status'=>'private','post_parent'=>$customer,'numberposts'=>5));
        $ids=array_map(static function($p){return (int)$p->ID;},$jobs);
        $other_ids=array_values(array_diff($ids,array($id)));$newid=$other_ids[0] ?? 0;$check($newid>0,'new revision creates distinct job');$posts[]=$newid;
        wp_set_current_user($users[1]);
        $ok($invoke($submit_action,array_merge($submit,array('id'=>(string)$newid))));
        wp_set_current_user($admin);
        $source['status']='draft';$source['version']++;
        wp_update_post(wp_slash(array('ID'=>$content,'post_content'=>wp_json_encode($source))));
        $fail($invoke($admin_action,array('verb'=>'accept','id'=>(string)$newid,'version'=>'2','confirm'=>'1','note'=>'Synthetic stale approval')));
        $check($record($newid)['status']==='submitted','stale source cannot accept');
        $ok($invoke($admin_action,array('verb'=>'cancel','id'=>(string)$newid,'version'=>'2','note'=>'Synthetic stale source closure')));
        $check($record($newid)['status']==='cancelled','admin can cancel stale job without modifying source');
    }finally{
        wp_set_current_user($admin);remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_POST=$oldPost;$_REQUEST=$oldRequest;$_GET=$oldGet;$_SERVER['REQUEST_METHOD']=$oldMethod;
        foreach(array_reverse($posts) as $p)wp_delete_post($p,true);
        if(!function_exists('wp_delete_user'))require_once ABSPATH.'wp-admin/includes/user.php';
        foreach($users as $u)wp_delete_user($u);
    }
    echo "Creative handoff: $count WordPress runtime assertions passed.\n";
})();
