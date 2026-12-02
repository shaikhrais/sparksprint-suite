<?php
define('ABSPATH',__DIR__);
function add_action($hook,$callback){}
function wp_parse_url($url,$part=-1){return parse_url($url,$part);}
require __DIR__.'/../includes/indexing-evidence.php';
function expect($value,$message){if(!$value)throw new RuntimeException($message);}
$home='https://example.test/';
$rows=array(
 array('url'=>$home.'wp-content/uploads/*','reason'=>'Not found (404)'),
 array('url'=>$home.'wp-*.php','reason'=>'Not found (404)'),
 array('url'=>$home.'wp-content/*','reason'=>'Not found (404)'),
 array('url'=>$home.'wp-admin/*','reason'=>'Blocked by robots.txt'),
 array('url'=>$home.'wp-includes/js/emoji.js?ver=7','reason'=>'Crawled - currently not indexed'),
 array('url'=>$home.'services/','reason'=>'Not found (404)'),
);
$input=array('report_date'=>'2026-11-26','indexed'=>14,'not_indexed'=>6,'rows'=>$rows);
$n=SparkSprint_Indexing_Evidence::normalize($input,$home);
expect(is_array($n),'valid report rejected');
foreach(array_slice($n['rows'],0,5) as $r)expect($r['classification']==='Expected exclusion','known exclusion misclassified');
expect($n['rows'][5]['classification']==='Review required','real page incorrectly excluded');
$x=$input;$x['rows'][0]['url']='https://other.test/wp-admin/*';expect(SparkSprint_Indexing_Evidence::normalize($x,$home)===null,'cross-origin accepted');
$x=$input;$x['rows'][1]=$x['rows'][0];expect(SparkSprint_Indexing_Evidence::normalize($x,$home)===null,'duplicate accepted');
$x=$input;$x['report_date']='2026-02-30';expect(SparkSprint_Indexing_Evidence::normalize($x,$home)===null,'bad date accepted');
echo "Indexing evidence classification: passed\n";
