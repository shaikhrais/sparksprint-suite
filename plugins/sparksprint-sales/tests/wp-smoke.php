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
$old_get = $_GET;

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
    // Exercise actual role-scoped update service and rendered workspace, not just validators.
    $reference_two = $reference . '-manager';
    ss_sales_assert(SparkSprint_Sales::schema_ready(), 'Reporting and work entry schema ready');
    ss_sales_assert(SparkSprint_Sales::create_assignment('manual', $reference_two, $manager, $manager) === 'created', 'Create additional manager-only assignment');
    $other = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE source = 'manual' AND lead_reference = %s", $reference_two));
    ss_sales_assert($other && (int)$other->assigned_user === $manager, 'Separate assignment belongs to manager');
    $next = wp_date('Y-m-d');
    $appointment = wp_date('Y-m-d\TH:i', time() + 86400);
    $input = array('assignment_id'=>(string)$row->id, 'status'=>'Follow-up','next_followup'=>$next,
        'qualification'=>'Qualified','requirements'=>'Synthetic SEO work','appointment_status'=>'Scheduled','appointment_at'=>$appointment,
        'assigned_user'=>(string)$manager,'permission_state'=>'approved','permission_evidence'=>'Agent cannot approve');
    wp_set_current_user($agent);
    ss_sales_assert(SparkSprint_Sales::save_work(array_merge($input,array('appointment_at'=>'2026-02-30T12:00'))) === 'invalid', 'Impossible appointment rejected server-side');
    ss_sales_assert(SparkSprint_Sales::save_work(array_merge($input,array('appointment_at'=>''))) === 'invalid', 'Scheduled appointment requires a time');
    ss_sales_assert(SparkSprint_Sales::save_work(array_merge($input,array('assignment_id'=>(string)$other->id))) === 'forbidden', 'Agent cannot modify another assignment');
    ss_sales_assert(SparkSprint_Sales::save_work($input) === 'saved', 'Agent records qualification, requirements, follow-up and manual appointment');
    $fresh = SparkSprint_Sales::get_assignment($row->id);
    ss_sales_assert($fresh->qualification==='Qualified' && $fresh->requirements==='Synthetic SEO work' && $fresh->next_followup===$next, 'Qualification and follow-up persist');
    ss_sales_assert($fresh->appointment_status==='Scheduled' && $fresh->appointment_at===SparkSprint_Sales::appointment_utc($appointment), 'Appointment persisted in UTC');
    ss_sales_assert($fresh->permission_state==='blocked' && (int)$fresh->assigned_user===$agent, 'Agent cannot elevate permission or reassign');
    ss_sales_assert(1===SparkSprint_Sales::summary()['qualified'] && 1===SparkSprint_Sales::summary()['appointments'], 'Agent sees own actual qualified and scheduled counts');
    $_GET = array('ss_sales_qualification'=>'Qualified','ss_sales_assignee'=>(string)$manager);
    ob_start();
    SparkSprint_Sales::screen();
    $html = ob_get_clean();
    ss_sales_assert(strpos($html,$reference)!==false && strpos($html,$reference_two)===false, 'Agent frontend form contains own reference only');
    ss_sales_assert(strpos($html,'name="appointment_at"')!==false && strpos($html,'name="requirements"')!==false && strpos($html,'name="permission_state"')===false, 'Agent frontend provides working fields but not permission controls');
    wp_set_current_user($manager);
    ss_sales_assert(SparkSprint_Sales::summary()['total']>=2, 'Manager summary includes all assignment records');
    ss_sales_assert(SparkSprint_Sales::save_work(array_merge($input,array('optout'=>'1'))) === 'saved', 'Manager records opt-out');
    ss_sales_assert(SparkSprint_Sales::save_work($input) === 'saved' && SparkSprint_Sales::get_assignment($row->id)->permission_state==='opted_out', 'Later manager save cannot reopen opt-out');
    $_GET = array('ss_sales_reference'=>$reference_two);
    ob_start();
    SparkSprint_Sales::screen();
    $html=ob_get_clean();
    ss_sales_assert(strpos($html,$reference_two)!==false && strpos($html,'name="permission_state"')!==false && strpos($html,'Create blocked assignment')!==false, 'Manager frontend has scoped filter, reassignment and permission controls');
    wp_set_current_user($subscriber);
    ss_sales_assert(SparkSprint_Sales::summary()===null && SparkSprint_Sales::save_work($input)==='forbidden', 'Subscriber cannot read summary or update work');

} finally {
    $_GET = $old_get;
    wp_set_current_user($old_user);
    foreach (array($reference,$reference.'-manager') as $ref) {
        $id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE source = 'manual' AND lead_reference = %s", $ref));
        if ($id) {
            $wpdb->delete($logs, array('assignment_id' => $id));
            $wpdb->delete($table, array('id' => $id));
        }
    }
    foreach ($users as $id) {
        wp_delete_user($id);
    }
}
