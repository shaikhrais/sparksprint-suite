<?php
/** Included separately by disposable Content WP smoke suite; no production execution. */
if(!defined('ABSPATH'))return;
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true
    ||wp_get_environment_type()!=='local'||wp_parse_url(home_url('/'),PHP_URL_HOST)!=='localhost.invalid'
    ||!defined('WP_HTTP_BLOCK_EXTERNAL')||WP_HTTP_BLOCK_EXTERNAL!==true||!current_user_can('manage_options'))throw new RuntimeException('Disposable local WordPress required.');
(static function(){
    $c='SparkSprint_Editorial_Planning';$check=static function($ok,$message){if(!$ok)throw new RuntimeException('Editorial: '.$message);echo "PASS Editorial: $message\n";};
    $check(class_exists($c)&&has_action('admin_post_'.$c::ACTION),'module route registered');
    $c::register(); // Disposable activation occurs after the init hook.
    $admin=(int)get_current_user_id();$posts=array();$users=array();$oldPost=$_POST;$oldRequest=$_REQUEST;$oldMethod=$_SERVER['REQUEST_METHOD']??'GET';
    $redirect=static function($url,$status){throw new RuntimeException('SS_EDITORIAL_REDIRECT:'.$status.':'.$url);};
    $die=static function(){return static function($message){throw new RuntimeException('SS_EDITORIAL_DENIED:'.(is_string($message)?$message:'WP error'));};};
    add_filter('wp_redirect',$redirect,PHP_INT_MAX,2);add_filter('wp_die_handler',$die,PHP_INT_MAX);
    $invoke=static function($payload,$nonce=null)use($c){
        $_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash(array_merge(array('_wpnonce'=>$nonce??wp_create_nonce($c::ACTION)),$payload));$_REQUEST=$_POST;
        try{do_action('admin_post_'.$c::ACTION);}catch(RuntimeException $e){if(strpos($e->getMessage(),'SS_EDITORIAL_REDIRECT:')===0||strpos($e->getMessage(),'SS_EDITORIAL_DENIED:')===0)return $e->getMessage();throw $e;}
        throw new RuntimeException('Expected editorial terminal response.');
    };
    $ok=static function($message)use(&$posts,$check){$check(strpos($message,'SS_EDITORIAL_REDIRECT:303:')===0,'save redirect');$url=substr($message,strlen('SS_EDITORIAL_REDIRECT:303:'));parse_str((string)parse_url($url,PHP_URL_QUERY),$query);$id=(int)($query['edit']??0);$check($id>0,'saved revision ID');$posts[]=$id;return $id;};
    $deny=static function($message)use($check){$check(strpos($message,'SS_EDITORIAL_DENIED:')===0,'unauthorized or invalid action denied');};
    $save=static function($p)use(&$posts,$check){$id=wp_insert_post(wp_slash($p),true);$check(!is_wp_error($id)&&$id>0,'synthetic isolated fixture saved');$posts[]=(int)$id;return (int)$id;};
    try{
        for($i=0;$i<2;$i++){$u=wp_insert_user(array('user_login'=>'ss-editorial-'.wp_generate_password(12,false),'user_pass'=>wp_generate_password(),'role'=>'sparksprint_customer'));$check(!is_wp_error($u)&&$u>0,'synthetic customer user');$users[]=(int)$u;}
        $businesses=array();foreach($users as $i=>$u)$businesses[]=$save(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Synthetic editorial customer '.$i,'meta_input'=>array(SparkSprint_Customers::USER_META=>(string)$u,SparkSprint_Customers::STATUS_META=>'active')));
        $content=$save(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','post_parent'=>$businesses[0],'post_title'=>'Synthetic linked content','post_content'=>wp_json_encode(array('customer_id'=>$businesses[0],'version'=>1,'status'=>'draft'))));
        $payload=array('verb'=>'draft','base'=>'','create_token'=>wp_generate_uuid4(),'customer_id'=>(string)$businesses[0],'content_id'=>(string)$content,'topic'=>'Synthetic editorial topic','format'=>'blog','objective'=>'Synthetic objective','audience'=>'Synthetic audience','copy'=>'Fictional sample copy','claim_mode'=>'none','claims_note'=>'No factual claims; isolated fixture','accessibility'=>'Text only','rights_mode'=>'no-visual','rights_note'=>'No visual planned');
        wp_set_current_user($users[0]);$deny($invoke($payload));wp_set_current_user($users[1]);$deny($invoke($payload));wp_set_current_user($admin);
        $deny($invoke($payload,'bad nonce'));
        $deny($invoke(array_merge($payload,array('customer_id'=>(string)$businesses[1]))));
        $draft=$ok($invoke($payload));$deny($invoke($payload));
        $d=json_decode(get_post($draft)->post_content,true);$check($d['state']==='draft'&&$d['version']===1&&$d['customer_id']===$businesses[0]&&$d['content_link']['id']===$content,'draft linked to exact customer and content');
        $review=array('verb'=>'ready','base'=>(string)$draft,'confirm'=>'1','review_note'=>'Synthetic exact saved draft review');
        $deny($invoke(array_merge($review,array('confirm'=>'0'))));
        $ready=$ok($invoke($review));$deny($invoke($review));
        $rd=json_decode(get_post($ready)->post_content,true);$check($rd['state']==='ready'&&$rd['version']===2&&$rd['review']['reviewed_version']===$draft&&$rd['review']['reviewed_by']===$admin&&$rd['brief']===$d['brief'],'review is immutable exact draft, not publication');
        $deny($invoke(array_merge($payload,array('base'=>(string)$draft))));
        $new=$ok($invoke(array_merge($payload,array('base'=>(string)$ready,'copy'=>'Revised synthetic copy'))));
        $nd=json_decode(get_post($new)->post_content,true);$check($nd['state']==='draft'&&$nd['version']===3&&$nd['review']===null,'edits create fresh draft, prior readiness remains historical');
        wp_update_post(wp_slash(array('ID'=>$content,'post_content'=>wp_json_encode(array('customer_id'=>$businesses[0],'version'=>2,'status'=>'draft')))));
        $deny($invoke(array_merge($review,array('base'=>(string)$new))));
        $type=get_post_type_object($c::TYPE);$check($type&&!$type->public&&!$type->show_in_rest&&!$type->can_export&&!$type->publicly_queryable,'brief storage nonpublic and nonexportable');
    }finally{
        wp_set_current_user($admin);remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_POST=$oldPost;$_REQUEST=$oldRequest;$_SERVER['REQUEST_METHOD']=$oldMethod;
        foreach(array_reverse($posts) as $p)wp_delete_post($p,true);
        require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $u)wp_delete_user($u);
    }
})();
