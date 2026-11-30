<?php
/**
 * Plugin Name: SparkSprint VoIP
 * Description: Private manual calling preparation, provider readiness and call log. Read-only Twilio readiness; no server-side calls or recordings.
 * Version: 0.1.6
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/class-call-provider.php';
require_once __DIR__ . '/twilio-readiness.php';
require_once __DIR__ . '/extensions.php';
final class SparkSprint_VoIP {
    const TYPE = 'ss_voip_log';
    const SUPPRESS = 'ss_voip_suppression';
    const OPTION = 'ss_voip_readiness';
    const VERSION = '0.1.6';
    public static function boot() {
        add_action('init',array(__CLASS__,'register'));
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_ss_voip_log',array(__CLASS__,'log'));
        add_action('admin_post_ss_voip_suppress',array(__CLASS__,'suppress'));
        add_action('admin_post_ss_voip_settings',array(__CLASS__,'settings'));
        add_action('wp_ajax_ss_voip_prepare',array(__CLASS__,'prepare_call'));
        add_action('wp_ajax_ss_voip_confirm',array(__CLASS__,'confirm_call'));
        add_action('admin_enqueue_scripts',array(__CLASS__,'admin_assets'));
        add_action('wp_enqueue_scripts',array(__CLASS__,'portal_assets'));
    }
    public static function register() {
        foreach(array(self::TYPE,self::SUPPRESS) as $type) {
            register_post_type($type,array(
                'public'=>false,'publicly_queryable'=>false,'exclude_from_search'=>true,
                'show_ui'=>false,'show_in_rest'=>false,'show_in_nav_menus'=>false,'has_archive'=>false,
                'rewrite'=>false,'query_var'=>false,'can_export'=>false,
                'capabilities'=>array_fill_keys(array('edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts','read'),'manage_options'),
                'map_meta_cap'=>false,'supports'=>array('title'),'delete_with_user'=>false,
            ));
        }
    }
    public static function menu() {
        add_menu_page('SparkSprint VoIP','VoIP','manage_options','ss-voip',array(__CLASS__,'screen'),'dashicons-phone',64);
    }
    private static function input($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : ''; }
    private static function guard($action) {
        if (!current_user_can('manage_options')) wp_die('Access denied.','',array('response'=>403));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.','',array('response'=>405));
        check_admin_referer($action);
    }
    private static function back($result) { wp_safe_redirect(add_query_arg(array('page'=>'ss-voip','result'=>$result),admin_url('admin.php')),303); exit; }
    public static function reference($raw) { return is_string($raw) && preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$raw) ? strtolower($raw) : ''; }
    public static function outcomes() { return array('answered'=>'Answered','no_answer'=>'No answer','voicemail'=>'Voicemail','wrong_number'=>'Wrong number','opt_out'=>'Opt-out','other'=>'Other'); }
    public static function providers() { return array('none'=>'Not selected','native'=>'Configured device / softphone','twilio'=>'Twilio browser voice (not connected)','other'=>'Other provider'); }
    public static function blocked($ref) {
        if (!post_type_exists(self::SUPPRESS)) return true;
        $matches = get_posts(array('post_type'=>self::SUPPRESS,'post_status'=>'private','fields'=>'ids','posts_per_page'=>1,'meta_key'=>'_ssv_reference','meta_value'=>$ref));
        return !empty($matches);
    }
    public static function suppress() {
        self::guard('ss_voip_suppress');
        $ref = self::reference(trim(self::input('reference')));
        if (!$ref) self::back('invalid');
        $id = self::save_suppression($ref);
        self::back(is_wp_error($id) || !$id ? 'error' : 'suppressed');
    }
    private static function save_suppression($ref) {
        return wp_insert_post(array('post_type'=>self::SUPPRESS,'post_status'=>'private','post_title'=>'Do not call','post_author'=>get_current_user_id(),'meta_input'=>array('_ssv_reference'=>$ref)),true);
    }
    public static function log() {
        self::guard('ss_voip_log');
        $ref = self::reference(trim(self::input('reference')));
        $direction = self::input('direction');
        $outcome = self::input('outcome');
        $duration = self::input('duration');
        $evidence = wp_html_excerpt(sanitize_text_field(self::input('evidence')),500,'');
        $notes = wp_html_excerpt(sanitize_textarea_field(self::input('notes')),2000,'');
        if (!$ref || !in_array($direction,array('inbound','outbound'),true) || !isset(self::outcomes()[$outcome]) || !preg_match('/^\d{1,5}$/D',$duration) || (int)$duration > 86400) self::back('invalid');
        // Logs must preserve historical facts, even if a call was non-compliant. Flag the issue.
        $status = $direction === 'inbound' ? 'inbound' : (self::blocked($ref) ? 'blocked' : ($evidence === '' ? 'unverified' : 'evidence_recorded'));
        if ($outcome === 'opt_out') {
            $suppression = self::save_suppression($ref);
            if (is_wp_error($suppression) || !$suppression) self::back('error');
        }
        $id = wp_insert_post(wp_slash(array('post_type'=>self::TYPE,'post_status'=>'private','post_title'=>'Manual call record','post_author'=>get_current_user_id(),'meta_input'=>array('_ssv_reference'=>$ref,'_ssv_direction'=>$direction,'_ssv_outcome'=>$outcome,'_ssv_duration'=>(int)$duration,'_ssv_evidence'=>$evidence,'_ssv_notes'=>$notes,'_ssv_permission'=>$status,'_ssv_logged_at'=>gmdate('c')))),true);
        self::back(is_wp_error($id) || !$id ? 'error' : 'saved');
    }
    public static function settings() {
        self::guard('ss_voip_settings');
        $provider = self::input('provider');
        if (!isset(self::providers()[$provider])) self::back('invalid');
        $flags = array();
        foreach(array('account','number','policy','consent_process','test_plan') as $key) $flags[$key] = self::input($key) === '1';
        // A change of provider invalidates the prior readiness attestations.
        $old = get_option(self::OPTION,array());
        if (($old['provider'] ?? 'none') !== $provider || $provider === 'none') $flags = array_fill_keys(array_keys($flags),false);
        update_option(self::OPTION,array('provider'=>$provider,'flags'=>$flags,'reviewed_at'=>gmdate('c'),'reviewed_by'=>get_current_user_id()),false);
        self::back('settings');
    }
    public static function calling_capability() {
        return is_user_logged_in() && (current_user_can('manage_options') ||
            (class_exists('SparkSprint_Sales') && (current_user_can(SparkSprint_Sales::WORK_CAP) || current_user_can(SparkSprint_Sales::MANAGE_CAP))));
    }
    private static function manager_scope() {
        return current_user_can('manage_options') || (class_exists('SparkSprint_Sales') && current_user_can(SparkSprint_Sales::MANAGE_CAP));
    }
    public static function normalized_number($raw) {
        if (!is_string($raw) || strlen($raw)>60 || !preg_match('/^\+[0-9 ()-]+$/D',trim($raw))) return '';
        $number=str_replace(array(' ','(',')','-'),' ',trim($raw));
        $number=str_replace(' ','',$number);
        return preg_match('/^\+[1-9][0-9]{7,14}$/D',$number) ? $number : '';
    }
    public static function native_readiness($settings,$authorization) {
        if ($authorization!==true || !is_array($settings) || ($settings['provider'] ?? '')!=='native') return false;
        foreach (array('account','number','policy','consent_process','test_plan') as $key) {
            if (($settings['flags'][$key] ?? false)!==true) return false;
        }
        return true;
    }
    public static function provider_adapter() {
        $settings=get_option(self::OPTION,array());
        $provider=$settings['provider'] ?? 'none';
        if ($provider==='native') {
            $enabled=defined('SPARKSPRINT_VOIP_ENABLE_NATIVE_HANDOFF') && SPARKSPRINT_VOIP_ENABLE_NATIVE_HANDOFF===true;
            return new SparkSprint_Native_Call_Provider(self::native_readiness($settings,$enabled));
        }
        if ($provider==='twilio') return new SparkSprint_Twilio_Call_Provider();
        return new SparkSprint_Unavailable_Call_Provider();
    }
    public static function call_context($id) {
        if (!self::calling_capability() || !is_int($id) || $id<=0 || !class_exists('SparkSprint_Sales') || !class_exists('SparkSprint_Leads')) return null;
        $assignment=SparkSprint_Sales::get_assignment($id);
        if (!$assignment || !SparkSprint_Sales::can_view($assignment,get_current_user_id(),self::manager_scope()) ||
            $assignment->source!=='leads' || !SparkSprint_Sales::call_permission($assignment)) return null;
        $ref=(string)$assignment->lead_reference;
        if (!preg_match('/^[1-9][0-9]{0,17}$/D',$ref) || self::blocked($ref)) return null;
        // A general external opt-out in Notifications is also respected where that module is installed.
        if (class_exists('SparkSprint_Notifications') && SparkSprint_Notifications::blocked($ref,'phone')) return null;
        global $wpdb;
        $table=SparkSprint_Leads::table();
        $lead=$wpdb->get_row($wpdb->prepare("SELECT business,phone,opted_out,reply_consent,marketing_consent,updated_at FROM {$table} WHERE id=%d",(int)$ref));
        if (!$lead || (int)$lead->opted_out || (!(int)$lead->reply_consent && !(int)$lead->marketing_consent)) return null;
        // Consent is reviewed against the linked record. Require re-review after any CRM edit.
        if (empty($lead->updated_at) || strcmp((string)$lead->updated_at,(string)$assignment->permission_reviewed_at)>0) return null;
        $number=self::normalized_number($lead->phone);
        if (!$number) return null;
        return array('assignment'=>$id,'reference'=>$ref,'business'=>sanitize_text_field($lead->business),'number'=>$number,'reviewed_at'=>(string)$assignment->permission_reviewed_at);
    }
    private static function token($context,$expiry) {
        return hash_hmac('sha256',wp_json_encode(array(get_current_user_id(),$context,$expiry)),wp_salt('nonce'));
    }
    private static function ajax_guard() {
        nocache_headers();
        if (!self::calling_capability() || ($_SERVER['REQUEST_METHOD'] ?? '')!=='POST' || !check_ajax_referer('ss_voip_call','nonce',false)) {
            wp_send_json_error(array('message'=>'Calling access denied.'),403);
        }
        $raw=self::input('assignment');
        if (!preg_match('/^[1-9][0-9]{0,17}$/D',$raw) || (string)(int)$raw!==$raw) wp_send_json_error(array('message'=>'Invalid assignment.'),400);
        return (int)$raw;
    }
    public static function prepare_call() {
        $id=self::ajax_guard();
        $status=self::provider_adapter()->status();
        if (!$status['ready']) wp_send_json_error(array('message'=>$status['message']),409);
        $context=self::call_context($id);
        if (!$context) wp_send_json_error(array('message'=>'Call blocked: assignment, phone, permission or opt-out requirements are not satisfied.'),403);
        $expiry=time()+120;
        wp_send_json_success(array('business'=>$context['business'],'number'=>$context['number'],'reference'=>$context['reference'],'expires'=>$expiry,'token'=>self::token($context,$expiry)));
    }
    public static function confirm_call() {
        $id=self::ajax_guard();
        $adapter=self::provider_adapter();
        if (!$adapter->status()['ready']) wp_send_json_error(array('message'=>'Calling provider unavailable.'),409);
        $context=self::call_context($id);
        $expiry=(int)self::input('expires');
        $token=self::input('token');
        if (!$context || $expiry<time() || $expiry>time()+120 || !preg_match('/^[a-f0-9]{64}$/D',$token) ||
            !hash_equals(self::token($context,$expiry),$token) || self::input('permission')!=='1' || self::input('confirm')!=='1') {
            wp_send_json_error(array('message'=>'Call not authorized or preview changed. Review again.'),403);
        }
        $uri=$adapter->handoff($context['number']);
        if (!$uri) wp_send_json_error(array('message'=>'Calling provider unavailable.'),409);
        // Return a short-lived manual handoff link; never auto-open it or initiate a call.
        wp_send_json_success(array('uri'=>$uri,'expires'=>min($expiry,time()+30)));
    }
    private static function assets() {
        wp_enqueue_style('sparksprint-voip-call',plugin_dir_url(__FILE__).'assets/call.css',array(),self::VERSION);
        wp_enqueue_script('sparksprint-voip-call',plugin_dir_url(__FILE__).'assets/call.js',array(),self::VERSION,true);
    }
    public static function admin_assets($hook) {
        if ($hook==='toplevel_page_ss-voip' && self::calling_capability()) self::assets();
    }
    public static function portal_assets() {
        if (self::calling_capability() && class_exists('SparkSprint_Portal') && SparkSprint_Portal::is_portal_request()) self::assets();
    }
    private static function assignment_choices() {
        if (!self::calling_capability() || !class_exists('SparkSprint_Sales') || !class_exists('SparkSprint_Leads')) return array();
        global $wpdb;
        $table=SparkSprint_Sales::table();
        $where=self::manager_scope() ? "WHERE source='leads'" : $wpdb->prepare("WHERE source='leads' AND assigned_user=%d",get_current_user_id());
        $rows=$wpdb->get_results("SELECT id,source,lead_reference,assigned_user FROM {$table} {$where} ORDER BY id DESC LIMIT 50");
        $choices=array();
        foreach ((array)$rows as $row) {
            if (!SparkSprint_Sales::can_view($row,get_current_user_id(),self::manager_scope())) continue;
            $lead=SparkSprint_Sales::linked_lead($row->source,$row->lead_reference);
            if ($lead) $choices[(int)$row->id]='Assignment #'.(int)$row->id.' – '.sanitize_text_field($lead->business);
        }
        return $choices;
    }
    /** No number is rendered before the existing server-side review. */
    public static function assignment_button($id) {
        if (!self::call_context($id)) return '';
        return '<button type="button" class="ss-voip-row-call" data-ss-voip-assignment="'.esc_attr((string)$id).'" aria-label="Prepare call for assignment '.esc_attr((string)$id).'" title="Prepare call"><span aria-hidden="true">☎</span></button>';
    }
    public static function render_call_preparation() {
        if (!self::calling_capability()) return;
        $status=self::provider_adapter()->status();
        $choices=self::assignment_choices();
        $id=wp_unique_id('ss-voip-call-');
        echo '<section class="ss-voip-call" data-ss-voip-call data-endpoint="'.esc_url(admin_url('admin-ajax.php')).'" data-nonce="'.esc_attr(wp_create_nonce('ss_voip_call')).'">';
        echo '<h2>Call preparation</h2><p role="status">'.esc_html($status['message']).'</p><p>One approved, assigned CRM record at a time. No automatic calls or recording.</p>';
        if (!$choices) echo '<p>No CRM-linked assignments are available to this account.</p>';
        echo '<button type="button" class="button ss-voip-open" aria-controls="'.esc_attr($id).'"><span aria-hidden="true">☎</span> Dialer</button>';
        echo '<dialog class="ss-voip-dialog" id="'.esc_attr($id).'" aria-labelledby="'.esc_attr($id.'-title').'"><div class="ss-voip-panel"><div class="ss-voip-heading"><h3 id="'.esc_attr($id.'-title').'">Dialer</h3><button type="button" class="button ss-voip-close" aria-label="Close call preparation">Close</button></div>';
        echo '<p class="ss-voip-message" role="status" aria-live="polite">'.esc_html($status['message']).'</p><form class="ss-voip-prepare"><label for="'.esc_attr($id.'-assignment').'">CRM-linked assignment</label><select name="assignment" id="'.esc_attr($id.'-assignment').'" required><option value="">Choose assignment</option>';
        foreach ($choices as $key=>$label) printf('<option value="%d">%s</option>',(int)$key,esc_html($label));
        echo '</select><button type="submit" class="button button-primary" '.(!$status['ready']||!$choices?'disabled':'').'>Check permission and prepare</button></form>';
        echo '<form class="ss-voip-confirm" hidden><p><strong>Business:</strong> <span data-business></span><br><strong>Approved number:</strong> <span data-number></span></p><details class="ss-voip-manual-pad"><summary>Keypad / verify number</summary><label>Confirm exact number <input type="tel" name="dial_number" inputmode="tel" required maxlength="16" autocomplete="off" aria-label="Confirm approved telephone number"></label><div class="ss-voip-keypad" aria-label="Telephone keypad">'.implode('',array_map(static function($digit){return '<button type="button" data-dial-key="'.esc_attr($digit).'">'.esc_html($digit).'</button>';},array('1','2','3','4','5','6','7','8','9','+','0','⌫'))).'</div><button type="button" class="button" data-dial-clear>Clear number</button></details><label><input name="permission" type="checkbox" required> I checked applicable telephone consent and internal and national do-not-call requirements for this exact number.</label><label><input name="confirm" type="checkbox" required> I authorize this one manual device handoff only.</label><button type="submit" class="button button-primary">Authorize device handoff</button></form>';
        echo '<p class="ss-voip-handoff" hidden><a class="button button-primary" data-handoff>Open phone/softphone</a> <span>Review and initiate the call in your configured device. No call has been placed by SparkSprint.</span></p></div></dialog><noscript><p>Calling preparation requires JavaScript; no call or network request is made without it.</p></noscript></section>';
    }
    public static function screen() {
        if (!current_user_can('manage_options')) wp_die('Access denied.','',array('response'=>403));
        $action = esc_url(admin_url('admin-post.php'));
        $settings = get_option(self::OPTION,array());
        $provider = $settings['provider'] ?? 'none';
        $flags = $settings['flags'] ?? array();
        $labels = array('account'=>'Provider account exists','number'=>'Business number provisioned','policy'=>'Applicable telemarketing and privacy requirements reviewed','consent_process'=>'Consent and opt-out process documented','test_plan'=>'Isolated integration test plan prepared');
        echo '<div class="wrap"><h1>VoIP readiness and manual call log</h1><p>Call preparation is scoped to approved CRM-linked Sales assignments. No server-side calls, automatic dialing or recording. A configured device handoff needs a separate human confirmation. Manually record completed calls using business references only; never enter patient information or provider secrets.</p>';
        SparkSprint_Twilio_Readiness::render();
        SparkSprint_VoIP_Extensions::render();
        self::render_call_preparation();
        $result = isset($_GET['result']) && is_string($_GET['result']) ? sanitize_key(wp_unslash($_GET['result'])) : '';
        $messages = array('saved'=>'Call log saved; no call placed.','invalid'=>'Invalid fields.','error'=>'Unable to save record.','suppressed'=>'Do-not-call entry saved.','settings'=>'Readiness saved. Provider changes reset checklist.');
        if (isset($messages[$result])) echo '<p role="status">'.esc_html($messages[$result]).'</p>';
        echo '<h2>Provider readiness</h2><form method="post" action="'.$action.'"><input type="hidden" name="action" value="ss_voip_settings">';
        wp_nonce_field('ss_voip_settings');
        echo '<p><label>Provider <select name="provider">';
        foreach(self::providers() as $key=>$label) echo '<option value="'.esc_attr($key).'" '.selected($provider,$key,false).'>'.esc_html($label).'</option>';
        echo '</select></label></p>';
        foreach($labels as $key=>$label) echo '<p><label><input type="checkbox" name="'.esc_attr($key).'" value="1" '.checked(!empty($flags[$key]),true,false).'> '.esc_html($label).'</label></p>';
        submit_button('Save checklist');
        echo '</form><h2>Log completed call</h2><form method="post" action="'.$action.'"><input type="hidden" name="action" value="ss_voip_log">';
        wp_nonce_field('ss_voip_log');
        echo '<p><label>Business reference <input required name="reference" maxlength="80" pattern="[A-Za-z0-9_-]+"></label></p><p><label>Direction <select name="direction"><option value="inbound">Inbound</option><option value="outbound">Outbound</option></select></label> <label>Outcome <select name="outcome">';
        foreach(self::outcomes() as $key=>$label) echo '<option value="'.esc_attr($key).'">'.esc_html($label).'</option>';
        echo '</select></label> <label>Duration (seconds) <input type="number" required name="duration" min="0" max="86400" value="0"></label></p><p><label>Permission evidence (summary only) <input name="evidence" maxlength="500"></label></p><p><label>Business notes<br><textarea name="notes" rows="4" cols="60" maxlength="2000"></textarea></label></p>';
        submit_button('Save manual log');
        echo '</form><h2>Do not call</h2><form method="post" action="'.$action.'"><input type="hidden" name="action" value="ss_voip_suppress">';
        wp_nonce_field('ss_voip_suppress');
        echo '<p><label>Business reference <input name="reference" required maxlength="80" pattern="[A-Za-z0-9_-]+"></label></p>';
        submit_button('Record do-not-call');
        echo '</form><h3>Recent do-not-call entries (latest 50)</h3><ul>';
        foreach(get_posts(array('post_type'=>self::SUPPRESS,'post_status'=>'private','posts_per_page'=>50,'orderby'=>'ID','order'=>'DESC')) as $suppression) {
            echo '<li>'.esc_html(get_post_meta($suppression->ID,'_ssv_reference',true)).'</li>';
        }
        echo '</ul><h2>Latest 50 manual calls</h2><table class="widefat striped"><thead><tr><th>Logged UTC</th><th>Reference</th><th>Direction</th><th>Outcome</th><th>Seconds</th><th>Recorded permission</th><th>Current opt-out</th><th>Evidence and notes</th></tr></thead><tbody>';
        $logs = get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>50,'orderby'=>'ID','order'=>'DESC'));
        foreach($logs as $post) {
            $id = $post->ID;
            $ref = get_post_meta($id,'_ssv_reference',true);
            echo '<tr>';
            foreach(array('_ssv_logged_at','_ssv_reference','_ssv_direction','_ssv_outcome','_ssv_duration','_ssv_permission') as $key) echo '<td>'.esc_html(get_post_meta($id,$key,true)).'</td>';
            echo '<td>'.(self::blocked($ref) ? 'DO NOT CALL' : 'No local opt-out recorded; verify separately').'</td><td>'.esc_html(get_post_meta($id,'_ssv_evidence',true)).'<br>'.esc_html(get_post_meta($id,'_ssv_notes',true)).'</td></tr>';
        }
        if (!$logs) echo '<tr><td colspan="8">No call logs.</td></tr>';
        echo '</tbody></table></div>';
    }
}
SparkSprint_VoIP::boot();
