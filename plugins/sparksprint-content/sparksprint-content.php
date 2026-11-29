<?php
/**
 * Plugin Name: SparkSprint Content Approval
 * Description: Private customer artwork approval, monthly calendar and internal scheduling; no publishing transport.
 * Version: 0.2.0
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
    const CUSTOMER_ACTION = 'ss_customer_artwork_decision';
    const MONTH_META = '_ss_content_month';
    const DATE_META = '_ss_content_planned_date';
    const STATE_META = '_ss_content_state';
    const MAX_ARTWORK_BYTES = 512000;
    const MAX_ARTWORK_PIXELS = 16000000;

    public static function boot() {
        add_action('init', array(__CLASS__, 'register'));
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_' . self::ACTION, array(__CLASS__, 'handle'));
        add_action('admin_post_' . self::CUSTOMER_ACTION, array(__CLASS__, 'customer_handle'));
        add_action('template_redirect', array(__CLASS__, 'private_response'), 0);
        add_shortcode('sparksprint_customer_content', array(__CLASS__, 'customer_shortcode'));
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
        if (!is_array($data) || !isset($data['version'], $data['status']) || !is_int($data['version'])
            || $data['version']<1 || !is_string($data['status']) || !isset(self::statuses()[$data['status']])) return null;
        // The owner in JSON and the indexed parent must both match. Legacy, unassigned records remain admin-only.
        $owner = $data['customer_id'] ?? 0;
        if (!is_int($owner) || $owner < 0 || (int)$post->post_parent !== $owner) return null;
        if($owner && (!self::valid_date($data['planned_date'] ?? null) || !is_string($data['platform'] ?? null)
            || !isset(self::platforms()[$data['platform']]))) return null;
        return array($post, $data);
    }
    private static function url($args = array()) {
        return add_query_arg(array_merge(array('page' => self::SLUG), $args), admin_url('admin.php'));
    }
    private static function fail($message) {
        wp_die(esc_html($message), '', array('response' => 400, 'back_link' => true));
    }
    public static function statuses() {
        return array('draft'=>'Return to draft','review'=>'Submit for review','changes_requested'=>'Changes requested',
            'customer_approved'=>'Customer approved','approved'=>'Record approval','scheduled'=>'Schedule internal publication',
            'published'=>'Record manually published','archived'=>'Archive');
    }
    public static function status_label($status) {
        $labels=array('draft'=>'Draft','review'=>'Awaiting customer / admin review','changes_requested'=>'Changes requested',
            'customer_approved'=>'Customer approved; admin review pending','approved'=>'Approved','scheduled'=>'Scheduled internally',
            'published'=>'Manually recorded published','archived'=>'Archived');
        return $labels[$status] ?? 'Unknown';
    }
    public static function transitions() {
        return array('draft'=>array('review'),'review'=>array('draft','approved'),
            'changes_requested'=>array('draft'),'customer_approved'=>array('draft','approved'),
            'approved'=>array('draft','scheduled','archived'),'scheduled'=>array('draft','published'),
            'published'=>array('archived'),'archived'=>array());
    }

    /** Customer records require customer decision before final admin approval. */
    public static function admin_transitions($data) {
        $allowed = self::transitions()[$data['status'] ?? ''] ?? array();
        if (!empty($data['customer_id']) && ($data['status'] ?? '') === 'review') return array('draft');
        if (empty($data['customer_id'])) return array_values(array_diff($allowed, array('scheduled')));
        return $allowed;
    }

    private static function customer_profile($id) {
        if (!is_int($id) || $id <= 0 || !class_exists('SparkSprint_Customers')) return null;
        $post = get_post($id);
        if (!$post || $post->post_type !== SparkSprint_Customers::POST_TYPE
            || !in_array($post->post_status, array('publish', 'private'), true)
            || $post->post_password !== '') return null;
        if (!SparkSprint_Customers::valid_status(get_post_meta($id, SparkSprint_Customers::STATUS_META, true))) return null;
        return $post;
    }
    private static function assigned_user($id) {
        if (!self::customer_profile($id)) return 0;
        $user = SparkSprint_Customers::exact_assigned_user($id);
        if (!$user || !SparkSprint_Customers::eligible_user($user)) return 0;
        $account=get_user_by('id',$user);
        if(!$account || !in_array('sparksprint_customer',(array)$account->roles,true) || user_can($account,self::CAP) || !user_can($account,'read')) return 0;
        $ids = SparkSprint_Customers::assigned_ids($user, array('publish','private'), 2);
        return count($ids) === 1 && (int)$ids[0] === $id ? $user : 0;
    }
    public static function current_customer_id() {
        if (!is_user_logged_in() || !current_user_can('read') || current_user_can(self::CAP) || !class_exists('SparkSprint_Customers')) return 0;
        $account=wp_get_current_user();
        if (!in_array('sparksprint_customer',(array)$account->roles,true)) return 0;
        $user = (int)get_current_user_id();
        if (!$user || !SparkSprint_Customers::eligible_user($user)) return 0;
        $ids = SparkSprint_Customers::assigned_ids($user, array('publish','private'), 2);
        if (count($ids) !== 1) return 0;
        $id = (int)$ids[0];
        if(method_exists('SparkSprint_Customers','current_business_id') && SparkSprint_Customers::current_business_id()!==$id) return 0;
        return self::assigned_user($id) === $user ? $id : 0;
    }
    private static function parse_id($value) {
        if (!is_string($value) || !preg_match('/\A(?:0|[1-9][0-9]*)\z/D', $value)) return null;
        $id = filter_var($value, FILTER_VALIDATE_INT, array('options'=>array('min_range'=>0)));
        return $id === false ? null : $id;
    }
    public static function valid_date($value) {
        if (!is_string($value) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $value)) return false;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d') === $value;
    }
    public static function schedule_timestamp($raw) {
        if (!is_string($raw) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}\z/D',$raw)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,new DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d\TH:i') === $raw ? $date->getTimestamp() : null;
    }
    private static function platforms() {
        return array('facebook'=>'Facebook Page','instagram'=>'Instagram Business','tiktok'=>'TikTok Business Center',
            'linkedin'=>'LinkedIn Company Page','youtube'=>'YouTube Studio','pinterest'=>'Pinterest Business');
    }
    /** Require exact client record and recently checked content permission, not an API connection. */
    private static function integration_record($customer_id,$provider) {
        if (!self::customer_profile($customer_id) || !is_string($provider) || !isset(self::platforms()[$provider])
            || get_post_meta($customer_id,SparkSprint_Customers::STATUS_META,true)!=='active'
            || !class_exists('SparkSprint_Integrations')) return null;
        $row = SparkSprint_Integrations::records($customer_id)[$provider] ?? null;
        if (!is_array($row) || ($row['provider'] ?? '') !== $provider || ($row['status'] ?? '') !== 'manual_verified'
            || ($row['manually_verified'] ?? false) !== true || ($row['scope'] ?? '')!=='content'
            || !is_string($row['asset_id'] ?? null) || trim($row['asset_id']) === '') return null;
        $checked = is_string($row['checked_utc'] ?? null) ? strtotime($row['checked_utc']) : false;
        return $checked !== false && $checked <= time() && $checked >= time()-30*DAY_IN_SECONDS ? $row : null;
    }
    public static function integration_ready($customer_id,$provider) {
        return self::integration_record($customer_id,$provider)!==null;
    }
    public static function schedule_connection_current($data) {
        $row=self::integration_record($data['customer_id'] ?? 0,$data['platform'] ?? '');
        $asset=$data['schedule']['asset_id'] ?? null;
        $user=$row ? self::assigned_user($data['customer_id']) : 0;
        return $row && is_string($asset) && $row['asset_id']===$asset
            && $user>0 && ($data['customer_decision']['actor'] ?? 0)===$user
            && ($data['customer_decision']['decision'] ?? '')==='customer_approved'
            && !empty($data['approval']);
    }
    /** Pure validation for bounded raster previews kept inside the private record; no public media URLs. */
    public static function artwork_from_bytes($bytes) {
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_ARTWORK_BYTES) return null;
        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info['mime'] ?? '',array('image/png','image/jpeg','image/webp'),true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] > 8192 || $info[1] > 8192
            || $info[0]*$info[1] > self::MAX_ARTWORK_PIXELS) return null;
        return array('mime'=>$info['mime'],'data'=>base64_encode($bytes),'sha256'=>hash('sha256',$bytes));
    }
    private static function read_artwork($previous) {
        if (self::field('remove_artwork') === '1') $previous = null;
        if (!isset($_FILES['artwork'])) return $previous;
        $file = $_FILES['artwork'];
        if (!is_array($file) || !is_int($file['error'] ?? null)) self::fail('Invalid artwork upload.');
        if ($file['error'] === UPLOAD_ERR_NO_FILE) return $previous;
        if ($file['error'] !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])
            || !is_int($file['size'] ?? null) || $file['size'] > self::MAX_ARTWORK_BYTES) self::fail('Upload a PNG, JPG or WebP preview up to 500 KiB.');
        $bytes = file_get_contents($file['tmp_name'],false,null,0,self::MAX_ARTWORK_BYTES+1);
        $artwork = self::artwork_from_bytes($bytes);
        if (!$artwork) self::fail('The artwork is not a supported, bounded raster image.');
        return $artwork;
    }
    private static function verified_artwork($artwork) {
        if (!is_array($artwork) || !is_string($artwork['data'] ?? null) || strlen($artwork['data']) > 683000) return null;
        $bytes=base64_decode($artwork['data'],true);
        $verified=self::artwork_from_bytes($bytes);
        return $verified && $verified===$artwork ? $verified : null;
    }
    private static function render_artwork($artwork) {
        $verified=self::verified_artwork($artwork);
        if (!$verified) return;
        printf('<p><img alt="Current artwork preview" style="max-width:100%%;max-height:320px;height:auto" src="%s"></p>',
            esc_attr('data:'.$verified['mime'].';base64,'.$verified['data']));
    }
    public static function private_response() {
        if (is_user_logged_in()) {
            if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
            nocache_headers();
        }
    }
    private static function valid_month($raw) {
        return is_string($raw) && preg_match('/\A[0-9]{4}-(0[1-9]|1[0-2])\z/D',$raw);
    }
    private static function month_query($key, $fallback) {
        $value = isset($_GET[$key]) && is_string($_GET[$key]) ? wp_unslash($_GET[$key]) : '';
        return self::valid_month($value) ? $value : $fallback;
    }
    private static function calendar_page($key) {
        $raw=isset($_GET[$key]) && is_string($_GET[$key]) ? wp_unslash($_GET[$key]) : '1';
        return max(1,min(500,self::parse_id($raw) ?? 1));
    }
    public static function customer_calendar_posts($customer_id,$month,$page=1,$visible_only=false) {
        if (!self::customer_profile($customer_id) || !self::valid_month($month)) return array('rows'=>array(),'pages'=>0);
        $filters=array(array('key'=>self::MONTH_META,'value'=>$month));
        if ($visible_only) $filters[]=array('key'=>self::STATE_META,'value'=>array('review','changes_requested','customer_approved','approved','scheduled','published'),'compare'=>'IN');
        $q = new WP_Query(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$customer_id,
            'meta_key'=>self::DATE_META,'meta_query'=>$filters,'posts_per_page'=>12,'paged'=>max(1,min(500,(int)$page)),
            'orderby'=>array('meta_value'=>'ASC','ID'=>'ASC'),'suppress_filters'=>true));
        $rows=array();
        foreach ($q->posts as $item) {
            $record=self::record($item->ID);
            if (!$record || ($record[1]['customer_id'] ?? 0) !== $customer_id || substr($record[1]['planned_date'] ?? '',0,7)!==$month) continue;
            $rows[]=$record;
        }
        return array('rows'=>$rows,'pages'=>(int)$q->max_num_pages);
    }
    /** Authenticated customer entry point; no record IDs taken from the page request for access. */
    public static function customer_shortcode() {
        $customer_id=self::current_customer_id();
        if (!$customer_id) return '<p>Sign in with your assigned customer account to review artwork.</p>';
        $month=self::month_query('ss_artwork_month',gmdate('Y-m'));
        $month_start=DateTimeImmutable::createFromFormat('!Y-m',$month,new DateTimeZone('UTC'));
        $previous=$month_start->modify('-1 month')->format('Y-m'); $next=$month_start->modify('+1 month')->format('Y-m');
        ob_start();
        echo '<section class="ss-customer-content" aria-label="Monthly artwork"><h2>Monthly artwork and publishing plan</h2><p>All schedule times are UTC. No draft is visible before agency review.</p>';
        if(self::consume_receipt($customer_id)) echo '<p role="status">Artwork decision saved.</p>';
        printf('<p>%s: <a href="%s">Previous month</a> | <a href="%s">Next month</a></p>',
            esc_html($month),esc_url(add_query_arg(array('ss_artwork_month'=>$previous,'ss_artwork_page'=>1))),esc_url(add_query_arg(array('ss_artwork_month'=>$next,'ss_artwork_page'=>1))));
        $page=self::calendar_page('ss_artwork_page');
        $calendar=self::customer_calendar_posts($customer_id,$month,$page,true);
        $count=0;
        foreach($calendar['rows'] as $record) {
            $data=$record[1];
            if (!in_array($data['status'],array('review','changes_requested','customer_approved','approved','scheduled','published'),true)) continue;
            ++$count;
            printf('<article><h3>%s</h3><p>Planned date: %s UTC. Platform: %s. Status: %s.</p>',
                esc_html($record[0]->post_title),esc_html($data['planned_date']),esc_html(self::platforms()[$data['platform'] ?? ''] ?? 'Not set'),esc_html(self::status_label($data['status'])));
            self::render_artwork($data['artwork'] ?? null);
            printf('<p>Caption:</p><pre style="white-space:pre-wrap">%s</pre>',esc_html($data['body'] ?? ''));
            if (!empty($data['customer_decision']['note'])) printf('<p>Your feedback: %s</p>',esc_html($data['customer_decision']['note']));
            if (!empty($data['schedule']['at_utc'])) printf('<p>Scheduled slot: %s UTC (internal queue only).</p>',esc_html($data['schedule']['at_utc']));
            if ($data['status']==='scheduled' && !self::schedule_connection_current($data)) echo '<p>Hold: customer approval, active service or exact platform access needs review before manual publishing.</p>';
            if ($data['status']==='review' || in_array($data['status'],array('customer_approved','approved','scheduled'),true)) {
                printf('<form method="post" action="%s">',esc_url(admin_url('admin-post.php')));
                wp_nonce_field(self::CUSTOMER_ACTION.'_'.$record[0]->ID);
                printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d"><input type="hidden" name="version" value="%d">',esc_attr(self::CUSTOMER_ACTION),$record[0]->ID,$data['version']);
                echo '<p><label>Feedback (required for revision requests)<br><textarea maxlength="1000" name="feedback"></textarea></label></p>';
                if($data['status']==='review') {
                    echo '<p><label><input type="checkbox" name="confirm" value="1"> I have reviewed the displayed artwork, caption, platform and planned date and authorize their planned organic publication.</label></p>';
                    echo '<button type="submit" name="verb" value="customer_approved">Approve artwork</button> ';
                }
                echo '<button type="submit" name="verb" value="changes_requested">Request changes / withdraw approval</button></form>';
            }
            echo '</article>';
        }
        if (!$count) echo '<p>No artwork ready for customer review this month.</p>';
        echo '<p>';
        if($page>1) printf('<a href="%s">Previous artwork page</a> ',esc_url(add_query_arg('ss_artwork_page',$page-1)));
        if($page<$calendar['pages']) printf('<a href="%s">Next artwork page</a>',esc_url(add_query_arg('ss_artwork_page',$page+1)));
        echo '</p></section>';
        return ob_get_clean();
    }
    private static function consume_receipt($customer_id) {
        $token=isset($_GET['ss_artwork_receipt']) && is_string($_GET['ss_artwork_receipt']) ? wp_unslash($_GET['ss_artwork_receipt']) : '';
        if(!preg_match('/^[a-f0-9-]{36}$/D',$token)) return false;
        $key='_ss_art_receipt_'.get_current_user_id().'_'.str_replace('-','',$token);
        $value=get_transient($key);
        if(!is_array($value) || count($value)!==2 || !is_int($value[0]) || !is_int($value[1])) return false;
        $record=self::record($value[0]);
        if(!$record || ($record[1]['customer_id'] ?? 0)!==$customer_id || $record[1]['version']!==$value[1]) return false;
        return delete_transient($key);
    }
    public static function customer_handle() {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.', '', array('response' => 405));
        $customer_id=self::current_customer_id();
        if (!$customer_id) wp_die('Access denied.', '', array('response' => 403));
        $id=self::parse_id(self::field('id'));
        if (!$id) self::fail('Artwork unavailable.');
        check_admin_referer(self::CUSTOMER_ACTION.'_'.$id);
        $record=self::record($id);
        if (!$record || ($record[1]['customer_id'] ?? 0)!==$customer_id) wp_die('Artwork unavailable.', '', array('response'=>403));
        $data=$record[1];
        if ((string)$data['version']!==self::field('version')) self::fail('This artwork changed; reload before deciding.');
        $verb=self::field('verb');
        if (($verb==='customer_approved' && $data['status']!=='review')
            || ($verb==='changes_requested' && !in_array($data['status'],array('review','customer_approved','approved','scheduled'),true))) self::fail('This artwork changed; reload before deciding.');
        $feedback=self::limit(sanitize_textarea_field(self::field('feedback')),1000);
        if ($verb==='customer_approved' && (self::field('confirm')!=='1' || !self::verified_artwork($data['artwork'] ?? null))) self::fail('Confirm review and authorization of the available artwork.');
        if ($verb==='changes_requested' && $feedback==='') self::fail('Revision feedback is required.');
        if (!in_array($verb,array('customer_approved','changes_requested'),true)) self::fail('Invalid decision.');
        $data['status']=$verb; $data['version']++;
        $data['customer_decision']=array('actor'=>get_current_user_id(),'time_utc'=>current_time('mysql',true),'decision'=>$verb,
            'reviewed_version'=>$record[1]['version'],'note'=>$feedback);
        $data['approval']=null; $data['schedule']=null;
        $data['history'][]=array('actor'=>get_current_user_id(),'time_utc'=>current_time('mysql',true),'event'=>$verb,
            'feedback'=>$feedback,'reviewed_version'=>$record[1]['version'],'previous_status'=>$record[1]['status'],
            'previous_schedule'=>$record[1]['schedule']['at_utc'] ?? '');
        self::store($id,$record[0]->post_title,$data,$record[1]['version']);
        $fallback=class_exists('SparkSprint_Portal') ? SparkSprint_Portal::url() : home_url('/');
        $redirect=wp_get_referer();
        if (!$redirect) $redirect=$fallback;
        // Return to the same-origin portal and preserve the artwork month.
        $redirect=wp_validate_redirect($redirect,$fallback);
        $redirect=add_query_arg('ss_artwork_month',substr($data['planned_date'] ?? '',0,7),$redirect);
        $token=wp_generate_uuid4();
        $key='_ss_art_receipt_'.get_current_user_id().'_'.str_replace('-','',$token);
        if(set_transient($key,array((int)$id,$data['version']),300)) $redirect=add_query_arg('ss_artwork_receipt',$token,$redirect);
        wp_safe_redirect($redirect,303); exit;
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
            $data = self::read_fields($record ? $record[1] : null);
            $data['status'] = 'draft';
            $data['version'] = $record ? $record[1]['version'] + 1 : 1;
            $data['history'] = $record ? ($record[1]['history'] ?? array()) : array();
        } else {
            if (!$record) self::fail('Record required.');
            $title = $record[0]->post_title;
            $data = $record[1];
            $allowed = self::admin_transitions($data);
            if (!in_array($verb, $allowed, true)) self::fail('Invalid workflow transition.');
            self::validate_transition($verb, $data);
            $data['status'] = $verb;
            $data['version']++;
        }
        if ($record && (string)$record[1]['version'] !== self::field('version')) self::fail('This record changed; reload before saving.');
        $data['history'][] = array('actor' => $actor, 'time_utc' => $time, 'event' => $verb);
        $result=self::store($id,$title,$data,$record ? $record[1]['version'] : 0);
        wp_safe_redirect(self::url(array('ss_id' => $result, 'ss_saved' => '1')), 303);
        exit;
    }

    /** Lock existing-record writes; fail closed when a previous write is still in progress. */
    private static function store($id,$title,$data,$expected_version) {
        $encoded=wp_json_encode($data);
        if (!$encoded || strlen($encoded)>1000000) self::fail('Record exceeds storage limit.');
        $lock=$id ? '_ss_content_write_'.$id : '';
        if ($lock && !add_option($lock,'locked','','no')) self::fail('A record write is in progress. Reload and retry.');
        $error=''; $result=0;
        try {
            if($id) clean_post_cache($id);
            $current=$id ? self::record($id) : null;
            if ($id && (!$current || $current[1]['version']!==$expected_version)) $error='This record changed; reload before saving.';
            else {
                $postarr=array('post_type'=>self::TYPE,'post_title'=>$title,'post_status' => 'private','post_content'=>$encoded,
                    'post_parent'=>$data['customer_id'] ?? 0,'meta_input'=>array(self::MONTH_META=>substr($data['planned_date'] ?? '',0,7),
                        self::DATE_META=>$data['planned_date'] ?? '',self::STATE_META=>$data['status']));
                if ($id) { $postarr['ID']=$id; $postarr['post_author']=(int)$current[0]->post_author; }
                $result = wp_insert_post(wp_slash($postarr), true);
                if (is_wp_error($result) || !$result) $error='Storage failed. No success is claimed.';
                else {
                    $saved=self::record($result);
                    if (!$saved || $saved[1]!==$data || get_post_meta($result,self::MONTH_META,true)!==substr($data['planned_date'] ?? '',0,7)
                        || get_post_meta($result,self::DATE_META,true)!==($data['planned_date'] ?? '')
                        || get_post_meta($result,self::STATE_META,true)!==$data['status'])
                        $error='Stored record could not be verified. Inspect it before retrying.';
                }
            }
        } finally { if ($lock) delete_option($lock); }
        if ($error!=='') self::fail($error);
        return $result;
    }

    private static function hidden($id, $version, $verb = 'save') {
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '">';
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
        if($record && !isset($data['customer_id'])) $data['customer_id']=0;
        echo '<div class="wrap"><h1>SparkSprint Content Approval</h1>';
        echo '<p>Private monthly artwork review, customer revisions and internal scheduling. No automatic social posting, paid advertising, sending or patient data.</p>';
        if (isset($_GET['ss_saved']) && $_GET['ss_saved'] === '1') echo '<p role="status">Record saved.</p>';
        printf('<p><a href="%s">New record</a></p>', esc_url(self::url()));
        if ($data['status'] === 'draft') {
            self::hidden($id, $data['version']);
            self::input('Title', 'title', $record ? $record[0]->post_title : '');
            self::form_fields($data);
            submit_button('Save draft'); echo '</form>';
        }
        if ($record) {
            printf('<h2>%s</h2><p>Status: %s; version %d.</p>', esc_html($record[0]->post_title), esc_html(self::status_label($data['status'])), $data['version']);
            self::summary_fields($data);
            foreach (self::admin_transitions($data) as $verb) {
                self::hidden($id, $data['version'], $verb);
                self::transition_form($verb, $data);
                submit_button(self::statuses()[$verb], 'secondary'); echo '</form>';
            }
            echo '<h3>Workflow history (UTC)</h3><ul>';
            foreach (array_reverse($data['history'] ?? array()) as $event) printf('<li>%s — user #%d — %s%s</li>', esc_html($event['time_utc']), (int)$event['actor'], esc_html($event['event']), !empty($event['feedback']) ? ' — '.esc_html($event['feedback']) : '');
            echo '</ul>';
        }
        $page = isset($_GET['ss_page']) && is_string($_GET['ss_page']) ? max(1, absint($_GET['ss_page'])) : 1;
        $query = new WP_Query(array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>25,'paged'=>$page,'orderby'=>'modified','order'=>'DESC'));
        echo '<h2>Records</h2><table class="widefat"><thead><tr><th>Title</th><th>Customer</th><th>Planned date UTC</th><th>Status</th><th>Last modified</th></tr></thead><tbody>';
        foreach ($query->posts as $item) {
            $rec = self::record($item->ID);
            if (!$rec) continue;
            $owner=self::customer_profile($rec[1]['customer_id'] ?? 0);
            printf('<tr><td><a href="%s">%s</a></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_url(self::url(array('ss_id'=>$item->ID,'ss_page'=>$page))), esc_html($item->post_title), esc_html($owner ? $owner->post_title : 'Agency / unassigned'), esc_html($rec[1]['planned_date'] ?? ''),esc_html(self::status_label($rec[1]['status'])), esc_html($item->post_modified));
        }
        echo '</tbody></table><p>';
        if ($page > 1) printf('<a href="%s">Previous</a> ', esc_url(self::url(array('ss_page'=>$page-1))));
        if ($page < $query->max_num_pages) printf('<a href="%s">Next</a>', esc_url(self::url(array('ss_page'=>$page+1))));
        echo '</p>'; self::calendar_admin(); echo '</div>';
    }

    private static function calendar_admin() {
        echo '<h2>Customer monthly calendar and internal queue</h2>';
        if(!class_exists('SparkSprint_Customers')) {echo '<p>Activate SparkSprint Customers to use the calendar.</p>'; return;}
        $owner=self::parse_id(isset($_GET['ss_calendar_customer']) && is_string($_GET['ss_calendar_customer']) ? wp_unslash($_GET['ss_calendar_customer']) : '0');
        $month=self::month_query('ss_calendar_month',gmdate('Y-m'));
        echo '<form method="get"><input type="hidden" name="page" value="'.esc_attr(self::SLUG).'">';
        $choices=array('0'=>'Select customer');
        foreach(get_posts(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>array('publish','private'),'numberposts'=>200,'orderby'=>'title','order'=>'ASC')) as $post)
            if(self::customer_profile((int)$post->ID)) $choices[(string)$post->ID]=$post->post_title;
        self::select_field('Customer business','ss_calendar_customer',(string)$owner,$choices);
        self::input('Month (UTC)','ss_calendar_month',$month,'month');
        submit_button('View calendar','secondary'); echo '</form>';
        if(!$owner || !self::customer_profile($owner)) return;
        $page=self::calendar_page('ss_calendar_page');
        $calendar=self::customer_calendar_posts($owner,$month,$page);
        echo '<table class="widefat"><thead><tr><th>Date (UTC)</th><th>Artwork</th><th>Platform</th><th>Status</th><th>Scheduled slot</th></tr></thead><tbody>';
        foreach($calendar['rows'] as $record) {
            $d=$record[1];
            $label=self::status_label($d['status']);
            if ($d['status']==='scheduled' && !self::schedule_connection_current($d)) $label.=' (hold: verify connection)';
            printf('<tr><td>%s</td><td><a href="%s">%s</a></td><td>%s</td><td>%s</td><td>%s</td></tr>',
                esc_html($d['planned_date']),esc_url(self::url(array('ss_id'=>$record[0]->ID))),esc_html($record[0]->post_title),
                esc_html(self::platforms()[$d['platform'] ?? ''] ?? 'None'),esc_html($label),esc_html($d['schedule']['at_utc'] ?? ''));
        }
        echo '</tbody></table><p>Dates and status are internal, not evidence of posting.</p><p>';
        $args=array('ss_calendar_customer'=>$owner,'ss_calendar_month'=>$month);
        if($page>1) printf('<a href="%s">Previous calendar page</a> ',esc_url(self::url($args+array('ss_calendar_page'=>$page-1))));
        if($page<$calendar['pages']) printf('<a href="%s">Next calendar page</a>',esc_url(self::url($args+array('ss_calendar_page'=>$page+1))));
        echo '</p>';
    }

    private static function sectors() {
        return array('general'=>'General business', 'rmt'=>'Registered massage therapy (Ontario)', 'physio'=>'Physiotherapy (Ontario)', 'healthcare'=>'Other regulated healthcare');
    }
    private static function read_fields($previous = null) {
        $sector = self::field('sector');
        $channel = self::limit(sanitize_text_field(self::field('channel')), 80);
        $body = self::limit(sanitize_textarea_field(self::field('body')), 20000);
        if (!isset(self::sectors()[$sector]) || $channel === '' || $body === '') self::fail('Sector, channel and draft content are required.');
        $customer_raw=self::field('customer_id');
        $customer_id=self::parse_id($customer_raw === '' ? '0' : $customer_raw);
        if ($customer_id === null || ($customer_id && !self::customer_profile($customer_id))) self::fail('Choose an available customer business.');
        if ($previous && ($previous['customer_id'] ?? 0)!==$customer_id) self::fail('Customer ownership is fixed; create a new record for another client.');
        $date=self::field('planned_date'); $platform=self::field('platform');
        if ($date!=='' && !self::valid_date($date)) self::fail('Enter a valid planned date.');
        if ($customer_id && ($date==='' || !isset(self::platforms()[$platform]))) self::fail('Customer artwork requires a planned date and supported organic platform.');
        if ($platform!=='' && !isset(self::platforms()[$platform])) self::fail('Unsupported platform.');
        $artwork=self::read_artwork($previous['artwork'] ?? null);
        return array('sector'=>$sector, 'channel'=>$channel, 'body'=>$body,
            'source'=>self::limit(sanitize_textarea_field(self::field('source')), 2000),'customer_id'=>$customer_id,
            'planned_date'=>$date,'platform'=>$platform,'artwork'=>$artwork,
            'customer_decision'=>null,'approval'=>null,'schedule'=>null,'publication'=>null);
    }
    private static function validate_transition($verb, &$data) {
        $owner=$data['customer_id'] ?? 0;
        if ($verb === 'review' || $verb === 'draft') {
            $data['approval'] = null; $data['customer_decision']=null; $data['schedule']=null; $data['publication']=null;
        }
        if ($verb === 'review' && $owner && (!self::assigned_user($owner) || !self::verified_artwork($data['artwork'] ?? null))) self::fail('Assign the customer account and attach an artwork preview before requesting review.');
        if ($verb === 'approved') {
            if ($owner && (($data['customer_decision']['decision'] ?? '')!=='customer_approved'
                || ($data['customer_decision']['actor'] ?? 0)!==self::assigned_user($owner)
                || !self::assigned_user($owner))) self::fail('Current assigned customer approval is required.');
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
        if ($verb==='scheduled') {
            $connection=self::integration_record($owner,$data['platform'] ?? '');
            if (!$owner || !self::assigned_user($owner) || ($data['customer_decision']['actor'] ?? 0)!==self::assigned_user($owner)
                || ($data['customer_decision']['decision'] ?? '')!=='customer_approved' || empty($data['approval'])
                || !$connection) self::fail('Customer and admin approval, active service and current verified content permission are required.');
            $timestamp=self::schedule_timestamp(self::field('scheduled_at'));
            if ($timestamp===null || $timestamp<=time() || gmdate('Y-m-d',$timestamp)!==($data['planned_date'] ?? '')) self::fail('Choose a future UTC time on the approved planned date.');
            $data['schedule']=array('at_utc'=>gmdate('Y-m-d H:i:s',$timestamp),'actor'=>get_current_user_id(),'created_utc'=>current_time('mysql',true),
                'asset_id'=>$connection['asset_id'],'connection_checked_utc'=>$connection['checked_utc']);
        }
        if ($verb==='published') {
            $due=isset($data['schedule']['at_utc']) ? strtotime($data['schedule']['at_utc'].' UTC') : false;
            $evidence=self::limit(sanitize_textarea_field(self::field('publish_reference')),1000);
            if (!$owner || !self::assigned_user($owner) || ($data['customer_decision']['actor'] ?? 0)!==self::assigned_user($owner)
                || !self::schedule_connection_current($data) || !$due || $due>time()
                || self::field('published_confirm')!=='1' || $evidence==='') self::fail('Record actual authorized publication only after the scheduled time with current permission and evidence.');
            $data['publication']=array('recorded_by'=>get_current_user_id(),'recorded_utc'=>current_time('mysql',true),'reference'=>$evidence);
        }
    }
    private static function form_fields($data) {
        if (isset($data['customer_id'])) {
            $owner=self::customer_profile($data['customer_id']);
            printf('<p>Customer: %s (fixed)</p><input type="hidden" name="customer_id" value="%d">',esc_html($owner ? $owner->post_title : 'Agency / unassigned'),$data['customer_id']);
        } else {
            $choices=array('0'=>'Agency / unassigned');
            if (class_exists('SparkSprint_Customers')) foreach(get_posts(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>array('publish','private'),'numberposts'=>200,'orderby'=>'title','order'=>'ASC')) as $post)
                if (self::customer_profile((int)$post->ID)) $choices[(string)$post->ID]=$post->post_title;
            self::select_field('Customer business (fixed after creation)','customer_id','0',$choices);
        }
        self::input('Planned artwork date (UTC)','planned_date',$data['planned_date'] ?? '','date');
        self::select_field('Organic platform (required for customer artwork)','platform',$data['platform'] ?? '',array(''=>'None')+self::platforms());
        self::render_artwork($data['artwork'] ?? null);
        echo '<p><label>Private artwork preview (PNG/JPG/WebP, up to 500 KiB) <input type="file" name="artwork" accept="image/png,image/jpeg,image/webp"></label></p>';
        if (!empty($data['artwork'])) echo '<p><label><input type="checkbox" name="remove_artwork" value="1"> Remove current artwork</label></p>';
        self::select_field('Industry / profession', 'sector', $data['sector'] ?? 'general', self::sectors());
        self::input('Channel (e.g. blog, social)', 'channel', $data['channel'] ?? '');
        self::textarea('Draft content (no patient-identifiable information)', 'body', $data['body'] ?? '');
        self::textarea('Claim sources and permission references', 'source', $data['source'] ?? '');
    }
    private static function summary_fields($data) {
        $owner=self::customer_profile($data['customer_id'] ?? 0);
        printf('<p>Customer: %s. Planned date: %s UTC. Platform: %s.</p>',esc_html($owner ? $owner->post_title : 'Agency / unassigned'),esc_html($data['planned_date'] ?? 'Not planned'),esc_html(self::platforms()[$data['platform'] ?? ''] ?? 'None'));
        self::render_artwork($data['artwork'] ?? null);
        if(!empty($data['customer_decision'])) printf('<p>Customer decision: %s, user #%d, %s UTC. Feedback: %s.</p>',
            esc_html($data['customer_decision']['decision']), (int)$data['customer_decision']['actor'],esc_html($data['customer_decision']['time_utc']),esc_html($data['customer_decision']['note']));
        if(!empty($data['schedule']['at_utc'])) printf('<p>Internal scheduled slot: %s UTC. No publishing transport.</p>',esc_html($data['schedule']['at_utc']));
        if(($data['status'] ?? '')==='scheduled' && !self::schedule_connection_current($data)) echo '<p>Hold: verify customer approval, active service and the exact platform before manually publishing.</p>';
        if(!empty($data['publication'])) printf('<p>Manually recorded publication evidence: %s.</p>',esc_html($data['publication']['reference']));
        printf('<p>Sector: %s; channel: %s</p><pre style="white-space:pre-wrap">%s</pre><p>Sources: %s</p>', esc_html(self::sectors()[$data['sector']] ?? ''), esc_html($data['channel'] ?? ''), esc_html($data['body'] ?? ''), esc_html($data['source'] ?? ''));
        if (!empty($data['approval'])) {
            $a=$data['approval'];
            printf('<p>Approval recorded by user #%d at %s UTC. Evidence: %s. Clinician: %s.</p>', (int)$a['recorded_by'], esc_html($a['time_utc']), esc_html($a['reference']), esc_html($a['clinician']));
        }
    }
    private static function transition_form($verb, $data) {
        if ($verb==='scheduled') {
            self::input('Scheduled UTC date and time (future time on planned date)','scheduled_at',($data['planned_date'] ?? '').'T12:00','datetime-local');
            echo '<p>Internal queue only; schedule does not publish or activate an API connection.</p>'; return;
        }
        if ($verb==='published') {
            echo '<p><label><input name="published_confirm" type="checkbox" value="1" required> I confirm the exact approved content was actually published manually through the authorized account.</label></p>';
            self::textarea('Publication evidence/reference (no credentials)','publish_reference',''); return;
        }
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
