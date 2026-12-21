<?php
defined('ABSPATH') || exit;
/**
 * Exact approved raster delivery using existing private Content Approval bytes.
 * No duplicate media uploads, file paths, public URLs, shell, video or provider publication.
 */
final class SparkSprint_Creative_Delivery {
    const META='_ss_creative_delivery_v1';
    const MENU='sparksprint-creative-delivery';
    const ACTION='ss_creative_delivery_action';
    const DOWNLOAD='ss_creative_delivery_download';
    const QUERY='ss_creative_delivery';
    const MAX_BYTES=96000;
    const MAX_PIXELS=4000000;
    const MAX_EDGE=4096;

    public static function boot(){
        add_action('admin_menu',array(__CLASS__,'menu'),22);
        add_action('admin_post_'.self::ACTION,array(__CLASS__,'handle'));
        add_action('admin_post_'.self::DOWNLOAD,array(__CLASS__,'download_handle'));
        add_action('template_redirect',array(__CLASS__,'staff_response'),-18);
        add_shortcode('sparksprint_customer_asset_delivery',array(__CLASS__,'customer_shortcode'));
        add_shortcode('sparksprint_staff_asset_delivery_link',array(__CLASS__,'staff_link'));
    }
    public static function menu(){
        add_submenu_page(SparkSprint_Content::SLUG,'Private asset delivery','Private asset delivery','manage_options',self::MENU,array(__CLASS__,'screen'));
    }
    public static function admin(){return is_user_logged_in()&&current_user_can('read')&&current_user_can('manage_options');}
    public static function staff(){return class_exists('SparkSprint_Creative_Handoff')&&SparkSprint_Creative_Handoff::dedicated_staff();}
    public static function staff_url(){return add_query_arg(self::QUERY,'1',home_url('/'));}
    public static function staff_link(){return self::staff()?'<p><a href="'.esc_url(self::staff_url()).'">Private asset delivery requests</a></p>':'';}
    private static function admin_url($args=array()){return add_query_arg(array_merge(array('page'=>self::MENU),$args),admin_url('admin.php'));}
    private static function field($k){return isset($_POST[$k])&&is_string($_POST[$k])?wp_unslash($_POST[$k]):'';}
    private static function positive($v){
        if(!is_string($v)||!preg_match('/\A[1-9][0-9]*\z/D',$v))return 0;
        $n=filter_var($v,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));return $n===false?0:$n;
    }
    private static function sha($v){return is_string($v)&&preg_match('/\A[a-f0-9]{64}\z/D',$v)===1;}
    private static function hash_data($v){$json=wp_json_encode($v);return is_string($json)?hash('sha256',$json):'';}
    private static function exact_meta($id,$key,$value){
        $rows=get_post_meta($id,$key,false);return count($rows)===1&&is_string($rows[0])&&$rows[0]===(string)$value;
    }
    private static function fail($message='Private delivery unavailable.',$code=403){wp_die(esc_html($message),'',array('response'=>$code,'back_link'=>true));}
    private static function note($value){
        if(!is_string($value))return null;
        $value=sanitize_text_field($value);
        return trim($value)!==''&&strlen($value)<=240&&!preg_match('~(?:https?://|ftp://|www\.|data:|bearer\s+|\bpassword\b|\bsecret\b|\btoken\b)~i',$value)?$value:null;
    }
    /** Strict accepted handoff metadata only. Access is separately role/customer checked. */
    private static function handoff($id){
        if(!is_int($id)||$id<1||!class_exists('SparkSprint_Creative_Handoff'))return null;
        $p=get_post($id);
        if(!$p||$p->post_type!==SparkSprint_Creative_Handoff::TYPE||$p->post_status!=='private'||$p->post_password!=='')return null;
        $d=json_decode($p->post_content,true);$s=$d['source']??null;$submission=$d['submission']['reported']??null;$accept=$d['acceptance']??null;
        if(!is_array($d)||($d['status']??'')!=='accepted'||!is_int($d['version']??null)||$d['version']<1
            ||!is_array($s)||!is_int($s['customer_id']??null)||$s['customer_id']<1||(int)$p->post_parent!==$s['customer_id']
            ||!in_array($s['format']??'',array('image','carousel'),true)||!is_array($submission)||!is_array($accept)
            ||!is_int($d['assignee']??null)||$d['assignee']<0||!is_int($d['submission']['actor']??null)||$d['submission']['actor']<1
            ||!is_int($accept['actor']??null)||$accept['actor']<1||($accept['fingerprint']??'')!==($s['fingerprint']??null)
            ||!self::sha($accept['submission_sha256']??null)||!hash_equals(self::hash_data($submission),$accept['submission_sha256'])
            ||!self::exact_meta($id,SparkSprint_Creative_Handoff::ASSIGNEE_META,$d['assignee'])
            ||!self::exact_meta($id,SparkSprint_Creative_Handoff::KEY_META,SparkSprint_Creative_Handoff::source_key($s))
            ||SparkSprint_Creative_Handoff::normalize_submission($s,$submission['assets']??null,$submission['evidence']??null,$submission['tool']??null)!==$submission)return null;
        return $d;
    }
    public static function source_stamp($id,$handoff){
        if(!is_int($id)||$id<1||!is_array($handoff)||!is_int($handoff['version']??null)||!is_array($handoff['source']??null)
            ||!self::sha($handoff['source']['fingerprint']??null)||!self::sha($handoff['acceptance']['submission_sha256']??null))return null;
        return array('handoff_id'=>$id,'handoff_version'=>$handoff['version'],'source'=>$handoff['source'],
            'accepted_submission_sha256'=>$handoff['acceptance']['submission_sha256']);
    }
    private static function customer($business){
        return is_user_logged_in()&&!current_user_can('manage_options')&&current_user_can('read')
            &&(array)wp_get_current_user()->roles===array('sparksprint_customer')
            &&class_exists('SparkSprint_Content')&&SparkSprint_Content::current_customer_id()===$business;
    }
    /** Reread the source only as administrator or exact currently mapped customer. Staff never read its raw bytes. */
    private static function source($h){
        $s=$h['source'];$admin=self::admin();
        if(!$admin&&!self::customer($s['customer_id']))return null;
        if($admin&&!SparkSprint_Creative_Handoff::source_current($s))return null;
        if(!class_exists('SparkSprint_Customers')||get_post_meta($s['customer_id'],SparkSprint_Customers::STATUS_META,true)!=='active')return null;
        $p=get_post($s['content_id']);
        if(!$p||$p->post_type!==SparkSprint_Content::TYPE||$p->post_status!=='private'||$p->post_password!==''||(int)$p->post_parent!==$s['customer_id'])return null;
        $d=json_decode($p->post_content,true);
        if(!is_array($d)||($d['customer_id']??null)!==$s['customer_id']||!in_array($d['status']??'',array('approved','scheduled'),true)
            ||!SparkSprint_Content::selected_variant_current($d)||!SparkSprint_Content::brand_review_current($d)
            ||($d['customer_decision']['fingerprint']??'')!==$s['fingerprint']||($d['approval']['fingerprint']??null)!==$s['fingerprint']
            ||($d['approval']['format_review']??false)!==true||($d['creative_revision']??null)!==$s['creative_revision']
            ||($d['customer_decision']['variant']??null)!==$s['variant']||($d['platform']??null)!==$s['platform']
            ||($d['planned_date']??null)!==$s['planned_date']||($d['brand_context']['fingerprint']??'')!==$s['brand_fingerprint'])return null;
        $actor=$d['customer_decision']['actor']??0;
        if(!is_int($actor)||$actor<1||SparkSprint_Customers::exact_assigned_user($s['customer_id'])!==$actor
            ||(!$admin&&$actor!==(int)get_current_user_id()))return null;
        $v=$d['variants'][$s['variant']]??null;
        if(!is_array($v)||($v['format']??'')!==$s['format']||SparkSprint_Content::supported_surface($s['platform'],$s['format'])!==$s['surface']
            ||SparkSprint_Creative_Handoff::expected_assets($v)!==$s['assets'])return null;
        return array('owner'=>$actor,'variant'=>$v);
    }
    public static function decoder_available(){return function_exists('imagecreatefromstring')&&function_exists('imagesx')&&function_exists('imagesy')&&function_exists('imagedestroy');}
    /** Full GD decode + exact existing approved bytes/sha/metadata. Never resize or re-encode. */
    public static function verify_raster($artwork,$expected){
        if(!self::decoder_available()||!is_array($artwork)||!is_array($expected)||($expected['kind']??'')!=='raster'
            ||!is_string($artwork['data']??null)||strlen($artwork['data'])>128000||!self::sha($expected['sha256']??null)
            ||!is_int($expected['width']??null)||!is_int($expected['height']??null)||!is_int($expected['bytes']??null)
            ||$expected['width']<1||$expected['height']<1||$expected['width']>self::MAX_EDGE||$expected['height']>self::MAX_EDGE
            ||$expected['width']*$expected['height']>self::MAX_PIXELS||$expected['bytes']<1||$expected['bytes']>self::MAX_BYTES)return null;
        $formats=array('png'=>'image/png','jpeg'=>'image/jpeg','webp'=>'image/webp');
        if(!is_string($expected['format']??null)||!isset($formats[$expected['format']]))return null;
        $bytes=base64_decode($artwork['data'],true);
        if($bytes===false||strlen($bytes)!==$expected['bytes']||!hash_equals($expected['sha256'],hash('sha256',$bytes))
            ||SparkSprint_Content::artwork_from_bytes($bytes)!==$artwork||($artwork['mime']??'')!==$formats[$expected['format']])return null;
        $info=@getimagesizefromstring($bytes);
        if(!$info||$info[0]!==$expected['width']||$info[1]!==$expected['height']||($info['mime']??'')!==$formats[$expected['format']])return null;
        $decoded=@imagecreatefromstring($bytes);
        if(!$decoded)return null;
        try{$w=imagesx($decoded);$h=imagesy($decoded);}finally{imagedestroy($decoded);}
        if($w!==$expected['width']||$h!==$expected['height'])return null;
        return array('bytes'=>$bytes,'evidence'=>array('position'=>$expected['position'],'format'=>$expected['format'],'mime'=>$formats[$expected['format']],
            'width'=>$w,'height'=>$h,'bytes'=>strlen($bytes),'sha256'=>$expected['sha256']));
    }
    private static function verify_all($h,$source){
        $out=array();foreach($h['source']['assets'] as $i=>$a){
            $verified=self::verify_raster($source['variant']['previews'][$i]??null,$a);
            if(!$verified)return null;
            $out[$i]=$verified['evidence'];unset($verified);
        }return $out;
    }
    private static function expected_evidence($h){
        $formats=array('png'=>'image/png','jpeg'=>'image/jpeg','webp'=>'image/webp');$out=array();
        foreach($h['source']['assets'] as $i=>$a){
            if(!isset($formats[$a['format']])||$a['kind']!=='raster')return null;
            $out[$i]=array('position'=>$i,'format'=>$a['format'],'mime'=>$formats[$a['format']],'width'=>$a['width'],
                'height'=>$a['height'],'bytes'=>$a['bytes'],'sha256'=>$a['sha256']);
        }return $out;
    }
    /** Exact immutable request stamp; current source revalidation is separate. */
    private static function ledger($id,$h){
        $rows=get_post_meta($id,self::META,false);
        if(count($rows)===0)return null;
        if(count($rows)!==1||!is_array($rows[0]))return false;
        $r=$rows[0];$request=$r['request']??null;
        if(!is_array($request)||($request['stamp']??null)!==self::source_stamp($id,$h)||!is_int($request['actor']??null)||$request['actor']<1
            ||!is_string($request['at_utc']??null)||(!is_string($request['reference']??null)||self::note($request['reference'])!==$request['reference'])||!self::sha($r['request_digest']??null)
            ||!hash_equals(self::hash_data($request),$r['request_digest'])||!in_array($r['state']??'',array('requested','released','withdrawn'),true)
            ||!is_int($r['version']??null)||$r['version']!==array('requested'=>1,'released'=>2,'withdrawn'=>3)[$r['state']])return false;
        if($r['state']==='requested'&&(($r['release']??null)!==null||($r['release_digest']??'')!==''))return false;
        if(in_array($r['state'],array('released','withdrawn'),true)){
            $a=$r['release']??null;
            if(!is_array($a)||!is_int($a['actor']??null)||$a['actor']<1||!is_int($a['owner']??null)||$a['owner']<1
                ||!is_string($a['at_utc']??null)||(!is_string($a['reference']??null)||self::note($a['reference'])!==$a['reference'])||($a['request_digest']??'')!==$r['request_digest']
                ||($a['verified_assets']??null)!==self::expected_evidence($h)||!self::sha($r['release_digest']??null)
                ||!hash_equals(self::hash_data($a),$r['release_digest']))return false;
        }
        if($r['state']==='withdrawn'){
            $w=$r['withdrawal']??null;
            if(!is_array($w)||!is_int($w['actor']??null)||$w['actor']<1||!is_string($w['at_utc']??null)
                ||(!is_string($w['reference']??null)||self::note($w['reference'])!==$w['reference']))return false;
        }
        return $r;
    }
    public static function handle(){
        if(!self::admin()&&!self::staff())self::fail();
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')self::fail('POST required.',405);
        $id=self::positive(self::field('handoff_id'));$h=self::handoff($id);
        if(!$h||(!self::admin()&&$h['assignee']!==(int)get_current_user_id()))self::fail();
        check_admin_referer(self::ACTION.'_'.$id);
        $verb=self::field('verb');$note=self::note(self::field('note'));
        $stamp=self::source_stamp($id,$h);$digest=self::hash_data($stamp);
        if(!$note||self::field('confirm')!=='1'||!hash_equals($digest,self::field('source_stamp')))self::fail('Confirm the exact accepted source and enter a short internal reference.',400);
        $lock='_ss_creative_delivery_write_'.$id;
        if(!add_option($lock,'locked','','no'))self::fail('A delivery write is already in progress. Reload and retry.',400);
        $error='';
        try{
            clean_post_cache($id);$current=self::handoff($id);
            $old=$current?self::ledger($id,$current):false;
            if(!$current||self::source_stamp($id,$current)!==$stamp||$old===false)$error='Accepted handoff changed or delivery metadata could not be verified.';
            elseif($verb==='request'&&$old===null&&self::field('version')==='0'){
                // Staff request is metadata only. Administrator alone rechecks the private current source at release.
                if(self::admin()&&!self::source($current))$error='Current approved source is unavailable.';
                elseif(!self::admin()&&$current['assignee']!==(int)get_current_user_id())$error='Handoff unavailable.';
                else{
                    $request=array('stamp'=>$stamp,'actor'=>(int)get_current_user_id(),'at_utc'=>current_time('mysql',true),'reference'=>$note);
                    $next=array('version'=>1,'state'=>'requested','request'=>$request,'request_digest'=>self::hash_data($request),
                        'release'=>null,'release_digest'=>'','withdrawal'=>null);
                    if(!add_post_meta($id,self::META,wp_slash($next),true)||self::ledger($id,$current)!==$next)$error='Delivery request was not saved and verified.';
                }
            }elseif(self::admin()&&is_array($old)&&(string)$old['version']===self::field('version')
                &&hash_equals($old['request_digest'],self::field('request_digest'))){
                $next=$old;
                if($verb==='release'&&$old['state']==='requested'){
                    $source=self::source($current);$verified=$source?self::verify_all($current,$source):null;
                    if(!$source||!$verified||$verified!==self::expected_evidence($current))$error='Exact current approved source, full raster decoder and matching bytes/dimensions/SHA are required. No delivery released.';
                    else{
                        $a=array('actor'=>(int)get_current_user_id(),'at_utc'=>current_time('mysql',true),'owner'=>$source['owner'],
                            'request_digest'=>$old['request_digest'],'verified_assets'=>$verified,'reference'=>$note);
                        $next['state']='released';$next['release']=$a;$next['release_digest']=self::hash_data($a);
                    }
                }elseif($verb==='withdraw'&&$old['state']==='released'){
                    $next['state']='withdrawn';$next['withdrawal']=array('actor'=>(int)get_current_user_id(),'at_utc'=>current_time('mysql',true),'reference'=>$note);
                }else $error='Invalid delivery state transition.';
                if($error===''){
                    $next['version']++;
                    if(!update_post_meta($id,self::META,wp_slash($next),$old)||self::ledger($id,$current)!==$next)$error='Delivery state was not saved and verified.';
                }
            }else $error='Delivery state or permissions changed. Reload and retry.';
        }finally{delete_option($lock);}
        if($error!=='')self::fail($error,400);
        wp_safe_redirect(self::admin()?self::admin_url(array('handoff_id'=>$id)):self::staff_url(),303);exit;
    }
    /** Testable authorized exact original-byte retrieval; called only after a checked download POST in HTTP. */
    public static function delivery_blob($id,$position){
        if(!is_int($id)||$id<1||!is_int($position)||$position<1||$position>4)return null;
        $h=self::handoff($id);
        if(!$h||!isset($h['source']['assets'][$position]))return null;
        $admin=self::admin();$source=self::source($h);
        if(!$source)return null;
        $r=self::ledger($id,$h);
        if($r===false)return null;
        if(!$admin){
            if(!is_array($r)||$r['state']!=='released'||($r['release']['owner']??0)!==(int)get_current_user_id()
                ||$source['owner']!==(int)get_current_user_id())return null;
        }
        $verified=self::verify_raster($source['variant']['previews'][$position]??null,$h['source']['assets'][$position]);
        if(!$verified)return null;
        if(!$admin&&($r['release']['verified_assets'][$position]??null)!==$verified['evidence'])return null;
        $format=$verified['evidence']['format'];$ext=$format==='jpeg'?'jpg':$format;
        return array('bytes'=>$verified['bytes'],'mime'=>$verified['evidence']['mime'],'sha256'=>$verified['evidence']['sha256'],
            'filename'=>'creative-'.$h['source']['content_id'].'-option-'.$h['source']['variant'].'-asset-'.$position.'.'.$ext);
    }
    private static function private_headers(){
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        nocache_headers();header('Cache-Control: private, no-store, max-age=0, must-revalidate',true);
        header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: no-referrer');
    }
    public static function download_handle(){
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')self::fail('POST required.',405);
        $id=self::positive(self::field('handoff_id'));$position=self::positive(self::field('position'));
        if(!$id||!$position||!is_user_logged_in())self::fail();
        check_admin_referer(self::DOWNLOAD.'_'.$id.'_'.$position);
        $blob=self::delivery_blob($id,$position);
        if(!$blob)self::fail();
        self::private_headers();
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Content-Type: '.$blob['mime']);
        header('Content-Disposition: attachment; filename="'.$blob['filename'].'"');
        header('Content-Length: '.strlen($blob['bytes']));
        echo $blob['bytes'];exit;
    }
    private static function download_form($id,$position,$label){
        printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="handoff_id" value="%d"><input type="hidden" name="position" value="%d">',
            esc_url(admin_url('admin-post.php')),esc_attr(self::DOWNLOAD),$id,$position);
        wp_nonce_field(self::DOWNLOAD.'_'.$id.'_'.$position);
        printf('<button type="submit">%s</button></form>',esc_html($label));
    }
    private static function action_form($id,$h,$r,$verb,$label){
        printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="handoff_id" value="%d"><input type="hidden" name="verb" value="%s"><input type="hidden" name="version" value="%d"><input type="hidden" name="source_stamp" value="%s"><input type="hidden" name="request_digest" value="%s">',
            esc_url(admin_url('admin-post.php')),esc_attr(self::ACTION),$id,esc_attr($verb),$r['version']??0,
            esc_attr(self::hash_data(self::source_stamp($id,$h))),esc_attr($r['request_digest']??''));
        wp_nonce_field(self::ACTION.'_'.$id);
        echo '<p><label>Short internal reference (no file URL or private details) <input type="text" name="note" maxlength="240" required></label></p>';
        $confirmation=$verb==='request'?'I request private delivery of this exact accepted artwork; no file is being uploaded.':
            ($verb==='release'?'I reviewed the exact accepted artwork and authorize the existing original approved raster bytes for the current assigned customer. The server will fully decode and verify them before release.':'I withdraw customer access to this exact release, retaining its historical metadata.');
        printf('<p><label><input type="checkbox" name="confirm" value="1" required> %s</label></p><button type="submit">%s</button></form>',esc_html($confirmation),esc_html($label));
    }
    private static function display($id,$h,$admin){
        $r=self::ledger($id,$h);$source=$admin?self::source($h):null;
        printf('<article class="ss-delivery-item"><h2>Handoff #%d</h2><p>%s · planned %s UTC · option %d · creative revision %d.</p>',
            $id,esc_html($h['source']['surface']),esc_html($h['source']['planned_date']),$h['source']['variant'],$h['source']['creative_revision']);
        $state=$r===false?'Invalid delivery ledger':($r['state']??'No delivery request');
        printf('<p>Status: <strong>%s</strong></p>',esc_html($state));
        if($admin&&!$source)echo '<p>Hold: the exact approved source or current customer/brand assignment is no longer current.</p>';
        if($admin&&!self::decoder_available())echo '<p>Full GD raster decoder unavailable. Release and download are blocked; no verification inferred.</p>';
        echo '<ul>';
        foreach($h['source']['assets'] as $i=>$a){
            printf('<li>Asset %d · %s · %d × %d · %d bytes · <code>%s</code>',$i,esc_html(strtoupper($a['format'])),$a['width'],$a['height'],$a['bytes'],esc_html($a['sha256']));
            if($admin&&$source&&self::decoder_available())self::download_form($id,$i,'Download exact asset '.$i.' for review');
            echo '</li>';
        }
        echo '</ul>';
        if($r===null&&(!$admin||$source))self::action_form($id,$h,null,'request','Request private delivery');
        if($admin&&is_array($r)&&$r['state']==='requested'&&$source&&self::decoder_available())self::action_form($id,$h,$r,'release','Release exact verified raster assets');
        if($admin&&is_array($r)&&$r['state']==='released')self::action_form($id,$h,$r,'withdraw','Withdraw customer access');
        if(is_array($r)&&$r['state']==='released')echo '<p>Exact release recorded; current source and actual original bytes are rechecked at download. This is not a social publication.</p>';
        if(!$admin)echo '<p>Staff request only; administrator independently checks current assignment, approved source and file bytes. No raw customer bytes are available in this workspace.</p>';
        echo '</article>';
    }
    private static function page($key){
        return max(1,min(500,self::positive(isset($_GET[$key])&&is_string($_GET[$key])?wp_unslash($_GET[$key]):'1')));
    }
    public static function screen(){
        if(!self::admin())self::fail();
        echo '<div class="wrap"><h1>Private asset delivery</h1><p>Release only exact existing approved PNG, JPEG or WebP raster bytes from a current accepted creative handoff. No new upload, public URL, storage copy, video, external notification or posting. Full raster decode and exact SHA/size/dimensions are required.</p>';
        $page=self::page('delivery_page');
        $q=new WP_Query(array('post_type'=>SparkSprint_Creative_Handoff::TYPE,'post_status'=>'private','posts_per_page'=>25,'paged'=>$page,
            'orderby'=>'ID','order'=>'DESC','suppress_filters'=>true));
        $shown=0;
        foreach($q->posts as $p){$h=self::handoff((int)$p->ID);if(!$h)continue;++$shown;self::display((int)$p->ID,$h,true);}
        if(!$shown)echo '<p>No accepted raster handoffs in this view.</p>';
        if($page>1)printf('<p><a href="%s">Previous</a></p>',esc_url(self::admin_url(array('delivery_page'=>$page-1))));
        if($page<$q->max_num_pages)printf('<p><a href="%s">Next</a></p>',esc_url(self::admin_url(array('delivery_page'=>$page+1))));
        echo '</div>';
    }
    public static function staff_response(){
        if(!isset($_GET[self::QUERY])||!is_string($_GET[self::QUERY])||$_GET[self::QUERY]!=='1')return;
        self::private_headers();
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){status_header(405);exit;}
        if(!self::staff()){status_header(403);echo 'Private assigned delivery requests only.';exit;}
        status_header(200);header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Private asset delivery requests</title><style>*{box-sizing:border-box}body{margin:0;background:#f4f6fb;color:#1b2340;font:15px system-ui,sans-serif}header{background:#1b2340;color:white;padding:20px}main{max-width:960px;margin:auto;padding:18px}.ss-delivery-item{background:white;border:1px solid #dde3ef;border-radius:12px;padding:18px;margin:14px 0;overflow-wrap:anywhere}input[type=text]{width:min(100%,600px);display:block;margin:6px 0;padding:8px}button{background:#4632da;color:white;border:0;padding:10px 14px;border-radius:6px}'.(is_callable(array('SparkSprint_Portal_UI','tokens_css'))?SparkSprint_Portal_UI::tokens_css():'').'body.ssui-theme{background:var(--ssui-bg,#f1f5f9);color:var(--ssui-ink,#1e293b);font-family:var(--ssui-font,system-ui,sans-serif)}body.ssui-theme header{background:var(--ssui-navy,#17233b);padding:18px 24px}body.ssui-theme header h1{font-size:24px;margin:0}body.ssui-theme .ss-delivery-item{background:var(--ssui-surface,#fff);border-color:var(--ssui-line,#dce4ee);border-radius:var(--ssui-radius-lg,14px);box-shadow:var(--ssui-shadow,0 4px 16px #1e293b12)}body.ssui-theme button{background:var(--ssui-brand,#4632da);border-radius:var(--ssui-radius-sm,8px);font-weight:700;min-height:38px}body.ssui-theme button:hover{background:var(--ssui-brand-hover,#3926bd)}body.ssui-theme input:not([type=checkbox]),body.ssui-theme select{border:1px solid var(--ssui-line,#dce4ee);border-radius:var(--ssui-radius-sm,8px);min-height:38px}body.ssui-theme a{color:var(--ssui-brand,#4632da)}body.ssui-theme :focus-visible{outline:3px solid var(--ssui-focus,#089bbe);outline-offset:2px}</style></head><body class="ssui-theme"><header><h1>Assigned private raster delivery requests</h1></header><main>';
        $page=self::page('delivery_page');$uid=(int)get_current_user_id();$shown=0;
        $q=new WP_Query(array('post_type'=>SparkSprint_Creative_Handoff::TYPE,'post_status'=>'private','meta_key'=>SparkSprint_Creative_Handoff::ASSIGNEE_META,
            'meta_value'=>(string)$uid,'posts_per_page'=>25,'paged'=>$page,'orderby'=>'ID','order'=>'DESC','suppress_filters'=>true));
        foreach($q->posts as $p){$h=self::handoff((int)$p->ID);if(!$h||$h['assignee']!==$uid)continue;++$shown;self::display((int)$p->ID,$h,false);}
        if(!$shown)echo '<p>No accepted raster handoffs assigned to you.</p>';
        if($page>1)printf('<p><a href="%s">Previous</a></p>',esc_url(add_query_arg('delivery_page',$page-1,self::staff_url())));
        if($page<$q->max_num_pages)printf('<p><a href="%s">Next</a></p>',esc_url(add_query_arg('delivery_page',$page+1,self::staff_url())));
        echo '</main></body></html>';exit;
    }
    public static function customer_shortcode(){
        if(!class_exists('SparkSprint_Content')||!class_exists('SparkSprint_Creative_Handoff'))return '';
        $business=SparkSprint_Content::current_customer_id();
        if(!$business||!self::customer($business))return '';
        $page=self::page('ss_asset_delivery_page');
        $q=new WP_Query(array('post_type'=>SparkSprint_Creative_Handoff::TYPE,'post_status'=>'private','post_parent'=>$business,
            'meta_key'=>self::META,'posts_per_page'=>20,'paged'=>$page,'orderby'=>'ID','order'=>'DESC','suppress_filters'=>true));
        ob_start();
        echo '<section class="ss-customer-assets" id="ss-customer-assets"><h2>Private approved artwork downloads</h2><p>Only exact released PNG, JPEG or WebP artwork from your current approved source is downloadable. No public media URL or server video files.</p>';
        $n=0;
        foreach($q->posts as $p){
            $id=(int)$p->ID;$h=self::handoff($id);
            if(!$h||$h['source']['customer_id']!==$business)continue;
            $r=self::ledger($id,$h);$source=self::source($h);
            if(!is_array($r)||$r['state']!=='released'||!$source||$source['owner']!==(int)get_current_user_id()||
                $r['release']['owner']!==(int)get_current_user_id()||!self::decoder_available())continue;
            ++$n;
            printf('<article><h3>%s · %s UTC · approved option %d</h3>',esc_html($h['source']['surface']),esc_html($h['source']['planned_date']),$h['source']['variant']);
            foreach($r['release']['verified_assets'] as $i=>$a){
                printf('<p>Asset %d · %s · %d × %d · %d bytes</p>',$i,esc_html(strtoupper($a['format'])),$a['width'],$a['height'],$a['bytes']);
                self::download_form($id,$i,'Download asset '.$i);
            }
            echo '</article>';
        }
        if(!$n)echo '<p>No current private raster deliveries available.</p>';
        if($page>1)printf('<p><a href="%s">Previous downloads</a></p>',esc_url(add_query_arg('ss_asset_delivery_page',$page-1)));
        if($page<$q->max_num_pages)printf('<p><a href="%s">Next downloads</a></p>',esc_url(add_query_arg('ss_asset_delivery_page',$page+1)));
        echo '</section>';
        return ob_get_clean();
    }
}
