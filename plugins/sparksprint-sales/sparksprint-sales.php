<?php
/**
 * Plugin Name: SparkSprint Sales
 * Description: Private assignment and manually logged sales activity; never places calls or sends messages.
 * Version: 0.3.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * Text Domain: sparksprint-sales
 */
if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/lifecycle.php';
require_once __DIR__ . '/includes/audit-report.php';

final class SparkSprint_Sales {
    const VERSION = '0.3.1';
    const PAGE = 'sparksprint-sales';
    const MANAGE_CAP = 'sparksprint_sales_manage';
    const WORK_CAP = 'sparksprint_sales_work';

    public static function boot() {
        SparkSprint_Sales_Audit_Report::boot();
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_init', array(__CLASS__, 'maybe_upgrade'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_styles'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_styles'));
        add_action('admin_post_ss_sales_assign', array(__CLASS__, 'assign'));
        add_action('admin_post_ss_sales_update', array(__CLASS__, 'update'));
        add_action('admin_post_ss_sales_log', array(__CLASS__, 'log'));
        add_action('admin_post_ss_sales_lifecycle', array(__CLASS__, 'lifecycle'));
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'sparksprint_sales_assignments';
    }

    public static function logs() {
        global $wpdb;
        return $wpdb->prefix . 'sparksprint_sales_logs';
    }

