<?php
/** Pure fixtures; no WordPress database or network. */
define('ABSPATH',__DIR__);
function add_action(...$args){}
function add_shortcode(...$args){}
function wp_json_encode($value){return json_encode($value);}
require dirname(__DIR__).'/sparksprint-reporting.php';
$n=0;$check=static function($ok,$msg)use(&$n){if(!$ok)throw new RuntimeException($msg);++$n;};
$c='SparkSprint_Customer_Monthly_Reports';
$blank=$c::manual_values(array(),' ',false);
$check($blank&&$blank['values']['reach']===null,'blank source values unknown');
$check($c::manual_values(array('reach'=>'0'),'',false)===null,'even explicit zero requires source and confirmation');
$check($c::manual_values(array('reach'=>'3'),'https://example.invalid/private',true)===null,'external link not saved as evidence');
$check($c::manual_values(array('reach'=>'-1'),'Synthetic source',true)===null,'negative count rejected');
$check($c::manual_values(array('reach'=>array('3')),'Synthetic source',true)===null,'malformed input rejected');
$manual=$c::manual_values(array('reach'=>'0','impressions'=>'0020','ad_spend'=>'13.5'),'Synthetic source',true);
$check($manual['values']['reach']==='0'&&$manual['values']['impressions']==='20'&&$manual['values']['ad_spend']==='13.50','exact reported zeros and decimal cents');
$rows=$c::external_rows($manual,'2026-11');
$check($rows[0][2]==='0'&&$rows[0][4]==='Administrator-entered source evidence'&&$rows[2][2]==='Not available'&&$rows[2][4]==='Not measured here','manual and missing evidence distinct');
$check($c::csv_literal('=formula')==="'=formula"&&$c::csv_literal(' +formula')==="' +formula"&&$c::csv_literal('ordinary')==='ordinary','CSV formula safety');
$payload=array('business'=>3,'owner'=>4,'customer'=>'Synthetic account','month'=>'2026-11','revision'=>1,'captured_utc'=>'2026-11-30 02:00:00',
    'rows'=>array($c::row('Service','Note','=not a formula','text','Manual','Month','Synthetic')));
$r=array('payload'=>$payload,'state'=>'shared','digest'=>$c::digest($payload),'review'=>array('at_utc'=>'2026-11-30 03:00:00'));
$csv=$c::csv_rows($r);
$check(count($csv)===2&&in_array("'=not a formula",$csv[1],true)&&in_array($r['digest'],$csv[1],true),'same exact report version exported as safe CSV');
$r['payload']['rows'][0][2]='changed';
$check($c::csv_rows($r)===array(),'tampered payload cannot be exported');
echo "Customer monthly report: $n pure assertions passed.\n";
