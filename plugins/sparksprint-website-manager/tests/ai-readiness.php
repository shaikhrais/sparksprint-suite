<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/includes/ai-readiness.php';
function assert_policy($body,$agent,$path,$expected){$actual=SparkSprint_AI_Readiness::policy($body,$agent,$path);if($actual!==$expected)throw new RuntimeException("$agent $path: expected $expected, got $actual");}
$robots="User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\nDisallow: /private/*\nUser-agent: GPTBot\nDisallow: /\nUser-agent: OAI-SearchBot\nDisallow: /hidden$\n";
assert_policy($robots,'GPTBot','/','Disallowed');
assert_policy($robots,'OAI-SearchBot','/','Allowed');
assert_policy($robots,'OAI-SearchBot','/hidden','Disallowed');
assert_policy($robots,'OAI-SearchBot','/hidden/','Allowed');
assert_policy($robots,'Googlebot','/wp-admin/admin-ajax.php','Allowed');
assert_policy($robots,'Googlebot','/private/file','Disallowed');
assert_policy($robots,'Googlebot','/','Allowed');
if(count(SparkSprint_AI_Readiness::policies($robots))!==7)throw new RuntimeException('Bot policy set incomplete');
echo "AI public crawler policy fixtures passed.\n";
