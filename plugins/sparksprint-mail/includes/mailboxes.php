<?php
/** Private administrative mailbox registry and assigned-staff read-only workspace. */
defined('ABSPATH') || exit;

final class SparkSprint_Mailboxes {
    const PAGE = 'ss-mailboxes';
    const OPTION = 'ss_mailboxes_registry_v1';
    const DOMAIN = 'sparksprint.ca';
    const HPANEL = 'https://hpanel.hostinger.com/email/sparksprint.ca/accounts?location=list';
    const LIMIT = 1000;
    const STAFF_ROLES = array('sales_manager', 'sales_agent', 'account_manager', 'delivery_staff');

    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'), 20);
        add_action('admin_post_ss_mailbox_admin', array(__CLASS__, 'admin_action'));
        add_action('admin_post_ss_mailbox_request', array(__CLASS__, 'staff_request'));
        add_action('sparksprint_portal_dashboard', array(__CLASS__, 'portal'));
        add_action('wp_ajax_ss_mail_workspace_read',array(__CLASS__,'ajax_read'));
        add_action('wp_enqueue_scripts',array(__CLASS__,'workspace_assets'));
    }
    public static function menu() {
        add_submenu_page(SparkSprint_Mail::PAGE, 'Mailboxes', 'Mailboxes', 'manage_options', self::PAGE, array(__CLASS__, 'screen'));
    }
    public static function normalize($value) {
        if (!is_string($value)) return '';
        $value = strtolower(trim($value));
        if (!preg_match('/^(?:[a-z0-9][a-z0-9.]{0,48}[a-z0-9]|[a-z0-9])@sparksprint\.ca$/D', $value)) return '';
        if (strpos($value, '..') !== false || SparkSprint_Mail::address($value) !== $value) return '';
        // The owner transport must never become an assigned staff mailbox; staff cannot provision arbitrary aliases.
        if ($value==='info@sparksprint.ca') return '';
        if (defined('SPARKSPRINT_MAIL_USER') && is_string(SPARKSPRINT_MAIL_USER) && strtolower(trim(SPARKSPRINT_MAIL_USER)) === $value) return '';
        return $value;
    }
    public static function staff($uid) {
        if (!is_int($uid) || $uid < 1 || !class_exists('SparkSprint_Portal') || !is_user_member_of_blog($uid,get_current_blog_id())) return false;
        $user = get_user_by('id', $uid);
        return $user && $user->exists() && !in_array('sparksprint_customer',(array)$user->roles,true) && in_array(SparkSprint_Portal::role($user), self::STAFF_ROLES, true);
    }
    private static function raw_registry() { return get_option(self::OPTION, false); }
    public static function records() {
        $raw = self::raw_registry();
        return self::validated($raw);
    }
    private static function validated($raw) {
        if ($raw === false) return array();
        if (!is_array($raw) || count($raw) > self::LIMIT) return null;
        $fields = array('address', 'requested_by', 'request_for', 'state', 'assigned_to', 'confirmed_by', 'confirmed_at', 'created_at', 'updated_at');
        foreach ($raw as $key => $row) {
            if (!is_string($key) || !is_array($row) || array_diff(array_keys($row), $fields) || array_diff($fields, array_keys($row)) || !is_string($row['address']) || $row['address'] !== $key || strtolower($key) !== $key || !preg_match('/^(?:[a-z0-9][a-z0-9.]{0,48}[a-z0-9]|[a-z0-9])@sparksprint\.ca$/D', $key) || strpos($key,'..')!==false) return null;
            foreach (array('requested_by','request_for','assigned_to','confirmed_by','confirmed_at','created_at','updated_at') as $f) if (!is_int($row[$f]) || $row[$f] < 0) return null;
            if ($row['requested_by'] < 1 || $row['request_for'] < 1 || $row['created_at'] < 1 || $row['updated_at'] < $row['created_at']) return null;
            if (!in_array($row['state'], array('requested','confirmed','revoked'), true)) return null;
            if ($row['state'] === 'confirmed') {
                if (!$row['confirmed_by'] || $row['confirmed_at'] < $row['created_at'] || $row['confirmed_at'] > $row['updated_at']) return null;
            } elseif ($row['assigned_to'] !== 0 || $row['confirmed_by'] !== 0 || $row['confirmed_at'] !== 0) return null;
        }
        return $raw;
    }
    private static function commit($old, array $next) {
        if (self::validated($next) === null) return false;
        if ($old === false) return add_option(self::OPTION, $next, '', false);
        global $wpdb;
        $n = $wpdb->update($wpdb->options, array('option_value'=>maybe_serialize($next)), array('option_name'=>self::OPTION,'option_value'=>maybe_serialize($old)), array('%s'), array('%s','%s'));
        wp_cache_delete(self::OPTION,'options');
        wp_cache_delete('notoptions','options');
        wp_cache_delete('alloptions','options');
        return $n === 1;
    }
    private static function requested(array $registry,$uid) {
        foreach ($registry as $row) if ($row['state']==='requested' && $row['request_for']===$uid) return true;
        return false;
    }
    public static function request_mailbox($address,$uid,$actor,$now) {
        $address=self::normalize($address);
        $old=self::raw_registry(); $registry=self::validated($old);
        if (!$address || !$actor || !is_int($actor) || !is_int($now) || $now<1 || !self::staff($uid) || $registry===null || count($registry)>=self::LIMIT || isset($registry[$address]) || self::requested($registry,$uid)) return false;
        if ($actor !== get_current_user_id() || ($actor !== $uid && !current_user_can('manage_options'))) return false;
        $registry[$address]=array('address'=>$address,'requested_by'=>$actor,'request_for'=>$uid,'state'=>'requested','assigned_to'=>0,'confirmed_by'=>0,'confirmed_at'=>0,'created_at'=>$now,'updated_at'=>$now);
        return self::commit($old,$registry);
    }
    public static function transition($address,$operation,$assigned,$actor,$now,$confirmed) {
        $address=self::normalize($address);
        $old=self::raw_registry(); $registry=self::validated($old);
        if (!current_user_can('manage_options') || !$address || $actor!==get_current_user_id() || !is_int($actor) || $actor<1 || !is_int($now) || $registry===null || !isset($registry[$address])) return false;
        $row=$registry[$address];
        if ($now<$row['updated_at']) return false;
        if ($operation === 'confirm' && $row['state'] !== 'confirmed' && $confirmed === true) {
            // Manual evidence from the administrator after checking hPanel; not verified by this plugin.
            $row['state']='confirmed'; $row['confirmed_by']=$actor; $row['confirmed_at']=$now;
        } elseif ($operation === 'assign' && $row['state'] === 'confirmed' && self::staff($assigned)) {
            $row['assigned_to']=$assigned;
        } elseif ($operation === 'unassign' && $row['state'] === 'confirmed' && $row['assigned_to'] > 0) {
            $row['assigned_to']=0;
        } elseif ($operation === 'revoke' && $row['state'] !== 'revoked') {
            $row['state']='revoked'; $row['confirmed_by']=0; $row['confirmed_at']=0; $row['assigned_to']=0;
        } else return false;
        $row['updated_at']=$now; $registry[$address]=$row;
        return self::commit($old,$registry);
    }
    public static function can_access_address(int $user_id,string $address): bool {
        $address=self::normalize($address);
        if (!$address || !self::staff($user_id)) return false;
        $registry=self::records();
        return is_array($registry) && isset($registry[$address]) && $registry[$address]['state']==='confirmed' && $registry[$address]['assigned_to']===$user_id;
    }
    public static function can_access_mailbox_hash(int $user_id,string $hash): bool {
        if (!preg_match('/^[a-f0-9]{64}$/D',$hash) || !self::staff($user_id)) return false;
        $registry=self::records();
        if (!is_array($registry)) return false;
        foreach ($registry as $address=>$row) if (hash_equals(hash('sha256',$address),$hash)) return self::can_access_address($user_id,$address);
        return false;
    }
    /** Presence of server-only config is readiness, not a validated provider connection. */
    public static function inbox_ready($address): bool {
        $address=self::normalize($address);
        if(!$address)return false;
        if(class_exists('SparkSprint_Hostinger_Mail_API')&&SparkSprint_Hostinger_Mail_API::configured($address))
            return SparkSprint_Hostinger_Mail_API::connected($address);
        return self::imap_ready($address);
    }
    public static function imap_ready($address): bool {
        $address=self::normalize($address);
        return $address !== '' && defined('SPARKSPRINT_MAIL_ENABLE_ASSIGNED_INBOX') && SPARKSPRINT_MAIL_ENABLE_ASSIGNED_INBOX === true && defined('SPARKSPRINT_MAIL_ASSIGNED_PASSWORDS') && is_array(SPARKSPRINT_MAIL_ASSIGNED_PASSWORDS) && isset(SPARKSPRINT_MAIL_ASSIGNED_PASSWORDS[$address]) && is_string(SPARKSPRINT_MAIL_ASSIGNED_PASSWORDS[$address]) && SPARKSPRINT_MAIL_ASSIGNED_PASSWORDS[$address] !== '' && function_exists('imap_open');
    }
    private static function input($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : ''; }
    private static function id($key) {
        $v=self::input($key); return preg_match('/^[1-9][0-9]{0,9}$/D',$v)?(int)$v:0;
    }
    private static function guard($nonce,$staff=false) {
        if (($staff && !self::staff(get_current_user_id())) || (!$staff && !current_user_can('manage_options'))) wp_die('Access denied.','',array('response'=>403));
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('POST required.','',array('response'=>405));
        check_admin_referer($nonce);
    }
    public static function admin_action() {
        self::guard('ss_mailbox_admin');
        $op=self::input('operation'); $address=self::input('address'); $uid=self::id('staff_uid'); $actor=get_current_user_id();
        $ok=$op==='request' ? self::request_mailbox($address,$uid,$actor,time()) : self::transition($address,$op,$uid,$actor,time(),self::input('confirmed')==='1');
        wp_safe_redirect(add_query_arg(array('page'=>self::PAGE,'result'=>$ok?'saved':'failed'),admin_url('admin.php')),303); exit;
    }
    public static function staff_request() {
        self::guard('ss_mailbox_staff_request',true);
        $uid=get_current_user_id();
        $ok=self::request_mailbox(self::input('address'),$uid,$uid,time());
        wp_safe_redirect(add_query_arg(array('ss_mailbox_result'=>$ok?'saved':'failed'),SparkSprint_Portal::url()),303); exit;
    }
    private static function admin_form($address,$operation,$text,$extra='') {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input name="action" type="hidden" value="ss_mailbox_admin"><input name="operation" type="hidden" value="'.esc_attr($operation).'"><input name="address" type="hidden" value="'.esc_attr($address).'">';
        wp_nonce_field('ss_mailbox_admin');
        // The extra markup is fixed internally except WordPress-escaped labels.
        echo $extra.'<button class="button">'.esc_html($text).'</button></form>';
    }
    public static function workspace_url() {
        return add_query_arg(array('ss_mail_workspace'=>'1'),SparkSprint_Portal::url());
    }
    private static function staff_picker() {
        $html='<p><label>Staff user <select name="staff_uid" required><option value="">Select staff</option>';
        foreach (get_users(array('blog_id'=>get_current_blog_id(),'orderby'=>'display_name','order'=>'ASC','number'=>1000)) as $user) {
            if (!self::staff((int)$user->ID)) continue;
            $html.='<option value="'.(int)$user->ID.'">'.esc_html($user->display_name.' ('.$user->user_login.')').'</option>';
        }
        return $html.'</select></label></p>';
    }
    public static function screen() {
        if (!current_user_can('manage_options')) wp_die('Access denied.','',array('response'=>403));
        nocache_headers(); $registry=self::records();
        echo '<div class="wrap"><h1>SparkSprint Mailboxes</h1><p>Record mailbox requests, verify provisioning in Hostinger hPanel yourself, then assign one eligible staff account. This registry does not create, delete, or reconfigure any provider mailbox.</p><p><a href="'.esc_url(self::HPANEL).'" target="_blank" rel="noopener noreferrer">Open Hostinger hPanel for actual provisioning</a></p>';
        if ($registry===null) { echo '<p>Registry is malformed. Access has been denied pending owner review.</p></div>'; return; }
        $r=isset($_GET['result'])&&is_string($_GET['result'])?wp_unslash($_GET['result']):'';
        if ($r==='saved'||$r==='failed') echo '<p role="status">'.esc_html($r==='saved'?'Registry updated. No provider operation performed.':'Registry change rejected or concurrent update detected. Reload and verify.').'</p>';
        $uid_input=self::staff_picker();
        echo '<h2>New mailbox request</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input name="action" type="hidden" value="ss_mailbox_admin"><input name="operation" type="hidden" value="request">'; wp_nonce_field('ss_mailbox_admin');
        echo '<p><label>Proposed mailbox <input type="email" name="address" required placeholder="staff@sparksprint.ca" maxlength="65"></label></p>'.$uid_input.'<button class="button button-primary">Record request</button></form><h2>Mailbox registry</h2>';
        if (!$registry) echo '<p>No requests recorded.</p>';
        else { echo '<table class="widefat striped"><thead><tr><th>Mailbox</th><th>Provisioning evidence</th><th>Request for</th><th>Assigned staff</th><th>Readiness</th><th>Actions</th></tr></thead><tbody>';
            foreach ($registry as $address=>$row) {
                $ready=$row['state']==='confirmed' && $row['assigned_to']>0 && self::can_access_address($row['assigned_to'],$address) && self::inbox_ready($address);
                echo '<tr><td>'.esc_html($address).'</td><td>'.esc_html($row['state']==='confirmed'?'Administrator-confirmed in hPanel (not provider API verified)':ucfirst($row['state'])).'</td><td>'.(int)$row['request_for'].'</td><td>'.($row['assigned_to']? (string)(int)$row['assigned_to']:'Unassigned').'</td><td>'.esc_html($ready?'Read-only configuration present; not connection tested':'Read-only inbox not ready').'</td><td>';
                if ($row['state']!=='confirmed') self::admin_form($address,'confirm','Record provider confirmation','<p><label><input type="checkbox" name="confirmed" required value="1"> I verified this exact dedicated mailbox exists in hPanel (not an alias, forwarder, or shared owner mailbox).</label></p>');
                else { self::admin_form($address,'assign','Assign staff',$uid_input); if ($row['assigned_to']) self::admin_form($address,'unassign','Remove assignment'); }
                if ($row['state']!=='revoked') self::admin_form($address,'revoke','Revoke local access');
                echo '</td></tr>';
            } echo '</tbody></table>'; }
        echo '<p>Passwords and API keys are never collected or stored by this registry. Staff read-only access requires server-side secrets and explicit enablement. The owner Mail workspace remains independent.</p></div>';
    }
    private static function read_form($address,$folder,$label,$uid=0) {
        echo '<form method="post" action="'.esc_url(self::workspace_url()).'" style="display:inline-block;margin:4px"><input type="hidden" name="ss_assigned_mail_action" value="read"><input type="hidden" name="mailbox" value="'.esc_attr($address).'"><input type="hidden" name="folder" value="'.esc_attr($folder).'">';
        if ($uid) echo '<input type="hidden" name="uid" value="'.(int)$uid.'">';
        wp_nonce_field('ss_assigned_mail_read'); echo '<button type="submit">'.esc_html($label).'</button></form>';
    }
    public static function workspace_assets() {
        if(($_GET['ss_mail_workspace']??null)!=='1'||!self::staff(get_current_user_id()))return;
        $file=dirname(__DIR__).'/sparksprint-mail.php';
        wp_enqueue_style('ss-mail-workspace',plugins_url('assets/mail-workspace.css',$file),array(),'0.2.5');
        wp_enqueue_script('ss-mail-workspace',plugins_url('assets/mail-workspace.js',$file),array(),'0.2.5',true);
    }
    public static function workspace_read($address,$folder,$message_uid) {
        $uid=get_current_user_id();$address=self::normalize($address);
        if(!$address||!self::can_access_address($uid,$address)||!in_array($folder,['inbox','sent'],true)||!is_int($message_uid)||$message_uid<0||$message_uid>4294967295)return false;
        $result=SparkSprint_Mail::assigned_read($address,$folder,$message_uid);
        return self::can_access_address($uid,$address)?$result:false;
    }
    public static function ajax_read() {
        nocache_headers();
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::staff(get_current_user_id())||!check_ajax_referer('ss_mail_workspace_read','nonce',false))wp_send_json_error(['message'=>'Mail access unavailable.'],403);
        $raw=self::input('uid');
        if($raw!==''&&!preg_match('/^[1-9][0-9]{0,9}$/D',$raw))wp_send_json_error(['message'=>'Message unavailable.'],400);
        $data=self::workspace_read(self::input('mailbox'),self::input('folder'),$raw===''?0:(int)$raw);
        if($data===false)wp_send_json_error(['message'=>'Mailbox unavailable. Refresh or contact your administrator.'],403);
        wp_send_json_success($data);
    }
    private static function modern_workspace(array $registry,$uid) {
        echo '<section id="ss-assigned-mail" class="ss-mail-workspace" aria-label="Mail workspace"><div class="ss-mail-heading"><h2>Mail</h2><div><button type="button" data-mail-back hidden>Mail</button> <a class="button" href="#ss-mail-followups" data-mail-open-tasks>Tasks</a></div></div>';
        $found=false;
        foreach($registry as $address=>$row){
            if(!self::can_access_address($uid,$address))continue;$found=true;
            $ready=self::inbox_ready($address);
            echo '<article class="ss-mail-account ss-portal__card" data-ss-mail-account data-mailbox="'.esc_attr($address).'" data-endpoint="'.esc_url(admin_url('admin-ajax.php')).'" data-nonce="'.esc_attr(wp_create_nonce('ss_mail_workspace_read')).'" data-ready="'.($ready?'1':'0').'"><div class="ss-mail-account-head"><strong>'.esc_html($address).'</strong><span class="ss-mail-connection">'.esc_html($ready?'Connected configuration':'Connection unavailable').'</span></div>';
            echo '<div class="ss-mail-native">';
            if($ready){self::read_form($address,'inbox','Inbox');self::read_form($address,'sent','Sent');}
            echo '</div><div class="ss-mail-app" hidden><div class="ss-mail-toolbar"><div class="ss-mail-folders" role="tablist" aria-label="Mail folders"><button type="button" role="tab" aria-selected="true" data-folder="inbox">Inbox</button><button type="button" role="tab" aria-selected="false" data-folder="sent">Sent</button></div><div class="ss-mail-actions"><button type="button" data-mail-refresh>Refresh</button><button type="button" data-mail-compose>Compose</button></div></div><div class="ss-mail-status" role="status"></div><div class="ss-mail-list" role="tabpanel" aria-label="Messages"></div><dialog class="ss-mail-reader" aria-label="Message reader"><header><h3>Message</h3><button type="button" data-mail-close aria-label="Close message">×</button></header><div class="ss-mail-meta"></div><div class="ss-mail-reader-actions"><button type="button" data-mail-reply>Reply</button><button type="button" data-mail-forward>Forward</button><a class="button" href="#ss-mail-followups" data-mail-tasks>Tasks</a></div><pre class="ss-mail-body"></pre></dialog></div>';
            echo '<div class="ss-mail-compose-source">';if(class_exists('SparkSprint_Staff_Mail_Send'))SparkSprint_Staff_Mail_Send::render($address);echo '</div></article>';
        }
        if(!$found)echo '<p>No mailbox assigned. Contact your administrator.</p>';
        echo '</section>';
    }
    public static function portal($role) {
        $uid=get_current_user_id();
        if (!in_array($role,self::STAFF_ROLES,true) || !self::staff($uid)) return;
        $registry=self::records();
        nocache_headers();
        if(is_array($registry)&&($_GET['ss_mail_workspace']??null)==='1'&&self::input('ss_assigned_mail_action')!=='read'){self::modern_workspace($registry,$uid);return;}
        if(is_array($registry)&&($_GET['ss_portal']??null)==='1'&&($_SERVER['REQUEST_METHOD']??'GET')==='GET'){
            $assigned=array_filter(array_keys($registry),static function($address)use($uid){return self::can_access_address($uid,$address);});
            if($assigned){echo '<section class="ss-portal__card" id="ss-assigned-mail"><h2>Mail</h2><p>'.esc_html(implode(' · ',$assigned)).'</p><a class="button" href="'.esc_url(self::workspace_url()).'">Open full Mail workspace</a></section>';return;}
        }
        echo '<section class="ss-portal__card" id="ss-assigned-mail"><h2>Assigned mailboxes</h2><p>Only your own assigned mailbox is available. Inbox and Sent remain read-only. Sending requires separate enablement and explicit confirmation.</p><p><a class="button" href="'.esc_url(self::workspace_url()).'">Open full Mail workspace</a></p>';
        if ($registry===null) { echo '<p>Mail registry unavailable.</p></section>'; return; }
        $r=isset($_GET['ss_mailbox_result'])&&is_string($_GET['ss_mailbox_result'])?wp_unslash($_GET['ss_mailbox_result']):'';
        if ($r==='saved'||$r==='failed') echo '<p role="status">'.esc_html($r==='saved'?'Request recorded. The administrator must provision and assign it.':'Request not accepted. Contact your administrator.').'</p>';
        foreach ($registry as $address=>$row) {
            if (!self::can_access_address($uid,$address)) {
                if (!$row['assigned_to'] && $row['request_for']===$uid) echo '<p>Mailbox request '.esc_html($address).': '.esc_html($row['state']==='confirmed'?'Provider confirmation recorded; assignment pending':ucfirst($row['state'])).'</p>';
                continue;
            }
            echo '<h3>'.esc_html($address).'</h3><p>Mailbox reference: '.esc_html(substr(hash('sha256',$address),0,12)).'</p>';
            if (!self::inbox_ready($address)) echo '<p>Read-only connection configuration is not ready. Contact your administrator.</p>';
            else { echo '<p>Read-only configuration present; connection not yet tested.</p>'; self::read_form($address,'inbox','Inbox'); self::read_form($address,'sent','Sent'); }
            if (class_exists('SparkSprint_Staff_Mail_Send')) SparkSprint_Staff_Mail_Send::render($address);
        }
        if (self::input('ss_assigned_mail_action')==='read') {
            self::guard('ss_assigned_mail_read',true);
            $address=self::normalize(self::input('mailbox')); $folder=self::input('folder'); $message_uid=self::id('uid');
            if (!$address || !self::can_access_address($uid,$address) || !in_array($folder,array('inbox','sent'),true) || (self::input('uid')!=='' && !$message_uid)) echo '<p>Requested mailbox or message unavailable.</p>';
            else {
                $data=SparkSprint_Mail::assigned_read($address,$folder,$message_uid);
                // Recheck authorization before displaying provider data, including concurrent revocation.
                if ($data===false || !self::can_access_address($uid,$address)) echo '<p>Mailbox unavailable, not configured, or access changed.</p>';
                elseif ($message_uid) {
                    echo '<h3>'.esc_html($data['subject']).'</h3><p>From: '.esc_html($data['from']).'<br>To: '.esc_html($data['to']).'<br>Date: '.esc_html($data['date']).'</p><pre style="white-space:pre-wrap;overflow-wrap:anywhere">'.esc_html($data['body']!==''?$data['body']:'No supported bounded UTF-8 plain-text preview.').'</pre>';
                    if (class_exists('SparkSprint_Mail_Tasks') && !empty($data['uidvalidity'])) SparkSprint_Mail_Tasks::create_form($folder,$data['uid'],$data['uidvalidity'],$address);
                } elseif (!$data) echo '<p>No messages in this folder.</p>';
                else { echo '<h3>'.esc_html(ucfirst($folder)).' – latest 20</h3><table><thead><tr><th>From</th><th>To</th><th>Subject</th><th>Date</th><th>Open</th></tr></thead><tbody>';
                    foreach ($data as $item) { echo '<tr><td>'.esc_html($item['from']).'</td><td>'.esc_html($item['to']).'</td><td>'.esc_html($item['subject']).'</td><td>'.esc_html($item['date']).'</td><td>'; self::read_form($address,$folder,'Read',$item['uid']); echo '</td></tr>'; }
                    echo '</tbody></table>'; }
            }
        }
        if (!self::requested($registry,$uid)) { echo '<h3>Request a new mailbox</h3><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_mailbox_request">'; wp_nonce_field('ss_mailbox_staff_request');
            echo '<p><label>Proposed address <input required name="address" type="email" placeholder="staff@sparksprint.ca" maxlength="65"></label></p><button type="submit">Request mailbox</button></form>'; }
        echo '</section>';
    }
}
