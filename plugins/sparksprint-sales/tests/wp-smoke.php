<?php
// Run in disposable WordPress via WP-CLI only; not production.
if (!defined('ABSPATH') || !class_exists('SparkSprint_Sales')) {
    throw new RuntimeException('Activate SparkSprint Sales in disposable WordPress first.');
}
require_once ABSPATH . 'wp-admin/includes/user.php';

function ss_sales_assert($condition, $description) {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $description);
    }
    echo "PASS: $description\n";
}

global $wpdb;
$table = SparkSprint_Sales::table();
$logs = SparkSprint_Sales::logs();
$old_user = get_current_user_id();
$uuid = wp_generate_uuid4();
$reference = 'synthetic-' . $uuid;
$users = array();

try {
    foreach (array('sparksprint_sales_manager', 'sparksprint_sales_agent', 'subscriber') as $index => $role) {
        $username = 'ss-' . $index . '-' . substr($uuid, 0, 8);
        $id = wp_insert_user(array('user_login' => $username, 'user_pass' => wp_generate_password(), 'user_email' => $username . '@example.test', 'role' => $role));
        ss_sales_assert(!is_wp_error($id) && $id, 'Create synthetic ' . $role);
        $users[] = (int) $id;
    }
    list($manager, $agent, $subscriber) = $users;
    ss_sales_assert(SparkSprint_Sales::user_can_handle($manager), 'Manager is eligible');
    ss_sales_assert(SparkSprint_Sales::user_can_handle($agent), 'Agent is eligible');
    ss_sales_assert(!SparkSprint_Sales::user_can_handle($subscriber), 'Subscriber is ineligible');
    ss_sales_assert(SparkSprint_Sales::create_assignment('manual', $reference, $subscriber, $manager) === 'invalid', 'Reject ineligible assignee');
    ss_sales_assert(SparkSprint_Sales::create_assignment('manual', $reference, $agent, $manager) === 'created', 'Create manual assignment');
    ss_sales_assert(SparkSprint_Sales::create_assignment('manual', $reference, $agent, $manager) === 'duplicate', 'Reject duplicate reference');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE source = 'manual' AND lead_reference = %s", $reference));
    ss_sales_assert($row && $row->permission_state === 'blocked', 'Default permission blocked');
    ss_sales_assert(!SparkSprint_Sales::call_permission($row), 'Cannot accept outbound activity without permission');
    ss_sales_assert(SparkSprint_Sales::can_view($row, $agent, false), 'Assigned agent can see assignment');
    ss_sales_assert(!SparkSprint_Sales::can_view($row, $subscriber, false), 'Unassigned user cannot see assignment');
    ss_sales_assert(SparkSprint_Sales::can_view($row, $manager, true), 'Manager can see assignment under management scope');
    wp_set_current_user($agent);
    ss_sales_assert(current_user_can(SparkSprint_Sales::WORK_CAP) && !current_user_can(SparkSprint_Sales::MANAGE_CAP), 'Agent has scoped role');
    wp_set_current_user($manager);
    ss_sales_assert(current_user_can(SparkSprint_Sales::MANAGE_CAP), 'Manager has assignment-management capability');
    $row->permission_state = 'approved';
    $row->permission_evidence = 'Disposable synthetic review';
    $row->permission_reviewed_at = current_time('mysql', true);
    ss_sales_assert(SparkSprint_Sales::call_permission($row), 'Reviewed manual assignment passes internal gate');
    $row->permission_state = 'opted_out';
    ss_sales_assert(!SparkSprint_Sales::call_permission($row), 'Opt-out blocks');
    $row->permission_state = 'approved';
    $row->source = 'leads';
    $row->lead_reference = '999999999999999999';
    ss_sales_assert(!SparkSprint_Sales::call_permission($row), 'Unavailable linked lead blocks');
    ss_sales_assert(SparkSprint_Sales::valid_date('2026-02-30') === false, 'Impossible follow-up date rejected');
    ss_sales_assert(SparkSprint_Sales::valid_date('2026-12-01') === '2026-12-01', 'Valid date accepted');
} finally {
    wp_set_current_user($old_user);
    $id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE source = 'manual' AND lead_reference = %s", $reference));
    if ($id) {
        $wpdb->delete($logs, array('assignment_id' => $id));
        $wpdb->delete($table, array('id' => $id));
    }
    foreach ($users as $id) {
        wp_delete_user($id);
    }
}
