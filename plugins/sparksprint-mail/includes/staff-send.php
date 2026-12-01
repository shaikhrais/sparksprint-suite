<?php
/** Independent, opt-in, manually confirmed staff mailbox SMTP. */
defined('ABSPATH') || exit;
final class SparkSprint_Staff_Mail_Send {
    public static function boot() {
        add_action('admin_post_ss_staff_mail_preview',array(__CLASS__,'preview'));
        add_action('admin_post_ss_staff_mail_send',array(__CLASS__,'send'));
        add_action('admin_post_ss_staff_mail_discard',array(__CLASS__,'discard'));
    }
    public static function ready($address) {
        return SparkSprint_Mailboxes::can_access_address(get_current_user_id(),$address)
            && SparkSprint_Mailboxes::inbox_ready($address)
            && ((class_exists('SparkSprint_Hostinger_Mail_API')&&SparkSprint_Hostinger_Mail_API::staff_send_enabled($address)) || (defined('SPARKSPRINT_MAIL_ENABLE_STAFF_SEND') && SPARKSPRINT_MAIL_ENABLE_STAFF_SEND===true
            && defined('SPARKSPRINT_MAIL_STAFF_SMTP_PASSWORDS') && is_array(SPARKSPRINT_MAIL_STAFF_SMTP_PASSWORDS)
            && isset(SPARKSPRINT_MAIL_STAFF_SMTP_PASSWORDS[$address])
            && is_string(SPARKSPRINT_MAIL_STAFF_SMTP_PASSWORDS[$address]) && SPARKSPRINT_MAIL_STAFF_SMTP_PASSWORDS[$address]!==''));
    }
    private static function input($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : ''; }
    private static function guard($nonce) {
        if (!SparkSprint_Mailboxes::staff(get_current_user_id())) wp_die('Access denied.','',array('response'=>403));
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('POST required.','',array('response'=>405));
        check_admin_referer($nonce);
    }
    private static function key() { return 'ss_staff_mail_preview_'.get_current_user_id(); }
    private static function draft() {
        $d=get_option(self::key(),false);
        if (!is_array($d) || !isset($d['expires'],$d['token'],$d['from'],$d['to'],$d['subject'],$d['body'],$d['reference'])) return false;
        if ($d['expires']<time() || !self::ready($d['from'])) { self::consume($d); return false; }
        return $d;
    }
    private static function consume($d) {
        global $wpdb;
        $key=self::key();
        $n=$wpdb->delete($wpdb->options,array('option_name'=>$key,'option_value'=>maybe_serialize($d)),array('%s','%s'));
        wp_cache_delete($key,'options'); wp_cache_delete('notoptions','options'); wp_cache_delete('alloptions','options');
        return $n===1;
    }
    private static function back($status) {
        wp_safe_redirect(add_query_arg(array('ss_staff_mail_result'=>$status),SparkSprint_Mailboxes::workspace_url()),303); exit;
    }
    private static function allowed_reference($ref) {
        return class_exists('SparkSprint_Notifications') && is_callable(array('SparkSprint_Notifications','blocked')) && !SparkSprint_Notifications::blocked($ref,'email');
    }
    public static function preview() {
        self::guard('ss_staff_mail_preview');
        $from=SparkSprint_Mailboxes::normalize(self::input('from'));
        $to=SparkSprint_Mail::address(trim(self::input('to')));
        $subject=SparkSprint_Mail::clean_subject(self::input('subject'));
        $body=SparkSprint_Mail::clean_body(self::input('body'));
        $ref=SparkSprint_Mail::reference(trim(self::input('reference')));
        if (!$from || !self::ready($from) || !$to || !$subject || trim($body)==='' || !$ref || !self::allowed_reference($ref)) self::back('blocked');
        $d=array('from'=>$from,'to'=>$to,'subject'=>$subject,'body'=>$body,'reference'=>$ref,'expires'=>time()+900,'token'=>bin2hex(random_bytes(16)));
        $kind=self::input('source_kind');
        if($kind!==''){
            $raw=self::input('source_uid');
            if(!preg_match('/^[1-9][0-9]{0,9}$/D',$raw))self::back('blocked');
            $source=array('kind'=>$kind,'folder'=>self::input('source_folder'),'uid'=>(int)$raw,'hash'=>self::input('source_hash'));
            if(!SparkSprint_Hostinger_Mail_API::threaded_source($from,$source,$to))self::back('blocked');
            $d['source']=$source;
        }
        self::back(update_option(self::key(),$d,false)?'preview':'blocked');
    }
    public static function discard() {
        self::guard('ss_staff_mail_discard');
        $d=get_option(self::key(),false);
        if (is_array($d) && isset($d['token']) && is_string($d['token']) && hash_equals($d['token'],self::input('token'))) self::consume($d);
        self::back('discarded');
    }
    public static function send() {
        $token=self::input('token');
        if (!preg_match('/^[a-f0-9]{32}$/D',$token)) wp_die('Invalid confirmation.','',array('response'=>400));
        self::guard('ss_staff_mail_send_'.$token);
        $d=self::draft();
        if (!$d || !hash_equals($d['token'],$token) || self::input('confirm')!=='1' || !self::allowed_reference($d['reference']) || !self::consume($d)) self::back('blocked');
        if (!self::ready($d['from']) || !self::allowed_reference($d['reference'])) self::back('blocked');
        self::back(self::deliver($d)?'accepted':'uncertain');
    }
    private static function deliver($d) {
        if (!self::ready($d['from'])) return false;
        if(SparkSprint_Hostinger_Mail_API::staff_send_enabled($d['from'])) return SparkSprint_Hostinger_Mail_API::send_staff($d);
        if(isset($d['source']))return false;
        $base=ABSPATH.WPINC.'/PHPMailer/';
        foreach (array('Exception.php','PHPMailer.php','SMTP.php') as $f) {
            if (!is_readable($base.$f)) return false;
            require_once $base.$f;
        }
        try {
            $m=new \PHPMailer\PHPMailer\PHPMailer(true);
            $m->isSMTP(); $m->Host=SparkSprint_Mail::SMTP; $m->Port=465; $m->SMTPSecure='ssl';
            $m->SMTPAuth=true; $m->Username=$d['from']; $m->Password=SPARKSPRINT_MAIL_STAFF_SMTP_PASSWORDS[$d['from']];
            $m->SMTPDebug=0; $m->Timeout=10;
            $m->SMTPOptions=array('ssl'=>array('verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false));
            $m->CharSet='UTF-8'; $m->setFrom($d['from']); $m->addAddress($d['to']);
            $m->isHTML(false); $m->Subject=$d['subject']; $m->Body=$d['body'];
            return $m->send()===true;
        } catch (Throwable $e) { return false; }
    }
    public static function render($address) {
        if (!self::ready($address)) { echo '<p>Staff sending not configured.</p>'; return; }
        $status=isset($_GET['ss_staff_mail_result']) && is_string($_GET['ss_staff_mail_result']) ? $_GET['ss_staff_mail_result'] : '';
        $messages=array('preview'=>'Preview saved; not sent.','blocked'=>'Request blocked or expired; no message sent.','accepted'=>'Provider accepted the message; delivery not verified.','uncertain'=>'Result uncertain. Check provider before manually retrying.','discarded'=>'Preview discarded.');
        if(isset($messages[$status])) echo '<p role="status">'.esc_html($messages[$status]).'</p>';
        $d=self::draft();
        if($d && $d['from']===$address) {
            echo '<section><h4>Confirm exact message</h4><p>From: '.esc_html($address).'<br>To: '.esc_html($d['to']).'<br>Subject: '.esc_html($d['subject']).'</p><pre style="white-space:pre-wrap">'.esc_html($d['body']).'</pre><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_staff_mail_send"><input type="hidden" name="token" value="'.esc_attr($d['token']).'">';
            wp_nonce_field('ss_staff_mail_send_'.$d['token']);
            echo '<label><input type="checkbox" required name="confirm" value="1">I checked consent and suppression records and authorize this exact email.</label><button type="submit">Confirm &amp; send</button></form><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_staff_mail_discard"><input type="hidden" name="token" value="'.esc_attr($d['token']).'">';
            wp_nonce_field('ss_staff_mail_discard'); echo '<button type="submit">Discard</button></form></section>';
        }
        echo '<details data-ss-mail-compose><summary>Compose from '.esc_html($address).'</summary><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_staff_mail_preview"><input type="hidden" name="from" value="'.esc_attr($address).'">';
        wp_nonce_field('ss_staff_mail_preview');
        echo '<input type="hidden" name="source_kind" value=""><input type="hidden" name="source_folder" value=""><input type="hidden" name="source_uid" value=""><input type="hidden" name="source_hash" value="">';
        echo '<p><label>Business reference <input name="reference" required maxlength="80"></label></p><p><label>To <input name="to" type="email" required></label></p><p><label>Subject <input name="subject" required maxlength="250"></label></p><p><label>Message <textarea name="body" required rows="8" maxlength="65536"></textarea></label></p><div class="ss-mail-sendbar"><span>Review before sending.</span><button type="submit">Send…</button></div></form></details>';
    }
}
