<?php
/** Run only from existing isolated Content WP smoke suite. */
if(!defined('ABSPATH'))return;
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true
    ||wp_get_environment_type()!=='local'||wp_parse_url(home_url('/'),PHP_URL_HOST)!=='localhost.invalid'
    ||!defined('WP_HTTP_BLOCK_EXTERNAL')||WP_HTTP_BLOCK_EXTERNAL!==true||!current_user_can('manage_options'))throw new RuntimeException('Disposable local WordPress required.');
(static function(){
    $c='SparkSprint_Manual_Social_Readiness';$check=static function($ok,$message){if(!$ok)throw new RuntimeException('Preflight: '.$message);echo "PASS Preflight: $message\n";};
    $check(class_exists($c)&&has_action('admin_post_'.$c::ACTION)&&is_callable(array('SparkSprint_Integrations','client_readiness')),'module and canonical account evidence available');
    $c::register(); // Disposable runner activates plugins after init.
    $admin=(int)get_current_user_id();$posts=array();$users=array();$oldPost=$_POST;$oldRequest=$_REQUEST;$oldMethod=$_SERVER['REQUEST_METHOD']??'GET';
    $redirect=static function($url,$status){throw new RuntimeException('SS_PREFLIGHT_REDIRECT:'.$status.':'.$url);};
    $die=static function(){return static function($message){throw new RuntimeException('SS_PREFLIGHT_DENIED:'.(is_string($message)?$message:'WP error'));};};
    add_filter('wp_redirect',$redirect,PHP_INT_MAX,2);add_filter('wp_die_handler',$die,PHP_INT_MAX);
    $invoke=static function($payload,$nonce=null)use($c){
        $_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash(array_merge(array('_wpnonce'=>$nonce??wp_create_nonce($c::ACTION)),$payload));$_REQUEST=$_POST;
        try{do_action('admin_post_'.$c::ACTION);}catch(RuntimeException $e){if(strpos($e->getMessage(),'SS_PREFLIGHT_REDIRECT:')===0||strpos($e->getMessage(),'SS_PREFLIGHT_DENIED:')===0)return $e->getMessage();throw $e;}
        throw new RuntimeException('Expected preflight terminal response.');
    };
    $ok=static function($message)use(&$posts,$check){$check(strpos($message,'SS_PREFLIGHT_REDIRECT:303:')===0,'receipt saved');$url=substr($message,strlen('SS_PREFLIGHT_REDIRECT:303:'));parse_str((string)parse_url($url,PHP_URL_QUERY),$query);$id=(int)($query['receipt']??0);$check($id>0,'receipt ID');$posts[]=$id;return $id;};
    $deny=static function($message)use($check){$check(strpos($message,'SS_PREFLIGHT_DENIED:')===0,'unauthorized or invalid request denied');};
    $save=static function($p)use(&$posts,$check){$id=wp_insert_post(wp_slash($p),true);$check(!is_wp_error($id)&&$id>0,'synthetic private record');$posts[]=(int)$id;return (int)$id;};
    try{
        for($i=0;$i<2;$i++){$u=wp_insert_user(array('user_login'=>'ss-preflight-'.wp_generate_password(12,false),'user_pass'=>wp_generate_password(),'role'=>'sparksprint_customer'));$check(!is_wp_error($u)&&$u>0,'synthetic customer user');$users[]=(int)$u;}
        $businesses=array();foreach($users as $i=>$u)$businesses[]=$save(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Synthetic preflight customer '.$i,'meta_input'=>array(SparkSprint_Customers::USER_META=>(string)$u,SparkSprint_Customers::STATUS_META=>'active')));
        $red=base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAKElEQVR4nO3NMQEAAAjDMMC/ZzDBvlRA01vZJvwHAAAAAAAAAAAAbx2jxAE/i2AjOgAAAABJRU5ErkJggg==',true);
        // Use the already validated blue fixture from Content runtime (literal kept exact).
        $blue=base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAKElEQVR4nO3NMQEAAAjDsIF/z2ACvlRAU8nks369AwAAAAAAAAAAgMMWocYBP7wfsd0AAAAASUVORK5CYII=',true);
        $a=SparkSprint_Content::artwork_from_bytes($red);$b=SparkSprint_Content::artwork_from_bytes($blue);
        $base=array('production_sha256'=>'','production_notes'=>'','duration_seconds'=>0,'width'=>0,'height'=>0);
        $variants=array(1=>array('format'=>'image','title'=>'Synthetic red','caption'=>'Caption one','previews'=>array(1=>$a))+$base,
            2=>array('format'=>'carousel','title'=>'Synthetic ordered','caption'=>'Caption two','previews'=>array(1=>$a,2=>$b))+$base,
            3=>array('format'=>'image','title'=>'Synthetic blue','caption'=>'Caption three','previews'=>array(1=>$b))+$base);
        $date=gmdate('Y-m-d',time()+3*DAY_IN_SECONDS);$utc=$date.'T12:00';
        $d=array('customer_id'=>$businesses[0],'status'=>'approved','version'=>4,'creative_revision'=>1,'platform'=>'facebook','planned_date'=>$date,'sector'=>'general','channel'=>'social','variants'=>$variants,'brand_context'=>array('state'=>'missing','fingerprint'=>''));
        $fp=SparkSprint_Content::variant_fingerprint($d,2);
        $d['customer_decision']=array('decision'=>'customer_approved','actor'=>$users[0],'variant'=>2,'creative_revision'=>1,'fingerprint'=>$fp);
        $d['approval']=array('fingerprint'=>$fp,'format_review'=>true);
        $content=$save(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','post_parent'=>$businesses[0],'post_title'=>'Synthetic social creative','post_content'=>wp_json_encode($d),'meta_input'=>array(SparkSprint_Content::STATE_META=>'approved')));
        $check(SparkSprint_Creative_Handoff::approved_source($content)!==null,'exact creative approved source');
        $account=array('provider'=>'facebook','status'=>'manual_verified','asset_id'=>'SYNTHETIC-PAGE-A','scope'=>'content','confirmed'=>'1','mapped_confirmed'=>'1','owner_confirmed'=>'1','expires_on'=>gmdate('Y-m-d',time()+10*DAY_IN_SECONDS),'evidence_ref'=>'Synthetic manual verification');
        $check(SparkSprint_Integration_Evidence::save_client($businesses[1],$account,0),'Other customer account fixture saved');
        $check($c::snapshot($content,$utc)===null,'Other customer account cannot authorize preflight');
        $check(SparkSprint_Integration_Evidence::save_client($businesses[0],array_merge($account,array('scope'=>'read_only')),0),'Read-only fixture saved');
        $check($c::snapshot($content,$utc)===null,'Read-only cannot imply content permission');
        $check(SparkSprint_Integration_Evidence::save_client($businesses[0],array_merge($account,array('expires_on'=>gmdate('Y-m-d',time()+DAY_IN_SECONDS))),1),'Short expiry fixture saved');
        $check($c::snapshot($content,$utc)===null,'Future planned time beyond expiry blocked');
        $check(SparkSprint_Integration_Evidence::save_client($businesses[0],$account,2),'Exact current content permission saved');
        $s=$c::snapshot($content,$utc);$check($s&&$s['account']['asset_id']==='SYNTHETIC-PAGE-A'&&$s['content_version']===4,'Current exact source and permission snapshot');
        $payload=array('content_id'=>(string)$content,'planned_utc'=>$utc,'snapshot_digest'=>hash('sha256',wp_json_encode($s)),'format_confirm'=>'1','permission_confirm'=>'1','plan_confirm'=>'1','format_ref'=>'Synthetic manual format reference','permission_ref'=>'Synthetic manual permission reference','plan_ref'=>'Synthetic planning review');
        wp_set_current_user($users[0]);$deny($invoke($payload));$check($c::snapshot($content,$utc)===null,'Customer cannot access private preflight');wp_set_current_user($users[1]);$deny($invoke($payload));wp_set_current_user($admin);
        $deny($invoke($payload,'bad-nonce'));$deny($invoke(array_merge($payload,array('plan_confirm'=>'0'))));$deny($invoke(array_merge($payload,array('snapshot_digest'=>str_repeat('a',64)))));
        $receipt=$ok($invoke($payload));$deny($invoke($payload));
        $rd=json_decode(get_post($receipt)->post_content,true);$check($rd['kind']==='manual-readiness-only'&&$rd['snapshot']===$s&&$c::current($receipt),'Immutable review exact tuple and currentness');
        $check(json_decode(get_post($content)->post_content,true)===$d,'Original content and status unchanged');
        $check(SparkSprint_Integration_Evidence::save_client($businesses[0],$account,3),'New evidence revision recorded');
        $check(!$c::current($receipt),'Prior receipt stale after account revision');
        $fresh=$c::snapshot($content,$utc);$check($fresh!==null,'Fresh preflight possible');
        $scheduled=$d;$scheduled['status']='scheduled';$scheduled['version']=5;
        $scheduled['schedule']=array('at_utc'=>$date.' 12:00:00','asset_id'=>$fresh['account']['asset_id'],'connection_checked_utc'=>$fresh['account']['checked_utc'],'connection_revision'=>$fresh['account']['revision'],'connection_evidence_fingerprint'=>$fresh['account']['fingerprint'],'connection_expires_on'=>$fresh['account']['expires_on'],'fingerprint'=>$fp);
        wp_update_post(wp_slash(array('ID'=>$content,'post_content'=>wp_json_encode($scheduled))));
        $check($c::snapshot($content,$date.'T13:00')===null&&$c::snapshot($content,$utc)!==null,'Existing exact schedule time required; no scheduling mutation');
        $scheduled['status']='draft';$scheduled['version']=6;wp_update_post(wp_slash(array('ID'=>$content,'post_content'=>wp_json_encode($scheduled))));
        $check($c::snapshot($content,$utc)===null,'Unapproved revised content blocked');
        $type=get_post_type_object($c::TYPE);$check($type&&!$type->public&&!$type->show_in_rest&&!$type->can_export&&!$type->publicly_queryable,'private nonexportable storage');
    }finally{
        wp_set_current_user($admin);remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_POST=$oldPost;$_REQUEST=$oldRequest;$_SERVER['REQUEST_METHOD']=$oldMethod;
        foreach(array_reverse($posts) as $p)wp_delete_post($p,true);
        require_once ABSPATH.'wp-admin/includes/user.php';foreach($users as $u)wp_delete_user($u);
    }
})();
