<?php
/**
 * Plugin Name: SparkSprint Consent Manager
 * Description: Self-hosted consent controls, cookie/service inventory and local privacy declaration. No subscription or remote CMP.
 * Version: 0.1.10
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Requires Plugins: wp-consent-api
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-consent-manager
 */
defined('ABSPATH') || exit;

final class SSCM_Local {
    const VERSION = '0.1.10';
    const OPTION = 'sscm_local_settings';
    const COOKIE = 'sscm_choice_v1';
    const CATEGORIES = array('preferences', 'statistics', 'marketing');
    const TABS = array('dashboard'=>'Dashboard','banner'=>'Banner and preferences','categories'=>'Consent categories','services'=>'Services and tags','inventory'=>'Cookie inventory','scan'=>'Public inventory scan','declaration'=>'Cookie declaration','records'=>'Consent records','verification'=>'Verification and release');

    static function defaults() {
        return array('enabled'=>0, 'records'=>0, 'policy_version'=>'1', 'days'=>180, 'layout'=>'bar', 'title'=>'Your privacy choices', 'message'=>'We use essential cookies to operate this website. With your permission, optional cookies help us measure visits and improve marketing.', 'color'=>'#153c66', 'inventory'=>array(), 'ga4_id'=>'', 'ga4_reviewed'=>0, 'meta_id'=>'', 'meta_reviewed_policy'=>'', 'approved_routes'=>array('/','/free-website-seo-audit/','/contact-us/','/book-a-marketing-consultation/','/service-enquiry/'));
    }
    static function settings() { return wp_parse_args(get_option(self::OPTION, array()), self::defaults()); }
    static function enabled() { return !empty(self::settings()['enabled']) && function_exists('wp_has_consent') && function_exists('wp_set_consent') && !self::competing_banner(); }
    static function competing_banner() {
        $active = (array)get_option('active_plugins',array());
        if (is_multisite()) $active = array_merge($active,array_keys((array)get_site_option('active_sitewide_plugins',array())));
        foreach (array('cookie-law-info/cookie-law-info.php','cookiebot/cookiebot.php','complianz-gdpr/complianz-gpdr.php','complianz-gdpr-premium/complianz-gpdr-premium.php') as $plugin) if (in_array($plugin,$active,true)) return true;
        return (int)get_option('sparksprint_sitekit_consent_v1',0) === 1;
    }
    static function clean($input) {
        $input=is_array($input)?$input:array(); $old=self::settings(); $out=self::defaults();
        $out['enabled']=empty($input['enabled'])?0:1; $out['records']=empty($input['records'])?0:1;
        if ($out['enabled'] && (self::competing_banner() || !function_exists('wp_has_consent') || !function_exists('wp_set_consent'))) { $out['enabled']=0; add_settings_error(self::OPTION,'conflict','Deactivate competing consent banners and activate WP Consent API before enabling.'); }
        $out['policy_version']=substr(sanitize_text_field($input['policy_version']??'1'),0,32)?:'1';
        $out['days']=max(1,min(365,absint($input['days']??180)));
        $out['layout']=in_array($input['layout']??'',array('bar','dialog','compact'),true)?$input['layout']:'bar';
        $out['title']=substr(sanitize_text_field($input['title']??$out['title']),0,100);
        $out['message']=substr(sanitize_textarea_field($input['message']??$out['message']),0,500);
        $out['color']=sanitize_hex_color($input['color']??'')?:$out['color'];
        $requested_id=strtoupper(trim((string)($input['ga4_id']??'')));
        $out['ga4_id']=preg_match('/^G-[A-Z0-9]{4,20}$/D',$requested_id)?$requested_id:'';
        $out['ga4_reviewed']=!empty($input['ga4_reviewed'])&&$out['ga4_id']!==''?1:0;
        if($requested_id!==''&&$out['ga4_id']==='')add_settings_error(self::OPTION,'ga4_id','Enter a valid GA4 measurement ID.');
        $meta_id=trim((string)($input['meta_id']??''));
        $out['meta_id']=preg_match('/^[0-9]{8,24}$/D',$meta_id)?$meta_id:'';
        if($meta_id!==''&&$out['meta_id']==='')add_settings_error(self::OPTION,'meta_id','Enter a valid Meta Pixel ID.');
        if(!empty($input['meta_reviewed'])&&$out['meta_id']!==''&&!self::competing_meta()){
            // The initial provider opt-in must use a new policy version.
            $same_review=$old['meta_id']===$out['meta_id']&&$old['meta_reviewed_policy']===$out['policy_version'];
            if($same_review||$out['policy_version']!==$old['policy_version'])$out['meta_reviewed_policy']=$out['policy_version'];
            else add_settings_error(self::OPTION,'meta_policy','Review the new cookie declaration and change the policy version before enabling Meta.');
        }
        $out['approved_routes']=array();
        foreach(array_slice(preg_split('/\R/',(string)($input['approved_routes_text']??implode("\n",$old['approved_routes']))),0,200) as $line){$route=self::normalize_route(trim($line));if($route!==null)$out['approved_routes'][]=$route;}
        $out['approved_routes']=array_values(array_unique($out['approved_routes']));
        $out['inventory']=array();
        foreach (array_slice(preg_split('/\R/',(string)($input['inventory_text']??'')),0,200) as $line) {
            $fields=array_map('trim',explode('|',$line,6));
            if (count($fields)!==6||!in_array($fields[1],array('necessary','preferences','statistics','marketing','unclassified'),true)) continue;
            $out['inventory'][]=array_map(static function($s){return substr(sanitize_text_field($s),0,180);},$fields);
        }
        return $out;
    }
    static function choices() {
        if (!isset($_COOKIE[self::COOKIE])||!is_string($_COOKIE[self::COOKIE])) return null;
        $json=wp_unslash($_COOKIE[self::COOKIE]);if(strlen($json)>1024)return null;
        $raw=json_decode($json,true); $s=self::settings();
        $keys=array_merge(array('policy','at','until','receipt'),self::CATEGORIES);
        if (!is_array($raw)||array_diff(array_keys($raw),$keys)||($raw['policy']??null)!==$s['policy_version']) return null;
        foreach(array('at','until') as $key){$v=$raw[$key]??null;if(!is_int($v)&&!(is_float($v)&&is_finite($v)&&floor($v)===$v))return null;if(abs($v)>9007199254740991)return null;$raw[$key]=(int)$v;}
        if(array_key_exists('receipt',$raw)&&(!is_string($raw['receipt'])||!preg_match('/^[a-f0-9]{32}$/D',$raw['receipt'])))return null;
        $now=time(); if ($raw['at']>$now+60 || $raw['until']<=$now || $raw['until']-$raw['at']>(int)$s['days']*DAY_IN_SECONDS || $raw['until']<=$raw['at']) return null;
        foreach(self::CATEGORIES as $cat) if (!isset($raw[$cat])||!is_bool($raw[$cat])) return null;
        return $raw;
    }
    static function consent_type($existing) { return self::enabled()?'optin':$existing; }
    static function consent_check($has,$category) {
        if (!self::enabled()) return $has;
        if ($category==='functional') return true;
        if ($category==='statistics-anonymous') $category='statistics';
        if (!in_array($category,self::CATEGORIES,true)) return false;
        if($category==='marketing'&&isset($_SERVER['HTTP_SEC_GPC'])&&$_SERVER['HTTP_SEC_GPC']==='1')return false;
        $choices=self::choices(); return $choices!==null && $choices[$category]===true;
    }
    static function allowed($category) { return self::enabled() && self::tracker_context() && self::consent_check(false,$category); }
    static function public_context() { return !is_admin()&&!is_feed()&&!is_preview()&&!is_embed()&&!is_404()&&!post_password_required(); }
    static function normalize_route($path) {
        if(!is_string($path)||strlen($path)>200||strpos($path,'/')!==0||strpos($path,'//')!==false||strpos($path,'..')!==false||preg_match('/[^a-zA-Z0-9\/_-]/D',$path))return null;
        $path=rtrim($path,'/').'/';return $path;
    }
    static function tracker_context() {
        if (!self::public_context()||is_user_logged_in()||is_search()) return false;
        foreach(array('is_account_page','is_cart','is_checkout') as $fn) if(function_exists($fn)&&$fn()) return false;
        $path=self::normalize_route((string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH));
        if($path===null||preg_match('#/(?:account|my-account|staff|customer|portal|login|register|checkout|cart|wp-admin|wp-json)(?:/|$)#i',$path))return false;
        return in_array($path,(array)self::settings()['approved_routes'],true);
    }
    // Site Kit exposes this documented module tag-block filter. Google
    // Identity Services is needed only for user-initiated authentication.
    static function signin_tag_blocked($blocked) {
        if($blocked||!self::enabled())return $blocked;
        if(is_admin()||(function_exists('is_login')&&is_login())||(function_exists('is_account_page')&&is_account_page()))return false;
        $path=self::normalize_route((string)wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH));
        $login_path=function_exists('wp_login_url')?self::normalize_route((string)wp_parse_url(wp_login_url(),PHP_URL_PATH)):null;
        return $path===null||($path!==$login_path&&!in_array($path,array('/login/','/register/','/my-account/','/account/'),true));
    }
    static function filter_optional_hints($urls,$relation='') {
        if(!self::enabled())return $urls;
        foreach($urls as $key=>$item){
            $href=is_array($item)?($item['href']??''):$item;
            if(!is_string($href))continue;
            $host=strtolower(rtrim((string)wp_parse_url($href,PHP_URL_HOST),'.'));
            if($host&&(preg_match('/(?:^|\.)(?:googletagmanager\.com|google-analytics\.com|analytics\.google\.com|connect\.facebook\.net|clarity\.ms|googlesyndication\.com|doubleclick\.net|googleadservices\.com)$/D',$host)||($host==='accounts.google.com'&&self::signin_tag_blocked(false))))unset($urls[$key]);
        }
        return array_values($urls);
    }
    static function competing_meta() {
        $active=(array)get_option('active_plugins',array());
        if(is_multisite())$active=array_merge($active,array_keys((array)get_site_option('active_sitewide_plugins',array())));
        foreach(array('facebook-for-woocommerce/facebook-for-woocommerce.php','official-facebook-pixel/facebook-for-wordpress.php','official-facebook-pixel/official-facebook-pixel.php','woocommerce-google-adwords-conversion-tracking-tag/woocommerce-google-adwords-conversion-tracking-tag.php','facebook-messenger-customer-chat/facebook-messenger-customer-chat.php','duracelltomi-google-tag-manager/duracelltomi-google-tag-manager-for-wordpress.php') as $plugin)if(in_array($plugin,$active,true))return true;
        return false;
    }
    static function meta_configured() {
        $s=self::settings();
        // Never allow the production data source on a staging or test hostname.
        if($s['meta_id']==='288910914152185'&&(strtolower((string)wp_parse_url(home_url('/'),PHP_URL_HOST))!=='sparksprint.ca'||(function_exists('wp_get_environment_type')&&wp_get_environment_type()!=='production')))return '';
        return self::enabled()&&!empty($s['meta_reviewed_policy'])&&$s['meta_reviewed_policy']===$s['policy_version']&&!self::competing_meta()&&preg_match('/^[0-9]{8,24}$/D',$s['meta_id'])?$s['meta_id']:'';
    }
    static function assets() {
        if (!self::enabled()||!self::public_context()) return;
        $settings=self::settings();
        wp_enqueue_style('sscm-local',plugins_url('assets/consent.css',__FILE__),array(),self::VERSION);
        wp_add_inline_style('sscm-local', '#sscm-root{--sscm-brand:'.$settings['color'].'}');
        wp_enqueue_script('sscm-local',plugins_url('assets/consent.js',__FILE__),array('wp-consent-api'),self::VERSION,true);
        wp_add_inline_script('sscm-local','window.SSCM_CONFIG='.wp_json_encode(array('cookie'=>self::COOKIE,'policy'=>$settings['policy_version'],'days'=>$settings['days'],'trackerContext'=>self::tracker_context(),'ga4'=>!empty($settings['ga4_reviewed'])?$settings['ga4_id']:'','meta'=>self::meta_configured(),'metaPolicy'=>$settings['meta_reviewed_policy'],'metaContext'=>self::tracker_context()&&($_SERVER['HTTP_SEC_GPC']??'')!=='1','record'=>SSCM_Records::active()?array('url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('sscm_record')):null)).';','before');
    }
    // Resolve only a published, public declaration page via WordPress core APIs.
    static function cookie_policy_url() {
        $page=get_page_by_path('cookie-policy',OBJECT,'page');
        if (!$page || $page->post_type!=='page' || $page->post_status!=='publish' || $page->post_password!=='' || !has_shortcode($page->post_content,'sscm_cookie_declaration')) return '';
        return get_permalink($page)?:'';
    }
    static function banner() {
        static $rendered=false;if($rendered||!self::enabled()||!self::public_context())return;$rendered=true;$s=self::settings(); ?>
        <section id="sscm-root" class="sscm-root sscm-<?php echo esc_attr($s['layout']); ?>" hidden aria-label="<?php esc_attr_e('Privacy preferences','sparksprint-consent-manager'); ?>">
        <div id="sscm-panel" class="sscm-panel" hidden role="region" aria-labelledby="sscm-title">
          <h2 id="sscm-title"><?php echo esc_html($s['title']); ?></h2><p><?php echo esc_html($s['message']); ?></p>
          <?php if (get_privacy_policy_url()) : ?><p><a href="<?php echo esc_url(get_privacy_policy_url()); ?>"><?php esc_html_e('Privacy policy','sparksprint-consent-manager'); ?></a></p><?php endif; ?>
          <?php $cookie_policy=self::cookie_policy_url(); if ($cookie_policy) : ?><p><a href="<?php echo esc_url($cookie_policy); ?>"><?php esc_html_e('Cookie policy and declaration','sparksprint-consent-manager'); ?></a></p><?php endif; ?>
          <div id="sscm-categories" hidden><p><strong>Necessary</strong> — always on for core website functions.</p>
          <label><input type="checkbox" id="sscm-preferences"> Preferences — remember optional site settings.</label>
          <label><input type="checkbox" id="sscm-statistics"> Statistics — measure website usage.</label>
          <label><input type="checkbox" id="sscm-marketing"> Marketing — measure advertising and conversions.</label></div>
          <p id="sscm-status" role="status" aria-live="polite"></p>
          <div class="sscm-actions"><button type="button" id="sscm-reject">Reject all</button><button type="button" id="sscm-accept">Accept all</button><button type="button" id="sscm-customise" aria-controls="sscm-categories" aria-expanded="false">Customise</button><button type="button" id="sscm-save" hidden>Save preferences</button></div>
        </div><button type="button" id="sscm-reopen" aria-controls="sscm-panel" aria-expanded="false">Privacy preferences</button></section><?php
    }
    static function registered_inventory() {
        if (!function_exists('wp_get_cookie_info')) return array();
        $cookies=wp_get_cookie_info(); if(!is_array($cookies))return array(); $out=array();
        foreach(array_slice($cookies,0,500,true) as $name=>$item) {
            if(!is_array($item)||!is_string($name)||!empty($item['administratorCookie']))continue;
            $cat=$item['category']??'unclassified'; if($cat==='functional')$cat='necessary'; if($cat==='statistics-anonymous')$cat='statistics';
            if(!in_array($cat,array('necessary','preferences','statistics','marketing'),true))$cat='unclassified';
            $out[]=array($name,$cat,$item['plugin_or_service']??'Unknown',$item['domain']??'',$item['expires']??'',$item['function']??'');
        }
        return $out;
    }
    static function inventory_preview() {
        $rows=self::registered_inventory(); ?><h3>Locally registered cookies (review before publishing)</h3><p>This reads declarations from WordPress Consent API. It does not read cookie values, scan visitor sessions, or prove that all scripts are blocked.</p><?php if(!$rows) : ?><p>No non-admin declarations were returned.</p><?php else : ?><table class="widefat striped"><thead><tr><th>Cookie</th><th>Category</th><th>Provider</th><th>Domain</th><th>Duration</th><th>Purpose</th></tr></thead><tbody><?php foreach($rows as $row) : ?><tr><?php foreach($row as $v) : ?><td><?php echo esc_html(is_scalar($v)?(string)$v:''); ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table><p>Copy reviewed inventory rows into the declaration editor above. Unknown cookies require review.</p><?php endif;
    }
    static function declaration() {
        $rows=self::settings()['inventory']; ob_start(); ?>
        <section class="sscm-declaration"><h2>Cookie declaration</h2><p>Required cookies support essential services. Optional cookies depend on your privacy choices. The following inventory is maintained by the website administrator.</p>
        <?php if (!$rows) : ?><p>Cookie inventory is awaiting verification.</p><?php else : ?><table><thead><tr><th>Cookie</th><th>Category</th><th>Provider</th><th>Domain</th><th>Duration</th><th>Purpose</th></tr></thead><tbody><?php foreach($rows as $row) : ?><tr><?php foreach($row as $value) : ?><td><?php echo esc_html($value); ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table><?php endif; ?>
        <p>Use the Privacy preferences button to review or change your choices.</p></section><?php return ob_get_clean();
    }
    static function admin_menu() { add_menu_page('SparkSprint Consent','Consent Manager','manage_options','sscm-local',array(__CLASS__,'admin_page'),'dashicons-privacy',65); }
    static function admin_page() {
        if(!current_user_can('manage_options')) wp_die('Permission denied.'); $s=self::settings(); $tab=sanitize_key($_GET['tab']??'dashboard'); if(!isset(self::TABS[$tab]))$tab='dashboard'; ?>
        <div class="wrap"><h1>SparkSprint Consent Manager</h1><p>Self-hosted. No subscription. No remote CMP requests.</p><nav class="nav-tab-wrapper"><?php foreach(self::TABS as $key=>$label) : ?><a class="nav-tab <?php echo $tab===$key?'nav-tab-active':''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=sscm-local&tab='.$key)); ?>"><?php echo esc_html($label); ?></a><?php endforeach; ?></nav><h2><?php echo esc_html(self::TABS[$tab]); ?></h2>
        <?php if ($tab==='dashboard') : ?><p>Status: <strong><?php echo self::enabled()?'Enabled':'Disabled / not ready'; ?></strong></p><p>WP Consent API: <?php echo function_exists('wp_has_consent')?'Detected':'Missing'; ?></p><p>Competing consent manager: <?php echo self::competing_banner()?'Detected — do not enable':'Not detected among recognized owners'; ?></p><p>Declared cookies: <?php echo esc_html(count($s['inventory'])); ?></p><p>Optional tracker delivery is not verified by plugin settings.</p>
        <?php elseif ($tab==='banner'||$tab==='inventory') : ?><form action="options.php" method="post"><?php settings_fields('sscm_local'); ?>
        <p><label><input type="checkbox" name="<?php echo self::OPTION; ?>[enabled]" value="1" <?php checked($s['enabled'],1); ?>> Enable after release checklist passes</label></p><p><label><input type="checkbox" name="<?php echo self::OPTION; ?>[records]" value="1" <?php checked($s['records'],1); ?>> Record consent receipts locally (optional)</label></p><p>Policy version <input name="<?php echo self::OPTION; ?>[policy_version]" value="<?php echo esc_attr($s['policy_version']); ?>"></p><p>Choice retention, days <input type="number" min="1" max="365" name="<?php echo self::OPTION; ?>[days]" value="<?php echo esc_attr($s['days']); ?>"></p><p>Layout <select name="<?php echo self::OPTION; ?>[layout]"><?php foreach(array('bar','dialog','compact') as $layout) : ?><option value="<?php echo esc_attr($layout); ?>" <?php selected($layout,$s['layout']); ?>><?php echo esc_html($layout); ?></option><?php endforeach; ?></select></p><p>Brand color <input type="color" name="<?php echo self::OPTION; ?>[color]" value="<?php echo esc_attr($s['color']); ?>"></p><p>Title <input class="regular-text" name="<?php echo self::OPTION; ?>[title]" value="<?php echo esc_attr($s['title']); ?>"></p><p>Banner text<br><textarea rows="3" cols="65" name="<?php echo self::OPTION; ?>[message]"><?php echo esc_textarea($s['message']); ?></textarea></p><h3>Optional Google Analytics (Basic Consent Mode)</h3><p>Only enable after turning off Site Kit Analytics, Tag Manager and any competing Google tag placement. Leave empty to disable.</p><p><label>GA4 measurement ID <input name="<?php echo self::OPTION; ?>[ga4_id]" value="<?php echo esc_attr($s['ga4_id']); ?>" placeholder="G-XXXXXXXXXX"></label></p><p><label><input type="checkbox" name="<?php echo self::OPTION; ?>[ga4_reviewed]" value="1" <?php checked($s['ga4_reviewed'],1); ?>> I verified competing tag placement is off and reviewed Google destinations and data collection settings.</label></p><h3>Optional Meta Pixel (manual-only)</h3><p>Leave disabled until the new cookie declaration, policy version, competing tag owners and Meta automatic collection settings are reviewed. This adapter does not enable CAPI or advanced matching.</p><p><label>Meta Pixel ID <input name="<?php echo self::OPTION; ?>[meta_id]" value="<?php echo esc_attr($s['meta_id']); ?>"></label></p><p><label><input type="checkbox" name="<?php echo self::OPTION; ?>[meta_reviewed]" value="1" <?php checked($s['meta_reviewed_policy']!==''&&$s['meta_reviewed_policy']===$s['policy_version']); ?>> I reviewed the new policy, consent, Meta automatic events and all competing placements.</label></p><h3>Approved anonymous public routes</h3><p>Only these exact public routes may load reviewed optional Google Analytics or Meta Pixel. Account, cart, login, staff, checkout, search and private pages remain excluded; unknown routes are denied.</p><textarea rows="7" cols="70" name="<?php echo self::OPTION; ?>[approved_routes_text]"><?php echo esc_textarea(implode("\n",$s['approved_routes'])); ?></textarea><p>Inventory rows: cookie | category | provider | domain | duration | purpose</p><p>Categories: necessary, preferences, statistics, marketing, unclassified. Do not enter cookie values or personal information.</p><textarea rows="12" cols="95" name="<?php echo self::OPTION; ?>[inventory_text]"><?php echo esc_textarea(implode("\n",array_map(static function($row){return implode(' | ',$row);},$s['inventory']))); ?></textarea><?php submit_button(); ?></form><?php if($tab==='inventory')self::inventory_preview(); ?>
        <?php elseif ($tab==='categories') : ?><ul><li>Necessary / functional: always enabled.</li><li>Preferences: optional settings.</li><li>Statistics: GA4 and anonymous statistics only after consent.</li><li>Marketing: advertising and conversion measurement only after consent.</li><li>Unknown: block and review before classification.</li></ul>
        <?php elseif ($tab==='services') : ?><table class="widefat striped"><thead><tr><th>Service</th><th>Category</th><th>Release gate</th></tr></thead><tbody><?php foreach(array(array('WordPress / login','Necessary','Preserve authentication and security'),array('WooCommerce cart / checkout','Necessary','Preserve purchase workflow'),array('Contact Form 7 / Flamingo','Necessary','Verify submission and message storage'),array('Google Site Kit / GA4','Statistics','One tag owner; verify Basic Consent Mode'),array('Google Tag Manager','Statistics / Marketing','Each tag has explicit category consent'),array('Meta Pixel','Marketing','Verify actual consent and Lead receipt; no form values'),array('Microsoft Clarity','Statistics','Public pages only; keep off until proven'),array('External embeds','Preferences or Marketing','Classify before loading')) as $row) : ?><tr><?php foreach($row as $value) : ?><td><?php echo esc_html($value); ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table><p>This registry is a review checklist, not proof that scripts are blocked.</p>
        <?php elseif ($tab==='declaration') : ?><p>Add shortcode <code>[sscm_cookie_declaration]</code> to a public Cookie Policy page. Existing privacy policy is not overwritten.</p><?php echo self::declaration(); ?>
        <?php elseif ($tab==='scan') : SSCM_Scan::admin(); ?>
        <?php elseif ($tab==='records') : SSCM_Records::admin(); ?>
        <?php else : ?><ol><li>Verify backup and no other banner.</li><li>Confirm optional trackers are disabled or independently gated until consent.</li><li>Test fresh, reject, granular, accept, reload, expiry and withdrawal on desktop and mobile.</li><li>Verify no optional traffic prior to consent and on future private/withdrawn pages.</li><li>Verify WordPress login, WooCommerce and CF7 continue working.</li><li>Check actual GA4 and Meta provider receipts before advertising.</li></ol><p>Not a certified CMP or universal auto-blocker. No provider is enabled by default. Optional GA4 and Meta integrations require independent manual tag-owner review and live QA.</p><?php endif; ?></div><?php
    }
    static function boot() {
        add_filter('wp_consent_api_registered_'.plugin_basename(__FILE__),'__return_true');
        add_filter('wp_get_consent_type',array(__CLASS__,'consent_type'),100);
        add_filter('wp_has_consent',array(__CLASS__,'consent_check'),100,2);
        add_action('admin_init',static function(){register_setting('sscm_local',self::OPTION,array('sanitize_callback'=>array(__CLASS__,'clean'),'show_in_rest'=>false));});
        add_action('admin_menu',array(__CLASS__,'admin_menu'));
        add_filter('googlesitekit_sign-in-with-google_tag_blocked',array(__CLASS__,'signin_tag_blocked'),100);
        add_filter('wp_resource_hints',array(__CLASS__,'filter_optional_hints'),PHP_INT_MAX,2);
        add_filter('wp_preload_resources',array(__CLASS__,'filter_optional_hints'),PHP_INT_MAX);
        add_action('wp_enqueue_scripts',array(__CLASS__,'assets'),PHP_INT_MAX-50);
        add_action('wp_footer',array(__CLASS__,'banner'),5);
        add_shortcode('sscm_cookie_declaration',array(__CLASS__,'declaration'));
    }
}
require_once __DIR__.'/includes/records.php';
require_once __DIR__.'/includes/inventory-scan.php';
SSCM_Local::boot();
SSCM_Records::boot();
SSCM_Scan::boot();
register_activation_hook(__FILE__,array('SSCM_Records','install'));
register_deactivation_hook(__FILE__,static function(){wp_clear_scheduled_hook('sscm_prune_records');});
