<?php
/** Elementor-specific, opt-in site owner notification. No generic wp_mail interception. */
defined('ABSPATH') || exit;
final class SparkSprint_Form_Notifications {
    const KINDS=['footer'=>'Footer newsletter','article'=>'Article newsletter','contact'=>'Contact page','enquiry'=>'Enquiry popup'];
    private static $dispatching=false;
    static function dispatching(){return self::$dispatching===true;}
    const OPTION='ss_form_notification_recipient_v1';
    static function boot(){add_action('elementor_pro/forms/actions/register',[__CLASS__,'register']);add_action('admin_post_ss_form_notification_settings',[__CLASS__,'settings_action']);add_action('sparksprint_shortcode_lead_notice',[__CLASS__,'shortcode_notice']);}
    static function recipient(){return SparkSprint_Mail::address(get_option(self::OPTION,''));}
    static function settings_action(){
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_options'))wp_die('Access denied.','',['response'=>403]);
        check_admin_referer('ss_form_notification_settings');
        $raw=isset($_POST['recipient'])&&is_string($_POST['recipient'])?trim(wp_unslash($_POST['recipient'])):'';
        $recipient=SparkSprint_Mail::address($raw);
        if(isset($_POST['disable'])&&$_POST['disable']==='1')delete_option(self::OPTION);
        elseif($recipient&&isset($_POST['confirm'])&&$_POST['confirm']==='1')update_option(self::OPTION,$recipient,false);
        wp_safe_redirect(add_query_arg('page',SparkSprint_Mail::PAGE,admin_url('admin.php')).'#ss-mail-configuration',303);exit;
    }
    static function settings(){
        if(!current_user_can('manage_options'))return;
        $to=self::recipient();
        echo '<section><h3>Website form notifications</h3><p>Fixed sender: info@sparksprint.ca. Site form notifications only. Current recipient: '.esc_html($to?:'Not configured').'</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_form_notification_settings">';wp_nonce_field('ss_form_notification_settings');
        echo '<label>Owner notification email <input type="email" name="recipient" value="'.esc_attr($to).'" required></label> <label><input type="checkbox" name="confirm" value="1" required> I confirm this internal recipient.</label> <button type="submit" class="button">Save recipient</button></form><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_form_notification_settings"><input type="hidden" name="disable" value="1">';wp_nonce_field('ss_form_notification_settings');echo '<button type="submit" class="button">Disable form notifications</button></form></section>';
    }
    static function register($registrar){
        if(!class_exists('\\ElementorPro\\Modules\\Forms\\Classes\\Action_Base'))return;
        require_once __DIR__.'/elementor-form-action.php';
        $registrar->register(new SparkSprint_Elementor_Form_Action());
    }
    /** Only expected form fields, never use visitor input as the outgoing recipient. */
    static function body($kind,$fields){
        if(!isset(self::KINDS[$kind])||!is_array($fields)||count($fields)>12)return '';
        $newsletter=in_array($kind,['footer','article'],true);$emails=0;$lines=[];
        foreach($fields as $field){
            if(!is_array($field))return '';
            $type=$field['type']??'';$value=$field['value']??null;
            if(!in_array($type,['text','email','tel','textarea'],true))continue;
            if(!is_string($value)||strlen($value)>8000)return '';
            if($type==='email'){
                $value=SparkSprint_Mail::address(trim($value));if(!$value)return '';
                $emails++;$label='Email';
            }elseif($newsletter)continue;
            else{$label=$type==='tel'?'Phone':($type==='textarea'?'Message':'Name');$value=sanitize_textarea_field($value);}
            if($value!=='')$lines[]=$label.': '.$value;
        }
        if($emails!==1||(!$newsletter&&count($lines)<2))return '';
        return "SparkSprint website — ".self::KINDS[$kind]."\n\n".implode("\n",$lines)."\n\nStored submission: review Elementor Submissions.";
    }
    /** Bounded, no automatic retries; shared transient caps discourage public form notification abuse. */
    static function allow_once($kind){
        if(!isset(self::KINDS[$kind]))return false;
        $ip=$_SERVER['REMOTE_ADDR']??'';if(!is_string($ip)||!filter_var($ip,FILTER_VALIDATE_IP))$ip='unknown';
        $key='ss_form_rate_'.substr(hash_hmac('sha256',$kind.'|'.$ip,wp_salt('nonce')),0,40);
        $global='ss_form_rate_'.$kind;
        $a=(int)get_transient($key);$b=(int)get_transient($global);
        if($a>=5||$b>=40)return false;
        return set_transient($key,$a+1,600)&&set_transient($global,$b+1,600);
    }
    /** Only the existing shortcode's successful newly stored CRM lead triggers this fixed internal notice. */
    static function shortcode_notice($kind){
        if($kind!=='website_inquiry'||self::$dispatching||!self::allow_once('contact'))return;
        self::$dispatching=true;
        try{SparkSprint_Hostinger_Mail_API::send_form_notice('contact',"New website inquiry saved in SparkSprint CRM. Review the private Lead management workspace. No visitor data is included in this notification.");}
        finally{self::$dispatching=false;}
    }
    static function send($kind,$fields){
        $body=self::body($kind,$fields);if(!$body||self::$dispatching||!self::allow_once($kind))return false;
        self::$dispatching=true;
        try{return SparkSprint_Hostinger_Mail_API::send_form_notice($kind,$body);}
        finally{self::$dispatching=false;}
    }
}
