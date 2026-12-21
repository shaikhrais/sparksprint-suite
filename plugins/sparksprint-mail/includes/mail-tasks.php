<?php
/** Internal follow-up tasks backed by the existing Workflow Tasks store. */
defined('ABSPATH') || exit;

final class SparkSprint_Mail_Tasks {
    const PAGE = 'ss-mail-tasks';
    const SOURCE = '_ss_mail_task_source';
    const DIGEST = '_ss_mail_task_digest';
    const SELECT_TTL = 900;
    const INTERNAL_ROLES = array('administrator','account_manager','sales_manager','sales_agent','delivery_staff');

    public static function boot() {
        add_action('admin_menu',array(__CLASS__,'menu'),30);
        add_action('admin_post_ss_mail_task_create',array(__CLASS__,'create'));
        add_action('admin_post_ss_mail_task_status',array(__CLASS__,'update_status'));
        add_action('sparksprint_portal_dashboard',array(__CLASS__,'portal'));
    }

    private static function ready() {
        return class_exists('SparkSprint_Workflows') && post_type_exists(SparkSprint_Workflows::TYPE);
    }

    public static function mailbox_hash($address) {
        if (!is_string($address) || !class_exists('SparkSprint_Mail') || !SparkSprint_Mail::address(trim($address))) return '';
        return hash('sha256',strtolower(trim($address)));
    }

