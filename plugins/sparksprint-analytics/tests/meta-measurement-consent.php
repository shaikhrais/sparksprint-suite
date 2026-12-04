<?php
// No network, real visitors or persistent records: isolated synthetic fixture.
if(PHP_SAPI!=='cli')exit;
define('ABSPATH',__DIR__);
$GLOBALS['fixture']=['marketing'=>false,'wp'=>false,'logged'=>false,'ssl'=>true,'ref'=>'/contact-us/','transients'=>[],'pixel'=>'123456789012345'];
class SparkSprint_Analytics { static function valid_id($id){return false;} }
class SparkSprint_SiteKit_Consent { static function enabled(){return false;} }
class SSCM_Local {
 static function meta_configured(){return $GLOBALS['fixture']['pixel'];}
 static function normalize_route($path){return is_string($path)?rtrim($path,'/').'/':null;}
 static function settings(){return ['approved_routes'=>['/contact-us/']];}
 static function consent_check($has,$category){return $category==='marketing'&&$GLOBALS['fixture']['marketing'];}
}
function add_action(...$args){}
function get_option($name,$default=[]){return $name==='sparksprint_elementor_lead_v1'?['transport'=>'local_meta','routes'=>'website_contact|/contact-us/','measurement_id'=>'','meta_pixel_id'=>'123456789012345','marketing_enabled'=>1,'analytics_enabled'=>0,'reviewed'=>1]:$default;}
function wp_parse_args($s,$d){return array_merge($d,$s);}
function wp_parse_url($u,$c=-1){return parse_url($u,$c);}
function home_url($p){return 'https://fixture.invalid'.$p;}
function wp_get_referer(){return $GLOBALS['fixture']['ref'];}
function is_ssl(){return $GLOBALS['fixture']['ssl'];}
function is_user_logged_in(){return $GLOBALS['fixture']['logged'];}
function wp_has_consent($c){return $c==='marketing'&&$GLOBALS['fixture']['wp'];}
function wp_generate_uuid4(){return '12345678-1234-4abc-9def-1234567890ab';}
function set_transient($k,$v,$ttl){$GLOBALS['fixture']['transients'][$k]=[$v,$ttl];return true;}
function delete_transient($k){unset($GLOBALS['fixture']['transients'][$k]);return true;}
require dirname(__DIR__).'/includes/elementor-leads.php';
function check($actual,$expected,$name){if($actual!==$expected)throw new RuntimeException($name);}
function marker(){return SparkSprint_Elementor_Leads::elementor_marker('website_contact','contact');}
function receipt(){SparkSprint_Elementor_Leads::issue('lead_shortcode','contact');}
$base=$GLOBALS['fixture'];
foreach([
 ['marketing'=>false,'wp'=>false],
 ['marketing'=>false,'wp'=>true],
 ['marketing'=>true,'wp'=>false],
 ['marketing'=>true,'wp'=>true,'logged'=>true],
 ['marketing'=>true,'wp'=>true,'ssl'=>false],
 ['marketing'=>true,'wp'=>true,'ref'=>'/about/'],
 ['marketing'=>true,'wp'=>true,'pixel'=>''],
] as $override){
 $GLOBALS['fixture']=array_merge($base,$override);
 check(marker(),null,'Denied optional marker');
 receipt();check(count($GLOBALS['fixture']['transients']),0,'Denied optional receipt');
}
$GLOBALS['fixture']=array_merge($base,['marketing'=>true,'wp'=>true]);
$_SERVER['HTTP_SEC_GPC']='1';check(marker(),null,'GPC marker denial');receipt();check(count($GLOBALS['fixture']['transients']),0,'GPC receipt denial');
unset($_SERVER['HTTP_SEC_GPC']);
check(marker(),['source'=>'website_contact','event_id'=>'12345678-1234-4abc-9def-1234567890ab'],'Consented confirmed marker');
receipt();check(count($GLOBALS['fixture']['transients']),1,'Consented optional receipt only');
foreach($GLOBALS['fixture']['transients'] as $entry){check($entry[1],300,'Five minute receipt retention');check(array_keys($entry[0]),['path','source','event_id'],'Receipt contains no form values');}
echo "PASS: local Meta measurement markers and receipts require current marketing consent, approved route, GPC and anonymous SSL context; no optional state on denial.\n";
