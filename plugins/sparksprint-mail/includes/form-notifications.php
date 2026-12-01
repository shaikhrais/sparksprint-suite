<?php
/** Elementor-specific, opt-in site owner notification. No generic wp_mail interception. */
defined('ABSPATH') || exit;
final class SparkSprint_Form_Notifications {
    const KINDS=['footer'=>'Footer newsletter','article'=>'Article newsletter','contact'=>'Contact page','enquiry'=>'Enquiry popup'];
    private static $dispatching=false;
    static function dispatching(){return self::$dispatching===true;}
    static function boot(){add_action('elementor_pro/forms/actions/register',[__CLASS__,'register']);}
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
    static function send($kind,$fields){
        $body=self::body($kind,$fields);if(!$body||self::$dispatching||!self::allow_once($kind))return false;
        self::$dispatching=true;
        try{return SparkSprint_Hostinger_Mail_API::send_form_notice($kind,$body);}
        finally{self::$dispatching=false;}
    }
}
