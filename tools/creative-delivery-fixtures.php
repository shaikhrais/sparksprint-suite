<?php
/** Disposable HTTP fixture only; creates fictional approved carousel and accepted handoff, not a released delivery. */
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||getenv('SS_SCREENSHOT_CONTEXT')!=='disposable')exit(2);
$root=realpath((string)getenv('SS_CI_WP_ROOT'));if(!$root||$root!==realpath(__DIR__)||!is_file($root.'/wp-config.php'))exit(3);
$_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';require $root.'/wp-load.php';
if(wp_get_environment_type()!=='local'||DB_NAME!=='sparksprint_ci'||WP_HOME!=='http://127.0.0.1:8088'||!defined('WP_HTTP_BLOCK_EXTERNAL')||WP_HTTP_BLOCK_EXTERNAL!==true)exit(4);
$f=json_decode(file_get_contents((string)getenv('SS_ARTWORK_FIXTURES')),true);
$admin=get_user_by('login',$f['admin']??'');$staff=get_user_by('login','ss-demo-delivery');
$password=(string)getenv('SS_SCREENSHOT_PASSWORD');
if(!$admin||!$staff||strlen($password)<20||!class_exists('SparkSprint_Creative_Delivery')||!SparkSprint_Creative_Delivery::decoder_available())exit(5);
wp_set_current_user($admin->ID);add_filter('pre_wp_mail',static function(){return true;});
$delivery_users=array();$delivery_business=array();
foreach(array('ss-delivery-alpha','ss-delivery-beta') as $login){
    $uid=wp_insert_user(array('user_login'=>$login,'user_pass'=>$password,'user_email'=>$login.'@example.invalid','role'=>'sparksprint_customer'));
    if(!$uid||is_wp_error($uid))throw new RuntimeException('Synthetic delivery customer account failed');
    $b=wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Fictional independent delivery '.$login,
        'meta_input'=>array(SparkSprint_Customers::USER_META=>(string)$uid,SparkSprint_Customers::STATUS_META=>'active')),true);
    if(!$b||is_wp_error($b))throw new RuntimeException('Synthetic delivery profile failed');
    $delivery_users[]=(int)$uid;$delivery_business[]=(int)$b;
}
$alpha=get_user_by('id',$delivery_users[0]);$business=$delivery_business[0];
$raw=array(1=>base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAKElEQVR4nO3NMQEAAAjDMMC/ZzDBvlRA01vZJvwHAAAAAAAAAAAAbx2jxAE/i2AjOgAAAABJRU5ErkJggg==',true),
    2=>base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAKUlEQVR4nO3NMQEAAAjDsIF/z2ACvlRAU8nks369AwAAAAAAAAAAgMMWocYBP7wfsd0AAAAASUVORK5CYII=',true));
$a=SparkSprint_Content::artwork_from_bytes($raw[1]);$b=SparkSprint_Content::artwork_from_bytes($raw[2]);
$base=array('production_sha256'=>'','production_notes'=>'','duration_seconds'=>0,'width'=>0,'height'=>0);
$variants=array(1=>array('format'=>'image','title'=>'Synthetic image A','caption'=>'Fictional A','previews'=>array(1=>$a))+$base,
    2=>array('format'=>'carousel','title'=>'Synthetic carousel','caption'=>'Fictional B','previews'=>array(1=>$a,2=>$b))+$base,
    3=>array('format'=>'image','title'=>'Synthetic image C','caption'=>'Fictional C','previews'=>array(1=>$b))+$base);
$source=array('customer_id'=>$business,'status'=>'approved','version'=>4,'creative_revision'=>1,'platform'=>'facebook',
    'planned_date'=>$f['month'].'-25','sector'=>'general','channel'=>'social','body'=>'Fictional delivery source','variants'=>$variants,
    'brand_context'=>array('state'=>'missing','fingerprint'=>''));
$fp=SparkSprint_Content::variant_fingerprint($source,2);
$source['customer_decision']=array('decision'=>'customer_approved','actor'=>(int)$alpha->ID,'variant'=>2,'creative_revision'=>1,'fingerprint'=>$fp);
$source['approval']=array('fingerprint'=>$fp,'format_review'=>true);
$id=wp_insert_post(wp_slash(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','post_parent'=>$business,
    'post_title'=>'FICTIONAL browser raster delivery','post_content'=>wp_json_encode($source),'meta_input'=>array(SparkSprint_Content::STATE_META=>'approved'))),true);
if(!$id||is_wp_error($id))throw new RuntimeException('Synthetic content creation failed');
$stamp=SparkSprint_Creative_Handoff::approved_source((int)$id);if(!$stamp)throw new RuntimeException('Source fixture not current');
$entries=array();foreach($stamp['assets'] as $i=>$v)$entries[$i]=array('format'=>$v['format'],'sha256'=>$v['sha256'],'width'=>$v['width'],'height'=>$v['height'],'bytes'=>$v['bytes'],'duration_ms'=>0);
$reported=SparkSprint_Creative_Handoff::normalize_submission($stamp,$entries,'Synthetic report','Synthetic media inspector');
$handoff=array('version'=>3,'status'=>'accepted','source'=>$stamp,'assignee'=>(int)$staff->ID,'note'=>'Synthetic delivery fixture',
    'submission'=>array('actor'=>(int)$staff->ID,'at_utc'=>current_time('mysql',true),'reported'=>$reported),
    'acceptance'=>array('actor'=>(int)$admin->ID,'at_utc'=>current_time('mysql',true),'reference'=>'Synthetic evidence','fingerprint'=>$fp,
        'review_mode'=>'separate_reviewer','submission_sha256'=>hash('sha256',wp_json_encode($reported))),'history'=>array());
$job=wp_insert_post(wp_slash(array('post_type'=>SparkSprint_Creative_Handoff::TYPE,'post_status'=>'private','post_parent'=>$business,'post_title'=>'Fictional delivery handoff',
    'post_content'=>wp_json_encode($handoff),'meta_input'=>array(SparkSprint_Creative_Handoff::ASSIGNEE_META=>(string)$staff->ID,
        SparkSprint_Creative_Handoff::KEY_META=>SparkSprint_Creative_Handoff::source_key($stamp)))),true);
if(!$job||is_wp_error($job))throw new RuntimeException('Synthetic handoff creation failed');
echo json_encode(array('customer_login'=>'ss-delivery-alpha','other_login'=>'ss-delivery-beta','handoff_id'=>(int)$job,'content_id'=>(int)$id,'assets'=>array_values(array_map(static function($x){return array('sha256'=>hash('sha256',$x),'base64'=>base64_encode($x));},$raw))),JSON_THROW_ON_ERROR);
