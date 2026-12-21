<?php
/** Only isolated CI: create public test pages with production shortcode entry points. */
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||getenv('SS_SCREENSHOT_CONTEXT')!=='disposable')exit(2);
$root=realpath((string)getenv('SS_CI_WP_ROOT'));
if(!$root||$root!==realpath(__DIR__)||!file_exists($root.'/wp-config.php'))exit(3);
$_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';
require $root.'/wp-load.php';
if(wp_get_environment_type()!=='local'||DB_NAME!=='sparksprint_ci'||WP_HOME!=='http://127.0.0.1:8088'||!WP_HTTP_BLOCK_EXTERNAL)exit(4);
$admin=get_user_by('login','ss-demo-administrator');
if(!$admin)exit(5);
wp_set_current_user($admin->ID);
$pages=array();
foreach(array('audit'=>'[sparksprint_lead_form]','consultation'=>'[sparksprint_consultation]') as $name=>$shortcode){
 $id=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'DEMO – '.$name,'post_content'=>$shortcode),true);
 if(is_wp_error($id)||!$id)throw new RuntimeException('Failed fixture: '.$name);
 $pages[$name]=(int)$id;
}
echo json_encode($pages,JSON_THROW_ON_ERROR);
