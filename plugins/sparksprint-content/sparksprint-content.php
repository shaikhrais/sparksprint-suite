<?php
/**
 * Plugin Name: SparkSprint Content Approval
 * Description: Private draft, review and content approval workflow; no publishing.
 * Version: 0.1.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * Text Domain: sparksprint-content
 */
defined('ABSPATH') || exit;
final class SparkSprint_Content {
    const TYPE = 'ss_content_record';
    const SLUG = 'sparksprint-content';
    const ACTION = 'ss_content_save';
    const CAP = 'manage_options';

    public static function boot() {
        add_action('init', array(__CLASS__, 'register'));
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_' . self::ACTION, array(__CLASS__, 'handle'));
    }

    public static function register() {
        // No public route, built-in editing, public REST, or feed.
        register_post_type(self::TYPE, array(
            'label' => 'SparkSprint Content Approval',
            'public' => false,
            'publicly_queryable' => false,
            'show_ui' => false,
            'show_in_rest' => false,
            'show_in_nav_menus' => false,
            'show_in_admin_bar' => false,
            'can_export' => false,
            'map_meta_cap' => false,
            'capabilities' => array_fill_keys(array(
                'edit_post','read_post','delete_post','edit_posts','edit_others_posts',
                'publish_posts','read_private_posts','delete_posts','delete_private_posts',
                'delete_published_posts','delete_others_posts','edit_private_posts',
                'edit_published_posts','create_posts'
            ), self::CAP),
            'exclude_from_search' => true,
            'rewrite' => false,
            'query_var' => false,
            'supports' => array('title', 'editor'),
        ));
    }

    public static function menu() {
        add_menu_page('SparkSprint Content Approval', 'Content Approval', self::CAP, self::SLUG, array(__CLASS__, 'screen'), 'dashicons-clipboard', 65);
    }

    private static function field($key) {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }
    private static function check_access() {
        if (!current_user_can(self::CAP)) wp_die('Access denied.', '', array('response' => 403));
    }
    private static function limit($s, $length) {
        return function_exists('mb_substr') ? mb_substr($s, 0, $length) : substr($s, 0, $length);
    }
    private static function record($id) {
        $post = get_post($id);
        if (!$post || $post->post_type !== self::TYPE || $post->post_status !== 'private') return null;
        $data = json_decode($post->post_content, true);
        return is_array($data) && isset($data['version'], $data['status']) && is_int($data['version']) ? array($post, $data) : null;
    }
    private static function url($args = array()) {
        return add_query_arg(array_merge(array('page' => self::SLUG), $args), admin_url('admin.php'));
    }
    private static function fail($message) {
        wp_die(esc_html($message), '', array('response' => 400, 'back_link' => true));
    }
    public static function statuses() {
        return array('draft'=>'Return to draft','review'=>'Submit for review','approved'=>'Record approval','archived'=>'Archive');
    }
    public static function transitions() {
        return array('draft'=>array('review'),'review'=>array('draft','approved'),'approved'=>array('draft','archived'),'archived'=>array());
    }
    public static function handle() {
        self::check_access();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.', '', array('response' => 405));
        check_admin_referer(self::ACTION);
        $id = absint(self::field('id'));
        $verb = self::field('verb');
        $record = $id ? self::record($id) : null;
        if ($id && !$record) self::fail('Record not found.');
        $actor = get_current_user_id();
        $time = current_time('mysql', true);
        if ($verb === 'save') {
            if ($record && $record[1]['status'] !== 'draft') self::fail('Return the record to draft before editing.');
            $title = self::limit(sanitize_text_field(self::field('title')), 160);
            if ($title === '') self::fail('Title is required.');
            $data = self::read_fields();
            $data['status'] = 'draft';
            $data['version'] = $record ? $record[1]['version'] + 1 : 1;
            $data['history'] = $record ? ($record[1]['history'] ?? array()) : array();
        } else {
            if (!$record) self::fail('Record required.');
            $title = $record[0]->post_title;
            $data = $record[1];
            $allowed = self::transitions()[$data['status']] ?? array();
            if (!in_array($verb, $allowed, true)) self::fail('Invalid workflow transition.');
            self::validate_transition($verb, $data);
            $data['status'] = $verb;
            $data['version']++;
        }
        if ($record && (string)$record[1]['version'] !== self::field('version')) self::fail('This record changed; reload before saving.');
        $data['history'][] = array('actor' => $actor, 'time_utc' => $time, 'event' => $verb);
        $encoded = wp_json_encode($data);
        if (!$encoded || strlen($encoded) > 1000000) self::fail('Record exceeds storage limit.');
        $postarr = array('post_type' => self::TYPE, 'post_title' => $title, 'post_status' => 'private', 'post_content' => $encoded);
        if ($id) $postarr['ID'] = $id;
        $result = wp_insert_post(wp_slash($postarr), true);
        if (is_wp_error($result) || !$result) self::fail('Storage failed. No success is claimed.');
        $saved = self::record($result);
        if (!$saved || $saved[1] !== $data) self::fail('Stored record could not be verified. Inspect it before retrying.');
        wp_safe_redirect(self::url(array('ss_id' => $result, 'ss_saved' => '1')), 303);
        exit;
    }

