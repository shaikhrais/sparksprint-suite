<?php
/** Explicit, consent-gated contact-form conversion configuration. */
defined('ABSPATH') || exit;
final class SparkSprint_Elementor_Leads {
    const OPTION='sparksprint_elementor_lead_v1';
    const GROUP='sparksprint_elementor_lead';
    static function settings(){
        return wp_parse_args((array)get_option(self::OPTION,array()),array('enabled'=>0,'widget'=>'','path'=>'/contact-us/','measurement_id'=>'','audit_enabled'=>0,'meta_audit_enabled'=>0,'meta_pixel_id'=>''));
    }
    static function sanitize($input) {
        $input=is_array($input)?$input:array();
        $widget=is_string($input['widget']??null)?trim($input['widget']):'';
        $path=is_string($input['path']??null)?trim($input['path']):'';
        $id=is_string($input['measurement_id']??null)?trim($input['measurement_id']):'';
        if(!preg_match('/\A[a-zA-Z0-9_-]{4,64}\z/D',$widget))$widget='';
        if(!preg_match('#\A/(?:[a-zA-Z0-9_-]+/)+\z#D',$path))$path='';
        if(!SparkSprint_Analytics::valid_id($id))$id='';
        $pixel=is_string($input['meta_pixel_id']??null)?trim($input['meta_pixel_id']):'';
        if(!preg_match('/\A[0-9]{8,24}\z/D',$pixel))$pixel='';
        return array('enabled'=>($widget&&$path&&$id&&SparkSprint_SiteKit_Consent::enabled()&&in_array($input['enabled']??null,array(1,'1',true),true))?1:0,'widget'=>$widget,'path'=>$path,'measurement_id'=>$id,'audit_enabled'=>($id&&SparkSprint_SiteKit_Consent::enabled()&&in_array($input['audit_enabled']??null,[1,'1',true],true))?1:0,'meta_pixel_id'=>$pixel,'meta_audit_enabled'=>($pixel&&SparkSprint_SiteKit_Consent::enabled()&&in_array($input['meta_audit_enabled']??null,[1,'1',true],true))?1:0);
    }
    static function assets() {
        $s=self::settings();
        if(!SparkSprint_SiteKit_Consent::enabled()||!is_ssl()||is_admin()||is_user_logged_in()||is_preview()||is_feed()||post_password_required())return;
        $s=self::sanitize($s);
        $path=wp_parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
        if(($s['audit_enabled']||$s['meta_audit_enabled'])&&$path==='/free-website-seo-audit/'){
            $token=isset($_GET['ss_audit_receipt'])&&is_string($_GET['ss_audit_receipt'])?wp_unslash($_GET['ss_audit_receipt']):'';
            if(preg_match('/^[a-f0-9]{32}$/D',$token)){
                $key='ss_audit_receipt_'.hash('sha256',$token);
                nocache_headers();
                if(get_transient($key)==='created'&&delete_transient($key)){
                    wp_enqueue_script('ss-audit-lead',plugins_url('../assets/audit-lead.js',__FILE__),[],SparkSprint_Analytics::VERSION,true);
                    wp_add_inline_script('ss-audit-lead','window.ssAuditLeadConfig = '.wp_json_encode(['measurementId'=>$s['audit_enabled']?$s['measurement_id']:'','metaPixelId'=>$s['meta_audit_enabled']?$s['meta_pixel_id']:'','path'=>$path]).';','before');
                }
            }
        }
        if(!$s['enabled']||$path!==$s['path'])return;
        wp_enqueue_script('ss-elementor-lead',plugins_url('../assets/elementor-leads.js',__FILE__),array('jquery'),SparkSprint_Analytics::VERSION,true);
        wp_add_inline_script('ss-elementor-lead','window.ssElementorLeadConfig = '.wp_json_encode(array('widget'=>$s['widget'],'path'=>$s['path'],'measurementId'=>$s['measurement_id'])).';','before');
    }
    static function admin(){
        if(!current_user_can('manage_options'))wp_die('Permission denied.');
        $s=self::settings();
        ?><div class="wrap"><h1>SparkSprint Contact Conversion</h1>
        <p>Measures accepted Elementor contact form submissions using the existing GA4 stream. No second tag is loaded and no names, phone numbers, emails or form values are read. Requires the SparkSprint consent bridge and affirmative analytics consent. Verify exact widget identity, successful and failed submissions, and absence of duplicate events before enabling.</p>
        <p>Consent bridge: <?php echo SparkSprint_SiteKit_Consent::enabled()?'Enabled':'Not enabled'; ?></p>
        <form method="post" action="options.php"><?php settings_fields(self::GROUP); ?>
          <table class="form-table">
            <tr><th><label for="sslead-widget">Elementor contact widget ID</label></th><td><input id="sslead-widget" name="<?php echo esc_attr(self::OPTION); ?>[widget]" value="<?php echo esc_attr($s['widget']); ?>" maxlength="64"></td></tr>
            <tr><th><label for="sslead-path">Reviewed page path</label></th><td><input id="sslead-path" name="<?php echo esc_attr(self::OPTION); ?>[path]" value="<?php echo esc_attr($s['path']); ?>"></td></tr>
            <tr><th><label for="sslead-ga">Existing GA4 Measurement ID</label></th><td><input id="sslead-ga" name="<?php echo esc_attr(self::OPTION); ?>[measurement_id]" value="<?php echo esc_attr($s['measurement_id']); ?>" maxlength="22"></td></tr>
            <tr><th>Enable live measurement</th><td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[enabled]" value="1" <?php checked(1,$s['enabled']); ?>> I verified this specific form and consent behavior.</label></td></tr>
          <tr><th>Enable free audit conversion</th><td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[audit_enabled]" value="1" <?php checked(1,$s['audit_enabled']); ?>> I verified a newly saved audit lead and consent-gated analytics.</label></td></tr>
          <tr><th><label for="sslead-meta">Existing Meta Pixel ID</label></th><td><input id="sslead-meta" name="<?php echo esc_attr(self::OPTION); ?>[meta_pixel_id]" value="<?php echo esc_attr($s['meta_pixel_id']); ?>" maxlength="24" inputmode="numeric"></td></tr>
          <tr><th>Enable Meta audit conversion</th><td><label><input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[meta_audit_enabled]" value="1" <?php checked(1,$s['meta_audit_enabled']); ?>> I verified the existing pixel, marketing consent, no competing automatic lead event, and cleared the audit receipt URL from outbound events.</label><p>Disabled by default. Does not install a second pixel, read form values, or send without marketing consent.</p></td></tr>
          </table><?php submit_button(); ?></form></div><?php
    }
    static function boot(){
        add_action('admin_init',function(){register_setting(self::GROUP,self::OPTION,array('sanitize_callback'=>array(__CLASS__,'sanitize'),'show_in_rest'=>false));});
        add_action('admin_menu',function(){add_options_page('SparkSprint Contact Conversion','SparkSprint Contact Conversion','manage_options','sparksprint-contact-conversion',array(__CLASS__,'admin'));});
        add_action('wp_enqueue_scripts',array(__CLASS__,'assets'),101);
    }
}
SparkSprint_Elementor_Leads::boot();
