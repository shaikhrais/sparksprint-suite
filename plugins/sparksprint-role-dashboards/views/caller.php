<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/visual-widgets.php';

/** The caller dashboard must never inherit administrator/manager preview privileges. */
function sparksprint_dashboard_caller_allowed() {
    if (!class_exists('SparkSprint_Sales') || !is_user_logged_in()) return false;
    $user=wp_get_current_user();
    return $user && (int)$user->ID>0 && in_array('sparksprint_sales_agent',(array)$user->roles,true)
        && current_user_can(SparkSprint_Sales::WORK_CAP)
        && !current_user_can(SparkSprint_Sales::MANAGE_CAP) && !current_user_can('manage_options');
}

function sparksprint_dashboard_caller_permission($row) {
    if (!SparkSprint_Sales::call_permission($row)) return array('label'=>'Blocked — no reviewed phone permission','good'=>false,'outbound'=>false);
    // A reviewed Sales state is not a full call authorization. VoIP checks local/CRM suppression,
    // current CRM record, exact stored recipient and re-review requirements without exposing the number.
    if (class_exists('SparkSprint_VoIP') && is_callable(array('SparkSprint_VoIP','call_context')) && SparkSprint_VoIP::call_context((int)$row->id)) {
        return array('label'=>'Reviewed record — final call checks required','good'=>true,'outbound'=>true);
    }
    return array('label'=>'Blocked — additional CRM / opt-out checks needed','good'=>false,'outbound'=>false);
}

function sparksprint_dashboard_caller_badge($label,$good) {
    return '<span class="ssrd-badge '.($good?'ssrd-badge--green':'ssrd-badge--red').'">'.esc_html($label).'</span>';
}

