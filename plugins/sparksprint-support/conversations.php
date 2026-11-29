<?php
defined('ABSPATH') || exit;

/** Dedicated customer thread ledger. Legacy tickets remain administrator-only. */
final class SparkSprint_Support_Conversations {
    const META = '_ss_customer_support_thread_v1';
    const CREATE = 'ss_support_create_customer';
    const REPLY = 'ss_support_reply_customer';
    const ADMIN = 'ss_support_record_response';
    const MAX_EVENTS = 80;
    const MAX_MESSAGE = 2500;

    public static function boot() {
        add_action('admin_post_'.self::CREATE,array(__CLASS__,'create_action'));
        add_action('admin_post_'.self::REPLY,array(__CLASS__,'reply_action'));
        add_action('admin_post_'.self::ADMIN,array(__CLASS__,'admin_action'));
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('sparksprint_portal_dashboard',array(__CLASS__,'portal'));
        add_shortcode('sparksprint_customer_support',array(__CLASS__,'shortcode'));
        add_action('wp_enqueue_scripts',array(__CLASS__,'style'));
        add_action('template_redirect',array(__CLASS__,'private_headers'),0);
    }
    public static function style() {
        wp_enqueue_style('sparksprint-support-conversations',plugin_dir_url(__FILE__).'assets/conversations.css',array(),SparkSprint_Support::VERSION);
    }
    public static function private_headers() {
        if(is_user_logged_in()) {
            if(!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
            nocache_headers();
        }
    }
    private static function customer_id() {
        if(!is_user_logged_in()||current_user_can('manage_options')||!in_array('sparksprint_customer',(array)wp_get_current_user()->roles,true)
            ||!is_callable(array('SparkSprint_Customers','current_business_id'))) return 0;
        return (int)SparkSprint_Customers::current_business_id();
    }
    private static function business_current($business,$owner) {
        if(!is_callable(array('SparkSprint_Customers','exact_assigned_user'))) return false;
        $post=get_post($business);
        return $post&&$post->post_type===SparkSprint_Customers::POST_TYPE
            &&in_array($post->post_status,array('publish','private'),true)&&$post->post_password===''
            &&SparkSprint_Customers::exact_assigned_user($business)===$owner;
    }
    private static function post_value($key) {return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    private static function positive($value) {
        if(is_int($value)) return $value>0?$value:0;
        if(!is_string($value)||!preg_match('/^[1-9][0-9]*$/D',$value)) return 0;
        $id=filter_var($value,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));
        return $id===false?0:$id;
    }
    private static function bounded_text($value,$max,$multiline=false) {
        if(!is_string($value)) return null;
        $text=$multiline?sanitize_textarea_field($value):sanitize_text_field($value);
        if(!preg_match('/^.{0,'.$max.'}$/usD',$text)) return null;
        return $text;
    }
    private static function utc() {return gmdate('Y-m-d H:i:s');}
    private static function valid_time($time) {
        if(!is_string($time)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',$time)) return false;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$time,new DateTimeZone('UTC'));
        return $date&&$date->format('Y-m-d H:i:s')===$time;
    }
    /** Private row presence never converts an old ticket into a shared thread. */
    public static function has_ledger($id) {return count(get_post_meta($id,self::META,false))!==0;}
    private static function ledger($id) {
        if(!is_int($id)||$id<1) return null;
        $post=get_post($id);$rows=get_post_meta($id,self::META,false);
        if(!$post||$post->post_type!==SparkSprint_Support::POST_TYPE||$post->post_status!=='private'||$post->post_password!==''
            ||count($rows)!==1||!is_array($rows[0])) return null;
        $r=$rows[0];
        if(!is_int($r['business']??null)||$r['business']<1||(int)$post->post_parent!==$r['business']
            ||!is_int($r['owner']??null)||$r['owner']<1||!is_string($r['subject']??null)||trim($r['subject'])===''
            ||self::bounded_text($r['subject'],160)!==$r['subject']||!is_int($r['version']??null)
            ||!is_array($r['events']??null)||count($r['events'])!==$r['version']||$r['version']<1||$r['version']>self::MAX_EVENTS
            ||!is_string($r['status']??null)||!isset(SparkSprint_Support::status_options()[$r['status']])
            ||!is_string($r['severity']??null)||!isset(SparkSprint_Support::severity_options()[$r['severity']])) return null;
        if(isset($r['sla'])&&!SparkSprint_Support_SLA::valid_snapshot($r['sla'])) return null;
        if(array_keys($r['events'])!==range(0,$r['version']-1)) return null;
        $last_time='';
        foreach($r['events'] as $i=>$e) {
            if(!is_array($e)||($e['sequence']??null)!==$i+1||!is_int($e['actor']??null)||$e['actor']<1
                ||!in_array($e['role']??'',array('customer','support'),true)||!self::valid_time($e['at']??null)
                ||$e['at']<$last_time||!is_string($e['message']??null)||self::bounded_text($e['message'],self::MAX_MESSAGE,true)!==$e['message']
                ||!is_string($e['status']??null)||!isset(SparkSprint_Support::status_options()[$e['status']])
                ||!is_string($e['severity']??null)||!isset(SparkSprint_Support::severity_options()[$e['severity']])) return null;
            if($e['role']==='customer'&&($e['actor']!==$r['owner']||trim($e['message'])==='')) return null;
            if($i===0&&($e['role']!=='customer'||$e['status']!=='new')) return null;
            $last_time=$e['at'];
        }
        $last=end($r['events']);
        return $last['status']===$r['status']&&$last['severity']===$r['severity']?$r:null;
    }
    private static function can_customer($record) {
        $id=self::customer_id();
        return $id&&is_array($record)&&$record['business']===$id&&$record['owner']===(int)get_current_user_id()&&self::business_current($id,$record['owner']);
    }
    /** Authorized read API for the current exact owner or administrator. */
    public static function read($id) {
        $record=self::ledger($id);
        if(!$record) return null;
        return current_user_can('manage_options')||self::can_customer($record)?$record:null;
    }
    public static function create($subject,$message,$severity) {
        $business=self::customer_id();$owner=(int)get_current_user_id();
        $subject=self::bounded_text($subject,160);$message=self::bounded_text($message,self::MAX_MESSAGE,true);
        if(!$business||!self::business_current($business,$owner)||$subject===null||trim($subject)===''||$message===null||trim($message)===''
            ||!is_string($severity)||!isset(SparkSprint_Support::severity_options()[$severity])) return 0;
        $id=wp_insert_post(wp_slash(array('post_type'=>SparkSprint_Support::POST_TYPE,'post_status'=>'private','post_title'=>$subject,
            'post_parent'=>$business,'post_author'=>$owner)),true);
        if(is_wp_error($id)||!$id) return 0;
        $record=array('business'=>$business,'owner'=>$owner,'subject'=>$subject,'version'=>1,'status'=>'new','severity'=>$severity,
            'sla'=>SparkSprint_Support_SLA::snapshot($severity),
            'events'=>array(array('sequence'=>1,'actor'=>$owner,'role'=>'customer','at'=>self::utc(),'message'=>$message,'status'=>'new','severity'=>$severity)));
        if(!add_post_meta($id,self::META,wp_slash($record),true)) {
            wp_delete_post($id,true); // Only the newly created, otherwise orphaned post.
            return 0;
        }
        return (int)$id;
    }
    /** One complete ledger compare prevents stale replies, status races and message overwrite. */
    private static function append($id,$old,$role,$message,$status,$severity) {
        if($old['version']>=self::MAX_EVENTS) return false;
        $next=$old;$next['version']++;$next['status']=$status;$next['severity']=$severity;
        $at=self::utc();$prior=end($old['events']);
        if($at<$prior['at']) return false; // Server clock moved backwards; no fictitious chronology.
        $next['events'][]=array('sequence'=>$next['version'],'actor'=>(int)get_current_user_id(),'role'=>$role,'at'=>$at,
            'message'=>$message,'status'=>$status,'severity'=>$severity);
        return (bool)update_post_meta($id,self::META,wp_slash($next),$old);
    }
    public static function reply($id,$version,$message) {
        $old=self::ledger($id);$message=self::bounded_text($message,self::MAX_MESSAGE,true);
        if(!self::can_customer($old)||$old['version']!==$version||$old['status']==='closed'||$message===null||trim($message)==='') return false;
        $next_status=in_array($old['status'],array('waiting','resolved'),true)?'open':$old['status'];
        return self::append($id,$old,'customer',$message,$next_status,$old['severity']);
    }
    public static function support_reply($id,$version,$message,$status,$severity) {
        if(!current_user_can('manage_options')) return false;
        $old=self::ledger($id);$message=self::bounded_text($message,self::MAX_MESSAGE,true);
        if(!$old||$old['version']!==$version||$message===null||!is_string($status)||!isset(SparkSprint_Support::status_options()[$status])
            ||!is_string($severity)||!isset(SparkSprint_Support::severity_options()[$severity])
            ||(trim($message)===''&&$status===$old['status']&&$severity===$old['severity'])) return false;
        return self::append($id,$old,'support',$message,$status,$severity);
    }
    /** Measured support evidence, not an SLA or external delivery receipt. */
    public static function response_evidence($record) {
        $first=null;$created=$record['events'][0]['at'];$count=0;
        foreach($record['events'] as $e) if($e['role']==='support'&&trim($e['message'])!=='') {
            $first=$first??$e['at'];$count++;
        }
        return array('created'=>$created,'first_response'=>$first,
            'elapsed_seconds'=>$first===null?null:strtotime($first.' UTC')-strtotime($created.' UTC'),
            'support_replies'=>$count);
    }
    private static function bad() {wp_die('Support request not saved. Reload your own workspace and try again.','',array('response'=>400));}
    private static function return_customer($id) {wp_safe_redirect(home_url('/?ss_portal=1&ss_support_ticket='.$id.'#ss-portal-support'),303);exit;}
    public static function create_action() {
        $business=self::customer_id();
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!$business||!wp_verify_nonce(self::post_value('ss_support_nonce'),self::CREATE.'_'.$business)) self::bad();
        $id=self::create(self::post_value('subject'),self::post_value('message'),self::post_value('severity'));
        if(!$id) self::bad();
        self::return_customer($id);
    }
    public static function reply_action() {
        $id=self::positive(self::post_value('ticket'));$version=self::positive(self::post_value('version'));
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!$id||!$version||!self::customer_id()
            ||!wp_verify_nonce(self::post_value('ss_support_nonce'),self::REPLY.'_'.$id.'_'.$version)
            ||!self::reply($id,$version,self::post_value('message'))) self::bad();
        self::return_customer($id);
    }
    public static function admin_action() {
        $id=self::positive(self::post_value('ticket'));$version=self::positive(self::post_value('version'));
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_options')||!$id||!$version
            ||!wp_verify_nonce(self::post_value('ss_support_nonce'),self::ADMIN.'_'.$id.'_'.$version)
            ||!self::support_reply($id,$version,self::post_value('message'),self::post_value('status'),self::post_value('severity'))) self::bad();
        wp_safe_redirect(admin_url('admin.php?page=ss-support-conversations&ticket='.$id),303);exit;
    }
    private static function options($options,$selected) {
        foreach($options as $key=>$label) printf('<option value="%s" %s>%s</option>',esc_attr($key),selected($selected,$key,false),esc_html($label));
    }
    private static function message_field($required=true) {
        echo '<label>Message (plain text)<textarea name="message" maxlength="'.self::MAX_MESSAGE.'" rows="5" '.($required?'required':'').'></textarea></label>';
    }
    private static function history($record) {
        $ev=self::response_evidence($record);
        echo '<dl class="ss-support-evidence"><div><dt>Opened (UTC)</dt><dd>'.esc_html($ev['created']).'</dd></div><div><dt>First support reply (UTC)</dt><dd>'.esc_html($ev['first_response']??'No reply yet').'</dd></div><div><dt>Time to first reply</dt><dd>'.esc_html($ev['elapsed_seconds']===null?'Not measured yet':number_format($ev['elapsed_seconds']/60,1).' minutes').'</dd></div><div><dt>Support replies</dt><dd>'.esc_html((string)$ev['support_replies']).'</dd></div></dl>';
        SparkSprint_Support_SLA::render($record,$ev);
        echo '<ol class="ss-support-history">';
        foreach($record['events'] as $event) {
            printf('<li><strong>%s</strong> <small>%s UTC · %s · %s priority</small>',esc_html($event['role']==='customer'?'Customer':'SparkSprint support'),esc_html($event['at']),
                esc_html(SparkSprint_Support::status_options()[$event['status']]),esc_html(SparkSprint_Support::severity_options()[$event['severity']]));
            if(trim($event['message'])!=='') printf('<p>%s</p>',nl2br(esc_html($event['message'])));
            else echo '<p>Status or priority updated (no reply text).</p>';
            echo '</li>';
        }
        echo '</ol>';
    }
    private static function link($id,$admin=false) {
        return $admin?admin_url('admin.php?page=ss-support-conversations&ticket='.$id):home_url('/?ss_portal=1&ss_support_ticket='.$id.'#ss-portal-support');
    }
    private static function detail($id,$record,$admin=false) {
        printf('<article class="ss-support-thread"><h3>%s</h3><p>Ticket status: %s · Priority: %s</p>',esc_html($record['subject']),esc_html(SparkSprint_Support::status_options()[$record['status']]),esc_html(SparkSprint_Support::severity_options()[$record['severity']]));
        self::history($record);
        if($record['version']>=self::MAX_EVENTS) {echo '<p>Conversation limit reached. Open a follow-up ticket or contact your administrator.</p></article>';return;}
        if($admin||$record['status']!=='closed') {
            $act=$admin?self::ADMIN:self::REPLY;
            printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="ticket" value="%d"><input type="hidden" name="version" value="%d">',esc_url(admin_url('admin-post.php')),esc_attr($act),$id,$record['version']);
            wp_nonce_field($act.'_'.$id.'_'.$record['version'],'ss_support_nonce');
            self::message_field(!$admin);
            if($admin) {
                echo '<label>Status<select name="status">';self::options(SparkSprint_Support::status_options(),$record['status']);echo '</select></label><label>Priority<select name="severity">';
                self::options(SparkSprint_Support::severity_options(),$record['severity']);echo '</select></label>';
            }
            printf('<button type="submit">%s</button></form>',esc_html($admin?'Record support response':'Add private reply'));
        } else echo '<p>This ticket is closed. Open a new ticket for further help.</p>';
        echo '</article>';
    }
    private static function selected_ticket($field) {return self::positive(isset($_GET[$field])&&is_string($_GET[$field])?wp_unslash($_GET[$field]):'');}
    private static function list_threads($admin=false) {
        $page=max(1,min(200,self::selected_ticket('ss_support_page')));
        $args=array('post_type'=>SparkSprint_Support::POST_TYPE,'post_status'=>'private','posts_per_page'=>26,'offset'=>($page-1)*25,
            'orderby'=>'date','order'=>'DESC','fields'=>'ids','no_found_rows'=>true,'meta_key'=>self::META);
        if(!$admin) $args['post_parent']=self::customer_id();
        $ids=get_posts($args);$more=count($ids)>25;$ids=array_slice($ids,0,25);$count=0;
        echo '<ul class="ss-support-list">';
        foreach($ids as $id) {
            $record=self::read((int)$id);
            if(!$record) continue;
            ++$count;printf('<li><a href="%s">%s</a><span>%s · %s</span></li>',esc_url(self::link($id,$admin)),esc_html($record['subject']),
                esc_html(SparkSprint_Support::status_options()[$record['status']]),esc_html(SparkSprint_Support::severity_options()[$record['severity']]));
        }
        echo '</ul>';
        if(!$count) echo '<p>No customer conversations available.</p>';
        else echo '<p>Showing up to 25 recent ticket records on this page.</p>';
        $base=$admin?admin_url('admin.php?page=ss-support-conversations'):home_url('/?ss_portal=1#ss-portal-support');
        echo '<p class="ss-support-pagination">';
        if($page>1) printf('<a href="%s">Previous tickets</a> ',esc_url(add_query_arg('ss_support_page',$page-1,$base)));
        if($more&&$page<200) printf('<a href="%s">Next tickets</a>',esc_url(add_query_arg('ss_support_page',$page+1,$base)));
        echo '</p>';
    }
    public static function shortcode() {
        $business=self::customer_id();
        if(!$business) return '';
        ob_start();
        echo '<div class="ss-support-workspace"><h2>Your private support</h2><p>Messages stay in this workspace. No email or SMS is sent. Do not include credentials, payment details or health records.</p>';
        $id=self::selected_ticket('ss_support_ticket');$r=$id?self::read($id):null;
        if($r&&self::can_customer($r)) self::detail($id,$r);
        self::list_threads();
        printf('<h3>Open a support ticket</h3><form method="post" action="%s"><input type="hidden" name="action" value="%s">',esc_url(admin_url('admin-post.php')),esc_attr(self::CREATE));
        wp_nonce_field(self::CREATE.'_'.$business,'ss_support_nonce');
        echo '<label>Subject<input name="subject" maxlength="160" required></label><label>Priority<select name="severity">';
        self::options(SparkSprint_Support::severity_options(),'normal');echo '</select></label>';
        self::message_field();echo '<button type="submit">Create private ticket</button></form></div>';
        return ob_get_clean();
    }
    public static function portal($role) {
        if($role!=='customer'||!self::customer_id()) return;
        echo '<section id="ss-portal-support" class="ss-portal__card ss-portal__workspace-card" aria-label="Customer support">'.self::shortcode().'</section>';
    }
    public static function menu() {add_submenu_page('edit.php?post_type='.SparkSprint_Support::POST_TYPE,'Customer conversations','Customer conversations','manage_options','ss-support-conversations',array(__CLASS__,'admin_page'));}
    public static function admin_page() {
        if(!current_user_can('manage_options')) return;
        echo '<div class="wrap ss-support-workspace"><h1>Private customer conversations</h1>';
        printf('<p><a href="%s">Response targets</a> · <a href="%s">Internal knowledge base</a></p>',esc_url(admin_url('admin.php?page=ss-support-sla')),esc_url(admin_url('edit.php?post_type='.SparkSprint_Support_Knowledge::TYPE)));
        $id=self::selected_ticket('ticket');$r=$id?self::read($id):null;
        if($r) {
            printf('<p>Business record #%d. %s</p>',$r['business'],self::business_current($r['business'],$r['owner'])?'Current original owner mapping intact.':'Original owner mapping changed; customer access revoked.');
            self::detail($id,$r,true);
        }
        self::list_threads(true);SparkSprint_Support_Knowledge::render_reference();echo '</div>';
    }
}
