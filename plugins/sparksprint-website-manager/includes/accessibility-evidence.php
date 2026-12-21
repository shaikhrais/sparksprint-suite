<?php
defined('ABSPATH') || exit;
/** Manual private accessibility maintenance evidence. Not legal WCAG conformity or complete coverage. */
final class SparkSprint_Accessibility_Evidence {
    const TYPE='ss_a11y_evidence';
    const PAGE='sparksprint-accessibility-evidence';
    const ACTION='ss_a11y_evidence_admin';
    const OWNER='_ss_a11y_evidence_owner';
    const STATE='_ss_a11y_evidence_state';
    const LIMIT=100;

    public static function boot(){
        add_action('init',array(__CLASS__,'register'));
        add_action('admin_menu',array(__CLASS__,'menu'),20);
        add_action('admin_post_'.self::ACTION,array(__CLASS__,'handle'));
        add_shortcode('sparksprint_customer_accessibility_evidence',array(__CLASS__,'customer_shortcode'));
    }
    public static function register(){
        register_post_type(self::TYPE,array('label'=>'Private accessibility maintenance evidence','public'=>false,'publicly_queryable'=>false,
            'show_ui'=>false,'show_in_rest'=>false,'show_in_admin_bar'=>false,'show_in_nav_menus'=>false,'can_export'=>false,
            'rewrite'=>false,'query_var'=>false,'exclude_from_search'=>true,'map_meta_cap'=>false,'supports'=>array('title','editor'),
            'capabilities'=>array_fill_keys(array('edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts',
                'read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts',
                'edit_private_posts','edit_published_posts','create_posts'),'manage_options')));
    }
    public static function menu(){
        add_management_page('Accessibility maintenance evidence','SS Accessibility Evidence','manage_options',self::PAGE,array(__CLASS__,'screen'));
    }
    public static function admin(){return is_user_logged_in()&&current_user_can('read')&&current_user_can('manage_options');}
    private static function owner($business){
        if(!is_int($business)||$business<1||!class_exists('SparkSprint_Customers'))return 0;
        $p=get_post($business);
        if(!$p||$p->post_type!==SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,array('private','publish'),true)||$p->post_password!==''
            ||!SparkSprint_Customers::valid_status(get_post_meta($business,SparkSprint_Customers::STATUS_META,true)))return 0;
        $uid=SparkSprint_Customers::exact_assigned_user($business);
        if(!$uid||!SparkSprint_Customers::eligible_user($uid))return 0;
        $u=get_user_by('id',$uid);
        if(!$u||(array)$u->roles!==array('sparksprint_customer')||!user_can($u,'read')||user_can($u,'manage_options'))return 0;
        $ids=SparkSprint_Customers::assigned_ids($uid,array('publish','private'),2);
        return count($ids)===1&&(int)$ids[0]===$business?(int)$uid:0;
    }
    public static function customer_context(){
        if(!is_user_logged_in()||!current_user_can('read')||current_user_can('manage_options')
            ||(array)wp_get_current_user()->roles!==array('sparksprint_customer')||!class_exists('SparkSprint_Customers'))return null;
        $id=(int)SparkSprint_Customers::current_business_id();$uid=(int)get_current_user_id();
        return $id>0&&self::owner($id)===$uid?array('business'=>$id,'owner'=>$uid):null;
    }
    public static function schema(){
        return array(
            'keyboard'=>array('Keyboard operation','text','Sample navigation, interactive controls, dialog entry/exit and absence of keyboard traps.'),
            'focus'=>array('Visible focus and order','text','Sample visible focus and logical movement through page controls.'),
            'contrast'=>array('Text and non-text contrast','text','Record measured sample ratios when possible and relevant foreground/background context.'),
            'alt'=>array('Text alternatives','text','Sample meaningful image alternatives and decorative image treatment.'),
            'labels'=>array('Input and control labels','text','Sample accessible names, instructions and errors.'),
            'headings'=>array('Headings and landmarks','text','Sample document hierarchy, landmarks and main-content access.'),
            'reflow'=>array('Zoom and reflow','text','Record tested viewport/zoom and any clipped content or unintended horizontal scroll.'),
            'captions'=>array('Captions and transcripts','text','Sample relevant media alternatives; if no media sampled, record not checked and why.'),
            'screen_reader'=>array('Screen-reader sample','text','Name sampled assistive technology/browser and observed behavior; no broad coverage inference.'),
        );
    }
    public static function states(){
        return array('not_checked'=>'Not checked','pass'=>'Sample passed','fail'=>'Sample failed');
    }
    public static function valid_date($value){
        if(!is_string($value)||!preg_match('/\A(?:19|20|21)[0-9]{2}-[0-9]{2}-[0-9]{2}\z/D',$value))return false;
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('UTC'));
        return $d&&$d->format('Y-m-d')===$value;
    }
    private static function text($v,$max){
        if(!is_string($v))return null;
        $v=sanitize_textarea_field($v);
        if(strlen($v)>$max||!preg_match('//u',$v)||preg_match('~(?:https?://|ftp://|www\.|data:|bearer\s+|\b(?:password|secret|token|api[_ -]?key)\s*[:=]|(?:^|\s)(?:/home/|/var/|[A-Za-z]:\\\\))~i',$v))return null;
        return $v;
    }
    /**
     * Evidence references identify sampled manual observations but do not fetch or validate them externally.
     * Dates are observation dates, not undisclosed compliance standards.
     */
    public static function normalize_items($raw,$today){
        if(!is_array($raw)||!self::valid_date($today)||array_diff_key($raw,self::schema()))return null;
        $out=array();
        foreach(self::schema() as $key=>$definition){
            $v=$raw[$key]??array();
            if(!is_array($v)||array_diff_key($v,array_fill_keys(array('state','detail','remediation','reference','observed_on'),true)))return null;
            $state=$v['state']??'not_checked';$detail=self::text($v['detail']??'',800);
            $remediation=self::text($v['remediation']??'',800);$reference=self::text($v['reference']??'',240);
            $observed=$v['observed_on']??'';
            if(!is_string($state)||!isset(self::states()[$state])||$detail===null||$remediation===null||$reference===null||!is_string($observed))return null;
            if($state==='not_checked'){
                if($reference!==''||$observed!=='')return null;
            }else{
                if(trim($detail)===''||trim($reference)===''||!self::valid_date($observed)||$observed>$today)return null;
                if($state==='fail'&&trim($remediation)==='')return null;
            }
            $out[$key]=array('state'=>$state,'detail'=>$detail,'remediation'=>$remediation,'reference'=>$reference,'observed_on'=>$observed);
        }
        return $out;
    }
    public static function valid_due($today,$due){
        if(!self::valid_date($today)||!self::valid_date($due)||$due<$today)return false;
        return $due<=(new DateTimeImmutable($today,new DateTimeZone('UTC')))->modify('+365 days')->format('Y-m-d');
    }
    public static function review_label($due,$today){
        if(!self::valid_date($due)||!self::valid_date($today))return 'Review date unavailable';
        return $today>$due?'Review overdue — evidence should be rechecked':'Reviewed snapshot within its specified review window';
    }
    private static function stamp($v){$s=wp_json_encode($v);return is_string($s)?hash('sha256',$s):'';}
    private static function sha($v){return is_string($v)&&preg_match('/\A[a-f0-9]{64}\z/D',$v)===1;}
    private static function payload_valid($p){
        if(!is_array($p)||!is_int($p['business']??null)||$p['business']<1||!is_int($p['owner']??null)||$p['owner']<1
            ||!is_int($p['revision']??null)||$p['revision']<1||!is_string($p['scope']??null)||trim($p['scope'])===''||self::text($p['scope'],160)!==$p['scope']
            ||!is_string($p['captured_utc']??null)||!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D',$p['captured_utc']))return false;
        return self::normalize_items($p['items']??null,substr($p['captured_utc'],0,10))===($p['items']??null)&&is_array($p['items']??null);
    }
    private static function exact_meta($id,$key,$value){
        $a=get_post_meta($id,$key,false);return count($a)===1&&is_string($a[0])&&$a[0]===(string)$value;
    }
    private static function record($id){
        if(!is_int($id)||$id<1)return null;
        $p=get_post($id);
        if(!$p||$p->post_type!==self::TYPE||$p->post_status!=='private'||$p->post_password!=='')return null;
        $d=json_decode($p->post_content,true);$v=$d['payload']??null;
        if(!is_array($d)||!self::payload_valid($v)||!self::sha($d['digest']??null)||!hash_equals(self::stamp($v),$d['digest'])
            ||!in_array($d['state']??'',array('draft','shared','withdrawn'),true)||!is_int($d['version']??null)
            ||$d['version']!==array('draft'=>1,'shared'=>2,'withdrawn'=>3)[$d['state']]||(int)$p->post_parent!==$v['business']
            ||!self::exact_meta($id,self::OWNER,$v['owner'])||!self::exact_meta($id,self::STATE,$d['state']))return null;
        if(in_array($d['state'],array('shared','withdrawn'),true)){
            $r=$d['review']??null;
            if(!is_array($r)||!is_int($r['actor']??null)||$r['actor']<1||($r['owner']??null)!==$v['owner']||($r['payload_digest']??null)!==$d['digest']
                ||!is_string($r['at_utc']??null)||!self::valid_due(substr($r['at_utc'],0,10),$r['due_on']??null)
                ||!self::sha($d['review_digest']??null)||!hash_equals(self::stamp($r),$d['review_digest']))return null;
        }
        if($d['state']==='withdrawn'){
            $w=$d['withdrawal']??null;
            if(!is_array($w)||!is_int($w['actor']??null)||$w['actor']<1||!is_string($w['at_utc']??null))return null;
        }
        return $d;
    }
    private static function latest_reviewed($business){
        // Query by business first, NOT owner, so a withdrawn/new owner's version cannot fall back to stale older shares.
        $ids=get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$business,'fields'=>'ids',
            'meta_key'=>self::STATE,'meta_value'=>array('shared','withdrawn'),'meta_compare'=>'IN','numberposts'=>1,
            'orderby'=>'ID','order'=>'DESC','suppress_filters'=>true));
        if(!$ids)return null;
        $r=self::record((int)$ids[0]);
        return $r&&in_array($r['state'],array('shared','withdrawn'),true)?array('id'=>(int)$ids[0],'record'=>$r):false;
    }
    /** Customer scope returns only the latest exact reviewed customer-safe projection; never internal source references. */
    public static function customer_summary(){
        $c=self::customer_context();
        if(!$c)return null;
        $r=self::latest_reviewed($c['business']);
        if(!is_array($r)||$r['record']['state']!=='shared'||$r['record']['payload']['owner']!==$c['owner'])return null;
        $d=$r['record'];$p=$d['payload'];$items=array();
        foreach($p['items'] as $key=>$v){unset($v['reference']);$items[$key]=$v;}
        return array('scope'=>$p['scope'],'revision'=>$p['revision'],'captured_utc'=>$p['captured_utc'],'reviewed_utc'=>$d['review']['at_utc'],
            'due_on'=>$d['review']['due_on'],'review_state'=>self::review_label($d['review']['due_on'],gmdate('Y-m-d')),
            'digest'=>$d['digest'],'items'=>$items);
    }
    private static function field($key){return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    private static function id($v){if(!is_string($v)||!preg_match('/\A[1-9][0-9]*\z/D',$v))return 0;$n=filter_var($v,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));return $n===false?0:$n;}
    private static function url($args=array()){return add_query_arg(array_merge(array('page'=>self::PAGE),$args),admin_url('tools.php'));}
    private static function fail($m,$code=400){wp_die(esc_html($m),'',array('response'=>$code,'back_link'=>true));}
    private static function lock($key){if(!add_option($key,'locked','','no'))self::fail('Another register update is in progress. Reload and retry.');}
    private static function write($id,$d){
        $p=$d['payload'];$json=wp_json_encode($d);
        if(!is_string($json)||strlen($json)>25000)return 0;
        $post=array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$p['business'],'post_title'=>'Accessibility evidence v'.$p['revision'],
            'post_content'=>$json,'meta_input'=>array(self::OWNER=>(string)$p['owner'],self::STATE=>$d['state']));
        if($id)$post['ID']=$id;
        $n=wp_insert_post(wp_slash($post),true);
        if(is_wp_error($n)||!$n)return 0;clean_post_cache($n);
        return self::record((int)$n)===$d?(int)$n:0;
    }
    public static function handle(){
        if(!self::admin())self::fail('Access denied.',403);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')self::fail('POST required.',405);
        check_admin_referer(self::ACTION);
        $verb=self::field('verb');
        if($verb==='capture'){
            $business=self::id(self::field('business'));$owner=self::owner($business);
            $scope=self::text(self::field('scope'),160);$today=gmdate('Y-m-d');
            $raw=isset($_POST['evidence'])&&is_array($_POST['evidence'])?wp_unslash($_POST['evidence']):null;
            $items=self::normalize_items($raw,$today);
            if(!$owner||$scope===null||trim($scope)===''||!$items)self::fail('Choose an exact current customer, scope and valid evidence fields.');
            $id=0;$error='';$lock='_ss_a11y_evidence_write_'.$business;self::lock($lock);
            try{
                $ids=get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$business,'fields'=>'ids','numberposts'=>self::LIMIT+1,'suppress_filters'=>true));
                $revision=0;if(count($ids)>=self::LIMIT)$error='The bounded 100-version register history is full.';
                foreach($ids as $n){$old=self::record((int)$n);if(!$old){$error='Existing register history could not be verified.';break;}$revision=max($revision,$old['payload']['revision']);}
                if(self::owner($business)!==$owner)$error='Current customer assignment changed.';
                if($error===''){
                    $p=array('business'=>$business,'owner'=>$owner,'revision'=>$revision+1,'scope'=>$scope,'captured_utc'=>current_time('mysql',true),'items'=>$items);
                    $d=array('version'=>1,'state'=>'draft','payload'=>$p,'digest'=>self::stamp($p),'review'=>null,'review_digest'=>'','withdrawal'=>null);
                    if(!self::payload_valid($p)||!self::sha($d['digest'])||!($id=self::write(0,$d)))$error='Register draft could not be saved and verified.';
                }
            }finally{delete_option($lock);}
            if($error!=='')self::fail($error);
        }else{
            $id=self::id(self::field('id'));$initial=self::record($id);
            if(!$initial)self::fail('Register unavailable.');
            $business=$initial['payload']['business'];$lock='_ss_a11y_evidence_write_'.$business;self::lock($lock);$error='';
            try{
                clean_post_cache($id);$d=self::record($id);
                if(!$d||$d['version']!==self::id(self::field('version'))||!hash_equals($d['digest'],self::field('digest'))||self::field('confirm')!=='1')
                    $error='Exact saved revision or review confirmation changed.';
                elseif($verb==='share'&&$d['state']==='draft'){
                    $due=self::field('due_on');$latest=self::latest_reviewed($business);
                    if(self::owner($business)!==$d['payload']['owner'])$error='Customer assignment changed; capture a new register.';
                    elseif(!self::valid_due(gmdate('Y-m-d'),$due))$error='Choose a next review date from today through the next 365 days.';
                    elseif($latest===false||(is_array($latest)&&$latest['record']['payload']['revision']>=$d['payload']['revision']))$error='A newer reviewed register exists or could not be verified; do not share a stale revision.';
                    else{
                        $d['state']='shared';
                        $d['review']=array('actor'=>(int)get_current_user_id(),'owner'=>$d['payload']['owner'],'payload_digest'=>$d['digest'],
                            'at_utc'=>current_time('mysql',true),'due_on'=>$due);
                        $d['review_digest']=self::stamp($d['review']);
                    }
                }elseif($verb==='withdraw'&&$d['state']==='shared'){
                    $d['state']='withdrawn';$d['withdrawal']=array('actor'=>(int)get_current_user_id(),'at_utc'=>current_time('mysql',true));
                }else $error='Invalid register state transition.';
                if($error===''){$d['version']++;if(!self::write($id,$d))$error='Register state could not be saved and verified.';}
            }finally{delete_option($lock);}
            if($error!=='')self::fail($error);
        }
        wp_safe_redirect(self::url(array('evidence_id'=>$id)),303);exit;
    }
    private static function render_table($items,$admin){
        echo '<div class="ss-accessibility-evidence-table" style="overflow-x:auto"><table class="widefat"><thead><tr><th scope="col">Evidence item</th><th scope="col">Recorded state</th><th scope="col">Customer-safe details</th><th scope="col">Observed on</th><th scope="col">Remediation / next action</th>';
        if($admin)echo '<th scope="col">Internal evidence reference</th>';
        echo '</tr></thead><tbody>';
        foreach(self::schema() as $key=>$definition){
            $v=$items[$key];
            printf('<tr><th scope="row">%s</th><td><strong>%s</strong></td><td>%s</td><td>',esc_html($definition[0]),esc_html(self::states()[$v['state']]),esc_html($v['detail']!==''?$v['detail']:'Not recorded'));
            printf('Observed: %s',esc_html($v['observed_on']!==''?$v['observed_on']:'Not recorded'));
            echo '</td><td>'.esc_html($v['remediation']!==''?$v['remediation']:'Not recorded').'</td>';
            if($admin)printf('<td>%s</td>',esc_html($v['reference']!==''?$v['reference']:'Not recorded'));
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }
    public static function customer_shortcode(){
        if(!self::customer_context())return '';
        $s=self::customer_summary();
        ob_start();
        echo '<section class="ss-customer-accessibility-evidence" id="ss-customer-accessibility-evidence"><h2>Accessibility maintenance evidence</h2><p>Customer-scoped, manually reviewed evidence snapshot only. No legal WCAG conformity claim, full-site coverage, automated accessibility certification or guarantee.</p>';
        if(!$s)echo '<p>No current administrator-reviewed evidence register is shared for this account.</p>';
        else{
            printf('<p><strong>%s</strong> · version %d · captured %s UTC</p><p>Reviewed %s UTC · next review %s · <strong>%s</strong></p>',
                esc_html($s['scope']),$s['revision'],esc_html($s['captured_utc']),esc_html($s['reviewed_utc']),esc_html($s['due_on']),esc_html($s['review_state']));
            self::render_table($s['items'],false);
            printf('<p>Exact reviewed payload SHA-256: <code style="overflow-wrap:anywhere">%s</code></p><small>Observation dates reflect manual samples, not automatic freshness verification. Internal source references are not displayed.</small>',esc_html($s['digest']));
        }
        echo '</section>';
        return ob_get_clean();
    }
    private static function selector($name,$choices,$value=''){
        printf('<select name="%s">',esc_attr($name));
        foreach($choices as $key=>$label)printf('<option value="%s" %s>%s</option>',esc_attr($key),selected($value,$key,false),esc_html($label));
        echo '</select>';
    }
    public static function screen(){
        if(!self::admin())self::fail('Access denied.',403);
        echo '<div class="wrap"><h1>Accessibility maintenance evidence register</h1><p>Private manual accessibility samples for maintenance. Record actual result, sampled context and remediation; do not claim legal WCAG conformity, expose private data or upload documents. Review and share exact immutable versions only.</p>';
        $id=self::id(isset($_GET['evidence_id'])&&is_string($_GET['evidence_id'])?wp_unslash($_GET['evidence_id']):'');
        if($id){
            $d=self::record($id);
            if(!$d)echo '<p>Register unavailable.</p>';
            else{
                $p=$d['payload'];
                printf('<h2>Register #%d · %s · revision %d · %s</h2><p>Customer business #%d · captured %s UTC · exact SHA-256 <code>%s</code></p>',
                    $id,esc_html($p['scope']),$p['revision'],esc_html($d['state']),$p['business'],esc_html($p['captured_utc']),esc_html($d['digest']));
                if(isset($d['review']))printf('<p>Reviewed %s UTC; due %s. %s. No compliance conclusion.</p>',esc_html($d['review']['at_utc']),esc_html($d['review']['due_on']),esc_html(self::review_label($d['review']['due_on'],gmdate('Y-m-d'))));
                self::render_table($p['items'],true);
                $current=self::owner($p['business'])===$p['owner'];
                if(!$current)echo '<p>Exact customer assignment changed. Historical register is retained but cannot be shared to a different account.</p>';
                if(($current&&$d['state']==='draft')||$d['state']==='shared'){
                    $verb=$d['state']==='draft'?'share':'withdraw';
                    printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="verb" value="%s"><input type="hidden" name="id" value="%d"><input type="hidden" name="version" value="%d"><input type="hidden" name="digest" value="%s">',
                        esc_url(admin_url('admin-post.php')),esc_attr(self::ACTION),esc_attr($verb),$id,$d['version'],esc_attr($d['digest']));
                    wp_nonce_field(self::ACTION);
                    if($verb==='share'){
                        $today=gmdate('Y-m-d');$limit=(new DateTimeImmutable($today,new DateTimeZone('UTC')))->modify('+365 days')->format('Y-m-d');
                        printf('<p><label>Next review date (owner-defined, not a legal interval) <input type="date" name="due_on" min="%s" max="%s" required></label></p>',esc_attr($today),esc_attr($limit));
                    }
                    printf('<p><label><input type="checkbox" name="confirm" value="1" required> %s</label></p><button type="submit" class="button button-primary">%s</button></form>',
                        esc_html($verb==='share'?'I reviewed the exact saved details, dates, references and uncertainties, and authorize the customer-safe projection for the current assigned customer only. This is not a compliance certification.':'Withdraw current customer access to this reviewed version; keep its historical record.'),
                        esc_html($verb==='share'?'Review and share exact register':'Withdraw this register'));
                }
            }
        }
        echo '<h2>Capture a new immutable draft</h2><p>One register per customer with preserved revisions. Name the specific pages, templates, browser/device and assistive technology scope; later changes require a new capture and review. Missing evidence remains not checked.</p>';
        printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="verb" value="capture">',esc_url(admin_url('admin-post.php')),esc_attr(self::ACTION));
        wp_nonce_field(self::ACTION);
        echo '<p><label>Customer business <select name="business" required><option value="">Choose assigned customer</option>';
        if(class_exists('SparkSprint_Customers'))foreach(get_posts(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>array('private','publish'),'numberposts'=>200,'orderby'=>'title','order'=>'ASC')) as $p)
            if(self::owner((int)$p->ID))printf('<option value="%d">%s (#%d)</option>',$p->ID,esc_html($p->post_title),$p->ID);
        echo '</select></label></p><p><label>Customer-safe sample/scope label <input type="text" name="scope" maxlength="160" required placeholder="Primary website, home and contact templates"></label></p>';
        foreach(self::schema() as $key=>$definition){
            $prefix='evidence['.$key.']';
            printf('<fieldset style="border:1px solid #d0d5e4;margin:14px 0;padding:14px"><legend><strong>%s</strong></legend><p>%s</p><p><label>Evidence state ',esc_html($definition[0]),esc_html($definition[2]));
            self::selector($prefix.'[state]',self::states(),'not_checked');echo '</label></p>';
            printf('<p><label>Customer-safe sampled result and context<br><textarea name="%s[detail]" maxlength="800" rows="3" class="large-text"></textarea></label></p>',esc_attr($prefix));
            printf('<p><label>Observation date (UTC) <input type="date" name="%s[observed_on]" max="%s"></label></p>',esc_attr($prefix),esc_attr(gmdate('Y-m-d')));
            printf('<p><label>Short internal evidence reference (no links, paths or secrets) <input type="text" name="%s[reference]" maxlength="240"></label></p>',esc_attr($prefix));
            printf('<p><label>Remediation / next action (required on sample failure)<br><textarea name="%s[remediation]" maxlength="800" rows="3" class="large-text"></textarea></label></p>',esc_attr($prefix));
            echo '</fieldset>';
        }
        echo '<button type="submit" class="button button-primary">Capture private draft</button></form><h2>Private version history</h2>';
        $page=max(1,min(500,self::id(isset($_GET['evidence_page'])&&is_string($_GET['evidence_page'])?wp_unslash($_GET['evidence_page']):'1')));
        $q=new WP_Query(array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>25,'paged'=>$page,'orderby'=>'ID','order'=>'DESC','suppress_filters'=>true));
        echo '<table class="widefat"><thead><tr><th>Business</th><th>Scope</th><th>Revision</th><th>State</th><th>Open</th></tr></thead><tbody>';
        foreach($q->posts as $post){
            $d=self::record((int)$post->ID);if(!$d)continue;
            printf('<tr><td>#%d</td><td>%s</td><td>%d</td><td>%s</td><td><a href="%s">Review exact version</a></td></tr>',
                $d['payload']['business'],esc_html($d['payload']['scope']),$d['payload']['revision'],esc_html($d['state']),esc_url(self::url(array('evidence_id'=>$post->ID,'evidence_page'=>$page))));
        }
        echo '</tbody></table><p>';
        if($page>1)printf('<a href="%s">Previous</a> ',esc_url(self::url(array('evidence_page'=>$page-1))));
        if($page<$q->max_num_pages)printf('<a href="%s">Next</a>',esc_url(self::url(array('evidence_page'=>$page+1))));
        echo '</p></div>';
    }
}
