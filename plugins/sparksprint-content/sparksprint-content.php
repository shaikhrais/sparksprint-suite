<?php
/**
 * Plugin Name: SparkSprint Content Approval
 * Description: Private customer artwork approval, monthly calendar and internal scheduling; no publishing transport.
 * Version: 0.7.1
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
            'customer_approved'=>'Customer selected; final review / admin approval pending','approved'=>'Approved','scheduled'=>'Scheduled internally',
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
        if(in_array($data['status'] ?? '',array('customer_approved','approved','scheduled'),true) && (!self::selected_variant_current($data) || !self::brand_review_current($data))) return array('draft');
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
    /** Only a minimal approved brand revision stamp leaves Customers; no brand assets or private URLs. */
    public static function current_brand_context($owner) {
        if (!is_int($owner) || $owner<1) return array('state'=>'not_applicable','fingerprint'=>'');
        if (!class_exists('SparkSprint_Customers')) return array('state'=>'unavailable','fingerprint'=>'');
        $has_state=method_exists('SparkSprint_Customers','brand_state');
        $has_digest=method_exists('SparkSprint_Customers','approved_brand_fingerprint');
        if(!$has_state && !$has_digest) return array('state'=>'legacy_unavailable','fingerprint'=>'');
        if(!$has_state || !$has_digest) return array('state'=>'unavailable','fingerprint'=>'');
        $state=SparkSprint_Customers::brand_state($owner);
        if(!is_string($state) || !in_array($state,array('missing','pending','approved','invalid','unavailable'),true))
            return array('state'=>'unavailable','fingerprint'=>'');
        if($state!=='approved') return array('state'=>$state,'fingerprint'=>'');
        $digest=SparkSprint_Customers::approved_brand_fingerprint($owner);
        if(!is_string($digest) || !preg_match('/\A[a-f0-9]{64}\z/D',$digest)) return array('state'=>'invalid','fingerprint'=>'');
        return array('state'=>'approved','fingerprint'=>$digest);
    }
    private static function valid_brand_snapshot($snapshot) {
        if(!is_array($snapshot) || !is_string($snapshot['state'] ?? null) || !is_string($snapshot['fingerprint'] ?? null)) return false;
        if($snapshot['state']==='approved') return (bool)preg_match('/\A[a-f0-9]{64}\z/D',$snapshot['fingerprint']);
        return in_array($snapshot['state'],array('missing','pending','invalid','unavailable','legacy_unavailable','not_applicable','needs_review'),true)
            && $snapshot['fingerprint']==='';
    }
    /** Pure comparison: missing brand is optional; configured but unapproved/unknown never silently passes. */
    public static function brand_snapshot_matches($saved,$current) {
        if(!self::valid_brand_snapshot($current) || ($saved!==null && !self::valid_brand_snapshot($saved))) return false;
        if($current['state']==='approved')
            return $saved!==null && $saved['state']==='approved' && hash_equals($current['fingerprint'],$saved['fingerprint']);
        if($current['state']==='missing')
            return $saved===null || in_array($saved['state'],array('missing','legacy_unavailable'),true);
        if($current['state']==='legacy_unavailable')
            return $saved===null || $saved['state']==='legacy_unavailable';
        return false;
    }
    public static function brand_review_current($data) {
        $owner=$data['customer_id'] ?? 0;
        return !$owner || self::brand_snapshot_matches($data['brand_context'] ?? null,self::current_brand_context($owner));
    }
    private static function describe_brand_context($snapshot) {
        if($snapshot===null) return 'Legacy record; no brand revision was captured.';
        if(!self::valid_brand_snapshot($snapshot)) return 'Invalid recorded brand revision.';
        switch($snapshot['state']) {
            case 'approved': return 'Approved brand revision SHA-256: '.$snapshot['fingerprint'].'.';
            case 'missing': return 'No brand profile configured; optional brand review uses the displayed creative only.';
            case 'legacy_unavailable': return 'Brand profile feature unavailable in the installed legacy Customers plugin; no brand verification claimed.';
            case 'pending': return 'Configured brand profile is awaiting approval.';
            case 'needs_review': return 'An approved brand exists, but agency review of that exact revision has not yet been recorded.';
            case 'invalid': return 'Configured brand profile is invalid or its revision could not be verified.';
            case 'unavailable': return 'Brand profile state could not be verified.';
            default: return 'Brand profile not applicable.';
        }
    }
    private static function render_brand_context($data) {
        if(empty($data['customer_id'])) return;
        echo '<p class="ss-brand-review">Recorded brand context: '.esc_html(self::describe_brand_context($data['brand_context'] ?? null)).'</p>';
        // Historical completed publications are never invalidated or relabelled based on a later brand change.
        if(in_array($data['status'] ?? '',array('published','archived'),true)) return;
        $current=self::current_brand_context($data['customer_id']);
        if(!self::brand_snapshot_matches($data['brand_context'] ?? null,$current)) {
            echo '<p class="ss-brand-hold">Brand review on hold: '.esc_html(self::describe_brand_context($current)).' The agency must return artwork to draft, review it against the current approved brand, save and request a fresh customer decision.</p>';
        }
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
            'linkedin'=>'LinkedIn Company Page','youtube'=>'YouTube Studio','pinterest'=>'Pinterest Business',
            'x'=>'X profile','threads'=>'Threads profile');
    }
    /** Conservative organic surfaces only; no paid ads or auto-conversion to different formats. */
    public static function organic_surfaces() {
        return array(
            'facebook'=>array('image'=>'Page image post','carousel'=>'Page multi-image post (not paid carousel)','video'=>'Page video post','animation'=>'Page video post (rendered video)'),
            'instagram'=>array('image'=>'Feed image post','carousel'=>'Feed multi-image carousel','video'=>'Reel (video)','animation'=>'Reel (rendered video)'),
            'tiktok'=>array('image'=>'Photo post','carousel'=>'Multi-photo post','video'=>'Video post','animation'=>'Video post (rendered video)'),
            'linkedin'=>array('image'=>'Company Page image post','carousel'=>'Company Page multi-image post (not document/ad carousel)','video'=>'Company Page video post','animation'=>'Company Page video post (rendered video)'),
            'youtube'=>array('video'=>'YouTube Studio video upload','animation'=>'YouTube Studio video upload (rendered video)'),
            'pinterest'=>array('image'=>'Image Pin','video'=>'Video Pin','animation'=>'Video Pin (rendered video)'),
            'x'=>array('image'=>'Photo post','carousel'=>'Multi-photo post','video'=>'Video post','animation'=>'Video post (rendered video)'),
            'threads'=>array('image'=>'Photo post','carousel'=>'Multi-photo carousel','video'=>'Video post','animation'=>'Video post (rendered video)'),
        );
    }
    public static function supported_surface($platform,$format) {
        return is_string($platform) && is_string($format) ? (self::organic_surfaces()[$platform][$format] ?? '') : '';
    }
    public static function options_supported($data) {
        if(!is_int($data['creative_revision'] ?? null) || $data['creative_revision']<1 || !self::variants_ready($data['variants'] ?? null)) return false;
        foreach($data['variants'] as $v) if(self::supported_surface($data['platform'] ?? '',$v['format'])==='') return false;
        return true;
    }
    public static function platform_guides() {
        return array('facebook'=>'https://secure.facebook.com/business/learn/video/create-first-post?locale=en_GB',
            'instagram'=>'https://business-auth.facebook.com/business/learn/lessons/introduction-meta-business-suite',
            'tiktok'=>'https://support.tiktok.com/en/using-tiktok/creating-videos/editing-posting-and-deleting',
            'linkedin'=>'https://www.linkedin.com/help/linkedin/answer/a7494039',
            'youtube'=>'https://support.google.com/youtube/answer/4603579',
            'pinterest'=>'https://help.pinterest.com/en/article/create-a-pin-from-an-image-or-video',
            'x'=>'https://help.x.com/en/using-x/how-to-post',
            'threads'=>'https://about.fb.com/news/2024/10/find-your-community-with-new-threads-educational-insights/amp/');
    }
    /** Agency design suggestions, NOT verified provider upload limits or acceptance checks. */
    public static function design_guidance() {
        return array(
            'facebook'=>array('image'=>'1080 × 1080 (1:1) or 1080 × 1350 (4:5)', 'motion'=>'1920 × 1080 (16:9) or 1080 × 1920 (9:16); preview cropping'),
            'instagram'=>array('image'=>'1080 × 1350 (4:5) or 1080 × 1080 (1:1); consistent carousel crop', 'motion'=>'1080 × 1920 (9:16) for Reels; keep critical text away from edges'),
            'tiktok'=>array('image'=>'1080 × 1920 (9:16) for photo posts; keep text in safe area', 'motion'=>'1080 × 1920 (9:16); check safe area, captions and audio'),
            'linkedin'=>array('image'=>'1080 × 1080 (1:1) or 1200 × 627 (approx. 1.91:1)', 'motion'=>'1920 × 1080 (16:9) or 1080 × 1920 (9:16); preview feed crop'),
            'youtube'=>array('image'=>'Static post not supported in this workflow', 'motion'=>'1920 × 1080 (16:9) for landscape video; 1080 × 1920 (9:16) for vertical video; verify its actual surface'),
            'pinterest'=>array('image'=>'1000 × 1500 (2:3) portrait Pin', 'motion'=>'1080 × 1620 (2:3) or 1080 × 1920 (9:16); preview feed crop'),
            'x'=>array('image'=>'1200 × 675 (16:9) or 1080 × 1080 (1:1); review multi-photo crop', 'motion'=>'1920 × 1080 (16:9) or 1080 × 1920 (9:16); verify account/device limits'),
            'threads'=>array('image'=>'1080 × 1350 (4:5) or 1080 × 1080 (1:1); review carousel crop', 'motion'=>'1080 × 1920 (9:16) or 1920 × 1080 (16:9); preview in Threads'),
        );
    }
    private static function render_design_guidance($platform='') {
        $guidance=self::design_guidance();$guides=self::platform_guides();
        echo '<h3>Creative design starting points</h3><p>Suggested agency template dimensions (width × height), not guaranteed platform specifications or upload validation. Use the exact intended organic placement, verify current account/device rules and preview the final crop, captions and safe areas.</p>';
        echo '<table class="widefat"><thead><tr><th scope="col">Platform</th><th scope="col">Photo / slides</th><th scope="col">Rendered video / animation</th></tr></thead><tbody>';
        foreach(self::platforms() as $key=>$name) {
            if($platform!=='' && $key!==$platform) continue;
            printf('<tr><th scope="row"><a href="%s" target="_blank" rel="noopener noreferrer">%s</a></th><td>%s</td><td>%s</td></tr>',esc_url($guides[$key]),esc_html($name),esc_html($guidance[$key]['image']),esc_html($guidance[$key]['motion']));
        }
        echo '</tbody></table>';
    }
    /** Require exact client record and recently checked content permission, not an API connection. */
    private static function integration_record($customer_id,$provider) {
        if (!self::customer_profile($customer_id) || !is_string($provider) || !isset(self::platforms()[$provider])
            || get_post_meta($customer_id,SparkSprint_Customers::STATUS_META,true)!=='active'
            || !class_exists('SparkSprint_Integrations')) return null;
        if(!is_callable(array('SparkSprint_Integrations','client_readiness')))return null;
        // Legacy readiness rows remain historical; only the exact mapped customer's
        // reviewed, unexpired content scope can support a new internal queue slot.
        $row=SparkSprint_Integrations::client_readiness($customer_id,$provider,'content');
        return is_array($row)&&is_string($row['asset_id']??null)&&$row['asset_id']!==''&&is_int($row['revision']??null)
            &&is_string($row['evidence_fingerprint']??null)&&preg_match('/^[a-f0-9]{64}$/D',$row['evidence_fingerprint'])===1?$row:null;
    }
    private static function connection_slot_current($row,$at){
        return is_array($row)&&is_int($at)&&$at>0&&is_string($row['expires_on']??null)&&gmdate('Y-m-d',$at)<=$row['expires_on'];
    }
    public static function integration_ready($customer_id,$provider) {
        return self::integration_record($customer_id,$provider)!==null;
    }
    public static function schedule_connection_current($data) {
        $row=self::integration_record($data['customer_id'] ?? 0,$data['platform'] ?? '');
        $asset=$data['schedule']['asset_id'] ?? null;
        $user=$row ? self::assigned_user($data['customer_id']) : 0;
        $at=is_string($data['schedule']['at_utc']??null)?strtotime($data['schedule']['at_utc'].' UTC'):false;
        return $row && is_string($asset) && $row['asset_id']===$asset
            && self::connection_slot_current($row,$at)
            && ($data['schedule']['connection_checked_utc']??null)===$row['checked_utc']
            && ($data['schedule']['connection_revision']??null)===$row['revision']
            && ($data['schedule']['connection_evidence_fingerprint']??null)===$row['evidence_fingerprint']
            && ($data['schedule']['connection_expires_on']??null)===$row['expires_on']
            && $user>0 && ($data['customer_decision']['actor'] ?? 0)===$user
            && ($data['customer_decision']['decision'] ?? '')==='customer_approved'
            && !empty($data['approval']['format_review']) && self::selected_variant_current($data) && self::brand_review_current($data)
            && ($data['approval']['fingerprint'] ?? '')===($data['customer_decision']['fingerprint'] ?? null)
            && ($data['schedule']['fingerprint'] ?? '')===($data['customer_decision']['fingerprint'] ?? null);
    }
    /** Pure validation for bounded raster previews kept inside the private record; no public media URLs. */
    public static function artwork_from_bytes($bytes) {
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_ARTWORK_BYTES) return null;
        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info['mime'] ?? '',array('image/png','image/jpeg','image/webp'),true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] > 8192 || $info[1] > 8192
            || $info[0]*$info[1] > self::MAX_ARTWORK_PIXELS) return null;
        // Raster previews must be still images, not disguised motion media.
        if(($info['mime']==='image/png' && strpos($bytes,'acTL')!==false)
            || ($info['mime']==='image/webp' && (strpos($bytes,'ANIM')!==false || strpos($bytes,'ANMF')!==false))) return null;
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
    /** Exactly three numbered customer options; uploaded image/slides are the reviewed bytes.
     * Motion files remain outside this plugin. Storyboard previews are not final-file approval. */
    const MAX_VARIANT_PREVIEW_BYTES=96000;
    const MAX_VARIANT_TOTAL_BYTES=640000;
    public static function formats() {
        return array('image'=>'Single image','video'=>'Video storyboard','animation'=>'Animation storyboard','carousel'=>'Ordered carousel slides');
    }
    public static function motion_variant($variant) {
        return in_array($variant['format'] ?? '',array('video','animation'),true);
    }
    public static function variants_ready($variants) {
        if(!is_array($variants) || array_keys($variants)!==array(1,2,3)) return false;
        $total=0;$fingerprints=array();
        foreach($variants as $variant) {
            if(!is_array($variant) || !is_string($variant['format'] ?? null) || !isset(self::formats()[$variant['format']]) || !is_string($variant['title'] ?? null)
                || trim($variant['title'])==='' || !is_string($variant['caption'] ?? null) || trim($variant['caption'])===''
                || !is_array($variant['previews'] ?? null) || array_keys($variant['previews'])!==range(1,count($variant['previews']))) return false;
            $count=count($variant['previews']);$format=$variant['format'];$motion=self::motion_variant($variant);
            if(($format==='image' && $count!==1) || ($format==='carousel' && ($count<2 || $count>4))
                || ($motion && ($count<1 || $count>3))) return false;
            if($motion && (!is_string($variant['production_sha256'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/D',$variant['production_sha256'])
                || !is_string($variant['production_notes'] ?? null) || trim($variant['production_notes'])==='' || !self::safe_review_reference($variant['production_notes'])
                || !is_int($variant['duration_seconds'] ?? null) || $variant['duration_seconds']<1 || $variant['duration_seconds']>86400
                || !is_int($variant['width'] ?? null) || $variant['width']<1 || $variant['width']>8192
                || !is_int($variant['height'] ?? null) || $variant['height']<1 || $variant['height']>8192)) return false;
            foreach($variant['previews'] as $preview) {
                if(!self::verified_artwork($preview)) return false;
                $length=strlen(base64_decode($preview['data'],true));
                if($length>self::MAX_VARIANT_PREVIEW_BYTES) return false;
                $total+=$length;
            }
            $asset=self::variant_payload($variant);
            if(!$asset) return false;
            $serialized=json_encode(array($asset['format'],$asset['caption'],$asset['previews'],$asset['production_sha256']));
            if(!is_string($serialized)) return false;
            $key=hash('sha256',$serialized);
            if(isset($fingerprints[$key])) return false;
            $fingerprints[$key]=true;
        }
        return $total<=self::MAX_VARIANT_TOTAL_BYTES;
    }
    private static function safe_review_reference($value) {
        // Record a short human review reference, not access credentials or share links.
        return is_string($value) && !preg_match('~(?:https?://|ftp://|www\.|data:|bearer\s+)~i',$value);
    }
    private static function variant_payload($v) {
        $hashes=array();
        foreach($v['previews'] ?? array() as $p) {
            if(!self::verified_artwork($p)) return null;
            $hashes[]=$p['sha256'];
        }
        return array('format'=>$v['format'] ?? '', 'title'=>$v['title'] ?? '', 'caption'=>$v['caption'] ?? '', 'previews'=>$hashes,
            'production_sha256'=>$v['production_sha256'] ?? '', 'production_notes'=>$v['production_notes'] ?? '',
            'duration_seconds'=>$v['duration_seconds'] ?? 0,'width'=>$v['width'] ?? 0,'height'=>$v['height'] ?? 0);
    }
    /** Fingerprint binds the choice, ordered media hashes, caption and contextual publication target. */
    public static function variant_fingerprint($data,$option) {
        if(!is_int($option) || $option<1 || $option>3 || !self::options_supported($data)) return '';
        $payload=self::variant_payload($data['variants'][$option]);
        $context=array('option'=>$option,'creative_revision'=>$data['creative_revision'],'customer_id'=>$data['customer_id'] ?? 0,'platform'=>$data['platform'] ?? '',
            'planned_date'=>$data['planned_date'] ?? '', 'surface'=>self::supported_surface($data['platform'] ?? '',$payload['format']), 'sector'=>$data['sector'] ?? '', 'channel'=>$data['channel'] ?? '');
        $brand=$data['brand_context'] ?? null;
        if($brand!==null && !self::valid_brand_snapshot($brand)) return '';
        if(($brand['state'] ?? '')==='approved') $context['approved_brand_revision']=$brand['fingerprint'];
        $serialized=json_encode(array($context,$payload));
        return is_string($serialized)?hash('sha256',$serialized):'';
    }
    /** A motion decision is incomplete until customer explicitly attests to full final-file review.
     * For legacy artwork, fail closed; migrate to draft and request a new three-option decision. */
    public static function selected_variant_current($data) {
        $decision=$data['customer_decision'] ?? array();
        if(($decision['decision'] ?? '')!=='customer_approved' || !is_int($decision['variant'] ?? null) || ($decision['creative_revision'] ?? null)!==($data['creative_revision'] ?? 0)) return false;
        $option=$decision['variant'];$fingerprint=self::variant_fingerprint($data,$option);
        if($fingerprint==='' || !is_string($decision['fingerprint'] ?? null) || !hash_equals($fingerprint,$decision['fingerprint'])) return false;
        if(!self::motion_variant($data['variants'][$option])) return true;
        $full=$decision['full_media_review'] ?? array();
        return ($full['actor'] ?? null)===($decision['actor'] ?? null) && ($full['fingerprint'] ?? '')===$fingerprint
            && ($full['sha256'] ?? '')===$data['variants'][$option]['production_sha256'] && !empty($full['reference']);
    }
    private static function read_variant_preview($key,$previous) {
        if(self::field('remove_'.$key)==='1') $previous=null;
        if(!isset($_FILES[$key])) return $previous;
        $file=$_FILES[$key];
        if(!is_array($file) || !is_int($file['error'] ?? null)) self::fail('Invalid preview upload.');
        if($file['error']===UPLOAD_ERR_NO_FILE) return $previous;
        if($file['error']!==UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])
            || !is_int($file['size'] ?? null) || $file['size']>self::MAX_VARIANT_PREVIEW_BYTES) self::fail('Each private raster preview must be at most 96,000 bytes.');
        $art=self::artwork_from_bytes(file_get_contents($file['tmp_name'],false,null,0,self::MAX_VARIANT_PREVIEW_BYTES+1));
        if(!$art || strlen(base64_decode($art['data'],true))>self::MAX_VARIANT_PREVIEW_BYTES) self::fail('Invalid private raster preview.');
        return $art;
    }
    private static function read_variants($previous) {
        $rows=array();$total=0;
        for($i=1;$i<=3;$i++) {
            $prefix='variant_'.$i.'_';$old=$previous[$i] ?? array();
            $format=self::field($prefix.'format');
            if(!isset(self::formats()[$format])) self::fail('Choose a valid format for each option.');
            $p=array();$max=$format==='image'?1:($format==='carousel'?4:3);
            for($j=$max+1;$j<=4;$j++) {
                if(isset($_FILES[$prefix.'preview_'.$j]) && ($_FILES[$prefix.'preview_'.$j]['error'] ?? null)!==UPLOAD_ERR_NO_FILE)
                    self::fail('Preview count exceeds the selected format limit.');
            }
            for($j=1;$j<=$max;$j++) {
                $art=self::read_variant_preview($prefix.'preview_'.$j,$old['previews'][$j] ?? null);
                if($art) {$p[$j]=$art;$total+=strlen(base64_decode($art['data'],true));}
            }
            $motion=in_array($format,array('video','animation'),true);
            $sha=$motion?strtolower(trim(self::field($prefix.'production_sha256'))):'';
            $notes=$motion?self::limit(sanitize_textarea_field(self::field($prefix.'production_notes')),2000):'';
            if(!self::safe_review_reference($notes)) self::fail('Production notes cannot contain share links or access tokens.');
            if($sha!=='' && !preg_match('/\A[a-f0-9]{64}\z/D',$sha)) self::fail('Enter a valid final-file SHA-256 fingerprint.');
            $rows[$i]=array('format'=>$format,'title'=>self::limit(sanitize_text_field(self::field($prefix.'title')),160),
                'caption'=>self::limit(sanitize_textarea_field(self::field($prefix.'caption')),4000),'previews'=>$p,
                'production_sha256'=>$sha,'production_notes'=>$notes,
                'duration_seconds'=>$motion?(self::parse_id(self::field($prefix.'duration_seconds')) ?? 0):0,
                'width'=>$motion?(self::parse_id(self::field($prefix.'width')) ?? 0):0,'height'=>$motion?(self::parse_id(self::field($prefix.'height')) ?? 0):0);
        }
        if($total>self::MAX_VARIANT_TOTAL_BYTES) self::fail('Combined private previews exceed the 640,000-byte record limit.');
        return $rows;
    }
    private static function render_variants($data) {
        if(empty($data['variants']) || !is_array($data['variants'])) return;
        echo '<div class="ss-creatives ss-creative-options">';
        foreach($data['variants'] as $i=>$v) {
            if(!is_array($v)) continue;
            printf('<article class="ss-creative-option" data-ss-variant="%d"><h4>Option %d: %s</h4><p class="ss-creative-format">%s</p>',$i,$i,esc_html($v['title'] ?? ''),esc_html(self::formats()[$v['format'] ?? ''] ?? 'Unknown'));
            printf('<p>Organic placement: %s.</p>',esc_html(self::supported_surface($data['platform'] ?? '',$v['format'] ?? '') ?: 'Not supported'));
            if(($data['customer_decision']['variant'] ?? 0)===$i) echo '<p class="ss-creative-selected">Selected option</p>';
            echo '<div class="ss-creative-previews ss-creative-preview">';
            foreach($v['previews'] ?? array() as $j=>$p) {
                printf('<figure><figcaption>%s %d</figcaption>',esc_html(($v['format'] ?? '')==='carousel'?'Slide':'Preview'),$j);
                self::render_artwork($p);
                $verified=self::verified_artwork($p);
                if($verified) {
                    $dimensions=@getimagesizefromstring(base64_decode($verified['data'],true));
                    if($dimensions) printf('<p>%d × %d pixels; SHA-256: <code class="ss-creative-fingerprint">%s</code></p>',$dimensions[0],$dimensions[1],esc_html($verified['sha256']));
                }
                echo '</figure>';
            }
            echo '</div><p>Caption:</p><pre style="white-space:pre-wrap">'.esc_html($v['caption'] ?? '').'</pre>';
            if(self::motion_variant($v)) {
                printf('<p>Storyboard only, not playable. Full file review is required separately. Recorded production format: %d × %d pixels, %d seconds.</p><p>%s</p><p>Production SHA-256: <code class="ss-creative-fingerprint">%s</code></p>',
                    $v['width'] ?? 0,$v['height'] ?? 0,$v['duration_seconds'] ?? 0,esc_html($v['production_notes'] ?? ''),esc_html($v['production_sha256'] ?? ''));
            }
            $fp=self::variant_fingerprint($data,(int)$i);
            if($fp!=='') printf('<p>Option fingerprint: <code class="ss-creative-fingerprint">%s</code></p>',esc_html($fp));
            echo '</article>';
        }
        echo '</div>';
    }
    private static function variant_fields($data) {
        echo '<h3>Three customer creative options</h3><p>Provide three distinct options. Upload private raster previews; single image = one, carousel = two to four ordered actual slides, video/animation = one to three storyboard stills. Each preview ≤96,000 bytes, total ≤640,000 bytes. For motion, enter the exact production file SHA-256 and metadata (do not paste private links or credentials). A storyboard is not approval of the final file. YouTube Studio accepts motion options only in this workflow; Pinterest accepts single image or motion only; other listed platforms use simple feed, photo or video placements. No Google Business Profile, paid ads, Stories or external posting transport.</p>';
        for($i=1;$i<=3;$i++) {
            $v=$data['variants'][$i] ?? array();$prefix='variant_'.$i.'_';
            printf('<fieldset><legend>Option %d</legend>',$i);
            self::select_field('Format',$prefix.'format',$v['format'] ?? 'image',self::formats());
            self::input('Creative title',$prefix.'title',$v['title'] ?? '');
            self::textarea('Exact caption',$prefix.'caption',$v['caption'] ?? '');
            for($j=1;$j<=4;$j++) {
                $p=$v['previews'][$j] ?? null; $key=$prefix.'preview_'.$j;
                if($p) self::render_artwork($p);
                printf('<p><label>Preview / slide %d <input type="file" name="%s" accept="image/png,image/jpeg,image/webp"></label>', $j,esc_attr($key));
                if($p) printf(' <label><input type="checkbox" name="%s" value="1"> Remove</label>',esc_attr('remove_'.$key));
                echo '</p>';
            }
            self::input('Motion production SHA-256',$prefix.'production_sha256',$v['production_sha256'] ?? '');
            self::input('Motion width (px)',$prefix.'width',$v['width'] ?? 0,'number');
            self::input('Motion height (px)',$prefix.'height',$v['height'] ?? 0,'number');
            self::input('Motion duration (seconds)',$prefix.'duration_seconds',$v['duration_seconds'] ?? 0,'number');
            self::textarea('Motion production notes (rendered video format, audio and review context; no private URL)',$prefix.'production_notes',$v['production_notes'] ?? '');
            echo '</fieldset>';
        }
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
            self::render_brand_context($data);
            $brand_current=self::brand_review_current($data);
            if(!empty($data['variants'])) self::render_variants($data);
            else { self::render_artwork($data['artwork'] ?? null); printf('<p>Legacy caption:</p><pre style="white-space:pre-wrap">%s</pre><p>Legacy record: request three new options before approval.</p>',esc_html($data['body'] ?? '')); }
            if (!empty($data['customer_decision']['note'])) printf('<p>Your feedback: %s</p>',esc_html($data['customer_decision']['note']));
            if (!empty($data['schedule']['at_utc'])) printf('<p>Scheduled slot: %s UTC (internal queue only).</p>',esc_html($data['schedule']['at_utc']));
            if ($data['status']==='scheduled' && !self::schedule_connection_current($data)) echo '<p>Hold: current brand, customer approval, active service or exact platform access needs review before manual publishing.</p>';
            if ($data['status']==='review' || in_array($data['status'],array('customer_approved','approved','scheduled'),true)) {
                printf('<form method="post" action="%s">',esc_url(admin_url('admin-post.php')));
                wp_nonce_field(self::CUSTOMER_ACTION.'_'.$record[0]->ID);
                printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d"><input type="hidden" name="version" value="%d">',esc_attr(self::CUSTOMER_ACTION),$record[0]->ID,$data['version']);
                echo '<p><label>Feedback (required for revision requests)<br><textarea maxlength="1000" name="feedback"></textarea></label></p>';
                if($data['status']==='review' && !self::options_supported($data)) echo '<p>Approval is on hold until the agency supplies three valid options for the intended platform.</p>';
                if($data['status']==='review' && $brand_current && self::options_supported($data)) {
                    echo '<fieldset class="ss-creative-selection"><legend>Select exactly one artwork option</legend>';
                    foreach($data['variants'] as $i=>$v) printf('<p><label><input type="radio" name="variant" value="%d"> Option %d: %s</label></p>',$i,$i,esc_html($v['title']));
                    echo '</fieldset><p><label><input type="checkbox" name="confirm" value="1"> I reviewed the selected artwork, caption, platform and planned date. I authorize the exact displayed image/slides for planned organic publication; motion storyboards are selected for direction only and do not authorize the final file.</label></p>';
                    echo '<button type="submit" name="verb" value="customer_approved">Approve selected option</button> ';
                }
                if($data['status']==='customer_approved' && $brand_current && isset($data['variants'][$data['customer_decision']['variant'] ?? 0])
                    && self::motion_variant($data['variants'][$data['customer_decision']['variant']]) && !self::selected_variant_current($data)) {
                    echo '<fieldset><legend>Separate final video / animation review</legend><p>Only complete after you independently received and reviewed the exact final file through a secure channel. The portal only shows storyboard stills.</p>';
                    echo '<p><label>Exact production SHA-256 <input type="text" name="full_sha256" maxlength="64"></label></p>';
                    echo '<p><label>Actual review reference (no private URL or credentials) <input type="text" name="full_reference" maxlength="1000"></label></p>';
                    echo '<p><label><input type="checkbox" name="full_confirm" value="1"> I independently reviewed the complete exact file, including its audio, and authorize this version with its selected caption, platform and planned date.</label></p>';
                    echo '<button type="submit" name="verb" value="full_media_review">Confirm final file review</button></fieldset>';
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
        if(in_array($verb,array('customer_approved','full_media_review'),true) && !self::brand_review_current($data))
            self::fail('Brand profile changed or is awaiting approval. Ask the agency to revise and request a new decision.');
        if (($verb==='full_media_review' && $data['status']!=='customer_approved') || ($verb==='customer_approved' && $data['status']!=='review')
            || ($verb==='changes_requested' && !in_array($data['status'],array('review','customer_approved','approved','scheduled'),true))) self::fail('This artwork changed; reload before deciding.');
        $feedback=self::limit(sanitize_textarea_field(self::field('feedback')),1000);
        if ($verb==='changes_requested' && $feedback==='') self::fail('Revision feedback is required.');
        if (!in_array($verb,array('customer_approved','changes_requested','full_media_review'),true)) self::fail('Invalid decision.');
        if($verb==='full_media_review') {
            $option=$data['customer_decision']['variant'] ?? 0;
            $fp=self::variant_fingerprint($data,$option);
            $variant=$data['variants'][$option] ?? null;
            $sha=strtolower(trim(self::field('full_sha256')));
            $reference=self::limit(sanitize_textarea_field(self::field('full_reference')),1000);
            if($fp==='' || ($data['customer_decision']['fingerprint'] ?? '')!==$fp || ($data['customer_decision']['actor'] ?? 0)!==get_current_user_id()
                || ($data['customer_decision']['decision'] ?? '')!=='customer_approved' || ($data['customer_decision']['creative_revision'] ?? null)!==($data['creative_revision'] ?? 0) || !self::motion_variant($variant)
                || self::selected_variant_current($data) || self::field('full_confirm')!=='1' || $reference==='' || !self::safe_review_reference($reference) || $sha!==($variant['production_sha256'] ?? ''))
                self::fail('Exact final file and completed independent review are required.');
            $data['customer_decision']['full_media_review']=array('actor'=>get_current_user_id(),'time_utc'=>current_time('mysql',true),
                'reference'=>$reference,'sha256'=>$sha,'fingerprint'=>$fp,'reviewed_version'=>$data['version']);
        } else {
            $decision=array('actor'=>get_current_user_id(),'time_utc'=>current_time('mysql',true),'decision'=>$verb,
                'reviewed_version'=>$record[1]['version'],'note'=>$feedback);
            if($verb==='customer_approved') {
                $option=self::parse_id(self::field('variant'));
                $fp=self::variant_fingerprint($data,$option);
                if(self::field('confirm')!=='1' || $fp==='') self::fail('Confirm and select exactly one available artwork option.');
                $decision['variant']=$option;$decision['creative_revision']=$data['creative_revision'];$decision['fingerprint']=$fp;
            }
            $data['status']=$verb;$data['customer_decision']=$decision;
        }
        $data['version']++;
        $data['approval']=null; $data['schedule']=null;
        $data['history'][]=array('actor'=>get_current_user_id(),'time_utc'=>current_time('mysql',true),'event'=>$verb,'brand_fingerprint'=>$data['brand_context']['fingerprint'] ?? '',
            'feedback'=>$feedback,'reviewed_version'=>$record[1]['version'],'previous_status'=>$record[1]['status'],
            'variant'=>$data['customer_decision']['variant'] ?? 0,'fingerprint'=>$data['customer_decision']['fingerprint'] ?? '',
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
        $data['history'][] = array('actor' => $actor, 'time_utc' => $time, 'event' => $verb,'brand_fingerprint'=>$data['brand_context']['fingerprint'] ?? '');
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
            if ($d['status']==='scheduled' && !self::schedule_connection_current($d)) $label.=' (hold: verify brand / approval / connection)';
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
        if (!isset(self::sectors()[$sector]) || $channel === '') self::fail('Sector and channel are required.');
        $customer_raw=self::field('customer_id');
        $customer_id=self::parse_id($customer_raw === '' ? '0' : $customer_raw);
        if ($customer_id === null || ($customer_id && !self::customer_profile($customer_id))) self::fail('Choose an available customer business.');
        if ($previous && ($previous['customer_id'] ?? 0)!==$customer_id) self::fail('Customer ownership is fixed; create a new record for another client.');
        $date=self::field('planned_date'); $platform=self::field('platform');
        if ($date!=='' && !self::valid_date($date)) self::fail('Enter a valid planned date.');
        if ($customer_id && ($date==='' || !isset(self::platforms()[$platform]))) self::fail('Customer artwork requires a planned date and supported organic platform.');
        if ($platform!=='' && !isset(self::platforms()[$platform])) self::fail('Unsupported platform.');
        if(!$customer_id && $body==='') self::fail('Agency draft content is required.');
        $artwork=$customer_id?null:self::read_artwork($previous['artwork'] ?? null);
        $variants=$customer_id?self::read_variants($previous['variants'] ?? array()):array();
        $brand=self::current_brand_context($customer_id);
        if($brand['state']==='approved') {
            $posted_digest=self::field('brand_review_fingerprint');
            $confirmed=self::field('brand_review')==='1' && is_string($posted_digest) && hash_equals($brand['fingerprint'],$posted_digest);
            // New record is saved as a draft first because its customer is selected on this form;
            // do not silently attest to a brand stamp the editor could not yet see.
            if(!$confirmed && $previous===null) $brand=array('state'=>'needs_review','fingerprint'=>'');
            elseif(!$confirmed) self::fail('Review every option against the exact current approved customer brand profile. Reload if the brand changed, then confirm and save.');
        }
        return array('sector'=>$sector, 'channel'=>$channel, 'body'=>$body,
            'source'=>self::limit(sanitize_textarea_field(self::field('source')), 2000),'customer_id'=>$customer_id,
            'planned_date'=>$date,'platform'=>$platform,'artwork'=>$artwork,'variants'=>$variants,
            'creative_revision'=>$customer_id ? (($previous['creative_revision'] ?? 0)+1) : 0,
            'brand_context'=>$brand,
            'customer_decision'=>null,'approval'=>null,'schedule'=>null,'publication'=>null);
    }
    private static function validate_transition($verb, &$data) {
        $owner=$data['customer_id'] ?? 0;
        if($owner && in_array($verb,array('review','approved','scheduled','published'),true) && !self::brand_review_current($data))
            self::fail('Brand profile changed, is awaiting approval, or is unverifiable. Return to draft, review the current approved brand, save and obtain a fresh customer decision.');
        if ($verb === 'review' || $verb === 'draft') {
            $data['approval'] = null; $data['customer_decision']=null; $data['schedule']=null; $data['publication']=null;
        }
        if ($verb === 'review' && $owner && (!self::assigned_user($owner) || !self::options_supported($data))) self::fail('Assign the customer account and prepare exactly three complete, distinct creative options for supported organic placements before requesting review.');
        if ($verb === 'approved') {
            if ($owner && (($data['customer_decision']['decision'] ?? '')!=='customer_approved'
                || ($data['customer_decision']['actor'] ?? 0)!==self::assigned_user($owner)
                || !self::assigned_user($owner) || !self::selected_variant_current($data))) self::fail('Current exact selected customer approval is required, including separate final motion-file review where applicable.');
            if($owner && self::field('format_review')!=='1') self::fail('Confirm exact selected production format and placement requirements manually.');
            if (self::field('factual') !== '1') self::fail('Confirm accuracy and permissions.');
            $note = self::limit(sanitize_textarea_field(self::field('note')), 1000);
            if ($note === '') self::fail('Approval evidence/reference is required.');
            $clinician = self::limit(sanitize_text_field(self::field('clinician')), 160);
            if ($data['sector'] !== 'general') {
                if ($clinician === '' || self::field('clinical') !== '1') self::fail('Document approval by the responsible authorized clinician and profession-specific review.');
                if ($data['sector'] === 'rmt' && self::field('rmt_review') !== '1') self::fail('Ontario RMT advertising review must be confirmed.');
            }
            $data['approval'] = array('recorded_by'=>get_current_user_id(), 'time_utc'=>current_time('mysql', true), 'reference'=>$note,'clinician'=>$clinician,'fingerprint'=>$owner?($data['customer_decision']['fingerprint'] ?? ''):'','format_review'=>(bool)$owner);
        }
        if ($verb==='scheduled') {
            $connection=self::integration_record($owner,$data['platform'] ?? '');
            if (!$owner || !self::assigned_user($owner) || ($data['customer_decision']['actor'] ?? 0)!==self::assigned_user($owner)
                || ($data['customer_decision']['decision'] ?? '')!=='customer_approved' || empty($data['approval'])
                || !$connection || empty($data['approval']['format_review']) || !self::selected_variant_current($data) || ($data['approval']['fingerprint'] ?? '')!==($data['customer_decision']['fingerprint'] ?? null)) self::fail('Customer and admin approval, active service and current verified content permission are required.');
            $timestamp=self::schedule_timestamp(self::field('scheduled_at'));
            if ($timestamp===null || $timestamp<=time() || gmdate('Y-m-d',$timestamp)!==($data['planned_date'] ?? '') || !self::connection_slot_current($connection,$timestamp)) self::fail('Choose a future UTC time on the approved planned date within exact account evidence expiry.');
            $data['schedule']=array('at_utc'=>gmdate('Y-m-d H:i:s',$timestamp),'actor'=>get_current_user_id(),'created_utc'=>current_time('mysql',true),
                'asset_id'=>$connection['asset_id'],'connection_checked_utc'=>$connection['checked_utc'],'connection_revision'=>$connection['revision'],'connection_evidence_fingerprint'=>$connection['evidence_fingerprint'],'connection_expires_on'=>$connection['expires_on'],'fingerprint'=>$data['customer_decision']['fingerprint']);
        }
        if ($verb==='published') {
            $due=isset($data['schedule']['at_utc']) ? strtotime($data['schedule']['at_utc'].' UTC') : false;
            $evidence=self::limit(sanitize_textarea_field(self::field('publish_reference')),1000);
            if (!$owner || !self::assigned_user($owner) || ($data['customer_decision']['actor'] ?? 0)!==self::assigned_user($owner)
                || !self::schedule_connection_current($data) || !$due || $due>time()
                || self::field('published_confirm')!=='1' || $evidence==='') self::fail('Record actual authorized publication only after the scheduled time with current permission and evidence.');
            $data['publication']=array('recorded_by'=>get_current_user_id(),'recorded_utc'=>current_time('mysql',true),'reference'=>$evidence,'fingerprint'=>$data['customer_decision']['fingerprint']);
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
        if(!empty($data['customer_id'])) {
            self::render_brand_context($data);
            $current_brand=self::current_brand_context($data['customer_id']);
            if(class_exists('SparkSprint_Customer_Brand')) {
                $brand_url=add_query_arg(array('post_type'=>SparkSprint_Customers::POST_TYPE,'page'=>'ss-customer-brand','business'=>$data['customer_id']),admin_url('edit.php'));
                printf('<p><a href="%s" target="_blank" rel="noopener noreferrer">Review customer logo, brand palette, font, tone and creative preferences</a></p>',esc_url($brand_url));
            }
            if($current_brand['state']==='approved') {
                printf('<p>Review against current exact brand SHA-256: <code>%s</code>.</p><input type="hidden" name="brand_review_fingerprint" value="%s">',esc_html($current_brand['fingerprint']),esc_attr($current_brand['fingerprint']));
                echo '<p><label><input type="checkbox" name="brand_review" value="1"> I reviewed all options against this exact approved customer brand revision.</label></p>';
            }
        } else echo '<p>For a new customer with a configured brand, save a draft first, then reopen it to review the exact approved brand revision before customer review.</p>';
        echo '<p>A pending, changed or invalid configured brand prevents review and scheduling until resolved. No approval is inferred for missing legacy profiles.</p>';
        self::render_design_guidance();
        self::variant_fields($data);
        echo '<p><label>Agency-only private artwork preview (PNG/JPG/WebP, up to 500 KiB) <input type="file" name="artwork" accept="image/png,image/jpeg,image/webp"></label></p>';
        if (!empty($data['artwork'])) echo '<p><label><input type="checkbox" name="remove_artwork" value="1"> Remove current artwork</label></p>';
        self::select_field('Industry / profession', 'sector', $data['sector'] ?? 'general', self::sectors());
        self::input('Channel (e.g. blog, social)', 'channel', $data['channel'] ?? '');
        self::textarea('Agency draft content or internal customer brief (no patient-identifiable information)', 'body', $data['body'] ?? '');
        self::textarea('Claim sources and permission references', 'source', $data['source'] ?? '');
    }
    private static function summary_fields($data) {
        $owner=self::customer_profile($data['customer_id'] ?? 0);
        printf('<p>Customer: %s. Planned date: %s UTC. Platform: %s.</p>',esc_html($owner ? $owner->post_title : 'Agency / unassigned'),esc_html($data['planned_date'] ?? 'Not planned'),esc_html(self::platforms()[$data['platform'] ?? ''] ?? 'None'));
        self::render_brand_context($data);
        self::render_artwork($data['artwork'] ?? null);
        self::render_variants($data);
        if(!empty($data['customer_decision'])) printf('<p>Customer decision: %s, user #%d, %s UTC. Feedback: %s.</p>',
            esc_html($data['customer_decision']['decision']), (int)$data['customer_decision']['actor'],esc_html($data['customer_decision']['time_utc']),esc_html($data['customer_decision']['note']));
        if(!empty($data['customer_decision']['variant'])) {
            printf('<p>Selected option %d, authorization fingerprint: <code>%s</code>.</p>',$data['customer_decision']['variant'],esc_html($data['customer_decision']['fingerprint'] ?? ''));
            if(!self::selected_variant_current($data)) echo '<p>Hold: exact selected variant or final motion-file approval is incomplete.</p>';
        }
        if(!empty($data['schedule']['at_utc'])) printf('<p>Internal scheduled slot: %s UTC. No publishing transport.</p>',esc_html($data['schedule']['at_utc']));
        if(($data['status'] ?? '')==='scheduled' && !self::schedule_connection_current($data)) echo '<p>Hold: verify current brand, customer approval, active service and the exact platform before manually publishing.</p>';
        if(!empty($data['publication'])) printf('<p>Manually recorded publication evidence: %s.</p>',esc_html($data['publication']['reference']));
        printf('<p>Sector: %s; channel: %s. Internal brief (not selected caption):</p><pre style="white-space:pre-wrap">%s</pre><p>Sources: %s</p>', esc_html(self::sectors()[$data['sector']] ?? ''), esc_html($data['channel'] ?? ''), esc_html($data['body'] ?? ''), esc_html($data['source'] ?? ''));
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
        echo '<p><label><input name="factual" type="checkbox" value="1" required> Claims checked for accuracy, permission, exact selected creative bytes/final-file hash, applicable platform format and advertising standards.</label></p>';
        if(!empty($data['customer_id'])) {
            echo '<p><label><input name="format_review" type="checkbox" value="1" required> I manually verified the exact selected production creative: dimensions/aspect ratio, media count, encoding and duration (if motion), crop/safe areas, caption and intended organic placement in the platform&#39;s current official instructions. Preview bounds are internal storage limits, not accepted platform specifications.</label></p>';
            self::render_design_guidance($data['platform'] ?? '');
            $guides=self::platform_guides();
            if(isset($guides[$data['platform']])) printf('<p><a href="%s" target="_blank" rel="noopener noreferrer">Official platform publishing guidance</a></p>',esc_url($guides[$data['platform']]));
        }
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
require_once __DIR__.'/creative-studio.php';
SparkSprint_Content_Studio::boot();
require_once __DIR__.'/creative-handoff.php';
SparkSprint_Creative_Handoff::boot();
require_once __DIR__.'/creative-delivery.php';
SparkSprint_Creative_Delivery::boot();

require_once __DIR__.'/editorial-planning.php';
SparkSprint_Editorial_Planning::boot();

require_once __DIR__.'/manual-social-readiness.php';
SparkSprint_Manual_Social_Readiness::boot();
