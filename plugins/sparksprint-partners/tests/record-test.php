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
echo "Partner referral validation checks passed.\n";
