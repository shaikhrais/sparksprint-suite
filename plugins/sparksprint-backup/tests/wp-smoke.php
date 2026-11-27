<?php
// Disposable WordPress only: no archives, downloads, or external transports.
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local') throw new RuntimeException('Synthetic local WordPress only');
if (!class_exists('SparkSprint_Backup')) throw new RuntimeException('Backup activation missing');
$ss_backup_checks = [
    has_action('admin_post_' . SparkSprint_Backup::ACTION, ['SparkSprint_Backup','download']) !== false,
    has_action('wp_ajax_sparksprint_backup_progress', ['SparkSprint_Backup','status']) !== false,
    !SparkSprint_Transfer_Manager::available(), // private storage is unconfigured in synthetic CI
];
$ss_backup_status = SparkSprint_Public_Assets::status();
$ss_backup_checks[] = is_array($ss_backup_status) && in_array($ss_backup_status['state'],['missing','empty','blocked'],true);
ob_start();
SparkSprint_Backup::screen();
$ss_backup_screen = ob_get_clean();
$ss_backup_checks[] = strpos($ss_backup_screen,'Backup &amp; recovery') !== false;
$ss_backup_checks[] = strpos($ss_backup_screen,'archive_password') !== false;
$ss_backup_checks[] = strpos($ss_backup_screen,'spark' . 'sprint_backup_create') !== false;
$ss_backup_checks[] = strpos($ss_backup_screen,'AES-256') !== false;
foreach ($ss_backup_checks as $i=>$pass) if (!$pass) throw new RuntimeException('Backup smoke assertion '.($i+1));
echo count($ss_backup_checks)." Backup runtime checks passed; no archive or transport requested.\n";
