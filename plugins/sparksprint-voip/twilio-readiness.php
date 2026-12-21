<?php
/** Read-only Twilio connectivity check. No calls, messages or account mutations. */
defined('ABSPATH') || exit;
final class SparkSprint_Twilio_Readiness {
    const STATUS='ss_twilio_readiness_v1';
    const DESIGNATED='ss_twilio_designated_number_v1';
    static function boot() {
        add_action('admin_post_ss_twilio_probe',[__CLASS__,'probe']);
        add_action('admin_post_ss_twilio_designate',[__CLASS__,'designate']);
    }
    static function config() {
        $value=static function($key){
            $v=defined($key)?constant($key):getenv($key);
            return is_string($v)?trim($v):'';
        };
        $account=$value('SS_TWILIO_ACCOUNT_SID');
        $key=$value('SS_TWILIO_API_KEY');
        $secret=$value('SS_TWILIO_API_SECRET');
        $number=$value('SS_TWILIO_PHONE_NUMBER');
        if(!preg_match('/^AC[a-fA-F0-9]{32}$/D',$account) || !preg_match('/^SK[a-fA-F0-9]{32}$/D',$key) ||
           strlen($secret)<20 || strlen($secret)>128 || !preg_match('/^\+[1-9][0-9]{7,14}$/D',$number)) return null;
        return [$account,$key,$secret,$number];
    }
    static function designated() {
        $saved=get_option(self::DESIGNATED,[]);
        $number=is_array($saved)?($saved['number']??''):'';
        return is_string($number)&&preg_match('/^\+[1-9][0-9]{7,14}$/D',$number)?$number:'';
    }
    static function designate() {
        if(!current_user_can('manage_options')||($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('Access denied','',['response'=>403]);
        check_admin_referer('ss_twilio_designate');
        $number=isset($_POST['number'])&&is_string($_POST['number'])?trim(wp_unslash($_POST['number'])):'';
        if(!preg_match('/^\+[1-9][0-9]{7,14}$/D',$number)||($_POST['confirm']??'')!=='1')wp_die('Confirm a valid owned number.','',['response'=>400]);
        update_option(self::DESIGNATED,['number'=>$number,'saved_at'=>gmdate('c'),'saved_by'=>get_current_user_id()],false);
        delete_option(self::STATUS); // Previous result cannot verify a different designated number.
        wp_safe_redirect(admin_url('admin.php?page=ss-voip'),303);exit;
    }
    static function check() {
        if(!current_user_can('manage_options'))return ['state'=>'unavailable'];
        $c=self::config();
        if(!$c)return ['state'=>'not_configured'];
        [$account,$key,$secret,$number]=$c;
        $designated=self::designated();
        if($designated!==''&&$designated!==$number)return ['state'=>'designated_mismatch'];
        $url='https://api.twilio.com/2010-04-01/Accounts/'.$account.'/IncomingPhoneNumbers.json?'.http_build_query(['PhoneNumber'=>$number,'PageSize'=>20],'','&',PHP_QUERY_RFC3986);
        $r=wp_safe_remote_get($url,['timeout'=>10,'redirection'=>0,'sslverify'=>true,'headers'=>['Authorization'=>'Basic '.base64_encode($key.':'.$secret),'Accept'=>'application/json']]);
        if(is_wp_error($r))return ['state'=>'unavailable'];
        $code=wp_remote_retrieve_response_code($r);
        if($code!==200)return ['state'=>in_array($code,[401,403],true)?'authorization_failed':'unavailable'];
        $data=json_decode(wp_remote_retrieve_body($r),true);
        if(!is_array($data)||!isset($data['incoming_phone_numbers'])||!is_array($data['incoming_phone_numbers']))return ['state'=>'unavailable'];
        foreach($data['incoming_phone_numbers'] as $n){
            if(!is_array($n)||($n['phone_number']??'')!==$number||($n['account_sid']??'')!==$account)continue;
            $cap=$n['capabilities']??[];
            return ['state'=>'verified_number','voice'=>($cap['voice']??false)===true,'sms'=>($cap['sms']??false)===true,'mms'=>($cap['mms']??false)===true];
        }
        return ['state'=>'number_not_found'];
    }
    static function probe() {
        if(!current_user_can('manage_options')||($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('Access denied','',['response'=>403]);
        check_admin_referer('ss_twilio_probe');
        $result=self::check();
        $result['checked_at']=gmdate('c');
        update_option(self::STATUS,$result,false);
        wp_safe_redirect(admin_url('admin.php?page=ss-voip'),303);exit;
    }
    static function render() {
        if(!current_user_can('manage_options'))return;
        $last=get_option(self::STATUS,[]);
        $labels=['not_configured'=>'Secure configuration missing','authorization_failed'=>'Twilio authorization failed','unavailable'=>'Unable to verify','number_not_found'=>'Configured number not found','designated_mismatch'=>'Server-configured number does not match the designated number','verified_number'=>'Twilio number verified (read-only)'];
        $designated=self::designated();
        echo '<h2>Twilio connection verification</h2><p>Designated outbound number: <strong>'.esc_html($designated!==''?$designated:'Not selected').'</strong>. Selection does not change provider routing or enable calling.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_twilio_designate">';
        wp_nonce_field('ss_twilio_designate');
        echo '<label>Owned Twilio number <input type="tel" name="number" required maxlength="16" placeholder="+1..." value="'.esc_attr($designated).'"></label><label><input type="checkbox" name="confirm" value="1" required> This is the owner-selected existing Twilio number.</label>';submit_button('Save designated number','secondary');echo '</form><p>Configure the server-side account SID, restricted or standard API key and secret, and owned number. Never paste secrets into WordPress forms or logs. This check cannot place calls or send messages.</p>';
        echo '<p>Last check: '.esc_html($labels[$last['state']??'']??'Not checked').'</p>';
        if(($last['state']??'')==='verified_number')echo '<p>Voice: '.(!empty($last['voice'])?'Supported':'Not supported').' · SMS: '.(!empty($last['sms'])?'Supported':'Not supported').' · MMS: '.(!empty($last['mms'])?'Supported':'Not supported').'</p>';
        if(!empty($last['checked_at']))echo '<p>Checked UTC: '.esc_html($last['checked_at']).'</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_twilio_probe">';
        wp_nonce_field('ss_twilio_probe');submit_button('Check Twilio number (read-only)');echo '</form>';
    }
}
SparkSprint_Twilio_Readiness::boot();
