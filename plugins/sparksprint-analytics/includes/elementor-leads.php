<?php
/** Owner-reviewed, consent-gated conversion sources. All provider writing remains disabled by default. */
defined('ABSPATH') || exit;
final class SparkSprint_Elementor_Leads {
    const OPTION='sparksprint_elementor_lead_v1';
    const GROUP='sparksprint_elementor_lead';
    const COOKIE='ss_conversion_receipt_v2';
    const SOURCES=['website_contact','website_audit','website_consultation','website_service'];
    private static $receipt=null;
    static function settings(){
        return wp_parse_args((array)get_option(self::OPTION,array()),array(
            'transport'=>'disabled','routes'=>'','measurement_id'=>'','meta_pixel_id'=>'','analytics_enabled'=>0,'marketing_enabled'=>0,'reviewed'=>0
        ));
    }
    /** Routes are exact public paths, one purpose|/path/ per line, no freeform user values. */
    static function route_map($raw){
        if(!is_string($raw))return [];
        $routes=[];
        foreach(preg_split('/\r\n|\r|\n/',$raw) as $line){
            $pair=explode('|',trim($line),2);
            if(count($pair)!==2||!in_array($pair[0],self::SOURCES,true))continue;
            $path=$pair[1];
            if(strlen($path)>200||!preg_match('#\A/(?:[a-zA-Z0-9_-]+/)+\z#D',$path)||preg_match('#/(?:wp-admin|wp-json|account|my-account|checkout|cart|staff|customer|portal|register|login)/#i',$path))continue;
            // Two different purposes for one path are ambiguous, and must fail closed.
            if(array_key_exists($path,$routes)&&$routes[$path]!==$pair[0])$routes[$path]='';
            else $routes[$path]=$pair[0];
            if(count($routes)>=100)break;
        }
        return array_filter($routes);
    }
    static function sanitize($input){
        $input=is_array($input)?$input:[];
        $routes=self::route_map($input['routes']??'');
        $id=is_string($input['measurement_id']??null)?trim($input['measurement_id']):'';
        $pixel=is_string($input['meta_pixel_id']??null)?trim($input['meta_pixel_id']):'';
        if(!SparkSprint_Analytics::valid_id($id))$id='';
        if(!preg_match('/\A[0-9]{8,24}\z/D',$pixel))$pixel='';
        $mode=in_array($input['transport']??null,['direct','gtm','local_meta'],true)?$input['transport']:'disabled';
        $reviewed=in_array($input['reviewed']??null,[1,'1',true],true);
        // Old direct settings/checkboxes are intentionally not inherited as authorization.
        $legacy=SparkSprint_SiteKit_Consent::enabled();
        $local_meta=$mode==='local_meta'&&class_exists('SSCM_Local')&&method_exists('SSCM_Local','meta_configured')&&$pixel!==''&&SSCM_Local::meta_configured()===$pixel&&!$legacy;
        if(!$reviewed||!$routes||($mode==='local_meta'?!$local_meta:!$legacy))$mode='disabled';
        if($mode!=='local_meta'&&method_exists('SparkSprint_SiteKit_Consent','isolated_host') && SparkSprint_SiteKit_Consent::isolated_host() &&
            ($mode!=='gtm'||!SparkSprint_SiteKit_Consent::staging_id()||!SparkSprint_SiteKit_Consent::stage_paths()))$mode='disabled';
        if($mode==='gtm' && method_exists('SparkSprint_SiteKit_Consent','gtm_id') && (!SparkSprint_SiteKit_Consent::gtm_id() || !SparkSprint_SiteKit_Consent::gtm_paths()))$mode='disabled';
        return ['routes'=>implode("\n",array_map(static function($path,$source){return $source.'|'.$path;},array_keys($routes),$routes)),
            'transport'=>$mode,'measurement_id'=>$id,'meta_pixel_id'=>$pixel,'reviewed'=>(int)$reviewed,
            'analytics_enabled'=>($mode!=='local_meta'&&$mode!=='disabled'&&($mode==='gtm'||$id)&&in_array($input['analytics_enabled']??null,[1,'1',true],true))?1:0,
            'marketing_enabled'=>($mode!=='disabled'&&($mode==='gtm'||$pixel)&&in_array($input['marketing_enabled']??null,[1,'1',true],true))?1:0
        ];
    }
    static function active(){
        $s=self::sanitize(self::settings());
        return $s['transport']!=='disabled'&&($s['analytics_enabled']||$s['marketing_enabled'])&&is_ssl()&&!is_user_logged_in()?$s:null;
    }
    /** Accept only a configured exact path on our own origin. Never transmit referring URLs. */
    static function referer_path(){
        $ref=wp_get_referer();
        return self::same_origin_path(is_string($ref)?$ref:'',home_url('/'));
    }
    static function same_origin_path($ref,$home){
        if(!is_string($ref)||$ref===''||strlen($ref)>2048||strpos($ref,chr(92))!==false||preg_match('/[\x00-\x20\x7f]/',$ref))return '';
        $url=wp_parse_url($ref);$site=wp_parse_url($home);
        if(!is_array($url)||!is_array($site)||strtolower($site['scheme']??'')!=='https'||empty($site['host'])||isset($url['user'])||isset($url['pass']))return '';
        // wp_nonce_field() includes a relative _wp_http_referer. Accept only site-root-relative forms, not protocol-relative URLs.
        if(!isset($url['scheme'])&&!isset($url['host'])){
            if(substr($ref,0,1)!=='/'||substr($ref,0,2)==='//')return '';
        }elseif(strtolower($url['scheme']??'')!=='https'||strtolower($url['host']??'')!==strtolower($site['host'])||($url['port']??443)!==($site['port']??443))return '';
        return $url['path']??'';
    }
    static function configured_source($path,$s){
        return self::route_map($s['routes']??'')[$path]??'';
    }
    /** Local Meta measurement state is optional, even when the underlying CRM submission is essential. */
    static function measurement_allowed($s,$path){
        if(($s['transport']??'')!=='local_meta')return true; // preserve independent legacy provider contracts
        if(!class_exists('SSCM_Local')||!method_exists('SSCM_Local','meta_configured')||!function_exists('wp_has_consent')||!is_ssl()||is_user_logged_in()||($_SERVER['HTTP_SEC_GPC']??'')==='1')return false;
        if(SSCM_Local::meta_configured()!==($s['meta_pixel_id']??'')||SSCM_Local::meta_configured()==='')return false;
        if(!is_string($path)||SSCM_Local::normalize_route($path)!==$path||!in_array($path,(array)SSCM_Local::settings()['approved_routes'],true))return false;
        if(preg_match('#/(?:account|my-account|staff|customer|portal|login|register|checkout|cart|wp-admin|wp-json)(?:/|$)#i',$path))return false;
        return SSCM_Local::consent_check(false,'marketing')===true&&wp_has_consent('marketing')===true;
    }
    /** Explicit Elementor action configuration AND new CRM write are both required. */
    static function elementor_marker($source,$service){
        $s=self::active();$path=self::referer_path();if(!$s||!in_array($source,self::SOURCES,true)||$source!==self::configured_source($path,$s)||!self::measurement_allowed($s,$path))return null;
        if($source==='website_audit'&&$service!=='Website audit')return null;
        return ['source'=>$source,'event_id'=>wp_generate_uuid4()];
    }
    /** Shortcode redirects carry a same-origin HttpOnly one-use receipt, not a URL token. */
    static function issue($kind,$service){
        $s=self::active();if(!$s||headers_sent())return;
        $path=self::referer_path();$source=self::configured_source($path,$s);
        if(!self::measurement_allowed($s,$path))return;
        if($kind==='consultation_request'&&$source!=='website_consultation')return;
        if($kind==='lead_shortcode'&&(!in_array($source,['website_contact','website_audit','website_service'],true)||($source==='website_audit'&&$service!=='Website audit')))return;
        if(!in_array($kind,['consultation_request','lead_shortcode'],true))return;
        try{$token=bin2hex(random_bytes(16));}catch(Throwable $e){return;}
        $key='ss_conversion_receipt_'.hash('sha256',$token);
        if(!set_transient($key,['path'=>$path,'source'=>$source,'event_id'=>wp_generate_uuid4()],300))return;
        if(!setcookie(self::COOKIE,$token,['expires'=>time()+300,'path'=>$path,'secure'=>true,'httponly'=>true,'samesite'=>'Lax']))delete_transient($key);
    }
    static function receipt_path(){
        $path=wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
        return is_string($path)?$path:'';
    }
    static function nocache(){
        if(isset($_COOKIE[self::COOKIE])){
            if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
            nocache_headers();
        }
    }
    static function take_receipt($path,$source,$s=null){
        $token=is_string($_COOKIE[self::COOKIE]??null)?$_COOKIE[self::COOKIE]:'';
        if(!preg_match('/^[a-f0-9]{32}$/D',$token)||headers_sent())return null;
        setcookie(self::COOKIE,'',['expires'=>time()-3600,'path'=>$path,'secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
        $key='ss_conversion_receipt_'.hash('sha256',$token);
        $r=get_transient($key);
        if(!is_array($r)||($r['path']??null)!==$path||($r['source']??null)!==$source||!is_string($r['event_id']??null)||!delete_transient($key))return null;
        if(!self::measurement_allowed($s??self::settings(),$path))return null;
        return ['source'=>$source,'event_id'=>$r['event_id']];
    }
    static function eligible($s){
        return $s&&!is_admin()&&!is_preview()&&!is_feed()&&!is_404()&&!is_search()&&!post_password_required()&&is_page()&&get_post_status()==='publish';
    }
    static function capture_receipt(){
        self::nocache();
        $s=self::active();
        if(!self::eligible($s))return;
        $path=self::receipt_path();$source=self::configured_source($path,$s);
        if($source)self::$receipt=self::take_receipt($path,$source,$s);
    }
    static function assets(){
        $s=self::active();
        if(!self::eligible($s))return;
        $path=self::receipt_path();$source=self::configured_source($path,$s);
        if(!$source)return;
        if($s['transport']==='local_meta'&&(!class_exists('SSCM_Local')||!SSCM_Local::tracker_context()))return;
        $staged=$s['transport']!=='local_meta'&&method_exists('SparkSprint_SiteKit_Consent','gtm_id') && SparkSprint_SiteKit_Consent::gtm_id()!=='';
        if($staged && !SparkSprint_SiteKit_Consent::gtm_page_id())return;
        $marker=self::$receipt;
        wp_enqueue_script('ss-elementor-lead',plugins_url('../assets/elementor-leads.js',__FILE__),$s['transport']==='local_meta'?['jquery','sscm-local']:($staged?['jquery','ss-sitekit-consent']:['jquery']),SparkSprint_Analytics::VERSION,true);
        wp_add_inline_script('ss-elementor-lead','window.ssConversionConfig = '.wp_json_encode([
            'stagedGtm'=>$staged,'productionGtm'=>$staged && SparkSprint_SiteKit_Consent::production_id()!=='','path'=>$path,'source'=>$source,'transport'=>$s['transport'],'analyticsEnabled'=>(bool)$s['analytics_enabled'],'marketingEnabled'=>(bool)$s['marketing_enabled'],
            'measurementId'=>$s['measurement_id'],'metaPixelId'=>$s['meta_pixel_id'],'receipt'=>$marker
        ]).';','before');
    }
    static function admin(){
        if(!current_user_can('manage_options'))wp_die('Permission denied.');
        $s=self::settings();
        ?><div class="wrap"><h1>SparkSprint Conversion Tracking (review required)</h1>
        <p>Default disabled. Only a server-confirmed new CRM lead or complete consultation request may be measured. Registration is separate and unavailable until a public registration success contract is verified. No second tag is installed; never configure both direct and GTM transports.</p>
        <p>GTM transport emits ss_lead_analytics / ss_lead_marketing independently after consent. Configure only one matching GA4 or Meta tag per event, with provider consent checks. No production publication is performed here.</p>
        <form method="post" action="options.php"><?php settings_fields(self::GROUP); ?>
        <table class="form-table"><tr><th><label for="sslead-transport">Transport</label></th><td><select id="sslead-transport" name="<?php echo esc_attr(self::OPTION); ?>[transport]">
        <?php foreach(['disabled'=>'Disabled','gtm'=>'GTM data layer only','direct'=>'Existing provider SDKs only','local_meta'=>'Local Consent Manager Meta only'] as $mode=>$label):?><option value="<?php echo esc_attr($mode);?>" <?php selected($mode,$s['transport']);?>><?php echo esc_html($label);?></option><?php endforeach;?>
        </select></td></tr>
        <tr><th><label for="sslead-paths">Reviewed public route mappings</label></th><td><textarea id="sslead-paths" rows="6" cols="50" name="<?php echo esc_attr(self::OPTION); ?>[routes]"><?php echo esc_textarea($s['routes']);?></textarea><p>One exact purpose|/path/ per line: website_contact, website_audit, website_consultation or website_service. Review actual public page and Elementor CRM action purpose.</p></td></tr>
        <tr><th><label for="sslead-ga">Existing GA4 Measurement ID (direct only)</label></th><td><input id="sslead-ga" maxlength="22" name="<?php echo esc_attr(self::OPTION); ?>[measurement_id]" value="<?php echo esc_attr($s['measurement_id']);?>"></td></tr>
        <tr><th><label for="sslead-meta">Existing Meta Pixel ID (direct only)</label></th><td><input id="sslead-meta" maxlength="24" name="<?php echo esc_attr(self::OPTION); ?>[meta_pixel_id]" value="<?php echo esc_attr($s['meta_pixel_id']);?>"></td></tr>
        <?php foreach(['analytics_enabled'=>'Enable analytics conversion','marketing_enabled'=>'Enable marketing conversion','reviewed'=>'I verified this configuration, provider tag ownership, consent and absence of competing automatic lead events.'] as $field=>$label):?>
        <tr><th><?php echo esc_html($label);?></th><td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION);?>[<?php echo esc_attr($field);?>]" value="1" <?php checked(1,$s[$field]);?>> <?php echo esc_html($label);?></label></td></tr>
        <?php endforeach;?></table><?php submit_button();?></form></div><?php
    }
    static function boot(){
        add_action('admin_init',function(){ register_setting(self::GROUP,self::OPTION,['sanitize_callback'=>[__CLASS__,'sanitize'],'show_in_rest'=>false]); });
        add_action('admin_menu',function(){ add_options_page('SparkSprint Contact Conversion','SparkSprint Contact Conversion','manage_options','sparksprint-contact-conversion',[__CLASS__,'admin']); });
        add_action('sparksprint_public_conversion_created',[__CLASS__,'issue'],10,2);
        add_action('template_redirect',[__CLASS__,'capture_receipt'],0);
        add_action('wp_enqueue_scripts',[__CLASS__,'assets'],101);
    }
}
SparkSprint_Elementor_Leads::boot();
