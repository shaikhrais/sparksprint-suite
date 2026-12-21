<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__);
function add_action(...$args){}
function add_shortcode(...$args){}
function current_user_can($cap){return $cap==='manage_options';}
require dirname(__DIR__).'/sparksprint-reporting.php';
function ft_check($ok,$label){if(!$ok)throw new RuntimeException($label);}
$c='SparkSprint_Founder_Tracker';
ft_check($c::default_start('2026-11-30')==='2026-12'&&$c::default_start('2026-12-01')==='2026-12','First full reporting month');
ft_check(!$c::valid_start('2026-13')&&!$c::valid_start('2199-08')&&!$c::valid_start(array('2026-12')),'Validate full target period');
$rows=$c::targets('2026-12');
ft_check(count($rows)===6&&array_column($rows,'month')===array('2026-12','2027-01','2027-02','2027-03','2027-04','2027-05'),'Six months cross year');
ft_check(array_column($rows,'clients')===array(2,4,6,8,10,12),'Exact client targets');
ft_check(array_column($rows,'mrr')===array(100000,250000,450000,650000,850000,1000000),'Exact CAD cents targets');
ft_check($rows[2]['month_end']==='2027-02-28'&&$c::targets('2028-02')[0]['month_end']==='2028-02-29','Month-end dates account for leap year');
ft_check($c::actuals(array())===array('clients'=>null,'mrr'=>null),'Absent snapshot unknown');
ft_check($c::actuals(array('values'=>array('wins'=>0,'retained'=>0,'mrr'=>0)))===array('clients'=>0,'mrr'=>0),'Explicit known zeros distinct');
ft_check($c::actuals(array('values'=>array('retained'=>2,'wins'=>null,'mrr'=>100000)))===array('clients'=>null,'mrr'=>100000),'Incomplete client counts unknown');
ft_check($c::actuals(array('values'=>array('retained'=>2,'wins'=>3,'mrr'=>450000)))===array('clients'=>5,'mrr'=>450000),'Derived retained plus wins only');
ft_check($c::actuals(array('values'=>array('opening_customers'=>2,'retained'=>3,'wins'=>1,'mrr'=>'1500')))===array('clients'=>null,'mrr'=>null),'Invalid legacy values cannot imply actuals');
ft_check($c::status('2026-12',0,2,'2027-01','2027-01-01 00:00:00')==='Below target','Closed known zero below target');
ft_check($c::status('2026-12',2,2,'2027-01','2027-01-01 00:00:00')==='Met target','Closed known actual met target');
ft_check($c::status('2026-12',2,2,'2027-01','2026-12-30 00:00:00')==='Snapshot not confirmed after month close','Early snapshot is preliminary');
ft_check($c::status('2026-12',2,2,'2026-12')==='Current month; preliminary'&&$c::status('2027-01',2,2,'2026-12')==='Future snapshot; not month-end','No premature target proof');
ft_check($c::status('2026-12',null,2,'2027-01')==='Unknown','Missing actual not a target failure');
$weeks=$c::weeks('2026-12');
ft_check(count($weeks)===26&&array_column($weeks,'week')===range(1,26)&&$weeks[0]['start']==='2026-12-01'&&$weeks[25]['end']==='2027-05-31','26 real consecutive weekly actions');
ft_check(count(array_unique(array_column($weeks,'task')))===26,'Specific unique weekly tasks');
foreach(array('0','27','01',' 1','1e1',array('1'),1) as $bad)ft_check($c::week_number($bad)===0,'Invalid checklist index');
ft_check($c::week_number('1')===1&&$c::week_number('26')===26,'Bounded valid indices');
echo "Founder target, actual-state, date and checklist fixtures passed.\n";
