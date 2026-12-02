<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/visual-widgets.php';
function ssrd_delivery_user(): int {
    if (!is_user_logged_in() || !class_exists('SparkSprint_Portal')) return 0;
    $user=wp_get_current_user();
    return SparkSprint_Portal::role($user)==='delivery_staff' && user_can($user,'sparksprint_delivery_work') ? (int)$user->ID : 0;
}
function ssrd_delivery_owned($id,$uid): bool {
    if (!$uid || !class_exists('SparkSprint_Delivery_Projects')) return false;
    $p=get_post($id);
    return $p && $p->post_type==='ss_delivery_task' && $p->post_status==='private'
        && $p->post_password==='' && get_post_meta($id,'_ss_delivery_assignee',false)===[(string)$uid];
}
function ssrd_delivery_update() {
    $uid=ssrd_delivery_user();
    $raw=isset($_POST['task_id']) && is_string($_POST['task_id']) ? wp_unslash($_POST['task_id']) : '';
    $id=preg_match('/^[1-9][0-9]*$/D',$raw) ? (int)$raw : 0;
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !ssrd_delivery_owned($id,$uid)) wp_die('Task unavailable','',['response'=>403]);
    check_admin_referer('ssrd_delivery_'.$id);
    $next=isset($_POST['task_status']) && is_string($_POST['task_status']) ? wp_unslash($_POST['task_status']) : '';
    $old_values=get_post_meta($id,'_ss_delivery_status',false);
    $old=count($old_values)===1 && is_string($old_values[0])?$old_values[0]:'';
    $allowed=['todo'=>['in_progress','blocked'],'in_progress'=>['blocked','review'],'blocked'=>['in_progress'],'review'=>[]];
    if (!in_array($next,$allowed[$old]??[],true)) wp_die('Invalid status transition','',['response'=>409]);
    global $wpdb;
    // Conditional update verifies assignment and status in the same database statement.
    $changed=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} AS status JOIN {$wpdb->posts} AS task ON task.ID=status.post_id JOIN {$wpdb->postmeta} AS owner ON owner.post_id=task.ID AND owner.meta_key='_ss_delivery_assignee' SET status.meta_value=%s WHERE task.ID=%d AND task.post_type='ss_delivery_task' AND task.post_status='private' AND task.post_password='' AND owner.meta_value=%s AND status.meta_key='_ss_delivery_status' AND status.meta_value=%s AND (SELECT COUNT(*) FROM (SELECT post_id,meta_key FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_ss_delivery_assignee') AS owners)=1 AND (SELECT COUNT(*) FROM (SELECT post_id,meta_key FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_ss_delivery_status') AS states)=1",$next,$id,(string)$uid,$old,$id,$id));
    if ($changed===1) wp_cache_delete($id,'post_meta');
    if ($changed!==1 || !ssrd_delivery_owned($id,$uid) || get_post_meta($id,'_ss_delivery_status',false)!==[$next]) wp_die('Task changed; refresh and retry','',['response'=>409]);
    wp_safe_redirect(add_query_arg('ssrd_delivery_result','status-saved',SparkSprint_Portal::url()).'#ssrd-delivery',303); exit;
}
add_action('admin_post_ssrd_delivery_update','ssrd_delivery_update');
/** Append private, attributed time and progress notes without altering assignments. */
function ssrd_delivery_log_key(): string {return '_ssrd_delivery_work_log';}
function ssrd_delivery_log_fields($minutes,$notes): ?array {
    if(!is_string($minutes)||!preg_match('/^(?:[1-9][0-9]{0,2})$/D',$minutes)||(int)$minutes>720||!is_string($notes))return null;
    $notes=sanitize_textarea_field($notes);
    if(trim($notes)==='' || strlen($notes)>1200)return null;
    return ['minutes'=>(int)$minutes,'notes'=>$notes];
}
function ssrd_delivery_log_records($id,$uid=0): array {
    $rows=get_post_meta($id,ssrd_delivery_log_key(),false);
    return array_values(array_filter($rows,static function($row)use($uid){
        return is_array($row)&&isset($row['user'],$row['minutes'],$row['notes'],$row['at'],$row['digest'])
            && is_int($row['user'])&&$row['user']>0&&(!$uid||$row['user']===$uid)
            && is_int($row['minutes'])&&$row['minutes']>0&&$row['minutes']<=720
            && is_string($row['notes'])&&is_string($row['at'])&&is_string($row['digest']);
    }));
}
function ssrd_delivery_log_redirect($result) {
    wp_safe_redirect(add_query_arg('ssrd_delivery_result',$result,SparkSprint_Portal::url()).'#ssrd-delivery',303);exit;
}
function ssrd_delivery_log_submit() {
    $uid=ssrd_delivery_user();
    $field=static function($name){return isset($_POST[$name])&&is_string($_POST[$name])?wp_unslash($_POST[$name]):'';};
    $raw=$field('task_id');$id=preg_match('/^[1-9][0-9]*$/D',$raw)?(int)$raw:0;
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!ssrd_delivery_owned($id,$uid))wp_die('Task unavailable','',['response'=>403]);
    check_admin_referer('ssrd_delivery_log_'.$id);
    $data=ssrd_delivery_log_fields($field('minutes'),$field('notes'));
    $token=$field('submission');
    if(!$data||!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',$token))ssrd_delivery_log_redirect('invalid');
    $digest=hash('sha256',$uid.'|'.$id.'|'.$token);$lock='ssrd_work_'.$digest;
    if(!add_option($lock,time(),'','no'))ssrd_delivery_log_redirect('duplicate');
    $result='failed';
    try {
        $rows=ssrd_delivery_log_records($id);
        foreach($rows as $row)if($row['digest']===$digest){$result='duplicate';break;}
        if($result==='failed'){
            $status=get_post_meta($id,'_ss_delivery_status',false);
            if(!ssrd_delivery_owned($id,$uid)||count($status)!==1||!in_array($status[0],['in_progress','blocked','review'],true)){$result='unavailable';}
            elseif(count($rows)>=1000){$result='limit';}
            else{
                $entry=['user'=>$uid,'at'=>gmdate('c'),'digest'=>$digest]+$data;
                // Check the actual assignment, private status and active workflow state again
                // in the statement that appends the log. No assignment or task state is edited.
                global $wpdb;
                $written=$wpdb->query($wpdb->prepare(
                    "INSERT INTO {$wpdb->postmeta} (post_id,meta_key,meta_value) SELECT task.ID,%s,%s FROM {$wpdb->posts} task WHERE task.ID=%d AND task.post_type='ss_delivery_task' AND task.post_status='private' AND task.post_password='' AND (SELECT COUNT(*) FROM {$wpdb->postmeta} owners WHERE owners.post_id=task.ID AND owners.meta_key='_ss_delivery_assignee')=1 AND EXISTS(SELECT 1 FROM {$wpdb->postmeta} owner WHERE owner.post_id=task.ID AND owner.meta_key='_ss_delivery_assignee' AND owner.meta_value=%s) AND (SELECT COUNT(*) FROM {$wpdb->postmeta} statuses WHERE statuses.post_id=task.ID AND statuses.meta_key='_ss_delivery_status')=1 AND EXISTS(SELECT 1 FROM {$wpdb->postmeta} st WHERE st.post_id=task.ID AND st.meta_key='_ss_delivery_status' AND st.meta_value IN ('in_progress','blocked','review')) AND (SELECT COUNT(*) FROM {$wpdb->postmeta} logs WHERE logs.post_id=task.ID AND logs.meta_key='_ssrd_delivery_work_log')<1000",
                    ssrd_delivery_log_key(),maybe_serialize($entry),$id,(string)$uid));
                if($written===1){wp_cache_delete($id,'post_meta');$result='saved';}
            }
        }
    }finally{delete_option($lock);}
    ssrd_delivery_log_redirect($result);
}
add_action('admin_post_ssrd_delivery_log','ssrd_delivery_log_submit');
function ssrd_delivery_log_admin_box($post) {
    if(!current_user_can('manage_options')||!current_user_can('edit_post',$post->ID))return;
    $logs=ssrd_delivery_log_records($post->ID);
    if(!$logs){echo '<p>No work logs recorded.</p>';return;}
    echo '<p>Total recorded minutes: '.(int)array_sum(array_column($logs,'minutes')).'. Internal staff notes.</p><table class="widefat"><thead><tr><th>Staff ID</th><th>UTC date</th><th>Minutes</th><th>Work notes</th></tr></thead><tbody>';
    foreach(array_reverse($logs) as $entry)echo '<tr><td>'.(int)$entry['user'].'</td><td>'.esc_html($entry['at']).'</td><td>'.(int)$entry['minutes'].'</td><td>'.esc_html($entry['notes']).'</td></tr>';
    echo '</tbody></table>';
}
add_action('add_meta_boxes_ss_delivery_task',static function(){add_meta_box('ssrd_delivery_logs','Staff work and time logs','ssrd_delivery_log_admin_box','ss_delivery_task');});
function ssrd_delivery_log_form($id,$status,$uid): string {
    $logs=ssrd_delivery_log_records($id,$uid);
    $html='<p>My recorded time: '.(int)array_sum(array_column($logs,'minutes')).' min</p>';
    if(in_array($status,['in_progress','blocked','review'],true)){
        $html.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ssrd_delivery_log"><input type="hidden" name="task_id" value="'.(int)$id.'">'.wp_nonce_field('ssrd_delivery_log_'.$id,'_wpnonce',true,false).'<input type="hidden" name="submission" value="'.esc_attr(wp_generate_uuid4()).'"><label>Minutes worked<input type="number" min="1" max="720" name="minutes" required></label><label>Work notes<textarea name="notes" maxlength="1200" rows="3" required></textarea></label><button type="submit">Save work log</button></form>';
    }
    if($logs){$html.='<details><summary>My last 10 work logs</summary><ul>';foreach(array_slice(array_reverse($logs),0,10) as $entry)$html.='<li>'.esc_html($entry['at']).' · '.(int)$entry['minutes'].' min: '.esc_html($entry['notes']).'</li>';$html.='</ul></details>';}
    return $html;
}
/** Date-only evidence, using the WordPress site's local day, not inferred from task status. */
function ssrd_delivery_queue_date($value): bool {
    if(!is_string($value)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m))return false;
    return (int)$m[1]>=1900&&checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
}
/** Project the same assigned list into a daily queue; no extra storage or broad query. */
function ssrd_delivery_daily_queue(array $rows,int $uid,string $today): ?array {
    if(!$uid||ssrd_delivery_user()!==$uid||!ssrd_delivery_queue_date($today))return null;
    $summary=['overdue'=>0,'today'=>0,'blocked'=>0,'review'=>0,'unscheduled'=>0,'unknown'=>0];
    $counts=['todo'=>0,'in_progress'=>0,'blocked'=>0,'review'=>0,'completed'=>0,'cancelled'=>0];$records=[];
    foreach($rows as $r){
        $id=is_object($r)?(int)($r->ID??0):0;
        if(!$id||isset($records[$id])||!ssrd_delivery_owned($id,$uid))continue;
        $states=get_post_meta($id,'_ss_delivery_status',false);$dates=get_post_meta($id,'_ss_delivery_due',false);
        $status=count($states)===1&&is_string($states[0])&&isset($counts[$states[0]])?$states[0]:'unknown';
        if($status!=='unknown')$counts[$status]++;
        $due=count($dates)===1&&ssrd_delivery_queue_date($dates[0])?$dates[0]:'';
        $date_state=(!$dates||$dates===[''])?'unscheduled':($due!==''?'dated':'unknown');
        $active=in_array($status,['todo','in_progress','blocked','review'],true);
        $flag='';$rank=8;
        if($status==='unknown'){$summary['unknown']++;$rank=7;}
        elseif($active) {
            if($status==='blocked')$summary['blocked']++;
            if($status==='review')$summary['review']++;
            if($date_state==='unknown'){$summary['unknown']++;$flag='Date unavailable';}
            elseif($date_state==='unscheduled'){$summary['unscheduled']++;$flag='Not scheduled';}
            elseif($due<$today){$summary['overdue']++;$flag='Overdue';$rank=0;}
            elseif($due===$today){$summary['today']++;$flag='Due today';$rank=1;}
            if($rank===8)$rank=$status==='blocked'?2:($status==='review'?3:($status==='in_progress'?4:5));
        }else $rank=9;
        $records[$id]=['post'=>$r,'status'=>$status,'due'=>$due,'date_state'=>$date_state,'flag'=>$flag,'rank'=>$rank];
    }
    uasort($records,static function($a,$b){return [$a['rank'],$a['due']?:'9999-12-31',(int)$a['post']->ID]<=>[$b['rank'],$b['due']?:'9999-12-31',(int)$b['post']->ID];});
    return ['summary'=>$summary,'counts'=>$counts,'records'=>array_values($records)];
}
function sparksprint_dashboard_delivery(): string {
    $uid=ssrd_delivery_user();
    if (!$uid || !class_exists('SparkSprint_Delivery_Projects')) return '<p>Delivery workspace unavailable.</p>';
    $rows=get_posts(['post_type'=>'ss_delivery_task','post_status'=>'private','numberposts'=>101,'meta_key'=>'_ss_delivery_assignee','meta_value'=>(string)$uid,'orderby'=>'ID','order'=>'DESC']);
    $limited=count($rows)>100;$today=current_time('Y-m-d');
    $queue=ssrd_delivery_daily_queue(array_slice($rows,0,100),$uid,$today);
    if($queue===null)return '<p>Delivery workspace unavailable.</p>';
    $counts=$queue['counts'];$daily=$queue['summary'];$records=$queue['records'];
    $html='<section class="ssrd-delivery" id="ssrd-delivery"><h2>My delivery tasks</h2><p class="ssrd-note">Assigned tasks only. Admins approve completion. No credentials, payment card or health information in notes.</p>';
    $result=isset($_GET['ssrd_delivery_result'])&&is_string($_GET['ssrd_delivery_result'])?sanitize_key(wp_unslash($_GET['ssrd_delivery_result'])):'';
    $messages=['status-saved'=>'Task status saved.','saved'=>'Work log saved.','duplicate'=>'This work log was already processed.','invalid'=>'Enter 1–720 minutes and work notes.','unavailable'=>'The task is no longer available for logging.','failed'=>'The work log could not be saved. Refresh and retry.','limit'=>'Work log limit reached; ask an administrator for assistance.'];
    if(isset($messages[$result]))$html.='<p role="status">'.esc_html($messages[$result]).'</p>';
    if($limited)$html.='<p role="status">Showing the latest 100 matching assignments; queue and totals cover those visible records only.</p>';
    $hint=$daily['overdue']||$daily['today']?'Review dated tasks first and record permitted progress or blockers.':
        ($daily['blocked']?'Review blocked work and coordinate the next permitted step.':
        ($daily['review']?'Check work awaiting administrator review; completion remains administrator-approved.':
        ($daily['unscheduled']?'Check unscheduled tasks and ask the administrator to confirm due dates.':
        ($daily['unknown']?'Review unavailable task status or dates with the administrator.':'No dated open tasks are due in this view. Review your remaining assigned work.'))));
    $html.='<section class="ssrd-card ssrd-daily" id="ssrd-delivery-today" aria-label="Daily delivery focus"><div class="ssrd-panel-heading"><h3>Today’s delivery focus</h3><small>'.esc_html($today).' · site date</small></div>';
    $html.='<p class="ssrd-note">'.esc_html($hint).'</p><div class="ssrd-daily-stats">';
    foreach(['overdue'=>'Overdue','today'=>'Due today','blocked'=>'Blocked','review'=>'Awaiting review','unscheduled'=>'Not scheduled','unknown'=>'Status/date unavailable'] as $key=>$label)
        $html.='<div class="ssrd-daily-stat"><strong>'.(int)$daily[$key].'</strong><span>'.esc_html($label).'</span></div>';
    $html.='</div><p><a href="#ssrd-delivery-queue">Open priority task queue</a></p></section>';
    $html.='<div class="ssrd-grid">';
    foreach($counts as $status=>$n)$html.='<article class="ssrd-kpi">'.ssrd_visual_metric_head(ucwords(str_replace('_',' ',$status)),'folder').'<strong>'.(int)$n.'</strong>'.ssrd_visual_ratio((int)$n,count($records),'Task stage share').'</article>';
    $html.='</div><div class="ssrd-card ssrd-table-wrap" id="ssrd-delivery-queue"><p class="ssrd-note">Overdue, due today, blocked and review work appear first within the visible assignments.</p><table class="ssrd-table"><thead><tr><th>Task</th><th>Due</th><th>Status</th><th>Update</th><th>Work log</th></tr></thead><tbody>';
    $allowed=['todo'=>['in_progress','blocked'],'in_progress'=>['blocked','review'],'blocked'=>['in_progress']];
    foreach($records as $record){
        $r=$record['post'];if(!ssrd_delivery_owned($r->ID,$uid))continue;
        $s=$record['status'];
        $date_text=$record['due']!==''?$record['due']:($record['date_state']==='unknown'?'Unavailable':'Not scheduled');
        $date_badge=$record['flag']!==''?'<p><span class="ssrd-badge '.(in_array($record['flag'],['Overdue','Due today'],true)?'ssrd-badge--red':'').'">'.esc_html($record['flag']).'</span></p>':'';
        $html.='<tr><th scope="row">'.esc_html($r->post_title).'<p>'.esc_html(get_post_meta($r->ID,'_ss_delivery_scope',true)).'</p></th><td>'.esc_html($date_text).$date_badge.'</td><td><span class="ssrd-badge '.($s==='blocked'?'red':($s==='completed'?'green':'warn')).'">'.esc_html($s).'</span></td><td>';
        if(!empty($allowed[$s])){
            $html.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ssrd_delivery_update"><input type="hidden" name="task_id" value="'.(int)$r->ID.'">'.wp_nonce_field('ssrd_delivery_'.$r->ID,'_wpnonce',true,false).'<label>New status <select name="task_status">';
            foreach($allowed[$s] as $next)$html.='<option value="'.esc_attr($next).'">'.esc_html(str_replace('_',' ',$next)).'</option>';
            $html.='</select></label><button type="submit">Save</button></form>';
        } else $html.='No staff transition available';
        $html.='</td><td>'.ssrd_delivery_log_form($r->ID,$s,$uid).'</td></tr>';
    }
    if(!$records)$html.='<tr><td colspan="5">No assigned tasks.</td></tr>';
    return $html.'</tbody></table></div></section>';
}
