<?php
/** Offline raster validation with real PHP GD when available. */
define('ABSPATH',__DIR__);
function add_action(){}
function add_shortcode(){}
require dirname(__DIR__).'/sparksprint-content.php';
if(!class_exists('SparkSprint_Creative_Delivery'))require dirname(__DIR__).'/creative-delivery.php';
$n=0;$check=static function($ok,$msg)use(&$n){if(!$ok)throw new RuntimeException($msg);++$n;};
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAKElEQVR4nO3NMQEAAAjDMMC/ZzDBvlRA01vZJvwHAAAAAAAAAAAAbx2jxAE/i2AjOgAAAABJRU5ErkJggg==',true);
$art=SparkSprint_Content::artwork_from_bytes($bytes);
$a=array('position'=>1,'kind'=>'raster','format'=>'png','width'=>32,'height'=>32,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'duration_seconds'=>0);
if(!SparkSprint_Creative_Delivery::decoder_available()){
    $check(SparkSprint_Creative_Delivery::verify_raster($art,$a)===null,'missing GD decoder fails closed');
    echo "Creative delivery: $n assertions; GD unavailable, decode tests pending.\n";
    exit;
}
$v=SparkSprint_Creative_Delivery::verify_raster($art,$a);
$check($v&&$v['bytes']===$bytes&&$v['evidence']['width']===32&&$v['evidence']['sha256']===$a['sha256'],'actual PNG full decode and original bytes preserved');
foreach(array('format'=>'jpeg','kind'=>'motion','width'=>31,'height'=>31,'bytes'=>1,'sha256'=>str_repeat('a',64)) as $key=>$value){
    $bad=$a;$bad[$key]=$value;$check(SparkSprint_Creative_Delivery::verify_raster($art,$bad)===null,'reject mismatch '.$key);
}
$bad=$art;$bad['data']='invalid';
$check(SparkSprint_Creative_Delivery::verify_raster($bad,$a)===null,'invalid raster bytes rejected');
$bad=$art;$bad['sha256']=str_repeat('b',64);
$check(SparkSprint_Creative_Delivery::verify_raster($bad,$a)===null,'tampered stored art not accepted');
$bad=$a;$bad['width']=4096;$bad['height']=4096;
$check(SparkSprint_Creative_Delivery::verify_raster($art,$bad)===null,'decoded pixel budget fails closed');
$truncated=substr($bytes,0,33);$partial=SparkSprint_Content::artwork_from_bytes($truncated);
if($partial){
    $meta=$a;$meta['sha256']=hash('sha256',$truncated);$meta['bytes']=strlen($truncated);
    $check(SparkSprint_Creative_Delivery::verify_raster($partial,$meta)===null,'header-only truncated PNG cannot pass full decoder');
}
foreach(array('jpeg'=>'imagejpeg','webp'=>'imagewebp') as $fmt=>$encoder){
    if(!function_exists($encoder))continue;
    $im=imagecreatetruecolor(12,18);imagefilledrectangle($im,0,0,11,17,imagecolorallocate($im,40,80,180));
    ob_start();$ok=$encoder($im);$raw=ob_get_clean();imagedestroy($im);
    if(!$ok||!$raw)continue;
    $art=SparkSprint_Content::artwork_from_bytes($raw);$expected=array('position'=>1,'kind'=>'raster','format'=>$fmt,'width'=>12,'height'=>18,'bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw));
    $verified=SparkSprint_Creative_Delivery::verify_raster($art,$expected);
    $check($verified&&$verified['bytes']===$raw,'actual '.$fmt.' full decode and original bytes');
}
echo "Creative delivery: $n real raster decode assertions passed.\n";
