<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/visual-widgets.php';

/** Existing Sales manager capability is the authorization boundary. */
function ssrd_manager_authorized() {
    return is_user_logged_in() && class_exists('SparkSprint_Sales') &&
        current_user_can(SparkSprint_Sales::MANAGE_CAP);
}

/** Read only the manager-accessible Sales assignment/activity records, never the Leads table. */
function ssrd_manager_data($today, $week_start) {
    if (!ssrd_manager_authorized()) return null;
    global $wpdb;
    $assignments = SparkSprint_Sales::table();
    $logs = SparkSprint_Sales::logs();
    $old_suppress = $wpdb->suppress_errors(true);
    try {
        foreach (array($assignments, $logs) as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) return null;
        }
        $rows = $wpdb->get_results("SELECT status, COUNT(*) AS total FROM {$assignments} GROUP BY status LIMIT 101");
        if ($wpdb->last_error || !is_array($rows) || count($rows)>100) return null;
        $stages = array_fill_keys(SparkSprint_Sales::statuses(), 0);
        $unknown = 0;
        foreach ($rows as $row) {
            if (array_key_exists($row->status, $stages)) $stages[$row->status] = (int)$row->total;
            else $unknown += (int)$row->total;
        }
        $followups = $wpdb->get_row($wpdb->prepare(
            "SELECT SUM(CASE WHEN next_followup < %s THEN 1 ELSE 0 END) AS overdue,
                    SUM(CASE WHEN next_followup = %s THEN 1 ELSE 0 END) AS today
             FROM {$assignments} WHERE status IN (%s,%s,%s) AND next_followup IS NOT NULL",
            $today, $today, 'Assigned', 'In progress', 'Follow-up'
        ));
        if ($wpdb->last_error || !$followups) return null;
        $activity = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(log.duration_seconds),0) AS seconds
             FROM {$logs} AS log INNER JOIN {$assignments} AS assignment ON assignment.id=log.assignment_id
             WHERE log.occurred_at >= %s", $week_start
        ));
        if ($wpdb->last_error || !$activity) return null;
        // Never return contact info, notes or permission evidence to the view. The existing
        // call_permission API uses the evidence server-side and rechecks live CRM consent.
        $recent = $wpdb->get_results(
            "SELECT id,source,lead_reference,assigned_user,status,next_followup,permission_state,permission_evidence,permission_reviewed_at
             FROM {$assignments} ORDER BY id DESC LIMIT 20"
        );
        if ($wpdb->last_error || !is_array($recent)) return null;
        $cards = array();
        $actor = get_current_user_id();
        foreach ($recent as $row) {
            // Managers may see all assignments per Sales' existing can_view rule.
            if (!SparkSprint_Sales::can_view($row, $actor, true)) continue;
            $person = get_userdata((int)$row->assigned_user);
            $name = $person ? $person->display_name : '';
            $allowed = SparkSprint_Sales::call_permission($row);
            // Do not copy the note/evidence fields into the returned data.
            $cards[] = array(
                'id'=>(int)$row->id, 'source'=>(string)$row->source, 'reference'=>(string)$row->lead_reference,
                'assignee'=>$name !== '' ? $name : 'User #'.(int)$row->assigned_user,
                'status'=>(string)$row->status, 'next_followup'=>(string)$row->next_followup,
                'permission_state'=>(string)$row->permission_state, 'permission_reviewed'=>$allowed,
            );
        }
        return array(
            'stages'=>$stages, 'unknown'=>$unknown,
            'total'=>array_sum($stages)+$unknown,
            'open'=>($stages['Assigned'] ?? 0)+($stages['In progress'] ?? 0)+($stages['Follow-up'] ?? 0),
            'overdue'=>(int)$followups->overdue, 'today'=>(int)$followups->today,
            'activity_count'=>(int)$activity->total, 'activity_seconds'=>(int)$activity->seconds, 'recent'=>$cards
        );
    } finally {
        $wpdb->suppress_errors($old_suppress);
    }
}

function ssrd_manager_badge($text, $tone) {
    // Tone only controls presentation; the text remains independently understandable.
    $tone = in_array($tone, array('green','red','neutral'), true) ? $tone : 'neutral';
    return '<span class="ssrd-badge ssrd-badge--'.esc_attr($tone).'">'.esc_html($text).'</span>';
}

