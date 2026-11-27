<?php
// Standalone date tests require PHP but do not require WordPress.
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function add_shortcode(...$args) {}
function add_filter(...$args) {}
require dirname(__DIR__) . '/sparksprint-booking.php';
$cases = [
    '2026-11-27' => true,
    '2024-02-29' => true,
    '2026-02-29' => false,
    '2026-11-31' => false,
    '2026-2-01' => false,
    '2026-00-01' => false,
    '2026-01-01T10:00' => false,
    '' => false,
];
foreach ($cases as $date => $expected) {
    if (SparkSprint_Booking::valid_date($date) !== $expected) {
        throw new RuntimeException('Mismatch: ' . $date);
    }
}
echo "PASS: booking calendar-date validation\n";
