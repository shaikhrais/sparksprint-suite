<?php
/** Isolated synthetic registry/portal/transport guard fixture. No real provider connections. */
if (PHP_SAPI !== 'cli') exit(2);
define('ABSPATH',__DIR__.'/');
define('SPARKSPRINT_MAIL_USER','fixture.owner@sparksprint.ca');
// Avoid actual provider calls even if this PHP build has the IMAP extension.
$mock_imap=!function_exists('imap_open');
define('SPARKSPRINT_MAIL_ENABLE_ASSIGNED_INBOX',$mock_imap);
define('SPARKSPRINT_MAIL_ASSIGNED_PASSWORDS',array('fixture.mail.a@sparksprint.ca'=>'fixture-only-secret','fixture.mail.b@sparksprint.ca'=>'fixture-only-secret'));
$GLOBALS['opts']=array(); $GLOBALS['actor']=1; $GLOBALS['role_map']=array(1=>'administrator',2=>'sales_agent',3=>'delivery_staff',4=>'customer',5=>'account_manager');
$GLOBALS['nonce']=''; $GLOBALS['fail_cas']=false; $GLOBALS['connected']=array();
class MailBoxTestDeny extends RuntimeException {}
class MailBoxTestRedirect extends RuntimeException {}
class MailBoxTestDB {
    public $options='wp_options';
    public function update($table,$data,$where,$format,$where_format) {
        if ($GLOBALS['fail_cas']) return 0;
        if ($table!==$this->options || !isset($GLOBALS['opts'][$where['option_name']]) || serialize($GLOBALS['opts'][$where['option_name']])!==$where['option_value']) return 0;
        $GLOBALS['opts'][$where['option_name']]=unserialize($data['option_value'],array('allowed_classes'=>false)); return 1;
    }
}
$wpdb=new MailBoxTestDB();
class SparkSprint_Portal {
    public static function role($user) { return $GLOBALS['role_map'][$user->ID]??'other'; }
    public static function url() { return 'https://example.invalid/?ss_portal=1'; }
}
function add_action(...$args) {}
function add_submenu_page(...$args) {}
function get_current_user_id() { return $GLOBALS['actor']; }
class SyntheticMailboxUser { public $ID; public $roles=array(); public function __construct($id){$this->ID=$id;} public function exists(){return true;} }
function get_user_by($field,$id) { return isset($GLOBALS['role_map'][$id]) ? new SyntheticMailboxUser($id) : false; }
function get_current_blog_id() { return 1; }
function is_user_member_of_blog($id,$blog) { return isset($GLOBALS['role_map'][$id]) && $blog===1; }
function current_user_can($cap) { return $cap==='manage_options' && ($GLOBALS['role_map'][$GLOBALS['actor']]??'')==='administrator'; }
function wp_die($msg,$title='',$opts=array()) { throw new MailBoxTestDeny($msg); }
function check_admin_referer($nonce) { if ($GLOBALS['nonce']!==$nonce) throw new MailBoxTestDeny('bad nonce'); }
function wp_unslash($v) { return $v; }
function is_email($v) { return filter_var($v,FILTER_VALIDATE_EMAIL)?$v:false; }
function add_option($key,$value,$deprecated='',$autoload=false) { if (isset($GLOBALS['opts'][$key])) return false; $GLOBALS['opts'][$key]=$value; return true; }
function get_option($key,$default=false) { return $GLOBALS['opts'][$key]??$default; }
function maybe_serialize($v) { return serialize($v); }
function wp_cache_delete(...$args) {}
function add_query_arg($args,$url) { return $url.'&'.http_build_query($args); }
function admin_url($p='') { return 'https://example.invalid/wp-admin/'.$p; }
function wp_safe_redirect($url,$code) { throw new MailBoxTestRedirect($url); }
function nocache_headers() {}
function esc_html($v) { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
function esc_attr($v) { return esc_html($v); }
function esc_url($v) { return esc_html($v); }
function sanitize_text_field($v) { return strip_tags($v); }
function wp_nonce_field($v) { echo '<input type="hidden" value="'.esc_attr($v).'">'; }
function wp_check_invalid_utf8($v) { return preg_match('//u',$v)===1?$v:''; }
function check($ok,$label) { if (!$ok) throw new RuntimeException('FAIL '.$label); echo 'PASS '.$label."\n"; }
// These provider mocks run only when PHP has no native IMAP function. No mock dispatch or password output.
if ($mock_imap) {
    define('OP_READONLY',2); define('FT_UID',1); define('FT_PEEK',2); define('SA_UIDVALIDITY',16);
    function imap_open($host,$user,$password,$mode,$tries) { if ($host!==SparkSprint_Mail::IMAP.'INBOX' || $mode!==OP_READONLY || $password!=='fixture-only-secret' || !in_array($user,array('fixture.mail.a@sparksprint.ca','fixture.mail.b@sparksprint.ca'),true)) return false; $GLOBALS['connected'][]=$user; return (object)array('user'=>$user,'folder'=>'INBOX'); }
    function imap_list($c,$prefix,$pattern) { return array($prefix.'Sent'); }
    function imap_reopen($c,$host,$mode,$tries) { if ($host!==SparkSprint_Mail::IMAP.'Sent' || $mode!==OP_READONLY) return false; $c->folder='Sent'; return true; }
    function imap_close($c) { return true; }
    function imap_errors() { return array(); }
    function imap_alerts() { return array(); }
    function imap_utf8($s) { return $s; }
    function imap_num_msg($c) { return 1; }
    function imap_fetch_overview($c,$sequence,$flags) { return array((object)array('uid'=>11,'from'=>'fixture@example.invalid','to'=>$c->user,'subject'=>'Fixture '.($c->folder),'date'=>'UTC')); }
    function imap_fetchstructure($c,$uid,$flags) { return (object)array('type'=>0,'subtype'=>'PLAIN','bytes'=>30,'encoding'=>0); }
    function imap_body($c,$uid,$flags) { return $flags===(FT_UID|FT_PEEK)?'fixture body':''; }
    function imap_rfc822_parse_adrlist($value,$host) { return array((object)array('mailbox'=>'fixture','host'=>'example.invalid')); }
    function imap_status($c,$host,$flags) { return $host===SparkSprint_Mail::IMAP.$c->folder && $flags===SA_UIDVALIDITY?(object)array('uidvalidity'=>99):false; }
}
require dirname(__DIR__).'/sparksprint-mail.php';
$a='fixture.mail.a@sparksprint.ca'; $b='fixture.mail.b@sparksprint.ca';
check(SparkSprint_Mailboxes::normalize('FIXTURE.MAIL.A@SparkSprint.ca')===$a,'normalize exact owned domain');
check(SparkSprint_Mailboxes::normalize('staff@other.invalid')==='' && SparkSprint_Mailboxes::normalize('fixture.owner@sparksprint.ca')==='' && SparkSprint_Mailboxes::normalize("a\n@sparksprint.ca")==='' && SparkSprint_Mailboxes::normalize('a..b@sparksprint.ca')==='' && SparkSprint_Mailboxes::normalize('a-b@sparksprint.ca')==='' && SparkSprint_Mailboxes::normalize('a_b@sparksprint.ca')==='' && SparkSprint_Mailboxes::normalize(str_repeat('a',51).'@sparksprint.ca')==='','reject off-domain, owner, header and dot ambiguity');
check(SparkSprint_Mailboxes::request_mailbox($a,2,1,100),'owner records request');
check(!SparkSprint_Mailboxes::request_mailbox($a,3,1,101),'same mailbox cannot be requested twice');
check(!SparkSprint_Mailboxes::request_mailbox('fixture.other@sparksprint.ca',2,1,101),'one pending request per staff');
check(!SparkSprint_Mailboxes::request_mailbox($b,4,1,101),'customer role denied');
check(!SparkSprint_Mailboxes::can_access_address(2,$a),'pending is not assigned access');
check(!SparkSprint_Mailboxes::transition($a,'assign',2,1,101,false),'cannot assign before verified provisioning');
check(!SparkSprint_Mailboxes::transition($a,'confirm',0,1,101,false),'manual hPanel attestation required');
$GLOBALS['actor']=2;
check(!SparkSprint_Mailboxes::transition($a,'confirm',0,2,101,true),'staff cannot confirm provisioning');
check(!SparkSprint_Mailboxes::request_mailbox($b,3,2,101),'staff cannot request for another user');
$_SERVER['REQUEST_METHOD']='POST'; $_POST=array('operation'=>'assign','address'=>$a,'staff_uid'=>'2'); $GLOBALS['nonce']='ss_mailbox_admin';
try { SparkSprint_Mailboxes::admin_action(); throw new RuntimeException('unexpected'); } catch (MailBoxTestDeny $e) { check($e->getMessage()==='Access denied.','staff cannot call admin handler'); }
$GLOBALS['actor']=1; $GLOBALS['nonce']='invalid';
try { SparkSprint_Mailboxes::admin_action(); throw new RuntimeException('unexpected'); } catch (MailBoxTestDeny $e) { check($e->getMessage()==='bad nonce','invalid nonce denied'); }
check(SparkSprint_Mailboxes::transition($a,'confirm',0,1,102,true),'record manual confirmation');
check(!SparkSprint_Mailboxes::can_access_address(2,$a),'confirmed alone is not assigned access');
check(!SparkSprint_Mailboxes::transition($a,'assign',4,1,103,false),'customer cannot be assigned');
$GLOBALS['fail_cas']=true;
check(!SparkSprint_Mailboxes::transition($a,'assign',2,1,103,false),'concurrent update fails closed');
$GLOBALS['fail_cas']=false;
check(SparkSprint_Mailboxes::transition($a,'assign',2,1,103,false),'assign exact staff');
check(SparkSprint_Mailboxes::can_access_address(2,$a)&&!SparkSprint_Mailboxes::can_access_address(3,$a),'exact assigned user only');
check(SparkSprint_Mailboxes::can_access_mailbox_hash(2,hash('sha256',$a))&&!SparkSprint_Mailboxes::can_access_mailbox_hash(3,hash('sha256',$a)),'hashed assignment check');
$GLOBALS['actor']=3;
check(SparkSprint_Mailboxes::request_mailbox($b,3,3,104),'staff requests own mailbox');
$GLOBALS['actor']=1;
check(SparkSprint_Mailboxes::transition($b,'confirm',0,1,105,true)&&SparkSprint_Mailboxes::transition($b,'assign',3,1,106,false),'confirm and assign second mailbox');
$GLOBALS['actor']=2; $_POST=array(); $_GET=array();
ob_start(); SparkSprint_Mailboxes::portal('sales_agent'); $screen=ob_get_clean();
check(!SparkSprint_Staff_Mail_Send::ready($a)&&!SparkSprint_Staff_Mail_Send::ready($b),'staff sending default disabled');
check(strpos($screen,'ss_mail_workspace=1')!==false,'full staff mail workspace link');
define('SPARKSPRINT_MAIL_ENABLE_STAFF_SEND',true);
define('SPARKSPRINT_MAIL_STAFF_SMTP_PASSWORDS',array($a=>'fixture-smtp-only',$b=>'fixture-smtp-only'));
check(!SparkSprint_Staff_Mail_Send::ready($b),'foreign sender denied even with server credentials');
check(SparkSprint_Staff_Mail_Send::ready($a)===$mock_imap,'only explicitly enabled exact assigned sender is eligible');
$GLOBALS['actor']=4;
try { SparkSprint_Staff_Mail_Send::preview(); check(false,'customer preview blocked'); } catch (MailBoxTestDeny $e) { check(true,'customer preview blocked'); }
$GLOBALS['actor']=2;
check(strpos($screen,$a)!==false&&strpos($screen,$b)===false&&strpos($screen,'fixture-only-secret')===false,'staff portal hides others and server secrets');
check(SparkSprint_Mail::assigned_read($b,'inbox')===false&&SparkSprint_Mail::assigned_read($a,'trash')===false,'cross-mailbox and invalid folder denied');
if ($mock_imap) {
    $rows=SparkSprint_Mail::assigned_read($a,'sent');
    check(count($rows)===1&&$rows[0]['subject']==='Fixture Sent'&&$rows[0]['to']===$a,'assigned Sent query uses exact mock mailbox');
    $message=SparkSprint_Mail::assigned_read($a,'inbox',11);
    check($message['uidvalidity']===99&&$message['body']==='fixture body'&&$message['to']===$a,'assigned message read with exact UIDVALIDITY, peek only');
    check($GLOBALS['connected']===array($a,$a),'denied routes made no mock connections');
} else check(SparkSprint_Mail::assigned_read($a,'sent')===false,'native extension present: test transport intentionally disabled');
$GLOBALS['role_map'][2]='customer';
check(!SparkSprint_Mailboxes::can_access_address(2,$a)&&SparkSprint_Mail::assigned_read($a,'inbox')===false,'role revocation ends access');
$GLOBALS['role_map'][2]='sales_agent'; $GLOBALS['actor']=1;
check(SparkSprint_Mailboxes::transition($a,'revoke',0,1,107,false),'admin revokes local access');
check(!SparkSprint_Mailboxes::can_access_address(2,$a),'revocation ends assignment');
check(strpos(serialize($GLOBALS['opts']),'fixture-only-secret')===false,'no credentials in stored registry');
$GLOBALS['opts'][SparkSprint_Mailboxes::OPTION]=array('invalid'=>array());
check(SparkSprint_Mailboxes::records()===null&&!SparkSprint_Mailboxes::can_access_address(3,$b),'malformed registry fails closed');
echo "Mailbox registry synthetic checks completed with no provider network.\n";
