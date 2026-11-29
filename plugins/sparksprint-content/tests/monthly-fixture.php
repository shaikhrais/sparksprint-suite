<?php
/** Standalone pure input and state checks; no WordPress, account or network activity. */
define('ABSPATH',__DIR__);
function add_action() {}
function add_shortcode() {}
require dirname(__DIR__).'/sparksprint-content.php';
$n=0;
$check=static function($ok,$label) use(&$n) {if(!$ok) throw new RuntimeException($label); ++$n;};
$check(SparkSprint_Content::valid_date('2028-02-29'),'leap day accepted');
$check(!SparkSprint_Content::valid_date('2026-02-29'),'invalid leap day rejected');
$check(!SparkSprint_Content::valid_date(array('bad')),'non-string rejected');
$check(SparkSprint_Content::schedule_timestamp('2030-09-01T09:30')===strtotime('2030-09-01 09:30 UTC'),'UTC schedule exact');
$check(SparkSprint_Content::schedule_timestamp('2030-09-01T25:00')===null,'invalid clock rejected');
$check(SparkSprint_Content::schedule_timestamp('2030-09-01T09:30Z')===null,'ambiguous format rejected');
$check(SparkSprint_Content::admin_transitions(array('customer_id'=>7,'status'=>'review'))===array('draft'),'admin cannot impersonate customer');
$check(in_array('approved',SparkSprint_Content::admin_transitions(array('customer_id'=>7,'status'=>'customer_approved')),true),'customer approval permits admin final review');
$check(!in_array('scheduled',SparkSprint_Content::admin_transitions(array('status'=>'approved')),true),'legacy agency record cannot schedule');
$check(SparkSprint_Content::admin_transitions(array('customer_id'=>7,'status'=>'published'))===array('archived'),'published terminal except archive');
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jB7sAAAAASUVORK5CYII=',true);
$img=SparkSprint_Content::artwork_from_bytes($png);
$check($img && $img['mime']==='image/png' && $img['sha256']===hash('sha256',$png),'bounded raster preview validation');
$check(SparkSprint_Content::artwork_from_bytes('<svg><script>alert(1)</script></svg>')===null,'SVG and script rejected');
$check(SparkSprint_Content::artwork_from_bytes(str_repeat('x',SparkSprint_Content::MAX_ARTWORK_BYTES+1))===null,'oversized image rejected');
echo "Monthly artwork: $n pure fixtures passed.\n";
