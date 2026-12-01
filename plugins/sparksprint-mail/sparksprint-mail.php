<?php
/**
 * Plugin Name: SparkSprint Mail
 * Description: Private Hostinger mailbox workspace, staff assignment registry, scoped Inbox/Sent and independently enabled manual staff sending.
 * Version: 0.2.8
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/includes/mailboxes.php';
require_once __DIR__.'/includes/provider-vault.php';
require_once __DIR__.'/includes/hostinger-api.php';
require_once __DIR__.'/includes/mail-tasks.php';
require_once __DIR__.'/includes/staff-send.php';
require_once __DIR__.'/includes/form-notifications.php';
final class SparkSprint_Mail {
    const PAGE = 'ss-mail';
    const IMAP = '{imap.hostinger.com:993/imap/ssl/validate-cert}';
    const SMTP = 'smtp.hostinger.com';
    const PREVIEW_TTL = 900;
    const MAX_BODY = 65536;
    const MAX_FETCH = 131072;
    public static function boot() {
        SparkSprint_Mailboxes::boot();
        SparkSprint_Hostinger_Mail_API::boot();
        SparkSprint_Mail_Tasks::boot();
        SparkSprint_Staff_Mail_Send::boot();
        SparkSprint_Form_Notifications::boot();
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_ss_mail_preview',array(__CLASS__,'preview'));
        add_action('admin_post_ss_mail_send',array(__CLASS__,'send'));
        add_action('admin_post_ss_mail_discard',array(__CLASS__,'discard'));
    }
    public static function menu() {
        add_menu_page('SparkSprint Mail','Mail','manage_options',self::PAGE,array(__CLASS__,'screen'),'dashicons-email',65);
    }
    private static function guard($action) {
        if (!current_user_can('manage_options')) wp_die('Access denied.','',array('response'=>403));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.','',array('response'=>405));
        check_admin_referer($action);
    }
    private static function input($key) {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }
    public static function address($value) {
        return is_string($value) && strlen($value)<=254 && !preg_match('/[\r\n\x00,;]/',$value) && is_email($value) === $value ? $value : '';
    }
    public static function clean_subject($value) {
        if (!is_string($value) || strlen($value)>250 || preg_match('/[\x00-\x1F\x7F]/',$value)) return '';
        return trim(wp_check_invalid_utf8($value));
    }
    public static function clean_body($value) {
        if (!is_string($value) || strlen($value)>self::MAX_BODY || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value)) return '';
        return wp_check_invalid_utf8(str_replace(array("\r\n","\r"),"\n",$value));
    }
    public static function reference($value) {
        return is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$value) ? strtolower($value) : '';
    }
    private static function configured() {
        return defined('SPARKSPRINT_MAIL_USER') && defined('SPARKSPRINT_MAIL_PASSWORD') &&
            self::address(SPARKSPRINT_MAIL_USER) !== '' && is_string(SPARKSPRINT_MAIL_PASSWORD) && SPARKSPRINT_MAIL_PASSWORD !== '';
    }
    private static function inbox_enabled() {
        return self::configured() && defined('SPARKSPRINT_MAIL_ENABLE_INBOX') && SPARKSPRINT_MAIL_ENABLE_INBOX === true && function_exists('imap_open');
    }
    private static function send_enabled() {
        return SparkSprint_Hostinger_Mail_API::owner_send_enabled() || self::configured() && SPARKSPRINT_MAIL_USER===SparkSprint_Hostinger_Mail_API::SYSTEM_SENDER && defined('SPARKSPRINT_MAIL_ENABLE_SEND') && SPARKSPRINT_MAIL_ENABLE_SEND === true;
    }
    private static $owner_dispatching=false;
    public static function owner_dispatching(){return self::$owner_dispatching===true;}
    private static function blocked($reference) {
        return class_exists('SparkSprint_Notifications') && is_callable(array('SparkSprint_Notifications','blocked')) &&
            SparkSprint_Notifications::blocked($reference,'email');
    }
    private static function back($result) {
        wp_safe_redirect(add_query_arg(array('page'=>self::PAGE,'result'=>$result),admin_url('admin.php')),303);
        exit;
    }
    private static function draft_key() {
        return 'ss_mail_pending_' . get_current_user_id();
    }
    private static function pending() {
        $draft = get_option(self::draft_key(),false);
        if (!is_array($draft) || empty($draft['token']) || empty($draft['expires']) || $draft['expires'] < time()) {
            if ($draft !== false) delete_option(self::draft_key());
            return false;
        }
        return $draft;
    }
    public static function preview() {
        self::guard('ss_mail_preview');
        $to = self::address(trim(self::input('to')));
        $subject = self::clean_subject(self::input('subject'));
        $body = self::clean_body(self::input('body'));
        $ref = self::reference(trim(self::input('reference')));
        if (!$to || !$subject || trim($body)==='' || !$ref) self::back('invalid');
        if (self::blocked($ref)) self::back('blocked');
        $draft = array('to'=>$to,'subject'=>$subject,'body'=>$body,'reference'=>$ref,'token'=>bin2hex(random_bytes(16)),'expires'=>time()+self::PREVIEW_TTL);
        if (!update_option(self::draft_key(),$draft,false)) self::back('failed');
        self::back('preview');
    }
    // Consume exactly the preview that the administrator confirmed. The SQL compare-and-delete
    // prevents replay and prevents a concurrent edit from substituting or deleting a different draft.
    private static function consume($draft) {
        global $wpdb;
        $key = self::draft_key();
        $deleted = $wpdb->delete($wpdb->options,array('option_name'=>$key,'option_value'=>maybe_serialize($draft)),array('%s','%s'));
        wp_cache_delete($key,'options');
        wp_cache_delete('notoptions','options');
        wp_cache_delete('alloptions','options');
        return $deleted === 1;
    }
    public static function discard() {
        self::guard('ss_mail_discard');
        $draft = self::pending();
        if ($draft && hash_equals($draft['token'],self::input('token'))) self::consume($draft);
        self::back('discarded');
    }
    public static function send() {
        $token = self::input('token');
        if (!preg_match('/^[a-f0-9]{32}$/D',$token)) wp_die('Invalid confirmation.','',array('response'=>400));
        self::guard('ss_mail_send_' . $token);
        $draft = self::pending();
        if (!$draft || !hash_equals($draft['token'],$token) || self::input('confirm')!=='1' || self::input('permission')!=='1') self::back('invalid');
        if (!self::send_enabled()) self::back('not_configured');
        if (self::blocked($draft['reference'])) self::back('blocked');
        if (!self::consume($draft)) self::back('expired');
        // Never send automatically and never retry after an uncertain provider result.
        if(SparkSprint_Hostinger_Mail_API::owner_send_enabled()){
            self::$owner_dispatching=true;
            try{$accepted=SparkSprint_Hostinger_Mail_API::send_owner($draft);}finally{self::$owner_dispatching=false;}
            self::back($accepted?'accepted':'uncertain');
        }
        self::back(self::smtp($draft) ? 'accepted' : 'uncertain');
    }
    private static function smtp($draft) {
        if (!self::send_enabled() || self::address($draft['to'])==='' || self::clean_subject($draft['subject'])!==$draft['subject'] || self::clean_body($draft['body'])!==$draft['body']) return false;
        $base = ABSPATH . WPINC . '/PHPMailer/';
        foreach (array('Exception.php','PHPMailer.php','SMTP.php') as $file) {
            if (!is_readable($base.$file)) return false;
            require_once $base.$file;
        }
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host=self::SMTP;
            $mail->Port=465;
            $mail->SMTPSecure='ssl';
            $mail->SMTPAuth=true;
            $mail->Username=SPARKSPRINT_MAIL_USER;
            $mail->Password=SPARKSPRINT_MAIL_PASSWORD;
            $mail->SMTPDebug=0;
            $mail->Timeout=10;
            $mail->SMTPOptions=array('ssl'=>array('verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false));
            $mail->CharSet='UTF-8';
            $mail->setFrom(SPARKSPRINT_MAIL_USER);
            $mail->addAddress($draft['to']);
            $mail->isHTML(false);
            $mail->Subject=$draft['subject'];
            $mail->Body=$draft['body'];
            return $mail->send()===true;
        } catch (Throwable $e) {
            // Never surface provider errors, credentials or message content.
            return false;
        }
    }
    public static function sent_folder($mailboxes) {
        if (!is_array($mailboxes)) return '';
        $matches=array();
        foreach ($mailboxes as $name) {
            if (!is_string($name) || strpos($name,self::IMAP)!==0) continue;
            $name=substr($name,strlen(self::IMAP));
            if (preg_match('/^(?:INBOX[.\/])?(?:Sent|Sent Items|Sent Messages)$/iD',$name)) $matches[]=$name;
        }
        $matches=array_unique($matches);
        return count($matches)===1 ? reset($matches) : '';
    }
    // Explicit authorized read only; all mailbox connections remain on the fixed TLS Hostinger endpoint.
    private static function mailbox($folder, $callback, $assigned_address = '') {
        if (!in_array($folder,array('inbox','sent'),true)) return false;
        if ($assigned_address === '') {
            if (!current_user_can('manage_options') || !self::inbox_enabled()) return false;
            $username=SPARKSPRINT_MAIL_USER; $password=SPARKSPRINT_MAIL_PASSWORD;
        } else {
            if (!SparkSprint_Mailboxes::can_access_address(get_current_user_id(),$assigned_address) || !SparkSprint_Mailboxes::imap_ready($assigned_address)) return false;
            $username=$assigned_address; $password=SPARKSPRINT_MAIL_ASSIGNED_PASSWORDS[$assigned_address];
        }
        $connection = false;
        try {
            $name='INBOX';
            $connection = @imap_open(self::IMAP . $name,$username,$password,OP_READONLY,1);
            if (!$connection) return false;
            if ($folder==='sent') {
                $name=self::sent_folder(@imap_list($connection,self::IMAP,'*'));
                if (!$name || !@imap_reopen($connection,self::IMAP.$name,OP_READONLY,1)) return false;
            }
            return $callback($connection,$name);
        } catch (Throwable $e) {
            return false;
        } finally {
            if ($connection) {
                @imap_close($connection);
            }
            // Discard protocol diagnostics rather than rendering or logging them.
            if (function_exists('imap_errors')) @imap_errors();
            if (function_exists('imap_alerts')) @imap_alerts();
        }
    }
    private static function header($value) {
        if (!is_string($value)) return '';
        $decoded=function_exists('imap_utf8') ? @imap_utf8(substr($value,0,2048)) : substr($value,0,2048);
        return sanitize_text_field(is_string($decoded) ? $decoded : '');
    }
    public static function plain_part($structure,$path='') {
        if (!is_object($structure)) return null;
        if (strtolower((string)($structure->disposition ?? ''))==='attachment') return null;
        foreach (array('parameters','dparameters') as $field) {
            foreach ((array)($structure->$field ?? array()) as $parameter) {
                if (strtolower((string)($parameter->attribute ?? ''))==='filename' || strtolower((string)($parameter->attribute ?? ''))==='name') return null;
            }
        }
        if ((int)($structure->type ?? -1)===0 && strtolower((string)($structure->subtype ?? ''))==='plain' && isset($structure->bytes) && (int)$structure->bytes>=0 && (int)$structure->bytes<=self::MAX_FETCH) {
            return array('path'=>$path,'encoding'=>(int)($structure->encoding ?? 0),'bytes'=>(int)$structure->bytes);
        }
        // Only descend into multipart containers, not nested attached messages.
        if ((int)($structure->type ?? -1)===1) {
            foreach ((array)($structure->parts ?? array()) as $index=>$part) {
                $found=self::plain_part($part,($path==='' ? '' : $path.'.').($index+1));
                if ($found!==null) return $found;
            }
        }
        return null;
    }
    public static function decode_plain($raw,$encoding) {
        if (!is_string($raw) || strlen($raw)>self::MAX_FETCH) return '';
        if ($encoding===3) {
            $raw=base64_decode($raw,true);
            if ($raw===false) return '';
        } elseif ($encoding===4) {
            $raw=quoted_printable_decode($raw);
        } elseif (!in_array($encoding,array(0,1,2),true)) return '';
        // Conservative UTF-8-only preview; other character encodings are not guessed.
        return self::clean_body($raw);
    }
    private static function message_list($folder,$assigned_address='') {
        return self::mailbox($folder,static function($connection,$folder_name) {
            $count=@imap_num_msg($connection);
            if (!is_int($count)) return false;
            if ($count===0) return array();
            if ($count<0) return false;
            $range=max(1,$count-19).':'.$count;
            $rows=@imap_fetch_overview($connection,$range,0);
            if (!is_array($rows)) return false;
            $out=array();
            foreach (array_reverse($rows) as $row) {
                $uid=(int)($row->uid ?? 0);
                if ($uid<=0) continue;
                $out[]=array('uid'=>$uid,'from'=>self::header($row->from ?? ''),'to'=>self::header($row->to ?? ''),'subject'=>self::header($row->subject ?? ''),'date'=>self::header($row->date ?? ''));
            }
            return $out;
        },$assigned_address);
    }
    private static function message($folder,$uid,$assigned_address='') {
        if (!is_int($uid) || $uid<=0) return false;
        return self::mailbox($folder,static function($connection,$folder_name) use ($uid) {
            $first_status=@imap_status($connection,self::IMAP.$folder_name,SA_UIDVALIDITY);
            $overview=@imap_fetch_overview($connection,(string)$uid,FT_UID);
            if (!is_array($overview) || count($overview)!==1 || (int)($overview[0]->uid ?? 0)!==$uid) return false;
            $row=$overview[0];
            $structure=@imap_fetchstructure($connection,$uid,FT_UID);
            $part=self::plain_part($structure);
            $body='';
            if ($part!==null) {
                $raw=$part['path']==='' ? @imap_body($connection,$uid,FT_UID|FT_PEEK) : @imap_fetchbody($connection,$uid,$part['path'],FT_UID|FT_PEEK);
                $body=self::decode_plain($raw,$part['encoding']);
            }
            $sender='';
            if (isset($row->from) && is_string($row->from) && strlen($row->from)<2048) {
                $addresses=@imap_rfc822_parse_adrlist($row->from,'');
                if (is_array($addresses) && count($addresses)===1 && isset($addresses[0]->mailbox,$addresses[0]->host)) {
                    $sender=self::address($addresses[0]->mailbox.'@'.$addresses[0]->host);
                }
            }
            // UID is stable only within the actual selected folder's UIDVALIDITY epoch.
            $status=@imap_status($connection,self::IMAP.$folder_name,SA_UIDVALIDITY);
            $validity=is_object($status) && is_object($first_status) && isset($status->uidvalidity,$first_status->uidvalidity) && is_int($status->uidvalidity) && $status->uidvalidity>0 && $status->uidvalidity===$first_status->uidvalidity ? $status->uidvalidity : 0;
            return array('uid'=>$uid,'uidvalidity'=>$validity,'from'=>self::header($row->from ?? ''),'to'=>self::header($row->to ?? ''),'subject'=>self::header($row->subject ?? ''),'date'=>self::header($row->date ?? ''),'body'=>$body,'sender'=>$sender);
        },$assigned_address);
    }
    /** Current authenticated staff's assigned mailbox only. No staff send surface. */
    public static function assigned_read($address,$folder,$uid=0) {
        $address=SparkSprint_Mailboxes::normalize($address);
        if (!$address || !in_array($folder,array('inbox','sent'),true) || !is_int($uid) || $uid<0 || !SparkSprint_Mailboxes::can_access_address(get_current_user_id(),$address)) return false;
        // Explicit API configuration takes precedence; never fall back to another mailbox on failure.
        if(SparkSprint_Hostinger_Mail_API::configured($address))
            $result=SparkSprint_Hostinger_Mail_API::read($address,$folder,$uid,true);
        else $result=$uid ? self::message($folder,$uid,$address) : self::message_list($folder,$address);
        return SparkSprint_Mailboxes::can_access_address(get_current_user_id(),$address) ? $result : false;
    }
    private static function read_form($folder,$operation,$label,$uid=0) {
        echo '<form style="display:inline-block;margin:4px" method="post" action="'.esc_url(admin_url('admin.php?page='.self::PAGE)).'"><input type="hidden" name="ss_mail_op" value="'.esc_attr($operation).'"><input type="hidden" name="folder" value="'.esc_attr($folder).'">';
        if ($uid) echo '<input type="hidden" name="uid" value="'.(int)$uid.'">';
        wp_nonce_field('ss_mail_read');
        echo '<button class="button">'.esc_html($label).'</button></form>';
    }
    private static function composer($to='',$subject='',$body='') {
        echo '<h2>Compose plain-text message</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_mail_preview">';
        wp_nonce_field('ss_mail_preview');
        echo '<p><label>Internal business reference <input required name="reference" maxlength="80" pattern="[A-Za-z0-9_-]+"></label> (use the same reference as consent/opt-out records)</p>';
        echo '<p><label>Recipient (one email address) <input required type="email" name="to" maxlength="254" value="'.esc_attr($to).'"></label></p><p><label>Subject <input required name="subject" maxlength="250" value="'.esc_attr($subject).'"></label></p><p><label>Message<br><textarea class="large-text" rows="12" required name="body" maxlength="'.self::MAX_BODY.'">'.esc_textarea($body).'</textarea></label></p>';
        echo '<p>Send opens the final confirmation before any email is transmitted.</p>'; submit_button('Send… (review first)');
        echo '</form>';
    }
    public static function screen() {
        if (!current_user_can('manage_options')) wp_die('Access denied.','',array('response'=>403));
        nocache_headers();
        echo '<div class="wrap ss-mail-owner"><h1>SparkSprint Mail Suite</h1><p>Private administrator-only mailbox. Incoming and Sent mail stay on the provider; plain-text preview only. No attachments, remote images, automatic sends, bulk mail or saved copies of incoming messages.</p>';
        self::workspace_style();
        $configured=SparkSprint_Hostinger_Mail_API::configured_addresses();
        $verified=0;
        foreach($configured as $address)if(SparkSprint_Hostinger_Mail_API::connected($address))$verified++;
        echo '<aside class="ss-mail-notice"><strong>Connection state</strong><p>Configured API addresses: '.count($configured).' · Previously verified exact addresses: '.$verified.'. This does not test current provider connectivity.</p><p>Staff API sending is separately enabled per mailbox. Manual system sender: '.(self::send_enabled()?'Enabled (connection not tested)':'Disabled').'.</p></aside>';
        $steps=array('ss-mail-configuration'=>'1. Provider setup','ss-mail-connections'=>'2. Verify accounts','ss-mail-assignment'=>'3. Assign roles','ss-mail-folders'=>'4. Inbox / Sent','ss-mail-followup'=>'5. Follow-up','ss-mail-compose'=>'6. Compose & confirm');
        echo '<nav class="ss-mail-steps" aria-label="Mailbox workflow"><ol>';
        foreach($steps as $id=>$label)echo '<li><a href="#'.esc_attr($id).'">'.esc_html($label).'</a></li>';
        echo '</ol></nav>';
        self::workspace_section('ss-mail-configuration','1. Provider configuration','Hostinger mailbox access uses a dedicated private server-side vault outside the public webroot. Only administrators can connect each selected address. Initial page load makes no provider request.');
        echo '<p>Legacy owner IMAP/SMTP mailbox: '.(self::configured() ? 'Credentials present on server (not displayed); mailbox reference '.esc_html(substr(hash('sha256',strtolower(trim(SPARKSPRINT_MAIL_USER))),0,12)) : 'Not configured').' | Inbox: '.(self::inbox_enabled() ? 'Enabled (connection not tested)' : 'Unavailable or disabled').' | Manual system sender (info@sparksprint.ca): '.(self::send_enabled() ? 'Enabled (connection not tested)' : 'Disabled').'</p>';
        echo '<p>Provider settings: TLS IMAP imap.hostinger.com:993; TLS SMTP smtp.hostinger.com:465. This module does not alter site-wide WordPress mail.</p>';SparkSprint_Form_Notifications::settings(); SparkSprint_Hostinger_Mail_API::owner_send_settings();echo '</section>';
        self::workspace_section('ss-mail-connections','2. Verify selected accounts','Only explicitly configured addresses may be verified. Previously verified means local evidence exists; the exact address is checked again before every API read. Use the mailbox-specific Inbox and Sent controls below.');
        SparkSprint_Hostinger_Mail_API::owner_panel();
        echo '</section>';
        self::workspace_section('ss-mail-assignment','3. Assign dedicated accounts to staff','Provider verification alone grants no staff access. Record exact hPanel provisioning, then assign one eligible staff account. Assigned staff can read only their own mailbox; manual sending requires separately configured staff transport and confirmation. The owner system sender is never assigned.');
        echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page='.SparkSprint_Mailboxes::PAGE)).'">Mailbox requests &amp; assignments</a></p></section>';
        $result=isset($_GET['result']) && is_string($_GET['result']) ? sanitize_key(wp_unslash($_GET['result'])) : '';
        $messages=array('preview'=>'Preview created. No message sent.','invalid'=>'Invalid or incomplete fields/confirmation. No message sent.','blocked'=>'Local opt-out found. No message sent.','failed'=>'Could not save preview.','expired'=>'Preview expired or changed. No message sent.','not_configured'=>'Sending disabled or credentials absent. No message sent.','discarded'=>'Preview discarded.','accepted'=>'SMTP accepted the single message; delivery is not verified.','uncertain'=>'SMTP result was not confirmed. Check your mailbox before any manual retry.');
        if (isset($messages[$result])) echo '<p role="status">'.esc_html($messages[$result]).'</p>';
        self::workspace_section('ss-mail-folders','4. Legacy owner Inbox and Sent','These controls read the separately configured owner IMAP mailbox, not the selected API account above. A connection is attempted only when an authorized folder or message is requested.');
        self::read_form('inbox','list','Inbox');
        self::read_form('sent','list','Sent');
        echo '<a class="button" href="'.esc_url(admin_url('admin.php?page='.self::PAGE).'#ss-mail-compose').'">Compose</a>';
        $op=self::input('ss_mail_op');
        $compose=array('','','');
        if ($op!=='') {
            self::guard('ss_mail_read');
            $folder=self::input('folder');
            if ($op==='list' && in_array($folder,array('inbox','sent'),true)) {
                echo '<h2>'.esc_html(ucfirst($folder)).' – latest 20</h2>';
                $rows=self::message_list($folder);
                if ($rows===false) echo '<p>Mailbox unavailable, disabled or folder not recognized. No connection details displayed.</p>';
                elseif (!$rows) echo '<p>No messages in this folder.</p>';
                else {
                    echo '<table class="widefat striped"><thead><tr><th>From</th><th>To</th><th>Subject</th><th>Date</th><th>View</th></tr></thead><tbody>';
                    foreach($rows as $row) {
                        echo '<tr><td>'.esc_html($row['from']).'</td><td>'.esc_html($row['to']).'</td><td>'.esc_html($row['subject']).'</td><td>'.esc_html($row['date']).'</td><td>';
                        self::read_form($folder,'view','Read',$row['uid']);
                        echo '</td></tr>';
                    }
                    echo '</tbody></table>';
                }
            } elseif(in_array($op,array('view','reply','forward'),true) && in_array($folder,array('inbox','sent'),true) && preg_match('/^[1-9][0-9]{0,9}$/D',self::input('uid'))) {
                $message=self::message($folder,(int)self::input('uid'));
                if (!$message) echo '<p>Message unavailable.</p>';
                else {
                    echo '<h2>'.esc_html($message['subject']).'</h2><p>From: '.esc_html($message['from']).'<br>To: '.esc_html($message['to']).'<br>Date: '.esc_html($message['date']).'</p>';
                    echo '<pre style="white-space:pre-wrap;overflow-wrap:anywhere">'.esc_html($message['body']!=='' ? $message['body'] : 'No supported bounded UTF-8 plain-text preview (HTML and attachments are not fetched).').'</pre>';
                    if (!empty($message['uidvalidity']) && defined('SPARKSPRINT_MAIL_USER')) SparkSprint_Mail_Tasks::create_form($folder,$message['uid'],$message['uidvalidity'],SPARKSPRINT_MAIL_USER);
                    self::read_form($folder,'reply','Prepare reply',$message['uid']);
                    self::read_form($folder,'forward','Prepare forward',$message['uid']);
                    if ($op==='reply' || $op==='forward') {
                        $subject=substr(($op==='reply'?'Re: ':'Fwd: ').$message['subject'],0,250);
                        $quoted=$message['body']!=='' ? "\n\n--- Original plain-text excerpt ---\n".substr($message['body'],0,48000) : '';
                        // Reply recipient is editable and shown in preview; forwarding always starts blank.
                        $compose=array($op==='reply'?$message['sender']:'',self::clean_subject($subject),self::clean_body($quoted));
                    }
                }
            } else echo '<p>Invalid mailbox action.</p>';
        }
        echo '</section>';
        self::workspace_section('ss-mail-followup','5. Track email follow-ups','Create an internal task from a supported message with its verified mailbox reference. API message task references are not supported at present. Tasks do not store message text or trigger mail.');
        echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page='.SparkSprint_Mail_Tasks::PAGE)).'">Mail follow-ups</a></p></section>';
        self::workspace_section('ss-mail-compose','6. Compose and confirm','Send from info@sparksprint.ca. Review the exact recipient and message, then confirm sending. Provider acceptance is not delivery.');
        if(!self::send_enabled())echo '<p role="status"><strong>Sending is not enabled.</strong> Enable owner sending under Provider configuration before sending.</p>';
        $draft=self::pending();
        if ($draft) {
            echo '<section class="ss-mail-confirm"><h2>Review exact message (expires in 15 minutes)</h2><p>Recipient: <strong>'.esc_html($draft['to']).'</strong><br>Subject: '.esc_html($draft['subject']).'<br>Business reference: '.esc_html($draft['reference']).'</p><pre style="white-space:pre-wrap">'.esc_html($draft['body']).'</pre>';
            if (self::send_enabled() && !self::blocked($draft['reference'])) {
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_mail_send"><input type="hidden" name="token" value="'.esc_attr($draft['token']).'">';
                wp_nonce_field('ss_mail_send_'.$draft['token']);
                echo '<p><label><input type="checkbox" name="permission" value="1" required> I checked the recipient, applicable consent requirements and every relevant opt-out record.</label></p><p><label><input type="checkbox" name="confirm" value="1" required> I authorize sending this exact message to the displayed recipient now.</label></p>';
                submit_button('Confirm & send one message');
                echo '</form>';
            } else echo '<p>Sending unavailable or blocked by local opt-out.</p>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_mail_discard"><input type="hidden" name="token" value="'.esc_attr($draft['token']).'">';
            wp_nonce_field('ss_mail_discard');
            submit_button('Discard preview','secondary');
            echo '</form></section>';
        }
        self::composer($compose[0],$compose[1],$compose[2]);
        echo '</section></div>';
    }
    private static function workspace_section($id,$title,$description) {
        echo '<section class="ss-mail-section" id="'.esc_attr($id).'" aria-labelledby="'.esc_attr($id).'-heading"><header><h2 id="'.esc_attr($id).'-heading">'.esc_html($title).'</h2><p>'.esc_html($description).'</p></header>';
    }
    private static function workspace_style() {
        echo '<style>.ss-mail-owner{max-width:1240px;color:#17334a}.ss-mail-owner .ss-mail-notice{background:#fff8e9;border:1px solid #ead7a7;border-radius:10px;padding:1rem;margin:1rem 0}.ss-mail-owner .ss-mail-notice p{margin:.4rem 0}.ss-mail-owner .ss-mail-steps ol{list-style:none;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.6rem;padding:0;margin:.8rem 0}.ss-mail-owner .ss-mail-steps li{margin:0}.ss-mail-owner .ss-mail-steps a{display:block;padding:.85rem;border:1px solid #d6e2ed;background:#fff;border-radius:8px;text-decoration:none;font-weight:600;color:#195fa7}.ss-mail-owner .ss-mail-steps a:hover{border-color:#195fa7;background:#f2f8ff}.ss-mail-owner .ss-mail-section{scroll-margin-top:56px;background:#fff;border:1px solid #d6e2ed;border-radius:12px;margin:1rem 0;padding:clamp(14px,2vw,26px);box-sizing:border-box;overflow-wrap:anywhere}.ss-mail-owner .ss-mail-section:target{outline:2px solid #206bc4;outline-offset:2px}.ss-mail-owner .ss-mail-section>header{border-bottom:1px solid #d6e2ed;padding-bottom:.6rem;margin-bottom:1rem}.ss-mail-owner .ss-mail-section>header h2{font-size:1.4rem;margin:.2rem 0}.ss-mail-owner .ss-mail-section article,.ss-mail-owner .ss-mail-confirm{border:1px solid #d6e2ed;border-radius:8px;padding:1rem;margin:.7rem 0;background:#f8fafc}.ss-mail-owner .ss-mail-confirm{border-left:4px solid #b58a28;background:#fff9eb}.ss-mail-owner .ss-mail-confirm pre{white-space:pre-wrap;overflow-wrap:anywhere}.ss-mail-owner input:not([type=checkbox]),.ss-mail-owner textarea{max-width:100%;box-sizing:border-box}.ss-mail-owner form{max-width:100%}.ss-mail-owner table{display:block;max-width:100%;overflow-x:auto}.ss-mail-owner a:focus-visible,.ss-mail-owner button:focus-visible{outline:2px solid #206bc4;outline-offset:2px}@media(max-width:650px){.ss-mail-owner .ss-mail-steps ol{grid-template-columns:1fr}.ss-mail-owner .ss-mail-section{padding:12px}}</style>';
    }
}
SparkSprint_Mail::boot();