    public static function install($network_wide = false, $fail_hard = true) {
        if ($network_wide && is_multisite()) {
            wp_die('Activate SparkSprint Sales on individual sites only.');
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $logs = self::logs();
        $collation = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source varchar(20) NOT NULL,
            lead_reference varchar(80) NOT NULL,
            assigned_user bigint(20) unsigned NOT NULL,
            manager_user bigint(20) unsigned NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'Assigned',
            permission_state varchar(20) NOT NULL DEFAULT 'blocked',
            permission_evidence text NULL,
            permission_reviewed_at datetime NULL,
            next_followup date NULL,
            qualification varchar(20) NOT NULL DEFAULT 'Unreviewed',
            requirements text NULL,
            appointment_status varchar(20) NOT NULL DEFAULT 'Not planned',
            appointment_at datetime NULL,
            lifecycle longtext NULL,
            lifecycle_revision bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY source_ref (source,lead_reference),
            KEY assigned_user (assigned_user),
            KEY followup (next_followup)
        ) {$collation};");
        dbDelta("CREATE TABLE {$logs} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            assignment_id bigint(20) unsigned NOT NULL,
            actor_user bigint(20) unsigned NOT NULL,
            direction varchar(10) NOT NULL,
            duration_seconds int(10) unsigned NOT NULL DEFAULT 0,
            outcome varchar(30) NOT NULL,
            notes text NULL,
            occurred_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY assignment_id (assignment_id),
            KEY actor_user (actor_user)
        ) {$collation};");
        foreach (array($table, $logs) as $name) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($name))) !== $name) {
                if ($fail_hard) wp_die('SparkSprint Sales could not create its private storage.');
                return false;
            }
        }
        add_role('sparksprint_sales_manager', 'SparkSprint Sales Manager', array('read' => true, self::WORK_CAP => true, self::MANAGE_CAP => true));
        add_role('sparksprint_sales_agent', 'SparkSprint Sales Agent', array('read' => true, self::WORK_CAP => true));
        foreach (array('administrator', 'sparksprint_sales_manager') as $role_name) {
            $role = get_role($role_name);
            if ($role) {
                $role->add_cap(self::MANAGE_CAP);
                $role->add_cap(self::WORK_CAP);
            }
        }
        $agent = get_role('sparksprint_sales_agent');
        if ($agent) {
            $agent->add_cap(self::WORK_CAP);
        }
        // Do not mark an incomplete migration ready. Existing records remain untouched.
        foreach (array('qualification', 'requirements', 'appointment_status', 'appointment_at', 'lifecycle', 'lifecycle_revision') as $column) {
            if ($wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", $wpdb->esc_like($column))) !== $column) {
                if ($fail_hard) wp_die('SparkSprint Sales could not complete its private storage upgrade.');
                return false;
            }
        }
        update_option('sparksprint_sales_schema_version', self::VERSION, false);
        return self::schema_ready();
    }

    public static function maybe_upgrade() {
        static $attempted = false;
        if (!$attempted && current_user_can('manage_options') && !self::schema_ready()) {
            $attempted = true;
            self::install(false, false);
        }
    }

    public static function schema_ready() {
        return get_option('sparksprint_sales_schema_version') === self::VERSION;
    }

    public static function enqueue_styles() {
        if (current_user_can(self::WORK_CAP) || current_user_can(self::MANAGE_CAP)) {
            wp_enqueue_style('sparksprint-sales', plugin_dir_url(__FILE__) . 'assets/sales.css', array(), self::VERSION);
        }
    }

    public static function qualifications() {
        return array('Unreviewed', 'Qualified', 'Not qualified');
    }

    public static function appointment_statuses() {
        return array('Not planned', 'Requested', 'Scheduled', 'Completed', 'Cancelled');
    }

    /** Local office time entered by a sales user; database stores UTC. No booking is made. */
    public static function appointment_utc($value) {
        if ($value === '') return null;
        $date = date_create_immutable_from_format('!Y-m-d\TH:i', $value, wp_timezone());
        if (!$date || $date->format('Y-m-d\TH:i') !== $value || (int)$date->format('Y') < 1000) return false;
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function statuses() {
        return array('Assigned', 'In progress', 'Follow-up', 'Closed');
    }

    public static function outcomes() {
        return array('No answer', 'Conversation', 'Interested', 'Appointment discussed', 'Appointment agreed', 'Not interested', 'Opt-out requested', 'Other');
    }

    private static function field($input, $key) {
        return isset($input[$key]) && is_string($input[$key]) ? wp_unslash($input[$key]) : '';
    }

    private static function limit($value, $length) {
        return function_exists('mb_substr') ? mb_substr($value, 0, $length) : substr($value, 0, $length);
    }

    public static function valid_date($value) {
        if ($value === '') {
            return null;
        }
        $date = date_create_immutable_from_format('!Y-m-d', $value, new DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d') === $value && (int) $date->format('Y') >= 1000 ? $value : false;
    }

    public static function user_can_handle($user_id) {
        $user = get_userdata($user_id);
        return $user && (user_can($user, self::WORK_CAP) || user_can($user, self::MANAGE_CAP));
    }

    public static function can_view($assignment, $user_id, $manager) {
        return $assignment && ($manager || (int) $assignment->assigned_user === (int) $user_id);
    }

    /** Optional read-only adapter. No contact information is copied into sales storage. */
    public static function linked_lead($source, $reference) {
        if ($source !== 'leads' || !class_exists('SparkSprint_Leads') || !preg_match('/^[1-9][0-9]{0,17}$/D', $reference)) {
            return null;
        }
        global $wpdb;
        $table = SparkSprint_Leads::table();
        // Adapter intentionally reads only the minimum needed business label and live consent flags.
        return $wpdb->get_row($wpdb->prepare("SELECT id, business, service, reply_consent, marketing_consent, opted_out FROM {$table} WHERE id = %d", (int) $reference));
    }

    public static function call_permission($assignment) {
        if (!$assignment || $assignment->status === 'Closed' || $assignment->permission_state !== 'approved' || empty($assignment->permission_evidence) || empty($assignment->permission_reviewed_at)) {
            return false;
        }
        if ($assignment->source === 'leads') {
            $lead = self::linked_lead($assignment->source, $assignment->lead_reference);
            // Reply or marketing permission alone does not establish telephone permission:
            // the manager must have recorded separate evidence; a missing record or opt-out blocks.
            return $lead && !(int) $lead->opted_out && ((int) $lead->reply_consent || (int) $lead->marketing_consent);
        }
        return $assignment->source === 'manual';
    }

    private static function guard($action, $manager_required = false) {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('Method not allowed.', '', array('response' => 405));
        }
        $manager = current_user_can(self::MANAGE_CAP);
        if (($manager_required && !$manager) || (!$manager && !current_user_can(self::WORK_CAP))) {
            wp_die('Access denied.', '', array('response' => 403));
        }
        check_admin_referer($action);
        if (!self::schema_ready()) wp_die('Sales storage upgrade required. Ask an administrator.', '', array('response' => 503));
        return $manager;
    }

    private static function workspace_url() {
        return apply_filters('sparksprint_sales_workspace_url', add_query_arg('page', self::PAGE, admin_url('admin.php')));
    }

    private static function redirect($result) {
        wp_safe_redirect(add_query_arg(array('ss_sales_result' => $result), self::workspace_url()) . '#ss-portal-sales', 303);
        exit;
    }

    public static function get_assignment($id) {
        global $wpdb;
        $table = self::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
    }

    /** Internal creation API for authorized manager controller and disposable smoke tests. */
    public static function create_assignment($source, $reference, $assignee, $manager_id) {
        if (!in_array($source, array('manual', 'leads'), true) || !preg_match('/^[A-Za-z0-9_.:-]{1,80}$/D', $reference) || !self::user_can_handle($assignee)) {
            return 'invalid';
        }
        if ($source === 'leads' && !self::linked_lead($source, $reference)) {
            return 'invalid';
        }
        global $wpdb;
        $table = self::table();
        $find = $wpdb->prepare("SELECT id FROM {$table} WHERE source = %s AND lead_reference = %s", $source, $reference);
        if ($wpdb->get_var($find)) {
            return 'duplicate';
        }
        $at = current_time('mysql', true);
        $old_suppress = $wpdb->suppress_errors(true);
        $created = $wpdb->insert($table, array(
            'source' => $source, 'lead_reference' => $reference,
            'assigned_user' => $assignee, 'manager_user' => $manager_id,
            'permission_state' => 'blocked', 'status' => 'Assigned',
            'created_at' => $at, 'updated_at' => $at,
        ));
        $wpdb->suppress_errors($old_suppress);
        return $created !== false ? 'created' : ($wpdb->get_var($find) ? 'duplicate' : 'invalid');
    }

    public static function assign() {
        self::guard('ss_sales_assign', true);
        self::redirect(self::create_assignment(
            self::field($_POST, 'source'), trim(self::field($_POST, 'lead_reference')),
            absint(self::field($_POST, 'assigned_user')), get_current_user_id()
        ));
    }

    public static function update() {
        self::guard('ss_sales_update');
        $result = self::save_work($_POST);
        if ($result === 'forbidden') wp_die('Access denied.', '', array('response' => 403));
        self::redirect($result);
    }

    /** Scoped internal service used only after the controller's nonce check. */
    public static function save_work($input) {
        $manager = current_user_can(self::MANAGE_CAP);
        if ((!$manager && !current_user_can(self::WORK_CAP)) || !self::schema_ready()) return 'forbidden';
        global $wpdb;
        $id = absint(self::field($input, 'assignment_id'));
        $row = self::get_assignment($id);
        $actor = get_current_user_id();
        if (!self::can_view($row, $actor, $manager)) {
            return 'forbidden';
        }
        $status = self::field($input, 'status');
        $date = self::valid_date(self::field($input, 'next_followup'));
        if (!in_array($status, self::statuses(), true) || $date === false) {
            return 'invalid';
        }
        $data = array('status' => $status, 'next_followup' => $date, 'updated_at' => current_time('mysql', true));
        // Only new-form submissions change these fields, so an older cached form cannot clear them.
        if (isset($input['qualification'])) {
            $qualification = self::field($input, 'qualification');
            $appointment_status = self::field($input, 'appointment_status');
            $appointment = self::appointment_utc(self::field($input, 'appointment_at'));
            if (!in_array($qualification, self::qualifications(), true) ||
                !in_array($appointment_status, self::appointment_statuses(), true) || $appointment === false ||
                (in_array($appointment_status, array('Scheduled', 'Completed'), true) && $appointment === null)) return 'invalid';
            $data['qualification'] = $qualification;
            $data['requirements'] = self::limit(sanitize_textarea_field(self::field($input, 'requirements')), 2000);
            $data['appointment_status'] = $appointment_status;
            $data['appointment_at'] = $appointment_status === 'Not planned' ? null : $appointment;
        }
        if (self::field($input, 'optout') === '1') {
            $data['permission_state'] = 'opted_out';
            $data['permission_reviewed_at'] = current_time('mysql', true);
        } elseif ($manager) {
            $receiver = absint(self::field($input, 'assigned_user'));
            $state = self::field($input, 'permission_state');
            $evidence = self::limit(sanitize_textarea_field(self::field($input, 'permission_evidence')), 2000);
            if (!self::user_can_handle($receiver) || !in_array($state, array('blocked', 'approved', 'opted_out'), true)
                || ($state === 'approved' && trim($evidence) === '')) {
                return 'invalid';
            }
            $data['assigned_user'] = $receiver;
            $data['manager_user'] = $actor;
            if ($row->permission_state !== 'opted_out') {
                $data['permission_state'] = $state;
                $data['permission_evidence'] = $evidence;
                $data['permission_reviewed_at'] = current_time('mysql', true);
            }
        }
        $where = array('id' => $id, 'permission_state' => $row->permission_state, 'assigned_user' => $row->assigned_user);
        if (!$manager) {
            $where['assigned_user'] = $actor;
        }
        // Conditional write protects a concurrent opt-out from being reopened by a stale form.
        $result = $wpdb->update(self::table(), $data, $where);
        if ($result === false) {
            return 'invalid';
        }
        if ($result === 0) {
            $fresh = self::get_assignment($id);
            if (!$fresh || $fresh->permission_state !== $row->permission_state || ((int) $fresh->assigned_user !== (int) $row->assigned_user)) {
                return 'conflict';
            }
        }
        return 'saved';
    }

    public static function log() {
        $manager = self::guard('ss_sales_log');
        global $wpdb;
        $id = absint(self::field($_POST, 'assignment_id'));
        $row = self::get_assignment($id);
        $actor = get_current_user_id();
        if (!self::can_view($row, $actor, $manager)) {
            wp_die('Access denied.', '', array('response' => 403));
        }
        $direction = self::field($_POST, 'direction');
        $duration_text = self::field($_POST, 'duration_seconds');
        $outcome = self::field($_POST, 'outcome');
        if (!in_array($direction, array('inbound', 'outbound'), true) || !preg_match('/^[0-9]{1,5}$/D', $duration_text)
            || (int) $duration_text > 86400 || !in_array($outcome, self::outcomes(), true)) {
            self::redirect('invalid');
        }
        if ($direction === 'outbound' && !self::call_permission($row)) {
            self::redirect('blocked');
        }
        // Opt-out is durable even if insertion of an associated log later fails.
        if ($outcome === 'Opt-out requested') {
            $where = array('id' => $id);
            if (!$manager) {
                $where['assigned_user'] = $actor;
            }
            if ($wpdb->update(self::table(), array('permission_state' => 'opted_out', 'permission_reviewed_at' => current_time('mysql', true)), $where) === false) {
                self::redirect('invalid');
            }
        }
        // Atomically condition insertion on the assignee when a non-manager saves a log.
        $assignments = self::table();
        $logs = self::logs();
        $notes = self::limit(sanitize_textarea_field(self::field($_POST, 'notes')), 2000);
        $query = "INSERT INTO {$logs} (assignment_id,actor_user,direction,duration_seconds,outcome,notes,occurred_at)
                  SELECT id,%d,%s,%d,%s,%s,%s FROM {$assignments} WHERE id = %d";
        $params = array($actor, $direction, (int) $duration_text, $outcome, $notes, current_time('mysql', true), $id);
        if (!$manager) {
            $query .= ' AND assigned_user = %d';
            $params[] = $actor;
        }
        $inserted = $wpdb->query($wpdb->prepare($query, $params));
        self::redirect($inserted === 1 ? 'logged' : 'conflict');
    }

    public static function lifecycle() {
        self::guard('ss_sales_lifecycle', true);
        if (!current_user_can('manage_options')) wp_die('Access denied.', '', array('response'=>403));
        self::redirect(SparkSprint_Sales_Lifecycle::save($_POST));
    }

    public static function menu() {
        add_menu_page('SparkSprint Sales', 'SparkSprint Sales', self::WORK_CAP, self::PAGE, array(__CLASS__, 'screen'), 'dashicons-clipboard', 59);
    }

    private static function user_select($selected) {
        echo '<select name="assigned_user" required><option value="">Choose salesperson</option>';
        // Read eligible users only in managers' UI. IDs are checked again by server handlers.
        foreach (get_users(array('fields' => array('ID', 'display_name'), 'orderby' => 'display_name')) as $user) {
            if (self::user_can_handle((int) $user->ID)) {
                printf('<option value="%d" %s>%s</option>', (int) $user->ID, selected((int) $selected, (int) $user->ID, false), esc_html($user->display_name));
            }
        }
        echo '</select>';
    }

    public static function summary() {
        $manager = current_user_can(self::MANAGE_CAP);
        if ((!$manager && !current_user_can(self::WORK_CAP)) || !self::schema_ready()) return null;
        global $wpdb;
        $actor = get_current_user_id();
        $table = self::table();
        $logs = self::logs();
        $day = wp_date('Y-m-d');
        $now = current_time('mysql', true);
        $scope = $manager ? ' WHERE 1=1' : $wpdb->prepare(' WHERE assigned_user = %d', $actor);
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status <> 'Closed' THEN 1 ELSE 0 END),0) AS open_count,
             COALESCE(SUM(CASE WHEN status <> 'Closed' AND next_followup IS NOT NULL AND next_followup <= %s THEN 1 ELSE 0 END),0) AS due_count,
             COALESCE(SUM(CASE WHEN qualification='Qualified' THEN 1 ELSE 0 END),0) AS qualified_count,
             COALESCE(SUM(CASE WHEN status <> 'Closed' AND appointment_status='Scheduled' AND appointment_at >= %s THEN 1 ELSE 0 END),0) AS appointment_count
             FROM {$table}{$scope}", $day, $now));
        if (!$summary || $wpdb->last_error) return null;
        $activity_scope = $manager ? '' : $wpdb->prepare(' AND a.assigned_user = %d AND l.actor_user = %d', $actor, $actor);
        $activity = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(l.duration_seconds),0) AS seconds
            FROM {$logs} l INNER JOIN {$table} a ON a.id=l.assignment_id WHERE l.occurred_at >= %s{$activity_scope}", gmdate('Y-m-d H:i:s', time()-7*86400)));
        if (!$activity || $wpdb->last_error) return null;
        return array('total'=>(int)$summary->total, 'open'=>(int)$summary->open_count, 'due'=>(int)$summary->due_count,
            'qualified'=>(int)$summary->qualified_count, 'appointments'=>(int)$summary->appointment_count,
            'activity'=>(int)$activity->total, 'seconds'=>(int)$activity->seconds);
    }

    private static function render_summary() {
        $summary = self::summary();
        if (!$summary) { echo '<p role="status">Sales summary unavailable.</p>'; return; }
        $labels = array('total'=>'Assignments', 'open'=>'Open assignments', 'due'=>'Follow-ups due', 'qualified'=>'Qualified assignments',
            'appointments'=>'Upcoming manual appointments', 'activity'=>'Call logs (last 7 days)', 'seconds'=>'Logged seconds (last 7 days)');
        echo '<dl class="ss-sales-kpis" aria-label="Sales activity summary">';
        foreach ($labels as $key=>$label) printf('<div><dt>%s</dt><dd>%d</dd></div>', esc_html($label), $summary[$key]);
        echo '</dl><p>Summary reflects all records in your authorized scope, independent of the list filters. No revenue or completed booking is inferred.</p>';
    }

    private static function render_filters($filters, $manager) {
        // Preserve only entry-point query routing for GET form submission.
        $url = self::workspace_url();
        $parts = wp_parse_url($url);
        $query = array();
        if (!empty($parts['query'])) parse_str($parts['query'], $query);
        $base = remove_query_arg(array_keys($query), $url);
        printf('<form method="get" action="%s" class="ss-sales-filters">', esc_url($base . '#ss-portal-sales'));
        foreach (array('page','ss_portal') as $key) if (isset($query[$key]) && is_string($query[$key])) printf('<input type="hidden" name="%s" value="%s">', esc_attr($key), esc_attr($query[$key]));
        foreach (array('ss_sales_status'=>array('Status',self::statuses()), 'ss_sales_qualification'=>array('Qualification',self::qualifications())) as $key=>$spec) {
            printf('<label>%s <select name="%s"><option value="">All</option>', esc_html($spec[0]), esc_attr($key));
            foreach ($spec[1] as $value) printf('<option value="%s" %s>%s</option>', esc_attr($value), selected($filters[$key] ?? '', $value, false), esc_html($value));
            echo '</select></label>';
        }
        printf('<label>Reference (exact) <input name="ss_sales_reference" type="text" maxlength="80" value="%s"></label>', esc_attr($filters['ss_sales_reference'] ?? ''));
        if ($manager) {
            echo '<label>Assignee <select name="ss_sales_assignee"><option value="">All</option>';
            foreach (get_users(array('fields'=>array('ID','display_name'),'orderby'=>'display_name')) as $user) if (self::user_can_handle((int)$user->ID))
                printf('<option value="%d" %s>%s</option>', (int)$user->ID, selected($filters['ss_sales_assignee'] ?? 0, (int)$user->ID, false), esc_html($user->display_name));
            echo '</select></label>';
        }
        printf('<label><input type="checkbox" name="ss_sales_due" value="1" %s> Follow-ups due</label>', checked($filters['ss_sales_due'] ?? '', '1', false));
        printf('<button class="button">Apply filters</button> <a href="%s">Reset</a></form>', esc_url($url . '#ss-portal-sales'));
    }

    public static function screen() {
        $manager = current_user_can(self::MANAGE_CAP);
        if (!$manager && !current_user_can(self::WORK_CAP)) {
            wp_die('Access denied.', '', array('response' => 403));
        }
        self::maybe_upgrade();
        if (!self::schema_ready()) {
            echo '<p role="status">Sales storage upgrade required. Ask an administrator to complete the plugin update.</p>';
            return;
        }
        global $wpdb;
        $table = self::table();
        $logs = self::logs();
        $actor = get_current_user_id();
        $messages = array('created' => 'Assignment created. Permission defaults to blocked.', 'duplicate' => 'Already assigned. Update the existing record.',
            'invalid' => 'Invalid request or storage error.', 'saved' => 'Assignment saved.', 'logged' => 'Manual activity log saved.',
            'pipeline_saved' => 'Private lifecycle evidence references saved.', 'audit_saved' => 'Private manual audit report saved.', 'audit_bound' => 'Completed audit report bound to the lead milestone.', 'blocked' => 'Outbound activity cannot be logged while permission is blocked.', 'conflict' => 'Assignment changed; refresh and retry.');
        $result = sanitize_key(self::field($_GET, 'ss_sales_result'));
        echo '<div class="wrap ss-sales-workspace"><h1>SparkSprint Sales</h1><p>Manual sales workspace. No calls, messages, recordings or delivery integrations are made. Business references only; no patient or sensitive information.</p>';
        if (isset($messages[$result])) {
            printf('<p role="status">%s</p>', esc_html($messages[$result]));
        }
        self::render_summary();
        $page = max(1, absint(self::field($_GET, 'ss_sales_page')));
        $where = $manager ? ' WHERE 1=1' : $wpdb->prepare(' WHERE assigned_user = %d', $actor);
        $status_filter = self::field($_GET, 'ss_sales_status');
        $qual_filter = self::field($_GET, 'ss_sales_qualification');
        $due_filter = self::field($_GET, 'ss_sales_due');
        $reference_filter = self::field($_GET, 'ss_sales_reference');
        $assignee_filter = $manager ? absint(self::field($_GET, 'ss_sales_assignee')) : 0;
        $filters = array();
        if (in_array($status_filter, self::statuses(), true)) {
            $where .= $wpdb->prepare(' AND status = %s', $status_filter);
            $filters['ss_sales_status'] = $status_filter;
        }
        if (in_array($qual_filter, self::qualifications(), true)) {
            $where .= $wpdb->prepare(' AND qualification = %s', $qual_filter);
            $filters['ss_sales_qualification'] = $qual_filter;
        }
        if ($due_filter === '1') {
            $where .= $wpdb->prepare(" AND status <> 'Closed' AND next_followup IS NOT NULL AND next_followup <= %s", wp_date('Y-m-d'));
            $filters['ss_sales_due'] = '1';
        }
        if (preg_match('/^[A-Za-z0-9_.:-]{1,80}$/D', $reference_filter)) {
            $where .= $wpdb->prepare(' AND lead_reference = %s', $reference_filter);
            $filters['ss_sales_reference'] = $reference_filter;
        }
        if ($assignee_filter && self::user_can_handle($assignee_filter)) {
            $where .= $wpdb->prepare(' AND assigned_user = %d', $assignee_filter);
            $filters['ss_sales_assignee'] = $assignee_filter;
        }
        self::render_filters($filters, $manager);

        $count = $wpdb->get_var("SELECT COUNT(*) FROM {$table}{$where}");
        if ($count === null || $wpdb->last_error) {
            echo '<p role="status">Assignment data unavailable.</p></div>';
            return;
        }
        $count = (int)$count;
        $pages = max(1, (int) ceil($count / 20));
        $page = min($page, $pages);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table}{$where} ORDER BY CASE WHEN status='Closed' THEN 1 ELSE 0 END, CASE WHEN next_followup IS NULL THEN 1 ELSE 0 END, next_followup ASC, id DESC LIMIT %d OFFSET %d", 20, ($page - 1) * 20));
        printf('<p>%d assignments. Page %d of %d.</p>', $count, $page, $pages);
        if ($wpdb->last_error || !is_array($rows)) {
            echo '<p role="status">Assignment data unavailable.</p>';
        } elseif (!$rows) {
            echo '<p>No matching assignments yet.</p>';
        }
        foreach (is_array($rows) ? $rows : array() as $row) {
            if (!self::can_view($row, $actor, $manager)) {
                continue;
            }
            $lead = self::linked_lead($row->source, $row->lead_reference);
            printf('<section class="ss-sales-assignment"><h2>%s: %s</h2>', esc_html($row->source), esc_html($row->lead_reference));
            if ($lead) {
                printf('<p>Business (from Leads): %s</p>', esc_html($lead->business));
            } elseif ($row->source === 'leads') {
                echo '<p>Linked lead unavailable; outbound permission blocked.</p>';
            }
            $allowed = self::call_permission($row);
            printf('<p><strong>Outbound permission: %s</strong> / Local record: %s</p>', $allowed ? 'Manager-reviewed evidence recorded' : 'BLOCKED', esc_html($row->permission_state));
            if ($row->permission_reviewed_at) {
                printf('<p>Review: %s UTC</p>', esc_html($row->permission_reviewed_at));
            }
            SparkSprint_Sales_Lifecycle::render($row);
            SparkSprint_Sales_Audit_Report::render($row);
            printf('<form method="post" action="%s"><input type="hidden" name="action" value="ss_sales_update"><input type="hidden" name="assignment_id" value="%d">', esc_url(admin_url('admin-post.php')), (int) $row->id);
            wp_nonce_field('ss_sales_update');
            echo '<label>Work status <select name="status">';
            foreach (self::statuses() as $status) {
                printf('<option value="%s" %s>%s</option>', esc_attr($status), selected($row->status, $status, false), esc_html($status));
            }
            printf('</select></label> <label>Follow-up <input type="date" name="next_followup" value="%s"></label><br>', esc_attr($row->next_followup ?? ''));
            echo '<fieldset><legend>Qualification and appointment record</legend><label>Qualification <select name="qualification">';
            foreach (self::qualifications() as $qualification) printf('<option value="%s" %s>%s</option>', esc_attr($qualification), selected($row->qualification, $qualification, false), esc_html($qualification));
            printf('</select></label><label>Requirements (business details only)<textarea name="requirements" rows="3" maxlength="2000">%s</textarea></label>', esc_textarea($row->requirements ?? ''));
            echo '<label>Appointment status <select name="appointment_status">';
            foreach (self::appointment_statuses() as $status) printf('<option value="%s" %s>%s</option>', esc_attr($status), selected($row->appointment_status, $status, false), esc_html($status));
            $local = !empty($row->appointment_at) ? wp_date('Y-m-d\TH:i', strtotime($row->appointment_at . ' UTC')) : '';
            printf('</select></label><label>Appointment time (%s) <input type="datetime-local" name="appointment_at" value="%s"></label>', esc_html(wp_timezone_string()), esc_attr($local));
            echo '<p>Internal manual appointment record only; this makes no booking, invitation or call.</p></fieldset>';
            if ($manager) {
                echo '<label>Assigned user ';
                self::user_select($row->assigned_user);
                echo '</label><br><label>Phone permission <select name="permission_state">';
                foreach (array('blocked', 'approved', 'opted_out') as $state) {
                    printf('<option value="%s" %s>%s</option>', esc_attr($state), selected($row->permission_state, $state, false), esc_html($state));
                }
                printf('</select></label><br><label>Evidence (source, date, scope; no contact details)<br><textarea name="permission_evidence" rows="2" cols="55" maxlength="2000">%s</textarea></label><br>', esc_textarea($row->permission_evidence ?? ''));
                echo '<p>Approval records a human review, not legal automation or permission to send. Review each channel independently.</p>';
            }
            if ($row->permission_state !== 'opted_out') {
                echo '<label><input type="checkbox" name="optout" value="1"> Record permanent do-not-contact request</label><br>';
            }
            echo '<button class="button button-primary">Save assignment</button></form><h3>Record completed call manually</h3>';
            printf('<form method="post" action="%s"><input type="hidden" name="action" value="ss_sales_log"><input type="hidden" name="assignment_id" value="%d">', esc_url(admin_url('admin-post.php')), (int) $row->id);
            wp_nonce_field('ss_sales_log');
            echo '<label>Direction <select name="direction"><option value="inbound">Inbound</option>';
            if ($allowed) {
                echo '<option value="outbound">Outbound</option>';
            }
            echo '</select></label> <label>Duration (seconds) <input name="duration_seconds" type="number" min="0" max="86400" value="0" required></label><br><label>Outcome <select name="outcome">';
            foreach (self::outcomes() as $outcome) {
                printf('<option value="%s">%s</option>', esc_attr($outcome), esc_html($outcome));
            }
            echo '</select></label><br><label>Notes (business details only)<br><textarea name="notes" rows="2" cols="55" maxlength="2000"></textarea></label><br><button class="button">Save activity log</button></form>';
            $history = $wpdb->get_results($wpdb->prepare("SELECT actor_user,direction,duration_seconds,outcome,notes,occurred_at FROM {$logs} WHERE assignment_id = %d ORDER BY id DESC LIMIT 10", $row->id));
            echo '<h3>Latest 10 logs</h3><ul>';
            foreach ($history as $entry) {
                printf('<li>%s UTC · user #%d · %s · %d seconds · %s<br>%s</li>', esc_html($entry->occurred_at), (int) $entry->actor_user, esc_html($entry->direction), (int) $entry->duration_seconds, esc_html($entry->outcome), esc_html($entry->notes));
            }
            if (!$history) {
                echo '<li>No activity logged.</li>';
            }
            echo '</ul></section>';
        }
        echo '<p>';
        if ($page > 1) {
            printf('<a class="button" href="%s">Previous</a> ', esc_url(add_query_arg(array_merge($filters, array('ss_sales_page' => $page - 1)), self::workspace_url()) . '#ss-portal-sales'));
        }
        if ($page < $pages) {
            printf('<a class="button" href="%s">Next</a>', esc_url(add_query_arg(array_merge($filters, array('ss_sales_page' => $page + 1)), self::workspace_url()) . '#ss-portal-sales'));
        }
        echo '</p>';
        if ($manager) {
            printf('<h2>Assign a lead reference</h2><form method="post" action="%s"><input type="hidden" name="action" value="ss_sales_assign">', esc_url(admin_url('admin-post.php')));
            wp_nonce_field('ss_sales_assign');
            echo '<p><label>Source <select name="source"><option value="manual">Manual external reference</option>';
            if (class_exists('SparkSprint_Leads')) {
                echo '<option value="leads">SparkSprint Leads ID</option>';
            }
            echo '</select></label></p><p><label>Reference (not personal contact details) <input name="lead_reference" type="text" maxlength="80" required></label></p><p><label>Assign to ';
            self::user_select(0);
            echo '</label></p><button class="button button-primary">Create blocked assignment</button></form>';
        }
        echo '</div>';
    }
}
register_activation_hook(__FILE__, array('SparkSprint_Sales', 'install'));
SparkSprint_Sales::boot();
