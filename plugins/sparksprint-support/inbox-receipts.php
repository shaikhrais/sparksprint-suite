<?php
defined('ABSPATH') || exit;

/** Administrator-recorded external receipt metadata attached to a canonical support ticket.
 * No inbox connection, raw messages, customer contact details or outbound transport. */
final class SparkSprint_Support_Inbox_Receipts {
    const META='_ss_support_inbox_receipts_v1';
    const ACTION='ss_support_record_inbox_receipt';
    const PAGE='ss-support-inbox-receipts';
    const LIMIT=40;
    const INDEX_PREFIX='_ss_support_receipt_seen_';

    public static function boot() {
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_'.self::ACTION,array(__CLASS__,'save_action'));
    }
    public static function channels() {
        return array('email'=>'Email','website'=>'Website form','phone'=>'Phone call log','sms'=>'SMS receipt',
            'whatsapp'=>'WhatsApp receipt','social_message'=>'Social message receipt','social_comment'=>'Social comment receipt');
    }
    /** Explicit provider/channel pairs, documentation labels only. */
    public static function providers() {
        return array(
            'gmail'=>array('Gmail',array('email')),'outlook'=>array('Outlook',array('email')),
            'hostinger_mail'=>array('Hostinger Mail',array('email')),'other_mail'=>array('Other authorized mail',array('email')),
            'wordpress_form'=>array('Website form',array('website')),'phone_log'=>array('Authorized phone log',array('phone')),
            'twilio'=>array('Twilio',array('sms','phone','whatsapp')),'other_sms'=>array('Other authorized SMS',array('sms')),
            'whatsapp_business'=>array('WhatsApp Business',array('whatsapp')),
            'facebook'=>array('Facebook',array('social_message','social_comment')),
            'instagram'=>array('Instagram',array('social_message','social_comment')),
            'linkedin'=>array('LinkedIn',array('social_message','social_comment')),
            'tiktok'=>array('TikTok',array('social_message','social_comment')),
            'x'=>array('X',array('social_message','social_comment')),
            'threads'=>array('Threads',array('social_message','social_comment')),
            'youtube'=>array('YouTube',array('social_comment')),
            'pinterest'=>array('Pinterest',array('social_message','social_comment')));
    }
    private static function admin() {return current_user_can('manage_options');}
    private static function positive($v) {
        if(is_int($v))return $v>0?$v:0;
        if(!is_string($v)||!preg_match('/^[1-9][0-9]*$/D',$v))return 0;
        $id=filter_var($v,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));
        return $id===false?0:$id;
    }
    private static function reference($v,$max) {
        // Opaque business/receipt IDs only. No raw Message-ID containing email
        // address, customer contact details, URLs, credentials or free text.
        if(!is_string($v)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,'.($max-1).'}$/D',$v))return null;
        if(preg_match('/^(?:EAAB|ya29\.|ghp_|github_pat_|sk-|eyJ|Bearer|password|token|secret|https?:)/i',$v))return null;
        return $v;
    }
    private static function parse_time($v) {
        if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D',$v))return null;
        $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$v,new DateTimeZone('UTC'));
        return $d&&$d->format('Y-m-d\TH:i')===$v?$d:null;
    }
    private static function stored_time($v) {
        if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$v))return null;
        $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$v,new DateTimeZone('UTC'));
        return $d&&$d->format('Y-m-d H:i:s')===$v?$d:null;
    }
    public static function normalize($in,$now=null) {
        if(!is_array($in))return null;
        $keys=array_keys($in);sort($keys);
        if($keys!==array('account_ref','channel','evidence_ref','provider','receipt_ref','received_utc'))return null;
        $provider=$in['provider']??null;$channel=$in['channel']??null;
        if(!is_string($provider)||!is_string($channel)||!isset(self::providers()[$provider],self::channels()[$channel])
            ||!in_array($channel,self::providers()[$provider][1],true))return null;
        $account=self::reference($in['account_ref']??null,100);$receipt=self::reference($in['receipt_ref']??null,160);
        $evidence=self::reference($in['evidence_ref']??null,160);$date=self::parse_time($in['received_utc']??null);
        $now=$now??time();
        if($account===null||$receipt===null||$evidence===null||!$date||!is_int($now)||$date->getTimestamp()>$now)return null;
        return array('channel'=>$channel,'provider'=>$provider,'account_ref'=>$account,'receipt_ref'=>$receipt,
            'received_utc'=>$date->format('Y-m-d H:i:s'),'evidence_ref'=>$evidence);
    }
    private static function ticket($id) {
        if(!self::admin()||!is_int($id)||$id<1)return null;
        $r=SparkSprint_Support_Conversations::read($id);
        return is_array($r)&&is_int($r['business']??null)&&is_int($r['owner']??null)&&is_int($r['version']??null)?$r:null;
    }
    private static function owner_current($record) {
        if(!is_array($record)||!is_callable(array('SparkSprint_Customers','exact_assigned_user'))||!is_callable(array('SparkSprint_Customers','assigned_ids')))return false;
        $bid=$record['business'];$uid=$record['owner'];$p=get_post($bid);
        if(!$p||$p->post_type!==SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,array('private','publish'),true)||$p->post_password!==''
            ||SparkSprint_Customers::exact_assigned_user($bid)!==$uid||!SparkSprint_Customers::eligible_user($uid)
            ||!SparkSprint_Customers::valid_status(get_post_meta($bid,SparkSprint_Customers::STATUS_META,true)))return false;
        $ids=SparkSprint_Customers::assigned_ids($uid,array('publish','private'),2);$user=get_user_by('id',$uid);
        return count($ids)===1&&(int)$ids[0]===$bid&&$user&&in_array('sparksprint_customer',(array)$user->roles,true)&&!user_can($user,'manage_options');
    }
    /** Deduplication scope is the exact provider account and receipt ID, not ticket,
     * customer, or channel label. Different channels cannot replay the same ID. */
    public static function dedupe_key($e) {
        return hash('sha256',wp_json_encode(array('provider'=>$e['provider'],'account'=>$e['account_ref'],'receipt'=>$e['receipt_ref'])));
    }
    private static function index($digest) {return self::INDEX_PREFIX.$digest;}
    /** Native options key uniqueness, without an upsert that could overwrite another ticket's claim. */
    private static function reserve($key,$value) {
        global $wpdb;
        $ok=$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s)",$key,(string)$value,'no'));
        if($ok!==1)return false;
        wp_cache_delete($key,'options');wp_cache_delete('notoptions','options');
        return true;
    }
    private static function index_value($key) {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key));
    }
    private static function fingerprint($e) {return hash('sha256',wp_json_encode($e));}
    private static function validate_event($e,$ticket,$record,$sequence) {
        $keys=array('ticket','business','owner','sequence','ticket_version','channel','provider','account_ref','receipt_ref','received_utc',
            'evidence_ref','actor','recorded_utc','receipt_digest','fingerprint');
        if(!is_array($e)||array_keys($e)!==$keys||$e['ticket']!==$ticket||$e['business']!==$record['business']||$e['owner']!==$record['owner']
            ||$e['sequence']!==$sequence||!is_int($e['ticket_version'])||$e['ticket_version']<1||$e['ticket_version']>$record['version']
            ||!is_int($e['actor'])||$e['actor']<1)return false;
        $received=self::stored_time($e['received_utc']);$recorded=self::stored_time($e['recorded_utc']);
        if(!$received||!$recorded||$received>$recorded)return false;
        $in=array('channel'=>$e['channel'],'provider'=>$e['provider'],'account_ref'=>$e['account_ref'],'receipt_ref'=>$e['receipt_ref'],
            'received_utc'=>$received->format('Y-m-d\TH:i'),'evidence_ref'=>$e['evidence_ref']);
        $normalized=self::normalize($in,$recorded->getTimestamp());
        if(!$normalized||$normalized['received_utc']!==$e['received_utc']||$e['receipt_digest']!==self::dedupe_key($normalized)
            ||(string)self::index_value(self::index($e['receipt_digest']))!==(string)$ticket)return false;
        $fp=$e['fingerprint'];unset($e['fingerprint']);
        return is_string($fp)&&hash_equals(self::fingerprint($e),$fp);
    }
    private static function receipts($id,$record) {
        $rows=get_post_meta($id,self::META,false);
        if(!$rows)return array();
        if(count($rows)!==1||!is_array($rows[0])||!count($rows[0])||count($rows[0])>self::LIMIT
            ||array_keys($rows[0])!==range(0,count($rows[0])-1))return null;
        $seen=array();$last='';
        foreach($rows[0] as $i=>$event){
            if(!self::validate_event($event,$id,$record,$i+1)||$event['recorded_utc']<$last||isset($seen[$event['receipt_digest']]))return null;
            $seen[$event['receipt_digest']]=true;$last=$event['recorded_utc'];
        }
        return $rows[0];
    }
    public static function read($id) {
        $record=self::ticket($id);if(!$record)return null;
        $rows=self::receipts($id,$record);
        if($rows===null)return null;
        return array('ticket'=>$id,'business'=>$record['business'],'owner'=>$record['owner'],'ticket_version'=>$record['version'],
            'mapping_current'=>self::owner_current($record),'receipts'=>$rows,'receipt_revision'=>count($rows));
    }
    public static function record($id,$ticket_version,$receipt_revision,$input,$confirm) {
        if(!self::admin()||!is_int($id)||$id<1||!is_int($ticket_version)||!is_int($receipt_revision)||$receipt_revision<0||$confirm!==true)return false;
        $fields=self::normalize($input);
        if(!$fields)return false;
        $lock='_ss_support_receipt_lock_'.$id;
        if(!self::reserve($lock,'1'))return false;
        $reserved=false;$index='';
        try{
            $record=self::ticket($id);
            if(!$record||!self::owner_current($record)||$record['version']!==$ticket_version)return false;
            $prior=self::receipts($id,$record);
            if($prior===null||count($prior)!==$receipt_revision||count($prior)>=self::LIMIT)return false;
            $digest=self::dedupe_key($fields);$index=self::index($digest);
            // Atomic unique option key protects duplicates across different tickets.
            if(!self::reserve($index,(string)$id))return false;
            $reserved=true;
            $stamp=gmdate('Y-m-d H:i:s');
            if($prior&&$stamp<end($prior)['recorded_utc'])return false;
            $event=array_merge(array('ticket'=>$id,'business'=>$record['business'],'owner'=>$record['owner'],'sequence'=>$receipt_revision+1,
                'ticket_version'=>$ticket_version),$fields,array('actor'=>(int)get_current_user_id(),'recorded_utc'=>$stamp,'receipt_digest'=>$digest));
            $event['fingerprint']=self::fingerprint($event);
            // Validate exact association a second time before recording; no ticket body or status is written.
            $current=self::ticket($id);
            if(!$current||$current['version']!==$ticket_version||$current['owner']!==$record['owner']||$current['business']!==$record['business']
                ||!self::owner_current($current)||!self::validate_event($event,$id,$current,$receipt_revision+1))return false;
            $next=$prior;$next[]=$event;
            if(!$prior)$saved=add_post_meta($id,self::META,wp_slash($next),true);
            else $saved=update_post_meta($id,self::META,wp_slash($next),$prior);
            if(!$saved)return false;
            $reserved=false; // Keep the immutable deduplication marker with the receipt.
            return true;
        }finally{
            if($reserved&&(string)self::index_value($index)===(string)$id)delete_option($index);
            delete_option($lock);
        }
    }
    private static function value($key) {return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    public static function save_action() {
        $id=self::positive(self::value('ticket'));$version=self::positive(self::value('ticket_version'));$r=self::value('receipt_revision');
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::admin()||!$id||!$version||!preg_match('/^(?:0|[1-9][0-9]{0,3})$/D',$r)
            ||!wp_verify_nonce(self::value('receipt_nonce'),self::ACTION.'_'.$id.'_'.$version.'_'.$r))
            wp_die('Receipt evidence not saved. Reload the exact ticket.','',array('response'=>403));
        $input=array();
        foreach(array('channel','provider','account_ref','receipt_ref','received_utc','evidence_ref') as $k)$input[$k]=self::value($k);
        if(!self::record($id,$version,(int)$r,$input,self::value('confirm')==='1'))wp_die('Receipt evidence not saved. Check the exact current owner, identifiers, date, duplicate and revision.','',array('response'=>400));
        wp_safe_redirect(admin_url('edit.php?post_type='.SparkSprint_Support::POST_TYPE.'&page='.self::PAGE.'&ticket='.$id.'&saved=1'),303);exit;
    }
    public static function menu() {
        add_submenu_page('edit.php?post_type='.SparkSprint_Support::POST_TYPE,'Manual inbox receipts','Manual inbox receipts','manage_options',self::PAGE,array(__CLASS__,'page'));
    }
    public static function page() {
        if(!self::admin())return;
        echo '<div class="wrap"><h1>Manual support inbox receipts</h1><p>Record the evidence of an already received external item against an existing private customer ticket. This does not connect any inbox, retrieve messages, copy message bodies, create a ticket, record a support reply or send anything.</p>';
        echo '<form method="get"><input type="hidden" name="post_type" value="'.esc_attr(SparkSprint_Support::POST_TYPE).'"><input type="hidden" name="page" value="'.esc_attr(self::PAGE).'"><label>Existing support ticket ID <input type="number" name="ticket" min="1" required></label><button class="button" type="submit">Open exact ticket</button></form>';
        $id=self::positive(isset($_GET['ticket'])&&is_string($_GET['ticket'])?wp_unslash($_GET['ticket']):'');
        if(!$id){echo '</div>';return;}
        $view=self::read($id);
        if(!$view){echo '<p>Ticket or receipt ledger unavailable. No records were changed.</p></div>';return;}
        printf('<p>Existing ticket #%d · business #%d · %s. <a href="%s">Open canonical support conversation</a>.</p>',$id,$view['business'],
            esc_html($view['mapping_current']?'Original customer mapping is current':'Owner mapping changed; historical receipts are retained but no new evidence may be recorded'),
            esc_url(admin_url('admin.php?page=ss-support-conversations&ticket='.$id)));
        if(isset($_GET['saved'])&&$_GET['saved']==='1')echo '<p>Receipt evidence saved on this ticket.</p>';
        if($view['receipts']){
            echo '<h2>Recorded receipt evidence (administrator only)</h2><table class="widefat striped"><thead><tr><th>Channel / provider</th><th>Exact business account</th><th>Receipt reference</th><th>Received UTC</th><th>Evidence reference</th><th>Recorded UTC / staff</th><th>Fingerprint</th></tr></thead><tbody>';
            foreach($view['receipts'] as $e)printf('<tr><td>%s / %s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s · #%d</td><td><code>%s</code></td></tr>',
                esc_html(self::channels()[$e['channel']]),esc_html(self::providers()[$e['provider']][0]),esc_html($e['account_ref']),esc_html($e['receipt_ref']),
                esc_html($e['received_utc']),esc_html($e['evidence_ref']),esc_html($e['recorded_utc']),$e['actor'],esc_html($e['fingerprint']));
            echo '</tbody></table>';
        }else echo '<p>No manually recorded inbox receipts.</p>';
        if(!$view['mapping_current']||$view['receipt_revision']>=self::LIMIT){echo '<p>New receipt evidence is unavailable for this ticket. Retain existing history.</p></div>';return;}
        printf('<h2>Record actual receipt</h2><form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="ticket" value="%d"><input type="hidden" name="ticket_version" value="%d"><input type="hidden" name="receipt_revision" value="%d">',esc_url(admin_url('admin-post.php')),esc_attr(self::ACTION),$id,$view['ticket_version'],$view['receipt_revision']);
        wp_nonce_field(self::ACTION.'_'.$id.'_'.$view['ticket_version'].'_'.$view['receipt_revision'],'receipt_nonce');
        echo '<p><label>Received channel <select name="channel" required>';
        foreach(self::channels() as $k=>$label)printf('<option value="%s">%s</option>',esc_attr($k),esc_html($label));
        echo '</select></label></p><p><label>Provider <select name="provider" required>';
        foreach(self::providers() as $k=>$p)printf('<option value="%s">%s (%s)</option>',esc_attr($k),esc_html($p[0]),esc_html(implode(', ',$p[1])));
        echo '</select></label></p><p>Use bounded non-secret opaque identifiers only. For an original external receipt ID containing personal information, use an independently recorded internal opaque reference to the securely held evidence. Do not paste addresses, phone numbers, raw messages or credentials.</p>';
        foreach(array('account_ref'=>array('Exact authorized business account identifier',100),'receipt_ref'=>array('Exact opaque receipt identifier',160),'evidence_ref'=>array('Actual internal evidence reference',160)) as $k=>$f)
            printf('<p><label>%s <input type="text" name="%s" maxlength="%d" required></label></p>',esc_html($f[0]),esc_attr($k),$f[1]);
        echo '<p><label>Actual received date/time (UTC, minute precision, converted from verified evidence) <input type="datetime-local" name="received_utc" required></label></p><p><label><input type="checkbox" name="confirm" value="1" required> I manually checked this actual receipt belongs to the exact current customer owner, account and existing support ticket. I am recording evidence only, not importing or sending a message.</label></p><button class="button button-primary" type="submit">Record manual receipt evidence</button></form></div>';
    }
}
