<?php
/** Offline fixture coverage. No network, persisted data, license credentials or WordPress bootstrap. */
if (PHP_SAPI!=='cli'||defined('ABSPATH')) exit(2);
define('ABSPATH',__DIR__.'/');
$GLOBALS['allowed']=false;
function current_user_can($cap){return $GLOBALS['allowed']&&$cap==='manage_options';}
function get_bloginfo($key){return '6.8';}
require dirname(__DIR__).'/includes/health-center.php';
function sswh_eq($actual,$expected,$name){if($actual!==$expected)throw new RuntimeException($name.': '.json_encode($actual).' != '.json_encode($expected));}
$cls='SparkSprint_Website_Health_Center';
sswh_eq(count($cls::report_rows(array())),1,'Unauthorized reports contain only field labels');
ob_start(); $cls::render(array()); sswh_eq(ob_get_clean(),'','Unauthorized render emits nothing');
$state=array('checked'=>array(
    array('status'=>200,'seo'=>array('ids'=>array('G-ABCDE12345','GTM-ABC12345','GT-ABC12345','AW-12345678'),'clarity_detected'=>true)),
    array('status'=>200,'ids'=>array('G-ABCDE12345','GTM-ABC12345','G-ABCDE12345','not-tracker'),'seo'=>array('clarity_detected'=>false)),
    array('status'=>404,'ids'=>array('GTM-SHOULDNOTCOUNT'),'seo'=>array()),
    array('status'=>200,'ids'=>array('GTM-LEGACY')),
    array('status'=>200,'seo'=>array('clarity_detected'=>'true'))
));
$actual=$cls::tag_summary($state);
sswh_eq($actual['pages'],3,'Successful parsed pages only');
sswh_eq($actual['seen'],array('gtm'=>2,'ga'=>2,'tag'=>1,'ads'=>1,'clarity'=>1),'Per-page tracking marker counts dedupe repeated IDs');
sswh_eq($actual['unique'],array('gtm'=>1,'ga'=>1,'tag'=>1,'ads'=>1),'Unique markers counted, not returned');
sswh_eq($cls::tag_summary(array())['pages'],0,'Empty state unknown rather than implied tracking');
$installed=array('example/example.php'=>array('Name'=>'<b>Example</b>','Version'=>'1.0'), 'paid/module.php'=>array('Name'=>'Paid plugin','Version'=>'2.0'), 'unknown/module.php'=>array('Name'=>'Unknown','Version'=>'9.0'), 'future/module.php'=>array('Name'=>'Future','RequiresPHP'=>'99.0','Version'=>'1.0'));
$now=time(); $cache=(object)array('last_checked'=>$now,'response'=>array('example/example.php'=>(object)array('new_version'=>'2.0','package'=>'https://private.invalid/license-token-never-show')), 'no_update'=>array('paid/module.php'=>(object)array('new_version'=>'2.0','package'=>'https://private.invalid/secret-2')));
$rows=$cls::plugin_rows($installed,array('example/example.php'),array('paid/module.php'=>1),$cache,$now);
sswh_eq(array_column($rows,2),array('Warning','Passed','Not Connected','Failed'),'Distinct plugin evidence states');
sswh_eq($rows[0][1],'Example','Plugin names rendered as text');
sswh_eq(strpos($rows[1][3],'Active')===0,true,'Network active recognized');
sswh_eq(strpos($rows[2][3],'Inactive')===0,true,'Inactive recognized');
sswh_eq(strpos(json_encode($rows),'https://private.invalid')===false,true,'No private vendor download URL is exposed');
$cache->last_checked=$now-86401;
sswh_eq($cls::plugin_rows($installed,array(),array(),$cache,$now)[0][2],'Not Connected','Stale update data cannot pass');
$updates=(object)array('last_checked'=>$now,'updates'=>array((object)array('response'=>'latest')));
sswh_eq($cls::core_update_row($updates,$now)[2],'Passed','Fresh core no-update evidence');
$updates->updates[]=(object)array('response'=>'upgrade');
sswh_eq($cls::core_update_row($updates,$now)[2],'Warning','Any offered core upgrade requires review');
$updates->last_checked=$now-86401;
sswh_eq($cls::core_update_row($updates,$now)[2],'Not Connected','No current core cache evidence');
sswh_eq($cls::lead_source_counts(null),null,'Unavailable CRM data remains unknown');
sswh_eq($cls::lead_source_counts(array())['total'],0,'Empty CRM results only are zero');
$grouped=$cls::lead_source_counts(array(array('source'=>'Website request','total'=>'2'),array('source'=>'Manual research','total'=>'1'),array('source'=>'Meta lead form','total'=>'3'),array('source'=>'Unknown label','total'=>'4')));
sswh_eq($grouped,array('sources'=>array('Website request'=>2,'Manual research'=>1,'Meta lead form'=>3,'Other recorded source'=>4),'total'=>10),'Lead source group counts and unknown source');
echo "Website Health Center fixtures passed (offline, no network).\n";
