<?php
/** Boot the restored fictional WordPress using only the separate restored DB. */
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true')exit(2);
$temp=realpath((string)getenv('RUNNER_TEMP'));$root=realpath(__DIR__);
if(!$temp||$root!==$temp.'/ss-recovery-restored'||!is_file($root.'/wp-load.php')||!is_dir($root.'/wp-content')||file_exists($root.'/wp-config.php'))exit(3);
$config=<<<'CFG'
<?php
define('DB_NAME','sparksprint_restore_ci');
define('DB_USER','sparksprint_restore_ci');
define('DB_PASSWORD','synthetic-restore-db-only');
define('DB_HOST','127.0.0.1:3308');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
$table_prefix='ssci_';
define('WP_HOME','http://localhost.invalid');
define('WP_SITEURL','http://localhost.invalid');
define('WP_ENVIRONMENT_TYPE','local');
define('WP_HTTP_BLOCK_EXTERNAL',true);
define('DISABLE_WP_CRON',true);
define('WP_DEBUG',true);
define('WP_DEBUG_DISPLAY',false);
if(!defined('ABSPATH'))define('ABSPATH',__DIR__.'/');
require_once ABSPATH.'wp-settings.php';
CFG;
if(file_put_contents($root.'/wp-config.php',$config,LOCK_EX)===false)exit(4);
$_SERVER['DOCUMENT_ROOT']=$root;$_SERVER['HTTP_HOST']='localhost.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require $root.'/wp-load.php';
if(wp_get_environment_type()!=='local'||DB_NAME!=='sparksprint_restore_ci'||DB_HOST!=='127.0.0.1:3308'||!defined('WP_HTTP_BLOCK_EXTERNAL')||WP_HTTP_BLOCK_EXTERNAL!==true)exit(5);
$expected=json_decode((string)file_get_contents($temp.'/ss-recovery-expected.json'),true);
$evidence=json_decode((string)file_get_contents($temp.'/ss-recovery-verification.json'),true);
if(!is_array($expected)||!is_array($evidence)||empty($evidence['actual_synthetic_post_verified']))exit(6);
$admin=get_user_by('login','ss_ci_admin');if(!$admin)exit(7);wp_set_current_user($admin->ID);
if(!current_user_can('manage_options'))exit(8);
$post=get_post($expected['post_id']);
if(!$post||$post->post_status!=='private'||$post->post_title!==$expected['title']||get_stylesheet()!=='sparksprint-agency')exit(9);
$plugins=get_option('active_plugins',array());
if(!is_array($plugins)||count($plugins)!==35||!class_exists('SparkSprint_Tabler_UI')||!class_exists('SparkSprint_Portal')||!class_exists('SparkSprint_Customers')||!class_exists('SparkSprint_Content'))exit(10);
foreach(array('sparksprint_customer','sparksprint_customer_content','sparksprint_customer_monthly_reports','sparksprint_customer_asset_delivery','sparksprint_customer_hosting_evidence') as $tag)if(!shortcode_exists($tag))exit(11);
if(hash_file('sha256',$root.'/'.$expected['file_rel'])!==$expected['file_sha256'])exit(12);
$evidence['restored_wordpress_booted']=true;
$evidence['restored_active_plugins']=count($plugins);
$evidence['restored_theme']='sparksprint-agency';
$evidence['restored_shortcode_registration']=5;
$evidence['restored_application_post_verified']=true;
$evidence['note']='Fictional isolated database/file drill and restored WordPress boot. Source database not used by restored application; no production data.';
if(file_put_contents($temp.'/ss-recovery-verification.json',wp_json_encode($evidence,JSON_PRETTY_PRINT),LOCK_EX)===false)exit(13);
echo "Restored WordPress booted on separate database; 35 active plugins, theme and 5 shortcode routes registered, exact fictional record and file verified.\n";
