<?php
/**
 * Run in isolated WordPress: wp eval-file tests/wp-smoke.php with plugin active.
 * Pure logic checks, no persistent records or external actions.
 */
defined('ABSPATH') || exit;
if (!class_exists('SparkSprint_Workflows')) throw new RuntimeException('Activate workflows on isolated staging.');
$checks = array(
    SparkSprint_Workflows::valid_date('2028-02-29') === true,
    SparkSprint_Workflows::valid_date('2026-02-29') === false,
    SparkSprint_Workflows::valid_date('2026-13-01') === false,
    SparkSprint_Workflows::valid_date('') === false,
    SparkSprint_Workflows::reminder('2026-11-26','open','2026-11-27','2026-12-04') === 'overdue',
    SparkSprint_Workflows::reminder('2026-11-27','blocked','2026-11-27','2026-12-04') === 'today',
    SparkSprint_Workflows::reminder('2026-12-04','in_progress','2026-11-27','2026-12-04') === 'upcoming',
    SparkSprint_Workflows::reminder('2026-12-05','open','2026-11-27','2026-12-04') === 'scheduled',
    SparkSprint_Workflows::reminder('2026-11-26','done','2026-11-27','2026-12-04') === 'closed',
    SparkSprint_Workflows::reminder('broken','open','2026-11-27','2026-12-04') === 'unscheduled',
);
foreach ($checks as $i=>$pass) if (!$pass) throw new RuntimeException('Failed assertion '.($i+1));
echo count($checks)." workflow logic assertions pass.\n";
