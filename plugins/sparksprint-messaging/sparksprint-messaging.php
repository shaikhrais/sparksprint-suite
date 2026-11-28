<?php
/**
 * Plugin Name: SparkSprint Messaging
 * Description: Independent private SMS and WhatsApp consent, template, and dry-run workspace. No live sends.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;

interface SparkSprint_Messaging_Transport {
    public function evaluate($channel,$template);
}
final class SparkSprint_Messaging_Dry_Run implements SparkSprint_Messaging_Transport {
    public function evaluate($channel,$template) {
        // A simulation only. No credentials, SDK, network, message ID or provider-side status.
        if (!in_array($channel,array('sms','whatsapp'),true) || !is_array($template) || ($template['channel'] ?? '')!==$channel) return 'blocked';
        if ($channel==='whatsapp' && !SparkSprint_Messaging::valid_content_sid($template['sid'] ?? '')) return 'blocked';
        return 'dry_run_passed';
    }
}

final class SparkSprint_Messaging {
    const CONSENT='ss_msg_consent';
    const OPTOUT='ss_msg_optout';
    const TEMPLATE='ss_msg_template';
    const QUEUE='ss_msg_queue';
    const SETTINGS='ss_msg_readiness';
    const PAGE='ss-messaging';

    public static function boot() {
        add_action('init',array(__CLASS__,'register'));
        add_action('admin_menu',array(__CLASS__,'menu'));
        foreach(array('consent','optout','template','template_review','queue','queue_approve','dry_run','settings') as $action) {
            add_action('admin_post_ss_msg_'.$action,array(__CLASS__,$action));
        }
    }
    public static function register() {
        foreach(array(self::CONSENT,self::OPTOUT,self::TEMPLATE,self::QUEUE) as $type) {
            register_post_type($type,array(
                'public'=>false,'publicly_queryable'=>false,'exclude_from_search'=>true,'show_ui'=>false,
                'show_in_rest'=>false,'show_in_nav_menus'=>false,'has_archive'=>false,'rewrite'=>false,'query_var'=>false,'can_export'=>false,
                'capabilities'=>array_fill_keys(array('edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts','read'),'manage_options'),
                'map_meta_cap'=>false,'supports'=>array('title'),'delete_with_user'=>false
            ));
        }
    }
    public static function menu() {
        add_menu_page('SparkSprint Messaging','Messaging','manage_options',self::PAGE,array(__CLASS__,'screen'),'dashicons-format-chat',66);
    }
    public static function channels() { return array('sms'=>'SMS','whatsapp'=>'WhatsApp'); }
    public static function purposes() { return array('service_response'=>'Service inquiry or requested response','account_update'=>'Account/service update','marketing'=>'Marketing'); }
    public static function flags() { return array('account'=>'Twilio account reviewed','sms_sender'=>'SMS sender reviewed','whatsapp_sender'=>'WhatsApp Business sender reviewed','policy'=>'Applicable consent, privacy and sender identification requirements reviewed','optouts'=>'Channel opt-out handling plan and suppression synchronization reviewed','callbacks'=>'Signed inbound/status callback plan reviewed','test_plan'=>'Isolated test plan approved'); }
    private static function input($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : ''; }
    private static function line($key,$length) { return wp_html_excerpt(sanitize_text_field(self::input($key)),$length,''); }
    private static function body($key,$length) {
        $text=self::input($key);
        return strlen($text)<=$length && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text) ? trim(wp_check_invalid_utf8(str_replace(array("\r\n","\r"),"\n",$text))) : '';
    }
    private static function guard($action) {
        if (!current_user_can('manage_options')) wp_die('Access denied.','',array('response'=>403));
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') wp_die('POST required.','',array('response'=>405));
        check_admin_referer('ss_msg_'.$action);
    }
    private static function back($code) { wp_safe_redirect(add_query_arg(array('page'=>self::PAGE,'result'=>$code),admin_url('admin.php')),303); exit; }
    public static function normalized_number($raw) {
        if (!is_string($raw) || strlen($raw)>60 || !preg_match('/^\+[0-9 ()-]+$/D',trim($raw))) return '';
        $number=str_replace(array(' ','(',')','-'),' ',trim($raw));
        $number=str_replace(' ','',$number);
        return preg_match('/^\+[1-9][0-9]{7,14}$/D',$number) ? $number : '';
    }
    public static function recipient_key($number) { return hash('sha256',$number); }
    public static function reference($raw) { return is_string($raw) && preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$raw) ? strtolower($raw) : ''; }
    public static function valid_content_sid($sid) { return is_string($sid) && preg_match('/^HX[a-fA-F0-9]{32}$/D',$sid)===1; }
    public static function valid_date($date) {
        if (!is_string($date)) return false;
        $parsed=date_create_immutable_from_format('!Y-m-d',$date,new DateTimeZone('UTC'));
        return $parsed && $parsed->format('Y-m-d')===$date && $date>='1900-01-01' && $date<=gmdate('Y-m-d');
    }
    private static function id($key) {
        $raw=self::input($key);
        return preg_match('/^[1-9][0-9]{0,17}$/D',$raw) && (string)(int)$raw===$raw ? (int)$raw : 0;
    }
    private static function get_record($id,$type) {
        if (!is_int($id) || $id<=0) return null;
        $post=get_post($id);
        return $post && $post->post_type===$type && $post->post_status==='private' ? $post : null;
    }
    private static function add_record($type,$title,$meta) {
        if (!post_type_exists($type)) return false;
        $meta['_ssmsg_actor']=get_current_user_id(); $meta['_ssmsg_created']=gmdate('c');
        $post=wp_insert_post(wp_slash(array('post_type'=>$type,'post_status'=>'private','post_title'=>$title,'post_author'=>get_current_user_id(),'meta_input'=>$meta)),true);
        return !is_wp_error($post) && $post ? (int)$post : false;
    }
    private static function meta($id,$name) { return get_post_meta($id,'_ssmsg_'.$name,true); }
    private static function recent($type) {
        return get_posts(array('post_type'=>$type,'post_status'=>'private','posts_per_page'=>50,'orderby'=>'ID','order'=>'DESC'));
    }
    public static function blocked($key,$channel,$reference) {
        global $wpdb;
        if (!post_type_exists(self::OPTOUT) || !is_string($key) || !preg_match('/^[a-f0-9]{64}$/D',$key) || !is_string($channel) || !isset(self::channels()[$channel]) || !is_string($reference)) return true;
        $matches=get_posts(array('post_type'=>self::OPTOUT,'post_status'=>'private','posts_per_page'=>1,'fields'=>'ids','meta_query'=>array(array('key'=>'_ssmsg_recipient','value'=>$key),array('key'=>'_ssmsg_channel','value'=>array($channel,'all'),'compare'=>'IN'))));
        if ($wpdb->last_error || !empty($matches)) return true;
        if (class_exists('SparkSprint_Notifications') && SparkSprint_Notifications::blocked($reference,$channel)) return true;
        return false;
    }
    public static function crm_allows($reference,$key,$purpose) {
        // Numeric references are reserved for actual CRM lead IDs, never silently treated as manual.
        if (!is_string($reference) || self::reference($reference)!==$reference || !is_string($key) || !is_string($purpose) || !isset(self::purposes()[$purpose])) return false;
        if (!preg_match('/^[0-9]+$/D',$reference)) return true;
        if (!preg_match('/^[1-9][0-9]{0,17}$/D',$reference) || !class_exists('SparkSprint_Leads')) return false;
        global $wpdb;
        $table=SparkSprint_Leads::table();
        $lead=$wpdb->get_row($wpdb->prepare("SELECT phone,opted_out,reply_consent,marketing_consent FROM {$table} WHERE id=%d",(int)$reference));
        $number=$lead ? self::normalized_number($lead->phone) : '';
        return !$wpdb->last_error && $lead && !$lead->opted_out && ($purpose==='marketing' ? (int)$lead->marketing_consent : (int)$lead->reply_consent) && $number!=='' && hash_equals($key,self::recipient_key($number));
    }
    public static function consent_allows($key,$channel,$reference,$purpose) {
        global $wpdb;
        if (!post_type_exists(self::CONSENT) || self::blocked($key,$channel,$reference) || !self::crm_allows($reference,$key,$purpose)) return false;
        $matches=get_posts(array('post_type'=>self::CONSENT,'post_status'=>'private','posts_per_page'=>1,'fields'=>'ids','meta_query'=>array(
            array('key'=>'_ssmsg_recipient','value'=>$key),array('key'=>'_ssmsg_channel','value'=>$channel),array('key'=>'_ssmsg_reference','value'=>$reference),array('key'=>'_ssmsg_purpose','value'=>$purpose))));
        if ($wpdb->last_error || !$matches) return false;
        $id=$matches[0];
        return self::meta($id,'evidence')!=='' && self::valid_date(self::meta($id,'date')) && self::meta($id,'basis')==='express';
    }
    public static function consent() {
        self::guard('consent');
        $number=self::normalized_number(self::input('number'));
        $channel=self::input('channel'); $purpose=self::input('purpose'); $reference=self::reference(trim(self::input('reference')));
        $evidence=self::line('evidence',500); $date=self::input('date');
        if (!$number || !isset(self::channels()[$channel]) || !isset(self::purposes()[$purpose]) || !$reference || !$evidence || !self::valid_date($date) || self::input('attest')!=='1') self::back('invalid');
        $key=self::recipient_key($number);
        if(self::blocked($key,$channel,$reference) || !self::crm_allows($reference,$key,$purpose)) self::back('blocked');
        $id=self::add_record(self::CONSENT,'Express consent record',array('_ssmsg_recipient'=>$key,'_ssmsg_mask'=>substr($number,-4),'_ssmsg_channel'=>$channel,'_ssmsg_purpose'=>$purpose,'_ssmsg_reference'=>$reference,'_ssmsg_evidence'=>$evidence,'_ssmsg_date'=>$date,'_ssmsg_basis'=>'express'));
        self::back($id?'saved':'error');
    }
    public static function optout() {
        self::guard('optout');
        $number=self::normalized_number(self::input('number')); $channel=self::input('channel');
        if (!$number || !in_array($channel,array('sms','whatsapp','all'),true)) self::back('invalid');
        // Number-scoped sticky suppression, independent of business alias, recipient and queue.
        $id=self::add_record(self::OPTOUT,'Recipient suppression',array('_ssmsg_recipient'=>self::recipient_key($number),'_ssmsg_mask'=>substr($number,-4),'_ssmsg_channel'=>$channel));
        self::back($id?'suppressed':'error');
    }
    public static function valid_template($template) {
        if (!is_array($template) || !is_string($template['channel'] ?? null) || !isset(self::channels()[$template['channel']]) || !is_string($template['purpose'] ?? null) || !isset(self::purposes()[$template['purpose']])) return false;
        $text=$template['text'] ?? '';
        if (!is_string($text) || $text==='' || strlen($text)>1600 || strpos($text,'{{')!==false || strpos($text,'}}')!==false) return false;
        foreach(array('sender','address','contact','unsubscribe') as $field) {
            $value=$template[$field] ?? '';
            if (!is_string($value) || trim($value)==='' || strpos($text,$value)===false) return false;
        }
        if (stripos($template['unsubscribe'],'STOP')===false) return false;
        if ($template['channel']==='whatsapp') return self::valid_content_sid($template['sid'] ?? '');
        return ($template['sid'] ?? '')==='';
    }
    private static function template_data($id) {
        if (!self::get_record($id,self::TEMPLATE)) return null;
        $data=array();
        foreach(array('channel','purpose','text','sender','address','contact','unsubscribe','sid') as $key) $data[$key]=self::meta($id,$key);
        return self::valid_template($data)?$data:null;
    }
    private static function template_hash($template) { return hash('sha256',wp_json_encode($template)); }
    public static function template() {
        self::guard('template');
        $title=self::line('title',120);
        $data=array('channel'=>self::input('channel'),'purpose'=>self::input('purpose'),'text'=>self::body('text',1600),'sender'=>self::line('sender',120),'address'=>self::line('address',160),'contact'=>self::line('contact',160),'unsubscribe'=>self::line('unsubscribe',160),'sid'=>trim(self::input('sid')));
        if (!$title || !self::valid_template($data)) self::back('invalid');
        $meta=array('_ssmsg_state'=>'draft'); foreach($data as $key=>$value) $meta['_ssmsg_'.$key]=$value;
        self::back(self::add_record(self::TEMPLATE,$title,$meta)?'saved':'error');
    }
    public static function template_review() {
        self::guard('template_review');
        $id=self::id('record'); $data=self::template_data($id); $state=self::meta($id,'state');
        $choice=self::input('choice');
        if(!$data || !in_array($choice,array('approve','revoke'),true) || !in_array($state,array('draft','approved'),true)) self::back('invalid');
        if($choice==='revoke') {
            self::back(update_post_meta($id,'_ssmsg_state','revoked',$state)?'saved':'error');
        }
        $evidence=self::line('evidence',500);
        if($state!=='draft'|| !$evidence || self::input('attest')!=='1') self::back('invalid');
        update_post_meta($id,'_ssmsg_evidence',wp_slash($evidence));
        update_post_meta($id,'_ssmsg_reviewed_by',get_current_user_id());
        update_post_meta($id,'_ssmsg_reviewed_at',gmdate('c'));
        self::back(update_post_meta($id,'_ssmsg_state','approved','draft')?'saved':'error');
    }
    public static function settings() {
        self::guard('settings');
        $flags=array(); foreach(self::flags() as $key=>$label) $flags[$key]=self::input($key)==='1';
        update_option(self::SETTINGS,array('flags'=>$flags,'reviewed_by'=>get_current_user_id(),'reviewed_at'=>gmdate('c')),false);
        self::back('saved');
    }
    public static function readiness($settings,$channel) {
        if(!is_string($channel) || !isset(self::channels()[$channel]) || !is_array($settings)) return false;
        $keys=array('account','policy','optouts','callbacks','test_plan',$channel==='sms'?'sms_sender':'whatsapp_sender');
        foreach($keys as $key) if(($settings['flags'][$key] ?? false)!==true) return false;
        return true;
    }
    public static function queue() {
        self::guard('queue');
        $number=self::normalized_number(self::input('number')); $reference=self::reference(trim(self::input('reference')));
        $template_id=self::id('template'); $template=self::template_data($template_id);
        if(!$number || !$reference || !$template || self::meta($template_id,'state')!=='approved') self::back('invalid');
        $key=self::recipient_key($number); $channel=$template['channel'];
        if(!self::consent_allows($key,$channel,$reference,$template['purpose'])) self::back('blocked');
        $meta=array('_ssmsg_state'=>'draft','_ssmsg_recipient'=>$key,'_ssmsg_mask'=>substr($number,-4),'_ssmsg_reference'=>$reference,'_ssmsg_template'=>$template_id,'_ssmsg_digest'=>self::template_hash($template),'_ssmsg_channel'=>$channel);
        self::back(self::add_record(self::QUEUE,'One message draft',$meta)?'saved':'error');
    }
    public static function queue_context($id,$number) {
        if(!current_user_can('manage_options') || !self::get_record($id,self::QUEUE)) return null;
        $number=self::normalized_number($number);
        if(!$number) return null;
        $key=self::recipient_key($number);
        $stored=self::meta($id,'recipient');
        if(!is_string($stored) || !hash_equals($stored,$key)) return null;
        $template_id=(int)self::meta($id,'template'); $template=self::template_data($template_id);
        $reference=self::meta($id,'reference'); $channel=self::meta($id,'channel'); $digest=self::meta($id,'digest');
        if(!is_string($digest) || !$template || $template['channel']!==$channel || self::meta($template_id,'state')!=='approved' ||
           !hash_equals($digest,self::template_hash($template)) || !self::consent_allows($key,$channel,$reference,$template['purpose'])) return null;
        return $template;
    }
    public static function queue_approve() {
        self::guard('queue_approve');
        $id=self::id('record');
        if(!self::queue_context($id,self::input('number')) || self::meta($id,'state')!=='draft' || self::input('confirm')!=='1') self::back('blocked');
        update_post_meta($id,'_ssmsg_reviewed_by',get_current_user_id()); update_post_meta($id,'_ssmsg_reviewed_at',gmdate('c'));
        self::back(update_post_meta($id,'_ssmsg_state','approved','draft')?'saved':'error');
    }
    public static function dry_run() {
        self::guard('dry_run');
        $id=self::id('record'); $template=self::queue_context($id,self::input('number'));
        if(!$template || self::meta($id,'state')!=='approved' || self::input('confirm')!=='1') self::back('blocked');
        if(!self::readiness(get_option(self::SETTINGS,array()),$template['channel'])) self::back('not_ready');
        // Never dispatch this draft. Only simulate one approved envelope and retain an explicit local status.
        $transport=new SparkSprint_Messaging_Dry_Run();
        $status=$transport->evaluate($template['channel'],$template);
        if($status!=='dry_run_passed') self::back('blocked');
        $saved=update_post_meta($id,'_ssmsg_state',$status,'approved');
        if($saved) { update_post_meta($id,'_ssmsg_tested_by',get_current_user_id()); update_post_meta($id,'_ssmsg_tested_at',gmdate('c')); }
        self::back($saved?'dry_run_passed':'error');
    }
    private static function start($action) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr('ss_msg_'.$action).'">';
        wp_nonce_field('ss_msg_'.$action);
    }
    private static function field($name,$label,$type='text',$required=true,$length=160) {
        echo '<p><label>'.esc_html($label).' <input type="'.esc_attr($type).'" name="'.esc_attr($name).'" maxlength="'.(int)$length.'" '.($required?'required':'').'></label></p>';
    }
    private static function channel_field($all=false) {
        echo '<label>Channel <select name="channel">';
        foreach(self::channels() as $key=>$label) echo '<option value="'.esc_attr($key).'">'.esc_html($label).'</option>';
        if($all) echo '<option value="all">All messaging channels</option>';
        echo '</select></label>';
    }
    private static function purpose_field() {
        echo '<label>Purpose <select name="purpose">';
        foreach(self::purposes() as $key=>$label) echo '<option value="'.esc_attr($key).'">'.esc_html($label).'</option>';
        echo '</select></label>';
    }
    private static function check($name,$label) { echo '<p><label><input type="checkbox" name="'.esc_attr($name).'" value="1" required> '.esc_html($label).'</label></p>'; }
    private static function end($label) { submit_button($label); echo '</form>'; }
    public static function screen() {
        if(!current_user_can('manage_options')) wp_die('Access denied.','',array('response'=>403));
        nocache_headers();
        echo '<div class="wrap"><h1>SparkSprint SMS &amp; WhatsApp</h1><p><strong>Dry-run only. No provider connected. No messages sent or received.</strong> Record actual express channel-specific permission and verified opt-outs. Do not use purchased or harvested lists, patient data or secrets. Only one private draft at a time; no bulk operations.</p>';
        $result=isset($_GET['result']) && is_string($_GET['result']) ? sanitize_key(wp_unslash($_GET['result'])) : '';
        $labels=array('saved'=>'Private record saved. No message sent.','invalid'=>'Invalid or incomplete record.','blocked'=>'Missing permission, opt-out, changed record or invalid state. No message sent.','error'=>'Unable to save record.','suppressed'=>'Do-not-contact recorded.','not_ready'=>'Provider readiness checklist incomplete.','dry_run_passed'=>'Local dry-run passed. No provider called, no delivery status.');
        if(isset($labels[$result])) echo '<p role="status">'.esc_html($labels[$result]).'</p>';
        $settings=get_option(self::SETTINGS,array());
        echo '<h2>Provider readiness (manual attestations only)</h2>'; self::start('settings');
        foreach(self::flags() as $key=>$label) echo '<p><label><input type="checkbox" name="'.esc_attr($key).'" value="1" '.checked(!empty($settings['flags'][$key]),true,false).'> '.esc_html($label).'</label></p>';
        self::end('Save readiness checklist');
        echo '<h2>Record actual express consent</h2>'; self::start('consent');
        self::field('reference','Business reference (numeric = linked CRM ID)','text',true,80); self::field('number','Exact international phone number','tel',true,60); self::channel_field(); self::purpose_field();
        self::field('date','Consent record date (UTC)','date'); self::field('evidence','Evidence reference / channel scope / source summary','text',true,500);
        self::check('attest','I verified this recipient proactively agreed to this messaging channel and purpose.'); self::end('Record consent');
        echo '<h2>Record opt-out (sticky across aliases)</h2>'; self::start('optout'); self::field('number','Exact international phone number','tel',true,60); self::channel_field(true); self::end('Suppress recipient');
        echo '<h3>Recent consent and opt-outs (last 50 each)</h3><ul>';
        foreach(array(self::CONSENT,self::OPTOUT) as $type) foreach(self::recent($type) as $p) echo '<li>'.esc_html($p->post_title.' • ending '.self::meta($p->ID,'mask').' • '.self::meta($p->ID,'channel').' • '.self::meta($p->ID,'purpose').' • '.self::meta($p->ID,'reference').' • '.self::meta($p->ID,'date')).'</li>';
        echo '</ul><h2>Templates</h2><p>Template text is immutable. Include sender identification, mailing address, contact information and a functional STOP instruction. WhatsApp uses a fixed provider-approved content template only; this screen captures local evidence, not provider approval.</p>';
        self::start('template'); self::field('title','Template name','text',true,120); self::channel_field(); self::purpose_field(); self::field('sender','Sender name'); self::field('address','Sender mailing address'); self::field('contact','Sender contact information'); self::field('unsubscribe','Exact text of unsubscribe instruction containing STOP'); self::field('sid','WhatsApp ContentSid (leave blank for SMS)','text',false,34);
        echo '<p><label>Exact template text<br><textarea name="text" rows="6" class="large-text" maxlength="1600" required></textarea></label></p>'; self::end('Save immutable draft template');
        $templates=self::recent(self::TEMPLATE);
        foreach($templates as $p) {
            $state=self::meta($p->ID,'state'); echo '<section style="padding:12px;border:1px solid #ccd0d4;margin:8px 0"><h3>'.esc_html('#'.$p->ID.' '.$p->post_title.' • '.$state).'</h3><pre style="white-space:pre-wrap">'.esc_html(self::meta($p->ID,'text')).'</pre>';
            if($state==='draft') {
                self::start('template_review'); echo '<input type="hidden" name="record" value="'.(int)$p->ID.'"><input type="hidden" name="choice" value="approve">';
                self::field('evidence','Review evidence; for WhatsApp cite actual template approval record','text',true,500); self::check('attest','I checked consent wording, sender identity/contact and unsubscribe process. WhatsApp provider approval was reviewed if applicable.'); self::end('Approve template for local dry-run');
            }
            if(in_array($state,array('draft','approved'),true)) {
                self::start('template_review'); echo '<input type="hidden" name="record" value="'.(int)$p->ID.'"><input type="hidden" name="choice" value="revoke">'; self::end('Revoke template');
            }
            echo '</section>';
        }
        echo '<h2>Prepare one message draft</h2>'; self::start('queue'); self::field('reference','Business reference','text',true,80); self::field('number','Exact international recipient number','tel',true,60);
        echo '<p><label>Approved template <select name="template" required><option value="">Choose template</option>';
        foreach($templates as $p) if(self::meta($p->ID,'state')==='approved') echo '<option value="'.(int)$p->ID.'">'.esc_html($p->post_title.' ('.self::meta($p->ID,'channel').')').'</option>';
        echo '</select></label></p>'; self::end('Queue one draft (no send)');
        echo '<h2>Queue and status (latest 50)</h2>';
        foreach(self::recent(self::QUEUE) as $p) {
            $id=$p->ID; $state=self::meta($id,'state'); $template=self::template_data((int)self::meta($id,'template'));
            echo '<section style="padding:12px;border:1px solid #ccd0d4;margin:8px 0"><h3>'.esc_html('#'.$id.' • '.$state.' • '.self::meta($id,'channel').' • ending '.self::meta($id,'mask').' • '.self::meta($id,'reference')).'</h3>';
            if($template) echo '<pre style="white-space:pre-wrap">'.esc_html($template['text']).'</pre>';
            $permitted=$template && self::meta((int)self::meta($id,'template'),'state')==='approved' && self::consent_allows(self::meta($id,'recipient'),self::meta($id,'channel'),self::meta($id,'reference'),$template['purpose']);
            echo '<p>'.($permitted?'Current records present; review required before any future approved transport.':'Current permission or template unavailable; blocked.').($state==='dry_run_passed'?' Historical simulation only; never delivered.':'').'</p>';
            if(in_array($state,array('draft','approved'),true)) {
                $action=$state==='draft'?'queue_approve':'dry_run'; self::start($action); echo '<input type="hidden" name="record" value="'.(int)$id.'">'; self::field('number','Re-enter exact recipient number','tel',true,60);
                self::check('confirm',$state==='draft'?'I reviewed the exact channel, recipient, consent and immutable template.':'I authorize one local simulation. No message may be transmitted.');
                self::end($state==='draft'?'Approve one draft':'Run one dry-run');
            }
            echo '</section>';
        }
        echo '</div>';
    }
}
SparkSprint_Messaging::boot();
