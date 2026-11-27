<?php
// Isolated synthetic harness. No mailbox credentials, transport flags, or network access.
if (PHP_SAPI !== 'cli') exit(2);
define('ABSPATH',__DIR__.'/');
$GLOBALS['opts']=array();
$GLOBALS['admin']=true;
$GLOBALS['user_id']=7;
$GLOBALS['nonce']='';
$GLOBALS['blocked']=false;
class TestRedirect extends RuntimeException {}
class TestDeny extends RuntimeException {}
class TestDB {
    public $options='wp_options';
    public function delete($table,$where,$format) {
        $key=$where['option_name'];
        if (!isset($GLOBALS['opts'][$key]) || serialize($GLOBALS['opts'][$key])!==$where['option_value']) return 0;
        unset($GLOBALS['opts'][$key]); return 1;
    }
}
class SparkSprint_Notifications {
    public static function blocked($reference,$channel) { return $GLOBALS['blocked'] && $channel==='email'; }
}
$wpdb=new TestDB();
function add_action(...$args) {}
function current_user_can($cap) { return $cap==='manage_options' && $GLOBALS['admin']; }
function wp_die($msg,$title='',$opts=array()) { throw new TestDeny($msg); }
function check_admin_referer($action) { if ($GLOBALS['nonce']!==$action) throw new TestDeny('bad nonce'); }
function wp_unslash($value) { return $value; }
function is_email($value) { return filter_var($value,FILTER_VALIDATE_EMAIL) ? $value : false; }
function wp_check_invalid_utf8($value) { return preg_match('//u',$value)===1 ? $value : ''; }
function get_current_user_id() { return $GLOBALS['user_id']; }
function get_option($key,$default=false) { return $GLOBALS['opts'][$key] ?? $default; }
function update_option($key,$value,$autoload=false) { $GLOBALS['opts'][$key]=$value; return true; }
function delete_option($key) { unset($GLOBALS['opts'][$key]); return true; }
function maybe_serialize($value) { return serialize($value); }
function wp_cache_delete(...$args) {}
function admin_url($path='') { return 'https://example.invalid/wp-admin/'.$path; }
function add_query_arg($args,$url) { return $url.'?'.http_build_query($args); }
function wp_safe_redirect($url,$status) { throw new TestRedirect($url); }
function nocache_headers() {}
function esc_html($v) { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
function esc_attr($v) { return esc_html($v); }
function esc_textarea($v) { return esc_html($v); }
function esc_url($v) { return esc_html($v); }
function sanitize_key($v) { return preg_replace('/[^a-z0-9_-]/','',strtolower($v)); }
function wp_nonce_field($v) { echo '<input type="hidden" value="'.esc_attr($v).'">'; }
function submit_button($v,$type='primary') { echo '<button>'.esc_html($v).'</button>'; }
function check($condition,$label) { if (!$condition) throw new RuntimeException('FAIL '.$label); echo 'PASS '.$label."\n"; }
function submit($method,$payload,$nonce,$result) {
    $_SERVER['REQUEST_METHOD']='POST'; $_POST=$payload; $GLOBALS['nonce']=$nonce;
    try { SparkSprint_Mail::$method(); } catch(TestRedirect $e) { check(strpos($e->getMessage(),'result='.$result)!==false,$method.' -> '.$result); return; }
    throw new RuntimeException('Missing redirect');
}
require dirname(__DIR__).'/sparksprint-mail.php';
check(SparkSprint_Mail::address('one@example.invalid')==='one@example.invalid','one recipient');
check(SparkSprint_Mail::address("one@example.invalid\r\nBcc: x@example.invalid")==='','reject header controls');
check(SparkSprint_Mail::address('one@example.invalid,two@example.invalid')==='','reject multiple recipients');
check(SparkSprint_Mail::clean_subject("hello\nCc: x")==='','reject subject injection');
check(SparkSprint_Mail::clean_body("a\r\nb")==="a\nb",'plain text normalized');
check(SparkSprint_Mail::clean_body(str_repeat('x',65537))==='','message size bound');
check(SparkSprint_Mail::reference('Biz_ABC')==='biz_abc','normalize business reference');
check(SparkSprint_Mail::sent_folder(array(SparkSprint_Mail::IMAP.'Sent'))==='Sent','discover sent');
check(SparkSprint_Mail::sent_folder(array(SparkSprint_Mail::IMAP.'Sent',SparkSprint_Mail::IMAP.'Sent Items'))==='','ambiguous sent folder blocked');
$plain=(object)array('type'=>0,'subtype'=>'PLAIN','encoding'=>4,'bytes'=>20);
$html=(object)array('type'=>0,'subtype'=>'HTML','encoding'=>0,'bytes'=>20);
$attachment=(object)array('type'=>0,'subtype'=>'PLAIN','encoding'=>0,'bytes'=>20,'disposition'=>'ATTACHMENT');
$multipart=(object)array('type'=>1,'parts'=>array($html,$attachment,$plain));
check(SparkSprint_Mail::plain_part($multipart)['path']==='3','plain part excludes HTML and attachments');
check(SparkSprint_Mail::decode_plain('hello=20world',4)==='hello world','decode quoted printable');
check(SparkSprint_Mail::decode_plain(base64_encode('hello'),3)==='hello','decode base64');
$payload=array('to'=>'one@example.invalid','subject'=>'Synthetic subject','body'=>'<img src="https://example.invalid/track">','reference'=>'biz_abc');
$GLOBALS['admin']=false; $_POST=$payload; $_SERVER['REQUEST_METHOD']='POST';
try { SparkSprint_Mail::preview(); throw new RuntimeException('unexpected'); } catch(TestDeny $e) { check($e->getMessage()==='Access denied.','deny non-admin'); }
$GLOBALS['admin']=true; $GLOBALS['nonce']='wrong';
try { SparkSprint_Mail::preview(); throw new RuntimeException('unexpected'); } catch(TestDeny $e) { check($e->getMessage()==='bad nonce','deny invalid nonce'); }
submit('preview',$payload,'ss_mail_preview','preview');
$key='ss_mail_pending_7'; $draft=$GLOBALS['opts'][$key];
check($draft['to']===$payload['to'] && $draft['body']===$payload['body'],'exact preview persisted');
$_POST=array(); $_GET=array(); ob_start(); SparkSprint_Mail::screen(); $page=ob_get_clean();
check(strpos($page,'Not configured')!==false && strpos($page,'Inbox')!==false && strpos($page,'Sent')!==false && strpos($page,'Compose')!==false,'unconfigured admin entry renders tabs');
check(strpos($page,'&lt;img')!==false && strpos($page,'<img')===false,'mail content inert and escaped');
$token=$draft['token'];
submit('send',array('token'=>$token,'permission'=>'1'),'ss_mail_send_'.$token,'invalid');
submit('send',array('token'=>$token,'permission'=>'1','confirm'=>'1'),'ss_mail_send_'.$token,'not_configured');
check(isset($GLOBALS['opts'][$key]),'disabled transport preserves preview, no network');
$GLOBALS['user_id']=8;
submit('send',array('token'=>$token,'permission'=>'1','confirm'=>'1'),'ss_mail_send_'.$token,'invalid');
$GLOBALS['user_id']=7;
submit('discard',array('token'=>$token),'ss_mail_discard','discarded');
check(!isset($GLOBALS['opts'][$key]),'discard removed exact preview');
submit('preview',$payload,'ss_mail_preview','preview');
$first=$GLOBALS['opts'][$key];
submit('preview',array_merge($payload,array('body'=>'replacement')),'ss_mail_preview','preview');
$replacement=$GLOBALS['opts'][$key];
$consume=new ReflectionMethod(SparkSprint_Mail::class,'consume');
check($consume->invoke(null,$first)===false,'stale confirmation cannot consume replacement');
check($GLOBALS['opts'][$key]===$replacement,'replacement unchanged');
check($consume->invoke(null,$replacement)===true,'exact pending message atomically consumed');
check($consume->invoke(null,$replacement)===false,'replay blocked after consumption');
$GLOBALS['blocked']=true;
submit('preview',$payload,'ss_mail_preview','blocked');
check(!isset($GLOBALS['opts'][$key]),'opt-out blocks preview');
echo "Synthetic checks completed without transport.\n";
