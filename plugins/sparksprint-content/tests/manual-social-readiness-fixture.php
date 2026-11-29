<?php
define('ABSPATH',__DIR__);
require __DIR__.'/../manual-social-readiness-data.php';
$c='SparkSprint_Manual_Social_Readiness_Data';
$check=static function($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";};
$now=strtotime('2027-01-08T10:00:00+00:00');
$check($c::timestamp('2027-02-30T12:00')===null,'Reject invalid calendar day');
$check($c::time_valid('2027-01-09','2027-01-09T12:00','2027-01-08T09:00:00+00:00','2027-01-09',$now),'Future UTC date within evidence validity');
$check(!$c::time_valid('2027-01-10','2027-01-09T12:00','2027-01-08T09:00:00+00:00','2027-01-10',$now),'Wrong approved planned date');
$check(!$c::time_valid('2027-01-08','2027-01-08T09:45','2027-01-08T09:00:00+00:00','2027-01-09',$now),'Past planned time rejected');
$check(!$c::time_valid('2027-01-09','2027-01-09T12:00','2027-01-08T09:00:00+00:00','2027-01-08',$now),'Planned time after expiry rejected');
$check(!$c::time_valid('2027-01-09','2027-01-09T12:00','2026-12-09T11:00:00+00:00','2027-01-09',$now),'Evidence older than 30 days at planned time rejected');
$check(!$c::time_valid('2027-01-09','2027-01-09T12:00','2027-01-09T09:00:00+00:00','2027-01-09',$now),'Future review date rejected');
$check($c::reference('Synthetic evidence A-1')==='Synthetic evidence A-1','Evidence reference accepted');
$check($c::reference('Access token sample')===null&&$c::reference('https://example.invalid')===null,'URLs and credential-like evidence denied');
