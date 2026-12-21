<?php
/** Pure metadata fixture: no provider, local file access, network, account or WordPress runtime. */
define('ABSPATH',__DIR__);
function add_action(){}
function add_shortcode(){}
require dirname(__DIR__).'/sparksprint-content.php';
if(!class_exists('SparkSprint_Creative_Handoff')) require dirname(__DIR__).'/creative-handoff.php';
$n=0;
$check=static function($condition,$message)use(&$n){if(!$condition)throw new RuntimeException($message);++$n;};
$png=SparkSprint_Content::artwork_from_bytes(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jB7sAAAAASUVORK5CYII=',true));
$blue=SparkSprint_Content::artwork_from_bytes(base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAKUlEQVR4nO3NMQEAAAjDsIF/z2ACvlRAU8nks369AwAAAAAAAAAAgMMWocYBP7wfsd0AAAAASUVORK5CYII=',true));
$single=SparkSprint_Creative_Handoff::expected_assets(array('format'=>'image','previews'=>array(1=>$png)));
$check($single && $single[1]['width']===1 && $single[1]['height']===1 && $single[1]['sha256']===$png['sha256'] && !array_key_exists('data',$single[1]),'exact raster metadata only');
$carousel=SparkSprint_Creative_Handoff::expected_assets(array('format'=>'carousel','previews'=>array(1=>$png,2=>$blue)));
$check($carousel[2]['width']===32 && $carousel[2]['sha256']===$blue['sha256'],'ordered carousel metadata');
$check(SparkSprint_Creative_Handoff::expected_assets(array('format'=>'carousel','previews'=>array(2=>$blue,1=>$png)))===null,'out of order previews rejected');
$motion=SparkSprint_Creative_Handoff::expected_assets(array('format'=>'video','production_sha256'=>str_repeat('a',64),'width'=>1080,'height'=>1920,'duration_seconds'=>6));
$check($motion[1]['format']==='rendered-video' && $motion[1]['bytes']===0 && $motion[1]['duration_seconds']===6,'motion bytes/format are not falsely inferred');
$snapshot=static function($format,$items){return array('content_id'=>4,'customer_id'=>7,'creative_revision'=>2,'variant'=>1,
    'fingerprint'=>str_repeat('b',64),'brand_fingerprint'=>str_repeat('c',64),'platform'=>'facebook','surface'=>'Page post',
    'planned_date'=>'2030-01-01','format'=>$format,'assets'=>$items);};
$actual=static function($items){$out=array();foreach($items as $k=>$a)$out[$k]=array('format'=>$a['format'],'sha256'=>$a['sha256'],'width'=>$a['width'],'height'=>$a['height'],'bytes'=>$a['bytes'],'duration_ms'=>0);return $out;};
$s=$snapshot('image',$single);$entry=$actual($single);
$ok=SparkSprint_Creative_Handoff::normalize_submission($s,$entry,'Synthetic report ref','SHA-256 and media inspector');
$check($ok && $ok['assets'][1]['position']===1,'matching measured metadata accepted for human review only');
foreach(array('sha256'=>str_repeat('d',64),'format'=>'jpeg','width'=>2,'height'=>2,'bytes'=>1,'duration_ms'=>1) as $key=>$value) {
    $bad=$entry;$bad[1][$key]=$value;
    $check(SparkSprint_Creative_Handoff::normalize_submission($s,$bad,'report','inspector')===null,'raster mismatch '.$key.' rejected');
}
$check(SparkSprint_Creative_Handoff::normalize_submission($s,$entry,'https://example.invalid/private','tool')===null,'private URL reference rejected');
$check(SparkSprint_Creative_Handoff::normalize_submission($s,$entry,'password example','tool')===null,'credential-shaped reference rejected');
$cs=$snapshot('carousel',$carousel);$ce=$actual($carousel);
$check(SparkSprint_Creative_Handoff::normalize_submission($cs,$ce,'Synthetic report','inspector')!==null,'ordered carousel matches');
$wrong=$ce;$wrong[1]=$ce[2];$wrong[2]=$ce[1];
$check(SparkSprint_Creative_Handoff::normalize_submission($cs,$wrong,'Synthetic report','inspector')===null,'swapped slides rejected');
$ms=$snapshot('video',$motion);$me=array(1=>array('format'=>'mp4','sha256'=>str_repeat('a',64),'width'=>1080,'height'=>1920,'bytes'=>123456,'duration_ms'=>6032));
$check(SparkSprint_Creative_Handoff::normalize_submission($ms,$me,'Measured file','inspector')!==null,'motion exact reviewed hash, dimensions and measured duration');
$me[1]['duration_ms']=6600;$check(SparkSprint_Creative_Handoff::normalize_submission($ms,$me,'Measured file','inspector')===null,'motion inconsistent duration rejected');
$me[1]['duration_ms']=6000;$me[1]['format']='gif';$check(SparkSprint_Creative_Handoff::normalize_submission($ms,$me,'Measured file','inspector')===null,'motion nonvideo format rejected');
$check(strlen(SparkSprint_Creative_Handoff::source_key($s))===64,'source id and fingerprint form exact duplicate key');
$changed=$s;$changed['fingerprint']=str_repeat('e',64);
$check(SparkSprint_Creative_Handoff::source_key($changed)!==SparkSprint_Creative_Handoff::source_key($s),'changed reviewed creative has distinct key');
echo "Creative handoff: $n synthetic metadata assertions passed.\n";
