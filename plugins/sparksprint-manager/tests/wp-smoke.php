<?php
/**
 * Run in isolated WordPress: wp eval-file tests/wp-smoke.php with plugin active.
 * Pure logic checks; does not activate or change any plugin.
 */
defined('ABSPATH') || exit;
if (!class_exists('SparkSprint_Manager')) throw new RuntimeException('Activate Manager on isolated staging.');
$catalog = SparkSprint_Manager::catalog();
$checks = array(
    count($catalog) === 25,
    SparkSprint_Manager::classify(false,false,'','','6.6','8.2') === 'Not installed',
    SparkSprint_Manager::classify(true,false,'6.6','7.4','6.6','8.2') === 'Installed, inactive',
    SparkSprint_Manager::classify(true,true,'6.6','7.4','6.6','8.2') === 'Active (runtime not tested)',
    SparkSprint_Manager::classify(true,true,'9.0','7.4','6.6','8.2') === 'Version mismatch',
    SparkSprint_Manager::classify(true,false,'6.6','9.0','6.6','8.2') === 'Version mismatch',
);
foreach ($catalog as $entry) foreach ($entry[1] as $peer) $checks[] = isset($catalog[$peer]);
foreach ($checks as $i=>$pass) if (!$pass) throw new RuntimeException('Failed assertion '.($i+1));
echo count($checks)." manager logic assertions pass.\n";
