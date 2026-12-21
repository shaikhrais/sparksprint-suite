<?php
defined('ABSPATH') || exit;
/** Original accessible HTML5 chart primitives for owner-only verified records. */
function ssrd_chart_series($rows, $keys): array {
    $out=[];
    foreach ($rows as $label=>$row) {
        $item=['label'=>$label];
        foreach ($keys as $key) {
            $v=$row[$key]??null;
            $item[$key]=is_numeric($v)&&is_finite((float)$v)&&$v>=0?(float)$v:null;
        }
        $out[]=$item;
    }
    return $out;
}
function ssrd_chart_months($current): array {
    $base=new DateTimeImmutable($current.'-01',new DateTimeZone('UTC'));
    $out=[];
    for($i=5;$i>=0;$i--)$out[]=$base->modify('-'.$i.' months')->format('Y-m');
    return $out;
}
function ssrd_owner_widget_trend($rows): void {
    $series=ssrd_chart_series($rows,['receipts','mrr']);
    $max=0;
    foreach($series as $r)foreach(['receipts','mrr'] as $key)if($r[$key]!==null)$max=max($max,$r[$key]);
    $scale=max(1,$max);
    echo '<section class="ssrd-card ssrd-chart-card" aria-label="Six-month revenue and recurring revenue"><div class="ssrd-panel-heading"><h2>Revenue trend</h2><a href="'.esc_url(admin_url('admin.php?page=sparksprint-reporting')).'">Reporting</a></div><p class="ssrd-note">Recorded monthly snapshots · CAD · missing months are not zero.</p>';
    echo '<div class="ssrd-chart-legend"><span><i class="ssrd-chart-key receipts"></i>Collected revenue</span><span><i class="ssrd-chart-key mrr"></i>Recurring revenue</span></div>';
    if($max===0&&!array_filter($series,static function($r){return $r['receipts']!==null||$r['mrr']!==null;}))echo '<p class="ssrd-chart-empty">No monthly actuals recorded yet.</p>';
    echo '<svg class="ssrd-owner-chart" viewBox="0 0 600 235" role="img" aria-label="Monthly recorded revenue and recurring revenue columns; exact values in following table">';
    for($i=0;$i<=4;$i++){ $y=190-$i*40; echo '<line x1="44" y1="'.$y.'" x2="590" y2="'.$y.'" stroke="#e4e7ec"/>'; }
    foreach($series as $i=>$r){$x=55+$i*90;
        foreach(['receipts','mrr'] as $j=>$key){if($r[$key]===null)continue;$h=$r[$key]/$scale*160;$y=190-$h;
            printf('<rect x="%d" y="%.2f" width="25" height="%.2f" rx="4" fill="%s"><title>%s %s</title></rect>',$x+$j*30,$y,$h,$j===0?'#6554d9':'#26a9a0',esc_html($r['label']),esc_html(ssrd_admin_value($r[$key],true)));
            if($r[$key]===0.0)printf('<circle cx="%d" cy="190" r="3" fill="%s"/>',$x+$j*30+12,$j===0?'#6554d9':'#26a9a0');
        }
        printf('<text x="%d" y="215" text-anchor="middle" fill="#5c6b7e" font-size="12">%s</text>',$x+28,esc_html(substr($r['label'],2)));
    }echo '</svg><details class="ssrd-chart-data"><summary>Exact values</summary><table class="ssrd-table"><thead><tr><th>Month</th><th>Collected</th><th>Recurring</th></tr></thead><tbody>';
    foreach($series as $r)echo '<tr><th scope="row">'.esc_html($r['label']).'</th><td>'.esc_html(ssrd_admin_value($r['receipts'],true)).'</td><td>'.esc_html(ssrd_admin_value($r['mrr'],true)).'</td></tr>';
    echo '</tbody></table></details></section>';
}
function ssrd_owner_widget_pipeline($pipeline): void {
    echo '<section class="ssrd-card ssrd-chart-card"><div class="ssrd-panel-heading"><h2>Lead outcomes</h2><a href="'.esc_url(admin_url('admin.php?page=sparksprint-leads')).'">CRM</a></div>';
    if($pipeline===null){echo '<p class="ssrd-chart-empty">Lead source unavailable.</p></section>';return;}
    $total=array_sum($pipeline);$won=$pipeline['Won'];$lost=$pipeline['Lost'];$open=$total-$won-$lost;
    $parts=[['Open',$open,'#6554d9'],['Won',$won,'#26a9a0'],['Lost',$lost,'#c48086']];
    echo '<div class="ssrd-donut-layout"><svg class="ssrd-donut" viewBox="0 0 160 160" role="img" aria-label="Lead outcomes; exact counts beside chart"><circle cx="80" cy="80" r="60" fill="none" stroke="#e4e7ec" stroke-width="17"/>';
    $offset=0;
    foreach($parts as $part){if(!$total||!$part[1])continue;$pct=$part[1]/$total*100;printf('<circle cx="80" cy="80" r="60" fill="none" stroke="%s" stroke-width="17" pathLength="100" stroke-dasharray="%.4f %.4f" stroke-dashoffset="%.4f" transform="rotate(-90 80 80)"/>',$part[2],$pct,100-$pct,-$offset);$offset+=$pct;}
    echo '<text x="80" y="77" text-anchor="middle" font-size="28" fill="#243247" font-weight="600">'.esc_html(number_format($total)).'</text><text x="80" y="95" text-anchor="middle" font-size="12" fill="#5c6b7e">Leads</text></svg><ul class="ssrd-donut-legend">';
    foreach($parts as $part)echo '<li><i style="background:'.$part[2].'"></i><span>'.esc_html($part[0]).'</span><strong>'.esc_html(number_format($part[1])).'</strong></li>';
    echo '</ul></div><p class="ssrd-note">Current CRM stages · not verified payments.</p></section>';
}
function ssrd_owner_widget_operations($tasks,$staff): void {
    echo '<section class="ssrd-card ssrd-chart-card"><div class="ssrd-panel-heading"><h2>Task distribution</h2><a href="'.esc_url(admin_url('edit.php?post_type=ss_workflow_task')).'">Workflow tasks</a></div>';
    if(in_array(null,$tasks,true)){echo '<p class="ssrd-chart-empty">Task source unavailable.</p>';}
    else{
        $max=max(1,max($tasks));
        foreach($tasks as $key=>$value){
            echo '<div class="ssrd-task-row"><span>'.esc_html(ucwords(str_replace('_',' ',$key))).'</span><meter min="0" max="'.$max.'" value="'.(int)$value.'" aria-label="'.esc_attr($key.' '.$value).'"></meter><strong>'.(int)$value.'</strong></div>';
        }
    }
    echo '</section><section class="ssrd-card ssrd-chart-card"><div class="ssrd-panel-heading"><h2>Team</h2><a href="'.esc_url(admin_url('admin.php?page=sparksprint-team')).'">Team register</a></div><div class="ssrd-team-stat"><span class="ssrd-kpi-symbol">'.(class_exists('SparkSprint_Portal_UI')?SparkSprint_Portal_UI::icon('users',24):'').'</span><div><strong>'.esc_html(ssrd_admin_value($staff)).'</strong><p class="ssrd-note">Active staff register entries</p></div></div><p class="ssrd-note">Staff register status is separate from availability and payroll.</p></section>';
}

