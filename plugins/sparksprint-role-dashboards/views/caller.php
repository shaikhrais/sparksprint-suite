<?php
defined('ABSPATH') || exit;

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
    echo '<section class="ssrd-card" aria-label="Caller workspace"><h2>Caller workspace</h2><p>Only work assigned to your own account, plus your manually logged activity. Nothing is sent or dialed from this dashboard.</p>';
    echo '<div class="ssrd-grid">';
    foreach(array(
        'Assigned records'=>(string)(int)$summary->total,
        'Open assignments'=>(string)(int)$summary->open_count,
        'Follow-ups due'=>(string)(int)$summary->due_count,
        'My logged calls · 7 UTC days'=>$activity_ok?(string)(int)$activity->total:'Unavailable',
        'My logged minutes · 7 UTC days'=>$activity_ok?number_format_i18n(((int)$activity->seconds)/60,1):'Unavailable'
    ) as $label=>$value) {
        echo '<article class="ssrd-kpi"><h3>'.esc_html($label).'</h3><strong>'.esc_html($value).'</strong></article>';
    }
    echo '</div></section><section class="ssrd-card"><h2>My call outcomes · latest 7 calendar days (UTC)</h2>';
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
    echo '</section><section class="ssrd-card"><h2>My assigned work</h2><p>Up to 20 assigned records, open and dated follow-ups first. A reviewed record still requires separate consent and provider checks.</p>';
    if(!$rows_ok) echo '<p role="status">Assignment data unavailable.</p>';
    else {
        // Defensive ownership check even though the query filters the current assignee.
        $own=array_values(array_filter($rows,static function($row) use ($actor) {
            return isset($row->assigned_user,$row->id) && (int)$row->assigned_user===$actor && SparkSprint_Sales::can_view($row,$actor,false);
        }));
        if(!$own) echo '<p>No assignments are currently available.</p>';
        else {
            echo '<div class="ssrd-table-wrap"><table class="ssrd-table"><thead><tr><th scope="col">Business / assignment</th><th scope="col">Work status</th><th scope="col">Follow-up</th><th scope="col">Calling permission</th><th scope="col">Update or log</th></tr></thead><tbody>';
            foreach($own as $row) {
                $id=(int)$row->id;
                $lead=SparkSprint_Sales::linked_lead($row->source,$row->lead_reference);
                $label=$lead ? $lead->business : ($row->source==='leads'?'Linked CRM record unavailable':'Manual reference: '.$row->lead_reference);
                $permission=sparksprint_dashboard_caller_permission($row);
                $due=$row->status!=='Closed' && !empty($row->next_followup) && $row->next_followup<=$today;
                echo '<tr><th scope="row">'.esc_html($label).'<br><small>Assignment #'.$id.'</small></th><td>'.esc_html($row->status).'</td><td>'.esc_html($row->next_followup??'Not scheduled').($due?'<br>'.sparksprint_dashboard_caller_badge('Due',false):'').'</td><td>'.sparksprint_dashboard_caller_badge($permission['label'],$permission['good']).'</td><td><a href="#ss-portal-sales">Open assigned work form</a></td></tr>';
            }
            echo '</tbody></table></div>';
        }
    }
    echo '</section><section class="ssrd-card"><h2>My latest call history</h2><p>Up to 20 records that you logged on assignments still owned by your account. Times in UTC.</p>';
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
        echo '<section class="ssrd-card"><h2>Call preparation and manual activity</h2><p><a href="#ss-portal-calling">Open the existing call preparation popup</a> · <a href="#ss-portal-sales">Open scoped assignment and call-log forms</a></p><p>Provider setup and explicit authorization are required before any manual handoff.</p></section>';
    } else {
        echo '<section class="ssrd-card"><h2>Call preparation</h2><p>VoIP module unavailable. No calling integration is active.</p><p><a href="#ss-portal-sales">Open scoped assignment and call-log forms</a></p></section>';
    }
    return ob_get_clean();
}