    private static function hidden($id, $version, $verb = 'save') {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(self::ACTION);
        printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d"><input type="hidden" name="version" value="%d"><input type="hidden" name="verb" value="%s">', esc_attr(self::ACTION), $id, $version, esc_attr($verb));
    }

    private static function input($label, $name, $value, $type = 'text') {
        printf('<p><label>%s <input class="regular-text" type="%s" name="%s" value="%s"></label></p>', esc_html($label), esc_attr($type), esc_attr($name), esc_attr($value));
    }

    private static function textarea($label, $name, $value) {
        printf('<p><label>%s<br><textarea class="large-text" rows="5" name="%s">%s</textarea></label></p>', esc_html($label), esc_attr($name), esc_textarea($value));
    }

    private static function select_field($label, $name, $value, $choices) {
        printf('<p><label>%s <select name="%s">', esc_html($label), esc_attr($name));
        foreach ($choices as $key => $text) printf('<option value="%s" %s>%s</option>', esc_attr($key), selected($value, $key, false), esc_html($text));
        echo '</select></label></p>';
    }

    public static function screen() {
        self::check_access();
        $id = isset($_GET['ss_id']) && is_string($_GET['ss_id']) ? absint($_GET['ss_id']) : 0;
        $record = $id ? self::record($id) : null;
        if ($id && !$record) self::fail('Record unavailable.');
        $data = $record ? $record[1] : array('status'=>'draft','version'=>0);
        echo '<div class="wrap"><h1>SparkSprint Content Approval</h1>';
        echo '<p>Private planning only. No publishing, sending or processing patient data. Approval is a recorded human review.</p>';
        if (isset($_GET['ss_saved']) && $_GET['ss_saved'] === '1') echo '<p role="status">Record saved.</p>';
        printf('<p><a href="%s">New record</a></p>', esc_url(self::url()));
        if ($data['status'] === 'draft') {
            self::hidden($id, $data['version']);
            self::input('Title', 'title', $record ? $record[0]->post_title : '');
            self::form_fields($data);
            submit_button('Save draft'); echo '</form>';
        }
        if ($record) {
            printf('<h2>%s</h2><p>Status: %s; version %d.</p>', esc_html($record[0]->post_title), esc_html(self::statuses()[$data['status']] ?? $data['status']), $data['version']);
            self::summary_fields($data);
            foreach (self::transitions()[$data['status']] ?? array() as $verb) {
                self::hidden($id, $data['version'], $verb);
                self::transition_form($verb, $data);
                submit_button(self::statuses()[$verb], 'secondary'); echo '</form>';
            }
            echo '<h3>Workflow history (UTC)</h3><ul>';
            foreach (array_reverse($data['history'] ?? array()) as $event) printf('<li>%s — user #%d — %s</li>', esc_html($event['time_utc']), (int)$event['actor'], esc_html($event['event']));
            echo '</ul>';
        }
        $page = isset($_GET['ss_page']) && is_string($_GET['ss_page']) ? max(1, absint($_GET['ss_page'])) : 1;
        $query = new WP_Query(array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>25,'paged'=>$page,'orderby'=>'modified','order'=>'DESC'));
        echo '<h2>Records</h2><table class="widefat"><thead><tr><th>Title</th><th>Status</th><th>Last modified</th></tr></thead><tbody>';
        foreach ($query->posts as $item) {
            $rec = self::record($item->ID);
            if (!$rec) continue;
            printf('<tr><td><a href="%s">%s</a></td><td>%s</td><td>%s</td></tr>', esc_url(self::url(array('ss_id'=>$item->ID,'ss_page'=>$page))), esc_html($item->post_title), esc_html(self::statuses()[$rec[1]['status']] ?? 'Unknown'), esc_html($item->post_modified));
        }
        echo '</tbody></table><p>';
        if ($page > 1) printf('<a href="%s">Previous</a> ', esc_url(self::url(array('ss_page'=>$page-1))));
        if ($page < $query->max_num_pages) printf('<a href="%s">Next</a>', esc_url(self::url(array('ss_page'=>$page+1))));
        echo '</p></div>';
    }

    private static function sectors() {
        return array('general'=>'General business', 'rmt'=>'Registered massage therapy (Ontario)', 'physio'=>'Physiotherapy (Ontario)', 'healthcare'=>'Other regulated healthcare');
    }
    private static function read_fields() {
        $sector = self::field('sector');
        $channel = self::limit(sanitize_text_field(self::field('channel')), 80);
        $body = self::limit(sanitize_textarea_field(self::field('body')), 20000);
        if (!isset(self::sectors()[$sector]) || $channel === '' || $body === '') self::fail('Sector, channel and draft content are required.');
        return array('sector'=>$sector, 'channel'=>$channel, 'body'=>$body,
            'source'=>self::limit(sanitize_textarea_field(self::field('source')), 2000),
            'approval'=>null);
    }
    private static function validate_transition($verb, &$data) {
        if ($verb === 'review' || $verb === 'draft') $data['approval'] = null;
        if ($verb === 'approved') {
            if (self::field('factual') !== '1') self::fail('Confirm accuracy and permissions.');
            $note = self::limit(sanitize_textarea_field(self::field('note')), 1000);
            if ($note === '') self::fail('Approval evidence/reference is required.');
            $clinician = self::limit(sanitize_text_field(self::field('clinician')), 160);
            if ($data['sector'] !== 'general') {
                if ($clinician === '' || self::field('clinical') !== '1') self::fail('Document approval by the responsible authorized clinician and profession-specific review.');
                if ($data['sector'] === 'rmt' && self::field('rmt_review') !== '1') self::fail('Ontario RMT advertising review must be confirmed.');
            }
            $data['approval'] = array('recorded_by'=>get_current_user_id(), 'time_utc'=>current_time('mysql', true), 'reference'=>$note,'clinician'=>$clinician);
        }
    }
    private static function form_fields($data) {
        self::select_field('Industry / profession', 'sector', $data['sector'] ?? 'general', self::sectors());
        self::input('Channel (e.g. blog, social)', 'channel', $data['channel'] ?? '');
        self::textarea('Draft content (no patient-identifiable information)', 'body', $data['body'] ?? '');
        self::textarea('Claim sources and permission references', 'source', $data['source'] ?? '');
    }
    private static function summary_fields($data) {
        printf('<p>Sector: %s; channel: %s</p><pre style="white-space:pre-wrap">%s</pre><p>Sources: %s</p>', esc_html(self::sectors()[$data['sector']] ?? ''), esc_html($data['channel'] ?? ''), esc_html($data['body'] ?? ''), esc_html($data['source'] ?? ''));
        if (!empty($data['approval'])) {
            $a=$data['approval'];
            printf('<p>Approval recorded by user #%d at %s UTC. Evidence: %s. Clinician: %s.</p>', (int)$a['recorded_by'], esc_html($a['time_utc']), esc_html($a['reference']), esc_html($a['clinician']));
        }
    }
    private static function transition_form($verb, $data) {
        if ($verb !== 'approved') return;
        echo '<p><label><input name="factual" type="checkbox" value="1" required> Claims checked for accuracy, permission, and applicable advertising standards.</label></p>';
        self::textarea('Actual approval evidence/reference (not patient details)', 'note', '');
        if ($data['sector'] !== 'general') {
            self::input('Responsible authorized clinician name as verified', 'clinician', '');
            echo '<p><label><input name="clinical" type="checkbox" value="1" required> I record actual clinician approval and profession-specific advertising review.</label></p>';
            if ($data['sector'] === 'rmt') echo '<p><label><input name="rmt_review" type="checkbox" value="1" required> Ontario RMT review: no testimonials, unverified/superiority claims, misleading specialty designations or CMTO logo; registered names and accurate factual details.</label> <a href="https://www.cmto.com/rules/standard-of-practice-advertising-and-social-media/" target="_blank" rel="noopener noreferrer">CMTO standard</a></p>';
        }
        echo '<p>Approval is a record only; nothing is published.</p>';
    }

}
SparkSprint_Content::boot();
