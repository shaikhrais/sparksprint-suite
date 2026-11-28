<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__.'/');
function home_url($path){return 'https://example.invalid'.$path;}
function add_query_arg($key,$value,$url){return $url.'?'.rawurlencode($key).'='.rawurlencode($value);}
function admin_url($path){return 'https://example.invalid/wp-admin/'.$path;}
require dirname(__DIR__).'/includes/dashboard-access.php';
function ck($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$c='SparkSprint_Dashboard_Access';
ck($c::is_requested(array('ss_website_dashboard'=>'1')),'Exact dashboard route');
ck(!$c::is_requested(array('ss_website_dashboard'=>array('1'))),'Array parameter rejected');
ck(!$c::is_requested(array('ss_website_dashboard'=>'yes')),'Unknown route rejected');
ck($c::is_audit_admin('tools.php',array('page'=>'sparksprint-website-performance'),'GET'),'Exact audit page');
ck(!$c::is_audit_admin('admin-post.php',array('page'=>'sparksprint-website-performance'),'GET'),'Admin handlers unaffected');
ck(!$c::is_audit_admin('tools.php',array('page'=>'sparksprint-website-performance'),'POST'),'Non-GET unaffected');
ck(!$c::is_audit_admin('tools.php',array('page'=>'other'),'GET'),'Unrelated pages unaffected');
ck($c::login_target($c::url())&&$c::login_target($c::target()),'Exact native login return target');
ck(!$c::login_target('https://evil.invalid/?ss_website_dashboard=1')&&!$c::login_target($c::url().'&redirect_to=evil'),'No redirect target expansion');
echo "Exact dashboard entrance and native login scope fixtures passed.\n";