/** Links to the existing authoritative records; no extra workflows or payment assertions. */
function ssrd_owner_journey_routes(): array {
    return [
        ['1. Leads and follow-up','SparkSprint_Sales','admin.php?page=sparksprint-sales'],
        ['2. Website audit','SparkSprint_Website_Manager','tools.php?page=sparksprint-website-manager'],
        ['3. Consultation','SparkSprint_Booking','edit.php?post_type=ss_consultation'],
        ['4. Offer review','SparkSprint\\Proposals\\CustomerReview','admin.php?page=sparksprint-proposal-review'],
        ['5. Contracts','SparkSprint\\Contracts\\Plugin','admin.php?page=sparksprint-contracts'],
        ['6. Payment evidence','SparkSprint\\Commerce\\Plugin','admin.php?page=sparksprint-commerce'],
        ['7. Delivery and approvals','SparkSprint_Project_Acceptance','admin.php?page=ss-project-acceptance'],
        ['8. Monthly reports','SparkSprint_Reporting','admin.php?page=sparksprint-customer-reports'],
    ];
}
function ssrd_owner_widget_journey(): void {
    if(!current_user_can('manage_options'))return;
    echo '<section class="ssrd-card ssrd-visual-timeline" aria-label="Customer journey"><div class="ssrd-panel-heading"><h2>Customer journey</h2></div><p class="ssrd-note">Workflow sequence, not completed stages.</p><ol class="ssrd-journey">';
    foreach(ssrd_owner_journey_routes() as [$label,$module,$route]){
        echo '<li><span class="ssrd-journey-marker" aria-hidden="true"></span><strong>'.esc_html($label).'</strong>'.(class_exists($module)?'<a href="'.esc_url(admin_url($route)).'">Open records</a>':'<span>Not available</span>').'</li>';
    }
    echo '</ol></section>';
}
