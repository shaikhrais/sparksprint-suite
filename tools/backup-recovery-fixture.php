<?php
/** Disposable CI only: generate actual encrypted archive using the native backup handler. */
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true')exit(2);
$root=realpath((string)getenv('SS_CI_WP_ROOT'));$temp=realpath((string)getenv('RUNNER_TEMP'));
if(!$root||!$temp||$root!==$temp.'/wordpress'||realpath(__DIR__)!==$root||!is_file($root.'/wp-config.php'))exit(3);
$_SERVER['DOCUMENT_ROOT']=$root;$_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_URI']='/wp-admin/admin-post.php';$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTPS']='on';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
ini_set('display_errors','stderr');
require $root.'/wp-load.php';
if(wp_get_environment_type()!=='local'||DB_NAME!=='sparksprint_ci'||DB_HOST!=='127.0.0.1:3307'||!defined('WP_HTTP_BLOCK_EXTERNAL')||WP_HTTP_BLOCK_EXTERNAL!==true||!is_ssl())exit(4);
$admin=get_user_by('login','ss_ci_admin');if(!$admin)exit(5);wp_set_current_user($admin->ID);
if(!current_user_can('manage_options')||!class_exists('SparkSprint_Backup'))exit(6);
$sentinel='FICTIONAL SparkSprint recovery evidence '.wp_generate_uuid4();
$post=wp_insert_post(array('post_title'=>$sentinel,'post_type'=>'post','post_status'=>'private','post_content'=>'Recovery drill fictional content'),true);
if(!$post||is_wp_error($post))exit(7);
$file=WP_CONTENT_DIR.'/uploads/ss-recovery-fixture.txt';
if(!is_dir(dirname($file)))wp_mkdir_p(dirname($file));
if(file_exists($file)||file_put_contents($file,$sentinel,LOCK_EX)!==strlen($sentinel))exit(8);
$expected=array('post_id'=>(int)$post,'title'=>$sentinel,'file_sha256'=>hash_file('sha256',$file),'file_rel'=>'wp-content/uploads/ss-recovery-fixture.txt');
if(file_put_contents($temp.'/ss-recovery-expected.json',wp_json_encode($expected),LOCK_EX)===false)exit(9);
$_POST=array('_wpnonce'=>wp_create_nonce(SparkSprint_Backup::ACTION),'archive_password'=>'synthetic-recovery-fixture-password-only','job'=>bin2hex(random_bytes(16)));
$_REQUEST=$_POST;
SparkSprint_Backup::download(); // Expected binary stream then exit; no retained copy.
exit(10);
