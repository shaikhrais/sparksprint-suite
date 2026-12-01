<?php
/**
 * Plugin Name: SparkSprint Leads
 * Description: Private, consent-aware inquiry register and manual lead management. No sending or tracking.
 * Version: 0.1.6
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * Text Domain: sparksprint-leads
 */

if (!defined('ABSPATH')) {
    exit;
}

final class SparkSprint_Leads {
    const VERSION = '0.1.6';
    const PAGE = 'sparksprint-leads';
    const CAP = 'manage_options';
    const CONSENT_VERSION = '2026-11-27-v1';

    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('elementor_pro/forms/actions/register',array(__CLASS__,'register_elementor'));
        add_shortcode('sparksprint_lead_form', array(__CLASS__, 'form'));
        add_action('template_redirect',array(__CLASS__,'audit_nocache'),0);
        add_action('admin_post_nopriv_sparksprint_lead_submit', array(__CLASS__, 'submit'));
        add_action('admin_post_sparksprint_lead_submit', array(__CLASS__, 'submit'));
        add_action('admin_post_sparksprint_lead_create', array(__CLASS__, 'admin_create'));
        add_action('admin_post_sparksprint_lead_update', array(__CLASS__, 'admin_update'));
    }

    public static function audit_nocache(){if(wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)==='/free-website-seo-audit/'){if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);nocache_headers();}}
    /** Explicit opt-in Elementor action; never reads unrelated forms. */
    public static function register_elementor($registrar) {
        if(!class_exists('\\ElementorPro\\Modules\\Forms\\Classes\\Action_Base'))return;
        require_once __DIR__.'/includes/elementor-inquiry.php';
        $registrar->register(new SparkSprint_Elementor_Inquiry_Action());
    }
    /** Convert only configured and validated Elementor fields; no inferred marketing permission. */
    public static function elementor_input($fields,$service='Other') {
        if(!is_array($fields)||count($fields)>16||!in_array($service,self::services(),true))return null;
        $out=['business'=>'','email'=>'','contact_name'=>'','phone'=>'','website'=>'','service'=>$service,'inquiry_message'=>'','reply_consent'=>'','marketing_consent'=>'0'];
        $emails=0;
        foreach($fields as $key=>$field){
            if(!is_string($key)||!is_array($field)||!is_string($field['type']??null))return null;
            $type=$field['type'];$value=$field['value']??null;
            if($key==='ss_reply_consent'&&$type==='checkbox'){
                if($value==='1'||$value===['1'])$out['reply_consent']='1';
                continue;
            }
            if(!is_string($value)||strlen($value)>8000)continue;
            if($key==='ss_business'&&$type==='text')$out['business']=$value;
            elseif($type==='email'){$emails++;$out['email']=$value;}
            elseif($key==='name'&&$type==='text')$out['contact_name']=$value;
            elseif($type==='tel')$out['phone']=$value;
            elseif($key==='ss_website'&&in_array($type,['url','text'],true))$out['website']=$value;
            elseif($type==='textarea')$out['inquiry_message']=$value;
        }
        return $emails===1&&$out['business']!==''&&$out['reply_consent']==='1'?wp_slash($out):null;
    }
    public static function elementor_capture($fields,$service) {
        $input=self::elementor_input($fields,$service);if(!$input)return false;
        $ip=$_SERVER['REMOTE_ADDR']??'';if(!is_string($ip)||!filter_var($ip,FILTER_VALIDATE_IP))$ip='unknown';
        $bucket='sslead_elementor_'.substr(hash_hmac('sha256',$ip,wp_salt('nonce')),0,32);
        $n=(int)get_transient($bucket);if($n>=10)return false;
        if(!set_transient($bucket,$n+1,600))return false;
        $result=self::create($input,true);
        if($result==='created')do_action('sparksprint_public_lead_saved','website_inquiry');
        return $result==='created'||$result==='duplicate';
    }
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'sparksprint_leads';
    }

    public static function install($network_wide = false) {
        if ($network_wide && is_multisite()) {
            wp_die('Activate SparkSprint Leads on individual sites only.');
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $collation = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            email_key char(64) NOT NULL,
            email varchar(254) NOT NULL,
            business varchar(191) NOT NULL,
            contact_name varchar(191) NOT NULL DEFAULT '',
            phone varchar(60) NOT NULL DEFAULT '',
            website varchar(500) NOT NULL DEFAULT '',
            industry varchar(100) NOT NULL DEFAULT '',
            location varchar(191) NOT NULL DEFAULT '',
            service varchar(50) NOT NULL DEFAULT '',
            source varchar(30) NOT NULL,
            status varchar(30) NOT NULL DEFAULT 'New',
            reply_consent tinyint(1) unsigned NOT NULL DEFAULT 0,
            marketing_consent tinyint(1) unsigned NOT NULL DEFAULT 0,
            consent_version varchar(30) NOT NULL DEFAULT '',
            consent_at datetime NULL,
            opted_out tinyint(1) unsigned NOT NULL DEFAULT 0,
            opted_out_at datetime NULL,
            followup date NULL,
            notes text NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY email_key (email_key),
            KEY status (status),
            KEY followup (followup)
        ) {$collation};");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            wp_die('SparkSprint Leads could not create its private storage.');
        }
        update_option('sparksprint_leads_schema_version', self::VERSION, false);
    }

    public static function statuses() {
        return array('New', 'Qualified', 'Contacted', 'Interested', 'Appointment Booked', 'Proposal Sent', 'Negotiation', 'Won', 'Lost');
    }

    public static function services() {
        return array('Website audit', 'Website development', 'Social media', 'Graphic design', 'SEO / local SEO', 'Advertising', 'Other');
    }

    private static function field($input, $key) {
        return isset($input[$key]) && is_string($input[$key]) ? wp_unslash($input[$key]) : '';
    }

    private static function limit($value, $length) {
        return function_exists('mb_substr') ? mb_substr($value, 0, $length) : substr($value, 0, $length);
    }

    public static function social_plan($raw) {
        if(!is_string($raw)||$raw===''||strlen($raw)>2048)return '';
        $p=json_decode($raw,true);
        if(!is_array($p)||!isset($p['posts'],$p['platforms'],$p['extras'])||!in_array($p['posts'],array('4 posts','8 posts','12 posts','Custom volume'),true)||!is_array($p['platforms'])||!is_array($p['extras']))return '';
        $platforms=array('Instagram','Facebook','LinkedIn','TikTok','YouTube','Pinterest','Google Business Profile');
        $extras=array('Short videos','Landing page','SEO review','Advertising management','Graphic design','Email marketing');
        foreach(array('platforms'=>$platforms,'extras'=>$extras) as $key=>$allowed){
            if(count($p[$key])>count($allowed))return '';
            foreach($p[$key] as $v)if(!is_string($v)||!in_array($v,$allowed,true))return '';
        }
        return 'Requested social media plan (quote only): '.$p['posts'].' per month; Platforms: '.(implode(', ',array_unique($p['platforms']))?:'None selected').'; Extras: '.(implode(', ',array_unique($p['extras']))?:'None selected');
    }

    /** Validation only; the plugin does not fetch or verify website reachability. */
    public static function normalize_website($raw) {
        if(!is_string($raw))return null;
        $raw=trim($raw);
        if($raw==='')return '';
        $url=esc_url_raw($raw,array('http','https'));
        return $url&&wp_parse_url($url,PHP_URL_HOST)&&strlen($url)<=500?$url:null;
    }

    public static function validate($input, $public) {
        $email_raw = trim(self::field($input, 'email'));
        $email = strtolower(sanitize_email($email_raw));
        $business = self::limit(sanitize_text_field(self::field($input, 'business')), 191);
        if (!$business || strlen($email) > 254 || !is_email($email) || strtolower($email_raw) !== $email) {
            return new WP_Error('invalid', 'Enter a business name and a valid email.');
        }
        $service = self::field($input, 'service');
        if (!in_array($service, self::services(), true)) {
            return new WP_Error('invalid', 'Choose a listed service.');
        }
        if ($public && self::field($input, 'reply_consent') !== '1') {
            return new WP_Error('consent', 'Permission to reply is required for this inquiry.');
        }
        $website = self::normalize_website(self::field($input,'website'));
        if ($website === null) {
            return new WP_Error('invalid_url', 'Enter a valid website URL, or leave it blank.');
        }
        return array(
            'email_key' => hash('sha256', $email),
            'email' => $email,
            'business' => $business,
            'contact_name' => self::limit(sanitize_text_field(self::field($input, 'contact_name')), 191),
            'phone' => self::limit(sanitize_text_field(self::field($input, 'phone')), 60),
            'website' => $website,
            'industry' => self::limit(sanitize_text_field(self::field($input, 'industry')), 100),
            'location' => self::limit(sanitize_text_field(self::field($input, 'location')), 191),
            'service' => $service,
            'source' => $public ? 'Website request' : 'Manual research',
            'reply_consent' => $public ? 1 : 0,
            'marketing_consent' => $public && self::field($input, 'marketing_consent') === '1' ? 1 : 0,
            'consent_version' => $public ? self::CONSENT_VERSION : '',
            'consent_at' => $public ? current_time('mysql', true) : null,
            'created_at' => current_time('mysql', true),
            'updated_at' => current_time('mysql', true),
            'notes' => $public ? self::limit(trim(($service==='Social media'?self::social_plan(self::field($input,'ss_social_plan')):'').' '.sanitize_textarea_field(self::field($input,'inquiry_message'))),2000) : '',
        );
    }

    /** Internal API only; controllers authenticate/validate before writing. */
    public static function create($input, $public) {
        global $wpdb;
        $data = self::validate($input, $public);
        if (is_wp_error($data)) {
            return $data;
        }
        $table = self::table();
        $find = $wpdb->prepare("SELECT id FROM {$table} WHERE email_key = %s", $data['email_key']);
        if ($wpdb->get_var($find)) {
            return 'duplicate';
        }
        $old_suppress = $wpdb->suppress_errors(true);
        $inserted = $wpdb->insert($table, $data);
        $wpdb->suppress_errors($old_suppress);
        if ($inserted !== false) {
            return 'created';
        }
        // Unique index prevents a simultaneous duplicate request from replacing consent or records.
        return $wpdb->get_var($find) ? 'duplicate' : new WP_Error('storage', 'Could not save request.');
    }

    private static function public_redirect($status,$token='') {
        $referer = wp_get_referer();
        $base = wp_validate_redirect($referer ?: home_url('/'), home_url('/'));
        $args=['ss_lead'=>$status];
        if($token!==''&&wp_parse_url($base,PHP_URL_PATH)==='/free-website-seo-audit/')$args['ss_audit_receipt']=$token;
        nocache_headers();
        wp_safe_redirect(add_query_arg($args,remove_query_arg(['ss_lead','ss_audit_receipt'],$base)),303);
        exit;
    }

    public static function submit() {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('Method not allowed.', '', array('response' => 405));
        }
        if (!wp_verify_nonce(self::field($_POST, 'ss_lead_nonce'), 'sparksprint_lead_submit')) {
            self::public_redirect('retry');
        }
        if (!empty($_POST['website_confirm'])) {
            // Avoid storing obvious automated submissions.
            self::public_redirect('received');
        }
        // A coarse, short-lived local throttle; no raw IP is deliberately retained.
        $address = sanitize_text_field($_SERVER['REMOTE_ADDR'] ?? '');
        if ($address !== '') {
            $bucket = 'sslead_' . substr(hash_hmac('sha256', $address, wp_salt('nonce')), 0, 32);
            $attempts = (int) get_transient($bucket);
            if ($attempts >= 10) {
                self::public_redirect('retry');
            }
            set_transient($bucket, $attempts + 1, 10 * MINUTE_IN_SECONDS);
        }
        $result = self::create($_POST, true);
        $receipt='';
        // Internal success signal only: no personal data or external tracking.
        // A duplicate, honeypot, or failed write is not a new conversion.
        if ($result === 'created') {
            do_action('sparksprint_public_lead_saved', 'website_inquiry');
            do_action('sparksprint_shortcode_lead_notice', 'website_inquiry');
            if(self::field($_POST,'service')==='Website audit'&&wp_parse_url(wp_get_referer()?:'',PHP_URL_PATH)==='/free-website-seo-audit/'){
                $candidate=bin2hex(random_bytes(16));if(set_transient('ss_audit_receipt_'.hash('sha256',$candidate),'created',300))$receipt=$candidate;
            }
        }
        self::public_redirect(is_wp_error($result) ? 'retry' : 'received',$receipt);
    }

    private static function fields($default_service='') {
        $fields = array('business' => array('Business name', 'text', 191, true),
            'contact_name' => array('Contact name', 'text', 191, false),
            'email' => array('Business email', 'email', 254, true),
            'phone' => array('Business phone (optional)', 'tel', 60, false),
            'website' => array('Website URL (optional)', 'url', 500, false),
            'industry' => array('Industry (optional)', 'text', 100, false),
            'location' => array('City / region (optional)', 'text', 191, false));
        foreach ($fields as $name => $spec) {
            printf('<p><label>%s<br><input name="%s" type="%s" maxlength="%d" %s></label></p>',
                esc_html($spec[0]), esc_attr($name), esc_attr($spec[1]), (int) $spec[2], $spec[3] ? 'required' : '');
        }
        echo '<p><label>Service<br><select name="service" required><option value="">Choose a service</option>';
        foreach (self::services() as $service) {
            printf('<option value="%s"%s>%s</option>', esc_attr($service), $service===$default_service?' selected':'', esc_html($service));
        }
        echo '</select></label></p>';
    }

    public static function form($atts=array()) {
        ob_start();
        $notice = sanitize_key(self::field($_GET, 'ss_lead'));
        if ($notice === 'received') {
            echo '<p role="status">Thank you. Your inquiry has been received or is already on file.</p>';
        } elseif ($notice === 'retry') {
            echo '<p role="alert">We could not record this inquiry. Please refresh, check your fields and try again later.</p>';
        }
        $social_mode=is_array($atts)&&($atts['social_plan']??'')==='1';
        $audit_mode=is_array($atts)&&($atts['audit']??'')==='1'&&!$social_mode;
        if($audit_mode)echo '<style>.ss-audit-form{max-width:760px;margin:20px auto;padding:24px;border:1px solid #64748b;border-radius:12px;background:#f8fafc;color:#162438;box-sizing:border-box}.ss-audit-form label{font-weight:650;color:#1e293b}.ss-audit-form input:not([type=hidden]):not([type=checkbox]){display:block;width:100%;border:1px solid #64748b;border-radius:7px;padding:10px;box-sizing:border-box;background:white;color:#162438}.ss-audit-form input::placeholder{color:#475569;opacity:1}.ss-audit-form input:focus-visible,.ss-audit-form button:focus-visible{outline:2px solid #4632da;outline-offset:2px}.ss-audit-form button{background:#4632da;color:white;padding:12px 20px;border:1px solid #4632da;border-radius:8px;font-weight:650}.ss-audit-form p{margin:12px 0}</style>';
        printf('<form method="post" action="%s" class="sparksprint-lead-form%s">', esc_url(admin_url('admin-post.php')),$audit_mode?' ss-audit-form':'');
        echo '<input type="hidden" name="action" value="sparksprint_lead_submit">';
        wp_nonce_field('sparksprint_lead_submit', 'ss_lead_nonce');
        if($audit_mode){
            echo '<input type="hidden" name="service" value="Website audit"><p><label>Business name<br><input name="business" type="text" maxlength="191" required></label></p><p><label>Business email<br><input name="email" type="email" maxlength="254" required></label></p><p><label>Website URL<br><input name="website" type="url" maxlength="500" required placeholder="https://yourwebsite.ca/"></label></p><p><label>Contact name (optional)<br><input name="contact_name" maxlength="191"></label></p><p><label>Phone (optional)<br><input name="phone" type="tel" maxlength="60"></label></p>';
        }else self::fields($social_mode?'Social media':'');
        if($social_mode)echo '<input type="hidden" name="ss_social_plan" value=""><p>For this quotation request, choose Social media as the service.</p>';
        echo '<p>Business contact details only. Do not submit medical, patient, financial or other sensitive information.</p>';
        $policy = get_privacy_policy_url();
        if ($policy) {
            printf('<p><a href="%s">Privacy policy</a></p>', esc_url($policy));
        }
        echo '<p><label><input type="checkbox" name="reply_consent" value="1" required> I agree to be contacted about this business inquiry.</label></p>';
        echo '<p><label><input type="checkbox" name="marketing_consent" value="1"> Optional: I agree to receive marketing updates from this business. I can withdraw consent at any time.</label></p>';
        echo '<div hidden aria-hidden="true"><label>Leave blank <input name="website_confirm" tabindex="-1" autocomplete="off"></label></div>';
        echo '<p><button type="submit">'.($audit_mode?'Request my free audit':'Request a consultation').'</button></p></form>';
        return ob_get_clean();
    }

    private static function admin_guard($action) {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('Method not allowed.', '', array('response' => 405));
        }
        if (!current_user_can(self::CAP)) {
            wp_die('Access denied.', '', array('response' => 403));
        }
        check_admin_referer($action);
    }

    private static function admin_redirect($status) {
        wp_safe_redirect(add_query_arg(array('page' => self::PAGE, 'ss_result' => $status), admin_url('admin.php')), 303);
        exit;
    }

    public static function admin_create() {
        self::admin_guard('sparksprint_lead_create');
        $result = self::create($_POST, false);
        self::admin_redirect(is_wp_error($result) ? 'invalid' : $result);
    }

    public static function valid_followup($value) {
        if ($value === '') {
            return null;
        }
        $date = date_create_immutable_from_format('!Y-m-d', $value, new DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d') === $value ? $value : false;
    }

    public static function admin_update() {
        self::admin_guard('sparksprint_lead_update');
        global $wpdb;
        $id = absint(self::field($_POST, 'lead_id'));
        $status = self::field($_POST, 'status');
        $followup = self::valid_followup(self::field($_POST, 'followup'));
        $table = self::table();
        if (!$id || !in_array($status, self::statuses(), true) || $followup === false) {
            self::admin_redirect('invalid');
        }
        $lead = $wpdb->get_row($wpdb->prepare("SELECT id, opted_out FROM {$table} WHERE id = %d", $id));
        if (!$lead) {
            self::admin_redirect('invalid');
        }
        $data = array(
            'status' => $status,
            'followup' => $followup,
            'notes' => self::limit(sanitize_textarea_field(self::field($_POST, 'notes')), 4000),
            'updated_at' => current_time('mysql', true),
        );
        // Old forms without this field leave the stored URL unchanged; never touch consent on correction.
        if(isset($_POST['website'])){
            $website=self::normalize_website(is_string($_POST['website'])?wp_unslash($_POST['website']):null);
            if($website===null)self::admin_redirect('invalid');
            $data['website']=$website;
        }
        if (!$lead->opted_out && self::field($_POST, 'opted_out') === '1') {
            $data['opted_out'] = 1;
            $data['opted_out_at'] = current_time('mysql', true);
        }
        // Opt-out is sticky. No admin checkbox can restore consent.
        $updated = $wpdb->update($table, $data, array('id' => $id));
        self::admin_redirect($updated === false ? 'invalid' : 'saved');
    }

    public static function menu() {
        add_menu_page('SparkSprint Leads', 'SparkSprint Leads', self::CAP, self::PAGE, array(__CLASS__, 'screen'), 'dashicons-groups', 58);
    }

    public static function screen() {
        if (!current_user_can(self::CAP)) {
            wp_die('Access denied.', '', array('response' => 403));
        }
        global $wpdb;
        $table = self::table();
        $results = array('created' => 'Lead created.', 'duplicate' => 'Duplicate email. Existing lead and consent were unchanged.', 'saved' => 'Lead updated.', 'invalid' => 'The action could not be completed.');
        $message = sanitize_key(self::field($_GET, 'ss_result'));
        echo '<div class="wrap"><h1>SparkSprint Leads</h1><p>Private lead register. No automated contact. Review permission evidence and opt-outs before any separately approved outreach.</p>';
        if (isset($results[$message])) {
            printf('<p role="status">%s</p>', esc_html($results[$message]));
        }
        $page = max(1, absint(self::field($_GET, 'ss_page')));
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        $pages = max(1, (int) ceil($count / 20));
        $page = min($page, $pages);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", 20, ($page - 1) * 20));
        printf('<p>%d records. Page %d of %d.</p>', $count, $page, $pages);
        echo '<table class="widefat striped" data-ss-record-table="Lead register" data-ss-record-columns="0,1,2"><thead><tr><th>Business / contact</th><th>Service / source</th><th>Permissions</th><th>Manual lead management</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            printf('<tr><td><strong>%s</strong><br>Lead #%d<br>%s<br>%s<br>%s<br>%s<br>%s<br>%s</td>',
                esc_html($row->business), (int) $row->id, esc_html($row->contact_name), esc_html($row->email), esc_html($row->phone), esc_html($row->website), esc_html($row->industry), esc_html($row->location));
            printf('<td>%s<br>%s<br>Created: %s UTC</td><td>', esc_html($row->service), esc_html($row->source), esc_html($row->created_at));
            if ($row->opted_out) {
                echo '<strong>DO NOT CONTACT</strong>';
                printf('<br>%s UTC', esc_html($row->opted_out_at));
            } else {
                printf('Inquiry reply: %s<br>Marketing: %s', $row->reply_consent ? 'Recorded' : 'Unknown', $row->marketing_consent ? 'Recorded' : 'Not recorded');
                if ($row->consent_at) {
                    printf('<br>Consent: %s UTC<br>Version: %s', esc_html($row->consent_at), esc_html($row->consent_version));
                }
            }
            // Similar phone/site are review signals, never automatic merges.
            $similar = 0;
            if ($row->phone !== '') {
                $similar += (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE id <> %d AND phone = %s", $row->id, $row->phone));
            }
            if ($row->website !== '') {
                $similar += (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE id <> %d AND website = %s", $row->id, $row->website));
            }
            if ($similar > 0) {
                echo '<br><strong>Review possible duplicate</strong>';
            }
            printf('</td><td><form method="post" action="%s"><input type="hidden" name="action" value="sparksprint_lead_update"><input type="hidden" name="lead_id" value="%d">', esc_url(admin_url('admin-post.php')), (int) $row->id);
            wp_nonce_field('sparksprint_lead_update');
            echo '<label>Status <select name="status">';
            foreach (self::statuses() as $status) {
                printf('<option value="%s" %s>%s</option>', esc_attr($status), selected($row->status, $status, false), esc_html($status));
            }
            printf('</select></label><br><label>Follow-up date <input type="date" name="followup" value="%s"></label><br><label>Notes (business data only)<br><textarea name="notes" maxlength="4000" rows="3" cols="35">%s</textarea></label><br>', esc_attr($row->followup ?? ''), esc_textarea($row->notes ?? ''));
            printf('<label>Website (clean public HTTP(S) URL for manual audit)<input type="url" name="website" maxlength="500" value="%s"></label><br>',esc_attr($row->website));
            if (!$row->opted_out) {
                echo '<label><input type="checkbox" name="opted_out" value="1"> Record do-not-contact request (cannot be reversed here)</label><br>';
            }
            echo '<button class="button button-primary">Save lead</button></form></td></tr>';
        }
        if (!$rows) {
            echo '<tr><td colspan="4">No leads yet.</td></tr>';
        }
        echo '</tbody></table><p>';
        if ($page > 1) {
            printf('<a class="button" href="%s">Previous</a> ', esc_url(add_query_arg(array('page' => self::PAGE, 'ss_page' => $page - 1), admin_url('admin.php'))));
        }
        if ($page < $pages) {
            printf('<a class="button" href="%s">Next</a>', esc_url(add_query_arg(array('page' => self::PAGE, 'ss_page' => $page + 1), admin_url('admin.php'))));
        }
        echo '</p><h2>Add business lead manually</h2><p>Use publicly supplied business information only. Permission is unknown until separately verified; this form does not grant consent.</p>';
        printf('<form method="post" action="%s"><input type="hidden" name="action" value="sparksprint_lead_create">', esc_url(admin_url('admin-post.php')));
        wp_nonce_field('sparksprint_lead_create');
        self::fields();
        echo '<button class="button button-primary">Add lead</button></form></div>';
    }
}

register_activation_hook(__FILE__, array('SparkSprint_Leads', 'install'));
SparkSprint_Leads::boot();
