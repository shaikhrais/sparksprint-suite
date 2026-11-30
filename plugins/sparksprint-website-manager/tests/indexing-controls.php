<?php
if (PHP_SAPI!=='cli'||defined('ABSPATH')) exit(2);
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/includes/indexing-controls.php';
function demand($condition,$label) { if (!$condition) throw new RuntimeException($label); }
function get_option($name,$fallback=null) { return $name==='blog_public'?'1':$fallback; }
function home_url($path='/') { return 'https://example.test'.$path; }
function get_permalink($post) { return $post->url; }
$home='https://example.test/';
foreach(array('https://example.test/','https://example.test/services/web-development/') as $url) demand(SparkSprint_Indexing_Controls::valid_url($url,$home),'valid URL');
foreach(array('http://example.test/a','https://other.test/a','https://example.test.evil/a','https://other.test@example.test/a','https://example.test/a?preview=1','https://example.test/a#private','https://example.test:444/a','https://example.test/wp-login.php','https://example.test/team/customer/','https://example.test/login/','https://example.test/a/../b','https://example.test/a/%2e%2e/b','https://example.test/a//b','https://example.test/a\\b','https://example.test/a b') as $url) demand(!SparkSprint_Indexing_Controls::valid_url($url,$home),'reject '.$url);
demand(!SparkSprint_Indexing_Controls::valid_url('https://example.test/outside/','https://example.test/site/'),'base path containment');
demand(SparkSprint_Indexing_Controls::valid_url('https://example.test/site/services/','https://example.test/site/'),'base path allowed');
foreach(array('abcd','!invalidkey','key with spaces',str_repeat('a',129)) as $k) demand(!SparkSprint_Indexing_Controls::valid_key($k),'invalid key');
demand(SparkSprint_Indexing_Controls::valid_key('another-key-123'),'valid key');
$p=(object)array('post_type'=>'page','post_status'=>'publish','post_password'=>'','ID'=>1,'url'=>'https://example.test/services/');
demand(SparkSprint_Indexing_Controls::eligible_url($p)===$p->url,'public page');
foreach(array('post_status'=>'draft','post_password'=>'password','post_type'=>'attachment','url'=>'https://example.test/checkout/') as $field=>$value) {
    $bad=clone $p;$bad->$field=$value;
    demand(SparkSprint_Indexing_Controls::eligible_url($bad)==='','reject '.$field);
}
demand(strpos(SparkSprint_Indexing_Controls::response_label(200),'unverified')!==false,'200 not indexed');
demand(strpos(SparkSprint_Indexing_Controls::response_label(202),'pending')!==false,'202 pending');
demand(strpos(SparkSprint_Indexing_Controls::response_label(0),'unconfirmed')!==false,'transport no receipt');
demand(strpos(SparkSprint_Indexing_Controls::response_label(429),'Rate limited')!==false,'quota status');
$key='another-key-123';
demand(SparkSprint_Indexing_Controls::root_site($home),'HTTPS root site');
foreach(array('http://example.test/','https://example.test/site/','https://example.test:443/','https://example.test/?x=1') as $bad) demand(!SparkSprint_Indexing_Controls::root_site($bad),'invalid proof site');
demand(SparkSprint_Indexing_Controls::proof_path($key)==='/'.$key.'.txt','proof path');
demand(SparkSprint_Indexing_Controls::is_proof_request('/'.$key.'.txt','GET','example.test',$home,$key),'GET proof');
demand(SparkSprint_Indexing_Controls::is_proof_request('/'.$key.'.txt','HEAD','example.test',$home,$key),'HEAD proof');
foreach(array(array('/'.$key.'.txt?x=1','GET','example.test'),array('/wrong.txt','GET','example.test'),array('/'.$key.'.txt','POST','example.test'),array('/'.$key.'.txt','GET','evil.test'),array('/site/'.$key.'.txt','GET','example.test')) as $request) {
    demand(!SparkSprint_Indexing_Controls::is_proof_request($request[0],$request[1],$request[2],$home,$key),'scope proof route');
}
demand(SparkSprint_Indexing_Controls::valid_proof_response(200,'text/plain; charset=utf-8',$key,$key),'exact proof');
foreach(array(array(301,'text/plain',$key),array(200,'text/html',$key),array(200,'text/plain',$key."\n"),array(200,'text/plain','wrong')) as $response) demand(!SparkSprint_Indexing_Controls::valid_proof_response($response[0],$response[1],$response[2],$key),'reject bad proof');
demand(strpos(SparkSprint_Indexing_Controls::report_rows()[1][3],'no submission recorded')!==false,'honest no-report-receipt');
echo "IndexNow synthetic validation and receipt fixtures passed; no network used.\n";
