<?php
/**
 * Pure local PHP tests with synthetic WordPress functions, no site access.
 * Run separately: php -n tests/local-logic.php
 */
define('ABSPATH', __DIR__ . '/fake-wp/');
define('SPARKSPRINT_MANAGER_ALLOW_STAGING_INSTALL', true);
define('SPARKSPRINT_MANAGER_STAGING_HOST','staging.example.test');
define('WP_PLUGIN_DIR', sys_get_temp_dir() . '/ss-manager-test-no-plugins');
$GLOBALS['ss_env']='production';
$GLOBALS['ss_ssl']=true;
$GLOBALS['ss_multi']=false;
$GLOBALS['ss_caps']=true;
$GLOBALS['ss_mods']=true;
$GLOBALS['ss_home']='https://staging.example.test/';
$GLOBALS['ss_site']='https://staging.example.test/';
$GLOBALS['ss_lock']=false;
function add_action($a,$b) {}
function is_multisite() { return $GLOBALS['ss_multi']; }
function is_ssl() { return $GLOBALS['ss_ssl']; }
function wp_get_environment_type() { return $GLOBALS['ss_env']; }
function current_user_can($cap) { return $GLOBALS['ss_caps']; }
function wp_is_file_mod_allowed($ctx) { return $GLOBALS['ss_mods']; }
function wp_parse_url($u,$part) { return parse_url($u,$part); }
function home_url($suffix) { return $GLOBALS['ss_home']; }
function site_url($suffix) { return $GLOBALS['ss_site']; }
function get_option($name,$default=false) { return $GLOBALS['ss_lock']; }
function get_bloginfo($what) { return '9.0'; }
require dirname(__DIR__) . '/sparksprint-manager.php';
$checks = 0;
function verify($ok,$name) { global $checks; if (!$ok) throw new RuntimeException('Failed: '.$name); ++$checks; }
verify(!SparkSprint_Manager::can_install(),'production blocked');
$GLOBALS['ss_env']='staging'; verify(SparkSprint_Manager::can_install(),'correct stage');
$GLOBALS['ss_ssl']=false; verify(!SparkSprint_Manager::can_install(),'HTTP blocked'); $GLOBALS['ss_ssl']=true;
$GLOBALS['ss_home']='https://sparksprint.ca/'; verify(!SparkSprint_Manager::can_install(),'wrong home host'); $GLOBALS['ss_home']='https://staging.example.test/';
$GLOBALS['ss_site']='https://wrong.example.test/'; verify(!SparkSprint_Manager::can_install(),'wrong site host'); $GLOBALS['ss_site']='https://staging.example.test/';
$GLOBALS['ss_multi']=true; verify(!SparkSprint_Manager::can_install(),'multisite blocked'); $GLOBALS['ss_multi']=false;
$GLOBALS['ss_caps']=false; verify(!SparkSprint_Manager::can_install(),'capability denied'); $GLOBALS['ss_caps']=true;
$GLOBALS['ss_mods']=false; verify(!SparkSprint_Manager::can_install(),'file mod denied'); $GLOBALS['ss_mods']=true;
$manifest=SparkSprint_Manager::manifest();
verify(count($manifest)===28,'manifest count');
verify(count(SparkSprint_Manager::catalog())===29,'catalog count');
$catalog=SparkSprint_Manager::catalog();
foreach ($catalog as $module=>$entry) foreach ($entry[1] as $peer) verify(isset($catalog[$peer]), 'catalog peer '.$module.' -> '.$peer);
foreach ($manifest as $key=>$entry) verify(is_string(SparkSprint_Manager::verified_archive($key,$manifest)), 'archive '.$key);
verify(SparkSprint_Manager::verified_archive('manager',$manifest)===false,'self install denied');
verify(SparkSprint_Manager::verified_archive('../evil',$manifest)===false,'unknown key denied');
$tampered=$manifest; $tampered['analytics']['sha256']=str_repeat('0',64);
verify(SparkSprint_Manager::verified_archive('analytics',$tampered)===false,'SHA mismatch denied');
$tampered=$manifest; ++$tampered['analytics']['bytes'];
verify(SparkSprint_Manager::verified_archive('analytics',$tampered)===false,'size mismatch denied');
verify(SparkSprint_Manager::blocked('manager',null,[])!=='','self blocked');
verify(SparkSprint_Manager::blocked('analytics',$manifest['analytics'],['sparksprint-analytics/sparksprint-analytics.php'=>[]])!=='','existing plugin blocked');
$GLOBALS['ss_lock']=true; verify(SparkSprint_Manager::blocked('analytics',$manifest['analytics'],[])!=='','lock blocks'); $GLOBALS['ss_lock']=false;
verify(SparkSprint_Manager::blocked('analytics',null,[])!=='','missing manifest blocks');
verify(SparkSprint_Manager::classify(false,false,'','','6.6','8.2')==='Not installed','inventory missing');
verify(SparkSprint_Manager::classify(true,true,'9.0','7.4','6.6','8.2')==='Version mismatch','compatibility');
echo "Local PHP logic: ".$checks." passed. No WordPress runtime or install attempted.\n";