/** Scoped queries use trusted Sales table names and the current account ID only, not request filters. */
function sparksprint_dashboard_caller() {
    if (!sparksprint_dashboard_caller_allowed()) {
        return '<section class="ssrd-card"><h2>Caller workspace</h2><p>Caller data is available only to a signed-in, authorized caller account.</p></section>';
    }
    global $wpdb;
    $actor=get_current_user_id();
    $assignments=SparkSprint_Sales::table();
    $logs=SparkSprint_Sales::logs();
    $today=current_time('Y-m-d');
    $week_start=gmdate('Y-m-d 00:00:00',time()-6*86400);
    $week_end=gmdate('Y-m-d 00:00:00',time()+86400);
    $summary=$wpdb->get_row($wpdb->prepare(
        "SELECT COUNT(*) AS total,
         COALESCE(SUM(CASE WHEN status <> 'Closed' THEN 1 ELSE 0 END),0) AS open_count,
         COALESCE(SUM(CASE WHEN status <> 'Closed' AND next_followup IS NOT NULL AND next_followup <= %s THEN 1 ELSE 0 END),0) AS due_count
         FROM {$assignments} WHERE assigned_user=%d",$today,$actor));
    if (!$summary || $wpdb->last_error) return '<section class="ssrd-card"><h2>Caller workspace</h2><p role="status">Assigned work data unavailable. Try again later.</p></section>';
    $activity=$wpdb->get_row($wpdb->prepare(
        "SELECT COUNT(*) AS total, COALESCE(SUM(l.duration_seconds),0) AS seconds
         FROM {$logs} l INNER JOIN {$assignments} a ON a.id=l.assignment_id
         WHERE a.assigned_user=%d AND l.actor_user=%d AND l.occurred_at >= %s AND l.occurred_at < %s",
        $actor,$actor,$week_start,$week_end));
    $activity_ok=$activity && !$wpdb->last_error;
    $rows=$wpdb->get_results($wpdb->prepare(
        "SELECT id,source,lead_reference,assigned_user,status,permission_state,permission_evidence,permission_reviewed_at,next_followup
         FROM {$assignments} WHERE assigned_user=%d
         ORDER BY CASE WHEN status='Closed' THEN 1 ELSE 0 END, CASE WHEN next_followup IS NULL THEN 1 ELSE 0 END, next_followup ASC, id DESC LIMIT 20",$actor));
    $rows_ok=is_array($rows) && !$wpdb->last_error;
    $breakdown=$wpdb->get_results($wpdb->prepare(
        "SELECT l.outcome,COUNT(*) AS total
         FROM {$logs} l INNER JOIN {$assignments} a ON a.id=l.assignment_id
         WHERE a.assigned_user=%d AND l.actor_user=%d AND l.occurred_at >= %s AND l.occurred_at < %s
         GROUP BY l.outcome ORDER BY total DESC LIMIT 10",$actor,$actor,$week_start,$week_end));
    $breakdown_ok=is_array($breakdown) && !$wpdb->last_error;
    $recent=$wpdb->get_results($wpdb->prepare(
        "SELECT l.assignment_id,l.actor_user,a.assigned_user,l.direction,l.duration_seconds,l.outcome,l.occurred_at
         FROM {$logs} l INNER JOIN {$assignments} a ON a.id=l.assignment_id
         WHERE a.assigned_user=%d AND l.actor_user=%d ORDER BY l.id DESC LIMIT 20",$actor,$actor));
    $recent_ok=is_array($recent) && !$wpdb->last_error;

    ob_start();
    echo '<section aria-label="Caller summary"><p class="ssrd-note">Assigned records only. No calls or messages are sent from this dashboard.</p>';
    $focus=(int)$summary->due_count>0?'Start with your due follow-up queue. Review the contact permission shown on each assignment.':
        ((int)$summary->open_count>0?'Review your next scheduled open assignment.':'No open assignments are reported in your current queue.');
    echo '<section class="ssrd-card ssrd-daily" id="ssrd-caller-today" aria-label="Daily caller focus"><h3>Today’s caller focus</h3><p class="ssrd-note">'.esc_html($focus).'</p>';
    echo '<p>Do not contact opted-out or unreviewed records. Recorded permission is not final provider authorization.</p><a href="#ss-portal-sales">Open assigned sales work</a></section>';
    echo '<div class="ssrd-grid">';
    foreach(array(
        'Assigned records'=>(string)(int)$summary->total,
        'Open assignments'=>(string)(int)$summary->open_count,
        'Follow-ups due'=>(string)(int)$summary->due_count,
        'My logged calls · 7 UTC days'=>$activity_ok?(string)(int)$activity->total:'Unavailable',
        'My logged minutes · 7 UTC days'=>$activity_ok?number_format_i18n(((int)$activity->seconds)/60,1):'Unavailable'
    ) as $label=>$value) {
        echo '<article class="ssrd-kpi">'.ssrd_visual_metric_head($label).'<strong>'.esc_html($value).'</strong>'.($label==='Open assignments'?ssrd_visual_ratio((int)$summary->open_count,(int)$summary->total,'Open assignments share'):'').'</article>';
    }
    echo '</div></section><section class="ssrd-card"><h2>Call outcomes · 7 UTC days</h2>';
    if(!$breakdown_ok) echo '<p role="status">Outcome data unavailable.</p>';
    elseif(!$breakdown) echo '<p>No activity logged in this period.</p>';
    else {
        $max=1; foreach($breakdown as $entry) $max=max($max,(int)$entry->total);
        echo '<ul class="ssrd-bars">';
        foreach($breakdown as $entry) {
            $value=max(0,(int)$entry->total); $label=in_array($entry->outcome,SparkSprint_Sales::outcomes(),true)?$entry->outcome:'Other recorded outcome';
            echo '<li><span>'.esc_html($label).'</span> <progress max="'.(int)$max.'" value="'.$value.'" aria-label="'.esc_attr($label.' count '.$value).'">'.$value.'</progress> <strong>'.$value.'</strong></li>';
        }
        echo '</ul>';
    }
    echo '</section><section class="ssrd-card"><div class="ssrd-panel-heading"><h2>My assigned work</h2><a href="#ss-portal-sales">Update assignments</a></div><p class="ssrd-note">Up to 20. Reviewed records still require consent and provider checks.</p>';
    if(!$rows_ok) echo '<p role="status">Assignment data unavailable.</p>';
    else {
        // Defensive ownership check even though the query filters the current assignee.
        $own=array_values(array_filter($rows,static function($row) use ($actor) {
            return isset($row->assigned_user,$row->id) && (int)$row->assigned_user===$actor && SparkSprint_Sales::can_view($row,$actor,false);
        }));
        if(!$own) echo '<p>No assignments are currently available.</p>';
        else {
            echo '<div class="ssrd-table-wrap"><table class="ssrd-table"><thead><tr><th scope="col">Business / assignment</th><th scope="col">Work status</th><th scope="col">Follow-up</th><th scope="col">Calling permission</th></tr></thead><tbody>';
            foreach($own as $row) {
                $id=(int)$row->id;
                $lead=SparkSprint_Sales::linked_lead($row->source,$row->lead_reference);
                $label=$lead ? $lead->business : ($row->source==='leads'?'Linked CRM record unavailable':'Manual reference: '.$row->lead_reference);
                $permission=sparksprint_dashboard_caller_permission($row);
                $call=$permission['outbound']&&is_callable(['SparkSprint_VoIP','assignment_button'])?SparkSprint_VoIP::assignment_button($id):'';
                $due=$row->status!=='Closed' && !empty($row->next_followup) && $row->next_followup<=$today;
                echo '<tr><th scope="row">'.esc_html($label).'<br><small>Assignment #'.$id.'</small></th><td>'.esc_html($row->status).'</td><td>'.esc_html($row->next_followup??'Not scheduled').($due?'<br>'.sparksprint_dashboard_caller_badge('Due',false):'').'</td><td>'.sparksprint_dashboard_caller_badge($permission['label'],$permission['good']).$call.'</td></tr>';
            }
            echo '</tbody></table></div>';
        }
    }
    echo '</section><section class="ssrd-card"><h2>Recent call history</h2><p class="ssrd-note">Up to 20 assigned records · UTC.</p>';
    if(!$recent_ok) echo '<p role="status">Call history unavailable.</p>';
    else {
        $own_logs=array_values(array_filter($recent,static function($row) use ($actor) {
            return isset($row->assigned_user,$row->actor_user) && (int)$row->assigned_user===$actor && (int)$row->actor_user===$actor;
        }));
        if(!$own_logs) echo '<p>No call history.</p>';
        else {
            echo '<div class="ssrd-table-wrap"><table class="ssrd-table"><thead><tr><th scope="col">Assignment</th><th scope="col">Logged UTC</th><th scope="col">Direction</th><th scope="col">Seconds</th><th scope="col">Outcome</th></tr></thead><tbody>';
            foreach($own_logs as $entry) echo '<tr><th scope="row">#'.(int)$entry->assignment_id.'</th><td>'.esc_html($entry->occurred_at).'</td><td>'.esc_html($entry->direction).'</td><td>'.(int)$entry->duration_seconds.'</td><td>'.esc_html($entry->outcome).'</td></tr>';
            echo '</tbody></table></div>';
        }
    }
    echo '</section>';
    if(class_exists('SparkSprint_VoIP') && is_callable(array('SparkSprint_VoIP','render_call_preparation'))) {
        echo '<div class="ssrd-summary-actions"><p class="ssrd-note">Provider setup and authorization required before handoff.</p><a href="#ss-portal-calling">Call preparation</a></div>';
    } else {
        echo '<p class="ssrd-note">VoIP unavailable. No calling integration is active.</p>';
    }
    return ob_get_clean();
}
