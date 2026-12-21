<?php
/** Standalone synthetic authorization fixture; does not load WordPress or a network. */
define('ABSPATH',__DIR__);
$GLOBALS['studio_roles']=array();
$GLOBALS['studio_caps']=array();
$GLOBALS['studio_signed_in']=false;
function is_user_logged_in(){return $GLOBALS['studio_signed_in'];}
function current_user_can($cap){return in_array($cap,$GLOBALS['studio_caps'],true);}
function wp_get_current_user(){return (object)array('roles'=>$GLOBALS['studio_roles']);}
function home_url($path){return 'https://example.invalid'.$path;}
function add_query_arg($key,$value,$url){return $url.'?'.$key.'='.$value;}
function esc_url($url){return htmlspecialchars($url,ENT_QUOTES);}
require dirname(__DIR__).'/creative-studio.php';
$count=0;
$check=static function($value,$message) use (&$count){if(!$value)throw new RuntimeException($message);$count++;};
$grant=static function($roles,$caps,$signed=true){$GLOBALS['studio_roles']=$roles;$GLOBALS['studio_caps']=$caps;$GLOBALS['studio_signed_in']=$signed;};
$grant(array('administrator'),array('manage_options','read'));
$check(SparkSprint_Content_Studio::allowed(),'administrator permitted');
$check(strpos(SparkSprint_Content_Studio::shortcode_link(),'ss_creative_studio=1')!==false,'authorized link emitted');
$grant(array('sparksprint_delivery_staff'),array('read','sparksprint_delivery_work'));
$check(SparkSprint_Content_Studio::allowed(),'dedicated delivery staff permitted');
foreach(array(
    array(array('sparksprint_customer'),array('read')),
    array(array('sparksprint_sales_agent'),array('read','sparksprint_sales_work')),
    array(array('sparksprint_sales_manager'),array('read','sparksprint_sales_manage')),
    array(array('subscriber'),array('read','sparksprint_delivery_work')),
    array(array('sparksprint_delivery_staff'),array('read')),
    array(array('sparksprint_delivery_staff'),array('sparksprint_delivery_work')),
    array(array('sparksprint_delivery_staff','sparksprint_customer'),array('read','sparksprint_delivery_work')),
) as $row){
    $grant($row[0],$row[1]);
    $check(!SparkSprint_Content_Studio::allowed() && SparkSprint_Content_Studio::shortcode_link()==='','non-design role denied');
}
$grant(array('administrator'),array('manage_options','read'),false);
$check(!SparkSprint_Content_Studio::allowed(),'logged-out account denied even if role-shaped fixture');
$_GET=array('ss_creative_studio'=>'1');$check(SparkSprint_Content_Studio::requested(),'exact native route');
foreach(array(array('1'),'yes','0',1,'admin') as $value){$_GET=array('ss_creative_studio'=>$value);$check(!SparkSprint_Content_Studio::requested(),'ambiguous route rejected');}
echo "Creative Studio: $count authorization and route fixtures passed.\n";
