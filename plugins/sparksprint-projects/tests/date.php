<?php
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function add_filter(...$args) {}
require dirname(__DIR__) . '/sparksprint-projects.php';
$cases = ['' => true, '2024-02-29' => true, '2026-02-29' => false, '2026-11-31' => false, '2026-11-01' => true, '2026-2-2' => false];
foreach ($cases as $date => $expect) {
    if (SparkSprint_Delivery_Projects::valid_date((string) $date) !== $expect) {
        throw new RuntimeException('Invalid result for ' . $date);
    }
}
echo "PASS: due date tests\n";
