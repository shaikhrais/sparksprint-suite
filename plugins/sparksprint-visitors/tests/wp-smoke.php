<?php
defined('ABSPATH') || exit;
$checks=array(
    class_exists('SparkSprint_Visitors'),
    SparkSprint_Visitors::day('2024-02-29') === true,
    SparkSprint_Visitors::day('2025-02-29') === false,
    SparkSprint_Visitors::numbers(array('views'=>'9','users'=>'0'))['users'] === 0,
    SparkSprint_Visitors::numbers(array('views'=>'-1')) === false,
    SparkSprint_Visitors::numbers(array('views'=>array())) === false,
    SparkSprint_Visitors::numbers(array('views'=>'0'))['sessions'] === null,
    SparkSprint_Visitors::normalize_id('G-TESTABC123') === 'G-TESTABC123',
    SparkSprint_Visitors::normalize_id('javascript:alert(1)') === '',
    SparkSprint_Visitors::tags('G-TESTABC123 GTM-TEST1234 G-TESTABC123') === array('G-TESTABC123','GTM-TEST1234'),
    SparkSprint_Visitors::summary(array(array('values'=>array('views'=>0)),array('values'=>array('views'=>3))))['totals']['views'] === 3,
    SparkSprint_Visitors::summary(array(array('values'=>array('views'=>0)),array('values'=>array())))['totals']['views'] === null,
    SparkSprint_Visitors::summary(array())['totals']['users'] === null,
);
foreach($checks as $i=>$ok) if(!$ok) throw new RuntimeException('Visitors assertion '.($i+1).' failed');
update_option(SparkSprint_Visitors::RECORDS,array(wp_date('Y-m-d')=>array('values'=>array('views'=>0))));
ob_start(); SparkSprint_Visitors::screen(); $html=ob_get_clean();
if (strpos($html,'SparkSprint Integrity &amp; Visitors Manager')===false || strpos($html,'Daily history')===false || strpos($html,'Unknown')===false || strpos($html,'ss_visitors_record')===false) throw new RuntimeException('Visitors dashboard rendering failed');
delete_option(SparkSprint_Visitors::RECORDS);
echo count($checks)." visitors assertions passed.\n";
