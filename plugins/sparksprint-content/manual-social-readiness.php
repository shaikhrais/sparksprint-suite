<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/manual-social-readiness-data.php';
/** Manual read-only preflight evidence. Never creates/updates a schedule, account, asset or provider publication. */
final class SparkSprint_Manual_Social_Readiness {
    const TYPE='ss_social_preflight';
    const MENU='sparksprint-social-readiness';
    const ACTION='ss_manual_social_preflight';
    const DIGEST='_ss_social_preflight_digest';
    const CAP='manage_options';
    public static function boot(){
        add_action('init',array(__CLASS__,'register'));
        add_action('admin_menu',array(__CLASS__,'menu'),26);
        add_action('admin_post_'.self::ACTION,array(__CLASS__,'handle'));
    }
    public static function register(){
        register_post_type(self::TYPE,array('label'=>'Private manual social preflight records','public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'show_in_menu'=>false,'show_in_nav_menus'=>false,'show_in_admin_bar'=>false,'exclude_from_search'=>true,'can_export'=>false,'has_archive'=>false,'rewrite'=>false,'query_var'=>false,'map_meta_cap'=>false,'supports'=>array('title','editor'),'capabilities'=>array_fill_keys(array('edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts','read'),self::CAP)));
    }
    public static function menu(){add_submenu_page(SparkSprint_Content::SLUG,'Manual publishing readiness','Manual publishing readiness',self::CAP,self::MENU,array(__CLASS__,'screen'));}
    public static function admin(){return is_user_logged_in()&&current_user_can('read')&&current_user_can(self::CAP);}
    private static function guard(){if(!self::admin())wp_die('Access denied.','',array('response'=>403));}
    private static function fail($message,$code=400){wp_die(esc_html($message),'',array('response'=>$code,'back_link'=>true));}
    private static function id($v){return is_string($v)&&preg_match('/\A[1-9][0-9]*\z/D',$v)&&filter_var($v,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)))!==false?(int)$v:0;}
    private static function field($key){$v=$_POST[$key]??'';return is_string($v)?trim(wp_unslash($v)):'';}
    private static function url($args=array()){return add_query_arg(array_merge(array('page'=>self::MENU),$args),admin_url('admin.php'));}
    private static function digest($v){return hash('sha256',wp_json_encode($v));}
    /** Current exact approved source + content version/status + canonical client evidence, minimal safe metadata only. */
    public static function snapshot($id,$utc){
        if(!self::admin()||!is_int($id)||$id<1||!class_exists('SparkSprint_Creative_Handoff')||!is_callable(array('SparkSprint_Integrations','client_readiness')))return null;
        $source=SparkSprint_Creative_Handoff::approved_source($id);
        if(!$source)return null;
        $p=get_post($id);$d=$p?json_decode($p->post_content,true):null;
        if(!is_array($d)||!is_int($d['version']??null)||$d['version']<1||!in_array($d['status']??'',array('approved','scheduled'),true))return null;
        // TikTok Business Center currently supports only read_only/business_manager in the canonical register.
        // These are not content permission. Do not substitute another provider, agency or broad permission.
        $account=SparkSprint_Integrations::client_readiness($source['customer_id'],$source['platform'],'content');
        if(!is_array($account)||($account['business_id']??null)!==$source['customer_id']||($account['provider']??null)!==$source['platform']
            ||($account['scope']??null)!=='content'||($account['status']??null)!=='manual_verified'||($account['owner_confirmed']??false)!==true
            ||!is_string($account['asset_id']??null)||$account['asset_id']===''||!is_int($account['owner_id']??null)
            ||($d['customer_decision']['actor']??null)!==$account['owner_id']||!is_int($account['revision']??null)||$account['revision']<1
            ||!SparkSprint_Manual_Social_Readiness_Data::sha($account['evidence_fingerprint']??null))return null;
        if(!SparkSprint_Manual_Social_Readiness_Data::time_valid($source['planned_date'],$utc,$account['checked_utc']??null,$account['expires_on']??null,time()))return null;
        $schedule=null;
        if($d['status']==='scheduled'){
            $s=$d['schedule']??null;$at=SparkSprint_Manual_Social_Readiness_Data::timestamp($utc);
            if(!is_array($s)||($s['at_utc']??null)!==gmdate('Y-m-d H:i:s',$at)||($s['asset_id']??null)!==$account['asset_id']
                ||($s['connection_checked_utc']??null)!==$account['checked_utc']||($s['connection_revision']??null)!==$account['revision']||($s['connection_evidence_fingerprint']??null)!==$account['evidence_fingerprint']||($s['connection_expires_on']??null)!==$account['expires_on']||($s['fingerprint']??null)!==$source['fingerprint'])return null;
            $schedule=array('at_utc'=>$s['at_utc'],'asset_id'=>$s['asset_id'],'connection_checked_utc'=>$s['connection_checked_utc'],'connection_revision'=>$s['connection_revision'],'connection_evidence_fingerprint'=>$s['connection_evidence_fingerprint'],'connection_expires_on'=>$s['connection_expires_on'],'fingerprint'=>$s['fingerprint']);
        }
        return array('source'=>$source,'content_version'=>$d['version'],'content_status'=>$d['status'],'planned_utc'=>$utc,'existing_schedule'=>$schedule,
            'account'=>array('business_id'=>$account['business_id'],'owner_id'=>$account['owner_id'],'provider'=>$account['provider'],'asset_id'=>$account['asset_id'],'scope'=>'content','revision'=>$account['revision'],'checked_utc'=>$account['checked_utc'],'expires_on'=>$account['expires_on'],'fingerprint'=>$account['evidence_fingerprint']));
    }
    private static function read($id){
        $p=get_post($id);
        if(!$p||$p->post_type!==self::TYPE||$p->post_status!=='private'||$p->post_password!=='')return null;
        $d=json_decode($p->post_content,true);
        if(!is_array($d)||($d['kind']??null)!=='manual-readiness-only'||!is_array($d['snapshot']??null)||!is_int($d['snapshot']['source']['customer_id']??null)||(int)$p->post_parent!==$d['snapshot']['source']['customer_id']
            ||!is_int($d['reviewer']??null)||$d['reviewer']<1||!is_string($d['recorded_at_utc']??null)
            ||!is_array($d['review']??null)||!SparkSprint_Manual_Social_Readiness_Data::sha($d['snapshot_digest']??null)
            ||count(get_post_meta($id,self::DIGEST,false))!==1||get_post_meta($id,self::DIGEST,true)!==$d['snapshot_digest']
            ||!hash_equals(self::digest($d['snapshot']),$d['snapshot_digest']))return null;
        return $d;
    }
    public static function current($id){
        if(!self::admin()||!is_int($id)||$id<1)return false;
        $d=self::read($id);
        if(!$d)return false;
        $s=$d['snapshot'];$now=self::snapshot($s['source']['content_id']??0,$s['planned_utc']??'');
        return $now!==null&&$now===$s;
    }
    public static function handle(){
        self::guard();if(($_SERVER['REQUEST_METHOD']??'')!=='POST')self::fail('POST required.',405);
        check_admin_referer(self::ACTION);
        $lock='';$id=0;$error='';
        try{
            $content=self::id(self::field('content_id'));$utc=self::field('planned_utc');$posted=self::field('snapshot_digest');
            $s=self::snapshot($content,$utc);
            if(!$s||!SparkSprint_Manual_Social_Readiness_Data::sha($posted)||!hash_equals(self::digest($s),$posted))throw new InvalidArgumentException('Exact source, permission evidence or planned time changed or is unavailable. Reopen the preflight.');
            $format=SparkSprint_Manual_Social_Readiness_Data::reference(sanitize_textarea_field(self::field('format_ref')));
            $permission=SparkSprint_Manual_Social_Readiness_Data::reference(sanitize_textarea_field(self::field('permission_ref')));
            $plan=SparkSprint_Manual_Social_Readiness_Data::reference(sanitize_textarea_field(self::field('plan_ref')));
            if(!$format||!$permission||!$plan||self::field('format_confirm')!=='1'||self::field('permission_confirm')!=='1'||self::field('plan_confirm')!=='1')throw new InvalidArgumentException('Record all three actual evidence references and explicit manual review confirmations.');
            $candidate='ss_social_preflight_lock_'.$posted;
            if(!add_option($candidate,time(),'','no'))throw new InvalidArgumentException('This exact preflight is currently being reviewed.');
            $lock=$candidate;
            if(self::snapshot($content,$utc)!==$s)throw new InvalidArgumentException('Source changed during review.');
            $existing=get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$s['source']['customer_id'],'meta_key'=>self::DIGEST,'meta_value'=>$posted,'fields'=>'ids','numberposts'=>1,'suppress_filters'=>true));
            if($existing)throw new InvalidArgumentException('This exact preflight already has a saved readiness receipt.');
            $d=array('kind'=>'manual-readiness-only','snapshot'=>$s,'snapshot_digest'=>$posted,'review'=>array('format_ref'=>$format,'permission_ref'=>$permission,'plan_ref'=>$plan),'reviewer'=>(int)get_current_user_id(),'recorded_at_utc'=>gmdate('c'));
            $id=wp_insert_post(wp_slash(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$s['source']['customer_id'],'post_author'=>get_current_user_id(),'post_title'=>'Private manual social preflight','post_content'=>wp_json_encode($d),'meta_input'=>array(self::DIGEST=>$posted))),true);
            if(is_wp_error($id)||!$id)throw new RuntimeException('Preflight readiness could not be saved.');
            if(self::read((int)$id)!==$d){wp_delete_post($id,true);throw new RuntimeException('Preflight readback failed.');}
        }catch(InvalidArgumentException|RuntimeException $e){$error=$e->getMessage();}
        finally{if($lock!=='')delete_option($lock);}
        if($error!=='')self::fail($error);
        wp_safe_redirect(self::url(array('receipt'=>(int)$id)),303);exit;
    }
    private static function render_snapshot($s){
        $src=$s['source'];$a=$s['account'];
        printf('<p>Customer #%d · content #%d / version %d · creative revision %d / variant %d · %s</p>',$src['customer_id'],$src['content_id'],$s['content_version'],$src['creative_revision'],$src['variant'],esc_html($s['content_status']));
        printf('<p>Provider %s · placement %s · exact account <code>%s</code> · scope %s · evidence revision %d · checked %s · expires %s UTC</p>',esc_html($src['platform']),esc_html($src['surface']),esc_html($a['asset_id']),esc_html($a['scope']),$a['revision'],esc_html($a['checked_utc']),esc_html($a['expires_on']));
        echo '<p>Planned UTC review time: '.esc_html($s['planned_utc']).'. '.($s['existing_schedule']?'Matches the existing internal schedule.':'Proposed review time only; no schedule exists or is created here.').'</p>';
        echo '<p>Exact selected fingerprint: <code>'.esc_html($src['fingerprint']).'</code></p><ul>';
        foreach($src['assets'] as $item)echo '<li>'.esc_html($item['format']).' · '.esc_html((string)$item['width']).'×'.esc_html((string)$item['height']).' · <code>'.esc_html($item['sha256']).'</code></li>';
        echo '</ul>';
    }
    private static function checkbox($name,$label,$ref){
        echo '<p><label><input type="checkbox" name="'.esc_attr($name.'_confirm').'" value="1" required> '.esc_html($label).'</label></p><p><label for="'.esc_attr($name.'_ref').'">Actual internal evidence reference (no URL/credentials)</label><br><textarea id="'.esc_attr($name.'_ref').'" name="'.esc_attr($name.'_ref').'" maxlength="600" rows="3" class="large-text" required>'.esc_textarea($ref).'</textarea></p>';
    }
    public static function screen(){
        self::guard();$content=self::id($_GET['content_id']??'');$utc=is_string($_GET['planned_utc']??null)?wp_unslash($_GET['planned_utc']):'';$receipt=self::id($_GET['receipt']??'');
        echo '<div class="wrap"><h1>Manual publishing readiness</h1><p>Read-only provider-independent preflight. This is not a connection, platform permission check, schedule, published post or publication authorization. TikTok Business Center evidence does not establish exact native content scope; this workflow stays blocked until an appropriate canonical content permission is available.</p>';
        if($receipt){$d=self::read($receipt);if(!$d)self::fail('Receipt unavailable.',404);echo '<h2>Stored internal review #'.esc_html((string)$receipt).'</h2><p>'.(self::current($receipt)?'Current exact readiness evidence, not publication.':'Historical / stale or time elapsed; recheck source before any action.').'</p>';self::render_snapshot($d['snapshot']);foreach($d['review'] as $k=>$v)echo '<p>'.esc_html($k).': '.esc_html($v).'</p>';echo '<p>Reviewer #'.esc_html((string)$d['reviewer']).' · '.esc_html($d['recorded_at_utc']).'</p>';}
        echo '<h2>Open approved content for preflight</h2><form method="get" action="'.esc_url(admin_url('admin.php')).'"><input type="hidden" name="page" value="'.esc_attr(self::MENU).'"><p><label>Existing Content Approval ID <input name="content_id" type="number" min="1" value="'.esc_attr($content?(string)$content:'').'" required></label></p><p><label>Future UTC planned time (matches existing schedule if scheduled) <input name="planned_utc" type="datetime-local" value="'.esc_attr($utc).'" required></label></p>';submit_button('Check existing records','secondary');echo '</form>';
        if($content){
            $s=self::snapshot($content,$utc);
            if(!$s)echo '<p class="notice notice-warning">Not ready: exact approved creative/current client-owned content permission, active customer mapping, unexpired evidence through the proposed time, or matching schedule could not be established. Review Content Approval and Integrations.</p>';
            else{
                self::render_snapshot($s);
                $guides=SparkSprint_Content::platform_guides();if(isset($guides[$s['source']['platform']]))echo '<p><a href="'.esc_url($guides[$s['source']['platform']]).'" target="_blank" rel="noopener noreferrer">Official platform format guide (review manually)</a></p>';
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr(self::ACTION).'"><input type="hidden" name="content_id" value="'.esc_attr((string)$content).'"><input type="hidden" name="planned_utc" value="'.esc_attr($utc).'"><input type="hidden" name="snapshot_digest" value="'.esc_attr(self::digest($s)).'">';
                wp_nonce_field(self::ACTION);
                self::checkbox('format','I reviewed current official requirements against exact approved creative, ordered files, dimensions, encoding/duration, crop, caption and intended organic placement.','');
                self::checkbox('permission','I checked the exact client-owned provider account and current native organic permission, ownership and relevant disclosure/rights evidence.','');
                self::checkbox('plan','I verified this future UTC plan and manual workflow; it does not authorize publication, scheduling, boosting, ads or spend.','');
                submit_button('Record immutable internal preflight evidence');echo '</form>';
            }
        }
        echo '<h2>Recent private readiness receipts</h2><table class="widefat striped"><thead><tr><th>Customer / content</th><th>Provider</th><th>Planned UTC</th><th>Review status</th><th>Open</th></tr></thead><tbody>';
        foreach(get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>100,'fields'=>'ids','orderby'=>'ID','order'=>'DESC'))as $id){$d=self::read((int)$id);if(!$d)continue;$s=$d['snapshot'];printf('<tr><td>#%d / #%d</td><td>%s</td><td>%s</td><td>Stored manual review (recheck on open)</td><td><a href="%s">View</a></td></tr>',$s['source']['customer_id'],$s['source']['content_id'],esc_html($s['source']['platform']),esc_html($s['planned_utc']),esc_url(self::url(array('receipt'=>$id))));}
        echo '</tbody></table></div>';
    }
}
