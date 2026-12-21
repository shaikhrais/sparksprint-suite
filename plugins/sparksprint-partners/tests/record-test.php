<?php
define('ABSPATH',__DIR__);
require __DIR__.'/../includes/class-record.php';
use SparkSprint\Partners\Record;
function verify($condition) {if (!$condition) {throw new RuntimeException('Test failed');}}
verify(Record::reference(' referral-1 ') === 'REFERRAL-1');
try {Record::reference('bad ref'); throw new RuntimeException('Expected rejection');} catch (InvalidArgumentException $e) {}
verify(Record::can_transition('received','qualified'));
verify(Record::can_transition('qualified','converted'));
verify(Record::can_transition('received','closed'));
verify(!Record::can_transition('received','converted'));
verify(!Record::can_transition('converted','qualified'));
verify(!Record::can_transition('closed','received'));
verify(Record::due_date('2028-02-29')==='2028-02-29');
verify(Record::due_date('')==='');
try {Record::due_date('2027-02-29');throw new RuntimeException('Expected rejection');}catch (InvalidArgumentException $e){}
Record::onboarding('active','ready','scope','terms','privacy');
Record::onboarding('prospective','in-review','','','');
try {Record::onboarding('active','in-review','scope','terms','privacy');throw new RuntimeException('Expected rejection');}catch (InvalidArgumentException $e){}
try {Record::onboarding('active','ready','scope','','privacy');throw new RuntimeException('Expected rejection');}catch (InvalidArgumentException $e){}
Record::source('received','source',true);
Record::source('closed','',false);
try {Record::source('received','',true);throw new RuntimeException('Expected rejection');}catch (InvalidArgumentException $e){}
try {Record::source('qualified','',false);throw new RuntimeException('Expected rejection');}catch (InvalidArgumentException $e){}
echo "Partner referral validation checks passed.\n";
