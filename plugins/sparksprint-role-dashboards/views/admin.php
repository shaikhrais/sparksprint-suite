<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/owner-widgets.php';
require_once __DIR__.'/visual-widgets.php';

/** Unknown is deliberately distinct from zero. */
function ssrd_admin_value($value, $money = false): string {
    if ($value === null || !is_numeric($value)) return 'Not available';
    return $money ? 'CAD $' . number_format((float)$value / 100, 2) : number_format((float)$value, 0);
}
function ssrd_admin_monthly($rows): ?float {
    if (!is_array($rows)) return null;
    $total = 0.0;
    $divisors = ['monthly'=>1, 'quarterly'=>3, 'annual'=>12];
    foreach ($rows as $row) {
        if (!isset($divisors[$row->cycle], $row->cents) || !is_numeric($row->cents) || $row->cents < 0) return null;
        $total += $row->cents / $divisors[$row->cycle];
    }
    return $total;
}
function ssrd_admin_pipeline($rows): ?array {
    if (!is_array($rows) || count($rows)>100) return null;
    $counts = array_fill_keys(['New','Qualified','Contacted','Interested','Appointment Booked','Proposal Sent','Negotiation','Won','Lost','Other'], 0);
    foreach ($rows as $row) {
        if (!isset($row->status, $row->total) || !is_numeric($row->total) || $row->total < 0) return null;
        $key = isset($counts[$row->status]) ? $row->status : 'Other';
        $counts[$key] += (int)$row->total;
    }
    return $counts;
}
function sparksprint_dashboard_admin(): string {
    if (!current_user_can('manage_options')) return '<p>Access denied.</p>';
    global $wpdb;
    // Only fixed table suffixes from the canonical modules are used; never request input.
    $ready = static function($suffix) use ($wpdb) {
        $table = $wpdb->prefix . $suffix;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table ? $table : null;
    };
    $safe_count = static function($sql) use ($wpdb) {
        $v = $wpdb->get_var($sql);
        return $wpdb->last_error || $v === null ? null : (int)$v;
    };
    $previous = $wpdb->suppress_errors(true);
    try {
        $lead = class_exists('SparkSprint_Leads') ? $ready('sparksprint_leads') : null;
        $logs = class_exists('SparkSprint_Sales') ? $ready('sparksprint_sales_logs') : null;
        $subs = class_exists('SparkSprint\\Subscriptions\\Plugin') ? $ready('sparksprint_subscriptions') : null;
        $pipeline = null; $calls = null; $followups = null; $mrr = null;
        if ($lead) {
            $rows = $wpdb->get_results("SELECT status, COUNT(*) AS total FROM {$lead} GROUP BY status LIMIT 101");
            $pipeline = $wpdb->last_error ? null : ssrd_admin_pipeline($rows);
            $followups = $safe_count($wpdb->prepare("SELECT COUNT(*) FROM {$lead} WHERE followup <= %s AND opted_out=0 AND status NOT IN ('Won','Lost')", wp_date('Y-m-d')));
        }
        if ($logs) {
            $start = (new DateTimeImmutable('today', wp_timezone()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $end = (new DateTimeImmutable('tomorrow', wp_timezone()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $calls = $safe_count($wpdb->prepare("SELECT COUNT(*) FROM {$logs} WHERE occurred_at >= %s AND occurred_at < %s", $start, $end));
        }
        if ($subs) {
            $rows = $wpdb->get_results("SELECT cycle, SUM(amount_cents) AS cents FROM {$subs} WHERE status='active' GROUP BY cycle LIMIT 4");
            $mrr = $wpdb->last_error ? null : ssrd_admin_monthly($rows);
        }
        $post_count = static function($type, $meta, $statuses) use ($wpdb) {
            if (!post_type_exists($type)) return null;
            $query = new WP_Query(['post_type'=>$type,'post_status'=>$type==='ss_customer_business'?['publish','private']:'private','posts_per_page'=>1,'fields'=>'ids','no_found_rows'=>false,'suppress_filters'=>true,'update_post_meta_cache'=>false,'update_post_term_cache'=>false,'meta_query'=>[['key'=>$meta,'value'=>$statuses,'compare'=>'IN']]]);
            return $wpdb->last_error ? null : (int)$query->found_posts;
        };
        $customers = $post_count('ss_customer_business','_ss_customer_service_status',['active']);
        $projects = $post_count('ss_delivery_project','_ss_delivery_status',['active']);
        $support = $post_count('spark_support_ticket','_spark_support_status',['new','open','waiting']);
        $bookings = $post_count('ss_consultation','_ss_book_status',['scheduled']);
        $task_counts=[];
        foreach(['open','in_progress','blocked','done','cancelled'] as $status)$task_counts[$status]=$post_count('ss_workflow_task','_ss_workflow_status',[$status]);
        $team_table=class_exists('SparkSprint_Team')?$ready('sparksprint_staff'):null;
        $active_staff=$team_table?$safe_count("SELECT COUNT(*) FROM {$team_table} WHERE status='active'"):null;

    } finally { $wpdb->suppress_errors($previous); }
    $url = static function($page) { return esc_url(admin_url($page)); };
    $kpi = static function($label,$value,$path,$money=false,$note='',$icon='doc',$ratio='') use ($url) {
        $unavailable=$value===null;
        $symbol=class_exists('SparkSprint_Portal_UI')?SparkSprint_Portal_UI::icon($icon,20):'';
        $arrow=class_exists('SparkSprint_Portal_UI')?SparkSprint_Portal_UI::icon('external',16):'↗';
        return '<article class="ssrd-kpi ssrd-kpi--overview'.($unavailable?' ssrd-kpi--unknown':'').'"><div class="ssrd-kpi-head"><span class="ssrd-kpi-symbol">'.$symbol.'</span><h3>'.esc_html($label).'</h3><a class="ssrd-kpi-action" href="'.$url($path).'" aria-label="'.esc_attr('Open '.$label.' records').'" title="'.esc_attr('Open '.$label.' records').'">'.$arrow.'</a></div><strong>'.esc_html(ssrd_admin_value($value,$money)).'</strong>'.($note!==''?'<small class="ssrd-kpi-note">'.esc_html($note).'</small>':'').$ratio.'</article>';
    };
    $history=[];
    foreach(ssrd_chart_months(wp_date('Y-m')) as $month) {
        $record=is_callable(['SparkSprint_Reporting','month_record'])?SparkSprint_Reporting::month_record($month):[];
        $history[$month]=is_array($record['values']??null)?$record['values']:[];
    }
    ob_start();
    echo '<section class="ssrd-admin-overview" aria-label="Business overview">';
    $sources=[
        [$followups,'Due CRM follow-ups','admin.php?page=sparksprint-leads'],
        [$task_counts['blocked']??null,'Blocked workflow tasks','edit.php?post_type=ss_workflow_task'],
        [$support,'Unresolved support tickets','edit.php?post_type=spark_support_ticket'],
    ];
    $issues=[];$unknown=0;
    foreach($sources as $source){if($source[0]===null)$unknown++;elseif($source[0]>0)$issues[]=$source;}
    echo '<section class="ssrd-card ssrd-daily" id="ssrd-owner-today" aria-label="Daily owner exceptions"><h3>Today’s business focus</h3>';
    if($issues){
        echo '<p class="ssrd-note">Review recorded items requiring attention:</p><ul>';
        foreach($issues as $issue)echo '<li><a href="'.$url($issue[2]).'">'.esc_html($issue[1]).' ('.(int)$issue[0].')</a></li>';
        echo '</ul>';
    }elseif($unknown===count($sources))echo '<p>Exception source data is unavailable; review the existing modules before relying on this view.</p>';
    else echo '<p>No exceptions in the available sources. Review the pipeline and upcoming work.</p>';
    if($unknown)echo '<p class="ssrd-note">'.(int)$unknown.' of '.count($sources).' sources unavailable; no zero count inferred.</p>';
    echo '</section><div class="ssrd-grid ssrd-kpi-grid">';
    echo $kpi('CRM leads',$pipeline===null?null:array_sum($pipeline),'admin.php?page=sparksprint-leads',false,'All time','growth');
    echo $kpi('Won leads',$pipeline['Won']??null,'admin.php?page=sparksprint-leads',false,'Not verified payments','check',$pipeline===null?'':ssrd_visual_ratio((int)($pipeline['Won']??0),(int)array_sum($pipeline),'Won leads share'));
    echo $kpi('Active customer profiles',$customers,'edit.php?post_type=ss_customer_business',false,'','users');
    echo $kpi('Recurring subscriptions',$mrr,'admin.php?page=sparksprint-subscriptions',true,'Monthly equivalent · not collected cash','money');
    echo $kpi('Calls logged today',$calls,'admin.php?page=sparksprint-sales',false,'','phone');
    echo $kpi('Due CRM follow-ups',$followups,'admin.php?page=sparksprint-leads',false,'','clock');
    echo $kpi('Scheduled consultations',$bookings,'edit.php?post_type=ss_consultation',false,'Current status','doc');
    echo $kpi('Active projects',$projects,'edit.php?post_type=ss_delivery_project',false,'','folder');
    echo $kpi('Unresolved support tickets',$support,'edit.php?post_type=spark_support_ticket',false,'','mail');
    echo '</div><div class="ssrd-chart-grid">'; ssrd_owner_widget_trend($history); ssrd_owner_widget_pipeline($pipeline); ssrd_owner_widget_operations($task_counts,$active_staff); ssrd_owner_widget_journey(); echo '</div><div class="ssrd-overview-grid"><section class="ssrd-card"><h2>CRM pipeline</h2>';
    if ($pipeline===null) { echo '<p>Lead source unavailable.</p>'; }
    else {
        $max=max(1,max($pipeline)); echo '<div class="ssrd-table-wrap"><table class="ssrd-table ssrd-pipeline-table"><caption>Current stage counts, all time</caption><thead><tr><th>Stage</th><th>Count</th><th>Relative volume</th></tr></thead><tbody>';
        foreach ($pipeline as $stage=>$count) {
            printf('<tr><th scope="row">%s</th><td>%d</td><td><meter min="0" max="%d" value="%d" aria-label="%s"></meter></td></tr>',esc_html($stage),$count,$max,$count,esc_attr($stage.' '.$count));
        } echo '</tbody></table></div>';
    }
    echo '</section><section class="ssrd-card"><div class="ssrd-panel-heading"><h2>Monthly financials</h2>';
    if (class_exists('SparkSprint_Founder_Tracker')) {
        $founder_url=is_callable(array('SparkSprint_Portal','founder_url')) && is_callable(array('SparkSprint_Reporting','render_founder_workspace')) ? esc_url(SparkSprint_Portal::founder_url()) : $url('admin.php?page=sparksprint-reporting').'#ss-founder-tracker';
        echo '<a href="'.$founder_url.'">Founder plan</a>';
    }
    echo '</div>';
    $snapshot = class_exists('SparkSprint_Reporting') ? get_option('sparksprint_kpi_snapshot_v1',[]) : [];
    $values = isset($snapshot['values']) && is_array($snapshot['values']) ? $snapshot['values'] : [];
    echo '<p>Manual snapshot · not live bank/payment data. Month: '.esc_html(isset($snapshot['period'])&&is_string($snapshot['period'])?$snapshot['period']:'Not available').'</p><table class="ssrd-table"><tbody>';
    foreach (['mrr'=>'Month-end recurring revenue','receipts'=>'Collected revenue (before tax)','expenses'=>'Operating expenses','commissions'=>'Sales commissions','acquisition'=>'Acquisition spend'] as $key=>$label) {
        echo '<tr><th scope="row">'.esc_html($label).'</th><td>'.esc_html(ssrd_admin_value($values[$key]??null,true)).'</td></tr>';
    }
    $profit = null;
    if (isset($values['receipts'],$values['expenses'],$values['commissions'],$values['acquisition']) && is_numeric($values['receipts']) && is_numeric($values['expenses']) && is_numeric($values['commissions']) && is_numeric($values['acquisition'])) $profit=$values['receipts']-$values['expenses']-$values['commissions']-$values['acquisition'];
    echo '<tr><th scope="row">Net cash contribution before tax</th><td>'.esc_html(ssrd_admin_value($profit,true)).'</td></tr></tbody></table><p><a href="'.$url('admin.php?page=sparksprint-reporting').'">Reporting</a></p></section></div></section>';
    return (string)ob_get_clean();
}
