<?php
/** Separate private newsletter subscription register. No email dispatch, imports, or automatic enrollment. */
defined('ABSPATH') || exit;
final class SparkSprint_Newsletter {
    const SCHEMA='ss_newsletter_schema_v1';
    const VERSION='2026-12-01-v1';
    const CONSENT='I agree to receive the monthly Spark Sprint Media Inc. newsletter by email. I may unsubscribe at any time.';
    const SOURCES=['footer'=>'Website footer','article'=>'Article newsletter'];
    static function boot(){
        add_action('elementor_pro/forms/actions/register',[__CLASS__,'register']);
        add_action('admin_post_ss_newsletter_setup',[__CLASS__,'setup']);
        add_action('admin_post_ss_newsletter_suppress',[__CLASS__,'suppress']);
        add_action('admin_post_ss_newsletter_unsubscribe',[__CLASS__,'unsubscribe']);
        add_action('admin_post_nopriv_ss_newsletter_unsubscribe',[__CLASS__,'unsubscribe']);
    }
    static function table(){global $wpdb;return $wpdb->prefix.'ss_newsletter_subscribers';}
    static function ready(){return get_option(self::SCHEMA)==='1'&&!is_multisite();}
    static function install(){
        if(is_multisite())return false;
        global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $t=self::table();$charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $t (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            email varchar(254) NOT NULL,
            email_key char(64) NOT NULL,
            source varchar(20) NOT NULL,
            consent_version varchar(40) NOT NULL,
            consent_at datetime NOT NULL,
            withdrawn_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY email_key (email_key)
        ) $charset;");
        $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t)));
        if($exists!==$t||$wpdb->last_error!=='')return false;
        $cols=$wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i',$t));
        if(!is_array($cols)||array_diff(['id','email','email_key','source','consent_version','consent_at','withdrawn_at'],$cols))return false;
        $idx=$wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i',$t),ARRAY_A);
        if(!is_array($idx)||!array_filter($idx,static function($i){return ($i['Key_name']??'')==='email_key'&&(int)($i['Non_unique']??1)===0&&($i['Column_name']??'')==='email_key';}))return false;
        update_option(self::SCHEMA,'1',false);return self::ready();
    }
    static function guard($action){
        if(!current_user_can('manage_options')||is_multisite()||($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('Access denied','',['response'=>403]);
        check_admin_referer($action);
    }
    static function back($result){wp_safe_redirect(add_query_arg(['page'=>'ss-email-automation','workspace'=>'newsletter','result'=>$result],admin_url('admin.php')),303);exit;}
    static function setup(){self::guard('ss_newsletter_setup');self::back(($_POST['confirm']??'')==='1'&&self::install()?'ready':'failed');}
    static function email($fields){
        if(!is_array($fields)||count($fields)>6)return '';
        $email='';$seen=0;$consent=false;
        foreach($fields as $id=>$field){
            if(!is_array($field))return '';
            $type=$field['type']??'';$value=$field['value']??null;
            if($id==='ss_newsletter_consent'&&$type==='checkbox'&&($value==='1'||$value===['1']))$consent=true;
            elseif($type==='email'){
                $seen++;if(!is_string($value))return '';
                $email=strtolower(trim($value));if(strlen($email)>254||is_email($email)!==$email)return '';
            }
        }
        return $consent&&$seen===1?$email:'';
    }
    static function record($source,$fields){
        if(!self::ready()||!isset(self::SOURCES[$source])||!($email=self::email($fields)))return false;
        $ip=$_SERVER['REMOTE_ADDR']??'';if(!is_string($ip)||!filter_var($ip,FILTER_VALIDATE_IP))$ip='unknown';
        $rate='ss_newsletter_'.substr(hash_hmac('sha256',$ip,wp_salt('nonce')),0,32);
        $n=(int)get_transient($rate);if($n>=10||!set_transient($rate,$n+1,600))return false;
        global $wpdb;$t=self::table();$key=hash('sha256',$email);
        $sql=$wpdb->prepare('SELECT id FROM %i WHERE email_key=%s',$t,$key);
        if($wpdb->get_var($sql))return true; // never overwrite existing consent or lift withdrawal
        $old=$wpdb->suppress_errors(true);
        $ok=$wpdb->insert($t,['email'=>$email,'email_key'=>$key,'source'=>$source,'consent_version'=>self::VERSION,'consent_at'=>current_time('mysql',true)]);
        $wpdb->suppress_errors($old);
        return $ok!==false||(bool)$wpdb->get_var($sql);
    }
    static function suppress(){
        self::guard('ss_newsletter_suppress');
        $id=isset($_POST['subscriber'])&&is_string($_POST['subscriber'])&&preg_match('/^[1-9][0-9]{0,17}$/D',$_POST['subscriber'])?(int)$_POST['subscriber']:0;
        if(!$id||!self::ready()||($_POST['confirm']??'')!=='1')self::back('failed');
        global $wpdb;$t=self::table();$ok=$wpdb->query($wpdb->prepare('UPDATE %i SET withdrawn_at=%s WHERE id=%d AND withdrawn_at IS NULL',$t,current_time('mysql',true),$id));
        self::back($ok===false?'failed':'withdrawn');
    }
    // Opaque, subscriber-specific links; no email address is exposed and GET never changes consent.
    static function unsubscribe_token($id,$key){
        $id=(int)$id;
        if($id<1||!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))return '';
        return $id.'.'.hash_hmac('sha256','ss-newsletter-unsubscribe-v1|'.$id.'|'.$key,wp_salt('auth'));
    }
    static function unsubscribe_row($token){
        if(!self::ready()||!is_string($token)||!preg_match('/^([1-9][0-9]{0,17})\.([a-f0-9]{64})$/D',$token,$m))return null;
        global $wpdb;$t=self::table();
        $row=$wpdb->get_row($wpdb->prepare('SELECT id,email_key FROM %i WHERE id=%d',$t,(int)$m[1]),ARRAY_A);
        return is_array($row)&&hash_equals(self::unsubscribe_token($row['id'],$row['email_key']),$token)?$row:null;
    }
    static function unsubscribe_record($token){
        $row=self::unsubscribe_row($token);
        if(!$row)return false;
        global $wpdb;$t=self::table();
        return $wpdb->query($wpdb->prepare('UPDATE %i SET withdrawn_at=%s WHERE id=%d AND withdrawn_at IS NULL',$t,current_time('mysql',true),(int)$row['id']))!==false;
    }
    static function unsubscribe(){
        nocache_headers();header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');header('X-Content-Type-Options: nosniff');
        $method=$_SERVER['REQUEST_METHOD']??'';
        if(!in_array($method,['GET','POST'],true))wp_die('Method not allowed','',['response'=>405]);
        $src=$method==='POST'?$_POST:$_GET;
        $token=isset($src['token'])&&is_string($src['token'])?wp_unslash($src['token']):'';
        if($method==='POST'){
            $ok=($src['confirm']??'')==='1'&&self::unsubscribe_record($token);
            wp_die($ok?'Your newsletter unsubscribe request has been recorded.':'This unsubscribe link could not be validated. Contact Spark Sprint Media Inc. for assistance.','Newsletter preferences',['response'=>$ok?200:400]);
        }
        // Email scanners may follow links. Only an explicit confirmation POST suppresses.
        $valid=self::unsubscribe_row($token);
        if(!$valid)wp_die('This unsubscribe link could not be validated. Contact Spark Sprint Media Inc. for assistance.','Newsletter preferences',['response'=>400]);
        $html='<h1>Unsubscribe from the SparkSprint newsletter</h1><p>Confirm below to stop newsletter messages. This does not change your existing service or enquiry records.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_newsletter_unsubscribe"><input type="hidden" name="token" value="'.esc_attr($token).'"><button type="submit" name="confirm" value="1">Confirm unsubscribe</button></form>';
        wp_die($html,'Newsletter preferences',['response'=>200]);
    }
    static function register($r){
        if(!class_exists('\\ElementorPro\\Modules\\Forms\\Classes\\Action_Base'))return;
        require_once __DIR__.'/newsletter-action.php';$r->register(new SparkSprint_Newsletter_Action());
    }
    static function screen(){
        if(!current_user_can('manage_options'))wp_die('Access denied','',['response'=>403]);nocache_headers();
        echo '<div class="wrap ss-ea"><h1>Newsletter subscribers</h1>';SparkSprint_Email_Marketing_Workspace::nav('newsletter');
        echo '<p>Separate from sales enquiries. Only new opt-ins using the explicit newsletter form action are recorded. Old Elementor records are not imported. No email is sent; sending awaits verified identity, unsubscribe and consent review.</p>';
        if(!self::ready()){
            echo '<p>Subscription storage is not initialized.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_newsletter_setup">';wp_nonce_field('ss_newsletter_setup');
            echo '<label><input type="checkbox" required name="confirm" value="1"> Initialize private newsletter storage</label> <button type="submit" class="button button-primary">Initialize subscribers</button></form>';
        }else{
            global $wpdb;$t=self::table();
            $total=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',$t));$withdrawn=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE withdrawn_at IS NOT NULL',$t));
            $rows=$wpdb->get_results($wpdb->prepare('SELECT id,email,email_key,source,consent_at,consent_version,withdrawn_at FROM %i ORDER BY id DESC LIMIT 200',$t),ARRAY_A);
            echo '<p><strong>Recorded:</strong> '.esc_html($total).' · <strong>Withdrawn:</strong> '.esc_html($withdrawn).' · Showing latest 200 (not a send list).</p><table class="widefat striped"><thead><tr><th>Email</th><th>Source</th><th>Consent UTC / version</th><th>Status</th><th>Action</th></tr></thead><tbody>';
            foreach((array)$rows as $row){
                echo '<tr><td>'.esc_html($row['email']).'</td><td>'.esc_html(self::SOURCES[$row['source']]??'Unknown').'</td><td>'.esc_html($row['consent_at'].' / '.$row['consent_version']).'</td><td>'.esc_html($row['withdrawn_at']?'Withdrawn '.$row['withdrawn_at']:'Recorded (not verified for sending)').'</td><td>';
                if(!$row['withdrawn_at']){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_newsletter_suppress"><input type="hidden" name="subscriber" value="'.(int)$row['id'].'">';wp_nonce_field('ss_newsletter_suppress');echo '<label><input type="checkbox" name="confirm" value="1" required> Record withdrawal</label> <button class="button">Suppress</button></form>';}
                $link=add_query_arg(['action'=>'ss_newsletter_unsubscribe','token'=>self::unsubscribe_token($row['id'],$row['email_key'])],admin_url('admin-post.php'));echo '<a class="button" href="'.esc_url($link).'" rel="noreferrer noopener" target="_blank">Unsubscribe link (private preview)</a>';echo '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '<section><h2>First issue draft — SparkSprint Business Growth Tips</h2><p><strong>Subject:</strong> 3 simple ways to improve your business website</p><p>Check your mobile layout, make the contact button easy to find, and review page speed. Request a free website audit if you want a practical improvement plan.</p><p>Draft only. Add verified mailing/contact information and tested unsubscribe before sending.</p><h3>Setup instructions</h3><p>For the newsletter forms, use an unchecked required Checkbox field ID <code>ss_newsletter_consent</code>, option <code>'.esc_html(self::CONSENT.'|1').'</code>. Identify the sender and provide verified contact details and privacy information beside the form; use the existing notification and Collect Submissions actions as well.</p></section></div>';
    }
}
