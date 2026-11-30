<?php
define('ABSPATH', __DIR__);
function current_user_can($cap) {return false;}
require __DIR__.'/../views/admin.php';
function assert_admin($ok,$msg) {if(!$ok) throw new RuntimeException($msg); echo "PASS $msg\n";}
assert_admin(sparksprint_dashboard_admin()==='<p>Access denied.</p>', 'direct invocation denies without capability before querying');
assert_admin(ssrd_admin_value(null)==='Not available' && ssrd_admin_value(0)==='0','unknown and zero are distinct');
assert_admin(ssrd_admin_value(12345,true)==='CAD $123.45','cents formatted as CAD');
assert_admin(ssrd_admin_monthly([(object)['cycle'=>'monthly','cents'=>29900],(object)['cycle'=>'quarterly','cents'=>180000],(object)['cycle'=>'annual','cents'=>120000]])===99900.0,'monthly equivalent normalizes cycles');
assert_admin(ssrd_admin_monthly([(object)['cycle'=>'unknown','cents'=>1]])===null,'unknown cycle invalidates aggregate');
assert_admin(ssrd_admin_monthly([])===0.0 && ssrd_admin_monthly(null)===null,'subscription empty and unavailable differ');
$counts = ssrd_admin_pipeline([(object)['status'=>'New','total'=>4],(object)['status'=>'Won','total'=>2],(object)['status'=>'unexpected','total'=>1]]);
assert_admin($counts['New']===4 && $counts['Won']===2 && $counts['Other']===1 && array_sum($counts)===7,'stage counts conserve totals including unknown stage');
assert_admin(ssrd_admin_pipeline(null)===null,'missing source does not pretend zero');
assert_admin(ssrd_admin_pipeline(array_fill(0,101,(object)['status'=>'New','total'=>1]))===null,'truncated aggregates fail closed');
$chart=ssrd_chart_series(['2026-01'=>['mrr'=>0,'receipts'=>null],'2026-02'=>['mrr'=>5000,'receipts'=>-1]],['mrr','receipts']);
assert_admin($chart[0]['mrr']===0.0&&$chart[0]['receipts']===null&&$chart[1]['mrr']===5000.0&&$chart[1]['receipts']===null,'chart preserves missing versus zero');
assert_admin(ssrd_chart_months('2026-01')===['2025-08','2025-09','2025-10','2025-11','2025-12','2026-01'],'chart month window crosses year correctly');

$journey=ssrd_owner_journey_routes();
assert_admin(count($journey)===8 && count(array_unique(array_column($journey,2)))===8,'owner journey uses eight distinct canonical routes');
assert_admin($journey[4][2]==='admin.php?page=sparksprint-contracts' && $journey[5][2]==='admin.php?page=sparksprint-commerce','contract then payment evidence links are in sequence');
ob_start();ssrd_owner_widget_journey();assert_admin(ob_get_clean()==='','direct journey widget invocation denies without capability');
