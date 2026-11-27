<?php
/**
 * Plugin Name: SparkSprint Notifications
 * Description: Private administrator-only notification drafts and consent review. No message delivery.
 * Version: 0.1.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;
final class SparkSprint_Notifications {
    const TYPE = 'ss_notification';
    const SUPPRESS = 'ss_notify_suppress';
    public static function boot() {
        add_action('init', array(__CLASS__, 'register'));
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_ss_notification_create', array(__CLASS__, 'create'));
        add_action('admin_post_ss_notification_review', array(__CLASS__, 'review'));
        add_action('admin_post_ss_notification_suppress', array(__CLASS__, 'suppress'));
    }
    public static function register() {
        foreach (array(self::TYPE, self::SUPPRESS) as $type) {
            register_post_type($type, array(
                'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
                'show_ui' => false, 'show_in_rest' => false, 'show_in_nav_menus' => false,
                'rewrite' => false, 'query_var' => false, 'has_archive' => false, 'can_export' => false,
                'capabilities' => array_fill_keys(array('edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts','read'), 'manage_options'),
                'map_meta_cap' => false, 'supports' => array('title'), 'delete_with_user' => false
            ));
        }
    }
    public static function menu() {
        add_menu_page('SparkSprint Notifications','Notifications','manage_options','ss-notifications',array(__CLASS__,'screen'),'dashicons-email-alt',63);
    }
    private static function input($key) {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }
    private static function line($key, $limit) {
        return wp_html_excerpt(sanitize_text_field(self::input($key)), $limit, '');
    }
    private static function text($key,$limit) {
        return wp_html_excerpt(sanitize_textarea_field(self::input($key)), $limit, '');
    }
    private static function guard($action) {
        if (!current_user_can('manage_options')) wp_die('Access denied.', '', array('response'=>403));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.', '', array('response'=>405));
        check_admin_referer($action);
    }
    public static function channels() { return array('email'=>'Email','sms'=>'SMS','internal'=>'Internal notice'); }
    public static function reference($raw) {
        return is_string($raw) && preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $raw) ? strtolower($raw) : '';
    }
    public static function blocked($ref, $channel) {
        if ($channel === 'internal') return false;
        // WordPress limits post type keys to 20 characters; if registration failed,
        // do not treat an unavailable opt-out store as permission to contact.
        if (!post_type_exists(self::SUPPRESS)) return true;
        $matches = get_posts(array('post_type'=>self::SUPPRESS,'post_status'=>'private','posts_per_page'=>1,'fields'=>'ids','meta_query'=>array(array('key'=>'_ssn_reference','value'=>$ref),array('key'=>'_ssn_channel','value'=>array($channel,'all'),'compare'=>'IN'))));
        return !empty($matches);
    }
    private static function back($result) {
        wp_safe_redirect(add_query_arg(array('page'=>'ss-notifications','result'=>$result),admin_url('admin.php')),303);
        exit;
    }
    public static function create() {
        self::guard('ss_notification_create');
        $ref = self::reference(trim(self::input('reference')));
        $channel = self::input('channel');
        $subject = self::line('subject',160);
        $body = self::text('body',4000);
        if (!$ref || !isset(self::channels()[$channel]) || !$subject || !$body) self::back('invalid');
        $id = wp_insert_post(wp_slash(array('post_type'=>self::TYPE,'post_status'=>'private','post_title'=>$subject,'post_author'=>get_current_user_id(),'meta_input'=>array('_ssn_reference'=>$ref,'_ssn_channel'=>$channel,'_ssn_body'=>$body,'_ssn_review'=>'draft'))), true);
        self::back(is_wp_error($id) || !$id ? 'error' : 'saved');
    }
    public static function review() {
        self::guard('ss_notification_review');
        $id = absint(self::input('record'));
        $post = get_post($id);
        if (!$post || $post->post_type !== self::TYPE || $post->post_status !== 'private') self::back('invalid');
        $choice = self::input('review');
        $evidence = self::line('evidence',500);
        $ref = get_post_meta($id,'_ssn_reference',true);
        $channel = get_post_meta($id,'_ssn_channel',true);
        if (!in_array($choice,array('draft','reviewed','hold'),true)) self::back('invalid');
        if ($choice === 'reviewed' && (self::blocked($ref,$channel) || $evidence === '')) self::back('blocked');
        update_post_meta($id,'_ssn_evidence',wp_slash($evidence));
        update_post_meta($id,'_ssn_reviewed_by',get_current_user_id());
        update_post_meta($id,'_ssn_reviewed_at',gmdate('c'));
        update_post_meta($id,'_ssn_review',$choice);
        self::back('saved');
    }
    public static function suppress() {
        self::guard('ss_notification_suppress');
        $ref = self::reference(trim(self::input('reference')));
        $channel = self::input('channel');
        if (!$ref || !in_array($channel,array('email','sms','all'),true)) self::back('invalid');
        $id = wp_insert_post(wp_slash(array('post_type'=>self::SUPPRESS,'post_status'=>'private','post_title'=>'Contact opt-out','post_author'=>get_current_user_id(),'meta_input'=>array('_ssn_reference'=>$ref,'_ssn_channel'=>$channel))),true);
        self::back(is_wp_error($id) || !$id ? 'error' : 'suppressed');
    }
    private static function label($text) { echo '<p><strong>'.esc_html($text).'</strong></p>'; }
    public static function screen() {
        if (!current_user_can('manage_options')) wp_die('Access denied.', '', array('response'=>403));
        $action = esc_url(admin_url('admin-post.php'));
        echo '<div class="wrap"><h1>Notification drafts</h1><p>Internal planning only. No delivery, scheduling, recipient address collection or messaging provider connection. Enter an internal business reference, not contact details. A review is not consent to send; check permissions, opt-outs and applicable law before any separate communication.</p>';
        $result = isset($_GET['result']) && is_string($_GET['result']) ? sanitize_key(wp_unslash($_GET['result'])) : '';
        $messages = array('saved'=>'Record saved. No message sent.','invalid'=>'Invalid fields.','error'=>'Unable to save record.','blocked'=>'Opt-out or missing review evidence; review blocked.','suppressed'=>'Opt-out recorded.');
        if (isset($messages[$result])) echo '<p role="status">'.esc_html($messages[$result]).'</p>';
        echo '<h2>Create draft</h2><form method="post" action="'.$action.'"><input type="hidden" name="action" value="ss_notification_create">';
        wp_nonce_field('ss_notification_create');
        echo '<p><label>Business reference <input required name="reference" maxlength="80" pattern="[A-Za-z0-9_-]+"></label></p><p><label>Channel <select name="channel">';
        foreach (self::channels() as $key=>$label) echo '<option value="'.esc_attr($key).'">'.esc_html($label).'</option>';
        echo '</select></label></p><p><label>Subject <input required name="subject" maxlength="160"></label></p><p><label>Draft text<br><textarea required name="body" rows="5" cols="65" maxlength="4000"></textarea></label></p>';
        submit_button('Save draft');
        echo '</form><h2>Record contact opt-out</h2><form method="post" action="'.$action.'"><input type="hidden" name="action" value="ss_notification_suppress">';
        wp_nonce_field('ss_notification_suppress');
        echo '<p><label>Business reference <input name="reference" required maxlength="80" pattern="[A-Za-z0-9_-]+"></label> <label>Channel <select name="channel"><option value="all">All external notification channels</option><option value="email">Email</option><option value="sms">SMS</option></select></label></p>';
        submit_button('Record opt-out');
        echo '</form><h3>Recent opt-outs (latest 50)</h3><ul>';
        foreach (get_posts(array('post_type'=>self::SUPPRESS,'post_status'=>'private','posts_per_page'=>50,'orderby'=>'ID','order'=>'DESC')) as $suppression) {
            echo '<li>'.esc_html(get_post_meta($suppression->ID,'_ssn_reference',true).' | '.get_post_meta($suppression->ID,'_ssn_channel',true)).'</li>';
        }
        echo '</ul><h2>Draft history (latest 50)</h2>';
        $drafts = get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>50,'orderby'=>'ID','order'=>'DESC'));
        foreach ($drafts as $post) {
            $id = $post->ID;
            $ref = get_post_meta($id,'_ssn_reference',true);
            $channel = get_post_meta($id,'_ssn_channel',true);
            $blocked = self::blocked($ref,$channel);
            $review = $blocked ? 'BLOCKED - opt-out' : get_post_meta($id,'_ssn_review',true);
            echo '<section style="border:1px solid #ccd0d4;padding:12px;margin:8px 0;background:white"><h3>'.esc_html($post->post_title).'</h3><p>'.esc_html($ref.' | '.$channel.' | '.$review).'</p><pre style="white-space:pre-wrap">'.esc_html(get_post_meta($id,'_ssn_body',true)).'</pre><p>Last review evidence: '.esc_html(get_post_meta($id,'_ssn_evidence',true)).'</p><form method="post" action="'.$action.'"><input type="hidden" name="action" value="ss_notification_review"><input type="hidden" name="record" value="'.(int)$id.'">';
            wp_nonce_field('ss_notification_review');
            echo '<label>Review state <select name="review"><option value="draft">Draft</option><option value="hold">Hold</option>';
            if (!$blocked) echo '<option value="reviewed">Reviewed (not sent)</option>';
            echo '</select></label> <label>Evidence summary <input name="evidence" maxlength="500" value="'.esc_attr(get_post_meta($id,'_ssn_evidence',true)).'"></label> <button class="button">Save review</button></form></section>';
        }
        if (!$drafts) echo '<p>No drafts.</p>';
        echo '</div>';
    }
}
SparkSprint_Notifications::boot();
