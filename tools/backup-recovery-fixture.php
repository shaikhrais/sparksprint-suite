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
// Capture the exact active set from the independently validated synthetic installation.
$active_plugins=get_option('active_plugins',array());
if(!is_array($active_plugins)||count($active_plugins)!==37||!in_array('wp-consent-api/wp-consent-api.php',$active_plugins,true)||!in_array('sparksprint-consent-manager/sparksprint-consent-manager.php',$active_plugins,true))throw new RuntimeException('Expected 36 modules plus official Consent API before backup');
sort($active_plugins,SORT_STRING);$expected['active_plugins']=$active_plugins;
// Exercise actual retained encrypted contract bytes using the independently supplied
// disposable key. Never print it or include it in the archive/package artifact.
if(!defined('SPARKSPRINT_CONTRACT_STORAGE_KEY')||!\SparkSprint\Contracts\PdfDrafts::ready()||!\SparkSprint\Contracts\PdfSigner::ready())exit(14);
$drafts=get_posts(['post_type'=>'ss_contract_pdf','post_status'=>'private','numberposts'=>20,'fields'=>'ids','orderby'=>'ID','order'=>'DESC']);
foreach($drafts as $id){$d=\SparkSprint\Contracts\PdfDrafts::load((int)$id);if($d){$expected['contract_draft']=['id'=>(int)$id,'source_sha256'=>hash('sha256',$d['source']),'layout_sha256'=>$d['manifest']['layout_sha256']];break;}}
$executions=get_posts(['post_type'=>'ss_pdf_execution','post_status'=>'private','numberposts'=>20,'fields'=>'ids','orderby'=>'ID','order'=>'DESC']);
foreach($executions as $id){$d=\SparkSprint\Contracts\PdfSigner::signed_copy((int)$id);if($d){$expected['contract_execution']=['id'=>(int)$id,'signed_sha256'=>hash('sha256',$d['pdf']),'audit_sha256'=>hash('sha256',$d['json'])];break;}}
if(empty($expected['contract_draft'])||empty($expected['contract_execution']))exit(15);
$key_file=$temp.'/ss-contract-key-recovery';
if(file_exists($key_file))exit(16);$old_umask=umask(0077);
$stored=file_put_contents($key_file,SPARKSPRINT_CONTRACT_STORAGE_KEY,LOCK_EX);umask($old_umask);
if($stored===false||!chmod($key_file,0600))exit(16);
if(file_put_contents($temp.'/ss-recovery-expected.json',wp_json_encode($expected),LOCK_EX)===false)exit(9);
$_POST=array('_wpnonce'=>wp_create_nonce(SparkSprint_Backup::ACTION),'archive_password'=>'synthetic-recovery-fixture-password-only','job'=>bin2hex(random_bytes(16)));
$_REQUEST=$_POST;
SparkSprint_Backup::download(); // Expected binary stream then exit; no retained copy.
exit(10);
