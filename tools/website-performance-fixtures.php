<?php
/** Browser-test data only. Never copy to a deployed WordPress. */
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||getenv('SS_SCREENSHOT_CONTEXT')!=='disposable')exit(2);
$root=realpath((string)getenv('SS_CI_WP_ROOT'));
if(!$root||$root!==realpath(__DIR__)||!file_exists($root.'/wp-config.php'))exit(3);
$_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';
require $root.'/wp-load.php';
if(wp_get_environment_type()!=='local'||DB_NAME!=='sparksprint_ci'||WP_HOME!=='http://127.0.0.1:8088'||!WP_HTTP_BLOCK_EXTERNAL)exit(4);
$admin=get_user_by('login','ss-demo-administrator');
if(!$admin)exit(5);
wp_set_current_user($admin->ID);
foreach(array('ok','redirect','notfound','other4xx','server','unavailable','other2xx') as $key){
    $name='ss-perf-fixture-'.$key;
    $id=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'SYNTHETIC performance '.$key,'post_name'=>$name,'post_content'=>'CI synthetic transport fixture. Never production.'),true);
    if(is_wp_error($id)||!$id||get_post_field('post_name',$id)!==$name)throw new RuntimeException('Cannot seed synthetic performance page '.$key);
}
echo "Seeded synthetic performance transport fixtures; no live website access.\n";
