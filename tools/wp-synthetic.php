<?php
/** Run only against the disposable GitHub Actions MariaDB and fresh WordPress core. */
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true') { exit(2); }
$root = realpath((string)getenv('SS_CI_WP_ROOT'));
if (!$root || $root !== realpath(__DIR__) || file_exists($root.'/wp-config.php')) { exit(3); }
$cfg = <<<'CFG'
<?php
define('DB_NAME','sparksprint_ci');
define('DB_USER','sparksprint_ci');
define('DB_PASSWORD','synthetic-ci-db-only');
define('DB_HOST','127.0.0.1:3307');
define('DB_CHARSET','utf8mb4');
define('DB_COLLATE','');
$table_prefix='ssci_';
define('WP_HOME','http://localhost.invalid');
define('WP_SITEURL','http://localhost.invalid');
define('WP_ENVIRONMENT_TYPE','local');
define('WP_HTTP_BLOCK_EXTERNAL',true);
define('DISABLE_WP_CRON',true);
define('SPARKSPRINT_CONTRACT_PDF_TEST_SIGNING',true);
define('WP_DEBUG',true);
define('WP_DEBUG_DISPLAY',true);
if(!defined('ABSPATH')) define('ABSPATH',__DIR__.'/');
require_once ABSPATH.'wp-settings.php';
CFG;
$cfg=str_replace("define('WP_ENVIRONMENT_TYPE','local');","define('WP_ENVIRONMENT_TYPE','local');\ndefine('SPARKSPRINT_CONTRACT_STORAGE_KEY','".base64_encode(random_bytes(32))."');",$cfg);
if (false === file_put_contents($root.'/wp-config.php',$cfg,LOCK_EX)) { exit(4); }
$_SERVER['HTTP_HOST']='localhost.invalid'; $_SERVER['REQUEST_URI']='/'; $_SERVER['REQUEST_METHOD']='GET'; $_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
define('SPARKSPRINT_SYNTHETIC_CI',true);
define('WP_INSTALLING',true);
define('WP_ADMIN',true);
require $root.'/wp-load.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
add_filter('pre_wp_mail',static function(){return true;});
$installation=wp_install('SparkSprint CI','ss_ci_admin','test@example.invalid',false,'','synthetic-ci-admin-only');
wp_installing(false);
wp_set_current_user((int)$installation['user_id']);
$dependency=activate_plugin('wp-consent-api/wp-consent-api.php','',false,false);
if(is_wp_error($dependency)||!is_plugin_active('wp-consent-api/wp-consent-api.php'))throw new RuntimeException('Official WP Consent API dependency failed activation');
$expected=array('erp-master','analytics','consent-manager','audit','backup','booking','campaigns','commerce','content','customers','integrations','leads','mail','manager','notifications','partners','portal','projects','proposals','reporting','sales','seo','services','subscriptions','support','team','visitors','voip','website-manager','workflows','kanban','email-automation','messaging','meta-leads','role-dashboards','contracts');
foreach($expected as $module){
  $slug='sparksprint-'.$module;
  $file=$slug.'/'.$slug.'.php';
  if(!file_exists(WP_PLUGIN_DIR.'/'.$file)){throw new RuntimeException('Missing module: '.$slug);}
  $r=activate_plugin($file,'',false,false);
  if(is_wp_error($r)){throw new RuntimeException($slug.' activation failed: '.$r->get_error_code());}
  if(!is_plugin_active($file)){throw new RuntimeException($slug.' was not activated');}
  echo "Activated $slug\n";
}
$failures=array(); $passed=0;
foreach($expected as $module){
  if($module==='consent-manager')continue; // verify in a fresh process with the official Consent API.
  wp_set_current_user((int)$installation['user_id']);
  $test=WP_PLUGIN_DIR.'/sparksprint-'.$module.'/tests/wp-smoke.php';
  try {
    if(!file_exists($test)){throw new RuntimeException("Missing runtime smoke: $module");}
    (static function($file){require $file;})($test);
    ++$passed; echo "Smoke check: $module\n";
  } catch(Throwable $e) {
    $failures[]=$module;
    fwrite(STDERR,"Smoke failure: $module: ".$e->getMessage()."\n");
  }
}
$theme=wp_get_theme('sparksprint-agency');
if(!$theme->exists()){throw new RuntimeException('Custom theme not registered');}
switch_theme('sparksprint-agency');
if(get_stylesheet()!=='sparksprint-agency'){throw new RuntimeException('Theme activation failed');}
echo "Synthetic runtime results: $passed/".count($expected)." smoke suites passed. Failures: ".implode(', ',$failures)."\n";
if($failures || $passed !== count($expected)-1) exit(1);
echo "Synthetic WordPress: 36 module activations, 35 runtime smoke files and theme registration verified; consent runtime deferred to fresh process.\n";
