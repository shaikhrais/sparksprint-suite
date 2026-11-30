<?php
defined('ABSPATH') || exit;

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
    } finally { $wpdb->suppress_errors($previous); }
    $url = static function($page) { return esc_url(admin_url($page)); };
    $kpi = static function($label,$value,$path,$money=false) use ($url) {
        $status = $value === null ? 'red' : 'green';
        return '<article class="ssrd-card ssrd-kpi"><h3>'.esc_html($label).'</h3><strong>'.esc_html(ssrd_admin_value($value,$money)).'</strong><p class="ssrd-badge ssrd-badge--'.$status.'">'.($value === null?'Source unavailable':'Recorded data').'</p><a href="'.$url($path).'">Open records</a></article>';
    };
    ob_start();
    echo '<section><h2>Business overview</h2><p>Read-only totals from active SparkSprint modules. Missing records and unavailable sources are not treated as the same thing.</p><div class="ssrd-grid">';
    echo $kpi('CRM leads (all time)', $pipeline===null?null:array_sum($pipeline),'admin.php?page=sparksprint-leads');
    echo $kpi('Won leads (not verified payments)', $pipeline['Won']??null,'admin.php?page=sparksprint-leads');
    echo $kpi('Active customer profiles',$customers,'edit.php?post_type=ss_customer_business');
    echo $kpi('Recorded subscription monthly equivalent (not collected cash)',$mrr,'admin.php?page=sparksprint-subscriptions',true);
    echo $kpi('Calls logged today',$calls,'admin.php?page=sparksprint-sales');
    echo $kpi('Due CRM follow-ups',$followups,'admin.php?page=sparksprint-leads');
    echo $kpi('Scheduled consultations (current status)',$bookings,'edit.php?post_type=ss_consultation');
    echo $kpi('Active projects',$projects,'edit.php?post_type=ss_delivery_project');
    echo $kpi('Unresolved support tickets',$support,'edit.php?post_type=spark_support_ticket');
    echo '</div><div class="ssrd-card"><h3>Current CRM pipeline</h3>';
    if ($pipeline===null) { echo '<p>Lead source unavailable.</p>'; }
    else {
        $max=max(1,max($pipeline)); echo '<table class="ssrd-table ssrd-bars"><caption>Current stage counts, all time</caption><thead><tr><th>Stage</th><th>Count</th><th>Relative volume</th></tr></thead><tbody>';
        foreach ($pipeline as $stage=>$count) {
            printf('<tr><th scope="row">%s</th><td>%d</td><td><meter min="0" max="%d" value="%d" aria-label="%s"></meter></td></tr>',esc_html($stage),$count,$max,$count,esc_attr($stage.' '.$count));
        } echo '</tbody></table>';
    }
    echo '</div>';
    if (class_exists('SparkSprint_Founder_Tracker')) {
        $founder_url=is_callable(array('SparkSprint_Portal','founder_url')) && is_callable(array('SparkSprint_Reporting','render_founder_workspace')) ? esc_url(SparkSprint_Portal::founder_url()) : $url('admin.php?page=sparksprint-reporting').'#ss-founder-tracker';
        echo '<div class="ssrd-card"><h3>Six-month founder plan</h3><p>Review the monthly client and recurring revenue targets, actual KPI snapshots and weekly execution checklist. Goals remain separate from recorded business results.</p><p><a href="'.$founder_url.'">Open founder plan</a></p></div>';
    }
    echo '<div class="ssrd-card"><h3>Monthly financial reporting</h3>';
    $snapshot = class_exists('SparkSprint_Reporting') ? get_option('sparksprint_kpi_snapshot_v1',[]) : [];
    $values = isset($snapshot['values']) && is_array($snapshot['values']) ? $snapshot['values'] : [];
    echo '<p>Manually recorded snapshot, not live bank or payment-provider data. Reporting month: '.esc_html(isset($snapshot['period'])&&is_string($snapshot['period'])?$snapshot['period']:'Not available').'</p><table class="ssrd-table"><tbody>';
    foreach (['mrr'=>'Month-end recurring revenue','receipts'=>'Collected revenue (before tax)','expenses'=>'Operating expenses','commissions'=>'Sales commissions','acquisition'=>'Acquisition spend'] as $key=>$label) {
        echo '<tr><th scope="row">'.esc_html($label).'</th><td>'.esc_html(ssrd_admin_value($values[$key]??null,true)).'</td></tr>';
    }
    $profit = null;
    if (isset($values['receipts'],$values['expenses'],$values['commissions'],$values['acquisition']) && is_numeric($values['receipts']) && is_numeric($values['expenses']) && is_numeric($values['commissions']) && is_numeric($values['acquisition'])) $profit=$values['receipts']-$values['expenses']-$values['commissions']-$values['acquisition'];
    echo '<tr><th scope="row">Net cash contribution before tax</th><td>'.esc_html(ssrd_admin_value($profit,true)).'</td></tr></tbody></table><p><a href="'.$url('admin.php?page=sparksprint-reporting').'">Open reporting</a></p></div></section>';
    return (string)ob_get_clean();
}