/** Main role dashboard entry: no mutations, no logging, no external contacts. */
function sparksprint_dashboard_manager() {
    if (!ssrd_manager_authorized()) {
        return '<section class="ssrd-card"><h2>Sales Manager</h2><p>This dashboard is unavailable to your account.</p></section>';
    }
    $today = wp_date('Y-m-d');
    $data = ssrd_manager_data($today, gmdate('Y-m-d H:i:s', time()-7*DAY_IN_SECONDS));
    if ($data === null) {
        return '<section class="ssrd-card"><h2>Sales Manager</h2><p>Sales data is unavailable. Verify the existing Sales plugin and storage before relying on reports.</p></section>';
    }
    $url = add_query_arg('page', SparkSprint_Sales::PAGE, admin_url('admin.php'));
    $url = apply_filters('sparksprint_sales_workspace_url', $url);
    if (class_exists('SparkSprint_Portal') && is_callable(array('SparkSprint_Portal','url')) && $url === SparkSprint_Portal::url()) {
        $url .= '#ss-portal-sales';
    }
    ob_start();
    echo '<div class="ssrd-summary-actions"><p class="ssrd-note">Assignment stages are not revenue or outreach permission.</p>';
    printf('<a class="ssrd-button" href="%s">Sales work</a></div>', esc_url($url));
    $review_needed=0;$held=0;
    foreach($data['recent'] as $record){
        if(!in_array($record['status'],['Assigned','In progress','Follow-up'],true))continue;
        if($record['permission_state']==='opted_out')$held++;
        elseif(!$record['permission_reviewed'])$review_needed++;
    }
    $focus=$data['overdue']?'Start with overdue follow-ups. Check current contact permission before any activity.':
        ($data['today']?'Review follow-ups due today and confirm current contact permission.':
        ($review_needed?'Review open assignments that lack recorded permission; do not contact until authorized.':
        ($data['open']?'Review the next scheduled open assignment.':'No open sales assignments are reported. Review the authorized sales workspace.')));
    echo '<section class="ssrd-card ssrd-daily" id="ssrd-manager-today" aria-label="Daily sales manager focus"><h3>Today’s sales focus</h3><p class="ssrd-note">'.esc_html($focus).'</p>';
    echo '<p>'.(int)$review_needed.' need permission review · '.(int)$held.' opted out among the latest 20 visible assignments. Counts are not permission to contact.</p>';
    printf('<a href="%s">Review sales assignments</a></section>',esc_url($url));
    echo '<div class="ssrd-grid" aria-label="Sales summary">';
    foreach (array(
        array('Total assignments', $data['total'], ''),
        array('Open assignments', $data['open'], ''),
        array('Overdue follow-ups', $data['overdue'], '', $data['overdue'] > 0 ? ssrd_manager_badge('Needs attention','red') : ssrd_manager_badge('None overdue','green')),
        array('Due today', $data['today'], 'Site time zone'),
        array('Activity logs (7 days)', $data['activity_count'], 'Manually logged'),
        array('Logged duration (7 days)', round($data['activity_seconds']/60,1), 'Minutes')
    ) as $item) {
        printf('<article class="ssrd-kpi">%s<strong>%s</strong>%s%s</article>',
            ssrd_visual_metric_head($item[0]), esc_html((string)$item[1]), $item[2]!==''?'<small>'.esc_html($item[2]).'</small>':'', $item[3] ?? '');
    }
    echo '</div><section class="ssrd-card"><h2>Assignment status</h2><p class="ssrd-note">Sales assignments, not the Leads CRM pipeline.</p><div class="ssrd-bars">';
    $max=max(1,...array_values($data['stages']));
    foreach ($data['stages'] as $label=>$count) {
        printf('<div><label>%s: %d <meter min="0" max="%d" value="%d">%d</meter></label></div>',esc_html($label),$count,$max,$count,$count);
    }
    echo '</div>';
    if ($data['unknown']) printf('<p>%d assignment(s) have an unrecognized stored status; review them in Sales.</p>', $data['unknown']);
    echo '</section><section class="ssrd-card"><h2>Recent assignments</h2><p class="ssrd-note">Latest 20, with overdue/due and permission-review items first. Call permission requires current Sales and CRM checks.</p>';
    if (!$data['recent']) {
        echo '<p>No assignments recorded yet. Create an assignment using the authorized Sales workspace.</p></section>';
    } else {
        echo '<div class="ssrd-table-wrap"><table class="ssrd-table" data-ss-record-table="Assigned work" data-ss-record-columns="0,1,2,3,4"><caption>Recent assigned work</caption><thead><tr><th scope="col">Reference</th><th scope="col">Assignee</th><th scope="col">Status</th><th scope="col">Follow-up</th><th scope="col">Permission check</th></tr></thead><tbody>';
        $recent=$data['recent'];
        usort($recent,static function($a,$b) use($today){
            $priority=static function($r)use($today){
                if($r['status']==='Closed')return [4,'',$r['id']];
                if($r['next_followup']!==''&&$r['next_followup']<$today)return [0,$r['next_followup'],$r['id']];
                if($r['next_followup']===$today)return [1,$r['next_followup'],$r['id']];
                if(!$r['permission_reviewed'])return [2,$r['next_followup']?:'9999-12-31',$r['id']];
                return [3,$r['next_followup']?:'9999-12-31',$r['id']];
            };
            return $priority($a)<=>$priority($b);
        });
        foreach ($recent as $row) {
            $status_tone=$row['status']==='Closed' ? 'green' : 'neutral';
            $date=$row['next_followup'];
            $due_bad=$date!=='' && $date<$today && $row['status']!=='Closed';
            $permission=$row['permission_state']==='opted_out' ? ssrd_manager_badge('Do not contact','red') :
                ($row['permission_reviewed'] ? ssrd_manager_badge('Manager review recorded','green') : ssrd_manager_badge('Blocked / review needed','red'));
            $call=is_callable(['SparkSprint_VoIP','assignment_button'])?SparkSprint_VoIP::assignment_button((int)$row['id']):'';
            printf('<tr><th scope="row">#%d · %s: %s</th><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
                $row['id'], esc_html($row['source']), esc_html($row['reference']), esc_html($row['assignee']),
                ssrd_manager_badge($row['status'],$status_tone),
                $date==='' ? 'Not scheduled' : ($due_bad ? ssrd_manager_badge($date.' · Overdue','red') : esc_html($date)),
                $permission.$call);
        }
        echo '</tbody></table></div></section>';
    }
    return (string)ob_get_clean();
}
