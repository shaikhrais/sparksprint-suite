<?php
defined('ABSPATH') || exit;
function ssrd_delivery_user(): int {
    if (!is_user_logged_in() || !class_exists('SparkSprint_Portal')) return 0;
    $user=wp_get_current_user();
    return SparkSprint_Portal::role($user)==='delivery_staff' && user_can($user,'sparksprint_delivery_work') ? (int)$user->ID : 0;
}
function ssrd_delivery_owned($id,$uid): bool {
    if (!$uid || !class_exists('SparkSprint_Delivery_Projects')) return false;
    $p=get_post($id);
    return $p && $p->post_type==='ss_delivery_task' && $p->post_status==='private'
        && get_post_meta($id,'_ss_delivery_assignee',false)===[(string)$uid];
}
function ssrd_delivery_update() {
    $uid=ssrd_delivery_user();
    $raw=isset($_POST['task_id']) && is_string($_POST['task_id']) ? wp_unslash($_POST['task_id']) : '';
    $id=preg_match('/^[1-9][0-9]*$/D',$raw) ? (int)$raw : 0;
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !ssrd_delivery_owned($id,$uid)) wp_die('Task unavailable','',['response'=>403]);
    check_admin_referer('ssrd_delivery_'.$id);
    $next=isset($_POST['task_status']) && is_string($_POST['task_status']) ? wp_unslash($_POST['task_status']) : '';
    $old=get_post_meta($id,'_ss_delivery_status',true);
    $allowed=['todo'=>['in_progress','blocked'],'in_progress'=>['blocked','review'],'blocked'=>['in_progress'],'review'=>[]];
    if (!in_array($next,$allowed[$old]??[],true)) wp_die('Invalid status transition','',['response'=>409]);
    global $wpdb;
    // Conditional update verifies assignment and status in the same database statement.
    $changed=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} AS status JOIN {$wpdb->posts} AS task ON task.ID=status.post_id JOIN {$wpdb->postmeta} AS owner ON owner.post_id=task.ID AND owner.meta_key='_ss_delivery_assignee' SET status.meta_value=%s WHERE task.ID=%d AND task.post_type='ss_delivery_task' AND task.post_status='private' AND owner.meta_value=%s AND status.meta_key='_ss_delivery_status' AND status.meta_value=%s AND (SELECT COUNT(*) FROM (SELECT post_id,meta_key FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_ss_delivery_assignee') AS owners)=1",$next,$id,(string)$uid,$old,$id));
    if ($changed===1) wp_cache_delete($id,'post_meta');
    if ($changed!==1) wp_die('Task changed; refresh and retry','',['response'=>409]);
    wp_safe_redirect(SparkSprint_Portal::url()); exit;
}
add_action('admin_post_ssrd_delivery_update','ssrd_delivery_update');
function sparksprint_dashboard_delivery(): string {
    $uid=ssrd_delivery_user();
    if (!$uid || !class_exists('SparkSprint_Delivery_Projects')) return '<p>Delivery workspace unavailable.</p>';
    $rows=get_posts(['post_type'=>'ss_delivery_task','post_status'=>'private','numberposts'=>101,'meta_key'=>'_ss_delivery_assignee','meta_value'=>(string)$uid,'orderby'=>'ID','order'=>'DESC']);
    $rows=array_values(array_filter($rows,static function($r) use($uid){return ssrd_delivery_owned($r->ID,$uid);}));
    $counts=['todo'=>0,'in_progress'=>0,'blocked'=>0,'review'=>0,'completed'=>0,'cancelled'=>0];
    $html='<section class="ssrd-card"><h2>My delivery tasks</h2><p>Only tasks assigned to your account are displayed. Submit work for review; administrators approve completion.</p>';
    if(count($rows)>100) $html.='<p>Showing the latest 100 tasks; totals below cover those tasks only.</p>';
    $rows=array_slice($rows,0,100);
    foreach($rows as $r){$s=get_post_meta($r->ID,'_ss_delivery_status',true);if(isset($counts[$s]))$counts[$s]++;}
    $html.='<div class="ssrd-grid">';
    foreach($counts as $status=>$n)$html.='<article class="ssrd-kpi"><h3>'.esc_html(ucwords(str_replace('_',' ',$status))).'</h3><p>'.(int)$n.'</p><progress max="'.max(1,count($rows)).'" value="'.(int)$n.'"></progress></article>';
    $html.='</div><div class="ssrd-table-wrap"><table class="ssrd-table"><thead><tr><th>Task</th><th>Due</th><th>Status</th><th>Update</th></tr></thead><tbody>';
    $allowed=['todo'=>['in_progress','blocked'],'in_progress'=>['blocked','review'],'blocked'=>['in_progress']];
    foreach($rows as $r){
        $s=get_post_meta($r->ID,'_ss_delivery_status',true);
        $html.='<tr><th scope="row">'.esc_html($r->post_title).'<p>'.esc_html(get_post_meta($r->ID,'_ss_delivery_scope',true)).'</p></th><td>'.esc_html(get_post_meta($r->ID,'_ss_delivery_due',true)).'</td><td><span class="ssrd-badge '.($s==='blocked'?'red':($s==='completed'?'green':'warn')).'">'.esc_html($s).'</span></td><td>';
        if(!empty($allowed[$s])){
            $html.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ssrd_delivery_update"><input type="hidden" name="task_id" value="'.(int)$r->ID.'">'.wp_nonce_field('ssrd_delivery_'.$r->ID,'_wpnonce',true,false).'<label>New status <select name="task_status">';
            foreach($allowed[$s] as $next)$html.='<option value="'.esc_attr($next).'">'.esc_html(str_replace('_',' ',$next)).'</option>';
            $html.='</select></label><button type="submit">Save</button></form>';
        } else $html.='No staff transition available';
        $html.='</td></tr>';
    }
    if(!$rows)$html.='<tr><td colspan="4">No assigned tasks.</td></tr>';
    return $html.'</tbody></table></div></section>';
}
