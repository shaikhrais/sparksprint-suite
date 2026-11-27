<?php
/**
 * Plugin Name: SparkSprint Sales
 * Description: Private assignment and manually logged sales activity; never places calls or sends messages.
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * Text Domain: sparksprint-sales
 */
if (!defined('ABSPATH')) {
    exit;
}

final class SparkSprint_Sales {
    const VERSION = '0.1.0';
    const PAGE = 'sparksprint-sales';
    const MANAGE_CAP = 'sparksprint_sales_manage';
    const WORK_CAP = 'sparksprint_sales_work';

    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_ss_sales_assign', array(__CLASS__, 'assign'));
        add_action('admin_post_ss_sales_update', array(__CLASS__, 'update'));
        add_action('admin_post_ss_sales_log', array(__CLASS__, 'log'));
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'sparksprint_sales_assignments';
    }

    public static function logs() {
        global $wpdb;
        return $wpdb->prefix . 'sparksprint_sales_logs';
    }

    public static function install($network_wide = false) {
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
                wp_die('SparkSprint Sales could not create its private storage.');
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
        update_option('sparksprint_sales_schema_version', self::VERSION, false);
    }

    public static function statuses() {
        return array('Assigned', 'In progress', 'Follow-up', 'Closed');
    }

    public static function outcomes() {
        return array('No answer', 'Conversation', 'Interested', 'Appointment discussed', 'Not interested', 'Opt-out requested', 'Other');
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
        return $wpdb->get_row($wpdb->prepare("SELECT id, business, reply_consent, marketing_consent, opted_out FROM {$table} WHERE id = %d", (int) $reference));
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
        return $manager;
    }

    private static function workspace_url() {
        return apply_filters('sparksprint_sales_workspace_url', add_query_arg('page', self::PAGE, admin_url('admin.php')));
    }

    private static function redirect($result) {
        wp_safe_redirect(add_query_arg(array('ss_sales_result' => $result), self::workspace_url()), 303);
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
        $manager = self::guard('ss_sales_update');
        global $wpdb;
        $id = absint(self::field($_POST, 'assignment_id'));
        $row = self::get_assignment($id);
        $actor = get_current_user_id();
        if (!self::can_view($row, $actor, $manager)) {
            wp_die('Access denied.', '', array('response' => 403));
        }
        $status = self::field($_POST, 'status');
        $date = self::valid_date(self::field($_POST, 'next_followup'));
        if (!in_array($status, self::statuses(), true) || $date === false) {
            self::redirect('invalid');
        }
        $data = array('status' => $status, 'next_followup' => $date, 'updated_at' => current_time('mysql', true));
        if (self::field($_POST, 'optout') === '1') {
            $data['permission_state'] = 'opted_out';
            $data['permission_reviewed_at'] = current_time('mysql', true);
        } elseif ($manager) {
            $receiver = absint(self::field($_POST, 'assigned_user'));
            $state = self::field($_POST, 'permission_state');
            $evidence = self::limit(sanitize_textarea_field(self::field($_POST, 'permission_evidence')), 2000);
            if (!self::user_can_handle($receiver) || !in_array($state, array('blocked', 'approved', 'opted_out'), true)
                || ($state === 'approved' && trim($evidence) === '')) {
                self::redirect('invalid');
            }
            $data['assigned_user'] = $receiver;
            $data['manager_user'] = $actor;
            if ($row->permission_state !== 'opted_out') {
                $data['permission_state'] = $state;
                $data['permission_evidence'] = $evidence;
                $data['permission_reviewed_at'] = current_time('mysql', true);
            }
        }
        $where = array('id' => $id, 'permission_state' => $row->permission_state);
        if (!$manager) {
            $where['assigned_user'] = $actor;
        }
        // Conditional write protects a concurrent opt-out from being reopened by a stale form.
        $result = $wpdb->update(self::table(), $data, $where);
        if ($result === false) {
            self::redirect('invalid');
        }
        if ($result === 0) {
            $fresh = self::get_assignment($id);
            if (!$fresh || $fresh->permission_state !== $row->permission_state || (!$manager && (int) $fresh->assigned_user !== $actor)) {
                self::redirect('conflict');
            }
        }
        self::redirect('saved');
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

    public static function screen() {
        $manager = current_user_can(self::MANAGE_CAP);
        if (!$manager && !current_user_can(self::WORK_CAP)) {
            wp_die('Access denied.', '', array('response' => 403));
        }
        global $wpdb;
        $table = self::table();
        $logs = self::logs();
        $actor = get_current_user_id();
        $messages = array('created' => 'Assignment created. Permission defaults to blocked.', 'duplicate' => 'Already assigned. Update the existing record.',
            'invalid' => 'Invalid request or storage error.', 'saved' => 'Assignment saved.', 'logged' => 'Manual activity log saved.',
            'blocked' => 'Outbound activity cannot be logged while permission is blocked.', 'conflict' => 'Assignment changed; refresh and retry.');
        $result = sanitize_key(self::field($_GET, 'ss_sales_result'));
        echo '<div class="wrap"><h1>SparkSprint Sales</h1><p>Manual sales workspace. No calls, messages, recordings or delivery integrations are made. Business references only; no patient or sensitive information.</p>';
        if (isset($messages[$result])) {
            printf('<p role="status">%s</p>', esc_html($messages[$result]));
        }
        $page = max(1, absint(self::field($_GET, 'ss_sales_page')));
        $where = $manager ? '' : $wpdb->prepare(' WHERE assigned_user = %d', $actor);
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}{$where}");
        $pages = max(1, (int) ceil($count / 20));
        $page = min($page, $pages);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table}{$where} ORDER BY id DESC LIMIT %d OFFSET %d", 20, ($page - 1) * 20));
        printf('<p>%d assignments. Page %d of %d.</p>', $count, $page, $pages);
        if (!$rows) {
            echo '<p>No assignments yet.</p>';
        }
        foreach ($rows as $row) {
            if (!self::can_view($row, $actor, $manager)) {
                continue;
            }
            $lead = self::linked_lead($row->source, $row->lead_reference);
            printf('<section style="background:#fff;border:1px solid #ccd0d4;padding:16px;margin:12px 0"><h2>%s: %s</h2>', esc_html($row->source), esc_html($row->lead_reference));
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
            printf('<form method="post" action="%s"><input type="hidden" name="action" value="ss_sales_update"><input type="hidden" name="assignment_id" value="%d">', esc_url(admin_url('admin-post.php')), (int) $row->id);
            wp_nonce_field('ss_sales_update');
            echo '<label>Work status <select name="status">';
            foreach (self::statuses() as $status) {
                printf('<option value="%s" %s>%s</option>', esc_attr($status), selected($row->status, $status, false), esc_html($status));
            }
            printf('</select></label> <label>Follow-up <input type="date" name="next_followup" value="%s"></label><br>', esc_attr($row->next_followup ?? ''));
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
            printf('<a class="button" href="%s">Previous</a> ', esc_url(add_query_arg(array('ss_sales_page' => $page - 1), self::workspace_url())));
        }
        if ($page < $pages) {
            printf('<a class="button" href="%s">Next</a>', esc_url(add_query_arg(array('ss_sales_page' => $page + 1), self::workspace_url())));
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