    /** Validate only IMAP metadata. No message content, user address, or credential. */
    public static function source($folder,$uid,$uidvalidity,$hash) {
        if (!is_string($folder) || !in_array($folder,array('inbox','sent'),true) || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D',$hash)) return null;
        foreach (array($uid,$uidvalidity) as $value) {
            if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$value) || (float)$value>4294967295) return null;
        }
        return array('mailbox_hash'=>$hash,'folder'=>$folder,'uid'=>(string)$uid,'uidvalidity'=>(string)$uidvalidity);
    }
    public static function fingerprint($source) {
        if (!is_array($source) || self::source($source['folder']??null,$source['uid']??null,$source['uidvalidity']??null,$source['mailbox_hash']??null)!==$source) return '';
        return hash('sha256',$source['mailbox_hash'].'|'.$source['folder'].'|'.$source['uidvalidity'].'|'.$source['uid']);
    }

    private static function is_internal($id) {
        if (!$id || !is_user_member_of_blog($id,get_current_blog_id())) return false;
        $user=get_user_by('id',$id);
        if (!$user || !$user->exists() || in_array('sparksprint_customer',(array)$user->roles,true)) return false;
        if (user_can($user,'manage_options')) return true;
        return class_exists('SparkSprint_Portal') && in_array(SparkSprint_Portal::role($user),self::INTERNAL_ROLES,true);
    }

    /** The owner default mailbox is separately authorized; staff must have explicit registry access. */
    private static function can_source($id,$hash) {
        if (!self::is_internal($id) || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D',$hash)) return false;
        $user=get_user_by('id',$id);
        if (user_can($user,'manage_options')) {
            $owner=defined('SPARKSPRINT_MAIL_USER') ? self::mailbox_hash(SPARKSPRINT_MAIL_USER) : '';
            return $owner!=='' && hash_equals($owner,$hash);
        }
        return class_exists('SparkSprint_Mailboxes') && is_callable(array('SparkSprint_Mailboxes','can_access_mailbox_hash')) && SparkSprint_Mailboxes::can_access_mailbox_hash($id,$hash);
    }

    private static function existing($digest) {
        if (!self::ready() || !is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D',$digest)) return 0;
        $ids=get_posts(array('post_type'=>SparkSprint_Workflows::TYPE,'post_status'=>'private','numberposts'=>1,'fields'=>'ids','meta_key'=>self::DIGEST,'meta_value'=>$digest,'suppress_filters'=>true));
        return (int)($ids[0]??0);
    }

    private static function selection_key($token) { return 'ss_mail_task_sel_'.get_current_user_id().'_'.$token; }
    private static function value($name) { return isset($_POST[$name]) && is_string($_POST[$name]) ? trim(wp_unslash($_POST[$name])) : ''; }
    private static function id($raw) { return is_string($raw) && preg_match('/^[1-9][0-9]{0,9}$/D',$raw) ? (int)$raw : 0; }
    private static function deny($code=403) { wp_die('Mail follow-up unavailable.','',array('response'=>$code)); }
    private static function redirect($result) {
        if (current_user_can('manage_options')) $destination=admin_url('admin.php?page='.self::PAGE);
        elseif (class_exists('SparkSprint_Portal')) $destination=SparkSprint_Portal::url();
        else self::deny();
        wp_safe_redirect(add_query_arg('ss_mail_task_result',$result,$destination).'#ss-mail-followups',303);exit;
    }

    /** Called solely after the main Mail module has verified an authorized selected message. */
    public static function create_form($folder,$uid,$uidvalidity,$address) {
        $actor=get_current_user_id();
        $source=self::source($folder,$uid,$uidvalidity,self::mailbox_hash($address));
        if (!self::ready() || !$source || !self::can_source($actor,$source['mailbox_hash'])) return;
        $digest=self::fingerprint($source);
        if ($digest==='' || self::existing($digest)) {
            echo '<p>Follow-up already exists for this message, or the reference is unavailable. Open your follow-up workspace to review assigned tasks.</p>';
            return;
        }
        try { $token=bin2hex(random_bytes(16)); } catch (Throwable $e) { return; }
        if (!set_transient(self::selection_key($token),array('source'=>$source,'actor'=>$actor),self::SELECT_TTL)) return;
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><h3>Create internal email follow-up</h3><p>Stores only a message reference, assignment, date and status. No email content is copied or sent.</p><input type="hidden" name="action" value="ss_mail_task_create"><input type="hidden" name="selection" value="'.esc_attr($token).'">';
        wp_nonce_field('ss_mail_task_create_'.$token);
        if (current_user_can('manage_options')) {
            echo '<label>Assign to <select name="assignee" required><option value="'.(int)$actor.'">Assign to me</option>';
            foreach (get_users(array('blog_id'=>get_current_blog_id(),'number'=>200,'orderby'=>'display_name')) as $user) {
                if ((int)$user->ID===$actor || !self::is_internal((int)$user->ID)) continue;
                echo '<option value="'.(int)$user->ID.'">'.esc_html($user->display_name).'</option>';
            }
            echo '</select></label> ';
        } else {
            echo '<p>Assigned to your own staff account.</p><input type="hidden" name="assignee" value="'.(int)$actor.'">';
        }
        echo '<label>Due date (site timezone) <input type="date" name="due" required value="'.esc_attr(current_datetime()->format('Y-m-d')).'"></label> <button type="submit">Create follow-up task</button></form>';
    }

    public static function create() {
        $actor=get_current_user_id();
        if (!self::ready() || !self::is_internal($actor) || ($_SERVER['REQUEST_METHOD']??'')!=='POST') self::deny();
        $token=self::value('selection');
        if (!preg_match('/^[a-f0-9]{32}$/D',$token)) self::deny(400);
        check_admin_referer('ss_mail_task_create_'.$token);
        $key=self::selection_key($token);$selected=get_transient($key);
        $source=is_array($selected) ? ($selected['source']??null) : null;
        $digest=self::fingerprint($source);
        if ($digest==='' || ($selected['actor']??null)!==$actor || !self::can_source($actor,$source['mailbox_hash'])) self::deny();
        $assignee=self::id(self::value('assignee'));$due=self::value('due');
        if (!self::is_internal($assignee) || (!current_user_can('manage_options') && $assignee!==$actor) || !SparkSprint_Workflows::valid_date($due)) self::deny(400);
        // The unique per-message lock prevents duplicate creation, including concurrent requests.
        // Stale locks after a hard process termination require an administrator's review; fail closed.
        $lock='ss_mail_task_lock_'.$digest;
        if (!add_option($lock,time(),'','no')) self::redirect('busy');
        $result='failed';
        try {
            // Recheck current authorization and selection within the lock before persisting.
            if (get_transient($key)!==$selected || !self::can_source($actor,$source['mailbox_hash']) || !self::is_internal($assignee)) $result='unavailable';
            elseif (self::existing($digest)) $result='already_exists';
            else {
                $metadata=array(self::SOURCE=>$source,self::DIGEST=>$digest,
                    SparkSprint_Workflows::PREFIX.'kind'=>'internal',SparkSprint_Workflows::PREFIX.'status'=>'open',
                    SparkSprint_Workflows::PREFIX.'due'=>$due,SparkSprint_Workflows::PREFIX.'assignee'=>$assignee,
                    SparkSprint_Workflows::PREFIX.'notes'=>'',SparkSprint_Workflows::PREFIX.'reference'=>'mail-'.substr($digest,0,24));
                $post=wp_insert_post(array('post_type'=>SparkSprint_Workflows::TYPE,'post_status'=>'private','post_author'=>$actor,
                    'post_title'=>'Email follow-up','post_content'=>'','meta_input'=>$metadata),true);
                if (!is_wp_error($post) && $post) {
                    $valid=true;
                    foreach ($metadata as $field=>$value) {
                        $saved=get_post_meta($post,$field,true);
                        if (is_int($value) ? ((string)$saved!==(string)$value) : ($saved!==$value)) $valid=false;
                    }
                    if ($valid) $result='created';
                    else wp_delete_post($post,true);
                }
            }
            if (in_array($result,array('created','already_exists'),true)) delete_transient($key);
        } finally { delete_option($lock); }
        self::redirect($result);
    }

    private static function unique_meta($id,$key) {
        $values=get_post_meta($id,$key,false);
        return is_array($values) && count($values)===1 ? $values[0] : null;
    }

    /** Always recheck source shape, post visibility and exact assignment at read and write. */
    public static function record($id,$actor) {
        if (!self::ready() || !self::is_internal($actor) || !$id) return null;
        $post=get_post($id);
        if (!$post || $post->post_type!==SparkSprint_Workflows::TYPE || $post->post_status!=='private' || $post->post_password!=='') return null;
        $source=self::unique_meta($id,self::SOURCE);
        $digest=self::fingerprint($source);
        $stored_digest=self::unique_meta($id,self::DIGEST);
        if ($digest==='' || !is_string($stored_digest) || !hash_equals($digest,$stored_digest)) return null;
        $raw_assignee=self::unique_meta($id,SparkSprint_Workflows::PREFIX.'assignee');
        if ((!is_string($raw_assignee) && !is_int($raw_assignee)) || !preg_match('/^\d{1,10}$/D',(string)$raw_assignee)) return null;
        $assignee=(int)$raw_assignee;
        $admin=user_can(get_user_by('id',$actor),'manage_options');
        if (!$admin && $assignee!==$actor) return null;
        $status=self::unique_meta($id,SparkSprint_Workflows::PREFIX.'status');
        $due=self::unique_meta($id,SparkSprint_Workflows::PREFIX.'due');
        if (!in_array($status,SparkSprint_Workflows::STATUSES,true) || !SparkSprint_Workflows::valid_date($due)) return null;
        // Staff without current mailbox permission can manage assigned task metadata but cannot identify or read the source email.
        $can_reference=$admin || self::can_source($actor,$source['mailbox_hash']);
        return array('id'=>(int)$id,'assignee'=>$assignee,'status'=>$status,'due'=>$due,
            'source'=>$can_reference ? array('mailbox_ref'=>substr($source['mailbox_hash'],0,12),'folder'=>$source['folder'],'uid'=>$source['uid'],'uidvalidity'=>$source['uidvalidity']) : null);
    }

    public static function can_transition($old,$next,$admin) {
        $statuses=array('open','in_progress','blocked','done','cancelled');
        if (!in_array($old,$statuses,true) || !in_array($next,$statuses,true)) return false;
        return $admin===true || (in_array($old,array('open','in_progress','blocked'),true) && in_array($next,array('open','in_progress','blocked','done'),true));
    }
    public static function update_status() {
        $actor=get_current_user_id();$id=self::id(self::value('task'));
        if (!self::ready() || !is_user_logged_in() || ($_SERVER['REQUEST_METHOD']??'')!=='POST' || !$id) self::deny();
        check_admin_referer('ss_mail_task_status_'.$id);
        $record=self::record($id,$actor);
        $next=self::value('status');
        if (!$record || !self::can_transition($record['status'],$next,current_user_can('manage_options'))) self::deny();
        if ($record['status']===$next) self::redirect('updated');
        // Recheck the whole record, then compare status and assignment atomically against
        // current storage. A staff request cannot race a concurrent administrator reassignment.
        $same=self::record($id,$actor);
        if ($same!==$record) self::redirect('unavailable');
        global $wpdb;
        $ok=$wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->postmeta} AS state INNER JOIN {$wpdb->posts} AS task ON task.ID=state.post_id INNER JOIN {$wpdb->postmeta} AS owner ON owner.post_id=task.ID AND owner.meta_key=%s AND owner.meta_value=%s SET state.meta_value=%s WHERE task.ID=%d AND task.post_type=%s AND task.post_status='private' AND task.post_password='' AND state.meta_key=%s AND state.meta_value=%s",
            SparkSprint_Workflows::PREFIX.'assignee',(string)$record['assignee'],$next,$id,SparkSprint_Workflows::TYPE,SparkSprint_Workflows::PREFIX.'status',$record['status']
        ));
        wp_cache_delete($id,'post_meta');
        self::redirect($ok===1?'updated':'unavailable');
    }

    public static function menu() {
        add_submenu_page(SparkSprint_Mail::PAGE,'Mail follow-ups','Mail follow-ups','manage_options',self::PAGE,array(__CLASS__,'screen'));
    }
    public static function screen() {
        if (!current_user_can('manage_options')) self::deny();
        echo '<div class="wrap"><h1>Mail follow-ups</h1>';self::render();echo '</div>';
    }
    public static function portal($role) {
        if (!is_string($role) || !in_array($role,self::INTERNAL_ROLES,true) || !self::is_internal(get_current_user_id())) return;
        echo '<section class="ss-portal__card"><h2>Email follow-ups</h2>';self::render();echo '</section>';
    }
    private static function render() {
        $actor=get_current_user_id();
        if (!self::is_internal($actor)) return;
        if (!self::ready()) { echo '<p>Workflow Tasks must be active to create or manage email follow-ups.</p>';return; }
        $admin=current_user_can('manage_options');
        $messages=array('created'=>'Follow-up created. No email sent.','already_exists'=>'A follow-up already exists for this message.','busy'=>'Another request is processing this message.','failed'=>'Follow-up could not be created.','unavailable'=>'Task changed or is unavailable.','updated'=>'Task status updated. No email sent.');
        $result=isset($_GET['ss_mail_task_result']) && is_string($_GET['ss_mail_task_result']) ? wp_unslash($_GET['ss_mail_task_result']) : '';
        echo '<div id="ss-mail-followups"><p>Private internal tasks. No email body, subject or sender is stored, no mailbox access is granted, and no outgoing communication is triggered.</p>';
        if (isset($messages[$result])) echo '<p role="status">'.esc_html($messages[$result]).'</p>';
        $query=array('post_type'=>SparkSprint_Workflows::TYPE,'post_status'=>'private','numberposts'=>100,'fields'=>'ids','orderby'=>'ID','order'=>'DESC','suppress_filters'=>true,
            'meta_query'=>array(array('key'=>self::DIGEST,'compare'=>'EXISTS')));
        if (!$admin) $query['meta_query'][]=array('key'=>SparkSprint_Workflows::PREFIX.'assignee','value'=>$actor,'compare'=>'=','type'=>'NUMERIC');
        $ids=get_posts($query);$count=0;
        echo '<table class="widefat striped"><thead><tr><th>Task</th><th>Due</th><th>Status</th><th>Message reference</th>'.($admin?'<th>Assignment</th>':'').'<th>Action</th></tr></thead><tbody>';
        foreach ($ids as $id) {
            $record=self::record((int)$id,$actor);if (!$record) continue;$count++;
            $ref=$record['source'] ? 'Mailbox '.$record['source']['mailbox_ref'].' · '.ucfirst($record['source']['folder']).' · UID '.$record['source']['uid'].' (UIDVALIDITY '.$record['source']['uidvalidity'].')' : 'Mailbox reference restricted; request context from administrator.';
            echo '<tr><td>Email follow-up #'.(int)$id.'</td><td>'.esc_html($record['due']).'</td><td>'.esc_html(ucwords(str_replace('_',' ',$record['status']))).'</td><td>'.esc_html($ref).'</td>';
            if ($admin) {
                $user=$record['assignee']?get_user_by('id',$record['assignee']):null;
                $edit=get_edit_post_link((int)$id,'raw');
                echo '<td>'.esc_html($user?$user->display_name:'Unassigned').($edit?' · <a href="'.esc_url($edit).'">Edit assignment / due</a>':'').'</td>';
            }
            echo '<td>';
            if ($admin || !in_array($record['status'],array('done','cancelled'),true)) {
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_mail_task_status"><input type="hidden" name="task" value="'.(int)$id.'">';
                wp_nonce_field('ss_mail_task_status_'.$id);
                echo '<label><span class="screen-reader-text">Status</span><select name="status">';
                foreach (SparkSprint_Workflows::STATUSES as $status) if (self::can_transition($record['status'],$status,$admin)) echo '<option value="'.esc_attr($status).'" '.selected($record['status'],$status,false).'>'.esc_html(ucwords(str_replace('_',' ',$status))).'</option>';
                echo '</select></label> <button type="submit">Update</button></form>';
            } else echo 'Closed';
            echo '</td></tr>';
        }
        if (!$count) echo '<tr><td colspan="'.($admin?6:5).'">No visible follow-up tasks.</td></tr>';
        echo '</tbody></table><p>Showing up to 100 latest accessible tasks.</p></div>';
    }
}
