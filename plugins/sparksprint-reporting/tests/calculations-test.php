<?php
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit(2);
define('ABSPATH',__DIR__);
function add_action(...$args){}
function add_shortcode(...$args){}
function current_user_can($cap){return $cap==='manage_options';}
require dirname(__DIR__).'/sparksprint-reporting.php';
function check($cond,$label){if(!$cond) throw new RuntimeException($label); echo "PASS: $label\n";}
$v=SparkSprint_Reporting::numbers(['leads'=>'10','wins'=>'5','opening_customers'=>'8','retained'=>'6','mrr'=>'321.09','receipts'=>'1500.00','expenses'=>'400.25','commissions'=>'100.50','acquisition'=>'50.25']);
check($v['mrr']===32109 && $v['calls']===null,'Money cents and unknown counts');
$m=SparkSprint_Reporting::metrics($v);
check($m['Lead-to-customer ratio (same reporting period)']===0.5 && $m['Retention ratio']===0.75 && $m['Net cash contribution before tax (CAD)']===94900,'Conversion, retention and cash calculations');
check(!SparkSprint_Reporting::numbers(['retained'=>'8','opening_customers'=>'7']) && !SparkSprint_Reporting::numbers(['mrr'=>['1']]),'Invalid counts and malformed inputs rejected');
check(SparkSprint_Reporting::valid_month('2026-11') && !SparkSprint_Reporting::valid_month('2026-13'),'Valid UTC month dates');
$csv=SparkSprint_Reporting::csv_rows([['period'=>'2026-11','source'=>'=Synthetic literal','saved_at'=>'2026-11-30 00:00:00','values'=>$v]]);
check($csv[1][1]==="'=Synthetic literal" && $csv[1][4]==='' && in_array('321.09',$csv[1],true),'CSV row has literal source, blank unavailable, decimal CAD');
$f=fopen('php://temp','w+');
check(SparkSprint_Reporting::write_csv($f,[['period'=>'2026-11','source'=>'=Synthetic literal','saved_at'=>'2026-11-30 00:00:00','values'=>$v]]),'CSV stream writes');
rewind($f); $head=fgetcsv($f,0,',','"',''); $line=fgetcsv($f,0,',','"','');
check($head[0]==='Month' && $line[0]==='2026-11' && $line[1]==="'=Synthetic literal",'CSV exact round trip');
