<?php
/** Explicit read-only Hostinger Agentic Mail connection per selected mailbox. */
defined('ABSPATH') || exit;
final class SparkSprint_Hostinger_Mail_API {
    const BASE='https://api.mail.hostinger.com/api/v1';
    const SYSTEM_SENDER='info@sparksprint.ca';
    const LIMIT=524288;
    const OPTION_PREFIX='ss_mail_api_conn_v1_';
    static function boot() {
        add_action('admin_post_ss_mail_api_connection',[__CLASS__,'connection_action']);
    }
    static function address($raw) {
        if(!is_string($raw)||$raw!==strtolower(trim($raw))||
            !preg_match('/^(?:[a-z0-9][a-z0-9.]{0,48}[a-z0-9]|[a-z0-9])@sparksprint\.ca$/D',$raw)||
            strpos($raw,'..')!==false||SparkSprint_Mail::address($raw)!==$raw)return '';
        return $raw;
    }
    private static function fixture_mode() {
        return PHP_SAPI==='cli'&&defined('SPARKSPRINT_SYNTHETIC_CI')&&SPARKSPRINT_SYNTHETIC_CI===true&&
            function_exists('wp_get_environment_type')&&wp_get_environment_type()==='local';
    }
    private static function token($address) {
        if(!self::address($address))return '';
        if(defined('SPARKSPRINT_MAIL_ENABLE_API')&&SPARKSPRINT_MAIL_ENABLE_API===true&&defined('SPARKSPRINT_MAIL_API_TOKENS')&&is_array(SPARKSPRINT_MAIL_API_TOKENS)){
            $token=SPARKSPRINT_MAIL_API_TOKENS[$address]??null;
            if(SparkSprint_Mail_Vault::valid_token($token))return $token;
        }
        return SparkSprint_Mail_Vault::get($address);
    }
    static function configured($address) {
        return self::token($address)!==''&&(function_exists('curl_init')||self::fixture_mode());
    }
    static function configured_addresses() {
        if(!current_user_can('manage_options'))return [];
        $possible=SparkSprint_Mail_Vault::eligible_addresses();
        if(defined('SPARKSPRINT_MAIL_API_TOKENS')&&is_array(SPARKSPRINT_MAIL_API_TOKENS))$possible=array_merge($possible,array_keys(SPARKSPRINT_MAIL_API_TOKENS));
        $out=[];
        foreach(array_unique($possible) as $address)if(self::address($address)&&self::configured($address))$out[]=$address;
        sort($out,SORT_STRING);return $out;
    }
    private static function resource_id($id,$prefix) {
        return is_string($id)&&strlen($id)<=128&&preg_match('/^'.preg_quote($prefix,'/').'[a-zA-Z0-9]+$/D',$id);
    }
    private static function key($address) {return self::OPTION_PREFIX.hash('sha256',$address);}
    private static function record($address) {
        if(!self::address($address))return null;
        $r=get_option(self::key($address),null);
        if(!is_array($r)||array_keys($r)!==['address','order','resource','actor','verified_at']||$r['address']!==$address||
            !self::resource_id($r['order'],'OR')||!self::resource_id($r['resource'],'AC')||
            !is_int($r['actor'])||$r['actor']<1||!is_int($r['verified_at'])||$r['verified_at']<1)return null;
        return $r;
    }
    static function connected($address) {
        return self::configured($address)&&self::record($address)!==null;
    }
    private static function allowed($address,$staff) {
        if(!is_user_logged_in()||!self::address($address)||!current_user_can('read'))return false;
        if($staff)return !current_user_can('manage_options')&&$address!==self::SYSTEM_SENDER&&
            SparkSprint_Mailboxes::can_access_address(get_current_user_id(),$address);
        return current_user_can('manage_options');
    }
    /**
     * Fixed provider host, GET-only, bounded cURL response, no redirect or debug output.
     * Direct cURL avoids passing bearer secrets through WordPress HTTP debug/plugin hooks.
     */
    private static function get($address,$path,$provided_token=null) {
        $token=$provided_token===null?self::token($address):$provided_token;
        if($token===''||!is_string($path)||$path===''||strlen($path)>1000||$path[0]!=='/')return false;
        if(self::fixture_mode()){
            // Disposable local CLI only. The fixture never receives a bearer secret and never falls through to the network.
            $response=apply_filters('ss_hostinger_mail_api_fixture',null,$address,$path);
            if(!is_array($response)||($response['status']??null)!==200||!is_string($response['body']??null))return false;
            $body=$response['body'];
        }else{
            if(!function_exists('curl_init'))return false;
            $handle=curl_init(self::BASE.$path);if(!$handle)return false;
            $body='';
            try{
                $ok=curl_setopt_array($handle,[
                    CURLOPT_HTTPGET=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Accept: application/json'],
                    CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,
                    CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                    CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,CURLOPT_NOSIGNAL=>true,CURLOPT_VERBOSE=>false,
                    CURLOPT_HEADER=>false,CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$body){
                        if(strlen($body)+strlen($chunk)>self::LIMIT)return 0;
                        $body.=$chunk;return strlen($chunk);
                    }
                ]);
                if(!$ok||curl_exec($handle)!==true||(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE)!==200)return false;
            }catch(Throwable $e){return false;}finally{curl_close($handle);}
        }
        if(strlen($body)>self::LIMIT)return false;
        $data=json_decode($body,true,64);
        return is_array($data)&&array_key_exists('data',$data)?$data:false;
    }
    /** Require exactly one authorized mailbox, matching the selected address; broad token is rejected. */
    static function identity($payload,$address) {
        if(!self::address($address)||!is_array($payload))return null;
        $data=$payload['data']??null;
        if(!is_array($data)||!self::resource_id($data['orderResourceId']??null,'OR')||
            !is_array($data['mailboxes']??null)||array_keys($data['mailboxes'])!==[0])return null;
        $mailbox=$data['mailboxes'][0];
        if(!is_array($mailbox)||($mailbox['address']??null)!==$address||!self::resource_id($mailbox['resourceId']??null,'AC'))return null;
        return ['order'=>$data['orderResourceId'],'resource'=>$mailbox['resourceId']];
    }
    static function connect($address,$confirmed) {
        if($confirmed!==true||!self::allowed($address,false)||!self::configured($address))return false;
        $id=self::identity(self::get($address,'/me'),$address);
        if(!$id||!self::allowed($address,false))return false;
        $key=self::key($address);$r=['address'=>$address,'order'=>$id['order'],'resource'=>$id['resource'],'actor'=>get_current_user_id(),'verified_at'=>time()];
        // Store non-secret connection metadata only; no messages, token or provider response persisted.
        if(!update_option($key,$r,false)&&get_option($key,null)!==$r)return false;
        return self::record($address)===$r;
    }
    static function disconnect($address) {
        if(!self::allowed($address,false))return false;
        delete_option(self::key($address));
        delete_option(self::staff_send_key($address));
        return self::record($address)===null;
    }
    private static function exact_connection($address,$staff) {
        if(!self::allowed($address,$staff)||!self::connected($address))return null;
        $r=self::record($address);
        // Recheck /me using the exact address-scoped token before every content request.
        $id=self::identity(self::get($address,'/me'),$address);
        return $id&&$r['order']===$id['order']&&$r['resource']===$id['resource']&&self::allowed($address,$staff)&&self::record($address)===$r?$r:null;
    }
    private static function folder($address,$resource,$folder,$staff,$r) {
        if($folder==='inbox')return 'INBOX';
        if($folder!=='sent'||!self::allowed($address,$staff)||self::record($address)!==$r)return '';
        $data=self::get($address,'/mailboxes/'.$resource.'/folders?page=1&perPage=100');
        if(!is_array($data))return '';
        $rows=$data['data']??null;$pages=$data['pagination']['totalPages']??null;
        if(!is_array($rows)||count($rows)>100||!is_int($pages)||$pages>1||$pages<0)return '';
        $matches=[];
        foreach($rows as $row){
            if(!is_array($row)||($row['specialUse']??null)!=='\\Sent')continue;
            $name=$row['path']??null;
            // Supported Sent folder path only; no arbitrary URL or provider endpoint selection.
            if(!is_string($name)||!preg_match('/^(?:INBOX[.\/])?(?:Sent|Sent Items|Sent Messages)$/iD',$name))return '';
            $matches[]=$name;
        }
        return count($matches)===1?$matches[0]:'';
    }
    private static function line($v,$max=2048) {
        return is_string($v)?sanitize_text_field(substr($v,0,$max)):'';
    }
    private static function address_line($v) {
        if(!is_array($v))return '';
        $address=SparkSprint_Mail::address($v['address']??'');if(!$address)return '';
        $name=self::line($v['name']??'',200);return $name!==''?$name.' <'.$address.'>':$address;
    }
    static function message_header($row,$folder) {
        if(!is_array($row)||!is_int($row['uid']??null)||$row['uid']<1||$row['uid']>4294967295||($row['path']??null)!==$folder)return null;
        $to=[];foreach(array_slice(is_array($row['to']??null)?$row['to']:[],0,20) as $entry){
            $line=self::address_line($entry);if($line!=='')$to[]=$line;
        }
        return ['uid'=>$row['uid'],'from'=>self::address_line($row['from']??null),'to'=>implode(', ',$to),
            'subject'=>self::line($row['subject']??'',250),'date'=>self::line($row['date']??'',100),'unseen'=>is_bool($row['unseen']??null)?$row['unseen']:null];
    }
    static function read($address,$folder,$uid=0,$staff=false) {
        if(!in_array($folder,['inbox','sent'],true)||!is_int($uid)||$uid<0||$uid>4294967295)return false;
        $r=self::exact_connection($address,$staff);if(!$r)return false;
        $actual=self::folder($address,$r['resource'],$folder,$staff,$r);
        if($actual===''||!self::allowed($address,$staff)||self::record($address)!==$r)return false;
        $path='/mailboxes/'.$r['resource'].'/folders/'.rawurlencode($actual).'/messages';
        if($uid===0){
            $response=self::get($address,$path.'?page=1&perPage=20&sort=-uid');if(!is_array($response))return false;
            $rows=$response['data']??null;
            if(!is_array($rows)||count($rows)>20)return false;
            $out=[];
            foreach($rows as $row){$h=self::message_header($row,$actual);if(!$h)return false;$out[]=$h;}
        }else{
            $response=self::get($address,$path.'/'.$uid);if(!is_array($response))return false;
            $row=$response['data']??null;
            $out=self::message_header($row,$actual);
            if(!$out||$out['uid']!==$uid)return false;
            $out['body']='';$out['sender']=SparkSprint_Mail::address($row['from']['address']??'');$out['source_hash']=self::message_hash($row);
            // API spec doesn't expose IMAP UIDVALIDITY: never create persistent task references from API UIDs.
            $out['uidvalidity']=0;
            if(is_int($row['size']??null)&&$row['size']>=0&&$row['size']<=SparkSprint_Mail::MAX_FETCH&&
                self::allowed($address,$staff)&&self::record($address)===$r){
                $text=self::get($address,$path.'/'.$uid.'/text');
                if(is_array($text)&&is_array($text['data']??null))$out['body']=SparkSprint_Mail::clean_body($text['data']['text']??'');
            }
        }
        return self::allowed($address,$staff)&&self::record($address)===$r?$out:false;
    }
    private static function field($name){return isset($_POST[$name])&&is_string($_POST[$name])?wp_unslash($_POST[$name]):'';}
    private static function staff_send_key($address){return 'ss_mail_api_staff_send_'.hash('sha256',$address);}
    static function staff_send_enabled($address) {
        return self::address($address)!=='' && $address!==self::SYSTEM_SENDER && self::connected($address) && get_option(self::staff_send_key($address),false)==='enabled';
    }
    static function set_staff_send($address,$enable) {
        if(!self::allowed($address,false)||$address===self::SYSTEM_SENDER||!in_array($address,SparkSprint_Mail_Vault::eligible_addresses(),true)||!self::connected($address))return false;
        if($enable)update_option(self::staff_send_key($address),'enabled',false);
        else delete_option(self::staff_send_key($address));
        return self::staff_send_enabled($address)===$enable;
    }
    static function owner_send_enabled() {
        return current_user_can('manage_options') && self::connected(self::SYSTEM_SENDER) && get_option('ss_mail_api_owner_send',false)==='enabled';
    }
    static function owner_send_settings(){
        if(!current_user_can('manage_options')||!self::connected(self::SYSTEM_SENDER))return;
        $enabled=self::owner_send_enabled();
        echo '<section><h3>Owner sending from info@sparksprint.ca</h3><p>Manual, single-recipient messaging with a separate confirmation. '.($enabled?'Enabled':'Disabled').'.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_mail_api_connection"><input type="hidden" name="mailbox" value="'.esc_attr(self::SYSTEM_SENDER).'"><input type="hidden" name="operation" value="'.($enabled?'disable_owner_send':'enable_owner_send').'">';wp_nonce_field('ss_mail_api_connection');
        if(!$enabled)echo '<label><input type="checkbox" name="confirm" value="1" required> Enable only the owner’s manually confirmed sends.</label> ';
        echo '<button type="submit" class="button">'.($enabled?'Disable owner sending':'Enable owner sending').'</button></form></section>';
    }
    static function send_owner($draft){
        if(!SparkSprint_Mail::owner_dispatching()||!self::owner_send_enabled()||!self::allowed(self::SYSTEM_SENDER,false)||!SparkSprint_Mail::address($draft['to']??'')||SparkSprint_Mail::clean_subject($draft['subject']??'')!==($draft['subject']??null)||SparkSprint_Mail::clean_body($draft['body']??'')!==($draft['body']??null))return false;
        $r=self::exact_connection(self::SYSTEM_SENDER,false);if(!$r)return false;
        return self::post_payload(self::SYSTEM_SENDER,$r,['to'=>[$draft['to']],'subject'=>$draft['subject'],'text'=>$draft['body']],false,true);
    }
    /** A short-lived reference to the selected source; recheck message identity before a threaded send. */
    private static function message_hash($row) {
        $id=is_array($row)?($row['messageId']??null):null;
        return is_string($id)&&$id!==''&&strlen($id)<=512&&!preg_match('/[\x00-\x1f\x7f]/',$id)?hash('sha256',$id):'';
    }
    static function threaded_source($address,$source,$recipient) {
        if(!is_array($source)||!in_array($source['kind']??null,['reply','forward'],true)||!in_array($source['folder']??null,['inbox','sent'],true)||!is_int($source['uid']??null)||$source['uid']<1||$source['uid']>4294967295||!is_string($source['hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$source['hash']))return null;
        if(!self::staff_send_enabled($address))return null;$r=self::exact_connection($address,true);if(!$r)return null;
        $folder=self::folder($address,$r['resource'],$source['folder'],true,$r);if($folder===''||self::record($address)!==$r||!self::allowed($address,true))return null;
        $result=self::get($address,'/mailboxes/'.$r['resource'].'/folders/'.rawurlencode($folder).'/messages/'.$source['uid']);
        $row=is_array($result)?($result['data']??null):null;$header=self::message_header($row,$folder);
        if(!$header||$header['uid']!==$source['uid']||!hash_equals($source['hash'],self::message_hash($row))||!self::allowed($address,true)||self::record($address)!==$r)return null;
        if($source['kind']==='reply'&&($source['folder']!=='inbox'||SparkSprint_Mail::address($row['from']['address']??'')!==$recipient))return null;
        $key=$source['kind']==='reply'?'inReplyTo':'forwardOf';return [$key=>['uid'=>$source['uid'],'folder'=>$folder]];
    }
    static function send_staff($draft) {
        $address=$draft['from']??'';
        if(!self::staff_send_enabled($address)||!self::allowed($address,true)||!SparkSprint_Mail::address($draft['to']??'')||SparkSprint_Mail::clean_subject($draft['subject']??'')!==($draft['subject']??null)||SparkSprint_Mail::clean_body($draft['body']??'')!==($draft['body']??null))return false;
        $r=self::exact_connection($address,true);if(!$r)return false;
        $payload=['to'=>[$draft['to']],'subject'=>$draft['subject'],'text'=>$draft['body']];
        if(isset($draft['source'])){$thread=self::threaded_source($address,$draft['source'],$draft['to']);if(!$thread)return false;$payload=array_merge($payload,$thread);}
        return self::post_payload($address,$r,$payload,true);
    }
    /** Internal website form notifications always target the site's configured administrator. */
    static function send_form_notice($kind,$text) {
        if(!class_exists('SparkSprint_Form_Notifications')||!SparkSprint_Form_Notifications::dispatching()||!in_array($kind,['footer','article','contact','enquiry'],true))return false;
        $address=self::SYSTEM_SENDER;$to=SparkSprint_Form_Notifications::recipient();
        $text=SparkSprint_Mail::clean_body($text);if(!$to||$text===''||!self::connected($address))return false;
        $r=self::record($address);$id=self::identity(self::get($address,'/me'),$address);
        if(!$r||!$id||$r['order']!==$id['order']||$r['resource']!==$id['resource']||self::record($address)!==$r)return false;
        $subjects=['footer'=>'Website newsletter signup','article'=>'Article newsletter signup','contact'=>'Website contact enquiry','enquiry'=>'Website popup enquiry'];
        return self::post_payload($address,$r,['to'=>[$to],'subject'=>$subjects[$kind],'text'=>$text],false);
    }
    private static function post_payload($address,$r,$payload,$staff,$owner=false) {
        $token=self::token($address);$body=json_encode($payload);
        if(!$token||!is_string($body)||self::record($address)!==$r)return false;
        if($staff){if(!self::staff_send_enabled($address)||!self::allowed($address,true))return false;}
        elseif($owner){if($address!==self::SYSTEM_SENDER||!SparkSprint_Mail::owner_dispatching()||!self::owner_send_enabled()||!self::allowed($address,false))return false;}
        elseif($address!==self::SYSTEM_SENDER||!SparkSprint_Form_Notifications::dispatching()||!self::connected($address))return false;
        // Test fixture cannot reach network; only the fixed single mailbox send route.
        $path='/mailboxes/'.$r['resource'].'/send';
        if(self::fixture_mode()){
            $result=apply_filters('ss_hostinger_mail_api_send_fixture',null,$address,$path,$body);
            return is_array($result)&&($result['status']??null)===204;
        }
        $handle=curl_init(self::BASE.$path);if(!$handle)return false;
        $response='';
        try{
            $ok=curl_setopt_array($handle,[
                CURLOPT_CUSTOMREQUEST=>'POST',CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Content-Type: application/json','Accept: application/json'],
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,CURLOPT_NOSIGNAL=>true,CURLOPT_VERBOSE=>false,CURLOPT_HEADER=>false,
                CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$response){if(strlen($response)+strlen($chunk)>self::LIMIT)return 0;$response.=$chunk;return strlen($chunk);}
            ]);
            return $ok&&curl_exec($handle)===true&&(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE)===204;
        }catch(Throwable $e){return false;}finally{curl_close($handle);}
    }
    static function provision($address,$token,$confirmed) {
        if(!self::allowed($address,false)||$confirmed!==true||!in_array($address,SparkSprint_Mail_Vault::eligible_addresses(),true)||!SparkSprint_Mail_Vault::valid_token($token)||self::configured($address))return false;
        // Authenticate before persisting, and require exactly the intended mailbox.
        if(!self::identity(self::get($address,'/me',$token),$address))return false;
        if(!SparkSprint_Mail_Vault::put($address,$token))return false;
        if(self::connect($address,true))return true;
        SparkSprint_Mail_Vault::remove($address);return false;
    }
    static function connection_action() {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_options'))wp_die('Access denied.','',['response'=>403]);
        check_admin_referer('ss_mail_api_connection');
        $address=self::address(self::field('mailbox'));$op=self::field('operation');
        if(in_array($op,['enable_owner_send','disable_owner_send'],true)){
            $ok=false;
            if($address===self::SYSTEM_SENDER&&self::allowed($address,false)){
                if($op==='disable_owner_send'){delete_option('ss_mail_api_owner_send');$ok=true;}
                elseif(self::field('confirm')==='1'&&self::exact_connection($address,false)){update_option('ss_mail_api_owner_send','enabled',false);$ok=self::owner_send_enabled();}
            }
        }else $ok=$op==='enable_send'?self::set_staff_send($address,true):($op==='disable_send'?self::set_staff_send($address,false):($op==='provision'?self::provision($address,self::field('mail_token'),self::field('confirm')==='1'):($op==='connect'?self::connect($address,self::field('confirm')==='1'):($op==='disconnect'?self::disconnect($address):false))));
        wp_safe_redirect(add_query_arg(['page'=>SparkSprint_Mail::PAGE,'ss_api_result'=>$ok?'saved':'failed'],admin_url('admin.php')),303);exit;
    }
    private static function manage_form($address,$operation) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_mail_api_connection"><input type="hidden" name="mailbox" value="'.esc_attr($address).'"><input type="hidden" name="operation" value="'.esc_attr($operation).'">';
        wp_nonce_field('ss_mail_api_connection');
        if($operation==='connect')echo '<label><input type="checkbox" required name="confirm" value="1"> I created a Selected mailboxes token for only this exact address, not an All mailboxes token. Verify and enable read-only API access.</label> ';
        if(in_array($operation,['enable_send','disable_send'],true))echo '<button class="button" type="submit">'.($operation==='enable_send'?'Enable confirmed staff sending':'Disable staff sending').'</button></form>';else echo '<button class="button" type="submit">'.($operation==='connect'?'Verify &amp; connect':'Disconnect locally').'</button></form>';
    }
    private static function read_form($address,$folder,$label,$uid=0) {
        echo '<form method="post" action="'.esc_url(admin_url('admin.php?page='.SparkSprint_Mail::PAGE)).'" style="display:inline-block;margin:4px"><input type="hidden" name="ss_api_mail_read" value="1"><input type="hidden" name="mailbox" value="'.esc_attr($address).'"><input type="hidden" name="folder" value="'.esc_attr($folder).'">';
        if($uid)echo '<input type="hidden" name="uid" value="'.(int)$uid.'">';
        wp_nonce_field('ss_api_mail_read');echo '<button class="button">'.esc_html($label).'</button></form>';
    }
    static function owner_panel() {
        if(!current_user_can('manage_options'))return;
        echo '<section aria-label="Hostinger mailbox connections"><h2>Selected Hostinger mailboxes</h2><p>Connect individual configured addresses. No mailbox is discovered or connected automatically. The intended system sender is info@sparksprint.ca; staff sending requires explicit per-mailbox enablement.</p>';
        $r=isset($_GET['ss_api_result'])&&is_string($_GET['ss_api_result'])?wp_unslash($_GET['ss_api_result']):'';
        if($r==='saved'||$r==='failed')echo '<p role="status">'.($r==='saved'?'Local connection updated.':'Connection not verified or change rejected. No provider details displayed.').'</p>';
        $addresses=self::configured_addresses();
        foreach(SparkSprint_Mail_Vault::eligible_addresses() as $candidate) {
            if(in_array($candidate,$addresses,true))continue;
            echo '<article><h3>'.esc_html($candidate).'</h3><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_mail_api_connection"><input type="hidden" name="operation" value="provision"><input type="hidden" name="mailbox" value="'.esc_attr($candidate).'">';
            wp_nonce_field('ss_mail_api_connection');
            echo '<p><label>Selected mailbox API token <input type="password" name="mail_token" required maxlength="4096" autocomplete="off"></label></p><p><label><input type="checkbox" required name="confirm" value="1"> Confirm this token is scoped to only this mailbox. It is saved in a private server file, not the WordPress database.</label></p><button class="button" type="submit">Verify and securely connect</button></form></article>';
        }
        if(!$addresses)echo '<p>No selected API addresses configured. Create a single-mailbox token in Hostinger, then use the secure owner setup above. Never send a token by email or chat.</p>';
        foreach($addresses as $address){
            echo '<article><h3>'.esc_html($address).'</h3>';
            if(self::connected($address)){
                echo '<p>Previously verified exact address; identity is checked again on every read.</p>';
                self::read_form($address,'inbox','Inbox');self::read_form($address,'sent','Sent');if($address!==self::SYSTEM_SENDER)self::manage_form($address,self::staff_send_enabled($address)?'disable_send':'enable_send');self::manage_form($address,'disconnect');
            }else{echo '<p>Configured on server; not connected.</p>';self::manage_form($address,'connect');}
            echo '</article>';
        }
        if(self::field('ss_api_mail_read')==='1'){
            if(($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('POST required.','',['response'=>405]);
            check_admin_referer('ss_api_mail_read');
            $address=self::address(self::field('mailbox'));$folder=self::field('folder');$raw=self::field('uid');
            $uid=$raw===''?0:(preg_match('/^[1-9][0-9]{0,9}$/D',$raw)?(int)$raw:-1);
            $data=self::read($address,$folder,$uid,false);
            if($data===false)echo '<p>Mailbox unavailable, disconnected, identity mismatch or unsupported response. No provider details displayed.</p>';
            else{
                echo '<h3>'.esc_html($address).' · '.esc_html(ucfirst($folder)).'</h3>';
                if($uid){
                    echo '<h4>'.esc_html($data['subject']).'</h4><p>From: '.esc_html($data['from']).'<br>To: '.esc_html($data['to']).'<br>Date: '.esc_html($data['date']).'</p><pre style="white-space:pre-wrap;overflow-wrap:anywhere">'.esc_html($data['body']!==''?$data['body']:'No supported bounded plain-text preview.').'</pre>';
                }elseif(!$data)echo '<p>No messages in this folder.</p>';
                else{echo '<table class="widefat striped"><thead><tr><th>From</th><th>To</th><th>Subject</th><th>Date</th><th>Open</th></tr></thead><tbody>';
                    foreach($data as $row){echo '<tr><td>'.esc_html($row['from']).'</td><td>'.esc_html($row['to']).'</td><td>'.esc_html($row['subject']).'</td><td>'.esc_html($row['date']).'</td><td>';self::read_form($address,$folder,'Read',$row['uid']);echo '</td></tr>';}echo '</tbody></table>';}
            }
        }
        echo '</section>';
    }
}
