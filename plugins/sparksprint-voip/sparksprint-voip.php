<?php
/**
 * Plugin Name: SparkSprint VoIP
 * Description: Private call log and provider readiness checklist. Never places calls, records audio or stores provider credentials.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;
final class SparkSprint_VoIP {
    const TYPE = 'ss_voip_log';
    const SUPPRESS = 'ss_voip_suppression';
    const OPTION = 'ss_voip_readiness';
    public static function boot() {
        add_action('init',array(__CLASS__,'register'));
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_ss_voip_log',array(__CLASS__,'log'));
        add_action('admin_post_ss_voip_suppress',array(__CLASS__,'suppress'));
        add_action('admin_post_ss_voip_settings',array(__CLASS__,'settings'));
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
    public static function providers() { return array('none'=>'Not selected','twilio'=>'Twilio','other'=>'Other provider'); }
    public static function blocked($ref) {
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
    public static function screen() {
        if (!current_user_can('manage_options')) wp_die('Access denied.','',array('response'=>403));
        $action = esc_url(admin_url('admin-post.php'));
        $settings = get_option(self::OPTION,array());
        $provider = $settings['provider'] ?? 'none';
        $flags = $settings['flags'] ?? array();
        $labels = array('account'=>'Provider account exists','number'=>'Business number provisioned','policy'=>'Applicable telemarketing and privacy requirements reviewed','consent_process'=>'Consent and opt-out process documented','test_plan'=>'Isolated integration test plan prepared');
        echo '<div class="wrap"><h1>VoIP readiness and manual call log</h1><p>No calls, dial links, recordings, provider API connections or credential fields. Manually record calls completed elsewhere using business references only. Do not enter phone numbers, patient information or provider secrets. Readiness assertions are not independently verified.</p>';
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
