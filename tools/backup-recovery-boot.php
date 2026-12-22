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
if(!is_array($plugins)||count($plugins)!==37||!class_exists('SparkSprint_Tabler_UI')||!class_exists('SparkSprint_Portal')||!class_exists('SparkSprint_Customers')||!class_exists('SparkSprint_Content'))exit(10);
sort($plugins,SORT_STRING);
if(!isset($expected['active_plugins'])||$plugins!==$expected['active_plugins']||!class_exists('SSCM_Local')||!function_exists('wp_has_consent'))throw new RuntimeException('Restored active plugin set or consent dependency differs from verified source');
foreach(array('sparksprint_customer','sparksprint_customer_content','sparksprint_customer_monthly_reports','sparksprint_customer_asset_delivery','sparksprint_customer_hosting_evidence') as $tag)if(!shortcode_exists($tag))exit(11);
if(hash_file('sha256',$root.'/'.$expected['file_rel'])!==$expected['file_sha256'])exit(12);
// The restored database is independent. First verify that encrypted records are
// opaque without their separate synthetic storage key, then recover exact bytes.
if(defined('SPARKSPRINT_CONTRACT_STORAGE_KEY')||\SparkSprint\Contracts\PdfDrafts::ready()||\SparkSprint\Contracts\PdfDrafts::load($expected['contract_draft']['id'])!==null)exit(14);
$key_file=$temp.'/ss-contract-key-recovery';$key=file_get_contents($key_file);
if(!is_string($key)||strlen((string)base64_decode($key,true))!==32||!unlink($key_file))exit(15);
define('SPARKSPRINT_CONTRACT_STORAGE_KEY',$key);unset($key);
define('SPARKSPRINT_CONTRACT_PDF_TEST_SIGNING',true);
$draft=\SparkSprint\Contracts\PdfDrafts::load((int)$expected['contract_draft']['id']);
$copy=\SparkSprint\Contracts\PdfSigner::signed_copy((int)$expected['contract_execution']['id']);
if(!$draft||!$copy||!hash_equals($expected['contract_draft']['source_sha256'],hash('sha256',$draft['source']))||
    !hash_equals($expected['contract_draft']['layout_sha256'],$draft['manifest']['layout_sha256'])||
    !hash_equals($expected['contract_execution']['signed_sha256'],hash('sha256',$copy['pdf']))||
    !hash_equals($expected['contract_execution']['audit_sha256'],hash('sha256',$copy['json'])))exit(16);
$evidence['restored_contract_draft_and_execution_verified']=true;
$evidence['contract_storage_key_recovered_separately']=true;

$evidence['restored_wordpress_booted']=true;
$evidence['restored_active_plugins']=count($plugins);
$evidence['restored_theme']='sparksprint-agency';
$evidence['restored_shortcode_registration']=5;
$evidence['restored_application_post_verified']=true;
$evidence['note']='Fictional isolated database/file drill and restored WordPress boot. Source database not used by restored application; no production data.';
if(file_put_contents($temp.'/ss-recovery-verification.json',wp_json_encode($evidence,JSON_PRETTY_PRINT),LOCK_EX)===false)exit(13);
echo "Restored WordPress booted on separate database; 37 active plugins (36 modules and official Consent API), theme and 5 shortcode routes registered, exact fictional record and file verified.\n";
