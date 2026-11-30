<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__.'/');
function add_action(...$args){}
function add_filter(...$args){}
function add_shortcode(...$args){}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function current_user_can($cap){return $GLOBALS['owner']&&$cap==='manage_options';}
function home_url($path='/'){return 'https://example.invalid'.$path;}
function admin_url($path=''){return 'https://example.invalid/wp-admin/'.$path;}
function get_posts($args){return $GLOBALS['pages'];}
function get_permalink($post){return $post->url;}
function get_the_title($post){return $post->title;}
function wp_strip_all_tags($text){return strip_tags($text);}
require dirname(__DIR__).'/sparksprint-website-manager.php';
function shot_check($ok,$label){if(!$ok)throw new RuntimeException($label);}
$c='SparkSprint_Screenshot_PDF';
$home=home_url('/');
function shot_page($id,$url,$status='publish',$password='',$type='page'){
    return (object)array('ID'=>$id,'post_type'=>$type,'post_status'=>$status,'post_password'=>$password,'title'=>'Fixture '.$id,'url'=>$url);
}
$GLOBALS['owner']=true;
$GLOBALS['pages']=array(shot_page(1,$home),shot_page(2,$home.'services/'),shot_page(3,$home.'services/'),shot_page(4,$home.'private/'),shot_page(5,$home.'checkout/'),shot_page(6,$home.'login/'),shot_page(7,$home.'draft/','draft'),shot_page(8,$home.'secret/','publish','password'),shot_page(9,'https://other.invalid/'),shot_page(10,$home.'?preview=1'),shot_page(11,$home.'article/','publish','','post'));
$inv=$c::inventory();
$public=array_values(array_filter($inv['rows'],static function($row){return $row['kind']==='public';}));
shot_check(count($public)===2&&array_column($public,'url')===array($home,$home.'services/'),'Only unique passwordless published same-origin public pages');
$workspace=array_values(array_filter($inv['rows'],static function($row){return $row['kind']==='workspace';}));
shot_check(count($workspace)===2&&strpos($workspace[0]['url'],'sparksprint-website-performance')!==false,'Only known installed fixed views');
foreach(array('https://wrong.invalid/','https://user@example.invalid/','https://example.invalid:80/','https://example.invalid/#fragment','http://example.invalid/') as $bad)
    shot_check(!$c::same_origin($bad,$home),'Reject invalid origin '.$bad);
shot_check($c::same_origin(admin_url('tools.php?page=sparksprint-website-performance'),$home),'Fixed same-origin admin view allowed');
$GLOBALS['owner']=false;
shot_check($c::inventory()===array('rows'=>array(),'capped'=>false),'Non-owner no route inventory');
echo "Screenshot inventory public safety, deduplication, owner gate and fixed workspace fixtures passed.\n";
