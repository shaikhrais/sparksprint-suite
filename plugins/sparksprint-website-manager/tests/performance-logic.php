<?php
/** Standalone fixture tests; never contacts WordPress, network or live data. */
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__.'/');
function add_action(...$args){}
function add_shortcode(...$args){}
function add_filter(...$args){}
function home_url($p='/'){return 'https://example.invalid'.$p;}
function wp_parse_url($u){return parse_url($u);}
require dirname(__DIR__).'/sparksprint-website-manager.php';
function eq($got,$expected,$name){if($got!==$expected)throw new RuntimeException($name.': got '.json_encode($got).' expected '.json_encode($expected));}
$empty=SparkSprint_Website_Manager::performance_summary(array());
eq($empty['score'],null,'Empty score');eq($empty['median_ms'],null,'Empty median');
$state=array('total'=>10,'queue'=>range(1,10),'checked'=>array(
array('title'=>'Test','url'=>home_url('/test/'),'status'=>200,'ms'=>100,'seo'=>array('score'=>array('passed'=>8,'total'=>8))),
array('status'=>200,'ms'=>400,'seo'=>array('score'=>null)),
array('status'=>200,'ms'=>200,'seo'=>array('score'=>array('passed'=>2,'total'=>8))),
array('status'=>204,'ms'=>15),
array('status'=>301,'ms'=>4),
array('status'=>404,'ms'=>10,'issues'=>array('HTTP 404 not found')),
array('status'=>401,'ms'=>30),
array('status'=>503,'ms'=>80),
array('status'=>null,'ms'=>6000),
array('status'=>null,'ms'=>null,'url'=>'https://external.invalid','issues'=>array('Excluded route'))
));
$m=SparkSprint_Website_Manager::performance_summary($state);
foreach(array('checked'=>10,'score'=>63,'median_ms'=>200,'slowest_ms'=>400,'http_ok'=>3,'http_failed'=>6,'other2xx'=>1,'redirects'=>1,'notfound'=>1,'other4xx'=>1,'server5xx'=>1,'unavailable'=>1,'excluded'=>1,'other_status'=>0,'findings'=>2,'eligible'=>2,'checks_passed'=>10,'checks_total'=>16,'progress'=>100) as $key=>$value)eq($m[$key],$value,$key);
$report=SparkSprint_Website_Manager::export_rows($state);
eq(count($report),11,'Every checked row exported');eq($report[6][2],404,'404 exported');eq($report[6][17],'HTTP 404 not found','Issue exported');eq($report[10][1],'','Untrusted URL omitted');
foreach(array('=1','+SUM(1,2)','-1','@example',"\t=1"," \r=2") as $v)eq(SparkSprint_Website_Manager::csv_cell($v),"'".$v,'CSV text safety');
eq(SparkSprint_Website_Manager::csv_cell('Normal text'),'Normal text','Plain text');
eq(SparkSprint_Website_Manager::csv_cell(10),10,'Numeric field');
echo "Performance dashboard metric and export fixtures passed (no network).\n";
