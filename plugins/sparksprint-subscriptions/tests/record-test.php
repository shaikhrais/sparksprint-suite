<?php
define('ABSPATH',__DIR__);
require __DIR__.'/../includes/class-record.php';
use SparkSprint\Subscriptions\Record;
function verify($condition) { if (!$condition) { throw new RuntimeException('Test failed'); } }
function rejected($call) { try {$call();} catch (InvalidArgumentException $e) { return; } throw new RuntimeException('Expected validation failure'); }
verify(Record::reference(' plan-1 ') === 'PLAN-1');
verify(Record::cents('19.9') === 1990);
verify(Record::cents('0') === 0);
verify(Record::decimal(10005) === '100.05');
verify(Record::date('2028-02-29') === '2028-02-29');
rejected(static function(){ Record::date('2027-02-29'); });
rejected(static function(){ Record::cents('2e3'); });
rejected(static function(){ Record::cents('-1.00'); });
rejected(static function(){ Record::cents('1.234'); });
rejected(static function(){ Record::reference('<bad>'); });
verify(Record::can_transition('draft','active'));
verify(Record::can_transition('active','paused'));
verify(Record::can_transition('paused','active'));
verify(Record::can_transition('active','cancelled'));
verify(!Record::can_transition('cancelled','active'));
verify(!Record::can_transition('active','draft'));
echo "Subscription validation checks passed.\n";

require __DIR__.'/../includes/class-renewal.php';
function sanitize_textarea_field($v){return trim(strip_tags($v));}
verify(\SparkSprint\Subscriptions\Renewal::period('2028-03-01','2028-03-31','Fictional scope')===['start'=>'2028-03-01','end'=>'2028-03-31','note'=>'Fictional scope']);
verify(\SparkSprint\Subscriptions\Renewal::period('2028-03-31','2028-03-01','Fictional scope')===null);
verify(\SparkSprint\Subscriptions\Renewal::period('2027-02-29','2027-03-31','Fictional scope')===null);
verify(\SparkSprint\Subscriptions\Renewal::period('2028-03-01','2028-03-31','')===null);
echo "Service period validation checks passed.\n";
