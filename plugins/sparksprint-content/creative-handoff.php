<?php
defined('ABSPATH') || exit;
/**
 * Private metadata-only production handoff. This is not a renderer, attachment store,
 * delivery channel, publication queue, or proof that the server has seen a physical file.
 */
final class SparkSprint_Creative_Handoff {
    const TYPE='ss_creative_handoff';
    const MENU='sparksprint-creative-handoffs';
    const ADMIN_ACTION='ss_handoff_admin';
    const SUBMIT_ACTION='ss_handoff_submit';
    const QUERY='ss_creative_handoff';
    const KEY_META='_ss_handoff_source_key';
    const ASSIGNEE_META='_ss_handoff_assignee';
    const LIMIT_BYTES=2147483647;

    public static function boot() {
        add_action('init',array(__CLASS__,'register'));
        add_action('admin_menu',array(__CLASS__,'menu'),21);
        add_action('admin_post_'.self::ADMIN_ACTION,array(__CLASS__,'admin_handle'));
        add_action('admin_post_'.self::SUBMIT_ACTION,array(__CLASS__,'submit_handle'));
        add_action('template_redirect',array(__CLASS__,'staff_response'),-19);
        add_shortcode('sparksprint_staff_handoff_link',array(__CLASS__,'staff_link'));
    }
    public static function register() {
        register_post_type(self::TYPE,array('label'=>'Private creative handoffs','public'=>false,'publicly_queryable'=>false,
            'show_ui'=>false,'show_in_rest'=>false,'show_in_nav_menus'=>false,'show_in_admin_bar'=>false,'can_export'=>false,
            'rewrite'=>false,'query_var'=>false,'exclude_from_search'=>true,'map_meta_cap'=>false,'supports'=>array('title','editor'),
            'capabilities'=>array_fill_keys(array('edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts',
                'read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts',
                'edit_private_posts','edit_published_posts','create_posts'),'manage_options')));
    }
    public static function admin_allowed() {return is_user_logged_in() && current_user_can('read') && current_user_can('manage_options');}
    private static function staff_account($user) {
        return $user && (array)$user->roles===array('sparksprint_delivery_staff')
            && user_can($user,'read') && user_can($user,'sparksprint_delivery_work') && !user_can($user,'manage_options');
    }
    public static function dedicated_staff() {return is_user_logged_in() && self::staff_account(wp_get_current_user());}
    public static function staff_url() {return add_query_arg(self::QUERY,'1',home_url('/'));}
    public static function staff_link() {
        return self::dedicated_staff()?'<p><a href="'.esc_url(self::staff_url()).'">Private creative handoffs</a> · Assigned local-file evidence only.</p>':'';
    }
    public static function menu() {
        add_submenu_page(SparkSprint_Content::SLUG,'Creative Handoffs','Creative Handoffs','manage_options',self::MENU,array(__CLASS__,'screen'));
    }
    private static function admin_url($args=array()) {return add_query_arg(array_merge(array('page'=>self::MENU),$args),admin_url('admin.php'));}
    private static function field($key) {return isset($_POST[$key]) && is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    private static function number($value,$min=0,$max=PHP_INT_MAX) {
        if(!is_string($value) || !preg_match('/\A(?:0|[1-9][0-9]*)\z/D',$value)) return null;
        $v=filter_var($value,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>$min,'max_range'=>$max)));
        return $v===false?null:$v;
    }
    private static function sha($value) {return is_string($value) && (bool)preg_match('/\A[a-f0-9]{64}\z/D',$value);}
    private static function safe_reference($value,$max=400) {
        return is_string($value) && trim($value)!=='' && strlen($value)<=$max
            && !preg_match('~(?:https?://|ftp://|www\.|data:|bearer\s+|\bpassword\b|\bsecret\b|\btoken\b)~i',$value);
    }
    private static function fail($message,$code=400) {wp_die(esc_html($message),'',array('response'=>$code,'back_link'=>true));}
    private static function post_only() {if(($_SERVER['REQUEST_METHOD'] ?? '')!=='POST') self::fail('POST required.',405);}
    private static function user_assigned($customer,$actor) {
        if(!class_exists('SparkSprint_Customers') || !is_int($customer) || $customer<1 || !is_int($actor) || $actor<1) return false;
        $p=get_post($customer);
        if(!$p || $p->post_type!==SparkSprint_Customers::POST_TYPE || !in_array($p->post_status,array('publish','private'),true)
            || $p->post_password!=='' || get_post_meta($customer,SparkSprint_Customers::STATUS_META,true)!=='active') return false;
        $assigned=SparkSprint_Customers::exact_assigned_user($customer);
        if($assigned!==$actor || !SparkSprint_Customers::eligible_user($actor)) return false;
        $u=get_user_by('id',$actor);
        if(!$u || !in_array('sparksprint_customer',(array)$u->roles,true) || !user_can($u,'read') || user_can($u,'manage_options')) return false;
        $ids=SparkSprint_Customers::assigned_ids($actor,array('publish','private'),2);
        return count($ids)===1 && (int)$ids[0]===$customer;
    }
    /** Actual selected raster hashes/dimensions/bytes, or previously reviewed external motion identity.
     * This pure metadata mapping never stores original raster payloads in the job. */
    public static function expected_assets($variant) {
        if(!is_array($variant) || !is_string($variant['format'] ?? null)) return null;
        $f=$variant['format'];$items=array();
        if(in_array($f,array('image','carousel'),true)) {
            $previews=$variant['previews'] ?? null;
            if(!is_array($previews) || ($f==='image' && count($previews)!==1) || ($f==='carousel' && (count($previews)<2 || count($previews)>4))
                || array_keys($previews)!==range(1,count($previews))) return null;
            $formats=array('image/png'=>'png','image/jpeg'=>'jpeg','image/webp'=>'webp');
            foreach($previews as $i=>$p) {
                if(!is_array($p) || !is_string($p['data'] ?? null) || strlen($p['data'])>128000 || !self::sha($p['sha256'] ?? null)) return null;
                $bytes=base64_decode($p['data'],true);
                if($bytes===false || SparkSprint_Content::artwork_from_bytes($bytes)!==$p) return null;
                $info=@getimagesizefromstring($bytes);
                if(!$info || !isset($formats[$info['mime']])) return null;
                $items[$i]=array('position'=>$i,'kind'=>'raster','format'=>$formats[$info['mime']],'sha256'=>$p['sha256'],
                    'width'=>$info[0],'height'=>$info[1],'bytes'=>strlen($bytes),'duration_seconds'=>0);
            }
        } elseif(in_array($f,array('video','animation'),true)) {
            if(!self::sha($variant['production_sha256'] ?? null) || !is_int($variant['width'] ?? null) || !is_int($variant['height'] ?? null)
                || !is_int($variant['duration_seconds'] ?? null) || $variant['width']<1 || $variant['width']>8192 || $variant['height']<1
                || $variant['height']>8192 || $variant['duration_seconds']<1 || $variant['duration_seconds']>86400) return null;
            // Content approval already binds the independently reviewed complete final file SHA. Format/byte count were not measured there.
            $items[1]=array('position'=>1,'kind'=>'motion','format'=>'rendered-video','sha256'=>$variant['production_sha256'],
                'width'=>$variant['width'],'height'=>$variant['height'],'bytes'=>0,'duration_seconds'=>$variant['duration_seconds']);
        } else return null;
        return $items;
    }
    /** Read-only admin-only source snapshot; never expose a customer record to delivery staff. */
    public static function approved_source($id) {
        if(!self::admin_allowed() || !is_int($id) || $id<1 || !class_exists('SparkSprint_Content')) return null;
        $p=get_post($id);
        if(!$p || $p->post_type!==SparkSprint_Content::TYPE || $p->post_status!=='private' || $p->post_password!=='') return null;
        $d=json_decode($p->post_content,true);
        if(!is_array($d) || !is_int($d['customer_id'] ?? null) || $d['customer_id']<1 || (int)$p->post_parent!==$d['customer_id']
            || !in_array($d['status'] ?? '',array('approved','scheduled'),true)
            || !is_int($d['creative_revision'] ?? null) || $d['creative_revision']<1
            || !SparkSprint_Content::selected_variant_current($d) || !SparkSprint_Content::brand_review_current($d)
            || !self::sha($d['customer_decision']['fingerprint'] ?? null)
            || ($d['approval']['fingerprint'] ?? null)!==$d['customer_decision']['fingerprint']
            || ($d['approval']['format_review'] ?? false)!==true
            || !self::user_assigned($d['customer_id'],$d['customer_decision']['actor'] ?? 0)
            || !SparkSprint_Content::valid_date($d['planned_date'] ?? null)) return null;
        $choice=$d['customer_decision']['variant'];
        $v=$d['variants'][$choice];$assets=self::expected_assets($v);
        if(!$assets) return null;
        $surface=SparkSprint_Content::supported_surface($d['platform'] ?? null,$v['format']);
        if($surface==='') return null;
        return array('content_id'=>$id,'customer_id'=>$d['customer_id'],'creative_revision'=>$d['creative_revision'],
            'variant'=>$choice,'fingerprint'=>$d['customer_decision']['fingerprint'],'brand_fingerprint'=>$d['brand_context']['fingerprint'] ?? '',
            'platform'=>$d['platform'],'surface'=>$surface,'planned_date'=>$d['planned_date'],'format'=>$v['format'],'assets'=>$assets);
    }
    public static function source_key($snapshot) {
        if(!is_array($snapshot) || !self::sha($snapshot['fingerprint'] ?? null) || !is_int($snapshot['content_id'] ?? null)) return '';
        return hash('sha256',$snapshot['content_id'].':'.$snapshot['fingerprint']);
    }
    public static function source_current($snapshot) {
        if(!is_array($snapshot) || !is_int($snapshot['content_id'] ?? null)) return false;
        // Strict same exact approved choice, revision, owner, brand, planned date and media expectation.
        return self::approved_source($snapshot['content_id'])===$snapshot;
    }
    /** Validate locally reported file metadata against the exact expected approved asset(s).
     * This does not inspect physical files and is not a transport receipt. */
    public static function normalize_submission($snapshot,$entries,$evidence,$tool) {
        if(!self::valid_snapshot_shape($snapshot) || !is_array($entries)
            || array_keys($entries)!==array_keys($snapshot['assets']) || !self::safe_reference($evidence)
            || !self::safe_reference($tool,100)) return null;
        $normalized=array();
        foreach($snapshot['assets'] as $i=>$expected) {
            $actual=$entries[$i] ?? null;
            if(!is_array($expected) || !is_array($actual) || !self::sha($actual['sha256'] ?? null)
                || !hash_equals($expected['sha256'],$actual['sha256']) || !is_string($actual['format'] ?? null)
                || !is_int($actual['width'] ?? null) || !is_int($actual['height'] ?? null) || !is_int($actual['bytes'] ?? null)
                || !is_int($actual['duration_ms'] ?? null) || $actual['width']!==$expected['width'] || $actual['height']!==$expected['height']
                || $actual['bytes']<1 || $actual['bytes']>self::LIMIT_BYTES) return null;
            if($expected['kind']==='raster') {
                if($actual['format']!==$expected['format'] || $actual['bytes']!==$expected['bytes'] || $actual['duration_ms']!==0) return null;
            } elseif($expected['kind']==='motion') {
                // Exact approved file SHA determines identity. Approved motion stores whole seconds, so report actual measured milliseconds.
                if(!in_array($actual['format'],array('mp4','webm','mov'),true) || $actual['duration_ms']<1
                    || abs($actual['duration_ms']-$expected['duration_seconds']*1000)>500) return null;
            } else return null;
            $normalized[$i]=array('position'=>$i,'format'=>$actual['format'],'sha256'=>$actual['sha256'],'width'=>$actual['width'],
                'height'=>$actual['height'],'bytes'=>$actual['bytes'],'duration_ms'=>$actual['duration_ms']);
        }
        return array('assets'=>$normalized,'evidence'=>$evidence,'tool'=>$tool);
    }
    public static function states() {return array('open'=>'Awaiting local-file evidence','submitted'=>'Evidence submitted; manual review required',
        'accepted'=>'Manual handoff accepted','cancelled'=>'Cancelled');}
    private static function record($id) {
        $p=get_post($id);
        if(!$p || $p->post_type!==self::TYPE || $p->post_status!=='private' || $p->post_password!=='') return null;
        $d=json_decode($p->post_content,true);
        if(!is_array($d) || !is_int($d['version'] ?? null) || $d['version']<1 || !is_string($d['status'] ?? null)
            || !isset(self::states()[$d['status']]) || !is_array($d['source'] ?? null) || !is_int($d['source']['customer_id'] ?? null)
            || $d['source']['customer_id']<1 || (int)$p->post_parent!==$d['source']['customer_id']
            || !is_int($d['assignee'] ?? null) || $d['assignee']<0 || get_post_meta($id,self::ASSIGNEE_META,true)!==(string)$d['assignee']
            || self::source_key($d['source'])==='' || get_post_meta($id,self::KEY_META,true)!==self::source_key($d['source'])
            || !self::valid_snapshot_shape($d['source']) || !is_array($d['history'] ?? null) || count($d['history'])>100) return null;
        $reported=$d['submission']['reported'] ?? null;
        if(in_array($d['status'],array('submitted','accepted'),true)) {
            if(!is_array($reported) || !is_int($d['submission']['actor'] ?? null) || !is_string($d['submission']['at_utc'] ?? null)
                || self::normalize_submission($d['source'],$reported['assets'] ?? null,$reported['evidence'] ?? null,$reported['tool'] ?? null)!==$reported) return null;
        }
        if($d['status']==='accepted') {
            $a=$d['acceptance'] ?? null;
            if(!is_array($a) || !is_int($a['actor'] ?? null) || !is_string($a['at_utc'] ?? null) || !self::safe_reference($a['reference'] ?? null)
                || ($a['fingerprint'] ?? '')!==$d['source']['fingerprint'] || ($a['submission_sha256'] ?? '')!==hash('sha256',wp_json_encode($reported))
                || !in_array($a['review_mode'] ?? '',array('separate_reviewer','self_reviewed'),true)) return null;
        }
        return array($p,$d);
    }
    private static function valid_snapshot_shape($s) {
        if(!is_array($s) || !is_int($s['content_id'] ?? null) || $s['content_id']<1 || !is_int($s['customer_id'] ?? null) || $s['customer_id']<1
            || !is_int($s['creative_revision'] ?? null) || $s['creative_revision']<1 || !is_int($s['variant'] ?? null) || $s['variant']<1 || $s['variant']>3
            || !self::sha($s['fingerprint'] ?? null) || !is_string($s['brand_fingerprint'] ?? null)
            || ($s['brand_fingerprint']!=='' && !self::sha($s['brand_fingerprint']))
            || !is_string($s['platform'] ?? null) || !is_string($s['surface'] ?? null) || !SparkSprint_Content::valid_date($s['planned_date'] ?? null)
            || !in_array($s['format'] ?? '',array('image','carousel','video','animation'),true) || !is_array($s['assets'] ?? null)
            || count($s['assets'])<1 || count($s['assets'])>4 || array_keys($s['assets'])!==range(1,count($s['assets']))) return false;
        foreach($s['assets'] as $i=>$a) {
            if(!is_array($a) || ($a['position'] ?? null)!==$i || !self::sha($a['sha256'] ?? null)
                || !in_array($a['kind'] ?? '',array('raster','motion'),true) || !is_string($a['format'] ?? null)
                || !is_int($a['width'] ?? null) || !is_int($a['height'] ?? null) || $a['width']<1 || $a['width']>8192 || $a['height']<1 || $a['height']>8192
                || !is_int($a['bytes'] ?? null) || $a['bytes']<0 || !is_int($a['duration_seconds'] ?? null) || $a['duration_seconds']<0) return false;
            if($a['kind']==='raster' && (!in_array($s['format'],array('image','carousel'),true) || !in_array($a['format'],array('png','jpeg','webp'),true)
                || $a['bytes']<1 || $a['bytes']>96000 || $a['duration_seconds']!==0)) return false;
            if($a['kind']==='motion' && (!in_array($s['format'],array('video','animation'),true) || $a['format']!=='rendered-video'
                || $a['bytes']!==0 || $a['duration_seconds']<1 || $a['duration_seconds']>86400)) return false;
        }
        if($s['format']==='carousel') return count($s['assets'])>=2;
        return count($s['assets'])===1;
    }
    private static function can_submit($d) {
        if(self::admin_allowed()) return self::source_current($d['source']);
        return self::dedicated_staff() && $d['assignee']>0 && $d['assignee']===(int)get_current_user_id();
    }
    private static function lock($key) {
        if(!add_option($key,'locked','','no')) self::fail('Another handoff write is in progress. Reload and retry.');
    }
    private static function store($id,$data,$expected) {
        $encoded=wp_json_encode($data);
        if(!is_string($encoded) || strlen($encoded)>64000 || count($data['history'] ?? array())>100) self::fail('Handoff metadata limit reached.');
        $key=$id?'_ss_handoff_write_'.$id:'_ss_handoff_create_'.self::source_key($data['source']);
        self::lock($key);$error='';$result=0;
        try {
            if($id) clean_post_cache($id);
            $current=$id?self::record($id):null;
            if($id && (!$current || $current[1]['version']!==$expected)) $error='Handoff changed. Reload before saving.';
            elseif((!$id || $data['status']==='accepted') && !self::source_current($data['source'])) $error='Source approval changed. Reload before creating a handoff.';
            else {
                if(!$id) {
                    $existing=get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$data['source']['customer_id'],
                        'meta_key'=>self::KEY_META,'meta_value'=>self::source_key($data['source']),'numberposts'=>1,'fields'=>'ids'));
                    if($existing) $error='A handoff already exists for this exact approved choice; use its existing record.';
                }
                if($error==='') {
                    $post=array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$data['source']['customer_id'],
                        'post_title'=>'Creative handoff for content #'.$data['source']['content_id'],'post_content'=>$encoded,
                        'meta_input'=>array(self::KEY_META=>self::source_key($data['source']),self::ASSIGNEE_META=>(string)$data['assignee']));
                    if($id){$post['ID']=$id;$post['post_author']=(int)$current[0]->post_author;}
                    $result=wp_insert_post(wp_slash($post),true);
                    if(is_wp_error($result)||!$result) $error='Storage failed.';
                    else {
                        $saved=self::record($result);
                        if(!$saved || $saved[1]!==$data) $error='Saved handoff could not be verified. Inspect before retrying.';
                    }
                }
            }
        } finally {delete_option($key);}
        if($error!=='') self::fail($error);
        return $result;
    }
    private static function event($verb,$note='') {return array('verb'=>$verb,'actor'=>(int)get_current_user_id(),'at_utc'=>current_time('mysql',true),'note'=>$note);}
    public static function admin_handle() {
        if(!self::admin_allowed()) self::fail('Access denied.',403);
        self::post_only();check_admin_referer(self::ADMIN_ACTION);
        $verb=self::field('verb');
        if($verb==='create') {
            $source=self::approved_source(self::number(self::field('content_id'),1));
            $assignee=self::number(self::field('assignee'));
            if(!$source || $assignee===null || ($assignee && !self::staff_account(get_user_by('id',$assignee)))) self::fail('Choose a current approved customer asset and eligible delivery assignee.');
            if(self::field('confirm')!=='1' || !hash_equals($source['fingerprint'],self::field('source_fingerprint'))) self::fail('Review and confirm the exact current approved source first.');
            $note=sanitize_textarea_field(self::field('note'));
            if($note!=='' && !self::safe_reference($note)) self::fail('Use a short internal note without URLs or credentials.');
            $data=array('version'=>1,'status'=>'open','source'=>$source,'assignee'=>$assignee,'note'=>$note,'submission'=>null,'acceptance'=>null,'history'=>array(self::event('created')));
            $id=self::store(0,$data,0);
        } else {
            $id=self::number(self::field('id'),1);$r=$id?self::record($id):null;
            if(!$r) self::fail('Handoff unavailable.');
            $data=$r[1];$version=self::number(self::field('version'),1);
            if($version!==$data['version']) self::fail('Handoff changed. Reload.');
            $note=sanitize_textarea_field(self::field('note'));
            if(!self::safe_reference($note)) self::fail('A short manual evidence/reference note is required; no private links or credentials.');
            if($verb==='accept' && $data['status']==='submitted') {
                $s=$data['submission']['reported'] ?? null;
                if(self::field('confirm')!=='1' || !self::source_current($data['source']) || !is_array($s)
                    || self::normalize_submission($data['source'],$s['assets'] ?? null,$s['evidence'] ?? null,$s['tool'] ?? null)!==$s)
                    self::fail('Current exact approval and complete matching local evidence must be reviewed independently.');
                // The administrator records a human review of exact bytes, not server inspection or social publication.
                $data['status']='accepted';$data['acceptance']=array('actor'=>(int)get_current_user_id(),'at_utc'=>current_time('mysql',true),
                    'reference'=>$note,'fingerprint'=>$data['source']['fingerprint'],'review_mode'=>$data['submission']['actor']===(int)get_current_user_id()?'self_reviewed':'separate_reviewer','submission_sha256'=>hash('sha256',wp_json_encode($s)));
            } elseif($verb==='reopen' && $data['status']==='submitted') {
                if(!self::source_current($data['source'])) self::fail('Source is stale. Cancel this handoff and review new content.');
                $data['status']='open';$data['submission']=null;
            } elseif($verb==='cancel' && in_array($data['status'],array('open','submitted'),true)) $data['status']='cancelled';
            else self::fail('Invalid handoff transition.');
            $data['version']++;$data['history'][]=self::event($verb,$note);$id=self::store($id,$data,$version);
        }
        wp_safe_redirect(self::admin_url(array('handoff_id'=>$id,'handoff_saved'=>'1')),303);exit;
    }
    public static function submit_handle() {
        if(!self::admin_allowed() && !self::dedicated_staff()) self::fail('Access denied.',403);
        self::post_only();
        $id=self::number(self::field('id'),1);
        if(!$id) self::fail('Handoff unavailable.',403);
        check_admin_referer(self::SUBMIT_ACTION.'_'.$id);
        $r=self::record($id);
        if(!$r || !self::can_submit($r[1])) self::fail('Handoff unavailable.',403);
        $data=$r[1];$version=self::number(self::field('version'),1);
        if($data['status']!=='open' || $version!==$data['version'] || self::field('confirm')!=='1') self::fail('Handoff changed or exact local measurement confirmation is missing.');
        $entries=array();
        foreach($data['source']['assets'] as $i=>$expected) {
            $prefix='asset_'.$i.'_';
            $entries[$i]=array('format'=>self::field($prefix.'format'),'sha256'=>strtolower(self::field($prefix.'sha256')),
                'width'=>self::number(self::field($prefix.'width'),1,8192),'height'=>self::number(self::field($prefix.'height'),1,8192),
                'bytes'=>self::number(self::field($prefix.'bytes'),1,self::LIMIT_BYTES),'duration_ms'=>self::number(self::field($prefix.'duration_ms'),0,86400500));
        }
        $reported=self::normalize_submission($data['source'],$entries,sanitize_textarea_field(self::field('evidence')),sanitize_text_field(self::field('tool')));
        if(!$reported) self::fail('Exact approved local-file metadata did not match the expected choice. Review the file, not its public URL.');
        $data['status']='submitted';$data['version']++;
        $data['submission']=array('actor'=>(int)get_current_user_id(),'at_utc'=>current_time('mysql',true),'reported'=>$reported);
        $data['history'][]=self::event('submitted',hash('sha256',wp_json_encode($reported)));
        self::store($id,$data,$version);
        $url=self::admin_allowed()?self::admin_url(array('handoff_id'=>$id,'handoff_saved'=>'1')):self::staff_url();
        wp_safe_redirect($url,303);exit;
    }
    private static function hidden($action,$id,$version) {
        printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d"><input type="hidden" name="version" value="%d">',
            esc_attr($action),$id,$version);
    }
    private static function expected_table($source) {
        printf('<p>Platform: %s · %s. Planned UTC date: %s. Approved option %d, creative revision %d.</p>',
            esc_html($source['platform']),esc_html($source['surface']),esc_html($source['planned_date']),$source['variant'],$source['creative_revision']);
        printf('<p>Exact approval fingerprint: <code>%s</code></p>',esc_html($source['fingerprint']));
        echo '<table class="ss-handoff-table"><thead><tr><th scope="col">Asset</th><th scope="col">Expected format</th><th scope="col">Dimensions</th><th scope="col">Bytes / duration</th><th scope="col">Exact approved SHA-256</th></tr></thead><tbody>';
        foreach($source['assets'] as $i=>$a) {
            $measurement=$a['kind']==='raster'?(string)$a['bytes'].' bytes':$a['duration_seconds'].' s declared; report measured milliseconds and actual bytes';
            printf('<tr><th scope="row">%d</th><td>%s</td><td>%d × %d</td><td>%s</td><td><code>%s</code></td></tr>',
                $i,esc_html($a['format']),$a['width'],$a['height'],esc_html($measurement),esc_html($a['sha256']));
        }
        echo '</tbody></table>';
    }
    private static function input($label,$name,$type='text',$attrs='') {
        // Only caller-owned static attribute strings are allowed; never put record/user values into attributes.
        printf('<p><label>%s <input type="%s" name="%s" %s required></label></p>',esc_html($label),esc_attr($type),esc_attr($name),$attrs);
    }
    private static function submit_form($id,$data) {
        printf('<form method="post" action="%s">',esc_url(admin_url('admin-post.php')));
        wp_nonce_field(self::SUBMIT_ACTION.'_'.$id);
        self::hidden(self::SUBMIT_ACTION,$id,$data['version']);
        echo '<h3>Report measured local-file properties</h3><p>The physical file never uploads here. Measure the actual authorized file locally; do not paste file links, access tokens or patient/customer private details. Report actual values even if they differ (a mismatch requires revision).</p>';
        foreach($data['source']['assets'] as $i=>$a) {
            $prefix='asset_'.$i.'_';
            printf('<fieldset><legend>Asset %d in approved order</legend><p><label>Measured file format <select name="%s" required><option value="">Choose measured format</option>', $i,esc_attr($prefix.'format'));
            $options=$a['kind']==='motion'?array('mp4','webm','mov'):array('png','jpeg','webp');
            foreach($options as $f) printf('<option value="%s">%s</option>',esc_attr($f),esc_html(strtoupper($f)));
            echo '</select></label></p>';
            self::input('SHA-256 of actual local file',$prefix.'sha256','text','maxlength="64" minlength="64" autocomplete="off"');
            self::input('Width (pixels)',$prefix.'width','number','min="1" max="8192"');
            self::input('Height (pixels)',$prefix.'height','number','min="1" max="8192"');
            self::input('Exact file bytes',$prefix.'bytes','number','min="1" max="2147483647"');
            self::input('Measured duration in milliseconds (0 for still image)',$prefix.'duration_ms','number','min="0" max="86400500"');
            echo '</fieldset>';
        }
        self::input('Local measurement tool (e.g. media inspector and SHA-256 utility)','tool','text','maxlength="100"');
        self::input('Internal verification report reference (no link or credentials)','evidence','text','maxlength="400"');
        echo '<p><label><input name="confirm" value="1" type="checkbox" required> I measured the actual file(s), including the exact bytes and SHA-256, and record a local verification reference. This does not mean the file was received or approved on the server.</label></p>';
        echo '<button type="submit">Submit matching local evidence for review</button></form>';
    }
    private static function readback($data) {
        if(!is_array($data['submission'] ?? null)) return;
        $s=$data['submission'];$r=$s['reported'];
        printf('<h3>Reported local-file evidence</h3><p>Reporter #%d, %s UTC. Tool: %s. Reference: %s.</p>',$s['actor'],esc_html($s['at_utc']),esc_html($r['tool']),esc_html($r['evidence']));
        echo '<ul>';
        foreach($r['assets'] as $a) printf('<li>Asset %d: %s, %d × %d, %d bytes, %d ms, SHA-256 <code>%s</code></li>',
            $a['position'],esc_html($a['format']),$a['width'],$a['height'],$a['bytes'],$a['duration_ms'],esc_html($a['sha256']));
        echo '</ul>';
        if(is_array($data['acceptance'] ?? null)){
            $a=$data['acceptance'];
            printf('<p>Manual acceptance recorded by administrator #%d at %s UTC (%s). Reference: %s. Evidence digest: <code>%s</code>.</p>',
                $a['actor'],esc_html($a['at_utc']),esc_html(($a['review_mode'] ?? '')==='separate_reviewer'?'separate reviewer':'same reporter/reviewer, self-attested'),
                esc_html($a['reference']),esc_html($a['submission_sha256']));
        }
    }
    private static function detail($id,$data,$admin) {
        printf('<article class="ss-handoff-card"><h2>Handoff #%d</h2><p><strong>%s</strong></p>',$id,esc_html(self::states()[$data['status']]));
        if($admin) {
            printf('<p>Customer record #%d · source content #%d · delivery assignee #%d (0 = administrator only).</p>',
                $data['source']['customer_id'],$data['source']['content_id'],$data['assignee']);
            $current=self::source_current($data['source']);
            if(!$current) echo '<p><strong>Source is no longer current.</strong> Existing historical acceptance remains recorded, but no new acceptance is authorized. Return source artwork through its approved revision workflow.</p>';
        } else {
            $current=false; // Staff cannot read customer records or claim current customer approval.
            echo '<p>Assigned private production metadata only. The administrator will recheck current approval and exact file evidence; staff cannot authorize publication.</p>';
        }
        self::expected_table($data['source']);
        if(!empty($data['note'])) printf('<p>Internal job note: %s</p>',esc_html($data['note']));
        self::readback($data);
        if($data['status']==='open' && (!$admin || $current)) self::submit_form($id,$data);
        if($admin && in_array($data['status'],array('open','submitted'),true)) {
            $verbs=$data['status']==='submitted' && $current?array('accept'=>'Accept manually reviewed evidence','reopen'=>'Reopen for corrected measurement','cancel'=>'Cancel handoff'):array('cancel'=>'Cancel handoff');
            foreach($verbs as $verb=>$label) {
                printf('<form method="post" action="%s">',esc_url(admin_url('admin-post.php')));
                wp_nonce_field(self::ADMIN_ACTION);self::hidden(self::ADMIN_ACTION,$id,$data['version']);
                printf('<input type="hidden" name="verb" value="%s">',esc_attr($verb));
                self::input('Internal evidence / reason (no private URL)',$verb==='accept'?'note':'note','text','maxlength="400"');
                if($verb==='accept') echo '<p><label><input type="checkbox" name="confirm" value="1" required> I reviewed the exact physical local file(s) and supporting measurement evidence, checked all values and current source approval, and record an internal handoff acceptance. No server file inspection or publication is asserted.</label></p>';
                printf('<button type="submit">%s</button></form>',esc_html($label));
            }
        }
        if($admin) {
            echo '<details><summary>Workflow history (UTC)</summary><ul>';
            foreach(array_reverse($data['history']) as $event) printf('<li>%s · #%d · %s · %s</li>',
                esc_html($event['at_utc'] ?? ''),(int)($event['actor'] ?? 0),esc_html($event['verb'] ?? ''),esc_html($event['note'] ?? ''));
            echo '</ul></details>';
        }
        echo '</article>';
    }
    public static function screen() {
        if(!self::admin_allowed()) self::fail('Access denied.',403);
        echo '<div class="wrap"><h1>Creative Handoffs</h1><p>Manual local-file verification evidence and acceptance for an exact approved customer artwork revision. This is not a rendering service, attachment repository, upload, scheduling gate, or evidence of social publication.</p>';
        $id=isset($_GET['handoff_id']) && is_string($_GET['handoff_id'])?self::number(wp_unslash($_GET['handoff_id']),1):null;
        if($id) {
            $r=self::record($id);
            if($r) self::detail($id,$r[1],true);
            else echo '<p>Handoff unavailable.</p>';
        }
        echo '<h2>Existing handoffs</h2><ul>';
        $page=self::page_number('handoff_page');
        $q=new WP_Query(array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>25,'paged'=>$page,'orderby'=>'modified','order'=>'DESC'));
        foreach($q->posts as $post) {
            $r=self::record($post->ID);if(!$r)continue;
            printf('<li><a href="%s">Handoff #%d · source #%d · %s</a></li>',esc_url(self::admin_url(array('handoff_id'=>$post->ID,'handoff_page'=>$page))),
                $post->ID,$r[1]['source']['content_id'],esc_html(self::states()[$r[1]['status']]));
        }
        echo '</ul><p>';
        if($page>1) printf('<a href="%s">Previous</a> ',esc_url(self::admin_url(array('handoff_page'=>$page-1))));
        if($page<$q->max_num_pages) printf('<a href="%s">Next</a>',esc_url(self::admin_url(array('handoff_page'=>$page+1))));
        echo '</p><h2>Create from approved customer content</h2><p>Only current exact approved or internally scheduled customer choices are eligible. A handoff is unique per content revision fingerprint.</p>';
        $staff=array('0'=>'Administrator only');
        foreach(get_users(array('role'=>'sparksprint_delivery_staff','number'=>100,'orderby'=>'display_name')) as $u)
            if(self::staff_account($u)) $staff[(string)$u->ID]=$u->display_name.' (#'.$u->ID.')';
        $sources=get_posts(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','numberposts'=>30,
            'meta_key'=>SparkSprint_Content::STATE_META,'meta_value'=>array('approved','scheduled'),'meta_compare'=>'IN','orderby'=>'modified','order'=>'DESC'));
        foreach($sources as $post) {
            $s=self::approved_source((int)$post->ID);if(!$s)continue;
            printf('<section><h3>%s · content #%d</h3>',esc_html($post->post_title),$post->ID);
            self::expected_table($s);
            printf('<form method="post" action="%s">',esc_url(admin_url('admin-post.php')));
            wp_nonce_field(self::ADMIN_ACTION);self::hidden(self::ADMIN_ACTION,0,0);
            printf('<input type="hidden" name="verb" value="create"><input type="hidden" name="content_id" value="%d"><input type="hidden" name="source_fingerprint" value="%s">',
                $post->ID,esc_attr($s['fingerprint']));
            echo '<p><label>Assign dedicated delivery staff <select name="assignee">';
            foreach($staff as $key=>$label) printf('<option value="%s">%s</option>',esc_attr($key),esc_html($label));
            echo '</select></label></p><p><label>Optional internal note (no private URLs, credentials or client sensitive details) <input type="text" name="note" maxlength="400"></label></p>';
            echo '<p><label><input type="checkbox" name="confirm" value="1" required> Create a metadata-only handoff for this exact approved choice.</label></p><button type="submit">Create internal handoff</button></form></section>';
        }
        echo '</div>';
    }
    private static function page_number($key) {
        $p=isset($_GET[$key])&&is_string($_GET[$key])?self::number(wp_unslash($_GET[$key]),1,500):1;
        return $p??1;
    }
    public static function staff_response() {
        if(!isset($_GET[self::QUERY]) || !is_string($_GET[self::QUERY]) || $_GET[self::QUERY]!=='1') return;
        if(!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
        nocache_headers();header('Cache-Control: private, no-store, max-age=0, must-revalidate',true);
        header('X-Frame-Options: DENY');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        if(($_SERVER['REQUEST_METHOD'] ?? '')!=='GET') {status_header(405);exit;}
        if(!self::dedicated_staff()) {status_header(403);echo 'Private assigned delivery handoffs only.';exit;}
        status_header(200);header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Private creative handoffs</title><style>*{box-sizing:border-box}body{font:16px system-ui,sans-serif;background:#f4f6fb;color:#1b2340;margin:0}header{background:#1b2340;color:white;padding:18px 24px}main{max-width:1100px;margin:auto;padding:24px}.ss-handoff-card{background:white;border:1px solid #d9deeb;border-radius:12px;padding:18px;margin:16px 0;overflow-wrap:anywhere}.ss-handoff-table{width:100%;border-collapse:collapse;display:block;overflow-x:auto}.ss-handoff-table th,.ss-handoff-table td{padding:8px;border:1px solid #d9deeb;text-align:left;vertical-align:top;overflow-wrap:anywhere}form{border-top:1px solid #d9deeb;margin-top:18px;padding-top:14px}label{display:block}input:not([type=checkbox]),select{display:block;width:min(100%,680px);padding:8px;margin-top:5px}button{background:#4632da;color:white;border:0;padding:10px 16px;border-radius:6px;font-weight:700}fieldset{border:1px solid #d9deeb;margin:12px 0}a{color:#4632da}@media(max-width:600px){main{padding:12px}.ss-handoff-card{padding:12px}.ss-handoff-table{font-size:13px}}'.(is_callable(array('SparkSprint_Portal_UI','tokens_css'))?SparkSprint_Portal_UI::tokens_css():'').'body.ssui-theme{background:var(--ssui-bg,#f1f5f9);color:var(--ssui-ink,#1e293b);font-family:var(--ssui-font,system-ui,sans-serif)}body.ssui-theme header{background:var(--ssui-navy,#17233b);padding:18px 24px}body.ssui-theme header h1{font-size:24px;margin:0}body.ssui-theme .ss-handoff-card{background:var(--ssui-surface,#fff);border-color:var(--ssui-line,#dce4ee);border-radius:var(--ssui-radius-lg,14px);box-shadow:var(--ssui-shadow,0 4px 16px #1e293b12)}body.ssui-theme button{background:var(--ssui-brand,#4632da);border-radius:var(--ssui-radius-sm,8px);font-weight:700;min-height:38px}body.ssui-theme button:hover{background:var(--ssui-brand-hover,#3926bd)}body.ssui-theme input:not([type=checkbox]),body.ssui-theme select{border:1px solid var(--ssui-line,#dce4ee);border-radius:var(--ssui-radius-sm,8px);min-height:38px}body.ssui-theme a{color:var(--ssui-brand,#4632da)}body.ssui-theme :focus-visible{outline:3px solid var(--ssui-focus,#089bbe);outline-offset:2px}</style></head><body class="ssui-theme"><header><h1>Assigned creative handoffs</h1><p>Private production evidence · no upload or publication</p></header><main>';
        $page=self::page_number('handoff_page');$user=(int)get_current_user_id();
        $q=new WP_Query(array('post_type'=>self::TYPE,'post_status'=>'private','meta_key'=>self::ASSIGNEE_META,'meta_value'=>(string)$user,
            'posts_per_page'=>25,'paged'=>$page,'orderby'=>'modified','order'=>'DESC'));
        $shown=0;
        foreach($q->posts as $post) {
            $r=self::record($post->ID);
            if(!$r || $r[1]['assignee']!==$user)continue;
            ++$shown;self::detail((int)$post->ID,$r[1],false);
        }
        if(!$shown)echo '<p>No private handoffs assigned.</p>';
        if($page>1)printf('<p><a href="%s">Previous</a></p>',esc_url(add_query_arg('handoff_page',$page-1,self::staff_url())));
        if($page<$q->max_num_pages)printf('<p><a href="%s">Next</a></p>',esc_url(add_query_arg('handoff_page',$page+1,self::staff_url())));
        echo '</main></body></html>';exit;
    }
}
